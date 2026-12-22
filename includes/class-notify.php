<?php
/**
 * Notifications tab: who gets the e-mails, the digest and the monthly report, the log of sent e-mails.
 *
 * @package HelloAdmin\Guard
 */

namespace HelloAdmin\Guard;

defined( 'ABSPATH' ) || exit;

/**
 * Important alerts go out at once, always (the settings send them as before). This class adds: up to five
 * addresses for every e-mail of the plugin (the first one prefilled with the admin address), a digest of what
 * needs attention (daily or weekly, at an hour the admin picks), a monthly report, a log of the last e-mails with
 * the delivery result, and a warning on the Status tab when an e-mail could not be sent. Messengers come later.
 */
class Notify {

	/**
	 * Option with the choices.
	 */
	const OPTION = 'helloadmin_guard_notify';

	/**
	 * Option with the log of sent e-mails (last 50, 90 days).
	 */
	const LOG = 'helloadmin_guard_mail_log';

	/**
	 * Option set when an e-mail failed; removed by the next one that goes out.
	 */
	const FAILED = 'helloadmin_guard_mail_failed';

	/**
	 * Hourly WP-Cron hook: sends the digest and the report when their time comes.
	 */
	const CRON = 'helloadmin_guard_digest';

	/**
	 * Form actions.
	 */
	const SAVE = 'helloadmin_guard_notify_save';
	const TEST = 'helloadmin_guard_notify_test';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function register() {
		add_action( self::CRON, array( __CLASS__, 'tick' ) );
		add_action( 'admin_post_' . self::SAVE, array( __CLASS__, 'save' ) );
		add_action( 'admin_post_' . self::TEST, array( __CLASS__, 'test' ) );
		add_action( 'admin_init', array( __CLASS__, 'schedule' ) );
	}

