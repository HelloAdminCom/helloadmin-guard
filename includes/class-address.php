<?php
/**
 * Keeps the plugin's e-mails going to the owner when somebody replaces the address they are sent to.
 *
 * @package HelloAdmin\Guard
 */

namespace HelloAdmin\Guard;

defined( 'ABSPATH' ) || exit;

/**
 * An intruder who wants no alerts to reach the owner changes the administration address first. So the plugin remembers
 * the confirmed addresses: while the current ones differ, every e-mail goes to both, until the change is confirmed on
 * the Notifications tab. Any change of the administration address or of the list on that tab is reported by e-mail to
 * the old and the new addresses, whoever made it: the owner's own account may be the one that was taken over.
 *
 * Works always, no setting turns it off. A change made straight in the database is found on the next page of the
 * admin area or by the hourly check. Both options are loaded with the page, so the comparison costs no query.
 */
class Address {

	/**
	 * Option with the confirmed addresses of the plugin's e-mails, comma-separated.
	 */
	const TRUSTED = 'helloadmin_guard_address';

	/**
	 * Option with the addresses seen last time (JSON, see state()): a change is reported once.
	 */
	const SEEN = 'helloadmin_guard_address_seen';

	/**
	 * Form action of the confirm button.
	 */
	const CONFIRM = 'helloadmin_guard_address_confirm';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function register() {
		add_action( 'admin_init', array( __CLASS__, 'on_load' ) );
		add_action( 'admin_post_' . self::CONFIRM, array( __CLASS__, 'confirm' ) );
		add_action( 'update_option_admin_email', array( __CLASS__, 'on_admin_email' ) );
		add_action( 'add_option_' . Notify::OPTION, array( __CLASS__, 'on_list' ), 10, 0 );
		add_action( 'update_option_' . Notify::OPTION, array( __CLASS__, 'on_list' ), 10, 1 );
	}

	/**
	 * A page of the admin area opens: finds a change made outside WordPress.
	 *
	 * @return void
	 */
	public static function on_load() {
		self::check();
	}

	/**
	 * The administration address was changed in WordPress.
	 *
	 * @param mixed $old Address before the change.
	 * @return void
	 */
	public static function on_admin_email( $old ) {
		self::remember( self::state( $old, self::saved() ) );
		self::queue();
	}

	/**
	 * The choices of the Notifications tab were changed in WordPress.
	 *
	 * @param mixed $old Choices before the change.
	 * @return void
	 */
	public static function on_list( $old = array() ) {
		self::remember( self::state( get_option( 'admin_email' ), self::saved( $old ) ) );
		self::queue();
	}

	/**
	 * Compares at the end of the request, when everything is saved.
	 *
	 * @return void
	 */
	private static function queue() {
		if ( ! has_action( 'shutdown', array( __CLASS__, 'check_now' ) ) ) {
			add_action( 'shutdown', array( __CLASS__, 'check_now' ) );
		}
	}

	/**
	 * Check after a change made in this request.
	 *
	 * @return void
	 */
	public static function check_now() {
		self::check( true );
	}

	/**
	 * Addresses saved on the Notifications tab, the valid ones.
	 *
	 * @param mixed $choices Stored choices, the current ones when null.
	 * @return string[]
	 */
	private static function saved( $choices = null ) {
		$choices = null === $choices ? get_option( Notify::OPTION, array() ) : $choices;
		return self::valid( is_array( $choices ) && isset( $choices['emails'] ) ? (array) $choices['emails'] : array() );
	}

	/**
	 * Valid addresses without repeats, in any letter case (the first spelling stays).
	 *
	 * @param array<int|string, mixed> $emails Addresses.
	 * @return string[]
	 */
	private static function valid( array $emails ) {
		$out = array();
		foreach ( $emails as $email ) {
			if ( is_string( $email ) && Feature::can_send_to( $email ) ) {
				$out += array( strtolower( $email ) => $email );
			}
		}
		return array_values( $out );
	}

