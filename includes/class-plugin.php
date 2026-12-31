<?php
/**
 * Plugin bootstrap: builds the feature list and turns on the enabled ones.
 *
 * @package HelloAdmin\Guard
 */

namespace HelloAdmin\Guard;

defined( 'ABSPATH' ) || exit;

/**
 * Main plugin object, one per request.
 */
final class Plugin {

	/**
	 * The single instance.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * Stored settings.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Registered features, keyed by id.
	 *
	 * @var array<string, Feature>
	 */
	private $features = array();

	/**
	 * Returns the plugin object, creating it on the first call (on plugins_loaded).
	 *
	 * @return Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
			self::$instance->boot();
		}
		return self::$instance;
	}

	/**
	 * Loads settings, registers features and enables the ones that are on.
	 *
	 * @return void
	 */
	private function boot() {
		$this->settings = new Settings();

		/**
		 * Filters the list of feature objects. Each item must extend HelloAdmin\Guard\Feature.
		 *
		 * @param Feature[] $features Feature objects.
		 */
		$features = apply_filters( 'helloadmin_guard_features', $this->default_features() );
		foreach ( $features as $feature ) {
			if ( $feature instanceof Feature ) {
				$this->features[ $feature->id() ] = $feature;
			}
		}

		// Paused (button, WP-CLI or the wp-config.php line): no feature runs, the settings stay as they are.
		$paused = Pause::active();
		foreach ( $this->features as $id => $feature ) {
			$feature->set_values( $this->settings->fields_of( $id ) );
			if ( ! $paused && ( $this->settings->is_enabled( $id ) || $feature->runs_while_off() ) ) {
				$feature->enable( $this->settings );
			}
		}
		if ( $paused ) {
			Pause::register_paused();
		} elseif ( is_admin() ) {
			add_action( 'admin_init', array( Pause::class, 'forget_constant' ) );
		}

		// Settings switched on (settings page or WP-CLI) start from what the site has now.
		add_action( 'add_option_' . Settings::OPTION, array( $this, 'settings_added' ), 10, 2 );
		add_action( 'update_option_' . Settings::OPTION, array( $this, 'settings_updated' ), 10, 2 );

		// Turned-off logins stay off also while the plugin is paused: an account choice, not a protection setting.
		Disable_Users::register();

		// New salts in wp-config.php break the signatures of every watch list at once: one e-mail, not one per list.
		add_action( 'init', array( $this, 'check_salts' ), 1 );

		// A .htaccess copied from another server can hold rules this copy has off (e.g. the login POST block).
		add_action( 'login_init', array( $this, 'heal_htaccess' ) );
		add_action( 'admin_init', array( $this, 'heal_htaccess' ) );
		add_action( 'admin_init', array( Htaccess::class, 'remember_server' ) );
		// The cached list of users whose login shows follows user changes made anywhere (registration on the front).
		foreach ( array( 'user_register', 'profile_update', 'deleted_user' ) as $hook ) {
			add_action( $hook, array( User_Names::class, 'forget' ) );
		}
		// upgrade.php loads no normal plugins: a must-use file closes it for visitors (Hide files that show versions).
		add_action(
			'admin_init',
			function () {
				// Not on AJAX (heartbeat): saving the setting syncs the file at once, this only catches what was missed.
				if ( ! wp_doing_ajax() && ! Pause::active() ) {
					Upgrade_Helper::sync( $this->settings->is_enabled( Upgrade_Helper::SETTING ) );
				}
			}
		);

		// Monitoring history: failed logins counted on the front too, the daily run fills quiet days.
		Monitor::register();
		Notify::register();
		Address::register();

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			\WP_CLI::add_command( 'helloadmin-guard', new Cli( $this->features ) );
		}

