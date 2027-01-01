<?php
/**
 * Pause: every protection stops for a while, the settings stay, Resume brings them back.
 *
 * @package HelloAdmin\Guard
 */

namespace HelloAdmin\Guard;

defined( 'ABSPATH' ) || exit;

/**
 * When something on the site breaks after a setting was turned on, the quickest check is to pause the plugin:
 * nothing it does runs (no PHP hooks, no server rules in .htaccess, no upgrade.php file), but the settings are kept,
 * so Resume restores everything with one click instead of switching each card back on.
 *
 * Two ways to pause:
 * - the button on the Advanced tab or wp helloadmin-guard pause: stored in its own option (not in the settings, so
 *   saving a tab or importing settings cannot end it); an e-mail tells who paused it and from which address, since
 *   an attacker with administrator rights would pause the protection first;
 * - define( 'HELLOADMIN_GUARD_PAUSE', true ); in wp-config.php, for when the admin area cannot be reached: the next
 *   PHP request removes the plugin's block from .htaccess. Resume = remove the line.
 *
 * Rules copied by hand into an Nginx config are not touched: the server does not ask WordPress about them.
 */
class Pause {

	/**
	 * Option: when, who and from where the plugin was paused. Empty = not paused by the button.
	 */
	const OPTION = 'helloadmin_guard_pause';

	/**
	 * Option set once the e-mail about a pause by the wp-config.php line was sent.
	 */
	const CONSTANT_MAILED = 'helloadmin_guard_pause_const_mailed';

	/**
	 * Action name for admin-post.php and the nonces.
	 */
	const ACTION = 'helloadmin_guard_pause';

	/**
	 * Transient prefix for the result message (one per user, shown once).
	 */
	const RESULT = 'helloadmin_guard_pause_result_';

	/**
	 * Paused by the line in wp-config.php?
	 *
	 * @return bool
	 */
	public static function by_constant() {
		return defined( 'HELLOADMIN_GUARD_PAUSE' ) && HELLOADMIN_GUARD_PAUSE;
	}

	/**
	 * Is the plugin paused (button, WP-CLI or wp-config.php)?
	 *
	 * @return bool
	 */
	public static function active() {
		$value = get_option( self::OPTION, null );
		if ( null === $value ) {
			// Missing row (an update that ran in the background, before any admin visit): store it empty once, so the
			// next requests read it with the autoloaded options instead of one query each.
			self::ensure_option();
		}
		return self::by_constant() || is_array( $value );
	}

	/**
	 * Who paused it and when.
	 *
	 * @return array{time: int, user: string, ip: string, source: string, until: int}|null Null when not paused by the button
	 *                                                                         or WP-CLI.
	 */
	public static function info() {
		$info = get_option( self::OPTION, null );
		if ( ! is_array( $info ) ) {
			return null;
		}
		return array(
			'time'   => isset( $info['time'] ) ? (int) $info['time'] : 0,
			'user'   => isset( $info['user'] ) ? (string) $info['user'] : '',
			'ip'     => isset( $info['ip'] ) ? (string) $info['ip'] : '',
			'source' => isset( $info['source'] ) ? (string) $info['source'] : 'admin',
			'until'  => isset( $info['until'] ) ? (int) $info['until'] : 0,
		);
	}

	/**
	 * Who may pause and resume. On multisite the .htaccess file is shared by the network: network admins only.
	 *
	 * @return bool
	 */
	public static function allowed() {
		return is_multisite() ? is_super_admin() : current_user_can( 'manage_options' );
	}

