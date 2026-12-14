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
		return __( 'Plugins and themes call their own servers: for updates and licences, but also for banners, news and statistics, and some do it on every admin page, which makes the admin area slow; with each request they also learn the site address and the WordPress version. This setting lists every server the site contacts through WordPress, with the plugin, theme or WordPress itself that made the request, where it happened (admin pages, background tasks, site pages), how often, how long it took and whether the connection proves the server is the one named (HTTPS with the certificate checked). Only the server name is kept, never the address path or data. Nothing is blocked.', 'helloadmin-guard' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function may_break() {
		return __( 'None: the requests are only counted. Requests a plugin makes without the WordPress HTTP functions are not shown.', 'helloadmin-guard' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function undo() {
		return __( 'Turn this off and save. The list stays until you clear it.', 'helloadmin-guard' );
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
		return 49;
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
		if ( '1' === $this->value( 'strict_tls' ) ) {
			add_filter( 'http_request_args', array( __CLASS__, 'verify_certificate' ), PHP_INT_MAX, 2 );
			add_filter( 'pre_http_request', array( __CLASS__, 'upgrade_http' ), PHP_INT_MAX - 1, 3 );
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
				'description' => __( 'Every request to an outside server goes over HTTPS with the certificate checked: a plugin that turned the check off gets it back, an http:// address is sent as https://. A server without a valid certificate then gives no answer, and that plugin may lose its updates, licence or news. This site, localhost and local network addresses are left as they are.', 'helloadmin-guard' ) . ' ' . sprintf( /* translators: %d: number of rows in the list. */ _n( 'Rows in the list above that this changes: %d.', 'Rows in the list above that this changes: %d.', $unsafe, 'helloadmin-guard' ), $unsafe ),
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
	private static function is_local( $host ) {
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
		$stored     = get_option( self::OPTION );
		$since      = is_array( $stored ) && isset( $stored['since'] ) ? (int) $stored['since'] : time();
		$this->seen = array();
		update_option(
			self::OPTION,
			array(
				'since' => $since,
				'list'  => $list,
			),
			false
		);
	}

	/**
	 * The stored list.
	 *
	 * @return array<string, array{host: string, who: string, where: array<string, int>, count: int, ms: int, max: int, errors: int, last: int, http?: int, noverify?: int}>
	 */
	private static function stored() {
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
	private static function who_name( $who ) {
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
	private static function is_wordpress_org( $host ) {
		return 'wordpress.org' === $host || 's.w.org' === $host || '.wordpress.org' === substr( $host, -14 );
	}

	/**
	 * How the connections went: whether they prove the server is the one named.
	 *
	 * @param array<string, mixed> $entry List entry.
	 * @return string
	 */
	private static function connection( array $entry ) {
		$http     = isset( $entry['http'] ) ? (int) $entry['http'] : 0;
		$noverify = isset( $entry['noverify'] ) ? (int) $entry['noverify'] : 0;
		if ( $http ) {
			/* translators: %d: number of requests. */
			return sprintf( __( 'HTTP, not encrypted: %d', 'helloadmin-guard' ), $http );
		}
		if ( $noverify ) {
			/* translators: %d: number of requests. */
			return sprintf( __( 'HTTPS without the certificate check: %d', 'helloadmin-guard' ), $noverify );
		}
		return __( 'HTTPS, certificate checked', 'helloadmin-guard' );
	}

	/**
	 * Whether a server is this site itself (WP-Cron, Site Health and other loopback requests).
	 *
	 * @param string $host Server name.
	 * @return bool
	 */
	private static function is_this_site( $host ) {
		return in_array( $host, array( strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ), strtolower( (string) wp_parse_url( site_url(), PHP_URL_HOST ) ) ), true );
	}

	/**
	 * Where, as words: "admin pages 12, background 3".
	 *
	 * @param array<string, int> $where Counts by place.
	 * @return string
	 */
	private static function where_text( array $where ) {
		$names = array(
			'admin' => __( 'admin pages', 'helloadmin-guard' ),
			'ajax'  => __( 'admin AJAX', 'helloadmin-guard' ),
			'cron'  => __( 'background (WP-Cron)', 'helloadmin-guard' ),
			'rest'  => __( 'REST API', 'helloadmin-guard' ),
			'cli'   => __( 'WP-CLI', 'helloadmin-guard' ),
			'site'  => __( 'site pages', 'helloadmin-guard' ),
		);
		arsort( $where );
		$parts = array();
		foreach ( $where as $place => $n ) {
			$parts[] = ( isset( $names[ $place ] ) ? $names[ $place ] : $place ) . ' ' . (int) $n;
		}
		return implode( ', ', $parts );
	}

	/**
	 * Visible on the card: how long the list runs and the servers outside WordPress.org called most from admin pages.
	 *
	 * @return void
	 */
	public function render_head() {
		if ( ! \HelloAdmin\Guard\Plugin::instance()->settings()->is_enabled( $this->id() ) ) {
			return;
		}
		$stored = get_option( self::OPTION );
		$list   = self::stored();
		if ( ! $list ) {
			printf( '<div class="hag-check-result"><p class="hag-check-none">%s</p></div>', esc_html__( 'No outside requests noted yet. Open a few admin pages and come back.', 'helloadmin-guard' ) );
			return;
		}
		$hosts  = array();
		$admin  = array();
		$unsafe = array();
		foreach ( $list as $entry ) {
			$hosts[ $entry['host'] ] = true;
			if ( ( ! empty( $entry['http'] ) || ! empty( $entry['noverify'] ) ) && ! self::is_local( $entry['host'] ) ) {
				$unsafe[] = $entry['host'] . ' (' . self::who_name( $entry['who'] ) . ')';
			}
			$on_admin = ( isset( $entry['where']['admin'] ) ? (int) $entry['where']['admin'] : 0 ) + ( isset( $entry['where']['ajax'] ) ? (int) $entry['where']['ajax'] : 0 );
			if ( $on_admin && ! self::is_wordpress_org( $entry['host'] ) && ! self::is_this_site( $entry['host'] ) ) {
				$admin[] = $entry + array( 'on_admin' => $on_admin );
			}
		}
		usort(
			$admin,
			static function ( $a, $b ) {
				return $b['on_admin'] <=> $a['on_admin'];
			}
		);
		$since = is_array( $stored ) && isset( $stored['since'] ) ? (int) $stored['since'] : time();
		/* translators: 1: date and time, 2: number of servers. */
		$text  = sprintf( _n( 'Since %1$s the site contacted %2$d server.', 'Since %1$s the site contacted %2$d servers.', count( $hosts ), 'helloadmin-guard' ), Mail::time( $since ), count( $hosts ) );
		$class = 'ok';
		if ( $unsafe ) {
			$class = 'bad';
			$text .= ' ' . __( 'Without proof that the server is the one named (no HTTPS or no certificate check):', 'helloadmin-guard' ) . ' ' . implode( '; ', array_slice( array_unique( $unsafe ), 0, 3 ) ) . '.';
		}
		if ( $admin ) {
			$class = 'bad';
			$top   = array();
			foreach ( array_slice( $admin, 0, 3 ) as $entry ) {
				/* translators: 1: server name, 2: plugin or theme name, 3: number of requests, 4: average time in milliseconds. */
				$top[] = sprintf( __( '%1$s (%2$s, %3$d on admin pages, %4$d ms each)', 'helloadmin-guard' ), $entry['host'], self::who_name( $entry['who'] ), $entry['on_admin'], (int) round( $entry['ms'] / max( 1, $entry['count'] ) ) );
			}
			$text .= ' ' . __( 'Called from admin pages, not WordPress.org:', 'helloadmin-guard' ) . ' ' . implode( '; ', $top ) . '.';
		}
		printf( '<div class="hag-check-result"><p class="hag-check-%s">%s</p></div>', esc_attr( $class ), esc_html( $text ) );
	}

	/**
	 * The full list under Details, and the "Clear the list" link.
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
				return $b['count'] <=> $a['count'];
			}
		);
		echo '<table class="widefat striped hag-outgoing"><thead><tr>';
		foreach ( array( __( 'Server', 'helloadmin-guard' ), __( 'Plugin', 'helloadmin-guard' ), __( 'Where', 'helloadmin-guard' ), __( 'Average / longest', 'helloadmin-guard' ), __( 'Connection', 'helloadmin-guard' ), __( 'Last', 'helloadmin-guard' ) ) as $head ) {
			printf( '<th scope="col">%s</th>', esc_html( $head ) );
		}
		echo '</tr></thead><tbody>';
		foreach ( $list as $entry ) {
			$errors = $entry['errors'] ? ' ' . sprintf( /* translators: %d: failed requests. */ _n( '(%d failed)', '(%d failed)', $entry['errors'], 'helloadmin-guard' ), $entry['errors'] ) : '';
			printf(
				'<tr><td>%s</td><td>%s</td><td>%s</td><td>%s</td><td>%s</td><td>%s</td></tr>',
				esc_html( $entry['host'] . ( self::is_wordpress_org( $entry['host'] ) ? ' (WordPress.org)' : ( self::is_this_site( $entry['host'] ) ? ' ' . __( '(this site)', 'helloadmin-guard' ) : '' ) ) ),
				esc_html( self::who_name( $entry['who'] ) ),
				esc_html( self::where_text( $entry['where'] ) . $errors ),
				esc_html( sprintf( /* translators: 1: average time, 2: longest time, in milliseconds. */ __( '%1$d / %2$d ms', 'helloadmin-guard' ), (int) round( $entry['ms'] / max( 1, $entry['count'] ) ), $entry['max'] ) ),
				esc_html( self::connection( $entry ) ),
				esc_html( Mail::time( $entry['last'] ) )
			);
		}
		echo '</tbody></table>';
		printf(
			'<p><a class="button" href="%s">%s</a></p>',
			esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=' . self::ACTION ), self::ACTION ) ),
			esc_html__( 'Clear the list', 'helloadmin-guard' )
		);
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
		delete_option( self::OPTION );
		wp_safe_redirect( add_query_arg( array( 'page' => Admin_Page::SLUG ), admin_url( 'admin.php' ) ) . '#hag-outgoing' );
		exit;
	}
}
