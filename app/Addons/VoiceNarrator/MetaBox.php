<?php
/**
 * MetaBox – "FlowVoice – Generate Audio" sidebar panel in the post editor.
 *
 * @package FlowRead\Addons\VoiceNarrator
 */

namespace FlowRead\Addons\VoiceNarrator;

use FlowRead\Addons\VoiceNarrator\Engines\StreamElementsEngine;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MetaBox {

	/**
	 * Register the meta box for each enabled post type.
	 */
	public function register(): void {
		$post_types = (array) VoiceNarrator::get_option( 'post_types' );
		if ( empty( $post_types ) || ! VoiceNarrator::is_enabled() ) {
			return;
		}

		foreach ( $post_types as $pt ) {
			add_meta_box(
				'flowread_voice_generator',
				__( 'FlowVoice – Generate Audio', 'flowread' ),
				[ $this, 'render' ],
				sanitize_key( $pt ),
				'side',
				'high'
			);
		}
	}

	/**
	 * Enqueue meta box assets only on the post editor for enabled post types.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public function enqueue_assets( string $hook ): void {
		if ( ! in_array( $hook, [ 'post.php', 'post-new.php' ], true ) || ! VoiceNarrator::is_enabled() ) {
			return;
		}

		global $post;
		if ( ! $post ) {
			return;
		}

		$post_types = (array) VoiceNarrator::get_option( 'post_types' );
		if ( ! in_array( $post->post_type, $post_types, true ) ) {
			return;
		}

		wp_enqueue_style(
			'flowread-voice-admin',
			FLOWREAD_PLUGIN_URL . 'assets/app/css/voice-narrator-admin.css',
			[],
			FLOWREAD_VERSION
		);

		wp_enqueue_script(
			'flowread-voice-admin',
			FLOWREAD_PLUGIN_URL . 'assets/app/js/voice-narrator-admin.js',
			[ 'jquery' ],
			FLOWREAD_VERSION,
			true
		);

		// Resolve the default voice from settings so JS can pre-select it
		$opts          = VoiceNarrator::get_option();
		$engine        = new StreamElementsEngine();
		$all_voices    = $engine->get_voices();
		$default_voice = $this->resolve_default_voice( $opts, $all_voices );

		wp_localize_script( 'flowread-voice-admin', 'FlowReadVoice', [
			'ajaxUrl'       => admin_url( 'admin-ajax.php' ),
			'nonce'         => wp_create_nonce( 'flowread_voice_meta' ),
			'postId'        => $post->ID,
			'defaultVoice'  => $default_voice,
			'defaultLang'   => $opts['language'],
			'defaultGender' => $opts['voice_gender'],
			'i18n'          => [
				'generating'    => __( 'Generating…',             'flowread' ),
				'generate'      => __( 'Generate Audio',          'flowread' ),
				'deleteConfirm' => __( 'Delete this audio file?', 'flowread' ),
				'noAudio'       => __( 'No audio generated yet.', 'flowread' ),
			],
		] );
	}

	/**
	 * Render the meta box HTML.
	 *
	 * @param \WP_Post $post Current post.
	 */
	public function render( \WP_Post $post ): void {
		$url         = get_post_meta( $post->ID, VoiceNarrator::META_URL,       true );
		$generated   = get_post_meta( $post->ID, VoiceNarrator::META_GENERATED, true );
		$size        = get_post_meta( $post->ID, VoiceNarrator::META_SIZE,      true );
		$saved_voice = get_post_meta( $post->ID, VoiceNarrator::META_VOICE,     true );
		$opts        = VoiceNarrator::get_option();

		$engine  = new StreamElementsEngine();
		$voices  = $engine->get_voices();
		$grouped = [];
		foreach ( $voices as $v ) {
			$grouped[ $v['language'] ][] = $v;
		}

		$default_voice = $saved_voice ?: $this->resolve_default_voice( $opts, $voices );
		?>
		<div class="flowread-voice-metabox">

			<!-- Voice selector — populated by browser Web Speech API via JS -->
			<div class="fv-field">
				<label for="fv-voice-select"><?php esc_html_e( 'Voice', 'flowread' ); ?></label>
				<select id="fv-voice-select">
					<option value="" data-gender="<?php echo esc_attr( $opts['voice_gender'] ); ?>"
						data-lang="<?php echo esc_attr( $opts['language'] ); ?>">
						<?php esc_html_e( 'Loading browser voices…', 'flowread' ); ?>
					</option>
				</select>
				<p class="description" style="margin-top:3px;">
					<?php esc_html_e( 'Voices are loaded from your browser. Gender/language is detected automatically.', 'flowread' ); ?>
				</p>
			</div>

			<!-- Optional custom text -->
			<div class="fv-field">
				<label for="fv-custom-text">
					<?php esc_html_e( 'Custom Text', 'flowread' ); ?>
					<span class="fv-optional">(<?php esc_html_e( 'optional', 'flowread' ); ?>)</span>
				</label>
				<textarea id="fv-custom-text" rows="3"
					placeholder="<?php esc_attr_e( 'Leave blank to use post content', 'flowread' ); ?>"></textarea>
			</div>

			<!-- Generate button -->
			<button type="button" id="fv-generate-btn" class="button button-primary fv-full-width">
				<?php esc_html_e( 'Generate Audio', 'flowread' ); ?>
			</button>

			<!-- Progress indicator -->
			<div id="fv-progress" style="display:none;">
				<div class="fv-progress-bar"><div class="fv-progress-fill"></div></div>
				<p class="fv-status-text"><?php esc_html_e( 'Generating audio…', 'flowread' ); ?></p>
			</div>

			<!-- Inline error -->
			<p class="fv-error" id="fv-error" style="display:none;"></p>

			<!-- Result area — swapped by JS after generation -->
			<div id="fv-result" class="fv-result<?php echo $url ? ' fv-has-audio' : ''; ?>">
				<?php if ( $url ) : ?>
					<?php $this->render_player( $url, (int) $generated, (int) $size ); ?>
				<?php else : ?>
					<p class="fv-no-audio"><?php esc_html_e( 'No audio generated yet.', 'flowread' ); ?></p>
				<?php endif; ?>
			</div>

		</div>
		<?php
	}

	// ── Private ───────────────────────────────────────────────────────────────

	/**
	 * Output the audio player card (used for both initial render and AJAX injection).
	 */
	private function render_player( string $url, int $generated, int $size ): void {
		?>
		<div class="fv-audio-info">
			<span class="fv-badge">&#10003; <?php esc_html_e( 'Audio Ready', 'flowread' ); ?></span>
			<?php if ( $generated ) : ?>
				<span class="fv-meta"><?php echo esc_html( human_time_diff( $generated ) . ' ' . __( 'ago', 'flowread' ) ); ?></span>
			<?php endif; ?>
			<?php if ( $size ) : ?>
				<span class="fv-meta"><?php echo esc_html( size_format( $size ) ); ?></span>
			<?php endif; ?>
		</div>
		<audio controls src="<?php echo esc_url( $url ); ?>" style="width:100%;margin:8px 0 4px;border-radius:4px;"></audio>
		<button type="button" id="fv-delete-btn" class="button fv-delete-btn">
			<?php esc_html_e( 'Delete Audio', 'flowread' ); ?>
		</button>
		<?php
	}

	/**
	 * Return the voice ID that matches the saved language + gender settings.
	 *
	 * @param array $opts   Plugin options.
	 * @param array $voices All available voices.
	 */
	private function resolve_default_voice( array $opts, array $voices ): string {
		foreach ( $voices as $v ) {
			if ( $v['language'] === $opts['language'] && $v['gender'] === $opts['voice_gender'] ) {
				return $v['id'];
			}
		}
		// Fallback to first voice
		return $voices[0]['id'] ?? '';
	}
}
