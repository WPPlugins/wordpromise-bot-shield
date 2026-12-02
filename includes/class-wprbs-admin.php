<?php
/**
 * Admin screens: WooCommerce → Bot Shield.
 *
 * @package BotShield
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin screens under WooCommerce > Bot Shield.
 */
final class WPRBS_Admin {

	const SLUG = 'wprbs-bot-shield';
	const CAP  = 'manage_woocommerce';

	/** Plugins this one replaces. */
	const LEGACY = array(
		'pp-block-bot-registration/pp-block-bot-registration.php',
		'wp-block-bot-registrations/wp-block-bot-registrations.php',
	);

	/** Bot Shield 2.x (one plugin, before the free/Pro split). Must not run next to 3.0. */
	const OLD_BOT_SHIELD = 'bot-shield-for-woocommerce/bot-shield-for-woocommerce.php';

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 60 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_filter(
			'option_page_capability_' . WPRBS_Settings::GROUP,
			function () {
				return WPRBS_Admin::CAP;
			}
		);
		add_action( 'admin_post_wprbs_unblock', array( __CLASS__, 'handle_unblock' ) );
		add_action( 'admin_notices', array( __CLASS__, 'legacy_notice' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( WPRBS_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/** Settings tabs shown together under "Protections". */
	const PROTECTION_TABS = array( 'registration', 'checkout', 'login', 'emails' );

	/**
	 * Admin screens: slug => label. Every slug is a valid ?tab= value.
	 */
	public static function tabs() {
		$tabs = array(
			'dashboard'    => __( 'Overview', 'wordpromise-bot-shield' ),
			'registration' => __( 'Sign-ups', 'wordpromise-bot-shield' ),
			'checkout'     => __( 'Checkout and payments', 'wordpromise-bot-shield' ),
			'login'        => __( 'Logins and passwords', 'wordpromise-bot-shield' ),
			'emails'       => __( 'Reviews and emails', 'wordpromise-bot-shield' ),
			'general'      => __( 'Settings', 'wordpromise-bot-shield' ),
			'log'          => __( 'Activity log', 'wordpromise-bot-shield' ),
			'setup'        => __( 'Quick setup', 'wordpromise-bot-shield' ),
		);
		/**
		 * Admin screens: slug => label (Bot Shield Pro adds "Suspicious accounts").
		 *
		 * @param array $tabs Screens.
		 */
		return (array) apply_filters( 'wprbs_admin_tabs', $tabs );
	}

	/**
	 * Main navigation: link slug => array( label, screens it covers, icon ).
	 */
	private static function nav() {
		return array(
			'dashboard'    => array( __( 'Overview', 'wordpromise-bot-shield' ), array( 'dashboard' ), 'home' ),
			'registration' => array( __( 'Protections', 'wordpromise-bot-shield' ), self::PROTECTION_TABS, 'shield-o' ),
			'log'          => array( __( 'Activity', 'wordpromise-bot-shield' ), array( 'log', 'suspects' ), 'file' ),
			'general'      => array( __( 'Settings', 'wordpromise-bot-shield' ), array( 'general' ), 'sliders' ),
			'setup'        => array( __( 'Quick setup', 'wordpromise-bot-shield' ), array( 'setup' ), 'wand' ),
		);
	}

	/**
	 * Icon for each protection area.
	 *
	 * @param string $tab Tab slug.
	 */
	private static function area_icon( $tab ) {
		$icons = array(
			'registration' => 'user',
			'checkout'     => 'card',
			'login'        => 'lock',
			'emails'       => 'star',
		);
		return isset( $icons[ $tab ] ) ? $icons[ $tab ] : 'shield-o';
	}

	/**
	 * URL of a Bot Shield admin tab.
	 *
	 * @param string $tab  Tab slug.
	 * @param array  $args Arguments.
	 */
	public static function url( $tab = 'dashboard', $args = array() ) {
		return add_query_arg(
			array_merge(
				array(
					'page' => self::SLUG,
					'tab'  => $tab,
				),
				$args
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Add WooCommerce > Bot Shield.
	 */
	public static function menu() {
		add_submenu_page( 'woocommerce', __( 'Bot Shield', 'wordpromise-bot-shield' ), __( 'Bot Shield', 'wordpromise-bot-shield' ), self::CAP, self::SLUG, array( __CLASS__, 'render' ) );
	}

	/**
	 * Styles and the notices tray script, on the Bot Shield page only.
	 *
	 * @param string $hook Admin page hook.
	 */
	public static function assets( $hook ) {
		if ( 'woocommerce_page_' . self::SLUG !== $hook ) {
			return;
		}
		wp_enqueue_style( 'wprbs-admin', plugins_url( 'assets/admin.css', WPRBS_FILE ), array(), WPRBS_VERSION );
		wp_enqueue_script( 'wprbs-admin', plugins_url( 'assets/admin.js', WPRBS_FILE ), array(), WPRBS_VERSION, true );
	}

	/**
	 * Register the settings option and its sanitiser.
	 */
	public static function register() {
		register_setting(
			WPRBS_Settings::GROUP,
			WPRBS_Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'WPRBS_Settings', 'sanitize' ),
				'default'           => WPRBS_Settings::defaults(),
			)
		);
	}

	/**
	 * Add a Dashboard link on the Plugins screen.
	 *
	 * @param string[] $links Action links.
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Dashboard', 'wordpromise-bot-shield' ) . '</a>' );
		return $links;
	}

	/**
	 * Older Bot Shield predecessors that are still active (admin screens only, where is_plugin_active() is loaded).
	 */
	private static function active_legacy() {
		return array_values( array_filter( self::LEGACY, 'is_plugin_active' ) );
	}

	/**
	 * Suggest deactivating the predecessor plugin when both are active.
	 */
	public static function legacy_notice() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		if ( is_plugin_active( self::OLD_BOT_SHIELD ) ) {
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'An older Bot Shield (version 2) is still active. WordPromise Bot Shield has copied its settings and activity log. Please deactivate the old Bot Shield on the Plugins screen so the two do not run side by side.', 'wordpromise-bot-shield' ) . '</p></div>';
			return;
		}
		$legacy = self::active_legacy();
		if ( ! $legacy ) {
			return;
		}
		echo '<div class="notice notice-info"><p>' . esc_html(
			sprintf(
				/* translators: %s: plugin file */
				__( 'WordPromise Bot Shield includes everything "%s" does. You can deactivate that plugin. Keeping both active causes no harm.', 'wordpromise-bot-shield' ),
				dirname( $legacy[0] )
			)
		) . '</p></div>';
	}

	/* ================================================================== Page. */

	/**
	 * Render the Bot Shield admin page.
	 */
	public static function render() {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		$tabs = self::tabs();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$tab = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'dashboard';
		$tab = isset( $tabs[ $tab ] ) ? $tab : 'dashboard';

		echo '<div class="wrap wbs">';
		self::header( $tab );
		// WordPress moves admin notices (ours and other plugins') to just after .wp-header-end: they collect in this tray.
		echo '<div id="wbs-tray" class="wbs-tray" role="region" aria-label="' . esc_attr__( 'Notices', 'wordpromise-bot-shield' ) . '"><hr class="wp-header-end"></div>';
		// Bot Shield's own results stay in view ("inline" keeps WordPress from moving them into the tray).
		self::settings_messages();
		self::flash();

		switch ( $tab ) {
			case 'dashboard':
				self::render_dashboard();
				break;
			case 'log':
				self::subnav( array( 'log', 'suspects' ), $tab );
				self::render_log();
				break;
			case 'setup':
				WPRBS_Setup::render();
				break;
			default:
				if ( has_action( 'wprbs_render_tab_' . $tab ) ) {
					/**
					 * Render an add-on screen.
					 */
					do_action( 'wprbs_render_tab_' . $tab );
				} else {
					self::render_settings( $tab );
				}
		}
		self::footer();
		echo '</div>';
	}

	/**
	 * Branded page header: logo, notices button, version and the main navigation.
	 *
	 * @param string $tab Current screen.
	 */
	private static function header( $tab ) {
		$all = self::cards( WPRBS_Settings::all() );
		$on  = 0;
		$max = 0;
		foreach ( self::PROTECTION_TABS as $area ) {
			list( $a_on, $a_total ) = self::card_count( isset( $all[ $area ] ) ? $all[ $area ] : array() );
			$on                    += $a_on;
			$max                   += $a_total;
		}
		$recs = class_exists( 'WPRBS_Setup' ) ? count( WPRBS_Setup::changes( null, false ) ) : 0;

		echo '<header class="wbs-head">';
		echo '<div class="wbs-head-top"><div class="wbs-title">' . wp_kses( self::logo(), self::allowed_html() ) . '<div class="wbs-title-text"><h1>' . esc_html__( 'Bot Shield', 'wordpromise-bot-shield' ) . ' <span>' . esc_html__( 'for WooCommerce', 'wordpromise-bot-shield' ) . '</span></h1>';
		echo '<p class="wbs-by">' . wp_kses( self::wordpromise_mark(), self::allowed_html() ) . esc_html__( 'by WordPromise', 'wordpromise-bot-shield' ) . '</p></div></div>';
		/**
		 * Extra chips in the header, before the notices button (Bot Shield Pro shows its plan). Escaped HTML.
		 *
		 * @param string $html HTML.
		 */
		$plan_lk = (string) apply_filters( 'wprbs_header_chips', '' );
		echo '<div class="wbs-head-tools">' . wp_kses( $plan_lk, self::allowed_html() );
		printf(
			'<button type="button" class="wbs-chip wbs-notice-chip" aria-expanded="false" aria-controls="wbs-tray" data-one="%s" data-many="%s" hidden>%s<span class="lbl"></span></button>%s</div></div>',
			/* translators: %d: number of notices (always 1) */
			esc_attr__( '%d notice', 'wordpromise-bot-shield' ),
			/* translators: %d: number of notices */
			esc_attr__( '%d notices', 'wordpromise-bot-shield' ),
			wp_kses( self::icon( 'bell' ), self::allowed_html() ),
			wp_kses( self::version_chip(), self::allowed_html() )
		);

		echo '<nav class="wbs-nav" aria-label="' . esc_attr__( 'Bot Shield sections', 'wordpromise-bot-shield' ) . '">';
		foreach ( self::nav() as $key => $item ) {
			$active = in_array( $tab, $item[1], true );
			$badge  = '';
			if ( 'registration' === $key ) {
				/* translators: 1: protections on, 2: total protections */
				$badge = '<span class="wbs-badge" title="' . esc_attr( sprintf( __( '%1$d of %2$d protections on', 'wordpromise-bot-shield' ), $on, $max ) ) . '">' . esc_html( $on . '/' . $max ) . '</span>';
			} elseif ( 'setup' === $key && $recs ) {
				/* translators: %d: number of suggested settings */
				$badge = '<span class="wbs-badge is-hot" title="' . esc_attr( sprintf( _n( '%d suggestion', '%d suggestions', $recs, 'wordpromise-bot-shield' ), $recs ) ) . '">' . esc_html( number_format_i18n( $recs ) ) . '</span>';
			}
			printf(
				'<a href="%s" class="%s"%s>%s<span>%s</span>%s</a>',
				esc_url( self::url( $key ) ),
				$active ? 'is-active' : '',
				$active ? ' aria-current="page"' : '',
				wp_kses( self::icon( $item[2] ), self::allowed_html() ),
				esc_html( $item[0] ),
				wp_kses( $badge, self::allowed_html() )
			);
		}
		echo '</nav></header>';
	}

	/**
	 * Footer with the WordPromise credit.
	 */
	private static function footer() {
		echo '<footer class="wbs-foot"><span class="wbs-foot-brand">' . esc_html__( 'WordPromise Bot Shield is built and looked after by', 'wordpromise-bot-shield' ) . ' <a href="https://www.wordpromise.com/" target="_blank" rel="noopener">' . wp_kses( self::wordpromise_logo(), self::allowed_html() ) . '</a></span>';
		echo '<span>v' . esc_html( WPRBS_VERSION ) . ' · <a href="' . esc_url( self::url( 'log' ) ) . '">' . esc_html__( 'Activity log', 'wordpromise-bot-shield' ) . '</a> · <a href="' . esc_url( self::url( 'general' ) ) . '">' . esc_html__( 'Settings', 'wordpromise-bot-shield' ) . '</a></span></footer>';
	}

	/**
	 * Bot Shield logo: white shield on the WordPromise purple.
	 */
	private static function logo() {
		return '<span class="wbs-logo"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M12 2.6 4.6 5.5v5.7c0 4.6 3.1 8.8 7.4 10.2 4.3-1.4 7.4-5.6 7.4-10.2V5.5z" fill="#fff"/><path d="m8.7 12.1 2.3 2.3 4.4-4.6" fill="none" stroke="#503a7e" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg></span>';
	}

	/**
	 * Version in the header; with a newer version available, a link to update it.
	 */
	private static function version_chip() {
		$update = self::update_available();
		if ( ! $update ) {
			return '<span class="wbs-chip wbs-ver">v' . esc_html( WPRBS_VERSION ) . '</span>';
		}
		/* translators: %s: version number */
		$title = sprintf( __( 'Version %s is available', 'wordpromise-bot-shield' ), $update['version'] );
		return '<a class="wbs-chip wbs-ver has-update" href="' . esc_url( '' !== $update['url'] ? $update['url'] : admin_url( 'plugins.php' ) ) . '" title="' . esc_attr( $title ) . '">v' . esc_html( WPRBS_VERSION ) . '<span class="wbs-upd">' . esc_html__( 'Update', 'wordpromise-bot-shield' ) . '</span></a>';
	}

	/**
	 * A newer version of this plugin that WordPress offers as an update (read from WordPress's own update list).
	 *
	 * @return array|null version, url (WordPress's one-click update link; '' for users who may not update plugins).
	 */
	private static function update_available() {
		$file = plugin_basename( WPRBS_FILE );
		$list = get_site_transient( 'update_plugins' );
		$item = is_object( $list ) && isset( $list->response[ $file ] ) ? $list->response[ $file ] : null;
		if ( ! $item || empty( $item->new_version ) || version_compare( $item->new_version, WPRBS_VERSION, '<=' ) ) {
			return null;
		}
		return array(
			'version' => (string) $item->new_version,
			'url'     => current_user_can( 'update_plugins' ) ? wp_nonce_url( self_admin_url( 'update.php?action=upgrade-plugin&plugin=' . rawurlencode( $file ) ), 'upgrade-plugin_' . $file ) : '',
		);
	}

	/**
	 * "Available in Bot Shield Pro" card for a protection area that has no protections in the free plugin.
	 *
	 * @param string $tab Area.
	 */
	private static function render_pro_promo( $tab ) {
		$lists = array(
			'checkout' => array( __( 'Card-testing lockout', 'wordpromise-bot-shield' ), __( 'Minimum order total for card payments', 'wordpromise-bot-shield' ), __( 'Checkout rate limit and honeypot', 'wordpromise-bot-shield' ), __( 'Coupon guessing lockout', 'wordpromise-bot-shield' ), __( 'Suspicious order review, country rules, bot traffic limits', 'wordpromise-bot-shield' ) ),
			'login'    => array( __( 'Failed-login lockout', 'wordpromise-bot-shield' ), __( 'Username scans blocked', 'wordpromise-bot-shield' ), __( 'Password reset limits', 'wordpromise-bot-shield' ), __( 'Two-step login for staff, security headers, uploads lock, XML-RPC switch', 'wordpromise-bot-shield' ) ),
			'emails'   => array( __( 'Review spam protection', 'wordpromise-bot-shield' ), __( 'Hourly account email cap', 'wordpromise-bot-shield' ) ),
		);
		$lists['all'] = array_merge( $lists['checkout'], $lists['login'], $lists['emails'] );
		if ( ! isset( $lists[ $tab ] ) ) {
			return;
		}
		echo '<section class="wbs-card is-plain wbs-promo"><div class="wbs-card-head"><span class="wbs-card-icon">' . wp_kses( self::icon( 'shield-o' ), self::allowed_html() ) . '</span><div class="wbs-card-text"><h3>' . esc_html__( 'Available in Bot Shield Pro', 'wordpromise-bot-shield' ) . '</h3><p>' . esc_html__( 'The free plugin protects your sign-up forms. Bot Shield Pro adds these protections:', 'wordpromise-bot-shield' ) . '</p></div></div><div class="wbs-card-body"><ul class="wbs-promo-list">';
		foreach ( $lists[ $tab ] as $item ) {
			echo '<li>' . esc_html( $item ) . '</li>';
		}
		echo '</ul><p><a class="button" href="https://www.wordpromise.com/bot-shield/" target="_blank" rel="noopener">' . esc_html__( 'Learn about Bot Shield Pro', 'wordpromise-bot-shield' ) . '</a></p></div></section>';
	}

	/**
	 * WordPromise mark (from wordpromise.com) in white and light purple, for the dark header.
	 */
	private static function wordpromise_mark() {
		return '<svg class="wbs-wmark" viewBox="10 15 102 68" aria-hidden="true" focusable="false"><polygon points="12.6,38.9 24.5,17.4 43.3,17.4 22.7,52.9" fill="#a792dd"/><polygon points="56.8,17.4 29.3,65.8 38.6,79.5 55,54.7 71.4,80.4 109.6,17.4 80.1,17.4 80.1,20.1 88.1,20.1 69,53.5 62.5,43.4 76.2,17.7" fill="#fff"/></svg>';
	}

	/**
	 * Full WordPromise logo (mark and wordmark, from wordpromise.com; tagline left out), for light backgrounds.
	 */
	private static function wordpromise_logo() {
		return '<svg class="wbs-wplogo" viewBox="10 11 487 72" role="img" aria-label="WordPromise" focusable="false"><polygon points="12.6,38.9 24.5,17.4 43.3,17.4 22.7,52.9" fill="#745DA8"/><polygon points="56.8,17.4 29.3,65.8 38.6,79.5 55,54.7 71.4,80.4 109.6,17.4 80.1,17.4 80.1,20.1 88.1,20.1 69,53.5 62.5,43.4 76.2,17.7" fill="#231F20"/><path d="M180.8,17.1l-13.1,39.5h-7.8l-9.8-29.2l-9.9,29.2h-7.8l-13.1-39.5h7.6l9.8,30l10.2-30h6.8l10,30.2l10.1-30.2H180.8z" fill="#745DA8"/><path d="M178.5,41.5c0-9,6.8-15.4,16-15.4c9.4,0,16.1,6.4,16.1,15.4s-6.7,15.4-16.1,15.4C185.3,57,178.5,50.5,178.5,41.5zM203.5,41.5c0-5.7-3.8-9.4-9-9.4c-5.1,0-8.9,3.7-8.9,9.4s3.8,9.4,8.9,9.4C199.6,50.9,203.5,47.3,203.5,41.5z" fill="#745DA8"/><path d="M231.9,26.1v6.7c-.6-.1-1.1-.2-1.6-.2c-5.4,0-8.7,3.2-8.7,9.3v14.6h-7v-30.1h6.7v4.4C223.2,27.7,226.9,26.1,231.9,26.1z" fill="#745DA8"/><path d="M264.3,14.7v41.8h-6.8v-3.9c-2.4,2.9-5.9,4.3-10,4.3c-8.7,0-15.2-6.1-15.2-15.4s6.5-15.4,15.2-15.4c3.9,0,7.3,1.3,9.7,4.1V14.7H264.3zM257.3,41.5c0-5.7-3.9-9.4-9-9.4c-5.1,0-9,3.7-9,9.4s3.9,9.4,9,9.4C253.5,50.9,257.3,47.3,257.3,41.5z" fill="#745DA8"/><path d="M304.4,31.1c0,8.7-6.4,14-16.8,14h-8.9v11.4h-7.3V17.1h16.2C298,17.1,304.4,22.4,304.4,31.1zM297,31.1c0-5-3.3-7.8-9.8-7.8h-8.6v15.7h8.6C293.7,39,297,36.1,297,31.1z" fill="#231F20"/><path d="M325.4,26.1v6.7c-.6-.1-1.1-.2-1.6-.2c-5.4,0-8.7,3.2-8.7,9.3v14.6h-7v-30.1h6.7v4.4C316.7,27.7,320.4,26.1,325.4,26.1z" fill="#231F20"/><path d="M325.8,41.5c0-9,6.8-15.4,16-15.4c9.4,0,16.1,6.4,16.1,15.4s-6.7,15.4-16.1,15.4C332.5,57,325.8,50.5,325.8,41.5zM350.7,41.5c0-5.7-3.8-9.4-9-9.4c-5.1,0-8.9,3.7-8.9,9.4s3.8,9.4,8.9,9.4C346.9,50.9,350.7,47.3,350.7,41.5z" fill="#231F20"/><path d="M412.1,39.3v17.2h-7V40.2c0-5.4-2.5-7.9-6.8-7.9c-4.6,0-7.8,3-7.8,9v15.3h-7V40.2c0-5.4-2.5-7.9-6.8-7.9c-4.7,0-7.8,3-7.8,9v15.3h-7v-30.1h6.7v3.8c2.3-2.7,5.8-4.2,9.9-4.2c4.4,0,8.1,1.6,10.1,5c2.4-3.1,6.5-5,11.3-5C407.1,26.1,412.1,30.2,412.1,39.3z" fill="#231F20"/><path d="M417.4,17.3c0-2.4,1.9-4.2,4.5-4.2s4.5,1.7,4.5,4.1c0,2.5-1.9,4.4-4.5,4.4C419.3,21.5,417.4,19.6,417.4,17.3zM418.3,26.5h7v30.1h-7V26.5z" fill="#231F20"/><path d="M428.4,53.6l2.7-5.4c2.6,1.7,6.7,3,10.5,3c4.5,0,6.3-1.2,6.3-3.3c0-5.7-18.6-.3-18.6-12.3c0-5.7,5.1-9.4,13.2-9.4c4,0,8.6,1,11.3,2.6l-2.7,5.4c-2.9-1.7-5.7-2.3-8.6-2.3c-4.3,0-6.3,1.4-6.3,3.4c0,6.1,18.6,.7,18.6,12.5c0,5.6-5.2,9.3-13.6,9.3C436.1,57,431.1,55.5,428.4,53.6z" fill="#231F20"/><path d="M486.2,43.8h-23.6c.8,4.4,4.5,7.2,9.8,7.2c3.4,0,6-1.1,8.2-3.3l3.8,4.3c-2.7,3.2-6.9,4.9-12.1,4.9c-10.1,0-16.6-6.5-16.6-15.4s6.6-15.4,15.6-15.4c8.8,0,15.2,6.1,15.2,15.6C486.3,42.3,486.2,43.1,486.2,43.8zM462.5,39.1h17.1c-.6-4.3-3.9-7.3-8.5-7.3C466.5,31.8,463.2,34.7,462.5,39.1z" fill="#231F20"/></svg>';
	}


	/**
	 * Pill links between screens that share one main navigation item.
	 *
	 * @param string[] $slugs   Screens.
	 * @param string   $current Current screen.
	 */
	public static function subnav( array $slugs, $current ) {
		$tabs = self::tabs();
		$slugs = array_values( array_intersect( $slugs, array_keys( $tabs ) ) );
		if ( count( $slugs ) < 2 ) {
			return;
		}
		echo '<div class="wbs-subnav">';
		foreach ( $slugs as $slug ) {
			printf( '<a href="%s" class="%s">%s</a>', esc_url( self::url( $slug ) ), $slug === $current ? 'is-active' : '', esc_html( $tabs[ $slug ] ) );
		}
		echo '</div>';
	}

	/**
	 * "Settings saved" and settings errors from WordPress, shown inline at the top of Bot Shield's screen.
	 */
	private static function settings_messages() {
		foreach ( get_settings_errors() as $error ) {
			$type = 'updated' === $error['type'] || 'success' === $error['type'] ? 'success' : ( in_array( $error['type'], array( 'warning', 'info' ), true ) ? $error['type'] : 'error' );
			printf(
				'<div id="%s" class="notice notice-%s inline wbs-flash is-dismissible"><p><strong>%s</strong></p></div>',
				esc_attr( 'setting-error-' . $error['code'] ),
				esc_attr( $type ),
				wp_kses_post( $error['message'] )
			);
		}
	}

	/**
	 * Go back to a Bot Shield screen and show the result of an action there once. The result is kept for a
	 * minute for the current user (not passed in the URL).
	 *
	 * @param string $url  Where to go.
	 * @param string $msg  Message code.
	 * @param int[]  $data Numbers for the message.
	 */
	public static function redirect_with_notice( $url, $msg, array $data = array() ) {
		set_transient(
			'wprbs_flash_' . get_current_user_id(),
			array(
				'msg'  => sanitize_key( $msg ),
				'data' => array_map( 'absint', $data ),
			),
			MINUTE_IN_SECONDS
		);
		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * Show the result notice of the last admin action (once).
	 */
	private static function flash() {
		$key  = 'wprbs_flash_' . get_current_user_id();
		$note = get_transient( $key );
		if ( ! is_array( $note ) ) {
			return;
		}
		delete_transient( $key );
		$msg  = isset( $note['msg'] ) ? sanitize_key( $note['msg'] ) : '';
		$data = isset( $note['data'] ) && is_array( $note['data'] ) ? array_map( 'absint', $note['data'] ) : array();
		if ( 'unblocked' === $msg ) {
			echo '<div class="notice notice-success inline wbs-flash is-dismissible"><p>' . esc_html__( 'IP unblocked. Its lockouts and counters have been cleared.', 'wordpromise-bot-shield' ) . '</p></div>';
		} elseif ( 'setup_done' === $msg ) {
			echo '<div class="notice notice-success inline wbs-flash is-dismissible"><p>' . esc_html__( 'Setup finished. Your settings are saved.', 'wordpromise-bot-shield' ) . '</p></div>';
		} elseif ( 'unblocked_email' === $msg ) {
			echo '<div class="notice notice-success inline wbs-flash is-dismissible"><p>' . esc_html__( 'Billing email unblocked. Its card-testing lockout and counter have been cleared.', 'wordpromise-bot-shield' ) . '</p></div>';
		} elseif ( 'cleanup_done' === $msg ) {
			$c = array( isset( $data['sessions'] ) ? $data['sessions'] : 0, isset( $data['transients'] ) ? $data['transients'] : 0, isset( $data['actions'] ) ? $data['actions'] : 0 );
			/* translators: 1: sessions, 2: transients, 3: background tasks */
			echo '<div class="notice notice-success inline wbs-flash is-dismissible"><p>' . esc_html( sprintf( __( 'Clean-up done: removed %1$s expired cart sessions, %2$s expired transients and %3$s old background tasks.', 'wordpromise-bot-shield' ), number_format_i18n( $c[0] ), number_format_i18n( $c[1] ), number_format_i18n( $c[2] ) ) ) . '</p></div>';
		} elseif ( 'report_sent' === $msg ) {
			/* translators: %s: email address */
			echo '<div class="notice notice-success inline wbs-flash is-dismissible"><p>' . esc_html( sprintf( __( 'Test report sent to %s.', 'wordpromise-bot-shield' ), WPRBS_Report::recipient() ) ) . '</p></div>';
		} elseif ( 'report_failed' === $msg ) {
			echo '<div class="notice notice-error inline wbs-flash is-dismissible"><p>' . esc_html__( 'The test report could not be sent. Check that this site can send email (for example with an SMTP plugin).', 'wordpromise-bot-shield' ) . '</p></div>';
		} elseif ( 'badip' === $msg ) {
			echo '<div class="notice notice-error inline wbs-flash is-dismissible"><p>' . esc_html__( 'That is not a valid IP address or email address.', 'wordpromise-bot-shield' ) . '</p></div>';
		} elseif ( '' !== $msg ) {
			/**
			 * Result notice of an add-on's admin action.
			 *
			 * @param string $msg Message code.
			 */
			do_action( 'wprbs_flash', $msg );
		}
	}


	/**
	 * On/Off pill.
	 *
	 * @param bool        $on       Whether it is on.
	 * @param string|null $on_text  Label when on.
	 * @param string|null $off_text Label when off.
	 */
	public static function badge( $on, $on_text = null, $off_text = null ) {
		$on_text  = null === $on_text ? __( 'On', 'wordpromise-bot-shield' ) : $on_text;
		$off_text = null === $off_text ? __( 'Off', 'wordpromise-bot-shield' ) : $off_text;
		return $on ? '<span class="wbs-on">' . esc_html( $on_text ) . '</span>' : '<span class="wbs-off">' . esc_html( $off_text ) . '</span>';
	}

	/* ------------------------------------------------------------------ Dashboard. */

	/**
	 * Dashboard categories: label and chart colour (validated for colour-blind separation, in this stacking order).
	 */
	private static function categories() {
		return array(
			'registration' => array( __( 'Registration', 'wordpromise-bot-shield' ), '#2a78d6' ),
			'checkout'     => array( __( 'Checkout & cards', 'wordpromise-bot-shield' ), '#eb6834' ),
			'login'        => array( __( 'Login & passwords', 'wordpromise-bot-shield' ), '#1baf7a' ),
			'coupon'       => array( __( 'Coupons', 'wordpromise-bot-shield' ), '#6250d6' ),
			'ip'           => array( __( 'IP blocklist', 'wordpromise-bot-shield' ), '#e87ba4' ),
			'reviews'      => array( __( 'Reviews', 'wordpromise-bot-shield' ), '#eda100' ),
			'traffic'      => array( __( 'Bot traffic', 'wordpromise-bot-shield' ), '#8c869c' ),
		);
	}

	/**
	 * HTML that Bot Shield's own admin markup may contain (post tags plus inline SVG and form fields), for wp_kses().
	 *
	 * @return array
	 */
	public static function allowed_html() {
		static $allowed = null;
		if ( null !== $allowed ) {
			return $allowed;
		}
		$common  = array(
			'class'       => true,
			'id'          => true,
			'style'       => true,
			'title'       => true,
			'role'        => true,
			'hidden'      => true,
			'tabindex'    => true,
			'data-*'      => true,
			'aria-label'  => true,
			'aria-hidden' => true,
			'aria-current' => true,
			'aria-expanded' => true,
			'aria-controls' => true,
			'aria-describedby' => true,
		);
		$svg     = array(
			'fill'            => true,
			'stroke'          => true,
			'stroke-width'    => true,
			'stroke-linecap'  => true,
			'stroke-linejoin' => true,
			'stroke-dasharray' => true,
			'opacity'         => true,
			'transform'       => true,
		);
		$extra   = array(
			'svg'      => $svg + array( 'viewbox' => true, 'width' => true, 'height' => true, 'xmlns' => true, 'focusable' => true, 'preserveaspectratio' => true ),
			'g'        => $svg,
			'path'     => $svg + array( 'd' => true ),
			'circle'   => $svg + array( 'cx' => true, 'cy' => true, 'r' => true ),
			'rect'     => $svg + array( 'x' => true, 'y' => true, 'width' => true, 'height' => true, 'rx' => true, 'ry' => true ),
			'polygon'  => $svg + array( 'points' => true ),
			'polyline' => $svg + array( 'points' => true ),
			'line'     => $svg + array( 'x1' => true, 'y1' => true, 'x2' => true, 'y2' => true ),
			'text'     => $svg + array( 'x' => true, 'y' => true, 'text-anchor' => true, 'font-size' => true, 'font-weight' => true ),
			'title'    => array(),
			'form'     => array( 'action' => true, 'method' => true ),
			'input'    => array( 'type' => true, 'name' => true, 'value' => true, 'checked' => true, 'disabled' => true, 'readonly' => true, 'required' => true, 'min' => true, 'max' => true, 'step' => true, 'placeholder' => true, 'autocomplete' => true, 'inputmode' => true, 'maxlength' => true, 'pattern' => true, 'spellcheck' => true, 'size' => true ),
			'select'   => array( 'name' => true, 'disabled' => true, 'multiple' => true ),
			'option'   => array( 'value' => true, 'selected' => true ),
			'textarea' => array( 'name' => true, 'rows' => true, 'cols' => true, 'placeholder' => true, 'disabled' => true, 'readonly' => true, 'spellcheck' => true ),
			'label'    => array( 'for' => true ),
			'button'   => array( 'type' => true, 'name' => true, 'value' => true, 'disabled' => true ),
			'time'     => array( 'datetime' => true ),
		);
		$allowed = wp_kses_allowed_html( 'post' );
		foreach ( $extra as $tag => $attrs ) {
			$allowed[ $tag ] = array_merge( isset( $allowed[ $tag ] ) ? $allowed[ $tag ] : array(), $attrs );
		}
		foreach ( $allowed as $tag => $attrs ) {
			$allowed[ $tag ] = array_merge( is_array( $attrs ) ? $attrs : array(), $common );
		}
		return $allowed;
	}

	/**
	 * Inline SVG icon.
	 *
	 * @param string $name Icon name.
	 */
	public static function icon( $name ) {
		$paths = array(
			'shield' => '<path d="M12 2 4 5v6c0 5 3.4 9.4 8 11 4.6-1.6 8-6 8-11V5z"/><path d="m8.5 12 2.5 2.5 4.5-5" fill="none" stroke="#fff" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>',
			'block'  => '<circle cx="12" cy="12" r="9" fill="none" stroke="currentColor" stroke-width="2"/><path d="m5.6 5.6 12.8 12.8" stroke="currentColor" stroke-width="2"/>',
			'user'   => '<circle cx="12" cy="8" r="4" fill="none" stroke="currentColor" stroke-width="2"/><path d="M4 21c0-4.4 3.6-7 8-7s8 2.6 8 7" fill="none" stroke="currentColor" stroke-width="2"/>',
			'card'   => '<rect x="3" y="5" width="18" height="14" rx="2" fill="none" stroke="currentColor" stroke-width="2"/><path d="M3 10h18" stroke="currentColor" stroke-width="2"/>',
			'lock'   => '<rect x="5" y="11" width="14" height="10" rx="2" fill="none" stroke="currentColor" stroke-width="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3" fill="none" stroke="currentColor" stroke-width="2"/>',
			'check'  => '<circle cx="12" cy="12" r="10"/><path d="m7.5 12.5 3 3 6-6" fill="none" stroke="#fff" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/>',
			'warn'   => '<path d="M12 2 1.5 21h21z"/><path d="M12 9v5" stroke="#fff" stroke-width="2.2" stroke-linecap="round"/><circle cx="12" cy="17.2" r="1.2" fill="#fff"/>',
			'dash'   => '<circle cx="12" cy="12" r="10"/><path d="M7.5 12h9" stroke="#fff" stroke-width="2.2" stroke-linecap="round"/>',
		);
		// Outline icons: drawn with the current text colour.
		$lines = array(
			'home'     => '<path d="M3 11 12 4l9 7M5.5 9.5V20h13V9.5M10 20v-5h4v5"/>',
			'shield-o' => '<path d="M12 3 5 6v5c0 4.6 3 8.4 7 10 4-1.6 7-5.4 7-10V6z"/><path d="m9 12 2 2 4-4"/>',
			'file'     => '<path d="M6 3h8l4 4v14H6z"/><path d="M14 3v4h4M9 12h6M9 16h6"/>',
			'sliders'  => '<path d="M4 6h9M17 6h3M4 12h3M11 12h9M4 18h11M19 18h1"/><circle cx="15" cy="6" r="2"/><circle cx="9" cy="12" r="2"/><circle cx="17" cy="18" r="2"/>',
			'wand'     => '<path d="m4 20 10-10M15 3v3M18 6h3M19.5 3.5 18 5M13 7l4 4"/>',
			'door'     => '<path d="M6 21V4h12v17M3 21h18"/><circle cx="14.5" cy="12.5" r="1" fill="currentColor"/>',
			'robot'    => '<rect x="5" y="8" width="14" height="11" rx="2"/><path d="M12 8V4M9 15h6"/><circle cx="9.5" cy="12" r="1" fill="currentColor"/><circle cx="14.5" cy="12" r="1" fill="currentColor"/>',
			'timer'    => '<circle cx="12" cy="13" r="8"/><path d="M12 9v4l2.5 2.5M9.5 2h5"/>',
			'mail'     => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3.5 7 8.5 6 8.5-6"/>',
			'cart'     => '<path d="M3 4h2l2.4 11h10.2L20 7H6.2"/><circle cx="9" cy="19.5" r="1.5"/><circle cx="17" cy="19.5" r="1.5"/>',
			'tag'      => '<path d="M3 12V4h8l10 10-7 7z"/><circle cx="7.5" cy="8" r="1.5"/>',
			'key'      => '<circle cx="8" cy="15" r="4"/><path d="m11 12 9-9M16 7l3 3"/>',
			'star'     => '<path d="m12 3 2.8 5.7 6.2.9-4.5 4.4 1.1 6.2-5.6-3-5.6 3 1.1-6.2L3 9.6l6.2-.9z"/>',
			'message'  => '<path d="M4 5h16v11H9l-5 4z"/>',
			'globe'    => '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c3.2 3.6 3.2 14.4 0 18M12 3c-3.2 3.6-3.2 14.4 0 18"/>',
			'list'     => '<path d="M9 6h11M9 12h11M9 18h11"/><circle cx="4.5" cy="6" r="1" fill="currentColor"/><circle cx="4.5" cy="12" r="1" fill="currentColor"/><circle cx="4.5" cy="18" r="1" fill="currentColor"/>',
			'bell'     => '<path d="M6 16v-5a6 6 0 0 1 12 0v5l2 2H4zM10 21h4"/>',
			'chevron'  => '<path d="m9 6 6 6-6 6"/>',
		);
		if ( isset( $lines[ $name ] ) ) {
			return '<svg class="wbs-i" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><g fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' . $lines[ $name ] . '</g></svg>';
		}
		return '<svg class="wbs-i" viewBox="0 0 24 24" aria-hidden="true" focusable="false">' . ( isset( $paths[ $name ] ) ? $paths[ $name ] : '' ) . '</svg>';
	}

	/**
	 * Render the Dashboard tab.
	 */
	private static function render_dashboard() {
		$s     = WPRBS_Settings::all();
		$cats  = self::categories();
		$days  = WPRBS_Log::counts_by_day( 14 );
		$day   = WPRBS_Log::counts_by_event( DAY_IN_SECONDS );
		$prev  = WPRBS_Log::counts_by_event( 2 * DAY_IN_SECONDS );
		$week  = WPRBS_Log::counts_by_event( WEEK_IN_SECONDS );
		$month = WPRBS_Log::counts_by_event( 30 * DAY_IN_SECONDS );
		$ips   = WPRBS_Log::top_ips( WEEK_IN_SECONDS, 6 );

		$blocked_day  = WPRBS_Log::blocked_total( $day );
		$blocked_prev = WPRBS_Log::blocked_total( $prev ) - $blocked_day;
		$blocked_week = WPRBS_Log::blocked_total( $week );
		// Lockouts last at most 7 days (the longest setting), so any locked IP has a log entry in that time.
		$locked = array();
		foreach ( WPRBS_Log::recent_ips( WEEK_IN_SECONDS ) as $recent_ip ) {
			$l = WPRBS_Protection::active_lockouts( $recent_ip );
			if ( $l ) {
				$locked[ $recent_ip ] = $l;
			}
		}
		$locked_ips = count( $locked );
		$lock_map   = array();
		foreach ( $ips as $row ) {
			$lock_map[ $row->ip ] = isset( $locked[ $row->ip ] ) ? $locked[ $row->ip ] : array();
		}

		// Protections, as shown on the settings screens.
		$all_cards = self::cards( $s );
		$rows      = array();
		foreach ( self::PROTECTION_TABS as $area ) {
			foreach ( isset( $all_cards[ $area ] ) ? $all_cards[ $area ] : array() as $card ) {
				if ( null !== $card['on'] ) {
					$rows[] = array( $card['short'], $card['on'] );
				}
			}
		}
		$on_count = count( array_filter( wp_list_pluck( $rows, 1 ) ) );
		$core_on  = $s['reg_block_closed'] && ( $s['reg_honeypot'] || $s['reg_require_token'] );
		$tabs     = self::tabs();

		// Store checklist, needed for "Needs your attention" near the top.
		$myaccount_reg = 'yes' === get_option( 'woocommerce_enable_myaccount_registration' );
		$new_acct      = get_option( 'woocommerce_customer_new_account_settings', array() );
		$new_acct_on   = ! is_array( $new_acct ) || ! isset( $new_acct['enabled'] ) || 'no' !== $new_acct['enabled'];
		$security      = WPRBS_Setup::security_plugins();
		$login_on      = ! empty( $s['login_protect'] );
		$checks        = array(
			// state: ok | warn | neutral.
			array(
				__( 'Account creation on the My Account page', 'wordpromise-bot-shield' ),
				$myaccount_reg ? 'ok' : ( $s['reg_block_closed'] ? 'ok' : 'warn' ),
				$myaccount_reg ? __( 'Allowed. Honeypot, token, rate and email checks apply.', 'wordpromise-bot-shield' ) : ( $s['reg_block_closed'] ? __( 'Off. Direct posts are blocked by the route lock.', 'wordpromise-bot-shield' ) : __( 'Off, but bots can still post to the form handler. Turn on the route lock.', 'wordpromise-bot-shield' ) ),
			),
			array( __( 'Account creation at checkout', 'wordpromise-bot-shield' ), 'neutral', 'yes' === get_option( 'woocommerce_enable_signup_and_login_from_checkout' ) ? __( 'Allowed', 'wordpromise-bot-shield' ) : __( 'Off', 'wordpromise-bot-shield' ) ),
			array( __( 'Guest checkout', 'wordpromise-bot-shield' ), 'neutral', 'yes' === get_option( 'woocommerce_enable_guest_checkout' ) ? __( 'Allowed', 'wordpromise-bot-shield' ) : __( 'Off', 'wordpromise-bot-shield' ) ),
			array( __( 'WordPress "Anyone can register"', 'wordpromise-bot-shield' ), get_option( 'users_can_register' ) ? 'warn' : 'ok', get_option( 'users_can_register' ) ? __( 'On. Most stores do not need this.', 'wordpromise-bot-shield' ) : __( 'Off', 'wordpromise-bot-shield' ) ),
			array( __( '"New account" customer email', 'wordpromise-bot-shield' ), 'neutral', $new_acct_on ? __( 'Enabled', 'wordpromise-bot-shield' ) : __( 'Disabled', 'wordpromise-bot-shield' ) ),
			array( __( 'Security plugin', 'wordpromise-bot-shield' ), $security && $login_on ? 'warn' : 'neutral', $security ? implode( ', ', $security ) . ( $login_on ? ' · ' . __( 'it may already limit logins; you could turn ours off.', 'wordpromise-bot-shield' ) : '' ) : __( 'None detected', 'wordpromise-bot-shield' ) ),
		);
		/**
		 * Rows for the store checklist on the Overview: array( title, ok|warn|neutral, detail[, 'critical'] ).
		 *
		 * @param array $rows Rows.
		 */
		$checks        = array_merge( $checks, WPRBS_Health::items(), (array) apply_filters( 'wprbs_checklist_items', array() ) );
		$pay_stats     = (bool) apply_filters( 'wprbs_payment_stats', false );
		$locked_emails = WPRBS_Protection::locked_emails();
		$recs          = class_exists( 'WPRBS_Setup' ) ? WPRBS_Setup::changes( null, false ) : array();
		$compat_issues = WPRBS_Compat::visible_issues( WPRBS_Compat::state() );

		/* ---------- Hero ---------- */
		list( $last ) = WPRBS_Log::query(
			array(
				'paged'    => 1,
				'per_page' => 1,
			)
		);
		$last_block   = '';
		if ( $last && ! in_array( $last[0]->event, WPRBS_Log::INFO_EVENTS, true ) ) {
			/* translators: %s: time ago, e.g. "5 mins" */
			$last_block = sprintf( __( 'Last block %s ago', 'wordpromise-bot-shield' ), human_time_diff( strtotime( $last[0]->created . ' UTC' ) ) );
		}
		$total = count( $rows );
		$circ  = 2 * M_PI * 52;
		echo '<section class="wbs-hero ' . ( $core_on ? 'is-on' : 'is-warn' ) . '">';
		printf(
			'<div class="wbs-ring" role="img" aria-label="%1$s"><svg viewBox="0 0 128 128" aria-hidden="true"><circle cx="64" cy="64" r="52" class="trk"/><circle cx="64" cy="64" r="52" class="val" stroke-dasharray="%2$s %3$s" transform="rotate(-90 64 64)"/></svg><div class="wbs-ring-n"><b>%4$s</b><span>%5$s</span></div></div>',
			/* translators: 1: protections on, 2: total protections */
			esc_attr( sprintf( __( '%1$d of %2$d protections on', 'wordpromise-bot-shield' ), $on_count, $total ) ),
			esc_attr( round( $total ? $circ * $on_count / $total : 0, 1 ) ),
			esc_attr( round( $circ, 1 ) ),
			esc_html( $on_count . '/' . $total ),
			esc_html__( 'protections on', 'wordpromise-bot-shield' )
		);
		echo '<div class="wbs-hero-text">';
		echo '<p class="wbs-eyebrow"><span class="pulse"></span>' . ( $core_on ? esc_html__( 'Protection active', 'wordpromise-bot-shield' ) : esc_html__( 'Action needed', 'wordpromise-bot-shield' ) ) . ( $last_block ? ' · ' . esc_html( $last_block ) : '' ) . '</p>';
		if ( ! $core_on ) {
			$headline = __( 'Registration protection is off', 'wordpromise-bot-shield' );
		} else {
			/**
			 * Overview headline while sign-up protection is on (Bot Shield Pro: "Your store is protected").
			 *
			 * @param string $headline Headline.
			 */
			$headline = (string) apply_filters( 'wprbs_dashboard_headline', __( 'Sign-up protection is on', 'wordpromise-bot-shield' ) );
		}
		echo '<h2>' . esc_html( $headline ) . '</h2>';
		echo '<p class="wbs-hero-sub">';
		if ( $blocked_week ) {
			/* translators: %s: number of blocked attempts */
			printf( esc_html( _n( 'Bot Shield stopped %s bot attempt in the last 7 days.', 'Bot Shield stopped %s bot attempts in the last 7 days.', $blocked_week, 'wordpromise-bot-shield' ) ), '<strong>' . esc_html( number_format_i18n( $blocked_week ) ) . '</strong>' );
		} else {
			esc_html_e( 'No bot attempts in the last 7 days. Bot Shield keeps watching.', 'wordpromise-bot-shield' );
		}
		if ( $compat_issues ) {
			echo ' <a href="#wbs-compat" class="wbs-hero-link">' . esc_html__( 'Version check needs attention', 'wordpromise-bot-shield' ) . '</a>';
		}
		echo '</p>';
		echo '<div class="wbs-hero-actions"><a class="button button-primary" href="' . esc_url( self::url( 'registration' ) ) . '">' . esc_html__( 'Manage protections', 'wordpromise-bot-shield' ) . '</a><a class="button" href="' . esc_url( self::url( 'log' ) ) . '">' . esc_html__( 'Activity log', 'wordpromise-bot-shield' ) . '</a></div>';
		echo '</div>';
		echo '<ul class="wbs-hero-areas">';
		foreach ( self::PROTECTION_TABS as $area ) {
			list( $a_on, $a_total ) = self::card_count( isset( $all_cards[ $area ] ) ? $all_cards[ $area ] : array() );
			if ( ! $a_total ) {
				continue;
			}
			printf(
				'<li><a href="%s">%s<span class="name">%s</span><span class="bar"><span style="width:%s%%"></span></span><span class="n">%s</span></a></li>',
				esc_url( self::url( $area ) ),
				wp_kses( self::icon( self::area_icon( $area ) ), self::allowed_html() ),
				esc_html( $tabs[ $area ] ),
				esc_attr( $a_total ? round( 100 * $a_on / $a_total ) : 0 ),
				esc_html( $a_on . '/' . $a_total )
			);
		}
		echo '</ul></section>';

		// A version mismatch goes straight under the banner; otherwise the panel sits in the side column.
		if ( $compat_issues ) {
			WPRBS_Compat::render_panel();
		}

		/* ---------- KPI tiles ---------- */
		$spark = array();
		foreach ( array_slice( $days, -7, 7, true ) as $counts ) {
			$spark[] = WPRBS_Log::blocked_total( $counts );
		}
		$delta    = $blocked_day - $blocked_prev;
		$delta_tx = 0 === $blocked_prev && 0 === $blocked_day ? '' : sprintf( '%s %s %s', $delta > 0 ? '▲' : ( $delta < 0 ? '▼' : '=' ), number_format_i18n( abs( $delta ) ), __( 'vs previous 24 h', 'wordpromise-bot-shield' ) );
		$failed   = isset( $week['payment_failed'] ) ? $week['payment_failed'] : 0;
		$tiles    = array(
			// icon, tone, number, label, sub line, sparkline, link.
			array( 'block', 'brand', $blocked_day, __( 'Blocked in the last 24 hours', 'wordpromise-bot-shield' ), $delta_tx, null, self::url( 'log' ) ),
			array( 'shield-o', 'brand', $blocked_week, __( 'Blocked in the last 7 days', 'wordpromise-bot-shield' ), '', $spark, self::url( 'log' ) ),
			array( 'user', 'info', isset( $week['account_created'] ) ? $week['account_created'] : 0, __( 'New customer accounts, 7 days', 'wordpromise-bot-shield' ), '', null, self::url( 'log', array( 'event' => 'account_created' ) ) ),
		);
		if ( $pay_stats ) {
			$tiles[] = array( 'card', $failed ? 'warn' : 'info', $failed, __( 'Failed payments, 7 days', 'wordpromise-bot-shield' ), '', null, self::url( 'log', array( 'event' => 'payment_failed' ) ) );
			$tiles[] = array( 'lock', $locked_ips ? 'bad' : 'good', $locked_ips, __( 'IPs locked out right now', 'wordpromise-bot-shield' ), '', null, '#wbs-unblock' );
		}
		echo '<div class="wbs-tiles">';
		foreach ( $tiles as $t ) {
			echo '<a class="wbs-tile is-' . esc_attr( $t[1] ) . '" href="' . esc_url( $t[6] ) . '"><div class="wbs-tile-top"><span class="wbs-tile-icon">' . wp_kses( self::icon( $t[0] ), self::allowed_html() ) . '</span>';
			if ( $t[5] ) {
				echo wp_kses( self::sparkline( $t[5] ), self::allowed_html() );
			}
			echo '</div><div class="wbs-tile-n">' . esc_html( number_format_i18n( $t[2] ) ) . '</div><div class="wbs-tile-l">' . esc_html( $t[3] ) . '</div>';
			if ( $t[4] ) {
				echo '<div class="wbs-tile-d">' . esc_html( $t[4] ) . '</div>';
			}
			echo '</a>';
		}
		echo '</div>';

		/* ---------- Needs your attention ---------- */
		/**
		 * Items for "Needs your attention": array( urgent|warn|info|tip, title, detail, link, action ) (Bot Shield Pro adds its own).
		 *
		 * @param array $todo Items.
		 */
		$todo   = (array) apply_filters( 'wprbs_attention_items', array() );
		$update = self::update_available();
		if ( $update ) {
			$todo[] = array(
				'warn',
				/* translators: %s: version number */
				sprintf( __( 'Bot Shield %s is available', 'wordpromise-bot-shield' ), $update['version'] ),
				'' !== $update['url']
					/* translators: %s: installed version */
					? sprintf( __( 'You have version %s. Updating takes a few seconds and keeps all your settings.', 'wordpromise-bot-shield' ), WPRBS_VERSION )
					/* translators: %s: installed version */
					: sprintf( __( 'You have version %s. Ask your site administrator to update it.', 'wordpromise-bot-shield' ), WPRBS_VERSION ),
				'' !== $update['url'] ? $update['url'] : admin_url( 'plugins.php' ),
				'' !== $update['url'] ? __( 'Update now', 'wordpromise-bot-shield' ) : __( 'View plugins', 'wordpromise-bot-shield' ),
			);
		}
		foreach ( $checks as $c ) {
			if ( 'warn' === $c[1] ) {
				$todo[] = array( isset( $c[3] ) && 'critical' === $c[3] ? 'urgent' : 'warn', $c[0], $c[2], '#wbs-checklist', __( 'How to fix', 'wordpromise-bot-shield' ) );
			}
		}
		$locked_n = count( $locked ) + count( $locked_emails );
		if ( $locked_n ) {
			$todo[] = array(
				'info',
				/* translators: %d: number of visitors */
				sprintf( _n( '%d visitor is locked out right now', '%d visitors are locked out right now', $locked_n, 'wordpromise-bot-shield' ), $locked_n ),
				__( 'Usually bots. If one of them is a real customer, you can unblock them.', 'wordpromise-bot-shield' ),
				'#wbs-unblock',
				__( 'Review', 'wordpromise-bot-shield' ),
			);
		}
		if ( $recs ) {
			$todo[] = array(
				'tip',
				/* translators: %d: number of settings */
				sprintf( _n( '%d recommended setting is not applied yet', '%d recommended settings are not applied yet', count( $recs ), 'wordpromise-bot-shield' ), count( $recs ) ),
				__( 'Quick setup suggests settings that fit this store. Nothing changes until you apply them.', 'wordpromise-bot-shield' ),
				self::url( 'setup' ),
				__( 'Open Quick setup', 'wordpromise-bot-shield' ),
			);
		}
		if ( ! $s['log_enabled'] ) {
			$todo[] = array( 'warn', __( 'The activity log is switched off', 'wordpromise-bot-shield' ), __( 'The numbers on this page stop updating until you switch it back on.', 'wordpromise-bot-shield' ), self::url( 'general' ) . '#wbs-card-log', __( 'Switch on', 'wordpromise-bot-shield' ) );
		}
		$order = array(
			'urgent' => 0,
			'warn'   => 1,
			'info'   => 2,
			'tip'    => 3,
		);
		usort(
			$todo,
			function ( $a, $b ) use ( $order ) {
				return $order[ $a[0] ] - $order[ $b[0] ];
			}
		);
		$levels = array(
			'urgent' => array( __( 'Urgent', 'wordpromise-bot-shield' ), 'warn' ),
			'warn'   => array( __( 'Check', 'wordpromise-bot-shield' ), 'warn' ),
			'info'   => array( __( 'Lockouts', 'wordpromise-bot-shield' ), 'lock' ),
			'tip'    => array( __( 'Suggestion', 'wordpromise-bot-shield' ), 'wand' ),
		);
		echo '<section class="wbs-attention"><div class="wbs-sec-head"><h2>' . esc_html__( 'Needs your attention', 'wordpromise-bot-shield' );
		if ( $todo ) {
			echo ' <span class="wbs-count">' . esc_html( number_format_i18n( count( $todo ) ) ) . '</span>';
		}
		echo '</h2>';
		if ( $todo ) {
			echo '<span class="wbs-sec-sub">' . esc_html__( 'Most urgent first', 'wordpromise-bot-shield' ) . '</span>';
		}
		echo '</div>';
		if ( ! $todo ) {
			echo '<p class="wbs-allgood">' . wp_kses( self::icon( 'check' ), self::allowed_html() ) . esc_html__( 'Nothing needs your attention. Bot Shield is running normally.', 'wordpromise-bot-shield' ) . '</p>';
		} else {
			echo '<ul class="wbs-todo">';
			foreach ( $todo as $t ) {
				printf(
					'<li class="is-%1$s"><a href="%2$s"><span class="wbs-todo-icon">%3$s</span><span class="txt"><span class="lvl">%4$s</span><strong>%5$s</strong><span class="detail">%6$s</span></span><span class="go">%7$s%8$s</span></a></li>',
					esc_attr( $t[0] ),
					esc_url( $t[3] ),
					wp_kses( self::icon( $levels[ $t[0] ][1] ), self::allowed_html() ),
					esc_html( $levels[ $t[0] ][0] ),
					esc_html( $t[1] ),
					esc_html( $t[2] ),
					esc_html( $t[4] ),
					wp_kses( self::icon( 'chevron' ), self::allowed_html() )
				);
			}
			echo '</ul>';
		}
		echo '</section>';

		echo '<div class="wbs-grid"><div class="wbs-col">';

		/* ---------- Chart ---------- */
		$totals = array_fill_keys( array_keys( $cats ), 0 );
		$series = array();
		foreach ( $days as $date => $counts ) {
			$bucket = array_fill_keys( array_keys( $cats ), 0 );
			foreach ( $counts as $event => $n ) {
				$cat = WPRBS_Log::category( $event );
				if ( isset( $bucket[ $cat ] ) ) {
					$bucket[ $cat ] += $n;
					$totals[ $cat ] += $n;
				}
			}
			$series[ $date ] = $bucket;
		}
		echo '<div class="wbs-panel wbs-chart-panel"><div class="wbs-panel-head"><div><h2>' . esc_html__( 'Blocked attempts, last 14 days', 'wordpromise-bot-shield' ) . '</h2><p class="wbs-panel-sub">' . esc_html__( 'Each column is one day, split by what was attacked. Point at a column for details.', 'wordpromise-bot-shield' ) . '</p></div>';
		echo '<div class="wbs-big"><b>' . esc_html( number_format_i18n( array_sum( $totals ) ) ) . '</b><span>' . esc_html__( 'in 14 days', 'wordpromise-bot-shield' ) . '</span></div></div>';
		echo '<ul class="wbs-legend">';
		foreach ( $cats as $key => $cat ) {
			/**
			 * Whether a chart category with nothing blocked still shows in the legend (free: sign-ups and the IP blocklist).
			 *
			 * @param bool   $show Show it.
			 * @param string $key  Category.
			 */
			if ( ! $totals[ $key ] && ! apply_filters( 'wprbs_show_empty_category', in_array( $key, array( 'registration', 'ip' ), true ), $key ) ) {
				continue;
			}
			printf( '<li class="%s"><span class="sw" style="background:%s"></span>%s <b>%s</b></li>', $totals[ $key ] ? '' : 'is-zero', esc_attr( $cat[1] ), esc_html( $cat[0] ), esc_html( number_format_i18n( $totals[ $key ] ) ) );
		}
		echo '</ul>';
		echo wp_kses( self::column_chart( $series, $cats ), self::allowed_html() );
		echo '</div>';

		echo '<div class="wbs-row">';

		/* ---------- What was blocked, 30 days ---------- */
		echo '<div class="wbs-panel"><div class="wbs-panel-head"><h2>' . esc_html__( 'What was blocked, 30 days', 'wordpromise-bot-shield' ) . '</h2></div>';
		$blocks = array();
		foreach ( $month as $event => $n ) {
			if ( 'info' !== WPRBS_Log::category( $event ) ) {
				$blocks[ $event ] = $n;
			}
		}
		arsort( $blocks );
		if ( ! $blocks ) {
			echo '<p class="wbs-empty">' . esc_html__( 'Nothing blocked yet. Blocked attempts will appear here.', 'wordpromise-bot-shield' ) . '</p>';
		} else {
			// The six biggest show; the rest fold away under "Show more".
			$max   = max( $blocks );
			$lists = array( array_slice( $blocks, 0, 6, true ), array_slice( $blocks, 6, null, true ) );
			foreach ( $lists as $i => $list ) {
				if ( ! $list ) {
					continue;
				}
				if ( 1 === $i ) {
					/* translators: %d: number of other kinds of blocks */
					echo '<details class="wbs-passed"><summary>' . esc_html( sprintf( _n( 'Show %d more', 'Show %d more', count( $list ), 'wordpromise-bot-shield' ), count( $list ) ) ) . '</summary>';
				}
				echo '<ul class="wbs-bars">';
				foreach ( $list as $event => $n ) {
					$cat = $cats[ WPRBS_Log::category( $event ) ];
					printf(
						'<li><a href="%s"><span class="lbl">%s</span><span class="val">%s</span><span class="track"><span class="fill" style="width:%s%%;background:%s"></span></span></a></li>',
						esc_url( self::url( 'log', array( 'event' => $event ) ) ),
						esc_html( WPRBS_Log::label( $event ) ),
						esc_html( number_format_i18n( $n ) ),
						esc_attr( max( 2, round( 100 * $n / $max ) ) ),
						esc_attr( $cat[1] )
					);
				}
				echo '</ul>';
				if ( 1 === $i ) {
					echo '</details>';
				}
			}
		}
		echo '</div>';

		/* ---------- Top IPs ---------- */
		echo '<div class="wbs-panel"><div class="wbs-panel-head"><h2>' . esc_html__( 'Most blocked IPs, last 7 days', 'wordpromise-bot-shield' ) . '</h2></div>';
		if ( ! $ips ) {
			echo '<p class="wbs-empty">' . esc_html__( 'No blocked IPs.', 'wordpromise-bot-shield' ) . '</p>';
		} else {
			$max = max( wp_list_pluck( $ips, 'n' ) );
			echo '<table class="wbs-table"><thead><tr><th>IP</th><th>' . esc_html__( 'Blocks', 'wordpromise-bot-shield' ) . '</th><th>' . esc_html__( 'Last seen', 'wordpromise-bot-shield' ) . '</th></tr></thead><tbody>';
			foreach ( $ips as $row ) {
				$locks = $lock_map[ $row->ip ];
				printf(
					'<tr><td><a href="%s"><code>%s</code></a>%s</td><td class="wbs-ncell"><span class="num">%d</span><span class="track"><span class="fill" style="width:%s%%"></span></span></td><td class="wbs-nowrap">%s</td></tr>',
					esc_url( self::url( 'log', array( 'ip' => $row->ip ) ) ),
					esc_html( $row->ip ),
					$locks ? ' <span class="wbs-warn" title="' . esc_attr( implode( ', ', $locks ) ) . '">' . esc_html__( 'Locked', 'wordpromise-bot-shield' ) . '</span>' : '',
					(int) $row->n,
					esc_attr( max( 3, round( 100 * $row->n / $max ) ) ),
					/* translators: %s: time ago */
					esc_html( sprintf( __( '%s ago', 'wordpromise-bot-shield' ), human_time_diff( strtotime( $row->last_seen . ' UTC' ) ) ) )
				);
			}
			echo '</tbody></table>';
		}
		echo '</div></div>';

		/* ---------- Recent activity ---------- */
		echo '<div class="wbs-panel"><div class="wbs-panel-head"><h2>' . esc_html__( 'Recent activity', 'wordpromise-bot-shield' ) . '</h2><a href="' . esc_url( self::url( 'log' ) ) . '">' . esc_html__( 'Full activity log →', 'wordpromise-bot-shield' ) . '</a></div>';
		list( $recent ) = WPRBS_Log::query(
			array(
				'paged'    => 1,
				'per_page' => 8,
			)
		);
		if ( ! $recent ) {
			echo '<p class="wbs-empty">' . esc_html__( 'Nothing recorded yet.', 'wordpromise-bot-shield' ) . '</p>';
		} else {
			echo '<ol class="wbs-feed">';
			foreach ( $recent as $row ) {
				$info = in_array( $row->event, WPRBS_Log::INFO_EVENTS, true );
				$time = strtotime( $row->created . ' UTC' );
				printf(
					'<li class="%1$s"><span class="dot" style="background:%2$s"></span><div class="what"><strong>%3$s</strong><span class="meta"><a href="%4$s"><code>%5$s</code></a>%6$s</span></div><time datetime="%7$s" title="%8$s">%9$s</time></li>',
					$info ? 'is-info' : 'is-block',
					esc_attr( $info ? '#c3c4c7' : $cats[ WPRBS_Log::category( $row->event ) ][1] ),
					esc_html( WPRBS_Log::label( $row->event ) ),
					esc_url( self::url( 'log', array( 'ip' => $row->ip ) ) ),
					esc_html( $row->ip ),
					'' !== $row->detail ? ' · ' . esc_html( $row->detail ) : '',
					esc_attr( gmdate( 'c', $time ) ),
					esc_attr( $row->created . ' UTC' ),
					/* translators: %s: time ago */
					esc_html( sprintf( __( '%s ago', 'wordpromise-bot-shield' ), human_time_diff( $time ) ) )
				);
			}
			echo '</ol>';
		}
		echo '</div>';

		echo '</div><aside class="wbs-col wbs-aside">';

		/* ---------- Locked out + unblock ---------- */
		echo '<div class="wbs-panel" id="wbs-unblock"><div class="wbs-panel-head"><h2>' . esc_html__( 'Locked out right now', 'wordpromise-bot-shield' ) . '</h2>' . ( $locked_n ? '<span class="wbs-count is-bad">' . esc_html( number_format_i18n( $locked_n ) ) . '</span>' : '' ) . '</div>';
		if ( ! $locked && ! $locked_emails ) {
			echo '<p class="wbs-allgood is-small">' . wp_kses( self::icon( 'check' ), self::allowed_html() ) . esc_html__( 'No IP or email is locked out.', 'wordpromise-bot-shield' ) . '</p>';
		} else {
			echo '<ul class="wbs-locked">';
			foreach ( $locked as $lip => $l ) {
				printf( '<li><code>%s</code><span class="wbs-warn">%s</span>%s</li>', esc_html( $lip ), esc_html( implode( ', ', $l ) ), wp_kses( self::unblock_button( $lip ), self::allowed_html() ) );
			}
			foreach ( $locked_emails as $hash => $masked ) {
				printf( '<li><code>%s</code><span class="wbs-warn">%s</span>%s</li>', esc_html( $masked ), esc_html__( 'card (email)', 'wordpromise-bot-shield' ), wp_kses( self::unblock_button( '', $hash ), self::allowed_html() ) );
			}
			echo '</ul>';
		}
		echo '<h3>' . esc_html__( 'Unblock an IP or email', 'wordpromise-bot-shield' ) . '</h3>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="wbs-unblock">';
		wp_nonce_field( 'wprbs_unblock' );
		echo '<input type="hidden" name="action" value="wprbs_unblock" /><label class="screen-reader-text" for="wprbs_unblock_ip">' . esc_html__( 'IP or email', 'wordpromise-bot-shield' ) . '</label><input type="text" id="wprbs_unblock_ip" name="ip" placeholder="203.0.113.7 / name@example.com" /> ';
		submit_button( __( 'Unblock', 'wordpromise-bot-shield' ), 'secondary', 'submit', false );
		echo '</form>';
		echo '<p class="wbs-panel-sub">' . esc_html__( 'For a real customer who was blocked. Enter their IP address or billing email to clear its lockouts and counters. To unblock an IP permanently, add it to the allowlist.', 'wordpromise-bot-shield' ) . '</p>';
		echo '</div>';

		/* ---------- Protection status ---------- */
		echo '<div class="wbs-panel"><div class="wbs-panel-head"><h2>' . esc_html__( 'Protection status', 'wordpromise-bot-shield' ) . '</h2><a href="' . esc_url( self::url( 'registration' ) ) . '">' . esc_html__( 'Manage →', 'wordpromise-bot-shield' ) . '</a></div><div class="wbs-areas">';
		foreach ( self::PROTECTION_TABS as $area ) {
			$area_cards         = isset( $all_cards[ $area ] ) ? $all_cards[ $area ] : array();
			list( $on, $a_tot ) = self::card_count( $area_cards );
			if ( ! $a_tot ) {
				continue;
			}
			printf(
				'<details class="wbs-area"><summary>%s<strong>%s</strong><span class="wbs-cnt%s">%s</span></summary><ul>',
				wp_kses( self::icon( self::area_icon( $area ) ), self::allowed_html() ),
				esc_html( $tabs[ $area ] ),
				$on ? ' has-on' : '',
				/* translators: 1: protections on, 2: total protections */
				esc_html( sprintf( __( '%1$d of %2$d on', 'wordpromise-bot-shield' ), $on, $a_tot ) )
			);
			foreach ( $area_cards as $card ) {
				if ( null === $card['on'] ) {
					continue;
				}
				printf(
					'<li><a href="%s"><span class="dot%s"></span><span class="name">%s</span>%s</a></li>',
					esc_url( self::url( $area ) . '#wbs-card-' . $card['id'] ),
					$card['on'] ? ' on' : '',
					esc_html( $card['short'] ),
					wp_kses( self::badge( $card['on'] ), self::allowed_html() )
				);
			}
			echo '</ul></details>';
		}
		echo '</div></div>';

		/* ---------- Store security checklist ---------- */
		self::render_checklist( $checks );

		/* ---------- Last 30 days ---------- */
		echo '<div class="wbs-panel"><div class="wbs-panel-head"><h2>' . esc_html__( 'Last 30 days', 'wordpromise-bot-shield' ) . '</h2></div><dl class="wbs-facts">';
		$facts = array(
			__( 'Blocked attempts', 'wordpromise-bot-shield' ) => WPRBS_Log::blocked_total( $month ),
			__( 'New customer accounts', 'wordpromise-bot-shield' ) => isset( $month['account_created'] ) ? $month['account_created'] : 0,
		);
		if ( $pay_stats ) {
			$facts[ __( 'Failed payments', 'wordpromise-bot-shield' ) ]      = isset( $month['payment_failed'] ) ? $month['payment_failed'] : 0;
			$facts[ __( 'Invalid coupon codes', 'wordpromise-bot-shield' ) ] = isset( $month['coupon_failed'] ) ? $month['coupon_failed'] : 0;
		}
		foreach ( $facts as $label => $n ) {
			printf( '<div><dt>%s</dt><dd>%s</dd></div>', esc_html( $label ), esc_html( number_format_i18n( $n ) ) );
		}
		echo '</dl></div>';

		if ( ! $compat_issues ) {
			WPRBS_Compat::render_panel();
		}

		echo '</aside></div>';
	}

	/**
	 * Store security checklist panel on the Overview.
	 *
	 * @param array $checks Checklist rows.
	 */
	private static function render_checklist( array $checks ) {
		$icon_for = array(
			'ok'      => 'check',
			'warn'    => 'warn',
			'neutral' => 'dash',
		);
		$to_fix   = array();
		$passed   = array();
		foreach ( $checks as $c ) {
			if ( 'warn' === $c[1] ) {
				$to_fix[] = $c;
			} else {
				$passed[] = $c;
			}
		}
		echo '<div class="wbs-panel" id="wbs-checklist"><div class="wbs-panel-head"><h2>' . esc_html__( 'Store checklist', 'wordpromise-bot-shield' ) . '</h2>';
		/**
		 * Extra controls in the checklist panel's heading (Bot Shield Pro: "Check now").
		 */
		do_action( 'wprbs_checklist_head' );
		echo '</div>';
		$score = count( $checks ) ? round( 100 * count( $passed ) / count( $checks ) ) : 100;
		printf(
			'<div class="wbs-score"><span class="bar"><span style="width:%s%%"></span></span><span>%s</span></div>',
			esc_attr( $score ),
			/* translators: 1: checks passed, 2: checks to fix */
			esc_html( sprintf( __( '%1$d fine · %2$d to fix', 'wordpromise-bot-shield' ), count( $passed ), count( $to_fix ) ) )
		);
		echo '<ul class="wbs-checks">';
		foreach ( $to_fix as $c ) {
			printf( '<li class="is-warn%s">%s<div><strong>%s</strong><span>%s</span></div></li>', esc_attr( isset( $c[3] ) && 'critical' === $c[3] ? ' is-urgent' : '' ), wp_kses( self::icon( 'warn' ), self::allowed_html() ), esc_html( $c[0] ), esc_html( $c[2] ) );
		}
		echo '</ul>';
		if ( $passed ) {
			/* translators: %d: number of checks */
			echo '<details class="wbs-passed"' . ( $to_fix ? '' : ' open' ) . '><summary>' . esc_html( sprintf( _n( 'Show %d check that is fine', 'Show %d checks that are fine', count( $passed ), 'wordpromise-bot-shield' ), count( $passed ) ) ) . '</summary><ul class="wbs-checks">';
			foreach ( $passed as $c ) {
				printf( '<li class="is-%s">%s<div><strong>%s</strong><span>%s</span></div></li>', esc_attr( $c[1] ), wp_kses( self::icon( $icon_for[ $c[1] ] ), self::allowed_html() ), esc_html( $c[0] ), esc_html( $c[2] ) );
			}
			echo '</ul></details>';
		}
		/**
		 * Below the checklist rows (Bot Shield Pro: what its checks add without a licence).
		 */
		do_action( 'wprbs_checklist_foot' );
		echo '</div>';
	}

	/**
	 * One-click Unblock form for an IP or a locked billing email.
	 *
	 * @param string $ip         IP address.
	 * @param string $email_hash Hash of a locked billing email.
	 */
	private static function unblock_button( $ip, $email_hash = '' ) {
		$field = '' !== $email_hash ? '<input type="hidden" name="email_hash" value="' . esc_attr( $email_hash ) . '">' : '<input type="hidden" name="ip" value="' . esc_attr( $ip ) . '">';
		return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="wbs-inline">' . wp_nonce_field( 'wprbs_unblock', '_wpnonce', true, false ) . '<input type="hidden" name="action" value="wprbs_unblock">' . $field . '<button class="button-link">' . esc_html__( 'Unblock', 'wordpromise-bot-shield' ) . '</button></form>';
	}

	/**
	 * Small SVG sparkline (7 points).
	 *
	 * @param array $values Data points.
	 */
	private static function sparkline( array $values ) {
		$w   = 96;
		$h   = 30;
		$max = max( 1, max( $values ) );
		$n   = count( $values );
		$pts = array();
		foreach ( array_values( $values ) as $i => $v ) {
			$pts[] = round( $n > 1 ? $i * ( $w - 4 ) / ( $n - 1 ) + 2 : $w / 2, 1 ) . ',' . round( $h - 3 - ( $h - 6 ) * $v / $max, 1 );
		}
		$last            = end( $pts );
		list( $lx, $ly ) = explode( ',', $last );
		return '<svg class="wbs-spark" viewBox="0 0 ' . $w . ' ' . $h . '" width="' . $w . '" height="' . $h . '" role="img" aria-label="' . esc_attr( implode( ', ', $values ) ) . '">'
			. '<polygon points="2,' . ( $h - 3 ) . ' ' . implode( ' ', $pts ) . ' ' . ( $w - 2 ) . ',' . ( $h - 3 ) . '" fill="currentColor" opacity=".12"/>'
			. '<polyline points="' . implode( ' ', $pts ) . '" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" stroke-linecap="round"/>'
			. '<circle cx="' . $lx . '" cy="' . $ly . '" r="3" fill="currentColor"/></svg>';
	}

	/**
	 * Stacked column chart, one column per day, stacked by category in a fixed order.
	 *
	 * @param array $series 'Y-m-d' => category => count.
	 * @param array $cats   category => array( label, colour ).
	 */
	private static function column_chart( array $series, array $cats ) {
		$w      = 720;
		$h      = 230;
		$left   = 34;
		$bottom = 26;
		$top    = 10;
		$plot_h = $h - $top - $bottom;
		$max    = 0;
		foreach ( $series as $bucket ) {
			$max = max( $max, array_sum( $bucket ) );
		}
		if ( 0 === $max ) {
			return '<p class="wbs-empty">' . esc_html__( 'Nothing blocked in the last 14 days.', 'wordpromise-bot-shield' ) . '</p>';
		}
		// Nice axis maximum and 4 gridlines.
		$step = max( 1, (int) ceil( $max / 4 ) );
		$mag  = pow( 10, floor( log10( $step ) ) );
		foreach ( array( 1, 2, 2.5, 5, 10 ) as $m ) {
			if ( $m * $mag >= $step ) {
				$step = (int) ceil( $m * $mag );
				break;
			}
		}
		$axis = $step * 4;
		$n    = count( $series );
		$slot = ( $w - $left ) / $n;
		$bw   = min( 30, $slot * 0.62 );
		$svg  = '<div class="wbs-chart"><svg viewBox="0 0 ' . $w . ' ' . $h . '" role="img" aria-label="' . esc_attr__( 'Blocked attempts per day, stacked by category', 'wordpromise-bot-shield' ) . '">';
		for ( $g = 0; $g <= 4; $g++ ) {
			$y    = $top + $plot_h - $plot_h * ( $g * $step ) / $axis;
			$svg .= '<line x1="' . $left . '" x2="' . $w . '" y1="' . round( $y, 1 ) . '" y2="' . round( $y, 1 ) . '" class="' . ( 0 === $g ? 'base' : 'grid' ) . '"/>';
			$svg .= '<text x="' . ( $left - 6 ) . '" y="' . round( $y + 4, 1 ) . '" text-anchor="end" class="ax">' . esc_html( number_format_i18n( $g * $step ) ) . '</text>';
		}
		$i = 0;
		foreach ( $series as $date => $bucket ) {
			$x     = $left + $i * $slot + ( $slot - $bw ) / 2;
			$y     = $top + $plot_h;
			$total = array_sum( $bucket );
			$tip   = wp_date( 'j M', strtotime( $date . ' 12:00 UTC' ) ) . ': ' . number_format_i18n( $total );
			$parts = array();
			foreach ( $bucket as $cat => $v ) {
				if ( $v ) {
					$parts[] = $cats[ $cat ][0] . ' ' . number_format_i18n( $v );
				}
			}
			if ( $parts ) {
				$tip .= ' (' . implode( ', ', $parts ) . ')';
			}
			$svg  .= '<g class="col"><title>' . esc_html( $tip ) . '</title>';
			$svg  .= '<rect x="' . round( $x - 4, 1 ) . '" y="' . $top . '" width="' . round( $bw + 8, 1 ) . '" height="' . $plot_h . '" class="hit"/>';
			$segs  = array_filter( $bucket );
			$nsegs = count( $segs );
			$k     = 0;
			foreach ( $segs as $cat => $v ) {
				$sh   = $plot_h * $v / $axis;
				$y   -= $sh;
				$last = ( ++$k === $nsegs );
				$gap  = $k > 1 ? 1 : 0; // 2px surface gap between stacked segments (1px off each side).
				$svg .= '<path d="' . self::bar_path( $x, $y, $bw, max( 1, $sh - $gap ), $last ? 3 : 0 ) . '" fill="' . esc_attr( $cats[ $cat ][1] ) . '"/>';
				$y   -= 0;
			}
			if ( $total ) {
				$svg .= '<text x="' . round( $x + $bw / 2, 1 ) . '" y="' . round( $y - 5, 1 ) . '" text-anchor="middle" class="tot">' . esc_html( number_format_i18n( $total ) ) . '</text>';
			}
			if ( 0 === $i % 2 || $i === $n - 1 ) {
				$svg .= '<text x="' . round( $x + $bw / 2, 1 ) . '" y="' . ( $h - 8 ) . '" text-anchor="middle" class="ax">' . esc_html( wp_date( 'j M', strtotime( $date . ' 12:00 UTC' ) ) ) . '</text>';
			}
			$svg .= '</g>';
			++$i;
		}
		return $svg . '</svg></div>';
	}

	/**
	 * Rect path with only the top corners rounded.
	 *
	 * @param float $x Left edge.
	 * @param float $y Top edge.
	 * @param float $w Width.
	 * @param float $h Height.
	 * @param float $r Corner radius.
	 */
	private static function bar_path( $x, $y, $w, $h, $r ) {
		$r = min( $r, $w / 2, $h );
		$x = round( $x, 1 );
		$y = round( $y, 1 );
		$w = round( $w, 1 );
		$h = round( $h, 1 );
		if ( $r <= 0 ) {
			return "M{$x} {$y}h{$w}v{$h}h-{$w}z";
		}
		$iw = $w - 2 * $r;
		$ih = $h - $r;
		return "M{$x} " . ( $y + $h ) . "v-{$ih}a{$r} {$r} 0 0 1 {$r} -{$r}h{$iw}a{$r} {$r} 0 0 1 {$r} {$r}v{$ih}z";
	}

	/* ------------------------------------------------------------------ Settings tabs. */

	/**
	 * Short introduction under each settings screen's heading.
	 */
	private static function intros() {
		return array(
			'registration' => __( 'Stop bots creating fake customer accounts. Real customers never notice these checks.', 'wordpromise-bot-shield' ),
			'checkout'     => __( 'Protect your payment gateway and coupons from bots. Most of these are off until you switch them on, so checkout works exactly as before. Add your own IP address to the allowlist under Settings before you start.', 'wordpromise-bot-shield' ),
			'login'        => __( 'Stop bots guessing passwords, scanning for usernames and flooding inboxes with password reset emails.', 'wordpromise-bot-shield' ),
			'emails'       => __( 'Keep spam out of your product reviews and protect your email sending allowance.', 'wordpromise-bot-shield' ),
			'general'      => __( 'Technical settings. The defaults suit most stores: only change these if a check on this page tells you to.', 'wordpromise-bot-shield' ),
		);
	}

	/**
	 * Every settings screen as a list of cards, one per protection.
	 *
	 * A card has a plain-language title and summary, an optional main switch ('toggle'), and items:
	 * array( 'switch', key ), array( 'field', key ) or array( 'sentence', 'Text with {key} inputs', 'note' ).
	 * 'on' is whether the protection is running (null for cards that are not a protection), 'short' is its name on
	 * the dashboard, and 'tune' hides the items under "Fine-tune".
	 *
	 * @param array $s Current settings.
	 * @return array<string,array[]> tab => cards.
	 */
	public static function cards( array $s ) {
		$cards = array(
			'registration' => array(
				array(
					'id'     => 'route-lock',
					'icon'   => 'door',
					'title'  => __( 'Block sign-ups while registration is closed', 'wordpromise-bot-shield' ),
					'short'  => __( 'Registration route lock', 'wordpromise-bot-shield' ),
					'desc'   => __( 'When account sign-up on the My Account page is switched off, WooCommerce still accepts sign-ups sent straight to its form. This is how bots usually get in. Accounts created at checkout are not affected.', 'wordpromise-bot-shield' ),
					'toggle' => 'reg_block_closed',
					'on'     => (bool) $s['reg_block_closed'],
					'tune'   => false,
					'items'  => array(),
				),
				array(
					'id'     => 'form-checks',
					'icon'   => 'robot',
					'title'  => __( 'Spot robots filling in the sign-up form', 'wordpromise-bot-shield' ),
					'short'  => __( 'Honeypot, token and timing checks', 'wordpromise-bot-shield' ),
					'desc'   => __( 'Invisible checks that people never notice: a hidden trap field, a signed form token and a minimum time to fill in the form.', 'wordpromise-bot-shield' ),
					'toggle' => '',
					'on'     => $s['reg_honeypot'] || $s['reg_require_token'] || $s['reg_min_seconds'],
					'tune'   => false,
					'items'  => array(
						array( 'switch', 'reg_honeypot' ),
						array( 'switch', 'reg_require_token' ),
						array( 'sentence', __( 'Refuse sign-up forms filled in faster than {reg_min_seconds} seconds.', 'wordpromise-bot-shield' ), __( 'Set to 0 to turn this check off.', 'wordpromise-bot-shield' ) ),
					),
				),
				array(
					'id'     => 'reg-rate',
					'icon'   => 'timer',
					'title'  => __( 'Limit sign-ups from one visitor', 'wordpromise-bot-shield' ),
					'short'  => __( 'Registration rate limit', 'wordpromise-bot-shield' ),
					'desc'   => __( 'Stops one visitor from creating account after account.', 'wordpromise-bot-shield' ),
					'toggle' => '',
					'on'     => $s['reg_rate_limit'] > 0,
					'tune'   => false,
					'items'  => array(
						array( 'sentence', __( 'Allow at most {reg_rate_limit} sign-up attempts from one IP address every {reg_rate_window} minutes.', 'wordpromise-bot-shield' ), __( 'Set the first number to 0 for no limit.', 'wordpromise-bot-shield' ) ),
					),
				),
				array(
					'id'     => 'disposable',
					'icon'   => 'mail',
					'title'  => __( 'Block throwaway and text-message email addresses', 'wordpromise-bot-shield' ),
					'short'  => __( 'Disposable and SMS-gateway emails', 'wordpromise-bot-shield' ),
					/* translators: %d: number of domains */
					'desc'   => sprintf( __( 'Uses a built-in list of %d throwaway inbox services and phone text gateways (such as vtext.com). Bots use those gateways to flood people\'s phones with "new account" messages.', 'wordpromise-bot-shield' ), count( wprbs_disposable_domains() ) ),
					'toggle' => 'reg_block_disposable',
					'on'     => (bool) $s['reg_block_disposable'],
					'tune'   => true,
					'items'  => array(
						array( 'field', 'reg_blocked_domains' ),
						array( 'switch', 'reg_email_checkout' ),
					),
				),
			),
			'general'      => array(
				array(
					'id'     => 'ip-source',
					'icon'   => 'globe',
					'title'  => __( 'How Bot Shield finds the visitor\'s IP address', 'wordpromise-bot-shield' ),
					'short'  => '',
					'desc'   => __( 'Limits and lockouts work per IP address, so this must be the real visitor\'s address. Check the result below against your own IP address.', 'wordpromise-bot-shield' ),
					'before' => 'ip_diagnostics',
					'toggle' => '',
					'on'     => null,
					'tune'   => false,
					'items'  => array(
						array( 'field', 'ip_source' ),
						array( 'field', 'trusted_proxies' ),
					),
				),
				array(
					'id'     => 'ip-lists',
					'icon'   => 'list',
					'title'  => __( 'Always allow and always block', 'wordpromise-bot-shield' ),
					'short'  => '',
					'desc'   => __( 'Add your office and staff IP addresses to the allowlist so you can never lock yourself out.', 'wordpromise-bot-shield' ),
					'toggle' => '',
					'on'     => null,
					'tune'   => false,
					'items'  => array(
						array( 'field', 'ip_allowlist' ),
						array( 'field', 'ip_blocklist' ),
					),
				),
				array(
					'id'     => 'weekly-report',
					'icon'   => 'file',
					'title'  => __( 'Weekly report by email', 'wordpromise-bot-shield' ),
					'short'  => '',
					'desc'   => __( 'Every Monday: how many attacks Bot Shield blocked in the last 7 days and on what, new customer accounts, failed payments, and anything that needs your attention.', 'wordpromise-bot-shield' ),
					'before' => 'report_tools',
					'toggle' => 'report_enabled',
					'on'     => null,
					'tune'   => false,
					'items'  => array(
						array( 'field', 'report_email' ),
					),
				),
				array(
					'id'     => 'admin-accounts',
					'icon'   => 'user',
					'title'  => __( 'Administrator accounts', 'wordpromise-bot-shield' ),
					'short'  => '',
					'desc'   => __( 'Attackers who get in usually create a hidden administrator first. Get an email the moment a new administrator appears, and see every administrator and when they last logged in.', 'wordpromise-bot-shield' ),
					'before' => 'admin_list',
					'toggle' => 'admin_alert',
					'on'     => null,
					'tune'   => false,
					'items'  => array(
						array( 'field', 'alert_email' ),
					),
				),
				array(
					'id'     => 'cleanup',
					'icon'   => 'list',
					'title'  => __( 'Database clean-up', 'wordpromise-bot-shield' ),
					'short'  => '',
					'desc'   => __( 'Bot traffic leaves junk behind: expired cart sessions, expired temporary data and old background-task records. Large amounts slow down checkout and the admin area. Clean-up never touches customers, orders or products.', 'wordpromise-bot-shield' ),
					'before' => 'cleanup_tools',
					'toggle' => '',
					'on'     => null,
					'tune'   => false,
					'items'  => array(),
				),
				array(
					'id'     => 'version-emails',
					'icon'   => 'shield-o',
					'title'  => __( 'Version check emails', 'wordpromise-bot-shield' ),
					'short'  => '',
					'desc'   => __( 'Email me when WordPress, WooCommerce or PHP changes to a version Bot Shield has not been tested with. The same warning always appears in the admin area.', 'wordpromise-bot-shield' ),
					'toggle' => 'compat_email',
					'on'     => null,
					'tune'   => false,
					'items'  => array(),
				),
				array(
					'id'     => 'log',
					'icon'   => 'file',
					'title'  => __( 'Activity log', 'wordpromise-bot-shield' ),
					'short'  => '',
					'desc'   => __( 'Records blocked attempts and new customer accounts in Bot Shield\'s own table. Email addresses are masked, for example j***@example.com.', 'wordpromise-bot-shield' ),
					'toggle' => 'log_enabled',
					'on'     => null,
					'tune'   => false,
					'items'  => array(
						array( 'sentence', __( 'Keep log entries for {log_days} days.', 'wordpromise-bot-shield' ) ),
					),
				),
			),
		);

		/**
		 * Filters the settings cards, for example to add a card for a custom setting (Bot Shield Pro adds its protections).
		 *
		 * @param array $cards tab => cards.
		 * @param array $s     Current settings.
		 */
		return apply_filters( 'wprbs_admin_cards', $cards, $s );
	}

	/**
	 * How many of the protections are switched on, over all protection screens.
	 *
	 * @return int[] array( on, total ).
	 */
	public static function protection_counts() {
		$all = self::cards( WPRBS_Settings::all() );
		$on  = 0;
		$max = 0;
		foreach ( self::PROTECTION_TABS as $area ) {
			list( $a_on, $a_total ) = self::card_count( isset( $all[ $area ] ) ? $all[ $area ] : array() );
			$on                    += $a_on;
			$max                   += $a_total;
		}
		return array( $on, $max );
	}

	/**
	 * How many protections on a screen are switched on.
	 *
	 * @param array[] $cards Cards of one screen.
	 * @return int[] array( on, total ).
	 */
	private static function card_count( array $cards ) {
		$on    = 0;
		$total = 0;
		foreach ( $cards as $card ) {
			if ( null === $card['on'] ) {
				continue;
			}
			++$total;
			if ( $card['on'] ) {
				++$on;
			}
		}
		return array( $on, $total );
	}

	/**
	 * Setting keys a card shows.
	 *
	 * @param array $card Card.
	 * @return string[]
	 */
	private static function card_keys( array $card ) {
		$keys = $card['toggle'] ? array( $card['toggle'] ) : array();
		foreach ( $card['items'] as $item ) {
			if ( 'sentence' === $item[0] ) {
				preg_match_all( '/\{(\w+)\}/', $item[1], $m );
				$keys = array_merge( $keys, $m[1] );
			} else {
				$keys[] = $item[1];
			}
		}
		return $keys;
	}

	/**
	 * Render a settings screen.
	 *
	 * @param string $tab Tab slug.
	 */
	private static function render_settings( $tab ) {
		$tabs          = self::tabs();
		$values        = WPRBS_Settings::all();
		$fields        = WPRBS_Settings::fields();
		$all           = self::cards( $values );
		$cards         = isset( $all[ $tab ] ) ? $all[ $tab ] : array();
		$recs          = class_exists( 'WPRBS_Setup' ) ? WPRBS_Setup::changes( null, false ) : array();
		$intros        = self::intros();
		$is_protection = in_array( $tab, self::PROTECTION_TABS, true );

		$areas = array();
		foreach ( self::PROTECTION_TABS as $area ) {
			if ( ! empty( $all[ $area ] ) || $area === $tab ) {
				$areas[] = $area;
			}
		}
		$side = $is_protection && count( $areas ) > 1;

		if ( $side ) {
			echo '<div class="wbs-layout"><nav class="wbs-side" aria-label="' . esc_attr__( 'Protection areas', 'wordpromise-bot-shield' ) . '">';
			foreach ( $areas as $area ) {
				list( $on, $total ) = self::card_count( isset( $all[ $area ] ) ? $all[ $area ] : array() );
				printf(
					'<a href="%s" class="%s"%s>%s<span class="lbl">%s</span><span class="wbs-cnt%s" title="%s">%s</span></a>',
					esc_url( self::url( $area ) ),
					$area === $tab ? 'is-active' : '',
					$area === $tab ? ' aria-current="page"' : '',
					wp_kses( self::icon( self::area_icon( $area ) ), self::allowed_html() ),
					esc_html( $tabs[ $area ] ),
					$on ? ' has-on' : '',
					/* translators: 1: protections on, 2: total protections */
					esc_attr( sprintf( __( '%1$d of %2$d protections on', 'wordpromise-bot-shield' ), $on, $total ) ),
					esc_html( $on . '/' . $total )
				);
			}
			echo '</nav><div class="wbs-main">';
		} else {
			echo '<div class="wbs-main">';
		}

		echo '<div class="wbs-area-title"><h2>' . esc_html( $tabs[ $tab ] ) . '</h2>';
		if ( isset( $intros[ $tab ] ) ) {
			echo '<p>' . esc_html( $intros[ $tab ] ) . '</p>';
		}
		echo '</div>';

		/**
		 * Above a settings screen's form (Bot Shield Pro shows its licence card on Settings).
		 *
		 * @param string $tab Screen.
		 */
		do_action( 'wprbs_settings_top', $tab );
		if ( $is_protection && ! $cards ) {
			self::render_pro_promo( $tab );
		}

		echo '<form method="post" action="options.php" class="wbs-form">';
		settings_fields( WPRBS_Settings::GROUP );
		printf( '<input type="hidden" name="%s[_tab]" value="%s" />', esc_attr( WPRBS_Settings::OPTION ), esc_attr( $tab ) );
		$placed = array();
		foreach ( $cards as $card ) {
			self::render_card( $card, $fields, $values, $recs );
			$placed = array_merge( $placed, self::card_keys( $card ) );
		}
		// Every field of this screen must be in the form, or saving would reset it; show any a card missed.
		$rest = array();
		foreach ( $fields as $key => $field ) {
			if ( $field['tab'] === $tab && ! in_array( $key, $placed, true ) ) {
				$rest[] = array( 'field', $key );
			}
		}
		if ( $rest ) {
			self::render_card(
				array(
					'id'     => 'more',
					'icon'   => 'sliders',
					'title'  => __( 'More settings', 'wordpromise-bot-shield' ),
					'desc'   => '',
					'toggle' => '',
					'on'     => null,
					'tune'   => false,
					'items'  => $rest,
				),
				$fields,
				$values,
				$recs
			);
		}
		echo '<div class="wbs-savebar">';
		submit_button( __( 'Save changes', 'wordpromise-bot-shield' ), 'primary', 'submit', false );
		echo '</div></form>';
		if ( $is_protection && $cards && ! $side ) {
			// Free plugin alone: one short note about what Bot Shield Pro adds, below the sign-up protections.
			self::render_pro_promo( 'all' );
		}
		echo $side ? '</div></div>' : '</div>';
	}

	/**
	 * Render one settings card.
	 *
	 * @param array $card   Card.
	 * @param array $fields Field schema.
	 * @param array $values Current settings.
	 * @param array $recs   Setup recommendations that differ from the current settings.
	 */
	private static function render_card( array $card, array $fields, array $values, array $recs ) {
		$toggle = $card['toggle'];
		$locked = ! empty( $card['locked'] );
		$state  = null === $card['on'] ? 'is-plain' : ( $card['on'] ? 'is-on' : 'is-off' );
		echo '<section class="wbs-card ' . esc_attr( $state . ( $locked ? ' is-locked' : '' ) ) . '" id="' . esc_attr( 'wbs-card-' . $card['id'] ) . '">';
		if ( $locked ) {
			// A read-only card (set by an add-on): its notice, then "inert", which blocks changes but still submits the saved values.
			echo isset( $card['notice'] ) ? wp_kses_post( $card['notice'] ) : '';
			echo '<div inert>';
		}
		echo '<div class="wbs-card-head"><span class="wbs-card-icon">' . wp_kses( self::icon( $card['icon'] ), self::allowed_html() ) . '</span><div class="wbs-card-text"><h3>' . esc_html( $card['title'] ) . '</h3>';
		if ( ! empty( $card['desc'] ) ) {
			echo '<p>' . esc_html( $card['desc'] ) . '</p>';
		}
		$rec = $toggle && isset( $recs[ $toggle ] ) ? $recs[ $toggle ] : null;
		if ( $rec ) {
			echo '<p class="wbs-why">' . esc_html( $rec[1] ) . '</p>';
		}
		echo '</div>';
		if ( $rec ) {
			echo $rec[0] ? '<span class="wbs-pill is-rec">' . esc_html__( 'Recommended', 'wordpromise-bot-shield' ) . '</span>' : '<span class="wbs-pill is-norec">' . esc_html__( 'Not needed here', 'wordpromise-bot-shield' ) . '</span>';
		}
		if ( $toggle && isset( $fields[ $toggle ] ) ) {
			echo wp_kses( self::control( $toggle, $fields[ $toggle ], $values[ $toggle ] ), self::allowed_html() );
		}
		echo '</div>';
		if ( ! empty( $card['hint'] ) ) {
			echo '<p class="wbs-hint">' . esc_html( $card['hint'] ) . '</p>';
		}
		if ( ! empty( $card['before'] ) ) {
			$cb = is_string( $card['before'] ) && method_exists( __CLASS__, $card['before'] ) ? array( __CLASS__, $card['before'] ) : $card['before'];
			if ( is_callable( $cb ) ) {
				echo '<div class="wbs-before">';
				call_user_func( $cb );
				echo '</div>';
			}
		}
		if ( $card['items'] ) {
			if ( $card['tune'] ) {
				echo '<details class="wbs-tune"><summary>' . esc_html__( 'Fine-tune', 'wordpromise-bot-shield' ) . '</summary>';
			}
			echo '<div class="wbs-card-body">';
			foreach ( $card['items'] as $item ) {
				self::render_item( $item, $fields, $values );
			}
			echo '</div>';
			if ( $card['tune'] ) {
				echo '</details>';
			}
		}
		echo $locked ? '</div></section>' : '</section>';
	}

	/**
	 * Render one line inside a card.
	 *
	 * @param array $item   array( 'switch'|'field', key ) or array( 'sentence', text, note ).
	 * @param array $fields Field schema.
	 * @param array $values Current settings.
	 */
	private static function render_item( array $item, array $fields, array $values ) {
		if ( 'sentence' === $item[0] ) {
			echo '<div class="wbs-item wbs-sentence"><p>';
			foreach ( preg_split( '/\{(\w+)\}/', $item[1], -1, PREG_SPLIT_DELIM_CAPTURE ) as $i => $part ) {
				if ( $i % 2 ) {
					if ( isset( $fields[ $part ] ) ) {
						echo wp_kses( self::control( $part, $fields[ $part ], $values[ $part ], true ), self::allowed_html() );
					}
				} else {
					echo esc_html( $part );
				}
			}
			echo '</p>';
			if ( ! empty( $item[2] ) ) {
				echo '<p class="description">' . esc_html( $item[2] ) . '</p>';
			}
			echo '</div>';
			return;
		}
		$key = $item[1];
		if ( ! isset( $fields[ $key ] ) ) {
			return;
		}
		$field = $fields[ $key ];
		if ( 'switch' === $item[0] || 'bool' === $field['type'] ) {
			echo '<div class="wbs-item wbs-item-switch">' . wp_kses( self::control( $key, $field, $values[ $key ] ), self::allowed_html() ) . '<div><label for="' . esc_attr( 'wprbs_' . $key ) . '">' . esc_html( $field['label'] ) . '</label>';
		} else {
			echo '<div class="wbs-item wbs-item-field"><label class="wbs-item-label" for="' . esc_attr( 'wprbs_' . $key ) . '">' . esc_html( $field['label'] ) . '</label><div>' . wp_kses( self::control( $key, $field, $values[ $key ] ), self::allowed_html() );
		}
		if ( ! empty( $field['desc'] ) ) {
			echo '<p class="description">' . esc_html( $field['desc'] ) . '</p>';
		}
		echo '</div></div>';
	}

	/**
	 * Input for one setting. Returns escaped HTML.
	 *
	 * @param string $key    Setting key.
	 * @param array  $field  Field schema.
	 * @param mixed  $value  Current value.
	 * @param bool   $inline Whether the input sits inside a sentence.
	 */
	private static function control( $key, array $field, $value, $inline = false ) {
		$name  = WPRBS_Settings::OPTION . '[' . $key . ']';
		$id    = 'wprbs_' . $key;
		$label = trim( preg_replace( '/^…\s*/u', '', $field['label'] ) );
		switch ( $field['type'] ) {
			case 'bool':
				return sprintf(
					'<label class="wbs-switch"><input type="hidden" name="%1$s" value="0" /><input type="checkbox" id="%2$s" name="%1$s" value="1" %3$s /><span class="wbs-slider" aria-hidden="true"></span><span class="screen-reader-text">%4$s</span></label>',
					esc_attr( $name ),
					esc_attr( $id ),
					checked( (int) $value, 1, false ),
					esc_html( $label )
				);
			case 'int':
				return sprintf( '<input type="number" class="%s" id="%s" name="%s" value="%d" min="%d" max="%d"%s />', $inline ? 'wbs-num' : 'small-text', esc_attr( $id ), esc_attr( $name ), (int) $value, (int) $field['min'], (int) $field['max'], $inline ? ' aria-label="' . esc_attr( $label ) . '"' : '' );
			case 'decimal':
				$symbol = function_exists( 'get_woocommerce_currency_symbol' ) ? html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ) : '';
				return ( '' !== $symbol ? '<span class="wbs-cur">' . esc_html( $symbol ) . '</span>' : '' ) . sprintf( '<input type="number" class="%s" id="%s" name="%s" value="%s" min="0" step="0.01"%s />', $inline ? 'wbs-num' : 'small-text', esc_attr( $id ), esc_attr( $name ), esc_attr( (string) $value ), $inline ? ' aria-label="' . esc_attr( $label ) . '"' : '' );
			case 'textarea':
				return sprintf( '<textarea id="%s" name="%s" rows="4" cols="50" class="large-text code">%s</textarea>', esc_attr( $id ), esc_attr( $name ), esc_textarea( $value ) );
			case 'select':
				$out = sprintf( '<select id="%s" name="%s">', esc_attr( $id ), esc_attr( $name ) );
				foreach ( $field['options'] as $opt => $opt_label ) {
					$out .= sprintf( '<option value="%s" %s>%s</option>', esc_attr( $opt ), selected( $value, $opt, false ), esc_html( $opt_label ) );
				}
				return $out . '</select>';
			case 'countries':
				$all    = function_exists( 'WC' ) && WC()->countries ? WC()->countries->get_countries() : array();
				$picked = array_filter( explode( ',', strtoupper( (string) $value ) ) );
				$out    = '<div class="wbs-countries" id="' . esc_attr( $id ) . '"><input type="search" class="wbs-countries-find" placeholder="' . esc_attr__( 'Find a country', 'wordpromise-bot-shield' ) . '" aria-label="' . esc_attr__( 'Find a country', 'wordpromise-bot-shield' ) . '"><input type="hidden" name="' . esc_attr( $name ) . '[]" value=""><div class="wbs-countries-list">';
				// Chosen countries first.
				uksort(
					$all,
					function ( $a, $b ) use ( $picked, $all ) {
						$pa = in_array( $a, $picked, true );
						$pb = in_array( $b, $picked, true );
						return $pa === $pb ? strcasecmp( $all[ $a ], $all[ $b ] ) : ( $pa ? -1 : 1 );
					}
				);
				foreach ( $all as $code => $country ) {
					$out .= '<label data-name="' . esc_attr( strtolower( $country . ' ' . $code ) ) . '"><input type="checkbox" name="' . esc_attr( $name ) . '[]" value="' . esc_attr( $code ) . '"' . checked( in_array( $code, $picked, true ), true, false ) . '> ' . esc_html( html_entity_decode( $country, ENT_QUOTES, 'UTF-8' ) ) . '</label>';
				}
				/* translators: %d: number of countries */
				$out .= '</div><p class="wbs-countries-count" data-one="' . esc_attr__( '1 country chosen', 'wordpromise-bot-shield' ) . '" data-many="' . esc_attr__( '%d countries chosen', 'wordpromise-bot-shield' ) . '"></p></div>';
				return $out;
			case 'email':
				return sprintf( '<input type="email" class="regular-text" id="%s" name="%s" value="%s" placeholder="%s" />', esc_attr( $id ), esc_attr( $name ), esc_attr( $value ), esc_attr( get_option( 'admin_email' ) ) );
			default:
				return sprintf( '<input type="text" class="large-text" id="%s" name="%s" value="%s" />', esc_attr( $id ), esc_attr( $name ), esc_attr( $value ) );
		}
	}

	/**
	 * Administrator accounts card: every administrator, when they last logged in, and accounts to look at.
	 */
	private static function admin_list() {
		$rows = WPRBS_Admins::overview();
		echo '<table class="wbs-mini-table"><thead><tr><th>' . esc_html__( 'Administrator', 'wordpromise-bot-shield' ) . '</th><th>' . esc_html__( 'Created', 'wordpromise-bot-shield' ) . '</th><th>' . esc_html__( 'Last login', 'wordpromise-bot-shield' ) . '</th><th></th></tr></thead><tbody>';
		foreach ( $rows as $r ) {
			echo '<tr><td><a href="' . esc_url( get_edit_user_link( $r['id'] ) ) . '">' . esc_html( $r['login'] ) . '</a> <span class="description">' . esc_html( $r['email'] ) . '</span></td><td>' . esc_html( $r['created'] ) . '</td><td>' . esc_html( $r['last_login'] ) . '</td><td>' . ( $r['warn'] ? '<span class="wbs-pill-warn">' . esc_html( $r['warn'] ) . '</span>' : '' ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * Database clean-up card: current sizes and the "Clean up now" button.
	 */
	private static function cleanup_tools() {
		$st  = WPRBS_Cleanup::stats();
		$url = wp_nonce_url( admin_url( 'admin-post.php?action=wprbs_cleanup' ), 'wprbs_cleanup' );
		echo '<ul class="wbs-cleanup">';
		/* translators: 1: number of sessions, 2: number of expired sessions */
		echo '<li>' . esc_html( sprintf( __( 'Cart sessions: %1$s, of which %2$s expired', 'wordpromise-bot-shield' ), number_format_i18n( $st['sessions'] ), number_format_i18n( $st['sessions_expired'] ) ) ) . '</li>';
		/* translators: %s: number */
		echo '<li>' . esc_html( sprintf( __( 'Expired temporary data (transients): %s', 'wordpromise-bot-shield' ), number_format_i18n( $st['transients'] ) ) ) . '</li>';
		/* translators: %s: number */
		echo '<li>' . esc_html( sprintf( __( 'Finished background tasks older than 30 days: %s', 'wordpromise-bot-shield' ), number_format_i18n( $st['actions'] ) ) ) . '</li>';
		echo '</ul><p><a class="button" href="' . esc_url( $url ) . '">' . esc_html__( 'Clean up now', 'wordpromise-bot-shield' ) . '</a> <span class="description">' . esc_html__( 'Safe to run any time. Active carts, customers, orders and products are never touched.', 'wordpromise-bot-shield' ) . '</span></p>';
	}

	/**
	 * Next report date and the "Send a test report now" button, on the Weekly report card.
	 */
	private static function report_tools() {
		$url = wp_nonce_url( admin_url( 'admin-post.php?action=wprbs_report_test' ), 'wprbs_report_test' );
		echo '<p class="wbs-report-tools">';
		if ( WPRBS_Settings::get( 'report_enabled' ) ) {
			$next = strtotime( 'next monday', (int) current_time( 'timestamp' ) ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested
			/* translators: 1: date, 2: email address */
			echo esc_html( sprintf( __( 'Next report: %1$s, to %2$s.', 'wordpromise-bot-shield' ), date_i18n( get_option( 'date_format' ), $next ), WPRBS_Report::recipient() ) ) . ' ';
		}
		echo '<a class="button" href="' . esc_url( $url ) . '">' . esc_html__( 'Send a test report now', 'wordpromise-bot-shield' ) . '</a></p>';
	}

	/**
	 * What the server sees as the visitor's IP, and whether the chosen source can be trusted.
	 */
	private static function ip_diagnostics() {
		$remote = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '–';
		$cf     = isset( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) : '–';
		$xff    = isset( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) : '–';
		echo '<div class="notice notice-info inline wbs-ipinfo"><p>' . esc_html__( 'What the server sees for you right now:', 'wordpromise-bot-shield' ) . '<br>';
		printf( 'REMOTE_ADDR <code>%s</code> CF-Connecting-IP <code>%s</code> X-Forwarded-For <code>%s</code><br>', esc_html( $remote ), esc_html( $cf ), esc_html( $xff ) );
		printf( '%s <code>%s</code></p>', esc_html__( 'Bot Shield is using:', 'wordpromise-bot-shield' ), esc_html( WPRBS_Protection::ip() ) );
		echo '</div>';

		$diag  = WPRBS_Protection::resolve_ip( WPRBS_Protection::server_vars(), (string) WPRBS_Settings::get( 'ip_source' ), WPRBS_Settings::lines( 'trusted_proxies' ) );
		$notes = array(
			'cf_ok'         => array( 'success', __( 'The Cloudflare header is trusted: this request came from a Cloudflare address.', 'wordpromise-bot-shield' ) ),
			'cf_missing'    => array( 'warning', __( 'No Cloudflare header on this request, so the connecting address is used. If the site is behind Cloudflare, check that the domain is proxied (orange cloud).', 'wordpromise-bot-shield' ) ),
			/* translators: %s: IP address */
			'cf_untrusted'  => array( 'warning', sprintf( __( 'The Cloudflare header was ignored because the request came from %s, which is not a Cloudflare address. If that is your host\'s own proxy or load balancer, add it under Trusted proxies. Otherwise someone is reaching the server without going through Cloudflare.', 'wordpromise-bot-shield' ), $diag['peer'] ) ),
			'xff_ok'        => array( 'success', __( 'X-Forwarded-For is trusted: the request came through a trusted proxy.', 'wordpromise-bot-shield' ) ),
			/* translators: %s: IP address */
			'xff_untrusted' => array( 'warning', sprintf( __( 'X-Forwarded-For was ignored because REMOTE_ADDR (%s) is not a trusted proxy. Add your proxy\'s address under Trusted proxies if you need this option.', 'wordpromise-bot-shield' ), $diag['remote'] ) ),
		);
		if ( 'remote_addr' === WPRBS_Settings::get( 'ip_source' ) && '–' !== $cf ) {
			$cf_diag = WPRBS_Protection::resolve_ip( WPRBS_Protection::server_vars(), 'cloudflare', WPRBS_Settings::lines( 'trusted_proxies' ) );
			if ( 'cf_ok' === $cf_diag['note'] ) {
				$diag['note']    = 'use_cf';
				$notes['use_cf'] = array( 'warning', __( 'This site is behind Cloudflare, so REMOTE_ADDR is a Cloudflare server, not the visitor. Choose "Cloudflare header" below, otherwise all visitors share a few IPs and limits would hit real customers.', 'wordpromise-bot-shield' ) );
			}
		}
		if ( isset( $notes[ $diag['note'] ] ) ) {
			printf( '<div class="notice notice-%s inline"><p>%s</p></div>', esc_attr( $notes[ $diag['note'] ][0] ), esc_html( $notes[ $diag['note'] ][1] ) );
		}
	}

	/* ------------------------------------------------------------------ Suspicious accounts. */

	/* ------------------------------------------------------------------ Activity log. */

	/**
	 * Render the Activity log tab.
	 */
	private static function render_log() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$event = isset( $_GET['event'] ) ? sanitize_key( $_GET['event'] ) : '';
		$ip    = isset( $_GET['ip'] ) ? sanitize_text_field( wp_unslash( $_GET['ip'] ) ) : '';
		$paged = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		// phpcs:enable
		$ip = filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';

		echo '<form method="get" style="margin:12px 0"><input type="hidden" name="page" value="' . esc_attr( self::SLUG ) . '" /><input type="hidden" name="tab" value="log" />';
		echo '<select name="event"><option value="">' . esc_html__( 'All events', 'wordpromise-bot-shield' ) . '</option>';
		foreach ( WPRBS_Log::labels() as $key => $label ) {
			printf( '<option value="%s" %s>%s</option>', esc_attr( $key ), selected( $event, $key, false ), esc_html( $label ) );
		}
		echo '</select> <input type="text" name="ip" value="' . esc_attr( $ip ) . '" placeholder="IP" /> ';
		submit_button( __( 'Filter', 'wordpromise-bot-shield' ), 'secondary', '', false );
		echo '</form>';

		list( $rows, $total ) = WPRBS_Log::query(
			array(
				'event'    => $event,
				'ip'       => $ip,
				'paged'    => $paged,
				'per_page' => 50,
			)
		);
		self::log_table( $rows );
		self::pagination(
			$total,
			50,
			$paged,
			'log',
			array_filter(
				array(
					'event' => $event,
					'ip'    => $ip,
				)
			)
		);
		echo '<p class="description">' . esc_html(
			sprintf(
				/* translators: %d: days */
				__( 'Entries older than %d days are removed automatically. Only this log is purged, never store data.', 'wordpromise-bot-shield' ),
				(int) WPRBS_Settings::get( 'log_days' )
			)
		) . '</p>';
	}

	/**
	 * Render rows of the activity log.
	 *
	 * @param array $rows Rows to render.
	 */
	private static function log_table( array $rows ) {
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Time (UTC)', 'wordpromise-bot-shield' ) . '</th><th>' . esc_html__( 'Event', 'wordpromise-bot-shield' ) . '</th><th>IP</th><th>' . esc_html__( 'Details', 'wordpromise-bot-shield' ) . '</th></tr></thead><tbody>';
		if ( ! $rows ) {
			echo '<tr><td colspan="4">' . esc_html__( 'Nothing recorded yet.', 'wordpromise-bot-shield' ) . '</td></tr>';
		}
		foreach ( $rows as $row ) {
			$info = in_array( $row->event, WPRBS_Log::INFO_EVENTS, true );
			printf(
				'<tr><td>%s</td><td>%s%s</td><td><a href="%s"><code>%s</code></a></td><td>%s</td></tr>',
				esc_html( $row->created ),
				wp_kses( $info ? '<span class="wbs-cat" style="background:#c3c4c7"></span>' : '<span class="wbs-cat" style="background:' . esc_attr( self::categories()[ WPRBS_Log::category( $row->event ) ][1] ) . '"></span><span class="wbs-warn">' . esc_html__( 'Blocked', 'wordpromise-bot-shield' ) . '</span> ', self::allowed_html() ),
				esc_html( WPRBS_Log::label( $row->event ) ),
				esc_url( self::url( 'log', array( 'ip' => $row->ip ) ) ),
				esc_html( $row->ip ),
				esc_html( $row->detail )
			);
		}
		echo '</tbody></table>';
	}

	/**
	 * Render pagination links.
	 *
	 * @param int    $total Total number of rows.
	 * @param int    $per   Rows per page.
	 * @param int    $paged Page number.
	 * @param string $tab   Tab slug.
	 * @param array  $args  Arguments.
	 */
	public static function pagination( $total, $per, $paged, $tab, $args = array() ) {
		$pages = (int) ceil( $total / $per );
		if ( $pages < 2 ) {
			return;
		}
		echo '<div class="tablenav"><div class="tablenav-pages">';
		echo wp_kses_post(
			paginate_links(
				array(
					'base'    => add_query_arg( 'paged', '%#%', self::url( $tab, $args ) ),
					'format'  => '',
					'current' => $paged,
					'total'   => $pages,
				)
			)
		);
		echo '</div></div>';
	}

	/* ------------------------------------------------------------------ Actions. */

	/**
	 * Handle the Unblock form.
	 */
	public static function handle_unblock() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'wordpromise-bot-shield' ), 403 );
		}
		check_admin_referer( 'wprbs_unblock' );
		$ip   = isset( $_POST['ip'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['ip'] ) ) ) : '';
		$hash = isset( $_POST['email_hash'] ) ? sanitize_key( wp_unslash( $_POST['email_hash'] ) ) : '';
		if ( '' !== $hash ) {
			$known = WPRBS_Protection::locked_emails();
			WPRBS_Protection::unblock_email_hash( $hash );
			WPRBS_Log::add( 'email_unblocked', wp_get_current_user()->user_login . ( isset( $known[ $hash ] ) ? ', ' . $known[ $hash ] : '' ) );
			self::redirect_with_notice( self::url( 'dashboard' ), 'unblocked_email' );
			exit;
		}
		if ( false !== strpos( $ip, '@' ) && is_email( $ip ) ) {
			WPRBS_Protection::unblock_email( $ip );
			WPRBS_Log::add( 'email_unblocked', wp_get_current_user()->user_login . ', ' . WPRBS_Protection::mask_email( $ip ) );
			self::redirect_with_notice( self::url( 'dashboard' ), 'unblocked_email' );
			exit;
		}
		if ( ! filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			self::redirect_with_notice( self::url( 'dashboard' ), 'badip' );
			exit;
		}
		WPRBS_Protection::unblock( $ip );
		WPRBS_Log::add( 'ip_unblocked', wp_get_current_user()->user_login, $ip );
		self::redirect_with_notice( self::url( 'dashboard' ), 'unblocked' );
		exit;
	}
}
