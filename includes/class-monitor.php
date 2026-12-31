<?php
/**
 * Monitoring tab: every watching setting as one row with its state and a 30-day history.
 *
 * @package HelloAdmin\Guard
 */

namespace HelloAdmin\Guard;

defined( 'ABSPATH' ) || exit;

/**
 * A monitor is a setting that watches the site (alerts, the file check, outgoing requests) or a deadline the plugin
 * reads itself. Each has a state: alert (needs action), warn (attention), ok, off. The worst state of each day is
 * kept for 30 days in one small option, so the tab draws a bar per day. A new monitor is one more entry in
 * monitors(); the layout does not change.
 */
class Monitor {

	/**
	 * Option with the history: Y-m-d => monitor id => state, last 30 days.
	 */
	const HISTORY = 'helloadmin_guard_history';

	/**
	 * Option with failed logins per day: Y-m-d => count, last 30 days.
	 */
	const FAILED = 'helloadmin_guard_failed_logins';

	/**
	 * Daily WP-Cron hook that writes the history on quiet days too.
	 */
	const CRON = 'helloadmin_guard_history';

	/**
	 * Display preference: list or tiles (user meta).
	 */
	const VIEW_META = 'helloadmin_guard_monitor_view';

	/**
	 * Watching settings => the state they show when they find something. The login attacks row needs
	 * limit_login, so Turn all on turns that one on too.
	 */
	const ALERTS = array(
		'checksums'        => 'alert',
		'mu_plugins_watch' => 'alert',
		'admin_alert'      => 'alert',
		'old_plugins'      => 'warn',
		'file_permissions' => 'warn',
		'outgoing'         => 'warn',
		'ssl_expiry'       => 'warn',
	);

	/**
	 * Pinned monitors of the user (user meta): their panels stay open even when all is fine.
	 */
	const PIN_META = 'helloadmin_guard_monitor_pins';

	/**
	 * Monitors with something to show also when all is fine: only these have a star.
	 */
	const PINNABLE = array( 'attacks' );

	/**
	 * Tags in the lines about versions: names in bold, versions in the colour of their state.
	 */
	const TAGS = array(
		'strong' => array(),
		'span'   => array( 'class' => true ),
	);

	/**
	 * State order, worst first.
	 */
	const ORDER = array(
		'alert' => 0,
		'warn'  => 1,
		'ok'    => 2,
		'off'   => 3,
	);

	/**
	 * Settings, statuses, features.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * All settings, keyed by id.
	 *
	 * @var Feature[]
	 */
	private $features;

	/**
	 * Sets up the monitors.
	 *
	 * @param Settings  $settings Stored settings.
	 * @param Feature[] $features All settings, keyed by id.
	 */
	public function __construct( Settings $settings, array $features ) {
		$this->settings = $settings;
		$this->features = $features;
	}

	/**
	 * Hooks: failed login counter, daily history, list/tiles switch.
	 *
	 * @return void
	 */
	public static function register() {
		add_action( 'wp_login_failed', array( __CLASS__, 'count_failed' ) );
		add_action( self::CRON, array( __CLASS__, 'daily' ) );
		add_action( 'admin_init', array( __CLASS__, 'schedule' ) );
		add_action( 'admin_post_helloadmin_guard_monitor_view', array( __CLASS__, 'switch_view' ) );
		add_action( 'admin_post_helloadmin_guard_monitor_all', array( __CLASS__, 'turn_on_all' ) );
		add_action( 'admin_post_helloadmin_guard_monitor_pin', array( __CLASS__, 'pin' ) );
	}

