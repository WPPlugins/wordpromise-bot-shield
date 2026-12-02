<?php
/**
 * Weekly report email: what Bot Shield blocked in the last 7 days, sent every Monday.
 * Free on every plan (it shows the store owner what the plugin does for them).
 *
 * @package BotShieldForWooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Builds and sends the weekly report.
 */
final class WPRBS_Report {

	/** Option with the Unix time of the last report sent on schedule. */
	const LAST = 'wprbs_report_last';

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'wprbs_daily_purge', array( __CLASS__, 'maybe_send' ), 30 );
		add_action( 'admin_post_wprbs_report_test', array( __CLASS__, 'handle_test' ) );
	}

	/**
	 * Who gets the report: the report address, else the alert address, else the site admin email.
	 */
	public static function recipient() {
		foreach ( array( WPRBS_Settings::get( 'report_email' ), WPRBS_Settings::get( 'alert_email' ) ) as $to ) {
			if ( is_email( $to ) ) {
				return $to;
			}
		}
		return get_option( 'admin_email' );
	}

	/**
	 * Daily: send on Monday (site time). A Monday missed because nobody visited the site is made up the next day.
	 *
	 * @param int|null $now Unix time (tests).
	 */
	public static function maybe_send( $now = null ) {
		$now = null === $now ? time() : (int) $now;
		if ( ! WPRBS_Settings::get( 'report_enabled' ) ) {
			return false;
		}
		$last   = (int) get_option( self::LAST, 0 );
		$monday = '1' === wp_date( 'N', $now );
		$due    = ( $monday && $now - $last > 2 * DAY_IN_SECONDS ) || ( $last && $now - $last > 8 * DAY_IN_SECONDS );
		if ( ! $due ) {
			return false;
		}
		update_option( self::LAST, $now, false );
		return self::send( false, $now );
	}

	/**
	 * "Send a test report now" on the Settings screen.
	 */
	public static function handle_test() {
		if ( ! current_user_can( WPRBS_Admin::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'wordpromise-bot-shield' ), 403 );
		}
		check_admin_referer( 'wprbs_report_test' );
		$ok = self::send( true );
		WPRBS_Admin::redirect_with_notice( admin_url( 'admin.php?page=' . WPRBS_Admin::SLUG . '&tab=general' ) . '#wbs-card-weekly-report', $ok ? 'report_sent' : 'report_failed' );
		exit;
	}

	/**
	 * The numbers for the 7 days before $now, and the 7 days before that.
	 *
	 * @param int $now Unix time.
	 */
	public static function data( $now ) {
		$week  = 7 * DAY_IN_SECONDS;
		$this_ = WPRBS_Log::counts_between( $now - $week, $now );
		$prev  = WPRBS_Log::counts_between( $now - 2 * $week, $now - $week );
		$areas = array_fill_keys( array( 'registration', 'checkout', 'login', 'coupon', 'reviews', 'traffic', 'ip' ), 0 );
		foreach ( $this_ as $event => $n ) {
			$cat = WPRBS_Log::category( $event );
			if ( isset( $areas[ $cat ] ) ) {
				$areas[ $cat ] += $n;
			}
		}
		$top = array();
		foreach ( array_slice( WPRBS_Log::top_ips( $week, 3 ), 0, 3 ) as $row ) {
			$top[] = array( (string) $row->ip, (int) $row->n );
		}
		list( $on, $max ) = WPRBS_Admin::protection_counts();
		$fix              = 0;
		foreach ( WPRBS_Health::items() as $item ) {
			$fix += 'warn' === $item[1] ? 1 : 0;
		}
		$data = array(
			'from'     => $now - $week,
			'to'       => $now,
			'blocked'  => WPRBS_Log::blocked_total( $this_ ),
			'prev'     => WPRBS_Log::blocked_total( $prev ),
			'areas'    => $areas,
			'accounts' => isset( $this_['account_created'] ) ? $this_['account_created'] : 0,
			'failed'   => isset( $this_['payment_failed'] ) ? $this_['payment_failed'] : 0,
			'top'      => $top,
			'on'       => $on,
			'max'      => $max,
			'fix'      => $fix,
			'payments' => false,
		);
		/**
		 * Add to the weekly report's numbers (Bot Shield Pro adds failed payments, checklist rows, flagged orders).
		 *
		 * @param array $data Numbers.
		 * @param int   $now  End of the week (Unix time).
		 */
		return (array) apply_filters( 'wprbs_report_data', $data, $now );
	}

	/**
	 * Send the report.
	 *
	 * @param bool     $test Test send from the Settings screen (subject says so).
	 * @param int|null $now  Unix time (tests).
	 */
	public static function send( $test = false, $now = null ) {
		$now  = null === $now ? time() : (int) $now;
		$d    = self::data( $now );
		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		if ( $d['blocked'] > 0 ) {
			/* translators: 1: number of attacks, 2: store name */
			$subject = sprintf( _n( 'Bot Shield blocked %1$s attack on %2$s this week', 'Bot Shield blocked %1$s attacks on %2$s this week', $d['blocked'], 'wordpromise-bot-shield' ), number_format_i18n( $d['blocked'] ), $site );
		} else {
			/* translators: %s: store name */
			$subject = sprintf( __( 'Bot Shield weekly report: a quiet week on %s', 'wordpromise-bot-shield' ), $site );
		}
		if ( $test ) {
			$subject = '[' . __( 'Test', 'wordpromise-bot-shield' ) . '] ' . $subject;
		}
		$type = function () {
			return 'text/html';
		};
		add_filter( 'wp_mail_content_type', $type );
		$ok = wp_mail( self::recipient(), $subject, self::html( $d, $site ) );
		remove_filter( 'wp_mail_content_type', $type );
		return (bool) $ok;
	}

	/**
	 * The email (HTML with inline styles: email programs ignore style sheets).
	 *
	 * @param array  $d    Numbers from data().
	 * @param string $site Store name.
	 */
	public static function html( array $d, $site ) {
		$dash   = admin_url( 'admin.php?page=' . WPRBS_Admin::SLUG );
		$range  = wp_date( 'j M', $d['from'] ) . ' – ' . wp_date( 'j M Y', $d['to'] - 1 );
		$names  = array(
			'registration' => __( 'Fake sign-ups', 'wordpromise-bot-shield' ),
			'checkout'     => __( 'Checkout and card testing', 'wordpromise-bot-shield' ),
			'login'        => __( 'Logins and password resets', 'wordpromise-bot-shield' ),
			'coupon'       => __( 'Coupon guessing', 'wordpromise-bot-shield' ),
			'reviews'      => __( 'Review spam', 'wordpromise-bot-shield' ),
			'traffic'      => __( 'Bot traffic slowed down (cart and search)', 'wordpromise-bot-shield' ),
			'ip'           => __( 'Blocked IP addresses', 'wordpromise-bot-shield' ),
		);
		$change = '';
		if ( $d['prev'] > 0 || $d['blocked'] > 0 ) {
			$diff = $d['blocked'] - $d['prev'];
			if ( 0 === $diff ) {
				$change = __( 'Same as the week before.', 'wordpromise-bot-shield' );
			} elseif ( $diff > 0 ) {
				/* translators: %s: number */
				$change = sprintf( __( '%s more than the week before.', 'wordpromise-bot-shield' ), number_format_i18n( $diff ) );
			} else {
				/* translators: %s: number */
				$change = sprintf( __( '%s fewer than the week before.', 'wordpromise-bot-shield' ), number_format_i18n( -$diff ) );
			}
		}

		$f    = 'font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,Helvetica,Arial,sans-serif;';
		$h    = '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"></head><body style="margin:0;padding:0;background:#f5f3f9;' . $f . '">';
		$h   .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f5f3f9;padding:24px 12px"><tr><td align="center">';
		$h   .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;background:#ffffff;border-radius:14px;overflow:hidden;border:1px solid #e6e2ee">';

		// Header.
		$h .= '<tr><td style="background:#1b1528;padding:22px 28px;color:#f1eef8;' . $f . '"><div style="font-size:20px;font-weight:700">Bot Shield <span style="font-weight:400;color:#a89fbe">' . esc_html__( 'weekly report', 'wordpromise-bot-shield' ) . '</span></div><div style="font-size:13px;color:#a89fbe;margin-top:4px">' . esc_html( $site . ' · ' . $range ) . '</div></td></tr>';

		// Headline number.
		$h .= '<tr><td style="padding:28px 28px 8px;' . $f . '">';
		if ( $d['blocked'] > 0 ) {
			$h .= '<div style="font-size:44px;font-weight:800;color:#1b1528;line-height:1">' . esc_html( number_format_i18n( $d['blocked'] ) ) . '</div>';
			$h .= '<div style="font-size:16px;color:#2b2638;margin-top:6px">' . esc_html( _n( 'attack blocked on your store this week', 'attacks blocked on your store this week', $d['blocked'], 'wordpromise-bot-shield' ) ) . '</div>';
		} else {
			$h .= '<div style="font-size:24px;font-weight:700;color:#1b1528">' . esc_html__( 'A quiet week', 'wordpromise-bot-shield' ) . '</div>';
			$h .= '<div style="font-size:15px;color:#2b2638;margin-top:6px">' . esc_html__( 'No attacks needed blocking. Bot Shield kept watch the whole time.', 'wordpromise-bot-shield' ) . '</div>';
		}
		if ( $change ) {
			$h .= '<div style="font-size:13px;color:#5e5970;margin-top:6px">' . esc_html( $change ) . '</div>';
		}
		$h .= '</td></tr>';

		// Breakdown.
		$rows = '';
		foreach ( $d['areas'] as $key => $n ) {
			if ( $n > 0 ) {
				$rows .= '<tr><td style="padding:9px 0;border-bottom:1px solid #f0edf5;font-size:14px;color:#2b2638;' . $f . '">' . esc_html( $names[ $key ] ) . '</td><td align="right" style="padding:9px 0;border-bottom:1px solid #f0edf5;font-size:14px;font-weight:700;color:#1b1528;' . $f . '">' . esc_html( number_format_i18n( $n ) ) . '</td></tr>';
			}
		}
		if ( $rows ) {
			$h .= '<tr><td style="padding:12px 28px 4px;' . $f . '"><div style="font-size:12px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:#8c869c;margin-bottom:4px">' . esc_html__( 'What was blocked', 'wordpromise-bot-shield' ) . '</div><table role="presentation" width="100%" cellpadding="0" cellspacing="0">' . $rows . '</table></td></tr>';
		}

		// Store activity.
		$h .= '<tr><td style="padding:16px 28px 4px;' . $f . '"><table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr>';
		$tiles = array( array( $d['accounts'], __( 'new customer accounts', 'wordpromise-bot-shield' ) ) );
		if ( ! empty( $d['payments'] ) ) {
			$tiles[] = array( $d['failed'], __( 'failed payments', 'wordpromise-bot-shield' ) );
		}
		$tiles[] = array( $d['on'] . ' / ' . $d['max'], __( 'protections on', 'wordpromise-bot-shield' ) );
		$width   = (int) floor( 100 / count( $tiles ) );
		foreach ( $tiles as $i => $t ) {
			$h .= '<td width="' . $width . '%" style="background:#f5f3f9;border-radius:10px;padding:12px 14px;' . $f . '"><div style="font-size:20px;font-weight:700;color:#1b1528">' . esc_html( is_int( $t[0] ) ? number_format_i18n( $t[0] ) : $t[0] ) . '</div><div style="font-size:12px;color:#5e5970">' . esc_html( $t[1] ) . '</div></td>' . ( $i < count( $tiles ) - 1 ? '<td width="8"></td>' : '' );
		}
		$h .= '</tr></table></td></tr>';

		// Most active attackers.
		if ( $d['top'] ) {
			$list = array();
			foreach ( $d['top'] as $ip ) {
				/* translators: 1: IP address, 2: number of attempts */
				$list[] = esc_html( sprintf( _n( '%1$s (%2$s attempt)', '%1$s (%2$s attempts)', $ip[1], 'wordpromise-bot-shield' ), $ip[0], number_format_i18n( $ip[1] ) ) );
			}
			$h .= '<tr><td style="padding:16px 28px 0;font-size:13px;color:#5e5970;' . $f . '"><strong style="color:#2b2638">' . esc_html__( 'Most active attackers:', 'wordpromise-bot-shield' ) . '</strong> ' . implode( ', ', $list ) . '</td></tr>';
		}

		// One box at most: Bot Shield Pro's (licence, flagged orders) first, then things to fix.
		/**
		 * The report's one note box: array( background, colour, text, link text, link ), or null.
		 *
		 * @param array|null $box  Null.
		 * @param array      $d    Numbers.
		 * @param string     $dash Dashboard address.
		 */
		$box = apply_filters( 'wprbs_report_box', null, $d, $dash );
		if ( ! $box && $d['fix'] > 0 ) {
			/* translators: %d: number of items */
			$box = array( '#fdf1dd', '#9a5b00', sprintf( _n( '%d thing on your store needs attention (store checklist).', '%d things on your store need attention (store checklist).', $d['fix'], 'wordpromise-bot-shield' ), $d['fix'] ), __( 'See what to fix', 'wordpromise-bot-shield' ), $dash . '#wbs-checklist' );
		}
		if ( $box ) {
			$h .= '<tr><td style="padding:18px 28px 0;' . $f . '"><div style="background:' . $box[0] . ';color:' . $box[1] . ';border-radius:10px;padding:12px 14px;font-size:14px;line-height:1.5">' . esc_html( $box[2] ) . ' <a href="' . esc_url( $box[4] ) . '" style="color:' . $box[1] . ';font-weight:700">' . esc_html( $box[3] ) . ' →</a></div></td></tr>';
		}

		// Button and footer.
		$h .= '<tr><td style="padding:24px 28px 28px;' . $f . '"><a href="' . esc_url( $dash ) . '" style="display:inline-block;background:#745da8;color:#ffffff;text-decoration:none;font-weight:700;font-size:14px;border-radius:9px;padding:12px 20px">' . esc_html__( 'Open the Bot Shield dashboard', 'wordpromise-bot-shield' ) . '</a></td></tr>';
		$h .= '<tr><td style="padding:16px 28px;background:#f5f3f9;font-size:12px;color:#8c869c;line-height:1.5;' . $f . '">' . esc_html__( 'You get this report every Monday. To stop it or send it to another address, go to Bot Shield → Settings → Weekly report.', 'wordpromise-bot-shield' ) . '<br>' . esc_html__( 'WordPromise Bot Shield, by WordPromise', 'wordpromise-bot-shield' ) . ' · <a href="https://www.wordpromise.com/" style="color:#8c869c">wordpromise.com</a></td></tr>';
		$h .= '</table></td></tr></table></body></html>';
		return $h;
	}
}