	/**
	 * The administration address and the addresses the e-mails go to by the settings: the saved list, or the
	 * administration address when nothing is saved.
	 *
	 * @param mixed    $admin Administration address.
	 * @param string[] $saved Saved list.
	 * @return array{admin: string, to: string[]}
	 */
	private static function state( $admin, array $saved ) {
		$admin = is_string( $admin ) ? strtolower( $admin ) : '';
		return array(
			'admin' => $admin,
			'to'    => array_map( 'strtolower', $saved ? $saved : self::valid( array( $admin ) ) ),
		);
	}

	/**
	 * Addresses by the settings now, confirmed or not.
	 *
	 * @return string[]
	 */
	public static function current() {
		$saved = self::saved();
		return $saved ? $saved : self::valid( array( get_option( 'admin_email' ) ) );
	}

	/**
	 * Confirmed addresses.
	 *
	 * @return string[]
	 */
	private static function trusted() {
		return self::valid( explode( ',', (string) get_option( self::TRUSTED, '' ) ) );
	}

	/**
	 * Where the plugin's e-mails go: the addresses by the settings, and the confirmed ones while the two differ.
	 *
	 * @return string[]
	 */
	public static function all() {
		$now = self::current();
		$all = self::pending() ? self::valid( array_merge( self::trusted(), $now ) ) : $now;
		return $all ? $all : array( (string) get_option( 'admin_email' ) );
	}

	/**
	 * Whether the addresses were changed and nobody confirmed the change yet.
	 *
	 * @return bool
	 */
	public static function pending() {
		$trusted = self::trusted();
		return $trusted && ! self::same( $trusted, self::current() );
	}

	/**
	 * Whether two lists have the same addresses, in any order and letter case.
	 *
	 * @param string[] $one List.
	 * @param string[] $two List.
	 * @return bool
	 */
	public static function same( array $one, array $two ) {
		$one = array_map( 'strtolower', $one );
		$two = array_map( 'strtolower', $two );
		return ! array_diff( $one, $two ) && ! array_diff( $two, $one );
	}

	/**
	 * First run: remembers the addresses, so only later changes are reported.
	 *
	 * @param array{admin: string, to: string[]} $state Addresses to remember.
	 * @return void
	 */
	private static function remember( array $state ) {
		if ( ! self::trusted() && $state['to'] ) {
			update_option( self::TRUSTED, implode( ',', $state['to'] ), true );
		}
		if ( false === get_option( self::SEEN ) ) {
			add_option( self::SEEN, (string) wp_json_encode( $state ), '', true );
		}
	}

	/**
	 * Reports a change of the addresses, once.
	 *
	 * @param bool $here     Whether the change was made in this request.
	 * @param bool $accepted Whether the new addresses are being confirmed right now.
	 * @return bool Whether there was a change to report.
	 */
	public static function check( $here = false, $accepted = false ) {
		$now = self::state( get_option( 'admin_email' ), self::saved() );
		self::remember( $now );
		$stored = (string) get_option( self::SEEN, '' );
		$json   = (string) wp_json_encode( $now );
		if ( $stored === $json || ! Atomic::swap( self::SEEN, $stored, $json ) ) {
			return false; // Nothing changed, or a parallel request reports it.
		}
		$seen = json_decode( $stored, true );
		$seen = is_array( $seen ) ? $seen : array();
		$was  = self::state( isset( $seen['admin'] ) ? $seen['admin'] : '', self::valid( isset( $seen['to'] ) ? (array) $seen['to'] : array() ) );
		return self::report( $was, $now, $here, $accepted );
	}

