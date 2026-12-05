<?php
/**
 * Block – registers the flowread/voice-player block (server-side rendered).
 *
 * @package FlowRead\Addons\VoiceNarrator
 */

namespace FlowRead\Addons\VoiceNarrator;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Block {

	/**
	 * Register the block type.
	 */
	public function register(): void {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}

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
	 * @param array  $attributes Block attributes.
	 * @param string $content    Inner content (unused).
	 * @param mixed  $block      WP_Block instance.
	 * @return string
	 */
	public function render( array $attributes, string $content = '', $block = null ): string {
		$is_editor_preview = defined( 'REST_REQUEST' ) && REST_REQUEST;

		if ( ! VoiceNarrator::is_enabled() ) {
			return $is_editor_preview ? $this->notice( __( 'Voice Narrator is turned off in FlowRead settings.', 'flowread' ) ) : '';
		}

		$post_id = ( $block instanceof \WP_Block && ! empty( $block->context['postId'] ) )
			? (int) $block->context['postId']
			: (int) get_the_ID();
		$post    = $post_id ? get_post( $post_id ) : null;

		if ( ! $post ) {
			return '';
		}

		$html = Player::render(
			$post,
			[
				'skin'  => sanitize_key( (string) ( $attributes['skin'] ?? '' ) ),
				'label' => sanitize_text_field( (string) ( $attributes['label'] ?? '' ) ),
			]
		);

		if ( '' === $html ) {
			return $is_editor_preview
				? $this->notice( __( 'No audio yet. Generate it in the "Voice Narrator" panel of the post settings.', 'flowread' ) )
				: '';
		}

		wp_enqueue_style( 'flowread-voice-player' );
		wp_enqueue_script( 'flowread-voice-player' );

		return '<div class="flowread-vn-block-wrap">' . $html . '</div>';
	}

	/**
	 * Editor-only hint.
	 *
	 * @param string $message Message.
	 */
	private function notice( string $message ): string {
		return '<div class="flowread-vn-block-wrap"><p style="margin:0;padding:12px 14px;border:1px dashed #c3c4c7;border-radius:8px;color:#50575e;font-size:13px;">' . esc_html( $message ) . '</p></div>';
	}
}