	/**
	 * Schedules the hourly check once.
	 *
	 * @return void
	 */
	public static function schedule() {
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + 300, 'hourly', self::CRON );
		}
	}

	/**
	 * Stored choices with defaults.
	 *
	 * @return array{emails: string[], digest: string, hour: int, weekday: int, report: bool, day: int, sent: array<string, string>}
	 */
	public static function get() {
		$o = get_option( self::OPTION, array() );
		$o = is_array( $o ) ? $o : array();
		return array(
			'emails'  => isset( $o['emails'] ) && is_array( $o['emails'] ) && $o['emails'] ? array_values( $o['emails'] ) : array( (string) get_option( 'admin_email' ) ),
			'digest'  => isset( $o['digest'] ) && in_array( $o['digest'], array( 'daily', 'weekly' ), true ) ? $o['digest'] : 'daily',
			'hour'    => isset( $o['hour'] ) ? min( 23, max( 0, (int) $o['hour'] ) ) : 9,
			'weekday' => isset( $o['weekday'] ) ? min( 7, max( 1, (int) $o['weekday'] ) ) : 1,
			'report'  => ! isset( $o['report'] ) || (bool) $o['report'],
			'day'     => isset( $o['day'] ) ? min( 28, max( 1, (int) $o['day'] ) ) : 1,
			'sent'    => isset( $o['sent'] ) && is_array( $o['sent'] ) ? $o['sent'] : array(),
		);
	}

	/**
	 * Recipients of an e-mail of the plugin: the admin address is replaced by the list from this tab; other
	 * addresses (the "Also send to" fields of the cards) stay.
	 *
	 * @param string[] $to Addresses the setting chose.
	 * @return string[]
	 */
	public static function recipients( array $to ) {
		$admin = strtolower( (string) get_option( 'admin_email' ) );
		$rest  = array_filter(
			$to,
			static function ( $email ) use ( $admin ) {
				return strtolower( (string) $email ) !== $admin;
			}
		);
		return array_values( array_unique( array_merge( self::get()['emails'], $rest ) ) );
	}

	/**
	 * Notes an e-mail in the log; a failure is kept for the Status tab warning.
	 *
	 * @param string[] $to      Recipients.
	 * @param string   $subject Subject.
	 * @param bool     $ok      Whether WordPress accepted it.
	 * @return void
	 */
	public static function log( array $to, $subject, $ok ) {
		$log   = (array) get_option( self::LOG, array() );
		$log[] = array(
			'time'    => time(),
			'to'      => implode( ', ', $to ),
			'subject' => (string) $subject,
			'ok'      => (bool) $ok,
		);
		$log   = array_values(
			array_filter(
				array_slice( $log, -50 ),
				static function ( $row ) {
					return isset( $row['time'] ) && $row['time'] > time() - 90 * DAY_IN_SECONDS;
				}
			)
		);
		update_option( self::LOG, $log, false );
		if ( $ok ) {
			delete_option( self::FAILED );
		} else {
			update_option(
				self::FAILED,
				array(
					'time'    => time(),
					'subject' => (string) $subject,
				),
				false
			);
		}
	}

	/**
	 * Hourly: digest and monthly report when their hour comes (WP-Cron may run late on a quiet site).
	 *
	 * @return void
	 */
	public static function tick() {
		$o    = self::get();
		$hour = (int) wp_date( 'G' );
		if ( $hour < $o['hour'] ) {
			return;
		}
		$today  = wp_date( 'Y-m-d' );
		$plugin = Plugin::instance();
		if ( ( 'daily' === $o['digest'] || (int) wp_date( 'N' ) === $o['weekday'] ) && self::claim( 'digest', $today ) ) {
			self::send_digest( $plugin );
		}
		if ( $o['report'] && (int) wp_date( 'j' ) >= $o['day'] && self::claim( 'report', wp_date( 'Y-m' ) ) ) {
			self::send_report( $plugin );
		}
	}

	/**
	 * Claims the send of a digest or report for a day or month: add_option() inserts a unique row, so of two cron
	 * runs at the same moment only one gets it. The previous period's row is removed.
	 *
	 * @param string $what   digest or report.
	 * @param string $period Day or month.
	 * @return bool Whether this run sends it.
	 */
	private static function claim( $what, $period ) {
		$name = 'helloadmin_guard_sent_' . $what;
		$last = get_option( $name, '' );
		if ( $last === $period ) {
			return false;
		}
		global $wpdb;
		if ( '' === $last ) {
			$done = add_option( $name, $period, '', false );
		} else {
			$done = 1 === (int) $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", $period, $name, $last ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- compare-and-swap.
			wp_cache_delete( $name, 'options' );
		}
		if ( $done ) {
			self::mark_sent( $what, $period );
		}
		return $done;
	}

	/**
	 * Remembers that a digest or report went out.
	 *
	 * @param string $what  digest or report.
	 * @param string $value Day or month.
	 * @return void
	 */
	private static function mark_sent( $what, $value ) {
		$o                  = get_option( self::OPTION, array() );
		$o                  = is_array( $o ) ? $o : array();
		$o['sent']          = isset( $o['sent'] ) && is_array( $o['sent'] ) ? $o['sent'] : array();
		$o['sent'][ $what ] = $value;
		update_option( self::OPTION, $o, false );
	}

	/**
	 * Digest: the monitors that need attention. Nothing to say, nothing is sent. Addressed to the admin address:
	 * Mail::send() replaces it with the list of this tab (recipients()), so every address gets it.
	 *
	 * @param Plugin $plugin Plugin.
	 * @return bool
	 */
	public static function send_digest( Plugin $plugin ) {
		$lines = array();
		foreach ( ( new Monitor( $plugin->settings(), $plugin->features() ) )->monitors() as $m ) {
			if ( in_array( $m['state'], array( 'alert', 'warn' ), true ) ) {
				$lines[] = '- ' . Mail::b( $m['name'] ) . ': ' . $m['line'];
			}
		}
		if ( ! $lines ) {
			return false;
		}
		array_unshift(
			$lines,
			/* translators: %s: site name and address. */
			sprintf( __( 'What needs attention on the site %s:', 'helloadmin-guard' ), Mail::site() ),
			''
		);
		$lines[] = '';
		$lines[] = Mail::link( __( 'Open Monitoring', 'helloadmin-guard' ), Admin_Page::url( 'monitoring' ) );
		return Mail::send( array( (string) get_option( 'admin_email' ) ), __( 'HelloAdmin Guard digest', 'helloadmin-guard' ), $lines, __( 'This e-mail was sent by the HelloAdmin Guard plugin.', 'helloadmin-guard' ) );
	}

	/**
	 * Monthly report: score, what is open.
	 *
	 * @param Plugin $plugin Plugin.
	 * @return bool
	 */
	public static function send_report( Plugin $plugin ) {
		$status = new Status( $plugin->settings(), $plugin->features() );
		$score  = ( new Score( $status, $plugin->features() ) )->total();
		$open   = array();
		foreach ( $plugin->features() as $id => $feature ) {
			if ( in_array( $status->of( $id ), array( 'open', 'broken' ), true ) ) {
				$open[] = '- ' . $feature->title();
			}
		}
		$lines = array(
			/* translators: 1: site name and address, 2: score 0-100. */
			sprintf( __( 'The site %1$s: security score %2$s of 100.', 'helloadmin-guard' ), Mail::site(), Mail::b( (string) $score ) ),
			'',
		);
		if ( $open ) {
			$lines[] = __( 'Not protected yet:', 'helloadmin-guard' );
			$lines   = array_merge( $lines, $open );
		} else {
			$lines[] = __( 'Every setting is closed. Keep it that way.', 'helloadmin-guard' );
		}
		$lines[] = '';
		$lines[] = Mail::link( __( 'Open the Status tab', 'helloadmin-guard' ), Admin_Page::url( 'status' ) );
		return Mail::send( array( (string) get_option( 'admin_email' ) ), __( 'HelloAdmin Guard monthly report', 'helloadmin-guard' ), $lines, __( 'This e-mail was sent by the HelloAdmin Guard plugin.', 'helloadmin-guard' ) );
	}

	/**
	 * Saves the form.
	 *
	 * @return void
	 */
	public static function save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do this.', 'helloadmin-guard' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::SAVE );
		$emails = array();
		$raw    = isset( $_POST['emails'] ) ? (array) wp_unslash( $_POST['emails'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized one by one below.
		foreach ( $raw as $email ) {
			$email = sanitize_email( (string) $email );
			if ( is_email( $email ) && count( $emails ) < Feature::MAX_EMAILS ) {
				$emails[] = $email;
			}
		}
		$old = get_option( self::OPTION, array() );
		$old = is_array( $old ) ? $old : array();
		update_option(
			self::OPTION,
			array(
				'emails'  => array_values( array_unique( $emails ) ),
				'digest'  => isset( $_POST['digest'] ) && 'weekly' === $_POST['digest'] ? 'weekly' : 'daily',
				'hour'    => isset( $_POST['hour'] ) ? min( 23, absint( $_POST['hour'] ) ) : 9,
				'weekday' => isset( $_POST['weekday'] ) ? min( 7, max( 1, absint( $_POST['weekday'] ) ) ) : 1,
				'report'  => ! empty( $_POST['report'] ),
				'day'     => isset( $_POST['day'] ) ? min( 28, max( 1, absint( $_POST['day'] ) ) ) : 1,
				'sent'    => isset( $old['sent'] ) ? $old['sent'] : array(),
			),
			false
		);
		wp_safe_redirect( Admin_Page::url( 'notifications', array( 'saved' => 1 ) ) );
		exit;
	}

	/**
	 * Fire drill: a test e-mail to every address.
	 *
	 * @return void
	 */
	public static function test() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do this.', 'helloadmin-guard' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::TEST );
		$ok = Mail::send(
			array( (string) get_option( 'admin_email' ) ),
			__( 'Fire drill: a test message', 'helloadmin-guard' ),
			array(
				/* translators: %s: site name and address. */
				sprintf( __( 'This is a test message from HelloAdmin Guard on the site %s. If you read it, alerts reach you.', 'helloadmin-guard' ), Mail::site() ),
			),
			__( 'This e-mail was sent by the HelloAdmin Guard plugin.', 'helloadmin-guard' )
		);
		if ( $ok ) {
			Achievements::earn( 'fire_drill' );
		}
		wp_safe_redirect( Admin_Page::url( 'notifications', array( 'drill' => $ok ? 'ok' : 'fail' ) ) );
		exit;
	}

	/**
	 * Warning for the Status tab when the last e-mail failed.
	 *
	 * @return void
	 */
	public static function render_failed() {
		$failed = get_option( self::FAILED );
		if ( ! is_array( $failed ) || empty( $failed['time'] ) ) {
			return;
		}
		printf(
			'<div class="hag2-warnb">%1$s<div><b>%2$s</b> %3$s</div><a class="button" href="%4$s">%5$s</a></div>',
			Status_Tab::shape( 'off' ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG.
			esc_html__( 'Notifications do not reach your e-mail.', 'helloadmin-guard' ),
			/* translators: %s: date and time. */
			esc_html( sprintf( __( 'The e-mail of %s could not be sent. Until e-mail works, you may miss a problem.', 'helloadmin-guard' ), Monitor::when( (int) $failed['time'] ) ) ),
			esc_url( Admin_Page::url( 'notifications' ) ),
			esc_html__( 'Check e-mail →', 'helloadmin-guard' )
		);
	}

	/**
	 * Renders the tab.
	 *
	 * @return void
	 */
	public static function render() {
		$o = self::get();
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- only shows the result of a checked form.
		if ( isset( $_GET['saved'] ) ) {
			wp_admin_notice( esc_html__( 'Settings saved.', 'helloadmin-guard' ), array( 'type' => 'success', 'dismissible' => true ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- short.
		}
		if ( isset( $_GET['drill'] ) ) {
			$ok = 'ok' === $_GET['drill'];
			wp_admin_notice( esc_html( $ok ? __( 'Fire drill sent. Check the inbox (and the spam folder) of every address.', 'helloadmin-guard' ) : __( 'The test e-mail could not be sent: the site cannot send e-mail. Set up SMTP or ask your hosting provider.', 'helloadmin-guard' ) ), array( 'type' => $ok ? 'success' : 'error', 'dismissible' => true ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- short.
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="hag2-notify">';
		echo '<input type="hidden" name="action" value="' . esc_attr( self::SAVE ) . '">';
		wp_nonce_field( self::SAVE );

		printf( '<section class="hag2-sec"><header><h3>%1$s</h3><span class="hag2-hint">%2$s</span></header><div class="hag2-pad">', esc_html__( 'Where to notify', 'helloadmin-guard' ), esc_html__( 'e-mail, up to 5 addresses; messengers come later', 'helloadmin-guard' ) );
		echo '<div class="hag2-mails">';
		for ( $i = 0; $i < Feature::MAX_EMAILS; $i++ ) {
			printf(
				'<input type="email" name="emails[]" value="%1$s" placeholder="%2$s" class="regular-text"%3$s>',
				esc_attr( isset( $o['emails'][ $i ] ) ? $o['emails'][ $i ] : '' ),
				esc_attr__( '+ add an address', 'helloadmin-guard' ),
				$i > count( $o['emails'] ) ? ' hidden' : ''
			);
		}
		echo '</div></div></section>';

		$days = array();
		for ( $d = 1; $d <= 7; $d++ ) {
			$days[ $d ] = wp_date( 'l', strtotime( "monday this week +{$d} days -1 day" ) );
		}
		printf( '<section class="hag2-sec"><header><h3>%1$s</h3><span class="hag2-hint">%2$s</span></header><div class="hag2-freq">', esc_html__( 'How often', 'helloadmin-guard' ), esc_html__( 'one message per problem – no repeats until you fix it', 'helloadmin-guard' ) );
		printf( '<div class="hag2-fq"><b>%1$s</b><p>%2$s</p><span class="hag2-fix">%3$s</span></div>', esc_html__( 'Important', 'helloadmin-guard' ), esc_html__( 'Admin, foreign file, attack, SSL', 'helloadmin-guard' ), esc_html__( 'at once, always', 'helloadmin-guard' ) );
		echo '<div class="hag2-fq"><b>' . esc_html__( 'Digest', 'helloadmin-guard' ) . '</b><p>' . esc_html__( 'Everything else in one message', 'helloadmin-guard' ) . '</p><div class="hag2-ctl">';
		echo '<select name="digest"><option value="daily"' . selected( $o['digest'], 'daily', false ) . '>' . esc_html__( 'daily', 'helloadmin-guard' ) . '</option><option value="weekly"' . selected( $o['digest'], 'weekly', false ) . '>' . esc_html__( 'weekly', 'helloadmin-guard' ) . '</option></select>';
		echo '<select name="weekday">';
		foreach ( $days as $n => $name ) {
			printf( '<option value="%d"%s>%s</option>', (int) $n, selected( $o['weekday'], $n, false ), esc_html( $name ) );
		}
		echo '</select><select name="hour">';
		for ( $h = 0; $h < 24; $h++ ) {
			printf( '<option value="%1$d"%2$s>%3$02d:00</option>', (int) $h, selected( $o['hour'], $h, false ), (int) $h );
		}
		echo '</select></div></div>';
		echo '<div class="hag2-fq"><b>' . esc_html__( 'Monthly report', 'helloadmin-guard' ) . '</b><p>' . esc_html__( 'Score, what is open, what happened', 'helloadmin-guard' ) . '</p><div class="hag2-ctl">';
		printf( '<label><input type="checkbox" name="report" value="1"%s> %s</label>', checked( $o['report'], true, false ), esc_html__( 'send', 'helloadmin-guard' ) );
		echo '<select name="day">';
		for ( $d = 1; $d <= 28; $d++ ) {
			/* translators: %d: day of the month. */
			printf( '<option value="%1$d"%2$s>%3$s</option>', (int) $d, selected( $o['day'], $d, false ), esc_html( sprintf( __( 'day %d', 'helloadmin-guard' ), $d ) ) );
		}
		echo '</select></div></div></div>';
		$cron_off = defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON;
		printf(
			'<div class="hag2-cron">%1$s<div><b>%2$s</b> %3$s</div><a class="button" href="%4$s">%5$s</a></div>',
			Status_Tab::shape( $cron_off ? 'on' : 'mid' ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG.
			esc_html( $cron_off ? __( 'System cron: working', 'helloadmin-guard' ) : __( 'The time is not exact: WP-Cron runs only when someone visits the site.', 'helloadmin-guard' ) ),
			esc_html( $cron_off ? '' : __( 'On a quiet site the digest may come hours late. A system cron fixes it.', 'helloadmin-guard' ) ),
			esc_url( Admin_Page::url( 'tips' ) . '#hag-tip-cron' ),
			esc_html__( 'How to set it up →', 'helloadmin-guard' )
		);
		echo '</section>';
		echo '<p class="hag2-save"><button type="submit" class="button button-primary">' . esc_html__( 'Save', 'helloadmin-guard' ) . '</button></p>';
		echo '</form>';

		printf(
			'<form method="post" action="%1$s" class="hag2-drill"><input type="hidden" name="action" value="%2$s">%3$s<span>%4$s</span><button type="submit" class="button">%5$s</button></form>',
			esc_url( admin_url( 'admin-post.php' ) ),
			esc_attr( self::TEST ),
			wp_nonce_field( self::TEST, '_wpnonce', true, false ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core nonce field markup.
			esc_html__( 'Check that alerts reach you: a test e-mail to every address.', 'helloadmin-guard' ),
			Icons::svg( 'bell', 14, 'currentColor' ) . ' ' . esc_html__( 'Fire drill', 'helloadmin-guard' ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG.
		);

		$log = array_reverse( (array) get_option( self::LOG, array() ) );
		printf( '<section class="hag2-sec"><header><h3>%1$s</h3><span class="hag2-hint">%2$s</span></header>', esc_html__( 'Recent notifications', 'helloadmin-guard' ), esc_html__( 'kept 90 days', 'helloadmin-guard' ) );
		if ( ! $log ) {
			echo '<p class="hag2-pad hag2-mut">' . esc_html__( 'No e-mails yet.', 'helloadmin-guard' ) . '</p>';
		} else {
			echo '<table class="hag2-log">';
			foreach ( array_slice( $log, 0, 20 ) as $row ) {
				printf(
					'<tr><td class="hag2-mut">%1$s</td><td>%2$s</td><td class="hag2-mut">%3$s</td><td class="%4$s">%5$s</td></tr>',
					esc_html( Monitor::when( (int) $row['time'] ) ),
					esc_html( (string) $row['subject'] ),
					esc_html( (string) $row['to'] ),
					$row['ok'] ? 'hag2-ok' : 'hag2-no',
					esc_html( $row['ok'] ? __( 'delivered to the mail server', 'helloadmin-guard' ) : __( 'not sent', 'helloadmin-guard' ) )
				);
			}
			echo '</table>';
		}
		echo '</section>';
	}
}
