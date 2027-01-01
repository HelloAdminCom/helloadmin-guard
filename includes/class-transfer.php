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
 * The import goes in two steps. "Check the file" reads it and shows what it changes on this site, nothing is saved:
 * which settings it turns off (in red: the protection gets weaker), which it turns on, which keep their switch but
 * get other values inside, and what happens to the login address. "Import" then applies exactly what was checked
 * (kept for 15 minutes per user); "Cancel" drops it. A file can weaken the protection by design, so the admin sees
 * it before it happens.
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
	 * Transient prefix for a checked file waiting for "Import" (one per user, 15 minutes).
	 */
	const PENDING = 'helloadmin_guard_transfer_pending_';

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
	 * What the prepared settings change on this site: titles of the settings turned off, turned on, and kept on with
	 * other values inside; plus what happens to the login address.
	 *
	 * @param array<string, mixed>   $incoming  Prepared settings (prepare()['settings']).
	 * @param array<string, Feature> $features  Registered features.
	 * @param bool                   $login_off The file turns the login address on but it stays off (prepare()).
	 * @return array{off: string[], on: string[], changed: string[], login: string}
	 */
	public static function changes( array $incoming, array $features, $login_off ) {
		$current = get_option( Settings::OPTION, array() );
		$current = is_array( $current ) ? $current : array();
		$out     = array(
			'off'     => array(),
			'on'      => array(),
			'changed' => array(),
			'login'   => '',
		);
		foreach ( $features as $id => $feature ) {
			$was = ! empty( $current['enabled'][ $id ] );
			$now = ! empty( $incoming['enabled'][ $id ] );
			if ( $was && ! $now ) {
				$out['off'][] = $feature->title();
			} elseif ( ! $was && $now ) {
				$out['on'][] = $feature->title();
			} elseif ( $was && $now && self::fields_differ( $feature, isset( $current['fields'][ $id ] ) && is_array( $current['fields'][ $id ] ) ? $current['fields'][ $id ] : array(), isset( $incoming['fields'][ $id ] ) && is_array( $incoming['fields'][ $id ] ) ? $incoming['fields'][ $id ] : array() ) ) {
				$out['changed'][] = $feature->title();
			}
		}
		$old_slug = self::current_slug();
		$new_slug = isset( $incoming['fields']['login_url']['slug'] ) ? (string) $incoming['fields']['login_url']['slug'] : '';
		if ( $login_off ) {
			$out['login'] = __( 'The file turns "Change the default login address" on, but there is no login address for this site, so it stays off.', 'helloadmin-guard' );
		} elseif ( ! empty( $incoming['enabled']['login_url'] ) && $new_slug !== $old_slug ) {
			/* translators: %s: login page URL. */
			$out['login'] = sprintf( __( 'The login page moves to %s.', 'helloadmin-guard' ), home_url( '/' . $new_slug . '/' ) );
		} elseif ( ! empty( $incoming['enabled']['login_url'] ) ) {
			/* translators: %s: login page URL. */
			$out['login'] = sprintf( __( 'The login page stays at %s.', 'helloadmin-guard' ), home_url( '/' . $new_slug . '/' ) );
		}
		return $out;
	}

	/**
	 * Whether the values inside a setting differ: every field of the card, a field never saved counts as its default.
	 * Text-only fields and the login address (shown on its own) are left out.
	 *
	 * @param Feature              $feature Feature.
	 * @param array<string, mixed> $old     Saved fields of this site.
	 * @param array<string, mixed> $incoming     Fields from the file.
	 * @return bool
	 */
	private static function fields_differ( Feature $feature, array $old, array $incoming ) {
		foreach ( $feature->fields() as $name => $field ) {
			if ( ( isset( $field['type'] ) && 'info' === $field['type'] ) || ( 'login_url' === $feature->id() && 'slug' === $name ) ) {
				continue;
			}
			$default = isset( $field['default'] ) ? (string) $field['default'] : '';
			$before  = isset( $old[ $name ] ) && is_scalar( $old[ $name ] ) ? (string) $old[ $name ] : $default;
			$after   = isset( $incoming[ $name ] ) && is_scalar( $incoming[ $name ] ) ? (string) $incoming[ $name ] : $default;
			if ( $before !== $after ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Hooks the form handlers (admin area).
	 *
	 * @return void
	 */
	public static function register() {
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle' ) );
		add_action( 'admin_head', array( __CLASS__, 'hold_first_paint' ) );
	}

	/**
	 * The tab is painted once admin.js has put it back where it was; otherwise the first frame showed the top of the
	 * page. Browsers without rel="expect" skip it.
	 *
	 * @return void
	 */
	public static function hold_first_paint() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- only which page is shown.
		if ( ! isset( $_GET['page'], $_GET['tab'] ) || Admin_Page::SLUG !== $_GET['page'] || 'transfer' !== $_GET['tab'] ) {
			return;
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		echo '<link rel="expect" href="#hag-painted" blocking="render">';
		add_action(
			'admin_print_footer_scripts',
			static function () {
				echo '<span id="hag-painted" hidden></span>';
			},
			PHP_INT_MAX
		);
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
		$back = add_query_arg(
			array(
				'page' => Admin_Page::SLUG,
				'tab'  => 'transfer',
			),
			admin_url( 'admin.php' )
		) . ( empty( $_POST['hag_js'] ) ? '#hag-import' : '' ); // With JavaScript the page stays where it was (admin.js).
		if ( 'apply' === $do ) {
			$messages = self::apply_pending();
		} elseif ( 'cancel' === $do ) {
			delete_transient( self::PENDING . get_current_user_id() );
			$messages = array( array( 'info', __( 'Import cancelled: nothing changed.', 'helloadmin-guard' ) ) );
		} else {
			$messages = self::check_upload();
		}
		set_transient( self::RESULT . get_current_user_id(), $messages, 5 * MINUTE_IN_SECONDS );
		wp_safe_redirect( $back );
		exit;
	}

	/**
	 * Step 1: reads the uploaded file and keeps the prepared settings for "Import". Nothing is saved.
	 *
	 * @return array<int, array{0: string, 1: string}> Messages: type, text (empty when the check is shown).
	 */
	private static function check_upload() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked in handle().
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
		// Only shown, never a path; sanitize_file_name() would put "_" between the dots of a host name.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in handle().
		$name     = isset( $_FILES['hag_file']['name'] ) && is_string( $_FILES['hag_file']['name'] ) ? sanitize_text_field( wp_unslash( $_FILES['hag_file']['name'] ) ) : '';
		$plugin   = Plugin::instance();
		$features = $plugin->features();
		// The login page stays where it is; the address of the file is taken only by the box in the check.
		$prepared = self::prepare( $settings, $features, $plugin->settings()->is_enabled( 'login_url' ) ? self::current_slug() : '' );
		if ( is_wp_error( $prepared ) ) {
			return array( array( 'error', __( 'Nothing was imported:', 'helloadmin-guard' ) . ' ' . $prepared->get_error_message() ) );
		}
		$extra = array();
		if ( ! empty( $settings['enabled']['login_url'] ) && isset( $settings['fields']['login_url']['slug'] ) && is_string( $settings['fields']['login_url']['slug'] ) ) {
			$extra['file_slug'] = Features\Login_Url::clean_slug( $settings['fields']['login_url']['slug'] );
			$other              = '' !== $extra['file_slug'] ? self::prepare( $settings, $features, '', true ) : null;
			if ( is_wp_error( $other ) ) {
				$extra['file_problem'] = $other->get_error_message();
			} elseif ( $other ) {
				$extra['from_file'] = $other['settings'];
			}
		}
		set_transient(
			self::PENDING . get_current_user_id(),
			$prepared + $extra + array(
				'file'    => $name,
				'changes' => self::changes( $prepared['settings'], $features, $prepared['login_off'] ),
			),
			15 * MINUTE_IN_SECONDS
		);
		return array();
	}

	/**
	 * Step 2: applies the checked file.
	 *
	 * @return array<int, array{0: string, 1: string}> Messages: type, text.
	 */
	private static function apply_pending() {
		$key      = self::PENDING . get_current_user_id();
		$prepared = get_transient( $key );
		delete_transient( $key );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in handle().
		if ( empty( $_POST['hag_confirm'] ) ) {
			if ( is_array( $prepared ) ) {
				set_transient( $key, $prepared, 15 * MINUTE_IN_SECONDS ); // Keep the check: only the box was missing.
			}
			return array( array( 'error', __( 'Nothing was imported: tick the box to confirm first.', 'helloadmin-guard' ) ) );
		}
		if ( ! is_array( $prepared ) || ! isset( $prepared['settings'] ) || ! is_array( $prepared['settings'] ) ) {
			return array( array( 'error', __( 'Nothing was imported: the checked file is no longer kept (15 minutes). Check the file again.', 'helloadmin-guard' ) ) );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in handle().
		if ( ! empty( $_POST['hag_login_from_file'] ) && isset( $prepared['from_file'] ) && is_array( $prepared['from_file'] ) ) {
			$prepared['settings'] = $prepared['from_file'];
		}
		if ( isset( $prepared['from_file'] ) ) {
			$prepared['login_off'] = false; // The admin saw the address of the file and chose: nothing to warn about.
		}
		// Through the registered sanitize callback (Admin_Page::sanitize, full option): server rules written and checked
		// like a save of the settings page; its messages are collected below.
		$before = get_option( Settings::OPTION, array() );
		update_option( Settings::OPTION, $prepared['settings'] );
		$saved = get_option( Settings::OPTION, array() );
		$saved = is_array( $saved ) ? $saved : array();
		Status::forget();
		$messages = array();
		$failed   = false;
		foreach ( get_settings_errors( Settings::OPTION ) as $error ) {
			$messages[] = array( 'updated' === $error['type'] ? 'success' : (string) $error['type'], (string) $error['message'] );
			$failed     = $failed || 'error' === $error['type'];
		}
		if ( $failed && $saved === $before ) {
			// Refused as a whole (WordPress is installing updates): nothing was saved, so the check is kept for another try.
			set_transient( $key, $prepared, 15 * MINUTE_IN_SECONDS );
			return $messages;
		}
		array_unshift(
			$messages,
			$failed
				? array( 'warning', __( 'Settings imported, but not all of them could be applied: see the error below.', 'helloadmin-guard' ) )
				: array( 'success', __( 'Settings imported.', 'helloadmin-guard' ) )
		);
		if ( $failed ) {
			// By name what differs from the file: server rules that were not written keep a setting as it was.
			$off = array();
			$on  = array();
			foreach ( Plugin::instance()->features() as $id => $feature ) {
				$asked = ! empty( $prepared['settings']['enabled'][ $id ] );
				$now   = ! empty( $saved['enabled'][ $id ] );
				if ( $asked && ! $now ) {
					$off[] = $feature->title();
				} elseif ( ! $asked && $now ) {
					$on[] = $feature->title();
				}
			}
			if ( $off ) {
				/* translators: %s: names of settings. */
				$messages[] = array( 'warning', sprintf( __( 'On in the file, but stayed off here: %s.', 'helloadmin-guard' ), implode( ', ', $off ) ) );
			}
			if ( $on ) {
				/* translators: %s: names of settings. */
				$messages[] = array( 'warning', sprintf( __( 'Off in the file, but stayed on here: %s.', 'helloadmin-guard' ), implode( ', ', $on ) ) );
			}
		}
		if ( ! empty( $prepared['login_off'] ) ) {
			$messages[] = array( 'warning', __( 'The file has "Change the default login address" on, but there was no address for this site, so it stays off. Turn it on on the Status tab with an address for this site.', 'helloadmin-guard' ) );
		} elseif ( ! empty( $saved['enabled']['login_url'] ) && isset( $saved['fields']['login_url']['slug'] ) ) {
			// From what was saved, not from the file: a server rule that was not written can change the result.
			/* translators: %s: login page URL. */
			$messages[] = array( 'info', sprintf( __( 'Login page of this site: %s. Bookmark it.', 'helloadmin-guard' ), home_url( '/' . (string) $saved['fields']['login_url']['slug'] . '/' ) ) );
		}
		return $messages;
	}

	/**
	 * The result of "Check the file": what changes, and the Import / Cancel buttons.
	 *
	 * @param array<string, mixed> $pending Kept check.
	 * @param string               $form    Opening of a form, see render_block().
	 * @return void
	 */
	private static function render_check( array $pending, $form ) {
		$changes = isset( $pending['changes'] ) && is_array( $pending['changes'] ) ? $pending['changes'] : array();
		echo '<div class="hag-import-check">';
		/* translators: %s: file name. */
		echo '<h3>' . esc_html( sprintf( __( 'What the file %s changes on this site', 'helloadmin-guard' ), isset( $pending['file'] ) ? (string) $pending['file'] : '' ) ) . '</h3>';
		$groups = array(
			'off'     => array( __( 'Turns off (the protection gets weaker):', 'helloadmin-guard' ), 'hag-import-off' ),
			'on'      => array( __( 'Turns on:', 'helloadmin-guard' ), 'hag-import-on' ),
			'changed' => array( __( 'Stays on with other values inside:', 'helloadmin-guard' ), '' ),
		);
		$any    = false;
		foreach ( $groups as $key => $group ) {
			$titles = isset( $changes[ $key ] ) ? (array) $changes[ $key ] : array();
			if ( ! $titles ) {
				continue;
			}
			$any = true;
			printf( '<p class="%s"><strong>%s</strong></p><ul class="hag-import-list">', esc_attr( $group[1] ), esc_html( $group[0] ) );
			foreach ( $titles as $title ) {
				echo '<li>' . esc_html( (string) $title ) . '</li>';
			}
			echo '</ul>';
		}
		$choice = self::login_choice( $pending );
		if ( ! $any ) {
			echo '<p>' . ( '' === $choice ? esc_html__( 'The settings in the file are the same as on this site.', 'helloadmin-guard' ) : esc_html__( 'The other settings in the file are the same as on this site.', 'helloadmin-guard' ) ) . '</p>';
		}
		if ( '' === $choice && ! empty( $changes['login'] ) ) {
			echo '<p><strong>' . esc_html__( 'Login address:', 'helloadmin-guard' ) . '</strong> ' . esc_html( (string) $changes['login'] ) . '</p>';
		}
		if ( isset( $pending['settings'] ) && is_array( $pending['settings'] ) ) {
			$plugin = Plugin::instance();
			$score  = new Score( new Status( $plugin->settings(), $plugin->features() ), $plugin->features() );
			$before = $score->total();
			$after  = $score->after( $pending['settings'] );
			$arrow  = $after > $before ? '↑' : ( $after < $before ? '↓' : '=' );
			printf(
				'<p class="hag2-diff"><strong>%1$s</strong> <b style="color:%2$s">%3$d</b> <b style="color:%4$s;font-size:16px">%5$s</b> <b style="color:%6$s">%7$d</b></p>',
				esc_html__( 'Score:', 'helloadmin-guard' ),
				esc_attr( Status_Tab::COLORS[ Score::band( $before ) ][1] ),
				(int) $before,
				esc_attr( Status_Tab::COLORS[ Score::band( $after ) ][0] ),
				esc_html( $arrow ),
				esc_attr( Status_Tab::COLORS[ Score::band( $after ) ][1] ),
				(int) $after
			);
		}
		echo $form; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts in render_block().
		echo '<input type="hidden" name="hag_do" value="apply">' . $choice; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
		echo '<p><label><input type="checkbox" name="hag_confirm" value="1" required> ' . esc_html__( 'I understand that the settings of this site are replaced by the ones in the file.', 'helloadmin-guard' ) . '</label></p>';
		echo '<p class="hag-import-buttons"><button type="submit" class="button button-primary">' . esc_html__( 'Import settings', 'helloadmin-guard' ) . '</button> ';
		echo '<button type="submit" class="button" name="hag_do" value="cancel" formnovalidate>' . esc_html__( 'Cancel', 'helloadmin-guard' ) . '</button></p>';
		echo '</form></div>';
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
	 * Whether the login page of this site has its own address, as a box: the setting and the address are links.
	 *
	 * @param bool $masked The setting is on.
	 * @return string HTML.
	 */
	private static function login_state( $masked ) {
		$setting = '<a href="' . esc_url( Setting_Panel::url( 'login_url' ) ) . '">';
		if ( ! $masked ) {
			/* translators: 1: link start, 2: link end. */
			return '<div class="hag-transfer-login hag-transfer-off">' . sprintf( esc_html__( 'This site does not use the %1$sfeature%2$s that masks the WordPress login.', 'helloadmin-guard' ), $setting, '</a>' ) . '</div>';
		}
		$url = home_url( '/' . self::current_slug() . '/' );
		return '<div class="hag-transfer-login"><strong>' . esc_html__( 'Masked WordPress login address', 'helloadmin-guard' ) . '</strong><br>'
			/* translators: %s: title of the setting, a link. */
			. sprintf( esc_html__( 'The setting "%s" is on for this site.', 'helloadmin-guard' ), $setting . esc_html__( 'Change the default login address', 'helloadmin-guard' ) . '</a>' ) . '<br>'
			/* translators: %s: login page URL. */
			. sprintf( esc_html__( 'The WordPress admin panel is entered at the new address: %s', 'helloadmin-guard' ), '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html( $url ) . '</a>' ) . '</div>';
	}

	/**
	 * The login address in the check of a file: the one of this site, the one in the file and the box that takes it,
	 * empty by default. Nothing when the file has no address or the same one.
	 *
	 * @param array<string, mixed> $pending Kept check.
	 * @return string HTML.
	 */
	private static function login_choice( array $pending ) {
		$slug = isset( $pending['file_slug'] ) ? (string) $pending['file_slug'] : '';
		$now  = Plugin::instance()->settings()->is_enabled( 'login_url' ) ? self::current_slug() : '';
		if ( '' === $slug || $slug === $now ) {
			return '';
		}
		$html = '<div class="hag-transfer-login"><strong>' . esc_html__( 'Masked WordPress login address', 'helloadmin-guard' ) . '</strong><br>';
		if ( '' !== $now ) {
			/* translators: %s: login page URL. */
			$html .= esc_html( sprintf( __( 'Current address: %s', 'helloadmin-guard' ), home_url( '/' . $now . '/' ) ) ) . '<br>';
		}
		$in_file = esc_html( home_url() ) . '<strong>/' . esc_html( $slug ) . '/</strong>';
		if ( '' !== $now ) {
			$html .= Icons::svg( 'exclamation-triangle-fill', 16, '#ffc107' ) . ' <strong>' . esc_html__( 'The address in the file differs from the current one:', 'helloadmin-guard' ) . '</strong> ' . $in_file;
		} else {
			/* translators: %s: login page URL. */
			$html .= sprintf( esc_html__( 'Address in the file: %s', 'helloadmin-guard' ), $in_file );
		}
		if ( empty( $pending['from_file'] ) ) {
			return $html . '<br>' . esc_html__( 'The address in the file cannot be used on this site:', 'helloadmin-guard' ) . ' ' . esc_html( isset( $pending['file_problem'] ) ? (string) $pending['file_problem'] : '' ) . '</div>';
		}
		return $html . '<label class="hag-transfer-check"><input type="checkbox" name="hag_login_from_file" value="1"><span>'
			. ( '' !== $now ? esc_html__( 'Use the login address from the file', 'helloadmin-guard' ) : esc_html__( 'Turn on the masked login with the address from the file', 'helloadmin-guard' ) ) . '. '
			. ( '' !== $now ? esc_html__( 'If you leave the box empty, the current address stays.', 'helloadmin-guard' ) : esc_html__( 'If you leave the box empty, the masked login stays off.', 'helloadmin-guard' ) ) . '</span></label></div>';
	}

	/**
	 * What the last check or import said, in the import section and not at the top: the page does not move, and the
	 * text stands where the button was pressed ("inline" keeps WordPress from moving it under the title).
	 *
	 * @return void
	 */
	private static function render_messages() {
		$key      = self::RESULT . get_current_user_id();
		$messages = get_transient( $key );
		if ( ! is_array( $messages ) ) {
			return;
		}
		delete_transient( $key );
		foreach ( $messages as $message ) {
			if ( is_array( $message ) && 2 === count( $message ) ) {
				wp_admin_notice(
					esc_html( (string) $message[1] ),
					array(
						'type'               => in_array( $message[0], array( 'error', 'warning', 'info', 'success' ), true ) ? (string) $message[0] : 'info',
						'dismissible'        => true,
						'additional_classes' => array( 'inline' ),
					)
				);
			}
		}
	}

	/**
	 * The block on the Advanced tab.
	 *
	 * @return void
	 */
	public static function render_block() {
		if ( ! self::allowed() ) {
			return;
		}
		// Not a printf() pattern: the nonce field holds the address of this page, and a "%" in it would break the pattern.
		$open  = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"';
		$inner = '><input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '">' . wp_nonce_field( self::ACTION, '_wpnonce', true, false );
		$form  = $open . $inner;
		echo '<div class="hag2-card hag-transfer" id="hag-transfer">';
		echo '<h2>' . esc_html__( 'Copy the settings to another site', 'helloadmin-guard' ) . '</h2>';
		$masked = Plugin::instance()->settings()->is_enabled( 'login_url' );
		$state  = self::login_state( $masked );
		// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
		echo '<h3>' . esc_html__( 'Export settings', 'helloadmin-guard' ) . '</h3>';
		/* translators: keep the ** around the button name: it is shown in bold. */
		echo '<p>' . self::bold( __( 'The **"Export settings"** function saves the current settings of the plugin to a .json file.', 'helloadmin-guard' ) ) . '</p>';
		echo $state . $form;
		echo '<input type="hidden" name="hag_do" value="export">';
		if ( $masked ) {
			echo '<label class="hag-transfer-check"><input type="checkbox" name="hag_with_login" value="1"><span>' . esc_html__( 'Add the masked WordPress login address to the export file. This option speeds up setting up a site, because the settings move in two clicks, but keeping the masked login address in a file is not safe: whoever gets the file learns where the login page of the site is.', 'helloadmin-guard' ) . '</span></label>';
		}
		echo '<p><button type="submit" class="button">' . esc_html__( 'Export settings', 'helloadmin-guard' ) . '</button></p>';
		echo '</form>';
		echo '<h3 class="hag-transfer-next" id="hag-import">' . esc_html__( 'Import settings', 'helloadmin-guard' ) . '</h3>';
		/* translators: keep the ** around the button name: it is shown in bold. */
		echo '<p>' . self::bold( __( 'The **"Import settings"** function applies the settings saved in a .json file on another site with HelloAdmin Guard active.', 'helloadmin-guard' ) ) . '</p>';
		echo '<p>' . esc_html__( 'The import goes in two steps: first the plugin shows what the file turns off, turns on and changes on this site, and only then you import it.', 'helloadmin-guard' ) . '</p>';
		echo '<p><strong>' . esc_html__( 'Note:', 'helloadmin-guard' ) . '</strong> ' . esc_html__( 'on import the server rules are checked on that server, so whatever cannot work on the site stays off.', 'helloadmin-guard' ) . '</p>';
		echo $state;
		self::render_messages();
		$pending = get_transient( self::PENDING . get_current_user_id() );
		if ( is_array( $pending ) ) {
			self::render_check( $pending, $form );
		}
		echo $open . ' enctype="multipart/form-data"' . $inner;
		// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<input type="hidden" name="hag_do" value="check">';
		echo '<p><input type="file" name="hag_file" accept=".json,application/json" required></p>';
		echo '<p><button type="submit" class="button hag-file-check">' . esc_html__( 'Check the file', 'helloadmin-guard' ) . '</button></p>';
		echo '</form>';
		echo '</div>';
	}
}
