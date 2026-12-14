<?php
/**
 * Turns off the login of one user without deleting the account.
 *
 * @package HelloAdmin\Guard
 */

namespace HelloAdmin\Guard;

defined( 'ABSPATH' ) || exit;

/**
 * For former staff, an agency whose work is done, a contractor between jobs: the account, its posts and its data
 * stay, but nobody can use it. Users → the row of the user → "Turn off login". A turned-off user:
 *
 * - is no user for WordPress at all (determine_current_user gives 0): no login cookie, application password,
 *   XML-RPC or REST login works, also the ones made before;
 * - is refused on the login form with a plain message;
 * - cannot reset the password;
 * - loses every open session at once.
 *
 * Kept in user meta META (time and who). Nobody can turn off their own login or a super admin's.
 */
class Disable_Users {

	/**
	 * User meta: array( 'time' => int, 'by' => int ).
	 */
	const META = 'helloadmin_guard_disabled';

	/**
	 * Row action and nonce base.
	 */
	const ACTION = 'helloadmin_guard_user_login';

	/**
	 * Hooks the checks and the Users screen.
	 *
	 * @return void
	 */
	public static function register() {
		add_filter( 'determine_current_user', array( __CLASS__, 'current_user' ), 1000 ); // After every login method, core and plugins.
		add_filter( 'authenticate', array( __CLASS__, 'authenticate' ), 99 );
		add_filter( 'allow_password_reset', array( __CLASS__, 'allow_reset' ), 10, 2 );
		add_filter( 'user_row_actions', array( __CLASS__, 'row_action' ), 10, 2 );
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle' ) );
		add_filter( 'manage_users_columns', array( __CLASS__, 'column' ) );
		add_filter( 'manage_users_custom_column', array( __CLASS__, 'column_value' ), 10, 3 );
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
		add_action( 'validate_password_reset', array( __CLASS__, 'refuse_reset' ), 10, 2 );
		// Network Admin → Users on multisite.
		add_filter( 'ms_user_row_actions', array( __CLASS__, 'row_action' ), 10, 2 );
		add_filter( 'wpmu_users_columns', array( __CLASS__, 'column' ) );
		add_action( 'network_admin_notices', array( __CLASS__, 'notice' ) );
	}

	/**
	 * A reset link mailed before the login was turned off does not set a new password either.
	 *
	 * @param \WP_Error               $errors Errors of the reset form.
	 * @param \WP_User|\WP_Error|null $user   User of the link.
	 * @return void
	 */
	public static function refuse_reset( $errors, $user ) {
		if ( $user instanceof \WP_User && self::is_disabled( $user->ID ) ) {
			$errors->add( 'helloadmin_guard_disabled', __( 'This account is turned off. Ask the site administrator.', 'helloadmin-guard' ) );
		}
	}

	/**
	 * Whether a user's login is turned off.
	 *
	 * @param int $id User ID.
	 * @return bool
	 */
	public static function is_disabled( $id ) {
		return $id > 0 && '' !== get_user_meta( (int) $id, self::META, true );
	}

	/**
	 * A turned-off user is no user: every way of logging in ends here, also cookies and passwords made before.
	 *
	 * @param int|false $user_id User found by the earlier filters.
	 * @return int|false
	 */
	public static function current_user( $user_id ) {
		return $user_id && self::is_disabled( (int) $user_id ) ? 0 : $user_id;
	}

	/**
	 * The login form says why.
	 *
	 * @param \WP_User|\WP_Error|null $user Result of the earlier checks.
	 * @return \WP_User|\WP_Error|null
	 */
	public static function authenticate( $user ) {
		if ( $user instanceof \WP_User && self::is_disabled( $user->ID ) ) {
			return new \WP_Error( 'helloadmin_guard_disabled', __( 'This account is turned off. Ask the site administrator.', 'helloadmin-guard' ) );
		}
		return $user;
	}

	/**
	 * No password reset for a turned-off user.
	 *
	 * @param bool|\WP_Error $allow Earlier answer.
	 * @param int            $id    User ID.
	 * @return bool|\WP_Error
	 */
	public static function allow_reset( $allow, $id ) {
		return self::is_disabled( (int) $id ) ? false : $allow;
	}

	/**
	 * Whether the current user may turn this user's login off or on.
	 *
	 * @param int $id User ID.
	 * @return bool
	 */
	private static function can_change( $id ) {
		return $id > 0 && get_current_user_id() !== $id && ! is_super_admin( $id ) && current_user_can( 'edit_user', $id ) && current_user_can( 'edit_users' );
	}

