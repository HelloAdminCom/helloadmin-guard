<?php
/**
 * Setting: Strict-Transport-Security header.
 *
 * @package HelloAdmin\Guard
 */

namespace HelloAdmin\Guard\Features;

use HelloAdmin\Guard\Feature;
use HelloAdmin\Guard\Settings;

use HelloAdmin\Guard\Probe;

defined( 'ABSPATH' ) || exit;

/**
 * Tells browsers to open the site only over HTTPS for a year. Separate from the other headers because it is hard
 * to take back: browsers remember it.
 */
class Hsts extends Feature {

	const VALUE = 'max-age=31536000';

	/**
	 * Setting key.
	 *
	 * @return string
	 */
	public function id() {
		return 'hsts';
	}

	/**
	 * Title next to the toggle.
	 *
	 * @return string
	 */
	public function title() {
		return __( 'HTTPS only (HSTS)', 'helloadmin-guard' );
	}

	/**
	 * What it does.
	 *
	 * @return string
	 */
	public function what() {
		return __( 'The plugin adds the Strict-Transport-Security header. After the first visit the browser opens the site only over HTTPS for a whole year, even if the visitor types the address with http:// or a public Wi-Fi tries to slip in the unprotected version. <br>Subdomains are not affected.', 'helloadmin-guard' );
	}

	/**
	 * What may break.
	 *
	 * @return string
	 */
	public function may_break() {
		return __( 'If the SSL certificate expires or HTTPS stops working, visitors who have been to the site cannot open it: the browser does not show the "Proceed anyway" button. <br>Turn this setting on only if HTTPS works on every page and the certificate renews automatically.', 'helloadmin-guard' );
	}

	/**
	 * How to undo.
	 *
	 * @return string
	 */
	public function undo() {
		return __( 'Turn this off: the plugin stops sending the header. Browsers that already got it will open the site only over HTTPS for up to a year. To make them forget the rule earlier, the site has to send the Strict-Transport-Security header with max-age=0.', 'helloadmin-guard' );
	}

	/**
	 * Risky enough for the Advanced tab.
	 *
	 * @return string
	 */
	public function tab() {
		return 'advanced';
	}

	/**
	 * Group on the tab.
	 *
	 * @return string
	 */
	public function group() {
		return 'headers';
	}

	/**
	 * Browsers ignore the header on http://, so on such a site the setting cannot be turned on.
	 *
	 * @param array<string, mixed> $values Values of the fields.
	 * @return string
	 */
	public function missing( array $values ) {
		unset( $values );
		return Https_Redirect::https_site() ? '' : __( 'The site address starts with http://, so this setting would do nothing. Move the site to HTTPS first, then turn this setting on.', 'helloadmin-guard' );
	}

	/**
	 * Is the gap closed now, by anyone?
	 *
	 * @return bool|null
	 */
	public function probe() {
		if ( ! Https_Redirect::https_site() ) {
			// Off, it is not a gap this site can close; on, it does nothing and must not look like protection.
			return \HelloAdmin\Guard\Plugin::instance()->settings()->is_enabled( $this->id() ) ? false : null;
		}
		$answer = Probe::request( '/' );
		return null === $answer ? null : isset( $answer['headers']['strict-transport-security'] );
	}

	/**
	 * The same at the server level, before PHP starts (also for static files).
	 *
	 * @return string[]
	 */
	public function apache_rules() {
		return array(
			'<IfModule mod_headers.c>',
			'Header set Strict-Transport-Security "' . self::VALUE . '"',
			'RequestHeader set ' . \HelloAdmin\Guard\Htaccess::flag_header( $this->id() ) . ' 1',
			'</IfModule>',
		);
	}

	/**
	 * Nginx version, shown to copy.
	 *
	 * @return string[]
	 */
	public function nginx_rules() {
		return array(
			'add_header Strict-Transport-Security "' . self::VALUE . '" always;',
		);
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
		return 55;
	}

	/**
	 * Article with details.
	 *
	 * @return string
	 */
	public function learn_more() {
		return \HelloAdmin\Guard\Htaccess_Feature::ARTICLE . '#hsts';
	}

	/**
	 * Sends the header on pages, the login page and wp-admin.
	 *
	 * @param Settings $settings Plugin settings.
	 * @return void
	 */
	public function enable( Settings $settings ) {
		add_action( 'send_headers', array( $this, 'send' ) );
		add_action( 'login_init', array( $this, 'send' ) );
		add_action( 'admin_init', array( $this, 'send' ) );
	}

	/**
	 * Adds the header over HTTPS, unless the server or another plugin already set it.
	 *
	 * @return void
	 */
	public function send() {
		// Behind a proxy that ends HTTPS, is_ssl() is false; the proxy says so in X-Forwarded-Proto. Browsers ignore
		// this header on plain http, so a forged value changes nothing.
		$https = is_ssl() || ( isset( $_SERVER['HTTP_X_FORWARDED_PROTO'] ) && 'https' === strtolower( sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_FORWARDED_PROTO'] ) ) ) );
		if ( ! $https || headers_sent() || \HelloAdmin\Guard\Htaccess::served( $this->id() ) ) {
			return;
		}
		foreach ( headers_list() as $line ) {
			if ( 0 === stripos( $line, 'strict-transport-security:' ) ) {
				return;
			}
		}
		header( 'Strict-Transport-Security: ' . self::VALUE );
	}
}
