<?php
/**
 * Status of every setting: closed by this plugin, closed by someone else, open, or not needed.
 *
 * @package HelloAdmin\Guard
 */

namespace HelloAdmin\Guard;

defined( 'ABSPATH' ) || exit;

/**
 * Runs the checks (Feature::probe()) in the background from the settings page, keeps the results for a day and
 * counts the open gaps for the number next to the menu item.
 */
class Status {

	const CACHE = 'helloadmin_guard_status';
	const AJAX  = 'helloadmin_guard_check';
	const NONCE = 'helloadmin-guard-check';
	const TTL   = DAY_IN_SECONDS;

	/**
	 * Security plugins that can close the same gaps, by plugin file. Used only to name the likely source.
	 */
	const KNOWN = array(
		'wordfence/wordfence.php'                         => 'Wordfence',
		'better-wp-security/better-wp-security.php'       => 'Kadence Security (Solid Security)',
		'ithemes-security-pro/ithemes-security-pro.php'   => 'Solid Security Pro',
		'all-in-one-wp-security-and-firewall/wp-security.php' => 'All-In-One Security',
		'really-simple-ssl/rlrsssl-really-simple-ssl.php' => 'Really Simple Security',
		'really-simple-ssl-pro/really-simple-ssl-pro.php' => 'Really Simple Security Pro',
		'sucuri-scanner/sucuri.php'                       => 'Sucuri Security',
		'wp-simple-firewall/icwp-wpsf.php'                => 'Shield Security',
		'defender-security/wp-defender.php'               => 'Defender',
		'limit-login-attempts-reloaded/limit-login-attempts-reloaded.php' => 'Limit Login Attempts Reloaded',
		'loginizer/loginizer.php'                         => 'Loginizer',
		'wps-hide-login/wps-hide-login.php'               => 'WPS Hide Login',
		'disable-xml-rpc/disable-xml-rpc.php'             => 'Disable XML-RPC',
		'disable-xml-rpc-api/disable-xml-rpc-api.php'     => 'Disable XML-RPC-API',
		'headers-security-advanced-hsts-wp/headers-security-advanced-hsts-wp.php' => 'Headers Security Advanced & HSTS WP',
		'hide-my-wp/index.php'                            => 'Hide My WP Ghost',
	);

	/**
	 * Settings, keyed by id.
	 *
	 * @var array<string, Feature>
	 */
	private $features;

	/**
	 * Stored settings.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Keeps what the checks need.
	 *
	 * @param Settings               $settings Stored settings.
	 * @param array<string, Feature> $features Settings, keyed by id.
	 */
	public function __construct( Settings $settings, array $features ) {
		$this->settings = $settings;
		$this->features = $features;
	}

	/**
	 * Adds the AJAX handler that runs the checks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'wp_ajax_' . self::AJAX, array( $this, 'ajax' ) );
		// Saved settings change what the site answers: check again on the next visit of the settings page.
		add_action( 'update_option_' . Settings::OPTION, array( __CLASS__, 'changed' ), 10, 2 );
	}

	/**
	 * Drops the stored results.
	 *
	 * @return void
	 */
	public static function forget() {
		delete_transient( self::CACHE );
		self::$memo = false;
	}

	/**
	 * Stored results read in this request (false: not read yet). count() asks for every feature.
	 *
	 * @var array<string, mixed>|null|false
	 */
	private static $memo = false;

	/**
	 * After a save, marks the settings that were switched or edited as due for a new check and forgets their old
	 * results. The other results stay. The check runs on the next load of the settings page (run_pending()), not
	 * here: in this request the plugin still works with the old settings.
	 *
	 * @param mixed $old_value Option value before the save.
	 * @param mixed $new_value Option value after the save.
	 * @return void
	 */
	public static function changed( $old_value, $new_value ) {
		$data = self::cached();
		if ( null === $data ) {
			return;
		}
		$old_value = is_array( $old_value ) ? $old_value : array();
		$new_value = is_array( $new_value ) ? $new_value : array();
		$pending   = isset( $data['pending'] ) ? $data['pending'] : array();
		foreach ( array( 'enabled', 'fields' ) as $key ) {
			$before = isset( $old_value[ $key ] ) && is_array( $old_value[ $key ] ) ? $old_value[ $key ] : array();
			$after  = isset( $new_value[ $key ] ) && is_array( $new_value[ $key ] ) ? $new_value[ $key ] : array();
			foreach ( array_keys( $before + $after ) as $id ) {
				if ( ( isset( $before[ $id ] ) ? $before[ $id ] : null ) !== ( isset( $after[ $id ] ) ? $after[ $id ] : null ) ) {
					unset( $data['closed'][ $id ] );
					$pending[] = (string) $id;
				}
			}
		}
		if ( $pending ) {
			$data['pending'] = array_values( array_unique( $pending ) );
			set_transient( self::CACHE, $data, self::TTL );
			self::$memo = false;
		}
	}

