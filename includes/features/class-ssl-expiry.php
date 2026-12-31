<?php
/**
 * Setting: e-mail before the SSL certificate of the site expires.
 *
 * @package HelloAdmin\Guard
 */

namespace HelloAdmin\Guard\Features;

use HelloAdmin\Guard\Atomic;
use HelloAdmin\Guard\Feature;
use HelloAdmin\Guard\Mail;
use HelloAdmin\Guard\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Connects to the site's own address over HTTPS, the way a visitor's browser does, and reads the certificate it
 * gets: the addresses it covers, who issued it and when it ends. No outside service: the site asks itself, so behind
 * Cloudflare or another proxy it sees the certificate visitors see.
 *
 * Automatic renewal (Let's Encrypt, cPanel AutoSSL) fails quietly more often than it seems: a domain left in the
 * excluded list of the hosting panel, a DNS change, a failed domain check. Then the site shows a browser warning
 * on the day the certificate ends, and so does the mail server when it shares the certificate.
 *
 * E-mails: 14, 7, 3 and 1 day before the end, and when the certificate has ended, does not cover the site address
 * or is not trusted. Each one once per certificate. A failed connection (a server that cannot reach itself, a
 * local copy) is shown on the card only: it says nothing about what visitors see.
 */
class Ssl_Expiry extends Feature {

	/**
	 * Option with the last result (see read()).
	 */
	const RESULT_OPTION = 'helloadmin_guard_ssl_result';

	/**
	 * WP-Cron event of the check: it runs in a background request, so a slow or blocked connection never holds a
	 * visitor's page.
	 */
	const CRON_HOOK = 'helloadmin_guard_check_ssl';

	/**
	 * Option that marks a check in progress (two requests at the same moment connect and e-mail once).
	 */
	const LOCK_OPTION = 'helloadmin_guard_ssl_lock';

	/**
	 * Option with the e-mails already sent: "<end time>|<state or days>" => time.
	 */
	const SENT_OPTION = 'helloadmin_guard_ssl_sent';

	/**
	 * Days before the end that get an e-mail.
	 */
	const DAYS = array( 14, 7, 3, 1 );

	/**
	 * Hours after which a reading is old: WP-Cron runs the check twice a day; an admin page catches up when WP-Cron
	 * has not run for twice that long.
	 */
	const EVERY = 11;

	/**
	 * Seconds to wait for the connection.
	 */
	const TIMEOUT = 5;

	/**
	 * {@inheritDoc}
	 */
	public function id() {
		return 'ssl_expiry';
	}

	/**
	 * {@inheritDoc}
	 */
	public function title() {
		return __( 'E-mail me before the SSL certificate expires', 'helloadmin-guard' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function what() {
		return __( 'Twice a day the site connects to its own address over HTTPS, the way a visitor\'s browser does, and checks the SSL certificate. No outside services are used. <br>When a certificate expires, browsers show visitors a security warning instead of the site. So the plugin sends reminders to the addresses entered here in advance: 14, 7, 3 and 1 day before it expires. If the certificate has already expired, does not cover the site address or is not trusted by browsers, the plugin sends an e-mail right after the check. <br>Automatic renewal (Let\'s Encrypt, AutoSSL in cPanel) sometimes stops working unnoticed: the domain got into the excluded list at the hosting provider, the DNS changed, or the domain check failed.', 'helloadmin-guard' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function may_break() {
		return __( 'Nothing stops working: the plugin only reads the certificate, it does not renew or change it. Renew it in the hosting panel (SSL/TLS Status → Run AutoSSL in cPanel) or ask your hosting provider.', 'helloadmin-guard' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function undo() {
		return __( 'Turn this off.', 'helloadmin-guard' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function group() {
		return 'headers';
	}

	/**
	 * Sends e-mails, nothing to check from outside.
	 *
	 * @return bool
	 */
	public function is_alert() {
		return true;
	}

	/**
	 * Risk while off: an ended certificate stops the site for every visitor.
	 *
	 * @return string
	 */
	public function risk() {
		return 'medium';
	}

	/**
	 * Place on the tab: right before the other alerts.
	 *
	 * @return int
	 */
	public function priority() {
		return 44;
	}

	/**
	 * The certificate found last time, and an extra address for the e-mails.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function fields() {
		$result = self::stored();
		$rows   = array();
		if ( $result && ! empty( $result['end'] ) && Https_Redirect::https_site() ) {
			$date   = wp_date( (string) get_option( 'date_format' ), (int) $result['end'] );
			$days   = self::days_text( (int) $result['end'] );
			$rows[] = array(
				'strong'     => '',
				'label'      => self::names_text( (array) $result['names'] ),
				'label_bold' => true,
				/* translators: 1: date, 2: number of days, 3: issuer, for example "Let's Encrypt R11". */
				'note'       => sprintf( __( 'valid until %1$s (%2$s) · issued by %3$s', 'helloadmin-guard' ), $date, $days, '' !== $result['issuer'] ? $result['issuer'] : '?' ),
				'note_bold'  => array( $date, $days ),
				'note_class' => 'hag-log-note',
			);
		}
		return array(
			'certificate' => array(
				'label' => __( 'Certificate', 'helloadmin-guard' ),
				'type'  => 'info',
				'rows'  => $rows,
				'empty' => $result
					? __( 'No certificate was read: see the line above.', 'helloadmin-guard' )
					: __( 'Not checked yet: the first check runs when you save this setting turned on.', 'helloadmin-guard' ),
			),
		) + self::email_field();
	}

	/**
	 * The info row is built here, only the e-mail field is saved.
	 *
	 * @param string $field Field name.
	 * @param mixed  $value Raw value.
	 * @return string
	 */
	public function sanitize_field( $field, $value ) {
		unset( $field );
		return Feature::clean_email( $value );
	}

	/**
	 * A site on http:// has no certificate: the setting cannot be turned on, and it does not count as protection when
	 * the site went back to http later.
	 *
	 * @param array<string, mixed> $values Values of the fields.
	 * @return string
	 */
	public function missing( array $values ) {
		unset( $values );
		return Https_Redirect::https_site() ? '' : self::http_text();
	}

	/**
	 * False on a site with http://, otherwise nothing to check from outside.
	 *
	 * @return bool|null
	 */
	public function probe() {
		return Https_Redirect::https_site() ? null : false;
	}

	/**
	 * Why there is nothing to check on a site with http://.
	 *
	 * @return string
	 */
	private static function http_text() {
		return __( 'The site address starts with http://, so there is nothing to check. Move the site to HTTPS first, then turn this setting on.', 'helloadmin-guard' );
	}

	/**
	 * What is wrong with the certificate now, as lines on the card.
	 *
	 * @return string[]
	 */
	public function warnings() {
		$result = self::stored();
		if ( ! $result ) {
			return array();
		}
		if ( ! Https_Redirect::https_site() ) {
			return array( esc_html( self::http_text() ) );
		}
		if ( 'http' === $result['state'] ) {
			return array(); // The site has just moved to https: the next check reads the certificate.
		}
		$line = self::problem_text( $result );
		return '' === $line ? array() : array( esc_html( $line ) );
	}

	/**
	 * Adds the check: twice a day in WP-Cron, and on an admin page when WP-Cron has not run for a day.
	 *
	 * @param Settings $settings Plugin settings.
	 * @return void
	 */
	public function enable( Settings $settings ) {
		add_action( self::CRON_HOOK, array( $this, 'check' ) );
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'twicedaily', self::CRON_HOOK );
		}
		add_action(
			'admin_init',
			function () {
				// No reading at all (the setting came on without the first check, WP-Cron off) or an old one.
				$last = self::stored();
				if ( ! $last || time() - (int) $last['checked'] > 2 * self::EVERY * HOUR_IN_SECONDS || self::moved( $last ) ) {
					add_action( 'shutdown', array( $this, 'check' ) );
				}
			}
		);
	}

	/**
	 * Removes the cron event (plugin deactivated).
	 *
	 * @return void
	 */
	public static function unschedule() {
		wp_clear_scheduled_hook( self::CRON_HOOK );
	}

	/**
	 * The setting was turned off: no event left in WP-Cron.
	 *
	 * @return void
	 */
	public function switched_off() {
		self::unschedule();
	}

	/**
	 * One e-mail with the certificate found right now.
	 *
	 * @return void
	 */
	public function switched_on() {
		// The same lock as the regular check, and the list of sent e-mails is cleared only inside it: a check that
		// slipped in between could otherwise send the same e-mail as this one. When a check is running right now,
		// it sends what is due itself.
		$until = time() + 2 * MINUTE_IN_SECONDS;
		if ( ! Atomic::lock( self::LOCK_OPTION, $until ) ) {
			return;
		}
		try {
			delete_option( self::SENT_OPTION );
			$result = self::read();
			update_option( self::RESULT_OPTION, $result, true );
			if ( 'http' !== $result['state'] ) {
				$this->send( $result, true );
				self::mark_sent( $result );
			}
		} finally {
			Atomic::release( self::LOCK_OPTION, $until );
		}
	}

	/**
	 * Reads the certificate when the last reading is old enough and e-mails what has not been e-mailed yet.
	 *
	 * @return void
	 */
	public function check() {
		$last = self::stored();
		if ( $last && time() - (int) $last['checked'] < self::EVERY * HOUR_IN_SECONDS && ! self::moved( $last ) ) {
			return;
		}
		// One check at a time: two requests at the same moment would both connect and send the same e-mail.
		$until = time() + 2 * MINUTE_IN_SECONDS;
		if ( ! Atomic::lock( self::LOCK_OPTION, $until ) ) {
			return;
		}
		try {
			$result = self::read();
			update_option( self::RESULT_OPTION, $result, true );
			$key  = self::alert_key( $result );
			$sent = (array) get_option( self::SENT_OPTION, array() );
			if ( '' !== $key && ! isset( $sent[ $key ] ) ) {
				$this->send( $result, false );
				self::mark_sent( $result );
			}
		} finally {
			Atomic::release( self::LOCK_OPTION, $until );
		}
	}

	/**
	 * Has the site moved to https since this result? Then the certificate is read at once.
	 *
	 * @param array<string, mixed> $result Result of read().
	 * @return bool
	 */
	private static function moved( array $result ) {
		return 'http' === $result['state'] && Https_Redirect::https_site();
	}

	/**
	 * The last result, or null.
	 *
	 * @return array{checked: int, state: string, end: int, names: string[], issuer: string, error: string, fp: string}|null
	 */
	public static function stored() {
		// A reading left from when the setting was on would show an old certificate and an old warning.
		if ( ! \HelloAdmin\Guard\Plugin::instance()->settings()->is_enabled( 'ssl_expiry' ) ) {
			return null;
		}
		$result = get_option( self::RESULT_OPTION );
		return is_array( $result ) && isset( $result['state'], $result['checked'] ) ? $result + array(
			'end'    => 0,
			'names'  => array(),
			'issuer' => '',
			'error'  => '',
			'fp'     => '',
		) : null;
	}

	/**
	 * Connects to the site address over HTTPS and reads the certificate.
	 * State: ok, expired, name (does not cover the host), untrusted, http (the site address is not https), unknown
	 * (no connection or no openssl in PHP: nothing is e-mailed).
	 *
	 * @return array{checked: int, state: string, end: int, names: string[], issuer: string, error: string, fp: string}
	 */
	public static function read() {
		$out  = array(
			'checked' => time(),
			'state'   => 'unknown',
			'end'     => 0,
			'names'   => array(),
			'issuer'  => '',
			'error'   => '',
			'fp'      => '',
		);
		$url  = home_url( '/' );
		$host = self::host();
		// Not the scheme of home_url(): in an admin opened over https it says https for a site with http:// too.
		if ( ! Https_Redirect::https_site() ) {
			$out['state'] = 'http';
			return $out;
		}
		if ( ! function_exists( 'openssl_x509_parse' ) || ! function_exists( 'stream_socket_client' ) || '' === $host ) {
			$out['error'] = 'openssl';
			return $out;
		}
		$port = (int) wp_parse_url( $url, PHP_URL_PORT );
		$port = $port ? $port : 443;
		// First as a browser: the chain and the name checked. When the server answered but the certificate failed,
		// once more without the checks, only to read it and tell why. No second try when the server did not answer.
		$error   = '';
		$ignored = '';
		$code    = 0;
		$cert    = self::peer_cert( $host, $port, true, $error, $code );
		$trusted = null !== $cert;
		if ( ! $trusted && 0 === $code ) {
			$cert = self::peer_cert( $host, $port, false, $ignored, $code );
		}
		if ( null === $cert ) {
			$out['error'] = $error;
			return $out;
		}
		$info = openssl_x509_parse( $cert );
		if ( ! is_array( $info ) ) {
			return $out;
		}
		$out['end']    = isset( $info['validTo_time_t'] ) ? (int) $info['validTo_time_t'] : 0;
		$out['names']  = self::names( $info );
		$out['issuer'] = self::issuer( $info );
		$out['fp']     = function_exists( 'openssl_x509_fingerprint' ) ? (string) openssl_x509_fingerprint( $cert, 'sha256' ) : '';
		if ( $out['end'] && $out['end'] <= time() ) {
			$out['state'] = 'expired';
		} elseif ( ! self::covers( $out['names'], $host ) ) {
			$out['state'] = 'name';
		} elseif ( ! $trusted ) {
			$out['state'] = 'untrusted';
			$out['error'] = $error;
		} else {
			$out['state'] = 'ok';
		}
		return $out;
	}

	/**
	 * The certificate the server gives for this host, or null.
	 *
	 * @param string $host   Host name (also sent as SNI).
	 * @param int    $port   Port.
	 * @param bool   $verify Check the chain and the name, as a browser.
	 * @param string $error  Error text, filled when the connection fails.
	 * @param int    $code   Error number of the connection: 0 when the server answered and only TLS failed.
	 * @return resource|\OpenSSLCertificate|null
	 */
	private static function peer_cert( $host, $port, $verify, &$error, &$code ) {
		$error   = '';
		$context = stream_context_create(
			array(
				'ssl' => array(
					'capture_peer_cert' => true,
					'verify_peer'       => $verify,
					'verify_peer_name'  => $verify,
					'allow_self_signed' => ! $verify,
					'SNI_enabled'       => true,
					'peer_name'         => $host,
					'cafile'            => ABSPATH . 'wp-includes/certificates/ca-bundle.crt',
				),
			)
		);
		$errno   = 0;
		$errstr  = '';
		set_error_handler( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- keeps the TLS warning text for the card, restored right below.
			static function ( $no, $text ) use ( &$error ) {
				unset( $no );
				// The first warning says why (certificate verify failed); the last one only "Unable to connect".
				$error = '' === $error ? (string) $text : $error;
				return true;
			}
		);
		$socket = stream_socket_client( 'ssl://' . $host . ':' . $port, $errno, $errstr, self::TIMEOUT, STREAM_CLIENT_CONNECT, $context );
		restore_error_handler();
		$code = (int) $errno;
		if ( false === $socket ) {
			$error = null !== $errstr && '' !== $errstr ? $errstr : $error;
			return null;
		}
		$params = stream_context_get_params( $socket );
		fclose( $socket ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- a network socket, not a file.
		return isset( $params['options']['ssl']['peer_certificate'] ) ? $params['options']['ssl']['peer_certificate'] : null;
	}

	/**
	 * Addresses the certificate covers: the DNS names of subjectAltName, or the common name when there are none.
	 *
	 * @param array<string, mixed> $info Parsed certificate.
	 * @return string[]
	 */
	private static function names( array $info ) {
		$names = array();
		$alt   = isset( $info['extensions']['subjectAltName'] ) ? (string) $info['extensions']['subjectAltName'] : '';
		foreach ( explode( ',', $alt ) as $part ) {
			$part = trim( $part );
			if ( 0 === stripos( $part, 'DNS:' ) ) {
				$names[] = strtolower( substr( $part, 4 ) );
			}
		}
		if ( ! $names && isset( $info['subject']['CN'] ) ) {
			$names[] = strtolower( (string) $info['subject']['CN'] );
		}
		return array_values( array_unique( $names ) );
	}

	/**
	 * Host of the site address, lowercase; a domain in letters other than Latin in its xn-- form, as it is sent to
	 * the server and named in the certificate.
	 *
	 * @return string
	 */
	private static function host() {
		$host = strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) );
		if ( preg_match( '/[^\x20-\x7e]/', $host ) && function_exists( 'idn_to_ascii' ) ) {
			$ascii = idn_to_ascii( $host, 0, INTL_IDNA_VARIANT_UTS46 );
			$host  = false === $ascii ? $host : strtolower( $ascii );
		}
		return $host;
	}

	/**
	 * Names for the card and the e-mail: the site address first (a hosting certificate may list dozens of other
	 * sites), five at most and how many more.
	 *
	 * @param string[] $names Names of the certificate.
	 * @return string
	 */
	private static function names_text( array $names ) {
		$host = self::host();
		$own  = array( $host, 'www.' . $host, '*.' . $host );
		// A wildcard one level up covers the site too (*.example.com for shop.example.com), not *.com.
		if ( substr_count( $host, '.' ) >= 2 ) {
			$own[] = '*.' . substr( $host, (int) strpos( $host, '.' ) + 1 );
		}
		$first = array();
		foreach ( $own as $own_name ) {
			if ( in_array( $own_name, $names, true ) ) {
				$first[] = $own_name;
			}
		}
		$names = array_values( array_unique( array_merge( $first, $names ) ) );
		$text  = implode( ', ', array_slice( $names, 0, 5 ) );
		if ( count( $names ) > 5 ) {
			/* translators: %d: number of other items. */
			$text .= ' ' . sprintf( _n( 'and %d more', 'and %d more', count( $names ) - 5, 'helloadmin-guard' ), count( $names ) - 5 );
		}
		return $text;
	}

	/**
	 * Issuer as people know it: organisation and name, for example "Let's Encrypt R11".
	 *
	 * @param array<string, mixed> $info Parsed certificate.
	 * @return string
	 */
	private static function issuer( array $info ) {
		$org = isset( $info['issuer']['O'] ) ? (string) $info['issuer']['O'] : '';
		$cn  = isset( $info['issuer']['CN'] ) ? (string) $info['issuer']['CN'] : '';
		return trim( $org . ( '' !== $cn && $cn !== $org ? ' ' . $cn : '' ) );
	}

	/**
	 * Whether one of the names covers the host (a wildcard covers one level: *.example.com covers www.example.com).
	 *
	 * @param string[] $names Names of the certificate.
	 * @param string   $host  Host of the site.
	 * @return bool
	 */
	private static function covers( array $names, $host ) {
		foreach ( $names as $name ) {
			if ( $name === $host ) {
				return true;
			}
			if ( 0 === strpos( $name, '*.' ) ) {
				$dot = strpos( $host, '.' );
				if ( false !== $dot && substr( $host, $dot ) === substr( $name, 1 ) ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * What the e-mail is about, or empty when nothing needs one. One key per certificate (its end time) and step.
	 *
	 * @param array<string, mixed> $result Result of read().
	 * @return string
	 */
	private static function alert_key( array $result ) {
		$id = self::cert_id( $result );
		if ( in_array( $result['state'], array( 'expired', 'name', 'untrusted' ), true ) ) {
			return $id . '|' . $result['state'];
		}
		if ( 'ok' !== $result['state'] ) {
			return '';
		}
		$days = self::days_left( (int) $result['end'] );
		$step = 0;
		foreach ( self::DAYS as $limit ) {
			if ( $days <= $limit ) {
				$step = $limit;
			}
		}
		return $step ? $id . '|' . $step : '';
	}

	/**
	 * What tells one certificate from another: its fingerprint (a reissued certificate may keep the end date), or
	 * the end time when PHP cannot make a fingerprint.
	 *
	 * @param array<string, mixed> $result Result of read().
	 * @return string
	 */
	private static function cert_id( array $result ) {
		return ! empty( $result['fp'] ) ? (string) $result['fp'] : (string) (int) $result['end'];
	}

	/**
	 * Remembers the e-mail of this result (and the steps before it, so a check that comes late sends one e-mail).
	 *
	 * @param array<string, mixed> $result Result of read().
	 * @return void
	 */
	private static function mark_sent( array $result ) {
		$key = self::alert_key( $result );
		if ( '' === $key ) {
			return;
		}
		$sent = (array) get_option( self::SENT_OPTION, array() );
		$id   = self::cert_id( $result );
		foreach ( $sent as $old => $time ) {
			if ( 0 !== strpos( (string) $old, $id . '|' ) ) {
				unset( $sent[ $old ] ); // A new certificate: the old one's e-mails are history.
			}
		}
		// The day steps only for an e-mail that told the days left: one about the name or the chain did not.
		if ( 'ok' === $result['state'] ) {
			$days = self::days_left( (int) $result['end'] );
			foreach ( self::DAYS as $limit ) {
				if ( $days <= $limit ) {
					$sent[ $id . '|' . $limit ] = time();
				}
			}
		}
		$sent[ $key ] = time();
		update_option( self::SENT_OPTION, $sent, false );
	}

	/**
	 * Whole days left until the end (0 on the last day).
	 *
	 * @param int $end End time.
	 * @return int
	 */
	private static function days_left( $end ) {
		return (int) floor( ( $end - time() ) / DAY_IN_SECONDS );
	}

	/**
	 * "12 days left", "ends today" or "ended".
	 *
	 * @param int $end End time.
	 * @return string
	 */
	private static function days_text( $end ) {
		if ( $end <= time() ) {
			return __( 'ended', 'helloadmin-guard' );
		}
		$days = self::days_left( $end );
		if ( 0 === $days ) {
			return __( 'ends today', 'helloadmin-guard' );
		}
		/* translators: %d: number of days. */
		return sprintf( _n( '%d day left', '%d days left', $days, 'helloadmin-guard' ), $days );
	}

	/**
	 * One sentence about what is wrong, or empty.
	 *
	 * @param array<string, mixed> $result Result of read().
	 * @return string
	 */
	private static function problem_text( array $result ) {
		$host = self::host();
		switch ( $result['state'] ) {
			case 'expired':
				/* translators: %s: date. */
				return sprintf( __( 'The certificate ended on %s: browsers show visitors a warning instead of the site. Renew it in the hosting panel or ask your hosting provider.', 'helloadmin-guard' ), wp_date( (string) get_option( 'date_format' ), (int) $result['end'] ) );
			case 'name':
				/* translators: 1: host of the site, 2: names in the certificate. */
				return sprintf( __( 'The certificate does not cover %1$s (it is for %2$s): browsers show visitors a warning. Ask your hosting provider to issue one for this address.', 'helloadmin-guard' ), $host, self::names_text( (array) $result['names'] ) );
			case 'untrusted':
				return __( 'Browsers do not trust this certificate (self-signed, or the chain of the issuer is missing on the server). On a local copy this is normal; on the live site ask your hosting provider.', 'helloadmin-guard' );
			case 'http':
				return self::http_text();
			case 'unknown':
				if ( 'openssl' === $result['error'] ) {
					return __( 'PHP on this server has no OpenSSL extension, so the certificate cannot be read.', 'helloadmin-guard' );
				}
				/* translators: %s: error text from PHP. */
				return sprintf( __( 'The site could not connect to its own address over HTTPS (%s). Some servers do not let a site reach itself; this says nothing about what visitors see.', 'helloadmin-guard' ), '' !== $result['error'] ? wp_strip_all_tags( (string) $result['error'] ) : '?' );
		}
		$days = self::days_left( (int) $result['end'] );
		if ( $days <= self::DAYS[0] ) {
			/* translators: 1: date, 2: "5 days left". */
			return sprintf( __( 'The certificate ends on %1$s (%2$s) and has not been renewed yet. Automatic renewal usually happens about 30 days before the end: check the SSL page of the hosting panel.', 'helloadmin-guard' ), wp_date( (string) get_option( 'date_format' ), (int) $result['end'] ), self::days_text( (int) $result['end'] ) );
		}
		return '';
	}

	/**
	 * Sends the e-mail about this result.
	 *
	 * @param array<string, mixed> $result Result of read().
	 * @param bool                 $first  Sent because the setting was just turned on.
	 * @return void
	 */
	private function send( array $result, $first ) {
		$site    = Mail::site();
		$when    = Mail::time();
		$problem = self::problem_text( $result );
		if ( $first ) {
			/* translators: 1: site name and address, 2: tab and setting name, 3: date and time. */
			$lines = array( sprintf( __( 'On the site %1$s, the setting "**%2$s**" in the HelloAdmin Guard plugin was turned on (%3$s).', 'helloadmin-guard' ), $site, __( 'Info', 'helloadmin-guard' ) . ' → ' . $this->title(), $when ), '' );
		} else {
			/* translators: 1: site name and address, 2: date and time. */
			$lines = array( sprintf( __( 'The SSL certificate of the site %1$s needs attention (%2$s).', 'helloadmin-guard' ), $site, $when ), '' );
		}
		if ( ! empty( $result['end'] ) ) {
			/* translators: %s: addresses. */
			$lines[] = sprintf( __( 'Certificate for: %s', 'helloadmin-guard' ), self::names_text( (array) $result['names'] ) );
			/* translators: %s: issuer. */
			$lines[] = sprintf( __( 'Issued by: %s', 'helloadmin-guard' ), '' !== $result['issuer'] ? $result['issuer'] : '?' );
			/* translators: 1: date, 2: "5 days left". */
			$lines[] = sprintf( __( 'Valid until: %1$s (%2$s)', 'helloadmin-guard' ), wp_date( (string) get_option( 'date_format' ), (int) $result['end'] ), self::days_text( (int) $result['end'] ) );
			$lines[] = '';
		}
		$lines[] = '' !== $problem ? $problem : __( 'Everything is fine now.', 'helloadmin-guard' );
		if ( $first ) {
			$lines[] = '';
			$lines[] = __( 'The plugin will send an e-mail 14, 7, 3 and 1 day before the end if the certificate is not renewed by then, and right after the check if it stops matching the site.', 'helloadmin-guard' );
		}
		switch ( $result['state'] ) {
			case 'expired':
				$subject = __( 'The SSL certificate has ended', 'helloadmin-guard' );
				break;
			case 'name':
				$subject = __( 'The SSL certificate does not match the site address', 'helloadmin-guard' );
				break;
			case 'untrusted':
				$subject = __( 'Browsers do not trust the SSL certificate', 'helloadmin-guard' );
				break;
			case 'ok':
				$subject = '' === $problem
					? __( 'SSL certificate check is on: all fine', 'helloadmin-guard' )
					/* translators: %s: "5 days left". */
					: sprintf( __( 'SSL certificate: %s', 'helloadmin-guard' ), self::days_text( (int) $result['end'] ) );
				break;
			default:
				$subject = __( 'SSL certificate check is on: the certificate could not be read', 'helloadmin-guard' );
		}
		$this->send_alert_mail( $subject, $lines );
	}
}
