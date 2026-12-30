<?php
/**
 * Groups of settings and the security score shown on the Status tab and in the admin menu.
 *
 * @package HelloAdmin\Guard
 */

namespace HelloAdmin\Guard;

defined( 'ABSPATH' ) || exit;

/**
 * Seven groups by topic, each setting in one primary group (some also show in a second one). The score is 100
 * minus the points of the open gaps. A gap closed by someone else (the host, another plugin) takes nothing, nor does a
 * setting the admin marked as not needed, so the score is never lowered by a choice made on purpose.
 */
class Score {

	/**
	 * Score bands: 0-49 red, 50-89 yellow, 90-100 green (as in PageSpeed Insights).
	 */
	const BANDS = array(
		'low'  => 49,
		'mid'  => 89,
		'high' => 100,
	);

	/**
	 * Setting id => group key. The order inside a group: sorted().
	 */
	const MAP = array(
		'limit_login'            => 'login',
		'risky_logins'           => 'login',
		'login_url'              => 'login',
		'user_enumeration'       => 'login',
		'admin_alert'            => 'login',
		'disable_xmlrpc'         => 'api',
		'disable_app_passwords'  => 'api',
		'hide_rest_index'        => 'api',
		'rest_for_users'         => 'api',
		'block_hidden_files'     => 'leaks',
		'block_backups'          => 'leaks',
		'forgotten_copies'       => 'leaks',
		'block_logs'             => 'leaks',
		'disable_listing'        => 'leaks',
		'block_dev_files'        => 'leaks',
		'block_core_internals'   => 'leaks',
		'disable_file_editor'    => 'code',
		'no_php_in_uploads'      => 'code',
		'block_inactive_plugins' => 'code',
		'checksums'              => 'code',
		'mu_plugins_watch'       => 'code',
		'old_plugins'            => 'code',
		'file_permissions'       => 'code',
		'hide_wp_version'        => 'mask',
		'hide_version_files'     => 'mask',
		'https_redirect'         => 'https',
		'hsts'                   => 'https',
		'security_headers'       => 'https',
		'ssl_expiry'             => 'https',
		'block_trace'            => 'https',
		'outgoing'               => 'watch',
	);

	/**
	 * Setting id => points. All together make exactly 100 (tools/check-points.py, run by tools/release.sh): a new
	 * setting takes its points from others.
	 */
	const POINTS = array(
		'limit_login'            => 5,
		'risky_logins'           => 5,
		'disable_xmlrpc'         => 5,
		'disable_file_editor'    => 5,
		'block_hidden_files'     => 5,
		'block_backups'          => 5,
		'forgotten_copies'       => 5,
		'no_php_in_uploads'      => 5,
		'outgoing'               => 4,
		'user_enumeration'       => 4,
		'https_redirect'         => 4,
		'block_logs'             => 4,
		'checksums'              => 4,
		'mu_plugins_watch'       => 4,
		'old_plugins'            => 4,
		'file_permissions'       => 4,
		'login_url'              => 3,
		'admin_alert'            => 3,
		'disable_listing'        => 3,
		'ssl_expiry'             => 3,
		'block_inactive_plugins' => 3,
		'disable_app_passwords'  => 2,
		'security_headers'       => 2,
		'hsts'                   => 2,
		'hide_wp_version'        => 1,
		'hide_version_files'     => 1,
		'hide_rest_index'        => 1,
		'rest_for_users'         => 1,
		'block_core_internals'   => 1,
		'block_dev_files'        => 1,
		'block_trace'            => 1,
	);

	/**
	 * Settings that also show in a second group (not counted twice in the total).
	 */
	const ALSO = array(
		'user_enumeration' => 'mask',
		'hide_rest_index'  => 'mask',
	);

	/**
	 * Status of every setting.
	 *
	 * @var Status
	 */
	private $status;

	/**
	 * All settings, keyed by id.
	 *
	 * @var Feature[]
	 */
	private $features;

	/**
	 * Builds the score from the stored check results.
	 *
	 * @param Status    $status   Status of the settings.
	 * @param Feature[] $features All settings, keyed by id.
	 */
	public function __construct( Status $status, array $features ) {
		$this->status   = $status;
		$this->features = $features;
	}

	/**
	 * Group titles and one-line descriptions, in display order.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function groups() {
		return array(
			'login' => array( __( 'Login and accounts', 'helloadmin-guard' ), __( 'Who can log in to the admin area, and how', 'helloadmin-guard' ) ),
			'api'   => array( __( 'API and remote access', 'helloadmin-guard' ), __( 'Doors for apps and bots', 'helloadmin-guard' ) ),
			'leaks' => array( __( 'File leaks', 'helloadmin-guard' ), __( 'What can be downloaded by a direct link', 'helloadmin-guard' ) ),
			'code'  => array( __( 'Site code and files', 'helloadmin-guard' ), __( 'So foreign code does not appear or run', 'helloadmin-guard' ) ),
			'https' => array( __( 'HTTPS and browser', 'helloadmin-guard' ), __( 'Secure connection and browser rules', 'helloadmin-guard' ) ),
			'mask'  => array( __( 'Hide WordPress traces', 'helloadmin-guard' ), __( 'The less is visible from outside, the fewer targeted attacks', 'helloadmin-guard' ) ),
			'watch' => array( __( 'Watching', 'helloadmin-guard' ), __( 'What the site does by itself', 'helloadmin-guard' ) ),
		);
	}

	/**
	 * Group of a setting.
	 *
	 * @param string $id Setting id.
	 * @return string Group key, 'watch' for an unknown id.
	 */
	public static function group_of( $id ) {
		return isset( self::MAP[ $id ] ) ? self::MAP[ $id ] : 'watch';
	}

