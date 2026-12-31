<?php
/**
 * Setting: the REST API answers only logged-in users: the core routes, or all routes except a list.
 *
 * @package HelloAdmin\Guard
 */

namespace HelloAdmin\Guard\Features;

use HelloAdmin\Guard\Feature;
use HelloAdmin\Guard\Probe;
use HelloAdmin\Guard\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * By default anyone can read /wp-json/wp/v2/: posts, pages, categories, search, and /wp/v2/media with the address
 * of every uploaded file, also files that no page links to. A normal site needs none of this for its visitors:
 * the block editor and the admin area are used logged in.
 *
 * First mode (default): only the core namespaces are closed. oEmbed and the routes of plugins stay open.
 * Second mode: every namespace is closed, except the ones ticked on the card, and the single routes a plugin made
 * public (no permission check, or __return_true), which stay open in any case. The card offers the KNOWN
 * namespaces, which visitors or outside services use although their routes check something of their own (ticked),
 * and the namespaces with public routes (unticked: only those routes stay open, a tick opens the whole namespace).
 * A namespace that shows up after the last save gets the same default. Namespace roots (/wp-json/yoast/v1) are left to "Hide the REST API
 * index", so a closed plugin does not answer 401 where a missing one answers 404.
 *
 * In both modes routes listed under "Close for visitors" answer 401, also when a plugin made them public: for a hole
 * in a plugin route until its fix is out. Closing wins over "Keep open", ticked namespaces and public routes.
 *
 * Each request of a batch call (/batch/v1) is checked on its own. Requests that a plugin runs from PHP on a normal
 * page (rest_do_request) are not touched.
 */
class Rest_For_Users extends Feature {

	/**
	 * Core namespaces closed for visitors who are not logged in.
	 */
	const CORE = array( 'wp/v2', 'wp-site-health/v1', 'wp-block-editor/v1', 'wp-abilities/v1' );

	/**
	 * Only the core namespaces are closed.
	 */
	const MODE_CORE = 'core';

	/**
	 * Every namespace is closed, except the ticked ones.
	 */
	const MODE_ALL = 'all';

	/**
	 * Namespaces that visitors or outside services use, although their routes run a permission check of their own,
	 * so the check for public routes cannot see it. Ticked by default when they are on the site.
	 * Checked on a test site (03.12.2026): the 100 most popular plugins on WordPress.org, the browser calls of
	 * a guest and the code of each permission check. A value "connects:Name" means an outside service calls the
	 * site with its own key, signature or token (webhooks, OAuth sign-in callbacks, remote apps).
	 * WS Form and Easy Digital Downloads added 14.12.2026 (guest form submit, cart add, PayPal/Square webhooks
	 * answered 401 in mode all on a test site).
	 */
	const KNOWN = array(
		'oembed/1.0'         => 'embedding your posts on other sites',
		'contact-form-7/v1'  => 'form submit',
		'wc/store'           => 'cart and checkout',
		'wc/store/v1'        => 'cart and checkout',
		'tribe/views/v2'     => 'calendar navigation',
		'paypal/v1'          => 'PayPal payment notifications',
		'payments/woopay'    => 'WooPay checkout',
		'fluent-smtp'        => 'Microsoft sign-in for Outlook',
		'jetpack/v4'         => 'connects:WordPress.com',
		'wpcom/v2'           => 'connects:WordPress.com',
		'wpcom/v3'           => 'connects:WordPress.com',
		'litespeed/v1'       => 'connects:QUIC.cloud',
		'litespeed/v3'       => 'connects:QUIC.cloud',
		'wordfence/v1'       => 'connects:Wordfence Central',
		'omapp/v1'           => 'connects:OptinMonster',
		'hostinger-reach/v1' => 'connects:Hostinger Reach',
		'sg-ai-studio'       => 'connects:SiteGround AI Studio',
		'cookie-notice/v1'   => 'connects:Cookie Compliance',
		'ws-form/v1'         => 'form submit',
		'edd'                => 'cart and checkout',
		'edd/webhooks/v1'    => 'PayPal and Square payment notifications',
	);

	/**
	 * Plugin folder (or folders: free and paid version) of each known namespace. Some plugins register their routes only outside wp-admin (WooCommerce
	 * starts the Store API only for the front end and REST requests), so the settings page shows a known namespace
	 * when its plugin is active, also when the routes are not there in wp-admin.
	 */
	const KNOWN_PLUGIN = array(
		'contact-form-7/v1'  => 'contact-form-7',
		'wc/store'           => 'woocommerce',
		'wc/store/v1'        => 'woocommerce',
		'tribe/views/v2'     => 'the-events-calendar',
		'paypal/v1'          => 'woocommerce-paypal-payments',
		'payments/woopay'    => 'woocommerce-payments',
		'fluent-smtp'        => 'fluent-smtp',
		'jetpack/v4'         => 'jetpack',
		'wpcom/v2'           => 'jetpack',
		'wpcom/v3'           => 'jetpack',
		'litespeed/v1'       => 'litespeed-cache',
		'litespeed/v3'       => 'litespeed-cache',
		'wordfence/v1'       => 'wordfence',
		'omapp/v1'           => 'optinmonster',
		'hostinger-reach/v1' => 'hostinger-reach',
		'sg-ai-studio'       => 'sg-ai-studio',
		'cookie-notice/v1'   => 'cookie-notice',
		'ws-form/v1'         => array( 'ws-form', 'ws-form-pro' ),
		'edd'                => array( 'easy-digital-downloads', 'easy-digital-downloads-pro' ),
		'edd/webhooks/v1'    => array( 'easy-digital-downloads', 'easy-digital-downloads-pro' ),
	);

	/**
	 * Option with the log of requests the second mode refused (not autoloaded).
	 */
	const LOG = 'helloadmin_guard_rest_blocked';

	/**
	 * The admin-post action that clears the log.
	 */
	const LOG_CLEAR = 'helloadmin_guard_rest_log_clear';

	/**
	 * How many addresses the log keeps; the ones seen longest ago go first.
	 */
	const LOG_MAX = 50;

	/**
	 * Whether the last is_public_route() call found a route for the address (see refuse()).
	 *
	 * @var bool
	 */
	private static $route_matched = false;

	/**
	 * Routes kept open, parsed on the first request.
	 *
	 * @var string[]|null
	 */
	private $open = null;

	/**
	 * Routes closed by hand, parsed together with $open.
	 *
	 * @var string[]
	 */
	private $closed = array();

