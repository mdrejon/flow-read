<?php
/**
 * Admin Handler Class
 *
 * Owns the FlowRead admin app: menu pages, the shared app shell (top bar,
 * sidebar navigation, toasts), the Dashboard and Help screens, and the
 * save / enable-disable endpoints used by every feature.
 *
 * Features plug in through the `flowread_admin_features` filter. Each feature
 * keeps its own option key and data structure; this class never touches the
 * stored values directly, it only calls the feature's callbacks.
 *
 * @package FlowRead\Admin
 * @since   1.0.0
 */

namespace FlowRead\Admin;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin Class
 */
class Admin {

	/**
	 * Slug of the top-level menu page (kept from 1.0.x so old links work).
	 */
	const MENU_SLUG = 'flowread-settings';

	/**
	 * Slug of the help page.
	 */
	const HELP_SLUG = 'flowread-help';

	/**
	 * Nonce action shared by all admin requests.
	 */
	const NONCE = 'flowread_admin';

	/**
	 * Page hook suffixes registered by this class.
	 *
	 * @var string[]
	 */
	private $page_hooks = [];

	/**
	 * Constructor
	 */
	public function __construct() {
		$this->init_hooks();

		// Initialize the plugin tracker
		$this->flowread_init_tracker_flowread();
	}

