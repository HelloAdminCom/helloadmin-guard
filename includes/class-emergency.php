<?php
/**
 * The "If hacked" tab: one button that logs out every other session and deletes all application passwords.
 *
 * @package HelloAdmin\Guard
 */

namespace HelloAdmin\Guard;

defined( 'ABSPATH' ) || exit;

/**
 * The FBI notice on Gootloader (CC-111626-MW, "WordPress Response") says to revoke active sessions and
 * application passwords when a compromise is suspected. Changing a password does not end the sessions
 * that are already open, and application passwords keep working after it, so a stolen session or an
 * app password stays a way in. This button closes both.
 *
 * The session of the admin who presses the button is kept, so nobody is thrown out in the middle of the
 * cleanup; every other session of every user ends, including other browsers of the same admin.
 */
class Emergency {

	/**
	 * Action name for admin-post.php and the nonce.
	 */
	const ACTION = 'helloadmin_guard_emergency';

	/**
	 * Transient prefix for the result message (one per user, shown once).
	 */
	const RESULT = 'helloadmin_guard_emergency_';

	/**
	 * Action of the step ticks, and the option that keeps them.
	 */
	const STEP  = 'helloadmin_guard_hacked_step';
	const STEPS = 'helloadmin_guard_hacked_steps';

	/**
	 * Hooks the form handler.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle' ) );
		add_action( 'admin_post_' . self::STEP, array( __CLASS__, 'mark_step' ) );
	}

	/**
	 * Who may press the button. On multisite it ends sessions of every user of the network, so only a super
	 * admin may, not the admin of one site.
	 *
	 * @return bool
	 */
	private static function allowed() {
		return is_multisite() ? is_super_admin() : current_user_can( 'manage_options' );
	}

	/**
	 * Handles the button: checks the nonce and the confirmation, does the cleanup, redirects back.
	 *
	 * @return void
	 */
	public function handle() {
		if ( ! self::allowed() ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do this.', 'helloadmin-guard' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::ACTION );

		$back = add_query_arg(
			array(
				'page' => Admin_Page::SLUG,
				'tab'  => 'emergency',
			),
			admin_url( 'admin.php' )
		);

		if ( empty( $_POST['hag_confirm'] ) ) {
			set_transient( self::RESULT . get_current_user_id(), array( 'error', __( 'Nothing was done: tick the box to confirm first.', 'helloadmin-guard' ) ), 5 * MINUTE_IN_SECONDS );
			wp_safe_redirect( $back );
			exit;
		}

		$done = self::run();

		/* translators: 1: number of sessions, 2: number of users, 3: number of application passwords. */
		$message = sprintf( __( 'Done. Sessions ended: %1$d (users: %2$d). Application passwords deleted: %3$d. Your session in this browser is kept.', 'helloadmin-guard' ), $done['sessions'], $done['users'], $done['app_passwords'] );
		set_transient( self::RESULT . get_current_user_id(), array( 'success', $message ), 5 * MINUTE_IN_SECONDS );
		self::notify( $message );

		wp_safe_redirect( $back );
		exit;
	}

	/**
	 * Ends every session except the current one and deletes every application password.
	 *
	 * @return array{sessions: int, users: int, app_passwords: int} What was removed.
	 */
	public static function run() {
		$me      = get_current_user_id();
		$token   = wp_get_session_token();
		$counts  = array(
			'sessions'      => 0,
			'users'         => 0,
			'app_passwords' => 0,
		);
		$session = self::users_with_meta( 'session_tokens' );
		foreach ( $session as $user_id ) {
			$manager = \WP_Session_Tokens::get_instance( $user_id );
			$all     = count( $manager->get_all() );
			if ( $user_id === $me && $token ) {
				$manager->destroy_others( $token );
				$all = max( 0, $all - 1 );
			} else {
				$manager->destroy_all();
			}
			if ( $all ) {
				$counts['sessions'] += $all;
				++$counts['users'];
			}
		}

		if ( class_exists( '\WP_Application_Passwords' ) ) {
			foreach ( self::users_with_meta( \WP_Application_Passwords::USERMETA_KEY_APPLICATION_PASSWORDS ) as $user_id ) {
				$deleted = \WP_Application_Passwords::delete_all_application_passwords( $user_id );
				if ( is_int( $deleted ) ) {
					$counts['app_passwords'] += $deleted;
				}
			}
		}
		// Step 3 of "If hacked" has no "Mark done" button: doing it is the tick.
		$done    = (array) get_option( self::STEPS, array() );
		$done[3] = true;
		update_option( self::STEPS, $done, false );
		return $counts;
	}

	/**
	 * IDs of users that have a given user meta key.
	 *
	 * @param string $key Meta key.
	 * @return int[]
	 */
	private static function users_with_meta( $key ) {
		global $wpdb;
		$ids = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one-off cleanup, must see every user, no cache.
			$wpdb->prepare( "SELECT DISTINCT user_id FROM {$wpdb->usermeta} WHERE meta_key = %s", $key )
		);
		return array_map( 'intval', $ids );
	}

