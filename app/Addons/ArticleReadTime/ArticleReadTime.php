<?php
/**
 * Article Read Time Addon
 *
 * Option `flowread_article_read_time` (unchanged structure, plus `enabled`):
 *   enabled, post_types, words_per_minute, display_location, position,
 *   before_text, after_text, font_size, margin, padding,
 *   background_color, text_color
 *
 * @package FlowRead\Addons\ArticleReadTime
 */

namespace FlowRead\Addons\ArticleReadTime;

use FlowRead\Admin\UI;
use FlowRead\Addons\ReadingProgressBar\ReadingProgressBar;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * ArticleReadTime class.
 */
class ArticleReadTime {

	const OPTION_KEY = 'flowread_article_read_time';

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_assets' ] );
		add_filter( 'the_content', [ $this, 'add_reading_time_to_content' ], 10 );

		add_filter( 'flowread_admin_features', [ $this, 'register_feature' ], 11 );
	}

	// ---------------------------------------------------------------------
	// Options
	// ---------------------------------------------------------------------

	/**
	 * Default values for a fresh install.
	 *
	 * @return array
	 */
	public static function defaults() {
		return [
			'enabled'          => 0,
			'post_types'       => [ 'post' ],
			'words_per_minute' => 200,
			'display_location' => [ 'single_post' ],
			'position'         => 'before_content',
			'before_text'      => __( 'Estimated reading time: ', 'flowread' ),
			'after_text'       => __( ' minute read', 'flowread' ),
			'font_size'        => 14,
			'margin'           => 10,
			'padding'          => 10,
			'background_color' => '#f5f5f5',
			'text_color'       => '#333333',
		];
	}

	/**
	 * Saved options (or defaults on a fresh install).
	 *
	 * Saved arrays are not merged with list defaults, so an empty selection
	 * stays empty.
	 *
	 * @return array
	 */
	public static function get_options() {
		$saved = get_option( self::OPTION_KEY, null );

		if ( ! is_array( $saved ) ) {
			return self::defaults();
		}

		$defaults = self::defaults();
		foreach ( [ 'post_types', 'display_location' ] as $list ) {
			$defaults[ $list ] = [];
		}

		return array_merge( $defaults, $saved );
	}

	/**
	 * Whether the feature is switched on.
	 *
	 * Before 1.1.0 there was no switch: read time was on when post types and
	 * locations were both selected.
	 *
	 * @return bool
	 */
	public static function is_enabled() {
		$saved = get_option( self::OPTION_KEY, null );

		if ( ! is_array( $saved ) ) {
			return false;
		}
		if ( isset( $saved['enabled'] ) ) {
			return (bool) $saved['enabled'];
		}
		return ! empty( $saved['post_types'] ) && ! empty( $saved['display_location'] );
	}

	/**
	 * Switch the feature on or off.
	 *
	 * @param bool $enabled State.
	 */
	public static function set_enabled( $enabled ) {
		$saved = get_option( self::OPTION_KEY, null );
		$opts  = is_array( $saved ) ? $saved : self::defaults();

		$opts['enabled'] = $enabled ? 1 : 0;
		update_option( self::OPTION_KEY, $opts );
	}

	/**
	 * Words per minute, never below 1.
	 *
	 * @return int
	 */
	private static function words_per_minute() {
		$options = self::get_options();
		$wpm     = absint( $options['words_per_minute'] );
		return $wpm > 0 ? $wpm : 200;
	}

	// ---------------------------------------------------------------------
	// Frontend
	// ---------------------------------------------------------------------

	/**
	 * Enqueue the inline style only where the read time is shown.
	 */
	public function enqueue_assets() {
		if ( ! $this->should_display_reading_time() ) {
			return;
		}

		wp_register_style( 'flowread-article-read-time', false, [], FLOWREAD_VERSION );
		wp_enqueue_style( 'flowread-article-read-time' );
		wp_add_inline_style( 'flowread-article-read-time', $this->get_custom_styles_css() );
	}

	/**
	 * Calculate reading time for content.
	 *
	 * @param string $content Post content.
	 * @return int Minutes.
	 */
	public function calculate_reading_time( $content ) {
		$text       = wp_strip_all_tags( $content );
		$word_count = str_word_count( $text );

		return (int) ceil( $word_count / self::words_per_minute() );
	}

	/**
	 * Check if reading time should be displayed.
	 *
	 * @return bool
	 */
	public function should_display_reading_time() {
		if ( is_admin() || ! self::is_enabled() ) {
			return false;
		}

		$options = self::get_options();

		$selected_post_types = (array) $options['post_types'];
		if ( empty( $selected_post_types ) || ! in_array( get_post_type(), $selected_post_types, true ) ) {
			return false;
		}

		$selected_locations = (array) $options['display_location'];
		if ( empty( $selected_locations ) ) {
			return false;
		}

		if ( is_singular() && in_array( 'single_post', $selected_locations, true ) ) {
			return true;
		}

		if ( ( is_home() || is_front_page() ) && in_array( 'home_page', $selected_locations, true ) ) {
			return true;
		}

		if ( is_archive() && in_array( 'archive_page', $selected_locations, true ) ) {
			return true;
		}

		return false;
	}

	/**
	 * Render reading time HTML.
	 *
	 * @param int $reading_time Minutes.
	 * @return string
	 */
	public function render_reading_time( $reading_time ) {
		$options = self::get_options();

		$html  = '<div class="flowread-article-read-time">';
		$html .= '<span class="flowread-read-time-text">';
		$html .= esc_html( $options['before_text'] );
		$html .= ' <strong>' . esc_html( $reading_time ) . '</strong> ';
		$html .= esc_html( $options['after_text'] );
		$html .= '</span>';
		$html .= '</div>';

		return $html;
	}

	/**
	 * Add reading time to content.
	 *
	 * @param string $content Post content.
	 * @return string
	 */
	public function add_reading_time_to_content( $content ) {
		if ( ! $this->should_display_reading_time() ) {
			return $content;
		}

		$options           = self::get_options();
		$reading_time_html = $this->render_reading_time( $this->calculate_reading_time( $content ) );

		return 'after_content' === $options['position']
			? $content . $reading_time_html
			: $reading_time_html . $content;
	}

	/**
	 * Build addon custom CSS based on saved settings.
	 *
	 * @return string
	 */
	public function get_custom_styles_css() {
		$options = self::get_options();

		$font_size        = absint( $options['font_size'] ) ? absint( $options['font_size'] ) : 14;
		$margin           = absint( $options['margin'] );
		$padding          = absint( $options['padding'] );
		$background_color = sanitize_hex_color( $options['background_color'] ) ? $options['background_color'] : '#f5f5f5';
		$text_color       = sanitize_hex_color( $options['text_color'] ) ? $options['text_color'] : '#333333';

		$css  = ".flowread-article-read-time .flowread-read-time-text {\n";
		$css .= "font-size: {$font_size}px;\n";
		$css .= "margin: {$margin}px auto;\n";
		$css .= "padding: {$padding}px;\n";
		$css .= "background-color: {$background_color};\n";
		$css .= "color: {$text_color};\n";
		$css .= "border-radius: 4px;\n";
		$css .= "display: inline-block;\n";
		$css .= "}\n";
		$css .= ".flowread-read-time-text strong {\n";
		$css .= "font-weight: 600;\n";
		$css .= "color: {$text_color};\n";
		$css .= "}\n";

		return $css;
	}

	// ---------------------------------------------------------------------
	// Admin
	// ---------------------------------------------------------------------

	/**
	 * Location choices.
	 *
	 * @return array
	 */
	private static function locations() {
		return [
			'single_post'  => __( 'Single post', 'flowread' ),
			'home_page'    => __( 'Home / blog page', 'flowread' ),
			'archive_page' => __( 'Archive pages', 'flowread' ),
		];
	}

	/**
	 * Register this feature with the admin app.
	 *
	 * @param array $features Features.
	 * @return array
	 */
	public function register_feature( $features ) {
		$options     = self::get_options();
		$needs_setup = empty( $options['post_types'] ) || empty( $options['display_location'] );

		$features['article_read_time'] = [
			'title'       => __( 'Article Read Time', 'flowread' ),
			'menu_title'  => __( 'Read Time', 'flowread' ),
			'description' => __( 'Shows an estimated reading time so visitors know what to expect before they start.', 'flowread' ),
			'icon'        => 'clock',
			'order'       => 20,
			'enabled'     => self::is_enabled(),
			'needs_setup' => $needs_setup,
			'status'      => $needs_setup
				? __( 'Choose post types & pages', 'flowread' )
				: ReadingProgressBar::post_type_summary( $options['post_types'] ),
			'guide'       => [
				__( 'Switch <strong>Article Read Time</strong> on from the Dashboard.', 'flowread' ),
				__( 'Choose the <strong>post types</strong> and where to <strong>show</strong> it (single posts, the blog page, archives). Both need at least one selection.', 'flowread' ),
				__( 'Set your <strong>reading speed</strong> (200–250 words per minute suits most readers) and the text around the number.', 'flowread' ),
				__( 'Style the badge, save, and open a post. The estimate appears before or after the content.', 'flowread' ),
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
		$o    = self::get_options();
		$name = self::OPTION_KEY;

		UI::card_open( __( 'Where it appears', 'flowread' ), __( 'Pick the content and page types that show the reading time.', 'flowread' ), 'layout' );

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
				'type'       => 'chips',
				'layout'     => 'stacked',
				'name'       => $name . '[display_location]',
				'label'      => __( 'Show on', 'flowread' ),
				'value'      => (array) $o['display_location'],
				'options'    => self::locations(),
				'empty_hint' => __( 'Select at least one page type.', 'flowread' ),
			]
		);

		UI::field(
			[
				'type'    => 'segmented',
				'name'    => $name . '[position]',
				'label'   => __( 'Position', 'flowread' ),
				'help'    => __( 'Relative to the post content.', 'flowread' ),
				'value'   => in_array( $o['position'], [ 'before_content', 'after_content' ], true ) ? $o['position'] : 'before_content',
				'options' => [
					'before_content' => __( 'Before content', 'flowread' ),
					'after_content'  => __( 'After content', 'flowread' ),
				],
			]
		);

		UI::card_close();

		UI::card_open( __( 'Calculation & text', 'flowread' ), __( 'How the time is worked out and how it reads.', 'flowread' ), 'type' );

		UI::field(
			[
				'type'  => 'number',
				'name'  => $name . '[words_per_minute]',
				'label' => __( 'Reading speed', 'flowread' ),
				'help'  => __( 'Average adults read 200–250 words per minute.', 'flowread' ),
				'value' => self::words_per_minute(),
				'min'   => 1,
				'max'   => 2000,
				'unit'  => __( 'words / min', 'flowread' ),
			]
		);

		UI::field(
			[
				'type'        => 'text',
				'name'        => $name . '[before_text]',
				'label'       => __( 'Text before the number', 'flowread' ),
				'value'       => $o['before_text'],
				'placeholder' => __( 'Estimated reading time: ', 'flowread' ),
			]
		);

		UI::field(
			[
				'type'        => 'text',
				'name'        => $name . '[after_text]',
				'label'       => __( 'Text after the number', 'flowread' ),
				'value'       => $o['after_text'],
				'placeholder' => __( ' minute read', 'flowread' ),
			]
		);

		UI::card_close();

		UI::card_open( __( 'Appearance', 'flowread' ), __( 'Style the reading-time badge.', 'flowread' ), 'palette' );

		UI::field(
			[
				'type'  => 'range',
				'name'  => $name . '[font_size]',
				'label' => __( 'Font size', 'flowread' ),
				'value' => absint( $o['font_size'] ),
				'min'   => 8,
				'max'   => max( 32, absint( $o['font_size'] ) ),
				'unit'  => 'px',
			]
		);

		UI::field(
			[
				'type'  => 'range',
				'name'  => $name . '[padding]',
				'label' => __( 'Inner spacing', 'flowread' ),
				'value' => absint( $o['padding'] ),
				'min'   => 0,
				'max'   => max( 40, absint( $o['padding'] ) ),
				'unit'  => 'px',
			]
		);

		UI::field(
			[
				'type'  => 'range',
				'name'  => $name . '[margin]',
				'label' => __( 'Outer spacing', 'flowread' ),
				'value' => absint( $o['margin'] ),
				'min'   => 0,
				'max'   => max( 60, absint( $o['margin'] ) ),
				'unit'  => 'px',
			]
		);

		UI::field(
			[
				'type'    => 'color',
				'name'    => $name . '[background_color]',
				'label'   => __( 'Background', 'flowread' ),
				'value'   => $o['background_color'],
				'default' => '#f5f5f5',
			]
		);

		UI::field(
			[
				'type'    => 'color',
				'name'    => $name . '[text_color]',
				'label'   => __( 'Text color', 'flowread' ),
				'value'   => $o['text_color'],
				'default' => '#333333',
			]
		);

		UI::card_close();
	}

	/**
	 * Live preview panel.
	 */
	public function render_preview() {
		UI::preview_open( __( 'Single post', 'flowread' ) );
		?>
		<div class="fr-mock-browser" data-fr-preview="article_read_time" data-words="1200">
			<div class="fr-mock-browser__chrome"><span></span><span></span><span></span><em></em></div>
			<div class="fr-mock-browser__page">
				<div class="fr-mock-article">
					<span class="fr-mock-title"></span>
					<span class="fr-mock-meta"></span>
					<div class="fr-rt-slot" data-rt-before>
						<span class="fr-rt-preview"><span data-rt-before-text></span> <strong data-rt-time></strong> <span data-rt-after-text></span></span>
					</div>
					<?php UI::mock_lines( 7 ); ?>
					<div class="fr-rt-slot" data-rt-after></div>
				</div>
			</div>
		</div>
		<?php
		UI::preview_close( __( 'Example based on a 1,200-word article.', 'flowread' ) );
	}

	/**
	 * Save settings from the request.
	 *
	 * @param array $request Unslashed $_POST.
	 */
	public function save_settings( $request ) {
		$in = isset( $request[ self::OPTION_KEY ] ) && is_array( $request[ self::OPTION_KEY ] ) ? $request[ self::OPTION_KEY ] : [];

		$public_types = array_keys( get_post_types( [ 'public' => true ] ) );
		$wpm          = isset( $in['words_per_minute'] ) ? absint( $in['words_per_minute'] ) : 200;

		$settings = [
			'enabled'          => self::is_enabled() ? 1 : 0,
			'post_types'       => isset( $in['post_types'] )
				? array_values( array_intersect( array_map( 'sanitize_key', (array) $in['post_types'] ), $public_types ) )
				: [],
			'words_per_minute' => $wpm > 0 ? $wpm : 200,
			'display_location' => isset( $in['display_location'] )
				? array_values( array_intersect( array_map( 'sanitize_key', (array) $in['display_location'] ), array_keys( self::locations() ) ) )
				: [],
			'position'         => isset( $in['position'] ) && 'after_content' === $in['position'] ? 'after_content' : 'before_content',
			'before_text'      => isset( $in['before_text'] ) ? sanitize_text_field( $in['before_text'] ) : '',
			'after_text'       => isset( $in['after_text'] ) ? sanitize_text_field( $in['after_text'] ) : '',
			'font_size'        => isset( $in['font_size'] ) ? max( 8, absint( $in['font_size'] ) ) : 14,
			'margin'           => isset( $in['margin'] ) ? absint( $in['margin'] ) : 10,
			'padding'          => isset( $in['padding'] ) ? absint( $in['padding'] ) : 10,
			'background_color' => isset( $in['background_color'] ) ? (string) sanitize_hex_color( $in['background_color'] ) : '',
			'text_color'       => isset( $in['text_color'] ) ? (string) sanitize_hex_color( $in['text_color'] ) : '',
		];

		update_option( self::OPTION_KEY, $settings );
	}
}
