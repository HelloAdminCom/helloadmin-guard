<?php
/**
 * Setting: the REST API index does not list routes and namespaces to visitors who are not logged in.
 *
 * @package HelloAdmin\Guard
 */

namespace HelloAdmin\Guard\Features;

use HelloAdmin\Guard\Feature;
use HelloAdmin\Guard\Probe;
use HelloAdmin\Guard\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * /wp-json/ lists every namespace (yoast/v1, wc/v3, contact-form-7/v1...), which is a ready list of installed plugins.
 * The routes themselves keep working: forms, shops and the block editor are not affected.
 */
class Hide_Rest_Index extends Feature {

	/**
	 * Set when this request's namespace root was answered with 404.
	 *
	 * @var bool
	 */
	private $hidden = false;

	/**
	 * Setting key.
	 *
	 * @return string
	 */
	public function id() {
		return 'hide_rest_index';
	}

	/**
	 * Title next to the toggle.
	 *
	 * @return string
	 */
	public function title() {
		return __( 'Hide the REST API index', 'helloadmin-guard' );
	}

	/**
	 * What it does.
	 *
	 * @return string
	 */
	public function what() {
		return __( 'For visitors who are not logged in, /wp-json/ no longer lists the namespaces and routes of the REST API. That list names most installed plugins (yoast/v1, wc/v3, contact-form-7/v1). Namespace roots like /wp-json/yoast/v1 answer 404, the same as for a plugin that is not installed, so a bot cannot test plugin names one by one. The Link header and the <link> tag that point to the API are removed too. The API itself keeps working. A bot that knows an exact route of a plugin still gets its answer, and plugin names stay visible in the page source (/wp-content/plugins/...): this removes the easy list, not the plugins. What really matters is the plugin version, see "Hide files that show versions".', 'helloadmin-guard' );
	}

	/**
	 * What may break.
	 *
	 * @return string
	 */
	public function may_break() {
		return __( 'If you use tools that discover the API through the /wp-json/ root or the Link header without logging in, for example some headless front ends or API explorers, they stop working. Forms, shops, the block editor and the mobile app use the routes directly and keep working.', 'helloadmin-guard' );
	}

	/**
	 * How to undo.
	 *
	 * @return string
	 */
	public function undo() {
		return __( 'Turn this off and save. The index and the links come back at once.', 'helloadmin-guard' );
	}

	/**
	 * Topic.
	 *
	 * @return string
	 */
	public function group() {
		return 'leaks';
	}

	/**
	 * Article with details.
	 *
	 * @return string
	 */
	public function learn_more() {
		return 'https://helloadmin.com/wordpress-site-from-the-outside-12-checks/#plugins';
	}

	/**
	 * REST namespaces that look planted: a random hex part in the name (the SocGholish fake plugin registers routes
	 * like /wp-json/<words>-<hex>/v1/<hex>), or route code that lives in the uploads folder or in eval()'d code.
	 * Each warning names the file that registered the route, so the admin can see which plugin it is.
	 *
	 * @return string[]
	 */
	public function warnings() {
		if ( ! function_exists( 'rest_get_server' ) ) {
			return array();
		}
		// Loading every route and reading each handler is not free on sites with many plugins: the result is kept
		// for an hour and rebuilt when the set of active plugins, the theme or the must-use plugins change.
		$key    = 'helloadmin_guard_rest_ns_' . md5( (string) wp_json_encode( array( get_option( 'active_plugins' ), get_site_option( 'active_sitewide_plugins' ), get_stylesheet(), array_keys( (array) get_mu_plugins() ), HELLOADMIN_GUARD_VERSION, get_locale() ) ) );
		$cached = get_transient( $key );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$warnings = $this->find_odd_namespaces();
		set_transient( $key, $warnings, HOUR_IN_SECONDS );
		return $warnings;
	}

	/**
	 * Looks through all REST routes for the namespaces described in warnings().
	 *
	 * @return string[]
	 */
	private function find_odd_namespaces() {
		$uploads  = wp_normalize_path( (string) wp_get_upload_dir()['basedir'] );
		$found    = array();
		$warnings = array();
		foreach ( rest_get_server()->get_routes() as $route => $handlers ) {
			$parts     = explode( '/', ltrim( (string) $route, '/' ), 3 );
			$namespace = $parts[0] . '/' . ( isset( $parts[1] ) ? $parts[1] : '' );
			// The namespace root is WordPress's own index route: its code is in core, not in the plugin.
			if ( isset( $found[ $namespace ] ) || '/' === $namespace || untrailingslashit( (string) $route ) === '/' . $namespace ) {
				continue;
			}
			$file   = self::handler_file( (array) $handlers );
			$random = (bool) preg_match( '/(?=[0-9a-f]*[0-9])(?=[0-9a-f]*[a-f])[0-9a-f]{6,}/', $parts[0] );
			$odd    = '' !== $file && ( false !== strpos( $file, "eval()'d code" ) || ( '' !== $uploads && 0 === strpos( $file, $uploads ) ) );
			if ( ! $random && ! $odd ) {
				continue;
			}
			$found[ $namespace ] = true;
			$where               = '' !== $file ? self::short_path( $file ) : __( 'unknown file', 'helloadmin-guard' );
			$warnings[]          = $odd
				/* translators: 1: REST namespace, 2: file path. */
				? sprintf( __( 'The REST namespace %1$s runs code from %2$s, which is not a plugin or theme folder. Malware adds its own API routes this way. Check this file.', 'helloadmin-guard' ), $namespace, $where )
				/* translators: 1: REST namespace, 2: file path. */
				: sprintf( __( 'The REST namespace %1$s has a random-looking name, like the fake plugins of the SocGholish malware. It is registered in %2$s. If you do not know this plugin, check it.', 'helloadmin-guard' ), $namespace, $where );
		}
		return $warnings;
	}