	/**
	 * Initialize hooks
	 *
	 * @return void
	 */
	private function init_hooks() {
		add_action( 'admin_menu', [ $this, 'add_menu' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_assets' ] );
		add_action( 'admin_head', [ $this, 'menu_icon_css' ] );
		add_filter( 'admin_body_class', [ $this, 'body_class' ] );
		add_filter( 'plugin_action_links_' . plugin_basename( FLOWREAD_PLUGIN_DIR . 'flow-read.php' ), [ $this, 'action_links' ] );

		add_action( 'wp_ajax_flowread_save_settings', [ $this, 'ajax_save_settings' ] );
		add_action( 'wp_ajax_flowread_toggle_feature', [ $this, 'ajax_toggle_feature' ] );
		add_action( 'admin_post_flowread_save_settings', [ $this, 'post_save_settings' ] );
	}

	// ---------------------------------------------------------------------
	// Branding
	// ---------------------------------------------------------------------

	/**
	 * URL of the FlowRead brand icon.
	 *
	 * @param bool $animated Animated GIF (true) or still PNG (false).
	 * @return string
	 */
	public static function brand_icon_url( $animated = false ) {
		return FLOWREAD_PLUGIN_URL . 'assets/admin/images/' . ( $animated ? 'icon.gif' : 'icon.png' ) . '?ver=' . FLOWREAD_VERSION;
	}

	/**
	 * Size the brand icon in the WordPress admin menu (shown on every admin page).
	 * WordPress dims menu images and does not size them, so a full-colour
	 * 256 px icon needs these rules.
	 *
	 * @return void
	 */
	public function menu_icon_css() {
		?>
		<style id="flowread-menu-icon">
			#toplevel_page_<?php echo esc_attr( self::MENU_SLUG ); ?> .wp-menu-image img {
				width: 20px;
				height: 20px;
				padding: 7px 0 0;
				opacity: 1;
				border-radius: 5px;
				box-sizing: content-box;
			}
		</style>
		<?php
	}

	// ---------------------------------------------------------------------
	// Feature registry
	// ---------------------------------------------------------------------

	/**
	 * Return all registered features, sorted.
	 *
	 * Each feature array:
	 *  - title, menu_title, description, icon, order, badge
	 *  - enabled (bool), status (string), needs_setup (bool), metric (array)
	 *  - render (callable)   prints settings cards inside the shared <form>
	 *  - preview (callable)  optional, prints the live preview panel
	 *  - save (callable)     receives the unslashed $_POST array
	 *  - set_enabled (callable) receives bool
	 *
	 * @return array<string,array>
	 */
	public function get_features() {
		/**
		 * Filter the FlowRead admin features.
		 *
		 * @param array $features Features keyed by id.
		 */
		$features = (array) apply_filters( 'flowread_admin_features', [] );

		foreach ( $features as $id => $feature ) {
			$features[ $id ] = wp_parse_args(
				$feature,
				[
					'id'          => $id,
					'title'       => $id,
					'menu_title'  => '',
					'description' => '',
					'icon'        => 'settings',
					'order'       => 50,
					'badge'       => '',
					'enabled'     => false,
					'status'      => '',
					'needs_setup' => false,
					'metric'      => [],
					'guide'       => [],
					'shortcodes'  => [],
					'render'      => null,
					'preview'     => null,
					'save'        => null,
					'set_enabled' => null,
				]
			);
			$features[ $id ]['id']   = $id;
			$features[ $id ]['slug'] = 'flowread-' . $id;
			if ( '' === $features[ $id ]['menu_title'] ) {
				$features[ $id ]['menu_title'] = $features[ $id ]['title'];
			}
		}

		uasort(
			$features,
			static function ( $a, $b ) {
				return (int) $a['order'] - (int) $b['order'];
			}
		);

		return $features;
	}

	/**
	 * Return one feature or null.
	 *
	 * @param string $id Feature id.
	 * @return array|null
	 */
	public function get_feature( $id ) {
		$features = $this->get_features();
		return isset( $features[ $id ] ) ? $features[ $id ] : null;
	}

	/**
	 * Public, client-safe state of a feature.
	 *
	 * @param array $feature Feature.
	 * @return array
	 */
	private function feature_state( $feature ) {
		return [
			'id'         => $feature['id'],
			'enabled'    => (bool) $feature['enabled'],
			'status'     => $feature['status'],
			'needsSetup' => (bool) $feature['needs_setup'],
		];
	}

	// ---------------------------------------------------------------------
	// Menu & assets
	// ---------------------------------------------------------------------

	/**
	 * Add admin menu
	 *
	 * @return void
	 */
	public function add_menu() {
		$this->page_hooks[] = add_menu_page(
			__( 'FlowRead', 'flowread' ),
			__( 'FlowRead', 'flowread' ),
			'manage_options',
			self::MENU_SLUG,
			[ $this, 'render_page' ],
			self::brand_icon_url(),
			30
		);

		$this->page_hooks[] = add_submenu_page(
			self::MENU_SLUG,
			__( 'FlowRead Dashboard', 'flowread' ),
			__( 'Dashboard', 'flowread' ),
			'manage_options',
			self::MENU_SLUG,
			[ $this, 'render_page' ]
		);

		// Addon pages are not added to the WP menu (the list would grow with
		// every addon). They live under the Dashboard: ?page=flowread-settings&tab={id}.

		$this->page_hooks[] = add_submenu_page(
			self::MENU_SLUG,
			__( 'Help – FlowRead', 'flowread' ),
			__( 'Help', 'flowread' ),
			'manage_options',
			self::HELP_SLUG,
			[ $this, 'render_page' ]
		);
	}

	/**
	 * Is the current screen one of ours?
	 *
	 * @param string $hook Page hook suffix.
	 * @return bool
	 */
	private function is_flowread_screen( $hook = '' ) {
		if ( '' === $hook ) {
			$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
			$hook   = $screen ? $screen->id : '';
		}
		return in_array( $hook, array_filter( $this->page_hooks ), true );
	}

	/**
	 * Enqueue admin assets
	 *
	 * @param string $hook Current admin page hook
	 * @return void
	 */
	public function enqueue_assets( $hook ) {
		if ( ! $this->is_flowread_screen( $hook ) ) {
			return;
		}

		wp_enqueue_style(
			'flowread-admin',
			FLOWREAD_PLUGIN_URL . 'assets/admin/css/admin.css',
			[],
			FLOWREAD_VERSION
		);

		// Coloris colour picker (MIT, bundled locally in assets/vendor/coloris).
		wp_enqueue_style(
			'flowread-coloris',
			FLOWREAD_PLUGIN_URL . 'assets/vendor/coloris/coloris.css',
			[],
			'0.26.0'
		);

		wp_enqueue_script(
			'flowread-coloris',
			FLOWREAD_PLUGIN_URL . 'assets/vendor/coloris/coloris.js',
			[],
			'0.26.0',
			true
		);

		wp_enqueue_script(
			'flowread-admin',
			FLOWREAD_PLUGIN_URL . 'assets/admin/js/admin.js',
			[ 'flowread-coloris' ],
			FLOWREAD_VERSION,
			true
		);

		wp_localize_script(
			'flowread-admin',
			'flowreadAdmin',
			[
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( self::NONCE ),
				'i18n'    => [
					'saving'       => __( 'Saving…', 'flowread' ),
					'save'         => __( 'Save changes', 'flowread' ),
					'saved'        => __( 'Settings saved', 'flowread' ),
					'done'         => __( 'Done', 'flowread' ),
					'error'        => __( 'Something went wrong. Please try again.', 'flowread' ),
					'enabled'      => __( 'enabled', 'flowread' ),
					'disabled'     => __( 'disabled', 'flowread' ),
					'on'           => __( 'On', 'flowread' ),
					'off'          => __( 'Off', 'flowread' ),
					'unsaved'      => __( 'You have unsaved changes', 'flowread' ),
					'leaveWarning' => __( 'You have unsaved changes. Leave anyway?', 'flowread' ),
					'words'        => __( 'words', 'flowread' ),
					'tooShort'     => __( 'Too short', 'flowread' ),
					'tooLong'      => __( 'Too long', 'flowread' ),
					'withinRange'  => __( 'Within range', 'flowread' ),
				],
			]
		);
	}

	/**
	 * Add a body class on FlowRead screens.
	 *
	 * @param string $classes Space separated classes.
	 * @return string
	 */
	public function body_class( $classes ) {
		if ( $this->is_flowread_screen() ) {
			$classes .= ' flowread-admin-screen';
		}
		return $classes;
	}

	/**
	 * Add a "Settings" link on the Plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public function action_links( $links ) {
		array_unshift(
			$links,
			sprintf(
				'<a href="%s">%s</a>',
				esc_url( admin_url( 'admin.php?page=' . self::MENU_SLUG ) ),
				esc_html__( 'Settings', 'flowread' )
			)
		);
		return $links;
	}

	// ---------------------------------------------------------------------
	// Routing & shell
	// ---------------------------------------------------------------------

	/**
	 * Resolve which view to show: 'dashboard', 'help' or a feature id.
	 *
	 * @return string
	 */
	private function current_view() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only routing.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : self::MENU_SLUG;
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
		// phpcs:enable

		if ( self::HELP_SLUG === $page ) {
			return 'help';
		}

		$features = $this->get_features();

		// Addon pages: ?page=flowread-settings&tab={id} (same URLs as 1.0.x).
		if ( $tab && isset( $features[ $tab ] ) ) {
			return $tab;
		}

		return 'dashboard';
	}

