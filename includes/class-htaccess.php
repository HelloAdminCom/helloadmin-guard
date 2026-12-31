<?php
/**
 * Writes the plugin's block of rules into the .htaccess file in the site root.
 *
 * @package HelloAdmin\Guard
 */

namespace HelloAdmin\Guard;

defined( 'ABSPATH' ) || exit;

/**
 * Every change goes the same way: save a copy of the file, write the block, open the home page. If the home page
 * answers with a server error, the old file is put back. The block sits at the top of the file, before the
 * WordPress rules, between "# BEGIN HelloAdmin Guard" and "# END HelloAdmin Guard".
 */
class Htaccess {

	const MARKER = 'HelloAdmin Guard';

	/**
	 * Option with the file as it was before the last change: array( 'time' => int, 'content' => string ).
	 * Kept in the database, not as a file, so nobody can download it from the site.
	 */
	const BACKUP_OPTION = 'helloadmin_guard_htaccess_backup';

	/**
	 * Option with the ids of the settings whose rules are in .htaccess now. PHP skips headers the server already sends.
	 */
	const WRITTEN_OPTION = 'helloadmin_guard_rules_written';

	/**
	 * Option with the web server type seen on the last admin request: apache, nginx or other. WP-CLI runs without
	 * a web server, so it reads the type from here instead of guessing.
	 */
	const SERVER_OPTION = 'helloadmin_guard_server';

	/**
	 * Option with the MD5 of the rule lines that broke the home page last time. Self-heal does not write the same
	 * lines again by itself (it would break the site every few minutes); a save by the admin still tries.
	 */
	const BROKEN_OPTION = 'helloadmin_guard_rules_broken';

	/**
	 * Option with the MD5 of the rule lines that were written but could not be checked (the host blocks requests from
	 * the site to itself). Nobody knows whether they work, so see removed_unchecked().
	 */
	const UNCHECKED_OPTION = 'helloadmin_guard_rules_unchecked';

	/**
	 * Whether the block with rules that were never checked is gone from the file: probably the admin deleted it by hand
	 * because the site stopped opening.
	 *
	 * @param Feature[] $features Features whose rules the file should hold.
	 * @return bool
	 */
	public static function removed_unchecked( array $features ) {
		$lines = self::lines( array_filter( $features, array( __CLASS__, 'safe_rules' ) ) );
		return $lines && get_option( self::UNCHECKED_OPTION ) === md5( implode( "\n", $lines ) ) && ! self::ids_in_file();
	}

	/**
	 * Whether these rules broke the home page the last time they were written.
	 *
	 * @param Feature[] $features Features whose rules would be written.
	 * @return bool
	 */
	public static function known_broken( array $features ) {
		$lines = self::lines( array_filter( $features, array( __CLASS__, 'safe_rules' ) ) );
		return get_option( self::BROKEN_OPTION ) === md5( implode( "\n", $lines ) );
	}

	/**
	 * Are this setting's rules in .htaccess right now?
	 *
	 * @param string $id Setting id.
	 * @return bool
	 */
	public static function written( $id ) {
		return in_array( $id, (array) get_option( self::WRITTEN_OPTION, array() ), true );
	}

	/**
	 * Request header the server adds when it applies the header rules of a setting. Set with mod_headers, the same
	 * module that sends the response headers: when the module is off or the rules were removed, the request
	 * arrives without it and PHP sends the headers itself. Dashes only: Apache drops header names with
	 * underscores before PHP sees them.
	 *
	 * @param string $id Feature id.
	 * @return string
	 */
	public static function flag_header( $id ) {
		return 'X-Helloadmin-Guard-' . str_replace( '_', '-', $id );
	}

	/**
	 * Whether the server applied the header rules of a setting to this request (see flag_header()). A visitor
	 * can send the header himself, but that only matters where mod_headers is off, and only for his own page.
	 *
	 * @param string $id Feature id.
	 * @return bool
	 */
	public static function served( $id ) {
		$key = 'HTTP_' . strtoupper( str_replace( '-', '_', self::flag_header( $id ) ) );
		// Each internal redirect (for example index.php, then an ErrorDocument) adds one more REDIRECT_ prefix.
		return ! empty( $_SERVER[ $key ] ) || ! empty( $_SERVER[ 'REDIRECT_' . $key ] ) || ! empty( $_SERVER[ 'REDIRECT_REDIRECT_' . $key ] );
	}