	/**
	 * Decision per lowercase namespace in this request: true = the whole namespace is open for visitors.
	 *
	 * @var array<string, bool>
	 */
	private $namespace_open = array();

	/**
	 * Setting key.
	 *
	 * @return string
	 */
	public function id() {
		return 'rest_for_users';
	}

	/**
	 * Title next to the toggle.
	 *
	 * @return string
	 */
	public function title() {
		return __( 'Allow the REST API only to logged-in users', 'helloadmin-guard' );
	}

	/**
	 * What it does.
	 *
	 * @return string
	 */
	public function what() {
		return __( 'The plugin closes the core routes (/wp-json/wp/v2/...) to visitors who are not logged in. Without this anyone can get the list of posts, pages and categories, and the addresses of uploaded files, even those that nothing on the site links to.<br>• <strong>Core protection:</strong> forms, the shop, statistics and embedding of posts work as usual.<br>• <strong>Core and plugin protection:</strong> plugin routes stop answering too, for example those of SEO, analytics and redirect plugins. What stays open is the ticked plugins and the routes that plugins made public themselves.<br>Logged-in users, the block editor and application passwords are not affected.', 'helloadmin-guard' );
	}

	/**
	 * What may break.
	 *
	 * @return string
	 */
	public function may_break() {
		return __( '<br>• Everything that reads posts through the API without logging in stops working: headless sites (Next.js, Gatsby), your own mobile apps, live search, "Load more" buttons, sliders. Add the route they need to the "Open for visitors" field.<br>• "Core protection" does not close security holes in plugins themselves.<br>• In the "Core and plugin protection" mode forms, the cart and outside services may stop working if their plugin is not ticked. After turning it on, check the site as an ordinary visitor.', 'helloadmin-guard' );
	}

