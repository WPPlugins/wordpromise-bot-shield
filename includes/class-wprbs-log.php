<?php
/**
 * Activity log (own table), reporting queries, auto-purge and email alerts.
 *
 * @package BotShield
 */

defined( 'ABSPATH' ) || exit;

/**
 * Activity log, counters, reporting queries and alerts.
 */
final class WPRBS_Log {

	/** Events that are not "blocks" (shown in the log but not counted as blocked attempts). */
	const INFO_EVENTS = array( 'account_created', 'payment_failed', 'coupon_failed', 'ip_unblocked', 'email_unblocked', 'order_flagged', 'admin_created' );

	/**
	 * Activity log table name.
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'wprbs_log';
	}

	/**
	 * Rate-limit counters (own table so increments are atomic and survive object-cache eviction).
	 */
	public static function counters_table() {
		global $wpdb;
		return $wpdb->prefix . 'wprbs_counters';
	}

	/**
	 * Human-readable event labels.
	 */
	public static function labels() {
		return array(
			'reg_closed'                 => __( 'Registration attempt while registration is off', 'wordpromise-bot-shield' ),
			'reg_rate_limited'           => __( 'Registration rate limit reached', 'wordpromise-bot-shield' ),
			'reg_honeypot'               => __( 'Registration honeypot filled in', 'wordpromise-bot-shield' ),
			'reg_no_token'               => __( 'Registration without a valid form token', 'wordpromise-bot-shield' ),
			'reg_token_expired'          => __( 'Registration with an expired form token', 'wordpromise-bot-shield' ),
			'reg_too_fast'               => __( 'Registration form submitted too fast', 'wordpromise-bot-shield' ),
			'reg_bad_email'              => __( 'Blocked email domain', 'wordpromise-bot-shield' ),
			'ip_blocklisted'             => __( 'Blocklisted IP', 'wordpromise-bot-shield' ),
			'checkout_rate_limited'      => __( 'Checkout rate limit reached', 'wordpromise-bot-shield' ),
			'checkout_honeypot'          => __( 'Checkout honeypot filled in', 'wordpromise-bot-shield' ),
			'checkout_card_block'        => __( 'Checkout blocked (card-testing lockout)', 'wordpromise-bot-shield' ),
			'card_testing_lockout'       => __( 'Card-testing lockout started', 'wordpromise-bot-shield' ),
			'coupon_lockout'             => __( 'Coupon lockout started', 'wordpromise-bot-shield' ),
			'coupon_blocked'             => __( 'Coupon refused during lockout', 'wordpromise-bot-shield' ),
			'coupon_failed'              => __( 'Invalid coupon code tried', 'wordpromise-bot-shield' ),
			'login_lockout'              => __( 'Login lockout started', 'wordpromise-bot-shield' ),
			'login_blocked'              => __( 'Login refused during lockout', 'wordpromise-bot-shield' ),
			'payment_failed'             => __( 'Failed payment attempt', 'wordpromise-bot-shield' ),
			'account_created'            => __( 'Customer account created', 'wordpromise-bot-shield' ),
			'ip_unblocked'               => __( 'IP unblocked by an admin', 'wordpromise-bot-shield' ),
			'email_unblocked'            => __( 'Billing email unblocked by an admin', 'wordpromise-bot-shield' ),
			'checkout_card_block_email'  => __( 'Checkout blocked (card-testing lockout on this email)', 'wordpromise-bot-shield' ),
			'checkout_card_block_order'  => __( 'Checkout blocked (card-testing lockout on this order)', 'wordpromise-bot-shield' ),
			'card_testing_lockout_email' => __( 'Card-testing lockout started for a billing email', 'wordpromise-bot-shield' ),
			'card_testing_lockout_order' => __( 'Card-testing lockout started for an order', 'wordpromise-bot-shield' ),
			'checkout_min_total'         => __( 'Card payment under the minimum order total', 'wordpromise-bot-shield' ),
			'pwreset_ip_limited'         => __( 'Password reset limit reached (IP)', 'wordpromise-bot-shield' ),
			'pwreset_account_limited'    => __( 'Password reset limit reached (account)', 'wordpromise-bot-shield' ),
			'email_capped'               => __( 'Account email held back (hourly cap reached)', 'wordpromise-bot-shield' ),
			'review_honeypot'            => __( 'Review honeypot filled in', 'wordpromise-bot-shield' ),
			'review_no_token'            => __( 'Review without a valid form token', 'wordpromise-bot-shield' ),
			'review_too_fast'            => __( 'Review submitted too fast', 'wordpromise-bot-shield' ),
			'review_rate_limited'        => __( 'Review rate limit reached', 'wordpromise-bot-shield' ),
			'review_blocklisted'         => __( 'Review from a blocklisted IP', 'wordpromise-bot-shield' ),
			'checkout_country'           => __( 'Checkout from a blocked country', 'wordpromise-bot-shield' ),
			'reg_country'                => __( 'Sign-up from a blocked country', 'wordpromise-bot-shield' ),
			'traffic_cart'               => __( 'Add-to-cart flood slowed down', 'wordpromise-bot-shield' ),
			'traffic_search'             => __( 'Search flood slowed down', 'wordpromise-bot-shield' ),
			'traffic_ajax'               => __( 'Cart refresh flood slowed down', 'wordpromise-bot-shield' ),
			'login_xmlrpc'               => __( 'XML-RPC request refused', 'wordpromise-bot-shield' ),
			'login_2fa_failed'           => __( 'Wrong two-step login code', 'wordpromise-bot-shield' ),
			'order_flagged'              => __( 'Order flagged for review', 'wordpromise-bot-shield' ),
			'admin_created'              => __( 'New administrator account', 'wordpromise-bot-shield' ),
		);
	}

