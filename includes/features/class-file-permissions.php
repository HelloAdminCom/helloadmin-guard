<?php
/**
 * Setting: e-mail about unsafe file permissions (the card shows them always, nothing is changed).
 *
 * @package HelloAdmin\Guard
 */

namespace HelloAdmin\Guard\Features;

use HelloAdmin\Guard\Feature;
use HelloAdmin\Guard\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Looks at the permissions of the files and folders that matter (wp-config.php, .htaccess, the PHP files in the
 * site root, the site root, wp-admin, wp-includes, wp-content, uploads, plugins, mu-plugins, themes, and the folder
 * of every plugin and theme, one level only) and finds two things:
 *
 * - "write": anyone on the server may change it (the last digit is 2, 3, 6 or 7, like 777 or 666). On shared
 *   hosting that means other accounts of the same server, and a hacked neighbour site can write into yours;
 * - "read": wp-config.php with the database password can be read by anyone on the server (644). Reported only when
 *   PHP runs as the owner of the file: then 600 is safe and the site keeps working. When PHP runs as another user,
 *   the hosting needs the file readable, and the card says nothing about it.
 *
 * The plugin changes no permissions (on some hosting a wrong value makes the site stop opening); the card says what
 * to set, with the command and the file manager steps. The check reads file data only, at most once an hour.
 */
class File_Permissions extends Feature {

	/**
	 * Option with the problems found last time: "path|kind" => kind. Signed (Feature::save_list()).
	 */
	const LIST_OPTION = 'helloadmin_guard_file_permissions';

	/**
	 * Option with the time of the last check.
	 */
	const CHECKED_OPTION = 'helloadmin_guard_file_permissions_checked';

	/**
	 * Most paths taken from one folder (root PHP files, plugin folders, theme folders): keeps the hourly check small.
	 */
	const MAX_LISTED = 300;

	/**
	 * From this many problems on, one line above the list says the permissions look wrong across the whole site.
	 */
	const MANY = 5;

	/**
	 * {@inheritDoc}
	 */
	public function id() {
		return 'file_permissions';
	}

