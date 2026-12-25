<?php
/**
 * Turns off Application Passwords, the second set of passwords for the REST API and XML-RPC.
 *
 * @package HelloAdmin\Guard
 */

namespace HelloAdmin\Guard\Features;

use HelloAdmin\Guard\Feature;
use HelloAdmin\Guard\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Application Passwords work without two-factor login and without the login page. If nothing uses them,
 * they are one more way in. Existing passwords are not deleted: they stop working and come back when
 * the setting is turned off.
 */
class Disable_App_Passwords extends Feature {

	/**
	 * {@inheritDoc}
	 */
	public function id() {
		return 'disable_app_passwords';
	}

	/**
	 * {@inheritDoc}
	 */
	public function title() {
		return __( 'Turn off Application Passwords', 'helloadmin-guard' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function what() {
		return __( 'Application Passwords let apps log in to the REST API without the login page and without two-factor login. This turns them off for all users and hides the section in user profiles. Passwords that already exist are kept, they just stop working.', 'helloadmin-guard' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function may_break() {
		return __( 'If you log in to the WordPress mobile app without Jetpack, connect Zapier, Make or other services with an application password, or publish posts with your own scripts through the REST API, that stops working. The app connected through Jetpack keeps working.', 'helloadmin-guard' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function undo() {
		return __( 'Turn this off and save. The existing application passwords work again; nobody needs to create new ones.', 'helloadmin-guard' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function group() {
		return 'login';
	}

	/**
	 * What closes the gap, when known.
	 *
	 * @return string
	 */
	public function covered_by() {
		return self::supported() ? '' : __( 'WordPress itself (Application Passwords need HTTPS)', 'helloadmin-guard' );
	}

	/**
	 * Is the gap closed now, by anyone?
	 *
	 * @return bool|null
	 */
	public function probe() {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- A WordPress core filter, asked the way wp_is_application_passwords_available() asks it.
		return ! apply_filters( 'wp_is_application_passwords_available', self::supported() );
	}

	/**
	 * Does WordPress offer application passwords on this site? Its own function looks at the current request, and a
	 * request from the command line (server cron, WP-CLI) never has HTTPS: the gap would look closed on an HTTPS site.
	 *
	 * @return bool
	 */
	private static function supported() {
		return wp_is_application_passwords_supported() || 'https' === wp_parse_url( site_url(), PHP_URL_SCHEME ) || 'https' === wp_parse_url( home_url(), PHP_URL_SCHEME );
	}

	/**
	 * Risk while off.
	 *
	 * @return string
	 */
	public function risk() {
		return 'medium';
	}

	/**
	 * Place on the tab.
	 *
	 * @return int
	 */
	public function priority() {
		return 51;
	}

	/**
	 * {@inheritDoc}
	 */
	public function learn_more() {
		return 'https://helloadmin.com/wordpress-application-passwords-for-secure-rest-api-authentication/';
	}

	/**
	 * Adds the filter.
	 *
	 * @param Settings $settings Plugin settings.
	 * @return void
	 */
	public function enable( Settings $settings ) {
		// Last: a plugin whose callback returns true without looking at the value it gets (Hostinger Tools does) would
		// otherwise switch application passwords back on.
		add_filter( 'wp_is_application_passwords_available', '__return_false', PHP_INT_MAX );
	}
}
