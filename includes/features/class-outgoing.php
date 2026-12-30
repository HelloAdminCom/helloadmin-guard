<?php
/**
 * Lists the outside servers the site contacts, and which plugin, theme or WordPress itself does it.
 *
 * @package HelloAdmin\Guard
 */

namespace HelloAdmin\Guard\Features;

use HelloAdmin\Guard\Admin_Page;
use HelloAdmin\Guard\Feature;
use HelloAdmin\Guard\Mail;
use HelloAdmin\Guard\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Every request through the WordPress HTTP API ends in the http_api_debug action; pre_http_request at the last
 * priority marks its start. For each request the plugin notes the server name (never the path or the query: they
 * may carry licence keys), who made it (the first plugin, must-use plugin or theme file in the call stack; else
 * WordPress), where (admin pages, admin AJAX, WP-Cron, REST, WP-CLI, site pages) and how long it took. The notes
 * of one page load are written once, at shutdown, into one option that is not autoloaded. Nothing is blocked.
 * Requests made without the HTTP API (curl or sockets called directly) are not seen.
 */
class Outgoing extends Feature {

	/**
	 * Option with the list: "host|who" => entry.
	 */
	const OPTION = 'helloadmin_guard_outgoing';

	/**
	 * Most entries kept; the ones seen longest ago go first.
	 */
	const MAX = 200;

	/**
	 * Admin-post action of the "Clear the list" link.
	 */
	const ACTION = 'helloadmin_guard_outgoing_clear';

	/**
	 * Start times of the requests now running, by address.
	 *
	 * @var array<string, float[]>
	 */
	private $starts = array();

	/**
	 * Requests of this page load: "host|who" => entry.
	 *
	 * @var array<string, array{host: string, who: string, where: array<string, int>, count: int, ms: int, max: int, errors: int, last: int, http?: int, noverify?: int}>
	 */
	private $seen = array();

	/**
	 * {@inheritDoc}
	 */
	public function id() {
		return 'outgoing';
	}