	/**
	 * URL of a view.
	 *
	 * @param string $view dashboard|help|addon id.
	 * @return string
	 */
	public static function view_url( $view ) {
		if ( 'dashboard' === $view ) {
			return admin_url( 'admin.php?page=' . self::MENU_SLUG );
		}
		if ( 'help' === $view ) {
			return admin_url( 'admin.php?page=' . self::HELP_SLUG );
		}
		return admin_url( 'admin.php?page=' . self::MENU_SLUG . '&tab=' . rawurlencode( $view ) );
	}

	/**
	 * Render the admin app (all pages share this shell).
	 *
	 * @return void
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$view     = $this->current_view();
		$features = $this->get_features();
		?>
		<div class="wrap fr-wrap">
			<h1 class="screen-reader-text"><?php esc_html_e( 'FlowRead', 'flowread' ); ?></h1>
			<hr class="wp-header-end" />

			<div class="fr-app">
				<header class="fr-topbar">
					<a class="fr-brand" href="<?php echo esc_url( self::view_url( 'dashboard' ) ); ?>">
						<span class="fr-brand__mark">
							<picture>
								<?php // Still icon for visitors who prefer less motion. ?>
								<source srcset="<?php echo esc_url( self::brand_icon_url() ); ?>" media="(prefers-reduced-motion: reduce)" />
								<img src="<?php echo esc_url( self::brand_icon_url( true ) ); ?>" width="34" height="34" alt="" />
							</picture>
						</span>
						<span class="fr-brand__name"><?php esc_html_e( 'FlowRead', 'flowread' ); ?></span>
						<span class="fr-brand__version">v<?php echo esc_html( FLOWREAD_VERSION ); ?></span>
					</a>
					<div class="fr-topbar__actions">
						<a class="fr-topbar__link" href="<?php echo esc_url( self::view_url( 'help' ) ); ?>">
							<?php UI::icon( 'help', 16 ); ?><span><?php esc_html_e( 'Help', 'flowread' ); ?></span>
						</a>
						<a class="fr-topbar__link" href="<?php echo esc_url( home_url( '/' ) ); ?>" target="_blank" rel="noopener noreferrer">
							<?php UI::icon( 'external', 16 ); ?><span><?php esc_html_e( 'View site', 'flowread' ); ?></span>
						</a>
					</div>
				</header>

				<div class="fr-layout">
					<?php $this->render_sidebar( $view, $features ); ?>

					<main class="fr-main" id="fr-main">
						<?php
						if ( 'dashboard' === $view ) {
							$this->render_dashboard( $features );
						} elseif ( 'help' === $view ) {
							$this->render_help( $features );
						} else {
							$this->render_feature( $features[ $view ] );
						}
						?>
					</main>
				</div>
			</div>

			<div class="fr-toasts" aria-live="polite" aria-atomic="true"></div>
		</div>
		<?php
	}

	/**
	 * Sidebar navigation.
	 *
	 * @param string $view     Current view.
	 * @param array  $features Features.
	 */
	private function render_sidebar( $view, $features ) {
		?>
		<nav class="fr-sidebar" aria-label="<?php esc_attr_e( 'FlowRead navigation', 'flowread' ); ?>">
			<ul class="fr-nav">
				<li>
					<a class="fr-nav__item<?php echo 'dashboard' === $view ? ' is-active' : ''; ?>" href="<?php echo esc_url( self::view_url( 'dashboard' ) ); ?>"<?php echo 'dashboard' === $view ? ' aria-current="page"' : ''; ?>>
						<?php UI::icon( 'dashboard', 18 ); ?>
						<span><?php esc_html_e( 'Dashboard', 'flowread' ); ?></span>
					</a>
				</li>
			</ul>

			<p class="fr-nav__group"><?php esc_html_e( 'Addons', 'flowread' ); ?></p>
			<ul class="fr-nav">
				<?php foreach ( $features as $feature ) : ?>
					<?php $active = $view === $feature['id']; ?>
					<li>
						<a class="fr-nav__item<?php echo $active ? ' is-active' : ''; ?>" href="<?php echo esc_url( self::view_url( $feature['id'] ) ); ?>"<?php echo $active ? ' aria-current="page"' : ''; ?> data-fr-nav="<?php echo esc_attr( $feature['id'] ); ?>">
							<?php UI::icon( $feature['icon'], 18 ); ?>
							<span><?php echo esc_html( $feature['menu_title'] ); ?></span>
							<span class="fr-dot<?php echo $feature['enabled'] ? ' is-on' : ''; ?>" title="<?php echo esc_attr( $feature['enabled'] ? __( 'On', 'flowread' ) : __( 'Off', 'flowread' ) ); ?>"></span>
						</a>
					</li>
				<?php endforeach; ?>
			</ul>

			<p class="fr-nav__group"><?php esc_html_e( 'Support', 'flowread' ); ?></p>
			<ul class="fr-nav">
				<li>
					<a class="fr-nav__item<?php echo 'help' === $view ? ' is-active' : ''; ?>" href="<?php echo esc_url( self::view_url( 'help' ) ); ?>"<?php echo 'help' === $view ? ' aria-current="page"' : ''; ?>>
						<?php UI::icon( 'help', 18 ); ?>
						<span><?php esc_html_e( 'Help & Guides', 'flowread' ); ?></span>
					</a>
				</li>
			</ul>
		</nav>
		<?php
	}

