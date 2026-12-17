<?php
/**
 * Export and import of the settings as a JSON file: set up one site, copy the setup to the next.
 *
 * @package HelloAdmin\Guard
 */

namespace HelloAdmin\Guard;

defined( 'ABSPATH' ) || exit;

/**
 * Agencies and freelancers set up many sites the same way. The file holds the switches, their fields, the
 * "not needed" marks and the display preferences, nothing else: no user data, no lists the alerts watch.
 *
 * The login address goes into the file only when asked for (the same address on several sites is handy for an
 * agency, but the file then tells where every login page is). On import the form offers this site's address, or a
 * new random one, to change or keep; "take it from the file" uses the file's address when it has one. Empty =
 * "Custom login URL" stays off. A refused address stops the import before anything changes.
 * Values that point at things of the other site (a blog page by its ID) fall back to this site's default when the
 * field cleans them. The import runs through the same checks as a save on the settings page: server rules are
 * written and checked, what cannot be applied stays off.
 *
 * Format 1:
 * { "plugin": "helloadmin-guard", "format": 1, "version": "0.10.0", "exported": "2026-12-11T10:00:00+00:00",
 *   "site": "https://example.com", "settings": { "enabled": {...}, "fields": {...}, "skip": {...}, "prefs": {...} } }
 */
class Transfer {

	/**
	 * Version of the file layout. A newer file is refused rather than half read.
	 */
	const FORMAT = 1;

	/**
	 * Action name for admin-post.php and the nonces.
	 */
	const ACTION = 'helloadmin_guard_transfer';

	/**
	 * Transient prefix for the result messages (one per user, shown once).
	 */
	const RESULT = 'helloadmin_guard_transfer_result_';

	/**
	 * Largest file accepted, in bytes. A real export is a few kilobytes.
	 */
	const MAX_BYTES = 200000;

	/**
	 * The export: the stored settings, without the login address unless asked for.
	 *
	 * @param bool $with_login Include the login address.
	 * @return array<string, mixed>
	 */
	public static function export_data( $with_login = false ) {
		$option = get_option( Settings::OPTION, array() );
		$option = is_array( $option ) ? $option : array();
		$out    = array();
		foreach ( array( 'enabled', 'fields', 'skip', 'prefs' ) as $key ) {
			$out[ $key ] = isset( $option[ $key ] ) && is_array( $option[ $key ] ) ? $option[ $key ] : array();
		}
		// The login address only when asked for: whoever gets the file then knows the login page of every site that
		// imports it with "take the address from the file".
		if ( ! $with_login || empty( $out['fields']['login_url']['slug'] ) ) {
			unset( $out['fields']['login_url']['slug'] );
		}
		return array(
			'plugin'   => 'helloadmin-guard',
			'format'   => self::FORMAT,
			'version'  => HELLOADMIN_GUARD_VERSION,
			'exported' => gmdate( 'c' ),
			'site'     => home_url( '/' ),
			'settings' => $out,
		);
	}

