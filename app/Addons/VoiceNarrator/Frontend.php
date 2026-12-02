<?php
/**
 * Frontend – auto-inject and shortcode rendering for the VoiceNarrator audio player.
 *
 * @package FlowRead\Addons\VoiceNarrator
 */

namespace FlowRead\Addons\VoiceNarrator;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Frontend {

	/**
	 * Enqueue the frontend player CSS + JS on eligible singular pages.
	 */
	public function enqueue_assets(): void {
		if ( ! $this->should_display() ) {
			return;
		}

		wp_enqueue_style(
			'flowread-voice-player',
			FLOWREAD_PLUGIN_URL . 'assets/app/css/voice-narrator-player.css',
			[],
			FLOWREAD_VERSION
		);

		wp_enqueue_script(
			'flowread-voice-player',
			FLOWREAD_PLUGIN_URL . 'assets/app/js/voice-narrator-player.js',
			[],
			FLOWREAD_VERSION,
			true
		);
	}

	/**
	 * Register shortcodes — supports both the new name and the legacy name.
	 */
	public function register_shortcode(): void {
		add_shortcode( 'flowread_voice_player', [ $this, 'render_shortcode' ] );
		add_shortcode( 'flowread_voicecraft',   [ $this, 'render_shortcode' ] ); // backward compat
	}

	/**
	 * Auto-inject the player before/after post content when audio is available.
	 *
	 * @param string $content Post content.
	 * @return string Modified content.
	 */
	public function auto_inject( string $content ): string {
		if ( ! $this->should_display() ) {
			return $content;
		}

		$position = VoiceNarrator::get_option( 'position' );
		if ( 'manual' === $position ) {
			return $content;
		}

		$audio_url = get_post_meta( get_the_ID(), VoiceNarrator::META_URL, true );
		if ( ! $audio_url ) {
			return $content;
		}

		$player = $this->get_player_html( (string) $audio_url );

		return 'after_content' === $position
			? $content . $player
			: $player . $content;
	}

	/**
	 * Shortcode handler – renders the player if audio exists for the current post.
	 *
	 * @param array|string $atts Shortcode attributes (unused).
	 * @return string HTML or empty string.
	 */
	public function render_shortcode( $atts = [] ): string {
		if ( ! VoiceNarrator::is_enabled() ) {
			return '';
		}

		$audio_url = get_post_meta( get_the_ID(), VoiceNarrator::META_URL, true );
		if ( ! $audio_url ) {
			return '';
		}

		// Enqueue assets here in case this shortcode appears outside an enqueued page
		wp_enqueue_style(
			'flowread-voice-player',
			FLOWREAD_PLUGIN_URL . 'assets/app/css/voice-narrator-player.css',
			[],
			FLOWREAD_VERSION
		);
		wp_enqueue_script(
			'flowread-voice-player',
			FLOWREAD_PLUGIN_URL . 'assets/app/js/voice-narrator-player.js',
			[],
			FLOWREAD_VERSION,
			true
		);

		return $this->get_player_html( (string) $audio_url );
	}

	// ── Private ───────────────────────────────────────────────────────────────

	/**
	 * True when the current request is a singular post of an enabled post type.
	 */
	private function should_display(): bool {
		if ( ! VoiceNarrator::is_enabled() || ! is_singular() ) {
			return false;
		}

		$post_types = (array) VoiceNarrator::get_option( 'post_types' );
		return ! empty( $post_types ) && is_singular( $post_types );
	}

	/**
	 * Build the HTML5 audio player markup.
	 *
	 * @param string $audio_url URL to the generated MP3.
	 * @return string HTML.
	 */
	private function get_player_html( string $audio_url ): string {
		$opts   = VoiceNarrator::get_option();
		$label  = esc_html( $opts['player_label'] ?: __( 'Listen to this article', 'flowread' ) );
		$accent = esc_attr( $opts['accent_color'] ?: '#0073aa' );

		ob_start();
		?>
		<div class="flowread-vn-player flowread-vn-player--minimal" style="--flowread-vn-accent:<?php echo $accent; ?>">
			<div class="flowread-vn-player__header">
				<span class="flowread-vn-player__icon" aria-hidden="true">&#127897;</span>
				<span class="flowread-vn-player__label"><?php echo $label; ?></span>
			</div>
			<div class="flowread-vn-player__controls">
				<button class="flowread-vn-play-btn" type="button"
					aria-label="<?php esc_attr_e( 'Play / Pause', 'flowread' ); ?>">
					<span class="flowread-vn-icon-play" aria-hidden="true">&#9654;</span>
					<span class="flowread-vn-icon-pause" aria-hidden="true" style="display:none">&#9646;&#9646;</span>
				</button>
				<div class="flowread-vn-progress-wrap">
					<div class="flowread-vn-progress-bar"
						role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0">
						<div class="flowread-vn-progress-fill"></div>
					</div>
					<div class="flowread-vn-time-wrap">
						<span class="flowread-vn-time-current">0:00</span>
						<span class="flowread-vn-time-sep"> / </span>
						<span class="flowread-vn-time-total">&#8211;:&#8211;&#8211;</span>
					</div>
				</div>
			</div>
			<audio class="flowread-vn-audio-source"
				src="<?php echo esc_url( $audio_url ); ?>"
				preload="metadata"></audio>
		</div>
		<?php
		return ob_get_clean();
	}
}
