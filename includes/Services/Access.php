<?php
/**
 * Temporary access and sign-in notifications.
 *
 * @package NHRRob\Secure
 */

namespace NHRRob\Secure\Services;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use NHRRob\Secure\Core\Activity;
use NHRRob\Secure\Core\Alerts;
use NHRRob\Secure\Core\Ip;
use NHRRob\Secure\Core\Settings;

/**
 * Two things about who gets in:
 *
 * - An account can be given an end date (support staff, a contractor). After
 *   it the account cannot sign in, its sessions end and its application
 *   passwords stop working. Nothing is deleted.
 * - A user who can edit the site is emailed when their account signs in on a
 *   browser it has not used before. A cookie marks a known browser, so a new
 *   address or a browser update does not cause mail.
 * - A chosen role is emailed when their account signs in from a country it
 *   has not used before, as reported by Cloudflare. The site alert address
 *   can get the same mail. Like the browser notice, the first sign-in from a
 *   known country only teaches the account where it signs in from.
 */
class Access {

	const META_EXPIRES = 'nhrrob_secure_expires';
	const META_KNOWN   = 'nhrrob_secure_known';
	const META_COUNTRY = 'nhrrob_secure_countries';

	/**
	 * Register the hooks.
	 *
	 * @return void
	 */
	public function hooks() {
		// After core has checked the password (20–30) and before the two-factor step (50).
		add_filter( 'authenticate', [ $this, 'refuse_expired' ], 40 );
		add_action( 'init', [ $this, 'end_expired' ], 1 );
		add_filter( 'wp_is_application_passwords_available_for_user', [ $this, 'app_passwords' ], 10, 2 );
		if ( Settings::get( 'login_notify' ) ) {
			add_action( 'wp_login', [ $this, 'notify' ], 20, 2 );
		}
		if ( Settings::get( 'new_country_alert' ) ) {
			add_action( 'wp_login', [ $this, 'notify_country' ], 20, 2 );
		}
	}

	// ---- Temporary access. ----

	/**
	 * When a user's access ends (0 for never).
	 *
	 * @param int $user_id User id.
	 * @return int Unix time.
	 */
	public static function expires( $user_id ) {
		return (int) get_user_meta( $user_id, self::META_EXPIRES, true );
	}

	/**
	 * Whether an end date has passed. Pure.
	 *
	 * @param int $expires End date (0 for none).
	 * @param int $now     Current time.
	 * @return bool
	 */
	public static function is_over( $expires, $now ) {
		return $expires > 0 && $expires <= $now;
	}

	/**
	 * Give an account an end date, or take it away.
	 *
	 * @param \WP_User $user User.
	 * @param int      $days Days from now; 0 removes the end date.
	 * @return int The new end date (0 for none).
	 */
	public static function set_expiry( $user, $days ) {
		$days = max( 0, min( 365, (int) $days ) );
		if ( 0 === $days ) {
			delete_user_meta( $user->ID, self::META_EXPIRES );
			Activity::record( 'user', 'expiry_off', $user->user_login, Activity::WARNING );
			return 0;
		}
		$until = time() + $days * DAY_IN_SECONDS;
		update_user_meta( $user->ID, self::META_EXPIRES, $until );
		Activity::record( 'user', 'expiry', $user->user_login, Activity::WARNING, [ 'detail' => wp_date( get_option( 'date_format' ), $until ) ] );
		return $until;
	}

	/**
	 * Refuse a correct password for an account whose access has ended.
	 *
	 * @param mixed $user Result of earlier authenticate filters.
	 * @return mixed
	 */
	public function refuse_expired( $user ) {
		if ( $user instanceof \WP_User && self::is_over( self::expires( $user->ID ), time() ) ) {
			return new \WP_Error( 'nhrrob_secure_expired', __( 'Access for this account has ended. Ask an administrator of the site to extend it.', 'nhrrob-secure' ) );
		}
		return $user;
	}

	/**
	 * End the sessions of a signed-in user whose access has just run out.
	 *
	 * @return void
	 */
	public function end_expired() {
		$user_id = get_current_user_id();
		if ( ! $user_id || ! self::is_over( self::expires( $user_id ), time() ) ) {
			return;
		}
		\WP_Session_Tokens::get_instance( $user_id )->destroy_all();
		wp_clear_auth_cookie();
		wp_set_current_user( 0 );
	}

