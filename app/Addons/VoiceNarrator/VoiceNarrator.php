<?php
/**
 * VoiceCraft – Server-side Text to Voice with MP3 storage
 *
 * @package FlowRead\Addons\VoiceNarrator
 */

namespace FlowRead\Addons\VoiceNarrator;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class VoiceNarrator {

	const OPTION_KEY     = 'flowread_voicecraft';

	// Post meta keys
	const META_URL       = '_flowread_voice_url';
	const META_FILE      = '_flowread_voice_file';
	const META_GENERATED = '_flowread_voice_generated';
	const META_SIZE      = '_flowread_voice_size';
	const META_VOICE     = '_flowread_voice_name';

	public function __construct() {
		// Settings tab
		add_filter( 'flowread_settings_tabs_menus',  [ $this, 'register_tab' ], 12 );
		add_filter( 'flowread_settings_tab_content', [ $this, 'render_settings_tab' ], 12, 2 );

		// Frontend player (auto-inject + shortcode)
		$frontend = new Frontend();
		add_action( 'wp_enqueue_scripts',    [ $frontend, 'enqueue_assets' ] );
		add_filter( 'the_content',           [ $frontend, 'auto_inject' ], 20 );
		add_action( 'init',                  [ $frontend, 'register_shortcode' ] );

		// Post editor meta box
		$metabox = new MetaBox();
		add_action( 'add_meta_boxes',        [ $metabox, 'register' ] );
		add_action( 'admin_enqueue_scripts', [ $metabox, 'enqueue_assets' ] );

		// Gutenberg block
		$block = new Block();
		add_action( 'init',                  [ $block, 'register' ], 15 );

		// AJAX handlers (admin only)
		$ajax = new Ajax();
		add_action( 'wp_ajax_flowread_generate_voice', [ $ajax, 'generate_voice' ] );
		add_action( 'wp_ajax_flowread_delete_voice',   [ $ajax, 'delete_voice' ] );
	}

	// ── Settings Tab ──────────────────────────────────────────────────────────

	public function register_tab( array $tabs ): array {
		$tabs['voice_narrator'] = __( 'VoiceCraft', 'flowread' );
		return $tabs;
	}

