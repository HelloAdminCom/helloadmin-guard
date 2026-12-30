<?php
/**
 * Stops visitors from listing user names: ?author=N, the REST users endpoint, oEmbed author links and the users sitemap.
 *
 * @package HelloAdmin\Guard
 */

namespace HelloAdmin\Guard\Features;

use HelloAdmin\Guard\Feature;
use HelloAdmin\Guard\Settings;

use HelloAdmin\Guard\Probe;
use HelloAdmin\Guard\User_Names;

defined( 'ABSPATH' ) || exit;

/**
 * A bot that tries passwords needs a user name first. WordPress gives it away in several places;
 * this closes them for visitors who are not logged in. Logged-in users keep everything.
 */
class User_Enumeration extends Feature {

	/**
	 * Author pages stay as they are.
	 */
	const AUTHORS_KEEP = 'keep';

	/**
	 * Author pages redirect to the blog page.
	 */
	const AUTHORS_BLOG = 'blog';

	/**
	 * Author pages answer 404.
	 */
	const AUTHORS_404 = '404';

	/**
	 * Blog address choice: the home page.
	 */
	const BLOG_HOME = 'home';

	/**
	 * Blog address choice: the address typed in the blog_custom field.
	 */
	const BLOG_CUSTOM = 'custom';

	/**
	 * Words in a page template file name or a page address that suggest a list of posts.
	 */
	const BLOG_WORDS = 'blog posts news articles journal';

	/**
	 * Blog pages found on this request (see blog_candidates()).
	 *
	 * @var array<string, string>|null
	 */
	private static $candidates = null;

	/**
	 * {@inheritDoc}
	 */
	public function id() {
		return 'user_enumeration';
	}