	/**
	 * The export as pretty JSON.
	 *
	 * @param bool $with_login Include the login address.
	 * @return string
	 */
	public static function export_json( $with_login = false ) {
		return (string) wp_json_encode( self::export_data( $with_login ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
	}

	/**
	 * File name for the download: helloadmin-guard-settings-example.com-2026-12-11.json.
	 *
	 * @return string
	 */
	public static function file_name() {
		$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		// Not sanitize_file_name(): it puts "_" between the dots of a host name (example.co_.uk).
		$host = (string) preg_replace( '/[^a-z0-9.-]+/', '-', strtolower( $host ) );
		return 'helloadmin-guard-settings-' . ( '' !== trim( $host, '.-' ) ? trim( $host, '.-' ) : 'site' ) . '-' . gmdate( 'Y-m-d' ) . '.json';
	}

	/**
	 * Reads an export file.
	 *
	 * @param string $json File content.
	 * @return array<string, mixed>|\WP_Error The "settings" part, or why the file was refused.
	 */
	public static function parse( $json ) {
		if ( strlen( $json ) > self::MAX_BYTES ) {
			return new \WP_Error( 'too_big', __( 'The file is too big for a settings export of this plugin.', 'helloadmin-guard' ) );
		}
		$data = json_decode( $json, true );
		if ( ! is_array( $data ) || ! isset( $data['plugin'] ) || 'helloadmin-guard' !== $data['plugin'] || ! isset( $data['settings'] ) || ! is_array( $data['settings'] ) ) {
			return new \WP_Error( 'not_export', __( 'This is not a settings export of HelloAdmin Guard.', 'helloadmin-guard' ) );
		}
		if ( ! isset( $data['format'] ) || (int) $data['format'] > self::FORMAT || (int) $data['format'] < 1 ) {
			return new \WP_Error( 'newer_format', __( 'The file was made by a newer version of HelloAdmin Guard. Update the plugin on this site first.', 'helloadmin-guard' ) );
		}
		return $data['settings'];
	}

	/**
	 * Login address of this site, or a new random one when it has none: used by WP-CLI without --slug, and kept in the
	 * login field when an import leaves the setting off.
	 *
	 * @return string
	 */
	public static function suggested_slug() {
		$slug = self::current_slug();
		return '' !== $slug ? $slug : 'login-' . strtolower( wp_generate_password( 6, false ) );
	}

	/**
	 * Login address saved on this site, or empty: the value of the import form field (empty shows the placeholder
	 * "No custom login URL set").
	 *
	 * @return string
	 */
	public static function current_slug() {
		$stored = get_option( Settings::OPTION, array() );
		return is_array( $stored ) && isset( $stored['fields']['login_url']['slug'] ) && is_string( $stored['fields']['login_url']['slug'] ) ? $stored['fields']['login_url']['slug'] : '';
	}

	/**
	 * Cleans the imported settings for this site: unknown settings and fields dropped, every value through the field's
	 * own check, and the login address chosen for this site.
	 *
	 * @param array<string, mixed>   $settings  The "settings" part of the file.
	 * @param array<string, Feature> $features  Registered features.
	 * @param string                 $slug      Login address for this site (form field or --slug); empty = the
	 *                                          custom login address stays off.
	 * @param bool                   $from_file Take the login address from the file when it has a valid one.
	 * @return array{settings: array<string, mixed>, login_off: bool, slug: string}|\WP_Error login_off: the file
	 *         turns the login address on but no address was given, so it stays off. A WP_Error when the address is
	 *         refused: nothing is imported then.
	 */
	public static function prepare( array $settings, array $features, $slug, $from_file = false ) {
		$input = array();
		foreach ( array( 'enabled', 'fields', 'skip' ) as $key ) {
			$input[ $key ] = isset( $settings[ $key ] ) && is_array( $settings[ $key ] ) ? $settings[ $key ] : array();
		}
		if ( isset( $input['fields']['login_url'] ) && ! is_array( $input['fields']['login_url'] ) ) {
			$input['fields']['login_url'] = array();
		}
		$in_file = isset( $input['fields']['login_url']['slug'] ) && is_string( $input['fields']['login_url']['slug'] ) ? Features\Login_Url::clean_slug( $input['fields']['login_url']['slug'] ) : '';
		$slug    = $from_file && '' !== $in_file ? $in_file : Features\Login_Url::clean_slug( $slug );
		if ( '' !== $slug ) {
			$problem = Features\Login_Url::slug_problem( $slug );
			if ( '' !== $problem ) {
				return new \WP_Error( 'bad_slug', $problem );
			}
		}
		$login_off = '' === $slug && ! empty( $input['enabled']['login_url'] );
		if ( '' === $slug ) {
			unset( $input['enabled']['login_url'] );
		}
		// Checked above: the field's own check would refuse "" and say so, and keep the old address over a new one.
		unset( $input['fields']['login_url'] );
		$clean = Settings::sanitize( $input, $features, true );
		// No address: the setting is off; the field keeps this site's address (or a new random one), so the next save
		// does not refuse an empty one.
		$clean['fields']['login_url']['slug'] = '' !== $slug ? $slug : self::suggested_slug();
		$prefs                                = isset( $settings['prefs'] ) && is_array( $settings['prefs'] ) ? $settings['prefs'] : array();
		$clean['prefs']                       = array( 'menu_count' => ! isset( $prefs['menu_count'] ) || (bool) $prefs['menu_count'] );
		return array(
			'settings'  => $clean,
			'login_off' => $login_off,
			'slug'      => $slug,
		);
	}

	/**
	 * Hooks the form handlers (admin area).
	 *
	 * @return void
	 */
	public static function register() {
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle' ) );
	}

	/**
	 * Who may export and import: the same as who may save the settings.
	 *
	 * @return bool
	 */
	private static function allowed() {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Export or import pressed.
	 *
	 * @return void
	 */
	public static function handle() {
		if ( ! self::allowed() ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do this.', 'helloadmin-guard' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::ACTION );
		$do = isset( $_POST['hag_do'] ) ? sanitize_key( wp_unslash( $_POST['hag_do'] ) ) : '';
		if ( 'export' === $do ) {
			nocache_headers();
			header( 'Content-Type: application/json; charset=utf-8' );
			header( 'Content-Disposition: attachment; filename="' . self::file_name() . '"' );
			echo self::export_json( ! empty( $_POST['hag_with_login'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON file download.
			exit;
		}
		$back     = add_query_arg(
			array(
				'page' => Admin_Page::SLUG,
				'tab'  => 'advanced',
			),
			admin_url( 'admin.php' )
		) . '#hag-transfer';
		$messages = self::import_upload();
		set_transient( self::RESULT . get_current_user_id(), $messages, 5 * MINUTE_IN_SECONDS );
		wp_safe_redirect( $back );
		exit;
	}

	/**
	 * Imports the uploaded file.
	 *
	 * @return array<int, array{0: string, 1: string}> Messages: type, text.
	 */
	private static function import_upload() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked in handle().
		if ( empty( $_POST['hag_confirm'] ) ) {
			return array( array( 'error', __( 'Nothing was imported: tick the box to confirm first.', 'helloadmin-guard' ) ) );
		}
		$file = isset( $_FILES['hag_file'] ) && is_array( $_FILES['hag_file'] ) ? $_FILES['hag_file'] : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- the file is read as text and parsed as JSON below.
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		$tmp = isset( $file['tmp_name'] ) && is_string( $file['tmp_name'] ) ? $file['tmp_name'] : '';
		if ( '' === $tmp || ! empty( $file['error'] ) || ! is_uploaded_file( $tmp ) ) {
			return array( array( 'error', __( 'Nothing was imported: choose the exported .json file first.', 'helloadmin-guard' ) ) );
		}
		if ( (int) filesize( $tmp ) > self::MAX_BYTES ) {
			return array( array( 'error', __( 'The file is too big for a settings export of this plugin.', 'helloadmin-guard' ) ) );
		}
		$json     = (string) file_get_contents( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- uploaded temp file.
		$settings = self::parse( $json );
		if ( is_wp_error( $settings ) ) {
			return array( array( 'error', $settings->get_error_message() ) );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked in handle().
		$slug      = isset( $_POST['hag_slug'] ) ? sanitize_text_field( wp_unslash( $_POST['hag_slug'] ) ) : '';
		$from_file = ! empty( $_POST['hag_login_from_file'] );
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		$prepared = self::prepare( $settings, Plugin::instance()->features(), $slug, $from_file );
		if ( is_wp_error( $prepared ) ) {
			return array( array( 'error', __( 'Nothing was imported:', 'helloadmin-guard' ) . ' ' . $prepared->get_error_message() ) );
		}
		// Through the registered sanitize callback (Admin_Page::sanitize, full option): server rules written and checked
		// like a save of the settings page; its messages are collected below.
		update_option( Settings::OPTION, $prepared['settings'] );
		Status::forget();
		$messages = array();
		foreach ( get_settings_errors( Settings::OPTION ) as $error ) {
			$messages[] = array( 'updated' === $error['type'] ? 'success' : (string) $error['type'], (string) $error['message'] );
		}
		array_unshift( $messages, array( 'success', __( 'Settings imported.', 'helloadmin-guard' ) ) );
		if ( $prepared['login_off'] ) {
			$messages[] = array( 'warning', __( 'The file has "Change the default login address" on, but the login address field was empty, so it stays off. Turn it on on the General tab with an address for this site.', 'helloadmin-guard' ) );
		} elseif ( ! empty( $prepared['settings']['enabled']['login_url'] ) ) {
			/* translators: %s: login page URL. */
			$messages[] = array( 'info', sprintf( __( 'Login page of this site: %s. Bookmark it.', 'helloadmin-guard' ), home_url( '/' . $prepared['slug'] . '/' ) ) );
		}
		return $messages;
	}

	/**
	 * Escapes a text and shows **word** in bold.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function bold( $text ) {
		return (string) preg_replace( '/\*\*(.+?)\*\*/u', '<strong>$1</strong>', esc_html( $text ) );
	}

	/**
	 * The block on the Advanced tab.
	 *
	 * @return void
	 */
	public static function render_block() {
		$key      = self::RESULT . get_current_user_id();
		$messages = get_transient( $key );
		if ( is_array( $messages ) ) {
			delete_transient( $key );
			foreach ( $messages as $message ) {
				if ( is_array( $message ) && 2 === count( $message ) ) {
					wp_admin_notice(
						esc_html( (string) $message[1] ),
						array(
							'type'        => in_array( $message[0], array( 'error', 'warning', 'info', 'success' ), true ) ? (string) $message[0] : 'info',
							'dismissible' => true,
						)
					);
				}
			}
		}
		if ( ! self::allowed() ) {
			return;
		}
		$form = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"%s><input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '">' . wp_nonce_field( self::ACTION, '_wpnonce', true, false );
		echo '<div class="hag-card hag-transfer" id="hag-transfer">';
		echo '<h2>' . esc_html__( 'Copy the settings to another site', 'helloadmin-guard' ) . '</h2>';
		/* translators: keep the ** around the button name: it is shown in bold. */
		echo '<p>' . self::bold( __( 'The **"Export settings"** function saves the current settings of the plugin to a .json file.', 'helloadmin-guard' ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- bold() escapes.
		/* translators: keep the ** around the button name: it is shown in bold. */
		echo '<p>' . self::bold( __( 'The **"Import settings"** function applies the settings saved in a .json file on another site with HelloAdmin Guard active.', 'helloadmin-guard' ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- bold() escapes.
		echo '<p><strong>' . esc_html__( 'Note:', 'helloadmin-guard' ) . '</strong> ' . esc_html__( 'on import the server rules are checked on that server, so whatever cannot work on the site stays off.', 'helloadmin-guard' ) . '</p>';
		printf( $form, '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts above.
		echo '<input type="hidden" name="hag_do" value="export">';
		echo '<p><label><input type="checkbox" name="hag_with_login" value="1"> ' . esc_html__( 'Add the custom login URL to the export file. This option speeds up setting up a site: the settings move in two clicks, for example from a local copy to the live website.', 'helloadmin-guard' ) . ' <strong>' . esc_html__( 'Careful:', 'helloadmin-guard' ) . '</strong> ' . esc_html__( 'keeping the custom login URL in a file is not safe: whoever gets the file learns where the login page of the site is.', 'helloadmin-guard' ) . '</label></p>';
		echo '<p><button type="submit" class="button">' . esc_html__( 'Export settings', 'helloadmin-guard' ) . '</button></p>';
		echo '</form>';
		printf( $form, ' enctype="multipart/form-data"' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts above.
		echo '<input type="hidden" name="hag_do" value="import">';
		echo '<p><input type="file" name="hag_file" accept=".json,application/json" required></p>';
		printf(
			'<p><label for="hag-import-slug">%1$s</label><br><input type="text" id="hag-import-slug" name="hag_slug" class="hag-input" value="%2$s" placeholder="%4$s" autocomplete="off" spellcheck="false"><br><span class="description">%3$s</span></p>',
			esc_html__( 'Custom login URL of this site', 'helloadmin-guard' ),
			esc_attr( self::current_slug() ),
			esc_html__( 'Used when the file turns "Change the default login address" on. Filled with the current address of this site. Empty: the setting stays off; to turn it on, type an address. Note it before importing.', 'helloadmin-guard' ),
			esc_attr__( 'No custom login URL set', 'helloadmin-guard' )
		);
		echo '<p><label><input type="checkbox" name="hag_login_from_file" value="1"> ' . esc_html__( 'Take the custom login URL from the file instead, if the file has one', 'helloadmin-guard' ) . '</label></p>';
		echo '<p><label><input type="checkbox" name="hag_confirm" value="1" required> ' . esc_html__( 'I understand that the settings of this site are replaced by the ones in the file.', 'helloadmin-guard' ) . '</label></p>';
		echo '<p><button type="submit" class="button">' . esc_html__( 'Import settings', 'helloadmin-guard' ) . '</button></p>';
		echo '</form>';
		echo '</div>';
	}
}
