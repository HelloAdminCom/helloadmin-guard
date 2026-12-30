<?php
/**
 * Setting: backups, database dumps and wp-config copies answer 404.
 *
 * @package HelloAdmin\Guard
 */

namespace HelloAdmin\Guard\Features;

use HelloAdmin\Guard\Htaccess_Feature;

use HelloAdmin\Guard\Probe;

defined( 'ABSPATH' ) || exit;

/**
 * A backup left after moving a site lets anyone download the whole site with its database.
 */
class Block_Backups extends Htaccess_Feature {

	/**
	 * Setting key.
	 *
	 * @return string
	 */
	public function id() {
		return 'block_backups';
	}

	/**
	 * Title next to the toggle.
	 *
	 * @return string
	 */
	public function title() {
		return __( 'Block backups and database dumps', 'helloadmin-guard' );
	}

	/**
	 * What it does.
	 *
	 * @return string
	 */
	public function what() {
		return __( 'The server answers 404 for database dumps and backups (.sql, .sql.gz, .sql.bz2, .sql.xz, .sqlite, .db, .dump, .bak, .old, .orig, .save, .wpress, Akeeba .jpa, files ending with ~), archives in the site root and in the content folder (backup.zip, site.tar.gz), every file whose name starts with wp-config and has a dot (wp-config.txt, wp-config.old, wp-config.php.save; WordPress still reads wp-config.php from the disk), Duplicator installer.php leftovers and the backup folders of UpdraftPlus, All-in-One WP Migration, Duplicator, BackWPup and WPvivid. A file like this left after a move can give away the whole site and its database.', 'helloadmin-guard' );
	}

	/**
	 * What may break.
	 *
	 * @return string
	 */
	public function may_break() {
		return __( 'If you share links to archives in the site root or the content folder, or to .sql and .bak files, they stop downloading. Archives in the uploads folder stay open. Backup plugins keep working: they read their folders from PHP, not through the browser.', 'helloadmin-guard' );
	}

	/**
	 * Section of the server rules article.
	 *
	 * @return string
	 */
	public function anchor() {
		return 'backups';
	}

	/**
	 * File names the rules close: dumps and backup extensions anywhere, archives in the root and the content folder.
	 */
	const DUMPS = '/\\.(sql|sql\\.gz|sql\\.zip|sql\\.bz2|sql\\.xz|sqlite|sqlite3|db|dump|bak|old|orig|save|wpress|jpa)$|~$|^wp-config[^\\/]*\\.[^\\/]*$/i';

	/**
	 * Archives, counted in the site root and the content folder only (as the rules).
	 */
	const ARCHIVES = '/\\.(zip|tar|tar\\.gz|tgz|gz|tar\\.bz2|tbz2|bz2|tar\\.xz|xz|7z|rar)$/i';

	/**
	 * Backup folders of plugins inside the content folder with a fixed name (the rules also close backupwordpress*,
	 * backwpup-* and uploads/backwpup*: found() looks for those by pattern).
	 */
	const FOLDERS = array( 'updraft', 'ai1wm-backups', 'backups-dup-lite', 'backups-dup-pro', 'backup-db', 'wpvividbackups' );