	/**
	 * Pauses the plugin: stores who and when, removes the server rules and the upgrade.php file, sends the e-mail.
	 *
	 * @param string $source admin or cli.
	 * @param int    $hours  Pause length in hours; 0 = until resumed by hand.
	 * @return bool|\WP_Error False when it was paused already; a WP_Error when the server rules could not be removed
	 *                        (the plugin is paused in PHP anyway).
	 */
	public static function start( $source = 'admin', $hours = 0 ) {
		$user = wp_get_current_user();
		$info = array(
			'time'   => time(),
			'user'   => $user->exists() ? (string) $user->user_login : '',
			'ip'     => 'cli' === $source ? '' : Feature::visitor_ip(),
			'source' => 'cli' === $source ? 'cli' : 'admin',
			'until'  => $hours > 0 ? time() + (int) $hours * HOUR_IN_SECONDS : 0,
		);
		if ( ! self::claim( $info ) ) {
			return false;
		}
		$result = self::strip();
		Page_Cache::purge(); // Cached pages would keep the headers and the hidden version of before.
		self::mail( $info );
		return is_wp_error( $result ) ? $result : true;
	}

	/**
	 * Resumes: deletes the pause and writes the server rules of the saved settings back.
	 *
	 * @return bool|\WP_Error False when it was not paused by the button (or the wp-config.php line keeps it paused);
	 *                        a WP_Error from writing .htaccess (the PHP part runs again on the next request anyway).
	 */
	public static function resume() {
		if ( self::by_constant() ) {
			return false;
		}
		// Read and emptied straight in the database, like claim(): of two requests at once (the pause ran out, a
		// double click) only one resumes and e-mails.
		$stored = Atomic::read( self::OPTION );
		if ( null === $stored || ! is_array( maybe_unserialize( $stored ) ) || ! Atomic::swap( self::OPTION, $stored, '' ) ) {
			return false;
		}
		$settings = new Settings();
		Upgrade_Helper::sync( $settings->is_enabled( Upgrade_Helper::SETTING ) );
		$result = 'apache' === Htaccess::server() ? Plugin::instance()->sync_htaccess() : true;
		delete_option( Plugin::HEAL_SEEN );
		Status::forget();
		Page_Cache::purge();
		return is_wp_error( $result ) && 'not_checked' !== $result->get_error_code() ? $result : true;
	}

	/**
	 * Makes sure the option row exists (empty = not paused), autoloaded: then reading it on every request costs no
	 * query. A missing option would cost one query per request (WordPress looks for it in the database each time).
	 *
	 * @return void
	 */
	public static function ensure_option() {
		add_option( self::OPTION, '', '', true );
	}