	/**
	 * Tells the site e-mail address who pressed the button, so a second admin knows what happened.
	 *
	 * @param string $result The result message.
	 * @param bool   $cli    Run with wp helloadmin-guard emergency.
	 * @return bool Whether WordPress accepted the e-mail for sending.
	 */
	public static function notify( $result, $cli = false ) {
		$user = wp_get_current_user();
		if ( $cli && $user->exists() ) {
			/* translators: 1: site name and address, 2: user name. */
			$first = sprintf( __( 'On the site %1$s, "**End sessions and delete application passwords**" of the HelloAdmin Guard plugin was run from WP-CLI as user %2$s.', 'helloadmin-guard' ), Mail::site(), Mail::b( $user->user_login ) );
		} elseif ( $user->exists() ) {
			/* translators: 1: site name and address, 2: user name. */
			$first = sprintf( __( 'On the site %1$s, user %2$s pressed "**End sessions and delete application passwords**" in the HelloAdmin Guard plugin.', 'helloadmin-guard' ), Mail::site(), Mail::b( $user->user_login ) );
		} else {
			/* translators: %s: site name and address. */
			$first = sprintf( __( 'On the site %s, "**End sessions and delete application passwords**" in the HelloAdmin Guard plugin was run without a login to WordPress (WP-CLI, a scheduled task or code).', 'helloadmin-guard' ), Mail::site() );
		}
		$lines   = array(
			$first,
			'',
			// The first sentence ("Done.") in bold; the same text shows as a notice in the admin area without stars.
			(string) preg_replace( '/^([^.]+\.)/u', '**$1**', (string) $result ),
		);
		$lines[] = '';
		$lines[] = __( 'If this was not you or your team, someone else has administrator access: log in, change your password and check the list of administrators.', 'helloadmin-guard' );
		$to      = is_multisite() ? (string) get_site_option( 'admin_email' ) : (string) get_option( 'admin_email' );
		// Also the second mailbox of the e-mail alerts: whoever pressed the button may have changed the site address.
		$to = array_values( array_unique( array_merge( array( $to ), Plugin::instance()->alert_addresses() ) ) );
		return Mail::send( $to, __( 'Everyone was logged out', 'helloadmin-guard' ), $lines, __( 'This e-mail was sent by the HelloAdmin Guard plugin.', 'helloadmin-guard' ) );
	}