	/**
	 * {@inheritDoc}
	 */
	public function title() {
		return __( 'Show which outside servers the site contacts', 'helloadmin-guard' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function what() {
		return __( 'Plugins and themes regularly contact outside servers to check for updates and licences, load news or send statistics. Some do it every time the admin area is opened, which slows it down, and with each request they send at least the address of your site and the WordPress version. <br>Once turned on, the log records every outgoing request made through the standard WordPress functions: who sent it (a plugin, a theme or WordPress itself), where (admin area, background tasks or pages for visitors), how often, how long the answer took and whether the connection was protected by HTTPS with the certificate checked. <br>The log only watches: it blocks nothing and does not change how the site works. For privacy it keeps only the domain of the server, without the full path or the data sent. Requests that plugins send around the standard WordPress API do not get here.', 'helloadmin-guard' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function may_break() {
		return __( 'None: the requests are only recorded and analysed.', 'helloadmin-guard' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function undo() {
		return __( 'Turn this off. The list stays saved until you clear it.', 'helloadmin-guard' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function group() {
		return 'files';
	}

	/**
	 * A report: nothing to check from outside.
	 *
	 * @return bool
	 */
	public function is_alert() {
		return true;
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
	 * Place on the tab: after the file check.
	 *
	 * @return int
	 */
	public function priority() {
		return 50;
	}

	/**
	 * Switched on: a fresh list, with the time and the user who switched it on (shown on the card).
	 *
	 * @return void
	 */
	public function switched_on() {
		self::restart( 'on' );
	}

	/**
	 * Starts the list from now.
	 *
	 * @param string $how 'on' (switched on) or 'cleared'.
	 * @return void
	 */
	private static function restart( $how ) {
		update_option(
			self::OPTION,
			array(
				'since' => time(),
				'by'    => get_current_user_id(),
				'how'   => $how,
				'list'  => array(),
			),
			false
		);
	}

	/**
	 * Hooks the counting and the "Clear the list" link.
	 *
	 * @param Settings $settings Plugin settings.
	 * @return void
	 */
	public function enable( Settings $settings ) {
		add_filter( 'pre_http_request', array( $this, 'start' ), PHP_INT_MAX, 3 );
		add_action( 'http_api_debug', array( $this, 'finish' ), 10, 5 );
		add_action( 'shutdown', array( $this, 'save' ) );
		// Read the saved value directly: value() falls back to fields(), whose labels would load translations before init.
		$saved = $this->saved_values();
		if ( isset( $saved['strict_tls'] ) && '1' === (string) $saved['strict_tls'] ) {
			add_filter( 'http_request_args', array( __CLASS__, 'verify_certificate' ), PHP_INT_MAX, 2 );
			add_filter( 'pre_http_request', array( __CLASS__, 'upgrade_http' ), PHP_INT_MAX - 1, 3 );
			// Redirects are followed inside the Requests library, without pre_http_request: an https:// answer that
			// redirects to http:// would go out unencrypted.
			add_action( 'requests-requests.before_redirect', array( __CLASS__, 'upgrade_redirect' ), 10, 4 );
		}
	}

	/**
	 * A redirect to an outside server (strict mode): http:// is sent as https://, and the certificate is checked
	 * also when the first address was a local one that went without the check.
	 *
	 * @param string               $location Address the answer redirects to, changed in place.
	 * @param array<mixed>         $headers  Request headers (unused).
	 * @param mixed                $data     Request body (unused).
	 * @param array<string, mixed> $options  Requests options, changed in place.
	 * @return void
	 */
	public static function upgrade_redirect( &$location, &$headers = array(), &$data = null, &$options = array() ) {
		unset( $headers, $data );
		$location = (string) $location;
		if ( self::is_local( (string) wp_parse_url( $location, PHP_URL_HOST ) ) ) {
			return;
		}
		if ( 0 === stripos( $location, 'http://' ) ) {
			$location = 'https://' . substr( $location, 7 );
		}
		if ( is_array( $options ) && empty( $options['verify'] ) ) {
			$options['verify'] = ABSPATH . 'wp-includes/certificates/ca-bundle.crt';
		}
	}

	/**
	 * The switch under the list.
	 *
	 * @return array<string, array<string, string>>
	 */
	public function fields() {
		$unsafe = 0;
		foreach ( self::stored() as $entry ) {
			if ( ( ! empty( $entry['http'] ) || ! empty( $entry['noverify'] ) ) && ! self::is_local( $entry['host'] ) ) {
				++$unsafe;
			}
		}
		return array(
			'strict_tls' => array(
				'label'       => __( 'Require verified HTTPS for outside servers', 'helloadmin-guard' ),
				'type'        => 'checkbox',
				'default'     => '0',
				'description' => __( 'All outgoing requests to outside servers are switched to the protected https:// protocol, and the SSL certificate is always checked, even if a plugin or theme turned the check off in its code. If the remote server does not support HTTPS or has an invalid certificate, the connection is blocked – because of this such a plugin may stop getting updates or news, or checking its licence.', 'helloadmin-guard' ) . "\n" . __( 'Requests to this site, localhost and local network addresses work as before.', 'helloadmin-guard' ) . "\n" . sprintf( /* translators: %d: number of rows in the list. */ _n( 'Rows in the list above that this setting affects: %d.', 'Rows in the list above that this setting affects: %d.', $unsafe, 'helloadmin-guard' ), $unsafe ),
			),
		);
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
	 * Whether a server is this site or a local address, where a checked certificate cannot be expected.
	 *
	 * @param string $host Server name.
	 * @return bool
	 */
	public static function is_local( $host ) {
		$host = strtolower( trim( (string) $host, '[]' ) );
		if ( self::is_this_site( $host ) || 'localhost' === $host || preg_match( '/\.(localhost|local|test|internal|lan)$/', $host ) ) {
			return true;
		}
		// An IP address in a private or reserved range (127.0.0.1, 10.x, 192.168.x, ::1).
		return false !== filter_var( $host, FILTER_VALIDATE_IP ) && false === filter_var( $host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE );
	}

	/**
	 * Turns the certificate check back on for an outside server.
	 *
	 * @param array<string, mixed> $args Request arguments.
	 * @param string               $url  Address.
	 * @return array<string, mixed>
	 */
	public static function verify_certificate( $args, $url ) {
		if ( ! self::is_local( (string) wp_parse_url( (string) $url, PHP_URL_HOST ) ) ) {
			$args['sslverify'] = true;
		}
		return $args;
	}

	/**
	 * Sends an http:// request to an outside server as https:// (the request goes through WordPress again, with
	 * the certificate checked).
	 *
	 * @param false|array<string, mixed>|\WP_Error $pre  Answer of earlier filters, false to go on.
	 * @param array<string, mixed>                 $args Request arguments.
	 * @param string                               $url  Address.
	 * @return false|array<string, mixed>|\WP_Error
	 */
	public static function upgrade_http( $pre, $args, $url ) {
		$url = (string) $url;
		if ( false !== $pre || 0 !== stripos( $url, 'http://' ) || self::is_local( (string) wp_parse_url( $url, PHP_URL_HOST ) ) ) {
			return $pre;
		}
		return wp_remote_request( 'https://' . substr( $url, 7 ), $args );
	}

	/**
	 * Hooks "Clear the list" also while the setting is off: the list stays after it is turned off.
	 *
	 * @return void
	 */
	public static function register() {
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'clear' ) );
	}

	/**
	 * Marks the start of a request that really goes out (no earlier filter answered it).
	 *
	 * @param false|array<string, mixed>|\WP_Error $pre  Answer of earlier filters, false to go on.
	 * @param array<string, mixed>                 $args Request arguments.
	 * @param string                               $url  Address.
	 * @return false|array<string, mixed>|\WP_Error Unchanged.
	 */
	public function start( $pre, $args, $url ) {
		unset( $args );
		if ( false === $pre ) {
			$this->starts[ (string) $url ][] = microtime( true );
		}
		return $pre;
	}

	/**
	 * Notes a finished request.
	 *
	 * @param array<string, mixed>|\WP_Error $response Answer.
	 * @param string                         $context  Always "response".
	 * @param string                         $transport Transport class.
	 * @param array<string, mixed>           $args     Request arguments.
	 * @param string                         $url      Address.
	 * @return void
	 */
	public function finish( $response, $context, $transport, $args, $url ) {
		unset( $context, $transport );
		$url = (string) $url;
		if ( empty( $this->starts[ $url ] ) ) {
			return; // Answered by a filter, nothing went out.
		}
		$ms   = (int) round( ( microtime( true ) - (float) array_pop( $this->starts[ $url ] ) ) * 1000 );
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		if ( '' === $host ) {
			return;
		}
		$who = self::caller();
		$key = $host . '|' . $who;
		if ( ! isset( $this->seen[ $key ] ) ) {
			$this->seen[ $key ] = array(
				'host'     => $host,
				'who'      => $who,
				'where'    => array(),
				'count'    => 0,
				'ms'       => 0,
				'max'      => 0,
				'errors'   => 0,
				'http'     => 0,
				'noverify' => 0,
				'last'     => 0,
			);
		}
		$where                    = self::where();
		$entry                    = &$this->seen[ $key ];
		$entry['where'][ $where ] = ( isset( $entry['where'][ $where ] ) ? $entry['where'][ $where ] : 0 ) + 1;
		$entry['count']          += 1;
		$entry['ms']             += $ms;
		$entry['max']             = max( $entry['max'], $ms );
		$entry['errors']         += is_wp_error( $response ) ? 1 : 0;
		// The server proves its name only over HTTPS with the certificate checked: else anyone on the way can answer.
		if ( 'https' !== strtolower( (string) wp_parse_url( $url, PHP_URL_SCHEME ) ) ) {
			$entry['http'] += 1;
		} elseif ( is_array( $args ) && isset( $args['sslverify'] ) && ! $args['sslverify'] ) {
			$entry['noverify'] += 1;
		}
		$entry['last'] = time();
		unset( $entry );
	}

	/**
	 * Adds the requests of this page load to the stored list (one write, only when there was a request).
	 *
	 * @return void
	 */
	public function save() {
		if ( ! $this->seen ) {
			return;
		}
		$list = self::stored();
		foreach ( $this->seen as $key => $new ) {
			if ( ! isset( $list[ $key ] ) ) {
				$list[ $key ] = $new;
				continue;
			}
			$old = $list[ $key ];
			foreach ( $new['where'] as $where => $n ) {
				$old['where'][ $where ] = ( isset( $old['where'][ $where ] ) ? (int) $old['where'][ $where ] : 0 ) + $n;
			}
			$old['count']   += $new['count'];
			$old['ms']      += $new['ms'];
			$old['max']      = max( (int) $old['max'], $new['max'] );
			$old['errors']  += $new['errors'];
			$old['http']     = ( isset( $old['http'] ) ? (int) $old['http'] : 0 ) + $new['http'];
			$old['noverify'] = ( isset( $old['noverify'] ) ? (int) $old['noverify'] : 0 ) + $new['noverify'];
			$old['last']     = $new['last'];
			$list[ $key ]    = $old;
		}
		if ( count( $list ) > self::MAX ) {
			uasort(
				$list,
				static function ( $a, $b ) {
					return $b['last'] <=> $a['last'];
				}
			);
			$list = array_slice( $list, 0, self::MAX, true );
		}
		$stored = get_option( self::OPTION );
		$stored = is_array( $stored ) ? $stored : array();
		if ( ! isset( $stored['since'] ) ) {
			$stored['since'] = time();
		}
		$stored['list'] = $list;
		$this->seen     = array();
		update_option( self::OPTION, $stored, false );
	}

	/**
	 * The stored list.
	 *
	 * @return array<string, array{host: string, who: string, where: array<string, int>, count: int, ms: int, max: int, errors: int, last: int, http?: int, noverify?: int}>
	 */
	public static function stored() {
		$stored = get_option( self::OPTION );
		return is_array( $stored ) && isset( $stored['list'] ) && is_array( $stored['list'] ) ? $stored['list'] : array();
	}

	/**
	 * Who made the request: plugin:folder, mu:file, theme:folder, or core.
	 *
	 * @return string
	 */
	private static function caller() {
		$plugins = wp_normalize_path( WP_PLUGIN_DIR ) . '/';
		$mu      = wp_normalize_path( WPMU_PLUGIN_DIR ) . '/';
		$themes  = wp_normalize_path( get_theme_root() ) . '/';
		$self    = wp_normalize_path( __FILE__ );
		foreach ( debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 60 ) as $frame ) { // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace -- names the plugin that made the request.
			$file = isset( $frame['file'] ) ? wp_normalize_path( (string) $frame['file'] ) : '';
			// This file only (the counting itself); the plugin's own checks count as HelloAdmin Guard.
			if ( '' === $file || $file === $self ) {
				continue;
			}
			if ( 0 === strpos( $file, $plugins ) ) {
				return 'plugin:' . strtok( substr( $file, strlen( $plugins ) ), '/' );
			}
			if ( 0 === strpos( $file, $mu ) ) {
				return 'mu:' . strtok( substr( $file, strlen( $mu ) ), '/' );
			}
			if ( 0 === strpos( $file, $themes ) ) {
				return 'theme:' . strtok( substr( $file, strlen( $themes ) ), '/' );
			}
		}
		return 'core';
	}

	/**
	 * Where the request happened.
	 *
	 * @return string
	 */
	private static function where() {
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			return 'cli';
		}
		if ( wp_doing_cron() ) {
			return 'cron';
		}
		if ( wp_doing_ajax() ) {
			return 'ajax';
		}
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return 'rest';
		}
		return is_admin() ? 'admin' : 'site';
	}

	/**
	 * Readable name of who made the request.
	 *
	 * @param string $who plugin:folder, mu:file, theme:folder or core.
	 * @return string
	 */
	public static function who_name( $who ) {
		if ( 'core' === $who ) {
			return __( 'WordPress', 'helloadmin-guard' );
		}
		list( $kind, $name ) = array_pad( explode( ':', $who, 2 ), 2, '' );
		if ( 'plugin' === $kind ) {
			if ( ! function_exists( 'get_plugins' ) ) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
			}
			foreach ( get_plugins() as $file => $info ) {
				if ( strtok( (string) $file, '/' ) === $name && ! empty( $info['Name'] ) ) {
					return (string) $info['Name'];
				}
			}
			return $name;
		}
		if ( 'theme' === $kind ) {
			$theme = wp_get_theme( $name );
			/* translators: %s: theme name. */
			return sprintf( __( 'theme %s', 'helloadmin-guard' ), $theme->exists() ? $theme->get( 'Name' ) : $name );
		}
		/* translators: %s: file name of a must-use plugin. */
		return sprintf( __( 'must-use plugin %s', 'helloadmin-guard' ), $name );
	}

	/**
	 * Whether a server belongs to WordPress.org (updates, translations, news of WordPress itself).
	 *
	 * @param string $host Server name.
	 * @return bool
	 */
	public static function is_wordpress_org( $host ) {
		// w.org is the short domain of WordPress.org (its static files and API).
		return in_array( $host, array( 'wordpress.org', 'w.org' ), true ) || '.wordpress.org' === substr( $host, -14 ) || '.w.org' === substr( $host, -6 );
	}

	/**
	 * The connection in two parts: the protocol and what it means ("HTTPS" + "certificate checked").
	 *
	 * @param array<string, mixed> $entry List entry.
	 * @return array{0: string, 1: string}
	 */
	public static function connection( array $entry ) {
		$http     = isset( $entry['http'] ) ? (int) $entry['http'] : 0;
		$noverify = isset( $entry['noverify'] ) ? (int) $entry['noverify'] : 0;
		if ( $http ) {
			/* translators: %d: number of requests. Follows the bold word HTTP. */
			return array( 'HTTP', sprintf( __( 'not encrypted: %d', 'helloadmin-guard' ), $http ) );
		}
		if ( $noverify ) {
			/* translators: %d: number of requests. Follows the bold word HTTPS. */
			return array( 'HTTPS', sprintf( __( 'without the certificate check: %d', 'helloadmin-guard' ), $noverify ) );
		}
		/* translators: Follows the bold word HTTPS. */
		return array( 'HTTPS', __( 'certificate checked', 'helloadmin-guard' ) );
	}

	/**
	 * The connection: the protocol in bold (normal text color), then what it means, colored: green = HTTPS with the
	 * certificate checked, red = plain HTTP, orange = HTTPS without the check. Local addresses stay uncolored (no
	 * certificate there is normal).
	 *
	 * @param array<string, mixed> $entry List entry.
	 * @return string Escaped HTML.
	 */
	public static function connection_html( array $entry ) {
		$class = 'hag-conn-ok';
		if ( self::is_local( $entry['host'] ) || self::is_this_site( $entry['host'] ) ) {
			$class = '';
		} elseif ( ! empty( $entry['http'] ) ) {
			$class = 'hag-conn-http';
		} elseif ( ! empty( $entry['noverify'] ) ) {
			$class = 'hag-conn-noverify';
		}
		list( $protocol, $meaning ) = self::connection( $entry );
		// Verified HTTPS: all green. Plain HTTP or no certificate check: the protocol stays black, the meaning red/orange.
		return sprintf( '<strong%1$s>%2$s</strong> <span class="%3$s">%4$s</span>', 'hag-conn-ok' === $class ? ' class="hag-conn-ok"' : '', esc_html( $protocol ), esc_attr( $class ), esc_html( $meaning ) );
	}

	/**
	 * Whether a server is this site itself (WP-Cron, Site Health and other loopback requests).
	 *
	 * @param string $host Server name.
	 * @return bool
	 */
	public static function is_this_site( $host ) {
		return in_array( $host, array( strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ), strtolower( (string) wp_parse_url( site_url(), PHP_URL_HOST ) ) ), true );
	}

	/**
	 * Where, one line per place: "Admin pages: 12", "Background (WP-Cron): 3".
	 *
	 * @param array<string, int> $where Counts by place.
	 * @return string[]
	 */
	public static function where_text( array $where ) {
		$names = array(
			'admin' => __( 'Admin pages', 'helloadmin-guard' ),
			'ajax'  => __( 'Admin AJAX', 'helloadmin-guard' ),
			'cron'  => __( 'Background (WP-Cron)', 'helloadmin-guard' ),
			'rest'  => __( 'REST API', 'helloadmin-guard' ),
			'cli'   => __( 'WP-CLI', 'helloadmin-guard' ),
			'site'  => __( 'Site pages', 'helloadmin-guard' ),
		);
		arsort( $where );
		$parts = array();
		foreach ( $where as $place => $n ) {
			/* translators: 1: place, 2: number of requests. */
			$parts[] = sprintf( __( '%1$s: %2$d', 'helloadmin-guard' ), isset( $names[ $place ] ) ? $names[ $place ] : $place, (int) $n );
		}
		return $parts;
	}

	/**
	 * One line: since when the list runs, how many servers outside WordPress.org, how many without verified HTTPS.
	 *
	 * @param bool $long With who turned the setting on and when (the call log tab), not only the date (the card).
	 * @return string Escaped HTML (numbers and names in bold); empty when nothing was noted yet.
	 */
	public static function summary( $long = false ) {
		$stored = get_option( self::OPTION );
		$list   = self::stored();
		if ( ! $list ) {
			return '';
		}
		$hosts  = self::outside_hosts();
		$unsafe = array_unique( array_column( self::unsafe(), 'host' ) );
		$since  = is_array( $stored ) && isset( $stored['since'] ) ? (int) $stored['since'] : time();
		$start  = $long ? self::start_text( is_array( $stored ) ? $stored : array() ) : '';
		if ( '' !== $start ) {
			/* translators: %s: number of servers. */
			$text = $start . ' ' . sprintf( esc_html( _n( 'From that moment until now the site contacted %s server outside WordPress.org.', 'From that moment until now the site contacted %s servers outside WordPress.org.', count( $hosts ), 'helloadmin-guard' ) ), '<strong>' . (int) count( $hosts ) . '</strong>' );
		} else {
			// The card: date and number in bold (escaped HTML, see render_head()).
			/* translators: 1: date and time, 2: number of servers. */
			$text = sprintf( esc_html( _n( 'Since %1$s the site contacted %2$s server outside WordPress.org.', 'Since %1$s the site contacted %2$s servers outside WordPress.org.', count( $hosts ), 'helloadmin-guard' ) ), '<strong>' . esc_html( Mail::time( $since ) ) . '</strong>', '<strong>' . (int) count( $hosts ) . '</strong>' );
		}
		if ( $unsafe ) {
			/* translators: %d: number of servers. */
			$more  = sprintf( _n( '%d of them without verified HTTPS.', '%d of them without verified HTTPS.', count( $unsafe ), 'helloadmin-guard' ), count( $unsafe ) );
			$text .= ' ' . esc_html( $more );
		}
		return $text;
	}

	/**
	 * When the list started and who started it: "On 15.12.2026 at 20:16 admin switched on Info → <card>."
	 *
	 * @param array<string, mixed> $stored Stored option.
	 * @return string Empty for lists from before 0.11 (no user stored).
	 */
	private static function start_text( array $stored ) {
		if ( ! isset( $stored['since'], $stored['by'], $stored['how'] ) ) {
			return '';
		}
		$user = get_userdata( (int) $stored['by'] );
		/* translators: %s: login in bold. */
		$who  = $user ? sprintf( esc_html__( 'user %s', 'helloadmin-guard' ), '<strong>' . esc_html( $user->user_login ) . '</strong>' ) : esc_html__( 'WP-CLI or a script', 'helloadmin-guard' );
		$date = wp_date( (string) get_option( 'date_format' ), (int) $stored['since'] );
		$time = wp_date( (string) get_option( 'time_format' ), (int) $stored['since'] );
		/* translators: 1: date, 2: time. */
		$when = '<strong>' . esc_html( sprintf( __( '%1$s at %2$s', 'helloadmin-guard' ), $date, $time ) ) . '</strong>';
		if ( 'cleared' === $stored['how'] ) {
			/* translators: 1: date and time, 2: who ("user admin"). */
			return sprintf( esc_html__( '%1$s %2$s cleared the list.', 'helloadmin-guard' ), $when, $who );
		}
		/* translators: 1: date and time, 2: who ("user admin"), 3: setting name in quotes, 4: tab name in quotes. */
		return sprintf( esc_html__( '%1$s %2$s turned on the setting %3$s on the %4$s tab.', 'helloadmin-guard' ), $when, $who, '<strong>' . esc_html( self::quoted( ( new self() )->title() ) ) . '</strong>', '<strong>' . esc_html( self::quoted( __( 'Info', 'helloadmin-guard' ) ) ) . '</strong>' );
	}

	/**
	 * A name in the quotes of the site language.
	 *
	 * @param string $name Name.
	 * @return string
	 */
	private static function quoted( $name ) {
		/* translators: %s: a name; use the quotes of your language. */
		return sprintf( __( '"%s"', 'helloadmin-guard' ), $name );
	}

	/**
	 * Whether a server was contacted without verified HTTPS (the card turns red then).
	 *
	 * @return bool
	 */
	private static function has_unsafe() {
		return (bool) self::unsafe();
	}

	/**
	 * List entries of outside servers contacted without verified HTTPS. None while verified HTTPS is required: the
	 * counts in the list are from before that (the call log keeps them).
	 *
	 * @return array<string, array{host: string, who: string, where: array<string, int>, count: int, ms: int, max: int, errors: int, last: int, http?: int, noverify?: int}>
	 */
	public static function unsafe() {
		if ( '1' === (string) \HelloAdmin\Guard\Plugin::instance()->settings()->field( 'outgoing', 'strict_tls' ) ) {
			return array();
		}
		return array_filter(
			self::stored(),
			static function ( $entry ) {
				return ( ! empty( $entry['http'] ) || ! empty( $entry['noverify'] ) ) && ! self::is_local( $entry['host'] );
			}
		);
	}

	/**
	 * Servers outside WordPress.org, without this site and local addresses (one server may have several entries, one
	 * per plugin that contacts it).
	 *
	 * @return string[]
	 */
	public static function outside_hosts() {
		$hosts = array();
		foreach ( self::stored() as $entry ) {
			if ( ! self::is_wordpress_org( $entry['host'] ) && ! self::is_local( $entry['host'] ) ) {
				$hosts[ $entry['host'] ] = true;
			}
		}
		return array_map( 'strval', array_keys( $hosts ) );
	}

	/**
	 * Visible on the card: the summary line and a link to the Outgoing requests tab.
	 *
	 * @return void
	 */
	public function render_head() {
		if ( ! \HelloAdmin\Guard\Plugin::instance()->settings()->is_enabled( $this->id() ) ) {
			return;
		}
		$text = self::summary();
		if ( '' === $text ) {
			printf( '<div class="hag-check-result"><p class="hag-check-none">%s</p></div>', esc_html__( 'No outside requests noted yet. Open a few admin pages and come back.', 'helloadmin-guard' ) );
			return;
		}
		printf(
			'<div class="hag-check-result"><p class="hag-check-%s">%s <a href="%s">%s</a></p></div>',
			self::has_unsafe() ? 'bad' : 'ok',
			wp_kses( $text, array( 'strong' => array() ) ),
			esc_url( self::tab_url() ),
			esc_html__( 'Open the call log', 'helloadmin-guard' )
		);
	}

	/**
	 * Address of the Outgoing requests tab.
	 *
	 * @return string
	 */
	public static function tab_url() {
		return add_query_arg(
			array(
				'page' => Admin_Page::SLUG,
				'tab'  => 'outgoing',
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Under Details: the 3 last connections (the full list is on its own tab; hidden on phones).
	 *
	 * @return void
	 */
	public function render_extra() {
		$list = self::stored();
		if ( ! $list ) {
			return;
		}
		uasort(
			$list,
			static function ( $a, $b ) {
				return $b['last'] <=> $a['last'];
			}
		);
		printf( '<div class="hag-outgoing-last"><p><strong>%s</strong></p>', esc_html__( 'Last connections', 'helloadmin-guard' ) );
		echo '<table class="widefat striped hag-outgoing"><thead><tr>';
		foreach ( array( __( 'Server', 'helloadmin-guard' ), __( 'Plugin', 'helloadmin-guard' ), __( 'Connection', 'helloadmin-guard' ), __( 'Last', 'helloadmin-guard' ) ) as $head ) {
			printf( '<th scope="col"><strong>%s</strong></th>', esc_html( $head ) );
		}
		echo '</tr></thead><tbody>';
		foreach ( array_slice( $list, 0, 3 ) as $entry ) {
			printf(
				'<tr><td>%s</td><td>%s</td><td>%s</td><td>%s</td></tr>',
				esc_html( $entry['host'] ),
				esc_html( self::who_name( $entry['who'] ) ),
				self::connection_html( $entry ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
				esc_html( Mail::time( $entry['last'] ) )
			);
		}
		echo '</tbody></table></div>';
	}

	/**
	 * "Clear the list".
	 *
	 * @return void
	 */
	public static function clear() {
		if ( ! ( is_multisite() ? is_super_admin() : current_user_can( 'manage_options' ) ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do this.', 'helloadmin-guard' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::ACTION );
		self::restart( 'cleared' );
		wp_safe_redirect( self::tab_url() );
		exit;
	}
}