	// ---------------------------------------------------------------------
	// Dashboard
	// ---------------------------------------------------------------------

	/**
	 * Dashboard view.
	 *
	 * @param array $features Features.
	 */
	private function render_dashboard( $features ) {
		$total   = count( $features );
		$active  = count( array_filter( wp_list_pluck( $features, 'enabled' ) ) );
		$percent = $total ? round( ( $active / $total ) * 100 ) : 0;
		$user    = wp_get_current_user();

		$latest      = get_posts(
			[
				'numberposts' => 1,
				'post_status' => 'publish',
				'fields'      => 'ids',
			]
		);
		$latest_link = $latest ? get_permalink( $latest[0] ) : home_url( '/' );

		$configured = false;
		foreach ( $features as $feature ) {
			if ( $feature['enabled'] && ! $feature['needs_setup'] ) {
				$configured = true;
				break;
			}
		}
		?>
		<div class="fr-page-head">
			<div>
				<p class="fr-eyebrow"><?php esc_html_e( 'Dashboard', 'flowread' ); ?></p>
				<h2 class="fr-page-title">
					<?php
					/* translators: %s: user display name */
					printf( esc_html__( 'Welcome back, %s', 'flowread' ), esc_html( $user->display_name ) );
					?>
				</h2>
				<p class="fr-page-desc"><?php esc_html_e( 'Turn reading features on or off and fine-tune how each one looks on your site.', 'flowread' ); ?></p>
			</div>
		</div>

		<div class="fr-stats">
			<div class="fr-stat fr-stat--hero">
				<div class="fr-ring" style="--fr-ring: <?php echo absint( $percent ); ?>;" data-fr-ring>
					<span class="fr-ring__value" data-fr-active-count><?php echo absint( $active ); ?></span><span class="fr-ring__total">/<?php echo absint( $total ); ?></span>
				</div>
				<div>
					<p class="fr-stat__label"><?php esc_html_e( 'Active features', 'flowread' ); ?></p>
					<p class="fr-stat__hint">
						<?php
						echo esc_html(
							$active
								? __( 'Readers see these features on your site right now.', 'flowread' )
								: __( 'Nothing is shown to readers yet. Turn on a feature below.', 'flowread' )
						);
						?>
					</p>
				</div>
			</div>
			<?php foreach ( $features as $feature ) : ?>
				<?php if ( ! empty( $feature['metric'] ) ) : ?>
					<div class="fr-stat">
						<span class="fr-stat__icon"><?php UI::icon( $feature['icon'], 18 ); ?></span>
						<p class="fr-stat__value"><?php echo esc_html( $feature['metric']['value'] ); ?></p>
						<p class="fr-stat__label"><?php echo esc_html( $feature['metric']['label'] ); ?></p>
					</div>
				<?php endif; ?>
			<?php endforeach; ?>
			<div class="fr-stat">
				<span class="fr-stat__icon"><?php UI::icon( 'zap', 18 ); ?></span>
				<p class="fr-stat__value">v<?php echo esc_html( FLOWREAD_VERSION ); ?></p>
				<p class="fr-stat__label"><?php esc_html_e( 'Plugin version', 'flowread' ); ?></p>
			</div>
		</div>

		<div class="fr-section-head">
			<h3><?php esc_html_e( 'Addons', 'flowread' ); ?></h3>
			<p><?php esc_html_e( 'Switch an addon on to show it to readers, or open it to configure. Settings are kept when an addon is off.', 'flowread' ); ?></p>
		</div>

		<div class="fr-feature-grid">
			<?php foreach ( $features as $feature ) : ?>
				<article class="fr-feature-card<?php echo $feature['enabled'] ? ' is-on' : ''; ?>" data-fr-feature-card="<?php echo esc_attr( $feature['id'] ); ?>">
					<div class="fr-feature-card__top">
						<span class="fr-feature-card__icon"><?php UI::icon( $feature['icon'], 22 ); ?></span>
						<?php $this->render_feature_toggle( $feature, 'card' ); ?>
					</div>
					<h4 class="fr-feature-card__title">
						<?php echo esc_html( $feature['title'] ); ?>
						<?php if ( $feature['badge'] ) : ?>
							<span class="fr-badge"><?php echo esc_html( $feature['badge'] ); ?></span>
						<?php endif; ?>
					</h4>
					<p class="fr-feature-card__desc"><?php echo esc_html( $feature['description'] ); ?></p>
					<div class="fr-feature-card__foot">
						<?php $this->render_status_chip( $feature ); ?>
						<a class="fr-link" href="<?php echo esc_url( self::view_url( $feature['id'] ) ); ?>">
							<?php esc_html_e( 'Configure', 'flowread' ); ?><?php UI::icon( 'arrow', 16 ); ?>
						</a>
					</div>
				</article>
			<?php endforeach; ?>
		</div>

		<div class="fr-dash-columns">
			<section class="fr-card">
				<header class="fr-card__header">
					<span class="fr-card__icon"><?php UI::icon( 'check', 18 ); ?></span>
					<div>
						<h2 class="fr-card__title"><?php esc_html_e( 'Getting started', 'flowread' ); ?></h2>
						<p class="fr-card__desc"><?php esc_html_e( 'Three quick steps to a better reading experience.', 'flowread' ); ?></p>
					</div>
				</header>
				<div class="fr-card__body">
					<ol class="fr-steps">
						<li class="<?php echo $active ? 'is-done' : ''; ?>">
							<span class="fr-steps__mark"><?php UI::icon( 'check', 14 ); ?></span>
							<div>
								<strong><?php esc_html_e( 'Turn on a feature', 'flowread' ); ?></strong>
								<p><?php esc_html_e( 'Use the switches above. Reading Progress Bar and Article Read Time are good first picks.', 'flowread' ); ?></p>
							</div>
						</li>
						<li class="<?php echo $configured ? 'is-done' : ''; ?>">
							<span class="fr-steps__mark"><?php UI::icon( 'check', 14 ); ?></span>
							<div>
								<strong><?php esc_html_e( 'Choose where it appears', 'flowread' ); ?></strong>
								<p><?php esc_html_e( 'Open a feature and pick the post types and positions you want.', 'flowread' ); ?></p>
							</div>
						</li>
						<li>
							<span class="fr-steps__mark"><?php UI::icon( 'check', 14 ); ?></span>
							<div>
								<strong><?php esc_html_e( 'See it live', 'flowread' ); ?></strong>
								<p>
									<a class="fr-link" href="<?php echo esc_url( $latest_link ); ?>" target="_blank" rel="noopener noreferrer">
										<?php esc_html_e( 'Open your latest post', 'flowread' ); ?><?php UI::icon( 'external', 14 ); ?>
									</a>
								</p>
							</div>
						</li>
					</ol>
				</div>
			</section>

			<section class="fr-card">
				<header class="fr-card__header">
					<span class="fr-card__icon"><?php UI::icon( 'code', 18 ); ?></span>
					<div>
						<h2 class="fr-card__title"><?php esc_html_e( 'Shortcodes & blocks', 'flowread' ); ?></h2>
						<p class="fr-card__desc"><?php esc_html_e( 'Place features anywhere in your content.', 'flowread' ); ?></p>
					</div>
				</header>
				<div class="fr-card__body">
					<?php $this->render_shortcode_list( $features ); ?>
					<a class="fr-link" href="<?php echo esc_url( self::view_url( 'help' ) ); ?>"><?php esc_html_e( 'Addon guides and help', 'flowread' ); ?><?php UI::icon( 'arrow', 16 ); ?></a>
				</div>
			</section>
		</div>
		<?php
	}