	/**
	 * Points of a setting: what it takes from 100 while its gap is open.
	 *
	 * @param string $id Setting id.
	 * @return int 1-5, 0 for an unknown id.
	 */
	public static function points( $id ) {
		return isset( self::POINTS[ $id ] ) ? self::POINTS[ $id ] : 0;
	}

	/**
	 * Whether the points of a setting are taken away now. A setting marked as not needed takes nothing. Not checked yet
	 * counts as open, as the Status tab lists it: a score of 100 next to a list of open gaps would be a lie. An alert
	 * that is off takes its points too, otherwise a site with nothing turned on would start with all of them.
	 *
	 * @param string $state State of the setting (Status::of()).
	 * @return bool
	 */
	public static function takes( $state ) {
		return ! in_array( $state, array( 'on', 'covered', 'skipped' ), true );
	}

	/**
	 * Setting ids in display order: more points first, then by priority().
	 *
	 * @param Feature[] $features Settings, keyed by id.
	 * @return string[]
	 */
	public static function sorted( array $features ) {
		$order = array();
		foreach ( $features as $id => $feature ) {
			$order[ $id ] = $feature->priority() - 1000 * self::points( $id );
		}
		asort( $order );
		return array_keys( $order );
	}

	/**
	 * Band of a score.
	 *
	 * @param int $score 0-100.
	 * @return string low, mid or high.
	 */
	public static function band( $score ) {
		foreach ( self::BANDS as $band => $max ) {
			if ( $score <= $max ) {
				return $band;
			}
		}
		return 'high';
	}

	/**
	 * Score of the given settings, or of all of them: 100 minus the points of the open gaps. For a part of the settings
	 * it is the percent of their own points.
	 *
	 * @param string[]|null         $ids      Setting ids, null for all.
	 * @param array<string, string> $override Setting id => state to use instead of the stored one.
	 * @return int 0-100; 100 when nothing counts.
	 */
	public function of( $ids = null, array $override = array() ) {
		$taken = 0;
		$all   = 0;
		foreach ( null === $ids ? array_keys( $this->features ) : $ids as $id ) {
			if ( ! isset( $this->features[ $id ] ) ) {
				continue;
			}
			$all += self::points( $id );
			if ( self::takes( isset( $override[ $id ] ) ? $override[ $id ] : $this->status->of( $id ) ) ) {
				$taken += self::points( $id );
			}
		}
		return $all ? (int) round( 100 * ( $all - $taken ) / $all ) : 100;
	}

	/**
	 * Score after a set of settings is saved: turned on = closed, turned off = open unless something else closes it,
	 * skipped = takes nothing. A setting that is on but does not work stays that way, and server rules that this server
	 * cannot take do not turn on. Used to show what an import would do.
	 *
	 * @param array<string, mixed> $option Settings that would be saved.
	 * @return int
	 */
	public function after( array $option ) {
		$override = array();
		$no_file  = in_array( Htaccess::server(), array( 'nginx', 'other' ), true ) || ! Htaccess::writable();
		foreach ( $this->features as $id => $feature ) {
			$state = $this->status->of( $id );
			if ( ! empty( $option['enabled'][ $id ] ) ) {
				if ( 'broken' !== $state && ! ( $no_file && $feature instanceof Htaccess_Feature && 'on' !== $state ) ) {
					$override[ $id ] = 'on';
				} elseif ( 'skipped' === $state ) {
					$override[ $id ] = 'open'; // The file takes the "skip" mark away.
				}
			} elseif ( ! empty( $option['skip'][ $id ] ) ) {
				$override[ $id ] = 'skipped';
			} elseif ( 'on' === $state || 'broken' === $state ) {
				$override[ $id ] = 'open';
			}
		}
		return $this->of( null, $override );
	}

	/**
	 * Whether anything in a group counts (all skipped: nothing to score).
	 *
	 * @param string $group Group key.
	 * @return bool
	 */
	public function counted( $group ) {
		foreach ( $this->ids( $group ) as $id ) {
			if ( 'skipped' !== $this->status->of( $id ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Score of one group in percent of its own points (settings of the group plus the ones that also show in it).
	 *
	 * @param string $group Group key.
	 * @return int
	 */
	public function of_group( $group ) {
		return $this->of( $this->ids( $group ) );
	}

	/**
	 * Setting ids of a group, in display order, including the ones that also show in it.
	 *
	 * @param string $group Group key.
	 * @return string[]
	 */
	public function ids( $group ) {
		$ids = array();
		foreach ( self::sorted( $this->features ) as $id ) {
			if ( self::group_of( $id ) === $group || ( isset( self::ALSO[ $id ] ) && self::ALSO[ $id ] === $group ) ) {
				$ids[] = $id;
			}
		}
		return $ids;
	}

	/**
	 * Total score. Cheap: it reads the stored check results (Status), it does not run any check, so the admin menu
	 * can show it on every page.
	 *
	 * @return int
	 */
	public function total() {
		return $this->of();
	}
}