	/**
	 * Checks only the settings changed by the last save, so the settings page shows the right state at once,
	 * without a second page load.
	 *
	 * @return void
	 */
	public function run_pending() {
		$data = self::cached();
		if ( null === $data || empty( $data['pending'] ) ) {
			return;
		}
		try {
			foreach ( $data['pending'] as $id ) {
				if ( isset( $this->features[ $id ] ) ) {
					$data['closed'][ $id ] = $this->features[ $id ]->probe();
					$data['seen'][ $id ]   = self::mark( $this->settings, $id );
				}
			}
		} finally {
			Probe::cleanup();
		}
		unset( $data['pending'] );
		set_transient( self::CACHE, $data, self::TTL );
		self::$memo = false;
	}

	/**
	 * Stored results, or null when there are none or they are older than a day.
	 *
	 * @return array{time: int, closed: array<string, bool|null>, seen?: array<string, string>, plugins?: string, pending?: string[]}|null
	 */
	public static function cached() {
		if ( false !== self::$memo ) {
			return self::$memo;
		}
		self::$memo = self::read_cache();
		return self::$memo;
	}

	/**
	 * Reads the stored results (see cached()).
	 *
	 * @return array{time: int, closed: array<string, bool|null>, seen?: array<string, string>, plugins?: string, pending?: string[]}|null
	 */
	private static function read_cache() {
		$data = get_transient( self::CACHE );
		if ( ! is_array( $data ) || ! isset( $data['time'], $data['closed'] ) || ! is_array( $data['closed'] ) ) {
			return null;
		}
		// Another plugin was switched on or off since the check: it may have closed or opened a gap.
		if ( ! isset( $data['plugins'] ) || self::plugins_mark() !== $data['plugins'] ) {
			return null;
		}
		// Settings changed without a save on the settings page (database import, SQL, code): results taken with the
		// old settings no longer say anything, so treat them as not checked and check them on the next page load.
		if ( isset( $data['seen'] ) && is_array( $data['seen'] ) ) {
			$settings = new Settings();
			$pending  = isset( $data['pending'] ) ? $data['pending'] : array();
			foreach ( $data['seen'] as $id => $fingerprint ) {
				if ( self::mark( $settings, (string) $id ) !== $fingerprint ) {
					unset( $data['closed'][ $id ] );
					$pending[] = (string) $id;
				}
			}
			if ( $pending ) {
				$data['pending'] = array_values( array_unique( $pending ) );
			}
		}
		return $data;
	}

	/**
	 * What a stored result depends on: the saved values of the setting and, for the forgotten copies, the folders with
	 * them, so that a copy that appears or goes away is checked on the next page load and not a day later. The same for
	 * the certificate, HSTS and a site address that moves between http and https.
	 *
	 * @param Settings $settings Stored settings.
	 * @param string   $id       Setting id.
	 * @return string
	 */
	private static function mark( Settings $settings, $id ) {
		$mark = $settings->fingerprint( $id );
		if ( in_array( $id, array( 'ssl_expiry', 'hsts' ), true ) ) {
			return $mark . '|' . ( Features\Https_Redirect::https_site() ? 'https' : 'http' );
		}
		return 'forgotten_copies' === $id ? $mark . '|' . md5( implode( '/', array_keys( Features\Forgotten_Copies::copies() ) ) ) : $mark;
	}

	/**
	 * Mark of the set of active plugins (of the site and of the network), whatever their order. Compared on reading
	 * instead of hooks on activation: those do not run for a silent switch or a change in the database.
	 *
	 * @return string
	 */
	private static function plugins_mark() {
		$active = array_values( (array) get_option( 'active_plugins', array() ) );
		if ( is_multisite() ) {
			$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}
		sort( $active );
		return md5( (string) wp_json_encode( $active ) );
	}

