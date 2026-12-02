<?php
/**
 * Runs only when the plugin is deleted from the Plugins screen. Removes this plugin's own data on every site:
 * its log and counter tables, its settings and its temporary counters. Customers, orders and products are not touched.
 *
 * @package BotShield
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Remove Bot Shield's data from the current site.
 */
function wprbs_uninstall_site() {
	global $wpdb;
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}wprbs_log" ); // phpcs:ignore WordPress.DB
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}wprbs_counters" ); // phpcs:ignore WordPress.DB
	foreach ( array( 'wprbs_settings', 'wprbs_db_version', 'wprbs_compat_state', 'wprbs_compat_verified', 'wprbs_setup_state', 'wprbs_report_last', 'wprbs_cleanup_last', 'wprbs_email_locks' ) as $option ) {
		delete_option( $option );
	}
	wp_clear_scheduled_hook( 'wprbs_daily_purge' );
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_wbs\\_%' OR option_name LIKE '\\_transient\\_timeout\\_wbs\\_%'" ); // phpcs:ignore WordPress.DB
}

if ( is_multisite() ) {
	$wprbs_offset = 0;
	do {
		$wprbs_sites = get_sites(
			array(
				'fields' => 'ids',
				'number' => 100,
				'offset' => $wprbs_offset,
			)
		);
		foreach ( $wprbs_sites as $wprbs_site_id ) {
			switch_to_blog( (int) $wprbs_site_id );
			wprbs_uninstall_site();
			restore_current_blog();
		}
		$wprbs_offset += 100;
		$wprbs_more    = 100 === count( $wprbs_sites );
	} while ( $wprbs_more );
} else {
	wprbs_uninstall_site();
}

// User meta is shared across the network.
delete_metadata( 'user', 0, 'wprbs_compat_dismissed', '', true );
delete_metadata( 'user', 0, 'wprbs_last_login', '', true );
delete_metadata( 'user', 0, '_wprbs_admin_alerted', '', true );
