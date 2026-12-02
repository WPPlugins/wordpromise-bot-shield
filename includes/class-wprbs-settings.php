<?php
/**
 * Settings schema, defaults and sanitising. All settings live in one option: wprbs_settings.
 *
 * @package BotShield
 */

defined( 'ABSPATH' ) || exit;

/**
 * Settings schema, defaults and sanitising.
 */
final class WPRBS_Settings {

	const OPTION = 'wprbs_settings';
	const GROUP  = 'wprbs_settings_group';

	/**
	 * Cached settings for this request.
	 *
	 * @var array|null
	 */
	private static $cache = null;

	/**
	 * Field schema. tab = admin tab, section = heading on that tab.
	 *
	 * @return array
	 */
	public static function fields() {
		$fields = array(
			// ---------------------------------------------------------------- Registration.
			'reg_block_closed'        => array(
				'tab'     => 'registration',
				'section' => __( 'Account registration (My Account page and wp-login.php)', 'wordpromise-bot-shield' ),
				'type'    => 'bool',
				'default' => 1,
				'label'   => __( 'Lock the registration route when registration is switched off', 'wordpromise-bot-shield' ),
				'desc'    => __( 'When "Allow customers to create an account on the My Account page" is off, WooCommerce still accepts registration requests sent straight to its form handler. This is how the bots created accounts. This setting rejects them. Accounts created at checkout are not affected.', 'wordpromise-bot-shield' ),
			),
			'reg_honeypot'            => array(
				'tab'     => 'registration',
				'type'    => 'bool',
				'default' => 1,
				'label'   => __( 'Honeypot field', 'wordpromise-bot-shield' ),
				'desc'    => __( 'Adds a hidden field that people never see. Bots that fill it in are rejected.', 'wordpromise-bot-shield' ),
			),
			'reg_require_token'       => array(
				'tab'     => 'registration',
				'type'    => 'bool',
				'default' => 1,
				'label'   => __( 'Require a signed form token', 'wordpromise-bot-shield' ),
				'desc'    => __( 'Rejects registrations from bots that post without loading the form. Turn this off if you use a custom registration form that does not run the standard WooCommerce or WordPress form hooks.', 'wordpromise-bot-shield' ),
			),
			'reg_min_seconds'         => array(
				'tab'     => 'registration',
				'type'    => 'int',
				'default' => 3,
				'min'     => 0,
				'max'     => 60,
				'label'   => __( 'Minimum seconds to fill in the form', 'wordpromise-bot-shield' ),
				'desc'    => __( 'Submissions faster than this are treated as bots. Set to 0 to turn this check off.', 'wordpromise-bot-shield' ),
			),
			'reg_rate_limit'          => array(
				'tab'     => 'registration',
				'type'    => 'int',
				'default' => 3,
				'min'     => 0,
				'max'     => 100,
				'label'   => __( 'Maximum registration attempts per IP', 'wordpromise-bot-shield' ),
				'desc'    => __( 'Set to 0 for no limit.', 'wordpromise-bot-shield' ),
			),
			'reg_rate_window'         => array(
				'tab'     => 'registration',
				'type'    => 'int',
				'default' => 60,
				'min'     => 1,
				'max'     => 1440,
				'label'   => __( '… within (minutes)', 'wordpromise-bot-shield' ),
			),
			'reg_block_disposable'    => array(
				'tab'     => 'registration',
				'section' => __( 'Email addresses', 'wordpromise-bot-shield' ),
				'type'    => 'bool',
				'default' => 1,
				'label'   => __( 'Block disposable and SMS-gateway email addresses', 'wordpromise-bot-shield' ),
				'desc'    => __( 'Uses a built-in list of throwaway inbox services and mobile carrier email-to-text gateways such as vtext.com and tmomail.net. Bots use those gateways to flood people\'s phones with "new account" emails.', 'wordpromise-bot-shield' ),
			),
			'reg_blocked_domains'     => array(
				'tab'     => 'registration',
				'type'    => 'textarea',
				'default' => '',
				'label'   => __( 'Extra blocked email domains', 'wordpromise-bot-shield' ),
				'desc'    => __( 'One per line, for example example.com. Subdomains are blocked too.', 'wordpromise-bot-shield' ),
			),
			'reg_email_checkout'      => array(
				'tab'     => 'registration',
				'type'    => 'bool',
				'default' => 0,
				'label'   => __( 'Also check email domains when an account is created at checkout', 'wordpromise-bot-shield' ),
				'desc'    => __( 'Off by default so that checkout is never interrupted. When on, a shopper who ticks "Create an account" with a blocked email domain sees an error at checkout.', 'wordpromise-bot-shield' ),
			),

			// ---------------------------------------------------------------- General.
			'ip_source'               => array(
				'tab'     => 'general',
				'section' => __( 'Visitor IP address', 'wordpromise-bot-shield' ),
				'type'    => 'select',
				'default' => 'remote_addr',
				'options' => array(
					'remote_addr' => __( 'Server address (REMOTE_ADDR), the safest choice', 'wordpromise-bot-shield' ),
					'cloudflare'  => __( 'Cloudflare header (CF-Connecting-IP, verified)', 'wordpromise-bot-shield' ),
					'xff'         => __( 'X-Forwarded-For (trusted proxies only)', 'wordpromise-bot-shield' ),
				),
				'label'   => __( 'Read the visitor IP from', 'wordpromise-bot-shield' ),
				'desc'    => __( 'Compare the values shown above with your own IP address. A header is only believed when the request really came through Cloudflare or one of your trusted proxies, so visitors cannot fake their IP by sending the header themselves.', 'wordpromise-bot-shield' ),
			),
			'trusted_proxies'         => array(
				'tab'     => 'general',
				'type'    => 'textarea',
				'default' => '',
				'label'   => __( 'Trusted proxies', 'wordpromise-bot-shield' ),
				'desc'    => __( 'Only needed if your host puts its own load balancer or proxy in front of WordPress on a public IP address. One IP or CIDR range per line. Private addresses (10.x, 172.16–31.x, 192.168.x) are already trusted. Leave this empty unless the check above tells you otherwise.', 'wordpromise-bot-shield' ),
			),
			'ip_allowlist'            => array(
				'tab'     => 'general',
				'section' => __( 'IP lists', 'wordpromise-bot-shield' ),
				'type'    => 'textarea',
				'default' => '',
				'label'   => __( 'Allowlist: never block these IPs', 'wordpromise-bot-shield' ),
				'desc'    => __( 'One IP or CIDR range per line, for example 203.0.113.7 or 203.0.113.0/24. Add your office or shop IP addresses here.', 'wordpromise-bot-shield' ),
			),
			'ip_blocklist'            => array(
				'tab'     => 'general',
				'type'    => 'textarea',
				'default' => '',
				'label'   => __( 'Blocklist: block registration, checkout and login from these IPs', 'wordpromise-bot-shield' ),
				'desc'    => __( 'One IP or CIDR range per line. Visitors can still browse the store.', 'wordpromise-bot-shield' ),
			),
			'log_enabled'             => array(
				'tab'     => 'general',
				'section' => __( 'Activity log', 'wordpromise-bot-shield' ),
				'type'    => 'bool',
				'default' => 1,
				'label'   => __( 'Record blocked attempts and new customer accounts', 'wordpromise-bot-shield' ),
				'desc'    => __( 'Stored in the plugin\'s own database table. Email addresses are masked, for example j***@example.com.', 'wordpromise-bot-shield' ),
			),
			'log_days'                => array(
				'tab'     => 'general',
				'type'    => 'int',
				'default' => 30,
				'min'     => 1,
				'max'     => 365,
				'label'   => __( 'Keep log entries for (days)', 'wordpromise-bot-shield' ),
			),
			'report_enabled'          => array(
				'tab'     => 'general',
				'section' => __( 'Weekly report', 'wordpromise-bot-shield' ),
				'type'    => 'bool',
				'default' => 1,
				'label'   => __( 'Email me a weekly report every Monday', 'wordpromise-bot-shield' ),
				'desc'    => __( 'What Bot Shield blocked in the last 7 days, new customer accounts and failed payments.', 'wordpromise-bot-shield' ),
			),
			'report_email'            => array(
				'tab'     => 'general',
				'type'    => 'email',
				'default' => '',
				'label'   => __( 'Send the weekly report to', 'wordpromise-bot-shield' ),
				'desc'    => __( 'Leave this empty to use the alert email address, or else the site admin email.', 'wordpromise-bot-shield' ),
			),
			'compat_email'            => array(
				'tab'     => 'general',
				'type'    => 'bool',
				'default' => 1,
				'label'   => __( 'Email me when WordPress, WooCommerce or PHP changes to a version Bot Shield has not been tested with', 'wordpromise-bot-shield' ),
				'desc'    => __( 'Checked after every update (including automatic ones) and once a day. One email per change. The same warning always appears in the admin area.', 'wordpromise-bot-shield' ),
			),
			'alert_email'             => array(
				'tab'     => 'general',
				'type'    => 'email',
				'default' => '',
				'label'   => __( 'Alert email address', 'wordpromise-bot-shield' ),
				'desc'    => __( 'Leave this empty to use the site admin email.', 'wordpromise-bot-shield' ),
			),
			'admin_alert'             => array(
				'tab'     => 'general',
				'section' => __( 'Administrator accounts', 'wordpromise-bot-shield' ),
				'type'    => 'bool',
				'default' => 1,
				'label'   => __( 'Email me when a new administrator account appears', 'wordpromise-bot-shield' ),
				'desc'    => __( 'Attackers who get in usually create a hidden administrator first. Sent at once, to the alert email address or the site admin email.', 'wordpromise-bot-shield' ),
			),
		);
		/**
		 * Add settings fields (Bot Shield Pro adds its protections here).
		 *
		 * @param array $fields key => schema.
		 */
		return (array) apply_filters( 'wprbs_settings_fields', $fields );
	}