	/**
	 * {@inheritDoc}
	 */
	public function title() {
		return __( 'Hide user names', 'helloadmin-guard' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function what() {
		return __( 'Visitors who are not logged in can no longer get user names from /?author=1, the REST API user list (/wp-json/wp/v2/users), oEmbed author names and links, the users sitemap and the author class on comments (comment-author-admin). <br>This setting also changes how the login form behaves. Now it answers "Wrong username or password" without a hint which field was wrong, "Username" or "Password". And when a wrong user name is entered in "Lost your password?", the form no longer tells whether such a user exists.', 'helloadmin-guard' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function may_break() {
		return __( 'If apps or scripts read the user list through the REST API without logging in, they no longer get it. For example, a headless site on Next.js or Gatsby that takes author names from /wp-json/wp/v2/users, or an "Our authors" block that loads the list right in the visitor\'s browser. Author pages drop out of wp-sitemap.xml but keep working. Someone who mistyped the user name at login is not told what exactly was wrong, the user name or the password.', 'helloadmin-guard' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function undo() {
		return __( 'Turn this off. Nothing is deleted or changed in the database.', 'helloadmin-guard' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function group() {
		return 'leaks';
	}

	/**
	 * What visitors get on author pages.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function fields() {
		return array(
			'author_pages' => array(
				'label'        => __( 'Author pages for visitors', 'helloadmin-guard' ),
				'type'         => 'radio',
				'default'      => self::AUTHORS_KEEP,
				'options'      => array(
					self::AUTHORS_KEEP => __( 'Keep author pages', 'helloadmin-guard' ),
					self::AUTHORS_BLOG => __( 'Redirect to the blog page', 'helloadmin-guard' ),
					self::AUTHORS_404  => __( 'Answer "not found"', 'helloadmin-guard' ),
				),
				'label_hidden' => true,
				'intro'        => __( 'By default WordPress makes a page like /author/name/ for every user, and it often shows the real login. Once the login is known, bots only have to guess the password.', 'helloadmin-guard' ),
				'notes'        => array(
					self::AUTHORS_KEEP => __( 'Fits a site with several authors, when visitors want to see the posts of each of them separately.', 'helloadmin-guard' ),
					self::AUTHORS_BLOG => __( 'Best for a site with one author: the author page repeats the common list of posts anyway. All author links in the theme will lead to the blog.', 'helloadmin-guard' ),
					self::AUTHORS_404  => __( 'Closes author pages completely: the server answers with error 404.', 'helloadmin-guard' ),
				),
				'description'  => array(
					__( '**How the protection works:** with the last two options the server gives the same answer for any /author/... address, real or made up, so bots cannot find out which logins exist. While you are logged in, author pages open as usual.', 'helloadmin-guard' ),
				),
			),
			'blog_page'    => array(
				'label'       => __( 'Blog page', 'helloadmin-guard' ),
				'type'        => 'radio',
				'default'     => self::default_blog_choice(),
				'options'     => self::blog_candidates() + array(
					self::BLOG_HOME   => __( 'Home page', 'helloadmin-guard' ) . ' – ' . untrailingslashit( (string) preg_replace( '#^https?://#i', '', home_url( '/' ) ) ),
					self::BLOG_CUSTOM => __( 'Other blog address', 'helloadmin-guard' ),
				),
				'text'        => 'blog_custom',
				'show_when'   => array( 'author_pages' => self::AUTHORS_BLOG ),
				'description' => __( 'Visitors of author pages will come here. If the site has a blog page, it appears in this list.', 'helloadmin-guard' ),
			),
			'blog_custom'  => array(
				'label'       => __( 'Other blog address', 'helloadmin-guard' ),
				'type'        => 'text',
				'default'     => '',
				'inside'      => 'blog_page',
				'placeholder' => '/blog/',
				'empty'       => self::no_address_text(),
			),
		);
	}

	/**
	 * What to do when "Other blog address" is chosen and the address is not entered.
	 *
	 * @return string
	 */
	private static function no_address_text() {
		return __( 'Enter the blog address or choose another option.', 'helloadmin-guard' );
	}

	/**
	 * Author pages lead to an address that is not entered: without this line they would lead to the home page in
	 * silence.
	 *
	 * @param array<string, mixed> $values Saved or entered values.
	 * @return string
	 */
	public function missing( array $values ) {
		$value = static function ( $field ) use ( $values ) {
			return isset( $values[ $field ] ) && is_scalar( $values[ $field ] ) ? (string) $values[ $field ] : '';
		};
		$empty = self::AUTHORS_BLOG === $value( 'author_pages' ) && self::BLOG_CUSTOM === $value( 'blog_page' ) && '' === trim( $value( 'blog_custom' ) );
		return $empty ? self::no_address_text() : '';
	}

	/**
	 * Pages that look like the blog, as choices for the blog_page field: "page:ID" => "Title – /path/ (why)".
	 * The posts page of Settings → Reading comes first. Saved as the page ID, so a new page address still works.
	 *
	 * @return array<string, string>
	 */
	public static function blog_candidates() {
		if ( null !== self::$candidates ) {
			return self::$candidates;
		}
		$found = array();
		$posts = (int) get_option( 'page_for_posts' );
		if ( 'page' === get_option( 'show_on_front' ) && $posts && 'publish' === get_post_status( $posts ) ) {
			$found[ $posts ] = __( 'posts page in Settings → Reading', 'helloadmin-guard' );
		}

		$words     = explode( ' ', self::BLOG_WORDS );
		$templates = wp_get_theme()->get_page_templates( null, 'page' );
		foreach ( $templates as $file => $name ) {
			if ( ! preg_match( '/(^|[^a-z])(' . implode( '|', $words ) . ')([^a-z]|$)/i', $file . ' ' . $name ) ) {
				continue;
			}
			$ids = get_posts(
				array(
					'post_type'      => 'page',
					'post_status'    => 'publish',
					'meta_key'       => '_wp_page_template', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- settings page only, a few rows.
					'meta_value'     => $file, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- same.
					'fields'         => 'ids',
					'posts_per_page' => 3,
				)
			);
			foreach ( $ids as $id ) {
				$found += array(
					(int) $id => sprintf(
						/* translators: %s: name of a page template, for example "Blog". */
						__( 'page template "%s"', 'helloadmin-guard' ),
						$name
					),
				);
			}
		}

		$ids = get_posts(
			array(
				'post_type'      => 'page',
				'post_status'    => 'publish',
				'post_name__in'  => $words,
				'fields'         => 'ids',
				'posts_per_page' => 5,
			)
		);
		foreach ( $ids as $id ) {
			$found += array( (int) $id => __( 'page address', 'helloadmin-guard' ) );
		}

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- settings page only, cached for the request.
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'page' AND post_status = 'publish' AND post_content LIKE %s LIMIT 3", '%' . $wpdb->esc_like( '<!-- wp:query ' ) . '%' ) );
		foreach ( $ids as $id ) {
			$found += array( (int) $id => __( 'Query Loop block', 'helloadmin-guard' ) );
		}

		self::$candidates = array();
		foreach ( array_slice( $found, 0, 6, true ) as $id => $why ) {
			$title                             = get_the_title( $id );
			self::$candidates[ 'page:' . $id ] = ( '' !== $title ? $title : '#' . $id ) . ' – ' . self::path_of( (string) get_permalink( $id ) ) . ' (' . $why . ')';
		}
		return self::$candidates;
	}

	/**
	 * Choice used until the admin picks one: the first page found, else the home page.
	 *
	 * @return string
	 */
	private static function default_blog_choice() {
		$found = self::blog_candidates();
		return $found ? (string) key( $found ) : self::BLOG_HOME;
	}

	/**
	 * Path part of an address on this site, for labels.
	 *
	 * @param string $url Address.
	 * @return string
	 */
	private static function path_of( $url ) {
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		return '' !== $path ? $path : '/';
	}

	/**
	 * An address typed in the blog_custom field as a path on this site, or an empty string when it is not one.
	 *
	 * @param string $value Typed address: /path/ or a full address on this site.
	 * @return string
	 */
	public static function clean_blog_path( $value ) {
		$value = trim( wp_strip_all_tags( $value, true ) );
		if ( '' === $value ) {
			return '';
		}
		// "example.com/blog/" with the name of this site and without a scheme: the same as with it.
		$own = (string) preg_replace( '#^https?://#i', '', untrailingslashit( home_url() ) );
		if ( preg_match( '#^' . preg_quote( $own, '#' ) . '(?=[/?]|$)#i', $value ) ) {
			$value = 'https://' . $value;
		}
		// "articles/" without a scheme: a path on this site.
		if ( '/' !== $value[0] && false === strpos( $value, '://' ) ) {
			$value = '/' . $value;
		}
		if ( '/' !== $value[0] ) {
			$host = wp_parse_url( $value, PHP_URL_HOST );
			$home = wp_parse_url( home_url( '/' ), PHP_URL_HOST );
			if ( ! is_string( $host ) || ! is_string( $home ) || strtolower( $host ) !== strtolower( $home ) ) {
				return '';
			}
			$path  = (string) wp_parse_url( $value, PHP_URL_PATH );
			$query = (string) wp_parse_url( $value, PHP_URL_QUERY );
			$value = ( '' !== $path ? $path : '/' ) . ( '' !== $query ? '?' . $query : '' );
		}
		// "//host" would be another site; the path stays relative to the home page (WordPress in a folder).
		if ( 0 === strpos( $value, '//' ) || preg_match( '/[\\\\\s<>"]/', $value ) ) {
			return '';
		}
		$base = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		if ( '/' !== $base && 0 === strpos( $value, rtrim( $base, '/' ) . '/' ) ) {
			$value = substr( $value, strlen( rtrim( $base, '/' ) ) );
		}
		return $value;
	}

	/**
	 * Why author pages cannot lead to an entered address, or an empty string when they can. From cheap to expensive:
	 * how the address is written, then the pages, posts and archives in the database, and one request to the site
	 * only for an address the database does not know (a page made by a plugin or by the server).
	 *
	 * @param string $value Entered address.
	 * @return string
	 */
	public static function blog_problem( $value ) {
		$path = self::clean_blog_path( $value );
		if ( '' === $path || ! self::well_written( trim( $value ), $path ) ) {
			return __( 'The address you entered does not exist on this site. Enter the part of the URL after the domain name of the site, for example /blog/. Nothing was saved.', 'helloadmin-guard' );
		}
		if ( self::in_database( $path ) ) {
			return '';
		}
		$code = self::answer_of( home_url( $path ) );
		if ( $code && ! in_array( $code, array( 404, 410 ), true ) ) {
			return '';
		}
		/* translators: %s: address. */
		return sprintf( __( 'There is no page at %s. Check the address: nothing was saved.', 'helloadmin-guard' ), home_url( $path ) );
	}

	/**
	 * Whether an address looks like one: only characters that addresses have (letters of any language, numbers and
	 * - _ . ~ % + / and a query), and not a name of another site typed without "https://".
	 *
	 * @param string $typed Address as entered.
	 * @param string $path  The same after clean_blog_path().
	 * @return bool
	 */
	private static function well_written( $typed, $path ) {
		if ( ! preg_match( '#^/[\p{L}\p{M}\p{N}\-_.~%+/]*(\?[\p{L}\p{M}\p{N}\-_.~%+/=&\[\]]*)?$#u', $path ) || false !== strpos( $path, '//' ) ) {
			return false;
		}
		$first = explode( '/', ltrim( explode( '?', $path )[0], '/' ) )[0];
		return false !== strpos( $typed, '://' ) || '/' === $typed[0] || ! preg_match( '/\.(?!html?$|php$)\p{L}{2,}$/u', $first );
	}

	/**
	 * Whether a published page or post, a category (or another term) or an archive of a post type has this address.
	 *
	 * @param string $path Path on this site.
	 * @return bool
	 */
	private static function in_database( $path ) {
		if ( '/' === $path ) {
			return true;
		}
		$url = home_url( $path );
		$id  = url_to_postid( $url );
		if ( $id ) {
			return 'publish' === get_post_status( $id );
		}
		if ( false !== strpos( $path, '?' ) ) {
			return false;
		}
		$same = static function ( $link ) use ( $url ) {
			return is_string( $link ) && untrailingslashit( rawurldecode( self::path_of( $link ) ) ) === untrailingslashit( rawurldecode( self::path_of( $url ) ) );
		};
		foreach ( get_post_types( array( 'public' => true ) ) as $type ) {
			if ( $same( get_post_type_archive_link( $type ) ) ) {
				return true;
			}
		}
		$terms = get_terms(
			array(
				'taxonomy'   => array_values( get_taxonomies( array( 'public' => true ) ) ),
				'slug'       => sanitize_title( rawurldecode( basename( $path ) ) ),
				'hide_empty' => false,
				'number'     => 10,
			)
		);
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			if ( $term instanceof \WP_Term && $same( get_term_link( $term ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * What an address of this site answers to a visitor, after its redirects.
	 *
	 * @param string $url Full address.
	 * @return int Status code, 0 when the host blocks requests of the site to itself.
	 */
	private static function answer_of( $url ) {
		$code = 0;
		for ( $step = 0; $step < 5; $step++ ) {
			$answer = Probe::request( $url );
			if ( null === $answer ) {
				return $code;
			}
			$code = $answer['code'];
			$next = $code >= 300 && $code < 400 && isset( $answer['headers']['location'] ) ? \WP_Http::make_absolute_url( $answer['headers']['location'], $url ) : '';
			if ( '' === $next || wp_parse_url( $next, PHP_URL_HOST ) !== wp_parse_url( $url, PHP_URL_HOST ) ) {
				break;
			}
			$url = $next;
		}
		return $code;
	}

	/**
	 * Keeps only a known choice.
	 *
	 * @param string $field Field name.
	 * @param mixed  $value Raw value.
	 * @return string
	 */
	public function sanitize_field( $field, $value ) {
		$value = is_scalar( $value ) ? (string) $value : '';
		if ( 'blog_page' === $field ) {
			if ( in_array( $value, array( self::BLOG_HOME, self::BLOG_CUSTOM ), true ) ) {
				return $value;
			}
			// A found page, or any published page by ID (a page found before keeps working after its template changes).
			return preg_match( '/^page:([0-9]+)$/', $value, $m ) && 'page' === get_post_type( (int) $m[1] ) ? $value : self::default_blog_choice();
		}
		if ( 'blog_custom' === $field ) {
			$path = self::clean_blog_path( $value );
			if ( '' === $path && '' !== trim( $value ) ) {
				// Like the login address: a refused value keeps the previous one and says why.
				if ( function_exists( 'add_settings_error' ) ) {
					add_settings_error( Settings::OPTION, 'helloadmin_guard_blog_custom', __( 'The other blog address must be an address on this site, for example /articles/. The previous one is kept.', 'helloadmin-guard' ) );
				}
				$stored = get_option( Settings::OPTION, array() );
				$path   = isset( $stored['fields'][ $this->id() ]['blog_custom'] ) && is_string( $stored['fields'][ $this->id() ]['blog_custom'] ) ? $stored['fields'][ $this->id() ]['blog_custom'] : '';
			}
			return $path;
		}
		return in_array( $value, array( self::AUTHORS_BLOG, self::AUTHORS_404 ), true ) ? $value : self::AUTHORS_KEEP;
	}

	/**
	 * Users whose public name or author address shows their login, with a fix button each.
	 *
	 * @return void
	 */
	public function render_extra() {
		User_Names::render();
	}

	/**
	 * Is the gap closed now, by anyone?
	 *
	 * @return bool|null
	 */
	public function probe() {
		$author = Probe::request( '/?author=' . self::admin_id() );
		$users  = Probe::request( '/?rest_route=/wp/v2/users' );
		// WordPress matches REST routes in any letter case, so the same list must be closed as /wp/v2/Users too.
		$mixed = Probe::request( '/?rest_route=/wp/v2/Users' );
		if ( null === $author || null === $users || null === $mixed ) {
			return null;
		}
		$location  = isset( $author['headers']['location'] ) ? $author['headers']['location'] : '';
		$author_ok = ! ( in_array( $author['code'], array( 301, 302 ), true ) && false !== strpos( $location, '/author/' ) );
		return $author_ok && ! self::lists_users( $users ) && ! self::lists_users( $mixed );
	}

	/**
	 * Whether a REST answer is a readable user list.
	 *
	 * @param array{code: int, body: string} $answer Probe answer.
	 * @return bool
	 */
	private static function lists_users( array $answer ) {
		$list = json_decode( $answer['body'], true );
		return 200 === $answer['code'] && is_array( $list ) && isset( $list[0]['slug'] );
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
		return 40;
	}

	/**
	 * {@inheritDoc}
	 */
	public function learn_more() {
		return 'https://helloadmin.com/prevent-wordpress-username-enumeration-attacks/';
	}

	/**
	 * Adds the filters.
	 *
	 * @param Settings $settings Plugin settings.
	 * @return void
	 */
	public function enable( Settings $settings ) {
		add_action( 'parse_request', array( $this, 'block_author_query' ), 1 );
		add_filter( 'rest_pre_dispatch', array( $this, 'block_rest_users' ), 10, 3 );
		add_filter( 'oembed_response_data', array( $this, 'strip_oembed_author' ) );
		add_filter( 'comment_class', array( $this, 'strip_comment_author_class' ), 10, 4 );
		add_filter( 'wp_sitemaps_add_provider', array( $this, 'drop_users_sitemap' ), 10, 2 );
		add_filter( 'authenticate', array( $this, 'same_login_error' ), 100 );
		add_action( 'lostpassword_post', array( $this, 'same_lost_password_answer' ), 10, 2 );
		if ( self::AUTHORS_KEEP !== $this->saved_value( 'author_pages', self::AUTHORS_KEEP ) ) {
			add_action( 'template_redirect', array( $this, 'author_pages' ), 1 );
			add_filter( 'author_link', array( $this, 'blog_url' ) );
		}
	}

	/**
	 * Author pages for visitors: a redirect to the blog page or 404. Every /author/.../ address gets the same
	 * answer, also for an author that does not exist: if only real authors were redirected, the difference
	 * between the redirect and a 404 would tell which author addresses exist.
	 *
	 * @return void
	 */
	public function author_pages() {
		global $wp, $wp_query;
		if ( is_user_logged_in() || ! ( is_author() || ! empty( $wp->query_vars['author_name'] ) ) ) {
			return;
		}
		if ( self::AUTHORS_BLOG === $this->saved_value( 'author_pages', self::AUTHORS_KEEP ) ) {
			wp_safe_redirect( $this->blog_url(), 301 );
			exit;
		}
		$wp_query->set_404();
		status_header( 404 );
		nocache_headers();
	}

	/**
	 * The blog page chosen in the Blog page field (posts page, a found page, the home page or another address on this
	 * site), then the helloadmin_guard_blog_url filter. As the author_link
	 * filter it replaces author links for visitors only.
	 *
	 * @param string $link Author link when used as a filter.
	 * @return string
	 */
	public function blog_url( $link = '' ) {
		// In the admin area and for logged-in users author links stay real: they still see author pages.
		if ( '' !== $link && ( is_admin() || is_user_logged_in() ) ) {
			return $link;
		}
		$url    = home_url( '/' );
		$choice = $this->saved_value( 'blog_page', '' );
		if ( '' === $choice ) {
			// Never saved since 0.9.2: same as before, the posts page of Settings → Reading or the home page.
			$posts  = (int) get_option( 'page_for_posts' );
			$choice = 'page' === get_option( 'show_on_front' ) && $posts ? 'page:' . $posts : self::BLOG_HOME;
		}
		if ( self::BLOG_CUSTOM === $choice ) {
			$path = $this->saved_value( 'blog_custom', '' );
			if ( '' !== $path ) {
				$url = home_url( $path );
			}
		} elseif ( preg_match( '/^page:([0-9]+)$/', $choice, $m ) && 'publish' === get_post_status( (int) $m[1] ) ) {
			$url = (string) get_permalink( (int) $m[1] );
		}
		/**
		 * Filters the blog address that author pages and author links lead to, after the Blog page choice.
		 * An address on another site is ignored.
		 *
		 * @param string $url Chosen blog address.
		 */
		$filtered = apply_filters( 'helloadmin_guard_blog_url', $url );
		return (string) wp_validate_redirect( is_string( $filtered ) ? $filtered : '', $url );
	}

	/**
	 * One answer for a wrong user name and a wrong password, so the login form does not confirm that a user exists.
	 * Other errors (empty fields, lockouts) stay as they are.
	 *
	 * @param mixed $user Result of the earlier authentication filters.
	 * @return mixed
	 */
	public function same_login_error( $user ) {
		if ( is_wp_error( $user ) && array_intersect( $user->get_error_codes(), array( 'invalid_username', 'invalid_email', 'incorrect_password' ) ) ) {
			return new \WP_Error( 'invalid_credentials', __( '<strong>Error:</strong> Wrong username or password.', 'helloadmin-guard' ) );
		}
		return $user;
	}

	/**
	 * "Lost your password?" with an unknown user: show the same "check your email" page as for a real one.
	 *
	 * @param \WP_Error      $errors    Errors so far.
	 * @param \WP_User|false $user_data User found by the entered name, or false.
	 * @return void
	 */
	public function same_lost_password_answer( $errors, $user_data ) {
		global $pagenow;
		if ( $user_data || 'wp-login.php' !== $pagenow || ! $errors instanceof \WP_Error ) {
			return;
		}
		// An empty field keeps its own error; only "no such user" is hidden.
		$code = $errors->get_error_code();
		if ( '' !== $code && 'invalid_email' !== $code ) {
			return;
		}
		wp_safe_redirect( add_query_arg( 'checkemail', 'confirm', wp_login_url() ) );
		exit;
	}

	/**
	 * Answers ?author=N with a 404 for guests, before WordPress redirects it to /author/user-name/.
	 *
	 * @param \WP $wp Current request.
	 * @return void
	 */
	public function block_author_query( $wp ) {
		if ( is_admin() || is_user_logged_in() || empty( $wp->query_vars['author'] ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only check of the public query string.
		if ( ! isset( $_GET['author'] ) ) {
			return; // Pretty /author/name/ URLs are not touched.
		}
		$wp->query_vars = array( 'error' => '404' );
	}

	/**
	 * Refuses the users endpoints of the REST API to visitors who are not logged in.
	 *
	 * @param mixed            $result  Response to send instead of the real one, or null.
	 * @param \WP_REST_Server  $server  REST server.
	 * @param \WP_REST_Request $request Request.
	 * @return mixed
	 */
	public function block_rest_users( $result, $server, $request ) {
		unset( $server );
		if ( null !== $result || is_user_logged_in() ) {
			return $result;
		}
		// Case-insensitive like the REST server itself: /wp/v2/USERS reaches the same endpoint.
		if ( preg_match( '#^/wp/v2/users(/|$)#i', $request->get_route() ) ) {
			// A response, not a WP_Error: in a batch call (/batch/v1) core passes this value on to rest_post_dispatch
			// filters, and one of them in WordPress 7 accepts only WP_REST_Response (a WP_Error there is a fatal error).
			return rest_convert_error_to_response( new \WP_Error( 'rest_user_cannot_view', __( 'Sorry, you are not allowed to list users.', 'helloadmin-guard' ), array( 'status' => rest_authorization_required_code() ) ) );
		}
		return $result;
	}

	/**
	 * Removes the author link (it contains the user name) from oEmbed data; the display name stays.
	 *
	 * @param array<string, mixed> $data oEmbed response data.
	 * @return array<string, mixed>
	 */
	public function strip_oembed_author( $data ) {
		// The name too: by default it is the login (display name = user name after install).
		unset( $data['author_url'], $data['author_name'] );
		return $data;
	}

	/**
	 * WordPress adds "comment-author-<author page slug>" to comments of registered users, and that slug is the
	 * login by default. The class is removed; "byuser" and "bypostauthor" stay for theme styles.
	 *
	 * @param string[]         $classes    Comment classes.
	 * @param string|string[]  $css_class  Extra classes passed to comment_class().
	 * @param int|string       $comment_id Comment ID.
	 * @param \WP_Comment|null $comment    Comment.
	 * @return string[]
	 */
	public function strip_comment_author_class( $classes, $css_class, $comment_id, $comment ) {
		unset( $css_class, $comment_id );
		if ( ! $comment instanceof \WP_Comment || ! $comment->user_id ) {
			return $classes;
		}
		$user = get_userdata( (int) $comment->user_id );
		if ( ! $user ) {
			return $classes;
		}
		$own = 'comment-author-' . sanitize_html_class( $user->user_nicename, (string) $comment->user_id );
		return array_values( array_diff( (array) $classes, array( $own ) ) );
	}

	/**
	 * Leaves the users list out of wp-sitemap.xml.
	 *
	 * @param mixed  $provider Sitemap provider.
	 * @param string $name     Provider name.
	 * @return mixed
	 */
	public function drop_users_sitemap( $provider, $name ) {
		return 'users' === $name ? false : $provider;
	}
}
