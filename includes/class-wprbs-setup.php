<?php
/**
 * Setup screen: looks at the store and suggests settings that fit it.
 *
 * Nothing changes until the owner presses "Apply". Bot Shield runs with safe defaults whether or not setup is done.
 *
 * @package BotShield
 */

defined( 'ABSPATH' ) || exit;

/**
 * Setup screen.
 */
final class WPRBS_Setup {

	const OPTION = 'wprbs_setup_state';

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
		add_action( 'admin_post_wprbs_setup_apply', array( __CLASS__, 'handle_apply' ) );
		add_action( 'admin_post_wprbs_setup_dismiss', array( __CLASS__, 'handle_dismiss' ) );
	}

	/**
	 * Saved setup state.
	 *
	 * @return array{done:int,dismissed:int}
	 */
	public static function state() {
		$state = get_option( self::OPTION, array() );
		$state = is_array( $state ) ? $state : array();
		return array(
			'done'      => isset( $state['done'] ) ? (int) $state['done'] : 0,
			'dismissed' => isset( $state['dismissed'] ) ? (int) $state['dismissed'] : 0,
		);
	}

	/**
	 * Update the saved state.
	 *
	 * @param array $changes Keys to change.
	 */
	private static function save_state( array $changes ) {
		update_option( self::OPTION, array_merge( self::state(), $changes ), false );
	}

	/* ------------------------------------------------------------------ Detection. */

	/**
	 * What Bot Shield can see about this store.
	 *
	 * @return array<string,mixed>
	 */
	public static function detect() {
		$server = WPRBS_Protection::server_vars();
		$remote = isset( $server['REMOTE_ADDR'] ) ? $server['REMOTE_ADDR'] : '';
		$cf_hdr = isset( $server['HTTP_CF_CONNECTING_IP'] ) ? $server['HTTP_CF_CONNECTING_IP'] : '';
		/** This filter is documented in includes/class-wprbs-protection.php */
		$cf_ips   = (array) apply_filters( 'wprbs_cloudflare_ips', WPRBS_Protection::CLOUDFLARE_IPS );
		$cf_valid = '' !== $cf_hdr && '' !== $remote && WPRBS_Protection::ip_in_list( $remote, $cf_ips );

		$card_gateways = array();
		if ( function_exists( 'WC' ) && WC()->payment_gateways() ) {
			foreach ( (array) WC()->payment_gateways()->payment_gateways() as $gateway ) {
				if ( $gateway instanceof WC_Payment_Gateway && 'yes' === $gateway->enabled && WPRBS_Protection::is_online_method( $gateway->id ) ) {
					$card_gateways[] = $gateway->get_method_title() ? $gateway->get_method_title() : $gateway->id;
				}
			}
		}

		$captcha = array();
		$known   = array(
			'CAPTCHA 4WP'                 => defined( 'C4WP_PLUGIN_VERSION' ) || class_exists( 'C4WP\\C4WP_Functions' ),
			'reCaptcha for WooCommerce'   => function_exists( 'rcfwc_woo_checkout' ) || defined( 'RCFWC_VERSION' ) || function_exists( 'rcfwc_field_checkout' ),
			'Advanced noCaptcha'          => class_exists( 'ANR' ) || defined( 'ANR_PLUGIN_VERSION' ),
			'Simple Cloudflare Turnstile' => defined( 'CFTURNSTILE_VERSION' ) || function_exists( 'cfturnstile_field' ),
			'hCaptcha'                    => defined( 'HCAPTCHA_VERSION' ),
		);
		foreach ( $known as $name => $active ) {
			if ( $active ) {
				$captcha[] = $name;
			}
		}

		$login_limiters = array_values( array_diff( self::security_plugins(), array( 'Sucuri' ) ) );

		return array(
			'cloudflare'       => '' !== $cf_hdr,
			'cloudflare_valid' => $cf_valid,
			'security'         => self::security_plugins(),
			'login_limiters'   => $login_limiters,
			'captcha'          => $captcha,
			'card_gateways'    => $card_gateways,
			'coupons'          => function_exists( 'wc_coupons_enabled' ) && wc_coupons_enabled(),
			'reviews'          => 'yes' === get_option( 'woocommerce_enable_reviews', 'yes' ),
			'myaccount_reg'    => 'yes' === get_option( 'woocommerce_enable_myaccount_registration' ),
			'core_reg'         => (bool) get_option( 'users_can_register' ),
			'jetpack'          => class_exists( 'Jetpack' ) || defined( 'JETPACK__VERSION' ),
		);
	}

	/**
	 * Security plugins that may already limit logins.
	 *
	 * @return string[]
	 */
	public static function security_plugins() {
		$found = array();
		$known = array(
			'Solid / Kadence Security' => class_exists( 'ITSEC_Core' ),
			'Wordfence'                => defined( 'WORDFENCE_VERSION' ),
			'Sucuri'                   => class_exists( 'Sucuri' ) || defined( 'SUCURISCAN' ),
			'All-In-One Security'      => defined( 'AIO_WP_SECURITY_VERSION' ) || class_exists( 'AIO_WP_Security' ),
			'Limit Login Attempts'     => class_exists( 'LLA_Core' ) || defined( 'LLA_PLUGIN_URL' ),
			'Loginizer'                => defined( 'LOGINIZER_VERSION' ),
			'Defender'                 => class_exists( 'WP_Defender' ) || defined( 'DEFENDER_VERSION' ),
			'Jetpack Protect'          => defined( 'JETPACK_PROTECT_VERSION' ),
		);
		foreach ( $known as $name => $active ) {
			if ( $active ) {
				$found[] = $name;
			}
		}
		return $found;
	}

	/**
	 * Recommended settings for this store: key => array( value, reason ).
	 *
	 * @param array|null $found Detection result (default: detect now).
	 * @return array<string,array{0:mixed,1:string}>
	 */
	public static function recommendations( $found = null ) {
		$d   = null === $found ? self::detect() : $found;
		$rec = array();

		$rec['reg_block_closed']  = array( 1, $d['myaccount_reg'] ? __( 'Blocks direct posts if you ever close registration.', 'wordpromise-bot-shield' ) : __( 'Registration on My Account is off, but bots can still post to it.', 'wordpromise-bot-shield' ) );
		$rec['reg_honeypot']      = array( 1, __( 'Catches form-filling bots without bothering customers.', 'wordpromise-bot-shield' ) );
		$rec['reg_require_token'] = array( 1, __( 'Stops scripts that post straight to the form.', 'wordpromise-bot-shield' ) );

		if ( $d['cloudflare_valid'] ) {
			$rec['ip_source'] = array( 'cloudflare', __( 'This site is behind Cloudflare; without this every visitor looks like a Cloudflare server.', 'wordpromise-bot-shield' ) );
		}

		$rec['reg_block_disposable'] = array( 1, __( 'Throwaway email addresses are a favourite of sign-up bots.', 'wordpromise-bot-shield' ) );
		$rec['report_enabled']       = array( 1, __( 'A short Monday email showing what Bot Shield blocked.', 'wordpromise-bot-shield' ) );
		$rec['admin_alert']          = array( 1, __( 'An email the moment a new administrator appears, the first sign of a break-in.', 'wordpromise-bot-shield' ) );

		/**
		 * Add recommendations (Bot Shield Pro adds its protections).
		 *
		 * @param array $rec   key => array( value, reason[, ticked] ).
		 * @param array $found What detect() found.
		 */
		return (array) apply_filters( 'wprbs_setup_recommendations', $rec, $d );
	}

	/**
	 * Recommendations that differ from the current settings.
	 *
	 * @param array|null $found    Detection result.
	 * @param bool       $optional Include optional suggestions (shown unticked on the setup screen).
	 */
	public static function changes( $found = null, $optional = true ) {
		$out   = array();
		$saved = WPRBS_Settings::all(); // Saved values, also for protections paused without a licence.
		foreach ( self::recommendations( $found ) as $key => $rec ) {
			if ( ! $optional && isset( $rec[2] ) && false === $rec[2] ) {
				continue;
			}
			if ( ! isset( $saved[ $key ] ) || (string) $saved[ $key ] !== (string) $rec[0] ) {
				$out[ $key ] = $rec;
			}
		}
		return $out;
	}

	/* ------------------------------------------------------------------ Screens. */

	/**
	 * Notice after activation, until setup is done or dismissed.
	 */
	public static function notice() {
		if ( ! current_user_can( WPRBS_Admin::CAP ) ) {
			return;
		}
		$state = self::state();
		if ( $state['done'] || $state['dismissed'] ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		// Only on Plugins and the WordPress dashboard: Bot Shield's own screens show it under "Needs your attention".
		if ( $screen && ! in_array( $screen->id, array( 'plugins', 'dashboard' ), true ) ) {
			return;
		}
		$dismiss = wp_nonce_url( admin_url( 'admin-post.php?action=wprbs_setup_dismiss' ), 'wprbs_setup_dismiss' );
		echo '<div class="notice notice-info"><p><strong>' . esc_html__( 'Bot Shield is protecting your store with safe defaults.', 'wordpromise-bot-shield' ) . '</strong> ' . esc_html__( 'Take a minute to check the settings it recommends for this store.', 'wordpromise-bot-shield' ) . '</p><p><a class="button button-primary" href="' . esc_url( WPRBS_Admin::url( 'setup' ) ) . '">' . esc_html__( 'Open setup', 'wordpromise-bot-shield' ) . '</a> <a class="button-link" href="' . esc_url( $dismiss ) . '">' . esc_html__( 'Not now', 'wordpromise-bot-shield' ) . '</a></p></div>';
	}

	/**
	 * Setup tab.
	 */
	public static function render() {
		$d       = self::detect();
		$changes = self::changes( $d );
		$fields  = WPRBS_Settings::fields();
		$ip      = WPRBS_Protection::ip();
		$yes     = __( 'Yes', 'wordpromise-bot-shield' );
		$no      = __( 'No', 'wordpromise-bot-shield' );

		echo '<div class="wbs-panel"><div class="wbs-panel-head"><h2>' . esc_html__( 'What Bot Shield found', 'wordpromise-bot-shield' ) . '</h2></div><ul class="wbs-checks wbs-found">';
		$found = array(
			__( 'Card payments', 'wordpromise-bot-shield' ) => $d['card_gateways'] ? implode( ', ', $d['card_gateways'] ) : __( 'None enabled', 'wordpromise-bot-shield' ),
			__( 'Coupons', 'wordpromise-bot-shield' ) => $d['coupons'] ? $yes : $no,
			__( 'Product reviews', 'wordpromise-bot-shield' ) => $d['reviews'] ? $yes : $no,
			__( 'Registration on My Account', 'wordpromise-bot-shield' ) => $d['myaccount_reg'] ? $yes : $no,
			__( 'Cloudflare', 'wordpromise-bot-shield' ) => $d['cloudflare'] ? ( $d['cloudflare_valid'] ? __( 'Yes, verified', 'wordpromise-bot-shield' ) : __( 'Header seen, but the request did not come from a Cloudflare address (a host proxy sits in between). Leave the IP source as it is.', 'wordpromise-bot-shield' ) ) : $no,
			__( 'Security plugins', 'wordpromise-bot-shield' ) => $d['security'] ? implode( ', ', $d['security'] ) : __( 'None', 'wordpromise-bot-shield' ),
			__( 'CAPTCHA plugins', 'wordpromise-bot-shield' ) => $d['captcha'] ? implode( ', ', $d['captcha'] ) . ' · ' . __( 'keep it; Bot Shield works alongside', 'wordpromise-bot-shield' ) : __( 'None', 'wordpromise-bot-shield' ),
			__( 'Your IP address', 'wordpromise-bot-shield' ) => $ip,
		);
		foreach ( $found as $label => $value ) {
			printf( '<li class="is-neutral"><div><strong>%s</strong><span>%s</span></div></li>', esc_html( $label ), esc_html( $value ) );
		}
		echo '</ul></div>';

		echo '<div class="wbs-panel"><div class="wbs-panel-head"><h2>' . esc_html__( 'Recommended settings', 'wordpromise-bot-shield' ) . '</h2></div>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'wprbs_setup_apply' );
		echo '<input type="hidden" name="action" value="wprbs_setup_apply" />';
		if ( ! $changes ) {
			echo '<p class="wbs-empty">' . esc_html__( 'Your settings already match the recommendations for this store.', 'wordpromise-bot-shield' ) . '</p>';
		} else {
			echo '<table class="widefat striped wbs-setup"><thead><tr><th class="check-column"></th><th>' . esc_html__( 'Setting', 'wordpromise-bot-shield' ) . '</th><th>' . esc_html__( 'Now', 'wordpromise-bot-shield' ) . '</th><th>' . esc_html__( 'Recommended', 'wordpromise-bot-shield' ) . '</th><th>' . esc_html__( 'Why', 'wordpromise-bot-shield' ) . '</th></tr></thead><tbody>';
			foreach ( $changes as $key => $rec ) {
				printf(
					'<tr><th class="check-column"><input type="checkbox" name="wprbs_apply[]" value="%1$s" id="wprbs_apply_%1$s" %6$s /></th><td><label for="wprbs_apply_%1$s">%2$s</label></td><td>%3$s</td><td><strong>%4$s</strong></td><td>%5$s</td></tr>',
					esc_attr( $key ),
					esc_html( isset( $fields[ $key ]['label'] ) ? $fields[ $key ]['label'] : $key ),
					esc_html( self::show_value( $key, WPRBS_Settings::get( $key ) ) ),
					esc_html( self::show_value( $key, $rec[0] ) ),
					esc_html( $rec[1] ),
					isset( $rec[2] ) && false === $rec[2] ? '' : 'checked'
				);
			}
			echo '</tbody></table>';
		}
		$listed = WPRBS_Protection::is_allowlisted( $ip );
		if ( $ip && ! $listed ) {
			/* translators: %s: IP address */
			echo '<p><label><input type="checkbox" name="wprbs_allow_me" value="1" /> ' . esc_html( sprintf( __( 'Add my IP address (%s) to the allowlist, so I can never lock myself out. Only do this on a fixed office or home connection.', 'wordpromise-bot-shield' ), $ip ) ) . '</label></p>';
		}
		echo '<p>';
		submit_button( $changes ? __( 'Apply selected', 'wordpromise-bot-shield' ) : __( 'Finish setup', 'wordpromise-bot-shield' ), 'primary', 'submit', false );
		echo ' <a class="button" href="' . esc_url( WPRBS_Admin::url( 'registration' ) ) . '">' . esc_html__( 'Review all settings instead', 'wordpromise-bot-shield' ) . '</a></p>';
		echo '</form></div>';
	}

	/**
	 * Display a setting value.
	 *
	 * @param string $key   Setting key.
	 * @param mixed  $value Value.
	 */
	private static function show_value( $key, $value ) {
		$field = WPRBS_Settings::fields()[ $key ];
		if ( 'bool' === $field['type'] ) {
			return $value ? __( 'On', 'wordpromise-bot-shield' ) : __( 'Off', 'wordpromise-bot-shield' );
		}
		if ( 'select' === $field['type'] && isset( $field['options'][ $value ] ) ) {
			return $field['options'][ $value ];
		}
		return (string) $value;
	}

	/**
	 * Apply the ticked recommendations.
	 */
	public static function handle_apply() {
		if ( ! current_user_can( WPRBS_Admin::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'wordpromise-bot-shield' ), 403 );
		}
		check_admin_referer( 'wprbs_setup_apply' );
		$picked   = isset( $_POST['wprbs_apply'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['wprbs_apply'] ) ) : array();
		$allow_me = ! empty( $_POST['wprbs_allow_me'] );

		$recs     = self::recommendations();
		$settings = WPRBS_Settings::all();
		foreach ( $picked as $key ) {
			if ( isset( $recs[ $key ] ) ) {
				$settings[ $key ] = $recs[ $key ][0];
			}
		}
		$ip = WPRBS_Protection::ip();
		if ( $allow_me && $ip && ! WPRBS_Protection::is_allowlisted( $ip ) ) {
			$settings['ip_allowlist'] = trim( (string) $settings['ip_allowlist'] . "\n" . $ip . ' # ' . wp_get_current_user()->user_login . ', setup ' . gmdate( 'Y-m-d' ) );
		}
		update_option( WPRBS_Settings::OPTION, $settings );
		WPRBS_Settings::flush();
		self::save_state( array( 'done' => time() ) );
		WPRBS_Admin::redirect_with_notice( WPRBS_Admin::url( 'dashboard' ), 'setup_done' );
		exit;
	}

	/**
	 * "Not now" on the notice.
	 */
	public static function handle_dismiss() {
		if ( ! current_user_can( WPRBS_Admin::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'wordpromise-bot-shield' ), 403 );
		}
		check_admin_referer( 'wprbs_setup_dismiss' );
		self::save_state( array( 'dismissed' => time() ) );
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
		exit;
	}
}
