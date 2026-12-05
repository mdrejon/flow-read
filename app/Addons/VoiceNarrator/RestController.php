<?php
/**
 * RestController – Voice Narrator REST API (namespace flowread/v1).
 *
 * Editor (requires edit_post):
 *   GET    /voice/{id}            status, detected language, voices
 *   POST   /voice/{id}/prepare    start a job, returns text paragraphs + voice model
 *   POST   /voice/{id}/upload     raw MP3 part (?job=&part=)
 *   POST   /voice/{id}/finish     join parts, validate, encrypt, save
 *   POST   /voice/{id}/cancel     drop a job
 *   DELETE /voice/{id}            delete audio
 * Public:
 *   POST   /voice/{id}/token      short-lived signed playback URL (rate-limited)
 *
 * @package FlowRead\Addons\VoiceNarrator
 * @since   1.1.0
 */

namespace FlowRead\Addons\VoiceNarrator;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class RestController {

	const NS            = 'flowread/v1';
	const MAX_PART      = 3145728;   // 3 MB per uploaded part.
	const MAX_TOTAL     = 83886080;  // 80 MB per audio file.
	const JOB_TTL       = 7200;
	const TOKENS_PER_MIN = 40;

	/**
	 * Register routes.
	 */
	public function register(): void {
		$id   = '/voice/(?P<id>\d+)';
		$edit = [ $this, 'can_edit' ];

		register_rest_route( self::NS, $id, [
			[ 'methods' => 'GET', 'callback' => [ $this, 'status' ], 'permission_callback' => $edit ],
			[ 'methods' => 'DELETE', 'callback' => [ $this, 'remove' ], 'permission_callback' => $edit ],
		] );
		register_rest_route( self::NS, $id . '/prepare', [
			'methods'             => 'POST',
			'callback'            => [ $this, 'prepare' ],
			'permission_callback' => $edit,
			'args'                => [
				'lang'  => [ 'type' => 'string', 'sanitize_callback' => 'sanitize_key' ],
				'voice' => [ 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ],
			],
		] );
		register_rest_route( self::NS, $id . '/upload', [
			'methods'             => 'POST',
			'callback'            => [ $this, 'upload' ],
			'permission_callback' => $edit,
		] );
		register_rest_route( self::NS, $id . '/finish', [
			'methods'             => 'POST',
			'callback'            => [ $this, 'finish' ],
			'permission_callback' => $edit,
		] );
		register_rest_route( self::NS, $id . '/cancel', [
			'methods'             => 'POST',
			'callback'            => [ $this, 'cancel' ],
			'permission_callback' => $edit,
		] );
		register_rest_route( self::NS, '/voice/library', [
			'methods'             => 'POST',
			'callback'            => [ $this, 'install_voice' ],
			'permission_callback' => function () {
				return current_user_can( 'edit_posts' );
			},
			'args'                => [
				'voice' => [ 'type' => 'string', 'required' => true, 'sanitize_callback' => 'sanitize_text_field' ],
			],
		] );
		register_rest_route( self::NS, $id . '/token', [
			'methods'             => 'POST',
			'callback'            => [ $this, 'token' ],
			'permission_callback' => '__return_true', // Validated inside: public playback of published posts.
		] );
	}

