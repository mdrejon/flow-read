<?php
/**
 * Dynamic Word Counter Addon
 *
 * Backend and frontend settings are stored separately (unchanged structure):
 *   flowread_dwc_backend  — admin editor (Gutenberg + Classic) + `enabled`
 *   flowread_dwc_frontend — frontend textarea selectors
 *
 * @package FlowRead\Addons\DynamicWordCounter
 * @since   1.0.3
 */

namespace FlowRead\Addons\DynamicWordCounter;

use FlowRead\Admin\UI;
use FlowRead\Addons\ReadingProgressBar\ReadingProgressBar;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * DynamicWordCounter class.
 */
class DynamicWordCounter {

	const BACKEND_OPTION_KEY  = 'flowread_dwc_backend';
	const FRONTEND_OPTION_KEY = 'flowread_dwc_frontend';

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_admin_assets' ] );
		add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_frontend_assets' ] );
		add_filter( 'the_content', [ $this, 'append_content_anchor' ], 99 );
		add_filter( 'flowread_admin_features', [ $this, 'register_feature' ], 12 );

		$this->register_word_count_columns();
	}

	// -------------------------------------------------------------------------
	// Helpers
	// -------------------------------------------------------------------------

	/**
	 * Return saved backend (admin editor) options.
	 *
	 * @return array
	 */
	private function get_backend_options() {
		return (array) get_option( self::BACKEND_OPTION_KEY, [] );
	}

	/**
	 * Return saved frontend options.
	 *
	 * @return array
	 */
	private function get_frontend_options() {
		return (array) get_option( self::FRONTEND_OPTION_KEY, [] );
	}

	/**
	 * Return selected post types from backend options.
	 *
	 * @return array
	 */
	private function get_selected_post_types() {
		$opts = $this->get_backend_options();
		return isset( $opts['post_types'] ) ? (array) $opts['post_types'] : [];
	}

	/**
	 * Post types whose content gets a word count on the frontend.
	 *
	 * @return array
	 */
	private function get_content_post_types() {
		$opts = $this->get_frontend_options();
		return isset( $opts['content_post_types'] ) ? (array) $opts['content_post_types'] : [];
	}

	/**
	 * Whether the current request is a single view whose post content
	 * should be counted (theme-independent, no CSS selector needed).
	 *
	 * @return bool
	 */
	private function is_content_count_view() {
		if ( is_admin() || is_feed() || is_front_page() || ! self::is_enabled() ) {
			return false;
		}

		$types = $this->get_content_post_types();

		return ! empty( $types ) && is_singular( $types );
	}

	/**
	 * Mark the end of the main post content so the frontend script can find
	 * the content's container in any theme. The script counts the container's
	 * text and shows the counter (inline below it, or floating in a corner).
	 *
	 * @param  string $content Post content.
	 * @return string
	 */
	public function append_content_anchor( $content ) {
		static $done = false;

		if ( $done || ! in_the_loop() || ! is_main_query() || ! $this->is_content_count_view() ) {
			return $content;
		}

		// Only the queried post, not related posts or nested loops.
		if ( get_the_ID() !== get_queried_object_id() ) {
			return $content;
		}

		$done = true;

		return $content . '<span class="flowread-dwc-content-anchor" hidden aria-hidden="true"></span>';
	}

	/**
	 * Whether the feature is switched on.
	 *
	 * Before 1.1.0 there was no switch: the counter was on when editor post
	 * types or frontend selectors were configured.
	 *
	 * @return bool
	 */
	public static function is_enabled() {
		$backend = get_option( self::BACKEND_OPTION_KEY, null );

		if ( is_array( $backend ) && isset( $backend['enabled'] ) ) {
			return (bool) $backend['enabled'];
		}

		$frontend = (array) get_option( self::FRONTEND_OPTION_KEY, [] );

		return ( is_array( $backend ) && ! empty( $backend['post_types'] ) )
			|| ! empty( $frontend['selectors'] )
			|| ! empty( $frontend['content_post_types'] );
	}

	/**
	 * Switch the feature on or off.
	 *
	 * @param bool $enabled State.
	 */
	public static function set_enabled( $enabled ) {
		$backend = get_option( self::BACKEND_OPTION_KEY, null );

		if ( ! is_array( $backend ) ) {
			$backend = [ 'post_types' => [ 'post' ] ];
		}

		$backend['enabled'] = $enabled ? 1 : 0;
		update_option( self::BACKEND_OPTION_KEY, $backend );
	}

	/**
	 * Build the inline CSS string from a given options array.
	 *
	 * @param  array $opts Options array (backend or frontend).
	 * @return string
	 */
	public function get_custom_css( $opts ) {
		$bg_color       = ! empty( $opts['bg_color'] ) ? sanitize_hex_color( $opts['bg_color'] ) : '#ffffff';
		$text_color     = ! empty( $opts['text_color'] ) ? sanitize_hex_color( $opts['text_color'] ) : '#333333';
		$progress_color = ! empty( $opts['progress_color'] ) ? sanitize_hex_color( $opts['progress_color'] ) : '#007cba';
		$progress_bg    = ! empty( $opts['progress_bg_color'] ) ? sanitize_hex_color( $opts['progress_bg_color'] ) : '#e0e0e0';
		$font_size      = ! empty( $opts['font_size'] ) ? absint( $opts['font_size'] ) : 13;

		$bg_color       = $bg_color ? $bg_color : '#ffffff';
		$text_color     = $text_color ? $text_color : '#333333';
		$progress_color = $progress_color ? $progress_color : '#007cba';
		$progress_bg    = $progress_bg ? $progress_bg : '#e0e0e0';
		$font_size      = $font_size ? $font_size : 13;

		$css  = ".flowread-dwc-wrap { background-color: {$bg_color}; color: {$text_color}; font-size: {$font_size}px; }\n";
		$css .= ".flowread-dwc-progress-bar-inner { background-color: {$progress_color}; }\n";
		$css .= ".flowread-dwc-progress-bar-track { background-color: {$progress_bg}; }\n";

		return $css;
	}

	/**
	 * Build the wp_localize_script config array for the given context.
	 *
	 * @param  string $context 'admin' or 'frontend'.
	 * @return array
	 */
	private function build_script_config( $context = 'admin' ) {
		$opts = 'admin' === $context ? $this->get_backend_options() : $this->get_frontend_options();

		return [
			'context'           => $context,
			'minWords'          => isset( $opts['min_words'] ) ? absint( $opts['min_words'] ) : 0,
			'maxWords'          => isset( $opts['max_words'] ) ? absint( $opts['max_words'] ) : 0,
			'displayMode'       => isset( $opts['display_mode'] ) ? $opts['display_mode'] : 'inline',
			'floatingPos'       => isset( $opts['floating_position'] ) ? $opts['floating_position'] : 'bottom-right',
			'showProgressBar'   => ! empty( $opts['show_progress_bar'] ),
			'excludeHtml'       => ! empty( $opts['exclude_html'] ),
			'excludeShortcodes' => ! empty( $opts['exclude_shortcodes'] ),
			'excludeNumbers'    => ! empty( $opts['exclude_numbers'] ),
			'selectors'         => 'frontend' === $context && isset( $opts['selectors'] ) ? $opts['selectors'] : '',
			'contentAnchor'     => 'frontend' === $context && $this->is_content_count_view(),
			'i18n'              => [
				'words'       => __( 'words', 'flowread' ),
				'tooShort'    => __( 'Too short', 'flowread' ),
				'tooLong'     => __( 'Too long', 'flowread' ),
				'withinRange' => __( 'Within range', 'flowread' ),
				'minLabel'    => __( 'Min', 'flowread' ),
				'maxLabel'    => __( 'Max', 'flowread' ),
				'wordCount'   => __( 'Word Count', 'flowread' ),
				'submitError' => 'admin' === $context
					? __( 'Please meet the word count requirement before publishing.', 'flowread' )
					: __( 'Please meet the word count requirement before submitting.', 'flowread' ),
			],
		];
	}

	// -------------------------------------------------------------------------
	// Asset enqueuing
	// -------------------------------------------------------------------------

	/**
	 * Enqueue assets on post add/edit screens for enabled post types.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public function enqueue_admin_assets( $hook ) {
		if ( ! in_array( $hook, [ 'post.php', 'post-new.php' ], true ) || ! self::is_enabled() ) {
			return;
		}

		$selected_post_types = $this->get_selected_post_types();
		if ( empty( $selected_post_types ) ) {
			return;
		}

		$screen            = get_current_screen();
		$current_post_type = $screen ? $screen->post_type : '';

		if ( ! in_array( $current_post_type, $selected_post_types, true ) ) {
			return;
		}

		wp_enqueue_style(
			'flowread-dynamic-word-counter',
			FLOWREAD_PLUGIN_URL . 'assets/app/css/dynamic-word-counter.css',
			[],
			FLOWREAD_VERSION
		);

		wp_enqueue_script(
			'flowread-dynamic-word-counter-admin',
			FLOWREAD_PLUGIN_URL . 'assets/admin/js/dynamic-word-counter.js',
			[ 'jquery', 'wp-data' ],
			FLOWREAD_VERSION,
			true
		);

		wp_localize_script(
			'flowread-dynamic-word-counter-admin',
			'flowreadDWC',
			$this->build_script_config( 'admin' )
		);

		wp_add_inline_style( 'flowread-dynamic-word-counter', $this->get_custom_css( $this->get_backend_options() ) );
	}

	/**
	 * Enqueue assets on the frontend when CSS selectors are configured.
	 */
	public function enqueue_frontend_assets() {
		if ( ! self::is_enabled() ) {
			return;
		}

		$opts      = $this->get_frontend_options();
		$selectors = isset( $opts['selectors'] ) ? trim( $opts['selectors'] ) : '';

		// Nothing to attach to: no selectors and no post content on this view.
		if ( '' === $selectors && ! $this->is_content_count_view() ) {
			return;
		}

		wp_enqueue_style(
			'flowread-dynamic-word-counter',
			FLOWREAD_PLUGIN_URL . 'assets/app/css/dynamic-word-counter.css',
			[],
			FLOWREAD_VERSION
		);

		wp_enqueue_script(
			'flowread-dynamic-word-counter',
			FLOWREAD_PLUGIN_URL . 'assets/app/js/dynamic-word-counter.js',
			[ 'jquery' ],
			// File time in the version so browsers never run a stale copy after an update.
			FLOWREAD_VERSION . '.' . (int) @filemtime( FLOWREAD_PLUGIN_DIR . 'assets/app/js/dynamic-word-counter.js' ),
			true
		);

		wp_localize_script(
			'flowread-dynamic-word-counter',
			'flowreadDWC',
			$this->build_script_config( 'frontend' )
		);

		wp_add_inline_style( 'flowread-dynamic-word-counter', $this->get_custom_css( $opts ) );
	}

	// -------------------------------------------------------------------------
	// Post list word-count column
	// -------------------------------------------------------------------------

	/**
	 * Register columns for every enabled post type when the option is active.
	 */
	private function register_word_count_columns() {
		$options = $this->get_backend_options();

		if ( empty( $options['show_word_count_column'] ) || ! self::is_enabled() ) {
			return;
		}

		foreach ( $this->get_selected_post_types() as $post_type ) {
			add_filter( "manage_{$post_type}_posts_columns", [ $this, 'add_word_count_column' ] );
			add_action( "manage_{$post_type}_posts_custom_column", [ $this, 'render_word_count_column' ], 10, 2 );
		}
	}

	/**
	 * Add "Word Count" column header.
	 *
	 * @param  array $columns Existing columns.
	 * @return array
	 */
	public function add_word_count_column( $columns ) {
		$columns['flowread_word_count'] = __( 'Word Count', 'flowread' );
		return $columns;
	}

	/**
	 * Output word count for a post in the custom column.
	 *
	 * @param string $column  Column name.
	 * @param int    $post_id Post ID.
	 */
	public function render_word_count_column( $column, $post_id ) {
		if ( 'flowread_word_count' !== $column ) {
			return;
		}

		$opts    = $this->get_backend_options();
		$content = get_post_field( 'post_content', $post_id );
		$text    = wp_strip_all_tags( $content );
		if ( ! empty( $opts['exclude_shortcodes'] ) ) {
			$text = preg_replace( '/\[.*?\]/s', ' ', $text );
		}
		if ( ! empty( $opts['exclude_numbers'] ) ) {
			$text = preg_replace( '/\b\d+\b/', ' ', $text );
		}

		echo esc_html( number_format_i18n( str_word_count( $text ) ) );
	}

	// -------------------------------------------------------------------------
	// Admin
	// -------------------------------------------------------------------------

	/**
	 * Register this feature with the admin app.
	 *
	 * @param array $features Features.
	 * @return array
	 */
	public function register_feature( $features ) {
		$types     = $this->get_selected_post_types();
		$frontend  = $this->get_frontend_options();
		$selectors = isset( $frontend['selectors'] ) ? trim( $frontend['selectors'] ) : '';

		$parts = [];
		if ( $types ) {
			/* translators: %s: post type names */
			$parts[] = sprintf( __( 'Editor: %s', 'flowread' ), ReadingProgressBar::post_type_summary( $types ) );
		}
		if ( ! empty( $frontend['content_post_types'] ) ) {
			/* translators: %s: post type names */
			$parts[] = sprintf( __( 'Content: %s', 'flowread' ), ReadingProgressBar::post_type_summary( (array) $frontend['content_post_types'] ) );
		}
		if ( $selectors ) {
			$parts[] = __( 'Frontend fields', 'flowread' );
		}

		$features['dynamic_word_counter'] = [
			'title'       => __( 'Dynamic Word Counter', 'flowread' ),
			'menu_title'  => __( 'Word Counter', 'flowread' ),
			'description' => __( 'Live word count with min/max limits in the post editor, on post content and on any frontend form field.', 'flowread' ),
			'icon'        => 'counter',
			'order'       => 30,
			'enabled'     => self::is_enabled(),
			'needs_setup' => empty( $parts ),
			'status'      => empty( $parts ) ? __( 'Choose post types or fields', 'flowread' ) : implode( ' · ', $parts ),
			'guide'       => [
				__( 'Switch <strong>Dynamic Word Counter</strong> on from the Dashboard.', 'flowread' ),
				__( '<strong>Post editor</strong> tab: pick the post types, set optional minimum/maximum words, and turn on the posts-list column if you want it.', 'flowread' ),
				__( '<strong>Frontend</strong> tab: pick post types under <strong>Post content</strong> to show each post\'s word count to visitors (any theme), and/or add CSS selectors (e.g. <code>#comment</code>) for a live counter on public forms.', 'flowread' ),
				__( 'Test your limits in the live preview box, save, then open the editor or the form.', 'flowread' ),
			],
			'render'      => [ $this, 'render_settings' ],
			'preview'     => [ $this, 'render_preview' ],
			'save'        => [ $this, 'save_settings' ],
			'set_enabled' => [ __CLASS__, 'set_enabled' ],
		];

		return $features;
	}

	/**
	 * Display-mode choices.
	 *
	 * @return array
	 */
	private static function display_modes() {
		return [
			'inline'   => __( 'Inline', 'flowread' ),
			'floating' => __( 'Floating badge', 'flowread' ),
		];
	}

	/**
	 * Floating-position choices.
	 *
	 * @return array
	 */
	private static function floating_positions() {
		return [
			'bottom-right' => __( 'Bottom right', 'flowread' ),
			'bottom-left'  => __( 'Bottom left', 'flowread' ),
			'top-right'    => __( 'Top right', 'flowread' ),
			'top-left'     => __( 'Top left', 'flowread' ),
		];
	}

	/**
	 * Settings cards (two tabs: Editor / Frontend).
	 */
	public function render_settings() {
		$b = $this->get_backend_options();
		$f = $this->get_frontend_options();
		?>
		<div class="fr-tabs" role="tablist" data-fr-tabs>
			<button type="button" class="fr-tabs__tab is-active" role="tab" aria-selected="true" data-fr-tab="editor">
				<?php UI::icon( 'edit', 16 ); ?><?php esc_html_e( 'Post editor', 'flowread' ); ?>
			</button>
			<button type="button" class="fr-tabs__tab" role="tab" aria-selected="false" data-fr-tab="frontend">
				<?php UI::icon( 'globe', 16 ); ?><?php esc_html_e( 'Frontend', 'flowread' ); ?>
			</button>
		</div>

		<div class="fr-tab-panel" role="tabpanel" data-fr-panel="editor">
			<?php
			UI::card_open( __( 'Where it appears', 'flowread' ), __( 'The counter shows on the add/edit screen (block editor and classic editor).', 'flowread' ), 'layout' );
			UI::field(
				[
					'type'       => 'post_types',
					'layout'     => 'stacked',
					'name'       => self::BACKEND_OPTION_KEY . '[post_types]',
					'label'      => __( 'Post types', 'flowread' ),
					'value'      => $this->get_selected_post_types(),
					'empty_hint' => __( 'Select at least one post type to show the counter in the editor.', 'flowread' ),
				]
			);
			UI::field(
				[
					'type'  => 'toggle',
					'name'  => self::BACKEND_OPTION_KEY . '[show_word_count_column]',
					'label' => __( 'Word count column', 'flowread' ),
					'help'  => __( 'Adds a "Word Count" column to the posts list.', 'flowread' ),
					'value' => ! empty( $b['show_word_count_column'] ),
				]
			);
			UI::card_close();

			$this->render_limit_cards( $b, self::BACKEND_OPTION_KEY, true );
			?>
		</div>

		<div class="fr-tab-panel" role="tabpanel" data-fr-panel="frontend" hidden>
			<?php
			UI::card_open( __( 'Post content', 'flowread' ), __( 'Show the word count of the post itself to visitors. Works with any theme, no CSS selector needed.', 'flowread' ), 'layout' );
			UI::field(
				[
					'type'       => 'post_types',
					'layout'     => 'stacked',
					'name'       => self::FRONTEND_OPTION_KEY . '[content_post_types]',
					'label'      => __( 'Post types', 'flowread' ),
					'value'      => $this->get_content_post_types(),
					'empty_hint' => __( 'Pick the post types whose single pages show the content word count. Leave all off to skip it.', 'flowread' ),
				]
			);
			UI::card_close();

			UI::card_open( __( 'Target fields', 'flowread' ), __( 'Optional: count words in form fields (comments, reviews) or in other page elements.', 'flowread' ), 'target' );
			UI::field(
				[
					'type'        => 'textarea',
					'layout'      => 'stacked',
					'name'        => self::FRONTEND_OPTION_KEY . '[selectors]',
					'label'       => __( 'CSS selectors', 'flowread' ),
					'help'        => __( 'The counter counts the words inside each matching element. A textarea or input (e.g. <code>#comment</code>) gets a live count while visitors type; any other element (e.g. <code>.entry-content</code>) shows the word count of its content. Separate multiple selectors with commas. Selectors that match nothing on a page are skipped. Leave empty if you only need the post content count above.', 'flowread' ),
					'value'       => isset( $f['selectors'] ) ? $f['selectors'] : '',
					'placeholder' => '#comment, .my-field',
				]
			);
			UI::card_close();

			$this->render_limit_cards( $f, self::FRONTEND_OPTION_KEY, false );
			?>
		</div>
		<?php
	}

	/**
	 * Limits, behaviour and appearance cards for one context.
	 *
	 * @param array  $opts    Saved options.
	 * @param string $name    Option key (input name prefix).
	 * @param bool   $backend Backend context.
	 */
	private function render_limit_cards( $opts, $name, $backend ) {
		UI::card_open( __( 'Word limits', 'flowread' ), __( 'Use 0 to disable a limit.', 'flowread' ), 'sliders' );

		UI::field(
			[
				'type'  => 'number',
				'name'  => $name . '[min_words]',
				'label' => __( 'Minimum words', 'flowread' ),
				'help'  => $backend
					? __( 'Editors are asked to reach this before publishing.', 'flowread' )
					: __( 'Form fields can\'t be submitted below this; page content only shows the status.', 'flowread' ),
				'value' => isset( $opts['min_words'] ) ? absint( $opts['min_words'] ) : 0,
				'min'   => 0,
				'unit'  => __( 'words', 'flowread' ),
			]
		);

		UI::field(
			[
				'type'  => 'number',
				'name'  => $name . '[max_words]',
				'label' => __( 'Maximum words', 'flowread' ),
				'value' => isset( $opts['max_words'] ) ? absint( $opts['max_words'] ) : 0,
				'min'   => 0,
				'unit'  => __( 'words', 'flowread' ),
			]
		);

		UI::subheading( __( 'Counting rules', 'flowread' ) );

		UI::field(
			[
				'type'  => 'toggle',
				'name'  => $name . '[exclude_shortcodes]',
				'label' => __( 'Ignore shortcodes', 'flowread' ),
				'value' => ! empty( $opts['exclude_shortcodes'] ),
			]
		);

		UI::field(
			[
				'type'  => 'toggle',
				'name'  => $name . '[exclude_numbers]',
				'label' => __( 'Ignore numbers', 'flowread' ),
				'value' => ! empty( $opts['exclude_numbers'] ),
			]
		);

		UI::field(
			[
				'type'  => 'toggle',
				'name'  => $name . '[exclude_html]',
				'label' => __( 'Ignore HTML tags', 'flowread' ),
				'value' => ! empty( $opts['exclude_html'] ),
			]
		);

		UI::card_close();

		UI::card_open( __( 'Counter display', 'flowread' ), __( 'How the counter looks and where it sits.', 'flowread' ), 'palette' );

		UI::field(
			[
				'type'    => 'segmented',
				'name'    => $name . '[display_mode]',
				'label'   => __( 'Display mode', 'flowread' ),
				'help'    => $backend
					? __( 'Inline sits at the top right of the editor; floating stays fixed in a screen corner.', 'flowread' )
					: __( 'Inline sits below the field or content. Floating is anchored to a corner of a form field, or fixed in a screen corner for page content.', 'flowread' ),
				'value'   => isset( $opts['display_mode'] ) ? $opts['display_mode'] : 'inline',
				'options' => self::display_modes(),
			]
		);

		UI::field(
			[
				'type'    => 'select',
				'name'    => $name . '[floating_position]',
				'label'   => __( 'Badge corner', 'flowread' ),
				'value'   => isset( $opts['floating_position'] ) ? $opts['floating_position'] : 'bottom-right',
				'options' => self::floating_positions(),
				'show_if' => [ $name . '[display_mode]' => 'floating' ],
			]
		);

		UI::field(
			[
				'type'  => 'toggle',
				'name'  => $name . '[show_progress_bar]',
				'label' => __( 'Progress bar', 'flowread' ),
				'help'  => __( 'A mini bar that fills towards the limit.', 'flowread' ),
				'value' => ! empty( $opts['show_progress_bar'] ),
			]
		);

		UI::field(
			[
				'type'  => 'range',
				'name'  => $name . '[font_size]',
				'label' => __( 'Font size', 'flowread' ),
				'value' => ! empty( $opts['font_size'] ) ? absint( $opts['font_size'] ) : 13,
				'min'   => 8,
				'max'   => 32,
				'unit'  => 'px',
			]
		);

		$colors = [
			'bg_color'          => [ __( 'Background', 'flowread' ), '#ffffff' ],
			'text_color'        => [ __( 'Text color', 'flowread' ), '#333333' ],
			'progress_color'    => [ __( 'Progress color', 'flowread' ), '#007cba' ],
			'progress_bg_color' => [ __( 'Progress track', 'flowread' ), '#e0e0e0' ],
		];

		foreach ( $colors as $key => $color ) {
			UI::field(
				[
					'type'    => 'color',
					'name'    => $name . '[' . $key . ']',
					'label'   => $color[0],
					'value'   => ! empty( $opts[ $key ] ) ? $opts[ $key ] : $color[1],
					'default' => $color[1],
					'show_if' => 0 === strpos( $key, 'progress' ) ? [ $name . '[show_progress_bar]' => '1' ] : [],
				]
			);
		}

		UI::card_close();
	}

	/**
	 * Live preview panel.
	 */
	public function render_preview() {
		UI::preview_open();
		?>
		<div class="fr-dwc-preview" data-fr-preview="dynamic_word_counter">
			<p class="fr-dwc-preview__context" data-dwc-context></p>
			<div class="fr-dwc-preview__field">
				<textarea rows="6" aria-label="<?php esc_attr_e( 'Type here to test the counter', 'flowread' ); ?>" data-dwc-input><?php esc_html_e( 'Start typing here to try the counter. Every word you add updates the count, the status and the progress bar in real time, exactly like your editors and visitors will see it.', 'flowread' ); ?></textarea>
				<div class="fr-dwc-widget" data-dwc-widget>
					<div class="fr-dwc-widget__row">
						<span><?php esc_html_e( 'Word Count', 'flowread' ); ?>: <strong data-dwc-count>0</strong> <?php esc_html_e( 'words', 'flowread' ); ?></span>
						<span class="fr-dwc-widget__limits" data-dwc-limits></span>
						<span class="fr-dwc-widget__status" data-dwc-status></span>
					</div>
					<div class="fr-dwc-widget__track" data-dwc-track><div class="fr-dwc-widget__fill" data-dwc-fill></div></div>
				</div>
			</div>
		</div>
		<?php
		UI::preview_close( __( 'Type in the box to test your limits.', 'flowread' ) );
	}

	/**
	 * Sanitize one context's options.
	 *
	 * @param array $raw     Raw input.
	 * @param bool  $backend Backend context.
	 * @return array
	 */
	private function sanitize_context( $raw, $backend ) {
		$raw      = is_array( $raw ) ? $raw : [];
		$defaults = [
			'bg_color'          => '#ffffff',
			'text_color'        => '#333333',
			'progress_color'    => '#007cba',
			'progress_bg_color' => '#e0e0e0',
		];

		$clean = [];

		if ( $backend ) {
			$public_types        = array_keys( get_post_types( [ 'public' => true ] ) );
			$clean['post_types'] = isset( $raw['post_types'] )
				? array_values( array_intersect( array_map( 'sanitize_key', (array) $raw['post_types'] ), $public_types ) )
				: [];
		} else {
			$clean['selectors'] = isset( $raw['selectors'] ) ? sanitize_textarea_field( $raw['selectors'] ) : '';

			$public_types                = array_keys( get_post_types( [ 'public' => true ] ) );
			$clean['content_post_types'] = isset( $raw['content_post_types'] )
				? array_values( array_intersect( array_map( 'sanitize_key', (array) $raw['content_post_types'] ), $public_types ) )
				: [];
		}

		$clean['min_words']         = isset( $raw['min_words'] ) ? absint( $raw['min_words'] ) : 0;
		$clean['max_words']         = isset( $raw['max_words'] ) ? absint( $raw['max_words'] ) : 0;
		$clean['display_mode']      = isset( $raw['display_mode'] ) && array_key_exists( $raw['display_mode'], self::display_modes() ) ? $raw['display_mode'] : 'inline';
		$clean['floating_position'] = isset( $raw['floating_position'] ) && array_key_exists( $raw['floating_position'], self::floating_positions() ) ? $raw['floating_position'] : 'bottom-right';

		foreach ( [ 'show_progress_bar', 'exclude_html', 'exclude_shortcodes', 'exclude_numbers' ] as $flag ) {
			$clean[ $flag ] = ! empty( $raw[ $flag ] ) ? 1 : 0;
		}
		if ( $backend ) {
			$clean['show_word_count_column'] = ! empty( $raw['show_word_count_column'] ) ? 1 : 0;
		}

		foreach ( $defaults as $key => $fallback ) {
			$color         = isset( $raw[ $key ] ) ? sanitize_hex_color( $raw[ $key ] ) : '';
			$clean[ $key ] = $color ? $color : $fallback;
		}

		$clean['font_size'] = isset( $raw['font_size'] ) ? min( 32, max( 8, absint( $raw['font_size'] ) ) ) : 13;

		return $clean;
	}

	/**
	 * Save settings from the request.
	 *
	 * @param array $request Unslashed $_POST.
	 */
	public function save_settings( $request ) {
		$backend            = $this->sanitize_context( isset( $request[ self::BACKEND_OPTION_KEY ] ) ? $request[ self::BACKEND_OPTION_KEY ] : [], true );
		$backend['enabled'] = self::is_enabled() ? 1 : 0;

		update_option( self::BACKEND_OPTION_KEY, $backend );
		update_option(
			self::FRONTEND_OPTION_KEY,
			$this->sanitize_context( isset( $request[ self::FRONTEND_OPTION_KEY ] ) ? $request[ self::FRONTEND_OPTION_KEY ] : [], false )
		);
	}
}