	/**
	 * A text field: the backups and dumps that are on the disk right now, so the admin can delete them. The rules
	 * close them for the browser, but the files stay and take space.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function fields() {
		$rows = array();
		foreach ( self::found() as $item ) {
			$rows[] = array(
				'strong'     => '',
				'label'      => $item['path'],
				/* translators: 1: file size, for example "12 MB", 2: date. */
				'note'       => sprintf( __( '%1$s · changed %2$s', 'helloadmin-guard' ), size_format( $item['size'], 1 ), wp_date( (string) get_option( 'date_format' ), $item['time'] ) ),
				'note_class' => 'hag-log-note',
			);
		}
		return array(
			'found' => array(
				'label'     => $rows ? __( 'The plugin found these extra files on the disk:', 'helloadmin-guard' ) : __( 'Found on the disk', 'helloadmin-guard' ),
				'type'      => 'info',
				'after'     => $rows ? array( __( 'What is in them and what they are for is not known. If they are no longer needed, delete them over SFTP or in the hosting file manager, or keep them outside the site folder.', 'helloadmin-guard' ) ) : array(),
				'rows'      => $rows,
				'rows_more' => 6,
				'files'     => true,
				'empty'     => __( 'No backups or database dumps were found in the site root and the content folder.', 'helloadmin-guard' ),
			),
		);
	}

	/**
	 * Backups and dumps on the disk: files in the site root and the content folder whose names the rules close,
	 * and the backup folders of plugins (one line per folder with its size). Biggest first, at most 50.
	 *
	 * @return array<int, array{path: string, size: int, time: int}>
	 */
	private static function found() {
		static $found = null;
		if ( null !== $found ) {
			return $found;
		}
		$found = array();
		if ( ! function_exists( 'get_home_path' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		$root    = trailingslashit( wp_normalize_path( (string) get_home_path() ) );
		$content = trailingslashit( wp_normalize_path( WP_CONTENT_DIR ) );
		foreach ( array_unique( array( $root, $content ) ) as $dir ) {
			$names = is_dir( $dir ) && is_readable( $dir ) ? scandir( $dir ) : false;
			foreach ( false === $names ? array() : $names as $name ) {
				$name = (string) $name;
				$file = $dir . $name;
				// wp-config-local.php and the like run as PHP (nothing to download) and are often real settings files.
				if ( '.php' === strtolower( substr( $name, -4 ) ) || ! is_file( $file ) || ! ( preg_match( self::DUMPS, $name ) || preg_match( self::ARCHIVES, $name ) ) ) {
					continue;
				}
				$found[] = array(
					'path' => '/' . ltrim( substr( $file, strlen( $root ) ), '/' ),
					'size' => (int) filesize( $file ),
					'time' => (int) filemtime( $file ),
				);
			}
		}
		$dirs = array();
		foreach ( self::FOLDERS as $folder ) {
			$dirs[] = $content . $folder;
		}
		// The folders the rules close by a name pattern: backupwordpress-<key>, backwpup-<key>, uploads/backwpup-<key>.
		foreach ( array( 'backupwordpress*', 'backwpup-*', 'uploads/backwpup*' ) as $pattern ) {
			$more = glob( $content . $pattern, GLOB_ONLYDIR );
			$dirs = array_merge( $dirs, false === $more ? array() : array_map( 'wp_normalize_path', $more ) );
		}
		foreach ( $dirs as $dir ) {
			if ( ! is_dir( $dir ) ) {
				continue;
			}
			$size  = 0;
			$time  = 0;
			$count = 0;
			$names = is_readable( $dir ) ? scandir( $dir ) : false;
			foreach ( false === $names ? array() : $names as $name ) {
				$file = $dir . '/' . $name;
				if ( is_file( $file ) && ! in_array( (string) $name, array( 'index.php', 'index.html', '.htaccess', 'web.config' ), true ) ) {
					$size += (int) filesize( $file );
					$time  = max( $time, (int) filemtime( $file ) );
					++$count;
				}
			}
			if ( $count ) {
				$found[] = array(
					'path' => '/' . ltrim( substr( $dir, strlen( $root ) ), '/' ) . '/',
					'size' => $size,
					'time' => $time,
				);
			}
		}
		usort(
			$found,
			static function ( $a, $b ) {
				return $b['size'] <=> $a['size'];
			}
		);
		$found = array_slice( $found, 0, 50 );
		return $found;
	}

	/**
	 * Is the gap closed now, by anyone?
	 *
	 * @return bool|null
	 */
	public function probe() {
		$path = Probe::file( 'hag-check.sql' );
		return '' === $path ? null : Probe::closed( $path );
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
		return 20;
	}

	/**
	 * Apache rules.
	 *
	 * @return string[]
	 */
	public function apache_rules() {
		$content = self::rel( content_url() );
		return array(
			'<IfModule mod_rewrite.c>',
			'RewriteEngine On',
			// Copies like wp-config.php.bak or "wp-config - Copy.php" have a dot; /wp-config-tips (a post) has none.
			'RewriteRule (^|/)wp-config[^/]*\\.[^/]*$ - [NC,R=404,L]',
			'RewriteRule \\.(sql|sql\\.gz|sql\\.zip|sql\\.bz2|sql\\.xz|sqlite|sqlite3|db|dump|bak|old|orig|save|wpress|jpa)$ - [NC,R=404,L]',
			'RewriteRule ~$ - [R=404,L]',
			'RewriteRule ^(' . $content . '/)?[^/]+\\.(zip|tar|tar\\.gz|tgz|gz|tar\\.bz2|tbz2|bz2|tar\\.xz|xz|7z|rar)$ - [NC,R=404,L]',
			'RewriteRule ^(installer|installer-backup)\\.php$ - [NC,R=404,L]',
			'RewriteRule ^' . $content . '/(updraft|ai1wm-backups|backups-dup-lite|backups-dup-pro|backup-db|backupwordpress[^/]*|backwpup-[^/]*|wpvividbackups|uploads/backwpup[^/]*)(/|$) - [NC,R=404,L]',
			'</IfModule>',
		);
	}

	/**
	 * Nginx rules.
	 *
	 * @return string[]
	 */
	public function nginx_rules() {
		$content = self::abs( content_url() );
		$root    = self::prefix( home_url( '/' ), true );
		return array(
			'location ~* /wp-config[^/]*\\.[^/]*$ { return 404; }',
			'location ~* \\.(sql|sql\\.gz|sql\\.zip|sql\\.bz2|sql\\.xz|sqlite|sqlite3|db|dump|bak|old|orig|save|wpress|jpa)$ { return 404; }',
			'location ~ ~$ { return 404; }',
			'location ~* ^/' . $root . '(' . self::rel( content_url() ) . '/)?[^/]+\\.(zip|tar|tar\\.gz|tgz|gz|tar\\.bz2|tbz2|bz2|tar\\.xz|xz|7z|rar)$ { return 404; }',
			'location ~* ^/' . $root . '(installer|installer-backup)\\.php$ { return 404; }',
			'location ~* ^/' . $content . '/(updraft|ai1wm-backups|backups-dup-lite|backups-dup-pro|backup-db|backupwordpress[^/]*|backwpup-[^/]*|wpvividbackups|uploads/backwpup[^/]*)(/|$) { return 404; }',
		);
	}
}
