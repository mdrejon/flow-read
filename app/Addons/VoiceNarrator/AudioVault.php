<?php
/**
 * AudioVault – private, encrypted storage and signed streaming for narration audio.
 *
 * - Files live in uploads/flowread-private/<random>/ with random names and deny rules.
 * - Content is encrypted at rest with AES-256-CTR (header "FRA1" + 16-byte IV), so a
 *   copied file is useless. CTR mode lets us decrypt any byte range for seeking.
 * - Integrity: HMAC-SHA256 of the ciphertext is kept in post meta.
 * - Playback only through short-lived signed URLs served by admin-ajax (never page-cached).
 *
 * @package FlowRead\Addons\VoiceNarrator
 * @since   1.1.0
 */

namespace FlowRead\Addons\VoiceNarrator;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AudioVault {

	const KEY_OPTION = 'flowread_voice_key';
	const DIR_OPTION = 'flowread_voice_dir';
	const MAGIC      = 'FRA1';
	const HEADER_LEN = 20; // 4 magic + 16 IV.

	// ---------------------------------------------------------------------
	// Key & folders
	// ---------------------------------------------------------------------

	/**
	 * Can this server encrypt?
	 */
	public static function can_encrypt(): bool {
		return function_exists( 'openssl_encrypt' )
			&& in_array( 'aes-256-ctr', array_map( 'strtolower', (array) openssl_get_cipher_methods() ), true );
	}

