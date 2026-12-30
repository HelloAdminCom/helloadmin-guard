<?php
/**
 * Setting: forgotten copies of the site (another WordPress in a folder of the site root) answer 404.
 *
 * @package HelloAdmin\Guard
 */

namespace HelloAdmin\Guard\Features;

use HelloAdmin\Guard\Htaccess_Feature;
use HelloAdmin\Guard\Probe;

defined( 'ABSPATH' ) || exit;

/**
 * A copy made before a redesign or a move (/old/, /dev/, /staging/, /backup/, /new/) is a second WordPress nobody
 * updates: old core, old plugins, often the same database password. It lives on the same hosting account, so a hole
 * in it reaches the main site too. The card lists the copies it finds one level below the site root, with their
 * WordPress version and last change; a ticked folder answers 404 as a whole. Nothing is ticked by default: a folder
 * may be a second site that is meant to be there. Files are not deleted.
 *
 * Apache: RedirectMatch (mod_alias), not RewriteRule. A copy has its own .htaccess with "RewriteEngine On", and in
 * such a folder Apache does not run the rewrite rules of the root .htaccess; RedirectMatch of the root still applies.
 */
class Forgotten_Copies extends Htaccess_Feature {

	/**
	 * Prefix of the field of a folder: folder_ + the folder name as it is on the disk.
	 */
	const FIELD = 'folder_';

	/**
	 * Transient with the last check of which copies open from the internet: folder => true when it answered.
	 */
	const REACH = 'helloadmin_guard_copies_reach';

	/**
	 * Setting key.
	 *
	 * @return string
	 */
	public function id() {
		return 'forgotten_copies';
	}

	/**
	 * Title next to the toggle.
	 *
	 * @return string
	 */
	public function title() {
		return __( 'Close forgotten copies of the site', 'helloadmin-guard' );
	}

	/**
	 * What it does.
	 *
	 * @return string
	 */
	public function what() {
		return __( 'The ticked old or test copies of the site (for example /old/, /dev/, /backup/) in the root folders stop opening from the internet (the server answers with a 404 error). The plugin does not delete the files from the disk, it only closes access from outside. Turn this setting on now, and delete the folders you do not need from the hosting later.', 'helloadmin-guard' );
	}

	/**
	 * What may break.
	 *
	 * @return string
	 */
	public function may_break() {
		return __( 'The ticked folder stops opening in the browser for everyone, you included. Do not tick folders with working projects (for example, when a second full site or a demo version for a client is there). By default all boxes are unticked.', 'helloadmin-guard' );
	}

	/**
	 * Section of the server rules article.
	 *
	 * @return string
	 */
	public function anchor() {
		return 'forgotten-copies';
	}

