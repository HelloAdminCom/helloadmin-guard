<?php
/**
 * Custom login URL: the login page moves to /your-slug/, wp-login.php and wp-admin answer 404 to guests.
 *
 * @package HelloAdmin\Guard
 */

namespace HelloAdmin\Guard\Features;

use HelloAdmin\Guard\Feature;
use HelloAdmin\Guard\Plugin;
use HelloAdmin\Guard\Settings;

use HelloAdmin\Guard\Probe;

defined( 'ABSPATH' ) || exit;

/**
 * The core login page is served at a custom address. Nothing is copied or renamed: the request for the
 * custom slug runs the current wp-login.php, so the page stays up to date after WordPress updates.
 */
class Login_Url extends Feature {

	/**
	 * Slugs that can never be the login address.
	 */
	const RESERVED = array( 'wp-admin', 'wp-login', 'wp-login-php', 'login', 'admin', 'dashboard', 'wp-content', 'wp-includes', 'wp-json', 'feed', 'xmlrpc', 'xmlrpc-php' );

	/**
	 * Actions of wp-login.php that keep working at the old address, because WordPress posts to them from
	 * the front end: the password form of protected posts and the personal data request confirmation.
	 */
	const OPEN_ACTIONS = array( 'postpass', 'confirmaction' );

	/**
	 * Endings that make the address look like a file. Nginx usually hands *.php addresses to PHP as a file, and many
	 * servers and CDNs (Cloudflare by default) answer or cache static file types themselves: the login page would
	 * not load, or one copy of it would be cached for everyone. Space-separated.
	 */
	const FILE_ENDINGS = 'php php3 php4 php5 php7 php8 phtml phar pht phps inc asp aspx jsp cgi pl py rb sh exe bin dll html '
		. 'htm shtml xhtml txt md csv json xml rss atom yml yaml ini conf cfg env log lock dist neon map js mjs '
		. 'css scss less sql gz zip tar tgz bz2 xz zst 7z rar jar iso dmg apk db sqlite sqlite3 dump bak old '
		. 'orig save swp tmp wpress jpa po pot mo jpg jpeg png gif webp avif svg svgz ico bmp tif tiff eps ps '
		. 'pict woff woff2 ttf otf eot mp3 mp4 m4a webm ogg mkv avi mov flac wav mid midi pls swf key pem crt '
		. 'cer csr pfx p12 class ejs pdf doc docx xls xlsx ppt pptx odt ods';

	/**
	 * Login slug while the feature is on.
	 *
	 * @var string
	 */
	private $slug = '';

	/**
	 * {@inheritDoc}
	 */
	public function id() {
		return 'login_url';
	}