	/**
	 * 32-byte secret key (created once, not autoloaded).
	 */
	private static function key(): string {
		$stored = get_option( self::KEY_OPTION );
		if ( is_string( $stored ) && '' !== $stored ) {
			$raw = base64_decode( $stored, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- binary key storage.
			if ( false !== $raw && 32 === strlen( $raw ) ) {
				return $raw;
			}
		}

		$raw = random_bytes( 32 );
		update_option( self::KEY_OPTION, base64_encode( $raw ), false ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		return $raw;
	}

	/**
	 * Absolute path of the private base folder (created + protected on first use).
	 */
	public static function base_dir(): string {
		$dir = get_option( self::DIR_OPTION );
		if ( ! is_string( $dir ) || ! preg_match( '/^[a-f0-9]{32}$/', $dir ) ) {
			$dir = bin2hex( random_bytes( 16 ) );
			update_option( self::DIR_OPTION, $dir, false );
		}

		$uploads = wp_upload_dir( null, false );
		$root    = trailingslashit( $uploads['basedir'] ) . 'flowread-private';
		$base    = $root . '/' . $dir;

		if ( ! is_dir( $base ) ) {
			wp_mkdir_p( $base );
		}
		self::protect( $root );
		self::protect( $base );

		return $base;
	}

	/**
	 * Write deny rules for Apache/IIS and a silent index.
	 *
	 * @param string $dir Directory.
	 */
	private static function protect( string $dir ): void {
		$files = [
			'.htaccess'  => "# FlowRead: private audio. Served only through signed URLs.\n<IfModule mod_authz_core.c>\n\tRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n\tDeny from all\n</IfModule>\n",
			'web.config' => "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<configuration><system.webServer><authorization><deny users=\"*\" /></authorization></system.webServer></configuration>\n",
			'index.php'  => "<?php\n// Silence is golden.\n",
		];
		foreach ( $files as $name => $content ) {
			$path = $dir . '/' . $name;
			if ( ! file_exists( $path ) ) {
				file_put_contents( $path, $content ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			}
		}
	}

	/**
	 * Temp folder for one generation job.
	 *
	 * @param string $job Job id (hex).
	 */
	public static function job_dir( string $job ): string {
		$dir = self::base_dir() . '/tmp/' . preg_replace( '/[^a-f0-9]/', '', $job );
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}
		return $dir;
	}

	/**
	 * Remove a job's temp folder.
	 *
	 * @param string $job Job id.
	 */
	public static function clear_job( string $job ): void {
		$dir = self::base_dir() . '/tmp/' . preg_replace( '/[^a-f0-9]/', '', $job );
		if ( ! is_dir( $dir ) ) {
			return;
		}
		foreach ( (array) glob( $dir . '/*' ) as $file ) {
			wp_delete_file( $file );
		}
		@rmdir( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
	}

	// ---------------------------------------------------------------------
	// Store / delete
	// ---------------------------------------------------------------------

	/**
	 * Store MP3 bytes for a post. Returns meta fragments.
	 *
	 * @param string $mp3 Raw MP3 bytes.
	 * @return array{file:string,hmac:string,encrypted:bool,bytes:int}|\WP_Error
	 */
	public static function store( string $mp3 ) {
		$name     = bin2hex( random_bytes( 16 ) ) . '.fra';
		$path     = self::base_dir() . '/' . $name;
		$relative = 'flowread-private/' . get_option( self::DIR_OPTION ) . '/' . $name;

		if ( self::can_encrypt() ) {
			$iv     = random_bytes( 16 );
			$cipher = openssl_encrypt( $mp3, 'aes-256-ctr', self::key(), OPENSSL_RAW_DATA, $iv );
			if ( false === $cipher ) {
				return new \WP_Error( 'flowread_encrypt', __( 'Could not encrypt the audio.', 'flowread' ) );
			}
			$payload   = self::MAGIC . $iv . $cipher;
			$hmac      = hash_hmac( 'sha256', $cipher, self::key() );
			$encrypted = true;
		} else {
			$payload   = $mp3;
			$hmac      = hash_hmac( 'sha256', $mp3, self::key() );
			$encrypted = false;
		}

		if ( false === file_put_contents( $path, $payload ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			return new \WP_Error( 'flowread_write', __( 'Could not save the audio file.', 'flowread' ) );
		}

		return [
			'file'      => $relative,
			'hmac'      => $hmac,
			'encrypted' => $encrypted,
			'bytes'     => strlen( $mp3 ),
		];
	}

	/**
	 * Absolute path of a stored file (validated to stay inside the private folder).
	 *
	 * @param string $relative Relative path from meta.
	 */
	public static function path( string $relative ): string {
		$uploads = wp_upload_dir( null, false );
		$path    = wp_normalize_path( trailingslashit( $uploads['basedir'] ) . ltrim( $relative, '/' ) );
		$root    = wp_normalize_path( trailingslashit( $uploads['basedir'] ) . 'flowread-private/' );

		return ( 0 === strpos( $path, $root ) && false === strpos( $relative, '..' ) ) ? $path : '';
	}

	/**
	 * Delete a stored file.
	 *
	 * @param array $meta Audio meta.
	 */
	public static function delete( array $meta ): void {
		if ( empty( $meta['file'] ) ) {
			return;
		}
		$path = self::path( (string) $meta['file'] );
		if ( $path && file_exists( $path ) ) {
			wp_delete_file( $path );
		}
	}

	// ---------------------------------------------------------------------
	// Signed URLs
	// ---------------------------------------------------------------------

	/**
	 * Signature for a post + expiry + file.
	 *
	 * @param int    $post_id Post ID.
	 * @param int    $expires Unix time.
	 * @param string $hmac    File HMAC.
	 */
	private static function signature( int $post_id, int $expires, string $hmac ): string {
		return substr( hash_hmac( 'sha256', $post_id . '|' . $expires . '|' . $hmac, self::key() ), 0, 40 );
	}

	/**
	 * Short-lived playback URL.
	 *
	 * @param int   $post_id Post ID.
	 * @param array $meta    Audio meta.
	 * @param int   $ttl     Seconds.
	 * @return array{url:string,expires:int}
	 */
	public static function signed_url( int $post_id, array $meta, int $ttl ): array {
		$expires = time() + max( 300, $ttl );
		$url     = add_query_arg(
			[
				'action' => 'flowread_audio',
				'p'      => $post_id,
				'e'      => $expires,
				's'      => self::signature( $post_id, $expires, (string) $meta['hmac'] ),
			],
			admin_url( 'admin-ajax.php' )
		);

		return [ 'url' => $url, 'expires' => $expires ];
	}

	// ---------------------------------------------------------------------
	// Streaming
	// ---------------------------------------------------------------------

	/**
	 * admin-ajax handler: validate the signed URL and stream the audio.
	 */
	public static function handle_stream(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- authorised by HMAC signature.
		$post_id = isset( $_GET['p'] ) ? absint( $_GET['p'] ) : 0;
		$expires = isset( $_GET['e'] ) ? absint( $_GET['e'] ) : 0;
		$sig     = isset( $_GET['s'] ) ? preg_replace( '/[^a-f0-9]/', '', (string) wp_unslash( $_GET['s'] ) ) : '';
		// phpcs:enable

		$meta = $post_id ? Audio::get( $post_id ) : null;

		if ( ! $meta || $expires < time() || ! hash_equals( self::signature( $post_id, $expires, (string) $meta['hmac'] ), (string) $sig ) ) {
			self::deny( 403 );
		}

		$settings = VoiceNarrator::get_option();
		if ( ! empty( $settings['block_other_sites'] ) && self::is_cross_site() ) {
			self::deny( 403 );
		}

		$path = self::path( (string) $meta['file'] );
		if ( ! $path || ! is_readable( $path ) ) {
			self::deny( 404 );
		}

		self::stream( $path, $meta, $expires );
	}

	/**
	 * Is the request coming from another site (hot-linking)?
	 */
	private static function is_cross_site(): bool {
		$site = wp_parse_url( home_url(), PHP_URL_HOST );

		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- compared only.
		$fetch_site = isset( $_SERVER['HTTP_SEC_FETCH_SITE'] ) ? strtolower( (string) wp_unslash( $_SERVER['HTTP_SEC_FETCH_SITE'] ) ) : '';
		if ( 'cross-site' === $fetch_site ) {
			return true;
		}

		$referer = isset( $_SERVER['HTTP_REFERER'] ) ? (string) wp_unslash( $_SERVER['HTTP_REFERER'] ) : '';
		// phpcs:enable
		if ( '' === $referer ) {
			return false; // Privacy browsers strip it; the signature still protects us.
		}

		$host  = wp_parse_url( $referer, PHP_URL_HOST );
		$admin = wp_parse_url( admin_url(), PHP_URL_HOST );
		return $host && $host !== $site && $host !== $admin;
	}

	/**
	 * Send an error and stop.
	 *
	 * @param int $status HTTP status.
	 */
	private static function deny( int $status ): void {
		status_header( $status );
		nocache_headers();
		exit;
	}

	/**
	 * Stream (part of) the file with Range support.
	 *
	 * @param string $path    Absolute path.
	 * @param array  $meta    Audio meta.
	 * @param int    $expires Link expiry.
	 */
	private static function stream( string $path, array $meta, int $expires ): void {
		$encrypted = ! empty( $meta['encrypted'] );
		$offset    = $encrypted ? self::HEADER_LEN : 0;
		$size      = (int) filesize( $path ) - $offset;

		$start = 0;
		$end   = $size - 1;
		$code  = 200;

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- parsed strictly below.
		$range = isset( $_SERVER['HTTP_RANGE'] ) ? (string) wp_unslash( $_SERVER['HTTP_RANGE'] ) : '';
		if ( preg_match( '/^bytes=(\d*)-(\d*)$/', trim( $range ), $m ) ) {
			if ( '' === $m[1] && '' !== $m[2] ) {
				$start = max( 0, $size - (int) $m[2] );
			} else {
				$start = (int) $m[1];
				if ( '' !== $m[2] ) {
					$end = min( (int) $m[2], $size - 1 );
				}
			}
			if ( $start > $end || $start >= $size ) {
				status_header( 416 );
				header( 'Content-Range: bytes */' . $size );
				exit;
			}
			$code = 206;
		}

		// Clean any output buffers so binary data is not corrupted.
		while ( ob_get_level() > 0 ) {
			ob_end_clean();
		}

		status_header( $code );
		header( 'Content-Type: audio/mpeg' );
		header( 'Accept-Ranges: bytes' );
		header( 'Content-Length: ' . ( $end - $start + 1 ) );
		header( 'Content-Disposition: inline' );
		header( 'Cache-Control: private, max-age=' . max( 0, $expires - time() ) );
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Cross-Origin-Resource-Policy: same-origin' );
		if ( 206 === $code ) {
			header( 'Content-Range: bytes ' . $start . '-' . $end . '/' . $size );
		}

		$handle = fopen( $path, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		if ( ! $handle ) {
			exit;
		}

		$iv  = '';
		$key = '';
		if ( $encrypted ) {
			$magic = fread( $handle, 4 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
			$iv    = (string) fread( $handle, 16 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
			$key   = self::key();
			if ( self::MAGIC !== $magic ) {
				fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
				exit;
			}
		}

		$block_size = 262144; // 256 KB, a multiple of 16.
		$position   = $start;

		while ( $position <= $end && ! connection_aborted() ) {
			// Align reads to 16-byte AES blocks.
			$aligned = $position - ( $position % 16 );
			$length  = min( $block_size, $end - $aligned + 1 );

			fseek( $handle, $offset + $aligned );
			$data = fread( $handle, $length ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
			if ( false === $data || '' === $data ) {
				break;
			}

			if ( $encrypted ) {
				$data = (string) openssl_decrypt( $data, 'aes-256-ctr', $key, OPENSSL_RAW_DATA, self::iv_add( $iv, intdiv( $aligned, 16 ) ) );
			}

			$chunk = substr( $data, $position - $aligned );
			echo $chunk; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- binary audio stream.
			flush();

			$position = $aligned + strlen( $data );
		}

		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}

	/**
	 * Add an integer to a 128-bit big-endian counter (CTR IV).
	 *
	 * @param string $iv 16 bytes.
	 * @param int    $n  Blocks to add.
	 */
	private static function iv_add( string $iv, int $n ): string {
		$bytes = array_values( unpack( 'C*', $iv ) );
		for ( $i = 15; $i >= 0 && $n > 0; $i-- ) {
			$sum         = $bytes[ $i ] + ( $n & 0xff );
			$bytes[ $i ] = $sum & 0xff;
			$n           = ( $n >> 8 ) + ( $sum >> 8 );
		}
		return pack( 'C*', ...$bytes );
	}

	/**
	 * Verify integrity of a stored file.
	 *
	 * @param array $meta Audio meta.
	 */
	public static function verify( array $meta ): bool {
		$path = self::path( (string) ( $meta['file'] ?? '' ) );
		if ( ! $path || ! is_readable( $path ) ) {
			return false;
		}
		$data = (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$body = ! empty( $meta['encrypted'] ) ? substr( $data, self::HEADER_LEN ) : $data;
		return hash_equals( (string) $meta['hmac'], hash_hmac( 'sha256', $body, self::key() ) );
	}
}
