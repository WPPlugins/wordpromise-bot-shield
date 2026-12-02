<?php
/**
 * Sign-up protection and the shared helpers (visitor IP, allow- and blocklist, rate counters, unblock).
 * Bot Shield Pro adds the checkout, coupon, login and username protections on top.
 *
 * All hooks are registered once and each one checks its own setting, so changes on the settings page apply
 * on the next request. Nothing here deletes or edits customers, orders or products.
 *
 * @package BotShield
 */

defined( 'ABSPATH' ) || exit;

/**
 * Front-end protections.
 */
final class WPRBS_Protection {

	// Field names are deliberately generic so browser autofill does not fill the honeypots.
	const HP_FIELD     = 'wprbs_hp_extra';
	const TOKEN_FIELD  = 'wprbs_token';

	/** Field names used before 3.0 (pages cached before the update still post them). */
	const OLD_HP_FIELD    = 'wbs_hp_extra';
	const OLD_TOKEN_FIELD = 'wbs_token';

	/**
	 * Cached visitor IP for this request.
	 *
	 * @var string|null
	 */
	private static $ip = null;

	/**
	 * True while the My Account registration handler is running.
	 *
	 * @var bool
	 */
	private static $in_myaccount_registration = false;

	/**
	 * Register hooks.
	 */
	public static function init() {
		// Registration.
		add_action( 'woocommerce_register_form', array( __CLASS__, 'render_registration_fields' ) );
		add_action( 'register_form', array( __CLASS__, 'render_registration_fields' ) );
		add_action( 'wp_ajax_nopriv_wprbs_token', array( __CLASS__, 'ajax_token' ) );
		add_action( 'wp_ajax_wprbs_token', array( __CLASS__, 'ajax_token' ) );
		add_filter( 'woocommerce_process_registration_errors', array( __CLASS__, 'validate_myaccount_registration' ), 1, 4 );
		add_filter( 'registration_errors', array( __CLASS__, 'validate_core_registration' ), 1, 3 );
		add_filter( 'woocommerce_registration_errors', array( __CLASS__, 'validate_checkout_account_email' ), 1, 3 );
		add_action( 'woocommerce_created_customer', array( __CLASS__, 'log_new_customer' ), 10, 2 );
	}

	/* ================================================================== Helpers. */

	/** Cloudflare edge ranges, from https://www.cloudflare.com/ips/ (checked October 2026). */
	const CLOUDFLARE_IPS = array(
		'173.245.48.0/20',
		'103.21.244.0/22',
		'103.22.200.0/22',
		'103.31.4.0/22',
		'141.101.64.0/18',
		'108.162.192.0/18',
		'190.93.240.0/20',
		'188.114.96.0/20',
		'197.234.240.0/22',
		'198.41.128.0/17',
		'162.158.0.0/15',
		'104.16.0.0/13',
		'104.24.0.0/14',
		'172.64.0.0/13',
		'131.0.72.0/22',
		'2400:cb00::/32',
		'2606:4700::/32',
		'2803:f800::/32',
		'2405:b500::/32',
		'2405:8100::/32',
		'2a06:98c0::/29',
		'2c0f:f248::/32',
	);

	/** Private and loopback ranges: a host's own load balancer normally sits on one of these. */
	const PRIVATE_IPS = array( '10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16', '127.0.0.0/8', '::1/128', 'fc00::/7' );

	/**
	 * The request headers Bot Shield reads to find the visitor IP, unslashed and sanitized.
	 * resolve_ip() then accepts only values that pass FILTER_VALIDATE_IP.
	 *
	 * @return array<string,string>
	 */
	public static function server_vars() {
		$out = array();
		foreach ( array( 'REMOTE_ADDR', 'HTTP_X_FORWARDED_FOR', 'HTTP_CF_CONNECTING_IP' ) as $key ) {
			if ( isset( $_SERVER[ $key ] ) ) {
				$out[ $key ] = sanitize_text_field( wp_unslash( $_SERVER[ $key ] ) );
			}
		}
		return $out;
	}

	/**
	 * Visitor IP according to the "Read the visitor IP from" setting.
	 */
	public static function ip() {
		if ( null === self::$ip ) {
			$diag     = self::resolve_ip( self::server_vars(), (string) WPRBS_Settings::get( 'ip_source' ), WPRBS_Settings::lines( 'trusted_proxies' ) );
			self::$ip = $diag['ip'];
		}
		return self::$ip;
	}