	/**
	 * Ids of the settings whose rules are in the plugin block of .htaccess now, read from the file itself
	 * (each part of the block starts with "# <id>"). The file may come from another copy of the site. When the file
	 * holds more than one block (pasted twice by hand), the ids of all blocks count: their rules all work.
	 *
	 * @return string[]
	 */
	public static function ids_in_file() {
		$fs   = self::fs();
		$path = self::path();
		if ( ! $fs->exists( $path ) ) {
			return array();
		}
		$pattern = '/' . preg_quote( '# BEGIN ' . self::MARKER, '/' ) . '(.*?)' . preg_quote( '# END ' . self::MARKER, '/' ) . '/s';
		if ( ! preg_match_all( $pattern, (string) $fs->get_contents( $path ), $blocks ) ) {
			return array();
		}
		preg_match_all( '/^# ([a-z0-9_]+)\s*$/m', implode( "\n", $blocks[1] ), $ids );
		return array_values( array_unique( $ids[1] ) );
	}

	/**
	 * Settings to save after a failed sync. The file did not change, so the switches must match it: a setting
	 * whose rules are still in the file stays on (turning off login_url while its POST block stays would
	 * lock the admin out), and a server rule setting that could not be written stays off. General settings
	 * work in PHP without their rules, so they may stay on.
	 *
	 * @param array<string, bool>   $enabled Settings about to be saved as on.
	 * @param array<string, object> $tried   Features whose rules were to be written, by id.
	 * @param \WP_Error             $error   Result of sync().
	 * @return array<string, bool>
	 */
	public static function settle( array $enabled, array $tried, \WP_Error $error ) {
		if ( 'not_checked' === $error->get_error_code() ) {
			return $enabled;
		}
		$written = (array) get_option( self::WRITTEN_OPTION, array() );
		foreach ( $tried as $id => $feature ) {
			if ( $feature instanceof Htaccess_Feature && ! in_array( $id, $written, true ) ) {
				unset( $enabled[ $id ] );
			}
		}
		foreach ( $written as $id ) {
			$enabled[ (string) $id ] = true;
		}
		return $enabled;
	}

	/**
	 * Remembers which settings have their rules in the file.
	 *
	 * @param Feature[] $features Features whose rules were written.
	 * @return void
	 */
	private static function remember( array $features ) {
		$ids = array();
		foreach ( $features as $feature ) {
			if ( ! $feature->runs_while_off() ) {
				$ids[] = $feature->id(); // Rules of a setting that is off must not turn it on in settle().
			}
		}
		update_option( self::WRITTEN_OPTION, $ids, true );
	}

	/**
	 * Server type assumed for a while (WP-CLI has no web server to detect), or null.
	 *
	 * @var string|null
	 */
	private static $assumed = null;

	/**
	 * Assumes a server type until called with null (tests, or code that knows the server better than the request).
	 * Unlike setting the global $is_apache, it is undone right after.
	 *
	 * @param string|null $server apache, nginx, other or null to stop assuming.
	 * @return void
	 */
	public static function assume_server( $server ) {
		self::$assumed = $server;
	}