	/**
	 * How to undo.
	 *
	 * @return string
	 */
	public function undo() {
		return __( 'Turn this setting off: the routes answer visitors again at once.', 'helloadmin-guard' );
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
	 * Risk while off.
	 *
	 * @return string
	 */
	public function risk() {
		return 'low';
	}

	/**
	 * Place on the tab: right after the REST index.
	 *
	 * @return int
	 */
	public function priority() {
		return 211; // Last in the list: the hardest to understand, 1 point.
	}

	/**
	 * Mode, the namespaces to keep open in the second mode, and own routes.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function fields() {
		$fields = array(
			'mode' => array(
				'label'   => __( 'Mode', 'helloadmin-guard' ),
				'type'    => 'radio',
				'default' => self::MODE_CORE,
				'options' => array(
					self::MODE_CORE => __( 'Core protection', 'helloadmin-guard' ),
					self::MODE_ALL  => __( 'Core and plugin protection', 'helloadmin-guard' ),
				),
				'notes'   => array(
					self::MODE_CORE => __( 'Closes the standard WordPress routes. Suits most sites.', 'helloadmin-guard' ),
					self::MODE_ALL  => __( 'Closes plugin routes too, except the ones ticked below. For experienced admins.', 'helloadmin-guard' ),
				),
			),
		);
		$first  = true;
		$groups = self::groups_of( self::candidates() );
		$owner  = null;
		$reason = null;
		foreach ( self::candidates() as $namespace => $found ) {
			// KNOWN keys are lowercase, like the cache in keeps_open(); routes are read with the registered case.
			$known  = isset( self::KNOWN[ strtolower( $namespace ) ] );
			$field  = array(
				'label'        => $namespace,
				'label_strong' => self::short_name( $found['owner'] ),
				'type'         => 'checkbox',
				'default'      => $known ? '1' : '0',
			);
			$field += $known ? self::known_notes( $namespace, $found ) : array(
				'description'         => self::open_count( $found, false ),
				'description_checked' => self::open_count( $found, true ),
			);
			// Several namespaces of one plugin (wc/store and wc/store/v1, jetpack/v4 and wpcom/v2) are equal, none of
			// them stands for the whole plugin: the name is a line of its own, the boxes stand under it. A note equal to
			// the one above is shown once.
			$name = $field['label_strong'];
			if ( '' !== $name && $groups[ $name ] > 1 ) {
				$field['label_strong'] = '';
				$field['under']        = $name;
				if ( $owner !== $name ) {
					$field['heading'] = $name;
				} elseif ( $known && $reason === $field['description_checked'] ) {
					$field['description_checked'] = '';
				}
			}
			$owner  = $name;
			$reason = $known ? self::known_reason( strtolower( $namespace ) ) : null;
			if ( $first ) {
				$field['group']      = self::with_total( __( 'Plugins to keep open', 'helloadmin-guard' ), self::candidates() );
				$field['show_when']  = array( 'mode' => self::MODE_ALL );
				$field['group_hint'] = array(
					__( 'Tick the plugins that visitors or outside services need.', 'helloadmin-guard' ),
					array( __( 'Ticked:', 'helloadmin-guard' ), __( 'open in full.', 'helloadmin-guard' ) ),
					array( __( 'Unticked:', 'helloadmin-guard' ), __( 'only the routes that the plugin made public itself are open.', 'helloadmin-guard' ) ),
				);
				$field['rows_more']  = 5;
				$first               = false;
			}
			$fields[ self::field_name( $namespace ) ] = $field;
		}
		$fields['closes']    = self::closes_field();
		$fields['blocked']   = $this->blocked_field();
		$fields['keep_open'] = array(
			'label'            => __( 'Open for visitors', 'helloadmin-guard' ),
			'type'             => 'text',
			'default'          => '',
			'description_more' => 1,
			'description'      => array(
				/* translators: keep the ** around the word: it is shown in bold. */
				__( 'Routes **open** for everyone in any mode.', 'helloadmin-guard' ),
				__( 'If there are several routes, separate them with commas.', 'helloadmin-guard' ),
				__( '**For example:** /wp/v2/posts, /wp/v2/search, /yoast/v1/get_head, /contact-form-7/v1/contact-forms', 'helloadmin-guard' ),
				__( 'A route **opens** every address under it as well, that is, the ones that continue it after a slash: /wp/v2/posts opens /wp/v2/posts/123 too, and /wp/v2 opens every core route with this start (that undoes the protection of the core routes). Only whole parts between slashes count: /wp/v2/post opens neither /wp/v2/posts nor anything else.', 'helloadmin-guard' ),
				/* translators: keep the ** around the words: they are shown in bold. */
				__( '**Core protection:** enter only core routes. Plugin routes are open in this mode anyway.', 'helloadmin-guard' ),
				/* translators: keep the ** around the words: they are shown in bold. */
				__( '**Core and plugin protection:** you can enter any route, of the core or of a plugin.', 'helloadmin-guard' ),
				array( __( 'Note:', 'helloadmin-guard' ), __( 'on most sites this field stays empty. It is filled in only when visitors who are not logged in read the site through the core API: a headless front end (Next.js, Gatsby, a mobile app), a theme or plugin that loads posts in the browser through /wp/v2/ ("Load more" buttons, infinite scroll, live search, post sliders and filters), or an outside service that reads posts through the REST API without logging in (an app, an aggregator, a newsletter service).', 'helloadmin-guard' ) ),
			),
		);
		$fields['close']     = array(
			'label'            => __( 'Close for visitors', 'helloadmin-guard' ),
			'type'             => 'text',
			'default'          => '',
			'description_more' => 1,
			'description'      => array(
				/* translators: keep the ** around the word: it is shown in bold. */
				__( 'Routes **closed** for visitors who are not logged in, in any mode.', 'helloadmin-guard' ),
				__( 'If there are several routes, separate them with commas.', 'helloadmin-guard' ),
				__( '**For example:** /wp/v2/posts, /wp/v2/search, /yoast/v1/get_head, /contact-form-7/v1/contact-forms', 'helloadmin-guard' ),
				__( 'A route **closes** every address under it as well, that is, the ones that continue it after a slash: /yoast/v1/get_head closes /yoast/v1/get_head/123 too, and /yoast/v1 closes every route of the plugin under that prefix. Only whole parts between slashes count: /yoast/v1/get closes neither /yoast/v1/get_head nor anything else.', 'helloadmin-guard' ),
				/* translators: keep the ** around the words: they are shown in bold. */
				__( 'A route in both fields, "Open for visitors" and "Close for visitors", stays **closed**.', 'helloadmin-guard' ),
				array( __( 'Note:', 'helloadmin-guard' ), __( 'by default this field is empty. It is used for a while only: as long as a hole found in a plugin route has no fix. All that time keep the potentially dangerous route closed. When the plugin developer releases the fix, update the plugin, then remove the route you added.', 'helloadmin-guard' ) ),
			),
		);
		return $fields;
	}

	/**
	 * Why a known namespace is ticked, in the admin language.
	 *
	 * @param string $rest_ns Namespace from KNOWN.
	 * @return string
	 */
	private static function known_reason( $rest_ns ) {
		$key = isset( self::KNOWN[ $rest_ns ] ) ? self::KNOWN[ $rest_ns ] : '';
		if ( 0 === strpos( $key, 'connects:' ) ) {
			/* translators: %s: name of an outside service, for example WordPress.com or PayPal. */
			return sprintf( __( 'connection with %s', 'helloadmin-guard' ), substr( $key, 9 ) );
		}
		$reasons = array(
			'embedding your posts on other sites'     => __( 'embedding your posts on other sites', 'helloadmin-guard' ),
			'form submit'                             => __( 'sending the form', 'helloadmin-guard' ),
			'cart and checkout'                       => __( 'cart and checkout', 'helloadmin-guard' ),
			'calendar navigation'                     => __( 'calendar navigation', 'helloadmin-guard' ),
			'PayPal payment notifications'            => __( 'PayPal payment notifications', 'helloadmin-guard' ),
			'PayPal and Square payment notifications' => __( 'PayPal and Square payment notifications', 'helloadmin-guard' ),
			'WooPay checkout'                         => __( 'payment through WooPay', 'helloadmin-guard' ),
			'Microsoft sign-in for Outlook'           => __( 'Microsoft sign-in when connecting Outlook', 'helloadmin-guard' ),
		);
		return isset( $reasons[ $key ] ) ? $reasons[ $key ] : '';
	}

	/**
	 * Notes of a known namespace. Ticked: what it is for. Unticked: what stops, by the facts: the routes that the plugin
	 * made public itself stay open (the form of Contact Form 7 still sends), so "will close" stands only where
	 * none is public.
	 *
	 * @param string                                                     $rest_ns Namespace.
	 * @param array{owner: string, public: int, total: int, offer: bool} $found   Entry from candidates().
	 * @return array<string, string>
	 */
	private static function known_notes( $rest_ns, array $found ) {
		$reason = self::known_reason( strtolower( $rest_ns ) );
		if ( ! $found['total'] ) {
			// Its routes are not there in wp-admin (the WooCommerce cart), so they cannot be counted.
			$off  = $reason . ' · ' . __( 'only public routes are open', 'helloadmin-guard' );
			$tone = 'warn';
		} elseif ( $found['public'] ) {
			$off  = $reason . ' · ' . self::open_count( $found, false );
			$tone = $found['public'] < $found['total'] ? 'warn' : '';
		} else {
			/* translators: %s: what the closed routes are for, for example "calendar navigation". */
			$off  = sprintf( __( 'will close: %s', 'helloadmin-guard' ), $reason );
			$tone = 'bad';
		}
		return array(
			'description'         => $off,
			'description_checked' => $reason,
			'tone_off'            => $tone,
		);
	}

	/**
	 * How many routes of a namespace are open in the second mode: "open routes: 3 of 72" while the box is unticked
	 * (only the public ones), "open routes: 72 of 72" once it is ticked. Counts paths: a path with a public GET and a
	 * closed POST counts as open (the POST still answers 401 in the second mode). The namespace root does not count.
	 *
	 * @param array{owner: string, public: int, total: int, offer: bool} $found  Entry from candidates().
	 * @param bool                                                       $ticked Count for the ticked box.
	 * @return string
	 */
	private static function open_count( array $found, $ticked ) {
		/* translators: 1: number of routes open to visitors, 2: number of all routes of the plugin namespace. */
		return sprintf( __( 'open routes: %1$d of %2$d', 'helloadmin-guard' ), $ticked ? $found['total'] : $found['public'], $found['total'] );
	}




	/**
	 * Text field for the second mode: the requests it refused, newest first, each with a button that adds its
	 * route to "Open for visitors" (the admin saves the card to apply it).
	 *
	 * @return array<string, mixed>
	 */
	private function blocked_field() {
		$log   = self::read_log();
		$items = $log['items'];
		uasort(
			$items,
			static function ( $a, $b ) {
				return $b['last'] <=> $a['last'];
			}
		);
		$names = array();
		foreach ( self::namespaces() as $namespace => $found ) {
			$names[ strtolower( (string) $namespace ) ] = self::short_name( $found['owner'] );
		}
		$open   = self::routes( $this->saved_value( 'keep_open', '' ) );
		$closed = self::routes( $this->saved_value( 'close', '' ) );
		$input  = Settings::OPTION . '[fields][' . $this->id() . '][keep_open]';
		$rows   = array();
		foreach ( $items as $item ) {
			$route = self::route_to_open( $item['path'] );
			$name  = isset( $names[ strtolower( $item['ns'] ) ] ) ? $names[ strtolower( $item['ns'] ) ] : '';
			/* translators: 1: date, 2: time. */
			$when = sprintf( __( '%1$s at %2$s', 'helloadmin-guard' ), wp_date( (string) get_option( 'date_format' ), $item['last'] ), wp_date( (string) get_option( 'time_format' ), $item['last'] ) );
			// "Close for visitors" wins over everything: such a row was logged before the route was closed by hand.
			$is_shut = self::is_listed( strtolower( $item['path'] ), $closed );
			$is_on   = ! $is_shut && ( $this->keeps_open( $item['ns'] ) || self::is_listed( strtolower( $item['path'] ), $open ) );
			$done    = $is_on ? __( 'already open', 'helloadmin-guard' ) : '';
			if ( $is_shut ) {
				$done = __( 'closed by hand', 'helloadmin-guard' );
			}
			$rows[] = array(
				'strong'     => '' !== $name ? $name : $item['ns'],
				'label'      => $item['method'] . ' ' . $item['path'],
				/* translators: 1: date and time, 2: number of attempts, 3: number of visitors, 4: number of requests from the pages of this site. */
				'note'       => sprintf( __( 'last time %1$s · attempts: %2$d · visitors: %3$d · from the pages of the site: %4$d', 'helloadmin-guard' ), $when, $item['hits'], $item['visitors'], $item['own'] ),
				'note_class' => 'hag-log-note',
				'action'     => $is_on || $is_shut ? array() : array(
					'route'  => $route,
					'target' => $input,
				),
				'done'       => $done,
			);
		}
		$links = array();
		if ( $rows ) {
			$links[] = array(
				'url'     => wp_nonce_url( admin_url( 'admin-post.php?action=' . self::LOG_CLEAR ), self::LOG_CLEAR ),
				'text'    => __( 'Clear the log', 'helloadmin-guard' ),
				'confirm' => __( 'The log of blocked requests is deleted. The settings do not change. Go on?', 'helloadmin-guard' ),
			);
		}
		return array(
			'label'      => __( 'Blocked requests', 'helloadmin-guard' ),
			'type'       => 'info',
			'show_when'  => array( 'mode' => self::MODE_ALL ),
			'group_hint' => array(
				__( 'Requests of visitors to closed plugin routes, newest on top. If something the site needs is blocked (a form, a filter, a chat), press "Keep open", then "Save".', 'helloadmin-guard' ),
				__( '"From the pages of the site" means requests with the key that the site gives to its scripts. Most likely these are ordinary visitors and not bots. IP addresses are not stored.', 'helloadmin-guard' ),
			),
			'rows'       => $rows,
			'rows_more'  => 5,
			'links'      => $links,
			'empty'      => __( 'Nothing has been blocked yet.', 'helloadmin-guard' ),
		);
	}

	/**
	 * The part of an address to open: up to the first part that is only digits (an ID), so /wc/store/v1/products/123
	 * opens /wc/store/v1/products and every product.
	 *
	 * @param string $path Address of the request.
	 * @return string
	 */
	private static function route_to_open( $path ) {
		$keep = array();
		foreach ( explode( '/', trim( strtolower( $path ), '/' ) ) as $part ) {
			if ( '' === $part || ctype_digit( $part ) ) {
				break;
			}
			$keep[] = $part;
		}
		return '/' . implode( '/', $keep );
	}

	/**
	 * Whether a lowercase address is covered by one of the routes (the address itself or one under it).
	 *
	 * @param string   $path   Lowercase address.
	 * @param string[] $routes Routes.
	 * @return bool
	 */
	private static function is_listed( $path, array $routes ) {
		foreach ( $routes as $route ) {
			if ( $path === $route || 0 === strpos( $path, $route . '/' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * How many namespaces of a list belong to each plugin name.
	 *
	 * @param array<string, array{owner: string, public: int, total: int, offer: bool}> $namespaces Namespaces.
	 * @return array<string, int>
	 */
	private static function groups_of( array $namespaces ) {
		return array_count_values( array_map( array( __CLASS__, 'short_name' ), array_column( $namespaces, 'owner' ) ) );
	}

	/**
	 * Heading of a list with its size: "The rest will close (5 plugins, 320 routes)". Plugins are counted by name (a
	 * namespace with no known owner counts on its own), routes summed.
	 *
	 * @param string                                                                    $title Heading.
	 * @param array<string, array{owner: string, public: int, total: int, offer: bool}> $namespaces Namespaces.
	 * @return string
	 */
	private static function with_total( $title, array $namespaces ) {
		$names  = array();
		$routes = 0;
		foreach ( $namespaces as $namespace => $found ) {
			$name    = self::short_name( $found['owner'] );
			$names[] = '' !== $name ? $name : $namespace;
			$routes += $found['total'];
		}
		$plugins = count( array_unique( $names ) );
		return sprintf(
			/* translators: 1: heading of a list, 2: number of plugins with the word, for example "5 plugins"; 3: number of routes with the word, for example "320 routes". */
			__( '%1$s (%2$s, %3$s)', 'helloadmin-guard' ),
			$title,
			/* translators: %d: number of plugins. */
			sprintf( _n( '%d plugin', '%d plugins', $plugins, 'helloadmin-guard' ), $plugins ),
			/* translators: %d: number of REST API routes. */
			sprintf( _n( '%d route', '%d routes', $routes, 'helloadmin-guard' ), $routes )
		);
	}

	/**
	 * Text field under the boxes, for the second mode only: plugins whose routes all close for visitors, so the admin
	 * sees them before saving, not after something stops working. Built from the same cached list as the boxes.
	 *
	 * @return array<string, mixed>
	 */
	private static function closes_field() {
		$rows   = array();
		$groups = self::groups_of( self::closing() );
		$owner  = null;
		foreach ( self::closing() as $namespace => $found ) {
			$name    = self::short_name( $found['owner'] );
			$several = '' !== $name && $groups[ $name ] > 1;
			$more    = $several && $owner === $name;
			$owner   = $name;
			$rows[]  = array(
				'strong'  => $several ? '' : $name,
				'heading' => $several && ! $more ? $name : '',
				'label'   => $namespace,
				/* translators: 1: number of routes closed for visitors, 2: number of all routes of the plugin namespace. */
				'note'    => sprintf( __( 'closed routes: %1$d of %2$d', 'helloadmin-guard' ), $found['total'], $found['total'] ),
				'more'    => $more,
			);
		}
		$hint  = array();
		$after = array();
		if ( $rows ) {
			$hint  = array( __( 'The routes of these plugins close to visitors who are not logged in.', 'helloadmin-guard' ) );
			$after = array(
				sprintf(
					/* translators: %s: address of a REST API namespace from the list above, for example /yoast/v1. */
					__( 'If the site needs one of them, add its address to the "Open for visitors" field, for example %s.', 'helloadmin-guard' ),
					'/' . $rows[0]['label']
				),
			);
		}
		return array(
			'label'      => $rows ? self::with_total( __( 'The rest will close', 'helloadmin-guard' ), self::closing() ) : __( 'The rest will close', 'helloadmin-guard' ),
			'type'       => 'info',
			'show_when'  => array( 'mode' => self::MODE_ALL ),
			'group_hint' => $hint,
			'after'      => $after,
			'rows'       => $rows,
			'rows_more'  => 5,
			'empty'      => __( 'There are no other plugin routes, nothing else closes.', 'helloadmin-guard' ),
		);
	}

	/**
	 * Option field of a namespace: open_ + letters and numbers, the rest as underscores.
	 *
	 * @param string $rest_ns Namespace.
	 * @return string
	 */
	private static function field_name( $rest_ns ) {
		// The hash keeps namespaces apart that differ only in their punctuation (my-plugin/v1, my_plugin/v1).
		$key = strtolower( $rest_ns );
		return 'open_' . trim( (string) preg_replace( '/[^a-z0-9]+/', '_', $key ), '_' ) . '_' . substr( md5( $key ), 0, 6 );
	}

	/**
	 * Plugin namespaces on this site that are offered to keep open: namespace => name of the plugin and how many
	 * of its routes are open.
	 *
	 * @return array<string, array{owner: string, public: int, total: int, offer: bool}>
	 */
	private static function candidates() {
		return array_filter(
			self::namespaces(),
			static function ( $found ) {
				return $found['offer'];
			}
		);
	}

	/**
	 * Plugin namespaces whose routes all close in the second mode: not offered to keep open, at least one route.
	 *
	 * @return array<string, array{owner: string, public: int, total: int, offer: bool}>
	 */
	private static function closing() {
		return array_filter(
			self::namespaces(),
			static function ( $found ) {
				return ! $found['offer'] && $found['total'] > 0;
			}
		);
	}

	/**
	 * Every plugin namespace on this site with its owner and route counts; 'offer' marks the ones offered to keep
	 * open. Builds the REST server only when the cached list is out of date.
	 *
	 * @return array<string, array{owner: string, public: int, total: int, offer: bool}>
	 */
	private static function namespaces() {
		static $found = null;
		if ( null !== $found ) {
			return $found;
		}
		// Loading every route is not free: kept for an hour, rebuilt when the plugins, the theme (child or parent) or
		// the admin's language change: plugin names come in the admin's language (the same rule as the warnings of
		// "Hide the REST API index").
		$key    = 'helloadmin_guard_rest_list_' . md5( (string) wp_json_encode( array( get_option( 'active_plugins' ), get_site_option( 'active_sitewide_plugins' ), get_stylesheet(), get_template(), array_keys( (array) get_mu_plugins() ), HELLOADMIN_GUARD_VERSION, get_user_locale() ) ) );
		$cached = get_transient( $key );
		if ( is_array( $cached ) ) {
			$found = $cached;
			return $found;
		}
		$found = self::find_namespaces();
		set_transient( $key, $found, HOUR_IN_SECONDS );
		return $found;
	}

	/**
	 * Builds the list for namespaces().
	 *
	 * @return array<string, array{owner: string, public: int, total: int, offer: bool}>
	 */
	private static function find_namespaces() {
		$found = array();
		if ( ! function_exists( 'rest_get_server' ) ) {
			return $found;
		}
		$server     = rest_get_server();
		$namespaces = $server->get_namespaces();
		sort( $namespaces );
		foreach ( $namespaces as $namespace ) {
			$namespace = (string) $namespace;
			if ( in_array( $namespace, self::CORE, true ) || 'batch/v1' === $namespace ) {
				continue;
			}
			$count               = self::count_routes( $server, $namespace );
			$found[ $namespace ] = array( 'owner' => self::owner( $server, $namespace ) ) + $count + array(
				'offer' => isset( self::KNOWN[ strtolower( $namespace ) ] ) || $count['public'] > 0,
			);
		}
		$active = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}
		$folders = array_map(
			static function ( $file ) {
				return (string) strtok( (string) $file, '/' );
			},
			$active
		);
		// Registered namespaces keep their case; KNOWN_PLUGIN keys are lowercase: compare in lowercase, no doubles.
		$registered = array_change_key_case( $found, CASE_LOWER );
		foreach ( self::KNOWN_PLUGIN as $namespace => $plugin_folders ) {
			// A free plugin and its paid version live in different folders: the first active one names the owner.
			$active_folders = array_values( array_intersect( (array) $plugin_folders, $folders ) );
			if ( ! isset( $registered[ strtolower( $namespace ) ] ) && $active_folders ) {
				$found[ $namespace ] = array(
					'owner'  => self::plugin_name( $active_folders[0] ),
					'public' => 0,
					'total'  => 0,
					'offer'  => true,
				);
			}
		}
		// By plugin name, so the namespaces of one plugin stand together; namespaces with no known owner go last.
		uksort(
			$found,
			static function ( $a, $b ) use ( $found ) {
				$name_a = strtolower( self::short_name( $found[ $a ]['owner'] ) );
				$name_b = strtolower( self::short_name( $found[ $b ]['owner'] ) );
				if ( ( '' === $name_a ) !== ( '' === $name_b ) ) {
					return '' === $name_a ? 1 : -1;
				}
				return array( $name_a, strtolower( (string) $a ) ) <=> array( $name_b, strtolower( (string) $b ) );
			}
		);
		return $found;
	}

	/**
	 * Plugin name without the tagline: "Complianz | GDPR/CCPA Cookie Consent" gives "Complianz".
	 * Cut at the first " | ", " – ", " — " or " - "; a name that would become empty stays whole.
	 *
	 * @param string $name Plugin name.
	 * @return string
	 */
	private static function short_name( $name ) {
		$short = trim( (string) preg_split( '/\s+[|\x{2013}\x{2014}-]\s+/u', (string) $name, 2 )[0] );
		return '' !== $short ? $short : trim( (string) $name );
	}

	/**
	 * How many routes of the namespace a plugin made public (no permission check, or __return_true), and of how many.
	 * The namespace root does not count, WordPress adds it to every namespace.
	 *
	 * @param \WP_REST_Server $server  REST server.
	 * @param string          $rest_ns Namespace.
	 * @return array{public: int, total: int}
	 */
	private static function count_routes( $server, $rest_ns ) {
		$public = 0;
		$total  = 0;
		$root   = '/' . $rest_ns;
		foreach ( $server->get_routes( $rest_ns ) as $route => $handlers ) {
			if ( untrailingslashit( (string) $route ) === $root ) {
				continue;
			}
			++$total;
			foreach ( (array) $handlers as $handler ) {
				$check = is_array( $handler ) && isset( $handler['permission_callback'] ) ? $handler['permission_callback'] : null;
				if ( null === $check || '__return_true' === $check ) {
					++$public;
					break;
				}
			}
		}
		return array(
			'public' => $public,
			'total'  => $total,
		);
	}

	/**
	 * Name of the plugin (or theme) whose code answers the routes of a namespace.
	 *
	 * @param \WP_REST_Server $server    REST server.
	 * @param string          $rest_ns Namespace.
	 * @return string Empty when unknown.
	 */
	private static function owner( $server, $rest_ns ) {
		$file = '';
		foreach ( $server->get_routes( $rest_ns ) as $route => $handlers ) {
			$root = '/' . $rest_ns;
			if ( untrailingslashit( (string) $route ) !== $root ) {
				$file = self::rest_handler_file( (array) $handlers );
				if ( '' !== $file ) {
					break;
				}
			}
		}
		if ( '' === $file ) {
			return 'oembed/1.0' === $rest_ns ? 'WordPress' : '';
		}
		$plugins = wp_normalize_path( WP_PLUGIN_DIR ) . '/';
		if ( 0 === strpos( $file, $plugins ) ) {
			return self::plugin_name( (string) strtok( substr( $file, strlen( $plugins ) ), '/' ) );
		}
		if ( 0 === strpos( $file, wp_normalize_path( ABSPATH . 'wp-includes/' ) ) ) {
			return 'WordPress';
		}
		if ( 0 === strpos( $file, wp_normalize_path( get_theme_root() ) . '/' ) ) {
			return (string) wp_get_theme()->get( 'Name' );
		}
		return basename( $file );
	}
	/**
	 * Name of an installed plugin by its folder, or the folder.
	 *
	 * @param string $folder Plugin folder.
	 * @return string
	 */
	private static function plugin_name( $folder ) {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		foreach ( get_plugins() as $plugin_file => $info ) {
			if ( strtok( (string) $plugin_file, '/' ) === $folder && ! empty( $info['Name'] ) ) {
				return (string) $info['Name'];
			}
		}
		return $folder;
	}

	/**
	 * Saved boxes of namespaces that are not on the site right now stay saved.
	 *
	 * @param string $field Saved field name.
	 * @return bool
	 */
	public function keeps_unlisted_field( $field ) {
		// The choice for a plugin that is switched off for a while comes back with it.
		return 0 === strpos( $field, 'open_' );
	}

	/**
	 * Keeps a known mode, a ticked or unticked box, and a clean list of routes: lowercase, each starting with
	 * a slash, letters, numbers and / _ - . only.
	 *
	 * @param string $field Field name.
	 * @param mixed  $value Raw value.
	 * @return string
	 */
	public function sanitize_field( $field, $value ) {
		if ( 'mode' === $field ) {
			return self::MODE_ALL === $value ? self::MODE_ALL : self::MODE_CORE;
		}
		if ( 0 === strpos( $field, 'open_' ) ) {
			return empty( $value ) ? '0' : '1';
		}
		return implode( ', ', self::routes( is_scalar( $value ) ? (string) $value : '' ) );
	}

	/**
	 * Parses the list of routes.
	 *
	 * @param string $value Comma or line separated routes.
	 * @return string[]
	 */
	private static function routes( $value ) {
		$routes = array();
		foreach ( preg_split( '/[\s,]+/', strtolower( $value ) ) as $route ) {
			$route = '/' . trim( (string) $route, '/' );
			if ( '/' !== $route && preg_match( '#^/[a-z0-9/_.-]+$#', $route ) ) {
				$routes[] = $route;
			}
		}
		return array_values( array_unique( $routes ) );
	}

	/**
	 * Is the list of posts closed for visitors?
	 *
	 * @return bool|null
	 */
	public function probe() {
		$answer = Probe::request( '/?rest_route=/wp/v2/media' );
		if ( null === $answer ) {
			return null;
		}
		return in_array( $answer['code'], array( 401, 403, 404 ), true );
	}

	/**
	 * Adds the filter.
	 *
	 * @param Settings $settings Plugin settings.
	 * @return void
	 */
	public function enable( Settings $settings ) {
		add_filter( 'rest_pre_dispatch', array( $this, 'refuse' ), 10, 3 );
	}

	/**
	 * Refuses a closed route to a visitor who is not logged in. Only requests that came over HTTP: the request
	 * itself or one item of a batch call. Internal calls (rest_do_request from PHP) pass.
	 *
	 * @param mixed            $result  Response to send instead of the real one, or null.
	 * @param \WP_REST_Server  $server  REST server.
	 * @param \WP_REST_Request $request Request.
	 * @return mixed
	 */
	public function refuse( $result, $server, $request ) {
		if ( null !== $result || ! $request instanceof \WP_REST_Request || is_user_logged_in() || ! self::from_http( $request ) ) {
			return $result;
		}
		// Letter case does not matter to the REST server: /WP/V2/posts reaches the same route.
		$route = strtolower( '/' . ltrim( $request->get_route(), '/' ) );
		if ( null === $this->open ) {
			// Once per request, not per batch item.
			$this->open   = self::routes( $this->saved_value( 'keep_open', '' ) );
			$this->closed = self::routes( $this->saved_value( 'close', '' ) );
		}
		// Closed by hand wins over everything below: Keep open, ticked namespaces and public routes, in both modes.
		foreach ( $this->closed as $closed ) {
			if ( $route === $closed || 0 === strpos( $route, $closed . '/' ) ) {
				return self::not_logged_in();
			}
		}
		foreach ( $this->open as $open ) {
			if ( $route === $open || 0 === strpos( $route, $open . '/' ) ) {
				return $result;
			}
		}
		if ( self::MODE_ALL !== $this->saved_value( 'mode', self::MODE_CORE ) || ! $server instanceof \WP_REST_Server ) {
			foreach ( self::CORE as $namespace ) {
				// The namespace root lists routes, no content: "Hide the REST API index" answers 404 there, as for plugins.
				if ( 0 === strpos( $route, '/' . $namespace . '/' ) && untrailingslashit( $route ) !== '/' . $namespace ) {
					return self::not_logged_in();
				}
			}
			return $result;
		}
		$namespace = self::namespace_of( $server, $route );
		if ( '' === $namespace || 'batch/v1' === $namespace ) {
			return $result; // The index, routes that do not exist, and the batch call itself (its items are checked).
		}
		// The namespace root is the job of "Hide the REST API index": 404 there, like for a plugin that is not here.
		if ( untrailingslashit( $route ) === '/' . strtolower( $namespace ) ) {
			return $result;
		}
		if ( in_array( strtolower( $namespace ), self::CORE, true ) ) {
			return self::not_logged_in();
		}
		if ( $this->keeps_open( $namespace ) || self::is_public_route( $server, $request ) ) {
			return $result;
		}
		// Addresses with no route behind them (a scanner guessing paths under a plugin namespace) are refused the same
		// way, so the answer does not tell which routes exist, but they stay out of the log: it is for real routes.
		if ( self::$route_matched ) {
			self::remember( $request, $namespace );
		}
		return self::not_logged_in();
	}

	/**
	 * Notes a request the second mode refused, so the card can show what visitors or services asked for.
	 * Kept: method, address without the query (200 characters at most), plugin namespace, first and last time,
	 * attempts, visitors, requests that came from the site's own pages. Not kept: IP addresses, user agent, query
	 * and body: they may hold personal data. Visitors are counted by a keyed hash of the IP whose key changes every
	 * day, so a stored hash cannot be turned back into an address and is useless the next day.
	 * At most one write per address a minute (a new visitor writes at once) and 20 writes a minute in all,
	 * so a bot that floods the site does not turn into database load; counts then stay below the real number.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @param string           $rest_ns Namespace of the route.
	 * @return void
	 */
	private static function remember( $request, $rest_ns ) {
		$now = time();
		$log = self::read_log();
		$day = gmdate( 'Ymd', $now );
		if ( $log['day'] !== $day ) {
			$log['day']  = $day;
			$log['salt'] = wp_generate_password( 32, true, true );
			foreach ( $log['items'] as $key => $item ) {
				$log['items'][ $key ]['seen'] = array();
			}
		}
		$path   = substr( '/' . ltrim( (string) $request->get_route(), '/' ), 0, 200 );
		$method = strtoupper( (string) $request->get_method() );
		$key    = $method . ' ' . strtolower( $path );
		$ip     = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$hash   = '' !== $ip ? substr( hash_hmac( 'sha256', $ip, $log['salt'] ), 0, 12 ) : '';
		$item   = isset( $log['items'][ $key ] ) ? $log['items'][ $key ] : null;
		$fresh  = '' !== $hash && ( null === $item || ! self::has_hash( $item['seen'], $hash ) );
		if ( null !== $item && ! $fresh && $now - $item['written'] < MINUTE_IN_SECONDS ) {
			return;
		}
		if ( $now - $log['window'] >= MINUTE_IN_SECONDS ) {
			$log['window'] = $now;
			$log['writes'] = 0;
		}
		if ( $log['writes'] >= 20 ) {
			return;
		}
		++$log['writes'];
		if ( null === $item ) {
			$item = array(
				'method'   => $method,
				'path'     => $path,
				'ns'       => $rest_ns,
				'first'    => $now,
				'hits'     => 0,
				'visitors' => 0,
				'own'      => 0,
				'seen'     => array(),
			);
		}
		++$item['hits'];
		$item['last']    = $now;
		$item['written'] = $now;
		if ( self::from_own_page( $request ) ) {
			++$item['own'];
		}
		if ( $fresh ) {
			++$item['visitors'];
			$item['seen'][] = $hash;
			$item['seen']   = array_slice( $item['seen'], -100 );
		}
		$log['items'][ $key ] = $item;
		if ( count( $log['items'] ) > self::LOG_MAX ) {
			uasort(
				$log['items'],
				static function ( $a, $b ) {
					return $b['last'] <=> $a['last'];
				}
			);
			$log['items'] = array_slice( $log['items'], 0, self::LOG_MAX, true );
		}
		update_option( self::LOG, $log, false );
	}

	/**
	 * Whether a hash is in the list (hash_equals: no timing hint, though these hashes are no secret).
	 *
	 * @param string[] $seen Hashes.
	 * @param string   $hash Hash.
	 * @return bool
	 */
	private static function has_hash( array $seen, $hash ) {
		foreach ( $seen as $one ) {
			if ( hash_equals( $one, $hash ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether the request carries the REST key a page of this site gives to its scripts (X-WP-Nonce or _wpnonce).
	 * A scanner that calls the address straight has none; the key is signed with the site's secret keys.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return bool
	 */
	private static function from_own_page( $request ) {
		$nonce = $request->get_header( 'x_wp_nonce' );
		if ( ! is_string( $nonce ) || '' === $nonce ) {
			$nonce = $request->get_param( '_wpnonce' );
		}
		return is_string( $nonce ) && '' !== $nonce && false !== wp_verify_nonce( $nonce, 'wp_rest' );
	}

	/**
	 * The stored log in a known shape.
	 *
	 * @return array{day: string, salt: string, window: int, writes: int, items: array<string, array{method: string, path: string, ns: string, first: int, last: int, written: int, hits: int, visitors: int, own: int, seen: string[]}>}
	 */
	private static function read_log() {
		$log   = get_option( self::LOG, array() );
		$log   = is_array( $log ) ? $log : array();
		$items = array();
		foreach ( isset( $log['items'] ) && is_array( $log['items'] ) ? $log['items'] : array() as $key => $item ) {
			if ( ! is_array( $item ) || ! isset( $item['method'], $item['path'] ) ) {
				continue;
			}
			$items[ (string) $key ] = array(
				'method'   => (string) $item['method'],
				'path'     => (string) $item['path'],
				'ns'       => isset( $item['ns'] ) ? (string) $item['ns'] : '',
				'first'    => isset( $item['first'] ) ? (int) $item['first'] : 0,
				'last'     => isset( $item['last'] ) ? (int) $item['last'] : 0,
				'written'  => isset( $item['written'] ) ? (int) $item['written'] : 0,
				'hits'     => isset( $item['hits'] ) ? (int) $item['hits'] : 0,
				'visitors' => isset( $item['visitors'] ) ? (int) $item['visitors'] : 0,
				'own'      => isset( $item['own'] ) ? (int) $item['own'] : 0,
				'seen'     => isset( $item['seen'] ) && is_array( $item['seen'] ) ? array_map( 'strval', $item['seen'] ) : array(),
			);
		}
		return array(
			'day'    => isset( $log['day'] ) ? (string) $log['day'] : '',
			'salt'   => isset( $log['salt'] ) ? (string) $log['salt'] : '',
			'window' => isset( $log['window'] ) ? (int) $log['window'] : 0,
			'writes' => isset( $log['writes'] ) ? (int) $log['writes'] : 0,
			'items'  => $items,
		);
	}

	/**
	 * Hooks "Clear the log" also while the setting is off.
	 *
	 * @return void
	 */
	public static function register() {
		add_action( 'admin_post_' . self::LOG_CLEAR, array( __CLASS__, 'clear_log' ) );
	}

	/**
	 * Clears the log and goes back to the page the link was on.
	 *
	 * @return void
	 */
	public static function clear_log() {
		if ( ! ( is_multisite() ? is_super_admin() : current_user_can( 'manage_options' ) ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do this.', 'helloadmin-guard' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::LOG_CLEAR );
		delete_option( self::LOG );
		wp_safe_redirect( \HelloAdmin\Guard\Setting_Panel::url( 'rest_for_users' ) );
		exit;
	}

	/**
	 * The longest namespace the route belongs to (wc/store/v1 rather than wc/store), as registered, or empty.
	 *
	 * @param \WP_REST_Server $server REST server.
	 * @param string          $route  Lowercase route.
	 * @return string
	 */
	private static function namespace_of( $server, $route ) {
		$best = '';
		$bare = untrailingslashit( $route );
		foreach ( $server->get_namespaces() as $rest_ns ) {
			$rest_ns = (string) $rest_ns;
			$root    = '/' . strtolower( $rest_ns );
			if ( strlen( $rest_ns ) > strlen( $best ) && ( $bare === $root || 0 === strpos( $route, $root . '/' ) ) ) {
				$best = $rest_ns;
			}
		}
		return $best;
	}
	/**
	 * Whether the plugin made this very route public for the request method: no permission check, or
	 * __return_true. Such a route stays open in the second mode also when its namespace is not ticked.
	 * The route is matched the way the REST server matches it.
	 *
	 * @param \WP_REST_Server  $server  REST server.
	 * @param \WP_REST_Request $request Request.
	 * @return bool
	 */
	private static function is_public_route( $server, $request ) {
		$path   = (string) $request->get_route();
		$method = strtoupper( (string) $request->get_method() );
		// The routes WordPress itself would look through: those of every namespace the path starts with, or all
		// routes when none does (the namespace check is case-sensitive, the route match is not: /My-Plugin/v1/x
		// still reaches the my-plugin/v1 routes there).
		$routes              = array();
		$found               = false;
		self::$route_matched = false;
		foreach ( $server->get_namespaces() as $rest_ns ) {
			if ( 0 === strpos( trailingslashit( ltrim( $path, '/' ) ), (string) $rest_ns ) ) {
				$routes = array_merge( $routes, $server->get_routes( (string) $rest_ns ) );
				$found  = true;
			}
		}
		// OPTIONS is answered by rest_handle_options_request(), which looks through all routes in their order.
		if ( ! $found || 'OPTIONS' === $method ) {
			$routes = $server->get_routes();
		}
		foreach ( $routes as $pattern => $handlers ) {
			if ( ! preg_match( '@^' . $pattern . '$@i', $path ) ) {
				continue;
			}
			foreach ( (array) $handlers as $handler ) {
				if ( ! is_array( $handler ) ) {
					continue;
				}
				$public = ! isset( $handler['permission_callback'] ) || '__return_true' === $handler['permission_callback'];
				// OPTIONS (a browser's CORS check) is answered by WordPress for the whole route: open if one handler is.
				if ( 'OPTIONS' === $method ) {
					self::$route_matched = true;
					if ( $public ) {
						return true;
					}
					continue;
				}
				// Like WordPress: HEAD falls back to GET when the handler has no HEAD; the first handler for the method decides.
				$checked = 'HEAD' === $method && empty( $handler['methods']['HEAD'] ) ? 'GET' : $method;
				if ( ! empty( $handler['methods'][ $checked ] ) ) {
					// Only a route that takes this method counts as real for the log (a GET to a POST-only route
					// is answered "no route" by WordPress).
					self::$route_matched = true;
					return $public;
				}
			}
			if ( 'OPTIONS' === $method ) {
				return false; // WordPress answers OPTIONS from the first route that matches.
			}
		}
		return false;
	}


	/**
	 * Whether a whole plugin namespace stays open in the second mode: the saved box, or for a namespace that was
	 * not on the card at the last save, the same default the card gives it (ticked only for KNOWN).
	 *
	 * @param string $rest_ns Namespace as registered.
	 * @return bool
	 */
	private function keeps_open( $rest_ns ) {
		$key = strtolower( $rest_ns );
		if ( ! isset( $this->namespace_open[ $key ] ) ) {
			$saved                        = $this->saved_value( self::field_name( $key ), '' );
			$this->namespace_open[ $key ] = '' !== $saved ? '1' === $saved : isset( self::KNOWN[ $key ] );
		}
		return $this->namespace_open[ $key ];
	}


	/**
	 * The core answer for a visitor who is not logged in. A response, not a WP_Error:
	 * see User_Enumeration::block_rest_users() (batch calls in WordPress 7).
	 *
	 * @return \WP_REST_Response
	 */
	private static function not_logged_in() {
		return rest_convert_error_to_response(
			new \WP_Error(
				'rest_not_logged_in',
				translate( 'You are not currently logged in.', 'default' ), // phpcs:ignore WordPress.WP.I18n -- the core message in the site language.
				array( 'status' => rest_authorization_required_code() )
			)
		);
	}
}
