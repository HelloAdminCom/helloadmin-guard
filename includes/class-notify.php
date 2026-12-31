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
 * the delivery result, and a warning on the Status tab when an e-mail could not be sent.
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
	 * Option with the problems the last digest reported (keys of Monitor::problems()).
	 */
	const REPORTED = 'helloadmin_guard_digest_reported';

	/**
	 * Hourly WP-Cron hook: sends the digest and the report when their time comes.
	 */
	const CRON = 'helloadmin_guard_digest';

	/**
	 * Transient with the addresses the last Save refused, plus the user ID.
	 */
	const REFUSED = 'helloadmin_guard_notify_refused_';

	/**
	 * Day of the monthly report that means the last day of any month.
	 */
	const LAST_DAY = 32;

	/**
	 * For how many days a report missed on a quiet site is still sent.
	 */
	const LATE = 7;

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
	 * @return array{emails: string[], digest: string, digest_on: bool, hour: int, weekday: int, report: bool, day: int}
	 */
	public static function get() {
		$o = get_option( self::OPTION, array() );
		$o = is_array( $o ) ? $o : array();
		return array(
			'emails'    => Address::all(),
			'digest'    => isset( $o['digest'] ) && in_array( $o['digest'], array( 'daily', 'weekly' ), true ) ? $o['digest'] : 'daily',
			'digest_on' => ! isset( $o['digest_on'] ) || (bool) $o['digest_on'],
			'hour'      => isset( $o['hour'] ) ? min( 23, max( 0, (int) $o['hour'] ) ) : 9,
			'weekday'   => isset( $o['weekday'] ) ? min( 7, max( 1, (int) $o['weekday'] ) ) : 1,
			'report'    => ! isset( $o['report'] ) || (bool) $o['report'],
			'day'       => isset( $o['day'] ) ? min( self::LAST_DAY, max( 1, (int) $o['day'] ) ) : 1,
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
		return self::unique( array_merge( self::get()['emails'], $rest ) );
	}

	/**
	 * Addresses without repeats, in any letter case (the first spelling stays).
	 *
	 * @param string[] $emails Addresses.
	 * @return string[]
	 */
	private static function unique( array $emails ) {
		$out = array();
		foreach ( $emails as $email ) {
			$out += array( strtolower( (string) $email ) => (string) $email );
		}
		return array_values( $out );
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
		Address::check();
		$o    = self::get();
		$hour = (int) wp_date( 'G' );
		if ( $hour < $o['hour'] ) {
			return;
		}
		$today  = wp_date( 'Y-m-d' );
		$plugin = Plugin::instance();
		if ( $o['digest_on'] && ( 'daily' === $o['digest'] || (int) wp_date( 'N' ) === $o['weekday'] ) && self::claim( 'digest', $today ) && ! self::send_digest( $plugin ) ) {
			self::failed( 'digest', $today );
		}
		$month = $o['report'] ? self::report_month( current_datetime(), $o['day'], (string) Atomic::read( 'helloadmin_guard_sent_report' ) ) : '';
		if ( '' !== $month && self::claim( 'report', $month ) && ! self::send_report( $plugin ) ) {
			self::failed( 'report', $month );
		}
	}

	/**
	 * Month whose report is due now. A month without the chosen day (31 in April, 30 in February) gets it on its last
	 * day. After the last days of a month nobody may visit the site until the next one: then the report of the month
	 * before is still sent for a few days, if an earlier one was sent already.
	 *
	 * @param \DateTimeImmutable $now  Now, in the time zone of the site.
	 * @param int                $day  Chosen day, LAST_DAY for the last one.
	 * @param string             $sent Record of the last report, see claim().
	 * @return string Year and month, empty when nothing is due.
	 */
	public static function report_month( \DateTimeImmutable $now, $day, $sent ) {
		if ( (int) $now->format( 'j' ) >= min( $day, (int) $now->format( 't' ) ) ) {
			return $now->format( 'Y-m' );
		}
		$before = $now->modify( 'last day of previous month' );
		$late   = (int) $before->format( 't' ) - min( $day, (int) $before->format( 't' ) ) + (int) $now->format( 'j' );
		$last   = explode( '|', $sent )[0];
		return $late <= self::LATE && '' !== $last && $last <= $before->format( 'Y-m' ) ? $before->format( 'Y-m' ) : '';
	}

	/**
	 * How many times a day an e-mail that WordPress could not send is tried (once an hour).
	 */
	const TRIES = 3;

	/**
	 * Claims the send of a digest or report for a day or month: the row changes for one of two cron runs at the same
	 * moment only. The row itself is the record: the period = sent (or being sent); "period|day|tries" = not sent,
	 * see failed(). It is a row of its own: a write into the settings option could undo a Save made at the same moment.
	 *
	 * @param string $what   digest or report.
	 * @param string $period Day or month.
	 * @return bool Whether this run sends it.
	 */
	private static function claim( $what, $period ) {
		$option = 'helloadmin_guard_sent_' . $what;
		$old    = Atomic::read( $option );
		if ( null === $old ) {
			return Atomic::insert( $option, $period );
		}
		if ( $old === $period ) {
			return false;
		}
		$failed = explode( '|', $old );
		if ( 3 === count( $failed ) && $period === $failed[0] && wp_date( 'Y-m-d' ) === $failed[1] && (int) $failed[2] >= self::TRIES ) {
			return false; // Enough for today: the report tries again tomorrow.
		}
		// Counted as sent before the send, with the failed tries kept aside: a run that dies on the way does not
		// repeat the e-mail.
		self::$tries[ $what ] = 3 === count( $failed ) && $period === $failed[0] && wp_date( 'Y-m-d' ) === $failed[1] ? (int) $failed[2] : 0;
		return Atomic::swap( $option, $old, $period );
	}

	/**
	 * Failed tries of today before this run, by digest or report.
	 *
	 * @var array<string, int>
	 */
	private static $tries = array();

	/**
	 * WordPress could not send it: the claim is given back, so the next hourly run tries again.
	 *
	 * @param string $what   digest or report.
	 * @param string $period Day or month it was claimed for.
	 * @return void
	 */
	private static function failed( $what, $period ) {
		$tries = ( isset( self::$tries[ $what ] ) ? self::$tries[ $what ] : 0 ) + 1;
		Atomic::swap( 'helloadmin_guard_sent_' . $what, $period, $period . '|' . wp_date( 'Y-m-d' ) . '|' . $tries );
	}

	/**
	 * Digest: the monitors that need attention. Sent only when there is a problem the last digest did not have: the
	 * same open list does not come every day. A fixed problem is forgotten, so it is reported again if it comes back.
	 * Addressed to the admin address:
	 * Mail::send() replaces it with the list of this tab (recipients()), so every address gets it.
	 *
	 * @param Plugin $plugin Plugin.
	 * @return bool False only when there was something to send and WordPress could not send it.
	 */
	public static function send_digest( Plugin $plugin ) {
		$lines    = array();
		$monitor  = new Monitor( $plugin->settings(), $plugin->features() );
		$monitors = $monitor->monitors();
		$problems = $monitor->problems( $monitors );
		if ( ! array_diff( $problems, (array) get_option( self::REPORTED, array() ) ) ) {
			update_option( self::REPORTED, $problems, false );
			return true;
		}
		foreach ( $monitors as $m ) {
			if ( in_array( $m['state'], array( 'alert', 'warn' ), true ) ) {
				$lines[] = '- ' . Mail::b( $m['name'] ) . ': ' . $m['line'];
			}
		}
		array_unshift(
			$lines,
			/* translators: %s: site name and address. */
			sprintf( __( 'What needs attention on the site %s:', 'helloadmin-guard' ), Mail::site() ),
			''
		);
		$lines[] = '';
		$lines[] = Mail::link( __( 'Open Monitoring', 'helloadmin-guard' ), Admin_Page::url( 'monitoring' ) );
		$sent    = Mail::send( array( (string) get_option( 'admin_email' ) ), __( 'HelloAdmin Guard digest', 'helloadmin-guard' ), $lines, __( 'This e-mail was sent by the HelloAdmin Guard plugin.', 'helloadmin-guard' ) );
		if ( $sent ) {
			update_option( self::REPORTED, $problems, false );
		}
		return $sent;
	}

	/**
	 * Monthly report: score, what is open, what happened in the last 30 days.
	 *
	 * @param Plugin $plugin Plugin.
	 * @return bool
	 */
	public static function send_report( Plugin $plugin ) {
		$status = new Status( $plugin->settings(), $plugin->features() );
		// Without fresh results the score would be too low and the open gaps would be missing.
		if ( null === Status::cached() ) {
			$status->run();
		}
		$score = ( new Score( $status, $plugin->features() ) )->total();
		$open  = array();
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
		$month   = ( new Monitor( $plugin->settings(), $plugin->features() ) )->month();
		$lines[] = '';
		$lines[] = __( 'In the last 30 days:', 'helloadmin-guard' );
		foreach ( $month ? $month : array( __( 'Nothing found', 'helloadmin-guard' ) ) as $line ) {
			$lines[] = '- ' . $line;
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
		$raw   = isset( $_POST['emails'] ) && is_string( $_POST['emails'] ) ? wp_unslash( $_POST['emails'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- split_emails() keeps only valid addresses.
		$split = Feature::split_emails( $raw );
		$typed = array_merge( $split['good'], $split['over'] );
		$saved = get_option( self::OPTION, array() );
		$saved = is_array( $saved ) && isset( $saved['emails'] ) ? (array) $saved['emails'] : array();
		// An untouched field changes nothing: it shows the administration address too, and saving that address would
		// cut the link with "Settings → General". Nor does it confirm a change made by somebody else.
		$same = $typed && Address::same( $typed, Address::all() );
		if ( $same ) {
			$split['over'] = array();
		} else {
			$saved = Address::same( $typed, array( (string) get_option( 'admin_email' ) ) ) ? array() : $split['good'];
		}
		update_option(
			self::OPTION,
			array(
				'emails'    => $saved,
				'digest'    => isset( $_POST['digest'] ) && 'weekly' === $_POST['digest'] ? 'weekly' : 'daily',
				'digest_on' => ! empty( $_POST['digest_on'] ),
				'hour'      => isset( $_POST['hour'] ) ? min( 23, absint( $_POST['hour'] ) ) : 9,
				'weekday'   => isset( $_POST['weekday'] ) ? min( 7, max( 1, absint( $_POST['weekday'] ) ) ) : 1,
				'report'    => ! empty( $_POST['report'] ),
				'day'       => isset( $_POST['day'] ) ? min( self::LAST_DAY, max( 1, absint( $_POST['day'] ) ) ) : 1,
			),
			false
		);
		if ( ! $same ) {
			Address::accept();
		}
		$option = get_option( Settings::OPTION, array() );
		$option = is_array( $option ) ? $option : array();
		$count  = ! empty( $_POST['menu_count'] );
		if ( Plugin::instance()->settings()->menu_count() !== $count ) {
			$option['prefs'] = array( 'menu_count' => $count );
			update_option( Settings::OPTION, $option );
		}
		if ( $split['bad'] || $split['over'] ) {
			set_transient( self::REFUSED . get_current_user_id(), $split, MINUTE_IN_SECONDS );
		}
		wp_safe_redirect( Admin_Page::url( 'notifications', array( 'saved' => 1 ) ) );
		exit;
	}

	/**
	 * A test e-mail to the chosen addresses.
	 *
	 * @return void
	 */
	public static function test() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do this.', 'helloadmin-guard' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::TEST );
		$emails = self::get()['emails'];
		$to     = isset( $_POST['to'] ) && is_array( $_POST['to'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['to'] ) ) : array();
		$to     = array_values( array_intersect( $emails, $to ) );
		$other  = isset( $_POST['other'] ) && is_string( $_POST['other'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['other'] ) ) ) : '';
		if ( '' !== $other ) {
			if ( ! Feature::can_send_to( $other ) ) {
				wp_safe_redirect( Admin_Page::url( 'notifications', array( 'drill' => 'bad' ) ) );
				exit;
			}
			$to[] = $other;
		} elseif ( 1 === count( $emails ) ) {
			$to = $emails; // Nothing to choose from.
		}
		if ( ! $to ) {
			wp_safe_redirect( Admin_Page::url( 'notifications', array( 'drill' => 'none' ) ) );
			exit;
		}
		$ok = Mail::send(
			self::unique( $to ),
			__( 'Test message', 'helloadmin-guard' ),
			array(
				/* translators: %s: site name and address. */
				sprintf( __( 'This is a test message from HelloAdmin Guard on the site %s. If you read it, e-mails from the site reach this address. You do not need to do anything.', 'helloadmin-guard' ), Mail::site() ),
				'',
				/* translators: %s: user name. */
				sprintf( __( '**Test started by:** %s', 'helloadmin-guard' ), Mail::b( wp_get_current_user()->user_login ) ),
			),
			__( 'This e-mail was sent by the HelloAdmin Guard plugin.', 'helloadmin-guard' ),
			true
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
		Address::render();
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
	 * Says which addresses the last Save did not take, and why. Shown once.
	 *
	 * @return void
	 */
	private static function render_refused() {
		$split = get_transient( self::REFUSED . get_current_user_id() );
		if ( ! is_array( $split ) ) {
			return;
		}
		delete_transient( self::REFUSED . get_current_user_id() );
		$title = __( 'Where to notify', 'helloadmin-guard' );
		if ( ! empty( $split['bad'] ) ) {
			/* translators: 1: setting title, 2: what was entered and refused, comma-separated. */
			wp_admin_notice( esc_html( sprintf( __( 'Settings saved, but in "%1$s" these are not e-mail addresses and were not saved: %2$s. Separate the addresses with commas.', 'helloadmin-guard' ), $title, implode( ', ', (array) $split['bad'] ) ) ), array( 'type' => 'warning' ) );
		}
		if ( ! empty( $split['over'] ) ) {
			/* translators: 1: setting title, 2: the most addresses, 3: addresses not saved, comma-separated. */
			wp_admin_notice( esc_html( sprintf( __( 'Settings saved, but "%1$s" keeps up to %2$d addresses. Not saved: %3$s.', 'helloadmin-guard' ), $title, Feature::MAX_EMAILS, implode( ', ', (array) $split['over'] ) ) ), array( 'type' => 'warning' ) );
		}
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
		self::render_refused();
		if ( isset( $_GET['drill'] ) ) {
			$results = array(
				'ok'   => array( 'success', __( 'Test message sent. Check the inbox and the spam folder.', 'helloadmin-guard' ) ),
				'fail' => array( 'error', __( 'The test e-mail could not be sent: the site cannot send e-mail. Set up SMTP or ask your hosting provider.', 'helloadmin-guard' ) ),
				'none' => array( 'warning', __( 'Nothing was sent: choose an address or enter another one.', 'helloadmin-guard' ) ),
				'bad'  => array( 'warning', __( 'Nothing was sent: this is not an e-mail address.', 'helloadmin-guard' ) ),
			);
			$drill   = is_string( $_GET['drill'] ) ? sanitize_key( $_GET['drill'] ) : '';
			$result  = isset( $results[ $drill ] ) ? $results[ $drill ] : $results['fail'];
			wp_admin_notice( esc_html( $result[1] ), array( 'type' => $result[0], 'dismissible' => true ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- short.
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		Address::render();
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="hag2-notify" id="hag-notify-form">';
		echo '<input type="hidden" name="action" value="' . esc_attr( self::SAVE ) . '">';
		wp_nonce_field( self::SAVE );

		// One form for the three blocks: each has its own button, any of them saves all.
		$save = '<button type="submit" class="button button-primary">' . esc_html__( 'Save', 'helloadmin-guard' ) . '</button>';
		printf(
			'<section class="hag2-sec"><header><h3>%1$s</h3><span class="hag2-hint">%2$s</span></header><div class="hag2-pad"><div class="hag2-mails"><input type="text" name="emails" maxlength="1400" value="%3$s" aria-label="%4$s" aria-describedby="hag-notify-help">%5$s</div><p class="description" id="hag-notify-help">%6$s</p></div></section>',
			esc_html__( 'Where to notify', 'helloadmin-guard' ),
			/* translators: %d: the most addresses. */
			esc_html( sprintf( __( 'up to %d addresses, separated by commas', 'helloadmin-guard' ), Feature::MAX_EMAILS ) ),
			esc_attr( implode( ', ', $o['emails'] ) . ( count( $o['emails'] ) < Feature::MAX_EMAILS ? ', ' : '' ) ),
			esc_attr__( 'E-mail addresses for notifications', 'helloadmin-guard' ),
			$save, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
			esc_html__( 'All e-mails of the plugin go to these addresses. By default it is the administration address from Settings → General. If the address changes, e-mails are also sent to the previous one until you confirm the new one.', 'helloadmin-guard' )
		);

		global $wp_locale;
		$days = array();
		for ( $d = 1; $d <= 7; $d++ ) {
			$days[ $d ] = $wp_locale->get_weekday( $d % 7 ); // WordPress counts from 0 = Sunday.
		}
		printf( '<section class="hag2-sec"><header><h3>%1$s</h3><span class="hag2-hint">%2$s</span></header><div class="hag2-freq">', esc_html__( 'How often', 'helloadmin-guard' ), esc_html__( 'one message per problem – no repeats until you fix it', 'helloadmin-guard' ) );
		printf( '<div class="hag2-fq"><b>%1$s</b><p>%2$s</p><span class="hag2-fix">%3$s</span></div>', esc_html__( 'Important', 'helloadmin-guard' ), esc_html__( 'A new administrator, a file changed by someone else, an attack on the login, a problem with the SSL certificate', 'helloadmin-guard' ), esc_html__( 'at once, always', 'helloadmin-guard' ) );
		echo '<div class="hag2-fq"><b>' . esc_html__( 'Digest', 'helloadmin-guard' ) . '</b><p>' . esc_html__( 'Everything else in one message', 'helloadmin-guard' ) . '</p><div class="hag2-ctl">';
		printf( '<label><input type="checkbox" name="digest_on" value="1"%s> %s</label>', checked( $o['digest_on'], true, false ), esc_html__( 'send', 'helloadmin-guard' ) );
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
		for ( $d = 1; $d <= 31; $d++ ) {
			/* translators: %d: day of the month. */
			printf( '<option value="%1$d"%2$s>%3$s</option>', (int) $d, selected( $o['day'], $d, false ), esc_html( sprintf( __( 'day %d', 'helloadmin-guard' ), $d ) ) );
		}
		printf( '<option value="%1$d"%2$s>%3$s</option>', (int) self::LAST_DAY, selected( $o['day'], self::LAST_DAY, false ), esc_html__( 'last day of the month', 'helloadmin-guard' ) );
		echo '</select></div><p class="hag2-fq-note">' . esc_html__( 'If a month has no such day, the report is sent on its last day. The hour is the same as for the digest.', 'helloadmin-guard' ) . '</p></div></div>';
		$cron_off = defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON;
		printf(
			'<div class="hag2-cron">%1$s<div><b>%2$s</b> %3$s</div><a class="button" href="%4$s">%5$s</a></div>',
			Status_Tab::shape( $cron_off ? 'on' : 'mid' ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG.
			esc_html( $cron_off ? __( 'System cron: working', 'helloadmin-guard' ) : __( 'Notifications are not sent at an exact time: WP-Cron runs only when someone visits the site.', 'helloadmin-guard' ) ),
			esc_html( $cron_off ? '' : __( 'On a quiet site the digest may come hours late. A system cron fixes it.', 'helloadmin-guard' ) ),
			esc_url( Admin_Page::url( 'tips' ) . '#hag-tip-cron' ),
			esc_html__( 'How to set it up →', 'helloadmin-guard' )
		);
		echo '<p class="hag2-notify-save">' . $save . '</p></section>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
		echo '</form>';

		self::render_test( $o['emails'] );
		self::render_log();
		// Not about e-mail, so last. Part of the form above by its id.
		printf( '<section class="hag2-sec"><header><h3>%1$s</h3></header><div class="hag2-pad hag2-notify-menu"><label><input type="checkbox" name="menu_count" form="hag-notify-form" value="1"%2$s> %3$s</label>%4$s</div></section>', esc_html__( 'In the admin menu', 'helloadmin-guard' ), checked( Plugin::instance()->settings()->menu_count(), true, false ), esc_html__( 'Show the number of open gaps next to HeAd Guard', 'helloadmin-guard' ), str_replace( '<button ', '<button form="hag-notify-form" ', $save ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
	}

	/**
	 * The test section: which addresses get the test e-mail. With one saved address there is nothing to choose.
	 *
	 * @param string[] $emails Addresses of the plugin's e-mails.
	 * @return void
	 */
	private static function render_test( array $emails ) {
		printf(
			'<form method="post" action="%1$s" class="hag2-test"><input type="hidden" name="action" value="%2$s">%3$s<section class="hag2-sec"><header><h3>%4$s</h3></header><div class="hag2-pad"><p>%5$s</p><div class="hag2-test-to">',
			esc_url( admin_url( 'admin-post.php' ) ),
			esc_attr( self::TEST ),
			wp_nonce_field( self::TEST, '_wpnonce', true, false ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core nonce field markup.
			esc_html__( 'Test the notifications', 'helloadmin-guard' ),
			esc_html(
				count( $emails ) > 1
					? __( 'Choose who gets a test e-mail, and check that it has arrived.', 'helloadmin-guard' )
					/* translators: %s: e-mail address. */
					: sprintf( __( 'A test e-mail is sent to %s. To test another address, enter it in the field.', 'helloadmin-guard' ), $emails[0] )
			)
		);
		if ( count( $emails ) > 1 ) {
			$mine = strtolower( wp_get_current_user()->user_email );
			foreach ( $emails as $email ) {
				printf( '<label title="%1$s"><input type="checkbox" name="to[]" value="%1$s"%2$s> %3$s</label>', esc_attr( $email ), checked( strtolower( $email ), $mine, false ), esc_html( Feature::brief( $email, 34 ) ) );
			}
		}
		printf(
			'<input type="email" name="other" maxlength="254" placeholder="%1$s" aria-label="%1$s"><button type="submit" class="button button-primary">%2$s</button></div></div></section></form>',
			esc_attr__( 'Another address', 'helloadmin-guard' ),
			esc_html__( 'Test', 'helloadmin-guard' )
		);
	}

	/**
	 * Rows of the log shown at first; the rest open with the button or when the filter is used.
	 */
	const LOG_ROWS = 20;

	/**
	 * The log of sent e-mails, with a filter.
	 *
	 * @return void
	 */
	private static function render_log() {
		$log = array_reverse( (array) get_option( self::LOG, array() ) );
		printf( '<section class="hag2-sec hag2-logs"><header><h3>%1$s</h3><span class="hag2-hint">%2$s</span></header>', esc_html__( 'Recent notifications', 'helloadmin-guard' ), esc_html__( 'the last 50, kept 90 days', 'helloadmin-guard' ) );
		if ( ! $log ) {
			echo '<p class="hag2-pad hag2-mut">' . esc_html__( 'No e-mails yet.', 'helloadmin-guard' ) . '</p></section>';
			return;
		}
		$yes = __( 'sent', 'helloadmin-guard' );
		$no  = __( 'not sent', 'helloadmin-guard' );
		// The filter works in the browser: without JavaScript it stays hidden and every row is shown.
		printf(
			'<div class="hag2-pad hag2-log-tool" hidden><label class="hag2-search">%1$s<input type="search" placeholder="%2$s" aria-label="%2$s"></label><select aria-label="%3$s"><option value="">%4$s</option><option value="1">%5$s</option><option value="0">%6$s</option></select></div>',
			Icons::svg( 'search', 15, '#8c8f94' ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG.
			esc_attr__( 'Subject or address', 'helloadmin-guard' ),
			esc_attr__( 'Sending status', 'helloadmin-guard' ),
			esc_html__( 'Any status', 'helloadmin-guard' ),
			esc_html( $yes ),
			esc_html( $no )
		);
		printf(
			'<table class="hag2-log" data-rows="%1$d"><thead><tr><th scope="col">%2$s</th><th scope="col">%3$s</th><th scope="col">%4$s</th><th scope="col">%5$s</th></tr></thead><tbody>',
			(int) self::LOG_ROWS,
			esc_html__( 'Date', 'helloadmin-guard' ),
			esc_html__( 'E-mail subject', 'helloadmin-guard' ),
			esc_html__( 'Recipients', 'helloadmin-guard' ),
			esc_html__( 'Sending status', 'helloadmin-guard' )
		);
		foreach ( $log as $row ) {
			$to = array_values( array_filter( explode( ', ', (string) $row['to'] ) ) );
			// The more addresses, the shorter each one, so they stay in one line; all of them in full in the tooltip.
			$max   = count( $to ) < 2 ? 34 : ( count( $to ) < 3 ? 26 : ( count( $to ) < 5 ? 15 : 13 ) );
			$short = array();
			foreach ( $to as $email ) {
				$short[] = Feature::brief( $email, $max );
			}
			$text = implode( ', ', $short );
			$cut  = implode( ', ', $to ) !== $text;
			printf(
				'<tr data-ok="%1$d" data-text="%2$s"><td class="hag2-mut">%3$s</td><td>%4$s</td><td class="hag2-mut hag2-log-to"><span%5$s>%6$s</span></td><td class="%7$s">%8$s</td></tr>',
				$row['ok'] ? 1 : 0,
				esc_attr( mb_strtolower( $row['subject'] . ' ' . $row['to'] ) ),
				esc_html( Monitor::when( (int) $row['time'] ) ),
				esc_html( (string) $row['subject'] ),
				$cut ? ' tabindex="0" data-tip="' . esc_attr( implode( "\n", $to ) ) . '" aria-label="' . esc_attr( implode( ', ', $to ) ) . '"' : '', // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped here.
				esc_html( $text ),
				$row['ok'] ? 'hag2-ok' : 'hag2-no',
				esc_html( $row['ok'] ? $yes : $no )
			);
		}
		printf(
			'</tbody></table><p class="hag2-pad hag2-mut hag2-log-none" hidden>%1$s</p><p class="hag2-pad hag2-log-more" hidden><button type="button" class="button">%2$s</button></p></section>',
			esc_html__( 'Nothing found', 'helloadmin-guard' ),
			/* translators: %d: number of e-mails. */
			esc_html( sprintf( __( 'Show all (%d)', 'helloadmin-guard' ), count( $log ) ) )
		);
	}
}