	/**
	 * Enable/disable switch for a feature (AJAX).
	 *
	 * @param array  $feature Feature.
	 * @param string $context card|header.
	 */
	private function render_feature_toggle( $feature, $context = 'card' ) {
		$id = 'fr-toggle-' . $context . '-' . $feature['id'];
		?>
		<label class="fr-switch fr-switch--<?php echo esc_attr( $context ); ?>" for="<?php echo esc_attr( $id ); ?>">
			<span class="screen-reader-text">
				<?php
				/* translators: %s: feature name */
				printf( esc_html__( 'Enable %s', 'flowread' ), esc_html( $feature['title'] ) );
				?>
			</span>
			<?php if ( 'header' === $context ) : ?>
				<span class="fr-switch__text" data-fr-switch-text><?php echo $feature['enabled'] ? esc_html__( 'On', 'flowread' ) : esc_html__( 'Off', 'flowread' ); ?></span>
			<?php endif; ?>
			<input type="checkbox" id="<?php echo esc_attr( $id ); ?>" data-fr-toggle="<?php echo esc_attr( $feature['id'] ); ?>" data-fr-title="<?php echo esc_attr( $feature['title'] ); ?>" <?php checked( $feature['enabled'] ); ?> />
			<span class="fr-switch__track" aria-hidden="true"><span class="fr-switch__thumb"></span></span>
		</label>
		<?php
	}

	/**
	 * Status chip for a feature.
	 *
	 * @param array $feature Feature.
	 */
	private function render_status_chip( $feature ) {
		if ( ! $feature['enabled'] ) {
			$tone = 'off';
			$text = __( 'Off', 'flowread' );
		} elseif ( $feature['needs_setup'] ) {
			$tone = 'warning';
			$text = $feature['status'] ? $feature['status'] : __( 'Needs setup', 'flowread' );
		} else {
			$tone = 'on';
			$text = $feature['status'] ? $feature['status'] : __( 'Active', 'flowread' );
		}
		?>
		<span class="fr-status fr-status--<?php echo esc_attr( $tone ); ?>" data-fr-status="<?php echo esc_attr( $feature['id'] ); ?>"><span class="fr-dot"></span><span data-fr-status-text><?php echo esc_html( $text ); ?></span></span>
		<?php
	}

	/**
	 * Shortcode / block reference list, collected from every addon.
	 *
	 * @param array $features Features.
	 */
	private function render_shortcode_list( $features ) {
		$items = [];
		foreach ( $features as $feature ) {
			foreach ( (array) $feature['shortcodes'] as $shortcode ) {
				$items[] = [ $shortcode[0], $shortcode[1], $feature['title'] ];
			}
		}

		if ( ! $items ) {
			echo '<p class="fr-muted">' . esc_html__( 'Addons place themselves automatically. Shortcodes and blocks will be listed here when an addon offers them.', 'flowread' ) . '</p>';
			return;
		}
		?>
		<ul class="fr-code-list">
			<?php foreach ( $items as $item ) : ?>
				<li>
					<code><?php echo esc_html( $item[0] ); ?></code>
					<span><?php echo esc_html( $item[1] ); ?> <em class="fr-muted">(<?php echo esc_html( $item[2] ); ?>)</em></span>
				</li>
			<?php endforeach; ?>
		</ul>
		<?php
	}