		if ( is_admin() ) {
			add_action( 'admin_init', array( $this, 'maybe_upgrade' ) );
			$status = new Status( $this->settings, $this->features );
			$status->register();
			( new Site_Health( $status ) )->register();
			( new Admin_Page( $this->settings, $this->features, $status ) )->register();
			( new Welcome() )->register();
			( new Card_View() )->register();
			( new Emergency() )->register();
			( new User_Names() )->register();
			Features\Risky_Logins::register();
			Easy_Login_Screens::register();
			Features\Outgoing::register();
			Features\Checksums::register();
			Features\Rest_For_Users::register();
			Pause::register();
			Transfer::register();
		}
	}

	/**
	 * Features that ship with the plugin.
	 *
	 * @return Feature[]
	 */
	private function default_features() {
		// Order of the server rules in .htaccess: the https redirect goes first, so every other rule answers on https.
		return array(
			new Features\Https_Redirect(),
			new Features\Login_Url(),
			new Features\Limit_Login(),
			new Features\Risky_Logins(),
			new Features\Disable_App_Passwords(),
			new Features\Admin_Alert(),
			new Features\Mu_Plugins_Watch(),
			new Features\Old_Plugins(),
			new Features\File_Permissions(),
			new Features\Ssl_Expiry(),
			new Features\Checksums(),
			new Features\Outgoing(),
			new Features\User_Enumeration(),
			new Features\Hide_Wp_Version(),
			new Features\Hide_Rest_Index(),
			new Features\Rest_For_Users(),
			new Features\Disable_Xmlrpc(),
			new Features\Disable_File_Editor(),
			new Features\Security_Headers(),
			new Features\Block_Hidden_Files(),
			new Features\Block_Backups(),
			new Features\Forgotten_Copies(),
			new Features\No_Php_In_Uploads(),
			new Features\Block_Logs(),
			new Features\Disable_Listing(),
			new Features\Block_Core_Internals(),
			new Features\Hide_Version_Files(),
			new Features\Block_Dev_Files(),
			new Features\Block_Inactive_Plugins(),
			new Features\Hsts(),
			new Features\Block_Trace(),
		);
	}

	/**
	 * Transient that pauses heal_htaccess() after a failed attempt.
	 */
	const HEAL_WAIT = 'helloadmin_guard_heal_wait';

	/**
	 * Option with a stamp of the .htaccess file (time, size) and of its expected rules at the last match.
	 */
	const HEAL_SEEN = 'helloadmin_guard_heal_seen';

	/**
	 * Rewrites the .htaccess block when it differs from the block the current settings would write: rules of
	 * settings that are off (a .htaccess copied from another copy of the site: staging, local, a move to new
	 * hosting; with the login URL setting off here and its rule in the file, the login form would get a 404),
	 * rules of settings that are on but were removed or edited by hand or by another plugin. Runs on the login
	 * page and in the admin area; writes only when the file and the settings differ. Not on AJAX requests
	 * (heartbeat every 15-60 seconds): the rules of some cards are built from the disk (installed plugins), and the
	 * next admin page view catches the same differences.
	 *
	 * @return void
	 */
	public function heal_htaccess() {
		if ( wp_doing_ajax() || Pause::active() || 'apache' !== Htaccess::server() || get_transient( self::HEAL_WAIT ) ) {
			return;
		}
		$want = array();
		foreach ( $this->features as $id => $feature ) {
			if ( ( $this->settings->is_enabled( $id ) || $feature->runs_while_off() ) && $feature->apache_rules() ) {
				$want[] = $feature;
			}
		}
		// Reading and parsing the file on every admin and login page view is skipped while neither the file (time and
		// size) nor the rules it should hold changed since it last matched.
		$path = Htaccess::path();
		clearstatcache( true, $path );
		$stamp = md5( ( file_exists( $path ) ? filemtime( $path ) . '|' . filesize( $path ) : '-' ) . '|' . md5( implode( "\n", Htaccess::lines( $want ) ) ) );
		if ( get_option( self::HEAL_SEEN ) === $stamp ) {
			return;
		}
		if ( Htaccess::block_matches( $want ) ) {
			update_option( self::HEAL_SEEN, $stamp, true );
			return;
		}
		// These exact rules broke the home page last time (for example after a failed restore the admin removed
		// them by hand): do not write them again by ourselves. Saving the settings tries again.
		if ( Htaccess::known_broken( $want ) ) {
			return;
		}
		// Rules that could not be checked were deleted by hand: an hour without them, so that the admin can log in and turn
		// the setting off. After that they are written again, as after any other loss of the block.
		if ( Htaccess::removed_unchecked( $want ) ) {
			delete_option( Htaccess::UNCHECKED_OPTION );
			set_transient( self::HEAL_WAIT, 1, HOUR_IN_SECONDS );
			return;
		}
		// Taken before writing, so the next page views do not try again at once.
		set_transient( self::HEAL_WAIT, 1, 2 * MINUTE_IN_SECONDS );
		// No waiting: if another request is writing the file right now (settings saved, a parallel login page), this
		// view leaves it alone.
		$result = $this->sync_htaccess( false, 0 );
		if ( is_wp_error( $result ) && in_array( $result->get_error_code(), array( 'busy', 'maintenance' ), true ) ) {
			return;
		}
		// No retry on every page view while the file cannot be fixed (each try may load the home page to check it).
		if ( is_wp_error( $result ) && 'not_checked' !== $result->get_error_code() ) {
			set_transient( self::HEAL_WAIT, 1, 10 * MINUTE_IN_SECONDS );
		}
		Status::forget();
	}

	/**
	 * Writes the server rules of the enabled settings into .htaccess, or removes them all.
	 *
	 * @param bool $remove True to remove the block (plugin deactivated).
	 * @param int  $wait   Seconds to wait for another request that is writing the file, see Htaccess::sync().
	 * @return true|\WP_Error See Htaccess::sync().
	 */
	public function sync_htaccess( $remove = false, $wait = 15 ) {
		$on = array();
		foreach ( $this->features as $id => $feature ) {
			if ( ! $remove && ( $this->settings->is_enabled( $id ) || $feature->runs_while_off() ) && $feature->apache_rules() ) {
				$on[] = $feature;
			}
		}
		return Htaccess::sync( $on, $wait );
	}

	/**
	 * Option with an HMAC made with the WordPress salts, to notice new salts (check_salts()).
	 */
	const SALTS_OPTION = 'helloadmin_guard_salts';

	/**
	 * Option with the plugin version that wrote the current server rules.
	 */
	const VERSION_OPTION = 'helloadmin_guard_version';

	/**
	 * After an update, rewrites the server rules once: a new version may build them differently
	 * (0.4 builds Permissions-Policy from the site's choices), and old checks may no longer be right.
	 *
	 * @return void
	 */
	public function maybe_upgrade() {
		if ( get_option( self::VERSION_OPTION ) === HELLOADMIN_GUARD_VERSION || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		update_option( self::VERSION_OPTION, HELLOADMIN_GUARD_VERSION, true );
		Pause::ensure_option();
		if ( (array) get_option( Htaccess::WRITTEN_OPTION, array() ) && ! Pause::active() ) {
			$this->sync_htaccess();
		}
		Status::forget();
	}

	/**
	 * Notices new WordPress salts (or a database moved to a site with other salts). The watch lists are signed
	 * with the salts, so without this every alert setting would report its list as changed outside the plugin,
	 * and every administrator's password as changed. Instead the lists of the alerts that are on are signed again
	 * and one e-mail shows in full what they watch now, so anything planted together with the change still shows.
	 *
	 * The mark is an HMAC made with the salts: it cannot be computed from the database alone. Removing it only
	 * makes the plugin store it again; the lists keep their own signatures.
	 *
	 * @return void
	 */
	public function check_salts() {
		$mark   = hash_hmac( 'sha256', 'helloadmin-guard|salts', wp_salt( 'auth' ) );
		$stored = get_option( self::SALTS_OPTION, null );
		if ( is_string( $stored ) && hash_equals( $stored, $mark ) ) {
			return;
		}
		if ( ! is_string( $stored ) ) {
			update_option( self::SALTS_OPTION, $mark, true );
			return; // First run (new install or update): only remember.
		}
		// Every request that sees the change signs the lists again first (the same result each time), so no request
		// can reach its own watch check at shutdown with a list still signed with the old salts.
		$on = array();
		foreach ( $this->features as $id => $feature ) {
			if ( ! $this->settings->is_enabled( $id ) ) {
				continue; // Lists of alerts that are off are stale; switching one on starts it from what the site has.
			}
			foreach ( $feature->signed_lists() as $option => $rebuild ) {
				if ( Feature::sign_again( $option, $rebuild ) ) {
					$on[ $id ] = $feature;
				}
			}
		}
		// Then only the request that swaps the old mark sends the e-mail.
		global $wpdb;
		$swapped = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- compare-and-swap, must hit the database.
			$wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", $mark, self::SALTS_OPTION, $stored )
		);
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( self::SALTS_OPTION, 'options' );
		if ( 1 === (int) $swapped && $on ) {
			// At the end of the request, like the other alerts: SMTP plugins are set up by then.
			add_action(
				'shutdown',
				function () use ( $on ) {
					$this->send_salts_mail( $on );
				}
			);
		}
	}

	/**
	 * The one e-mail about new salts.
	 *
	 * @param Feature[] $features Alert settings that are on and had a list signed again.
	 * @return void
	 */
	private function send_salts_mail( array $features ) {
		$lines = array(
			/* translators: %s: site name and address. */
			sprintf( __( 'On the site %s, the WordPress salts in **wp-config.php** changed, or the database was moved to a site with other salts.', 'helloadmin-guard' ), Mail::site() ),
			__( 'The HelloAdmin Guard plugin signs the lists it watches with the salts, so it saved them again with the new salts. Changes made at the same moment as the new salts cannot be told apart, so here is everything the alerts watch now.', 'helloadmin-guard' ),
		);
		$shown = false;
		foreach ( $features as $feature ) {
			$more = $feature->salts_lines();
			if ( $more ) {
				$lines[] = '';
				$lines   = array_merge( $lines, $more );
				$shown   = true;
			}
		}
		if ( ! $shown ) {
			// Only lists that cannot hide anything were signed again (abandoned plugins starts over by itself when its
			// list is changed): nothing to show, no e-mail.
			return;
		}
		$lines[] = '';
		$lines[] = __( 'If you changed the salts or moved the database, nothing to do.', 'helloadmin-guard' );
		$lines[] = __( '**If not:** someone changed wp-config.php or the records of the plugin in the database. Check the lists above, change the passwords of all administrators and of the hosting.', 'helloadmin-guard' );
		if ( isset( $features['admin_alert'] ) || isset( $features['mu_plugins_watch'] ) ) {
			$lines[] = '';
		}
		if ( isset( $features['admin_alert'] ) ) {
			$lines[] = Mail::link( __( 'Users → Administrators', 'helloadmin-guard' ), admin_url( 'users.php?role=administrator' ) );
		}
		if ( isset( $features['mu_plugins_watch'] ) ) {
			$lines[] = Mail::link( __( 'Plugins → Must-Use', 'helloadmin-guard' ), admin_url( 'plugins.php?plugin_status=mustuse' ) );
		}
		$to = array_values( array_unique( array_merge( array( (string) get_option( 'admin_email' ) ), $this->alert_addresses() ) ) );
		Mail::send( $to, __( 'The WordPress salts changed', 'helloadmin-guard' ), $lines, __( 'This e-mail was sent by the HelloAdmin Guard plugin.', 'helloadmin-guard' ) );
	}

	/**
	 * Plugin deactivated: e-mail about it if an alert setting is on.
	 *
	 * @return void
	 */
	public function deactivated() {
		$sender = null;
		foreach ( $this->features as $id => $feature ) {
			if ( $feature->is_alert() && $this->settings->is_enabled( $id ) ) {
				$sender = $feature;
				break;
			}
		}
		// One e-mail, also to the extra address of every e-mail setting that is on (a second mailbox may be set
		// on only one of them).
		if ( $sender ) {
			$sender->send_deactivation_mail( $this->alert_addresses() );
		}
	}

	/**
	 * The "Also send to" addresses of the e-mail settings that are on, without repeats.
	 *
	 * @return string[]
	 */
	public function alert_addresses() {
		$extra = array();
		foreach ( $this->features as $id => $feature ) {
			if ( $feature->is_alert() && $this->settings->is_enabled( $id ) ) {
				$extra = array_merge( $extra, Feature::email_list( $feature->value( 'email' ) ) );
			}
		}
		return array_values( array_unique( $extra ) );
	}

	/**
	 * First save of the settings.
	 *
	 * @param string $option Option name.
	 * @param mixed  $value  Saved value.
	 * @return void
	 */
	public function settings_added( $option, $value ) {
		unset( $option );
		$this->settings_updated( array(), $value );
	}

	/**
	 * Tells the settings that were just switched on.
	 *
	 * @param mixed $old_value Value before the save.
	 * @param mixed $new_value Value after the save.
	 * @return void
	 */
	public function settings_updated( $old_value, $new_value ) {
		$before = is_array( $old_value ) && isset( $old_value['enabled'] ) && is_array( $old_value['enabled'] ) ? $old_value['enabled'] : array();
		$after  = is_array( $new_value ) && isset( $new_value['enabled'] ) && is_array( $new_value['enabled'] ) ? $new_value['enabled'] : array();
		foreach ( $this->features as $id => $feature ) {
			if ( ! empty( $after[ $id ] ) && empty( $before[ $id ] ) ) {
				$feature->switched_on();
			} elseif ( empty( $after[ $id ] ) && ! empty( $before[ $id ] ) ) {
				$feature->switched_off();
			}
		}
		// Pages cached before the change keep the old output (the version, the headers): clear the page caches.
		$was = array_keys( array_filter( $before ) );
		$now = array_keys( array_filter( $after ) );
		sort( $was );
		sort( $now );
		if ( $was !== $now ) {
			Page_Cache::purge();
		}
		// The upgrade.php file follows the setting right away, also for WP-CLI (admin_init catches anything missed).
		if ( empty( $after[ Upgrade_Helper::SETTING ] ) !== empty( $before[ Upgrade_Helper::SETTING ] ) ) {
			Upgrade_Helper::sync( ! empty( $after[ Upgrade_Helper::SETTING ] ) );
		}
	}

	/**
	 * Registered features, keyed by id.
	 *
	 * @return array<string, Feature>
	 */
	public function features() {
		return $this->features;
	}

	/**
	 * Stored settings.
	 *
	 * @return Settings
	 */
	public function settings() {
		return $this->settings;
	}
}
