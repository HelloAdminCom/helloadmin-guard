<?php
/**
 * Hides the WordPress version from the page source, feeds and core file URLs.
 *
 * @package HelloAdmin\Guard
 */

namespace HelloAdmin\Guard\Features;

use HelloAdmin\Guard\Feature;
use HelloAdmin\Guard\Settings;

use HelloAdmin\Guard\Probe;

defined( 'ABSPATH' ) || exit;

/**
 * Bots compare the WordPress version with vulnerability lists. This removes the places that print it:
 * the generator meta tag, the generator line in feeds and ?ver=X.Y.Z on core scripts and styles.
 * The ?ver value is replaced with a short hash of the version, so browser caches still refresh after
 * an update.
 */
class Hide_Wp_Version extends Feature {

	/**
	 * {@inheritDoc}
	 */
	public function id() {
		return 'hide_wp_version';
	}

	/**
	 * {@inheritDoc}
	 */
	public function title() {
		return __( 'Hide the WordPress version', 'helloadmin-guard' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function what() {
		return __( 'The plugin removes the version numbers that bots use to pick known vulnerabilities:<br>• The WordPress version from the generator tag in the page code and RSS feeds.<br>• The WordPress version from the links to core scripts and styles: the number in ?ver= is replaced with a short code.<br>• The PHP version from the X-Powered-By header.<br>• The server version from error pages on Apache and LiteSpeed.<br>The files that also tell the version are closed by the setting "Hide files that show versions".', 'helloadmin-guard' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function may_break() {
		return __( '<br>• This does not affect how the site works.<br>• Online scanners and some SEO tools may stop showing the WordPress version.<br>• Plugin versions stay visible in the links to their files.<br>• The server version stays visible in the Server header.', 'helloadmin-guard' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function undo() {
		return __( 'Turn this setting off. If a page looks broken right after that, clear the site cache once.', 'helloadmin-guard' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function group() {
		return 'leaks';
	}

	/**
	 * Is the gap closed now, by anyone?
	 *
	 * @return bool|null
	 */
	public function probe() {
		// Past the page caches: right after a save they may still serve the copy from before for a while (W3 Total
		// Cache keeps a purged page up to 30 seconds while it builds the new one), and the setting looked broken.
		// The caches are cleared on every save (Page_Cache), so the page itself is what this checks.
		$answer = Probe::request( '/?helloadmin-guard-check=' . time() );
		if ( null === $answer ) {
			return null;
		}
		$version = preg_quote( (string) get_bloginfo( 'version' ), '/' );
		// The generator tag in either quotes (some themes and optimisers rewrite them as single quotes), and the
		// version on script and style links.
		return ! preg_match( '/content=["\']WordPress ' . $version . '(?![0-9.])/i', $answer['body'] ) && ! preg_match( '/ver=' . $version . '(?![0-9.])/', $answer['body'] );
	}

	/**
	 * The same at the server level, before PHP starts (also for static files).
	 *
	 * @return string[]
	 */
	public function apache_rules() {
		return array(
			'<IfModule mod_headers.c>',
			'Header unset X-Powered-By',
			'Header always unset X-Powered-By',
			'</IfModule>',
			'# No server name and version on error pages made by the server itself.',
			'ServerSignature Off',
		);
	}

	/**
	 * Nginx version, shown to copy.
	 *
	 * @return string[]
	 */
	public function nginx_rules() {
		return array(
			'# In php.ini: expose_php = Off. In nginx.conf: server_tokens off;',
		);
	}

	/**
	 * Risk while off.
	 *
	 * @return string
	 */
	public function risk() {
		return 'low';
	}

	/**
	 * Place on the tab.
	 *
	 * @return int
	 */
	public function priority() {
		return 70;
	}

	/**
	 * {@inheritDoc}
	 */
	public function learn_more() {
		return 'https://helloadmin.com/wordpress-site-from-the-outside-12-checks/#plugins';
	}

	/**
	 * Adds the filters.
	 *
	 * @param Settings $settings Plugin settings.
	 * @return void
	 */
	public function enable( Settings $settings ) {
		remove_action( 'wp_head', 'wp_generator' );
		add_filter( 'the_generator', '__return_empty_string' );
		add_filter( 'style_loader_src', array( $this, 'mask_version' ), PHP_INT_MAX );
		add_filter( 'script_loader_src', array( $this, 'mask_version' ), PHP_INT_MAX );
		// Right away, on every request that loads WordPress: REST API and AJAX answers never reach send_headers.
		$this->remove_powered_by();
	}

	/**
	 * PHP adds "X-Powered-By: PHP/8.x" when expose_php is on in php.ini; most hosts leave it on.
	 *
	 * @return void
	 */
	public function remove_powered_by() {
		if ( ! headers_sent() ) {
			header_remove( 'X-Powered-By' );
		}
	}

	/**
	 * Replaces ver=<WordPress version> in a script or style URL with a hash of it.
	 *
	 * @param mixed $src Asset URL.
	 * @return mixed
	 */
	public function mask_version( $src ) {
		if ( ! is_string( $src ) || is_admin() ) {
			return $src;
		}
		static $version = null, $masked = null;
		if ( null === $version ) {
			$version = (string) get_bloginfo( 'version' );
			$masked  = substr( wp_hash( 'helloadmin-guard-ver-' . $version ), 0, 8 );
		}
		$query = (string) wp_parse_url( $src, PHP_URL_QUERY );
		parse_str( $query, $args );
		if ( ! isset( $args['ver'] ) || $args['ver'] !== $version ) {
			return $src;
		}
		return add_query_arg( 'ver', $masked, $src );
	}
}
