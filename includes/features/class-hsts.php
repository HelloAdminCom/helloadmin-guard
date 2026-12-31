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
	 * Tells browsers to forget the rule.
	 */
	const FORGET = 'max-age=0';

	/**
	 * Choices: send the rule, or take it back. Taking it back is not protection, so it works while the setting is off.
	 */
	const MODE_YEAR   = 'year';
	const MODE_CANCEL = 'cancel';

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
		return __( 'Open the site only over HTTPS (HSTS)', 'helloadmin-guard' );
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
		$text = __( 'If the SSL certificate is not renewed in time, or the site moves to a host without a certificate, visitors who have been to the site cannot open it: the browser does not show the "Proceed anyway" button. <br><strong>What to do:</strong> renew or install the certificate, or ask your host\'s support to do it. The site opens again right after that. <br>Turn this setting on only if HTTPS works on every page and the certificate renews automatically. To not miss the date, turn on "E-mail me before the SSL certificate expires".', 'helloadmin-guard' );
		// Elsewhere the rule in .htaccess covers the pages from the cache too.
		return 'nginx' === \HelloAdmin\Guard\Htaccess::server() ? $text . ' <br>' . __( 'On Nginx, cached pages may be sent without this header. Copy the rule below into the server config or ask your host\'s support to do it. If you later cancel the rule or turn this setting off, change or remove it there too.', 'helloadmin-guard' ) : $text;
	}

	/**
	 * How to undo.
	 *
	 * @return string
	 */
	public function undo() {
		return __( 'Choose "Cancel the rule" and save. Do not deactivate or delete the plugin right after that: browsers of those who have not visited the site yet will remember the rule for up to a year. The browser forgets the rule the next time the visitor opens the site over HTTPS. If you only turn this setting off, browsers remember the rule for up to a year. Cancel it while HTTPS still works: without HTTPS the browser does not get the header.', 'helloadmin-guard' );
	}

	/**
	 * Extra field: what the header says.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function fields() {
		return array(
			'mode' => array(
				'label'   => __( 'What to tell browsers', 'helloadmin-guard' ),
				'type'    => 'radio',
				'default' => self::MODE_YEAR,
				'options' => array(
					self::MODE_YEAR   => __( 'Open the site only over HTTPS', 'helloadmin-guard' ),
					self::MODE_CANCEL => __( 'Cancel the rule', 'helloadmin-guard' ),
				),
				'notes'   => array(
					self::MODE_YEAR   => __( 'Sends the header with max-age=31536000: the browser remembers the rule for a year.', 'helloadmin-guard' ),
					self::MODE_CANCEL => __( 'Sends Strict-Transport-Security with max-age=0: the browser forgets the rule at the next visit. The setting itself turns off.', 'helloadmin-guard' ),
				),
				'off'     => self::MODE_CANCEL,
			),
		);
	}

	/**
	 * Keeps only a known mode.
	 *
	 * @param string $field Field name.
	 * @param mixed  $value Raw value.
	 * @return string
	 */
	public function sanitize_field( $field, $value ) {
		unset( $field );
		return self::MODE_CANCEL === $value ? self::MODE_CANCEL : self::MODE_YEAR;
	}

	/**
	 * Whether the rule is being taken back: max-age=0 is sent while the setting is off.
	 *
	 * @return bool
	 */
	public function runs_while_off() {
		// Read without fields(): the rules are also built before translations load.
		return self::MODE_CANCEL === $this->saved_value( 'mode', self::MODE_YEAR );
	}

	/**
	 * Value of the header for the chosen mode.
	 *
	 * @return string
	 */
	private function header_value() {
		return $this->runs_while_off() ? self::FORGET : self::VALUE;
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
		if ( null === $answer ) {
			return null;
		}
		// max-age=0 takes the rule back, so it is not protection.
		$header = isset( $answer['headers']['strict-transport-security'] ) ? $answer['headers']['strict-transport-security'] : '';
		return 1 === preg_match( '/max-age\s*=\s*"?0*[1-9]/i', implode( ',', (array) $header ) );
	}

	/**
	 * The same at the server level, before PHP starts (also for static files).
	 *
	 * @return string[]
	 */
	public function apache_rules() {
		return array(
			'<IfModule mod_headers.c>',
			'Header set Strict-Transport-Security "' . $this->header_value() . '"',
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
			'add_header Strict-Transport-Security "' . $this->header_value() . '" always;',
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
	 * Adds the header (the rule, or max-age=0 that takes it back) over HTTPS, unless the server or another plugin already set it.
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
		header( 'Strict-Transport-Security: ' . $this->header_value() );
	}
}