	/**
	 * Default value of every setting.
	 */
	public static function defaults() {
		$out = array();
		foreach ( self::fields() as $key => $field ) {
			$out[ $key ] = $field['default'];
		}
		return $out;
	}

	/**
	 * All settings, saved values merged over the defaults (cached per request).
	 */
	public static function all() {
		if ( null === self::$cache ) {
			$saved       = get_option( self::OPTION, array() );
			self::$cache = wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
		}
		return self::$cache;
	}

	/**
	 * One setting value.
	 *
	 * @param string $key Setting or counter key.
	 */
	public static function get( $key ) {
		$all = self::all();
		$val = isset( $all[ $key ] ) ? $all[ $key ] : null;
		/**
		 * Filter one setting value as Bot Shield reads it.
		 *
		 * @param mixed  $val Value.
		 * @param string $key Setting key.
		 */
		return apply_filters( 'wprbs_setting', $val, $key );
	}

	/**
	 * Forget the cached settings so the next read comes from the database.
	 */
	public static function flush() {
		self::$cache = null;
	}

	/**
	 * Country list setting as upper-case codes.
	 *
	 * @param string $key Setting key.
	 * @return string[]
	 */
	public static function countries( $key ) {
		return array_values( array_filter( explode( ',', strtoupper( (string) self::get( $key ) ) ) ) );
	}