	/**
	 * Forget the cached visitor IP (tests and WP-CLI).
	 */
	public static function reset_ip_cache() {
		self::$ip = null;
	}

	/**
	 * Valid IP in canonical form (IPv4-mapped IPv6 becomes IPv4), or ''.
	 *
	 * @param string $ip IP address.
	 */
	public static function normalize_ip( $ip ) {
		$ip = trim( (string) $ip );
		if ( '[' === substr( $ip, 0, 1 ) && false !== strpos( $ip, ']' ) ) {
			$ip = substr( $ip, 1, strpos( $ip, ']' ) - 1 );
		}
		if ( ! filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			return '';
		}
		$bin = inet_pton( $ip );
		if ( 16 === strlen( $bin ) && 0 === strpos( $bin, str_repeat( "\0", 10 ) . "\xff\xff" ) ) {
			return inet_ntop( substr( $bin, 12 ) );
		}
		return inet_ntop( $bin );
	}

	/**
	 * Work out the visitor IP without trusting headers a visitor could forge.
	 *
	 * A forwarding header is only believed when the request really came through a proxy we trust:
	 * - Cloudflare: the CF-Connecting-IP header is used only when the connecting address is a Cloudflare edge.
	 *   If the site's own load balancer (a private address or one listed under trusted proxies) sits between
	 *   Cloudflare and PHP, the edge address is taken from the right-hand end of X-Forwarded-For instead.
	 * - X-Forwarded-For: read from the right, skipping trusted proxies; the first address that is not a trusted
	 *   proxy is the visitor. Entries to its left were written by the visitor and are ignored.
	 * In every other case REMOTE_ADDR is used.
	 *
	 * @param array    $server  $_SERVER or a test copy.
	 * @param string   $source  remote_addr | cloudflare | xff.
	 * @param string[] $proxies Extra trusted proxy IPs or CIDR ranges.
	 * @return array{ip:string,remote:string,peer:string,trusted:bool,note:string}
	 */
	public static function resolve_ip( array $server, $source, array $proxies = array() ) {
		$remote = self::normalize_ip( isset( $server['REMOTE_ADDR'] ) ? $server['REMOTE_ADDR'] : '' );
		$remote = '' !== $remote ? $remote : '0.0.0.0';
		$out    = array(
			'ip'      => $remote,
			'remote'  => $remote,
			'peer'    => $remote,
			'trusted' => false,
			'note'    => '',
		);
		if ( 'cloudflare' !== $source && 'xff' !== $source ) {
			return $out;
		}

		$trusted = array_merge( self::PRIVATE_IPS, $proxies );
		$chain   = array();
		if ( ! empty( $server['HTTP_X_FORWARDED_FOR'] ) ) {
			foreach ( explode( ',', (string) $server['HTTP_X_FORWARDED_FOR'] ) as $part ) {
				$chain[] = self::normalize_ip( $part ); // Invalid entries become '' and stop the walk.
			}
		}

		// Walk back from the server through trusted proxies to the first address we did not put there ourselves.
		$peer = $remote;
		if ( self::ip_in_list( $remote, $trusted ) ) {
			while ( $chain ) {
				$hop = array_pop( $chain );
				if ( '' === $hop ) {
					break;
				}
				$peer = $hop;
				if ( ! self::ip_in_list( $hop, $trusted ) ) {
					break;
				}
			}
		}
		$out['peer'] = $peer;

		if ( 'xff' === $source ) {
			$out['ip']      = $peer;
			$out['trusted'] = $peer !== $remote;
			$out['note']    = $out['trusted'] ? 'xff_ok' : 'xff_untrusted';
			return $out;
		}

		/**
		 * Filters the Cloudflare edge ranges the CF-Connecting-IP header is trusted from.
		 *
		 * @since 2.0.1
		 * @param string[] $ranges IPv4 and IPv6 CIDR ranges.
		 */
		$cf_ips = (array) apply_filters( 'wprbs_cloudflare_ips', self::CLOUDFLARE_IPS );
		$header = self::normalize_ip( isset( $server['HTTP_CF_CONNECTING_IP'] ) ? $server['HTTP_CF_CONNECTING_IP'] : '' );
		if ( '' === $header ) {
			$out['ip']   = $peer;
			$out['note'] = 'cf_missing';
		} elseif ( self::ip_in_list( $peer, $cf_ips ) ) {
			$out['ip']      = $header;
			$out['trusted'] = true;
			$out['note']    = 'cf_ok';
		} else {
			$out['ip']   = $peer;
			$out['note'] = 'cf_untrusted';
		}
		return $out;
	}

