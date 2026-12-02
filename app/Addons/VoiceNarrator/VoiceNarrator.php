<?php
/**
 * Voice Narrator – Server-side Text to Voice with MP3 storage
 *
 * Option `flowread_voicecraft` (unchanged structure, plus `enabled`):
 *   enabled, post_types, position, language, voice_gender, player_label, accent_color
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

	const OPTION_KEY     = 'flowread_voicecraft';

	// Post meta keys
	const META_URL       = '_flowread_voice_url';
	const META_FILE      = '_flowread_voice_file';
	const META_GENERATED = '_flowread_voice_generated';
	const META_SIZE      = '_flowread_voice_size';
	const META_VOICE     = '_flowread_voice_name';

	public function __construct() {
		// Admin app
		add_filter( 'flowread_admin_features', [ $this, 'register_feature' ], 13 );

		// Frontend player (auto-inject + shortcode)
		$frontend = new Frontend();
		add_action( 'wp_enqueue_scripts',    [ $frontend, 'enqueue_assets' ] );
		add_filter( 'the_content',           [ $frontend, 'auto_inject' ], 20 );
		add_action( 'init',                  [ $frontend, 'register_shortcode' ] );

		// Post editor meta box
		$metabox = new MetaBox();
		add_action( 'add_meta_boxes',        [ $metabox, 'register' ] );
		add_action( 'admin_enqueue_scripts', [ $metabox, 'enqueue_assets' ] );

		// Gutenberg block (always registered so saved blocks stay valid)
		$block = new Block();
		add_action( 'init',                  [ $block, 'register' ], 15 );

		// AJAX handlers (admin only)
		$ajax = new Ajax();
		add_action( 'wp_ajax_flowread_generate_voice', [ $ajax, 'generate_voice' ] );
		add_action( 'wp_ajax_flowread_delete_voice',   [ $ajax, 'delete_voice' ] );
	}

	// ── Choices ───────────────────────────────────────────────────────────────

	/**
	 * Supported narration languages.
	 *
	 * @return array<string,string>
	 */
	public static function languages(): array {
		return [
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
	}

	/**
	 * Player positions.
	 *
	 * @return array<string,string>
	 */
	private static function positions(): array {
		return [
			'before_content' => __( 'Before content', 'flowread' ),
			'after_content'  => __( 'After content', 'flowread' ),
			'manual'         => __( 'Manual only', 'flowread' ),
		];
	}

	// ── Enable / disable ──────────────────────────────────────────────────────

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
		$opts            = self::get_option();
		$opts['enabled'] = $enabled ? 1 : 0;
		update_option( self::OPTION_KEY, $opts );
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
				'meta_key'       => self::META_URL, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- dashboard count only.
				'fields'         => 'ids',
				'posts_per_page' => 1,
			]
		);

		$features['voice_narrator'] = [
			'title'       => __( 'Voice Narrator', 'flowread' ),
			'menu_title'  => __( 'Voice Narrator', 'flowread' ),
			'description' => __( 'Turn articles into audio and add a listen player so readers can enjoy posts on the go.', 'flowread' ),
			'icon'        => 'voice',
			'order'       => 40,
			'badge'       => __( 'Beta', 'flowread' ),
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
				__( 'Switch <strong>Voice Narrator</strong> on from the Dashboard and choose the post types.', 'flowread' ),
				__( 'Open a post and use the <strong>FlowVoice – Generate Audio</strong> panel in the sidebar to create the MP3.', 'flowread' ),
				__( 'The player appears automatically before or after the content, or place it yourself with the block or shortcode.', 'flowread' ),
			],
			'shortcodes'  => [
				[ '[flowread_voice_player]', __( 'Audio player for the current post.', 'flowread' ) ],
				[ __( 'FlowVoice Player block', 'flowread' ), __( 'Block editor → Media → FlowVoice Player.', 'flowread' ) ],
			],
			'render'      => [ $this, 'render_settings' ],
			'preview'     => [ $this, 'render_preview' ],
			'save'        => [ $this, 'save_settings' ],
			'set_enabled' => [ __CLASS__, 'set_enabled' ],
		];

		return $features;
	}

	/**
	 * Settings cards.
	 */
	public function render_settings() {
		$opts = self::get_option();
		$name = self::OPTION_KEY;

		UI::card_open( __( 'Where it appears', 'flowread' ), __( 'Post types get the "Generate Audio" panel in the editor and the player on the page.', 'flowread' ), 'layout' );

		UI::field(
			[
				'type'       => 'post_types',
				'layout'     => 'stacked',
				'name'       => $name . '[post_types]',
				'label'      => __( 'Post types', 'flowread' ),
				'value'      => (array) $opts['post_types'],
				'empty_hint' => __( 'Select at least one post type.', 'flowread' ),
			]
		);

		UI::field(
			[
				'type'    => 'select',
				'name'    => $name . '[position]',
				'label'   => __( 'Player position', 'flowread' ),
				'help'    => __( 'Shown automatically on posts that have generated audio. "Manual only" uses the block or shortcode.', 'flowread' ),
				'value'   => $opts['position'],
				'options' => self::positions(),
			]
		);

		UI::card_close();

		UI::card_open( __( 'Default voice', 'flowread' ), __( 'Pre-selected in the editor panel. Editors can change it per post.', 'flowread' ), 'voice' );

		UI::field(
			[
				'type'    => 'select',
				'name'    => $name . '[language]',
				'label'   => __( 'Language', 'flowread' ),
				'value'   => $opts['language'],
				'options' => self::languages(),
			]
		);

		UI::field(
			[
				'type'    => 'segmented',
				'name'    => $name . '[voice_gender]',
				'label'   => __( 'Voice', 'flowread' ),
				'value'   => $opts['voice_gender'],
				'options' => [
					'female' => __( 'Female', 'flowread' ),
					'male'   => __( 'Male', 'flowread' ),
				],
			]
		);

		UI::card_close();

		UI::card_open( __( 'Player', 'flowread' ), __( 'How the audio player looks to readers.', 'flowread' ), 'palette' );

		UI::field(
			[
				'type'        => 'text',
				'name'        => $name . '[player_label]',
				'label'       => __( 'Player heading', 'flowread' ),
				'value'       => $opts['player_label'],
				'placeholder' => __( 'Listen to this article', 'flowread' ),
			]
		);

		UI::field(
			[
				'type'    => 'color',
				'name'    => $name . '[accent_color]',
				'label'   => __( 'Accent color', 'flowread' ),
				'help'    => __( 'Play button and progress bar.', 'flowread' ),
				'value'   => $opts['accent_color'],
				'default' => '#0073aa',
			]
		);

		UI::card_close();

		UI::card_open( __( 'How to use', 'flowread' ), '', 'help' );
		?>
		<ol class="fr-steps fr-steps--plain">
			<li><span class="fr-steps__num">1</span><div><?php esc_html_e( 'Open a post of an enabled type and find the "FlowVoice – Generate Audio" panel in the sidebar.', 'flowread' ); ?></div></li>
			<li><span class="fr-steps__num">2</span><div><?php esc_html_e( 'Pick a voice and click "Generate Audio". The MP3 is saved to your uploads folder.', 'flowread' ); ?></div></li>
			<li><span class="fr-steps__num">3</span><div>
				<?php
				echo wp_kses(
					sprintf(
						/* translators: %s: shortcode */
						__( 'The player appears automatically, or place it with the "FlowVoice Player" block or %s.', 'flowread' ),
						'<code>[flowread_voice_player]</code>'
					),
					UI::inline_html()
				);
				?>
			</div></li>
		</ol>
		<?php
		UI::notice( __( 'Audio is generated by a third-party text-to-speech service. The post text is sent to that service when you click "Generate Audio".', 'flowread' ), 'warning' );
		UI::card_close();
	}

	/**
	 * Live preview panel.
	 */
	public function render_preview() {
		UI::preview_open( __( 'Frontend player', 'flowread' ) );
		?>
		<div class="fr-mock-browser" data-fr-preview="voice_narrator">
			<div class="fr-mock-browser__chrome"><span></span><span></span><span></span><em></em></div>
			<div class="fr-mock-browser__page">
				<div class="fr-mock-article">
					<span class="fr-mock-title"></span>
					<div class="fr-vn-slot" data-vn-before>
						<div class="fr-vn-preview" data-vn-player>
							<div class="fr-vn-preview__head"><?php UI::icon( 'voice', 16 ); ?><span data-vn-label></span></div>
							<div class="fr-vn-preview__controls">
								<span class="fr-vn-preview__play" aria-hidden="true"></span>
								<div class="fr-vn-preview__bar"><span></span></div>
								<span class="fr-vn-preview__time">1:24 / 4:30</span>
							</div>
						</div>
					</div>
					<?php UI::mock_lines( 6 ); ?>
					<div class="fr-vn-slot" data-vn-after></div>
					<p class="fr-vn-manual" data-vn-manual hidden><?php esc_html_e( 'Manual mode: place the block or shortcode where you want the player.', 'flowread' ); ?></p>
				</div>
			</div>
		</div>
		<?php
		UI::preview_close();
	}

	// ── Save ──────────────────────────────────────────────────────────────────

	/**
	 * Save settings from the request.
	 *
	 * @param array $request Unslashed $_POST.
	 */
	public function save_settings( $request ): void {
		$input  = isset( $request[ self::OPTION_KEY ] ) && is_array( $request[ self::OPTION_KEY ] ) ? $request[ self::OPTION_KEY ] : [];
		$clean  = [ 'enabled' => self::is_enabled() ? 1 : 0 ];
		$public = array_keys( get_post_types( [ 'public' => true ], 'names' ) );

		$clean['post_types'] = isset( $input['post_types'] )
			? array_values( array_intersect( array_map( 'sanitize_key', (array) $input['post_types'] ), $public ) )
			: [];

		$clean['language'] = array_key_exists( $input['language'] ?? '', self::languages() )
			? sanitize_text_field( $input['language'] )
			: 'en';

		$clean['voice_gender'] = in_array( $input['voice_gender'] ?? '', [ 'female', 'male' ], true )
			? $input['voice_gender']
			: 'female';

		$player_label          = sanitize_text_field( $input['player_label'] ?? '' );
		$clean['player_label'] = $player_label ?: 'Listen to this article';

		$clean['position'] = array_key_exists( $input['position'] ?? '', self::positions() )
			? $input['position']
			: 'after_content';

		$accent                = ! empty( $input['accent_color'] ) ? sanitize_hex_color( $input['accent_color'] ) : '';
		$clean['accent_color'] = $accent ? $accent : '#0073aa';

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
		$defaults = [
			'post_types'   => [ 'post' ],
			'position'     => 'after_content',
			'language'     => 'en',
			'voice_gender' => 'female',
			'player_label' => 'Listen to this article',
			'accent_color' => '#0073aa',
		];
		$options  = array_merge( $defaults, (array) get_option( self::OPTION_KEY, [] ) );

		if ( $key ) {
			return $options[ $key ] ?? null;
		}
		return $options;
	}
}
