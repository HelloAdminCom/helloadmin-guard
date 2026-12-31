<?php
/**
 * Setting: PHP files inside wp-includes and wp-admin/includes cannot be opened from the browser.
 *
 * @package HelloAdmin\Guard
 */

namespace HelloAdmin\Guard\Features;

use HelloAdmin\Guard\Htaccess_Feature;

use HelloAdmin\Guard\Probe;

defined( 'ABSPATH' ) || exit;

/**
 * These files are only loaded by WordPress itself; opened directly, some of them print errors with server paths.
 */
class Block_Core_Internals extends Htaccess_Feature {

	/**
	 * Setting key.
	 *
	 * @return string
	 */
	public function id() {
		return 'block_core_internals';
	}

	/**
	 * Title next to the toggle.
	 *
	 * @return string
	 */
	public function title() {
		return __( 'Close internal WordPress folders', 'helloadmin-guard' );
	}

	/**
	 * What it does.
	 *
	 * @return string
	 */
	public function what() {
		return __( 'The plugin closes direct access to the service files of WordPress: the folders wp-admin/includes and wp-includes/theme-compat, the PHP files in the wp-includes folder itself (not in its subfolders) and the language files of the TinyMCE editor.<br>• If someone opens such a file in the browser, the server answers 404. WordPress works as before: it loads these files by itself.<br>• Outsiders do not see the paths to folders on the server, which often get into error messages.<br>• On servers with mod_php and LiteSpeed the plugin also hides PHP errors from visitors.<br>This is a recommendation from the official WordPress hardening guide.', 'helloadmin-guard' );
	}

	/**
	 * What may break.
	 *
	 * @return string
	 */
	public function may_break() {
		return __( '<br>• Normal sites and modern Multisite networks are not affected.<br>• In old Multisite networks created before WordPress 3.5 uploads may stop opening if they are served through wp-includes/ms-files.php.', 'helloadmin-guard' );
	}

	/**
	 * Section of the server rules article.
	 *
	 * @return string
	 */
	public function anchor() {
		return 'core-folders';
	}

	/**
	 * PHP errors shown to visitors make the paths visible no matter which file fails.
	 *
	 * @return string[]
	 */
	public function warnings() {
		$value = strtolower( (string) get_cfg_var( 'display_errors' ) );
		if ( in_array( $value, array( '1', 'on', 'yes', 'true', 'stdout' ), true ) ) {
			return array( __( 'The PHP settings of this server let visitors see errors (display_errors). The plugin turns this off if the server allows it. If not, ask your host\'s support to do it.', 'helloadmin-guard' ) );
		}
		return array();
	}

	/**
	 * Is the gap closed now, by anyone?
	 *
	 * @return bool|null
	 */
	public function probe() {
		return Probe::closed( Probe::url( includes_url( 'block-patterns.php' ) ) );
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
		return 60;
	}

	/**
	 * Apache rules.
	 *
	 * @return string[]
	 */
	public function apache_rules() {
		$admin    = self::rel( admin_url() );
		$includes = self::rel( includes_url() );
		return array(
			'<IfModule mod_rewrite.c>',
			'RewriteEngine On',
			'RewriteRule ^' . $admin . '/includes/ - [R=404,L]',
			'RewriteRule ^' . $includes . '/[^/]+\\.php$ - [R=404,L]',
			'RewriteRule ^' . $includes . '/js/tinymce/langs/.+\\.php - [R=404,L]',
			'RewriteRule ^' . $includes . '/theme-compat/ - [R=404,L]',
			'</IfModule>',
			// PHP errors with full paths: off where PHP runs inside the server (mod_php, LiteSpeed). With PHP-FPM a bare
			// php_flag would be an unknown command, so each line sits inside its own IfModule.
			'<IfModule mod_php.c>',
			'php_flag display_errors Off',
			'</IfModule>',
			'<IfModule mod_php7.c>',
			'php_flag display_errors Off',
			'</IfModule>',
			'<IfModule Litespeed>',
			'php_flag display_errors Off',
			'</IfModule>',
		);
	}

	/**
	 * Nginx rules.
	 *
	 * @return string[]
	 */
	public function nginx_rules() {
		$admin    = self::abs( admin_url() );
		$includes = self::abs( includes_url() );
		return array(
			// ^~ prefix locations win over every regex location, also a PHP location placed above them.
			'location ^~ /' . $admin . '/includes/ { return 404; }',
			'location ~* ^/' . $includes . '/[^/]+\\.php$ { return 404; }',
			'location ~* ^/' . $includes . '/js/tinymce/langs/.+\\.php { return 404; }',
			'location ^~ /' . $includes . '/theme-compat/ { return 404; }',
		);
	}
}
