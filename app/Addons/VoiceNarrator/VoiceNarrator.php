<?php
/**
 * Voice Narrator – free in-browser AI narration with encrypted, reusable audio.
 *
 * Option `flowread_voicecraft` (existing key; fields added over time, see get_option()).
 * Post meta: `_flowread_voice` (audio record, see Audio), `_flowread_voice_prefs` (editor choice).
 *
 * @package FlowRead\Addons\VoiceNarrator
 */

namespace FlowRead\Addons\VoiceNarrator;

use FlowRead\Admin\UI;
use FlowRead\Addons\ReadingProgressBar\ReadingProgressBar;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class VoiceNarrator {

	const OPTION_KEY = 'flowread_voicecraft';

	// Post meta keys.
	const META_PREFS = '_flowread_voice_prefs';

	// Legacy post meta keys (development builds before 1.1; migrated by Audio).
	const META_URL       = '_flowread_voice_url';
	const META_FILE      = '_flowread_voice_file';
	const META_GENERATED = '_flowread_voice_generated';
	const META_SIZE      = '_flowread_voice_size';
	const META_VOICE     = '_flowread_voice_name';

	public function __construct() {
		add_filter( 'flowread_admin_features', [ $this, 'register_feature' ], 13 );

		// Frontend player.
		$frontend = new Frontend();
		add_action( 'init', [ $frontend, 'register_assets' ] );
		add_action( 'init', [ $frontend, 'register_shortcode' ] );
		add_action( 'wp_enqueue_scripts', [ $frontend, 'enqueue_assets' ] );
		add_filter( 'the_content', [ $frontend, 'auto_inject' ], 20 );

		// Block.
		$block = new Block();
		add_action( 'init', [ $block, 'register' ], 15 );

		// REST API + secure streaming (admin-ajax is never page-cached).
		add_action( 'rest_api_init', [ new RestController(), 'register' ] );
		add_action( 'wp_ajax_flowread_audio', [ AudioVault::class, 'handle_stream' ] );
		add_action( 'wp_ajax_nopriv_flowread_audio', [ AudioVault::class, 'handle_stream' ] );

		// Editor panel + posts list column.
		if ( is_admin() ) {
			new Editor();
			new ListColumn();
			add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_settings_assets' ] );
		}

		// Cleanup.
		add_action( 'before_delete_post', [ $this, 'delete_post_audio' ] );
	}

	// ── Options ───────────────────────────────────────────────────────────────

	/**
	 * Defaults.
	 *
	 * @return array
	 */
	public static function defaults(): array {
		return [
			'post_types'          => [ 'post' ],
			'position'            => 'before_content',
			'fallback'            => 'hide', // Only generated studio audio by default.
			'language_mode'       => 'auto',
			'language'            => 'en',
			'voice_gender'        => 'female',
			'voices'              => [],
			'player_label'        => 'Listen to this article',
			'player_skin'         => 'card',
			'player_icon'         => 'headphones',
			'show_duration'       => 1,
			'accent_color'        => '#4f46e5',
			'bg_color'            => '#ffffff',
			'text_color'          => '#1e293b',
			'track_color'         => '#e2e8f0',
			'radius'              => 14,
			'shadow'              => 1,
			'theme_font'          => 1,
			'speed_control'       => 1,
			'skip_control'        => 1,
			'sticky_player'       => 1,
			'remember_position'   => 1,
			'token_ttl'           => 120,
			'block_other_sites'   => 1,
			'delete_on_uninstall' => 0,
		];
	}

	/**
	 * Saved options merged with defaults. Pass $key for a single value.
	 *
	 * @param string $key Optional key.
	 * @return mixed
	 */
	public static function get_option( string $key = '' ) {
		$saved   = get_option( self::OPTION_KEY, [] );
		$options = array_merge( self::defaults(), is_array( $saved ) ? $saved : [] );

		// Pre-1.1 language codes (en-gb, pt-br, zh-cn…) → base language.
		$options['language'] = strtolower( substr( (string) $options['language'], 0, 2 ) );

		if ( $key ) {
			return $options[ $key ] ?? null;
		}
		return $options;
	}

	/**
	 * Whether the feature is switched on.
	 */
	public static function is_enabled(): bool {
		$saved = get_option( self::OPTION_KEY, null );
		if ( ! is_array( $saved ) ) {
			return false;
		}
		return isset( $saved['enabled'] ) ? (bool) $saved['enabled'] : true;
	}

	/**
	 * Switch the feature on or off.
	 *
	 * @param bool $enabled State.
	 */
	public static function set_enabled( $enabled ): void {
		$saved            = get_option( self::OPTION_KEY, [] );
		$saved            = is_array( $saved ) ? $saved : [];
		$saved            = array_merge( self::defaults(), $saved );
		$saved['enabled'] = $enabled ? 1 : 0;
		update_option( self::OPTION_KEY, $saved );
	}

	// ── Admin app ─────────────────────────────────────────────────────────────

	/**
	 * Register this feature with the admin app.
	 *
	 * @param array $features Features.
	 * @return array
	 */
	public function register_feature( $features ) {
		$opts  = self::get_option();
		$query = new \WP_Query(
			[
				'post_type'      => 'any',
				'post_status'    => 'any',
				'meta_key'       => Audio::META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- dashboard count only.
				'fields'         => 'ids',
				'posts_per_page' => 1,
			]
		);

		$features['voice_narrator'] = [
			'title'       => __( 'Voice Narrator', 'flowread' ),
			'menu_title'  => __( 'Voice Narrator', 'flowread' ),
			'description' => __( 'Free AI narration: generate natural male or female audio once in the editor, and readers listen anywhere. No API key, no cost.', 'flowread' ),
			'icon'        => 'voice',
			'order'       => 40,
			'enabled'     => self::is_enabled(),
			'needs_setup' => empty( $opts['post_types'] ),
			'status'      => empty( $opts['post_types'] )
				? __( 'Choose post types', 'flowread' )
				: ReadingProgressBar::post_type_summary( $opts['post_types'] ),
			'metric'      => [
				'label' => __( 'Audio narrations', 'flowread' ),
				'value' => number_format_i18n( (int) $query->found_posts ),
			],
			'guide'       => [
				__( 'Switch <strong>Voice Narrator</strong> on and choose the post types.', 'flowread' ),
				__( 'Open a post and find the <strong>Voice Narrator</strong> panel in the post settings sidebar.', 'flowread' ),
				__( 'Pick Female or Male and a voice, then click <strong>Generate audio</strong>. The first time, your site saves the voice (about 60 MB) once; after that it loads quickly.', 'flowread' ),
				__( 'The audio is saved encrypted on your site and reused everywhere. Regenerate only when you change the text.', 'flowread' ),
				__( 'Three free English studio voices are included: Cori and Kristin (female) and Joe (male). By default the player only shows on posts that have generated audio.', 'flowread' ),
			],
			'shortcodes'  => [
				[ '[flowread_voice_player]', __( 'Listen player for the current post. Optional: skin="card|minimal|bar|pill" label="…".', 'flowread' ) ],
				[ __( 'Voice Narrator Player block', 'flowread' ), __( 'Block editor → Media → Voice Narrator Player.', 'flowread' ) ],
			],
			'render'      => [ $this, 'render_settings' ],
			'preview'     => [ $this, 'render_preview' ],
			'save'        => [ $this, 'save_settings' ],
			'set_enabled' => [ __CLASS__, 'set_enabled' ],
		];

		return $features;
	}

	/**
	 * Is the current request the Voice Narrator settings screen?
	 */
	private function is_settings_screen(): bool {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only routing.
		return is_admin()
			&& isset( $_GET['page'], $_GET['tab'] )
			&& 'flowread-settings' === sanitize_key( wp_unslash( $_GET['page'] ) )
			&& 'voice_narrator' === sanitize_key( wp_unslash( $_GET['tab'] ) );
		// phpcs:enable
	}

	/**
	 * Player CSS (live preview) + voice test script on the settings screen.
	 */
	public function enqueue_settings_assets(): void {
		if ( ! $this->is_settings_screen() || ! current_user_can( 'manage_options' ) ) {
			return;
		}

		wp_enqueue_style( 'flowread-voice-player-admin', FLOWREAD_PLUGIN_URL . 'assets/app/css/voice-narrator-player.css', [], FLOWREAD_VERSION );
		wp_enqueue_script( 'flowread-voice-lab', FLOWREAD_PLUGIN_URL . 'assets/admin/js/voice-lab.js', [ 'flowread-admin', Editor::register_client() ], FLOWREAD_VERSION, true );

		$voices = [];
		foreach ( array_keys( LanguageRegistry::studio() ) as $code ) {
			foreach ( LanguageRegistry::voices( $code ) as $voice ) {
				$voices[ $code ][] = RestController::voice_payload( $voice );
			}
		}

		wp_localize_script(
			'flowread-voice-lab',
			'flowreadVoiceLab',
			array_merge(
				Editor::studio_config(),
				[
					'voices'  => $voices,
					'samples' => [
						'en' => 'Thank you for reading. This article is now available to listen to, narrated by a free voice that runs in your browser.',
						'es' => 'Gracias por leer. Ahora puedes escuchar este artículo, narrado por una voz gratuita que funciona en tu navegador.',
						'fr' => 'Merci de votre lecture. Vous pouvez maintenant écouter cet article, lu par une voix gratuite qui fonctionne dans votre navigateur.',
						'de' => 'Danke fürs Lesen. Diesen Artikel können Sie jetzt anhören, gesprochen von einer kostenlosen Stimme in Ihrem Browser.',
						'pl' => 'Dziękujemy za lekturę. Tego artykułu możesz teraz posłuchać, czytanego przez darmowy głos działający w przeglądarce.',
						'nl' => 'Bedankt voor het lezen. Je kunt nu naar dit artikel luisteren, voorgelezen door een gratis stem in je browser.',
						'pt' => 'Obrigado pela leitura. Agora pode ouvir este artigo, narrado por uma voz gratuita que funciona no seu navegador.',
					],
				]
			)
		);
	}

	/**
	 * Settings cards.
	 */
	public function render_settings() {
		$o    = self::get_option();
		$name = self::OPTION_KEY;

		// Where it appears ------------------------------------------------
		UI::card_open( __( 'Where it appears', 'flowread' ), __( 'Content types that get the Voice Narrator panel in the editor and the player on the page.', 'flowread' ), 'layout' );

		UI::field(
			[
				'type'       => 'post_types',
				'layout'     => 'stacked',
				'name'       => $name . '[post_types]',
				'label'      => __( 'Post types', 'flowread' ),
				'value'      => (array) $o['post_types'],
				'empty_hint' => __( 'Select at least one post type.', 'flowread' ),
			]
		);

		UI::field(
			[
				'type'    => 'select',
				'name'    => $name . '[position]',
				'label'   => __( 'Player position', 'flowread' ),
				'help'    => __( '"Manual only" shows the player only where you place the block or shortcode.', 'flowread' ),
				'value'   => $o['position'],
				'options' => [
					'before_content' => __( 'Before content', 'flowread' ),
					'after_content'  => __( 'After content', 'flowread' ),
					'manual'         => __( 'Manual only', 'flowread' ),
				],
			]
		);

		UI::field(
			[
				'type'    => 'segmented',
				'name'    => $name . '[fallback]',
				'label'   => __( 'When no audio is generated', 'flowread' ),
				'help'    => __( 'Hide the player (recommended): the player appears only once studio audio is generated. Device voice: readers hear the post read by their own phone or computer, so the sound depends on their device.', 'flowread' ),
				'value'   => $o['fallback'],
				'options' => [
					'device' => __( 'Use device voice', 'flowread' ),
					'hide'   => __( 'Hide the player', 'flowread' ),
				],
			]
		);

		UI::card_close();

		// Voices ------------------------------------------------------------
		UI::card_open( __( 'Languages & voices', 'flowread' ), __( 'Free studio voices run in your browser when you generate audio. Every voice is open-source and licensed for commercial use.', 'flowread' ), 'voice' );

		UI::field(
			[
				'type'    => 'segmented',
				'name'    => $name . '[language_mode]',
				'label'   => __( 'Article language', 'flowread' ),
				'help'    => __( 'Auto-detect reads the language each post is written in (Polylang and WPML are respected).', 'flowread' ),
				'value'   => $o['language_mode'],
				'options' => [
					'auto'  => __( 'Auto-detect', 'flowread' ),
					'fixed' => __( 'Always one language', 'flowread' ),
				],
			]
		);

		UI::field(
			[
				'type'    => 'select',
				'name'    => $name . '[language]',
				'label'   => __( 'Language', 'flowread' ),
				'value'   => LanguageRegistry::exists( $o['language'] ) ? $o['language'] : 'en',
				'options' => LanguageRegistry::all_labels(),
				'show_if' => [ $name . '[language_mode]' => 'fixed' ],
			]
		);

		UI::field(
			[
				'type'    => 'segmented',
				'name'    => $name . '[voice_gender]',
				'label'   => __( 'Default voice', 'flowread' ),
				'help'    => __( 'Editors can still choose per post.', 'flowread' ),
				'value'   => $o['voice_gender'],
				'options' => [
					'female' => __( 'Female', 'flowread' ),
					'male'   => __( 'Male', 'flowread' ),
				],
			]
		);

		$this->render_voice_table( $o );

		UI::card_close();

		// Player design -----------------------------------------------------
		UI::card_open( __( 'Player design', 'flowread' ), __( 'Make the player match your site. Changes show in the live preview.', 'flowread' ), 'palette' );

		UI::field( [ 'type' => 'segmented', 'name' => $name . '[player_skin]', 'label' => __( 'Design', 'flowread' ), 'value' => $o['player_skin'], 'options' => Player::skins() ] );
		UI::field( [ 'type' => 'select', 'name' => $name . '[player_icon]', 'label' => __( 'Icon', 'flowread' ), 'value' => $o['player_icon'], 'options' => Player::icons() ] );
		UI::field( [ 'type' => 'text', 'name' => $name . '[player_label]', 'label' => __( 'Heading', 'flowread' ), 'value' => $o['player_label'], 'placeholder' => __( 'Listen to this article', 'flowread' ) ] );
		UI::field( [ 'type' => 'toggle', 'name' => $name . '[show_duration]', 'label' => __( 'Show listening time', 'flowread' ), 'help' => __( 'e.g. "6 min listen".', 'flowread' ), 'value' => $o['show_duration'] ] );

		UI::subheading( __( 'Colours & shape', 'flowread' ) );
		UI::field( [ 'type' => 'color', 'name' => $name . '[accent_color]', 'label' => __( 'Accent', 'flowread' ), 'help' => __( 'Play button and progress.', 'flowread' ), 'value' => $o['accent_color'], 'default' => '#4f46e5' ] );
		UI::field( [ 'type' => 'color', 'name' => $name . '[bg_color]', 'label' => __( 'Background', 'flowread' ), 'value' => $o['bg_color'], 'default' => '#ffffff' ] );
		UI::field( [ 'type' => 'color', 'name' => $name . '[text_color]', 'label' => __( 'Text', 'flowread' ), 'value' => $o['text_color'], 'default' => '#1e293b' ] );
		UI::field( [ 'type' => 'color', 'name' => $name . '[track_color]', 'label' => __( 'Progress track', 'flowread' ), 'value' => $o['track_color'], 'default' => '#e2e8f0' ] );
		UI::field( [ 'type' => 'range', 'name' => $name . '[radius]', 'label' => __( 'Corner radius', 'flowread' ), 'value' => absint( $o['radius'] ), 'min' => 0, 'max' => 32, 'unit' => 'px' ] );
		UI::field( [ 'type' => 'toggle', 'name' => $name . '[shadow]', 'label' => __( 'Shadow', 'flowread' ), 'value' => $o['shadow'] ] );
		UI::field( [ 'type' => 'toggle', 'name' => $name . '[theme_font]', 'label' => __( 'Use theme font', 'flowread' ), 'value' => $o['theme_font'] ] );

		UI::card_close();

		// Controls ----------------------------------------------------------
		UI::card_open( __( 'Controls & behaviour', 'flowread' ), '', 'sliders' );
		UI::field( [ 'type' => 'toggle', 'name' => $name . '[speed_control]', 'label' => __( 'Speed button', 'flowread' ), 'help' => __( '0.75× to 2×.', 'flowread' ), 'value' => $o['speed_control'] ] );
		UI::field( [ 'type' => 'toggle', 'name' => $name . '[skip_control]', 'label' => __( 'Skip ±10 seconds', 'flowread' ), 'value' => $o['skip_control'] ] );
		UI::field( [ 'type' => 'toggle', 'name' => $name . '[sticky_player]', 'label' => __( 'Mini player while scrolling', 'flowread' ), 'help' => __( 'A small player stays at the bottom while audio plays and the main player is out of view.', 'flowread' ), 'value' => $o['sticky_player'] ] );
		UI::field( [ 'type' => 'toggle', 'name' => $name . '[remember_position]', 'label' => __( 'Remember where readers stopped', 'flowread' ), 'value' => $o['remember_position'] ] );
		UI::card_close();

		// Security & data ---------------------------------------------------
		UI::card_open( __( 'Security & data', 'flowread' ), __( 'Audio is stored privately and can only be played through FlowRead.', 'flowread' ), 'settings' );

		if ( AudioVault::can_encrypt() ) {
			UI::notice( __( '<strong>Encryption is active.</strong> Audio files are encrypted (AES-256) and only playable through short-lived signed links. There is no download button.', 'flowread' ), 'success' );
		} else {
			UI::notice( __( 'This server has no OpenSSL support, so audio is stored in a private folder without encryption. Ask your host to enable OpenSSL.', 'flowread' ), 'warning' );
		}

		UI::field( [ 'type' => 'number', 'name' => $name . '[token_ttl]', 'label' => __( 'Playback link lifetime', 'flowread' ), 'help' => __( 'How long a signed audio link works after a reader presses play.', 'flowread' ), 'value' => absint( $o['token_ttl'] ), 'min' => 10, 'max' => 1440, 'unit' => __( 'minutes', 'flowread' ) ] );
		UI::field( [ 'type' => 'toggle', 'name' => $name . '[block_other_sites]', 'label' => __( 'Block other sites', 'flowread' ), 'help' => __( 'Refuse audio requests that come from other websites (hot-linking).', 'flowread' ), 'value' => $o['block_other_sites'] ] );
		UI::field( [ 'type' => 'toggle', 'name' => $name . '[delete_on_uninstall]', 'label' => __( 'Delete audio when FlowRead is deleted', 'flowread' ), 'help' => __( 'Off by default so you never lose generated audio by accident.', 'flowread' ), 'value' => $o['delete_on_uninstall'] ] );

		UI::card_close();

		$this->render_lab_card();
	}

	/**
	 * Default voice per studio language.
	 *
	 * @param array $o Options.
	 */
	private function render_voice_table( array $o ): void {
		$name     = self::OPTION_KEY;
		$defaults = RestController::default_voices( $o );
		?>
		<div class="fr-field fr-field--stacked">
			<div class="fr-field__label">
				<span class="fr-field__label-text"><?php esc_html_e( 'Studio voices', 'flowread' ); ?></span>
				<p class="fr-field__help"><?php esc_html_e( 'Default female and male voice for each language. Try them in "Voice test" below.', 'flowread' ); ?></p>
			</div>
			<div class="fr-field__control">
				<table class="fr-voice-table">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Language', 'flowread' ); ?></th>
							<th><?php esc_html_e( 'Female voice', 'flowread' ); ?></th>
							<th><?php esc_html_e( 'Male voice', 'flowread' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( LanguageRegistry::studio() as $code => $lang ) : ?>
							<tr>
								<td><strong><?php echo esc_html( $lang['label'] ); ?></strong><span class="fr-voice-table__badge"><?php esc_html_e( 'Studio', 'flowread' ); ?></span></td>
								<?php foreach ( [ 'female', 'male' ] as $gender ) : ?>
									<td>
										<span class="fr-select"><select name="<?php echo esc_attr( $name . '[voices][' . $code . '][' . $gender . ']' ); ?>" aria-label="<?php echo esc_attr( $lang['label'] . ' ' . $gender ); ?>">
											<?php foreach ( LanguageRegistry::voices( $code ) as $key => $voice ) : ?>
												<?php if ( $voice['gender'] !== $gender ) { continue; } ?>
												<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $defaults[ $code ][ $gender ], $key ); ?>>
													<?php echo esc_html( $voice['name'] . ' (' . $voice['accent'] . ')' ); ?>
												</option>
											<?php endforeach; ?>
										</select></span>
									</td>
								<?php endforeach; ?>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
				<p class="fr-chips__hint">
					<?php
					echo esc_html(
						sprintf(
							/* translators: %s: list of languages */
							__( 'Device voice (reader\'s phone/computer): %s and more.', 'flowread' ),
							implode( ', ', wp_list_pluck( array_slice( LanguageRegistry::device(), 0, 10 ), 'label' ) )
						)
					);
					?>
				</p>
			</div>
		</div>
		<?php
	}

	/**
	 * Voice test card (fields have no `name`, so nothing here is saved).
	 */
	private function render_lab_card(): void {
		UI::card_open( __( 'Voice test', 'flowread' ), __( 'Listen to any studio voice before you choose. The voice downloads into this browser once (about 60 MB) and is then cached.', 'flowread' ), 'zap' );
		?>
		<div class="fr-lab" data-fr-lab>
			<div class="fr-lab__grid">
				<label class="fr-lab__control">
					<span><?php esc_html_e( 'Language', 'flowread' ); ?></span>
					<span class="fr-select"><select data-lab-lang>
						<?php foreach ( LanguageRegistry::studio() as $code => $lang ) : ?>
							<option value="<?php echo esc_attr( $code ); ?>"><?php echo esc_html( $lang['label'] ); ?></option>
						<?php endforeach; ?>
					</select></span>
				</label>
				<label class="fr-lab__control">
					<span><?php esc_html_e( 'Voice', 'flowread' ); ?></span>
					<span class="fr-select"><select data-lab-voice></select></span>
				</label>
				<div class="fr-lab__control fr-lab__control--action">
					<button type="button" class="fr-btn fr-btn--primary" data-lab-play>
						<span class="fr-btn__spinner" aria-hidden="true"></span><span data-lab-play-label><?php esc_html_e( 'Play sample', 'flowread' ); ?></span>
					</button>
				</div>
			</div>
			<label class="fr-lab__text">
				<span><?php esc_html_e( 'Sample text', 'flowread' ); ?></span>
				<textarea class="fr-input fr-textarea" rows="3" data-lab-text></textarea>
			</label>
			<div class="fr-lab__progress" data-lab-progress hidden>
				<div class="fr-lab__bar"><span data-lab-bar></span></div>
				<p data-lab-progress-text></p>
			</div>
			<div class="fr-lab__result" data-lab-result hidden>
				<audio controls data-lab-audio></audio>
			</div>
			<p class="fr-lab__error" data-lab-error hidden></p>
		</div>
		<?php
		UI::card_close();
	}

	/**
	 * Live preview (real player markup).
	 */
	public function render_preview() {
		$opts = self::get_option();
		$demo = array_merge( $opts, [ 'show_duration' => 1, 'skip_control' => 1, 'speed_control' => 1, 'player_icon' => 'headphones' ] );

		UI::preview_open( __( 'Frontend player', 'flowread' ) );
		?>
		<div class="fr-mock-browser" data-fr-preview="voice_narrator">
			<div class="fr-mock-browser__chrome"><span></span><span></span><span></span><em></em></div>
			<div class="fr-mock-browser__page">
				<div class="fr-mock-article">
					<span class="fr-mock-title"></span>
					<div class="fr-vn-slot" data-vn-before>
						<div data-vn-player>
							<?php
							Player::markup(
								[
									'post'     => 0,
									'mode'     => 'studio',
									'skin'     => $opts['player_skin'],
									'label'    => $opts['player_label'],
									'listen'   => __( '6 min listen', 'flowread' ),
									'duration' => 402,
									'gender'   => 'female',
									'lang'     => 'en-US',
									'text'     => null,
									'opts'     => $demo,
								]
							);
							?>
						</div>
					</div>
					<?php UI::mock_lines( 5 ); ?>
					<div class="fr-vn-slot" data-vn-after></div>
					<p class="fr-vn-manual" data-vn-manual hidden><?php esc_html_e( 'Manual mode: place the block or shortcode where you want the player.', 'flowread' ); ?></p>
				</div>
			</div>
		</div>
		<div hidden data-vn-icons>
			<?php foreach ( array_keys( Player::icons() ) as $icon ) : ?>
				<span data-icon="<?php echo esc_attr( $icon ); ?>"><?php Player::icon( $icon ); ?></span>
			<?php endforeach; ?>
		</div>
		<?php
		UI::preview_close( __( 'Preview only. Press play on a real post to hear audio.', 'flowread' ) );
	}

	// ── Save ──────────────────────────────────────────────────────────────────

	/**
	 * Save settings from the request.
	 *
	 * @param array $request Unslashed $_POST.
	 */
	public function save_settings( $request ): void {
		$in    = isset( $request[ self::OPTION_KEY ] ) && is_array( $request[ self::OPTION_KEY ] ) ? $request[ self::OPTION_KEY ] : [];
		$d     = self::defaults();
		$clean = [ 'enabled' => self::is_enabled() ? 1 : 0 ];

		$public              = array_keys( get_post_types( [ 'public' => true ], 'names' ) );
		$clean['post_types'] = isset( $in['post_types'] )
			? array_values( array_intersect( array_map( 'sanitize_key', (array) $in['post_types'] ), $public ) )
			: [];

		$choice = static function ( $value, array $allowed, $fallback ) {
			return in_array( $value, $allowed, true ) ? $value : $fallback;
		};

		$clean['position']      = $choice( $in['position'] ?? '', [ 'before_content', 'after_content', 'manual' ], $d['position'] );
		$clean['fallback']      = $choice( $in['fallback'] ?? '', [ 'device', 'hide' ], $d['fallback'] );
		$clean['language_mode'] = $choice( $in['language_mode'] ?? '', [ 'auto', 'fixed' ], $d['language_mode'] );
		$clean['language']      = LanguageRegistry::exists( sanitize_key( $in['language'] ?? '' ) ) ? sanitize_key( $in['language'] ) : $d['language'];
		$clean['voice_gender']  = $choice( $in['voice_gender'] ?? '', [ 'female', 'male' ], $d['voice_gender'] );
		$clean['player_skin']   = $choice( $in['player_skin'] ?? '', array_keys( Player::skins() ), $d['player_skin'] );
		$clean['player_icon']   = $choice( $in['player_icon'] ?? '', array_keys( Player::icons() ), $d['player_icon'] );

		$label                 = sanitize_text_field( $in['player_label'] ?? '' );
		$clean['player_label'] = '' !== $label ? $label : $d['player_label'];

		foreach ( [ 'accent_color', 'bg_color', 'text_color', 'track_color' ] as $key ) {
			$color         = sanitize_hex_color( $in[ $key ] ?? '' );
			$clean[ $key ] = $color ? $color : $d[ $key ];
		}

		$clean['radius']    = min( 32, absint( $in['radius'] ?? $d['radius'] ) );
		$clean['token_ttl'] = min( 1440, max( 10, absint( $in['token_ttl'] ?? $d['token_ttl'] ) ) );

		foreach ( [ 'show_duration', 'shadow', 'theme_font', 'speed_control', 'skip_control', 'sticky_player', 'remember_position', 'block_other_sites', 'delete_on_uninstall' ] as $flag ) {
			$clean[ $flag ] = ! empty( $in[ $flag ] ) ? 1 : 0;
		}

		$clean['voices'] = [];
		foreach ( array_keys( LanguageRegistry::studio() ) as $code ) {
			foreach ( [ 'female', 'male' ] as $gender ) {
				$key   = sanitize_text_field( $in['voices'][ $code ][ $gender ] ?? '' );
				$voice = $key ? LanguageRegistry::find_voice( $key ) : null;
				if ( $voice && $voice['lang'] === $code && $voice['gender'] === $gender ) {
					$clean['voices'][ $code ][ $gender ] = $key;
				}
			}
		}

		update_option( self::OPTION_KEY, $clean );
	}

	// ── Cleanup ───────────────────────────────────────────────────────────────

	/**
	 * Delete audio when a post is permanently deleted.
	 *
	 * @param int $post_id Post ID.
	 */
	public function delete_post_audio( $post_id ): void {
		if ( get_post_meta( (int) $post_id, Audio::META, true ) ) {
			Audio::delete( (int) $post_id );
		}
	}
}