	/**
	 * {@inheritDoc}
	 */
	public function title() {
		return __( 'E-mail me about unsafe file and folder permissions', 'helloadmin-guard' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function what() {
		return __( 'Checks the permissions of wp-config.php, .htaccess, the PHP files in the site root, the site root and the wp-admin, wp-includes, wp-content, uploads, plugins, mu-plugins and themes folders, and the folder of every plugin and theme (one level, not every file inside). Unsafe ones are listed on this card with the value to set: files and folders anyone on the server may change, and wp-config.php with the database password that anyone on the server may read. On shared hosting "anyone" means the other accounts of the same server too. When you turn this on, the administration address (Settings → General) gets one e-mail with the problems found right now, and later an e-mail each time a new one shows up.', 'helloadmin-guard' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function may_break() {
		return __( 'Nothing stops working: the plugin changes no permissions, it only shows them. Change them yourself over FTP or in the hosting file manager; if the site stops opening after a change, set the old value back and ask the hosting which value it needs.', 'helloadmin-guard' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function undo() {
		return __( 'Turn this off and save. No files are changed.', 'helloadmin-guard' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function group() {
		return 'files';
	}

	/**
	 * Sends e-mails, nothing to check from outside.
	 *
	 * @return bool
	 */
	public function is_alert() {
		return true;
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
	 * Place on the tab: after the abandoned plugins alert.
	 *
	 * @return int
	 */
	public function priority() {
		return 48;
	}

	/**
	 * Extra address for the alert.
	 *
	 * @return array<string, array<string, string>>
	 */
	public function fields() {
		return self::email_field();
	}

	/**
	 * Keeps only valid e-mail addresses (up to Feature::MAX_EMAILS).
	 *
	 * @param string $field Field name.
	 * @param mixed  $value Raw value.
	 * @return string
	 */
	public function sanitize_field( $field, $value ) {
		unset( $field );
		return Feature::clean_email( $value );
	}

	/**
	 * The problems found now, as lines on the card, each with the value to set.
	 *
	 * @return string[]
	 */
	public function warnings() {
		if ( self::on_windows() ) {
			return array( __( 'This server runs Windows: file permissions work differently there and are not checked.', 'helloadmin-guard' ) );
		}
		$found = self::found();
		$lines = count( $found ) >= self::MANY ? array( self::many_html() ) : array();
		foreach ( $found as $item ) {
			$lines[] = self::describe( $item );
		}
		return $lines;
	}

	/**
	 * Adds the regular check (after every login, on admin pages, at least once an hour while the site gets visits).
	 *
	 * @param Settings $settings Plugin settings.
	 * @return void
	 */
	public function enable( Settings $settings ) {
		$this->watch( array( $this, 'check' ), self::CHECKED_OPTION );
	}

	/**
	 * Sends one e-mail with what is found right now, then remembers it, so later e-mails name only new problems.
	 *
	 * @return void
	 */
	public function switched_on() {
		$found = self::found();
		self::save_list( self::LIST_OPTION, self::keys( $found ) );
		$this->send_alert( $found, true );
	}

	/**
	 * The stored list holds no salted values: after new salts it is only signed again.
	 *
	 * @return array<string, callable|null>
	 */
	public function signed_lists() {
		return array( self::LIST_OPTION => null );
	}

	/**
	 * Compares the problems found now with the stored list and e-mails about the new ones.
	 *
	 * @return void
	 */
	public function check() {
		$found               = self::found();
		$now                 = self::keys( $found );
		list( $known, $bad ) = self::load_list( self::LIST_OPTION );
		if ( $now === $known && ! $bad ) {
			return;
		}
		// No list at all (the card came with an update and was never switched on by hand): start quietly from what is
		// there. A list that is there but changed outside the plugin must not silence the alert: every finding is new.
		$first = null === get_option( self::LIST_OPTION, null );
		if ( ! self::claim_list( self::LIST_OPTION, $now ) || $first ) {
			return; // Or a parallel request stored it first and sends the e-mail.
		}
		$new = array();
		foreach ( $found as $key => $item ) {
			if ( $bad || ! isset( $known[ $key ] ) ) {
				$new[ $key ] = $item;
			}
		}
		if ( $new ) {
			$this->send_alert( $new );
		}
	}

	/**
	 * Unsafe permissions right now: "path|kind" => path relative to the site root, kind, current mode, mode to set.
	 *
	 * @return array<string, array{path: string, kind: string, mode: string, set: string}>
	 */
	public static function found() {
		$found = array();
		if ( self::on_windows() ) {
			return $found;
		}
		if ( ! function_exists( 'get_home_path' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		$root    = trailingslashit( wp_normalize_path( (string) get_home_path() ) );
		$abspath = trailingslashit( wp_normalize_path( ABSPATH ) );
		$content = trailingslashit( wp_normalize_path( WP_CONTENT_DIR ) );
		$uploads = wp_upload_dir( null, false );
		// WordPress reads wp-config.php from its own folder or the one above it.
		$config = is_file( $abspath . 'wp-config.php' ) ? $abspath . 'wp-config.php' : dirname( $abspath ) . '/wp-config.php';
		$paths  = array(
			$config                   => 'config',
			$root . '.htaccess'       => 'file',
			$root . 'index.php'       => 'file',
			$root                     => 'dir',
			$content                  => 'dir',
			trailingslashit( wp_normalize_path( (string) $uploads['basedir'] ) ) => 'dir',
			trailingslashit( wp_normalize_path( WP_PLUGIN_DIR ) ) => 'dir',
			trailingslashit( wp_normalize_path( get_theme_root() ) ) => 'dir',
			trailingslashit( wp_normalize_path( WPMU_PLUGIN_DIR ) ) => 'dir',
			$abspath . 'wp-admin/'    => 'dir',
			$abspath . 'wp-includes/' => 'dir',
		);
		// The PHP files in the site root (and in the WordPress folder when it lives in a subfolder), and the folder of
		// every plugin and theme, one level only: a folder uploaded by FTP with 777 shows up, the check stays small.
		$more   = array_merge(
			self::list_paths( $root . '*.php', 'file' ),
			$abspath !== $root ? self::list_paths( $abspath . '*.php', 'file' ) : array(),
			self::list_paths( trailingslashit( wp_normalize_path( WP_PLUGIN_DIR ) ) . '*', 'dir' ),
			self::list_paths( trailingslashit( wp_normalize_path( get_theme_root() ) ) . '*', 'dir' )
		);
		$paths += $more;
		foreach ( $paths as $path => $type ) {
			$path  = (string) $path;
			$perms = file_exists( $path ) ? fileperms( $path ) : false;
			if ( false === $perms ) {
				continue;
			}
			$mode = substr( sprintf( '%o', $perms ), -3 );
			$show = self::show_path( $path, $root );
			if ( $perms & 0002 ) {
				$found[ $show . '|write' ] = array(
					'path' => $show,
					'kind' => 'write',
					'mode' => $mode,
					'set'  => 'dir' === $type ? '755' : ( 'config' === $type ? self::config_mode( $path ) : '644' ),
				);
			} elseif ( 'config' === $type && ( $perms & 0004 ) && self::php_owns( $path ) ) {
				$found[ $show . '|read' ] = array(
					'path' => $show,
					'kind' => 'read',
					'mode' => $mode,
					'set'  => '600',
				);
			}
		}
		return $found;
	}

	/**
	 * Files or folders matching a pattern, at most MAX_LISTED of them, as path => type (folders with a trailing slash).
	 *
	 * @param string $pattern glob() pattern.
	 * @param string $type    'file' or 'dir'.
	 * @return array<string, string>
	 */
	private static function list_paths( $pattern, $type ) {
		$list = glob( $pattern, 'dir' === $type ? GLOB_ONLYDIR : 0 );
		$out  = array();
		foreach ( is_array( $list ) ? array_slice( $list, 0, self::MAX_LISTED ) : array() as $path ) {
			$path = wp_normalize_path( (string) $path );
			if ( 'dir' === $type ) {
				$out[ trailingslashit( $path ) ] = 'dir';
			} elseif ( is_file( $path ) ) {
				$out[ $path ] = 'file';
			}
		}
		return $out;
	}

	/**
	 * Whether PHP runs as the owner of the site root: only then the commands with 755 and 644 are safe to give.
	 *
	 * @return bool
	 */
	private static function root_owned() {
		static $owned = null;
		if ( null === $owned ) {
			if ( ! function_exists( 'get_home_path' ) ) {
				require_once ABSPATH . 'wp-admin/includes/file.php';
			}
			$owned = self::php_owns( (string) get_home_path() );
		}
		return $owned;
	}

	/**
	 * Value to set for wp-config.php: 600 when PHP runs as its owner, 640 otherwise (the web server reads it through
	 * the group).
	 *
	 * @param string $path File.
	 * @return string
	 */
	private static function config_mode( $path ) {
		return self::php_owns( $path ) ? '600' : '640';
	}

	/**
	 * Whether PHP runs as the owner of the file (then it can read a file only its owner may read).
	 *
	 * @param string $path File.
	 * @return bool
	 */
	private static function php_owns( $path ) {
		$uid   = self::php_uid();
		$owner = fileowner( $path );
		return null !== $uid && false !== $owner && $uid === $owner;
	}

	/**
	 * User PHP runs as: from posix, or, where that extension is off, the owner of a file PHP creates for a moment.
	 *
	 * @return int|null Null when it cannot be told.
	 */
	private static function php_uid() {
		static $uid = false;
		if ( false !== $uid ) {
			return $uid;
		}
		$uid = null;
		if ( function_exists( 'posix_geteuid' ) ) {
			$uid = (int) posix_geteuid();
			return $uid;
		}
		$tmp = tempnam( get_temp_dir(), 'hag' );
		if ( false !== $tmp ) {
			$owner = fileowner( $tmp );
			$uid   = false === $owner ? null : (int) $owner;
			wp_delete_file( $tmp );
		}
		return $uid;
	}

	/**
	 * Path for the card: relative to the site root with a leading slash; the site root itself as "/"; a file above
	 * the root (wp-config.php moved one level up) by its name with "../".
	 *
	 * @param string $path Full path.
	 * @param string $root Site root with a trailing slash.
	 * @return string
	 */
	private static function show_path( $path, $root ) {
		if ( 0 === strpos( trailingslashit( $path ), $root ) ) {
			return '/' . ltrim( substr( $path, strlen( $root ) ), '/' );
		}
		// One level up (wp-config.php moved above the root) reads as ../name; anything else by its full path.
		return trailingslashit( wp_normalize_path( dirname( $path ) ) ) === trailingslashit( wp_normalize_path( dirname( $root ) ) ) ? '../' . basename( $path ) : $path;
	}

	/**
	 * Path for a chmod command run in the site root: the root itself as ".", a path in the root without the leading
	 * slash, ../name and full paths outside the root as they are.
	 *
	 * @param string $shown Path from show_path().
	 * @return string
	 */
	private static function command_path( $shown ) {
		if ( '/' === $shown ) {
			return '.';
		}
		if ( 0 === strpos( $shown, '../' ) ) {
			return $shown;
		}
		if ( ! function_exists( 'get_home_path' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		$relative = ltrim( $shown, '/' );
		return file_exists( trailingslashit( wp_normalize_path( (string) get_home_path() ) ) . $relative ) ? $relative : $shown;
	}

	/**
	 * Whether the server runs Windows.
	 *
	 * @return bool
	 */
	private static function on_windows() {
		return 'Windows' === PHP_OS_FAMILY;
	}

	/**
	 * The stored form of the findings: key => kind.
	 *
	 * @param array<string, array{path: string, kind: string, mode: string, set: string}> $found Findings.
	 * @return array<string, string>
	 */
	private static function keys( array $found ) {
		$keys = array();
		foreach ( $found as $key => $item ) {
			$keys[ $key ] = $item['kind'];
		}
		return $keys;
	}

	/**
	 * The text above a long list: the whole site fixed in one go instead of a command per path. Lines: the lead, the
	 * three commands, the way without SSH; or one line asking the hosting when PHP does not run as the owner.
	 *
	 * @return string[] Plain text.
	 */
	private static function many_lines() {
		if ( ! function_exists( 'get_home_path' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		$root    = trailingslashit( wp_normalize_path( (string) get_home_path() ) );
		$abspath = trailingslashit( wp_normalize_path( ABSPATH ) );
		$config  = is_file( $abspath . 'wp-config.php' ) ? $abspath . 'wp-config.php' : dirname( $abspath ) . '/wp-config.php';
		if ( ! self::root_owned() ) {
			// PHP runs as another user than the owner of the files (or that cannot be told): 755 and 644 would keep it
			// from writing uploads and updates, so the values are the hosting's call.
			return array( __( 'Permissions look wrong across the whole site. PHP on this server runs as another user than the owner of the files, so the right values depend on the hosting: ask the hosting support to fix them.', 'helloadmin-guard' ) );
		}
		return array(
			__( 'Permissions look wrong across the whole site. To fix them all at once, run these commands over SSH in the site root:', 'helloadmin-guard' ),
			'find . -type d -exec chmod 755 {} +',
			'find . -type f -exec chmod 644 {} +',
			// find gives wp-config.php 644 too: the third command closes it again.
			'chmod ' . self::config_mode( $config ) . ' ' . self::command_path( self::show_path( $config, $root ) ),
			__( 'If your hosting plan has no SSH, ask the hosting support to fix it.', 'helloadmin-guard' ),
		);
	}

	/**
	 * The text above a long list for the card: one block, the commands as code on lines of their own.
	 *
	 * @return string HTML.
	 */
	private static function many_html() {
		$lines = self::many_lines();
		if ( 1 === count( $lines ) ) {
			return esc_html( $lines[0] );
		}
		$out  = esc_html( array_shift( $lines ) );
		$last = esc_html( (string) array_pop( $lines ) );
		foreach ( $lines as $command ) {
			$out .= '<br><code>' . esc_html( $command ) . '</code>';
		}
		return $out . '<br>' . $last;
	}

	/**
	 * One finding as a line: what is wrong and what to set.
	 *
	 * @param array{path: string, kind: string, mode: string, set: string} $item Finding.
	 * @return string May hold <strong>.
	 */
	private static function describe( array $item ) {
		$path = '<strong>' . esc_html( $item['path'] ) . '</strong>';
		$why  = 'write' === $item['kind']
			/* translators: %s: permissions, for example 777. */
			? sprintf( __( 'permissions %s: anyone on the server may change it.', 'helloadmin-guard' ), $item['mode'] )
			/* translators: %s: permissions, for example 644. */
			: sprintf( __( 'permissions %s: anyone on the server may read the database password in it.', 'helloadmin-guard' ), $item['mode'] );
		if ( ! self::root_owned() ) {
			// PHP runs as another user than the owner of the files: a stricter value could stop uploads and updates.
			return $path . ' – ' . esc_html( $why ) . ' ' . esc_html__( 'Ask the hosting support which value it needs: PHP on this server runs as another user than the owner of the files.', 'helloadmin-guard' );
		}
		/* translators: 1: permissions to set, for example 600; 2: command; 3: permissions to set again (file manager). */
		$fix = sprintf( __( 'Set %1$s: over SSH %2$s, or in the hosting file manager: the file or folder → Permissions → %3$s.', 'helloadmin-guard' ), $item['set'], 'chmod ' . $item['set'] . ' ' . self::command_path( $item['path'] ), $item['set'] );
		return $path . ' – ' . esc_html( $why ) . ' ' . esc_html( $fix );
	}

	/**
	 * E-mail with the problems.
	 *
	 * @param array<string, array{path: string, kind: string, mode: string, set: string}> $items Findings.
	 * @param bool                                                                        $first The alert was just switched on.
	 * @return void
	 */
	private function send_alert( array $items, $first = false ) {
		$site = \HelloAdmin\Guard\Mail::site();
		$when = \HelloAdmin\Guard\Mail::time();
		if ( $first ) {
			/* translators: 1: site name and address, 2: tab and setting name, 3: date and time. */
			$lines = array( sprintf( __( 'On the site %1$s, the setting "**%2$s**" in the HelloAdmin Guard plugin was turned on (%3$s).', 'helloadmin-guard' ), $site, __( 'General', 'helloadmin-guard' ) . ' → ' . $this->title(), $when ), '' );
		} else {
			/* translators: 1: site name and address, 2: date and time. */
			$lines = array( sprintf( __( 'On the site %1$s, the file permissions changed (%2$s).', 'helloadmin-guard' ), $site, $when ), '' );
		}
		if ( $items ) {
			if ( count( $items ) >= self::MANY ) {
				$lines   = array_merge( $lines, self::many_lines() );
				$lines[] = '';
			}
			$lines[] = __( 'Unsafe permissions:', 'helloadmin-guard' );
			$n       = 0;
			foreach ( $items as $item ) {
				$lines[] = ( ++$n ) . '. ' . wp_strip_all_tags( self::describe( $item ) );
			}
		} else {
			$lines[] = __( 'No unsafe file permissions were found on this site right now.', 'helloadmin-guard' );
		}
		$lines[] = '';
		if ( $first ) {
			$lines[] = __( 'Later e-mails will name only problems that show up after this one.', 'helloadmin-guard' );
			$lines[] = '';
		}
		$lines[] = array(
			'bold' => __( 'Important!', 'helloadmin-guard' ),
			'text' => __( 'The plugin changes no permissions. Change them over FTP or in the hosting file manager; if the site stops opening after a change, set the old value back and ask the hosting which value it needs.', 'helloadmin-guard' ),
		);
		$count   = count( $items );
		if ( 0 === $count ) {
			$subject = __( 'File permissions check is on: nothing found', 'helloadmin-guard' );
		} else {
			/* translators: %d: number of problems. */
			$subject = sprintf( _n( '%d unsafe file permission', '%d unsafe file permissions', $count, 'helloadmin-guard' ), $count );
		}
		$this->send_alert_mail( $subject, $lines );
	}
}
