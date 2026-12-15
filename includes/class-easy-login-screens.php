<?php
/**
 * Easy logins on the WordPress user screens: a mark in the Users list, a notice on the profile, a hint on Add New User.
 *
 * @package HelloAdmin\Guard
 */

namespace HelloAdmin\Guard;

use HelloAdmin\Guard\Features\Risky_Logins;

defined( 'ABSPATH' ) || exit;

/**
 * The card lists administrators; the owner also meets logins on the WordPress screens, so they are marked there:
 *
 * - Users: a yellow triangle next to the login, with the reason on hover and a link to the profile;
 * - the profile (own or another user's): a notice with the reason and a "Rename" button (same AJAX as the card);
 * - Add New User: a hint while the login is typed. Nothing is refused: shops, imports and SSO create users too.
 *
 * Only staff is marked: users who can write posts or run the site. A shop customer or a subscriber with "admin12"
 * is the customer's business, not the owner's. Nothing is shown while "Log in with the e-mail address only" is on:
 * then a guessed login is of no use.
 */
class Easy_Login_Screens {

	/**
	 * Rows of the Users list with an easy login: user ID => reason.
	 *
	 * @var array<int, string>
	 */
	private static $marked = array();

	/**
	 * Hooks the screens.
	 *
	 * @return void
	 */
	public static function register() {
		add_filter( 'user_row_actions', array( __CLASS__, 'collect' ), 10, 2 );
		add_filter( 'ms_user_row_actions', array( __CLASS__, 'collect' ), 10, 2 );
		add_action( 'admin_notices', array( __CLASS__, 'profile_notice' ), 1 ); // Before the notices of other plugins.
		add_action( 'network_admin_notices', array( __CLASS__, 'profile_notice' ) );
		add_action( 'admin_footer-users.php', array( __CLASS__, 'list_script' ) );
		add_action( 'admin_footer-user-edit.php', array( __CLASS__, 'profile_script' ) );
		add_action( 'admin_footer-profile.php', array( __CLASS__, 'profile_script' ) );
		add_action( 'admin_footer-user-new.php', array( __CLASS__, 'new_user_script' ) );
	}

	/**
	 * Whether the marks are needed at all.
	 *
	 * @return bool
	 */
	private static function active() {
		return current_user_can( 'edit_users' ) && ! Pause::active() && ! Plugin::instance()->settings()->is_enabled( 'risky_logins' );
	}

	/**
	 * Whether a user is staff: can write posts or run the site (not a customer or a subscriber).
	 *
	 * @param \WP_User $user User.
	 * @return bool
	 */
	public static function is_staff( $user ) {
		foreach ( array( 'edit_posts', 'manage_options', 'edit_users', 'promote_users' ) as $cap ) {
			if ( user_can( $user, $cap ) ) {
				return true;
			}
		}
		return is_multisite() && is_super_admin( $user->ID );
	}

	/**
	 * Why a staff user's login is easy to guess, or an empty string.
	 *
	 * @param \WP_User $user User.
	 * @return string
	 */
	private static function why( $user ) {
		return self::is_staff( $user ) ? Risky_Logins::why( $user->user_login ) : '';
	}

	/**
	 * Notes the rows with an easy login while the Users list is printed (no extra queries).
	 *
	 * @param array<string, string> $actions Row actions.
	 * @param \WP_User              $user    User of the row.
	 * @return array<string, string>
	 */
	public static function collect( $actions, $user ) {
		if ( $user instanceof \WP_User && self::active() ) {
			$why = self::why( $user );
			if ( '' !== $why ) {
				self::$marked[ (int) $user->ID ] = $why;
			}
		}
		return $actions;
	}

	/**
	 * The yellow triangles next to the logins in the Users list.
	 *
	 * @return void
	 */
	public static function list_script() {
		if ( ! self::$marked ) {
			return;
		}
		$rows = array();
		foreach ( self::$marked as $id => $why ) {
			$rows[ $id ] = array(
				'title' => __( 'Easy login – a login bots use to break into accounts. Open the profile to rename it.', 'helloadmin-guard' ),
				'url'   => get_edit_user_link( $id ) . '#hag-easy-login',
			);
		}
		self::style();
		$script = 'document.querySelectorAll("tr[id^=user-]").forEach(function(tr){var r=hagEasyLogins[tr.id.slice(5)],s=tr.querySelector(".column-username strong");if(!r||!s){return;}var a=document.createElement("a");a.href=r.url;a.className="hag-easy-mark";a.title=r.title;a.setAttribute("aria-label",r.title);a.innerHTML="<svg width=\"18\" height=\"18\" viewBox=\"0 0 24 24\" aria-hidden=\"true\" focusable=\"false\"><path d=\"M12 2.5 1.5 21h21z\" fill=\"#f0b849\" stroke=\"#996800\" stroke-width=\"1.2\" stroke-linejoin=\"round\"/><rect x=\"11\" y=\"9\" width=\"2\" height=\"6.5\" rx=\"1\" fill=\"#1d2327\"/><circle cx=\"12\" cy=\"18\" r=\"1.2\" fill=\"#1d2327\"/></svg>";s.insertAdjacentElement("afterend",a);});';
		wp_print_inline_script_tag( 'var hagEasyLogins=' . wp_json_encode( $rows, JSON_HEX_TAG | JSON_HEX_AMP ) . ';' . $script );
	}

