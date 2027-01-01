<?php
/**
 * Tips tab: security steps a plugin should not take for you, in three groups.
 *
 * @package HelloAdmin\Guard
 */

namespace HelloAdmin\Guard;

defined( 'ABSPATH' ) || exit;

/**
 * Each group is a fold-out block like the welcome message; each tip inside folds out too. Tips are ordered from the
 * strongest to the weakest and say plainly what they protect against and what they do not. The live checks
 * (the mail DNS records, the latest PHP release) run only when the admin asks for them.
 */
class Tips {

	/**
	 * Query argument that runs the mail DNS check.
	 */
	const DNS_ARG = 'hag_mail_dns';

	/**
	 * Transient prefix for the mail DNS check result.
	 */
	const DNS_CACHE = 'helloadmin_guard_mail_dns_';

	/**
	 * HTML allowed in tip texts.
	 *
	 * @var array<string, array<string, bool>>
	 */
	const KSES = array(
		'code'   => array(),
		'strong' => array(),
		'a'      => array(
			'href'   => true,
			'target' => true,
			'rel'    => true,
		),
	);

	/**
	 * Action of the Done / Not for me buttons (admin-post.php).
	 */
	const MARK = 'helloadmin_guard_tip';

	/**
	 * Option with the marks of the admin: tip key => done or skip.
	 */
	const MARKS = 'helloadmin_guard_tip_marks';

	/**
	 * PHP versions: release, end of active support, end of security support (php.net/supported-versions).
	 */
	const PHP_DATES = array(
		'7.4' => array( '2019-11-28', '2021-11-28', '2022-11-28' ),
		'8.0' => array( '2020-11-26', '2022-11-26', '2023-11-26' ),
		'8.1' => array( '2021-11-25', '2023-11-25', '2025-12-31' ),
		'8.2' => array( '2022-12-08', '2024-12-31', '2026-12-31' ),
		'8.3' => array( '2023-11-23', '2025-12-31', '2027-12-31' ),
		'8.4' => array( '2024-11-21', '2026-12-31', '2028-12-31' ),
		'8.5' => array( '2025-11-20', '2027-12-31', '2029-12-31' ),
		'8.6' => array( '2026-11-19', '2028-12-31', '2030-12-31' ),
	);

	/**
	 * Query argument (and nonce action) that asks php.net for the latest PHP release.
	 */
	const PHP_ARG = 'hag_php_release';

	/**
	 * Transient with the latest release of the PHP version of this site, kept for a day.
	 */
	const PHP_CACHE = 'helloadmin_guard_php_release';

	/**
	 * WordPress this many big versions behind is shown in red. Two or three come out in a year, so it is about a year
	 * without updates.
	 */
	const WP_BEHIND = 3;

	/**
	 * Hooks the Done / Not for me handler.
	 *
	 * @return void
	 */
	public static function register() {
		add_action( 'admin_post_' . self::MARK, array( __CLASS__, 'mark' ) );
		add_action( 'admin_post_helloadmin_guard_remind_2fa', array( __CLASS__, 'remind' ) );
	}