	/**
	 * Permission: user can edit this post.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function can_edit( \WP_REST_Request $request ): bool {
		$post_id = (int) $request['id'];
		return $post_id > 0 && current_user_can( 'edit_post', $post_id );
	}

	// ---------------------------------------------------------------------
	// Status
	// ---------------------------------------------------------------------

	/**
	 * GET /voice/{id}
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function status( \WP_REST_Request $request ) {
		$post = get_post( (int) $request['id'] );
		if ( ! $post ) {
			return new \WP_Error( 'flowread_not_found', __( 'Post not found.', 'flowread' ), [ 'status' => 404 ] );
		}

		return rest_ensure_response( self::status_payload( $post ) );
	}

	/**
	 * Build the status payload used by the editor panel.
	 *
	 * @param \WP_Post $post Post.
	 * @return array
	 */
	public static function status_payload( \WP_Post $post ): array {
		$settings = VoiceNarrator::get_option();
		$text     = TextExtractor::from_post( $post );
		$lang     = LanguageDetector::for_post( $post, $text );
		$prefs    = get_post_meta( $post->ID, VoiceNarrator::META_PREFS, true );
		$prefs    = is_array( $prefs ) ? $prefs : [];
		$meta     = Audio::get( $post->ID );

		$audio = null;
		if ( $meta ) {
			$audio = [
				'duration'    => (float) ( $meta['duration'] ?? 0 ),
				'durationTxt' => Audio::format_duration( (float) ( $meta['duration'] ?? 0 ) ),
				'bytes'       => (int) ( $meta['bytes'] ?? 0 ),
				'size'        => size_format( (int) ( $meta['bytes'] ?? 0 ), 1 ),
				'voice'       => (string) ( $meta['voice'] ?? '' ),
				'voiceName'   => (string) ( $meta['voice_name'] ?? '' ),
				'gender'      => (string) ( $meta['gender'] ?? '' ),
				'lang'        => (string) ( $meta['lang'] ?? '' ),
				'langLabel'   => ! empty( $meta['lang'] ) ? LanguageRegistry::label( (string) $meta['lang'] ) : '',
				'generated'   => ! empty( $meta['generated_at'] )
					/* translators: %s: human time difference */
					? sprintf( __( '%s ago', 'flowread' ), human_time_diff( (int) $meta['generated_at'] ) )
					: '',
				'outdated'    => ! empty( $meta['text_hash'] ) && Audio::text_hash( $text ) !== $meta['text_hash'],
				'encrypted'   => ! empty( $meta['encrypted'] ),
			];
		}

		$languages = [];
		foreach ( LanguageRegistry::all_labels() as $code => $label ) {
			$languages[] = [ 'code' => $code, 'label' => $label, 'studio' => LanguageRegistry::is_studio( $code ), 'tag' => LanguageRegistry::tag( $code ) ];
		}

		$voices = [];
		foreach ( array_keys( LanguageRegistry::studio() ) as $code ) {
			foreach ( LanguageRegistry::voices( $code ) as $voice ) {
				$voices[ $code ][] = self::voice_payload( $voice );
			}
		}

		$gender = in_array( $prefs['gender'] ?? '', [ 'female', 'male' ], true ) ? $prefs['gender'] : $settings['voice_gender'];

		return [
			'postId'    => $post->ID,
			'saved'     => 'auto-draft' !== $post->post_status,
			'audio'     => $audio,
			'detected'  => [
				'code'   => $lang['code'],
				'label'  => LanguageRegistry::label( $lang['code'] ),
				'source' => $lang['source'],
				'studio' => LanguageRegistry::is_studio( $lang['code'] ),
				'tag'    => LanguageRegistry::tag( $lang['code'] ),
			],
			'prefs'     => [
				'lang'   => (string) ( $prefs['lang'] ?? '' ),
				'gender' => $gender,
				'voice'  => (string) ( $prefs['voice'] ?? '' ),
			],
			'defaults'  => self::default_voices( $settings ),
			'languages' => $languages,
			'voices'    => $voices,
			'words'     => count( preg_split( '/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY ) ),
			'chars'     => mb_strlen( $text ),
			'sample'    => mb_substr( $text, 0, 400 ),
		];
	}

	/**
	 * Default voice per studio language + gender from settings.
	 *
	 * @param array $settings Settings.
	 * @return array
	 */
	public static function default_voices( array $settings ): array {
		$out = [];
		foreach ( array_keys( LanguageRegistry::studio() ) as $code ) {
			foreach ( [ 'female', 'male' ] as $gender ) {
				$chosen = $settings['voices'][ $code ][ $gender ] ?? '';
				$voice  = $chosen ? LanguageRegistry::find_voice( $chosen ) : null;
				$out[ $code ][ $gender ] = ( $voice && $voice['lang'] === $code ) ? $chosen : LanguageRegistry::default_voice( $code, $gender );
			}
		}
		return $out;
	}

	/**
	 * Voice fields the browser needs to load a model.
	 *
	 * @param array $voice Voice record.
	 * @return array
	 */
	public static function voice_payload( array $voice ): array {
		$voice = VoiceLibrary::resolve( $voice );
		return [
			'key'     => $voice['key'],
			'name'    => $voice['name'],
			'gender'  => $voice['gender'],
			'accent'  => $voice['accent'],
			'licence' => $voice['licence'],
			'size'    => $voice['size'],
			'speaker' => $voice['speaker'],
			'file'    => $voice['file'],
			'model'   => $voice['model'],
			'config'  => $voice['config'],
			'onSite'  => $voice['onSite'],
		];
	}

	/**
	 * POST /voice/library  – save a studio voice on this site (one time).
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function install_voice( \WP_REST_Request $request ) {
		$voice = LanguageRegistry::find_voice( (string) $request['voice'] );
		if ( ! $voice ) {
			return new \WP_Error( 'flowread_voice', __( 'Unknown voice.', 'flowread' ), [ 'status' => 400 ] );
		}

		$result = VoiceLibrary::install( $voice );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return rest_ensure_response( self::voice_payload( $result ) );
	}

	// ---------------------------------------------------------------------
	// Generation
	// ---------------------------------------------------------------------

	/**
	 * POST /voice/{id}/prepare
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function prepare( \WP_REST_Request $request ) {
		$post = get_post( (int) $request['id'] );
		if ( ! $post ) {
			return new \WP_Error( 'flowread_not_found', __( 'Post not found.', 'flowread' ), [ 'status' => 404 ] );
		}

		$lang  = (string) $request['lang'];
		$voice = LanguageRegistry::find_voice( (string) $request['voice'] );

		if ( ! LanguageRegistry::is_studio( $lang ) || ! $voice || $voice['lang'] !== $lang ) {
			return new \WP_Error( 'flowread_voice', __( 'This language has no studio voice. Readers will hear their device voice instead.', 'flowread' ), [ 'status' => 400 ] );
		}

		$text = TextExtractor::from_post( $post );
		if ( '' === trim( $text ) ) {
			return new \WP_Error( 'flowread_empty', __( 'There is no text to narrate yet. Add some content and save.', 'flowread' ), [ 'status' => 400 ] );
		}

		// Remember the editor's choice for this post.
		$detected = LanguageDetector::detect( $text );
		update_post_meta(
			$post->ID,
			VoiceNarrator::META_PREFS,
			[
				'lang'   => $detected === $lang ? '' : $lang,
				'gender' => $voice['gender'],
				'voice'  => $voice['key'],
			]
		);

		$previous = get_transient( 'flowread_voice_job_' . $post->ID );
		if ( is_array( $previous ) && ! empty( $previous['id'] ) ) {
			AudioVault::clear_job( $previous['id'] );
		}

		$job = bin2hex( random_bytes( 12 ) );
		set_transient(
			'flowread_voice_job_' . $post->ID,
			[
				'id'        => $job,
				'user'      => get_current_user_id(),
				'lang'      => $lang,
				'voice'     => $voice['key'],
				'text_hash' => Audio::text_hash( $text ),
				'chars'     => mb_strlen( $text ),
				'started'   => time(),
			],
			self::JOB_TTL
		);
		AudioVault::job_dir( $job );

		return rest_ensure_response(
			[
				'job'        => $job,
				'lang'       => $lang,
				'tag'        => LanguageRegistry::tag( $lang ),
				'paragraphs' => explode( "\n\n", $text ),
				'voice'      => self::voice_payload( $voice ),
			]
		);
	}

	/**
	 * Load and validate the job of a request.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $job     Job id from the request.
	 * @return array|\WP_Error
	 */
	private function job( int $post_id, string $job ) {
		$data = get_transient( 'flowread_voice_job_' . $post_id );
		if ( ! is_array( $data ) || empty( $data['id'] ) || ! hash_equals( $data['id'], $job ) ) {
			return new \WP_Error( 'flowread_job', __( 'This generation has expired. Please start again.', 'flowread' ), [ 'status' => 409 ] );
		}
		return $data;
	}

	/**
	 * POST /voice/{id}/upload?job=&part=  (raw body)
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function upload( \WP_REST_Request $request ) {
		$post_id = (int) $request['id'];
		$job     = $this->job( $post_id, preg_replace( '/[^a-f0-9]/', '', (string) $request->get_param( 'job' ) ) );
		if ( is_wp_error( $job ) ) {
			return $job;
		}

		$part = absint( $request->get_param( 'part' ) );
		$body = (string) $request->get_body();

		if ( $part < 1 || $part > 500 ) {
			return new \WP_Error( 'flowread_part', __( 'Invalid part number.', 'flowread' ), [ 'status' => 400 ] );
		}
		if ( '' === $body || strlen( $body ) > self::MAX_PART ) {
			return new \WP_Error( 'flowread_part', __( 'Invalid audio part size.', 'flowread' ), [ 'status' => 413 ] );
		}

		$dir = AudioVault::job_dir( $job['id'] );
		file_put_contents( $dir . '/part-' . str_pad( (string) $part, 5, '0', STR_PAD_LEFT ) . '.bin', $body ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents

		return rest_ensure_response( [ 'ok' => true, 'part' => $part ] );
	}

	/**
	 * POST /voice/{id}/finish
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function finish( \WP_REST_Request $request ) {
		$post_id = (int) $request['id'];
		$job     = $this->job( $post_id, preg_replace( '/[^a-f0-9]/', '', (string) $request->get_param( 'job' ) ) );
		if ( is_wp_error( $job ) ) {
			return $job;
		}

		$parts    = absint( $request->get_param( 'parts' ) );
		$duration = (float) $request->get_param( 'duration' );
		$dir      = AudioVault::job_dir( $job['id'] );
		$files    = glob( $dir . '/part-*.bin' );
		sort( $files );

		if ( ! $parts || count( (array) $files ) !== $parts ) {
			AudioVault::clear_job( $job['id'] );
			return new \WP_Error( 'flowread_parts', __( 'Some audio parts are missing. Please generate again.', 'flowread' ), [ 'status' => 400 ] );
		}

		$mp3 = '';
		foreach ( $files as $file ) {
			$mp3 .= (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			if ( strlen( $mp3 ) > self::MAX_TOTAL ) {
				AudioVault::clear_job( $job['id'] );
				return new \WP_Error( 'flowread_size', __( 'The audio file is too large.', 'flowread' ), [ 'status' => 413 ] );
			}
		}

		if ( ! self::looks_like_mp3( $mp3 ) ) {
			AudioVault::clear_job( $job['id'] );
			return new \WP_Error( 'flowread_format', __( 'The uploaded data is not valid MP3 audio.', 'flowread' ), [ 'status' => 415 ] );
		}

		$stored = AudioVault::store( $mp3 );
		AudioVault::clear_job( $job['id'] );
		delete_transient( 'flowread_voice_job_' . $post_id );

		if ( is_wp_error( $stored ) ) {
			return $stored;
		}

		$voice = LanguageRegistry::find_voice( $job['voice'] );

		Audio::save(
			$post_id,
			array_merge(
				$stored,
				[
					'engine'       => 'piper',
					'voice'        => $job['voice'],
					'voice_name'   => $voice ? $voice['name'] : '',
					'gender'       => $voice ? $voice['gender'] : '',
					'lang'         => $job['lang'],
					'duration'     => $duration > 0 ? min( $duration, 36000 ) : self::estimate_duration( strlen( $mp3 ) ),
					'chars'        => (int) $job['chars'],
					'text_hash'    => $job['text_hash'],
					'generated_at' => time(),
					'generated_by' => get_current_user_id(),
				]
			)
		);

		$post = get_post( $post_id );
		return rest_ensure_response( self::status_payload( $post ) );
	}

	/**
	 * Basic MP3 sanity check (ID3 tag or MPEG frame sync).
	 *
	 * @param string $data Bytes.
	 */
	private static function looks_like_mp3( string $data ): bool {
		if ( strlen( $data ) < 1024 ) {
			return false;
		}
		if ( 0 === strpos( $data, 'ID3' ) ) {
			return true;
		}
		$b0 = ord( $data[0] );
		$b1 = ord( $data[1] );
		return 0xFF === $b0 && 0xE0 === ( $b1 & 0xE0 );
	}

	/**
	 * Duration estimate at 48 kbps when the client did not report one.
	 *
	 * @param int $bytes Size.
	 */
	private static function estimate_duration( int $bytes ): float {
		return round( $bytes / 6000, 1 );
	}

	/**
	 * POST /voice/{id}/cancel
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function cancel( \WP_REST_Request $request ) {
		$post_id = (int) $request['id'];
		$data    = get_transient( 'flowread_voice_job_' . $post_id );
		if ( is_array( $data ) && ! empty( $data['id'] ) ) {
			AudioVault::clear_job( $data['id'] );
		}
		delete_transient( 'flowread_voice_job_' . $post_id );
		return rest_ensure_response( [ 'ok' => true ] );
	}

	/**
	 * DELETE /voice/{id}
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function remove( \WP_REST_Request $request ) {
		$post_id = (int) $request['id'];
		Audio::delete( $post_id );
		return rest_ensure_response( self::status_payload( get_post( $post_id ) ) );
	}

	// ---------------------------------------------------------------------
	// Playback token (public)
	// ---------------------------------------------------------------------

	/**
	 * POST /voice/{id}/token
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function token( \WP_REST_Request $request ) {
		$post_id = (int) $request['id'];
		$post    = get_post( $post_id );

		if ( ! $post || ! VoiceNarrator::is_enabled() ) {
			return new \WP_Error( 'flowread_unavailable', __( 'Audio is not available.', 'flowread' ), [ 'status' => 404 ] );
		}

		$public = 'publish' === $post->post_status && ! post_password_required( $post ) && is_post_type_viewable( $post->post_type );
		if ( ! $public && ! current_user_can( 'read_post', $post_id ) ) {
			return new \WP_Error( 'flowread_forbidden', __( 'Audio is not available.', 'flowread' ), [ 'status' => 403 ] );
		}

		if ( ! current_user_can( 'edit_posts' ) && ! self::within_rate_limit() ) {
			return new \WP_Error( 'flowread_rate', __( 'Too many requests. Please wait a moment.', 'flowread' ), [ 'status' => 429 ] );
		}

		$meta = Audio::get( $post_id );
		if ( ! $meta ) {
			return new \WP_Error( 'flowread_no_audio', __( 'Audio is not available.', 'flowread' ), [ 'status' => 404 ] );
		}

		$settings = VoiceNarrator::get_option();
		$signed   = AudioVault::signed_url( $post_id, $meta, (int) $settings['token_ttl'] * 60 );

		return rest_ensure_response(
			[
				'url'      => $signed['url'],
				'expires'  => $signed['expires'],
				'duration' => (float) ( $meta['duration'] ?? 0 ),
			]
		);
	}

	/**
	 * Simple per-IP rate limit for token requests.
	 */
	private static function within_rate_limit(): bool {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- hashed only.
		$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) wp_unslash( $_SERVER['REMOTE_ADDR'] ) : '';
		$key = 'flowread_vt_' . substr( md5( $ip . wp_salt( 'nonce' ) ), 0, 20 );

		$count = (int) get_transient( $key );
		if ( $count >= self::TOKENS_PER_MIN ) {
			return false;
		}
		set_transient( $key, $count + 1, MINUTE_IN_SECONDS );
		return true;
	}
}
