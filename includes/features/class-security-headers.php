<?php
/**
 * Sends the basic security headers on pages, the login page and wp-admin.
 *
 * @package HelloAdmin\Guard
 */

namespace HelloAdmin\Guard\Features;

use HelloAdmin\Guard\Feature;
use HelloAdmin\Guard\Settings;

use HelloAdmin\Guard\Probe;

defined( 'ABSPATH' ) || exit;

/**
 * Four headers that are safe on almost every site. A header that is already set (by another plugin or
 * PHP code) is left alone. HSTS is not here on purpose: browsers remember it for months, so it gets its
 * own setting with its own warning.
 *
 * Permissions-Policy depends on the site: payments, location and camera with microphone are turned off only when
 * the site does not use them. The admin ticks what the site uses; plugins known to need it tick the box by default.
 */
class Security_Headers extends Feature {

	/**
	 * Browser features the site may use: field name => policy directives turned off while the box is not ticked.
	 */
	const USES = array(
		'uses_payments' => array( 'payment' ),
		'uses_location' => array( 'geolocation' ),
		'uses_camera'   => array( 'camera', 'microphone' ),
	);

	/**
	 * Directives that are always off: motion sensors and USB devices, which websites do not need.
	 */
	/**
	 * Option: names of the security headers the last check saw more than once on the home page.
	 */
	const DUP_OPTION = 'helloadmin_guard_dup_headers';

	/**
	 * Stores which of the given headers came more than once (written only when the list changes).
	 *
	 * @param array<string, mixed> $answer Probe answer.
	 * @param string[]             $names  Header names as they should be shown.
	 * @return void
	 */
	private static function remember_duplicates( array $answer, array $names ) {
		$counts = isset( $answer['counts'] ) && is_array( $answer['counts'] ) ? $answer['counts'] : array();
		$twice  = array();
		foreach ( $names as $name ) {
			if ( isset( $counts[ strtolower( $name ) ] ) && $counts[ strtolower( $name ) ] > 1 ) {
				$twice[] = $name;
			}
		}
		if ( get_option( self::DUP_OPTION, array() ) !== $twice ) {
			update_option( self::DUP_OPTION, $twice, false );
		}
	}

	const ALWAYS_OFF = array( 'accelerometer', 'gyroscope', 'magnetometer', 'usb' );

	/**
	 * Active plugins that use a browser feature: field name => plugin folder => plugin name.
	 * Payment plugins can show Apple Pay or Google Pay buttons; store locators and maps ask for the visitor's
	 * location; video call and recording plugins need the camera and microphone.
	 */
	const KNOWN = array(
		'uses_payments' => array(
			'woocommerce'                => 'WooCommerce',
			'easy-digital-downloads'     => 'Easy Digital Downloads',
			'easy-digital-downloads-pro' => 'Easy Digital Downloads',
			'give'                       => 'GiveWP',
			'stripe'                     => 'WP Simple Pay',
			'wp-simple-pay-pro-3'        => 'WP Simple Pay',
			'memberpress'                => 'MemberPress',
			'paid-memberships-pro'       => 'Paid Memberships Pro',
			'gravityformsstripe'         => 'Gravity Forms Stripe',
			'gravityformsppcp'           => 'Gravity Forms PayPal',
			'wpforms-stripe'             => 'WPForms Stripe',
			'charitable'                 => 'Charitable',
			'restrict-content-pro'       => 'Restrict Content Pro',
			'surecart'                   => 'SureCart',
		),
		'uses_location' => array(
			'wp-store-locator'    => 'WP Store Locator',
			'agile-store-locator' => 'Agile Store Locator',
			'store-locator-le'    => 'Store Locator Plus',
			'wp-google-maps'      => 'WP Go Maps',
			'geodirectory'        => 'GeoDirectory',
			'geo-my-wp'           => 'GEO my WP',
			'directorist'         => 'Directorist',
		),
		'uses_camera'   => array(
			'bigbluebutton'                                => 'BigBlueButton',
			'video-conferencing-with-zoom-api'             => 'Video Conferencing with Zoom',
			'webinar-and-video-conference-with-jitsi-meet' => 'Jitsi Meet',
			'jitsi-meet-wp'                                => 'Jitsi Meet',
			'videowhisper-video-conference-integration'    => 'VideoWhisper',
			'live-streaming'                               => 'VideoWhisper Live Streaming',
		),
	);

	/**
	 * {@inheritDoc}
	 */
	public function id() {
		return 'security_headers';
	}