	/**
	 * {@inheritDoc}
	 */
	public function title() {
		return __( 'Change the default login address', 'helloadmin-guard' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function what() {
		return __( 'Moves the login page to your own address. /wp-login.php and /wp-admin/ show a 404 page to visitors who are not logged in, so bots stop finding the login form.', 'helloadmin-guard' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function may_break() {
		return __( 'After the address changes, old bookmarks and saved passwords in the browser stop working, so save the new link right away. Other apps or plugins that log in directly through /wp-login.php will fail too, and so will other plugins that change the login page. <br>Visitors who are not logged in are not shown the new address: the standard "Log in" links in the theme or widgets lead them to a 404 page. But if registration is allowed in Settings → General ("Anyone can register"), the link for creating an account shows the new login address to every visitor. <br>Be careful with aggressive caching: if a cache (for example the Cloudflare rule "Cache Everything" with a forced Edge TTL and no exception for the login cookie) keeps pages of logged-in users, the "Log out" link in the toolbar gets into the shared cache and makes the secret address visible to everyone.', 'helloadmin-guard' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function undo() {
		return __( 'Turn this off. If you forgot the new address and cannot log in, rename the folder wp-content/plugins/helloadmin-guard over SFTP or in the hosting file manager, then open .htaccess in the site root and delete everything between "# BEGIN HelloAdmin Guard" and "# END HelloAdmin Guard": that block also closes the login form on /wp-login.php. After that /wp-login.php works again.', 'helloadmin-guard' );
	}

	/**
	 * Another plugin that moves the login page too. Compatibility test 23.12.2026: with WPS Hide Login, AIOS and Solid
	 * only the address set here worked and theirs answered 404 (their admin is locked out at the address they
	 * expect); with Defender both addresses worked.
	 *
	 * @return string[]
	 */
	public function warnings() {
		$others = self::other_movers();
		if ( ! $others ) {
			return array();
		}
		$names = esc_html( implode( ', ', $others ) );
		return array(
			sprintf(
				/* translators: %s: plugin names, comma-separated. */
				__( '<strong>%s</strong> also changes the login address. Keep one of them: two plugins that move the login page conflict, and the address set in the other plugin may answer 404. Turn this setting off, or turn off the login address change in the other plugin.', 'helloadmin-guard' ),
				$names
			),
		);
	}

	/**
	 * Names of active plugins that move the login page right now (by their own saved switch, where they have one).
	 *
	 * @return string[]
	 */
	public static function other_movers() {
		$active = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}
		$on    = static function ( $file ) use ( $active ) {
			return in_array( $file, $active, true );
		};
		$found = array();
		// Moves the login page whenever it is active (default address /login).
		if ( $on( 'wps-hide-login/wps-hide-login.php' ) ) {
			$found[] = 'WPS Hide Login';
		}
		if ( $on( 'lws-hide-login/lws-hide-login.php' ) && '' !== (string) get_option( 'lws_aff_new_login', '' ) ) {
			$found[] = 'LWS Hide Login';
		}
		$aios = get_option( 'aio_wp_security_configs', array() );
		if ( $on( 'all-in-one-wp-security-and-firewall/wp-security.php' ) && is_array( $aios ) && ! empty( $aios['aiowps_enable_rename_login_page'] ) ) {
			$found[] = 'All-In-One Security';
		}
		$solid = get_site_option( 'itsec-storage', array() );
		if ( ( $on( 'better-wp-security/better-wp-security.php' ) || $on( 'ithemes-security-pro/ithemes-security-pro.php' ) ) && is_array( $solid ) && ! empty( $solid['hide-backend']['enabled'] ) ) {
			$found[] = 'Kadence Security (Solid Security)';
		}
		$defender = get_site_option( 'wd_masking_login_settings', '' );
		$defender = is_string( $defender ) ? json_decode( $defender, true ) : $defender;
		if ( $on( 'defender-security/wp-defender.php' ) && is_array( $defender ) && ! empty( $defender['enabled'] ) ) {
			$found[] = 'Defender';
		}
		$siteguard = get_option( 'siteguard_config', array() );
		if ( $on( 'siteguard/siteguard.php' ) && is_array( $siteguard ) && isset( $siteguard['renamelogin_enable'] ) && '1' === (string) $siteguard['renamelogin_enable'] ) {
			$found[] = 'SiteGuard';
		}
		// Checked against the free versions of 23.12.2026 (where each keeps its own switch).
		if ( $on( 'sg-security/sg-security.php' ) && 'custom' === get_option( 'sg_security_login_type', '' ) ) {
			$found[] = 'Security Optimizer';
		}
		$ase = get_option( 'admin_site_enhancements', array() );
		if ( $on( 'admin-site-enhancements/admin-site-enhancements.php' ) && is_array( $ase ) && ! empty( $ase['change_login_url'] ) && ! empty( $ase['custom_login_slug'] ) ) {
			$found[] = 'Admin and Site Enhancements';
		}
		$cloudsecure = get_option( 'cloudsecurewp_config', array() );
		if ( $on( 'cloudsecure-wp-security/cloudsecure-wp.php' ) && is_array( $cloudsecure ) && isset( $cloudsecure['rename_login_page'] ) && 't' === $cloudsecure['rename_login_page'] ) {
			$found[] = 'CloudSecure WP Security';
		}
		$hmwp = is_multisite() ? get_blog_option( get_main_site_id(), 'hmwp_options' ) : get_option( 'hmwp_options' );
		$hmwp = is_string( $hmwp ) ? json_decode( $hmwp, true ) : $hmwp;
		if ( $on( 'hide-my-wp/index.php' ) && is_array( $hmwp ) && isset( $hmwp['hmwp_mode'] ) && 'default' !== $hmwp['hmwp_mode']
			&& ! empty( $hmwp['hmwp_login_url'] ) && 'wp-login.php' !== $hmwp['hmwp_login_url'] ) {
			$found[] = 'Hide My WP Ghost';
		}
		$wph = get_option( 'wph_settings', array() );
		if ( $on( 'wp-hide-security-enhancer/wp-hide.php' ) && is_array( $wph ) && ! empty( $wph['module_settings']['new_wp_login_php'] ) ) {
			$found[] = 'WP Hide & Security Enhancer';
		}
		if ( $on( 'secupress/secupress.php' ) && 'users-login' === get_site_option( 'secupress_active_submodule_move-login', '' ) ) {
			$found[] = 'SecuPress';
		}
		$shield = get_option( 'icwp_wpsf_opts_all', array() );
		if ( ! is_multisite() && $on( 'wp-simple-firewall/icwp-wpsf.php' ) && is_array( $shield ) && ! empty( $shield['values']['free']['rename_wplogin_path'] ) ) {
			$found[] = 'Shield Security';
		}
		$xo = get_option( 'xo_security_options', array() );
		if ( $on( 'xo-security/xo-security.php' ) && is_array( $xo ) && ! empty( $xo['login_page'] ) && ! empty( $xo['login_page_name'] ) ) {
			$found[] = 'XO Security';
		}
		if ( $on( 'lockdown-wp-admin/lockdown-wp-admin.php' ) && '' !== (string) get_option( 'ld_login_base', '' ) ) {
			$found[] = 'Lockdown WP Admin';
		}
		return $found;
	}

	/**
	 * {@inheritDoc}
	 */
	public function group() {
		return 'login';
	}

	/**
	 * Is the gap closed now, by anyone?
	 *
	 * @return bool|null
	 */
	public function probe() {
		$answer = Probe::request( '/wp-login.php' );
		if ( null === $answer ) {
			return null;
		}
		return ! ( 200 === $answer['code'] && false !== strpos( $answer['body'], 'user_login' ) );
	}

	/**
	 * The same at the server level, before PHP starts (also for static files).
	 *
	 * @return string[]
	 */
	public function apache_rules() {
		// No address saved, or multisite (enable() does nothing there): the custom login page would not exist, and
		// this rule alone would refuse every login.
		if ( '' === $this->saved_value( 'slug', '' ) || is_multisite() ) {
			return array();
		}
		// Built from the saved addresses, not site_url(): while this setting is on, site_url( 'wp-login.php' ) already
		// returns the custom address, and the rule would refuse logins there instead of on wp-login.php.
		$site = trailingslashit( (string) wp_parse_url( (string) get_option( 'siteurl' ), PHP_URL_PATH ) );
		$home = trailingslashit( (string) wp_parse_url( (string) get_option( 'home' ), PHP_URL_PATH ) );
		$path = $site . 'wp-login.php';
		if ( 0 === strpos( $path, $home ) ) {
			$path = substr( $path, strlen( $home ) );
		}
		$login = preg_quote( ltrim( $path, '/' ), '#' );
		return array(
			'<IfModule mod_rewrite.c>',
			'RewriteEngine On',
			'RewriteCond %{REQUEST_METHOD} POST',
			'RewriteCond %{QUERY_STRING} !(^|&)action=(postpass|confirmaction)(&|$) [NC]',
			'RewriteRule ^' . $login . '$ - [NC,R=404,L]',
			'</IfModule>',
		);
	}

	/**
	 * Nginx version, shown to copy.
	 *
	 * @return string[]
	 */
	public function nginx_rules() {
		// Nothing to add on Nginx: the plugin answers POST to /wp-login.php with 404 in PHP.
		return array();
	}

	/**
	 * Risk while off.
	 *
	 * @return string
	 */
	public function risk() {
		return 'medium';
	}

	/**
	 * Place on the tab.
	 *
	 * @return int
	 */
	public function priority() {
		return 30;
	}

	/**
	 * {@inheritDoc}
	 */
	public function learn_more() {
		return 'https://helloadmin.com/change-wordpress-login-url-without-plugin/';
	}

	/**
	 * {@inheritDoc}
	 */
	public function fields() {
		$slug = $this->stored_slug();
		$slug = $slug ? $slug : 'login-' . strtolower( wp_generate_password( 6, false ) );
		return array(
			'slug' => array(
				'label'       => __( 'New login address', 'helloadmin-guard' ),
				'type'        => 'text',
				'default'     => $slug,
				'description' => __( 'Lowercase letters, numbers, dashes, underscores and dots, at least 4 characters. A dot cannot be the first or the last character, and the address cannot end like a file name (.php, .html, .txt). Letter case matters: type the address exactly as here.', 'helloadmin-guard' ),
				'link'        => array(
					/* translators: %s: login page URL. */
					__( 'Your login page: %s. Bookmark it after saving.', 'helloadmin-guard' ),
					home_url( '/' . $slug . '/' ),
				),
			),
		);
	}

	/**
	 * Cleans a typed login address for use as one URL path segment: tags and control characters out, spaces and
	 * slashes around it trimmed, lowercase. Nothing else is changed or dropped (sanitize_text_field() would silently
	 * remove "%2e"): slug_problem() refuses any other character, so the saved address is what the user typed.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function clean_slug( $value ) {
		$slug = wp_strip_all_tags( is_scalar( $value ) ? (string) $value : '', true );
		$slug = (string) preg_replace( '/[\x00-\x1F\x7F]/', '', $slug );
		return strtolower( trim( $slug, ' /' ) );
	}

	/**
	 * Why a login address cannot be used, or an empty string when it can. Shared by the settings page and WP-CLI.
	 *
	 * @param string $slug Address after clean_slug().
	 * @return string
	 */
	public static function slug_problem( $slug ) {
		if ( strlen( $slug ) < 4 ) {
			return __( 'The login address must be at least 4 characters long.', 'helloadmin-guard' );
		}
		// RFC 3986 unreserved characters without "~": they never need encoding, so the address is the same in
		// the browser, in the request and in the server logs.
		if ( preg_match( '/[^a-z0-9._-]/', $slug ) ) {
			return __( 'Use only lowercase letters, numbers, dashes, underscores and dots in the login address.', 'helloadmin-guard' );
		}
		if ( '.' === $slug[0] || '.' === substr( $slug, -1 ) || false !== strpos( $slug, '..' ) ) {
			return __( 'A dot cannot be the first or the last character of the login address, and two dots cannot stand together.', 'helloadmin-guard' );
		}
		$dot = strrpos( $slug, '.' );
		if ( false !== $dot && in_array( substr( $slug, $dot + 1 ), explode( ' ', self::FILE_ENDINGS ), true ) ) {
			return sprintf(
				/* translators: %s: file ending, for example ".php". */
				__( 'A login address that ends in %s looks like a file: the server or a CDN may answer it before WordPress does. Choose another ending.', 'helloadmin-guard' ),
				substr( $slug, $dot )
			);
		}
		if ( in_array( $slug, self::RESERVED, true ) ) {
			return __( 'This login address is reserved by WordPress or too easy to guess. Choose another one.', 'helloadmin-guard' );
		}
		$rule = self::blocked_by( $slug );
		if ( '' !== $rule ) {
			return sprintf(
				/* translators: %s: name of another setting of this plugin, for example "Block backup files". */
				__( 'The "%s" setting of this plugin closes addresses like this one. Choose another one.', 'helloadmin-guard' ),
				$rule
			);
		}
		if ( self::is_file_on_server( $slug ) ) {
			return __( 'A file or folder with this name exists in the site folder. Choose another address.', 'helloadmin-guard' );
		}
		if ( get_page_by_path( $slug, OBJECT, array( 'page', 'post' ) ) ) {
			return __( 'A page or post already uses this address. Choose another one.', 'helloadmin-guard' );
		}
		return '';
	}

	/**
	 * Title of the first setting of this plugin whose server rule would close the address, on or off (it can be
	 * switched on later), or an empty string. Reads the rules themselves, so new rules are covered without a list.
	 * Counted: RewriteRule lines that answer 403/404/410 (with or without a RewriteCond: a condition may hold for
	 * some visitors), except the pattern "^", which matches every address and leaves the decision to its condition
	 * (TRACE requests, the HTTPS redirect); <Files> and <FilesMatch> blocks, which close a file name.
	 *
	 * @param string $slug Address after clean_slug().
	 * @return string
	 */
	private static function blocked_by( $slug ) {
		foreach ( Plugin::instance()->features() as $feature ) {
			if ( $feature instanceof self ) {
				continue;
			}
			foreach ( $feature->apache_rules() as $line ) {
				$regex = self::rule_regex( trim( $line ) );
				// The login page is linked with a trailing slash; people also type it without one.
				if ( '' !== $regex && ( 1 === preg_match( $regex, $slug ) || 1 === preg_match( $regex, $slug . '/' ) ) ) {
					return $feature->title();
				}
			}
		}
		return '';
	}

	/**
	 * PCRE for one server rule line that closes addresses, or an empty string for any other line.
	 *
	 * @param string $line Trimmed rule line.
	 * @return string
	 */
	private static function rule_regex( $line ) {
		if ( preg_match( '/^<Files\s+"?([^">]+)"?\s*>$/i', $line, $m ) ) {
			return '#^' . preg_quote( $m[1], '#' ) . '/?$#';
		}
		if ( preg_match( '/^<FilesMatch\s+"([^"]+)"\s*>$/i', $line, $m ) ) {
			return '#' . str_replace( '#', '\\#', $m[1] ) . '#';
		}
		if ( ! preg_match( '/^RewriteRule\s+(\S+)\s+-\s+\[([^\]]*)\]$/', $line, $m ) || '^' === $m[1] || ! preg_match( '/(^|,)(F|G|R=4[0-9][0-9])(,|$)/i', $m[2] ) ) {
			return '';
		}
		return '#' . str_replace( '#', '\\#', $m[1] ) . '#' . ( preg_match( '/(^|,)NC(,|$)/i', $m[2] ) ? 'i' : '' );
	}

	/**
	 * Whether a real file or folder answers this address: the web server would serve it instead of the login page.
	 * Checks the WordPress folder and, when WordPress lives in a subfolder of the site, the site root.
	 *
	 * @param string $slug Address after clean_slug().
	 * @return bool
	 */
	private static function is_file_on_server( $slug ) {
		$dirs = array( trailingslashit( ABSPATH ) );
		$site = untrailingslashit( (string) wp_parse_url( (string) get_option( 'siteurl' ), PHP_URL_PATH ) );
		$home = untrailingslashit( (string) wp_parse_url( (string) get_option( 'home' ), PHP_URL_PATH ) );
		if ( $site !== $home && ( '' === $home || 0 === strpos( $site, $home . '/' ) ) ) {
			$sub  = substr( $site, strlen( $home ) );
			$root = untrailingslashit( ABSPATH );
			if ( substr( $root, -strlen( $sub ) ) === $sub ) {
				$dirs[] = trailingslashit( substr( $root, 0, -strlen( $sub ) ) );
			}
		}
		foreach ( $dirs as $dir ) {
			if ( file_exists( $dir . $slug ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Keeps the slug safe: lowercase letters, numbers, dashes, underscores and dots (see slug_problem()).
	 * An invalid value keeps the previous one and shows an error on the settings page.
	 *
	 * @param string $field Field name.
	 * @param mixed  $value Raw value.
	 * @return string
	 */
	public function sanitize_field( $field, $value ) {
		$previous = $this->stored_slug();
		$slug     = self::clean_slug( $value );
		$error    = self::slug_problem( $slug );
		if ( $error ) {
			// add_settings_error() exists only in wp-admin; the option can also be saved from code or WP-CLI.
			if ( function_exists( 'add_settings_error' ) ) {
				add_settings_error( Settings::OPTION, 'helloadmin_guard_login_slug', $error );
			}
			return $previous;
		}
		return $slug;
	}

	/**
	 * Adds the URL filters and the request router.
	 *
	 * @param Settings $settings Plugin settings.
	 * @return void
	 */
	public function enable( Settings $settings ) {
		$this->slug = $settings->field( $this->id(), 'slug' );
		if ( '' === $this->slug || is_multisite() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return;
		}

		foreach ( array( 'site_url', 'network_site_url', 'login_url', 'logout_url', 'lostpassword_url', 'register_url', 'wp_redirect' ) as $hook ) {
			add_filter( $hook, array( $this, 'filter_url' ) );
		}

		// WordPress sends /login, /admin and /dashboard to the login page; that would show the new address.
		remove_action( 'template_redirect', 'wp_redirect_admin_locations', 1000 );

		add_action( 'wp_loaded', array( $this, 'route' ), 1 );
	}

	/**
	 * Serves the login page at the custom address and closes the default ones for guests.
	 *
	 * @return void
	 */
	public function route() {
		global $pagenow;

		if ( $this->is_login_slug_request() ) {
			$this->serve_login();
		}

		if ( 'wp-login.php' === $pagenow && ! $this->is_open_action() ) {
			$this->not_found();
		}

		if ( is_admin() && ! is_user_logged_in() && ! wp_doing_ajax() && 'admin-post.php' !== $pagenow ) {
			$this->not_found();
		}
	}

	/**
	 * Replaces wp-login.php with the custom address in a URL WordPress builds.
	 *
	 * @param mixed $url URL from the filter.
	 * @return mixed
	 */
	public function filter_url( $url ) {
		if ( ! is_string( $url ) || ! $this->is_own_login_url( $url ) ) {
			return $url;
		}
		$query = (string) wp_parse_url( $url, PHP_URL_QUERY );
		parse_str( $query, $args );
		$action = isset( $args['action'] ) && is_string( $args['action'] ) ? $args['action'] : '';
		if ( in_array( $action, self::OPEN_ACTIONS, true ) ) {
			return $url;
		}
		if ( ! $this->may_see_slug( $action ) ) {
			return $url;
		}
		$new = trailingslashit( home_url( '/' . $this->slug ) );
		return $query ? $new . '?' . $query : $new;
	}

	/**
	 * Whether this request may be given the new address. Visitors who are not logged in get it only on the login
	 * page itself (form, lost password, redirects after a login action). Everywhere else their links keep
	 * wp-login.php, which answers 404: otherwise /wp-signup.php, /wp-register.php or a "Log in" link in the theme
	 * would redirect or link any visitor to the new address. When anyone can register, the registration link
	 * has to work, so it shows the address: then /wp-signup.php and /wp-register.php redirect guests to the
	 * registration form at the new address (by design, the card text says so).
	 *
	 * @param string $action Login action of the URL.
	 * @return bool
	 */
	private function may_see_slug( $action ) {
		if ( ! function_exists( 'is_user_logged_in' ) ) {
			return $this->is_login_slug_request(); // Before pluggable.php is loaded: no user yet.
		}
		if ( is_user_logged_in() || $this->is_login_slug_request() ) {
			return true;
		}
		return 'register' === $action && (bool) get_option( 'users_can_register' );
	}

	/**
	 * Whether a URL points to this site's wp-login.php. Only the path counts: "wp-login.php" inside a query
	 * argument (a redirect_to back to the login page) or on another site stays as it is.
	 *
	 * @param string $url URL from a filter.
	 * @return bool
	 */
	private function is_own_login_url( $url ) {
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		if ( 'wp-login.php' !== wp_basename( $path ) ) {
			return false;
		}
		$host = wp_parse_url( $url, PHP_URL_HOST );
		if ( null === $host || false === $host ) {
			return true; // Relative URL: always this site.
		}
		// Raw options: site_url() would run this filter again.
		$hosts = array(
			strtolower( (string) wp_parse_url( (string) get_option( 'siteurl' ), PHP_URL_HOST ) ),
			strtolower( (string) wp_parse_url( (string) get_option( 'home' ), PHP_URL_HOST ) ),
		);
		return in_array( strtolower( (string) $host ), $hosts, true );
	}

	/**
	 * Whether the current request path is the custom login address.
	 *
	 * @return bool
	 */
	private function is_login_slug_request() {
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$path = untrailingslashit( (string) wp_parse_url( $uri, PHP_URL_PATH ) );
		$home = untrailingslashit( (string) wp_parse_url( home_url(), PHP_URL_PATH ) );
		return $path === $home . '/' . $this->slug;
	}

	/**
	 * Whether a direct wp-login.php request is one of the actions that stay open.
	 *
	 * @return bool
	 */
	private function is_open_action() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only reads which login action is requested.
		$action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : '';
		return in_array( $action, self::OPEN_ACTIONS, true );
	}

	/**
	 * Runs the core wp-login.php for the custom address and stops.
	 *
	 * @return void
	 */
	private function serve_login() {
		// wp-login.php normally runs in the global scope. Its own functions read $error, $interim_login and $action as
		// globals; the rest of its top-level variables are made global too, for plugins (two-factor, captcha) that
		// read them from $GLOBALS during the login, reset or registration steps.
		global $error, $interim_login, $action, $user_login, $user, $errors, $redirect_to, $requested_redirect_to, $rp_key, $rp_cookie, $reauth, $rememberme, $user_email;

		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- plugins check $pagenow to detect the login page.
		$GLOBALS['pagenow'] = 'wp-login.php';
		require_once ABSPATH . 'wp-login.php';
		exit;
	}

	/**
	 * Answers with a plain 404 page, like the web server does for a missing file, and stops.
	 *
	 * The theme's 404 template is not used: these requests run in the admin or login context, where
	 * block themes and some classic themes do not render correctly.
	 *
	 * @return void
	 */
	private function not_found() {
		status_header( 404 );
		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );
		echo '<!DOCTYPE html><html><head><meta name="robots" content="noindex"><title>404 Not Found</title></head><body><h1>Not Found</h1><p>'
			. esc_html__( 'The requested URL was not found on this server.', 'helloadmin-guard' )
			. '</p></body></html>';
		exit;
	}

	/**
	 * Slug saved in the database, read directly so the field can show it before the feature is on.
	 *
	 * @return string
	 */
	private function stored_slug() {
		$option = get_option( Settings::OPTION, array() );
		return isset( $option['fields'][ $this->id() ]['slug'] ) && is_string( $option['fields'][ $this->id() ]['slug'] ) ? $option['fields'][ $this->id() ]['slug'] : '';
	}
}