	/**
	 * User shown on the profile screen, or null.
	 *
	 * @return \WP_User|null
	 */
	private static function profile_user() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! in_array( $screen->base, array( 'user-edit', 'profile' ), true ) ) {
			return null;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only, the screen's own argument.
		$id   = 'profile' === $screen->base ? get_current_user_id() : ( isset( $_GET['user_id'] ) ? absint( $_GET['user_id'] ) : 0 );
		$user = $id ? get_userdata( $id ) : false;
		return $user && current_user_can( 'edit_user', $user->ID ) ? $user : null;
	}

	/**
	 * The notice above the profile form, with the "Rename" button.
	 *
	 * @return void
	 */
	public static function profile_notice() {
		self::name_notice();
		if ( ! self::active() ) {
			return;
		}
		$user = self::profile_user();
		$why  = $user ? self::why( $user ) : '';
		if ( '' === $why ) {
			return;
		}
		$self  = get_current_user_id() === (int) $user->ID;
		$nonce = wp_create_nonce( Risky_Logins::ACTION . '_' . $user->ID );
		echo '<div class="notice notice-warning hag-easy-notice" id="hag-easy-login">';
		printf(
			'<p><strong>%s</strong> %s &#x1F4AA;</p>',
			/* translators: 1: login, 2: why it is easy to guess. */
			esc_html( sprintf( __( 'The login "%1$s" is easy to guess – %2$s.', 'helloadmin-guard' ), $user->user_login, $why ) ),
			sprintf(
				/* translators: %s: plugin name in bold. */
				esc_html__( 'Bots that guess passwords try such logins first, and WordPress itself cannot change a login. %s can.', 'helloadmin-guard' ),
				'<strong>HelloAdmin Guard</strong>'
			)
		); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped parts.
		printf(
			'<p class="hag-easy-form"><label for="hag-easy-new">%1$s</label> <input type="text" class="regular-text" id="hag-easy-new" value="%2$s" maxlength="60" autocomplete="off"> <button type="button" class="button button-primary" id="hag-easy-rename" data-user="%3$d" data-nonce="%4$s">%5$s</button> <span class="hag-easy-result" role="status"></span></p>',
			esc_html__( 'New login', 'helloadmin-guard' ),
			esc_attr( Risky_Logins::proposal( $user ) ),
			(int) $user->ID,
			esc_attr( $nonce ),
			esc_html__( 'Rename', 'helloadmin-guard' )
		);
		printf(
			'<p>%s</p></div>',
			esc_html(
				$self
					? __( 'After renaming, log in with the new login or your e-mail address. The password, the e-mail address and the posts stay. You stay logged in in this browser; other browsers ask you to log in again.', 'helloadmin-guard' )
					: __( 'After renaming, this user logs in with the new login or the e-mail address: tell them. The password, the e-mail address and the posts stay.', 'helloadmin-guard' )
			)
		);
	}

	/**
	 * The name shown on the site is the login ("Display name publicly as" = login): visible under posts and in
	 * comments, so half of the login pair is public. Staff only; also while login by e-mail only is on (the name
	 * still tells bots and phishers who runs the site).
	 *
	 * @return void
	 */
	private static function name_notice() {
		if ( ! current_user_can( 'edit_users' ) || Pause::active() ) {
			return;
		}
		$user = self::profile_user();
		if ( ! $user || ! self::is_staff( $user ) || ! User_Names::name_leaks( $user ) ) {
			return;
		}
		printf(
			'<div class="notice notice-warning hag-easy-notice"><p><strong>%s</strong> %s <a href="#display_name">%s</a></p></div>',
			/* translators: %s: login. */
			esc_html( sprintf( __( 'The name shown on the site is the login "%s".', 'helloadmin-guard' ), $user->user_login ) ),
			esc_html__( 'It is visible under posts and in comments, so anyone can read half of the login pair. Choose another name in "Display name publicly as" below and save the profile.', 'helloadmin-guard' ),
			esc_html__( 'Go to the field', 'helloadmin-guard' )
		);
	}

	/**
	 * "Rename" on the profile: the card's AJAX action, then a reload (the form below shows the old login).
	 *
	 * @return void
	 */
	public static function profile_script() {
		if ( ! self::active() || ! self::profile_user() ) {
			return;
		}
		self::style();
		$data   = array(
			'ajax'    => admin_url( 'admin-ajax.php' ),
			'action'  => Risky_Logins::ACTION,
			'working' => __( 'Renaming…', 'helloadmin-guard' ),
			'failed'  => __( 'Nothing was changed: the server did not answer. Reload the page and try again.', 'helloadmin-guard' ),
		);
		$script = '(function(d){var b=document.getElementById("hag-easy-rename"),i=document.getElementById("hag-easy-new");if(!b||!i||!window.fetch){return;}var out=b.parentNode.querySelector(".hag-easy-result");'
			. 'b.addEventListener("click",function(){b.disabled=true;out.textContent=d.working;'
			. 'fetch(d.ajax,{method:"POST",credentials:"same-origin",body:new URLSearchParams({action:d.action,user:b.getAttribute("data-user"),nonce:b.getAttribute("data-nonce"),login:i.value})})'
			. '.then(function(r){return r.json();}).then(function(r){out.textContent=r&&r.data&&r.data.message?r.data.message:d.failed;if(r&&r.success){setTimeout(function(){location.reload();},1500);}else{b.disabled=false;}})'
			. '.catch(function(){out.textContent=d.failed;b.disabled=false;});});'
			. 'i.addEventListener("keydown",function(e){if("Enter"===e.key){e.preventDefault();b.click();}});})(' . wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP ) . ');';
		wp_print_inline_script_tag( $script );
	}

	/**
	 * Add New User: a hint under the login field while it is typed, for staff roles only. Nothing is refused.
	 *
	 * @return void
	 */
	public static function new_user_script() {
		if ( ! self::active() ) {
			return;
		}
		$staff = array();
		foreach ( wp_roles()->roles as $slug => $role ) {
			$caps = isset( $role['capabilities'] ) ? (array) $role['capabilities'] : array();
			foreach ( array( 'edit_posts', 'manage_options', 'edit_users', 'promote_users' ) as $cap ) {
				if ( ! empty( $caps[ $cap ] ) ) {
					$staff[] = (string) $slug;
					break;
				}
			}
		}
		self::style();
		$data   = array(
			'common' => Risky_Logins::COMMON,
			'site'   => Risky_Logins::site_words(),
			'staff'  => $staff,
			'bots'   => __( 'Easy login – one of the first logins bots use to break into accounts. Better choose another one; you can still use it.', 'helloadmin-guard' ),
			'name'   => __( 'Easy login – the site name or the domain. Better choose another one; you can still use it.', 'helloadmin-guard' ),
		);
		$script = '(function(d){var f=document.getElementById("user_login"),r=document.getElementById("role");if(!f){return;}var p=document.createElement("p");p.className="hag-easy-hint";p.setAttribute("role","status");f.insertAdjacentElement("afterend",p);'
			. 'function check(){var l=f.value.trim().toLowerCase(),b=l.replace(/[\d_.-]+$/,""),t="";if(r&&d.staff.indexOf(r.value)<0){t="";}else if(d.common.indexOf(l)>-1||d.common.indexOf(b)>-1){t=d.bots;}else if(d.site.indexOf(l)>-1||d.site.indexOf(b)>-1){t=d.name;}p.textContent=t;p.style.display=t?"":"none";}'
			. 'f.addEventListener("input",check);if(r){r.addEventListener("change",check);}check();})(' . wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP ) . ');';
		wp_print_inline_script_tag( $script );
	}

	/**
	 * Styles of the marks (printed once).
	 *
	 * @return void
	 */
	private static function style() {
		static $done = false;
		if ( $done ) {
			return;
		}
		$done = true;
		echo '<style>.hag-easy-mark{display:inline-block;margin-left:4px;text-decoration:none;vertical-align:-3px}.hag-easy-mark svg{display:block}.hag-easy-hint{margin:6px 0 0;padding:4px 8px;border-left:4px solid #dba617;background:#fcf9e8;max-width:25em}.hag-easy-form label{font-weight:600}.hag-easy-result{margin-left:6px}</style>';
	}
}