	/**
	 * Renders the tab.
	 *
	 * @return void
	 */
	public static function render() {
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

		$done  = (array) get_option( self::STEPS, array() );
		$count = count( array_intersect( array( 1, 2, 3, 4, 5 ), array_map( 'intval', array_keys( array_filter( $done ) ) ) ) );
		echo '<div class="hag2-hk"><div class="hag2-hk-main">';
		printf(
			'<div class="hag2-card"><h2 class="hag2-hk-h">%1$s %2$s</h2><p>%3$s</p><div class="hag2-prog"><div class="hag2-pb"><i style="width:%4$d%%"></i></div><span>%5$s</span>%6$s</div></div>',
			Icons::svg( 'exclamation-octagon', 22, '#ff4e42' ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG.
			esc_html__( 'If you think the site was hacked', 'helloadmin-guard' ),
			esc_html__( 'No panic – follow these tips step by step, without changing the order. Your ticks are saved, you can come back later.', 'helloadmin-guard' ),
			(int) round( 100 * $count / 5 ),
			/* translators: 1: steps done, 2: all steps. */
			esc_html( sprintf( __( '%1$d of %2$d', 'helloadmin-guard' ), $count, 5 ) ),
			$count ? self::reset_button() : '' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
		);
		$steps = array(
			1 => array( __( 'Save a copy before cleaning', 'helloadmin-guard' ), __( 'Files, database and server logs. They show later how the attackers got in.', 'helloadmin-guard' ) ),
			2 => array( __( 'Change passwords from a computer you trust', 'helloadmin-guard' ), __( 'Hosting panel, SSH or SFTP, database, every administrator, API keys of services like a CDN.', 'helloadmin-guard' ) ),
			3 => array( __( 'End all sessions', 'helloadmin-guard' ), '' ),
			4 => array( __( 'Check administrators and mu-plugins', 'helloadmin-guard' ), '' ),
			5 => array( __( 'Find how the attackers got in before you restore a backup', 'helloadmin-guard' ), __( 'Otherwise they get in again through the same hole.', 'helloadmin-guard' ) ),
		);
		foreach ( $steps as $n => $step ) {
			$is_done = ! empty( $done[ $n ] );
			printf(
				'<div class="hag2-st%1$s" id="hag-step-%7$d"><span class="hag2-num%2$s">%3$s</span><div class="hag2-sb"><div class="hag2-sh"><b>%4$s</b>%5$s</div>%6$s',
				$is_done ? ' hag2-sd' : '',
				$is_done ? ' hag2-num-done' : '',
				$is_done ? '✓' : (int) $n,
				esc_html( $step[0] ),
				3 === $n ? '' : self::step_button( $n, $is_done, 4 === $n && self::step_4_waits( $done ) ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
				'' !== $step[1] ? '<p>' . esc_html( $step[1] ) . '</p>' : '',
				(int) $n
			);
			if ( 3 === $n ) {
				self::render_logout();
			} elseif ( 4 === $n ) {
				// Straight from the database: also super admins, other roles with administrator rights and accounts
				// that malware hides from the Users screen.
				$admins = array_filter( array_map( 'get_userdata', Features\Admin_Alert::admin_ids() ) );
				$names  = wp_list_pluck( $admins, 'user_login' );
				echo '<ul class="hag2-live">';
				printf(
					'<li><span><b>%1$s</b> %2$s</span><a href="%3$s">%4$s →</a></li>',
					/* translators: %d: number of administrators. */
					esc_html( sprintf( _n( '%d administrator:', '%d administrators:', count( $names ), 'helloadmin-guard' ), count( $names ) ) ),
					esc_html( implode( ', ', $names ) ),
					esc_url( admin_url( 'users.php?role=administrator' ) ),
					esc_html__( 'Users', 'helloadmin-guard' )
				);
				$mu = get_mu_plugins();
				printf(
					'<li><span><b>%1$s</b> %2$s</span><a href="%3$s">%4$s →</a></li>',
					esc_html__( 'Must-use plugins:', 'helloadmin-guard' ),
					esc_html( $mu ? implode( ', ', array_keys( $mu ) ) : __( 'none', 'helloadmin-guard' ) ),
					esc_url( admin_url( 'plugins.php?plugin_status=mustuse' ) ),
					esc_html__( 'Plugins', 'helloadmin-guard' )
				);
				echo '</ul>';
			} elseif ( 5 === $n ) {
				echo '<ul class="hag2-live">';
				printf( '<li><span><b>%1$s</b> %2$s</span><a href="%3$s">%4$s →</a></li>', esc_html__( 'File check:', 'helloadmin-guard' ), esc_html__( 'files that differ from WordPress.org and extra PHP files', 'helloadmin-guard' ), esc_url( Admin_Page::url( 'checksums' ) ), esc_html__( 'View', 'helloadmin-guard' ) );
				printf( '<li><span><b>%1$s</b> %2$s</span><a href="%3$s">%4$s →</a></li>', esc_html__( 'Outgoing requests:', 'helloadmin-guard' ), esc_html__( 'new outside servers the site talks to', 'helloadmin-guard' ), esc_url( Admin_Page::url( 'outgoing' ) ), esc_html__( 'View', 'helloadmin-guard' ) );
				echo '</ul><p class="hag2-mut">' . esc_html__( 'These are hints from monitoring, not a verdict. Server logs from the days before the break-in tell more.', 'helloadmin-guard' ) . '</p>';
			}
			echo '</div></div>';
		}
		echo '</div><aside class="hag2-hk-side">';
		echo '<div class="hag2-card"><b class="hag2-ic">' . Icons::svg( 'x-octagon', 18, '#ff4e42' ) . esc_html__( 'What not to do', 'helloadmin-guard' ) . '</b><p>' . esc_html__( 'Do not restore a backup or delete files before you have saved everything for analysis: the evidence will be gone.', 'helloadmin-guard' ) . '</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG.
		printf( '<div class="hag2-card"><b class="hag2-ic">%4$s%1$s</b><p>%2$s</p><a href="%3$s" target="_blank" rel="noopener">helloadmin.com →</a></div>', esc_html__( 'Need help?', 'helloadmin-guard' ), esc_html__( 'Cleanup, finding the hole and protection after a hack.', 'helloadmin-guard' ), esc_url( 'https://helloadmin.com/#contact' ), Icons::svg( 'life-preserver', 18, '#1a73e8' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG.
		echo '</aside></div>';
	}

	/**
	 * Step 4 can be ticked after step 3: with the sessions still open the attacker can add an administrator again.
	 * Not for those who may not press the button of step 3 (the admin of one site of a network): they would be stuck.
	 *
	 * @param array<int|string, mixed> $done Ticks.
	 * @return bool
	 */
	private static function step_4_waits( array $done ) {
		return empty( $done[3] ) && empty( $done[4] ) && self::allowed();
	}

	/**
	 * Mark / Unmark button of a step.
	 *
	 * @param int  $n    Step number.
	 * @param bool $done Whether it is marked.
	 * @param bool $wait Whether step 3 has to be done first.
	 * @return string
	 */
	private static function step_button( $n, $done, $wait ) {
		if ( $wait ) {
			return '<span class="hag2-mut hag2-wait">' . esc_html__( 'Do step 3 first', 'helloadmin-guard' ) . '</span>';
		}
		return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="' . esc_attr( self::STEP ) . '"><input type="hidden" name="step" value="' . (int) $n . '"><input type="hidden" name="done" value="' . ( $done ? 0 : 1 ) . '">'
			. wp_nonce_field( self::STEP, '_wpnonce', true, false )
			. '<button type="submit" class="hag2-mk' . ( $done ? ' hag2-mk-done' : '' ) . '">' . esc_html( $done ? __( '✓ Done', 'helloadmin-guard' ) : __( 'Mark done', 'helloadmin-guard' ) ) . '</button></form>';
	}

	/**
	 * Link-like button that clears the ticks of all steps.
	 *
	 * @return string
	 */
	private static function reset_button() {
		return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="' . esc_attr( self::STEP ) . '"><input type="hidden" name="reset" value="1">'
			. wp_nonce_field( self::STEP, '_wpnonce', true, false )
			. '<button type="submit" class="button-link">' . esc_html__( 'Reset', 'helloadmin-guard' ) . '</button></form>';
	}

	/**
	 * Stores the tick of one step, or clears them all.
	 *
	 * @return void
	 */
	public static function mark_step() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do this.', 'helloadmin-guard' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::STEP );
		if ( ! empty( $_POST['reset'] ) ) {
			delete_option( self::STEPS );
			wp_safe_redirect( Admin_Page::url( 'emergency' ) );
			exit;
		}
		$n    = isset( $_POST['step'] ) ? absint( $_POST['step'] ) : 0;
		$done = (array) get_option( self::STEPS, array() );
		if ( $n >= 1 && $n <= 5 && 3 !== $n && ! ( 4 === $n && self::step_4_waits( $done ) ) ) {
			$done[ $n ] = ! empty( $_POST['done'] );
			update_option( self::STEPS, $done, false );
		}
		wp_safe_redirect( Admin_Page::url( 'emergency' ) );
		exit;
	}

	/**
	 * Step 3: the button that ends all sessions.
	 *
	 * @return void
	 */
	private static function render_logout() {
		echo '<p>' . esc_html__( 'Ends every session of every user except yours in this browser, and deletes all application passwords. Everyone else has to log in again, and apps and services with an application password stop working until you create new ones.', 'helloadmin-guard' ) . '</p>';
		echo '<p class="hag2-mut">' . esc_html__( 'Even stronger: new secret keys in wp-config.php. Old login cookies stop working, even if the attacker read wp-config.php.', 'helloadmin-guard' ) . ' <a href="' . esc_url( Admin_Page::url( 'tips' ) . '#hag-tip-salts' ) . '">' . esc_html__( 'How to →', 'helloadmin-guard' ) . '</a></p>';
		if ( self::allowed() ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="hag2-danger">';
			echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '">';
			wp_nonce_field( self::ACTION );
			echo '<label><input type="checkbox" name="hag_confirm" value="1" required> ' . esc_html__( 'I understand that all other users are logged out and application passwords are deleted', 'helloadmin-guard' ) . '</label>';
			echo '<button type="submit" class="button hag2-btn-danger">' . esc_html__( 'End sessions and delete application passwords', 'helloadmin-guard' ) . '</button>';
			echo '</form>';
		}
		echo '<p class="hag2-mut">' . esc_html__( 'On a multisite network the button ends sessions on every site, so only a network administrator can press it.', 'helloadmin-guard' ) . '</p>';
	}
}
