<?php
/**
 * Setting: PHP files do not run from the browser in folders that hold no code (uploads, cache, translations...).
 *
 * @package HelloAdmin\Guard
 */

namespace HelloAdmin\Guard\Features;

use HelloAdmin\Guard\Htaccess_Feature;

use HelloAdmin\Guard\Probe;

defined( 'ABSPATH' ) || exit;

/**
 * These folders are writable by PHP, so they are the usual place where a hacked plugin or form drops a backdoor.
 * WordPress and plugins only read them (include, file_get_contents); nothing there has to be opened from the
 * browser as PHP. The folders with code (plugins, themes, mu-plugins) are not touched.
 *
 * The setting id stays no_php_in_uploads (the card started with uploads only), so the saved switch keeps working.
 */
class No_Php_In_Uploads extends Htaccess_Feature {

	/**
	 * Extensions that run as PHP on common servers.
	 */
	const EXT = '\.(php[0-9]?|phtml|phar|pht|phps)(\.|$)';

	/**
	 * Folders inside wp-content per checkbox (uploads comes from wp_upload_dir(), it may live elsewhere).
	 * Cache: WP Rocket, WP Super Cache, W3 Total Cache, WP Fastest Cache, Breeze, Autoptimize, WP-Optimize, Cache Enabler
	 * (all in cache/), LiteSpeed Cache, Divi, Hummingbird. Config: the settings files of WP Rocket, W3 Total Cache
	 * and Breeze, read by advanced-cache.php. Updates: core, plugin and theme updates unpack and back up here.
	 */
	const FOLDERS = array(
		'cache'        => array( 'cache', 'litespeed', 'et-cache', 'wphb-cache' ),
		'cache_config' => array( 'wp-rocket-config', 'w3tc-config', 'breeze-config' ),
		'upgrade'      => array( 'upgrade', 'upgrade-temp-backup' ),
		'languages'    => array( 'languages', 'fonts' ),
	);

	/**
	 * Autoptimize with "Save aggregated script/css as static files" off serves its CSS and JS as PHP files from
	 * cache/autoptimize/ (cache/autoptimize/<blog id>/ on multisite), named <prefix>[single_|snippet_]<md5>[.min].php,
	 * prefix "autoptimize_" unless AUTOPTIMIZE_CACHEFILE_PREFIX says otherwise. Only these names are let through, so the
	 * site does not lose its styles when someone switches that option later; any other name there answers 404.
	 *
	 * @return string Negative lookahead, placed right after "cache".
	 */
	private static function autoptimize() {
		$prefix = defined( 'AUTOPTIMIZE_CACHEFILE_PREFIX' ) && is_string( AUTOPTIMIZE_CACHEFILE_PREFIX ) ? AUTOPTIMIZE_CACHEFILE_PREFIX : 'autoptimize_';
		$prefix = str_replace( '\\-', '-', preg_quote( $prefix, '#' ) );
		return '(?!/autoptimize/([0-9]+/)?' . $prefix . '((single|snippet)_)?[0-9a-f]{32}(\.min)?\.php$)';
	}

	/**
	 * Setting key.
	 *
	 * @return string
	 */
	public function id() {
		return 'no_php_in_uploads';
	}

	/**
	 * Title next to the toggle.
	 *
	 * @return string
	 */
	public function title() {
		return __( 'Block PHP execution in service folders', 'helloadmin-guard' );
	}

	/**
	 * What it does.
	 *
	 * @return string
	 */
	public function what() {
		return __( 'Blocks PHP files (also disguised ones like shell.php.jpg) from running in the folders for uploads, cache, translations and updates: opened directly, they get a 404 from the server. Protects from break-ins through holes in forms and plugins. WordPress, themes and plugins read these folders as before.', 'helloadmin-guard' );
	}

	/**
	 * What may break.
	 *
	 * @return string
	 */
	public function may_break() {
		return __( 'If a plugin on the site keeps its own PHP scripts in one of these folders and opens them from the browser, it stops working: untick its folder in the "Settings" section. Such plugins are rare today. Autoptimize, which can serve its CSS and JS through PHP from its cache folder, keeps working. Images, PDFs, cached pages and translations keep working.', 'helloadmin-guard' );
	}

	/**
	 * Section of the server rules article.
	 *
	 * @return string
	 */
	public function anchor() {
		return 'php-in-uploads';
	}

	/**
	 * One checkbox per group of folders, all ticked by default.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function fields() {
		$fields = array(
			'uploads'      => array(
				'label_strong' => __( 'Uploaded files', 'helloadmin-guard' ),
				'label'        => untrailingslashit( self::rel_path( $this->uploads_url() ) ),
			),
			'cache'        => array(
				'label_strong' => __( 'Cache of speed plugins', 'helloadmin-guard' ),
				'label'        => implode( ', ', self::FOLDERS['cache'] ),
			),
			'cache_config' => array(
				'label_strong' => __( 'Settings of cache plugins', 'helloadmin-guard' ),
				'label'        => implode( ', ', self::FOLDERS['cache_config'] ),
			),
			'upgrade'      => array(
				'label_strong' => __( 'Updates', 'helloadmin-guard' ),
				'label'        => implode( ', ', self::FOLDERS['upgrade'] ),
			),
			'languages'    => array(
				'label_strong' => __( 'Translations and fonts', 'helloadmin-guard' ),
				'label'        => implode( ', ', self::FOLDERS['languages'] ),
			),
		);
		foreach ( $fields as $name => $field ) {
			$fields[ $name ] = $field + array(
				'type'    => 'checkbox',
				'default' => '1',
			);
		}
		$fields['uploads']['group']       = __( 'Block PHP execution in the folders:', 'helloadmin-guard' );
		$fields['uploads']['group_after'] = __( 'Untick a folder if a plugin needs to run PHP from it. If a folder does not exist yet, the block works as soon as it appears.', 'helloadmin-guard' );
		return $fields;
	}

	/**
	 * A checkbox saves '1' or '0'.
	 *
	 * @param string $field Field name.
	 * @param mixed  $value Raw value.
	 * @return string
	 */
	public function sanitize_field( $field, $value ) {
		unset( $field );
		return '1' === $value || 1 === $value || true === $value ? '1' : '0';
	}