	public function render_settings_tab( string $content, string $tab ): string {
		if ( 'voice_narrator' !== $tab ) {
			return $content;
		}

		if (
			isset( $_POST['flowread_voicecraft_nonce'] ) &&
			wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['flowread_voicecraft_nonce'] ) ), 'flowread_voicecraft_save' )
		) {
			$this->save_settings();
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Settings saved successfully!', 'flowread' ) . '</p></div>';
		}

		$opts       = self::get_option();
		$post_types = get_post_types( [ 'public' => true ], 'objects' );

		$positions = [
			'after_content'  => __( 'After Content',               'flowread' ),
			'before_content' => __( 'Before Content',              'flowread' ),
			'manual'         => __( 'Manual (shortcode/block only)', 'flowread' ),
		];

		$languages = [
			'en'    => 'English (US)',
			'en-gb' => 'English (UK)',
			'en-au' => 'English (AU)',
			'fr'    => 'French',
			'de'    => 'German',
			'es'    => 'Spanish',
			'it'    => 'Italian',
			'pt'    => 'Portuguese',
			'pt-br' => 'Portuguese (Brazil)',
			'nl'    => 'Dutch',
			'pl'    => 'Polish',
			'ru'    => 'Russian',
			'ja'    => 'Japanese',
			'ko'    => 'Korean',
			'zh-cn' => 'Chinese (Simplified)',
			'ar'    => 'Arabic',
			'hi'    => 'Hindi',
			'tr'    => 'Turkish',
			'sv'    => 'Swedish',
		];
		?>
		<div class="flow-read-settings-wrap flowread-voicecraft-settings">
			<div class="flow-read-heading">
				<h2><?php esc_html_e( 'VoiceCraft – Text to Voice', 'flowread' ); ?></h2>
				<p><?php esc_html_e( 'Configure server-side text-to-speech generation. Audio is saved as MP3 in your uploads folder and played back using a lightweight player. Powered by StreamElements (Amazon Polly voices — no API key required).', 'flowread' ); ?></p>
			</div>

			<form method="post" action="">
				<?php wp_nonce_field( 'flowread_voicecraft_save', 'flowread_voicecraft_nonce' ); ?>

				<!-- Post Types -->
				<div class="setting-group flow-read-flex">
					<div class="setting-group-field" style="width:100%;">
						<label><?php esc_html_e( 'Apply to Post Types', 'flowread' ); ?></label>
						<div class="checkbox-group">
							<?php foreach ( $post_types as $pt ) :
								if ( 'attachment' === $pt->name ) continue; ?>
								<label>
									<input type="checkbox"
										name="flowread_voicecraft[post_types][]"
										value="<?php echo esc_attr( $pt->name ); ?>"
										<?php checked( in_array( $pt->name, (array) $opts['post_types'], true ) ); ?> />
									<?php echo esc_html( $pt->label ); ?>
								</label><br>
							<?php endforeach; ?>
						</div>
						<p class="description"><?php esc_html_e( 'Shows the "Generate Audio" meta box in the editor for these post types and enables auto-injection of the player.', 'flowread' ); ?></p>
					</div>
				</div>

				<!-- Language + Voice Gender -->
				<div class="setting-group flow-read-flex">
					<div class="setting-group-field" style="width:calc(50% - 8px);">
						<label for="flowread_vc_language"><?php esc_html_e( 'Default Language', 'flowread' ); ?></label>
						<select id="flowread_vc_language" name="flowread_voicecraft[language]">
							<?php foreach ( $languages as $code => $label ) : ?>
								<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $opts['language'], $code ); ?>>
									<?php echo esc_html( $label ); ?>
								</option>
							<?php endforeach; ?>
						</select>
						<p class="description"><?php esc_html_e( 'Pre-selected language in the Generate Audio meta box.', 'flowread' ); ?></p>
					</div>

					<div class="setting-group-field" style="width:calc(50% - 8px);">
						<label><?php esc_html_e( 'Default Voice Gender', 'flowread' ); ?></label>
						<div style="margin-top:6px;">
							<label style="display:inline-flex;align-items:center;gap:6px;margin-right:16px;font-weight:normal;">
								<input type="radio" name="flowread_voicecraft[voice_gender]" value="female" <?php checked( $opts['voice_gender'], 'female' ); ?> />
								<?php esc_html_e( 'Female', 'flowread' ); ?>
							</label>
							<label style="display:inline-flex;align-items:center;gap:6px;font-weight:normal;">
								<input type="radio" name="flowread_voicecraft[voice_gender]" value="male" <?php checked( $opts['voice_gender'], 'male' ); ?> />
								<?php esc_html_e( 'Male', 'flowread' ); ?>
							</label>
						</div>
						<p class="description"><?php esc_html_e( 'Default voice gender pre-selected in the post editor.', 'flowread' ); ?></p>
					</div>
				</div>

				<!-- Player Label + Position -->
				<div class="setting-group flow-read-flex">
					<div class="setting-group-field" style="width:calc(50% - 8px);">
						<label for="flowread_vc_label"><?php esc_html_e( 'Player Label', 'flowread' ); ?></label>
						<input type="text" id="flowread_vc_label"
							name="flowread_voicecraft[player_label]"
							value="<?php echo esc_attr( $opts['player_label'] ); ?>"
							placeholder="Listen to this article" />
						<p class="description"><?php esc_html_e( 'Heading text shown above the audio player on the frontend.', 'flowread' ); ?></p>
					</div>

					<div class="setting-group-field" style="width:calc(50% - 8px);">
						<label for="flowread_vc_position"><?php esc_html_e( 'Auto-inject Position', 'flowread' ); ?></label>
						<select id="flowread_vc_position" name="flowread_voicecraft[position]">
							<?php foreach ( $positions as $val => $lbl ) : ?>
								<option value="<?php echo esc_attr( $val ); ?>" <?php selected( $opts['position'], $val ); ?>>
									<?php echo esc_html( $lbl ); ?>
								</option>
							<?php endforeach; ?>
						</select>
						<p class="description"><?php esc_html_e( 'Auto-injects the player on posts that have generated audio.', 'flowread' ); ?></p>
					</div>
				</div>

				<!-- Accent Color -->
				<div class="setting-group flow-read-flex">
					<div class="setting-group-field" style="width:calc(33% - 16px);">
						<label for="flowread_vc_accent"><?php esc_html_e( 'Player Accent Color', 'flowread' ); ?></label>
						<input type="text" class="flowread-color-field" id="flowread_vc_accent"
							name="flowread_voicecraft[accent_color]"
							data-default-color="#0073aa"
							value="<?php echo esc_attr( $opts['accent_color'] ); ?>" />
						<p class="description"><?php esc_html_e( 'Color for the play button and progress bar.', 'flowread' ); ?></p>
					</div>
				</div>

				<!-- Usage Info -->
				<div class="setting-group flow-read-flex">
					<div class="setting-group-field" style="width:100%;">
						<label><?php esc_html_e( 'How to use', 'flowread' ); ?></label>
						<ul style="margin-left:1.2em;list-style:disc;color:#646970;font-size:13px;line-height:2.2;">
							<li><?php esc_html_e( 'Open any post of an enabled type and use the "FlowVoice – Generate Audio" sidebar panel to generate audio.', 'flowread' ); ?></li>
							<li><?php esc_html_e( 'Select a voice, click "Generate Audio". The MP3 is saved to your uploads folder automatically.', 'flowread' ); ?></li>
							<li><?php esc_html_e( 'Add the "FlowVoice Player" block (Media category) anywhere in your post content to display the player.', 'flowread' ); ?></li>
							<li><?php printf( esc_html__( 'Or use the shortcode: %s', 'flowread' ), '<code>[flowread_voice_player]</code>' ); ?></li>
							<li><?php esc_html_e( 'Set "Auto-inject Position" above to automatically show the player on all posts that have generated audio.', 'flowread' ); ?></li>
						</ul>
					</div>
				</div>

				<?php submit_button( __( 'Save Settings', 'flowread' ) ); ?>
			</form>
		</div>
		<?php

		return $content;
	}

	// ── Save ──────────────────────────────────────────────────────────────────

	private function save_settings(): void {
		if ( ! isset( $_POST['flowread_voicecraft'] ) ) {
			return;
		}

		$input  = $_POST['flowread_voicecraft']; // phpcs:ignore WordPress.Security.NonceVerification
		$clean  = [];
		$public = array_keys( get_post_types( [ 'public' => true ], 'names' ) );

		$clean['post_types'] = isset( $input['post_types'] )
			? array_values( array_intersect( array_map( 'sanitize_key', (array) $input['post_types'] ), $public ) )
			: [];

		$valid_langs = [ 'en', 'en-gb', 'en-au', 'fr', 'de', 'es', 'it', 'pt', 'pt-br', 'nl', 'pl', 'ru', 'ja', 'ko', 'zh-cn', 'ar', 'hi', 'tr', 'sv' ];
		$clean['language'] = in_array( $input['language'] ?? '', $valid_langs, true )
			? sanitize_text_field( $input['language'] )
			: 'en';

		$clean['voice_gender'] = in_array( $input['voice_gender'] ?? '', [ 'female', 'male' ], true )
			? $input['voice_gender']
			: 'female';

		$player_label          = sanitize_text_field( wp_unslash( $input['player_label'] ?? '' ) );
		$clean['player_label'] = $player_label ?: 'Listen to this article';

		$clean['position'] = in_array( $input['position'] ?? '', [ 'before_content', 'after_content', 'manual' ], true )
			? $input['position']
			: 'after_content';

		$clean['accent_color'] = ! empty( $input['accent_color'] )
			? sanitize_hex_color( wp_unslash( $input['accent_color'] ) ) ?? '#0073aa'
			: '#0073aa';

		update_option( self::OPTION_KEY, $clean );
	}

	// ── Static Helper ─────────────────────────────────────────────────────────

	/**
	 * Returns saved options merged with defaults.
	 * Pass $key to retrieve a single value.
	 *
	 * @param string $key Optional option key.
	 * @return mixed
	 */
	public static function get_option( string $key = '' ) {
		static $cache = null;

		if ( null === $cache ) {
			$defaults = [
				'post_types'   => [ 'post' ],
				'position'     => 'after_content',
				'language'     => 'en',
				'voice_gender' => 'female',
				'player_label' => 'Listen to this article',
				'accent_color' => '#0073aa',
			];
			$cache = array_merge( $defaults, (array) get_option( self::OPTION_KEY, [] ) );
		}

		if ( $key ) {
			return $cache[ $key ] ?? null;
		}
		return $cache;
	}
}
