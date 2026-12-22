<?php
/**
 * Compares the WordPress files and the plugins from WordPress.org with the official checksums after every update.
 *
 * @package HelloAdmin\Guard
 */

namespace HelloAdmin\Guard\Features;

use HelloAdmin\Guard\Admin_Page;
use HelloAdmin\Guard\Atomic;
use HelloAdmin\Guard\Feature;
use HelloAdmin\Guard\Mail;
use HelloAdmin\Guard\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * When the check runs (an update can happen without anyone in the admin area):
 *
 * - after an update by any road that uses the WordPress upgrader: the Updates screen, the nightly automatic
 *   updates, WP-CLI (upgrader_process_complete, automatic_updates_complete);
 * - when the versions on the site changed without that hook: files copied by a deploy, the host's panel, SFTP, or
 *   an update that died before its end (the regular tick compares a fingerprint of the versions);
 * - once a day, for a file changed with no update at all;
 * - by the "Check now" link on the card.
 *
 * The check itself runs from WP-Cron (or the button), never while a visitor waits: it reads every file once. Long
 * checks go on in the next WP-Cron run (BUDGET seconds each). Results are kept in RESULT_OPTION; the findings that
 * were already e-mailed are kept, signed, in LIST_OPTION, so each finding is e-mailed once.
 */
class Checksums extends Feature {

	/**
	 * Option with the last result (not autoloaded).
	 */
	const RESULT_OPTION = 'helloadmin_guard_checksums';

	/**
	 * Signed list of the findings already e-mailed (finding key => 1).
	 */
	const LIST_OPTION = 'helloadmin_guard_checksums_mailed';

	/**
	 * Fingerprint of the versions the last check started from.
	 */
	const VERSIONS_OPTION = 'helloadmin_guard_checksums_versions';

	/**
	 * Option with the time of the last regular tick (Feature::watch()).
	 */
	const TICK_OPTION = 'helloadmin_guard_checksums_tick';

	/**
	 * WP-Cron hook of one check run.
	 */
	const HOOK = 'helloadmin_guard_checksums';

	/**
	 * Admin-post action of the "Check now" link.
	 */
	const ACTION = 'helloadmin_guard_checksums_now';

	/**
	 * The admin-post action of "Reinstall this version" (a plugin from WordPress.org, the same version).
	 */
	const REINSTALL = 'helloadmin_guard_reinstall';

	/**
	 * Option that marks a check run in progress (see run()).
	 */
	const RUN_LOCK = 'helloadmin_guard_checksums_lock';

	/**
	 * Set when a check must start from scratch; the run clears the old result itself, under its lock, so a run
	 * already going cannot write the old result back.
	 */
	const FRESH = 'helloadmin_guard_checksums_fresh';

	/**
	 * Seconds of work per run; the rest goes on in the next WP-Cron run.
	 */
	const BUDGET = 20;

	/**
	 * Most plugin names shown in the progress line (the next step checks about as many as this one did).
	 */
	const NEXT = 5;

	/**
	 * PHP files in the site root that belong to the site setup, not to WordPress (wp-config*.php is left out too).
	 */
	const ROOT_OWN = array( 'wordfence-waf.php', 'local-config.php', 'db-config.php' );

	/**
	 * Files of one kind listed in full; the rest is counted.
	 */
	const SHOW = 20;

	/**
	 * A .maintenance file older than this means the update stopped (WordPress itself ignores it after 10 minutes,
	 * but the file stays).
	 */
	const STUCK = 10 * MINUTE_IN_SECONDS;

	/**
	 * {@inheritDoc}
	 */
	public function id() {
		return 'checksums';
	}