	/**
	 * Nothing is closed when every box is unticked.
	 *
	 * @param array<string, mixed> $values Values of the fields.
	 * @return string
	 */
	public function missing( array $values ) {
		foreach ( array_merge( array( 'uploads' ), array_keys( self::FOLDERS ) ) as $field ) {
			if ( ! isset( $values[ $field ] ) || '1' === (string) $values[ $field ] ) {
				return '';
			}
		}
		return __( 'Tick at least one folder: without it the setting closes nothing.', 'helloadmin-guard' );
	}

	/**
	 * Is the gap closed now, by anyone? A test PHP file in each ticked group (its first folder that exists and is writable) must
	 * not run. Null when not one test file could be made or the site did not answer.
	 *
	 * @return bool|null
	 */
	public function probe() {
		if ( '' !== $this->missing( $this->saved_values() ) ) {
			return false; // Nothing is ticked: there is nothing this setting could close.
		}
		$code  = '<?php echo "hag-check-ran";';
		$paths = array();
		if ( $this->ticked( 'uploads' ) ) {
			$paths[] = Probe::file( 'hag-check.php', $code );
		}
		foreach ( self::FOLDERS as $field => $folders ) {
			if ( ! $this->ticked( $field ) ) {
				continue;
			}
			// One test per group is enough: the same rule covers every folder of the group.
			foreach ( $folders as $folder ) {
				$path = Probe::file_in( trailingslashit( WP_CONTENT_DIR ) . $folder, content_url( $folder ), 'hag-check.php', $code );
				if ( '' !== $path ) {
					$paths[] = $path;
					break;
				}
			}
		}
		$result = null;
		foreach ( array_filter( $paths ) as $path ) {
			$answer = Probe::request( $path );
			if ( null === $answer ) {
				continue;
			}
			if ( false !== strpos( $answer['body'], 'hag-check-ran' ) ) {
				return false;
			}
			$result = true;
		}
		return $result;
	}

	/**
	 * Risk while off.
	 *
	 * @return string
	 */
	public function risk() {
		return 'high';
	}

	/**
	 * Place on the tab.
	 *
	 * @return int
	 */
	public function priority() {
		return 22;
	}

	/**
	 * Apache rules. No rules when no folder is ticked.
	 *
	 * @return string[]
	 */
	public function apache_rules() {
		$folders = $this->folders( false );
		if ( ! $folders ) {
			return array();
		}
		return array(
			'<IfModule mod_rewrite.c>',
			'RewriteEngine On',
			'RewriteRule ^(' . implode( '|', $folders ) . ')/.*' . self::EXT . ' - [NC,R=404,L]',
			'</IfModule>',
		);
	}

	/**
	 * Nginx rules. Must stand above the PHP location, Nginx uses the first matching regex location.
	 * The regex is quoted: Nginx reads "{" in an unquoted regex as the start of the block.
	 *
	 * @return string[]
	 */
	public function nginx_rules() {
		$folders = $this->folders( true );
		if ( ! $folders ) {
			return array();
		}
		return array(
			'location ~* "^/(' . implode( '|', $folders ) . ')/.*' . self::EXT . '" { return 404; }',
		);
	}

	/**
	 * Ticked folders as regex fragments.
	 *
	 * @param bool $full True for paths from the server root (Nginx), false for paths from the site root (.htaccess).
	 * @return string[]
	 */
	private function folders( $full ) {
		$list = array();
		if ( $this->ticked( 'uploads' ) ) {
			$list[] = $full ? self::abs( $this->uploads_url() ) : self::rel( $this->uploads_url() );
		}
		$inside = array();
		foreach ( self::FOLDERS as $field => $folders ) {
			if ( ! $this->ticked( $field ) ) {
				continue;
			}
			foreach ( $folders as $folder ) {
				$inside[] = 'cache' === $folder ? $folder . self::autoptimize() : $folder;
			}
		}
		if ( $inside ) {
			// One group for wp-content, so the line stays readable: wp-content/(cache|litespeed|...).
			$content = $full ? self::abs( content_url() ) : self::rel( content_url() );
			$list[]  = ( '' === $content ? '' : $content . '/' ) . '(' . implode( '|', $inside ) . ')';
		}
		return $list;
	}

	/**
	 * Whether a folder checkbox is ticked. Read without fields(): the rules are also built before translations load.
	 *
	 * @param string $field Field name.
	 * @return bool
	 */
	private function ticked( $field ) {
		return '1' === $this->saved_value( $field, '1' );
	}

	/**
	 * URL of the uploads folder.
	 *
	 * @return string
	 */
	private function uploads_url() {
		$uploads = wp_upload_dir( null, false );
		return (string) $uploads['baseurl'];
	}
}
