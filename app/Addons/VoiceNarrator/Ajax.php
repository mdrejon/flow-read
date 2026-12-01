<?php
/**
 * Ajax – TTS generation and audio file management.
 *
 * @package FlowRead\Addons\VoiceNarrator
 */

namespace FlowRead\Addons\VoiceNarrator;

use FlowRead\Addons\VoiceNarrator\Engines\StreamElementsEngine;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Ajax {

	/**
	 * Generate voice audio for a post via StreamElements TTS.
	 * Saves the resulting MP3 to uploads/flowread-voice/post-{id}/ and
	 * updates post meta with the URL, file path, size and timestamp.
	 */
	public function generate_voice(): void {
		check_ajax_referer( 'flowread_voice_meta', 'nonce' );

		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( [ 'message' => __( 'Insufficient permissions.', 'flowread' ) ] );
		}

		$post_id = absint( $_POST['post_id'] ?? 0 );
		$post    = $post_id ? get_post( $post_id ) : null;

		if ( ! $post ) {
			wp_send_json_error( [ 'message' => __( 'Invalid post ID.', 'flowread' ) ] );
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error( [ 'message' => __( 'You cannot edit this post.', 'flowread' ) ] );
		}

		// ── Resolve text ────────────────────────────────────────────────────
		$custom_text = sanitize_textarea_field( wp_unslash( $_POST['custom_text'] ?? '' ) );
		if ( '' !== $custom_text ) {
			$text = $custom_text;
		} else {
			$raw  = apply_filters( 'the_content', $post->post_content );
			$text = wp_strip_all_tags( $raw );
			$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			$text = preg_replace( '/\s+/', ' ', $text );
			$text = trim( $text );
		}

		if ( '' === $text ) {
			wp_send_json_error( [ 'message' => __( 'No text to convert. Add content to the post first.', 'flowread' ) ] );
		}

		// ── Synthesize ──────────────────────────────────────────────────────
		$opts = VoiceNarrator::get_option();

		// JS sends language + gender detected from the selected browser voice.
		// Falls back to plugin settings defaults when not provided.
		$voice  = sanitize_text_field( $_POST['voice']    ?? '' );
		$lang   = sanitize_text_field( $_POST['language'] ?? '' );
		$gender = sanitize_text_field( $_POST['gender']   ?? '' );

		$valid_langs   = [ 'en', 'en-gb', 'en-au', 'fr', 'de', 'es', 'it', 'pt', 'pt-br', 'nl', 'pl', 'ru', 'ja', 'ko', 'zh-cn', 'ar', 'hi', 'tr', 'sv' ];
		$valid_genders = [ 'female', 'male' ];

		$resolved_lang   = in_array( $lang,   $valid_langs,   true ) ? $lang   : $opts['language'];
		$resolved_gender = in_array( $gender, $valid_genders, true ) ? $gender : $opts['voice_gender'];

		$engine = new StreamElementsEngine();
		$result = $engine->synthesize( $text, [
			'voice_id' => $voice ?: null,
			'language' => $resolved_lang,
			'voice'    => $resolved_gender,
		] );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( [ 'message' => $result->get_error_message() ] );
		}

		// ── Delete old file ─────────────────────────────────────────────────
		$old_file = get_post_meta( $post_id, VoiceNarrator::META_FILE, true );
		if ( $old_file && file_exists( $old_file ) ) {
			@unlink( $old_file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}

		// ── Move to uploads ─────────────────────────────────────────────────
		$upload = $this->move_to_uploads( $result, $post_id );
		@unlink( $result ); // phpcs:ignore WordPress.PHP.NoSilencedErrors — clean temp

		if ( is_wp_error( $upload ) ) {
			wp_send_json_error( [ 'message' => $upload->get_error_message() ] );
		}

		// ── Persist meta ────────────────────────────────────────────────────
		update_post_meta( $post_id, VoiceNarrator::META_URL,       $upload['url'] );
		update_post_meta( $post_id, VoiceNarrator::META_FILE,      $upload['file'] );
		update_post_meta( $post_id, VoiceNarrator::META_GENERATED, time() );
		update_post_meta( $post_id, VoiceNarrator::META_SIZE,      $upload['size'] );
		update_post_meta( $post_id, VoiceNarrator::META_VOICE,     $voice );

		wp_send_json_success( [
			'url'      => $upload['url'],
			'size'     => size_format( $upload['size'] ),
			'filename' => basename( $upload['file'] ),
		] );
	}

	/**
	 * Delete the generated audio for a post.
	 */
	public function delete_voice(): void {
		check_ajax_referer( 'flowread_voice_meta', 'nonce' );

		$post_id = absint( $_POST['post_id'] ?? 0 );
		if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error( [ 'message' => __( 'Insufficient permissions.', 'flowread' ) ] );
		}

		$file = get_post_meta( $post_id, VoiceNarrator::META_FILE, true );
		if ( $file && file_exists( $file ) ) {
			@unlink( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}

		$meta_keys = [
			VoiceNarrator::META_URL,
			VoiceNarrator::META_FILE,
			VoiceNarrator::META_GENERATED,
			VoiceNarrator::META_SIZE,
			VoiceNarrator::META_VOICE,
		];
		foreach ( $meta_keys as $key ) {
			delete_post_meta( $post_id, $key );
		}

		wp_send_json_success( [ 'message' => __( 'Audio deleted.', 'flowread' ) ] );
	}

	// ── Private ───────────────────────────────────────────────────────────────

	/**
	 * Move the temp MP3 file into the plugin's uploads sub-directory.
	 *
	 * @param string $tmp     Absolute path to the temp file.
	 * @param int    $post_id Target post ID.
	 * @return array|\WP_Error { file, url, size } on success.
	 */
	private function move_to_uploads( string $tmp, int $post_id ) {
		$upload_dir = wp_upload_dir();
		$sub        = 'flowread-voice/post-' . $post_id;
		$target_dir = $upload_dir['basedir'] . '/' . $sub;

		if ( ! wp_mkdir_p( $target_dir ) ) {
			return new \WP_Error( 'mkdir_failed', __( 'Could not create upload directory.', 'flowread' ) );
		}

		// Prevent directory listing
		$index = $target_dir . '/index.html';
		if ( ! file_exists( $index ) ) {
			file_put_contents( $index, '' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}

		// Remove previous MP3s for this post
		$old_files = glob( $target_dir . '/*.mp3' );
		if ( $old_files ) {
			foreach ( $old_files as $old ) {
				@unlink( $old ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
			}
		}

		$filename = 'voice-' . time() . '.mp3';
		$target   = $target_dir . '/' . $filename;

		// rename() may fail cross-device; fall back to copy+unlink
		if ( ! @rename( $tmp, $target ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
			if ( ! copy( $tmp, $target ) ) {
				return new \WP_Error( 'save_failed', __( 'Could not save the audio file.', 'flowread' ) );
			}
			@unlink( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}

		@chmod( $target, 0644 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors

		return [
			'file' => $target,
			'url'  => $upload_dir['baseurl'] . '/' . $sub . '/' . $filename,
			'size' => (int) filesize( $target ),
		];
	}
}