	/**
	 * "Turn off login" / "Turn on login" under the user name.
	 *
	 * @param array<string, string> $actions Row actions.
	 * @param \WP_User              $user    User of the row.
	 * @return array<string, string>
	 */
	public static function row_action( $actions, $user ) {
		if ( ! self::can_change( (int) $user->ID ) ) {
			return $actions;
		}
		$off                               = self::is_disabled( (int) $user->ID );
		$url                               = wp_nonce_url(
			add_query_arg(
				array(
					'action' => self::ACTION,
					'user'   => (int) $user->ID,
					'do'     => $off ? 'on' : 'off',
				),
				admin_url( 'admin-post.php' )
			),
			self::ACTION . '_' . $user->ID
		);
		$actions['helloadmin_guard_login'] = sprintf( '<a href="%s">%s</a>', esc_url( $url ), esc_html( $off ? __( 'Turn on login', 'helloadmin-guard' ) : __( 'Turn off login', 'helloadmin-guard' ) ) );
		return $actions;
	}

	/**
	 * The row action: turns the login off (and ends the sessions) or on, then back to the list.
	 *
	 * @return void
	 */
	public static function handle() {
		$id = isset( $_GET['user'] ) ? absint( $_GET['user'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked right below.
		check_admin_referer( self::ACTION . '_' . $id );
		if ( ! self::can_change( $id ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do this.', 'helloadmin-guard' ), '', array( 'response' => 403 ) );
		}
		$do = isset( $_GET['do'] ) ? sanitize_key( wp_unslash( $_GET['do'] ) ) : '';
		if ( ! in_array( $do, array( 'on', 'off' ), true ) ) {
			wp_die( esc_html__( 'Nothing was changed.', 'helloadmin-guard' ), '', array( 'response' => 400 ) );
		}
		if ( 'off' === $do ) {
			update_user_meta(
				$id,
				self::META,
				array(
					'time' => time(),
					'by'   => get_current_user_id(),
				)
			);
			\WP_Session_Tokens::get_instance( $id )->destroy_all();
			// Reset links mailed before stop working.
			global $wpdb;
			$wpdb->update( $wpdb->users, array( 'user_activation_key' => '' ), array( 'ID' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- no API clears the reset key.
			clean_user_cache( $id );
			$done = 'off';
		} else {
			delete_user_meta( $id, self::META );
			$done = 'on';
		}
		$back = wp_get_referer();
		$back = $back ? $back : admin_url( 'users.php' );
		wp_safe_redirect(
			add_query_arg(
				array(
					'hag_login' => $done,
					'hag_user'  => $id,
				),
				remove_query_arg( array( 'hag_login', 'hag_user' ), $back )
			)
		);
		exit;
	}

	/**
	 * Message after the row action.
	 *
	 * @return void
	 */
	public static function notice() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- only a message after a checked action.
		if ( ! isset( $_GET['hag_login'], $_GET['hag_user'] ) || ! current_user_can( 'edit_users' ) ) {
			return;
		}
		$user = get_userdata( absint( $_GET['hag_user'] ) );
		$done = sanitize_key( wp_unslash( $_GET['hag_login'] ) );
		// phpcs:enable
		if ( ! $user ) {
			return;
		}
		$text = 'off' === $done
			/* translators: %s: user login. */
			? sprintf( __( 'The login of %s is turned off and every open session of this user is ended. The account and its posts stay.', 'helloadmin-guard' ), $user->user_login )
			/* translators: %s: user login. */
			: sprintf( __( 'The login of %s is turned on again.', 'helloadmin-guard' ), $user->user_login );
		printf( '<div class="notice notice-success is-dismissible"><p>%s</p></div>', esc_html( $text ) );
	}

	/**
	 * A column that shows turned-off logins on the Users screen.
	 *
	 * @param array<string, string> $columns Columns.
	 * @return array<string, string>
	 */
	public static function column( $columns ) {
		$columns['helloadmin_guard_login'] = __( 'Login', 'helloadmin-guard' );
		return $columns;
	}

	/**
	 * Value of the column: empty, or "Turned off" with the date.
	 *
	 * @param string $value   Earlier value.
	 * @param string $column  Column name.
	 * @param int    $user_id User ID.
	 * @return string
	 */
	public static function column_value( $value, $column, $user_id ) {
		if ( 'helloadmin_guard_login' !== $column ) {
			return $value;
		}
		$meta = get_user_meta( (int) $user_id, self::META, true );
		if ( ! is_array( $meta ) ) {
			return '';
		}
		$date = date_i18n( (string) get_option( 'date_format' ), isset( $meta['time'] ) ? (int) $meta['time'] : time() );
		$by   = isset( $meta['by'] ) ? get_userdata( (int) $meta['by'] ) : false;
		if ( $by ) {
			/* translators: 1: date, 2: login of the user who turned it off. */
			$text = sprintf( __( 'Turned off %1$s by %2$s', 'helloadmin-guard' ), $date, $by->user_login );
		} else {
			/* translators: %s: date. */
			$text = sprintf( __( 'Turned off %s', 'helloadmin-guard' ), $date );
		}
		return '<strong>' . esc_html( $text ) . '</strong>';
	}
}