	/**
	 * Runs every check and stores the results.
	 *
	 * @return array{time: int, closed: array<string, bool|null>, seen: array<string, string>, plugins: string}
	 */
	public function run() {
		$closed = array();
		$seen   = array();
		try {
			foreach ( $this->features as $id => $feature ) {
				$closed[ $id ] = $feature->probe();
				$seen[ $id ]   = self::mark( $this->settings, $id );
			}
		} finally {
			Probe::cleanup();
		}
		$data = array(
			'time'    => time(),
			'closed'  => $closed,
			'seen'    => $seen,
			'plugins' => self::plugins_mark(),
		);
		set_transient( self::CACHE, $data, self::TTL );
		self::$memo = false;
		return $data;
	}

	/**
	 * Runs the checks for the settings page script.
	 *
	 * @return void
	 */
	public function ajax() {
		check_ajax_referer( self::NONCE );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}
		$this->run();
		wp_send_json_success();
	}

	/**
	 * Status of one setting.
	 *
	 * @param string $id Setting id.
	 * @return string on (closed by this plugin), broken (on here, but the check still finds the gap open),
	 *                covered (closed by someone else), open, skipped (marked as not needed), off (an alert that is
	 *                off) or unknown.
	 */
	public function of( $id ) {
		$on     = $this->settings->is_enabled( $id );
		$cached = self::cached();
		$closed = null !== $cached && array_key_exists( $id, $cached['closed'] ) ? $cached['closed'][ $id ] : null;

		if ( $on ) {
			return false === $closed ? 'broken' : 'on';
		}
		if ( $this->settings->is_skipped( $id ) ) {
			return 'skipped';
		}
		if ( isset( $this->features[ $id ] ) && $this->features[ $id ]->is_alert() ) {
			return 'off';
		}
		if ( true === $closed ) {
			return 'covered';
		}
		return false === $closed ? 'open' : 'unknown';
	}

	/**
	 * Number of gaps that need attention: open ones and settings that are on but do not work.
	 * A setting that is off, not skipped and was just switched off (the stored check has no result for it) counts
	 * as open. With no stored check at all (first run, or results dropped after an update or a .htaccess fix) the
	 * check is still running: such settings do not count yet, otherwise the menu shows a number for a few seconds
	 * that disappears once the check finds the gap closed another way. A check that could not tell (stored null)
	 * does not count. An alert that is off is not a gap: it counts only for the menu, where the number is the same as in
	 * the "Not protected" list.
	 *
	 * @param bool $alerts Whether to count alerts that are off too.
	 * @return int
	 */
	public function count( $alerts = false ) {
		$count  = 0;
		$cached = self::cached();
		foreach ( array_keys( $this->features ) as $id ) {
			$status    = $this->of( $id );
			$unchecked = null !== $cached && ! array_key_exists( $id, $cached['closed'] );
			if ( in_array( $status, array( 'open', 'broken' ), true ) || ( 'unknown' === $status && $unchecked ) || ( $alerts && 'off' === $status && null !== $cached ) ) {
				++$count;
			}
		}
		return $count;
	}

	/**
	 * Names of active security plugins that may have closed the gap.
	 *
	 * @return string[]
	 */
	public static function suspects() {
		$active = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			// Plugins activated for the whole network are not in the site's own list.
			$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}
		$names = array();
		foreach ( self::KNOWN as $file => $name ) {
			if ( in_array( $file, $active, true ) ) {
				$names[] = $name;
			}
		}
		return $names;
	}

	/**
	 * Data for the settings page script.
	 *
	 * @return array<string, mixed>
	 */
	public static function script_data() {
		return array(
			'checkAction'  => self::AJAX,
			'checkNonce'   => wp_create_nonce( self::NONCE ),
			'checkNeeded'  => null === self::cached(),
			'checkingText' => __( 'Checking…', 'helloadmin-guard' ),
			'checkFailed'  => __( 'The check did not run: the server did not answer or the page is too old. Reload the page and press Check again.', 'helloadmin-guard' ),
			'notChecked'   => __( 'The site has not been checked yet.', 'helloadmin-guard' ),
		);
	}
}