	/**
	 * Label of one event.
	 *
	 * @param string $event Event key.
	 */
	public static function label( $event ) {
		$labels = self::labels();
		return isset( $labels[ $event ] ) ? $labels[ $event ] : $event;
	}

	/**
	 * Create or upgrade the plugin's tables and schedule the daily clean-up.
	 */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table   = self::table();
		$collate = $wpdb->get_charset_collate();
		dbDelta(
			"CREATE TABLE {$table} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  created datetime NOT NULL,
  event varchar(40) NOT NULL,
  ip varchar(45) NOT NULL default '',
  detail varchar(255) NOT NULL default '',
  PRIMARY KEY  (id),
  KEY created (created),
  KEY event (event),
  KEY ip (ip)
) {$collate};"
		);
		$counters = self::counters_table();
		dbDelta(
			"CREATE TABLE {$counters} (
  ckey varchar(80) NOT NULL,
  n int(10) unsigned NOT NULL default 0,
  expires int(10) unsigned NOT NULL default 0,
  PRIMARY KEY  (ckey),
  KEY expires (expires)
) {$collate};"
		);
		update_option( 'wprbs_db_version', WPRBS_DB_VERSION, false );
		self::schedule();
	}

	/**
	 * Run install() when the table version changed; otherwise make sure the daily event is scheduled.
	 */
	public static function maybe_upgrade() {
		if ( WPRBS_DB_VERSION !== get_option( 'wprbs_db_version' ) ) {
			self::install();
		} else {
			self::schedule();
		}
		if ( ! get_option( 'wprbs_migrated' ) ) {
			self::migrate();
		}
	}

	/**
	 * One time: copy data saved by Bot Shield 2.x (prefix "wbs") to the 3.0 names (prefix "wprbs").
	 * Copies, never moves, so going back to 2.x still finds everything.
	 */
	public static function migrate() {
		global $wpdb;
		update_option( 'wprbs_migrated', time(), false );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.SlowDBQuery
		// Options (settings, licence, report state). Not the 2.x table version, not transients.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'wbs_' ) . '%' ) );
		foreach ( (array) $rows as $row ) {
			if ( 'wbs_db_version' === $row->option_name ) {
				continue;
			}
			$new = 'wprbs_' . substr( $row->option_name, 4 );
			if ( false === get_option( $new ) ) {
				add_option( $new, maybe_unserialize( $row->option_value ), '', false );
			}
		}

		// User meta (two-step login secrets, trusted devices, dismissed notices).
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT user_id, meta_key, meta_value FROM {$wpdb->usermeta} WHERE meta_key LIKE %s OR meta_key LIKE %s", $wpdb->esc_like( '_wbs_' ) . '%', $wpdb->esc_like( 'wbs_' ) . '%' ) );
		foreach ( (array) $rows as $row ) {
			$new = 0 === strpos( $row->meta_key, '_wbs_' ) ? '_wprbs_' . substr( $row->meta_key, 5 ) : 'wprbs_' . substr( $row->meta_key, 4 );
			if ( ! metadata_exists( 'user', (int) $row->user_id, $new ) ) {
				add_user_meta( (int) $row->user_id, $new, maybe_unserialize( $row->meta_value ) );
			}
		}

		// Activity log and counters (the 3.0 tables exist by now and are empty on a first run).
		$tables = array(
			$wpdb->prefix . 'wbs_log'      => self::table(),
			$wpdb->prefix . 'wbs_counters' => self::counters_table(),
		);
		foreach ( $tables as $old => $new ) {
			if ( $old !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $old ) ) ) ) {
				continue;
			}
			if ( 0 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $new ) ) ) {
				$wpdb->query( $wpdb->prepare( 'INSERT INTO %i SELECT * FROM %i', $new, $old ) );
			}
		}
		// phpcs:enable
		wp_cache_delete( 'alloptions', 'options' );
		WPRBS_Settings::flush();
	}

	/**
	 * Schedule the daily clean-up.
	 */
	public static function schedule() {
		if ( ! wp_next_scheduled( 'wprbs_daily_purge' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'wprbs_daily_purge' );
		}
	}

	/**
	 * Remove the daily clean-up.
	 */
	public static function unschedule() {
		wp_clear_scheduled_hook( 'wprbs_daily_purge' );
	}

	/**
	 * IDs of every site in the network (in batches, so large networks are fine).
	 *
	 * @return int[]
	 */
	public static function site_ids() {
		$ids    = array();
		$offset = 0;
		do {
			$batch   = get_sites(
				array(
					'fields' => 'ids',
					'number' => 100,
					'offset' => $offset,
				)
			);
			$ids     = array_merge( $ids, array_map( 'intval', $batch ) );
			$offset += 100;
			$more    = 100 === count( $batch );
		} while ( $more );
		return $ids;
	}

	/**
	 * Activation: this site, or every site when network-activated.
	 *
	 * @param bool $network_wide Whether the plugin is being network-activated.
	 */
	public static function activate( $network_wide = false ) {
		if ( is_multisite() && $network_wide ) {
			foreach ( self::site_ids() as $site_id ) {
				switch_to_blog( $site_id );
				self::install();
				restore_current_blog();
			}
			return;
		}
		self::install();
	}

	/**
	 * Deactivation: stop the daily clean-up (on every site when network-deactivated). Data is kept.
	 *
	 * @param bool $network_wide Whether the plugin is being network-deactivated.
	 */
	public static function deactivate( $network_wide = false ) {
		if ( is_multisite() && $network_wide ) {
			foreach ( self::site_ids() as $site_id ) {
				switch_to_blog( $site_id );
				self::unschedule();
				restore_current_blog();
			}
			return;
		}
		self::unschedule();
	}

	/**
	 * A new site was added to the network: set it up if Bot Shield is network-active.
	 *
	 * @param WP_Site $site New site.
	 */
	public static function new_site( $site ) {
		$network = (array) get_site_option( 'active_sitewide_plugins', array() );
		if ( ! isset( $network[ plugin_basename( WPRBS_FILE ) ] ) ) {
			return;
		}
		switch_to_blog( (int) $site->blog_id );
		self::install();
		restore_current_blog();
	}

	/**
	 * A site is being deleted: drop its Bot Shield tables with the rest of its tables.
	 *
	 * @param string[] $tables  Tables WordPress will drop.
	 * @param int      $site_id Site being deleted.
	 * @return string[]
	 */
	public static function drop_tables( $tables, $site_id ) {
		global $wpdb;
		$prefix   = $wpdb->get_blog_prefix( $site_id );
		$tables[] = $prefix . 'wprbs_log';
		$tables[] = $prefix . 'wprbs_counters';
		return $tables;
	}

	/**
	 * Delete log rows older than the retention period. Only touches this plugin's table.
	 */
	public static function purge() {
		global $wpdb;
		$days   = max( 1, (int) WPRBS_Settings::get( 'log_days' ) );
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE created < %s', self::table(), $cutoff ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Bot Shield's own table.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE expires < %d', self::counters_table(), time() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Bot Shield's own table.
	}

	/* ------------------------------------------------------------------ Counters. */

	/**
	 * Count one hit against $key and return the hits in the last $window seconds (sliding-window estimate).
	 *
	 * Each window gets its own row. The increment is a single INSERT ... ON DUPLICATE KEY UPDATE, which the
	 * database applies atomically, so concurrent requests never overwrite each other's counts.
	 *
	 * @param string $key    Bucket and hashed IP, at most 64 characters.
	 * @param int    $window Window length in seconds.
	 * @param int    $now    Current time (tests only).
	 * @return int
	 */
	public static function counter_hit( $key, $window, $now = null ) {
		global $wpdb;
		$table  = self::counters_table();
		$window = max( 1, (int) $window );
		$now    = null === $now ? time() : (int) $now; // $now is for tests only.
		$slot   = intdiv( $now, $window );
		$cur    = $key . ':' . $slot;

		$wpdb->query( $wpdb->prepare( 'INSERT INTO %i (ckey, n, expires) VALUES (%s, 1, %d) ON DUPLICATE KEY UPDATE n = n + 1', $table, $cur, ( $slot + 2 ) * $window ) ); // phpcs:ignore WordPress.DB
		$n    = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT n FROM %i WHERE ckey = %s', $table, $cur ) ); // phpcs:ignore WordPress.DB
		$prev = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT n FROM %i WHERE ckey = %s', $table, $key . ':' . ( $slot - 1 ) ) ); // phpcs:ignore WordPress.DB

		$overlap = 1 - ( ( $now % $window ) / $window );
		// Rounded, not floored: right after a window boundary the previous window still counts almost fully.
		return max( 1, $n ) + (int) round( $prev * $overlap );
	}

	/**
	 * Remove every window of one counter.
	 *
	 * @param string $key Setting or counter key.
	 */
	public static function counter_clear( $key ) {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE ckey LIKE %s', self::counters_table(), $wpdb->esc_like( $key . ':' ) . '%' ) ); // phpcs:ignore WordPress.DB
	}

	/**
	 * Record an event.
	 *
	 * @param string      $event  Event key.
	 * @param string      $detail Short context, no raw personal data.
	 * @param string|null $ip     IP, defaults to the current visitor.
	 */
	public static function add( $event, $detail = '', $ip = null ) {
		global $wpdb;
		if ( null === $ip ) {
			$ip = WPRBS_Protection::ip();
		}
		if ( WPRBS_Settings::get( 'log_enabled' ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Bot Shield's own log table.
			$wpdb->insert(
				self::table(),
				array(
					'created' => current_time( 'mysql', true ),
					'event'   => substr( sanitize_key( $event ), 0, 40 ),
					'ip'      => substr( (string) $ip, 0, 45 ),
					'detail'  => substr( wp_strip_all_tags( (string) $detail ), 0, 255 ),
				),
				array( '%s', '%s', '%s', '%s' )
			);
		}
		/**
		 * After an event is logged (Bot Shield Pro sends attack alerts from here).
		 *
		 * @param string $event  Event key.
		 * @param string $detail Detail.
		 * @param string $ip     IP address.
		 */
		do_action( 'wprbs_logged', $event, $detail, $ip );
	}


	/* ------------------------------------------------------------------ Reporting. */

	/**
	 * UTC datetime string for a number of seconds ago.
	 *
	 * @param int $seconds Look-back period in seconds.
	 */
	private static function since( $seconds ) {
		return gmdate( 'Y-m-d H:i:s', time() - $seconds );
	}

	/**
	 * Event counts over a period.
	 *
	 * @param int $seconds Look-back period in seconds.
	 * @return array event => count
	 */
	public static function counts_by_event( $seconds ) {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT event, COUNT(*) AS n FROM %i WHERE created >= %s GROUP BY event', self::table(), self::since( $seconds ) ) ); // phpcs:ignore
		$out  = array();
		foreach ( (array) $rows as $row ) {
			$out[ $row->event ] = (int) $row->n;
		}
		return $out;
	}

	/**
	 * Event counts between two moments.
	 *
	 * @param int $from Start, Unix time (included).
	 * @param int $to   End, Unix time (not included).
	 * @return array event => count
	 */
	public static function counts_between( $from, $to ) {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT event, COUNT(*) AS n FROM %i WHERE created >= %s AND created < %s GROUP BY event', self::table(), gmdate( 'Y-m-d H:i:s', (int) $from ), gmdate( 'Y-m-d H:i:s', (int) $to ) ) ); // phpcs:ignore
		$out  = array();
		foreach ( (array) $rows as $row ) {
			$out[ $row->event ] = (int) $row->n;
		}
		return $out;
	}

	/**
	 * Group an event into a dashboard category.
	 *
	 * @param string $event Event key.
	 * @return string registration|checkout|coupon|login|reviews|ip|info
	 */
	public static function category( $event ) {
		if ( in_array( $event, self::INFO_EVENTS, true ) ) {
			return 'info';
		}
		if ( 0 === strpos( $event, 'reg_' ) ) {
			return 'registration';
		}
		if ( 0 === strpos( $event, 'checkout_' ) || 0 === strpos( $event, 'card_' ) ) {
			return 'checkout';
		}
		if ( 0 === strpos( $event, 'coupon_' ) ) {
			return 'coupon';
		}
		if ( 0 === strpos( $event, 'login_' ) || 0 === strpos( $event, 'pwreset_' ) || 0 === strpos( $event, 'email_' ) ) {
			return 'login';
		}
		if ( 0 === strpos( $event, 'review_' ) ) {
			return 'reviews';
		}
		if ( 0 === strpos( $event, 'traffic_' ) ) {
			return 'traffic';
		}
		return 'ip';
	}

	/**
	 * Events per UTC day for the last $days days, oldest first.
	 *
	 * @param int $days Number of days.
	 * @return array<string, array<string,int>> 'Y-m-d' => event => count (every day present, possibly empty).
	 */
	public static function counts_by_day( $days ) {
		global $wpdb;
		$days  = max( 1, (int) $days );
		$start = gmdate( 'Y-m-d 00:00:00', time() - ( $days - 1 ) * DAY_IN_SECONDS );
		$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT SUBSTRING(created, 1, 10) AS d, event, COUNT(*) AS n FROM %i WHERE created >= %s GROUP BY d, event', self::table(), $start ) ); // phpcs:ignore
		$out   = array();
		for ( $i = $days - 1; $i >= 0; $i-- ) {
			$out[ gmdate( 'Y-m-d', time() - $i * DAY_IN_SECONDS ) ] = array();
		}
		foreach ( (array) $rows as $row ) {
			if ( isset( $out[ $row->d ] ) ) {
				$out[ $row->d ][ $row->event ] = (int) $row->n;
			}
		}
		return $out;
	}

	/**
	 * Total of the blocking events in a set of counts.
	 *
	 * @param array $counts Event => count.
	 */
	public static function blocked_total( array $counts ) {
		$total = 0;
		foreach ( $counts as $event => $n ) {
			if ( ! in_array( $event, self::INFO_EVENTS, true ) ) {
				$total += $n;
			}
		}
		return $total;
	}

	/**
	 * Distinct IPs seen in the log recently, newest first.
	 *
	 * @param int $seconds Look-back period in seconds.
	 * @param int $limit   Maximum number of rows.
	 */
	public static function recent_ips( $seconds, $limit = 500 ) {
		global $wpdb;
		return (array) $wpdb->get_col( $wpdb->prepare( 'SELECT ip FROM %i WHERE created >= %s GROUP BY ip ORDER BY MAX(id) DESC LIMIT %d', self::table(), self::since( $seconds ), (int) $limit ) ); // phpcs:ignore
	}

	/**
	 * IPs with the most blocked attempts.
	 *
	 * @param int $seconds Look-back period in seconds.
	 * @param int $limit   Maximum number of rows.
	 */
	public static function top_ips( $seconds, $limit = 10 ) {
		global $wpdb;
		$info         = self::INFO_EVENTS;
		$placeholders = implode( ',', array_fill( 0, count( $info ), '%s' ) );
		$args         = array_merge( array( self::table(), self::since( $seconds ) ), $info, array( (int) $limit ) ); // One value per placeholder, built above.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bot Shield's own log table, read live for the dashboard.
		return (array) $wpdb->get_results(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Table name is ours; the NOT IN placeholders are generated to match $args.
			$wpdb->prepare( "SELECT ip, COUNT(*) AS n, MAX(created) AS last_seen FROM %i WHERE created >= %s AND event NOT IN ({$placeholders}) GROUP BY ip ORDER BY n DESC LIMIT %d", $args )
		);
	}

	/**
	 * Paged, filtered activity log rows.
	 *
	 * @param array $args Arguments.
	 * @return array{0: array, 1: int} rows, total
	 */
	public static function query( $args ) {
		global $wpdb;
		$event  = empty( $args['event'] ) ? '' : (string) $args['event'];
		$ip     = empty( $args['ip'] ) ? '' : (string) $args['ip'];
		$per    = max( 1, (int) $args['per_page'] );
		$offset = max( 0, ( (int) $args['paged'] - 1 ) * $per );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Bot Shield's own log table.
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE ( %s = '' OR event = %s ) AND ( %s = '' OR ip = %s )", self::table(), $event, $event, $ip, $ip ) );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE ( %s = '' OR event = %s ) AND ( %s = '' OR ip = %s ) ORDER BY id DESC LIMIT %d OFFSET %d", self::table(), $event, $event, $ip, $ip, $per, $offset ) );
		// phpcs:enable
		return array( (array) $rows, $total );
	}
}
