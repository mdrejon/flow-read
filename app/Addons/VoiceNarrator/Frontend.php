<?php
/**
 * Frontend – player assets, auto-insert and shortcodes.
 *
 * @package FlowRead\Addons\VoiceNarrator
 */

namespace FlowRead\Addons\VoiceNarrator;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Frontend {

	/**
	 * Register (not enqueue) player assets so shortcodes/blocks can load them anywhere.
	 */
	public function register_assets(): void {
		wp_register_style(
			'flowread-voice-player',
			FLOWREAD_PLUGIN_URL . 'assets/app/css/voice-narrator-player.css',
			[],
			FLOWREAD_VERSION
		);

		wp_register_script(
			'flowread-voice-player',
			FLOWREAD_PLUGIN_URL . 'assets/app/js/voice-narrator-player.js',
			[],
			FLOWREAD_VERSION,
			true
		);

		$opts = VoiceNarrator::get_option();

		wp_localize_script(
			'flowread-voice-player',
			'flowreadVoice',
			[
				'rest'     => esc_url_raw( rest_url( RestController::NS . '/voice/' ) ),
				'nonce'    => is_user_logged_in() ? wp_create_nonce( 'wp_rest' ) : '',
				'remember' => ! empty( $opts['remember_position'] ),
				'sticky'   => ! empty( $opts['sticky_player'] ),
				'speeds'   => [ 0.75, 1, 1.25, 1.5, 2 ],
				'i18n'     => [
					'play'      => __( 'Play', 'flowread' ),
					'pause'     => __( 'Pause', 'flowread' ),
					'error'     => __( 'Audio could not be played. Please try again.', 'flowread' ),
					'noVoice'   => __( 'Your device has no voice for this language.', 'flowread' ),
					'noSpeech'  => __( 'Your browser cannot read text aloud.', 'flowread' ),
					'close'     => __( 'Close player', 'flowread' ),
					'nowPlaying' => __( 'Now playing', 'flowread' ),
				],
			]
		);
	}

	/**
	 * Enqueue on singular pages where the player will auto-insert.
	 */
	public function enqueue_assets(): void {
		if ( ! $this->should_display() ) {
			return;
		}
		$post = get_post();
		if ( $post && ( Audio::get( $post->ID ) || 'device' === VoiceNarrator::get_option( 'fallback' ) ) ) {
			wp_enqueue_style( 'flowread-voice-player' );
			wp_enqueue_script( 'flowread-voice-player' );
		}
	}

	/**
	 * Register shortcodes — the current name and the legacy one.
	 */
	public function register_shortcode(): void {
		add_shortcode( 'flowread_voice_player', [ $this, 'render_shortcode' ] );
		add_shortcode( 'flowread_voicecraft', [ $this, 'render_shortcode' ] ); // Backward compat.
	}

	/**
	 * Auto-insert the player before/after the post content.
	 *
	 * @param string $content Post content.
	 * @return string
	 */
	public function auto_inject( $content ) {
		if ( ! $this->should_display() || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}

		$position = VoiceNarrator::get_option( 'position' );
		if ( 'manual' === $position ) {
			return $content;
		}

		$post = get_post();
		if ( ! $post ) {
			return $content;
		}

		// Don't add a second player when the editor placed one manually.
		if ( has_shortcode( $post->post_content, 'flowread_voice_player' ) || has_shortcode( $post->post_content, 'flowread_voicecraft' ) || has_block( 'flowread/voice-player', $post ) ) {
			return $content;
		}

		$player = Player::render( $post );
		if ( '' === $player ) {
			return $content;
		}

		return 'before_content' === $position ? $player . $content : $content . $player;
	}

	/**
	 * [flowread_voice_player skin="bar" label="Listen"]
	 *
	 * @param array|string $atts Attributes.
	 * @return string
	 */
	public function render_shortcode( $atts = [] ): string {
		if ( ! VoiceNarrator::is_enabled() ) {
			return '';
		}

		$atts = shortcode_atts( [ 'skin' => '', 'label' => '' ], (array) $atts, 'flowread_voice_player' );
		$post = get_post();
		if ( ! $post ) {
			return '';
		}

		$html = Player::render( $post, [ 'skin' => sanitize_key( $atts['skin'] ), 'label' => sanitize_text_field( $atts['label'] ) ] );
		if ( '' !== $html ) {
			wp_enqueue_style( 'flowread-voice-player' );
			wp_enqueue_script( 'flowread-voice-player' );
		}
		return $html;
	}

	/**
	 * True on a singular post of an enabled post type with the addon on.
	 */
	private function should_display(): bool {
		if ( ! VoiceNarrator::is_enabled() || is_admin() || is_feed() || ! is_singular() ) {
			return false;
		}

		$post_types = (array) VoiceNarrator::get_option( 'post_types' );
		return ! empty( $post_types ) && is_singular( $post_types );
	}
}