	/**
	 * Schedules the daily history run once.
	 *
	 * @return void
	 */
	public static function schedule() {
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON );
		}
	}

	/**
	 * Daily run: stores today's states. Old or missing check results are renewed first, so the score of the day is
	 * the real one.
	 *
	 * @return void
	 */
	public static function daily() {
		$plugin = Plugin::instance();
		$status = new Status( $plugin->settings(), $plugin->features() );
		if ( null === Status::cached() ) {
			$status->run();
		} else {
			$status->run_pending();
		}
		( new self( $plugin->settings(), $plugin->features() ) )->record();
	}

	/**
	 * One more failed login today.
	 *
	 * @return void
	 */
	public static function count_failed() {
		$day    = wp_date( 'Y-m-d' );
		$counts = (array) get_option( self::FAILED, array() );

		$counts[ $day ] = ( isset( $counts[ $day ] ) ? (int) $counts[ $day ] : 0 ) + 1;
		update_option( self::FAILED, self::last_days( $counts ), false );
	}

	/**
	 * Saves the list/tiles choice of the current user.
	 *
	 * @return void
	 */
	public static function switch_view() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do this.', 'helloadmin-guard' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'helloadmin_guard_monitor_view' );
		$view = isset( $_POST['view'] ) && 'tiles' === $_POST['view'] ? 'tiles' : 'list';
		update_user_meta( get_current_user_id(), self::VIEW_META, $view );
		wp_safe_redirect( Admin_Page::url( 'monitoring' ) );
		exit;
	}

	/**
	 * Pins or unpins a monitor for the current user.
	 *
	 * @return void
	 */
	public static function pin() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do this.', 'helloadmin-guard' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'helloadmin_guard_monitor_pin' );
		$id   = isset( $_POST['monitor'] ) ? sanitize_key( wp_unslash( $_POST['monitor'] ) ) : '';
		$pins = (array) get_user_meta( get_current_user_id(), self::PIN_META, true );
		$pins = in_array( $id, $pins, true ) ? array_values( array_diff( $pins, array( $id ) ) ) : array_merge( $pins, array( $id ) );
		update_user_meta( get_current_user_id(), self::PIN_META, array_slice( array_filter( $pins ), 0, 20 ) );
		wp_safe_redirect( Admin_Page::url( 'monitoring' ) . '#hag-panel-' . $id );
		exit;
	}

	/**
	 * Star button that pins a monitor.
	 *
	 * @param string $id     Monitor id.
	 * @param bool   $pinned Whether it is pinned.
	 * @return string
	 */
	private static function star( $id, $pinned ) {
		return sprintf(
			'<form method="post" action="%1$s" class="hag2-pin-f"><input type="hidden" name="action" value="helloadmin_guard_monitor_pin"><input type="hidden" name="monitor" value="%2$s">%3$s<button type="submit" class="hag2-pin%4$s" title="%5$s" aria-pressed="%6$s">%7$s</button></form>',
			esc_url( admin_url( 'admin-post.php' ) ),
			esc_attr( $id ),
			wp_nonce_field( 'helloadmin_guard_monitor_pin', '_wpnonce', true, false ),
			$pinned ? ' on' : '',
			esc_attr( $pinned ? __( 'Show the card only when something needs attention', 'helloadmin-guard' ) : __( 'Always show the card below the list', 'helloadmin-guard' ) ),
			$pinned ? 'true' : 'false',
			Icons::svg( $pinned ? 'star-fill' : 'star', 16, $pinned ? '#f5b800' : '#8c8f94' ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG.
		);
	}

	/**
	 * Detail panels, two per row: monitors that need attention and have more to say than their row, and the pinned ones.
	 *
	 * @param array<string, array{time: int, name: string, group: string, state: string, line: string, link: string}> $monitors Monitors.
	 * @param array<string, array{0: string, 1: string, 2: string, 3: string}>                                        $colors State colours.
	 * @return void
	 */
	private function render_panels( array $monitors, array $colors ) {
		$pins  = (array) get_user_meta( get_current_user_id(), self::PIN_META, true );
		$shown = array_filter(
			$monitors,
			function ( $m, $id ) use ( $pins ) {
				if ( in_array( $id, self::PINNABLE, true ) ) {
					return 'ok' !== $m['state'] || in_array( $id, $pins, true );
				}
				return in_array( $m['state'], array( 'alert', 'warn' ), true ) && $this->says_more( $id, $m );
			},
			ARRAY_FILTER_USE_BOTH
		);
		if ( ! $shown ) {
			return;
		}
		echo '<div class="hag2-panels">';
		foreach ( $shown as $id => $m ) {
			printf( '<div class="hag2-panel" id="hag-panel-%1$s" style="border-top-color:%2$s"><header>%3$s<h4>%4$s</h4>%5$s</header><div class="hag2-pbody">', esc_attr( $id ), esc_attr( $colors[ $m['state'] ][0] ), Status_Tab::shape( $colors[ $m['state'] ][3] ), esc_html( $m['name'] ), in_array( $id, self::PINNABLE, true ) ? self::star( $id, in_array( $id, $pins, true ) ) : '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG and escaped form.
			$this->panel_body( $id, $m );
			printf( '</div><footer><a class="button" href="%1$s">%2$s</a></footer></div>', esc_url( $m['link'] ), esc_html__( 'Open →', 'helloadmin-guard' ) );
		}
		echo '</div>';
	}

	/**
	 * Whether the findings of a monitor say more than its row in the list.
	 *
	 * @param string                                                                                   $id Monitor id.
	 * @param array{time: int, name: string, group: string, state: string, line: string, link: string} $m  Monitor.
	 * @return bool
	 */
	private function says_more( $id, array $m ) {
		if ( 'deadlines' === $id ) {
			return true; // The updates by name.
		}
		$found = isset( $this->features[ $id ] ) ? $this->findings( $id ) : array();
		return $found && array( $m['line'] ) !== $found;
	}

	/**
	 * What a panel shows: all findings, or the numbers of the monitor.
	 *
	 * @param string                                                                                   $id Monitor id.
	 * @param array{time: int, name: string, group: string, state: string, line: string, link: string} $m  Monitor.
	 * @return void
	 */
	private function panel_body( $id, array $m ) {
		if ( 'attacks' === $id ) {
			$failed = (array) get_option( self::FAILED, array() );
			$days   = array();
			$max    = 1;
			for ( $i = 6; $i >= 0; $i-- ) {
				$day          = self::day( $i );
				$days[ $day ] = isset( $failed[ $day ] ) ? (int) $failed[ $day ] : 0;
				$max          = max( $max, $days[ $day ] );
			}
			echo '<div class="hag2-chart">';
			foreach ( $days as $day => $n ) {
				printf( '<div><span>%1$d</span><i style="height:%2$dpx"></i><small>%3$s</small></div>', (int) $n, (int) round( 70 * $n / $max ) + 2, esc_html( substr( $day, 8, 2 ) . '.' . substr( $day, 5, 2 ) ) );
			}
			echo '</div><p class="hag2-mut">' . esc_html( $m['line'] ) . '</p>';
			return;
		}
		if ( 'deadlines' === $id ) {
			$line = Tips::php_line();
			if ( '' !== $line ) {
				printf( '<p class="%1$s">%2$s</p>', in_array( Tips::php_state(), array( 'low', 'mid' ), true ) ? 'hag-warning' : 'hag2-php', wp_kses( $line, self::TAGS ) );
			}
			$list = Tips::updates_list();
			foreach ( array_merge( array( Tips::wp_line() ), Tips::theme_lines(), Tips::updates_text( $list['blocked'] ) ) as $text ) {
				printf( '<p class="hag2-php">%s</p>', wp_kses( $text, self::TAGS ) );
			}
			Setting_Panel::print_warnings( $id, $list['lines'] );
			echo '<p class="hag2-mut">' . esc_html__( 'New versions fix errors and often close security holes. Before you update, we recommend making a backup and checking the updates on a test copy of the site.', 'helloadmin-guard' ) . '</p>';
			return;
		}
		// Drawn like in the setting itself: commands on their own lines, a long list folded.
		Setting_Panel::print_warnings( $id, 'outgoing' === $id ? array_map( 'esc_html', $this->findings( $id ) ) : $this->features[ $id ]->warnings() );
	}

	/**
	 * Turns on every watching setting that is off (same path as the Status toggles: the option is saved and the
	 * registered sanitize callback applies it).
	 *
	 * @return void
	 */
	public static function turn_on_all() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do this.', 'helloadmin-guard' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'helloadmin_guard_monitor_all' );
		$option = get_option( Settings::OPTION, array() );
		$option = is_array( $option ) ? $option : array();
		foreach ( array( 'enabled', 'skip' ) as $key ) {
			$option[ $key ] = isset( $option[ $key ] ) && is_array( $option[ $key ] ) ? $option[ $key ] : array();
		}
		$features = Plugin::instance()->features();
		$settings = Plugin::instance()->settings();
		foreach ( array_merge( array_keys( self::ALERTS ), array( 'limit_login' ) ) as $id ) {
			if ( isset( $features[ $id ] ) && '' !== Setting_Panel::need( $features[ $id ], $settings ) ) {
				continue; // It has nothing to watch here (the certificate of a site with http://).
			}
			$option['enabled'][ $id ] = true;
			unset( $option['skip'][ $id ] );
		}
		// The save marks only the switched settings for a new check (Status::changed()).
		update_option( Settings::OPTION, $option );
		$errors = get_settings_errors( Settings::OPTION );
		if ( $errors ) {
			set_transient( 'settings_errors', $errors, 30 );
		}
		wp_safe_redirect( Admin_Page::url( 'monitoring', $errors ? array( 'settings-updated' => 'true' ) : array() ) );
		exit;
	}

	/**
	 * Warnings of a setting as plain text. warnings() returns HTML (some settings escape their text, some add
	 * markup), so tags are stripped and entities decoded once; the output escapes it again.
	 *
	 * @param Feature $feature Setting.
	 * @return string[]
	 */
	private static function plain_warnings( Feature $feature ) {
		$out = array();
		foreach ( (array) $feature->warnings() as $html ) {
			$text = trim( html_entity_decode( wp_strip_all_tags( str_replace( '<br>', ' ', (string) $html ) ), ENT_QUOTES, 'UTF-8' ) );
			if ( '' !== $text ) {
				$out[] = $text;
			}
		}
		return $out;
	}

	/**
	 * What a watching setting found, one line per finding.
	 *
	 * @param string $id Setting id.
	 * @return string[]
	 */
	private function findings( $id ) {
		if ( 'outgoing' !== $id ) {
			return self::plain_warnings( $this->features[ $id ] );
		}
		$out = array();
		foreach ( Features\Outgoing::unsafe() as $entry ) {
			$out[] = $entry['host'] . ' (' . Features\Outgoing::who_name( $entry['who'] ) . '): ' . implode( ' ', Features\Outgoing::connection( $entry ) );
		}
		return $out;
	}

	/**
	 * A site date some days ago, counted in calendar days of the site timezone (a daylight saving change does
	 * not shift it to the neighbour day).
	 *
	 * @param int $ago Days ago, 0 = today.
	 * @return string Y-m-d.
	 */
	public static function day( $ago ) {
		return ( new \DateTimeImmutable( 'today', wp_timezone() ) )->modify( '-' . (int) $ago . ' days' )->format( 'Y-m-d' );
	}

	/**
	 * Keeps the last 30 days of a dated list.
	 *
	 * @param array<string, mixed> $items Y-m-d => value.
	 * @return array<string, mixed>
	 */
	private static function last_days( array $items ) {
		ksort( $items );
		return array_slice( $items, -30, null, true );
	}

	/**
	 * All monitors with their current state.
	 *
	 * @return array<string, array{time: int, name: string, group: string, state: string, line: string, link: string}>
	 */
	public function monitors() {
		$groups = Score::groups();
		$out    = array();
		foreach ( self::ALERTS as $id => $bad ) {
			if ( ! isset( $this->features[ $id ] ) ) {
				continue;
			}
			$feature = $this->features[ $id ];
			$on      = $this->settings->is_enabled( $id );
			$found   = $on ? $this->findings( $id ) : array();
			$line    = $found ? self::short( $found[0] ) : '';
			if ( 'outgoing' === $id && $on ) {
				$hosts = count( Features\Outgoing::outside_hosts() );
				/* translators: %d: number of outside servers. */
				$line = sprintf( _n( '%d server outside WordPress.org', '%d servers outside WordPress.org', $hosts, 'helloadmin-guard' ), $hosts );
				if ( $found ) {
					$unsafe = count( array_unique( array_column( Features\Outgoing::unsafe(), 'host' ) ) );
					/* translators: %d: number of servers. */
					$line .= '. ' . sprintf( _n( '%d of them without verified HTTPS.', '%d of them without verified HTTPS.', $unsafe, 'helloadmin-guard' ), $unsafe );
				}
			}
			$out[ $id ] = array(
				'time'  => $on ? self::checked( $id ) : 0,
				'name'  => $feature->title(),
				'group' => $groups[ Score::group_of( $id ) ][0],
				'state' => ! $on ? 'off' : ( $found ? $bad : 'ok' ),
				'line'  => ! $on ? self::short( wp_strip_all_tags( $feature->what() ) ) : ( '' !== $line ? $line : __( 'Nothing found', 'helloadmin-guard' ) ),
				'link'  => 'outgoing' === $id ? Admin_Page::url( 'outgoing' ) : ( 'checksums' === $id ? Admin_Page::url( 'checksums' ) : Setting_Panel::url( $id ) ),
			);
		}

		$failed = (array) get_option( self::FAILED, array() );
		$week   = 0;
		foreach ( $failed as $day => $count ) {
			// Days are compared as site dates (Y-m-d strings sort as dates): today and the six days before.
			$week += $day >= self::day( 6 ) ? (int) $count : 0;
		}
		$on_login       = $this->settings->is_enabled( 'limit_login' );
		$out['attacks'] = array(
			'time'  => $on_login ? time() : 0,
			'name'  => __( 'Login attacks', 'helloadmin-guard' ),
			'group' => $groups['login'][0],
			'state' => ! $on_login ? 'off' : ( (int) get_option( Features\Limit_Login::ALL_LOCK_OPTION, 0 ) > time() ? 'warn' : 'ok' ),
			/* translators: %d: failed logins in the last 7 days. */
			'line'  => sprintf( _n( '%d failed login in 7 days', '%d failed logins in 7 days', $week, 'helloadmin-guard' ), $week ),
			'link'  => Setting_Panel::url( 'limit_login' ),
		);

		$php     = Tips::check( 'php' );
		$level   = Tips::php_state();
		$wp      = Tips::wp_state();
		$waiting = Tips::updates_waiting();
		$parts   = array();
		if ( $php ) {
			$parts[] = $php['line'];
		}
		$parts            = array_merge( $parts, $waiting ? $waiting : array( __( 'no updates for WordPress, plugins and themes', 'helloadmin-guard' ) ) );
		$out['deadlines'] = array(
			'time'  => time(),
			'name'  => __( 'Deadlines: PHP and updates', 'helloadmin-guard' ),
			'group' => $groups['code'][0],
			'state' => 'low' === $level || 'low' === $wp['level'] ? 'alert' : ( $waiting || 'mid' === $level ? 'warn' : 'ok' ),
			'line'  => implode( ' · ', $parts ), // For e-mails; the page shows Tips::versions_line().
			'link'  => Admin_Page::url( 'tips' ) . ( $waiting && ( ! $php || $php['done'] ) ? '#hag-tip-updates' : '#hag-tip-php' ),
		);
		return $out;
	}

	/**
	 * When a monitor last checked, from the option its setting keeps.
	 *
	 * @param string $id Setting id.
	 * @return int Unix time, 0 when unknown.
	 */
	private static function checked( $id ) {
		$options = array(
			'admin_alert'      => 'helloadmin_guard_admins_checked',
			'mu_plugins_watch' => 'helloadmin_guard_mu_checked',
			'old_plugins'      => 'helloadmin_guard_old_plugins_checked',
			'file_permissions' => 'helloadmin_guard_file_permissions_checked',
		);
		if ( isset( $options[ $id ] ) ) {
			return (int) get_option( $options[ $id ], 0 );
		}
		$stored = array(
			'ssl_expiry' => 'helloadmin_guard_ssl_result',
			'checksums'  => 'helloadmin_guard_checksums',
		);
		if ( isset( $stored[ $id ] ) ) {
			$value = get_option( $stored[ $id ] );
			return is_array( $value ) && isset( $value['checked'] ) ? (int) $value['checked'] : 0;
		}
		// The list grows with every request the site makes: the last one is the last time it was looked at.
		$last = 'outgoing' === $id ? array_column( Features\Outgoing::stored(), 'last' ) : array();
		return $last ? (int) max( $last ) : 0;
	}

	/**
	 * Short date and time: today, yesterday, or the date (the year only when it is not this year).
	 *
	 * @param int $time Unix time.
	 * @return string
	 */
	public static function when( $time ) {
		if ( ! $time ) {
			return '–';
		}
		$day   = wp_date( 'Y-m-d', $time );
		$clock = wp_date( 'H:i', $time );
		if ( wp_date( 'Y-m-d' ) === $day ) {
			/* translators: %s: time of day. */
			return sprintf( __( 'today %s', 'helloadmin-guard' ), $clock );
		}
		if ( wp_date( 'Y-m-d', time() - DAY_IN_SECONDS ) === $day ) {
			/* translators: %s: time of day. */
			return sprintf( __( 'yesterday %s', 'helloadmin-guard' ), $clock );
		}
		return wp_date( wp_date( 'Y' ) === wp_date( 'Y', $time ) ? 'd.m H:i' : 'd.m.Y', $time );
	}

	/**
	 * Stores today's worst state of each monitor.
	 *
	 * @param array<string, array{time: int, name: string, group: string, state: string, line: string, link: string}>|null $monitors Monitors, computed when null.
	 * @return array<string, array<string, string>> History.
	 */
	public function record( $monitors = null ) {
		$monitors = null === $monitors ? $this->monitors() : $monitors;
		$day      = wp_date( 'Y-m-d' );
		$history  = (array) get_option( self::HISTORY, array() );
		$today    = isset( $history[ $day ] ) && is_array( $history[ $day ] ) ? $history[ $day ] : array();
		$changed  = false;
		foreach ( $monitors as $id => $m ) {
			$old = isset( $today[ $id ] ) && isset( self::ORDER[ $today[ $id ] ] ) ? $today[ $id ] : 'off';
			if ( ! isset( $today[ $id ] ) || self::ORDER[ $m['state'] ] < self::ORDER[ $old ] ) {
				$today[ $id ] = $m['state'];
				$changed      = true;
			}
		}
		// Settings not checked yet count as open: a score without fresh results would look like a bad day.
		$checked = Status::cached();
		if ( null !== $checked && empty( $checked['pending'] ) ) {
			$score = ( new Score( new Status( $this->settings, $this->features ), $this->features ) )->total();
			if ( ! isset( $today['_score'] ) || $score < (int) $today['_score'] ) {
				$today['_score'] = $score;
				$changed         = true;
			}
		}
		if ( $changed ) {
			$history[ $day ] = $today;
			$history         = self::last_days( $history );
			update_option( self::HISTORY, $history, false );
		}
		return $history;
	}

	/**
	 * What needs attention now, one key per problem, so the digest can tell a new problem from one it already
	 * reported. Numbers that change by themselves (days left, years without an update) are not part of a key.
	 *
	 * @param array<string, array{time: int, name: string, group: string, state: string, line: string, link: string}> $monitors Monitors.
	 * @return string[]
	 */
	public function problems( array $monitors ) {
		$keys = array();
		foreach ( $monitors as $id => $m ) {
			if ( ! in_array( $m['state'], array( 'alert', 'warn' ), true ) ) {
				continue;
			}
			if ( 'deadlines' === $id ) {
				$found = Tips::updates_keys();
				$wp    = Tips::wp_state();
				if ( 'low' === $wp['level'] ) {
					$found[] = 'core-low';
				}
				$level = Tips::php_state();
				if ( 'low' === $level || 'mid' === $level ) {
					$found[] = 'low' === $level ? 'php' : 'php-soon'; // Told twice: half a year before the end and at the end.
				}
			} elseif ( 'outgoing' === $id ) {
				$found = array_keys( Features\Outgoing::unsafe() );
			} elseif ( 'ssl_expiry' === $id ) {
				$ssl   = get_option( 'helloadmin_guard_ssl_result' );
				$found = array( is_array( $ssl ) && isset( $ssl['state'] ) ? (string) $ssl['state'] : '' );
			} else {
				$found = isset( $this->features[ $id ] ) ? $this->findings( $id ) : array( $m['state'] );
				$found = 'old_plugins' === $id ? preg_replace( '/\d+/', '', $found ) : $found;
			}
			foreach ( (array) $found as $text ) {
				$keys[] = md5( $id . '|' . $text );
			}
		}
		return array_values( array_unique( $keys ) );
	}

	/**
	 * The last 30 days in lines for the monthly report: failed logins, and on how many days a monitor needed
	 * attention.
	 *
	 * @return string[]
	 */
	public function month() {
		$lines  = array();
		$from   = self::day( 29 );
		$failed = 0;
		foreach ( (array) get_option( self::FAILED, array() ) as $day => $count ) {
			$failed += $day >= $from ? (int) $count : 0;
		}
		if ( $failed ) {
			/* translators: %d: number of failed logins. */
			$lines[] = sprintf( _n( '%d failed login', '%d failed logins', $failed, 'helloadmin-guard' ), $failed );
		}
		$days = array();
		foreach ( (array) get_option( self::HISTORY, array() ) as $day => $states ) {
			foreach ( $day >= $from ? (array) $states : array() as $id => $state ) {
				if ( in_array( $state, array( 'alert', 'warn' ), true ) ) {
					$days[ $id ] = ( isset( $days[ $id ] ) ? $days[ $id ] : 0 ) + 1;
				}
			}
		}
		arsort( $days );
		$monitors = $days ? $this->monitors() : array();
		foreach ( array_intersect_key( $days, $monitors ) as $id => $n ) {
			/* translators: 1: monitor name, 2: number of days. */
			$lines[] = sprintf( _n( '%1$s: needed attention on %2$d day', '%1$s: needed attention on %2$d days', $n, 'helloadmin-guard' ), $monitors[ $id ]['name'], $n );
		}
		return $lines;
	}

	/**
	 * First sentence, at most about 110 characters.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function short( $text ) {
		$text = trim( preg_replace( '/\s+/', ' ', $text ) );
		$text = preg_match( '/^(.+?[.!?])(\s|$)/u', $text, $m ) ? $m[1] : $text;
		return function_exists( 'mb_strimwidth' ) ? mb_strimwidth( $text, 0, 110, '…' ) : $text;
	}

	/**
	 * Renders the tab.
	 *
	 * @return void
	 */
	public function render() {
		$monitors = $this->monitors();
		$history  = $this->record( $monitors );
		uasort(
			$monitors,
			static function ( $a, $b ) {
				return self::ORDER[ $a['state'] ] <=> self::ORDER[ $b['state'] ];
			}
		);
		$count = array_fill_keys( array_keys( self::ORDER ), 0 );
		foreach ( $monitors as $m ) {
			++$count[ $m['state'] ];
		}
		$colors  = array(
			'alert' => array( '#ff4e42', '#cc0000', '#ffedeb', 'off' ),
			'warn'  => array( '#ffa400', '#c33300', '#fff4e0', 'mid' ),
			'ok'    => array( '#0cce6b', '#018642', '#e6faf0', 'on' ),
			'off'   => array( '#1a73e8', '#1967d2', '#e8f0fe', 'skip' ),
		);
		$labels  = array(
			'alert' => __( 'Needs action', 'helloadmin-guard' ),
			'warn'  => __( 'Attention', 'helloadmin-guard' ),
			'ok'    => __( 'Fine', 'helloadmin-guard' ),
			'off'   => __( 'Off', 'helloadmin-guard' ),
		);
		$running = count( $monitors ) - $count['off'];

		echo '<div class="hag2-card hag2-msum"><div>';
		/* translators: %d: number of monitors that run. */
		printf( '<div class="hag2-big">%s</div><p class="hag2-pills">', esc_html( sprintf( _n( '%d monitor running', '%d monitors running', $running, 'helloadmin-guard' ), $running ) ) );
		foreach ( $count as $state => $n ) {
			printf( '<span class="hag2-pl" style="background:%1$s;color:%2$s">%3$d %4$s</span>', esc_attr( $colors[ $state ][2] ), esc_attr( $colors[ $state ][1] ), (int) $n, esc_html( mb_strtolower( $labels[ $state ] ) ) );
		}
		echo '</p></div>';
		$view = get_user_meta( get_current_user_id(), self::VIEW_META, true ) === 'tiles' ? 'tiles' : 'list';
		printf(
			'<form method="post" action="%1$s" class="hag2-vs"><input type="hidden" name="action" value="helloadmin_guard_monitor_view">%2$s<button name="view" value="list" class="%3$s">%7$s %4$s</button><button name="view" value="tiles" class="%5$s">%8$s %6$s</button></form>',
			esc_url( admin_url( 'admin-post.php' ) ),
			wp_nonce_field( 'helloadmin_guard_monitor_view', '_wpnonce', true, false ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core nonce field markup.
			'list' === $view ? 'on' : '',
			esc_html__( 'List', 'helloadmin-guard' ),
			'tiles' === $view ? 'on' : '',
			esc_html__( 'Tiles', 'helloadmin-guard' ),
			Icons::svg( 'list-ul', 14 ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG.
			Icons::svg( 'grid', 14 ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG.
		);
		echo '</div>';

		if ( $running * 2 < count( $monitors ) ) {
			printf(
				'<form method="post" action="%1$s" class="hag2-cron"><input type="hidden" name="action" value="helloadmin_guard_monitor_all">%2$s%3$s<div><b>%4$s</b> %5$s</div><button type="submit" class="button button-primary">%6$s</button></form>',
				esc_url( admin_url( 'admin-post.php' ) ),
				wp_nonce_field( 'helloadmin_guard_monitor_all', '_wpnonce', true, false ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core nonce field markup.
				Status_Tab::shape( 'mid' ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG.
				/* translators: 1: monitors running, 2: all monitors. */
				esc_html( sprintf( __( '%1$d of %2$d monitors running.', 'helloadmin-guard' ), $running, count( $monitors ) ) ),
				esc_html__( 'Turn the others on: they only watch and e-mail, nothing on the site changes.', 'helloadmin-guard' ),
				esc_html__( 'Turn all on', 'helloadmin-guard' )
			);
		}

		$days = array();
		for ( $i = 29; $i >= 0; $i-- ) {
			$days[] = self::day( $i );
		}
		$on  = array_filter(
			$monitors,
			static function ( $m ) {
				return 'off' !== $m['state'];
			}
		);
		$off = array_diff_key( $monitors, $on );

		printf( '<section class="hag2-sec hag2-mon"><header><h3>%1$s</h3><span class="hag2-n">%2$d</span><span class="hag2-hint">%3$s</span></header>', esc_html__( 'All monitors', 'helloadmin-guard' ), count( $on ), esc_html__( 'bars = last 30 days · what needs attention first', 'helloadmin-guard' ) );
		echo 'tiles' === $view ? '<div class="hag2-tiles">' : '';
		$pins = (array) get_user_meta( get_current_user_id(), self::PIN_META, true );
		foreach ( $on as $id => $m ) {
			$bars = '';
			foreach ( $days as $day ) {
				$s     = isset( $history[ $day ][ $id ] ) ? $history[ $day ][ $id ] : '';
				$bars .= '<i style="background:' . esc_attr( '' === $s || 'off' === $s ? '#e9ecef' : $colors[ $s ][0] ) . '" title="' . esc_attr( $day ) . '"></i>';
			}
			$c = $colors[ $m['state'] ];
			printf(
				'<div class="%1$s">%3$s<span class="hag2-tx"><a class="hag2-mlink" href="%2$s">%4$s</a>%12$s<small>%5$s</small></span><span class="hag2-chip">%6$s</span><span class="hag2-hist">%7$s</span><span class="hag2-when">%11$s</span><span class="hag2-ms" style="color:%8$s;background:%9$s">%10$s</span></div>',
				'tiles' === $view ? 'hag2-tile' : 'hag2-row hag2-mrow',
				esc_url( $m['link'] ),
				Status_Tab::shape( $c[3] ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG.
				esc_html( $m['name'] ),
				'deadlines' === $id ? wp_kses( Tips::versions_line(), self::TAGS ) : esc_html( $m['line'] ),
				esc_html( $m['group'] ),
				$bars, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
				esc_attr( $c[1] ),
				esc_attr( $c[2] ),
				esc_html( $labels[ $m['state'] ] ),
				esc_html( self::when( $m['time'] ) ),
				in_array( $id, self::PINNABLE, true ) ? self::star( $id, in_array( $id, $pins, true ) ) : '' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in star().
			);
		}
		echo 'tiles' === $view ? '</div>' : '';
		echo '</section>';
		$this->render_panels( $on, $colors );

		if ( $off ) {
			printf( '<section class="hag2-sec"><header>%1$s<h3>%2$s</h3><span class="hag2-n">%3$d</span><span class="hag2-hint">%4$s</span></header>', Status_Tab::shape( 'skip' ), esc_html__( 'Can be turned on', 'helloadmin-guard' ), count( $off ), esc_html__( 'new monitors arrive with plugin updates', 'helloadmin-guard' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG.
			foreach ( $off as $id => $m ) {
				printf(
					'<a class="hag2-row hag2-mrow" href="%1$s"><span class="hag2-tx"><b>%2$s</b><small>%3$s</small></span><span class="hag2-chip">%4$s</span><span class="button">%5$s</span></a>',
					esc_url( $m['link'] ),
					esc_html( $m['name'] ),
					esc_html( $m['line'] ),
					esc_html( $m['group'] ),
					esc_html__( 'Turn on', 'helloadmin-guard' )
				);
			}
			echo '</section>';
		}
	}
}