	/**
	 * File of the first route handler callback.
	 *
	 * @param array<mixed> $handlers Route handlers.
	 * @return string Normalized path, or empty when unknown.
	 */
	private static function handler_file( array $handlers ) {
		foreach ( $handlers as $handler ) {
			$callback = is_array( $handler ) && isset( $handler['callback'] ) ? $handler['callback'] : null;
			try {
				if ( is_array( $callback ) && 2 === count( $callback ) && ( is_object( $callback[0] ) || is_string( $callback[0] ) ) && is_string( $callback[1] ) && method_exists( $callback[0], $callback[1] ) ) {
					$reflection = new \ReflectionMethod( $callback[0], $callback[1] );
				} elseif ( $callback instanceof \Closure || ( is_string( $callback ) && function_exists( $callback ) ) ) {
					$reflection = new \ReflectionFunction( $callback );
				} else {
					continue;
				}
			} catch ( \ReflectionException $e ) {
				continue;
			}
			$file = $reflection->getFileName();
			return is_string( $file ) ? wp_normalize_path( $file ) : '';
		}
		return '';
	}

	/**
	 * Path relative to the site folder when possible.
	 *
	 * @param string $file Normalized full path.
	 * @return string
	 */
	private static function short_path( $file ) {
		$root = wp_normalize_path( ABSPATH );
		return 0 === strpos( $file, $root ) ? substr( $file, strlen( $root ) ) : $file;
	}

	/**
	 * Is the index hidden from visitors?
	 *
	 * @return bool|null
	 */
	public function probe() {
		$answer = Probe::request( '/?rest_route=/' );
		if ( null === $answer ) {
			return null;
		}
		if ( 200 !== $answer['code'] ) {
			return true;
		}
		$index = json_decode( $answer['body'], true );
		return ! ( is_array( $index ) && ! empty( $index['namespaces'] ) && count( (array) $index['namespaces'] ) > 1 );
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
		return 65;
	}

	/**
	 * Adds the hooks.
	 *
	 * @param Settings $settings Plugin settings.
	 * @return void
	 */
	public function enable( Settings $settings ) {
		add_filter( 'rest_index', array( $this, 'trim_index' ), 10, 2 );
		add_filter( 'rest_namespace_index', array( $this, 'hide_namespace' ), 10, 2 );
		add_filter( 'rest_post_dispatch', array( $this, 'drop_allow_header' ), 20 );
		remove_action( 'wp_head', 'rest_output_link_wp_head', 10 );
		remove_action( 'template_redirect', 'rest_output_link_header', 11 );
	}

	/**
	 * /wp-json/yoast/v1 and other namespace roots answer 404 to visitors, the same as for a plugin that is not there,
	 * so a bot cannot test a list of plugin names one by one. Routes inside the namespace keep working.
	 *
	 * @param \WP_REST_Response     $response Namespace index response.
	 * @param \WP_REST_Request|null $request  Request.
	 * @return \WP_REST_Response
	 */
	public function hide_namespace( $response, $request = null ) {
		if ( is_user_logged_in() || ! $response instanceof \WP_REST_Response || ! self::for_visitor( $request ) ) {
			return $response;
		}
		// Exactly the answer WordPress gives for a namespace that does not exist, in the site language.
		$error        = new \WP_Error(
			'rest_no_route',
			translate( 'No route was found matching the URL and request method.', 'default' ), // phpcs:ignore WordPress.WP.I18n -- the core message, so the answer cannot be told apart from a missing namespace.
			array( 'status' => 404 )
		);
		$this->hidden = true;
		return rest_convert_error_to_response( $error );
	}

	/**
	 * WordPress adds "Allow: GET" for a namespace that exists; a missing one has no such header.
	 *
	 * @param mixed $response Response about to be sent.
	 * @return mixed
	 */
	public function drop_allow_header( $response ) {
		if ( $this->hidden && $response instanceof \WP_REST_Response ) {
			$headers = $response->get_headers();
			unset( $headers['Allow'] );
			$response->set_headers( $headers );
			$this->hidden = false; // One answer per hidden root; a batch call may send more after it.
		}
		return $response;
	}

	/**
	 * Keeps only the site name, URL and description in the index for visitors.
	 *
	 * @param \WP_REST_Response     $response Index response.
	 * @param \WP_REST_Request|null $request  Request.
	 * @return \WP_REST_Response
	 */
	public function trim_index( $response, $request = null ) {
		if ( is_user_logged_in() || ! $response instanceof \WP_REST_Response || ! self::for_visitor( $request ) ) {
			return $response;
		}
		$data = (array) $response->get_data();
		$response->set_data( array_intersect_key( $data, array_flip( array( 'name', 'description', 'url', 'home' ) ) ) );
		return $response;
	}

	/**
	 * Whether the answer goes to a visitor over HTTP. Code that reads the index inside PHP gets it in full: WooCommerce
	 * builds its wp wc commands from the routes in the index, and WP-CLI runs without a logged-in user.
	 *
	 * @param \WP_REST_Request|null $request Request, null when a filter call does not pass one.
	 * @return bool
	 */
	private static function for_visitor( $request ) {
		return ! $request instanceof \WP_REST_Request || self::from_http( $request );
	}
}