	/**
	 * Web server type: apache (also LiteSpeed), nginx or other. In WP-CLI: the type seen on the last admin request
	 * (or set with --server), unknown when the admin area was never opened. An existing .htaccess file proves
	 * nothing: Nginx sites often keep one from an old host.
	 *
	 * @return string
	 */
	public static function server() {
		global $is_apache, $is_nginx;
		if ( null !== self::$assumed ) {
			return self::$assumed;
		}
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			$seen = get_option( self::SERVER_OPTION, '' );
			return in_array( $seen, self::SERVERS, true ) ? (string) $seen : 'unknown';
		}
		if ( $is_apache ) {
			return 'apache';
		}
		return $is_nginx ? 'nginx' : 'other';
	}

	/**
	 * Server types that can be remembered.
	 */
	const SERVERS = array( 'apache', 'nginx', 'other' );

	/**
	 * Remembers the web server of this request for WP-CLI. Runs on admin requests; writes only when it changed.
	 *
	 * @return void
	 */
	public static function remember_server() {
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			return;
		}
		self::set_server( self::server() );
	}

	/**
	 * Stores the server type (from an admin request, or from wp helloadmin-guard --server).
	 *
	 * @param string $server apache, nginx or other.
	 * @return bool False for an unknown type.
	 */
	public static function set_server( $server ) {
		if ( ! in_array( $server, self::SERVERS, true ) ) {
			return false;
		}
		if ( get_option( self::SERVER_OPTION, '' ) !== $server ) {
			update_option( self::SERVER_OPTION, $server, false );
		}
		return true;
	}

	/**
	 * Full path of the .htaccess file in the site root.
	 *
	 * @return string
	 */
	public static function path() {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		return get_home_path() . '.htaccess';
	}

	/**
	 * Direct file access. The file is in the site root and PHP already writes it for permalinks, like core does.
	 *
	 * @return \WP_Filesystem_Direct
	 */
	private static function fs() {
		require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';
		return new \WP_Filesystem_Direct( null );
	}

	/**
	 * Can the plugin write the file (or create it)?
	 *
	 * @return bool
	 */
	public static function writable() {
		$fs   = self::fs();
		$path = self::path();
		return $fs->exists( $path ) ? $fs->is_writable( $path ) : $fs->is_writable( dirname( $path ) );
	}

	/**
	 * Whether every rule line of a feature is one plain line. Some rules are built from values in the database
	 * (the site address in siteurl and home). A line break or another control character there would add a
	 * directive of someone else's choice to .htaccess, for example php_value auto_prepend_file. Such a feature
	 * is left out of the file, so it stays off.
	 *
	 * @param Feature $feature Feature.
	 * @return bool
	 */
	public static function safe_rules( $feature ) {
		foreach ( $feature->apache_rules() as $line ) {
			if ( ! is_string( $line ) || preg_match( '/[\x00-\x08\x0A-\x1F\x7F]/', $line ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Whether the plugin block in the file is exactly the block these features would write. False when rules were
	 * removed, edited or added by hand, by another plugin or with a file copied from another site. A second block
	 * also counts as a mismatch: the next sync writes one block and removes the rest.
	 *
	 * @param Feature[] $features Enabled features with server rules.
	 * @return bool
	 */
	public static function block_matches( array $features ) {
		$fs      = self::fs();
		$path    = self::path();
		$content = $fs->exists( $path ) ? str_replace( "\r\n", "\n", (string) $fs->get_contents( $path ) ) : '';
		$lines   = self::lines( array_filter( $features, array( __CLASS__, 'safe_rules' ) ) );
		$pattern = '/' . preg_quote( '# BEGIN ' . self::MARKER, '/' ) . '.*?' . preg_quote( '# END ' . self::MARKER, '/' ) . '/s';
		$count   = preg_match_all( $pattern, $content, $blocks );
		if ( $count > 1 ) {
			return false;
		}
		$found = $count ? $blocks[0][0] : '';
		if ( ! $lines ) {
			return '' === $found;
		}
		return trim( self::build( '', $lines ) ) === $found;
	}

	/**
	 * Lines of the block for the given features, each part signed with the feature id.
	 *
	 * @param Feature[] $features Enabled features.
	 * @return string[]
	 */
	public static function lines( array $features ) {
		$lines = array();
		foreach ( $features as $feature ) {
			$lines[] = '# ' . $feature->id();
			foreach ( $feature->apache_rules() as $line ) {
				$lines[] = $line;
			}
		}
		return $lines;
	}

	/**
	 * Writes the block for the given features (an empty list removes it) and checks that the site still opens.
	 *
	 * Every writer goes through here (settings page, WP-CLI, updates, activation, the repair on admin and login
	 * pages), so one lock keeps two requests from writing and checking the file at the same time.
	 *
	 * @param Feature[] $features Enabled features.
	 * @param int       $wait     Seconds to wait for another request that is writing the file; 0 = give up at once.
	 * @return true|\WP_Error Error codes: not_apache, not_writable, write_failed, site_broken (file restored),
	 *                        not_checked (rules kept, but the home page could not be loaded to check them),
	 *                        busy (another request was writing the file; nothing changed),
	 *                        maintenance (WordPress is installing updates; nothing changed).
	 */
	public static function sync( array $features, $wait = 15 ) {
		// While WordPress installs updates every page answers 503: the check after writing would take the new rules
		// for broken, put the old file back and remember the rules as "breaking the site". Removing needs no check.
		if ( $features && self::maintenance() ) {
			return new \WP_Error( 'maintenance' );
		}
		$lock = self::lock( $wait );
		if ( false === $lock ) {
			return new \WP_Error( 'busy' );
		}
		try {
			return self::write( $features );
		} finally {
			if ( true === $lock ) {
				self::unlock();
			}
		}
	}

	/**
	 * Whether WordPress is installing updates right now: the .maintenance file in the site root, younger than 10
	 * minutes, the same test as wp_is_maintenance_mode(). That core function is not used: WP-CLI makes it answer
	 * false through the enable_maintenance_mode filter, while the site itself answers 503 to every visitor. The file
	 * is read, not run: the time comes from its $upgrading line, or from the file time.
	 *
	 * @return bool
	 */
	public static function maintenance() {
		$path = ABSPATH . '.maintenance';
		if ( ! is_file( $path ) || ! is_readable( $path ) ) {
			return false;
		}
		$text = (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a local file of a few bytes.
		$time = preg_match( '/\$upgrading\s*=\s*(\d+)/', $text, $match ) ? (int) $match[1] : (int) filemtime( $path );
		return time() - $time < 10 * MINUTE_IN_SECONDS;
	}

	/**
	 * MySQL named lock for this .htaccess file (GET_LOCK). The name comes from the file path, so sites of a network
	 * that share one file share the lock. The database frees it by itself when the request ends, so a request that
	 * dies while writing cannot leave the lock behind.
	 *
	 * @param int $wait Seconds to wait.
	 * @return bool|null True when taken, false when another request holds it, null when the database has no named
	 *                   locks (then the file is written without one, as before 0.7.2).
	 */
	private static function lock( $wait ) {
		global $wpdb;
		// Persistent MySQL connections (p: in DB_HOST) outlive the request, so a lock of a request that died would stay
		// with a reused connection: write without the lock there, as before 0.7.2.
		if ( defined( 'DB_HOST' ) && 0 === strpos( (string) DB_HOST, 'p:' ) ) {
			return null;
		}
		// HyperDB and LudicrousDB send SELECTs to replicas: the lock must be taken and freed on the primary.
		if ( method_exists( $wpdb, 'send_reads_to_masters' ) ) {
			$wpdb->send_reads_to_masters();
		}
		$shown = $wpdb->hide_errors();
		$got   = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', self::lock_name(), max( 0, (int) $wait ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a lock, not data.
		if ( $shown ) {
			$wpdb->show_errors();
		}
		return null === $got ? null : '1' === (string) $got;
	}

	/**
	 * Frees the lock taken by lock().
	 *
	 * @return void
	 */
	private static function unlock() {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', self::lock_name() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a lock, not data.
	}

	/**
	 * Name of the lock: at most 64 characters in MySQL.
	 *
	 * @return string
	 */
	private static function lock_name() {
		return 'hag_htaccess_' . md5( self::path() );
	}

	/**
	 * Writes the block and checks the site; the caller holds the lock.
	 *
	 * @param Feature[] $features Enabled features.
	 * @return true|\WP_Error See sync().
	 */
	private static function write( array $features ) {
		$features = array_filter( $features, array( __CLASS__, 'safe_rules' ) );
		$lines    = self::lines( $features );
		// Removing always works, also from WP-CLI where the server type is unknown (plugin deactivated there).
		if ( $lines && 'apache' !== self::server() ) {
			return new \WP_Error( 'not_apache' );
		}

		$fs     = self::fs();
		$path   = self::path();
		$before = $fs->exists( $path ) ? (string) $fs->get_contents( $path ) : '';
		$after  = self::build( $before, $lines );
		if ( $after === $before ) {
			// The file already holds these rules (for example the admin put them back by hand after fixing the server):
			// they are not "known to break the site" any more.
			self::remember( $features );
			delete_option( self::BROKEN_OPTION );
			return true;
		}
		if ( ! self::writable() ) {
			return new \WP_Error( 'not_writable' );
		}

		update_option(
			self::BACKUP_OPTION,
			array(
				'time'    => time(),
				'content' => $before,
			),
			false
		);
		// Keep the file's own permissions. Passing them also avoids FS_CHMOD_FILE, defined only by WP_Filesystem().
		$mode = $fs->exists( $path ) ? ( fileperms( $path ) & 0777 ) : 0644;
		if ( ! $fs->put_contents( $path, $after, $mode ) ) {
			return new \WP_Error( 'write_failed' );
		}

		if ( ! $lines ) {
			self::remember( array() );
			delete_option( self::BROKEN_OPTION );
			return true;
		}
		$check = self::site_responds();
		if ( false === $check && self::maintenance() ) {
			// Updates started while the home page was being checked: its 503 says nothing about the rules. The old
			// file goes back, the rules are not remembered as broken.
			return $fs->put_contents( $path, $before, $mode ) ? new \WP_Error( 'maintenance' ) : new \WP_Error( 'restore_failed' );
		}
		if ( false === $check ) {
			update_option( self::BROKEN_OPTION, md5( implode( "\n", $lines ) ), false );
			// If even the old file cannot be written back, say so: the site may be down until it is fixed by hand.
			if ( $fs->put_contents( $path, $before, $mode ) ) {
				return new \WP_Error( 'site_broken' );
			}
			// The new rules stay in the file, so their settings stay on: the page shows what the file really does,
			// and turning one off removes its lines once the file is writable again.
			self::remember( $features );
			return new \WP_Error( 'restore_failed' );
		}
		self::remember( $features );
		delete_option( self::BROKEN_OPTION );
		if ( null === $check ) {
			update_option( self::UNCHECKED_OPTION, md5( implode( "\n", $lines ) ), false );
		} else {
			delete_option( self::UNCHECKED_OPTION );
		}
		return null === $check ? new \WP_Error( 'not_checked' ) : true;
	}

	/**
	 * The file content with our block replaced, added at the top, or removed when there are no lines.
	 *
	 * @param string   $content Current file content.
	 * @param string[] $lines   Block lines.
	 * @return string
	 */
	public static function build( $content, array $lines ) {
		$begin   = '# BEGIN ' . self::MARKER;
		$end     = '# END ' . self::MARKER;
		$pattern = '/' . preg_quote( $begin, '/' ) . '.*?' . preg_quote( $end, '/' ) . '\R*/s';
		$content = (string) preg_replace( $pattern, '', $content );
		if ( ! $lines ) {
			return $content;
		}

		$block = array_merge(
			array(
				$begin,
				// Not translated: the file must not change when the admin language changes.
				'# Written by the HelloAdmin Guard plugin (Advanced tab). Changes here are overwritten when its settings are saved.',
			),
			$lines,
			array( $end )
		);
		return implode( "\n", $block ) . "\n\n" . ltrim( $content );
	}

	/**
	 * Opens the home page from the server itself, over https and over plain http, following redirects by hand.
	 *
	 * @return bool|null True if it answers without a server error, false on a 5xx answer or a redirect loop, null if
	 *                   it cannot be reached (some hosts block requests from a site to itself).
	 */
	public static function site_responds() {
		// All requests of one check share 20 seconds, so a slow site cannot stretch a save past max_execution_time.
		self::$deadline = microtime( true ) + 20;
		$home           = add_query_arg( 'helloadmin-guard-check', (string) time(), home_url( '/' ) );
		$result         = self::follow( $home );
		if ( true === $result && 0 === strpos( $home, 'https://' ) && false === self::follow( set_url_scheme( $home, 'http' ) ) ) {
			// A redirect rule may loop only for plain http visitors (a proxy that talks to the server over http).
			$result = false;
		}
		self::$deadline = 0.0;
		return $result;
	}

	/**
	 * Time limit of the running check (0: none).
	 *
	 * @var float
	 */
	private static $deadline = 0.0;

	/**
	 * Requests a URL and follows up to 5 redirects.
	 *
	 * @param string $url URL to open.
	 * @return bool|null True on an answer below 500 (a redirect to another host counts as one), false on 5xx or more than
	 *                   5 redirects, null if unreachable.
	 */
	private static function follow( $url ) {
		for ( $hop = 0; $hop <= 5; $hop++ ) {
			$left = self::$deadline > 0 ? self::$deadline - microtime( true ) : 10.0;
			if ( $left < 1 ) {
				return null; // Out of time: the answer is unknown, not bad.
			}
			$response = wp_remote_get(
				$url,
				array(
					'timeout'     => min( 10.0, $left ),
					'redirection' => 0,
					/** This filter is documented in wp-includes/class-wp-http-streams.php */
					'sslverify'   => apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core filter.
				)
			);
			if ( is_wp_error( $response ) ) {
				return null;
			}
			$code     = (int) wp_remote_retrieve_response_code( $response );
			$location = (string) wp_remote_retrieve_header( $response, 'location' );
			if ( $code < 300 || $code >= 400 || '' === $location ) {
				return $code < 500;
			}
			$url = \WP_Http::make_absolute_url( $location, $url );
			// Only this site's own addresses are followed: the check must not become a request to another host.
			if ( ! self::own_host( $url ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether a URL is on the site's own host (home or siteurl, with or without www.).
	 *
	 * @param string $url Absolute URL.
	 * @return bool
	 */
	private static function own_host( $url ) {
		$strip = static function ( $address ) {
			return (string) preg_replace( '/^www\\./', '', strtolower( (string) wp_parse_url( (string) $address, PHP_URL_HOST ) ) );
		};
		$host  = $strip( $url );
		return '' !== $host && in_array( $host, array( $strip( get_option( 'home' ) ), $strip( get_option( 'siteurl' ) ) ), true );
	}
}