	/**
	 * E-mail about the change, to the old and the new addresses.
	 *
	 * @param array{admin: string, to: string[]} $was      Addresses before.
	 * @param array{admin: string, to: string[]} $now      Addresses now.
	 * @param bool                               $here     Whether the change was made in this request.
	 * @param bool                               $accepted Whether the new addresses are being confirmed right now.
	 * @return bool Whether an e-mail was due.
	 */
	private static function report( array $was, array $now, $here, $accepted ) {
		$lines = array();
		$admin = $was['admin'] !== $now['admin'];
		// By the settings the list follows the administration address: then it is one change, not two.
		$list = ! self::same( $was['to'], $now['to'] ) && ! ( $admin && ! self::saved() && self::same( $was['to'], array( $was['admin'] ) ) );
		if ( ! $admin && ! $list ) {
			return false; // Only the order changed.
		}
		if ( $admin ) {
			/* translators: 1: site name and address, 2: old e-mail address, 3: new e-mail address. */
			$lines[] = sprintf( __( 'On the site %1$s, the administration e-mail address in "**Settings → General**" was changed: it was %2$s, now it is %3$s.', 'helloadmin-guard' ), Mail::site(), Mail::b( self::text( array( $was['admin'] ) ) ), Mail::b( self::text( array( $now['admin'] ) ) ) );
		}
		if ( $list ) {
			/* translators: 1: site name and address, 2: addresses before, 3: addresses now. */
			$lines[] = sprintf( __( 'On the site %1$s, the addresses for the e-mails of the HelloAdmin Guard plugin were changed: before %2$s, now %3$s.', 'helloadmin-guard' ), Mail::site(), Mail::b( self::text( $was['to'] ) ), Mail::b( self::text( $now['to'] ) ) );
		}
		$lines[] = self::pending() && ! $accepted
			/* translators: %s: e-mail addresses. */
			? sprintf( __( 'Until the change is confirmed on the **Notifications** tab, the plugin sends its e-mails to all these addresses: %s.', 'helloadmin-guard' ), Mail::b( self::text( self::all() ) ) )
			/* translators: %s: e-mail addresses. */
			: sprintf( __( 'The plugin sends its e-mails to: %s.', 'helloadmin-guard' ), Mail::b( self::text( self::current() ) ) );
		self::send(
			$admin ? __( 'The site e-mail address changed', 'helloadmin-guard' ) : __( 'The addresses for notifications changed', 'helloadmin-guard' ),
			$lines,
			array_merge( self::all(), $was['to'], array( $was['admin'], $now['admin'] ) ),
			$admin,
			$here
		);
		return true;
	}

	/**
	 * Sends the e-mail to exactly these addresses: who made the change and what to do if it was not the owner.
	 *
	 * @param string                                   $subject Subject.
	 * @param array<int, string|array<string, string>> $lines   What happened.
	 * @param string[]                                 $to      Addresses.
	 * @param bool                                     $admin   Whether the administration address was changed.
	 * @param bool                                     $here    Whether the change was made in this request.
	 * @return void
	 */
	private static function send( $subject, array $lines, array $to, $admin, $here ) {
		$user    = wp_get_current_user();
		$lines[] = '';
		if ( ! $here ) {
			$by = __( 'the plugin found it on a check – the change was made outside WordPress, for example straight in the database', 'helloadmin-guard' );
		} elseif ( $user->exists() ) {
			/* translators: %s: user name. */
			$by = sprintf( __( 'user %s', 'helloadmin-guard' ), Mail::b( $user->user_login ) );
		} else {
			$by = __( 'nobody logged in to WordPress (WP-CLI, a scheduled task or code)', 'helloadmin-guard' );
		}
		/* translators: %s: user name or a short explanation. */
		$lines[] = sprintf( __( '**Changed by:** %s', 'helloadmin-guard' ), $by );
		$ip      = $here && ! wp_doing_cron() && ! ( defined( 'WP_CLI' ) && WP_CLI ) ? Feature::visitor_ip() : '';
		if ( $ip ) {
			/* translators: %s: IP address. */
			$lines[] = sprintf( __( '**From IP address:** %s', 'helloadmin-guard' ), $ip );
		}
		$lines[] = '';
		$lines[] = $admin
			? __( '**If it was not you:** set your address back in "**Settings → General**", check the list of administrators and change their passwords.', 'helloadmin-guard' )
			: __( '**If it was not you:** set your addresses back on the **Notifications** tab, check the list of administrators and change their passwords.', 'helloadmin-guard' );
		$lines[] = '';
		if ( $admin ) {
			$lines[] = Mail::link( __( 'Settings → General', 'helloadmin-guard' ), admin_url( 'options-general.php' ) );
		}
		$lines[] = Mail::link( __( 'HeAd Guard → Notifications', 'helloadmin-guard' ), Admin_Page::url( 'notifications' ) );
		$lines[] = Mail::link( __( 'Users → Administrators', 'helloadmin-guard' ), admin_url( 'users.php?role=administrator' ) );
		Mail::send( self::valid( $to ), $subject, $lines, __( 'This e-mail was sent by the HelloAdmin Guard plugin.', 'helloadmin-guard' ), true );
	}

