<?php
/**
 * Administrator accounts: an email the moment a new administrator appears, last-login tracking for
 * administrators, and an overview with accounts worth a look. Free on every plan.
 *
 * @package BotShieldForWooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * New-administrator alert and admin overview.
 */
final class WPRBS_Admins {

	/** User meta: last login time of an administrator. */
	const LAST_LOGIN = 'wprbs_last_login';

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'user_register', array( __CLASS__, 'new_user' ), 20 );
		add_action( 'set_user_role', array( __CLASS__, 'role_set' ), 20, 2 );
		add_action( 'add_user_role', array( __CLASS__, 'role_set' ), 20, 2 );
		add_action( 'grant_super_admin', array( __CLASS__, 'became_admin' ) );
		add_action( 'wp_login', array( __CLASS__, 'logged_in' ), 10, 2 );
	}

	/**
	 * New account: alert when it was created as an administrator.
	 *
	 * @param int $user_id User id.
	 */
	public static function new_user( $user_id ) {
		if ( user_can( $user_id, 'manage_options' ) ) {
			self::became_admin( $user_id );
		}
	}

	/**
	 * Role change: alert when it made the account an administrator.
	 *
	 * @param int    $user_id User id.
	 * @param string $role    New role.
	 */
	public static function role_set( $user_id, $role ) {
		if ( 'administrator' === $role ) {
			self::became_admin( $user_id );
		}
	}

	/**
	 * An account became an administrator: log it and email the team (once per account).
	 *
	 * @param int $user_id User id.
	 */
	public static function became_admin( $user_id ) {
		$user = get_userdata( $user_id );
		if ( ! $user || get_user_meta( $user_id, '_wprbs_admin_alerted', true ) ) {
			return;
		}
		update_user_meta( $user_id, '_wprbs_admin_alerted', time() );
		$by = wp_get_current_user();
		WPRBS_Log::add( 'admin_created', $user->user_login . ( $by && $by->exists() ? ' by ' . $by->user_login : '' ) );
		if ( ! WPRBS_Settings::get( 'admin_alert' ) ) {
			return;
		}
		$to   = WPRBS_Settings::get( 'alert_email' );
		$to   = is_email( $to ) ? $to : get_option( 'admin_email' );
		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		/* translators: 1: store name, 2: user name */
		$subject = sprintf( __( '[%1$s] Bot Shield: new administrator account "%2$s"', 'wordpromise-bot-shield' ), $site, $user->user_login );
		$lines   = array(
			__( 'A new administrator account was just created (or an existing account was made an administrator) on your store.', 'wordpromise-bot-shield' ),
			'',
			__( 'Username:', 'wordpromise-bot-shield' ) . ' ' . $user->user_login,
			__( 'Email:', 'wordpromise-bot-shield' ) . ' ' . $user->user_email,
			__( 'Done by:', 'wordpromise-bot-shield' ) . ' ' . ( $by && $by->exists() ? $by->user_login : __( 'not from a logged-in admin screen (for example a plugin, the command line or an attacker)', 'wordpromise-bot-shield' ) ),
			__( 'From IP address:', 'wordpromise-bot-shield' ) . ' ' . WPRBS_Protection::ip(),
			__( 'Time:', 'wordpromise-bot-shield' ) . ' ' . wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ),
			'',
			__( 'If you or your team did this, there is nothing to do. If not, remove the account straight away, change all administrator passwords, and ask your developer or host to check the site.', 'wordpromise-bot-shield' ),
			'',
			admin_url( 'users.php?role=administrator' ),
		);
		wp_mail( $to, $subject, implode( "\n", $lines ) );
	}

	/**
	 * Remember when an administrator last logged in.
	 *
	 * @param string  $login User name.
	 * @param WP_User $user  User.
	 */
	public static function logged_in( $login, $user ) {
		if ( $user instanceof WP_User && user_can( $user, 'manage_options' ) ) {
			update_user_meta( $user->ID, self::LAST_LOGIN, time() );
		}
	}

	/**
	 * Every administrator with created date, last login and a warning when worth a look.
	 *
	 * @return array[] id, login, email, created, last_login, warn.
	 */
	public static function overview() {
		$out = array();
		foreach ( get_users(
			array(
				'role'    => 'administrator',
				'number'  => 50,
				'orderby' => 'registered',
				'order'   => 'DESC',
			)
		) as $u ) {
			$created = strtotime( $u->user_registered . ' UTC' );
			$last    = (int) get_user_meta( $u->ID, self::LAST_LOGIN, true );
			$warn    = '';
			if ( in_array( strtolower( $u->user_login ), array( 'admin', 'administrator', 'root', 'test', 'demo' ), true ) ) {
				$warn = __( 'Easy-to-guess username', 'wordpromise-bot-shield' );
			} elseif ( $created > time() - 7 * DAY_IN_SECONDS ) {
				$warn = __( 'New this week', 'wordpromise-bot-shield' );
			} elseif ( $last && $last < time() - 180 * DAY_IN_SECONDS ) {
				$warn = __( 'Not used for 6 months', 'wordpromise-bot-shield' );
			}
			$out[] = array(
				'id'         => $u->ID,
				'login'      => $u->user_login,
				'email'      => $u->user_email,
				'created'    => wp_date( get_option( 'date_format' ), $created ),
				/* translators: %s: time */
				'last_login' => $last ? sprintf( __( '%s ago', 'wordpromise-bot-shield' ), human_time_diff( $last ) ) : __( 'Not recorded yet', 'wordpromise-bot-shield' ),
				'warn'       => $warn,
			);
		}
		return $out;
	}

	/**
	 * Administrators with an easy-to-guess username (for the store checklist).
	 *
	 * @return string[]
	 */
	public static function weak_names() {
		$out = array();
		foreach ( self::overview() as $r ) {
			if ( __( 'Easy-to-guess username', 'wordpromise-bot-shield' ) === $r['warn'] ) {
				$out[] = $r['login'];
			}
		}
		return $out;
	}
}
