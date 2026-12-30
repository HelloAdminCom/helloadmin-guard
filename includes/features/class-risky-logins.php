<?php
/**
 * Finds administrators with a login that is easy to guess, renames them, and can allow login by e-mail only.
 *
 * @package HelloAdmin\Guard
 */

namespace HelloAdmin\Guard\Features;

use HelloAdmin\Guard\Admin_Page;
use HelloAdmin\Guard\Feature;
use HelloAdmin\Guard\Setting_Panel;
use HelloAdmin\Guard\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Bots that guess passwords try "admin", "administrator", the site name and the domain first. The card lists the
 * administrators (and super admins) whose login is one of those, with a field and a "Rename" button each:
 * WordPress itself has no way to change a login. The switch turns on login by e-mail address only, so a guessed
 * login is of no use at all.
 */
class Risky_Logins extends Feature {

	/**
	 * Logins bots try first (a number at the end counts too: admin1, admin2024).
	 */
	const COMMON = array( 'admin', 'administrator', 'adm', 'root', 'sysadmin', 'superadmin', 'webmaster', 'wp', 'wordpress', 'wpadmin', 'test', 'tester', 'demo', 'user', 'guest', 'manager', 'editor', 'owner', 'support', 'info', 'office', 'site', 'web', 'host', 'login' );

	/**
	 * AJAX action and nonce base of the "Rename" button.
	 */
	const ACTION = 'helloadmin_guard_rename_login';

	/**
	 * Arguments of the button without JavaScript (the settings form carries its own action and _wpnonce fields).
	 */
	const USER_ARG  = 'hag_rename_user';
	const NONCE_ARG = 'hag_rename_nonce';

	/**
	 * {@inheritDoc}
	 */
	public function id() {
		return 'risky_logins';
	}

