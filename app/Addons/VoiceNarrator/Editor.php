<?php
/**
 * Editor – Voice Narrator panel in the block editor (document sidebar) and the
 * classic editor (meta box). Both use the same JS controller.
 *
 * @package FlowRead\Addons\VoiceNarrator
 * @since   1.1.0
 */

namespace FlowRead\Addons\VoiceNarrator;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Editor {

	/**
	 * Hook up.
	 */
	public function __construct() {
		add_action( 'enqueue_block_editor_assets', [ $this, 'enqueue_block_editor' ] );
		add_action( 'add_meta_boxes', [ $this, 'register_meta_box' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_classic' ] );
	}

	/**
	 * Is the post type enabled for narration?
	 *
	 * @param string $post_type Post type.
	 */
	public static function enabled_for( string $post_type ): bool {
		return VoiceNarrator::is_enabled() && in_array( $post_type, (array) VoiceNarrator::get_option( 'post_types' ), true );
	}

	/**
	 * Block editor.
	 */
	public function enqueue_block_editor(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! $screen->post_type || ! self::enabled_for( $screen->post_type ) ) {
			return;
		}
		$this->enqueue( true );
	}

	/**
	 * Classic editor meta box (hidden in the block editor, which uses the sidebar panel).
	 */
	public function register_meta_box(): void {
		foreach ( (array) VoiceNarrator::get_option( 'post_types' ) as $post_type ) {
			if ( ! self::enabled_for( $post_type ) ) {
				continue;
			}
			add_meta_box(
				'flowread-voice',
				__( 'Voice Narrator', 'flowread' ),
				[ $this, 'render_meta_box' ],
				$post_type,
				'side',
				'high',
				[ '__back_compat_meta_box' => true ]
			);
		}
	}

	/**
	 * Meta box container (rendered by JS).
	 *
	 * @param \WP_Post $post Post.
	 */
	public function render_meta_box( \WP_Post $post ): void {
		echo '<div class="frvn-editor-root" data-frvn-editor data-post="' . esc_attr( $post->ID ) . '"><p>' . esc_html__( 'Loading…', 'flowread' ) . '</p></div>';
	}

	/**
	 * Classic editor assets.
	 *
	 * @param string $hook Admin page hook.
	 */
	public function enqueue_classic( string $hook ): void {
		if ( ! in_array( $hook, [ 'post.php', 'post-new.php' ], true ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || $screen->is_block_editor() || ! self::enabled_for( (string) $screen->post_type ) ) {
			return;
		}
		$this->enqueue( false );
	}

	/**
	 * Enqueue the editor controller.
	 *
	 * @param bool $block_editor Block editor context.
	 */
	private function enqueue( bool $block_editor ): void {
		$deps = [ 'wp-element', 'wp-components', 'wp-api-fetch', 'wp-data', 'wp-i18n', self::register_client() ];
		if ( $block_editor ) {
			$deps = array_merge( $deps, [ 'wp-plugins', 'wp-edit-post', 'wp-editor' ] );
		}

		wp_enqueue_style( 'wp-components' );
		wp_enqueue_style(
			'flowread-voice-editor',
			FLOWREAD_PLUGIN_URL . 'assets/admin/css/voice-narrator-editor.css',
			[ 'wp-components' ],
			FLOWREAD_VERSION
		);
		wp_enqueue_script(
			'flowread-voice-editor',
			FLOWREAD_PLUGIN_URL . 'assets/admin/js/voice-narrator-editor.js',
			$deps,
			FLOWREAD_VERSION,
			true
		);

		global $post;

		wp_localize_script(
			'flowread-voice-editor',
			'flowreadVoiceEditor',
			array_merge(
				self::studio_config(),
				[
					'postId'      => $post ? (int) $post->ID : 0,
					'blockEditor' => $block_editor,
					'settingsUrl' => admin_url( 'admin.php?page=flowread-settings&tab=voice_narrator' ),
					'brandIcon'   => \FlowRead\Admin\Admin::brand_icon_url(),
				]
			)
		);
	}

	/**
	 * Register the shared studio voice client (worker pool, voice loading).
	 *
	 * @return string Script handle.
	 */
	public static function register_client(): string {
		$handle = 'flowread-voice-client';
		if ( ! wp_script_is( $handle, 'registered' ) ) {
			wp_register_script(
				$handle,
				FLOWREAD_PLUGIN_URL . 'assets/admin/js/voice-studio-client.js',
				[ 'wp-api-fetch', 'wp-i18n' ],
				FLOWREAD_VERSION,
				true
			);
		}
		return $handle;
	}

	/**
	 * Shared config for anything that runs the studio voice (editor panel, settings test).
	 *
	 * @return array
	 */
	public static function studio_config(): array {
		$base = FLOWREAD_PLUGIN_URL . 'assets/voice-studio/';
		return [
			'installPath' => '/flowread/v1/voice/library',
			// File time in the version so browsers never keep an old worker after an update.
			'worker'      => $base . 'studio-worker.js?ver=' . FLOWREAD_VERSION . '.' . (int) @filemtime( FLOWREAD_PLUGIN_DIR . 'assets/voice-studio/studio-worker.js' ),
			'paths'       => [
				'ort'           => $base . 'ort/',
				'phonemizeWasm' => $base . 'piper/piper_phonemize.wasm',
				'phonemizeData' => $base . 'piper/piper_phonemize.data',
			],
			'kbps'        => 48,
			'part'        => 1048576,
		];
	}
}
