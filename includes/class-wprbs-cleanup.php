<?php
/**
 * Database clean-up of bot leftovers: expired cart sessions, expired transients and old finished background
 * tasks (Action Scheduler). Never touches customers, orders, products or active carts. Free on every plan.
 *
 * @package BotShieldForWooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Sizes and the clean-up.
 */
final class WPRBS_Cleanup {

	/** Finished background tasks older than this many days are removed. */
	const ACTION_DAYS = 30;

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'admin_post_wprbs_cleanup', array( __CLASS__, 'handle' ) );
	}

	/**
	 * Whether a table exists.
	 *
	 * @param string $table Table name.
	 */
	private static function has( $table ) {
		global $wpdb;
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Current amounts.
	 *
	 * @return array sessions, sessions_expired, transients, actions.
	 */
	public static function stats() {
		global $wpdb;
		$now      = time();
		$sessions = $wpdb->prefix . 'woocommerce_sessions';
		$actions  = $wpdb->prefix . 'actionscheduler_actions';
		$out      = array(
			'sessions'         => 0,
			'sessions_expired' => 0,
			'transients'       => 0,
			'actions'          => 0,
		);
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( self::has( $sessions ) ) {
			$out['sessions']         = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $sessions ) );
			$out['sessions_expired'] = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE session_expiry < %d', $sessions, $now ) );
		}
		$out['transients'] = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE option_name LIKE %s AND option_value < %d', $wpdb->options, $wpdb->esc_like( '_transient_timeout_' ) . '%', $now ) );
		if ( self::has( $actions ) ) {
			$out['actions'] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE status IN ('complete','canceled') AND last_attempt_gmt < %s", $actions, gmdate( 'Y-m-d H:i:s', $now - self::ACTION_DAYS * DAY_IN_SECONDS ) ) );
		}
		// phpcs:enable
		return $out;
	}

	/**
	 * Remove the leftovers. Returns how many of each were removed.
	 *
	 * @return array sessions, transients, actions.
	 */
	public static function run() {
		global $wpdb;
		$before   = self::stats();
		$sessions = $wpdb->prefix . 'woocommerce_sessions';
		$actions  = $wpdb->prefix . 'actionscheduler_actions';
		$logs     = $wpdb->prefix . 'actionscheduler_logs';
		$done     = array(
			'sessions'   => 0,
			'transients' => 0,
			'actions'    => 0,
		);
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( self::has( $sessions ) ) {
			$done['sessions'] = (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE session_expiry < %d', $sessions, time() ) );
		}
		delete_expired_transients( true );
		$done['transients'] = max( 0, $before['transients'] - self::stats()['transients'] );
		if ( self::has( $actions ) ) {
			$cutoff = gmdate( 'Y-m-d H:i:s', time() - self::ACTION_DAYS * DAY_IN_SECONDS );
			$has_logs = self::has( $logs );
			for ( $round = 0; $round < 50; $round++ ) { // At most 50,000 per click, in batches.
				$ids = $wpdb->get_col( $wpdb->prepare( "SELECT action_id FROM %i WHERE status IN ('complete','canceled') AND last_attempt_gmt < %s LIMIT 1000", $actions, $cutoff ) );
				if ( ! $ids ) {
					break;
				}
				$ids = array_map( 'intval', $ids );
				$in  = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
				// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- One %d per id, built above.
				if ( $has_logs ) {
					$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE action_id IN ({$in})", array_merge( array( $logs ), $ids ) ) );
				}
				$done['actions'] += (int) $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE action_id IN ({$in})", array_merge( array( $actions ), $ids ) ) );
				// phpcs:enable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
			}
		}
		// phpcs:enable
		update_option( 'wprbs_cleanup_last', array( 'time' => time() ) + $done, false );
		return $done;
	}

	/**
	 * "Clean up now" on the Settings screen.
	 */
	public static function handle() {
		if ( ! current_user_can( WPRBS_Admin::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'wordpromise-bot-shield' ), 403 );
		}
		check_admin_referer( 'wprbs_cleanup' );
		$done = self::run();
		WPRBS_Admin::redirect_with_notice(
			admin_url( 'admin.php?page=' . WPRBS_Admin::SLUG . '&tab=general' ) . '#wbs-card-cleanup',
			'cleanup_done',
			array(
				'sessions'   => $done['sessions'],
				'transients' => $done['transients'],
				'actions'    => $done['actions'],
			)
		);
		exit;
	}

	/**
	 * Whether the leftovers are big enough to mention on the store checklist.
	 */
	public static function needs_attention() {
		$s = self::stats();
		return $s['sessions_expired'] > 5000 || $s['transients'] > 5000 || $s['actions'] > 50000;
	}
}