	/**
	 * One checkbox per copy found, all unticked by default; a line of text when there is none.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function fields() {
		$copies = self::copies();
		if ( ! $copies ) {
			return array(
				'none' => array(
					'label' => __( 'Copies found', 'helloadmin-guard' ),
					'type'  => 'info',
					'empty' => __( 'No copies of WordPress were found in the folders of the site root.', 'helloadmin-guard' ),
				),
			);
		}
		$reach  = get_transient( self::REACH );
		$reach  = is_array( $reach ) ? $reach : array();
		$fields = array();
		foreach ( $copies as $name => $copy ) {
			$parts = array();
			if ( '' !== $copy['version'] ) {
				/* translators: %s: WordPress version of the copy. */
				$parts[] = sprintf( __( 'WordPress %s', 'helloadmin-guard' ), $copy['version'] );
			}
			if ( $copy['time'] ) {
				$parts[] = (string) wp_date( (string) get_option( 'date_format' ), $copy['time'] );
			}
			$fields[ self::FIELD . $name ] = array(
				'label'        => '/' . $name . '/',
				'label_strong' => '',
				'type'         => 'checkbox',
				'default'      => '0',
				'description'  => implode( ' · ', $parts ),
				'tone'         => 'mute',
			);
			if ( isset( $reach[ $name ] ) ) {
				$fields[ self::FIELD . $name ]['verdict'] = $reach[ $name ]
					? array( __( 'opens from the internet', 'helloadmin-guard' ), 'bad' )
					: array( __( 'does not open from the internet', 'helloadmin-guard' ), 'good' );
			}
		}
		$first                     = (string) array_key_first( $fields );
		$fields[ $first ]['group'] = __( 'Block access to the copies of WordPress:', 'helloadmin-guard' );
		if ( count( $fields ) > 3 ) {
			$fields[ $first ]['files']     = true; // Two columns, long names cut in the middle.
			$fields[ $first ]['rows_more'] = 6;
		}
		$fields[ $first ]['group_after'] = __( 'These are folders in the site root with a separate WordPress installed. Tick the forgotten copies and save: they will answer with a 404 error. Do not tick working folders.', 'helloadmin-guard' );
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
	 * Nothing is closed when no copy that is on the disk is ticked.
	 *
	 * @param array<string, mixed> $values Values of the fields.
	 * @return string
	 */
	public function missing( array $values ) {
		$copies = self::copies();
		foreach ( array_keys( $copies ) as $name ) {
			if ( isset( $values[ self::FIELD . $name ] ) && '1' === (string) $values[ self::FIELD . $name ] ) {
				return '';
			}
		}
		return $copies ? __( 'Tick at least one folder: without it the setting closes nothing.', 'helloadmin-guard' ) : '';
	}

	/**
	 * Copies the admin saw and left without a tick while ticking others: working folders, not a gap. A copy that
	 * appeared after the last save is not one of them.
	 *
	 * @return string[] Folder names.
	 */
	private function left_open() {
		$values = $this->saved_values();
		if ( '' !== $this->missing( $values ) ) {
			return array();
		}
		$names = array();
		foreach ( array_map( 'strval', array_keys( self::copies() ) ) as $name ) {
			if ( isset( $values[ self::FIELD . $name ] ) && '1' !== (string) $values[ self::FIELD . $name ] ) {
				$names[] = $name;
			}
		}
		return $names;
	}

	/**
	 * Why the gap is still open while the setting is on: nothing is ticked, or a new copy appeared.
	 *
	 * @return string
	 */
	public function broken_note() {
		$values  = $this->saved_values();
		$missing = $this->missing( $values );
		if ( '' !== $missing ) {
			return $missing;
		}
		foreach ( array_keys( self::copies() ) as $name ) {
			if ( ! isset( $values[ self::FIELD . $name ] ) ) {
				/* translators: %s: folder, for example /old/. */
				return sprintf( __( 'A new copy of WordPress appeared: %s. Tick it to close it, or leave it without a tick if it is a working folder, and save.', 'helloadmin-guard' ), '/' . $name . '/' );
			}
		}
		return '';
	}

	/**
	 * Is the gap closed now, by anyone? Asks each copy found as a visitor; open when one of them answers, except the
	 * working folders left without a tick on purpose (left_open()).
	 * Closed when there is no copy at all. Keeps the answers for the card for a day.
	 *
	 * @return bool|null
	 */
	public function probe() {
		$copies = self::copies();
		if ( ! $copies ) {
			return true;
		}
		$reach  = array();
		$result = null;
		$home   = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		$home   = trailingslashit( '' === $home ? '/' : $home );
		$root   = self::root();
		$left   = $this->left_open();
		foreach ( array_keys( $copies ) as $name ) {
			// The login page, and a plain file of WordPress: a copy with its login moved (or wp-includes PHP closed)
			// answers 404 on wp-login.php but still serves its files. Open when either answers.
			$paths = array( 'wp-login.php' );
			foreach ( array( 'wp-includes/css/buttons.min.css', 'wp-includes/js/wp-embed.min.js', 'wp-includes/js/jquery/jquery.min.js' ) as $file ) {
				if ( is_file( $root . $name . '/' . $file ) ) {
					$paths[] = $file;
					break;
				}
			}
			foreach ( $paths as $path ) {
				$answer = Probe::request( $home . rawurlencode( $name ) . '/' . $path );
				if ( null === $answer ) {
					continue;
				}
				$open           = ! in_array( $answer['code'], array( 401, 403, 404, 410 ), true );
				$reach[ $name ] = ! empty( $reach[ $name ] ) || $open;
				if ( $open ) {
					break;
				}
			}
			if ( isset( $reach[ $name ] ) && ! in_array( (string) $name, $left, true ) ) {
				$result = ( null === $result ? true : $result ) && ! $reach[ $name ];
			}
		}
		set_transient( self::REACH, $reach, DAY_IN_SECONDS );
		return $result;
	}

	/**
	 * What closes the gap when nothing needs closing.
	 *
	 * @return string
	 */
	public function covered_by() {
		return self::copies() ? '' : __( 'No copies of WordPress in the folders of the site', 'helloadmin-guard' );
	}

	/**
	 * The line of the panel when nothing needs closing.
	 *
	 * @return string
	 */
	public function covered_note() {
		return self::copies() ? '' : __( 'There are no copies of WordPress in the folders of the site. You can leave this off.', 'helloadmin-guard' );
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
	 * Place on the tab: right after the backups.
	 *
	 * @return int
	 */
	public function priority() {
		return 21;
	}

	/**
	 * Apache rules: one RedirectMatch for the ticked folders. No rules when none is ticked.
	 *
	 * @return string[]
	 */
	public function apache_rules() {
		$folders = $this->ticked();
		if ( ! $folders ) {
			return array();
		}
		return array(
			'<IfModule mod_alias.c>',
			'RedirectMatch 404 ^/' . self::prefix( home_url( '/' ), true ) . '(' . implode( '|', $folders ) . ')(/|$)',
			'</IfModule>',
		);
	}

	/**
	 * Nginx rules. Must stand above the PHP location: Nginx uses the first matching regex location.
	 *
	 * @return string[]
	 */
	public function nginx_rules() {
		$folders = $this->ticked();
		if ( ! $folders ) {
			return array();
		}
		return array(
			'location ~ "^/' . self::prefix( home_url( '/' ), true ) . '(' . implode( '|', $folders ) . ')(/|$)" { return 404; }',
		);
	}

	/**
	 * Ticked folders that are still on the disk, as regex fragments. Read from the saved values, not from fields():
	 * the rules are also built before translations load.
	 *
	 * @return string[]
	 */
	private function ticked() {
		$root    = self::root();
		$folders = array();
		foreach ( $this->saved_values() as $field => $value ) {
			$field = (string) $field;
			if ( '1' !== (string) $value || 0 !== strpos( $field, self::FIELD ) ) {
				continue;
			}
			$name = substr( $field, strlen( self::FIELD ) );
			if ( self::is_name( $name ) && '' !== $root && is_dir( $root . $name ) ) {
				$folders[] = str_replace( '\\-', '-', preg_quote( $name, '#' ) );
			}
		}
		sort( $folders );
		return $folders;
	}

	/**
	 * Copies of WordPress one level below the site root: folder => version and the time of the last change.
	 * A folder counts when it has wp-includes/version.php and wp-config.php or wp-load.php. The folders of this
	 * WordPress and the folder WordPress itself lives in (when it has its own folder) are skipped.
	 *
	 * @return array<string, array{version: string, time: int}>
	 */
	public static function copies() {
		static $found = null;
		if ( null !== $found ) {
			return $found;
		}
		$found = array();
		$root  = self::root();
		if ( '' === $root ) {
			return $found;
		}
		$own   = realpath( ABSPATH );
		$names = scandir( $root );
		foreach ( false === $names ? array() : $names as $name ) {
			$name = (string) $name;
			$dir  = $root . $name;
			if ( ! self::is_name( $name ) || in_array( $name, array( 'wp-admin', 'wp-includes', 'wp-content' ), true ) || ! is_dir( $dir ) || realpath( $dir ) === $own ) {
				continue;
			}
			$version_file = $dir . '/wp-includes/version.php';
			if ( ! is_file( $version_file ) || ( ! is_file( $dir . '/wp-config.php' ) && ! is_file( $dir . '/wp-load.php' ) ) ) {
				continue;
			}
			$code    = (string) file_get_contents( $version_file, false, null, 0, 4096 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a local file, first 4 KB.
			$version = preg_match( '/\$wp_version\s*=\s*[\'"]([0-9a-z.\-]+)[\'"]/i', $code, $m ) ? $m[1] : '';
			$times   = array();
			foreach ( array( $version_file, $dir . '/wp-config.php', $dir . '/wp-content' ) as $path ) {
				$time = file_exists( $path ) ? filemtime( $path ) : false;
				if ( false !== $time ) {
					$times[] = (int) $time;
				}
			}
			$found[ $name ] = array(
				'version' => $version,
				'time'    => $times ? max( $times ) : 0,
			);
		}
		ksort( $found, SORT_NATURAL | SORT_FLAG_CASE );
		return $found;
	}

	/**
	 * Folder of the site root on the disk, with a trailing slash, or empty when it cannot be read.
	 *
	 * @return string
	 */
	private static function root() {
		if ( ! function_exists( 'get_home_path' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		$root = trailingslashit( wp_normalize_path( (string) get_home_path() ) );
		return is_dir( $root ) && is_readable( $root ) ? $root : '';
	}

	/**
	 * A folder name the rules can carry safely: letters, digits, dot, dash, underscore; not hidden.
	 *
	 * @param string $name Folder name.
	 * @return bool
	 */
	private static function is_name( $name ) {
		return 1 === preg_match( '/^[A-Za-z0-9_-][A-Za-z0-9._-]*$/', $name );
	}
}
