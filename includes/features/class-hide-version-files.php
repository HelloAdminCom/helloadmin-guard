<?php
/**
 * Setting: files that show versions answer 404.
 *
 * @package HelloAdmin\Guard
 */

namespace HelloAdmin\Guard\Features;

use HelloAdmin\Guard\Htaccess_Feature;

use HelloAdmin\Guard\Probe;
use HelloAdmin\Guard\Settings;
use HelloAdmin\Guard\Upgrade_Helper;

defined( 'ABSPATH' ) || exit;

/**
 * The readme.html file shows the WordPress version, readme.txt of a plugin shows its exact version. Bots read these files
 * to pick sites with known holes, so the server answers 404 for them.
 */
class Hide_Version_Files extends Htaccess_Feature {

	/**
	 * Setting key.
	 *
	 * @return string
	 */
	public function id() {
		return 'hide_version_files';
	}

	/**
	 * Title next to the toggle.
	 *
	 * @return string
	 */
	public function title() {
		return __( 'Hide files that show versions', 'helloadmin-guard' );
	}

	/**
	 * What it does.
	 *
	 * @return string
	 */
	public function what() {
		return __( 'The plugin closes direct access to the files that bots use to find sites with known vulnerabilities. The server answers 404 for them:<br>• In the site root: readme.html, license.txt, wp-config-sample.php and wp-links-opml.php.<br>• In plugin and theme folders: readme, changelog and license.<br>• In wp-admin: install.php, setup-config.php and upgrade.php. They show the WordPress version even when it is hidden elsewhere.<br>upgrade.php stays open for logged-in users and when the database needs an update. For this the plugin keeps a small file in wp-content/mu-plugins.', 'helloadmin-guard' );
	}

	/**
	 * What may break.
	 *
	 * @return string
	 */
	public function may_break() {
		return __( '<br>• This does not affect how the site works: neither WordPress nor browsers need these files.<br>• To install WordPress again over this site, turn the setting off for that time.<br>• Online scanners that tell plugin versions by readme.txt will see less.', 'helloadmin-guard' );
	}

	/**
	 * A note when the must-use file for upgrade.php could not be written.
	 *
	 * @return string[]
	 */
	public function warnings() {
		if ( ! ( new Settings() )->is_enabled( $this->id() ) || Upgrade_Helper::in_place() ) {
			return array();
		}
		/* translators: %s: folder path. */
		return array( sprintf( __( 'The plugin could not write its small file into %s, so a visitor who sends a fake login cookie still sees upgrade.php. Make the folder writable, or leave it: that page shows only the WordPress version.', 'helloadmin-guard' ), 'wp-content/mu-plugins' ) );
	}

	/**
	 * Section of the server rules article.
	 *
	 * @return string
	 */
	public function anchor() {
		return 'version-files';
	}

	/**
	 * Is the gap closed now, by anyone?
	 *
	 * @return bool|null
	 */
	public function probe() {
		$readme  = Probe::request( '/readme.html' );
		$install = Probe::request( Probe::url( admin_url( 'install.php' ) ) );
		if ( null === $readme || null === $install ) {
			return null;
		}
		return 200 !== $readme['code'] && 200 !== $install['code'];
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
	 * Apache rules.
	 *
	 * @return string[]
	 */
	public function apache_rules() {
		$dirs  = self::rel( plugins_url() ) . '|' . self::rel( get_theme_root_uri() );
		$admin = self::rel( admin_url() );
		$core  = self::prefix( site_url( '/' ) );
		return array(
			'<IfModule mod_rewrite.c>',
			'RewriteEngine On',
			'RewriteRule ^' . $core . '(readme\.html|license\.txt|wp-config-sample\.php|wp-links-opml\.php)$ - [NC,R=404,L]',
			'RewriteRule ^(' . $dirs . ')/[^/]+/(readme|changelog|license)\.(txt|md)$ - [NC,R=404,L]',
			'RewriteRule ^' . $admin . '/(install|setup-config)\.php$ - [NC,R=404,L]',
			// Admins open upgrade.php when WordPress asks for a database update: only visitors without a login cookie get 404.
			// Cookie name without the per-site hash, so the line is the same on every copy of the site.
			'RewriteCond %{HTTP_COOKIE} !' . preg_quote( str_replace( COOKIEHASH, '', LOGGED_IN_COOKIE ), '#' ),
			'RewriteRule ^' . $admin . '/upgrade\.php$ - [NC,R=404,L]',
			'</IfModule>',
		);
	}

	/**
	 * Nginx rules.
	 *
	 * @return string[]
	 */
	public function nginx_rules() {
		$dirs = self::abs( plugins_url() ) . '|' . self::abs( get_theme_root_uri() );
		return array(
			'location ~* ^/' . self::prefix( site_url( '/' ), true ) . '(readme\.html|license\.txt|wp-config-sample\.php|wp-links-opml\.php)$ { return 404; }',
			'location ~* ^/(' . $dirs . ')/[^/]+/(readme|changelog|license)\.(txt|md)$ { return 404; }',
			'location ~* ^/' . self::abs( admin_url() ) . '/(install|setup-config)\.php$ { return 404; }',
			// On Nginx this setting cannot be switched on, so the must-use file for upgrade.php is never written. A ready
			// block is not possible here: it needs the server's own PHP (fastcgi) lines. Most servers send all PHP through
			// one shared location, so the hint must say clearly where the cookie check must NOT go.
			'# upgrade.php shows the WordPress version. To close it for visitors, add a SEPARATE block next to your PHP location,',
			'# with its fastcgi lines (an exact match wins over it). Never put this "if" into the shared \\.php$ location: every',
			'# PHP page would answer 404 to visitors.',
			'#   location = /' . self::abs( admin_url() ) . '/upgrade.php {',
			'#     if ($http_cookie !~* "wordpress_logged_in_") { return 404; }',
			'#     ...the fastcgi lines of your PHP location...',
			'#   }',
		);
	}
}