	/**
	 * Stores the pause only when the plugin is not paused yet, in one statement: two clicks at once pause once and
	 * send one e-mail.
	 *
	 * @param array<string, mixed> $info Who, when, from where.
	 * @return bool Whether this call paused it.
	 */
	private static function claim( array $info ) {
		global $wpdb;
		self::ensure_option();
		$done = (int) $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- compare-and-swap, must hit the database.
			$wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = ''", maybe_serialize( $info ), self::OPTION )
		);
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( self::OPTION, 'options' );
		return 1 === $done;
	}

	/**
	 * Removes what works outside PHP: the .htaccess block and the upgrade.php file. Runs on the pause, and on each
	 * request while paused until both are gone (the wp-config.php line, or a .htaccess copied back by hand).
	 *
	 * @return true|\WP_Error
	 */
	public static function strip() {
		Upgrade_Helper::sync( false );
		if ( 'apache' !== Htaccess::server() || ! Htaccess::ids_in_file() ) {
			return true;
		}
		$result = Plugin::instance()->sync_htaccess( true, 0 );
		delete_option( Plugin::HEAL_SEEN );
		return $result;
	}

	/**
	 * Hooks while the plugin is paused: leftovers removed, notices, the e-mail for the wp-config.php line.
	 *
	 * @return void
	 */
	public static function register_paused() {
		add_action( 'init', array( __CLASS__, 'on_paused_request' ), 1 );
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
		add_action( 'network_admin_notices', array( __CLASS__, 'notice' ) );
	}

	/**
	 * Each request while paused: .htaccess block or upgrade.php file still there -> removed (cheap when gone: one
	 * file_exists and a read of the block markers). The wp-config.php line sends one e-mail.
	 *
	 * @return void
	 */
	public static function on_paused_request() {
		$info = self::info();
		if ( ! self::by_constant() && $info && $info['until'] > 0 && time() >= $info['until'] ) {
			if ( Htaccess::maintenance() ) {
				return; // WordPress installs updates: the server rules cannot be written now, the next request resumes.
			}
			// The pause ran out: protection comes back by itself, and the admin hears about it.
			$result = self::resume();
			if ( false !== $result ) {
				add_action(
					'shutdown',
					static function () use ( $result ) {
						self::mail_resumed( true === $result );
					}
				);
			}
			return;
		}
		if ( Htaccess::ids_in_file() || file_exists( Upgrade_Helper::path() ) ) {
			self::strip();
		}
		if ( self::by_constant() && Atomic::insert( self::CONSTANT_MAILED, (string) time() ) ) {
			add_action(
				'shutdown',
				static function () {
					self::mail(
						array(
							'time'   => time(),
							'user'   => '',
							'ip'     => '',
							'source' => 'constant',
						)
					);
				}
			);
		}
	}

	/**
	 * Not paused: forgets that the wp-config.php line was mailed, so the next time it is added mails again.
	 *
	 * @return void
	 */
	public static function forget_constant() {
		if ( false !== get_option( self::CONSTANT_MAILED, false ) ) {
			delete_option( self::CONSTANT_MAILED );
		}
	}

	/**
	 * The yellow line on every admin page while paused.
	 *
	 * @return void
	 */
	public static function notice() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$text = self::status_text();
		if ( self::by_constant() ) {
			$text .= ' ' . __( 'To resume, remove the line define( \'HELLOADMIN_GUARD_PAUSE\', true ); from wp-config.php.', 'helloadmin-guard' );
			wp_admin_notice( esc_html( $text ), array( 'type' => 'warning' ) );
			return;
		}
		// Own markup, not wp_admin_notice(): its wp_kses_post() strips the form of the Resume button.
		echo '<div class="notice notice-warning hag-paused-notice"><p class="hag-paused-text">' . esc_html( $text ) . '</p>' . ( self::allowed() ? self::resume_form() : '' ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- resume_form() is built from escaped parts.
	}

	/**
	 * "HelloAdmin Guard is paused since ... by ...: protection is off."
	 *
	 * @return string
	 */
	public static function status_text() {
		if ( self::by_constant() ) {
			return __( 'HelloAdmin Guard is paused by the line in wp-config.php: no protection works, the settings are kept.', 'helloadmin-guard' );
		}
		$info = self::info();
		$when = $info && $info['time'] ? Mail::time( $info['time'] ) : '';
		if ( $info && $info['until'] > 0 ) {
			$who = '' !== $info['user'] ? $info['user'] : '-';
			/* translators: 1: date and time the pause ends, 2: user name, 3: IP address or "-". */
			return sprintf( __( 'Protection is paused until %1$s. Paused by user %2$s from %3$s. No protection works, the settings are kept.', 'helloadmin-guard' ), Mail::time( $info['until'] ), $who, '' !== $info['ip'] ? $info['ip'] : '-' );
		}
		if ( $info && '' !== $info['user'] ) {
			/* translators: 1: date and time, 2: user name. */
			return sprintf( __( 'HelloAdmin Guard is paused since %1$s by %2$s: no protection works, the settings are kept.', 'helloadmin-guard' ), $when, $info['user'] );
		}
		/* translators: %s: date and time. */
		return sprintf( __( 'HelloAdmin Guard is paused since %s: no protection works, the settings are kept.', 'helloadmin-guard' ), $when );
	}

	/**
	 * Resume button as a small form.
	 *
	 * @return string
	 */
	public static function resume_form() {
		return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="hag-inline-form">'
			. '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '">'
			. '<input type="hidden" name="hag_do" value="resume">'
			. wp_nonce_field( self::ACTION, '_wpnonce', true, false )
			. '<button type="submit" class="button button-primary">' . esc_html__( 'Resume protection', 'helloadmin-guard' ) . '</button>'
			. '</form>';
	}

	/**
	 * The block at the bottom of the Advanced tab: "Something broke?" with the Pause button, or the state and Resume.
	 *
	 * @return void
	 */
	public static function render_block() {
		$key    = self::RESULT . get_current_user_id();
		$result = get_transient( $key );
		if ( is_array( $result ) && 2 === count( $result ) ) {
			delete_transient( $key );
			wp_admin_notice(
				esc_html( (string) $result[1] ),
				array(
					'type'        => (string) $result[0],
					'dismissible' => true,
				)
			);
		}
		echo '<div class="hag2-card hag-pause" id="hag-pause">';
		echo '<h2>' . esc_html__( 'Something broke? Pause the plugin', 'helloadmin-guard' ) . '</h2>';
		if ( self::active() ) {
			echo '<p><strong>' . esc_html( self::status_text() ) . '</strong></p>';
			if ( self::by_constant() ) {
				echo '<p>' . esc_html__( 'To resume, remove the line define( \'HELLOADMIN_GUARD_PAUSE\', true ); from wp-config.php.', 'helloadmin-guard' ) . '</p>';
			} elseif ( self::allowed() ) {
				echo '<p>' . esc_html__( 'Resume turns on again everything that was on, and writes the server rules back into .htaccess.', 'helloadmin-guard' ) . '</p>';
				echo self::resume_form(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
			}
			echo '</div>';
			return;
		}
		echo '<p>' . esc_html__( 'If something stopped working and it may be this plugin, pause it instead of turning the protection settings off one by one. Works again? Then it is the plugin: after the pause, turn the protection settings on one by one and you will find which one.', 'helloadmin-guard' ) . '</p>';
		$facts = array(
			array( 'pause-circle', __( 'Nothing works', 'helloadmin-guard' ), __( 'All protection is off, the rules are removed from .htaccess. Log in at the standard /wp-login.php address.', 'helloadmin-guard' ) ),
			array( 'floppy', __( 'Settings are kept', 'helloadmin-guard' ), __( '"Resume" turns on everything that was on', 'helloadmin-guard' ) ),
			array( 'envelope', __( 'An e-mail to the admin', 'helloadmin-guard' ), __( 'Who paused and from which IP – in case it was not you', 'helloadmin-guard' ) ),
		);
		if ( 'nginx' === Htaccess::server() ) {
			$facts[] = array( 'hdd-network', __( 'Nginx', 'helloadmin-guard' ), __( 'Rules you copied into the server config stay – comment them out yourself', 'helloadmin-guard' ) );
		}
		echo '<div class="hag2-facts">';
		foreach ( $facts as $fact ) {
			printf( '<div class="hag2-fact">%1$s<div><b>%2$s</b><small>%3$s</small></div></div>', Icons::svg( $fact[0], 18, '#50575e' ), esc_html( $fact[1] ), esc_html( $fact[2] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG.
		}
		echo '</div>';
		if ( self::allowed() ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="hag2-pause-form">';
			echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '">';
			echo '<input type="hidden" name="hag_do" value="pause">';
			wp_nonce_field( self::ACTION );
			echo '<fieldset class="hag2-len"><legend>' . esc_html__( 'Pause for', 'helloadmin-guard' ) . '</legend><span class="hag2-seg">';
			foreach ( array(
				1  => __( '1 hour', 'helloadmin-guard' ),
				24 => __( '24 hours', 'helloadmin-guard' ),
				0  => __( 'until I resume', 'helloadmin-guard' ),
			) as $hours => $label ) {
				printf( '<label><input type="radio" name="hag_hours" value="%d"%s><span>%s</span></label>', (int) $hours, checked( 24, $hours, false ), esc_html( $label ) );
			}
			echo '</span><span class="hag2-mut">' . esc_html__( 'when this time is over, protection turns on by itself and sends a notification about it', 'helloadmin-guard' ) . '</span></fieldset>';
			echo '<p class="hag2-cf"><label><input type="checkbox" name="hag_confirm" value="1" required> ' . esc_html__( 'I understand that this plugin stops protecting the site until the pause ends', 'helloadmin-guard' ) . '</label>';
			echo '<button type="submit" class="button hag2-btn-warn">' . Icons::svg( 'pause-circle', 18, '#000', 1 ) . esc_html__( 'Pause the plugin', 'helloadmin-guard' ) . '</button></p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG.
			echo '</form>';
		}
		echo '</div>';
		echo '<div class="hag2-card"><h3>' . esc_html__( 'No access to the admin area?', 'helloadmin-guard' ) . '</h3>';
		echo '<p>' . esc_html__( 'Add this line to wp-config.php above "That\'s all, stop editing!": on the next page view the server rules are removed and the plugin is paused. To take the plugin off pause, remove the line: the PHP part works again at once, the server rules with the next visit to the admin area or the login page.', 'helloadmin-guard' ) . '</p>';
		echo '<p><code>define( \'HELLOADMIN_GUARD_PAUSE\', true );</code></p>';
		echo '<p class="hag2-mut">' . esc_html__( 'With WP-CLI:', 'helloadmin-guard' ) . ' <code>wp helloadmin-guard pause</code> <code>wp helloadmin-guard resume</code></p>';
		echo '</div>';
	}

	/**
	 * Hooks the form handler (admin area, also while paused).
	 *
	 * @return void
	 */
	public static function register() {
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle' ) );
	}

	/**
	 * Pause or Resume pressed.
	 *
	 * @return void
	 */
	public static function handle() {
		if ( ! self::allowed() ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do this.', 'helloadmin-guard' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::ACTION );
		$back = add_query_arg(
			array(
				'page' => Admin_Page::SLUG,
				'tab'  => 'pause',
			),
			admin_url( 'admin.php' )
		);
		$key  = self::RESULT . get_current_user_id();
		$do   = isset( $_POST['hag_do'] ) ? sanitize_key( wp_unslash( $_POST['hag_do'] ) ) : '';
		if ( 'pause' === $do ) {
			if ( empty( $_POST['hag_confirm'] ) ) {
				set_transient( $key, array( 'error', __( 'Nothing was done: tick the box to confirm first.', 'helloadmin-guard' ) ), 5 * MINUTE_IN_SECONDS );
			} else {
				$hours  = isset( $_POST['hag_hours'] ) ? absint( $_POST['hag_hours'] ) : 24;
				$result = self::start( 'admin', in_array( $hours, array( 0, 1, 24 ), true ) ? $hours : 24 );
				if ( is_wp_error( $result ) ) {
					set_transient( $key, array( 'warning', __( 'The plugin is paused, but its block could not be removed from .htaccess. Delete everything between "# BEGIN HelloAdmin Guard" and "# END HelloAdmin Guard" in .htaccess by hand.', 'helloadmin-guard' ) ), 5 * MINUTE_IN_SECONDS );
				} else {
					set_transient( $key, array( 'success', __( 'The plugin is paused. The settings are kept: press Resume to turn them on again.', 'helloadmin-guard' ) ), 5 * MINUTE_IN_SECONDS );
				}
			}
		} elseif ( 'resume' === $do ) {
			$result = self::resume();
			if ( is_wp_error( $result ) ) {
				set_transient( $key, array( 'warning', __( 'Protection is on again, but the server rules could not be written into .htaccess. Save any setting on the Status tab to try again.', 'helloadmin-guard' ) ), 5 * MINUTE_IN_SECONDS );
			} else {
				set_transient( $key, array( 'success', __( 'Protection is on again: every setting that was on works again.', 'helloadmin-guard' ) ), 5 * MINUTE_IN_SECONDS );
			}
		}
		wp_safe_redirect( $back );
		exit;
	}

	/**
	 * The e-mail about a pause.
	 *
	 * @param array{time: int, user: string, ip: string, source: string} $info Who, when, from where.
	 * @return bool Whether WordPress accepted the e-mail.
	 */
	public static function mail( array $info ) {
		if ( 'constant' === $info['source'] ) {
			/* translators: %s: site name and address. */
			$first = sprintf( __( 'On the site %s, the HelloAdmin Guard plugin was paused by the line **HELLOADMIN_GUARD_PAUSE** in wp-config.php.', 'helloadmin-guard' ), Mail::site() );
		} elseif ( 'cli' === $info['source'] ) {
			/* translators: 1: site name and address, 2: user name or "no user". */
			$first = sprintf( __( 'On the site %1$s, the HelloAdmin Guard plugin was paused from WP-CLI (user: %2$s).', 'helloadmin-guard' ), Mail::site(), Mail::b( '' !== $info['user'] ? $info['user'] : '-' ) );
		} else {
			/* translators: 1: site name and address, 2: user name, 3: IP address. */
			$first = sprintf( __( 'On the site %1$s, user %2$s paused the HelloAdmin Guard plugin from the address %3$s.', 'helloadmin-guard' ), Mail::site(), Mail::b( $info['user'] ), Mail::b( $info['ip'] ) );
		}
		$lines = array(
			$first,
			'',
			__( '**No protection of the plugin works until it is resumed.** The settings are kept.', 'helloadmin-guard' ),
			'',
			__( 'If this was not you or your team, someone else has administrator access: log in, resume the protection, change your password and check the list of administrators.', 'helloadmin-guard' ),
			'',
			Mail::link( __( 'Resume on the plugin page', 'helloadmin-guard' ), add_query_arg( array( 'page' => Admin_Page::SLUG, 'tab' => 'pause' ), admin_url( 'admin.php' ) ) . '#hag-pause' ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- short.
		);
		$to    = is_multisite() ? (string) get_site_option( 'admin_email' ) : (string) get_option( 'admin_email' );
		$to    = array_values( array_unique( array_merge( array( $to ), Plugin::instance()->alert_addresses() ) ) );
		return Mail::send( $to, __( 'HelloAdmin Guard was paused', 'helloadmin-guard' ), $lines, __( 'This e-mail was sent by the HelloAdmin Guard plugin.', 'helloadmin-guard' ) );
	}

	/**
	 * The e-mail when a timed pause ran out and protection came back by itself.
	 *
	 * @param bool $rules Whether the server rules are back too.
	 * @return bool
	 */
	public static function mail_resumed( $rules = true ) {
		$lines = array(
			$rules
				/* translators: %s: site name and address. */
				? sprintf( __( 'On the site %s, the pause of the HelloAdmin Guard plugin ran out: protection is on again, every setting that was on works again.', 'helloadmin-guard' ), Mail::site() )
				/* translators: %s: site name and address. */
				: sprintf( __( 'On the site %s, the pause of the HelloAdmin Guard plugin ran out. **Only a part of the protection is on again: the server rules could not be written into .htaccess.** Save any setting on the Status tab to try again.', 'helloadmin-guard' ), Mail::site() ),
			'',
			__( 'If the problem you paused it for is back, pause it again and turn the protection settings on one by one to find which one causes it.', 'helloadmin-guard' ),
			'',
			Mail::link( __( 'Open the plugin page', 'helloadmin-guard' ), add_query_arg( array( 'page' => Admin_Page::SLUG ), admin_url( 'admin.php' ) ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- short.
		);
		$to    = is_multisite() ? (string) get_site_option( 'admin_email' ) : (string) get_option( 'admin_email' );
		$to    = array_values( array_unique( array_merge( array( $to ), Plugin::instance()->alert_addresses() ) ) );
		return Mail::send( $to, __( 'HelloAdmin Guard protection is on again', 'helloadmin-guard' ), $lines, __( 'This e-mail was sent by the HelloAdmin Guard plugin.', 'helloadmin-guard' ) );
	}
}