	// ---------------------------------------------------------------------
	// Feature page
	// ---------------------------------------------------------------------

	/**
	 * Feature settings view.
	 *
	 * @param array $feature Feature.
	 */
	private function render_feature( $feature ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display flag after redirect.
		$saved = isset( $_GET['fr-saved'] );
		?>
		<div class="fr-page-head fr-page-head--feature">
			<div class="fr-page-head__main">
				<span class="fr-page-head__icon"><?php UI::icon( $feature['icon'], 24 ); ?></span>
				<div>
					<p class="fr-eyebrow"><a href="<?php echo esc_url( self::view_url( 'dashboard' ) ); ?>"><?php esc_html_e( 'Dashboard', 'flowread' ); ?></a> / <?php esc_html_e( 'Addons', 'flowread' ); ?></p>
					<h2 class="fr-page-title">
						<?php echo esc_html( $feature['title'] ); ?>
						<?php if ( $feature['badge'] ) : ?>
							<span class="fr-badge"><?php echo esc_html( $feature['badge'] ); ?></span>
						<?php endif; ?>
					</h2>
					<p class="fr-page-desc"><?php echo esc_html( $feature['description'] ); ?></p>
				</div>
			</div>
			<div class="fr-page-head__side">
				<?php $this->render_status_chip( $feature ); ?>
				<?php $this->render_feature_toggle( $feature, 'header' ); ?>
			</div>
		</div>

		<div class="fr-callout fr-callout--muted" data-fr-off-notice="<?php echo esc_attr( $feature['id'] ); ?>"<?php echo $feature['enabled'] ? ' hidden' : ''; ?>>
			<?php UI::icon( 'info', 18 ); ?>
			<div><?php esc_html_e( 'This feature is off. You can still change and save settings. Nothing shows on your site until you switch it on.', 'flowread' ); ?></div>
		</div>

		<?php if ( $saved ) : ?>
			<div class="fr-callout fr-callout--success"><?php UI::icon( 'check', 18 ); ?><div><?php esc_html_e( 'Settings saved.', 'flowread' ); ?></div></div>
		<?php endif; ?>

		<form class="fr-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-fr-form="<?php echo esc_attr( $feature['id'] ); ?>" novalidate>
			<input type="hidden" name="action" value="flowread_save_settings" />
			<input type="hidden" name="feature" value="<?php echo esc_attr( $feature['id'] ); ?>" />
			<?php wp_nonce_field( self::NONCE, '_fr_nonce' ); ?>

			<div class="fr-settings<?php echo is_callable( $feature['preview'] ) ? ' has-preview' : ''; ?>">
				<div class="fr-settings__main">
					<?php
					if ( is_callable( $feature['render'] ) ) {
						call_user_func( $feature['render'], $feature );
					}
					?>
				</div>
				<?php if ( is_callable( $feature['preview'] ) ) : ?>
					<div class="fr-settings__aside">
						<?php call_user_func( $feature['preview'], $feature ); ?>
					</div>
				<?php endif; ?>
			</div>

			<div class="fr-savebar" data-fr-savebar>
				<span class="fr-savebar__status" data-fr-savebar-status>
					<span class="fr-dot"></span>
					<span data-fr-savebar-text><?php esc_html_e( 'All changes saved', 'flowread' ); ?></span>
				</span>
				<div class="fr-savebar__actions">
					<button type="button" class="fr-btn fr-btn--ghost" data-fr-discard disabled><?php esc_html_e( 'Discard', 'flowread' ); ?></button>
					<button type="submit" class="fr-btn fr-btn--primary" data-fr-save>
						<span class="fr-btn__spinner" aria-hidden="true"></span>
						<span data-fr-save-label><?php esc_html_e( 'Save changes', 'flowread' ); ?></span>
					</button>
				</div>
			</div>
		</form>
		<?php
	}

	// ---------------------------------------------------------------------
	// Help page
	// ---------------------------------------------------------------------