	/**
	 * No application passwords for an account whose access has ended.
	 *
	 * @param bool     $available Whether they are available.
	 * @param \WP_User $user      User.
	 * @return bool
	 */
	public function app_passwords( $available, $user ) {
		return $user instanceof \WP_User && self::is_over( self::expires( $user->ID ), time() ) ? false : $available;
	}

	// ---- Sign-in notifications. ----

	/**
	 * Name of the cookie that marks a browser the account has used.
	 *
	 * @return string
	 */
	private static function cookie() {
		return 'nhrrob_secure_known_' . COOKIEHASH;
	}

	/**
	 * After a sign-in: mark the browser as known, and email the user when it was not.
	 *
	 * @param string   $login Username.
	 * @param \WP_User $user  User.
	 * @return void
	 */
	public function notify( $login, $user ) {
		if ( ! $user instanceof \WP_User || ! $user->has_cap( 'edit_posts' ) ) {
			return;
		}
		$stored = get_user_meta( $user->ID, self::META_KNOWN, true );
		$known  = is_array( $stored ) ? $stored : [];
		$name   = self::cookie();
		$parts  = isset( $_COOKIE[ $name ] ) ? explode( '|', sanitize_text_field( wp_unslash( $_COOKIE[ $name ] ) ), 2 ) : [];
		if ( 2 === count( $parts ) && (int) $parts[0] === (int) $user->ID && in_array( hash( 'sha256', $parts[1] ), $known, true ) ) {
			return;
		}

		$token   = wp_generate_password( 40, false );
		$known[] = hash( 'sha256', $token );
		// Ten browsers per account is plenty; the oldest go first.
		update_user_meta( $user->ID, self::META_KNOWN, array_slice( $known, -10 ) );
		if ( ! headers_sent() ) {
			setcookie( $name, $user->ID . '|' . $token, time() + YEAR_IN_SECONDS, COOKIEPATH, COOKIE_DOMAIN, is_ssl(), true );
		}

		// The first sign-in after the feature is switched on only teaches it the browser.
		if ( ! is_array( $stored ) ) {
			return;
		}
		$agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? substr( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ), 0, 160 ) : '';
		wp_mail(
			$user->user_email,
			/* translators: %s: site name. */
			sprintf( __( '[%s] New sign-in to your account', 'nhrrob-secure' ), wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ),
			implode(
				"\n",
				[
					/* translators: %s: username. */
					sprintf( __( 'Your account %s was just signed in to on a browser it has not used before.', 'nhrrob-secure' ), $user->user_login ),
					'',
					/* translators: %s: date and time. */
					sprintf( __( 'When: %s', 'nhrrob-secure' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) ),
					/* translators: %s: IP address. */
					sprintf( __( 'Address: %s', 'nhrrob-secure' ), Ip::client() ),
					/* translators: %s: browser user agent. */
					sprintf( __( 'Browser: %s', 'nhrrob-secure' ), $agent ),
					'',
					__( 'If this was you, there is nothing to do. If it was not, change your password now:', 'nhrrob-secure' ),
					wp_lostpassword_url(),
				]
			)
		);
	}

	/**
	 * Clean a list of country codes from user meta: two-letter codes only,
	 * no repeats. Pure.
	 *
	 * @param mixed $stored Value from user meta.
	 * @return string[]
	 */
	public static function clean_countries( $stored ) {
		$out = [];
		foreach ( is_array( $stored ) ? $stored : [] as $code ) {
			$code = strtoupper( (string) $code );
			if ( preg_match( '/^[A-Z]{2}$/', $code ) && 'XX' !== $code ) {
				$out[ $code ] = true;
			}
		}
		return array_keys( $out );
	}

	/**
	 * Decide what a sign-in from $country means for an account. Pure.
	 *
	 * '' means the country is unknown (no Cloudflare), so nothing is learned
	 * and no mail goes out: the first sign-in with a known country still has
	 * to be the learning one. A null list means this account has never been
	 * seen with a known country, so the sign-in only teaches it.
	 *
	 * @param string[]|null $known   Countries the account is known in (null = never seen).
	 * @param string        $country Country of this sign-in ('' when unknown).
	 * @return string 'unknown', 'learn', 'known' or 'new'.
	 */
	public static function country_verdict( $known, $country ) {
		if ( '' === $country ) {
			return 'unknown';
		}
		if ( null === $known ) {
			return 'learn';
		}
		return in_array( $country, $known, true ) ? 'known' : 'new';
	}

	/**
	 * Whether a user's roles include a tracked role. Pure.
	 *
	 * @param string[] $roles   Roles of the account.
	 * @param string[] $tracked Roles the alert is on for.
	 * @return bool
	 */
	public static function country_tracked( array $roles, array $tracked ) {
		return (bool) array_intersect( $roles, $tracked );
	}

	/**
	 * Who gets a new-country alert. Pure.
	 *
	 * @param string $user_email     Address of the account.
	 * @param string $admin_email    Site alert address ('' for none).
	 * @param bool   $mail_user      Email the account owner.
	 * @param bool   $mail_admin     Email the site alert address too.
	 * @return string[]
	 */
	public static function alert_recipients( $user_email, $admin_email, $mail_user, $mail_admin ) {
		$out = [];
		if ( $mail_user && '' !== $user_email ) {
			$out[] = $user_email;
		}
		if ( $mail_admin && '' !== $admin_email && ! in_array( $admin_email, $out, true ) ) {
			$out[] = $admin_email;
		}
		return $out;
	}

	/**
	 * After a sign-in: remember the country, and email when it is new for
	 * the account. The country comes from Firewall::country(), which only
	 * believes Cloudflare, so nothing outside this plugin is asked and a
	 * forged header cannot invent a country.
	 *
	 * @param string   $login Username.
	 * @param \WP_User $user  User.
	 * @return void
	 */
	public function notify_country( $login, $user ) {
		if ( ! $user instanceof \WP_User ) {
			return;
		}
		$tracked = (array) Settings::get( 'new_country_roles' );
		if ( ! self::country_tracked( (array) $user->roles, $tracked ) ) {
			return;
		}

		$stored  = get_user_meta( $user->ID, self::META_COUNTRY, true );
		$country = Firewall::country();
		$known   = is_array( $stored ) ? self::clean_countries( $stored ) : null;
		$verdict = self::country_verdict( $known, $country );

		if ( 'unknown' === $verdict || 'known' === $verdict ) {
			return;
		}

		// Record the country first, so a failed mail sender cannot repeat the alert on the next sign-in.
		$next = self::clean_countries( array_merge( is_array( $known ) ? $known : [], [ $country ] ) );
		// Twenty countries per account is plenty; the oldest go first.
		update_user_meta( $user->ID, self::META_COUNTRY, array_slice( $next, -20 ) );

		if ( 'learn' === $verdict ) {
			return;
		}

		$recipients = self::alert_recipients(
			(string) $user->user_email,
			Alerts::recipient(),
			(bool) Settings::get( 'new_country_user_email' ),
			(bool) Settings::get( 'new_country_admin_email' )
		);
		if ( ! $recipients ) {
			return;
		}

		$agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? substr( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ), 0, 160 ) : '';
		/* translators: 1: site name, 2: country code. */
		$subject = sprintf( __( '[%1$s] Sign-in from a new country (%2$s)', 'nhrrob-secure' ), wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ), $country );
		$when    = wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) );
		foreach ( $recipients as $to ) {
			$for_admin = $to !== $user->user_email;
			$lines     = [];
			if ( $for_admin && '' !== $user->user_login ) {
				/* translators: 1: username, 2: country code. */
				$lines[] = sprintf( __( 'Account %1$s was just signed in to from %2$s, a country it has not signed in from before.', 'nhrrob-secure' ), $user->user_login, $country );
			} else {
				/* translators: %s: country code. */
				$lines[] = sprintf( __( 'Your account was just signed in to from %s, a country it has not signed in from before.', 'nhrrob-secure' ), $country );
			}
			$lines[] = '';
			if ( $for_admin ) {
				/* translators: %s: username. */
				$lines[] = sprintf( __( 'Account: %s', 'nhrrob-secure' ), $user->user_login );
			}
			/* translators: %s: country code. */
			$lines[] = sprintf( __( 'Country: %s', 'nhrrob-secure' ), $country );
			/* translators: %s: date and time. */
			$lines[] = sprintf( __( 'When: %s', 'nhrrob-secure' ), $when );
			/* translators: %s: IP address. */
			$lines[] = sprintf( __( 'Address: %s', 'nhrrob-secure' ), Ip::client() );
			/* translators: %s: browser user agent. */
			$lines[] = sprintf( __( 'Browser: %s', 'nhrrob-secure' ), $agent );
			$lines[] = '';
			$lines[] = __( 'If this was you, there is nothing to do. If it was not, change your password now:', 'nhrrob-secure' );
			$lines[] = wp_lostpassword_url();
			wp_mail( $to, $subject, implode( "\n", $lines ) );
		}
	}
}
