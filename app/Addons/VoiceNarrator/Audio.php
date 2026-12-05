<?php
/**
 * Audio – the stored narration record of a post (post meta `_flowread_voice`).
 *
 * @package FlowRead\Addons\VoiceNarrator
 * @since   1.1.0
 */

namespace FlowRead\Addons\VoiceNarrator;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Audio {

	const META = '_flowread_voice';

	/**
	 * Audio record of a post, or null. Migrates legacy (public MP3) audio on first access.
	 *
	 * @param int $post_id Post ID.
	 * @return array|null
	 */
	public static function get( int $post_id ): ?array {
		$meta = get_post_meta( $post_id, self::META, true );
		if ( is_array( $meta ) && ! empty( $meta['file'] ) && ! empty( $meta['hmac'] ) ) {
			return $meta;
		}

		return self::migrate_legacy( $post_id );
	}

	/**
	 * Save a new audio record (replacing and deleting the previous file).
	 *
	 * @param int   $post_id Post ID.
	 * @param array $record  Record.
	 */
	public static function save( int $post_id, array $record ): void {
		$old = get_post_meta( $post_id, self::META, true );
		if ( is_array( $old ) && ! empty( $old['file'] ) && ( $old['file'] ?? '' ) !== ( $record['file'] ?? '' ) ) {
			AudioVault::delete( $old );
		}
		$record['v'] = 1;
		update_post_meta( $post_id, self::META, $record );
	}

	/**
	 * Delete a post's audio (file + meta).
	 *
	 * @param int $post_id Post ID.
	 */
	public static function delete( int $post_id ): void {
		$meta = get_post_meta( $post_id, self::META, true );
		if ( is_array( $meta ) ) {
			AudioVault::delete( $meta );
		}
		delete_post_meta( $post_id, self::META );
		self::delete_legacy( $post_id );
	}

	/**
	 * Hash of the narratable text (detects content changes).
	 *
	 * @param string $text Extracted text.
	 */
	public static function text_hash( string $text ): string {
		return md5( $text );
	}

	/**
	 * Has the content changed since the audio was generated?
	 *
	 * @param \WP_Post $post Post.
	 * @param array    $meta Audio meta.
	 */
	public static function is_outdated( \WP_Post $post, array $meta ): bool {
		if ( empty( $meta['text_hash'] ) ) {
			return false; // Legacy audio: unknown.
		}
		return self::text_hash( TextExtractor::from_post( $post ) ) !== $meta['text_hash'];
	}

	/**
	 * Human duration "6:42".
	 *
	 * @param float $seconds Seconds.
	 */
	public static function format_duration( float $seconds ): string {
		$seconds = (int) round( $seconds );
		return floor( $seconds / 60 ) . ':' . str_pad( (string) ( $seconds % 60 ), 2, '0', STR_PAD_LEFT );
	}

	// ---------------------------------------------------------------------
	// Legacy (pre-1.1 development builds stored a public MP3)
	// ---------------------------------------------------------------------

	/**
	 * Move a legacy public MP3 into the encrypted vault.
	 *
	 * @param int $post_id Post ID.
	 * @return array|null
	 */
	private static function migrate_legacy( int $post_id ): ?array {
		$file = get_post_meta( $post_id, VoiceNarrator::META_FILE, true );
		if ( ! $file || ! is_string( $file ) || ! file_exists( $file ) || ! is_readable( $file ) ) {
			return null;
		}

		$uploads = wp_upload_dir( null, false );
		$allowed = wp_normalize_path( trailingslashit( $uploads['basedir'] ) . 'flowread-voice/' );
		if ( 0 !== strpos( wp_normalize_path( $file ), $allowed ) ) {
			return null;
		}

		$stored = AudioVault::store( (string) file_get_contents( $file ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( is_wp_error( $stored ) ) {
			return null;
		}

		$record = array_merge(
			$stored,
			[
				'engine'       => 'legacy',
				'voice'        => (string) get_post_meta( $post_id, VoiceNarrator::META_VOICE, true ),
				'voice_name'   => '',
				'gender'       => '',
				'lang'         => '',
				'duration'     => 0,
				'chars'        => 0,
				'text_hash'    => '',
				'generated_at' => (int) get_post_meta( $post_id, VoiceNarrator::META_GENERATED, true ),
				'generated_by' => 0,
			]
		);

		self::save( $post_id, $record );
		wp_delete_file( $file );
		self::delete_legacy( $post_id );

		return get_post_meta( $post_id, self::META, true );
	}

	/**
	 * Remove legacy meta keys.
	 *
	 * @param int $post_id Post ID.
	 */
	private static function delete_legacy( int $post_id ): void {
		foreach ( [ VoiceNarrator::META_URL, VoiceNarrator::META_FILE, VoiceNarrator::META_GENERATED, VoiceNarrator::META_SIZE, VoiceNarrator::META_VOICE ] as $key ) {
			delete_post_meta( $post_id, $key );
		}
	}
}
