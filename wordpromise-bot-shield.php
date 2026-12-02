<?php
/**
 * Plugin Name:          WordPromise Bot Shield for WooCommerce
 * Plugin URI:           https://www.wordpromise.com/bot-shield/
 * Description:          Stops bots creating fake customer accounts on WooCommerce stores, with a dashboard, activity log, weekly report, new-administrator alerts and store health checks. Never deletes customers or orders.
 * Version:              3.0.0
 * Author:               WordPromise
 * Author URI:           https://wordpromise.com/
 * Requires at least:    6.5
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce
 * WC requires at least: 8.0
 * WC tested up to:      11.3
 * License:              GPLv2 or later
 * Text Domain:          wordpromise-bot-shield
 * Domain Path:          /languages
 *
 * Safe defaults: sign-up protection is on. Deactivating the plugin restores stock behaviour immediately.
 * Bot Shield Pro (wordpromise.com) adds checkout, coupon, login, review, fraud and hardening protections.
 *
 * @package BotShield
 */

defined( 'ABSPATH' ) || exit;

define( 'WPRBS_VERSION', '3.0.0' );
define( 'WPRBS_DB_VERSION', '2' );
define( 'WPRBS_FILE', __FILE__ );
define( 'WPRBS_DIR', plugin_dir_path( __FILE__ ) );

// Too-old PHP: load nothing (the code would not run) and say so on every admin screen.
if ( version_compare( PHP_VERSION, '7.4', '<' ) ) {
	add_action(
		'admin_notices',
		function () {
			if ( current_user_can( 'activate_plugins' ) ) {
				echo '<div class="notice notice-error"><p><strong>WordPromise Bot Shield</strong>: ' . esc_html( sprintf( 'this site runs PHP %s, but Bot Shield needs PHP 7.4 or later. No protection is running. Ask your host to upgrade PHP.', PHP_VERSION ) ) . '</p></div>';
			}
		}
	);
	return;
}

require_once WPRBS_DIR . 'includes/disposable-domains.php';
require_once WPRBS_DIR . 'includes/class-wprbs-settings.php';
require_once WPRBS_DIR . 'includes/class-wprbs-report.php';
require_once WPRBS_DIR . 'includes/class-wprbs-admins.php';
require_once WPRBS_DIR . 'includes/class-wprbs-cleanup.php';
require_once WPRBS_DIR . 'includes/class-wprbs-health.php';
require_once WPRBS_DIR . 'includes/class-wprbs-log.php';
require_once WPRBS_DIR . 'includes/class-wprbs-protection.php';
require_once WPRBS_DIR . 'includes/class-wprbs-admin.php';
require_once WPRBS_DIR . 'includes/class-wprbs-compat.php';
require_once WPRBS_DIR . 'includes/class-wprbs-setup.php';

register_activation_hook( __FILE__, array( 'WPRBS_Log', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'WPRBS_Log', 'deactivate' ) );

// Multisite: set up new sites when Bot Shield is network-active, and drop a deleted site's tables.
add_action( 'wp_initialize_site', array( 'WPRBS_Log', 'new_site' ), 20 );
add_filter( 'wpmu_drop_tables', array( 'WPRBS_Log', 'drop_tables' ), 10, 2 );

// Uses only order getters, so it is compatible with HPOS and with the block (Store API) checkout.
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', WPRBS_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', WPRBS_FILE, true );
		}
	}
);

add_action( 'wprbs_daily_purge', array( 'WPRBS_Log', 'purge' ) );

add_action(
	'plugins_loaded',
	function () {
		if ( is_admin() || wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			WPRBS_Compat::init(); // Runs even when WooCommerce is too old or missing, so the owner is told.
		}
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action(
				'admin_notices',
				function () {
					if ( current_user_can( 'activate_plugins' ) ) {
						echo '<div class="notice notice-warning"><p>' . esc_html__( 'WordPromise Bot Shield needs WooCommerce to be active. No protection is running.', 'wordpromise-bot-shield' ) . '</p></div>';
					}
				}
			);
			return;
		}
		WPRBS_Log::maybe_upgrade();
		WPRBS_Protection::init();
		WPRBS_Report::init();
		WPRBS_Admins::init();
		WPRBS_Cleanup::init();
		if ( is_admin() ) {
			WPRBS_Admin::init();
			WPRBS_Setup::init();
		}
		/**
		 * Bot Shield is loaded (add-ons such as Bot Shield Pro start here).
		 */
		do_action( 'wprbs_loaded' );
	},
	20
);
