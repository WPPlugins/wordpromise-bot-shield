<?php
/**
 * Version compatibility checker.
 *
 * Compares the running PHP, WordPress and WooCommerce versions with the versions Bot Shield needs and the
 * versions it has been tested with. Any mismatch is shown straight away: an admin notice on every admin screen,
 * a line under the plugin on the Plugins screen, and a Compatibility panel on the Bot Shield dashboard. The check
 * re-runs whenever a version changes (including automatic updates), and once a day, and can email the store
 * owner the first time a new mismatch appears.
 *
 * @package BotShield
 */

defined( 'ABSPATH' ) || exit;

/**
 * Version compatibility checker.
 */
final class WPRBS_Compat {

	/** Minimum versions. Below these, Bot Shield may not work. */
	const MIN = array(
		'php' => '7.4',
		'wp'  => '6.5',
		'wc'  => '8.0',
	);

	/**
	 * Newest versions Bot Shield has been tested with (major.minor). Newer versions are usually fine, but have
	 * not been checked yet. Update these with each release after testing.
	 */
	const TESTED = array(
		'php' => '8.4',
		'wp'  => '7.1',
		'wc'  => '11.3',
	);

	const STATE_OPTION    = 'wprbs_compat_state';
	const VERIFIED_OPTION = 'wprbs_compat_verified';
	const DISMISS_META    = 'wprbs_compat_dismissed';

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'maybe_refresh' ) );
		add_action( 'upgrader_process_complete', array( __CLASS__, 'after_update' ), 99 );
		add_action( 'wprbs_daily_purge', array( __CLASS__, 'refresh' ) );
		add_action( 'admin_notices', array( __CLASS__, 'admin_notice' ) );
		add_action( 'network_admin_notices', array( __CLASS__, 'admin_notice' ) );
		add_action( 'after_plugin_row_' . plugin_basename( WPRBS_FILE ), array( __CLASS__, 'plugin_row' ), 10, 0 );
		add_action( 'admin_post_wprbs_compat', array( __CLASS__, 'handle_action' ) );
	}

	/* ------------------------------------------------------------------ Checking. */

	/**
	 * Human-readable event labels.
	 */
	public static function labels() {
		return array(
			'php' => 'PHP',
			'wp'  => 'WordPress',
			'wc'  => 'WooCommerce',
		);
	}

	/**
	 * Installed versions (filterable so the checker itself can be tested).
	 */
	public static function environment() {
		$env = array(
			'php' => PHP_VERSION,
			'wp'  => get_bloginfo( 'version' ),
			'wc'  => defined( 'WC_VERSION' ) ? WC_VERSION : '',
		);
		/**
		 * Filters the PHP, WordPress and WooCommerce versions the compatibility checker sees.
		 *
		 * @since 2.2.0
		 * @param array $env Keys php, wp and wc => version strings.
		 */
		return (array) apply_filters( 'wprbs_compat_environment', $env );
	}

	/**
	 * "11.2.0-beta.1" → "11.2".
	 *
	 * @param string $version Version string.
	 */
	public static function major_minor( $version ) {
		if ( ! preg_match( '/^(\d+)(?:\.(\d+))?/', (string) $version, $m ) ) {
			return '';
		}
		return $m[1] . '.' . ( isset( $m[2] ) ? $m[2] : '0' );
	}

	/**
	 * Fingerprint of the versions in play; any change triggers a fresh check.
	 *
	 * @param array $env Installed versions.
	 */
	public static function fingerprint( array $env ) {
		return md5( wp_json_encode( array( $env, WPRBS_VERSION, self::MIN, self::TESTED ) ) );
	}

	/**
	 * Compare the environment with the requirements.
	 *
	 * @param array $env Installed versions.
	 * @return array[] Each: key, level (error|warning), installed, min, tested, message.
	 */
	public static function evaluate( array $env ) {
		$issues = array();
		foreach ( self::labels() as $key => $label ) {
			$installed = isset( $env[ $key ] ) ? (string) $env[ $key ] : '';
			if ( '' === $installed ) {
				continue; // WooCommerce missing is reported by the main plugin file.
			}
			$mm = self::major_minor( $installed );
			if ( version_compare( $mm, self::MIN[ $key ], '<' ) ) {
				$issues[] = array(
					'key'       => $key,
					'level'     => 'error',
					'installed' => $installed,
					/* translators: 1: software name, 2: installed version, 3: minimum version */
					'message'   => sprintf( __( '%1$s %2$s is older than Bot Shield needs (%3$s or later). Some protections may not work. Update %1$s.', 'wordpromise-bot-shield' ), $label, $installed, self::MIN[ $key ] ),
				);
			} elseif ( version_compare( $mm, self::TESTED[ $key ], '>' ) ) {
				$issues[] = array(
					'key'       => $key,
					'level'     => 'warning',
					'installed' => $installed,
					/* translators: 1: software name, 2: installed version, 3: tested-up-to version */
					'message'   => sprintf( __( '%1$s %2$s has not been tested with Bot Shield yet (tested up to %3$s). Protections are still running.', 'wordpromise-bot-shield' ), $label, $installed, self::TESTED[ $key ] ),
				);
			}
		}
		return $issues;
	}

	/**
	 * Current state, re-checking first if any version has changed since the last check.
	 */
	public static function state() {
		$env   = self::environment();
		$state = get_option( self::STATE_OPTION );
		if ( ! is_array( $state ) || ! isset( $state['fp'] ) || self::fingerprint( $env ) !== $state['fp'] ) {
			$state = self::refresh();
		}
		return $state;
	}

	/**
	 * Re-check on admin page loads when versions changed.
	 */
	public static function maybe_refresh() {
		self::state();
	}

	/**
	 * Run the check now, store the result and email about new mismatches.
	 */
	public static function refresh() {
		$env   = self::environment();
		$fp    = self::fingerprint( $env );
		$prev  = get_option( self::STATE_OPTION );
		$state = array(
			'fp'      => $fp,
			'env'     => $env,
			'issues'  => self::evaluate( $env ),
			'checked' => time(),
			'emailed' => is_array( $prev ) && isset( $prev['emailed'] ) ? $prev['emailed'] : '',
		);
		if ( $state['issues'] && $state['emailed'] !== $fp && ! self::is_verified( $state ) ) {
			if ( self::send_email( $state ) ) {
				$state['emailed'] = $fp;
			}
		}
		update_option( self::STATE_OPTION, $state, false );
		return $state;
	}

	/**
	 * After plugin/core updates (manual or automatic) re-check straight away.
	 */
	public static function after_update() {
		self::refresh();
	}

	/**
	 * Warnings the owner has confirmed after testing on this site. Errors can never be verified away.
	 *
	 * @param array $state Stored check result.
	 */
	public static function is_verified( array $state ) {
		return get_option( self::VERIFIED_OPTION ) === $state['fp'];
	}

	/**
	 * Issues that should be shown: all errors, plus warnings unless verified.
	 *
	 * @param array $state Stored check result.
	 */
	public static function visible_issues( array $state ) {
		$verified = self::is_verified( $state );
		return array_values(
			array_filter(
				$state['issues'],
				function ( $issue ) use ( $verified ) {
					return 'error' === $issue['level'] || ! $verified;
				}
			)
		);
	}

	/**
	 * Whether any issue is an error.
	 *
	 * @param array $issues Issues found.
	 */
	public static function has_errors( array $issues ) {
		foreach ( $issues as $issue ) {
			if ( 'error' === $issue['level'] ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Email the store owner about a new mismatch.
	 *
	 * @param array $state Stored check result.
	 */
	private static function send_email( array $state ) {
		if ( ! WPRBS_Settings::get( 'compat_email' ) ) {
			return false;
		}
		$to    = WPRBS_Settings::get( 'alert_email' );
		$to    = is_email( $to ) ? $to : get_option( 'admin_email' );
		$site  = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$lines = array();
		foreach ( $state['issues'] as $issue ) {
			$lines[] = '- ' . $issue['message'];
		}
		/* translators: %s: site name */
		$subject = sprintf( __( '[%s] Bot Shield: version compatibility check', 'wordpromise-bot-shield' ), $site );
		$body    = __( 'WordPromise Bot Shield found a version it needs you to look at:', 'wordpromise-bot-shield' ) . "\n\n" . implode( "\n", $lines ) . "\n\n"
			. __( 'Details and next steps:', 'wordpromise-bot-shield' ) . "\n" . self::dashboard_url() . "\n";
		return (bool) wp_mail( $to, $subject, $body );
	}

	/* ------------------------------------------------------------------ Display. */

	/**
	 * Bot Shield dashboard URL, scrolled to the compatibility panel.
	 */
	public static function dashboard_url() {
		return admin_url( 'admin.php?page=' . WPRBS_Admin::SLUG . '&tab=dashboard#wbs-compat' );
	}

	/**
	 * Nonce-protected URL for a compatibility action.
	 *
	 * @param string $action Action name.
	 */
	private static function action_url( $action ) {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action' => 'wprbs_compat',
					'do'     => $action,
				),
				admin_url( 'admin-post.php' )
			),
			'wprbs_compat_' . $action
		);
	}

	/**
	 * Whether the current user should see compatibility alerts.
	 */
	private static function can_see() {
		return current_user_can( 'manage_woocommerce' ) || current_user_can( 'activate_plugins' );
	}

	/**
	 * Notice on every admin screen. Errors always show; warnings can be dismissed per user until versions change.
	 */
	public static function admin_notice() {
		if ( ! self::can_see() ) {
			return;
		}
		$state  = self::state();
		$issues = self::visible_issues( $state );
		if ( ! $issues ) {
			return;
		}
		$errors = self::has_errors( $issues );
		if ( ! $errors && get_user_meta( get_current_user_id(), self::DISMISS_META, true ) === $state['fp'] ) {
			return;
		}
		$screen  = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$on_page = $screen && false !== strpos( (string) $screen->id, WPRBS_Admin::SLUG );

		echo '<div class="notice ' . ( $errors ? 'notice-error' : 'notice-warning' ) . ' wbs-compat-notice"><p><strong>' . esc_html__( 'WordPromise Bot Shield: version check', 'wordpromise-bot-shield' ) . '</strong></p><ul style="list-style:disc;margin-left:20px">';
		foreach ( $issues as $issue ) {
			echo '<li>' . esc_html( $issue['message'] ) . '</li>';
		}
		echo '</ul><p>';
		if ( ! $on_page ) {
			echo '<a class="button button-primary" href="' . esc_url( self::dashboard_url() ) . '">' . esc_html__( 'Review compatibility', 'wordpromise-bot-shield' ) . '</a> ';
		}
		if ( ! $errors ) {
			echo '<a class="button" href="' . esc_url( self::action_url( 'verify' ) ) . '">' . esc_html__( 'I have tested it on this site', 'wordpromise-bot-shield' ) . '</a> ';
			echo '<a class="button-link" style="margin-left:6px" href="' . esc_url( self::action_url( 'dismiss' ) ) . '">' . esc_html__( 'Hide this notice', 'wordpromise-bot-shield' ) . '</a>';
		}
		echo '</p></div>';
	}

	/**
	 * Line under the plugin on the Plugins screen.
	 */
	public static function plugin_row() {
		if ( ! self::can_see() ) {
			return;
		}
		$issues = self::visible_issues( self::state() );
		if ( ! $issues ) {
			return;
		}
		global $wp_list_table;
		$errors = self::has_errors( $issues );
		$cols   = ( $wp_list_table && method_exists( $wp_list_table, 'get_column_count' ) ) ? $wp_list_table->get_column_count() : 4;
		$msgs   = implode( ' ', wp_list_pluck( $issues, 'message' ) );
		printf(
			'<tr class="plugin-update-tr active wbs-compat-row"><td colspan="%d" class="plugin-update colspanchange"><div class="notice inline %s notice-alt" style="margin:5px 20px 15px 40px"><p>%s <a href="%s">%s</a></p></div></td></tr>',
			(int) $cols,
			$errors ? 'notice-error' : 'notice-warning',
			esc_html( $msgs ),
			esc_url( self::dashboard_url() ),
			esc_html__( 'Review compatibility', 'wordpromise-bot-shield' )
		);
	}

	/**
	 * Dashboard panel: one row per component.
	 */
	public static function render_panel() {
		$state    = self::state();
		$verified = self::is_verified( $state );
		$by_key   = array();
		foreach ( $state['issues'] as $issue ) {
			$by_key[ $issue['key'] ] = $issue;
		}
		echo '<div class="wbs-panel" id="wbs-compat"><div class="wbs-panel-head"><h2>' . esc_html__( 'Version compatibility', 'wordpromise-bot-shield' ) . '</h2>';
		/* translators: %s: time ago */
		echo '<span class="wbs-muted-text">' . esc_html( sprintf( __( 'Checked %s ago', 'wordpromise-bot-shield' ), human_time_diff( (int) $state['checked'] ) ) ) . ' · <a href="' . esc_url( self::action_url( 'recheck' ) ) . '">' . esc_html__( 'Check now', 'wordpromise-bot-shield' ) . '</a></span></div>';
		echo '<table class="wbs-table"><thead><tr><th>' . esc_html__( 'Software', 'wordpromise-bot-shield' ) . '</th><th>' . esc_html__( 'Installed', 'wordpromise-bot-shield' ) . '</th><th>' . esc_html__( 'Needs', 'wordpromise-bot-shield' ) . '</th><th>' . esc_html__( 'Tested up to', 'wordpromise-bot-shield' ) . '</th><th>' . esc_html__( 'Status', 'wordpromise-bot-shield' ) . '</th></tr></thead><tbody>';
		foreach ( self::labels() as $key => $label ) {
			$installed = isset( $state['env'][ $key ] ) ? (string) $state['env'][ $key ] : '';
			if ( '' === $installed ) {
				$status = '<span class="wbs-off">' . esc_html__( 'Not active', 'wordpromise-bot-shield' ) . '</span>';
			} elseif ( isset( $by_key[ $key ] ) && 'error' === $by_key[ $key ]['level'] ) {
				$status = '<span class="wbs-bad">' . esc_html__( 'Too old', 'wordpromise-bot-shield' ) . '</span>';
			} elseif ( isset( $by_key[ $key ] ) ) {
				$status = $verified ? '<span class="wbs-on">' . esc_html__( 'Checked on this site', 'wordpromise-bot-shield' ) . '</span>' : '<span class="wbs-warn">' . esc_html__( 'Not yet tested', 'wordpromise-bot-shield' ) . '</span>';
			} else {
				$status = '<span class="wbs-on">' . esc_html__( 'Compatible', 'wordpromise-bot-shield' ) . '</span>';
			}
			printf(
				'<tr><td><strong>%s</strong></td><td><code>%s</code></td><td>%s+</td><td>%s</td><td>%s</td></tr>',
				esc_html( $label ),
				esc_html( '' !== $installed ? $installed : '–' ),
				esc_html( self::MIN[ $key ] ),
				esc_html( self::TESTED[ $key ] . '.x' ),
				wp_kses( $status, WPRBS_Admin::allowed_html() )
			);
		}
		echo '</tbody></table>';
		$issues = self::visible_issues( $state );
		if ( $issues ) {
			echo '<div class="wbs-compat-help">';
			foreach ( $issues as $issue ) {
				echo '<p>' . esc_html( $issue['message'] ) . '</p>';
			}
			if ( ! self::has_errors( $issues ) ) {
				echo '<p>' . esc_html__( 'What to do: on a staging copy (or at a quiet time), try a sign-up, a guest checkout, a checkout that creates an account, a coupon and a login. If they all work, confirm below; the alert then stays hidden until a version changes again.', 'wordpromise-bot-shield' ) . '</p>';
				echo '<p><a class="button" href="' . esc_url( self::action_url( 'verify' ) ) . '">' . esc_html__( 'I have tested it on this site', 'wordpromise-bot-shield' ) . '</a></p>';
			}
			echo '</div>';
		} elseif ( $verified && $state['issues'] ) {
			echo '<p class="description">' . esc_html__( 'You confirmed these versions work on this site. The alert will come back if any version changes.', 'wordpromise-bot-shield' ) . ' <a href="' . esc_url( self::action_url( 'unverify' ) ) . '">' . esc_html__( 'Undo', 'wordpromise-bot-shield' ) . '</a></p>';
		} else {
			echo '<p class="description">' . esc_html__( 'Everything is within the versions Bot Shield has been tested with. This is checked again automatically whenever WordPress, WooCommerce or PHP is updated.', 'wordpromise-bot-shield' ) . '</p>';
		}
		echo '</div>';
	}

	/**
	 * Recheck, verify, unverify and dismiss links.
	 */
	public static function handle_action() {
		if ( ! self::can_see() ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'wordpromise-bot-shield' ), 403 );
		}
		$do = isset( $_GET['do'] ) ? sanitize_key( wp_unslash( $_GET['do'] ) ) : '';
		check_admin_referer( 'wprbs_compat_' . $do );
		$state = self::state();
		if ( 'recheck' === $do ) {
			$state = self::refresh();
		} elseif ( 'verify' === $do && ! self::has_errors( $state['issues'] ) ) {
			update_option( self::VERIFIED_OPTION, $state['fp'], false );
		} elseif ( 'unverify' === $do ) {
			delete_option( self::VERIFIED_OPTION );
		} elseif ( 'dismiss' === $do ) {
			update_user_meta( get_current_user_id(), self::DISMISS_META, $state['fp'] );
		}
		$back = wp_get_referer();
		wp_safe_redirect( $back ? $back : self::dashboard_url() );
		exit;
	}
}
