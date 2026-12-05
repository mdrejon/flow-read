<?php
/**
 * VoiceLibrary – keeps studio voice models on the site itself.
 *
 * The first time a voice is used, the server downloads its model (.onnx + .json)
 * from the official Piper repository into uploads/flowread-voices/. From then on
 * every editor's browser loads it from this site instead of Hugging Face, and each
 * browser also keeps its own copy, so a voice is downloaded only once.
 *
 * Voice models are openly licensed data (no code), so they live in a public folder.
 *
 * @package FlowRead\Addons\VoiceNarrator
 * @since   1.1.0
 */

namespace FlowRead\Addons\VoiceNarrator;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class VoiceLibrary {

	const DIR       = 'flowread-voices';
	const MIN_MODEL = 1048576; // A real Piper model is never under 1 MB.
	const LOCK_TTL  = 900;

	/**
	 * Absolute folder path.
	 */
	public static function dir(): string {
		$uploads = wp_upload_dir( null, false );
		return trailingslashit( $uploads['basedir'] ) . self::DIR;
	}

	/**
	 * Public folder URL.
	 */
	public static function url(): string {
		$uploads = wp_upload_dir( null, false );
		return trailingslashit( $uploads['baseurl'] ) . self::DIR;
	}

	/**
	 * Is the voice model stored on this site?
	 *
	 * @param array $voice Voice record (LanguageRegistry).
	 */
	public static function is_installed( array $voice ): bool {
		$base = self::dir() . '/' . $voice['file'];
		return is_file( $base . '.onnx' )
			&& filesize( $base . '.onnx' ) > self::MIN_MODEL
			&& is_file( $base . '.onnx.json' );
	}

	/**
	 * Point a voice record at the local copy when there is one.
	 *
	 * @param array $voice Voice record.
	 * @return array Voice record with model/config URLs and `onSite`.
	 */
	public static function resolve( array $voice ): array {
		$voice['onSite'] = self::is_installed( $voice );
		if ( $voice['onSite'] ) {
			$url             = self::url() . '/' . rawurlencode( $voice['file'] );
			$voice['model']  = $url . '.onnx';
			$voice['config'] = $url . '.onnx.json';
		}
		return $voice;
	}

	/**
	 * Download a voice model to this site (once).
	 *
	 * @param array $voice Voice record with the official (remote) URLs.
	 * @return array|\WP_Error Resolved voice record.
	 */
	public static function install( array $voice ) {
		if ( self::is_installed( $voice ) ) {
			return self::resolve( $voice );
		}

		$lock = 'flowread_voice_install_' . md5( $voice['file'] );
		if ( get_transient( $lock ) ) {
			return new \WP_Error( 'flowread_voice_busy', __( 'This voice is already being saved to your site. Please try again in a minute.', 'flowread' ), [ 'status' => 409 ] );
		}
		set_transient( $lock, 1, self::LOCK_TTL );

		$result = self::download( $voice );

		delete_transient( $lock );
		return is_wp_error( $result ) ? $result : self::resolve( $voice );
	}

	/**
	 * Download model + config into the library folder.
	 *
	 * @param array $voice Voice record.
	 * @return true|\WP_Error
	 */
	private static function download( array $voice ) {
		$dir = self::dir();
		if ( ! wp_mkdir_p( $dir ) ) {
			return new \WP_Error( 'flowread_voice_dir', __( 'Could not create the voice folder in uploads.', 'flowread' ), [ 'status' => 500 ] );
		}
		if ( ! is_file( $dir . '/index.php' ) ) {
			file_put_contents( $dir . '/index.php', "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}

		$need = (int) $voice['size'] * 1048576 * 1.2;
		if ( function_exists( 'disk_free_space' ) ) {
			$free = @disk_free_space( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( false !== $free && $free < $need ) {
				return new \WP_Error( 'flowread_voice_space', __( 'Not enough disk space to save this voice on your site.', 'flowread' ), [ 'status' => 507 ] );
			}
		}

		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 600 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}

		$base = $dir . '/' . $voice['file'];

		// Config (small JSON): validate before anything is kept.
		$response = wp_safe_remote_get( $voice['config'], [ 'timeout' => 60 ] );
		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			return self::failed( $response );
		}
		$config = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $config ) || empty( $config['audio']['sample_rate'] ) ) {
			return new \WP_Error( 'flowread_voice_config', __( 'The voice settings file is not valid.', 'flowread' ), [ 'status' => 502 ] );
		}

		// Model: stream straight to disk (≈60 MB), then move into place.
		$part     = $base . '.onnx.part';
		$response = wp_safe_remote_get(
			$voice['model'],
			[
				'timeout'  => 600,
				'stream'   => true,
				'filename' => $part,
			]
		);
		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			wp_delete_file( $part );
			return self::failed( $response );
		}

		$size     = is_file( $part ) ? (int) filesize( $part ) : 0;
		$expected = (int) wp_remote_retrieve_header( $response, 'content-length' );
		if ( $size < self::MIN_MODEL || ( $expected > 0 && $expected !== $size ) ) {
			wp_delete_file( $part );
			return new \WP_Error( 'flowread_voice_model', __( 'The voice download was incomplete. Please try again.', 'flowread' ), [ 'status' => 502 ] );
		}

		// Model first, config last: is_installed() needs both, so a half-saved voice never counts.
		if ( ! @rename( $part, $base . '.onnx' ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.rename_rename
			wp_delete_file( $part );
			return new \WP_Error( 'flowread_voice_dir', __( 'Could not save the voice on your site.', 'flowread' ), [ 'status' => 500 ] );
		}
		file_put_contents( $base . '.onnx.json', wp_json_encode( $config ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents

		return true;
	}

	/**
	 * Error for a failed HTTP download.
	 *
	 * @param array|\WP_Error $response Response.
	 */
	private static function failed( $response ): \WP_Error {
		$detail = is_wp_error( $response ) ? $response->get_error_message() : 'HTTP ' . wp_remote_retrieve_response_code( $response );
		return new \WP_Error(
			'flowread_voice_download',
			/* translators: %s: technical error detail */
			sprintf( __( 'Your server could not download the voice (%s).', 'flowread' ), $detail ),
			[ 'status' => 502 ]
		);
	}
}