	/**
	 * Help view.
	 *
	 * @param array $features Features.
	 */
	private function render_help( $features ) {
		global $wp_version;

		$faqs = [
			[
				__( 'An addon is on but I don\'t see it on my site.', 'flowread' ),
				__( 'Open the addon from the Dashboard and check its "Post types" and "Show on" settings. Addons only appear on the content you select. Clear any page cache after saving.', 'flowread' ),
			],
			[
				__( 'Does turning an addon off delete its settings?', 'flowread' ),
				__( 'No. Settings are kept. When an addon is off it adds no code or files to your pages.', 'flowread' ),
			],
			[
				__( 'Where did the addon pages go in the WordPress menu?', 'flowread' ),
				__( 'All addons are managed from FlowRead → Dashboard so the WordPress menu stays short as new addons are added. Click "Configure" on any addon card, or use the sidebar inside FlowRead.', 'flowread' ),
			],
			[
				__( 'How is reading time calculated?', 'flowread' ),
				__( 'FlowRead counts the words in the post content and divides by your "Reading speed" value, rounding up.', 'flowread' ),
			],
			[
				__( 'Can I block publishing until a post has enough words?', 'flowread' ),
				__( 'Yes. In Dynamic Word Counter set a minimum and/or maximum for the editor. Editors see a warning and the counter turns red outside the range.', 'flowread' ),
			],
		];

		$first = true;
		?>
		<div class="fr-page-head">
			<div>
				<p class="fr-eyebrow"><?php esc_html_e( 'Support', 'flowread' ); ?></p>
				<h2 class="fr-page-title"><?php esc_html_e( 'Help & Guides', 'flowread' ); ?></h2>
				<p class="fr-page-desc"><?php esc_html_e( 'How to set up each addon, where to place it, and what to check when something doesn\'t show.', 'flowread' ); ?></p>
			</div>
		</div>

		<section class="fr-card">
			<header class="fr-card__header">
				<span class="fr-card__icon"><?php UI::icon( 'zap', 18 ); ?></span>
				<div>
					<h2 class="fr-card__title"><?php esc_html_e( 'How FlowRead works', 'flowread' ); ?></h2>
					<p class="fr-card__desc"><?php esc_html_e( 'Every reading feature is an addon you can switch on or off.', 'flowread' ); ?></p>
				</div>
			</header>
			<div class="fr-card__body">
				<ol class="fr-flow">
					<li>
						<span class="fr-flow__num">1</span>
						<strong><?php esc_html_e( 'Switch an addon on', 'flowread' ); ?></strong>
						<p><?php esc_html_e( 'Use the switch on its card in the Dashboard.', 'flowread' ); ?></p>
					</li>
					<li>
						<span class="fr-flow__num">2</span>
						<strong><?php esc_html_e( 'Configure it', 'flowread' ); ?></strong>
						<p><?php esc_html_e( 'Click "Configure", choose where it appears and style it. The live preview updates as you go.', 'flowread' ); ?></p>
					</li>
					<li>
						<span class="fr-flow__num">3</span>
						<strong><?php esc_html_e( 'Save and check', 'flowread' ); ?></strong>
						<p><?php esc_html_e( 'Save (or press Ctrl/Cmd + S), then open a post on your site.', 'flowread' ); ?></p>
					</li>
				</ol>
				<a class="fr-btn fr-btn--ghost" href="<?php echo esc_url( self::view_url( 'dashboard' ) ); ?>"><?php UI::icon( 'dashboard', 16 ); ?><?php esc_html_e( 'Go to Dashboard', 'flowread' ); ?></a>
			</div>
		</section>

		<div class="fr-section-head">
			<h3><?php esc_html_e( 'Addon guides', 'flowread' ); ?></h3>
			<p><?php esc_html_e( 'Step-by-step setup for every installed addon.', 'flowread' ); ?></p>
		</div>

		<div class="fr-guides">
			<?php foreach ( $features as $feature ) : ?>
				<details class="fr-guide"<?php echo $first ? ' open' : ''; ?>>
					<summary class="fr-guide__summary">
						<span class="fr-feature-card__icon"><?php UI::icon( $feature['icon'], 20 ); ?></span>
						<span class="fr-guide__title">
							<strong>
								<?php echo esc_html( $feature['title'] ); ?>
								<?php if ( $feature['badge'] ) : ?>
									<span class="fr-badge"><?php echo esc_html( $feature['badge'] ); ?></span>
								<?php endif; ?>
							</strong>
							<span><?php echo esc_html( $feature['description'] ); ?></span>
						</span>
						<?php $this->render_status_chip( $feature ); ?>
						<span class="fr-guide__chevron" aria-hidden="true"></span>
					</summary>
					<div class="fr-guide__body">
						<?php if ( $feature['guide'] ) : ?>
							<ol class="fr-steps fr-steps--plain">
								<?php foreach ( (array) $feature['guide'] as $index => $step ) : ?>
									<li><span class="fr-steps__num"><?php echo absint( $index + 1 ); ?></span><div><?php echo wp_kses( $step, UI::inline_html() ); ?></div></li>
								<?php endforeach; ?>
							</ol>
						<?php endif; ?>

						<?php if ( $feature['shortcodes'] ) : ?>
							<p class="fr-guide__label"><?php esc_html_e( 'Shortcodes & blocks', 'flowread' ); ?></p>
							<ul class="fr-code-list">
								<?php foreach ( (array) $feature['shortcodes'] as $shortcode ) : ?>
									<li><code><?php echo esc_html( $shortcode[0] ); ?></code><span><?php echo esc_html( $shortcode[1] ); ?></span></li>
								<?php endforeach; ?>
							</ul>
						<?php endif; ?>

						<a class="fr-link" href="<?php echo esc_url( self::view_url( $feature['id'] ) ); ?>">
							<?php
							/* translators: %s: addon name */
							printf( esc_html__( 'Open %s settings', 'flowread' ), esc_html( $feature['title'] ) );
							?>
							<?php UI::icon( 'arrow', 16 ); ?>
						</a>
					</div>
				</details>
				<?php $first = false; ?>
			<?php endforeach; ?>
		</div>

		<div class="fr-dash-columns">
			<section class="fr-card">
				<header class="fr-card__header">
					<span class="fr-card__icon"><?php UI::icon( 'code', 18 ); ?></span>
					<div><h2 class="fr-card__title"><?php esc_html_e( 'All shortcodes & blocks', 'flowread' ); ?></h2></div>
				</header>
				<div class="fr-card__body">
					<?php $this->render_shortcode_list( $features ); ?>
				</div>
			</section>

			<section class="fr-card">
				<header class="fr-card__header">
					<span class="fr-card__icon"><?php UI::icon( 'monitor', 18 ); ?></span>
					<div><h2 class="fr-card__title"><?php esc_html_e( 'System info', 'flowread' ); ?></h2></div>
				</header>
				<div class="fr-card__body">
					<dl class="fr-sysinfo">
						<dt><?php esc_html_e( 'FlowRead', 'flowread' ); ?></dt><dd><?php echo esc_html( FLOWREAD_VERSION ); ?></dd>
						<dt><?php esc_html_e( 'WordPress', 'flowread' ); ?></dt><dd><?php echo esc_html( $wp_version ); ?></dd>
						<dt><?php esc_html_e( 'PHP', 'flowread' ); ?></dt><dd><?php echo esc_html( PHP_VERSION ); ?></dd>
						<dt><?php esc_html_e( 'Active theme', 'flowread' ); ?></dt><dd><?php echo esc_html( wp_get_theme()->get( 'Name' ) ); ?></dd>
						<?php foreach ( $features as $feature ) : ?>
							<dt><?php echo esc_html( $feature['title'] ); ?></dt>
							<dd><?php echo $feature['enabled'] ? esc_html__( 'On', 'flowread' ) : esc_html__( 'Off', 'flowread' ); ?></dd>
						<?php endforeach; ?>
					</dl>
				</div>
			</section>
		</div>

		<section class="fr-card">
			<header class="fr-card__header">
				<span class="fr-card__icon"><?php UI::icon( 'help', 18 ); ?></span>
				<div><h2 class="fr-card__title"><?php esc_html_e( 'Frequently asked questions', 'flowread' ); ?></h2></div>
			</header>
			<div class="fr-card__body fr-faq">
				<?php foreach ( $faqs as $faq ) : ?>
					<details class="fr-faq__item">
						<summary><?php echo esc_html( $faq[0] ); ?></summary>
						<p><?php echo esc_html( $faq[1] ); ?></p>
					</details>
				<?php endforeach; ?>
			</div>
		</section>
		<?php
	}