	/**
	 * {@inheritDoc}
	 */
	public function title() {
		return __( 'Add security headers', 'helloadmin-guard' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function what() {
		return __( 'The plugin adds four headers that tell the browser how to protect the site:<br>• <strong>X-Content-Type-Options: nosniff</strong> – the browser does not guess the file type, so a malicious script cannot pass for an image or a text.<br>• <strong>X-Frame-Options: SAMEORIGIN</strong> – other sites cannot open your pages inside their own and trick visitors into clicking.<br>• <strong>Referrer-Policy: strict-origin-when-cross-origin</strong> – when a visitor goes to another site, it sees only your domain, not the full address of the page.<br>• <strong>Permissions-Policy</strong> – blocks motion sensors, USB devices and the features you did not tick in the settings.', 'helloadmin-guard' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function may_break() {
		return __( '<br>• If your pages are embedded on another domain, for example in a landing page builder or on a partner site, they stop opening there.<br>• If you do not tick a feature the site uses, it stops working: quick payments, location on a map, video calls.<br>• 360° videos no longer turn when the phone is tilted.<br>• The editor and the Customizer are not affected.', 'helloadmin-guard' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function undo() {
		return __( 'Turn this setting off: the headers stop being sent from the next page load. If the server or another plugin sends them too, those stay.', 'helloadmin-guard' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function group() {
		return 'headers';
	}

	/**
	 * Is the gap closed now, by anyone?
	 *
	 * @return bool|null
	 */
	public function probe() {
		$answer = Probe::request( '/' );
		if ( null === $answer ) {
			return null;
		}
		self::remember_duplicates( $answer, array_merge( array_keys( $this->headers() ), array( 'Strict-Transport-Security' ) ) );
		foreach ( array_keys( $this->headers() ) as $name ) {
			if ( ! isset( $answer['headers'][ strtolower( $name ) ] ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * The same at the server level, before PHP starts (also for static files).
	 *
	 * @return string[]
	 */
	public function apache_rules() {
		$lines = array( '<IfModule mod_headers.c>' );
		foreach ( $this->headers() as $name => $value ) {
			$lines[] = 'Header set ' . $name . ' "' . $value . '"';
		}
		$lines[] = 'RequestHeader set ' . \HelloAdmin\Guard\Htaccess::flag_header( $this->id() ) . ' 1';
		$lines[] = '</IfModule>';
		return $lines;
	}

	/**
	 * Nginx version, shown to copy.
	 *
	 * @return string[]
	 */
	public function nginx_rules() {
		$lines = array();
		foreach ( $this->headers() as $name => $value ) {
			$lines[] = 'add_header ' . $name . ' "' . $value . '" always;';
		}
		return $lines;
	}

	/**
	 * Risk while off.
	 *
	 * @return string
	 */
	public function risk() {
		return 'low';
	}

	/**
	 * Place on the tab.
	 *
	 * @return int
	 */
	public function priority() {
		return 60;
	}

	/**
	 * {@inheritDoc}
	 */
	public function learn_more() {
		return 'https://helloadmin.com/wordpress-site-from-the-outside-12-checks/#headers';
	}

	/**
	 * Three boxes: what the site uses. Ticked by default when a plugin that needs it is active.
	 *
	 * @return array<string, array<string, string>>
	 */
	public function fields() {
		$labels = array(
			'uses_payments' => __( 'Quick payments (Apple Pay, Google Pay, Link)', 'helloadmin-guard' ),
			'uses_location' => __( 'Visitor location (nearest store search, "near me" button on a map)', 'helloadmin-guard' ),
			'uses_camera'   => __( 'Camera and microphone (video calls, audio and video recording)', 'helloadmin-guard' ),
		);
		$fields = array();
		foreach ( $labels as $name => $label ) {
			$found = self::detected( $name );
			$hint  = '';
			if ( $found ) {
				/* translators: %s: plugin names. */
				$hint = sprintf( __( 'Found: %s.', 'helloadmin-guard' ), implode( ', ', $found ) );
			}
			$fields[ $name ] = array(
				'label'       => $label,
				'type'        => 'checkbox',
				'default'     => $found ? '1' : '0',
				'description' => $hint,
			);
		}
		$fields['uses_payments']['group']       = __( 'Allow the site to use:', 'helloadmin-guard' );
		$fields['uses_payments']['group_after'] = __( 'The browser blocks everything that is not ticked. The boxes for the plugins we recognized on the site are already ticked.', 'helloadmin-guard' );
		return $fields;
	}

	/**
	 * A plugin needs a feature the admin left unticked.
	 *
	 * @return string[]
	 */
	public function warnings() {
		$warnings = array();
		$twice    = get_option( self::DUP_OPTION, array() );
		if ( is_array( $twice ) && $twice ) {
			// Header names in bold, the rest escaped: the card prints warnings with <strong> allowed.
			$bold = array();
			foreach ( $twice as $name ) {
				$bold[] = '<strong>' . esc_html( (string) $name ) . '</strong>';
			}
			$names = implode( ', ', $bold );
			/* translators: %s: header names in bold, for example "X-Frame-Options, Strict-Transport-Security". */
			$first = sprintf( esc_html( _n( 'The home page of the site sends the header %s twice.', 'The home page of the site sends the headers %s twice.', count( $twice ), 'helloadmin-guard' ) ), $names );
			if ( \HelloAdmin\Guard\Plugin::instance()->settings()->is_enabled( $this->id() ) ) {
				$warnings[] = $first . ' ' . esc_html( _n( 'Another plugin, the theme or the server sends it too. Same values do no harm; two different values (HSTS, X-Frame-Options) leave the browser to pick one. Turn the header off in the other place or turn this setting off.', 'Another plugin, the theme or the server sends them too. Same values do no harm; two different values (HSTS, X-Frame-Options) leave the browser to pick one. Turn the same headers off in the other place or turn this setting off.', count( $twice ), 'helloadmin-guard' ) );
			} else {
				$warnings[] = $first . ' ' . esc_html( _n( 'Two other places send it (plugins, the theme or the server); this setting is off. Same values do no harm; two different values leave the browser to pick one. Keep it in one place only.', 'Two other places send them (plugins, the theme or the server); this setting is off. Same values do no harm; two different values leave the browser to pick one. Keep them in one place only.', count( $twice ), 'helloadmin-guard' ) );
			}
		}
		foreach ( array_keys( self::USES ) as $field ) {
			$found = self::detected( $field );
			if ( $found && '1' !== $this->value( $field ) ) {
				/* translators: %s: plugin names. */
				$warnings[] = sprintf( __( '%s may need a feature you left unticked. Tick it if that part of the site stops working.', 'helloadmin-guard' ), implode( ', ', $found ) );
			}
		}
		return $warnings;
	}

	/**
	 * A box is either ticked or not.
	 *
	 * @param string $field Field name.
	 * @param mixed  $value Raw value.
	 * @return string
	 */
	public function sanitize_field( $field, $value ) {
		unset( $field );
		return empty( $value ) ? '0' : '1';
	}

	/**
	 * Names of active plugins that need a browser feature.
	 *
	 * @param string $field Field name from USES.
	 * @return string[]
	 */
	public static function detected( $field ) {
		if ( ! isset( self::KNOWN[ $field ] ) ) {
			return array();
		}
		static $active = null;
		if ( null === $active ) {
			$active = (array) get_option( 'active_plugins', array() );
			if ( is_multisite() ) {
				$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
			}
		}
		$found = array();
		foreach ( $active as $file ) {
			$folder = strtok( (string) $file, '/' );
			if ( isset( self::KNOWN[ $field ][ $folder ] ) ) {
				$found[] = self::KNOWN[ $field ][ $folder ];
			}
		}
		return array_values( array_unique( $found ) );
	}

	/**
	 * Permissions-Policy value: what the site does not use is turned off. What it uses keeps the browser default.
	 *
	 * @return string
	 */
	public function permissions_policy() {
		$off = self::ALWAYS_OFF;
		foreach ( self::USES as $field => $directives ) {
			if ( '1' !== $this->value( $field ) ) {
				$off = array_merge( $off, $directives );
			}
		}
		sort( $off );
		return implode(
			', ',
			array_map(
				static function ( $directive ) {
					return $directive . '=()';
				},
				$off
			)
		);
	}

	/**
	 * Headers to send: name => value.
	 *
	 * @return array<string, string>
	 */
	public function headers() {
		return array(
			'X-Content-Type-Options' => 'nosniff',
			'X-Frame-Options'        => 'SAMEORIGIN',
			'Referrer-Policy'        => 'strict-origin-when-cross-origin',
			'Permissions-Policy'     => $this->permissions_policy(),
		);
	}

	/**
	 * Hooks the headers into pages, the login page and wp-admin.
	 *
	 * @param Settings $settings Plugin settings.
	 * @return void
	 */
	public function enable( Settings $settings ) {
		add_action( 'send_headers', array( $this, 'send' ) );
		add_action( 'login_init', array( $this, 'send' ) );
		add_action( 'admin_init', array( $this, 'send' ) );
	}

	/**
	 * Sends each header unless it is already in the response.
	 *
	 * @return void
	 */
	public function send() {
		if ( headers_sent() ) {
			return;
		}
		$present = array();
		foreach ( headers_list() as $line ) {
			// A line without ":" is not a header line; skipped (strstr() would give false to trim() on PHP 8.1+).
			$colon = strpos( $line, ':' );
			if ( false !== $colon ) {
				$present[] = strtolower( trim( substr( $line, 0, $colon ) ) );
			}
		}
		// The server already sends them from .htaccess (Apache with PHP-FPM would send both copies). Checked per
		// request, not by "rules written": the rules may have been removed, or mod_headers may be off.
		if ( \HelloAdmin\Guard\Htaccess::served( $this->id() ) ) {
			return;
		}
		foreach ( $this->headers() as $name => $value ) {
			if ( ! in_array( strtolower( $name ), $present, true ) ) {
				header( $name . ': ' . $value );
			}
		}
	}
}
