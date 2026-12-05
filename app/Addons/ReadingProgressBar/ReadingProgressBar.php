<?php
/**
 * Reading Progress Bar Addon
 *
 * Option `flowread_reading_bar` (unchanged structure, plus `enabled`):
 *   enabled, display_position, style, height, background_color,
 *   primary_color, secondary_color, post_types
 *
 * @package FlowRead\Addons\ReadingProgressBar
 */

namespace FlowRead\Addons\ReadingProgressBar;

use FlowRead\Admin\UI;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * ReadingProgressBar class.
 */
class ReadingProgressBar {

	const OPTION_KEY = 'flowread_reading_bar';

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_assets' ] );
		add_action( 'wp_footer', [ $this, 'render_progress_bar' ] );

		add_filter( 'flowread_admin_features', [ $this, 'register_feature' ], 10 );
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
			'display_position' => 'top',
			'style'            => 'classic',
			'height'           => 4,
			'background_color' => '#f0f0f0',
			'primary_color'    => '#007cba',
			'secondary_color'  => '#72aee6',
			'post_types'       => [],
		];
	}

	/**
	 * Saved options merged over defaults (for display).
	 *
	 * @return array
	 */
	public static function get_options() {
		$saved = get_option( self::OPTION_KEY, [] );
		return array_merge( self::defaults(), is_array( $saved ) ? $saved : [] );
	}

	/**
	 * Whether the feature is switched on.
	 *
	 * Before 1.1.0 there was no switch: the bar was on when a position was chosen.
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
		return ! empty( $saved['display_position'] );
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
		if ( $enabled && empty( $opts['display_position'] ) ) {
			$opts['display_position'] = 'top';
		}

		update_option( self::OPTION_KEY, $opts );
	}

	// ---------------------------------------------------------------------
	// Frontend
	// ---------------------------------------------------------------------

	/**
	 * Should the bar render on the current request?
	 *
	 * An empty post type list means "everywhere" (behaviour kept from 1.0.x).
	 *
	 * @return bool
	 */
	private function should_display() {
		if ( is_admin() || ! self::is_enabled() ) {
			return false;
		}

		$options             = self::get_options();
		$selected_post_types = (array) $options['post_types'];

		return empty( $selected_post_types ) || in_array( get_post_type(), $selected_post_types, true );
	}

	/**
	 * Enqueue frontend assets only where the bar renders.
	 */
	public function enqueue_assets() {
		if ( ! $this->should_display() ) {
			return;
		}

		wp_enqueue_style( 'flowread-reading-bar', FLOWREAD_PLUGIN_URL . 'assets/app/css/reading-progressbar.css', [], FLOWREAD_VERSION );
		wp_enqueue_script( 'flowread-reading-bar', FLOWREAD_PLUGIN_URL . 'assets/app/js/reading-progressbar.js', [], FLOWREAD_VERSION, true );
	}

	/**
	 * Print the bar in the footer.
	 */
	public function render_progress_bar() {
		if ( ! $this->should_display() ) {
			return;
		}

		$options = self::get_options();

		$display_position = in_array( $options['display_position'], [ 'top', 'bottom', 'fixed-top' ], true ) ? $options['display_position'] : 'top';
		$style            = 'gradient' === $options['style'] ? 'gradient' : 'classic';
		$height           = max( 1, absint( $options['height'] ) );
		$background_color = sanitize_hex_color( $options['background_color'] ) ? $options['background_color'] : '#f0f0f0';
		$primary_color    = sanitize_hex_color( $options['primary_color'] ) ? $options['primary_color'] : '#007cba';
		$secondary_color  = sanitize_hex_color( $options['secondary_color'] ) ? $options['secondary_color'] : '#442334'; // 1.0.x fallback, kept for visual parity.

		$bar_style = sprintf( 'height: %dpx; background-color: %s;', $height, $background_color );

		if ( 'gradient' === $style ) {
			$progress_style = sprintf( 'background: linear-gradient(to right, %s, %s); height: 100%%; width: 0%%;', $primary_color, $secondary_color );
		} else {
			$progress_style = sprintf( 'background-color: %s; height: 100%%; width: 0%%;', $primary_color );
		}

		printf(
			'<div id="flowread-progress-bar" class="flowread-position-%1$s flowread-style-%2$s" style="%3$s" data-position="%1$s" data-style="%2$s" data-height="%4$d" role="progressbar" aria-label="%6$s" aria-valuemin="0" aria-valuemax="100"><div class="progress" style="%5$s"></div></div>',
			esc_attr( $display_position ),
			esc_attr( $style ),
			esc_attr( $bar_style ),
			absint( $height ),
			esc_attr( $progress_style ),
			esc_attr__( 'Reading progress', 'flowread' )
		);
	}

	// ---------------------------------------------------------------------
	// Admin
	// ---------------------------------------------------------------------

	/**
	 * Register this feature with the admin app.
	 *
	 * @param array $features Features.
	 * @return array
	 */
	public function register_feature( $features ) {
		$options = self::get_options();
		$types   = (array) $options['post_types'];

		$features['progressbar'] = [
			'title'       => __( 'Reading Progress Bar', 'flowread' ),
			'menu_title'  => __( 'Progress Bar', 'flowread' ),
			'description' => __( 'A slim bar that fills as visitors scroll, so long articles feel shorter.', 'flowread' ),
			'icon'        => 'progress',
			'order'       => 10,
			'enabled'     => self::is_enabled(),
			'status'      => empty( $types )
				? __( 'All pages', 'flowread' )
				: self::post_type_summary( $types ),
			'guide'       => [
				__( 'Switch <strong>Reading Progress Bar</strong> on from the Dashboard.', 'flowread' ),
				__( 'Under <strong>Placement</strong>, pick Top or Bottom and the post types that should show the bar. Leave all unselected to show it on every page.', 'flowread' ),
				__( 'Under <strong>Appearance</strong>, choose a solid or gradient style, the thickness and the colours, then save.', 'flowread' ),
				__( 'Open a long post on your site and scroll. The bar fills as you read.', 'flowread' ),
			],
			'render'      => [ $this, 'render_settings' ],
			'preview'     => [ $this, 'render_preview' ],
			'save'        => [ $this, 'save_settings' ],
			'set_enabled' => [ __CLASS__, 'set_enabled' ],
		];

		return $features;
	}

	/**
	 * Short "Posts, Pages" summary.
	 *
	 * @param array $types Post type names.
	 * @return string
	 */
	public static function post_type_summary( $types ) {
		$labels = [];
		foreach ( (array) $types as $type ) {
			$object = get_post_type_object( $type );
			if ( $object ) {
				$labels[] = $object->labels->name;
			}
		}
		if ( count( $labels ) > 2 ) {
			/* translators: 1: first post type, 2: number of other post types */
			return sprintf( __( '%1$s +%2$d more', 'flowread' ), $labels[0], count( $labels ) - 1 );
		}
		return implode( ', ', $labels );
	}

	/**
	 * Settings cards.
	 */
	public function render_settings() {
		$o    = self::get_options();
		$name = self::OPTION_KEY;

		UI::card_open( __( 'Placement', 'flowread' ), __( 'Where the bar sits and which content it appears on.', 'flowread' ), 'layout' );

		UI::field(
			[
				'type'    => 'segmented',
				'name'    => $name . '[display_position]',
				'label'   => __( 'Position', 'flowread' ),
				'help'    => __( 'The bar stays fixed while the visitor scrolls.', 'flowread' ),
				'value'   => 'fixed-top' === $o['display_position'] ? 'top' : $o['display_position'],
				'options' => [
					'top'    => __( 'Top', 'flowread' ),
					'bottom' => __( 'Bottom', 'flowread' ),
				],
			]
		);

		UI::field(
			[
				'type'       => 'post_types',
				'layout'     => 'stacked',
				'name'       => $name . '[post_types]',
				'label'      => __( 'Show on', 'flowread' ),
				'help'       => __( 'Choose the content types that show the bar.', 'flowread' ),
				'value'      => (array) $o['post_types'],
				'empty_hint' => __( 'Nothing selected = the bar shows on every page of your site.', 'flowread' ),
			]
		);

		UI::card_close();

		UI::card_open( __( 'Appearance', 'flowread' ), __( 'Match the bar to your brand.', 'flowread' ), 'palette' );

		UI::field(
			[
				'type'    => 'segmented',
				'name'    => $name . '[style]',
				'label'   => __( 'Style', 'flowread' ),
				'value'   => $o['style'],
				'options' => [
					'classic'  => __( 'Solid', 'flowread' ),
					'gradient' => __( 'Gradient', 'flowread' ),
				],
			]
		);

		$height = absint( $o['height'] );
		UI::field(
			[
				'type'  => 'range',
				'name'  => $name . '[height]',
				'label' => __( 'Thickness', 'flowread' ),
				'value' => $height,
				'min'   => 1,
				'max'   => max( 40, $height ),
				'unit'  => 'px',
			]
		);

		UI::field(
			[
				'type'    => 'color',
				'name'    => $name . '[primary_color]',
				'label'   => __( 'Bar color', 'flowread' ),
				'value'   => $o['primary_color'],
				'default' => '#007cba',
			]
		);

		UI::field(
			[
				'type'    => 'color',
				'name'    => $name . '[secondary_color]',
				'label'   => __( 'Gradient end color', 'flowread' ),
				'value'   => $o['secondary_color'],
				'default' => '#72aee6',
				'show_if' => [ $name . '[style]' => 'gradient' ],
			]
		);

		UI::field(
			[
				'type'    => 'color',
				'name'    => $name . '[background_color]',
				'label'   => __( 'Track color', 'flowread' ),
				'help'    => __( 'The unfilled part of the bar.', 'flowread' ),
				'value'   => $o['background_color'],
				'default' => '#f0f0f0',
			]
		);

		UI::card_close();
	}

	/**
	 * Live preview panel.
	 */
	public function render_preview() {
		UI::preview_open( __( 'Article page', 'flowread' ) );
		?>
		<div class="fr-mock-browser" data-fr-preview="progressbar">
			<div class="fr-mock-browser__chrome"><span></span><span></span><span></span><em></em></div>
			<div class="fr-mock-browser__page">
				<div class="fr-pb-preview" data-pb-bar><div class="fr-pb-preview__fill"></div></div>
				<div class="fr-mock-article">
					<span class="fr-mock-title"></span>
					<span class="fr-mock-meta"></span>
					<?php UI::mock_lines( 8 ); ?>
				</div>
			</div>
		</div>
		<?php
		UI::preview_close( __( 'The fill animates here to show the colours; on your site it follows the reader\'s scroll.', 'flowread' ) );
	}

	/**
	 * Save settings from the request.
	 *
	 * @param array $request Unslashed $_POST.
	 */
	public function save_settings( $request ) {
		$in = isset( $request[ self::OPTION_KEY ] ) && is_array( $request[ self::OPTION_KEY ] ) ? $request[ self::OPTION_KEY ] : [];

		$public_types = array_keys( get_post_types( [ 'public' => true ] ) );

		$settings = [
			'enabled'          => self::is_enabled() ? 1 : 0,
			'display_position' => isset( $in['display_position'] ) && in_array( $in['display_position'], [ 'top', 'bottom', 'fixed-top' ], true ) ? $in['display_position'] : 'top',
			'style'            => isset( $in['style'] ) && 'gradient' === $in['style'] ? 'gradient' : 'classic',
			'height'           => isset( $in['height'] ) ? min( 100, max( 1, absint( $in['height'] ) ) ) : 4,
			'background_color' => isset( $in['background_color'] ) ? (string) sanitize_hex_color( $in['background_color'] ) : '',
			'primary_color'    => isset( $in['primary_color'] ) ? (string) sanitize_hex_color( $in['primary_color'] ) : '',
			'secondary_color'  => isset( $in['secondary_color'] ) ? (string) sanitize_hex_color( $in['secondary_color'] ) : '',
			'post_types'       => isset( $in['post_types'] )
				? array_values( array_intersect( array_map( 'sanitize_key', (array) $in['post_types'] ), $public_types ) )
				: [],
		];

		update_option( self::OPTION_KEY, $settings );
	}
}