	// ---------------------------------------------------------------------
	// Save & toggle endpoints
	// ---------------------------------------------------------------------

	/**
	 * Run a feature's save callback.
	 *
	 * @param string $id Feature id.
	 * @return array|\WP_Error Fresh feature on success.
	 */
	private function save_feature( $id ) {
		$feature = $this->get_feature( $id );

		if ( ! $feature || ! is_callable( $feature['save'] ) ) {
			return new \WP_Error( 'flowread_unknown_feature', __( 'Unknown feature.', 'flowread' ) );
		}

		// Each feature sanitizes its own keys from the request.
		call_user_func( $feature['save'], wp_unslash( $_POST ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce verified by callers; sanitized per field by the feature.

		return $this->get_feature( $id );
	}

	/**
	 * AJAX: save a feature's settings.
	 */
	public function ajax_save_settings() {
		check_ajax_referer( self::NONCE, '_fr_nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'You are not allowed to change these settings.', 'flowread' ) ], 403 );
		}

		$id     = isset( $_POST['feature'] ) ? sanitize_key( wp_unslash( $_POST['feature'] ) ) : '';
		$result = $this->save_feature( $id );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( [ 'message' => $result->get_error_message() ], 400 );
		}

		wp_send_json_success(
			[
				'message' => __( 'Settings saved', 'flowread' ),
				'feature' => $this->feature_state( $result ),
			]
		);
	}

	/**
	 * Non-JS fallback: save via admin-post.php then redirect back.
	 */
	public function post_save_settings() {
		check_admin_referer( self::NONCE, '_fr_nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to change these settings.', 'flowread' ) );
		}

		$id     = isset( $_POST['feature'] ) ? sanitize_key( wp_unslash( $_POST['feature'] ) ) : '';
		$result = $this->save_feature( $id );

		if ( is_wp_error( $result ) ) {
			wp_die( esc_html( $result->get_error_message() ) );
		}

		wp_safe_redirect( add_query_arg( 'fr-saved', '1', self::view_url( $id ) ) );
		exit;
	}

	/**
	 * AJAX: switch a feature on or off.
	 */
	public function ajax_toggle_feature() {
		check_ajax_referer( self::NONCE, '_fr_nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'You are not allowed to change these settings.', 'flowread' ) ], 403 );
		}

		$id      = isset( $_POST['feature'] ) ? sanitize_key( wp_unslash( $_POST['feature'] ) ) : '';
		$enabled = isset( $_POST['enabled'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['enabled'] ) );
		$feature = $this->get_feature( $id );

		if ( ! $feature || ! is_callable( $feature['set_enabled'] ) ) {
			wp_send_json_error( [ 'message' => __( 'Unknown feature.', 'flowread' ) ], 400 );
		}

		call_user_func( $feature['set_enabled'], $enabled );

		$features = $this->get_features();
		wp_send_json_success(
			[
				'feature' => $this->feature_state( $features[ $id ] ),
				'active'  => count( array_filter( wp_list_pluck( $features, 'enabled' ) ) ),
				'total'   => count( $features ),
			]
		);
	}

	/**
	 * Initialize the plugin tracker
	 *
	 * @return void
	 */
	public function flowread_init_tracker_flowread() {

		if ( ! class_exists( 'Appsero\Client' ) ) {
			return;
		}

		$client = new \Appsero\Client( 'e0a7e2be-fa08-46b9-ad91-92a8e7f59719', 'FlowRead', __FILE__ );

		// Active insights
		$client->insights()->init();
	}
}
