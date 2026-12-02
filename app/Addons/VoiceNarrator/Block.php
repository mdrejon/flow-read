<?php
/**
 * Block – registers the flowread/voice-player Gutenberg block with server-side rendering.
 *
 * @package FlowRead\Addons\VoiceNarrator
 */

namespace FlowRead\Addons\VoiceNarrator;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Block {

	/**
	 * Register the block type and its frontend assets.
	 */
	public function register(): void {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}

		// Register frontend player assets so they can be enqueued on demand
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

		// Register the block — block.json supplies editorScript and attributes;
		// we override with a PHP render_callback for SSR.
		register_block_type(
			FLOWREAD_PLUGIN_DIR . 'blocks/voice-narrator',
			[
				'render_callback' => [ $this, 'render' ],
			]
		);
	}

	/**
	 * Server-side render callback.
	 *
	 * @param array    $attributes Block attributes.
	 * @param string   $content    Inner block content (unused).
	 * @param mixed    $block      WP_Block instance (available WP 5.9+).
	 * @return string  HTML markup.
	 */
	public function render( array $attributes, string $content = '', $block = null ): string {
		$is_editor_preview = defined( 'REST_REQUEST' ) && REST_REQUEST;

		if ( ! VoiceNarrator::is_enabled() ) {
			return $is_editor_preview
				? '<div class="flowread-vn-block-wrap"><div class="flowread-vn-player flowread-vn-no-audio"><p>'
					. esc_html__( 'Voice Narrator is turned off in FlowRead settings.', 'flowread' )
					. '</p></div></div>'
				: '';
		}

		// Resolve post ID from block context (requires usesContext: ["postId"] in block.json)
		$post_id = ( $block instanceof \WP_Block && ! empty( $block->context['postId'] ) )
			? (int) $block->context['postId']
			: (int) get_the_ID();

		// Use an explicit custom URL if provided, otherwise pull from post meta
		$audio_url = ! empty( $attributes['audioUrl'] )
			? esc_url_raw( $attributes['audioUrl'] )
			: (string) get_post_meta( $post_id, VoiceNarrator::META_URL, true );

		if ( ! $audio_url ) {
			// Only editors (block preview) see the hint; visitors see nothing.
			if ( ! $is_editor_preview ) {
				return '';
			}
			return '<div class="flowread-vn-block-wrap">'
				. '<div class="flowread-vn-player flowread-vn-no-audio">'
				. '<p>' . esc_html__( 'No audio has been generated for this post yet.', 'flowread' ) . '</p>'
				. '</div></div>';
		}

		// Enqueue the player assets when a valid player is rendered
		wp_enqueue_style( 'flowread-voice-player' );
		wp_enqueue_script( 'flowread-voice-player' );

		$opts      = VoiceNarrator::get_option();
		$label     = esc_html( $attributes['label'] ?? __( 'Listen to this article', 'flowread' ) );
		$show_dl   = ! empty( $attributes['showDownload'] );
		$accent    = esc_attr( $opts['accent_color'] ?? '#0073aa' );

		ob_start();
		?>
		<div class="flowread-vn-block-wrap">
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
					<?php if ( $show_dl ) : ?>
						<a href="<?php echo esc_url( $audio_url ); ?>" download
							class="flowread-vn-download-btn"
							title="<?php esc_attr_e( 'Download audio', 'flowread' ); ?>">&#8595;</a>
					<?php endif; ?>
				</div>
				<audio class="flowread-vn-audio-source"
					src="<?php echo esc_url( $audio_url ); ?>"
					preload="metadata"></audio>
			</div>
		</div>
		<?php
		return ob_get_clean();
	}
}