	/**
	 * Exact IP or CIDR match (IPv4 and IPv6).
	 *
	 * @param string $ip     IP address.
	 * @param array  $ranges IPs or CIDR ranges.
	 */
	public static function ip_in_list( $ip, array $ranges ) {
		$bin = @inet_pton( $ip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		if ( false === $bin ) {
			return false;
		}
		foreach ( $ranges as $entry ) {
			if ( false === strpos( $entry, '/' ) ) {
				if ( @inet_pton( $entry ) === $bin ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
					return true;
				}
				continue;
			}
			list( $subnet, $bits ) = explode( '/', $entry, 2 );
			$sub_bin               = @inet_pton( trim( $subnet ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
			$bits                  = (int) $bits;
			if ( false === $sub_bin || strlen( $sub_bin ) !== strlen( $bin ) || $bits < 0 || $bits > strlen( $bin ) * 8 ) {
				continue;
			}
			$whole = intdiv( $bits, 8 );
			$rest  = $bits % 8;
			if ( $whole && substr( $bin, 0, $whole ) !== substr( $sub_bin, 0, $whole ) ) {
				continue;
			}
			if ( $rest ) {
				$mask = chr( ( 0xFF << ( 8 - $rest ) ) & 0xFF );
				if ( ( $bin[ $whole ] & $mask ) !== ( $sub_bin[ $whole ] & $mask ) ) {
					continue;
				}
			}
			return true;
		}
		return false;
	}

	/**
	 * Whether an IP (default: the visitor) is on the allowlist.
	 *
	 * @param string|null $ip IP address.
	 */
	public static function is_allowlisted( $ip = null ) {
		return self::ip_in_list( null === $ip ? self::ip() : $ip, WPRBS_Settings::lines( 'ip_allowlist' ) );
	}

	/**
	 * Whether an IP (default: the visitor) is on the blocklist.
	 *
	 * @param string|null $ip IP address.
	 */
	public static function is_blocklisted( $ip = null ) {
		return self::ip_in_list( null === $ip ? self::ip() : $ip, WPRBS_Settings::lines( 'ip_blocklist' ) );
	}

	/**
	 * The unit that limits and lockouts are counted against. An IPv4 address counts on its own. IPv6 is counted
	 * per /64 network, because one home or server connection normally gets a whole /64 and could otherwise
	 * switch to a fresh address for every request.
	 *
	 * @param string $ip IP address.
	 */
	public static function ip_key( $ip ) {
		$ip = self::normalize_ip( $ip );
		if ( '' === $ip ) {
			return '0.0.0.0';
		}
		$bin = inet_pton( $ip );
		if ( 16 === strlen( $bin ) ) {
			return inet_ntop( substr( $bin, 0, 8 ) . str_repeat( "\0", 8 ) ) . '/64';
		}
		return $ip;
	}

	/**
	 * Transient key for a bucket and IP.
	 *
	 * @param string $bucket Counter bucket.
	 * @param string $ip     IP address.
	 */
	public static function key( $bucket, $ip ) {
		return 'wprbs_' . $bucket . '_' . md5( self::ip_key( $ip ) );
	}

	/**
	 * Per-IP rate counters.
	 */
	private static function buckets() {
		return array( 'register', 'checkout', 'cardfail', 'loginfail', 'couponfail', 'pwreset', 'review' );
	}

	/**
	 * Rate counter per IP, safe under concurrent requests. Returns the number of hits in the last window,
	 * including this one.
	 *
	 * Uses a sliding-window estimate: this window's count plus the previous window's count weighted by how much of
	 * it still overlaps. Each increment is one atomic SQL statement, so a burst of simultaneous requests cannot
	 * lose hits, and counts live in the plugin's own table, so an object cache evicting keys cannot reset them.
	 *
	 * @param string      $bucket         Counter bucket.
	 * @param int         $window_minutes Window length in minutes.
	 * @param string|null $ip             IP address.
	 */
	public static function hit( $bucket, $window_minutes, $ip = null ) {
		$id = md5( self::ip_key( null === $ip ? self::ip() : $ip ) );
		return WPRBS_Log::counter_hit( $bucket . ':' . $id, max( 1, (int) $window_minutes ) * MINUTE_IN_SECONDS );
	}

	/**
	 * Lockouts currently active for an IP: array of 'card' / 'login'.
	 *
	 * @param string $ip IP address.
	 */
	public static function active_lockouts( $ip ) {
		$out = array();
		if ( get_transient( self::key( 'cardblock', $ip ) ) ) {
			$out[] = 'card';
		}
		if ( get_transient( self::key( 'loginlock', $ip ) ) ) {
			$out[] = 'login';
		}
		if ( get_transient( self::key( 'couponlock', $ip ) ) ) {
			$out[] = 'coupon';
		}
		return $out;
	}

	/**
	 * Clear lockouts and counters for one IP (used by the dashboard "Unblock" button).
	 *
	 * @param string $ip IP address.
	 */
	public static function unblock( $ip ) {
		delete_transient( self::key( 'cardblock', $ip ) );
		delete_transient( self::key( 'loginlock', $ip ) );
		delete_transient( self::key( 'couponlock', $ip ) );
		$id = md5( self::ip_key( $ip ) );
		foreach ( self::buckets() as $bucket ) {
			WPRBS_Log::counter_clear( $bucket . ':' . $id );
		}
	}

	/**
	 * Mask an email address for the log, for example j***@example.com.
	 *
	 * @param string $email Email address.
	 */
	public static function mask_email( $email ) {
		$email = strtolower( trim( (string) $email ) );
		$at    = strrpos( $email, '@' );
		if ( false === $at ) {
			return '';
		}
		return substr( $email, 0, 1 ) . '***' . substr( $email, $at );
	}

	/**
	 * Whether an email address uses a blocked domain (or a subdomain of one).
	 *
	 * @param string $email Email address.
	 */
	public static function email_domain_blocked( $email ) {
		$email = strtolower( trim( (string) $email ) );
		$at    = strrpos( $email, '@' );
		if ( false === $at ) {
			return false;
		}
		$domain = substr( $email, $at + 1 );
		$list   = WPRBS_Settings::lines( 'reg_blocked_domains' );
		if ( WPRBS_Settings::get( 'reg_block_disposable' ) ) {
			$list = array_merge( $list, wprbs_disposable_domains() );
		}
		foreach ( $list as $blocked ) {
			$blocked = ltrim( strtolower( trim( $blocked ) ), '@.' );
			if ( '' === $blocked ) {
				continue;
			}
			if ( $domain === $blocked || substr( $domain, -strlen( '.' . $blocked ) ) === '.' . $blocked ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * HMAC signature of a form token.
	 *
	 * @param int $time Token time.
	 */
	private static function token_sign( $time ) {
		return substr( hash_hmac( 'sha256', 'wbs|' . $time, wp_salt( 'nonce' ) ), 0, 20 );
	}

	/**
	 * Current time in milliseconds.
	 */
	private static function now_ms() {
		return (int) round( microtime( true ) * 1000 );
	}

	/**
	 * Signed form token. New tokens carry milliseconds (13 digits); older second-based tokens (10 digits) are
	 * still accepted.
	 *
	 * @param int|null $ms Load time in milliseconds (default now). Values below 1e12 are treated as seconds.
	 */
	public static function make_token( $ms = null ) {
		$ms = null === $ms ? self::now_ms() : (int) $ms;
		if ( $ms < 1000000000000 ) {
			$ms *= 1000;
		}
		return $ms . '.' . self::token_sign( $ms );
	}

	/**
	 * When this request reached the server (before WordPress started loading), in seconds.
	 */
	private static function request_start() {
		return isset( $_SERVER['REQUEST_TIME_FLOAT'] ) ? (float) sanitize_text_field( wp_unslash( $_SERVER['REQUEST_TIME_FLOAT'] ) ) : microtime( true );
	}

	/**
	 * How long a loaded form stays valid, in seconds. Default 12 hours; filter: wprbs_token_max_age.
	 */
	public static function token_max_age() {
		/**
		 * Filters how long a loaded registration form stays valid. Minimum 5 minutes.
		 *
		 * @since 2.0.1
		 * @param int $seconds Default 12 hours.
		 */
		return max( 5 * MINUTE_IN_SECONDS, (int) apply_filters( 'wprbs_token_max_age', 12 * HOUR_IN_SECONDS ) );
	}

	/**
	 * A posted text field, falling back to its pre-3.0 name.
	 *
	 * @param string $name     Field name.
	 * @param string $old_name Field name before 3.0.
	 * @return string
	 */
	public static function posted( $name, $old_name ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- WooCommerce/WordPress verify their own nonces.
		foreach ( array( $name, $old_name ) as $field ) {
			if ( isset( $_POST[ $field ] ) ) {
				return sanitize_text_field( wp_unslash( $_POST[ $field ] ) );
			}
		}
		// phpcs:enable
		return '';
	}

	/**
	 * Check the posted form token.
	 *
	 * @return float|int Form load time in seconds (float); 0 if missing or forged; -1 if genuine but expired                   (or dated in the future).
	 */
	public static function token_time() {
		$raw = self::posted( self::TOKEN_FIELD, self::OLD_TOKEN_FIELD );
		if ( ! preg_match( '/^(\d{9,13})\.([a-f0-9]{20})$/', $raw, $m ) || ! hash_equals( self::token_sign( $m[1] ), $m[2] ) ) {
			return 0;
		}
		$time = strlen( $m[1] ) >= 13 ? (int) $m[1] / 1000 : (float) $m[1];
		$age  = self::request_start() - $time;
		if ( $age > self::token_max_age() || $age < -60 ) {
			return -1;
		}
		return $time;
	}

	/**
	 * Seconds between the form being built and the submission reaching the server. Measured to the moment the
	 * request arrived, not to when this check runs, so a slow server cannot make an instant bot look human.
	 *
	 * @param float $started Form load time in seconds.
	 */
	public static function fill_seconds( $started ) {
		return self::request_start() - (float) $started;
	}

	/**
	 * Fresh token for pages served from a page cache (admin-ajax.php is never cached).
	 */
	public static function ajax_token() {
		nocache_headers();
		echo esc_html( self::make_token() );
		wp_die();
	}

	/* ================================================================== Registration. */

	/**
	 * Honeypot, form token and the cache-safe token refresh, added to registration forms.
	 */
	public static function render_registration_fields() {
		printf(
			'<div style="position:absolute!important;left:-10000px!important;top:auto;width:1px;height:1px;overflow:hidden;" aria-hidden="true">' .
			'<label for="%1$s">%2$s</label><input type="text" name="%1$s" id="%1$s" value="" tabindex="-1" autocomplete="off" /></div>' .
			'<input type="hidden" name="%3$s" value="%4$s" />',
			esc_attr( self::HP_FIELD ),
			esc_html__( 'Leave this field empty', 'wordpromise-bot-shield' ),
			esc_attr( self::TOKEN_FIELD ),
			esc_attr( self::make_token() )
		);
		// If a page cache (e.g. WP Engine) served this form, swap in a fresh token. Invisible; no-op without JS.
		wp_print_inline_script_tag(
			sprintf(
				'(function(){var s=document.currentScript,f=s&&s.parentNode,i=f&&f.querySelector(%1$s);if(!i||!window.fetch)return;fetch(%2$s+"?action=wprbs_token&_="+Date.now(),{credentials:"same-origin",cache:"no-store"}).then(function(r){return r.ok?r.text():"";}).then(function(t){t=(t||"").trim();if(/^\\d{13}\\.[a-f0-9]{20}$/.test(t)){i.value=t;}}).catch(function(){});})();',
				wp_json_encode( 'input[name="' . self::TOKEN_FIELD . '"]' ),
				wp_json_encode( admin_url( 'admin-ajax.php' ) )
			)
		);
	}

	/**
	 * WooCommerce My Account registration (WC_Form_Handler::process_registration only).
	 *
	 * @param WP_Error $errors   Errors so far.
	 * @param string   $username Username.
	 * @param string   $password Password.
	 * @param string   $email    Email address.
	 */
	public static function validate_myaccount_registration( $errors, $username, $password, $email ) {
		self::$in_myaccount_registration = true;
		$open                            = 'yes' === get_option( 'woocommerce_enable_myaccount_registration' );
		return self::check_registration( $errors, $email, $open, 'my_account' );
	}

	/**
	 * Core WordPress registration (wp-login.php?action=register).
	 *
	 * @param WP_Error $errors Errors so far.
	 * @param string   $login  Login name.
	 * @param string   $email  Email address.
	 */
	public static function validate_core_registration( $errors, $login = '', $email = '' ) {
		return self::check_registration( $errors, $email, (bool) get_option( 'users_can_register' ), 'wp_login' );
	}

	/**
	 * Shared registration checks.
	 *
	 * @param WP_Error $errors  Errors so far.
	 * @param string   $email   Email address.
	 * @param bool     $open    Whether registration is open.
	 * @param string   $context Where the registration came from.
	 */
	private static function check_registration( $errors, $email, $open, $context ) {
		if ( ! is_wp_error( $errors ) ) {
			$errors = new WP_Error();
		}
		if ( self::is_allowlisted() ) {
			return $errors;
		}
		$who = trim( $context . ' ' . self::mask_email( $email ) );

		if ( self::is_blocklisted() ) {
			return self::reject( $errors, 'ip_blocklisted', $who, __( 'Registration could not be completed. Please contact us for help.', 'wordpromise-bot-shield' ) );
		}
		/**
		 * Extra sign-up checks (Bot Shield Pro adds the country rule). Return array( event, message[, log detail] ) to refuse.
		 *
		 * @param array|null $refuse  Null to allow.
		 * @param string     $email   Email address.
		 * @param string     $context Where the sign-up came from.
		 */
		$refuse = apply_filters( 'wprbs_registration_refuse', null, $email, $context );
		if ( is_array( $refuse ) && count( $refuse ) >= 2 ) {
			return self::reject( $errors, (string) $refuse[0], trim( $who . ' ' . ( isset( $refuse[2] ) ? (string) $refuse[2] : '' ) ), (string) $refuse[1] );
		}

		if ( ! $open ) {
			if ( WPRBS_Settings::get( 'reg_block_closed' ) ) {
				$msg = 'my_account' === $context
					? __( 'Account registration is not available. You can create an account when you check out.', 'wordpromise-bot-shield' )
					: __( 'Registration is closed.', 'wordpromise-bot-shield' );
				return self::reject( $errors, 'reg_closed', $who, $msg );
			}
			return $errors;
		}

		$limit = (int) WPRBS_Settings::get( 'reg_rate_limit' );
		if ( $limit > 0 && self::hit( 'register', WPRBS_Settings::get( 'reg_rate_window' ) ) > $limit ) {
			return self::reject( $errors, 'reg_rate_limited', $who, __( 'Too many registration attempts. Please try again later.', 'wordpromise-bot-shield' ) );
		}

		$generic = __( 'Registration could not be completed. Please reload the page and try again.', 'wordpromise-bot-shield' );

		$honeypot = trim( self::posted( self::HP_FIELD, self::OLD_HP_FIELD ) );
		if ( WPRBS_Settings::get( 'reg_honeypot' ) && '' !== $honeypot ) {
			return self::reject( $errors, 'reg_honeypot', $who, $generic );
		}

		$started = self::token_time();
		if ( WPRBS_Settings::get( 'reg_require_token' ) && 0 === $started ) {
			return self::reject( $errors, 'reg_no_token', $who, $generic );
		}
		if ( WPRBS_Settings::get( 'reg_require_token' ) && -1 === $started ) {
			return self::reject( $errors, 'reg_token_expired', $who, __( 'This form has expired. Please reload the page and try again.', 'wordpromise-bot-shield' ) );
		}
		$min = (int) WPRBS_Settings::get( 'reg_min_seconds' );
		if ( $min > 0 && $started > 0 && self::fill_seconds( $started ) < $min ) {
			return self::reject( $errors, 'reg_too_fast', $who, $generic );
		}

		if ( self::email_domain_blocked( $email ) ) {
			return self::reject( $errors, 'reg_bad_email', $who, __( 'Please use a different email address.', 'wordpromise-bot-shield' ) );
		}
		return $errors;
	}

	/**
	 * Accounts created at checkout (and the Store API). Only runs when the admin opts in.
	 *
	 * @param WP_Error $errors   Errors so far.
	 * @param string   $username Username.
	 * @param string   $email    Email address.
	 */
	public static function validate_checkout_account_email( $errors, $username, $email ) {
		if ( self::$in_myaccount_registration || ! WPRBS_Settings::get( 'reg_email_checkout' ) || self::is_allowlisted() ) {
			return $errors;
		}
		if ( self::email_domain_blocked( $email ) ) {
			if ( ! is_wp_error( $errors ) ) {
				$errors = new WP_Error();
			}
			return self::reject( $errors, 'reg_bad_email', 'checkout ' . self::mask_email( $email ), __( 'Please use a different email address to create an account.', 'wordpromise-bot-shield' ) );
		}
		return $errors;
	}

	/**
	 * Add an error and log the event.
	 *
	 * @param WP_Error $errors  Errors so far.
	 * @param string   $event   Event key.
	 * @param string   $detail  Short context for the log.
	 * @param string   $message Message shown to the visitor.
	 */
	private static function reject( WP_Error $errors, $event, $detail, $message ) {
		$errors->add( 'wprbs_' . $event, $message );
		WPRBS_Log::add( $event, $detail );
		return $errors;
	}

	/**
	 * Log every new customer account.
	 *
	 * @param int   $customer_id New customer ID.
	 * @param array $data        Data passed by the hook.
	 */
	public static function log_new_customer( $customer_id, $data = array() ) {
		if ( self::$in_myaccount_registration ) {
			$context = 'my_account';
		} elseif ( defined( 'WOOCOMMERCE_CHECKOUT' ) || did_action( 'woocommerce_checkout_process' ) || did_action( 'woocommerce_store_api_checkout_update_order_from_request' ) ) {
			$context = 'checkout';
		} else {
			$context = 'other';
		}
		$email = is_array( $data ) && isset( $data['user_email'] ) ? $data['user_email'] : '';
		WPRBS_Log::add( 'account_created', sprintf( '%s #%d %s', $context, (int) $customer_id, self::mask_email( $email ) ) );
	}

	/* ================================================================== Card-testing locks (cleared by Unblock). */

	/**
	 * Transient key for a card-testing lock on one billing email.
	 *
	 * @param string $email Billing email.
	 */
	public static function email_lock_key( $email ) {
		return 'wprbs_cardmail_' . md5( strtolower( trim( (string) $email ) ) );
	}

	/**
	 * Clear a card-testing lock and counter for one billing email (dashboard "Unblock").
	 *
	 * @param string $email Billing email.
	 */
	public static function unblock_email( $email ) {
		self::unblock_email_hash( md5( strtolower( trim( (string) $email ) ) ) );
	}

	/**
	 * Clear a card-testing lock by the email's hash (the dashboard only knows the masked address).
	 *
	 * @param string $hash md5 of the lower-case email.
	 */
	public static function unblock_email_hash( $hash ) {
		$hash = strtolower( (string) $hash );
		if ( ! preg_match( '/^[a-f0-9]{32}$/', $hash ) ) {
			return;
		}
		delete_transient( 'wprbs_cardmail_' . $hash );
		WPRBS_Log::counter_clear( 'cardmail:' . $hash );
		$locks = get_option( 'wprbs_email_locks', array() );
		if ( is_array( $locks ) && isset( $locks[ $hash ] ) ) {
			unset( $locks[ $hash ] );
			update_option( 'wprbs_email_locks', $locks, false );
		}
	}

	/**
	 * Billing emails under a card-testing lock right now: hash => masked email. Full addresses are never stored.
	 *
	 * @return array<string,string>
	 */
	public static function locked_emails() {
		$locks = get_option( 'wprbs_email_locks', array() );
		$locks = is_array( $locks ) ? $locks : array();
		$out   = array();
		$dirty = false;
		foreach ( $locks as $hash => $row ) {
			if ( ! is_array( $row ) || empty( $row['until'] ) || (int) $row['until'] < time() || ! get_transient( 'wprbs_cardmail_' . $hash ) ) {
				unset( $locks[ $hash ] );
				$dirty = true;
				continue;
			}
			$out[ $hash ] = (string) $row['masked'];
		}
		if ( $dirty ) {
			update_option( 'wprbs_email_locks', $locks, false );
		}
		return $out;
	}

	/**
	 * Whether a payment method takes payment online (so the minimum total applies).
	 *
	 * @param string $method Payment method ID.
	 */
	public static function is_online_method( $method ) {
		/**
		 * Payment methods that never charge a card, so the minimum order total does not apply to them.
		 *
		 * @since 2.3.0
		 * @param string[] $methods Payment method IDs.
		 */
		$offline = (array) apply_filters( 'wprbs_offline_payment_methods', array( 'bacs', 'cheque', 'cod' ) );
		return '' !== (string) $method && ! in_array( (string) $method, $offline, true );
	}

}