	/**
	 * Stores Done, Not for me, or clears the mark of one tip.
	 *
	 * @return void
	 */
	public static function mark() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do this.', 'helloadmin-guard' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::MARK );
		$key   = isset( $_POST['tip'] ) ? sanitize_key( wp_unslash( $_POST['tip'] ) ) : '';
		$value = isset( $_POST['mark'] ) ? sanitize_key( wp_unslash( $_POST['mark'] ) ) : '';
		$marks = (array) get_option( self::MARKS, array() );
		$known = array();
		foreach ( self::groups() as $group ) {
			$known = array_merge( $known, array_keys( $group['tips'] ) );
		}
		if ( in_array( $key, $known, true ) ) {
			if ( in_array( $value, array( 'done', 'skip' ), true ) ) {
				$marks[ $key ] = $value;
			} else {
				unset( $marks[ $key ] );
			}
			update_option( self::MARKS, $marks, false );
		}
		wp_safe_redirect( Admin_Page::url( 'tips' ) . '#hag-tip-' . $key );
		exit;
	}

	/**
	 * E-mails one admin a reminder to turn on two-factor login.
	 *
	 * @return void
	 */
	public static function remind() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do this.', 'helloadmin-guard' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'helloadmin_guard_remind_2fa' );
		$login = isset( $_POST['login'] ) ? sanitize_user( wp_unslash( $_POST['login'] ) ) : '';
		$user  = get_user_by( 'login', $login );
		$sent  = false;
		if ( $user && user_can( $user, 'manage_options' ) ) {
			// To this admin only, not to the Notifications list (Mail::send() would add it); logged like the rest.
			$subject = __( 'Please turn on two-factor login', 'helloadmin-guard' );
			$sent    = (bool) wp_mail(
				$user->user_email,
				/* translators: %s: site name. */
				sprintf( __( '[%s] Please turn on two-factor login', 'helloadmin-guard' ), wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ) ),
				implode(
					"\n\n",
					array(
						/* translators: %s: user name. */
						sprintf( __( 'Hello %s,', 'helloadmin-guard' ), $user->display_name ),
						/* translators: %s: site address. */
						sprintf( __( 'you are an administrator of %s. Please turn on two-factor login for your account: a stolen password alone will not let anyone in.', 'helloadmin-guard' ), home_url( '/' ) ),
						/* translators: %s: profile page address. */
						sprintf( __( 'Your profile: %s', 'helloadmin-guard' ), admin_url( 'profile.php' ) ),
						__( 'This e-mail was sent from the HelloAdmin Guard plugin by another administrator of the site.', 'helloadmin-guard' ),
					)
				)
			);
			Notify::log( array( $user->user_email ), $subject, $sent );
		}
		wp_safe_redirect( Admin_Page::url( 'tips', array( 'reminded' => $sent ? 1 : 0 ) ) . '#hag-tip-two-factor' );
		exit;
	}

	/**
	 * What the plugin can see for a tip: null when it cannot tell (the admin marks it), otherwise whether it is done
	 * and a short line with what was found.
	 *
	 * @param string $key Tip key.
	 * @return array{done: bool, line: string, html?: string}|null
	 */
	public static function check( $key ) {
		// One answer per tip per request: the Tips tab, the Status rows, Monitoring and the achievements all ask,
		// and some answers cost queries (administrators, user meta, the Wordfence table).
		if ( ! array_key_exists( $key, self::$checked ) ) {
			self::$checked[ $key ] = self::look( $key );
		}
		return self::$checked[ $key ];
	}

	/**
	 * Answers of check() in this request.
	 *
	 * @var array<string, array{done: bool, line: string, html?: string}|null>
	 */
	private static $checked = array();

	/**
	 * The work of check().
	 *
	 * @param string $key Tip key.
	 * @return array{done: bool, line: string, html?: string}|null
	 */
	private static function look( $key ) {
		switch ( $key ) {
			case 'two-factor':
				$admins = self::two_factor_admins();
				if ( ! $admins ) {
					return null;
				}
				$on = count( array_filter( $admins ) );
				return array(
					'done' => count( $admins ) === $on,
					/* translators: 1: admins with two-factor login, 2: all admins. */
					'line' => sprintf( __( 'On for %1$d of %2$d admins', 'helloadmin-guard' ), $on, count( $admins ) ),
				);
			case 'updates':
				$active           = array_merge( (array) get_option( 'active_plugins', array() ), is_multisite() ? array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) : array() );
				$inactive_plugins = count( array_diff( array_keys( get_plugins() ), $active ) );
				$themes           = wp_get_themes();
				$used             = array_unique( array( get_stylesheet(), get_template() ) );
				$inactive_themes  = max( 0, count( $themes ) - count( $used ) );
				$parts            = array( self::versions_line() );
				// Counts in yellow: they are why the tip is not done.
				foreach ( array(
					/* translators: %s: number of plugins. */
					array( $inactive_plugins, esc_html__( 'inactive plugins: %s', 'helloadmin-guard' ) ),
					/* translators: %s: number of themes. */
					array( $inactive_themes, esc_html__( 'inactive themes: %s', 'helloadmin-guard' ) ),
				) as $row ) {
					if ( $row[0] ) {
						$parts[] = sprintf( str_replace( ' %s', '&nbsp;%s', $row[1] ), '<strong>' . self::version_html( (string) $row[0], 'mid' ) . '</strong>' );
					}
				}
				$html = implode( ' · ', $parts );
				return array(
					'done' => 1 === count( $parts ) && ! self::updates_waiting() && 'low' !== self::php_state(),
					'line' => html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' ),
					'html' => $html,
				);
			case 'roles':
				$count = count( Features\Admin_Alert::admin_ids() );
				return array(
					'done' => $count <= 3,
					/* translators: %d: number of administrators. */
					'line' => sprintf( _n( '%d administrator', '%d administrators', $count, 'helloadmin-guard' ), $count ),
				);
			case 'register':
				$open = (bool) get_option( 'users_can_register' );
				return array(
					'done' => ! $open,
					'line' => $open ? __( 'Anyone can register', 'helloadmin-guard' ) : __( 'Registration is off', 'helloadmin-guard' ),
				);
			case 'firewall':
				// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only checked for presence.
				if ( isset( $_SERVER['HTTP_CF_RAY'] ) || isset( $_SERVER['HTTP_X_SUCURI_ID'] ) ) {
					return array(
						'done' => true,
						'line' => isset( $_SERVER['HTTP_CF_RAY'] ) ? __( 'Cloudflare found', 'helloadmin-guard' ) : __( 'Sucuri found', 'helloadmin-guard' ),
					);
				}
				return null;
			case 'php':
				$version = PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION;
				if ( ! isset( self::PHP_DATES[ $version ] ) ) {
					return null;
				}
				$fixes = self::php_support( self::PHP_DATES[ $version ][2], true, time() );
				return array(
					'done' => 'low' !== self::php_state(),
					'line' => 'PHP ' . self::php_release() . ' · ' . html_entity_decode( wp_strip_all_tags( $fixes ), ENT_QUOTES, 'UTF-8' ), // For e-mails; the pages show php_line().
					'html' => self::php_line(),
				);
			case 'cron':
				if ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ) {
					$late = self::cron_late();
					return array(
						'done' => $late < 15 * MINUTE_IN_SECONDS,
						'line' => $late < 15 * MINUTE_IN_SECONDS ? __( 'System cron: working', 'helloadmin-guard' ) : __( 'WP-Cron is off, but tasks are late: check the system cron', 'helloadmin-guard' ),
					);
				}
				return array(
					'done' => false,
					'line' => __( 'WP-Cron runs only when someone visits the site', 'helloadmin-guard' ),
				);
			case 'file-mods':
				$locked = ! wp_is_file_mod_allowed( 'helloadmin_guard_tips' );
				return array(
					'done' => $locked,
					'line' => $locked ? __( 'DISALLOW_FILE_MODS is set', 'helloadmin-guard' ) : __( 'DISALLOW_FILE_MODS is not set', 'helloadmin-guard' ),
				);
			case 'checksums':
				$on = Plugin::instance()->settings()->is_enabled( 'checksums' );
				return array(
					'done' => $on,
					'line' => $on ? __( 'This plugin does it every night', 'helloadmin-guard' ) : __( 'Turn on the file check on the Status tab', 'helloadmin-guard' ),
				);
			case 'config':
				$file = file_exists( ABSPATH . 'wp-config.php' ) ? ABSPATH . 'wp-config.php' : dirname( ABSPATH ) . '/wp-config.php';
				if ( ! file_exists( $file ) || 'Windows' === PHP_OS_FAMILY ) {
					return null; // Windows has no such permissions: PHP reports the same number for every file.
				}
				$perms = fileperms( $file ) & 0777;
				return array(
					'done' => 0 === ( $perms & 0007 ),
					/* translators: %s: file permissions, like 600. */
					'line' => sprintf( __( 'Permissions %s', 'helloadmin-guard' ), decoct( $perms ) ),
				);
			case 'salts':
				foreach ( array( 'AUTH_KEY', 'SECURE_AUTH_KEY', 'LOGGED_IN_KEY', 'NONCE_KEY' ) as $name ) {
					if ( ! defined( $name ) || strlen( (string) constant( $name ) ) < 32 || false !== stripos( (string) constant( $name ), 'unique phrase' ) ) {
						return array(
							'done' => false,
							'line' => __( 'Some secret keys are missing or default', 'helloadmin-guard' ),
						);
					}
				}
				return array(
					'done' => true,
					'line' => __( 'Keys are unique', 'helloadmin-guard' ),
				);
			case 'prefix':
				global $wpdb;
				return array(
					'done' => 'wp_' !== $wpdb->prefix,
					/* translators: %s: database table prefix. */
					'line' => sprintf( __( 'Prefix %s', 'helloadmin-guard' ), $wpdb->prefix ),
				);
		}
		return null;
	}

	/**
	 * Updates WordPress knows about and has not installed: WordPress itself, plugins, themes. Read from what the last
	 * update check stored, so it works in WP-Cron too (wp_get_update_data() answers only a user who may update).
	 *
	 * @param bool $rest Without WordPress and the theme of the site, see versions_line().
	 * @return string[] One line per kind, empty when nothing waits.
	 */
	public static function updates_waiting( $rest = false ) {
		$out  = array();
		$core = $rest ? '' : self::core_update();
		if ( '' !== $core ) {
			/* translators: %s: WordPress version. */
			$out[] = sprintf( __( 'WordPress %s is available', 'helloadmin-guard' ), $core );
		}
		$plugins = self::update_count( 'update_plugins' );
		if ( $plugins ) {
			/* translators: %d: number of plugin updates waiting. */
			$out[] = sprintf( _n( 'an update is available for %d plugin', 'updates are available for %d plugins', $plugins, 'helloadmin-guard' ), $plugins );
		}
		$themes = count( array_diff( self::update_names( 'update_themes' ), $rest ? array( get_template() ) : array() ) );
		if ( $themes ) {
			/* translators: %d: number of theme updates waiting. */
			$out[] = sprintf( _n( 'an update is available for %d theme', 'updates are available for %d themes', $themes, 'helloadmin-guard' ), $themes );
		}
		return $out;
	}

	/**
	 * The waiting updates one by one: first those the site cannot install yet (they need a newer PHP or WordPress),
	 * then WordPress, active plugins and the active theme, then what is not active.
	 *
	 * @return array{lines: string[], blocked: int} HTML lines; how many cannot be installed yet.
	 */
	public static function updates_list() {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$items = array();
		$core  = get_site_transient( 'update_core' );
		$next  = self::core_update();
		foreach ( '' !== $next ? (array) $core->updates : array() as $offer ) {
			if ( isset( $offer->current ) && $next === (string) $offer->current ) {
				$items[] = array( 'WordPress', (string) get_bloginfo( 'version' ), $next, isset( $offer->php_version ) ? (string) $offer->php_version : '', '', '' );
				break;
			}
		}
		$have   = get_plugins();
		$themes = array_unique( array( get_stylesheet(), get_template() ) );
		foreach ( array( 'update_plugins', 'update_themes' ) as $name ) {
			$updates = get_site_transient( $name );
			foreach ( self::update_names( $name ) as $key ) {
				// Plugins are stored as objects, themes as arrays.
				$new  = (array) $updates->response[ $key ];
				$need = array();
				foreach ( array( 'new_version', 'requires_php', 'requires' ) as $field ) {
					$need[] = isset( $new[ $field ] ) && is_scalar( $new[ $field ] ) ? (string) $new[ $field ] : '';
				}
				if ( 'update_plugins' === $name ) {
					$title = isset( $have[ $key ] ) ? $have[ $key ]['Name'] : $key;
					$old   = isset( $have[ $key ] ) ? $have[ $key ]['Version'] : '';
					$note  = is_plugin_active( $key ) ? '' : __( 'inactive plugin', 'helloadmin-guard' );
				} else {
					$theme = wp_get_theme( $key );
					$title = $theme->exists() ? (string) $theme->get( 'Name' ) : $key;
					$old   = (string) $theme->get( 'Version' );
					$note  = in_array( $key, $themes, true ) ? '' : __( 'inactive theme', 'helloadmin-guard' );
				}
				$items[] = array( $title, $old, $need[0], $need[1], $need[2], $note );
			}
		}
		$sorted = array( array(), array(), array() );
		foreach ( $items as $item ) {
			$blocked = ! is_php_version_compatible( $item[3] ) || ! is_wp_version_compatible( $item[4] );
			$sorted[ $blocked ? 0 : ( '' === $item[5] ? 1 : 2 ) ][] = self::update_line( $item );
		}
		return array(
			'lines'   => array_merge( ...$sorted ),
			'blocked' => count( $sorted[0] ),
		);
	}

	/**
	 * One waiting update as a line.
	 *
	 * @param string[] $item Name, version on the site, new version, PHP and WordPress it needs, a note; all but the
	 *                       name may be empty.
	 * @return string HTML.
	 */
	private static function update_line( array $item ) {
		list( $name, $old, $next, $php, $wp, $note ) = $item;
		$parts                                       = array( trim( $old . ' → ' . $next ) );
		if ( ! is_php_version_compatible( $php ) ) {
			/* translators: 1: PHP version the update needs, 2: PHP version of the site. */
			$parts[] = sprintf( __( 'first switch PHP to %1$s or newer (the site has %2$s)', 'helloadmin-guard' ), $php, self::php_release() );
		} elseif ( '' !== $php ) {
			/* translators: %s: PHP version. */
			$parts[] = sprintf( __( 'PHP %s or newer', 'helloadmin-guard' ), $php );
		}
		if ( ! is_wp_version_compatible( $wp ) ) {
			/* translators: %s: WordPress version. */
			$parts[] = sprintf( __( 'first update WordPress to %s or newer', 'helloadmin-guard' ), $wp );
		}
		if ( '' !== $note ) {
			$parts[] = $note;
		}
		return '<strong>' . esc_html( html_entity_decode( wp_strip_all_tags( $name ), ENT_QUOTES, 'UTF-8' ) ) . '</strong> ' . esc_html( implode( ' · ', $parts ) );
	}

	/**
	 * What stands right above the list: updates that cannot be installed yet, then how many plugins and themes wait.
	 * WordPress and the active theme have their own lines, see wp_line() and theme_lines().
	 *
	 * @param int $blocked See updates_list().
	 * @return string[] Paragraphs, HTML with <strong> only.
	 */
	public static function updates_text( $blocked ) {
		$out     = array();
		$plugins = self::update_count( 'update_plugins' );
		$themes  = self::update_count( 'update_themes' );
		if ( $blocked ) {
			/* translators: %d: number of updates. */
			$out[] = esc_html( sprintf( _n( '%d update cannot be installed yet: it needs a newer PHP or WordPress. It stands first in the list.', '%d updates cannot be installed yet: they need a newer PHP or WordPress. They stand first in the list.', $blocked, 'helloadmin-guard' ), $blocked ) );
		}
		$text = '';
		if ( '' !== self::core_update() ) {
			$text = __( 'Updates are available:', 'helloadmin-guard' ); // WordPress stands in the list too.
		} elseif ( $plugins && $themes ) {
			/* translators: 1: number of plugins, 2: number of themes. */
			$text = sprintf( __( 'Updates are available for plugins (%1$d) and themes (%2$d):', 'helloadmin-guard' ), $plugins, $themes );
		} elseif ( $plugins ) {
			/* translators: %d: number of plugins. */
			$text = sprintf( _n( 'An update is available for %d plugin:', 'Updates are available for %d plugins:', $plugins, 'helloadmin-guard' ), $plugins );
		} elseif ( $themes ) {
			/* translators: %d: number of themes. */
			$text = sprintf( _n( 'An update is available for %d theme:', 'Updates are available for %d themes:', $themes, 'helloadmin-guard' ), $themes );
		}
		if ( '' !== $text ) {
			$out[] = '<strong>' . esc_html( $text ) . '</strong>';
		}
		return $out;
	}

	/**
	 * End of a line about WordPress or a theme.
	 *
	 * @param string $next  Newer version, empty when there is none.
	 * @param bool   $known Whether the last update check looked at this very version.
	 * @return string HTML, empty when nothing is known.
	 */
	private static function update_state( $next, $known ) {
		if ( '' !== $next ) {
			return ' · ' . esc_html__( 'update needed', 'helloadmin-guard' );
		}
		return $known ? ' · ' . esc_html__( 'no update needed', 'helloadmin-guard' ) : '';
	}

	/**
	 * One line about the WordPress of the site. WordPress versions have no end dates like PHP: wordpress.org names
	 * only the newest one as actively maintained.
	 *
	 * @return string HTML with <strong> and <span>.
	 */
	public static function wp_line() {
		$wp   = self::wp_state();
		$line = '<strong>WordPress ' . $wp['version'] . '</strong>';
		if ( $wp['behind'] >= self::WP_BEHIND ) {
			/* translators: %d: number of WordPress versions. */
			return $line . ' · ' . esc_html( sprintf( _n( '%d version behind, about a year or more without updates', '%d versions behind, about a year or more without updates', $wp['behind'], 'helloadmin-guard' ), $wp['behind'] ) );
		}
		if ( 'low' === $wp['level'] ) {
			return $line . ' · ' . esc_html__( 'it will not update by itself, update it by hand', 'helloadmin-guard' );
		}
		return $line . self::update_state( $wp['next'], $wp['known'] );
	}

	/**
	 * Version of WordPress and what the last update check says about it.
	 *
	 * @return array{version: string, next: string, known: bool, level: string, behind: int} Version as HTML in the
	 *               colour of its state, newer version, whether the check looked at this very version, the state (ok,
	 *               mid, low or empty), how many big versions it is behind.
	 */
	public static function wp_state() {
		$version = (string) get_bloginfo( 'version' );
		$core    = get_site_transient( 'update_core' );
		$offers  = is_object( $core ) && ! empty( $core->updates ) ? (array) $core->updates : array();
		$first   = (array) reset( $offers );
		$known   = isset( $first['response'], $core->version_checked ) && 'latest' === $first['response'] && $version === $core->version_checked;
		$next    = self::core_update();
		$behind  = '' === $next ? 0 : max( 0, self::branch_number( $next ) - self::branch_number( $version ) );
		$level   = '' !== $next ? 'mid' : ( $known ? 'ok' : '' );
		if ( $behind >= self::WP_BEHIND ) {
			$level = 'low';
		} else {
			// A fix release of the same branch (7.2.1 for 7.2) stands next to the newest version. WordPress normally
			// installs it by itself, so it is red only when it will not.
			foreach ( $offers as $offer ) {
				if ( isset( $offer->current ) && self::branch_number( $version ) === self::branch_number( (string) $offer->current ) && version_compare( (string) $offer->current, $version, '>' ) && ! self::core_updates_itself( $offer ) ) {
					$level = 'low';
				}
			}
		}
		return array(
			'version' => self::version_html( $version, $level, $next ),
			'next'    => $next,
			'known'   => $known,
			'level'   => $level,
			'behind'  => $behind,
		);
	}

	/**
	 * Whether WordPress would install this release by itself. The checks of WP_Automatic_Updater::should_update()
	 * that only read settings: that method also sends an e-mail when the answer is no, so it is not called.
	 *
	 * @param object $offer Update offer.
	 * @return bool
	 */
	private static function core_updates_itself( $offer ) {
		if ( ! class_exists( 'WP_Automatic_Updater' ) || ! class_exists( 'Core_Upgrader' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		}
		$updater = new \WP_Automatic_Updater();
		if ( $updater->is_disabled() || $updater->is_vcs_checkout( ABSPATH ) ) {
			return false;
		}
		/** This filter is documented in wp-admin/includes/class-wp-automatic-updater.php */
		return (bool) apply_filters( 'auto_update_core', \Core_Upgrader::should_update_to_version( (string) $offer->current ), $offer ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core filter.
	}

	/**
	 * The versions of the site in one line for the list of monitors: PHP, WordPress, the theme, what waits.
	 *
	 * @return string HTML with <strong> and <span>.
	 */
	public static function versions_line() {
		$wp    = self::wp_state();
		$parts = array(
			'PHP <strong>' . self::version_html( self::php_release(), self::php_color() ) . '</strong>',
			'WordPress <strong>' . $wp['version'] . '</strong>',
		);
		// With a child theme its parent: the updates come out for the parent, the child is the developer's own.
		$theme = self::theme_state( get_template() );
		if ( $theme ) {
			$parts[] = esc_html( $theme['name'] ) . ' <strong>' . $theme['version'] . '</strong>';
		}
		// WordPress and this theme show their update by the arrow; the rest is counted.
		if ( ! self::update_count( 'update_plugins' ) ) {
			$parts[] = esc_html__( 'no plugin updates', 'helloadmin-guard' );
		}
		// The number in yellow: it is why the row asks for attention.
		foreach ( self::updates_waiting( true ) as $text ) {
			$parts[] = preg_match( '/^(\D*)(\d+)(.*)$/su', $text, $m ) ? esc_html( $m[1] ) . '<strong>' . self::version_html( $m[2], 'mid' ) . '</strong>' . esc_html( $m[3] ) : esc_html( $text );
		}
		return implode( ' · ', $parts );
	}

	/**
	 * State of the PHP version of the site: ok, mid (security support ends within six months), low (it ended).
	 *
	 * @return string Empty for a PHP version the plugin does not know.
	 */
	public static function php_state() {
		$version = PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION;
		return isset( self::PHP_DATES[ $version ] ) ? self::php_level( self::PHP_DATES[ $version ][2], time() ) : '';
	}

	/**
	 * Colour of the PHP release of the site: its state, yellow also when php.net told about a newer release. Only the
	 * number changes its colour: a missed release is not a reason for an alert or an open step.
	 *
	 * @return string
	 */
	private static function php_color() {
		$state  = self::php_state();
		$latest = self::php_latest();
		return 'ok' === $state && '' !== $latest && version_compare( self::php_release(), $latest, '<' ) ? 'mid' : $state;
	}

	/**
	 * Branch of a WordPress version as a number: 72 for 7.2.1. After 7.9 comes 8.0, so the difference of two numbers is
	 * how many big versions lie between them.
	 *
	 * @param string $version Version.
	 * @return int
	 */
	private static function branch_number( $version ) {
		$parts = array_map( 'intval', explode( '.', $version ) );
		return 10 * $parts[0] + ( isset( $parts[1] ) ? $parts[1] : 0 );
	}

	/**
	 * A version in the colour of its state; the words next to it say the same.
	 *
	 * @param string $version Version.
	 * @param string $level   Either ok, mid, low, or empty when nothing is known.
	 * @param string $next    Newer version, shown after an arrow in green.
	 * @return string HTML.
	 */
	private static function version_html( $version, $level, $next = '' ) {
		$html = '' === $level ? esc_html( $version ) : '<span class="hag2-v-' . esc_attr( $level ) . '">' . esc_html( $version ) . '</span>';
		return '' === $next ? $html : $html . ' → ' . self::version_html( $next, 'ok' );
	}

	/**
	 * State of a PHP version by the end of its security support: red after it, yellow in the last six months.
	 *
	 * @param string $end Y-m-d.
	 * @param int    $now Time.
	 * @return string
	 */
	private static function php_level( $end, $now ) {
		$end = $end . ' 23:59:59 UTC';
		if ( strtotime( $end ) <= $now ) {
			return 'low';
		}
		return strtotime( $end . ' -6 months' ) <= $now ? 'mid' : 'ok';
	}

	/**
	 * A line about the active theme and one about its parent theme. A theme the update check knows nothing about (made
	 * for this site or sold elsewhere) is shown with its version only.
	 *
	 * @return string[] HTML with <strong> and <span>.
	 */
	public static function theme_lines() {
		$out = array();
		foreach ( array_unique( array( get_stylesheet(), get_template() ) ) as $n => $slug ) {
			$theme = self::theme_state( $slug );
			if ( ! $theme ) {
				continue;
			}
			$name = '<strong>' . trim( esc_html( $theme['name'] ) . ' ' . $theme['version'] ) . '</strong>';
			/* translators: %s: theme name and version. */
			$line  = 0 === $n ? sprintf( esc_html__( 'Active theme %s', 'helloadmin-guard' ), $name ) : sprintf( esc_html__( 'Parent theme %s', 'helloadmin-guard' ), $name );
			$out[] = $line . self::update_state( $theme['next'], $theme['known'] );
		}
		return $out;
	}

	/**
	 * Name and version of a theme and what the last update check says about it.
	 *
	 * @param string $slug Theme folder.
	 * @return array{name: string, version: string, next: string, known: bool}|array{} Name as plain text, the version
	 *               as HTML; empty when there is no such theme.
	 */
	private static function theme_state( $slug ) {
		$theme = wp_get_theme( $slug );
		if ( ! $theme->exists() ) {
			return array();
		}
		$updates = get_site_transient( 'update_themes' );
		$version = (string) $theme->get( 'Version' );
		$new     = is_object( $updates ) && isset( $updates->response[ $slug ] ) ? (array) $updates->response[ $slug ] : array();
		$next    = isset( $new['new_version'] ) ? (string) $new['new_version'] : '';
		$known   = is_object( $updates ) && isset( $updates->no_update[ $slug ], $updates->checked[ $slug ] ) && $version === $updates->checked[ $slug ];
		// No red: WordPress does not say whether a theme update closes a security hole.
		$level = '' !== $next ? 'mid' : ( $known ? 'ok' : '' );
		return array(
			'name'    => html_entity_decode( wp_strip_all_tags( (string) $theme->get( 'Name' ) ), ENT_QUOTES, 'UTF-8' ),
			'version' => '' === $version ? '' : self::version_html( $version, $level, $next ),
			'next'    => $next,
			'known'   => $known,
		);
	}

	/**
	 * Updates in a stored WordPress update check.
	 *
	 * @param string $name update_plugins or update_themes.
	 * @return int
	 */
	private static function update_count( $name ) {
		return count( self::update_names( $name ) );
	}

	/**
	 * Plugin files or theme folders that have an update waiting.
	 *
	 * @param string $name update_plugins or update_themes.
	 * @return string[]
	 */
	private static function update_names( $name ) {
		$updates = get_site_transient( $name );
		return is_object( $updates ) && ! empty( $updates->response ) ? array_map( 'strval', array_keys( (array) $updates->response ) ) : array();
	}

	/**
	 * Newer WordPress version the last update check found, '' when there is none.
	 *
	 * @return string
	 */
	private static function core_update() {
		$core = get_site_transient( 'update_core' );
		foreach ( is_object( $core ) && ! empty( $core->updates ) ? (array) $core->updates : array() as $offer ) {
			if ( isset( $offer->response, $offer->current ) && 'upgrade' === $offer->response && version_compare( (string) $offer->current, (string) get_bloginfo( 'version' ), '>' ) ) {
				return (string) $offer->current;
			}
		}
		return '';
	}

	/**
	 * What waits for an update, by name without the version: a still newer version of the same plugin is not a new
	 * problem.
	 *
	 * @return string[]
	 */
	public static function updates_keys() {
		$keys = '' !== self::core_update() ? array( 'core' ) : array();
		return array_merge( $keys, self::update_names( 'update_plugins' ), self::update_names( 'update_themes' ) );
	}

	/**
	 * State of a tip: done, skip (not for me) or todo. The plugin's own check wins over the admin's mark when it
	 * finds the tip done; otherwise the mark counts.
	 *
	 * @param string $key Tip key.
	 * @return string
	 */
	public static function state( $key ) {
		$check = self::check( $key );
		$marks = (array) get_option( self::MARKS, array() );
		if ( null !== $check && $check['done'] ) {
			return 'done';
		}
		if ( isset( $marks[ $key ] ) && in_array( $marks[ $key ], array( 'done', 'skip' ), true ) ) {
			// A tip the plugin can check is done only when the check says so; "not for me" still counts.
			return null !== $check && 'done' === $marks[ $key ] ? 'todo' : $marks[ $key ];
		}
		return 'todo';
	}

	/**
	 * Administrators and whether each has two-factor login on, read from the settings of Two Factor, WP 2FA and
	 * Wordfence Login Security. Empty when none of these plugins is found (the admin marks the tip).
	 *
	 * @return array<string, bool> User login => on.
	 */
	public static function two_factor_admins() {
		static $cache = null;
		if ( null !== $cache ) {
			return $cache;
		}
		$cache = self::two_factor_read();
		return $cache;
	}

	/**
	 * The work of two_factor_admins().
	 *
	 * @return array<string, bool>
	 */
	private static function two_factor_read() {
		global $wpdb;
		$wordfence = false;
		$table     = $wpdb->base_prefix . 'wfls_2fa_secrets';
		if ( $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one cheap check on the Tips tab.
			$wordfence = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT user_id FROM %i', $table ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one cheap read on the Tips tab.
		}
		$known = false !== $wordfence || class_exists( 'Two_Factor_Core' ) || defined( 'WP_2FA_VERSION' );
		if ( ! $known ) {
			return array();
		}
		$out = array();
		// Super admins and custom roles with administrator rights too.
		$ids   = Features\Admin_Alert::admin_ids();
		$users = array_filter( array_map( 'get_userdata', $ids ) );
		foreach ( $users as $user ) {
			$two = get_user_meta( $user->ID, '_two_factor_enabled_providers', true );
			$wp2 = get_user_meta( $user->ID, 'wp_2fa_enabled_methods', true );

			$out[ $user->user_login ] = ( is_array( $two ) && $two ) || ! empty( $wp2 ) || ( is_array( $wordfence ) && in_array( (int) $user->ID, $wordfence, true ) );
		}
		return $out;
	}

	/**
	 * How late the earliest scheduled task is, in seconds (0 when nothing is late).
	 *
	 * @return int
	 */
	private static function cron_late() {
		$crons = function_exists( '_get_cron_array' ) ? _get_cron_array() : array();
		if ( ! $crons ) {
			return 0;
		}
		$first = (int) min( array_keys( $crons ) );
		return max( 0, time() - $first );
	}

	/**
	 * Renders the tab: progress, then the groups; each tip folds out with its text.
	 *
	 * @return void
	 */
	public static function render() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only shows the result of a checked form.
		if ( isset( $_GET['reminded'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- same.
			$ok = '1' === $_GET['reminded'];
			wp_admin_notice( esc_html( $ok ? __( 'Reminder sent.', 'helloadmin-guard' ) : __( 'The reminder could not be sent.', 'helloadmin-guard' ) ), array( 'type' => $ok ? 'success' : 'error', 'dismissible' => true ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- short.
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only DNS lookup, nothing is saved.
		$check  = isset( $_GET[ self::DNS_ARG ] );
		$php    = isset( $_GET[ self::PHP_ARG ], $_GET['_wpnonce'] ) && wp_verify_nonce( sanitize_key( wp_unslash( $_GET['_wpnonce'] ) ), self::PHP_ARG );
		$groups = self::groups();
		$states = array();
		foreach ( $groups as $group ) {
			foreach ( array_keys( $group['tips'] ) as $key ) {
				$states[ $key ] = self::state( $key );
			}
		}
		$count = array_count_values( $states ) + array(
			'done' => 0,
			'todo' => 0,
			'skip' => 0,
		);
		$base  = count( $states ) - $count['skip'];
		$pct   = $base ? (int) round( 100 * $count['done'] / $base ) : 100;

		echo '<div class="hag2-card hag2-tips-hero"><div><h2>' . esc_html__( 'What to do by hand', 'helloadmin-guard' ) . '</h2>';
		echo '<p>' . esc_html__( 'Part of the protection of a site cannot be a switch in a plugin: it takes hosting settings, DNS and good habits. What the site can see, the plugin checks; tick the rest yourself.', 'helloadmin-guard' ) . '</p>';
		printf( '<div class="hag2-pb"><i style="width:%d%%"></i></div>', (int) $pct );
		printf(
			'<p class="hag2-pills"><span class="hag2-pl hag2-pl-done">%1$s %2$s</span><span class="hag2-pl hag2-pl-todo">%3$s %4$s</span><span class="hag2-pl hag2-pl-skip">%5$s %6$s</span></p></div>',
			Status_Tab::shape( 'on' ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG.
			/* translators: %d: number of tips done. */
			esc_html( sprintf( _n( '%d done', '%d done', $count['done'], 'helloadmin-guard' ), $count['done'] ) ),
			Status_Tab::shape( 'manual' ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG.
			/* translators: %d: number of tips to do. */
			esc_html( sprintf( _n( '%d to do', '%d to do', $count['todo'], 'helloadmin-guard' ), $count['todo'] ) ),
			Status_Tab::shape( 'skip' ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG.
			/* translators: %d: number of tips marked not for me. */
			esc_html( sprintf( _n( '%d not for me', '%d not for me', $count['skip'], 'helloadmin-guard' ), $count['skip'] ) )
		);
		echo '</div>';

		foreach ( $groups as $id => $group ) {
			$done = 0;
			foreach ( array_keys( $group['tips'] ) as $key ) {
				$done += 'done' === $states[ $key ] ? 1 : 0;
			}
			printf(
				'<details class="hag2-grp" id="hag-tips-%1$s" open><summary><h3>%2$s</h3><span class="hag2-sub-t">%3$s</span><span class="hag2-cnt">%4$s</span></summary>',
				esc_attr( $id ),
				esc_html( $group['title'] ),
				esc_html( $group['text'] ),
				/* translators: 1: tips done, 2: tips in the group. */
				esc_html( sprintf( __( '%1$d of %2$d', 'helloadmin-guard' ), $done, count( $group['tips'] ) ) )
			);
			foreach ( $group['tips'] as $key => $tip ) {
				self::render_tip( $key, $tip, $states[ $key ], ( $check && 'mail' === $key ) || ( $php && 'php' === $key ) );
			}
			echo '</details>';
		}
	}

	/**
	 * A calendar day in the date format of the site (Settings → General). A custom format without a day, a month or a
	 * year would make the date useless: the plain 2028-12-31 then.
	 *
	 * @param string $day Day, Y-m-d.
	 * @return string
	 */
	private static function day( $day ) {
		$format = (string) get_option( 'date_format' );
		$bare   = (string) preg_replace( '/\\\\./', '', $format );
		if ( ! preg_match( '/[dj]/', $bare ) || ! preg_match( '/[mnMF]/', $bare ) || ! preg_match( '/[Yyo]/', $bare ) ) {
			return $day;
		}
		$utc = new \DateTimeZone( 'UTC' );
		return (string) wp_date( $format, ( new \DateTime( $day, $utc ) )->getTimestamp(), $utc );
	}

	/**
	 * PHP of this site without the suffix of the system package (8.3.6 for 8.3.6-0ubuntu0.24.04.5).
	 *
	 * @return string
	 */
	private static function php_release() {
		return PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION . '.' . PHP_RELEASE_VERSION;
	}

	/**
	 * Latest release of the PHP version of this site, as php.net told it. Asks only when the admin pressed the button,
	 * otherwise reads the stored answer. The address of the site is not sent.
	 *
	 * @param bool $ask Whether to ask php.net when nothing is stored.
	 * @return string Release, for example 8.4.29, or an empty string.
	 */
	private static function php_latest( $ask = false ) {
		$branch = PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION;
		$known  = (string) get_transient( self::PHP_CACHE );
		if ( 0 === strpos( $known, $branch . '.' ) ) {
			return $known;
		}
		if ( ! $ask ) {
			return '';
		}
		$answer = wp_safe_remote_get(
			'https://www.php.net/releases/index.php?json&version=' . $branch,
			array(
				'timeout'    => 5,
				'user-agent' => 'HelloAdmin Guard',
			)
		);
		$data   = 200 === (int) wp_remote_retrieve_response_code( $answer ) ? json_decode( wp_remote_retrieve_body( $answer ), true ) : null;
		$latest = is_array( $data ) && isset( $data['version'] ) && is_string( $data['version'] ) ? $data['version'] : '';
		if ( ! preg_match( '/^' . preg_quote( $branch, '/' ) . '\.\d+$/D', $latest ) ) {
			return '';
		}
		set_transient( self::PHP_CACHE, $latest, DAY_IN_SECONDS );
		return $latest;
	}

	/**
	 * One line about the PHP of the site for the Status tab and the card on Monitoring, the version in the colour of its
	 * state.
	 *
	 * @return string HTML with <strong> only; empty for a PHP version the plugin does not know.
	 */
	public static function php_line() {
		$version = PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION;
		if ( ! isset( self::PHP_DATES[ $version ] ) ) {
			return '';
		}
		$php    = '<strong>PHP ' . self::version_html( self::php_release(), self::php_color() ) . '</strong>';
		$parts  = array(
			$php,
			self::php_support( self::PHP_DATES[ $version ][1], false, time() ),
			self::php_support( self::PHP_DATES[ $version ][2], true, time() ),
		);
		$latest = self::php_latest();
		if ( '' !== $latest ) {
			/* translators: %s: PHP release, for example 8.4.29. */
			$parts[] = sprintf( esc_html__( 'latest release %s', 'helloadmin-guard' ), '<strong>' . esc_html( $latest ) . '</strong>' );
		}
		return implode( ' · ', $parts );
	}

	/**
	 * Until when a kind of PHP support lasts, or when it ended. The last day still counts, like in check().
	 *
	 * @param string $end      Y-m-d.
	 * @param bool   $security Security support, otherwise active support.
	 * @param int    $now      Time.
	 * @return string HTML with <strong> only.
	 */
	private static function php_support( $end, $security, $now ) {
		$day = '<strong>' . esc_html( self::day( $end ) ) . '</strong>';
		if ( strtotime( $end . ' 23:59:59 UTC' ) > $now ) {
			/* translators: %s: date. */
			return $security ? sprintf( esc_html__( 'security support (EOL) until %s', 'helloadmin-guard' ), $day ) : sprintf( esc_html__( 'active support until %s', 'helloadmin-guard' ), $day );
		}
		/* translators: %s: date. */
		return $security ? sprintf( esc_html__( 'security support ended on %s (EOL)', 'helloadmin-guard' ), $day ) : sprintf( esc_html__( 'active support ended on %s', 'helloadmin-guard' ), $day );
	}

	/**
	 * PHP of the site inside its tip: release, dates of support, the latest release (asked by a button).
	 *
	 * @param bool $ask Whether the admin pressed the button.
	 * @return void
	 */
	private static function render_php( $ask ) {
		$version = PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION;
		$latest  = self::php_latest( $ask );
		$rows    = array( array( __( 'The site runs on', 'helloadmin-guard' ), 'PHP ' . self::php_release(), self::php_color() ) );
		if ( isset( self::PHP_DATES[ $version ] ) ) {
			/* translators: %s: PHP version, for example 8.4. */
			$rows[] = array( sprintf( __( 'PHP %s came out', 'helloadmin-guard' ), $version ), self::day( self::PHP_DATES[ $version ][0] ), '' );
			$rows[] = array( __( 'End of active support', 'helloadmin-guard' ), self::day( self::PHP_DATES[ $version ][1] ), strtotime( self::PHP_DATES[ $version ][1] . ' 23:59:59 UTC' ) > time() ? 'ok' : 'mid' );
			$rows[] = array( __( 'End of security support (EOL)', 'helloadmin-guard' ), self::day( self::PHP_DATES[ $version ][2] ), self::php_state() );
		}
		if ( '' !== $latest ) {
			$rows[] = array( __( 'Latest release', 'helloadmin-guard' ), 'PHP ' . $latest, 'ok' );
		}
		echo '<dl class="hag2-php">';
		foreach ( $rows as $row ) {
			printf( '<div><dt>%s</dt><dd>%s</dd></div>', esc_html( $row[0] ), self::version_html( $row[1], $row[2] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
		}
		echo '</dl>';
		if ( '' === $latest ) {
			if ( $ask ) {
				echo '<p class="hag2-mut">' . esc_html__( 'php.net did not answer. Try again later.', 'helloadmin-guard' ) . '</p>';
			}
			printf(
				'<p><a class="button" href="%s">%s</a></p>',
				esc_url( wp_nonce_url( Admin_Page::url( 'tips', array( self::PHP_ARG => 1 ) ), self::PHP_ARG ) . '#hag-tip-php' ),
				esc_html__( 'Check the latest release on php.net', 'helloadmin-guard' )
			);
		} elseif ( version_compare( self::php_release(), $latest, '<' ) ) {
			/* translators: %s: PHP release, for example 8.4.28. */
			echo '<p class="hag2-no">' . esc_html( sprintf( __( 'Your current release is %s. We recommend updating it yourself or asking the support of your host.', 'helloadmin-guard' ), self::php_release() ) ) . '</p>';
		}
	}

	/**
	 * Page where the current user turns on two-factor login: the plugin found on the site decides.
	 *
	 * @return string Empty when no known two-factor plugin is active.
	 */
	private static function two_factor_url() {
		if ( class_exists( 'Two_Factor_Core' ) ) {
			return self_admin_url( 'profile.php#two-factor-options' );
		}
		if ( defined( 'WP_2FA_VERSION' ) ) {
			return self_admin_url( 'profile.php' );
		}
		// Wordfence keeps its menu in the network admin on multisite.
		return defined( 'WORDFENCE_LS_VERSION' ) ? network_admin_url( 'admin.php?page=WFLS' ) : '';
	}

	/**
	 * One tip: a folding row with the state, then the text.
	 *
	 * @param string               $key   Tip key.
	 * @param array<string, mixed> $tip   Tip.
	 * @param string               $state done, todo or skip.
	 * @param bool                 $dns   Whether the live check of this tip was asked for (mail DNS, PHP release).
	 * @return void
	 */
	private static function render_tip( $key, array $tip, $state, $dns ) {
		$check  = self::check( $key );
		$auto   = null !== $check;
		$shapes = array(
			'done' => 'on',
			'todo' => 'manual',
			'skip' => 'skip',
		);
		$labels = array(
			'done' => __( 'Done', 'helloadmin-guard' ),
			'todo' => __( 'To do', 'helloadmin-guard' ),
			'skip' => __( 'Not for me', 'helloadmin-guard' ),
		);
		$line   = $auto ? $check['line'] : __( 'The plugin cannot see this – tick it yourself', 'helloadmin-guard' );
		printf(
			'<details class="hag2-tip" id="hag-tip-%1$s"%2$s><summary>%3$s<span class="hag2-tx"><b>%4$s</b><span class="hag2-who %5$s">%6$s</span><small>%7$s</small></span>',
			esc_attr( $key ),
			$dns || ( 'two-factor' === $key && 'todo' === $state ) ? ' open' : '',
			Status_Tab::shape( $shapes[ $state ] ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG.
			esc_html( $tip['title'] ),
			$auto ? 'hag2-who-auto' : '',
			esc_html( $auto ? __( 'checked by the plugin', 'helloadmin-guard' ) : __( 'tick it yourself', 'helloadmin-guard' ) ),
			isset( $check['html'] ) ? wp_kses( $check['html'], Monitor::TAGS ) : esc_html( $line )
		);
		if ( 'done' !== $state || ! $auto ) {
			self::mark_buttons( $key, $state, $auto );
		}
		printf( '<span class="hag2-state hag2-state-%s">%s</span></summary><div class="hag-tip-body">', esc_attr( $state ), esc_html( $labels[ $state ] ) );
		if ( 'two-factor' === $key ) {
			self::render_two_factor();
		} elseif ( 'php' === $key ) {
			self::render_php( $dns );
		}
		foreach ( $tip['text'] as $paragraph ) {
			if ( is_array( $paragraph ) ) {
				echo '<pre><code>' . esc_html( implode( "\n", $paragraph ) ) . '</code></pre>';
				continue;
			}
			echo '<p>' . Setting_Panel::menu_links( wp_kses( $paragraph, self::KSES ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped here, the link inside.
		}
		if ( ! empty( $tip['code'] ) ) {
			echo '<pre><code>' . esc_html( $tip['code'] ) . '</code></pre>';
		}
		if ( ! empty( $tip['limit'] ) ) {
			printf( '<p class="hag-tip-limit"><strong>%s</strong> %s</p>', esc_html__( 'Does not help against:', 'helloadmin-guard' ), wp_kses( $tip['limit'], self::KSES ) );
		}
		if ( 'mail' === $key ) {
			self::render_mail_check( $dns );
		}
		echo '</div></details>';
	}

	/**
	 * Done / Not for me buttons, or Undo for a marked tip.
	 *
	 * @param string $key   Tip key.
	 * @param string $state done, todo or skip.
	 * @param bool   $auto  Whether the plugin checks this tip.
	 * @return void
	 */
	private static function mark_buttons( $key, $state, $auto ) {
		$buttons = array();
		if ( 'todo' === $state ) {
			if ( ! $auto ) {
				$buttons['done'] = __( '✓ Done', 'helloadmin-guard' );
			}
			$buttons['skip'] = __( 'Not for me', 'helloadmin-guard' );
		} else {
			$buttons['clear'] = __( 'Undo', 'helloadmin-guard' );
		}
		echo '<span class="hag2-marks">';
		foreach ( $buttons as $value => $label ) {
			printf(
				'<form method="post" action="%1$s"><input type="hidden" name="action" value="%2$s"><input type="hidden" name="tip" value="%3$s"><input type="hidden" name="mark" value="%4$s">%5$s<button type="submit" class="hag2-mk hag2-mk-%4$s">%6$s</button></form>',
				esc_url( admin_url( 'admin-post.php' ) ),
				esc_attr( self::MARK ),
				esc_attr( $key ),
				esc_attr( $value ),
				wp_nonce_field( self::MARK, '_wpnonce', true, false ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core nonce field markup.
				esc_html( $label )
			);
		}
		echo '</span>';
	}

	/**
	 * Which admins have two-factor login on.
	 *
	 * @return void
	 */
	private static function render_two_factor() {
		$admins = self::two_factor_admins();
		if ( ! $admins ) {
			echo '<p class="hag2-mut">' . esc_html__( 'No two-factor plugin found that this plugin can read (Two Factor, WP 2FA, Wordfence Login Security). With another one, tick the tip yourself.', 'helloadmin-guard' ) . '</p>';
			return;
		}
		echo '<p><strong>' . esc_html__( 'Which admins turned it on', 'helloadmin-guard' ) . '</strong></p><ul class="hag2-admins">';
		$url = self::two_factor_url();
		foreach ( $admins as $login => $on ) {
			$remind = '';
			if ( ! $on && wp_get_current_user()->user_login !== $login ) {
				$remind = sprintf(
					'<form method="post" action="%1$s" class="hag2-inline"><input type="hidden" name="action" value="helloadmin_guard_remind_2fa"><input type="hidden" name="login" value="%2$s">%3$s<button type="submit" class="button button-small">%4$s</button></form>',
					esc_url( admin_url( 'admin-post.php' ) ),
					esc_attr( $login ),
					wp_nonce_field( 'helloadmin_guard_remind_2fa', '_wpnonce', true, false ),
					esc_html__( 'Remind by e-mail', 'helloadmin-guard' )
				);
			} elseif ( ! $on && '' !== $url ) {
				$remind = sprintf( '<a class="button button-small" href="%1$s">%2$s</a>', esc_url( $url ), esc_html__( 'Go to settings', 'helloadmin-guard' ) );
			}
			printf(
				'<li><b>%s</b> <span class="%s">%s</span> %s</li>',
				esc_html( $login ),
				$on ? 'hag2-ok' : 'hag2-no',
				esc_html( $on ? __( '✓ on', 'helloadmin-guard' ) : __( '▲ not on', 'helloadmin-guard' ) ),
				$remind // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
			);
		}
		echo '</ul>';
	}

	/**
	 * The three groups with their tips.
	 *
	 * @return array<string, array{title: string, text: string, tips: array<string, array{title: string, text: array<int, string|string[]>, code?: string, limit?: string}>}>
	 */
	public static function groups() {
		return array(
			'admin'     => array(
				'title' => __( 'Ten minutes in the admin area', 'helloadmin-guard' ),
				'text'  => __( 'Things any admin can do today, without hosting access.', 'helloadmin-guard' ),
				'tips'  => array(
					'two-factor' => array(
						'title' => __( 'Turn on two-factor login for every admin', 'helloadmin-guard' ),
						'text'  => array(
							__( 'Two-factor authentication puts one more barrier in front of an attacker at the login form. The first barrier is the e-mail address instead of the login. The second is a strong password. The third is a changing code from an app on your phone.', 'helloadmin-guard' ),
							__( 'The code stops someone who guessed, bought or phished your login and password. Stolen and reused passwords are one of the most common ways into any site, and WordPress is no exception.', 'helloadmin-guard' ),
							/* translators: 1: link start, 2: link end. */
							sprintf( __( 'Free options: the %1$sTwo Factor%2$s plugin, made by WordPress core contributors, or the login security part of a security plugin you already use.', 'helloadmin-guard' ), '<a href="https://wordpress.org/plugins/two-factor/" target="_blank" rel="noopener">', '</a>' ),
						),
						'limit' => __( 'holes in plugins and themes. They let an attacker in without logging in at all.', 'helloadmin-guard' ),
					),
					'updates'    => array(
						'title' => __( 'Keep PHP, WordPress, plugins and themes updated, delete what you do not use', 'helloadmin-guard' ),
						'text'  => array(
							__( 'Many people think that an inactive plugin does not need updates, because it cannot be used for an attack. It can: its files stay on the server, and a hole in them can be used by a direct link.', 'helloadmin-guard' ),
							__( 'So we recommend deleting all plugins and themes the site does not use. Do not delete the parent theme: a child theme does not work without it. If you need some of them for any reason, update them too, even the inactive ones.', 'helloadmin-guard' ),
							__( 'A default WordPress theme is sometimes kept in case the main one breaks. But it usually does not show custom post types the way your theme does, so for the time of the repair maintenance mode is the better choice.', 'helloadmin-guard' ),
							/* translators: %s: title of a setting, a link. */
							sprintf( __( 'Also turn on the "%s" setting: it closes them from direct links. It works for plugins only, not for themes.', 'helloadmin-guard' ), '<a href="' . esc_url( Setting_Panel::url( 'block_inactive_plugins' ) ) . '">' . esc_html__( 'Block PHP files of inactive plugins', 'helloadmin-guard' ) . '</a>' ),
							__( 'WordPress, plugins and themes can update themselves, if your host or developer has not turned this off. PHP is switched in the hosting panel.', 'helloadmin-guard' ),
							__( 'Never install "nulled" copies of paid plugins from unofficial sites. Many of them come with a backdoor already inside.', 'helloadmin-guard' ),
						),
						'limit' => __( 'a site that is already hacked. An update replaces the plugin files, but does not remove the backdoors an attacker left elsewhere.', 'helloadmin-guard' ),
					),
					'roles'      => array(
						'title' => __( 'Keep the number of admins small', 'helloadmin-guard' ),
						'text'  => array(
							__( 'Every admin account is a full key to the site. Give people the lowest role that does the job: Editor for content, Shop manager for orders. Remove the accounts of people and agencies who no longer work on the site.', 'helloadmin-guard' ),
						),
						'limit' => __( 'plugin holes that run code without a login.', 'helloadmin-guard' ),
					),
					'passwords'  => array(
						'title' => __( 'A different password for each admin, kept in a password manager', 'helloadmin-guard' ),
						'text'  => array(
							__( 'Passwords leaked from other sites are tried on WordPress logins every day. A password manager makes a long unique password as easy to use as a short one.', 'helloadmin-guard' ),
						),
						'limit' => __( 'phishing pages and malware on your own computer. Two-factor login covers part of that.', 'helloadmin-guard' ),
					),
					'register'   => array(
						'title' => __( 'Keep registration closed unless you need it', 'helloadmin-guard' ),
						'text'  => array(
							__( 'Turn on "Anyone can register" (Settings → General) only if visitors really need accounts.', 'helloadmin-guard' ),
							__( 'If they do, check "New User Default Role" in the same place: everyone who signs up gets this role at once. Keep it at Subscriber, or Customer for a shop. With the Author role, for example, any stranger can publish posts on your site.', 'helloadmin-guard' ),
							/* translators: %s: title of a setting, a link. */
							sprintf( __( 'Attackers do this on purpose: through a hole in a plugin they open registration, set the role of new users to administrator and create an account for themselves. The "%s" setting watches for this too: when registration is opened or the role of new users is changed, the plugin sends an e-mail.', 'helloadmin-guard' ), '<a href="' . esc_url( Setting_Panel::url( 'admin_alert' ) ) . '">' . esc_html__( 'E-mail me about new administrators', 'helloadmin-guard' ) . '</a>' ),
						),
						'limit' => __( 'registration forms of other plugins, for example WooCommerce. They can create accounts even when registration in WordPress is closed.', 'helloadmin-guard' ),
					),
				),
			),
			'hosting'   => array(
				'title' => __( 'Hosting and DNS', 'helloadmin-guard' ),
				'text'  => __( 'Done once, in the hosting panel or at the domain registrar.', 'helloadmin-guard' ),
				'tips'  => array(
					'backups'  => array(
						'title' => __( 'Backups kept away from the server, and one test restore', 'helloadmin-guard' ),
						'text'  => array(
							__( 'A backup that lives on the same server can be deleted or encrypted together with the site. Keep copies somewhere else, for example in your host\'s backup service or in cloud storage, for at least a few weeks: an infection is often found weeks after it started.', 'helloadmin-guard' ),
							__( 'Restore a backup to a test copy once, so you know it works before you need it.', 'helloadmin-guard' ),
						),
						'limit' => __( 'the hole that let the attacker in. After a restore, close it, or the site gets hacked again.', 'helloadmin-guard' ),
					),
					'panel'    => array(
						'title' => __( 'Turn on two-factor login for the hosting panel, use SFTP or SSH instead of FTP', 'helloadmin-guard' ),
						'text'  => array(
							__( 'Whoever gets into the hosting panel or FTP gets every file and the database, and no WordPress setting can stop them. Turn on two-factor login in the hosting panel and at your domain registrar.', 'helloadmin-guard' ),
							__( 'Plain FTP sends the password unencrypted. Use SFTP or SSH, with a key instead of a password if your host allows it.', 'helloadmin-guard' ),
						),
						'limit' => __( 'malware on your own computer. It steals saved passwords, keys and open sessions.', 'helloadmin-guard' ),
					),
					'isolate'  => array(
						'title' => __( 'One site, one hosting user', 'helloadmin-guard' ),
						'text'  => array(
							__( 'When several sites run under one hosting user, a hole in one of them lets the attacker change the files of all the others. Cleaning one site and leaving the rest infected is a common reason a site gets hacked again a week later.', 'helloadmin-guard' ),
							__( 'Ask the support of your host whether each site can have a separate user, or at least a separate PHP pool.', 'helloadmin-guard' ),
						),
						'limit' => __( 'a break-in of the site itself. A separate user protects only its neighbours.', 'helloadmin-guard' ),
					),
					'firewall' => array(
						'title' => __( 'A firewall in front of the site', 'helloadmin-guard' ),
						'text'  => array(
							__( 'A web application firewall at your host or a service like Cloudflare stops much of the bot traffic and known attacks before they reach WordPress, and takes load off the server.', 'helloadmin-guard' ),
						),
						'limit' => __( 'an outdated plugin. New or unusual attacks still get through, so updates still matter.', 'helloadmin-guard' ),
					),
					'php'      => array(
						'title' => __( 'A PHP version that still gets security fixes', 'helloadmin-guard' ),
						'text'  => array(
							__( 'You can usually change the PHP version in the hosting control panel, for example in cPanel.', 'helloadmin-guard' ),
							__( '<strong>Attention:</strong> a new PHP version can break the site if its code, themes or plugins are not compatible with it. Before you update, make a backup and check the site on a test copy.', 'helloadmin-guard' ),
						),
						'limit' => __( 'holes in plugins and themes. A new PHP version closes only the holes in PHP itself.', 'helloadmin-guard' ),
					),
					'cron'     => array(
						'title' => __( 'A system cron instead of WP-Cron', 'helloadmin-guard' ),
						'text'  => array(
							__( 'WP-Cron runs only when someone opens the site. On a site without visitors the night file check may run in the morning, and e-mails of this plugin are sent late. A system cron runs the tasks on the clock and does not need visitors.', 'helloadmin-guard' ),
							__( 'In <strong>cPanel</strong>: open <strong>Cron Jobs</strong>, choose <strong>Once Per Five Minutes</strong> and paste the command below:', 'helloadmin-guard' ),
							array( 'wget -q -O - ' . site_url( 'wp-cron.php?doing_wp_cron' ) . ' >/dev/null 2>&1' ),
							__( '<strong>Note:</strong> other panels (Plesk, DirectAdmin, ISPmanager) usually call this section Scheduled Tasks.', 'helloadmin-guard' ),
							__( 'Then add this line to <strong>wp-config.php</strong>, above "That\'s all, stop editing!":', 'helloadmin-guard' ),
							array( "define( 'DISABLE_WP_CRON', true );" ),
						),
						'limit' => __( 'failures of the site itself. While it does not open, its tasks do not run either.', 'helloadmin-guard' ),
					),
					'mail'     => array(
						'title' => __( 'SPF, DKIM and DMARC records for your domain', 'helloadmin-guard' ),
						'text'  => array(
							__( 'These DNS records tell mail servers which servers may send mail for your domain. Without them, password reset e-mails and this plugin\'s alerts often land in spam, and anyone can send mail that looks like it comes from your domain.', 'helloadmin-guard' ),
							__( 'Ask the support of your host or mail service for the exact values. Add them where you manage the DNS of the domain: usually at the registrar, at the host or in Cloudflare.', 'helloadmin-guard' ),
						),
						'limit' => __( 'look-alike domains. DMARC stops fake mail from your exact domain only.', 'helloadmin-guard' ),
					),
				),
			),
			'developer' => array(
				'title' => __( 'For developers', 'helloadmin-guard' ),
				'text'  => __( 'Server and code settings for sites you deploy and look after.', 'helloadmin-guard' ),
				'tips'  => array(
					'file-mods' => array(
						'title' => __( 'Lock file changes on sites deployed with Git', 'helloadmin-guard' ),
						'text'  => array(
							sprintf(
								/* translators: %s: title of the setting, a link. */
								__( 'When code reaches the site only through your deploy, turn off installing, updating and editing from the admin area. Then a stolen admin password alone cannot upload a plugin with a backdoor. Updates then come only through your deploy too. The "%s" setting removes only code editing, installing and updating keep working with it. Add this line to <strong>wp-config.php</strong>:', 'helloadmin-guard' ),
								'<strong><a href="' . esc_url( Setting_Panel::url( 'disable_file_editor' ) ) . '">' . esc_html__( 'Turn off the file editor', 'helloadmin-guard' ) . '</a></strong>'
							),
						),
						'code'  => "define( 'DISALLOW_FILE_MODS', true );",
						'limit' => __( 'holes in the plugins that are already installed.', 'helloadmin-guard' ),
					),
					'checksums' => array(
						'title' => __( 'Compare files with the originals on WordPress.org', 'helloadmin-guard' ),
						'text'  => array(
							__( 'WP-CLI checks WordPress and plugin files against the copies on WordPress.org and lists every changed or extra file. On sites deployed with Git, git status does the same for your own code. Run it from cron and send yourself the output.', 'helloadmin-guard' ),
						),
						'code'  => "wp core verify-checksums\nwp plugin verify-checksums --all",
						'limit' => __( 'premium plugins and themes. They are not on WordPress.org, so there is nothing to compare them with.', 'helloadmin-guard' ),
					),
					'config'    => array(
						'title' => __( 'Protect wp-config.php', 'helloadmin-guard' ),
						'text'  => array(
							__( 'It holds the database password and the secret keys. Set its permissions to 400 or 440, so only the owner can read it, or move it one folder above the site root: WordPress finds it there by itself.', 'helloadmin-guard' ),
						),
						'code'  => 'chmod 440 wp-config.php',
						'limit' => __( 'holes that run an attacker\'s code on the site. That code reads the file with the rights of WordPress.', 'helloadmin-guard' ),
					),
					'salts'     => array(
						'title' => __( 'New secret keys after a break-in', 'helloadmin-guard' ),
						'text'  => array(
							sprintf(
								/* translators: %s: name of the tab, a link. */
								__( 'New keys and salts in <strong>wp-config.php</strong> end the sessions of all users: login cookies made with the old keys stop working, even if the attacker read this file. The <strong>End sessions and delete application passwords</strong> button on the "%s" tab does not change the keys. Do both, and give every admin a new password.', 'helloadmin-guard' ),
								'<strong><a href="' . esc_url( Admin_Page::url( 'emergency' ) . '#hag-step-3' ) . '">' . esc_html__( 'If hacked', 'helloadmin-guard' ) . '</a></strong>'
							),
						),
						'code'  => 'wp config shuffle-salts',
						'limit' => __( 'backdoors. Until you delete them, the attacker can come back without a password.', 'helloadmin-guard' ),
					),
					'admin-ip'  => array(
						'title' => __( 'Limit the login page by IP address or a second password', 'helloadmin-guard' ),
						'text'  => array(
							__( 'An IP allow list or HTTP Basic Auth on <strong>wp-login.php</strong> and <strong>wp-admin</strong> stops password guessing before WordPress even starts. Leave <strong>wp-admin/admin-ajax.php</strong> open: forms and plugins on the public pages use it.', 'helloadmin-guard' ),
						),
						'limit' => __( 'plugin holes reached through <strong>admin-ajax.php</strong> or the <strong>REST API</strong>, which stay open to everyone.', 'helloadmin-guard' ),
					),
					'db-user'   => array(
						'title' => __( 'A database user with only the rights WordPress needs', 'helloadmin-guard' ),
						'text'  => array(
							__( 'A separate database user for each site keeps one hacked site out of the others\' databases. Taking away more rights helps less than it seems: updates and plugin activation need <strong>CREATE</strong> and <strong>ALTER</strong>, and without them updates fail quietly.', 'helloadmin-guard' ),
						),
					),
					'prefix'    => array(
						'title' => __( 'A table prefix other than wp_', 'helloadmin-guard' ),
						'text'  => array(
							__( 'Last on the list for a reason. An SQL injection that can read your data can read the table names too, so a different prefix stops only the most basic automated attacks. Choose one when you install a new site; on a live site, change it only with a fresh backup and a tested script.', 'helloadmin-guard' ),
						),
					),
				),
			),
		);
	}

	/**
	 * Domain whose mail records matter: the site host without "www.", the domain WordPress sends mail from.
	 *
	 * @return string
	 */
	private static function mail_domain() {
		$host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		return 0 === strpos( $host, 'www.' ) ? substr( $host, 4 ) : $host;
	}

	/**
	 * The SPF and DMARC records of the domain, from DNS, kept for 10 minutes. DKIM cannot be looked up without the
	 * selector your mail provider uses, so it is not checked.
	 *
	 * @param string $domain Domain.
	 * @return array{spf: string, dmarc: string, error: bool}
	 */
	private static function mail_records( $domain ) {
		$key    = self::DNS_CACHE . md5( $domain );
		$cached = get_transient( $key );
		if ( is_array( $cached ) && isset( $cached['spf'], $cached['dmarc'], $cached['error'] ) ) {
			return $cached;
		}
		$result = array(
			'spf'   => '',
			'dmarc' => '',
			'error' => false,
		);
		if ( ! function_exists( 'dns_get_record' ) ) {
			$result['error'] = true;
			return $result;
		}
		foreach ( array(
			'spf'   => $domain,
			'dmarc' => '_dmarc.' . $domain,
		) as $type => $name ) {
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a failed lookup returns false and warns; the false is handled below.
			$records = @dns_get_record( $name, DNS_TXT );
			if ( false === $records ) {
				$result['error'] = true;
				continue;
			}
			$prefix = 'spf' === $type ? 'v=spf1' : 'v=dmarc1';
			foreach ( $records as $record ) {
				$text = isset( $record['txt'] ) ? (string) $record['txt'] : '';
				if ( 0 === stripos( $text, $prefix ) ) {
					$result[ $type ] = $text;
					break;
				}
			}
		}
		set_transient( $key, $result, 10 * MINUTE_IN_SECONDS );
		return $result;
	}

	/**
	 * The mail DNS check inside its tip: a link before, the records after.
	 *
	 * @param bool $run Whether the admin asked for the check.
	 * @return void
	 */
	private static function render_mail_check( $run ) {
		$domain = self::mail_domain();
		if ( ! $run ) {
			printf(
				'<p><a class="button" href="%s">%s</a></p>',
				esc_url( add_query_arg( self::DNS_ARG, 1, admin_url( 'admin.php?page=' . Admin_Page::SLUG . '&tab=tips' ) ) . '#hag-tip-mail' ),
				/* translators: %s: domain name. */
				esc_html( sprintf( __( 'Check the records of %s', 'helloadmin-guard' ), $domain ) )
			);
			return;
		}
		$records = self::mail_records( $domain );
		/* translators: %s: domain name. */
		echo '<p class="hag-tip-check-head"><strong>' . esc_html( sprintf( __( 'DNS records of %s:', 'helloadmin-guard' ), $domain ) ) . '</strong></p><ul class="hag-tip-check">';
		foreach ( array(
			'spf'   => 'SPF',
			'dmarc' => 'DMARC',
		) as $type => $label ) {
			if ( '' !== $records[ $type ] ) {
				printf( '<li class="hag-tip-found">%s: <code>%s</code></li>', esc_html( $label ), esc_html( $records[ $type ] ) );
			} else {
				/* translators: %s: record type, SPF or DMARC. */
				printf( '<li class="hag-tip-missing">%s</li>', esc_html( sprintf( __( '%s: not found.', 'helloadmin-guard' ), $label ) ) );
			}
		}
		echo '<li class="hag-tip-unknown">' . esc_html__( 'DKIM: not checked here, because its address depends on your mail provider. Ask them, or send a test e-mail to a checker such as mail-tester.com.', 'helloadmin-guard' ) . '</li>';
		echo '</ul>';
		if ( $records['error'] ) {
			echo '<p class="description">' . esc_html__( 'The server could not ask DNS for some of the records, so "not found" may be wrong. Check them with your DNS provider.', 'helloadmin-guard' ) . '</p>';
		}
		if ( '' !== $records['dmarc'] && preg_match( '/\bp\s*=\s*none\b/i', $records['dmarc'] ) ) {
			echo '<p class="description">' . esc_html__( 'DMARC is in watch mode (p=none): it reports fake mail but does not stop it. Once the reports look clean, move to p=quarantine.', 'helloadmin-guard' ) . '</p>';
		}
	}
}
