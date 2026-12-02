<?php
/**
 * Store health checks for the store checklist: settings loaded on every page, scheduled tasks, PHP version,
 * object cache, WooCommerce order storage, administrator usernames and database leftovers. Read-only.
 *
 * @package BotShieldForWooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Speed and reliability checks.
 */
final class WPRBS_Health {

	/**
	 * Size in bytes of the settings WordPress loads on every page, and the three biggest.
	 *
	 * @return array{0:int,1:array<string,int>}
	 */
	public static function autoload() {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT SUM(LENGTH(option_value)) FROM %i WHERE autoload IN ('yes','on','auto-on','auto')", $wpdb->options ) );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT option_name, LENGTH(option_value) AS n FROM %i WHERE autoload IN ('yes','on','auto-on','auto') ORDER BY n DESC LIMIT 3", $wpdb->options ) );
		// phpcs:enable
		$top = array();
		foreach ( (array) $rows as $r ) {
			$top[ $r->option_name ] = (int) $r->n;
		}
		return array( $total, $top );
	}

	/**
	 * How late the most overdue scheduled task is, in seconds (0 when on time).
	 */
	public static function cron_delay() {
		$crons = function_exists( '_get_cron_array' ) ? _get_cron_array() : array();
		if ( ! is_array( $crons ) || ! $crons ) {
			return 0;
		}
		// The oldest time that still has a task filed under it. Old sites can keep empty time slots
		// (no tasks) for years; those are not late tasks.
		$first = 0;
		foreach ( $crons as $timestamp => $hooks ) {
			if ( ! is_numeric( $timestamp ) || ! is_array( $hooks ) ) {
				continue;
			}
			$has_task = false;
			foreach ( $hooks as $events ) {
				if ( is_array( $events ) && $events ) {
					$has_task = true;
					break;
				}
			}
			if ( $has_task && ( ! $first || (int) $timestamp < $first ) ) {
				$first = (int) $timestamp;
			}
		}
		return $first ? max( 0, time() - $first ) : 0;
	}

	/**
	 * Orders in the last 30 days (to judge whether a store is busy).
	 */
	private static function recent_orders() {
		$cached = get_transient( 'wprbs_recent_orders' );
		if ( false !== $cached ) {
			return (int) $cached;
		}
		$ids = wc_get_orders(
			array(
				'limit'        => 301,
				'return'       => 'ids',
				'date_created' => '>' . ( time() - 30 * DAY_IN_SECONDS ),
			)
		);
		set_transient( 'wprbs_recent_orders', count( $ids ), 12 * HOUR_IN_SECONDS );
		return count( $ids );
	}

	/**
	 * Checklist rows: title, state (ok|warn|neutral), detail.
	 *
	 * @return array[]
	 */
	public static function items() {
		$items = array();

		list( $bytes, $top ) = self::autoload();
		$names               = array();
		foreach ( $top as $name => $n ) {
			$names[] = $name . ' (' . size_format( $n ) . ')';
		}
		$items[] = array(
			__( 'Settings loaded on every page', 'wordpromise-bot-shield' ),
			$bytes > 1024 * 1024 ? 'warn' : 'ok',
			$bytes > 1024 * 1024
				/* translators: 1: size, 2: option names */
				? sprintf( __( '%1$s is loaded on every page view, which slows the whole store. Biggest: %2$s. Ask your developer to stop these from loading on every page or to remove leftovers of deleted plugins.', 'wordpromise-bot-shield' ), size_format( $bytes ), implode( ', ', $names ) )
				/* translators: %s: size */
				: sprintf( __( '%s, a healthy size.', 'wordpromise-bot-shield' ), size_format( $bytes ) ),
		);

		$late    = self::cron_delay();
		$items[] = array(
			__( 'Scheduled tasks', 'wordpromise-bot-shield' ),
			$late > 3 * HOUR_IN_SECONDS ? 'warn' : 'ok',
			$late > 3 * HOUR_IN_SECONDS
				/* translators: %s: time */
				? sprintf( __( 'Running late: the oldest task is %s overdue. Order emails, stock updates and clean-ups wait for these. If WP-Cron is switched off, ask your host to set up a real cron job.', 'wordpromise-bot-shield' ), human_time_diff( time() - $late ) )
				: __( 'Running on time.', 'wordpromise-bot-shield' ),
		);

		$php     = PHP_VERSION;
		$old     = version_compare( $php, '8.1', '<' );
		$items[] = array(
			__( 'PHP version', 'wordpromise-bot-shield' ),
			$old ? 'warn' : 'ok',
			$old
				/* translators: %s: PHP version */
				? sprintf( __( 'PHP %s no longer gets security fixes. Ask your host to move the site to PHP 8.2 or newer (test on staging first).', 'wordpromise-bot-shield' ), $php )
				/* translators: %s: PHP version */
				: sprintf( __( 'PHP %s is supported.', 'wordpromise-bot-shield' ), $php ),
		);

		$cache   = wp_using_ext_object_cache();
		$busy    = ! $cache && self::recent_orders() > 300;
		$items[] = array(
			__( 'Object cache', 'wordpromise-bot-shield' ),
			$cache ? 'ok' : ( $busy ? 'warn' : 'neutral' ),
			$cache ? __( 'On (Redis, Memcached or similar).', 'wordpromise-bot-shield' ) : ( $busy ? __( 'Off. With more than 300 orders a month, a persistent object cache (Redis or Memcached, offered by most hosts) makes the admin and checkout noticeably faster.', 'wordpromise-bot-shield' ) : __( 'Off. Fine for a smaller store; worth asking your host about when the store gets busier.', 'wordpromise-bot-shield' ) ),
		);

		if ( class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' ) ) {
			$hpos    = \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
			$items[] = array(
				__( 'WooCommerce order storage', 'wordpromise-bot-shield' ),
				$hpos ? 'ok' : 'neutral',
				$hpos ? __( 'Using the faster order tables (HPOS).', 'wordpromise-bot-shield' ) : __( 'Using the older posts table. The faster order tables (WooCommerce → Settings → Advanced → Features) speed up the orders screen and checkout; switch on staging first, after a backup.', 'wordpromise-bot-shield' ),
			);
		}

		$weak    = WPRBS_Admins::weak_names();
		$items[] = array(
			__( 'Administrator usernames', 'wordpromise-bot-shield' ),
			$weak ? 'warn' : 'ok',
			$weak
				/* translators: %s: user names */
				? sprintf( __( 'Easy to guess: %s. Bots try these first. Create a new administrator with a less obvious name, then delete this one (WordPress lets you pass its content to the new account).', 'wordpromise-bot-shield' ), implode( ', ', $weak ) )
				: __( 'No easy-to-guess administrator usernames.', 'wordpromise-bot-shield' ),
		);

		if ( WPRBS_Cleanup::needs_attention() ) {
			$items[] = array( __( 'Database leftovers from bot traffic', 'wordpromise-bot-shield' ), 'warn', __( 'Lots of expired cart sessions, temporary data or old background tasks. They slow down checkout and the admin area. Use "Clean up now" under Settings → Database clean-up.', 'wordpromise-bot-shield' ) );
		}
		return $items;
	}
}