	/**
	 * {@inheritDoc}
	 */
	public function title() {
		return __( 'Check WordPress and plugin files after updates', 'helloadmin-guard' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function what() {
		return __( 'An update that stops halfway leaves old and new files mixed, and the site shows a white screen or errors; a file changed by an attacker looks the same from outside. After every update (from the admin area, the automatic updates at night, WP-CLI, or files copied by your host or a deploy) and once a day, this setting compares the WordPress files and the plugins from WordPress.org with the official checksums from WordPress.org. The result is on this card; the administration address (Settings → General) gets an e-mail when a file differs, is missing, or a PHP file that is not part of WordPress shows up in the site root, wp-admin or wp-includes. Plugins from other places are not checked: WordPress.org has no checksums for them.', 'helloadmin-guard' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function may_break() {
		return __( 'Nothing changes on the site: files are only read. The check reads every WordPress file once, so it runs in the background (WP-Cron), not while a visitor waits for a page.', 'helloadmin-guard' );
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
		return 49;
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
	 * Hooks the triggers, the WP-Cron run and the "Check now" link.
	 *
	 * @param Settings $settings Plugin settings.
	 * @return void
	 */
	public function enable( Settings $settings ) {
		add_action( self::HOOK, array( $this, 'cron' ) );
		add_action( 'upgrader_process_complete', array( __CLASS__, 'soon' ), 99, 0 );
		add_action( 'automatic_updates_complete', array( __CLASS__, 'soon' ), 99, 0 );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle' ) );
		add_action( 'wp_ajax_' . self::ACTION, array( $this, 'step' ) );
		$this->watch( array( __CLASS__, 'tick' ), self::TICK_OPTION );
	}

	/**
	 * Hooks "Reinstall this version" also while the plugin is paused or the check is off: the File check tab keeps
	 * the buttons of the last result.
	 *
	 * @return void
	 */
	public static function register() {
		add_action( 'admin_post_' . self::REINSTALL, array( __CLASS__, 'reinstall' ) );
	}

	/**
	 * The first check right after the setting is turned on; it e-mails the result also when all files match.
	 *
	 * @return void
	 */
	public function switched_on() {
		// 'on': the run also forgets the list of mailed findings, under its lock (a finishing run cannot write it back).
		update_option( self::FRESH, 'on', false );
		update_option( self::VERSIONS_OPTION, 'first', false );
		self::soon();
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
	 * Plans a check in two minutes (the update finishes first), once.
	 *
	 * @return void
	 */
	public static function soon() {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_single_event( time() + 2 * MINUTE_IN_SECONDS, self::HOOK );
		}
	}

	/**
	 * Regular tick: a check when the versions changed without the upgrader, when an update is stuck in maintenance
	 * mode, or when the last check is a day old.
	 *
	 * @return void
	 */
	public static function tick() {
		$result = get_option( self::RESULT_OPTION );
		$last   = is_array( $result ) && isset( $result['checked'] ) ? (int) $result['checked'] : 0;
		if ( self::versions() !== get_option( self::VERSIONS_OPTION ) || null !== self::stuck_since() || time() - $last > DAY_IN_SECONDS ) {
			self::soon();
		}
	}

	/**
	 * "Check now": runs the check at once (as much as fits in the time budget) and goes back to the card.
	 *
	 * @return void
	 */
	public function handle() {
		if ( ! self::allowed() ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do this.', 'helloadmin-guard' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::ACTION );
		update_option( self::FRESH, 1, false );
		$this->run( 'button' );
		$back = wp_get_referer();
		wp_safe_redirect( $back && false !== strpos( $back, 'tab=checksums' ) ? $back : add_query_arg( array( 'page' => Admin_Page::SLUG ), admin_url( 'admin.php' ) ) . '#hag-checksums' );
		exit;
	}

	/**
	 * Address of "Reinstall this version" for a plugin, or '' when it cannot be done from here: not a WordPress.org
	 * plugin, this plugin itself (its code would be replaced while it runs), a developer copy under version control
	 * (the clean copy would wipe .git), file changes turned off (DISALLOW_FILE_MODS) or no right to update plugins.
	 *
	 * @param string $file Plugin file, for example akismet/akismet.php.
	 * @return string
	 */
	public static function reinstall_url( $file ) {
		if ( ! self::can_reinstall( $file ) ) {
			return '';
		}
		return wp_nonce_url( add_query_arg( 'plugin', rawurlencode( $file ), admin_url( 'admin-post.php?action=' . self::REINSTALL ) ), self::REINSTALL . '|' . $file );
	}

	/**
	 * Whether a plugin can be reinstalled from here (see reinstall_url()).
	 *
	 * @param string $file Plugin file.
	 * @return bool
	 */
	private static function can_reinstall( $file ) {
		return '' === self::reinstall_blocker( $file );
	}

	/**
	 * Why "Reinstall this version" is not offered for a component, in a few words, or '' when it is.
	 *
	 * @param string $key 'core' or a plugin file.
	 * @return string
	 */
	public static function reinstall_blocker( $key ) {
		if ( ! wp_is_file_mod_allowed( 'core' === $key ? 'reinstall_core' : 'reinstall_plugin' ) ) {
			return __( 'file changes are turned off on this site (DISALLOW_FILE_MODS)', 'helloadmin-guard' );
		}
		if ( 'core' === $key ) {
			return current_user_can( 'update_core' ) ? '' : __( 'your account cannot update WordPress', 'helloadmin-guard' );
		}
		if ( ! current_user_can( 'update_plugins' ) ) {
			return __( 'your account cannot update plugins', 'helloadmin-guard' );
		}
		if ( plugin_basename( HELLOADMIN_GUARD_FILE ) === $key ) {
			return __( 'this plugin cannot replace its own files while it is active', 'helloadmin-guard' );
		}
		if ( ! isset( self::wporg_plugins()[ $key ] ) ) {
			return __( 'not a WordPress.org plugin', 'helloadmin-guard' );
		}
		$dir = WP_PLUGIN_DIR . '/' . dirname( $key );
		foreach ( array( '.git', '.svn', '.hg' ) as $vcs ) {
			if ( file_exists( $dir . '/' . $vcs ) ) {
				/* translators: %s: folder name such as .git. */
				return sprintf( __( 'the folder is under version control (%s), a developer copy', 'helloadmin-guard' ), $vcs );
			}
		}
		return '';
	}

	/**
	 * "Reinstall this version": the plugin folder is replaced with a clean copy of the installed version from
	 * WordPress.org. Settings and data in the database stay, the plugin stays active; extra files in its folder go.
	 * The finished install starts a new check (upgrader_process_complete), the result line says how it went.
	 *
	 * @return void
	 */
	public static function reinstall() {
		$file = isset( $_GET['plugin'] ) ? sanitize_text_field( wp_unslash( $_GET['plugin'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked on the next line, the nonce is per plugin.
		check_admin_referer( self::REINSTALL . '|' . $file );
		if ( ! self::can_reinstall( $file ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do this.', 'helloadmin-guard' ), '', array( 'response' => 403 ) );
		}
		$plugin = self::wporg_plugins()[ $file ];
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$skin     = new \Automatic_Upgrader_Skin();
		$upgrader = new \Plugin_Upgrader( $skin );
		$package  = 'https://downloads.wordpress.org/plugin/' . rawurlencode( $plugin['slug'] ) . '.' . rawurlencode( $plugin['version'] ) . '.zip';
		// The same way WordPress runs a plugin update (Plugin_Upgrader::upgrade()), only with the zip of the installed
		// version: the old folder goes to wp-content/upgrade-temp-backup first and comes back by itself if the new
		// copy does not land (a broken download, a full disk, the time limit), so the plugin is never left half-copied.
		$upgrader->init();
		$upgrader->upgrade_strings();
		add_action( 'upgrader_process_complete', 'wp_clean_plugins_cache', 9, 0 );
		$done = $upgrader->run(
			array(
				'package'           => $package,
				'destination'       => WP_PLUGIN_DIR,
				'clear_destination' => true,
				'clear_working'     => true,
				'hook_extra'        => array(
					'plugin'      => $file,
					'type'        => 'plugin',
					'action'      => 'update',
					'temp_backup' => array(
						'slug' => dirname( $file ),
						'src'  => WP_PLUGIN_DIR,
						'dir'  => 'plugins',
					),
				),
			)
		);
		remove_action( 'upgrader_process_complete', 'wp_clean_plugins_cache', 9 );
		$done = is_array( $done ) ? true : $done;
		if ( true === $done ) {
			// The row of this plugin shows the reinstalled files at once, not the old findings until the next check.
			// Only when no check is running: a running one writes the result itself and would be overwritten.
			$until  = time() + 60;
			$locked = Atomic::lock( self::RUN_LOCK, $until );
			$result = $locked ? get_option( self::RESULT_OPTION ) : null;
			if ( is_array( $result ) && isset( $result['plugins'][ $file ] ) ) {
				$res = self::check_plugin( $file, $plugin['slug'], $plugin['version'] );
				if ( null === $res ) {
					unset( $result['plugins'][ $file ] );
				} else {
					$res['name']                = $plugin['name'];
					$res['version']             = $plugin['version'];
					$result['plugins'][ $file ] = $res;
				}
				update_option( self::RESULT_OPTION, $result, false );
			}
			if ( $locked ) {
				Atomic::release( self::RUN_LOCK, $until );
			}
			/* translators: 1: plugin name, 2: version. */
			add_settings_error( Settings::OPTION, 'helloadmin_guard_reinstall', sprintf( __( '%1$s %2$s was reinstalled from WordPress.org and its files were checked again. A check of the whole site runs in the background in a few minutes.', 'helloadmin-guard' ), $plugin['name'], $plugin['version'] ), 'success' );
		} else {
			$why = is_wp_error( $done ) ? $done->get_error_message() : implode( ' ', array_map( 'wp_strip_all_tags', (array) $skin->get_upgrade_messages() ) );
			/* translators: 1: plugin name, 2: version, 3: error from WordPress. */
			add_settings_error( Settings::OPTION, 'helloadmin_guard_reinstall', sprintf( __( '%1$s %2$s could not be reinstalled: %3$s Try Plugins → Add Plugin → Upload Plugin with the zip of this version (its WordPress.org page: Advanced View → Previous Versions).', 'helloadmin-guard' ), $plugin['name'], $plugin['version'], $why ), 'error' );
		}
		set_transient( 'settings_errors', get_settings_errors(), 30 );
		wp_safe_redirect( add_query_arg( 'settings-updated', '1', self::tab_url() ) );
		exit;
	}

	/**
	 * How many files the check found (changed, missing, extra), WordPress and plugins together.
	 *
	 * @param array<string, mixed> $result Check result.
	 * @return int
	 */
	private static function file_count( array $result ) {
		$groups = isset( $result['plugins'] ) ? array_values( (array) $result['plugins'] ) : array();
		if ( isset( $result['core'] ) ) {
			$groups[] = (array) $result['core'];
		}
		$n = 0;
		foreach ( $groups as $res ) {
			foreach ( array( 'modified', 'missing', 'extra' ) as $kind ) {
				$n += isset( $res[ $kind ] ) ? count( (array) $res[ $kind ] ) : 0;
			}
		}
		return $n;
	}

	/**
	 * Address of the File check tab.
	 *
	 * @return string
	 */
	public static function tab_url() {
		return add_query_arg(
			array(
				'page' => Admin_Page::SLUG,
				'tab'  => 'checksums',
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * The WP-Cron run.
	 *
	 * @return void
	 */
	public function cron() {
		$this->run();
	}

	/**
	 * Who may run the check by hand.
	 *
	 * @return bool
	 */
	private static function allowed() {
		return is_multisite() ? is_super_admin() : current_user_can( 'manage_options' );
	}

	/**
	 * "Check now" with JavaScript: one short step per request, so the page can show the progress. The first step
	 * (start=1) drops the last result and any planned background run.
	 *
	 * @return void
	 */
	public function step() {
		if ( ! self::allowed() ) {
			wp_send_json_error( null, 403 );
		}
		check_ajax_referer( self::ACTION, 'nonce' );
		if ( ! empty( $_POST['start'] ) ) {
			update_option( self::FRESH, 1, false );
			wp_clear_scheduled_hook( self::HOOK );
		}
		$progress = $this->run( 'button', 2, false );
		// A safety net in case the page is closed or left halfway: WP-Cron goes on two minutes after the last step.
		// While the page keeps stepping, every step pushes it further, so the two never run side by side.
		wp_clear_scheduled_hook( self::HOOK );
		if ( ! $progress['done'] ) {
			wp_schedule_single_event( time() + 2 * MINUTE_IN_SECONDS, self::HOOK );
		}
		wp_send_json_success( $progress );
	}

	/**
	 * One run of the check: starts a new check, or goes on with the plugins left from the last run.
	 *
	 * @param string $why      button, or empty for WP-Cron.
	 * @param int    $budget   Seconds of work in this run.
	 * @param bool   $go_on Plan the rest in WP-Cron (the JavaScript button asks for the next step itself).
	 * @return array{done: bool, total: int, left: int, next: string, busy?: bool}
	 */
	public function run( $why = '', $budget = self::BUDGET, $go_on = true ) {
		$start = microtime( true );
		// One run at a time: the page's steps, a second open tab and WP-Cron would otherwise check the same plugins
		// side by side and overwrite each other's results. A lock older than the run budget is a run that died.
		// The lock holds the moment its own run ends at the latest (its budget, not the caller's), so a short step
		// never takes over a long run that is still alive.
		$until = time() + $budget + 30;
		if ( ! Atomic::lock( self::RUN_LOCK, $until ) ) {
			$busy             = get_option( self::RESULT_OPTION );
			$progress         = self::progress( is_array( $busy ) ? $busy : array(), 1 );
			$progress['done'] = false;
			$progress['busy'] = true;
			return $progress;
		}
		try {
			$fresh = Atomic::read( self::FRESH );
			if ( $fresh ) {
				delete_option( self::FRESH );
				delete_option( self::RESULT_OPTION );
				if ( 'on' === $fresh ) {
					self::save_list( self::LIST_OPTION, array() );
				}
			}
			return $this->run_locked( $why, $budget, $go_on, $start );
		} finally {
			Atomic::release( self::RUN_LOCK, $until );
		}
	}

	/**
	 * The run itself, under the lock (see run()).
	 *
	 * @param string $why    button, or empty for WP-Cron.
	 * @param int    $budget Seconds of work in this run.
	 * @param bool   $go_on  Plan the rest in WP-Cron.
	 * @param float  $start  Start time of the run.
	 * @return array{done: bool, total: int, left: int, next: string}
	 */
	private function run_locked( $why, $budget, $go_on, $start ) {
		$result = get_option( self::RESULT_OPTION );
		// A check that has not finished the WordPress part yet is still running, also with no plugins to check.
		if ( ! is_array( $result ) || ( empty( $result['todo'] ) && empty( $result['core_pending'] ) ) ) {
			$first   = 'first' === get_option( self::VERSIONS_OPTION );
			$version = self::core_version();
			update_option( self::VERSIONS_OPTION, self::versions(), false );
			$result          = array(
				'started' => time(),
				'checked' => 0,
				'why'     => $first ? 'first' : ( 'button' === $why ? 'button' : 'auto' ),
				'stuck'   => self::stuck_since(),
				'core'    => array(),
				'version' => $version['version'],
				'locale'  => $version['locale'],
				'plugins' => array(),
				'todo'    => self::wporg_plugins(),
			);
			$result['total'] = count( $result['todo'] );
			// Saved at once as "running", before the slow WordPress part: a page opened in these seconds shows the
			// check going on (and goes on with it), not "not checked yet".
			$result['core_pending'] = true;
			update_option( self::RESULT_OPTION, $result, false );
		}
		if ( ! empty( $result['core_pending'] ) ) {
			$result['core'] = self::check_core( $result['version'], isset( $result['locale'] ) ? (string) $result['locale'] : '' );
			unset( $result['core_pending'] );
			update_option( self::RESULT_OPTION, $result, false );
		}
		$batch = 0;
		while ( $result['todo'] ) {
			if ( microtime( true ) - $start > $budget ) {
				update_option( self::RESULT_OPTION, $result, false );
				if ( $go_on ) {
					wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::HOOK );
				}
				return self::progress( $result, $batch );
			}
			$file = (string) key( $result['todo'] );
			$item = array_shift( $result['todo'] );
			++$batch;
			$res = self::check_plugin( $file, $item['slug'], $item['version'] );
			if ( null !== $res ) {
				$res['name']                = $item['name'];
				$res['version']             = $item['version'];
				$result['plugins'][ $file ] = $res;
			}
		}
		$result['checked'] = time();
		update_option( self::RESULT_OPTION, $result, false );
		$this->mail_new( $result );
		return self::progress( $result );
	}

	/**
	 * Where a check stands, for the progress bar.
	 *
	 * @param array<string, mixed> $result Check result so far.
	 * @param int                  $batch  Plugins checked in this run: the next run checks about as many.
	 * @return array{done: bool, total: int, left: int, next: string}
	 */
	private static function progress( array $result, $batch = self::NEXT ) {
		$todo = isset( $result['todo'] ) ? (array) $result['todo'] : array();
		$next = array();
		// The plugins of the next step (one step checks several), so the line changes with each step.
		foreach ( array_slice( $todo, 0, max( 1, min( self::NEXT, $batch ) ) ) as $item ) {
			$next[] = isset( $item['name'] ) ? (string) $item['name'] : '';
		}
		return array(
			'done'  => ! $todo,
			'total' => isset( $result['total'] ) ? (int) $result['total'] : 0,
			'left'  => count( $todo ),
			'next'  => implode( ', ', array_filter( $next ) ),
		);
	}

	/**
	 * WordPress version and package language from wp-includes/version.php (the file, not the loaded value: during
	 * a stuck update the two may differ).
	 *
	 * @return array{version: string, locale: string}
	 */
	private static function core_version() {
		$code    = (string) file_get_contents( ABSPATH . 'wp-includes/version.php' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local core file.
		$version = preg_match( '/\$wp_version\s*=\s*\'([^\']+)\'/', $code, $m ) ? $m[1] : (string) get_bloginfo( 'version' );
		$locale  = preg_match( '/\$wp_local_package\s*=\s*\'([^\']+)\'/', $code, $m ) ? $m[1] : 'en_US';
		return array(
			'version' => $version,
			'locale'  => $locale,
		);
	}

	/**
	 * Fingerprint of the WordPress version and the versions of all plugins.
	 *
	 * @return string
	 */
	private static function versions() {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$list = array( 'core' => self::core_version()['version'] );
		foreach ( get_plugins() as $file => $info ) {
			$list[ $file ] = isset( $info['Version'] ) ? (string) $info['Version'] : '';
		}
		ksort( $list );
		return md5( (string) wp_json_encode( $list ) );
	}

	/**
	 * Since when a .maintenance file has been in the site root, if longer than STUCK.
	 *
	 * @return int|null
	 */
	private static function stuck_since() {
		$file = ABSPATH . '.maintenance';
		if ( ! file_exists( $file ) ) {
			return null;
		}
		$time = (int) filemtime( $file );
		return time() - $time > self::STUCK ? $time : null;
	}

	/**
	 * Core files against the checksums of this version (in the package language, else en_US).
	 *
	 * @param string $version WordPress version.
	 * @param string $locale  Package language.
	 * @return array{ok: bool, modified: string[], missing: string[], extra: string[]}
	 */
	private static function check_core( $version, $locale ) {
		$out = array(
			'ok'       => false,
			'modified' => array(),
			'missing'  => array(),
			'extra'    => array(),
		);
		if ( ! function_exists( 'get_core_checksums' ) ) {
			require_once ABSPATH . 'wp-admin/includes/update.php';
		}
		$sums = get_core_checksums( $version, $locale );
		if ( ! is_array( $sums ) && 'en_US' !== $locale ) {
			$sums = get_core_checksums( $version, 'en_US' );
		}
		if ( ! is_array( $sums ) || ! $sums ) {
			return $out;
		}
		$out['ok'] = true;
		foreach ( $sums as $file => $md5 ) {
			$file = (string) $file;
			// wp-content is yours (themes, plugins, uploads); wp-config-sample.php may be edited or removed.
			if ( 0 === strpos( $file, 'wp-content/' ) || 'wp-config-sample.php' === $file ) {
				continue;
			}
			$path = ABSPATH . $file;
			if ( ! file_exists( $path ) ) {
				$out['missing'][] = $file;
			} elseif ( md5_file( $path ) !== $md5 ) {
				$out['modified'][] = $file;
			}
		}
		// The site root, without subfolders (other apps may live there): a favourite place for a backdoor next to
		// wp-config.php. Known files of the site setup itself are left out.
		foreach ( (array) glob( ABSPATH . '*.php' ) as $path ) {
			$file = basename( (string) $path );
			if ( ! isset( $sums[ $file ] ) && ! in_array( $file, self::ROOT_OWN, true ) && 0 !== strpos( $file, 'wp-config' ) ) {
				$out['extra'][] = $file;
			}
		}
		foreach ( array( 'wp-admin', 'wp-includes' ) as $dir ) {
			foreach ( self::php_files( ABSPATH . $dir ) as $file ) {
				$rel = $dir . '/' . $file;
				if ( ! isset( $sums[ $rel ] ) ) {
					$out['extra'][] = $rel;
				}
			}
		}
		return $out;
	}

	/**
	 * Plugins WordPress.org answers for (from WordPress's own update data) and that live in a folder.
	 *
	 * @return array<string, array{slug: string, version: string, name: string}>
	 */
	private static function wporg_plugins() {
		$data = get_site_transient( 'update_plugins' );
		if ( ! is_object( $data ) ) {
			return array();
		}
		$answered = array_merge(
			isset( $data->no_update ) && is_array( $data->no_update ) ? $data->no_update : array(),
			isset( $data->response ) && is_array( $data->response ) ? $data->response : array()
		);
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$list = array();
		foreach ( get_plugins() as $file => $info ) {
			if ( ! isset( $answered[ $file ] ) || false === strpos( (string) $file, '/' ) ) {
				continue;
			}
			$item = (array) $answered[ $file ];
			$slug = isset( $item['slug'] ) ? (string) $item['slug'] : dirname( (string) $file );
			if ( '' === $slug || dirname( (string) $file ) !== $slug ) {
				continue;
			}
			$list[ (string) $file ] = array(
				'slug'    => $slug,
				'version' => isset( $info['Version'] ) ? (string) $info['Version'] : '',
				'name'    => isset( $info['Name'] ) ? (string) $info['Name'] : (string) $file,
			);
		}
		return $list;
	}

	/**
	 * One plugin against its WordPress.org checksums, or null when WordPress.org has none for this version.
	 *
	 * @param string $file    Plugin file.
	 * @param string $slug    Plugin slug (its folder).
	 * @param string $version Installed version.
	 * @return array{modified: string[], missing: string[], extra: string[]}|null
	 */
	private static function check_plugin( $file, $slug, $version ) {
		unset( $file );
		if ( '' === $version ) {
			return null;
		}
		$answer = wp_safe_remote_get( 'https://downloads.wordpress.org/plugin-checksums/' . rawurlencode( $slug ) . '/' . rawurlencode( $version ) . '.json', array( 'timeout' => 5 ) );
		if ( 200 !== (int) wp_remote_retrieve_response_code( $answer ) ) {
			return null;
		}
		$json = json_decode( (string) wp_remote_retrieve_body( $answer ), true );
		if ( ! is_array( $json ) || empty( $json['files'] ) || ! is_array( $json['files'] ) ) {
			return null;
		}
		$dir = WP_PLUGIN_DIR . '/' . $slug . '/';
		$out = array(
			'modified' => array(),
			'missing'  => array(),
			'extra'    => array(),
		);
		foreach ( $json['files'] as $rel => $sums ) {
			$rel  = (string) $rel;
			$md5s = is_array( $sums ) && isset( $sums['md5'] ) ? (array) $sums['md5'] : array();
			if ( ! file_exists( $dir . $rel ) ) {
				$out['missing'][] = $rel;
			} elseif ( $md5s && ! in_array( md5_file( $dir . $rel ), $md5s, true ) ) {
				$out['modified'][] = $rel;
			}
		}
		foreach ( self::php_files( $dir ) as $rel ) {
			if ( ! isset( $json['files'][ $rel ] ) ) {
				$out['extra'][] = $rel;
			}
		}
		return $out;
	}

	/**
	 * PHP files under a folder, paths relative to it (symlinks are not followed).
	 *
	 * @param string $dir Folder.
	 * @return string[]
	 */
	private static function php_files( $dir ) {
		$dir = rtrim( $dir, '/' );
		if ( ! is_dir( $dir ) ) {
			return array();
		}
		$files = array();
		try {
			// CATCH_GET_CHILD: a subfolder that cannot be read is skipped, not the end of the whole check.
			$walk = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $dir, \FilesystemIterator::SKIP_DOTS ), \RecursiveIteratorIterator::LEAVES_ONLY, \RecursiveIteratorIterator::CATCH_GET_CHILD );
		} catch ( \UnexpectedValueException $e ) {
			return array();
		}
		foreach ( $walk as $item ) {
			/**
			 * One file of the folder.
			 *
			 * @var \SplFileInfo $item
			 */
			if ( $item->isFile() && 'php' === strtolower( $item->getExtension() ) ) {
				$files[] = ltrim( str_replace( '\\', '/', substr( $item->getPathname(), strlen( $dir ) ) ), '/' );
			}
		}
		sort( $files );
		return $files;
	}

	/**
	 * Keys of all findings in a result (one per file), to e-mail each finding once.
	 *
	 * @param array<string, mixed> $result Check result.
	 * @return array<string, int>
	 */
	private static function keys( array $result ) {
		$keys = array();
		if ( ! empty( $result['stuck'] ) ) {
			$keys[ 'stuck:' . (int) $result['stuck'] ] = 1;
		}
		if ( isset( $result['core'] ) && empty( $result['core']['ok'] ) ) {
			$keys[ 'core:unchecked:' . ( isset( $result['version'] ) ? (string) $result['version'] : '' ) ] = 1;
		}
		$groups = array( 'core' => isset( $result['core'] ) ? $result['core'] : array() );
		foreach ( isset( $result['plugins'] ) ? (array) $result['plugins'] : array() as $file => $res ) {
			$groups[ 'plugin:' . $file . ':' . ( isset( $res['version'] ) ? (string) $res['version'] : '' ) ] = $res;
		}
		foreach ( $groups as $group => $res ) {
			foreach ( array( 'modified', 'missing', 'extra' ) as $kind ) {
				foreach ( isset( $res[ $kind ] ) ? (array) $res[ $kind ] : array() as $file ) {
					$keys[ $group . ':' . $kind . ':' . $file ] = 1;
				}
			}
		}
		ksort( $keys );
		return $keys;
	}

	/**
	 * E-mails the findings that were not e-mailed before (all of them, also "all match", on the first check).
	 *
	 * @param array<string, mixed> $result Finished check.
	 * @return void
	 */
	private function mail_new( array $result ) {
		$now                 = self::keys( $result );
		list( $known, $bad ) = self::load_list( self::LIST_OPTION );
		$first               = 'first' === $result['why'];
		if ( $now === $known && ! $bad && ! $first ) {
			return;
		}
		if ( ! self::claim_list( self::LIST_OPTION, $now ) ) {
			return; // A parallel run stored this result first and sends the e-mail.
		}
		// A list changed or deleted outside the plugin must not silence the alert: then every finding counts as new.
		$new = $bad ? $now : array_diff_key( $now, $known );
		if ( ! $first && ! $new ) {
			return; // Findings went away (files repaired): nothing to warn about.
		}
		$this->send( $result, $first );
	}

	/**
	 * The lines about a result, for the card and the e-mail.
	 *
	 * @param array<string, mixed> $result Check result.
	 * @param bool                 $html   For the card: escaped text with the date, WordPress and plugin names in bold.
	 *                                     For the e-mail (default): plain text.
	 * @param bool                 $short  Counts instead of file lists (the card; the files are on the File check tab).
	 * @return string[]
	 */
	private static function lines( array $result, $html = false, $short = false ) {
		$lines = array();
		if ( ! empty( $result['stuck'] ) ) {
			/* translators: %s: date and time. */
			$text    = __( 'An update stopped: the file .maintenance has been in the site root since %s, and visitors see "Briefly unavailable for scheduled maintenance". Delete the file, then check the files again.', 'helloadmin-guard' );
			$lines[] = sprintf( self::esc( $text, $html ), self::bold( Mail::time( (int) $result['stuck'] ), $html ) );
		}
		$core    = isset( $result['core'] ) ? (array) $result['core'] : array();
		$version = isset( $result['version'] ) ? (string) $result['version'] : '';
		if ( empty( $core['ok'] ) ) {
			/* translators: %s: WordPress version. */
			$text    = __( 'WordPress.org gave no checksums for WordPress %s, so the WordPress files were not checked.', 'helloadmin-guard' );
			$lines[] = sprintf( self::esc( $text, $html ), self::bold( $version, $html ) );
		} else {
			/* translators: %s: WordPress version. */
			$lines = array_merge( $lines, self::group_lines( sprintf( __( 'WordPress core %s', 'helloadmin-guard' ), $version ), $core, $html, $short ) );
		}
		foreach ( isset( $result['plugins'] ) ? (array) $result['plugins'] : array() as $res ) {
			$lines = array_merge( $lines, self::group_lines( $res['name'] . ' ' . $res['version'], $res, $html, $short ) );
		}
		return $lines;
	}

	/**
	 * Escaped text for the card, the text as is for the e-mail.
	 *
	 * @param string $text Text.
	 * @param bool   $html For the card.
	 * @return string
	 */
	private static function esc( $text, $html ) {
		return $html ? esc_html( $text ) : $text;
	}

	/**
	 * A value in bold for the card, as is for the e-mail.
	 *
	 * @param string $text Value.
	 * @param bool   $html For the card.
	 * @return string
	 */
	private static function bold( $text, $html ) {
		return $html ? '<strong>' . esc_html( $text ) . '</strong>' : $text;
	}

	/**
	 * Lines about one group (WordPress or a plugin): changed, missing, extra files.
	 *
	 * @param string                                                           $label Group name.
	 * @param array{modified?: string[], missing?: string[], extra?: string[]} $res   Its findings.
	 * @param bool                                                             $html  For the card (see lines()).
	 * @param bool                                                             $short One line with counts (see lines()).
	 * @return string[]
	 */
	private static function group_lines( $label, array $res, $html = false, $short = false ) {
		if ( $short ) {
			$counts = array();
			foreach ( $res as $kind => $files ) {
				$n = is_array( $files ) ? count( $files ) : 0;
				if ( ! $n ) {
					continue;
				}
				if ( 'modified' === $kind ) {
					/* translators: %s: number of files. */
					$counts[] = sprintf( self::esc( _n( '%s file differs from WordPress.org', '%s files differ from WordPress.org', $n, 'helloadmin-guard' ), $html ), self::bold( number_format_i18n( $n ), $html ) );
				} elseif ( 'missing' === $kind ) {
					/* translators: %s: number of files. */
					$counts[] = sprintf( self::esc( _n( '%s file is missing', '%s files are missing', $n, 'helloadmin-guard' ), $html ), self::bold( number_format_i18n( $n ), $html ) );
				} elseif ( 'extra' === $kind ) {
					/* translators: %s: number of files. */
					$counts[] = sprintf( self::esc( _n( '%s extra PHP file', '%s extra PHP files', $n, 'helloadmin-guard' ), $html ), self::bold( number_format_i18n( $n ), $html ) );
				}
			}
			if ( ! $counts ) {
				return array();
			}
			/* translators: 1: WordPress or plugin name with version, 2: what was found, comma-separated. */
			return array( sprintf( self::esc( __( '%1$s: %2$s.', 'helloadmin-guard' ), $html ), self::bold( $label, $html ), implode( ', ', $counts ) ) ); // The parts are escaped above.
		}
		$texts = array(
			/* translators: 1: WordPress or plugin name with version, 2: list of files. */
			'modified' => __( '%1$s: files that differ from WordPress.org: %2$s', 'helloadmin-guard' ),
			/* translators: 1: WordPress or plugin name with version, 2: list of files. */
			'missing'  => __( '%1$s: files missing: %2$s', 'helloadmin-guard' ),
			/* translators: 1: WordPress or plugin name with version, 2: list of files. */
			'extra'    => __( '%1$s: PHP files that are not part of it: %2$s', 'helloadmin-guard' ),
		);
		$lines = array();
		foreach ( $texts as $kind => $text ) {
			$files = isset( $res[ $kind ] ) ? (array) $res[ $kind ] : array();
			if ( ! $files ) {
				continue;
			}
			$shown = implode( ', ', array_slice( $files, 0, self::SHOW ) );
			if ( count( $files ) > self::SHOW ) {
				/* translators: %d: number of files not listed. */
				$shown .= ' ' . sprintf( _n( 'and %d more', 'and %d more', count( $files ) - self::SHOW, 'helloadmin-guard' ), count( $files ) - self::SHOW );
			}
			$lines[] = sprintf( self::esc( $text, $html ), self::bold( $label, $html ), self::esc( $shown, $html ) );
		}
		return $lines;
	}

	/**
	 * One short HTML line for one component: "Akismet 5.7.2: 1 file differs from WordPress.org." (File check tab).
	 *
	 * @param string               $label Component name with version.
	 * @param array<string, mixed> $res   Its part of the check result.
	 * @return string Escaped HTML, '' when nothing was found.
	 */
	public static function summary_line( $label, array $res ) {
		$lines = self::group_lines( $label, $res, true, true );
		return $lines ? (string) $lines[0] : '';
	}

	/**
	 * Problems found by the last finished check, one line each (the summary above them is render_head()).
	 *
	 * @return string[]
	 */
	public function warnings() {
		$result = get_option( self::RESULT_OPTION );
		return is_array( $result ) && ! empty( $result['checked'] ) ? self::lines( $result, true, true ) : array();
	}

	/**
	 * Always visible on the card (not under Details): the result of the last check, the "Check now" button and the
	 * progress bar the button fills. Without JavaScript the button is a link that runs the check and comes back.
	 *
	 * @param bool $link Show the link to the File check tab (the card); the tab itself passes false.
	 * @return void
	 */
	public function render_head( $link = true ) {
		if ( ! $this->is_on() ) {
			return;
		}
		$result  = get_option( self::RESULT_OPTION );
		$class   = 'none';
		$running = '';
		if ( is_array( $result ) && ! empty( $result['todo'] ) ) {
			/* translators: 1: plugins left, 2: all plugins of the check. */
			$text = sprintf( esc_html__( 'A check is running in the background: %1$d of %2$d plugins left.', 'helloadmin-guard' ), count( (array) $result['todo'] ), isset( $result['total'] ) ? (int) $result['total'] : 0 );
			// The page goes on with the check by itself (admin.js): WP-Cron runs only when someone opens the site.
			$running = sprintf( ' data-hag-running="1" data-hag-left="%d" data-hag-total="%d"', count( (array) $result['todo'] ), isset( $result['total'] ) ? (int) $result['total'] : 0 );
		} elseif ( is_array( $result ) && ! empty( $result['checked'] ) ) {
			$count = isset( $result['plugins'] ) ? count( (array) $result['plugins'] ) : 0;
			$found = count( self::lines( $result ) );
			if ( 0 === $found ) {
				$class = 'ok';
				/* translators: 1: date and time, 2: WordPress version, 3: number of plugins. */
				$text = sprintf( esc_html( _n( 'All files match WordPress.org. The last check ran: %1$s, WordPress %2$s and %3$d plugin.', 'All files match WordPress.org. The last check ran: %1$s, WordPress %2$s and %3$d plugins.', $count, 'helloadmin-guard' ) ), self::bold( Mail::time( (int) $result['checked'] ), true ), esc_html( (string) $result['version'] ), $count );
			} else {
				$class = 'bad';
				/* translators: 1: date and time, 2: number of problems. */
				$files = self::file_count( $result );
				if ( $files ) {
					// The same number as the rows of the File check table.
					/* translators: 1: date and time, 2: number of files. */
					$text = sprintf( esc_html( _n( 'The last check ran: %1$s. Found %2$s file with problems.', 'The last check ran: %1$s. Found %2$s files with problems.', $files, 'helloadmin-guard' ) ), self::bold( Mail::time( (int) $result['checked'] ), true ), self::bold( number_format_i18n( $files ), true ) );
				} else {
					// No file lists, only other findings (an update stuck in maintenance, no checksums for WordPress).
					/* translators: 1: date and time, 2: number of problems. */
					$text = sprintf( esc_html( _n( 'The last check ran: %1$s. Found %2$s problem.', 'The last check ran: %1$s. Found %2$s problems.', $found, 'helloadmin-guard' ) ), self::bold( Mail::time( (int) $result['checked'] ), true ), self::bold( number_format_i18n( $found ), true ) );
				}
				if ( $link ) {
					$text .= sprintf( ' <a href="%s">%s</a>', esc_url( self::tab_url() ), esc_html__( 'Open the check log', 'helloadmin-guard' ) );
				}
			}
		} else {
			$text = esc_html__( 'Not checked yet: the first check runs in the background a few minutes after the setting is turned on, or press Check now.', 'helloadmin-guard' );
		}
		// $text is escaped above; only the date and the number are in <strong>, plus the link to the tab.
		$text   = wp_kses(
			$text,
			array(
				'strong' => array(),
				'a'      => array( 'href' => array() ),
			)
		);
		$button = sprintf(
			'<a class="button hag-checksums-run" href="%s">%s</a>',
			esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=' . self::ACTION ), self::ACTION ) ),
			esc_html__( 'Check now', 'helloadmin-guard' )
		);
		$bar    = '<span class="hag-check-progress" hidden><progress max="1" value="0"></progress> <span class="hag-check-progress-text" aria-live="polite"></span></span>';
		if ( $link ) {
			// On the card the line is narrow: the button and the progress bar go under it.
			printf( '<div class="hag-check-result" id="hag-checksums-result"%s><p class="hag-check-%s"><span class="hag-check-state">%s</span></p><p class="hag-check-actions">%s %s</p></div>', $running, esc_attr( $class ), $text, $button, $bar ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
			return;
		}
		// On the File check tab: the state on the left, "Check now" on the right of the same line, the progress bar under it.
		printf( '<div class="hag-check-result" id="hag-checksums-result"%s><p class="hag-check-%s hag-check-inline"><span class="hag-check-state">%s</span>%s</p>%s</div>', $running, esc_attr( $class ), $text, $button, $bar ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
	}

	/**
	 * Data for the "Check now" button script.
	 *
	 * @return array<string, string>
	 */
	public static function script_data() {
		return array(
			'filesAction'  => self::ACTION,
			'filesNonce'   => wp_create_nonce( self::ACTION ),
			'filesCore'    => __( 'Checking the WordPress files…', 'helloadmin-guard' ),
			/* translators: 1: plugins checked, 2: all plugins, 3: plugin name. */
			'filesPlugin'  => __( 'Plugins checked: %1$s of %2$s. Now: %3$s', 'helloadmin-guard' ),
			'filesDone'    => __( 'Done. Loading the result…', 'helloadmin-guard' ),
			/* translators: 1: plugins left, 2: all plugins of the check. */
			'filesRunning' => __( 'A check is running in the background: %1$d of %2$d plugins left.', 'helloadmin-guard' ),
			'filesFailed'  => __( 'The check stopped: the server did not answer. Reload the page and press Check now again.', 'helloadmin-guard' ),
		);
	}

	/**
	 * Whether the setting is on (the button works only then: its handlers are hooked by enable()).
	 *
	 * @return bool
	 */
	private function is_on() {
		return false !== has_action( 'wp_ajax_' . self::ACTION, array( $this, 'step' ) );
	}

	/**
	 * Sends the e-mail about a finished check.
	 *
	 * @param array<string, mixed> $result Finished check.
	 * @param bool                 $first  First check after the setting was turned on.
	 * @return void
	 */
	private function send( array $result, $first ) {
		$site  = Mail::site();
		$found = self::lines( $result );
		if ( $first ) {
			/* translators: 1: site name and address, 2: tab and setting name, 3: date and time. */
			$lines = array( sprintf( __( 'On the site %1$s, the setting "**%2$s**" in the HelloAdmin Guard plugin was turned on, and the first check finished (%3$s).', 'helloadmin-guard' ), $site, __( 'General', 'helloadmin-guard' ) . ' → ' . $this->title(), Mail::time() ), '' );
		} else {
			/* translators: 1: site name and address, 2: date and time. */
			$lines = array( sprintf( __( 'On the site %1$s, the WordPress and plugin files were checked against WordPress.org (%2$s).', 'helloadmin-guard' ), $site, Mail::time() ), '' );
		}
		if ( $found ) {
			foreach ( $found as $line ) {
				$lines[] = '- ' . $line;
			}
		} else {
			$lines[] = __( 'All checked files match WordPress.org.', 'helloadmin-guard' );
		}
		$lines[] = '';
		$core    = isset( $result['core'] ) ? (array) $result['core'] : array();
		if ( ! empty( $core['modified'] ) || ! empty( $core['missing'] ) ) {
			$lines[] = array(
				'bold' => __( 'WordPress files:', 'helloadmin-guard' ),
				/* translators: %s: WordPress version. */
				'text' => sprintf( __( 'most often an update stopped halfway. Put back a full copy of WordPress %1$s: Dashboard → Updates → "Re-install version", or wp core download --version=%1$s --force --skip-content. Your content and settings are not touched. If no update ran, someone changed the files: look at them before you replace them.', 'helloadmin-guard' ), (string) $result['version'] ),
			);
			$lines[] = '';
		}
		$plugins = false;
		foreach ( isset( $result['plugins'] ) ? (array) $result['plugins'] : array() as $res ) {
			$plugins = $plugins || ! empty( $res['modified'] ) || ! empty( $res['missing'] );
		}
		if ( $plugins ) {
			$lines[] = array(
				'bold' => __( 'Plugin files:', 'helloadmin-guard' ),
				'text' => __( 'install the same version of the plugin again (wp plugin install <slug> --version=<version> --force), or update it. A plugin you edited yourself will show up here too.', 'helloadmin-guard' ),
			);
			$lines[] = '';
		}
		$extra = ! empty( $core['extra'] );
		foreach ( isset( $result['plugins'] ) ? (array) $result['plugins'] : array() as $res ) {
			$extra = $extra || ! empty( $res['extra'] );
		}
		if ( $extra ) {
			$lines[] = array(
				'bold' => __( 'Extra PHP files:', 'helloadmin-guard' ),
				'text' => __( 'often left from an older version. A file you do not know, for example with a random name, can be a backdoor: look inside before you delete it.', 'helloadmin-guard' ),
			);
			$lines[] = '';
		}
		/* translators: %s: address of the plugin settings page. */
		$lines[] = sprintf( __( 'The result and the "Check now" button: %s', 'helloadmin-guard' ), add_query_arg( array( 'page' => Admin_Page::SLUG ), admin_url( 'admin.php' ) ) . '#hag-checksums' );

		if ( $first && ! $found ) {
			$subject = __( 'File check is on: all files match', 'helloadmin-guard' );
		} elseif ( empty( $core['ok'] ) && 1 === count( $found ) ) {
			$subject = __( 'File check: the WordPress files could not be checked', 'helloadmin-guard' );
		} elseif ( ! empty( $result['stuck'] ) ) {
			$subject = __( 'An update stopped: the site is in maintenance mode', 'helloadmin-guard' );
		} else {
			$subject = __( 'Files differ from WordPress.org', 'helloadmin-guard' );
		}
		$this->send_alert_mail( $subject, $lines );
	}
}