	/**
	 * Textarea setting as a clean list (lower-case, no blanks, # comments removed).
	 *
	 * @param string $key Setting key.
	 * @return string[]
	 */
	public static function lines( $key ) {
		$out = array();
		foreach ( preg_split( '/[\r\n,]+/', (string) self::get( $key ) ) as $line ) {
			$line = strtolower( trim( preg_replace( '/#.*$/', '', $line ) ) );
			if ( '' !== $line ) {
				$out[] = $line;
			}
		}
		return $out;
	}

	/**
	 * Sanitise a save. A tab's form only posts that tab's fields, so other tabs keep their saved values.
	 * WordPress may call this a second time with the already-clean array (first save), so that case is handled.
	 *
	 * @param mixed $input Raw input.
	 * @return array
	 */
	public static function sanitize( $input ) {
		self::flush();
		$out = self::all();
		if ( ! is_array( $input ) ) {
			return $out;
		}
		$tab = isset( $input['_tab'] ) ? sanitize_key( $input['_tab'] ) : '';

		foreach ( self::fields() as $key => $field ) {
			/**
			 * Keep the saved value of a setting instead of saving the form's (for settings shown read-only).
			 *
			 * @param bool   $keep False.
			 * @param string $key  Setting key.
			 */
			if ( apply_filters( 'wprbs_keep_saved_setting', false, $key ) ) {
				continue;
			}
			if ( '' !== $tab ) {
				if ( $field['tab'] !== $tab ) {
					continue;
				}
			} elseif ( ! array_key_exists( $key, $input ) ) {
				continue;
			}
			$value = isset( $input[ $key ] ) ? $input[ $key ] : null;

			switch ( $field['type'] ) {
				case 'bool':
					$out[ $key ] = empty( $value ) ? 0 : 1;
					break;
				case 'int':
					$out[ $key ] = min( max( (int) $value, (int) $field['min'] ), (int) $field['max'] );
					break;
				case 'email':
					$out[ $key ] = sanitize_email( (string) $value );
					break;
				case 'decimal':
					$out[ $key ] = max( (float) $field['min'], round( (float) str_replace( ',', '.', (string) $value ), 2 ) );
					break;
				case 'select':
					$out[ $key ] = isset( $field['options'][ $value ] ) ? $value : $field['default'];
					break;
				case 'textarea':
					$out[ $key ] = sanitize_textarea_field( (string) $value );
					break;
				case 'countries':
					$known = function_exists( 'WC' ) && WC()->countries ? WC()->countries->get_countries() : array();
					$codes = array();
					foreach ( is_array( $value ) ? $value : preg_split( '/[\s,]+/', (string) $value ) as $code ) {
						$code = strtoupper( sanitize_text_field( (string) $code ) );
						if ( '' !== $code && ( ! $known || isset( $known[ $code ] ) ) ) {
							$codes[ $code ] = $code;
						}
					}
					$out[ $key ] = implode( ',', $codes );
					break;
				default:
					$out[ $key ] = sanitize_text_field( (string) $value );
			}
		}
		return $out;
	}
}

add_action( 'update_option_' . WPRBS_Settings::OPTION, array( 'WPRBS_Settings', 'flush' ) );
add_action( 'add_option_' . WPRBS_Settings::OPTION, array( 'WPRBS_Settings', 'flush' ) );