	/**
	 * {@inheritDoc}
	 */
	public function title() {
		return __( 'Log in with the e-mail address only', 'helloadmin-guard' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function what() {
		$text = __( 'Bots that guess passwords start with the logins "admin" and "administrator", the site name and the domain.', 'helloadmin-guard' );
		if ( self::found() ) {
			// What the setting does is in the list of the two ways above the table (ways_html()).
			return $text . ' ' . __( 'The table above lists administrators whose usernames (logins) are best renamed.', 'helloadmin-guard' );
		}
		return $text . ' ' . self::email_only_text();
	}

	/**
	 * {@inheritDoc}
	 */
	public function may_break() {
		return __( 'Users who log in with their username will have to enter their e-mail address instead. Shop and membership login forms that call WordPress accept the e-mail address too. Application passwords and WP-CLI are not affected.', 'helloadmin-guard' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function undo() {
		return __( 'Turn this off: logins work again. A renamed login stays renamed.', 'helloadmin-guard' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function group() {
		return 'login';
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
	 * Place on the tab: after the login limits.
	 *
	 * @return int
	 */
	public function priority() {
		return 14;
	}

	/**
	 * Login by e-mail address only: the username check of WordPress is taken out of the login chain.
	 *
	 * @param Settings $settings Plugin settings.
	 * @return void
	 */
	public function enable( Settings $settings ) {
		add_action(
			'init',
			static function () {
				remove_filter( 'authenticate', 'wp_authenticate_username_password', 20 );
			},
			0
		);
		add_action( 'login_init', array( __CLASS__, 'label' ) );
	}

	/**
	 * Hooks the rename button (also while the switch is off: renaming is useful on its own).
	 *
	 * @return void
	 */
	public static function register() {
		add_action( 'wp_ajax_' . self::ACTION, array( __CLASS__, 'ajax' ) );
		add_action( 'admin_init', array( __CLASS__, 'maybe_handle' ) );
	}

	/**
	 * The login form asks for the e-mail address.
	 *
	 * @return void
	 */
	public static function label() {
		add_filter(
			'gettext',
			static function ( $translation, $text, $domain ) {
				return 'default' === $domain && 'Username or Email Address' === $text ? __( 'Email address', 'helloadmin-guard' ) : $translation;
			},
			10,
			3
		);
	}

	/**
	 * Closed when the switch is on, or when no administrator has an easy login.
	 *
	 * @return bool|null
	 */
	public function probe() {
		return ! has_filter( 'authenticate', 'wp_authenticate_username_password' ) || ! self::found();
	}

	/**
	 * The administrators with an easy login, as lines on the card.
	 *
	 * @return string[]
	 */
	public function warnings() {
		// The login of the current user has its own line, first; the others: one line per reason, the logins in bold,
		// comma-separated (the card allows <strong> in warnings).
		$by_why = array();
		$lines  = array();
		foreach ( self::found() as $user ) {
			$login = '<strong>' . esc_html( $user['login'] ) . '</strong>';
			if ( get_current_user_id() === $user['id'] ) {
				/* translators: 1: login in bold, 2: why it is easy to guess. */
				$lines[] = sprintf( esc_html__( 'Your current administrator login %1$s is easy to guess – %2$s.', 'helloadmin-guard' ), $login, esc_html( $user['why'] ) );
				continue;
			}
			$by_why[ $user['why'] ][] = $login;
		}
		foreach ( $by_why as $why => $logins ) {
			$lines[] = sprintf(
				/* translators: 1: logins in bold, comma-separated, 2: why they are easy to guess. */
				esc_html( _n( 'One of the administrator logins, %1$s, is easy to guess – %2$s.', 'Administrator logins %1$s are easy to guess – %2$s.', count( $logins ), 'helloadmin-guard' ) ),
				implode( ', ', $logins ),
				esc_html( (string) $why )
			);
		}
		return $lines;
	}

	/**
	 * Words of the site name and the domain, as bots would try them.
	 *
	 * @return string[]
	 */
	public static function site_words() {
		$words = array();
		$host  = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$host  = preg_replace( '/^www\./', '', $host );
		$parts = explode( '.', (string) $host );
		if ( count( $parts ) > 1 ) {
			$words[] = $parts[0];
			$words[] = (string) $host;
		}
		$name = strtolower( sanitize_user( (string) get_bloginfo( 'name' ), true ) );
		if ( '' !== $name ) {
			$words[] = $name;
			$words[] = str_replace( array( ' ', '-', '_', '.' ), '', $name );
		}
		return array_values( array_unique( array_filter( $words ) ) );
	}

	/**
	 * Why a login is easy to guess, or an empty string.
	 *
	 * @param string $login Login.
	 * @return string
	 */
	public static function why( $login ) {
		$login = strtolower( (string) $login );
		$bare  = (string) preg_replace( '/[\d_.-]+$/', '', $login );
		if ( in_array( $login, self::COMMON, true ) || in_array( $bare, self::COMMON, true ) ) {
			return __( 'it is one of the first logins bots use to break into accounts', 'helloadmin-guard' );
		}
		if ( in_array( $login, self::site_words(), true ) || in_array( $bare, self::site_words(), true ) ) {
			return __( 'it is the site name or the domain', 'helloadmin-guard' );
		}
		return '';
	}

	/**
	 * Result of found() for this request; cleared after a rename.
	 *
	 * @var array<int, array{id: int, login: string, why: string}>|null
	 */
	private static $found = null;

	/**
	 * Administrators and super admins with an easy login.
	 *
	 * @return array<int, array{id: int, login: string, why: string}>
	 */
	public static function found() {
		$cache = self::$found;
		if ( null !== $cache ) {
			return $cache;
		}
		$ids = get_users(
			array(
				// Administrators, and custom roles with the same powers.
				'capability__in' => array( 'manage_options', 'edit_users', 'promote_users' ),
				'fields'         => 'ID',
				'number'         => 200,
			)
		);
		if ( is_multisite() ) {
			foreach ( get_super_admins() as $login ) {
				$user = get_user_by( 'login', $login );
				if ( $user ) {
					$ids[] = $user->ID;
				}
			}
		}
		$found = array();
		foreach ( array_unique( array_map( 'intval', $ids ) ) as $id ) {
			$user = get_userdata( $id );
			if ( ! $user ) {
				continue;
			}
			$why = self::why( $user->user_login );
			if ( '' !== $why ) {
				$found[ $id ] = array(
					'id'    => $id,
					'login' => (string) $user->user_login,
					'why'   => $why,
				);
			}
		}
		self::$found = $found;
		return $found;
	}

	/**
	 * A login to propose: from the first name, the display name or the e-mail address, plus four random digits.
	 *
	 * @param \WP_User $user User.
	 * @return string
	 */
	public static function proposal( $user ) {
		foreach ( array( $user->first_name, $user->display_name, strtok( (string) $user->user_email, '@' ) ) as $source ) {
			$base = strtolower( sanitize_user( remove_accents( (string) $source ), true ) );
			$base = (string) preg_replace( '/[^a-z0-9]/', '', $base );
			if ( strlen( $base ) >= 3 && '' === self::why( $base ) ) {
				return substr( $base, 0, 20 ) . wp_rand( 1000, 9999 );
			}
		}
		return 'user' . wp_rand( 100000, 999999 );
	}

	/**
	 * The table with a field and a "Rename" button per administrator.
	 *
	 * @return void
	 */
	public function render_extra() {
		if ( ! current_user_can( 'edit_users' ) ) {
			return;
		}
		$found = self::found();
		if ( ! $found ) {
			return;
		}
		echo '<div class="hag-rename">';
		echo self::ways_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
		echo '<table class="widefat striped"><thead><tr>';
		printf( '<th scope="col"><strong>%s</strong></th><th scope="col"><strong>%s</strong></th><td></td></tr></thead><tbody>', esc_html__( 'Username', 'helloadmin-guard' ), esc_html__( 'New username', 'helloadmin-guard' ) );
		foreach ( $found as $item ) {
			$user  = get_userdata( $item['id'] );
			$nonce = wp_create_nonce( self::ACTION . '_' . $item['id'] );
			$url   = add_query_arg(
				array(
					'page'          => Admin_Page::SLUG,
					self::USER_ARG  => $item['id'],
					self::NONCE_ARG => $nonce,
				),
				admin_url( 'admin.php' )
			);
			printf(
				'<tr><td><a href="%1$s" title="%3$s">%2$s</a></td><td><label class="screen-reader-text" for="hag-rename-%4$d">%5$s</label><input type="text" class="regular-text" id="hag-rename-%4$d" name="hag_rename[%4$d]" value="%6$s" maxlength="60" autocomplete="off"></td><td><button type="submit" class="button" formaction="%7$s" formmethod="post" formnovalidate data-user="%4$d" data-nonce="%8$s">%9$s</button></td></tr>',
				esc_url( get_edit_user_link( $item['id'] ) ),
				esc_html( $item['login'] ),
				esc_attr( $item['why'] ),
				(int) $item['id'],
				/* translators: %s: login. */
				esc_html( sprintf( __( 'New username for %s', 'helloadmin-guard' ), $item['login'] ) ),
				esc_attr( $user ? self::proposal( $user ) : '' ),
				esc_url( $url ),
				esc_attr( $nonce ),
				esc_html__( 'Rename', 'helloadmin-guard' )
			);
		}
		echo '</tbody></table></div>';
	}

	/**
	 * What the setting does: in the card description, or in the first of the two ways when the table is shown.
	 *
	 * @return string
	 */
	private static function email_only_text() {
		return __( 'With this setting on, the login form, XML-RPC and the REST API accept the e-mail address and no longer the login, so a login that shows on the site or in a leak is of no use for guessing.', 'helloadmin-guard' );
	}

	/**
	 * The two ways out above the card table: the switch, or renaming.
	 *
	 * @return string HTML.
	 */
	public static function ways_html() {
		$bold = array( 'strong' => array() );
		return sprintf(
			'<p>%1$s</p><ol><li>%2$s</li><li>%3$s</li></ol>',
			esc_html__( 'Logins that are used everywhere can be dealt with in two ways:', 'helloadmin-guard' ),
			wp_kses( __( '<strong>Turn this setting on.</strong> Then the login form of the site takes the e-mail address instead of the username (login).', 'helloadmin-guard' ), $bold ) . ' ' . esc_html( self::email_only_text() ),
			wp_kses( __( '<strong>Rename the user.</strong> If you rename the user you are logged in as, you stay logged in in this browser and are logged out in the others.', 'helloadmin-guard' ), $bold )
		);
	}

	/**
	 * Renames a login: checks it, writes it, keeps the current user logged in.
	 *
	 * @param int    $id    User ID.
	 * @param string $login New login.
	 * @return string|\WP_Error Message, or the reason it was refused.
	 */
	public static function rename( $id, $login ) {
		global $wpdb;
		$user  = get_userdata( $id );
		$login = trim( (string) $login );
		if ( ! $user ) {
			return new \WP_Error( 'no_user', __( 'This user no longer exists.', 'helloadmin-guard' ) );
		}
		// On a network only a super admin may rename a super admin.
		if ( is_multisite() && is_super_admin( $id ) && ! is_super_admin() ) {
			return new \WP_Error( 'not_allowed', __( 'Sorry, you are not allowed to do this.', 'helloadmin-guard' ) );
		}
		if ( '' === $login || sanitize_user( $login, true ) !== $login || strlen( $login ) > 60 ) {
			return new \WP_Error( 'bad_login', __( 'Use 3 to 60 Latin letters, digits and the signs _ . - @ only.', 'helloadmin-guard' ) );
		}
		if ( strlen( $login ) < 3 || ! preg_match( '/[a-z0-9]/i', $login ) ) {
			return new \WP_Error( 'bad_login', __( 'Use 3 to 60 Latin letters, digits and the signs _ . - @ only.', 'helloadmin-guard' ) );
		}
		if ( '' !== self::why( $login ) ) {
			return new \WP_Error( 'easy_login', __( 'This login is easy to guess too: choose another one.', 'helloadmin-guard' ) );
		}
		if ( username_exists( $login ) || ( is_email( $login ) && email_exists( $login ) && (int) email_exists( $login ) !== $id ) ) {
			return new \WP_Error( 'taken', __( 'This login is taken: choose another one.', 'helloadmin-guard' ) );
		}
		$old  = (string) $user->user_login;
		$data = array( 'user_login' => $login );
		// The author address made from the old login would keep showing it.
		if ( sanitize_title( $old ) === $user->user_nicename ) {
			$slug = sanitize_title( $login );
			$try  = $slug;
			$n    = 2;
			while ( $n < 100 && get_user_by( 'slug', $try ) ) {
				$try = $slug . '-' . $n;
				++$n;
			}
			$data['user_nicename'] = '' !== $slug ? $try : 'user-' . $id;
		}
		$done = $wpdb->update( $wpdb->users, $data, array( 'ID' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- WordPress has no function that changes a login.
		if ( ! $done ) {
			// Nothing was written: the cookie, the super admin list and the caches stay as they are.
			return new \WP_Error( 'db', __( 'The login could not be saved in the database. Nothing changed.', 'helloadmin-guard' ) );
		}
		self::$found = null;
		clean_user_cache( $user );
		\HelloAdmin\Guard\User_Names::forget();
		if ( is_multisite() && is_super_admin( $id ) ) {
			$admins = (array) get_site_option( 'site_admins', array() );
			$key    = array_search( $old, $admins, true );
			if ( false !== $key ) {
				$admins[ $key ] = $login;
				update_site_option( 'site_admins', $admins );
			}
		}
		if ( get_current_user_id() === $id ) {
			// The login cookie names the login: a new one for this browser, the other browsers log in again.
			wp_set_auth_cookie( $id, true );
		}
		/* translators: 1: old login, 2: new login. */
		return sprintf( __( 'Renamed: %1$s is now %2$s.', 'helloadmin-guard' ), $old, $login );
	}

	/**
	 * "Rename" with JavaScript.
	 *
	 * @return void
	 */
	public static function ajax() {
		$id = isset( $_POST['user'] ) ? absint( $_POST['user'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked right below.
		check_ajax_referer( self::ACTION . '_' . $id, 'nonce' );
		if ( ! $id || ! current_user_can( 'edit_user', $id ) || ! current_user_can( 'edit_users' ) ) {
			wp_send_json_error( array( 'message' => __( 'Sorry, you are not allowed to do this.', 'helloadmin-guard' ) ), 403 );
		}
		$login  = isset( $_POST['login'] ) && is_string( $_POST['login'] ) ? sanitize_text_field( wp_unslash( $_POST['login'] ) ) : '';
		$result = self::rename( $id, $login );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		wp_send_json_success( array( 'message' => $result ) );
	}

	/**
	 * "Rename" without JavaScript: the button posts the settings form to the plugin page with its own arguments.
	 *
	 * @return void
	 */
	public static function maybe_handle() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only routes the request, the nonce is checked below.
		if ( ! isset( $_GET[ self::USER_ARG ], $_SERVER['REQUEST_METHOD'] ) || 'POST' !== $_SERVER['REQUEST_METHOD'] ) {
			return;
		}
		$id    = absint( $_GET[ self::USER_ARG ] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked right below.
		$nonce = isset( $_GET[ self::NONCE_ARG ] ) ? sanitize_text_field( wp_unslash( $_GET[ self::NONCE_ARG ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- this is the nonce.
		if ( ! wp_verify_nonce( $nonce, self::ACTION . '_' . $id ) || ! current_user_can( 'edit_user', $id ) || ! current_user_can( 'edit_users' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do this.', 'helloadmin-guard' ), '', array( 'response' => 403 ) );
		}
		$all    = isset( $_POST['hag_rename'] ) && is_array( $_POST['hag_rename'] ) ? wp_unslash( $_POST['hag_rename'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- one value is taken and sanitized below.
		$login  = isset( $all[ $id ] ) && is_string( $all[ $id ] ) ? sanitize_text_field( $all[ $id ] ) : '';
		$result = self::rename( $id, $login );
		add_settings_error( Settings::OPTION, 'hag_rename', is_wp_error( $result ) ? $result->get_error_message() : $result, is_wp_error( $result ) ? 'error' : 'success' );
		set_transient( 'settings_errors', get_settings_errors(), 30 );
		wp_safe_redirect( Setting_Panel::url( 'risky_logins', array( 'settings-updated' => 'true' ) ) );
		exit;
	}

	/**
	 * Data for the "Rename" button script.
	 *
	 * @return array<string, string>
	 */
	public static function script_data() {
		return array(
			'renameAction'  => self::ACTION,
			'renameWorking' => __( 'Renaming…', 'helloadmin-guard' ),
			'renameFailed'  => __( 'Nothing was changed: the server did not answer. Reload the page and try again.', 'helloadmin-guard' ),
		);
	}
}