	/**
	 * Addresses for a sentence.
	 *
	 * @param string[] $emails Addresses.
	 * @return string
	 */
	private static function text( array $emails ) {
		$text = implode( ', ', array_filter( $emails ) );
		return '' === $text ? __( 'not set', 'helloadmin-guard' ) : $text;
	}

	/**
	 * An administrator saved the addresses on the tab or pressed the confirm button: takes the current addresses as
	 * confirmed. The ones that no longer get e-mails are told so, in one e-mail: about the change if it was made just
	 * now, about the confirmation otherwise.
	 *
	 * @return void
	 */
	public static function accept() {
		$now = self::current();
		if ( ! $now ) {
			return;
		}
		$all     = self::all();
		$pending = self::pending();
		$gone    = array_udiff( self::trusted(), $now, 'strcasecmp' );
		$told    = self::check( true, true );
		update_option( self::TRUSTED, strtolower( implode( ',', $now ) ), true );
		if ( $told || ! $pending ) {
			return;
		}
		/* translators: 1: site name and address, 2: e-mail addresses. */
		$lines = array( sprintf( __( 'On the site %1$s, the change of the addresses for the e-mails of the HelloAdmin Guard plugin was confirmed. Now they go to: %2$s.', 'helloadmin-guard' ), Mail::site(), Mail::b( self::text( $now ) ) ) );
		if ( $gone ) {
			/* translators: %s: e-mail addresses. */
			$lines[] = sprintf( __( 'This is the last e-mail of the plugin to: %s.', 'helloadmin-guard' ), Mail::b( self::text( $gone ) ) );
		}
		self::send( __( 'The change of addresses for notifications was confirmed', 'helloadmin-guard' ), $lines, $all, ! self::saved(), true );
	}

	/**
	 * The confirm button.
	 *
	 * @return void
	 */
	public static function confirm() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do this.', 'helloadmin-guard' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::CONFIRM );
		// Only the addresses this person saw on the page: they may have changed again since.
		$seen = isset( $_POST['to'] ) && is_string( $_POST['to'] ) ? sanitize_text_field( wp_unslash( $_POST['to'] ) ) : '';
		if ( self::pending() && self::same( explode( ',', $seen ), self::current() ) ) {
			self::accept();
		}
		wp_safe_redirect( Admin_Page::url( 'notifications' ) );
		exit;
	}

	/**
	 * Warning while a change is not confirmed, with the button that confirms it.
	 *
	 * @return void
	 */
	public static function render() {
		if ( ! self::pending() ) {
			return;
		}
		$now = self::current();
		printf(
			'<form method="post" action="%1$s" class="hag2-warnb"><input type="hidden" name="action" value="%2$s"><input type="hidden" name="to" value="%3$s">%4$s%5$s<div><b>%6$s</b> %7$s<br>%8$s</div>',
			esc_url( admin_url( 'admin-post.php' ) ),
			esc_attr( self::CONFIRM ),
			esc_attr( implode( ',', $now ) ),
			wp_nonce_field( self::CONFIRM, '_wpnonce', true, false ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core nonce field markup.
			Status_Tab::shape( 'off' ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG.
			esc_html__( 'The address for the e-mails of the plugin was changed.', 'helloadmin-guard' ),
			/* translators: 1: addresses before, 2: addresses now. */
			esc_html( sprintf( __( 'Before: %1$s. Now: %2$s. Until the change is confirmed, e-mails are sent to all of them.', 'helloadmin-guard' ), self::text( self::trusted() ), self::text( $now ) ) ),
			Setting_Panel::menu_links( esc_html( self::saved() ? __( 'If it was not you, set your addresses back in the field on the Notifications tab and check the list of administrators.', 'helloadmin-guard' ) : __( 'If it was not you, set your address back in Settings → General and check the list of administrators.', 'helloadmin-guard' ) ) ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped here, the link inside.
		);
		if ( $now ) {
			echo '<button type="submit" class="button">' . esc_html__( 'Confirm the change', 'helloadmin-guard' ) . '</button>';
		}
		echo '</form>';
	}
}
