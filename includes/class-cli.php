<?php
/**
 * WP-CLI commands: wp helloadmin-guard status | check | enable | disable | sync | emergency | unlock | pause | resume | export | import.
 *
 * @package HelloAdmin\Guard
 */

namespace HelloAdmin\Guard;

defined( 'ABSPATH' ) || exit;

/**
 * Manage HelloAdmin Guard settings from the command line.
 *
 * Server rules (Advanced tab) are written into .htaccess by enable and disable as well, with the same backup and
 * the same check of the home page as on the settings page.
 */
class Cli {

	/**
	 * Settings, keyed by id.
	 *
	 * @var array<string, Feature>
	 */
	private $features;

	/**
	 * Keeps the settings list.
	 *
	 * @param array<string, Feature> $features Settings, keyed by id.
	 */
	public function __construct( array $features ) {
		$this->features = $features;
	}

	/**
	 * Lists every setting with its state and the result of the last check.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : table, csv, json or yaml.
	 * ---
	 * default: table
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp helloadmin-guard status
	 *
	 * @param string[]              $args       Positional arguments.
	 * @param array<string, string> $assoc_args Options.
	 * @return void
	 */
	public function status( $args, $assoc_args ) {
		unset( $args );
		$settings = new Settings();
		$status   = new Status( $settings, $this->features );
		$rows     = array();
		foreach ( $this->sorted() as $feature ) {
			$rows[] = array(
				'id'     => $feature->id(),
				'tab'    => $feature->tab(),
				'risk'   => $feature->risk(),
				'on'     => $settings->is_enabled( $feature->id() ) ? 'yes' : 'no',
				'status' => $status->of( $feature->id() ),
			);
		}
		$format = isset( $assoc_args['format'] ) ? $assoc_args['format'] : 'table';
		\WP_CLI\Utils\format_items( $format, $rows, array( 'id', 'tab', 'risk', 'on', 'status' ) );
		if ( 'table' !== $format ) {
			return; // JSON, CSV and YAML stay machine-readable: no summary line after them.
		}
		$cached = Status::cached();
		\WP_CLI::log( null === $cached ? 'Not checked yet: run wp helloadmin-guard check.' : 'Last check: ' . wp_date( 'Y-m-d H:i', $cached['time'] ) . '. Open gaps: ' . $status->count() . '.' );
	}

	/**
	 * Checks every gap from outside, as a visitor who is not logged in, and stores the result.
	 *
	 * Needs the site URL to be reachable from the server itself. Run it with --url=https://your-site when WP-CLI does
	 * not know the address.
	 *
	 * ## EXAMPLES
	 *
	 *     wp helloadmin-guard check
	 *
	 * @return void
	 */
	public function check() {
		$settings = new Settings();
		$status   = new Status( $settings, $this->features );
		$status->run();
		$this->status( array(), array() );
	}

	/**
	 * Turns settings on.
	 *
	 * ## OPTIONS
	 *
	 * <id>...
	 * : One or more setting ids, see wp helloadmin-guard status.
	 *
	 * [--slug=<slug>]
	 * : New login address for login_url (at least 4 characters: lowercase letters, numbers, dashes, underscores, dots). Needed when no
	 * address was saved on the settings page yet.
	 *
	 * [--mode=<mode>]
	 * : For rest_for_users: core closes the core routes (the default), all closes every route except the plugin
	 * namespaces ticked on the settings page (without a save there: the known ones visitors and outside services
	 * use) and the routes a plugin made public.
	 * ---
	 * options:
	 *   - core
	 *   - all
	 * ---
	 *
	 * [--server=<server>]
	 * : Web server of this site, when the settings page was never opened in the browser (WP-CLI cannot detect
	 * it). Remembered for later commands.
	 * ---
	 * options:
	 *   - apache
	 *   - nginx
	 *   - other
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp helloadmin-guard enable disable_xmlrpc block_backups
	 *     wp helloadmin-guard enable login_url --slug=my-door-7k
	 *     wp helloadmin-guard enable rest_for_users --mode=all
	 *
	 * @param string[]              $args       Setting ids.
	 * @param array<string, string> $assoc_args Options.
	 * @return void
	 */
	public function enable( $args, $assoc_args = array() ) {
		$this->change( $args, true, $assoc_args );
	}

	/**
	 * Turns settings off.
	 *
	 * ## OPTIONS
	 *
	 * <id>...
	 * : One or more setting ids.
	 *
	 * [--server=<server>]
	 * : Web server of this site, see enable.
	 * ---
	 * options:
	 *   - apache
	 *   - nginx
	 *   - other
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp helloadmin-guard disable login_url
	 *
	 * @param string[]              $args       Setting ids.
	 * @param array<string, string> $assoc_args Options.
	 * @return void
	 */
	public function disable( $args, $assoc_args = array() ) {
		$this->change( $args, false, $assoc_args );
	}

	/**
	 * Stores --server when it was given.
	 *
	 * @param array<string, string> $assoc_args Options.
	 * @return void
	 */
	private static function take_server( array $assoc_args ) {
		if ( isset( $assoc_args['server'] ) && ! Htaccess::set_server( (string) $assoc_args['server'] ) ) {
			\WP_CLI::error( 'Unknown --server value. Use apache (also LiteSpeed), nginx or other.' );
		}
	}

	/**
	 * Login address for enable login_url: --slug, or the one saved on the settings page. Stops the command when
	 * there is none or it cannot be used, because the login rule without a working login page locks everyone out.
	 *
	 * @param array<string, mixed>  $option     Settings about to be saved.
	 * @param array<string, string> $assoc_args Options.
	 * @return string
	 */
	private static function login_slug( array $option, array $assoc_args ) {
		if ( is_multisite() ) {
			\WP_CLI::error( 'login_url does not work on multisite networks.' );
		}
		$saved = isset( $option['fields']['login_url']['slug'] ) && is_string( $option['fields']['login_url']['slug'] ) ? $option['fields']['login_url']['slug'] : '';
		$slug  = isset( $assoc_args['slug'] ) ? Features\Login_Url::clean_slug( $assoc_args['slug'] ) : $saved;
		if ( '' === $slug ) {
			\WP_CLI::error( 'login_url needs a login address. Run: wp helloadmin-guard enable login_url --slug=<address> (at least 4 characters: lowercase letters, numbers, dashes, underscores, dots).' );
		}
		// The rest of the command output is English; the shared check returns the site's language.
		$switched = switch_to_locale( 'en_US' );
		$problem  = Features\Login_Url::slug_problem( $slug );
		if ( $switched ) {
			restore_previous_locale();
		}
		if ( $problem ) {
			\WP_CLI::error( $problem . ' Nothing changed.' );
		}
		return $slug;
	}

	/**
	 * Stops the command when Settings_Apply::apply() refused because WordPress is installing updates: nothing is saved.
	 *
	 * @param array<string, mixed> $result Result of apply().
	 * @return void
	 */
	private static function stop_if_maintenance( array $result ) {
		foreach ( (array) $result['messages'] as $message ) {
			if ( 'maintenance' === $message['code'] ) {
				\WP_CLI::error( (string) $message['text'] );
			}
		}
	}

	/**
	 * Prints the messages of Settings_Apply::apply(). Errors do not stop the command: what could be applied is
	 * still saved and reported.
	 *
	 * @param array<string, mixed> $result Result of apply().
	 * @return void
	 */
	private static function print_messages( array $result ) {
		foreach ( (array) $result['messages'] as $message ) {
			$text = (string) $message['text'];
			if ( ! empty( $message['data']['kept'] ) ) {
				$text .= ' These stay on because their rules are still in the file: ' . implode( ', ', (array) $message['data']['kept'] ) . '.';
			}
			if ( 'info' === $message['type'] ) {
				\WP_CLI::log( $text );
			} else {
				\WP_CLI::warning( $text );
			}
		}
	}

	/**
	 * Saves the new state and syncs the server rules.
	 *
	 * @param string[]              $ids        Setting ids.
	 * @param bool                  $on         Turn on or off.
	 * @param array<string, string> $assoc_args Options.
	 * @return void
	 */
	private function change( array $ids, $on, array $assoc_args = array() ) {
		$unknown = array_diff( $ids, array_keys( $this->features ) );
		if ( $unknown ) {
			\WP_CLI::error( 'Unknown setting: ' . implode( ', ', $unknown ) . '. See wp helloadmin-guard status.' );
		}
		if ( isset( $assoc_args['slug'] ) && ! ( $on && in_array( 'login_url', $ids, true ) ) ) {
			\WP_CLI::error( '--slug works only with enable login_url.' );
		}
		if ( isset( $assoc_args['mode'] ) && ! ( $on && in_array( 'rest_for_users', $ids, true ) ) ) {
			\WP_CLI::error( '--mode works only with enable rest_for_users. Nothing changed.' );
		}
		if ( isset( $assoc_args['mode'] ) && ! in_array( $assoc_args['mode'], array( Features\Rest_For_Users::MODE_CORE, Features\Rest_For_Users::MODE_ALL ), true ) ) {
			\WP_CLI::error( '--mode must be core or all. Nothing changed.' );
		}
		$option = get_option( Settings::OPTION, array() );
		$option = is_array( $option ) ? $option : array();
		// A damaged option (a string instead of a list) would break unset() and the loops below.
		foreach ( array( 'enabled', 'skip', 'fields' ) as $key ) {
			if ( isset( $option[ $key ] ) && ! is_array( $option[ $key ] ) ) {
				$option[ $key ] = array();
			}
		}
		if ( isset( $option['fields']['login_url'] ) && ! is_array( $option['fields']['login_url'] ) ) {
			$option['fields']['login_url'] = array();
		}
		if ( $on && in_array( 'login_url', $ids, true ) ) {
			$option['fields']['login_url']['slug'] = self::login_slug( $option, $assoc_args );
		}
		if ( isset( $assoc_args['mode'] ) ) {
			$option['fields']['rest_for_users']['mode'] = (string) $assoc_args['mode'];
		}
		foreach ( $on ? $ids : array() as $id ) {
			if ( '' !== $this->features[ $id ]->missing( isset( $option['fields'][ $id ] ) && is_array( $option['fields'][ $id ] ) ? $option['fields'][ $id ] : array() ) ) {
				$why = 'user_enumeration' === $id ? ' leads author pages to an address that is not entered. Enter it on the Status tab first.' : ' has no folder ticked, so it would close nothing. Tick one on the Status tab first.';
				$why = in_array( $id, array( 'ssl_expiry', 'hsts' ), true ) ? ' does nothing here: the site address starts with http://. Move the site to HTTPS first.' : $why;
				\WP_CLI::error( $id . $why . ' Nothing changed.' );
			}
		}
		// After every check that can stop the command, so a refused command does not store --server either.
		self::take_server( $assoc_args );
		foreach ( $ids as $id ) {
			if ( $on ) {
				$option['enabled'][ $id ] = true;
				unset( $option['skip'][ $id ] );
			} else {
				unset( $option['enabled'][ $id ] );
			}
		}

		$result = ( new Settings_Apply( $this->features ) )->apply(
			$option,
			array(
				'source'  => 'cli',
				'changed' => $ids,
				'on'      => $on,
			)
		);
		self::stop_if_maintenance( $result );
		self::print_messages( $result );
		$option = $result['settings'];
		if ( $on && in_array( 'login_url', $ids, true ) && Features\Login_Url::other_movers() ) {
			\WP_CLI::warning( implode( ', ', Features\Login_Url::other_movers() ) . ' also changes the login address. Keep one of them: two plugins that move the login page conflict, and the address set in the other plugin may answer 404.' );
		}

		update_option( Settings::OPTION, $option );
		Status::forget();
		// When the rules could not be written, a server rule setting is not enabled by this command, even when it is
		// "on" only because its old rules are still in the file.
		$failed = false;
		foreach ( (array) $result['messages'] as $message ) {
			$failed = $failed || 'error' === $message['type'];
		}
		$done = array();
		foreach ( $ids as $id ) {
			// Settings that also work in PHP (XML-RPC, login URL) stay on, as Htaccess::settle() keeps them.
			if ( $on && $failed && $this->features[ $id ] instanceof Htaccess_Feature ) {
				continue;
			}
			if ( ! empty( $option['enabled'][ $id ] ) === $on ) {
				$done[] = $id;
			}
		}
		if ( ! $done ) {
			// The settings are saved above either way (Settings_Apply already rolled back what it could not apply);
			// "Nothing changed" would be wrong when the rules failed: say why nothing was enabled.
			\WP_CLI::error( $failed ? ( $on ? 'Not enabled' : 'Not disabled' ) . ': the server rules were not written (see the error above).' : 'Nothing changed.' );
		}
		\WP_CLI::success( ( $on ? 'Enabled: ' : 'Disabled: ' ) . implode( ', ', $done ) );
		if ( $on && in_array( 'login_url', $done, true ) ) {
			\WP_CLI::log( 'Log in at ' . home_url( '/' . $option['fields']['login_url']['slug'] . '/' ) . ' from now on. wp-login.php answers 404 to visitors.' );
		}
		if ( $on && in_array( 'rest_for_users', $done, true ) && isset( $assoc_args['mode'] ) ) {
			\WP_CLI::log(
				Features\Rest_For_Users::MODE_ALL === $assoc_args['mode']
					? 'Mode all: every REST route is closed for visitors, except ticked plugin namespaces and routes a plugin made public. Try your forms, cart and checkout as a visitor.'
					: 'Mode core: the core REST routes are closed for visitors, plugin routes stay open.'
			);
		}
	}

	/**
	 * Rewrites the plugin block in .htaccess from the saved settings, for example after the site or its .htaccess
	 * was copied from another server.
	 *
	 * ## OPTIONS
	 *
	 * [--server=<server>]
	 * : Web server of this site, see enable.
	 * ---
	 * options:
	 *   - apache
	 *   - nginx
	 *   - other
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp helloadmin-guard sync
	 *
	 * @param string[]              $args       Positional arguments.
	 * @param array<string, string> $assoc_args Options.
	 * @return void
	 */
	public function sync( $args = array(), $assoc_args = array() ) {
		unset( $args );
		if ( Pause::active() ) {
			\WP_CLI::error( 'The plugin is paused: its server rules stay out of .htaccess. Run wp helloadmin-guard resume first.' );
		}
		self::take_server( $assoc_args );
		$before = Htaccess::ids_in_file();
		$was    = is_readable( Htaccess::path() ) ? md5_file( Htaccess::path() ) : '';
		$result = Plugin::instance()->sync_htaccess();
		Status::forget();
		if ( is_wp_error( $result ) && 'not_checked' !== $result->get_error_code() ) {
			$code = (string) $result->get_error_code();
			if ( in_array( $code, array( 'restore_failed', 'not_apache', 'maintenance' ), true ) ) {
				\WP_CLI::error( Settings_Apply::text( $code, 'cli' ) );
			}
			\WP_CLI::error( 'Server rules were not written (' . $code . '). .htaccess is unchanged.' );
		}
		if ( is_wp_error( $result ) ) {
			\WP_CLI::warning( Settings_Apply::text( 'not_checked', 'cli' ) );
		}
		$after   = Htaccess::ids_in_file();
		$now     = is_readable( Htaccess::path() ) ? md5_file( Htaccess::path() ) : '';
		$removed = array_diff( $before, $after );
		$added   = array_diff( $after, $before );
		\WP_CLI::success(
			( $removed || $added || $was !== $now ? '.htaccess now matches the settings.' : '.htaccess already matched the settings.' )
			. ( $removed ? ' Removed: ' . implode( ', ', $removed ) . '.' : '' )
			. ( $added ? ' Added: ' . implode( ', ', $added ) . '.' : '' )
		);
	}

	/**
	 * Logs out every user and deletes every application password, like "Log out everyone" on the If hacked tab.
	 * From the command line no browser session is kept: everyone has to log in again, you too.
	 *
	 * Use it when the admin area cannot be trusted or reached. Change the passwords next (wp user update <user>
	 * --user_pass=...), and new salts end every login cookie: wp config shuffle-salts.
	 *
	 * ## OPTIONS
	 *
	 * [--yes]
	 * : Do not ask for confirmation.
	 *
	 * ## EXAMPLES
	 *
	 *     wp helloadmin-guard emergency
	 *     wp helloadmin-guard emergency --yes
	 *
	 * @param string[]              $args       Positional arguments.
	 * @param array<string, string> $assoc_args Options.
	 * @return void
	 */
	public function emergency( $args, $assoc_args ) {
		unset( $args );
		\WP_CLI::confirm( 'Log out every user of this site (on multisite: of the whole network), all sessions, you too, and delete every application password?', $assoc_args );
		$done = Emergency::run();
		/* translators: 1: number of sessions, 2: number of users, 3: number of application passwords. */
		$message = sprintf( __( 'Done. Sessions ended: %1$d (users: %2$d). Application passwords deleted: %3$d.', 'helloadmin-guard' ), $done['sessions'], $done['users'], $done['app_passwords'] );
		$mailed  = Emergency::notify( $message, true );
		\WP_CLI::success( sprintf( 'Sessions ended: %1$d (users: %2$d). Application passwords deleted: %3$d.', $done['sessions'], $done['users'], $done['app_passwords'] ) );
		if ( $mailed ) {
			\WP_CLI::log( 'A note about it was sent to the site e-mail address.' );
		} else {
			\WP_CLI::warning( 'The note to the site e-mail address could not be sent (wp_mail() failed).' );
		}
	}

	/**
	 * Prints the settings as JSON (or writes them to a file), to import on another site. The login address is left
	 * out unless --with-login.
	 *
	 * ## OPTIONS
	 *
	 * [--file=<file>]
	 * : Write to this file instead of the screen.
	 *
	 * [--with-login]
	 * : Include the login address (for the same address on several sites; whoever gets the file knows it).
	 *
	 * ## EXAMPLES
	 *
	 *     wp helloadmin-guard export > guard.json
	 *     wp helloadmin-guard export --file=guard.json
	 *
	 * @param string[]              $args       Positional arguments.
	 * @param array<string, string> $assoc_args Options.
	 * @return void
	 */
	public function export( $args, $assoc_args = array() ) {
		unset( $args );
		$json = Transfer::export_json( ! empty( $assoc_args['with-login'] ) );
		if ( empty( $assoc_args['file'] ) ) {
			\WP_CLI::log( $json );
			return;
		}
		if ( false === file_put_contents( (string) $assoc_args['file'], $json . "\n" ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- WP-CLI writes where the user asked.
			\WP_CLI::error( 'Could not write ' . $assoc_args['file'] . '.' );
		}
		\WP_CLI::success( 'Settings written to ' . $assoc_args['file'] . '.' );
	}

	/**
	 * Replaces the settings of this site with the ones from an export file. The server rules are written and checked
	 * like on the settings page; this site keeps its own login address.
	 *
	 * ## OPTIONS
	 *
	 * <file>
	 * : The .json file made by export.
	 *
	 * [--slug=<slug>]
	 * : Login address for this site, used when the file turns login_url on. Without it: the current address, or a
	 * new random one (printed at the end).
	 *
	 * [--login-from-file]
	 * : Take the login address from the file when it has one (exported with --with-login).
	 *
	 * [--skip-login]
	 * : Keep login_url off on this site, whatever the file says.
	 *
	 * [--yes]
	 * : Do not ask for confirmation.
	 *
	 * [--dry-run]
	 * : Only show what the file changes on this site; nothing is saved.
	 *
	 * [--server=<server>]
	 * : Web server of this site, see enable.
	 * ---
	 * options:
	 *   - apache
	 *   - nginx
	 *   - other
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp helloadmin-guard import guard.json --dry-run
	 *     wp helloadmin-guard import guard.json --yes
	 *
	 * @param string[]              $args       File.
	 * @param array<string, string> $assoc_args Options.
	 * @return void
	 */
	public function import( $args, $assoc_args = array() ) {
		$file = isset( $args[0] ) ? (string) $args[0] : '';
		if ( '' === $file || ! is_readable( $file ) ) {
			\WP_CLI::error( 'Cannot read ' . $file . '. Nothing changed.' );
		}
		$settings = Transfer::parse( (string) file_get_contents( $file ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file given on the command line.
		if ( is_wp_error( $settings ) ) {
			\WP_CLI::error( $settings->get_error_message() . ' Nothing changed.' );
		}
		$slug     = ! empty( $assoc_args['skip-login'] ) ? '' : ( isset( $assoc_args['slug'] ) ? (string) $assoc_args['slug'] : Transfer::suggested_slug() );
		$prepared = Transfer::prepare( $settings, $this->features, $slug, ! empty( $assoc_args['login-from-file'] ) );
		if ( is_wp_error( $prepared ) ) {
			\WP_CLI::error( $prepared->get_error_message() . ' Nothing changed.' );
		}
		// What the file changes, before anything is saved.
		$changes = Transfer::changes( $prepared['settings'], $this->features, $prepared['login_off'] );
		$labels  = array(
			'off'     => 'Turns OFF (protection gets weaker)',
			'on'      => 'Turns on',
			'changed' => 'Stays on, other values inside',
		);
		foreach ( $labels as $key => $label ) {
			if ( $changes[ $key ] ) {
				\WP_CLI::log( $label . ': ' . implode( ', ', $changes[ $key ] ) );
			}
		}
		if ( ! $changes['off'] && ! $changes['on'] && ! $changes['changed'] ) {
			\WP_CLI::log( 'The settings in the file are the same as on this site.' );
		}
		if ( '' !== $changes['login'] ) {
			\WP_CLI::log( 'Login address: ' . $changes['login'] );
		}
		if ( ! empty( $assoc_args['dry-run'] ) ) {
			\WP_CLI::success( 'Dry run: nothing changed.' );
			return;
		}
		\WP_CLI::confirm( 'Replace the HelloAdmin Guard settings of this site with the ones in ' . $file . '?', $assoc_args );
		self::take_server( $assoc_args );
		$result = ( new Settings_Apply( $this->features ) )->apply( $prepared['settings'], array( 'source' => 'cli' ) );
		self::stop_if_maintenance( $result );
		self::print_messages( $result );
		update_option( Settings::OPTION, $result['settings'] );
		Status::forget();
		$failed = false;
		foreach ( (array) $result['messages'] as $message ) {
			$failed = $failed || 'error' === $message['type'];
		}
		if ( $prepared['login_off'] ) {
			\WP_CLI::warning( 'The file has login_url on, but it stays off here (--skip-login or an empty --slug): wp helloadmin-guard enable login_url --slug=<address>.' );
		} elseif ( ! empty( $result['settings']['enabled']['login_url'] ) ) {
			\WP_CLI::log( 'Log in at ' . home_url( '/' . $prepared['slug'] . '/' ) . ' from now on.' );
		}
		$on = 'On: ' . implode( ', ', array_keys( array_filter( (array) $result['settings']['enabled'] ) ) ) . '.';
		if ( $failed ) {
			// Saved either way (Settings_Apply rolled back what it could not apply); exit code 1 for scripts.
			\WP_CLI::error( 'Settings imported, but the server rules were not written (see the error above): the settings that need them stay off. ' . $on );
		}
		\WP_CLI::success( 'Settings imported. ' . $on );
	}

	/**
	 * Pauses the plugin: nothing of it works (no PHP checks, no server rules in .htaccess), the settings stay.
	 * Sends an e-mail about it. Undo with wp helloadmin-guard resume.
	 *
	 * ## OPTIONS
	 *
	 * [--yes]
	 * : Do not ask for confirmation.
	 *
	 * ## EXAMPLES
	 *
	 *     wp helloadmin-guard pause --yes
	 *
	 * @param string[]              $args       Positional arguments.
	 * @param array<string, string> $assoc_args Options.
	 * @return void
	 */
	public function pause( $args, $assoc_args = array() ) {
		unset( $args );
		if ( Pause::by_constant() ) {
			\WP_CLI::error( 'Already paused by HELLOADMIN_GUARD_PAUSE in wp-config.php.' );
		}
		if ( Pause::active() ) {
			\WP_CLI::error( 'Already paused. Nothing changed.' );
		}
		\WP_CLI::confirm( 'Pause HelloAdmin Guard? The site has no protection from it until wp helloadmin-guard resume.', $assoc_args );
		$result = Pause::start( 'cli' );
		if ( false === $result ) {
			\WP_CLI::error( 'Already paused. Nothing changed.' );
		}
		if ( is_wp_error( $result ) ) {
			\WP_CLI::warning( 'Paused, but the block could not be removed from .htaccess (' . $result->get_error_code() . '). Delete everything between "# BEGIN HelloAdmin Guard" and "# END HelloAdmin Guard" in ' . Htaccess::path() . ' by hand.' );
			return;
		}
		\WP_CLI::success( 'Paused. The settings are kept; an e-mail about it went to the site address. Log in at /wp-login.php while paused.' );
	}

	/**
	 * Resumes the plugin after wp helloadmin-guard pause (or the button): every setting that was on works again and the
	 * server rules are written back.
	 *
	 * ## EXAMPLES
	 *
	 *     wp helloadmin-guard resume
	 *
	 * @return void
	 */
	public function resume() {
		if ( Pause::by_constant() ) {
			\WP_CLI::error( 'Paused by HELLOADMIN_GUARD_PAUSE in wp-config.php: remove that line to resume.' );
		}
		$result = Pause::resume();
		if ( false === $result ) {
			\WP_CLI::error( 'Not paused. Nothing changed.' );
		}
		if ( is_wp_error( $result ) ) {
			\WP_CLI::warning( 'Resumed, but the server rules were not written (' . $result->get_error_code() . '). Run wp helloadmin-guard sync.' );
			return;
		}
		\WP_CLI::success( 'Resumed: every setting that was on works again.' );
	}

	/**
	 * Ends the login lockout of an address: for an integrator, a CRM or an office locked out by "Limit login
	 * attempts". Also clears the failed logins counted for it. With --all: every address and the strict mode lock.
	 *
	 * ## OPTIONS
	 *
	 * [<ip>...]
	 * : One or more IP addresses.
	 *
	 * [--all]
	 * : Every locked address and the strict mode lock of new devices.
	 *
	 * ## EXAMPLES
	 *
	 *     wp helloadmin-guard unlock 203.0.113.7
	 *     wp helloadmin-guard unlock --all
	 *
	 * @param string[]              $args       IP addresses.
	 * @param array<string, string> $assoc_args Options.
	 * @return void
	 */
	public function unlock( $args, $assoc_args = array() ) {
		if ( ! empty( $assoc_args['all'] ) ) {
			if ( $args ) {
				\WP_CLI::error( 'Give addresses or --all, not both. Nothing changed.' );
			}
			$count = Features\Limit_Login::unlock_all();
			\WP_CLI::success( sprintf( 'Lockouts ended. Addresses cleared: %d. The strict mode lock is off too.', $count ) );
			if ( wp_using_ext_object_cache() ) {
				\WP_CLI::warning( 'This site keeps transients in an object cache (Redis, Memcached): the lockouts of single addresses are there and cannot be listed. End them one by one: wp helloadmin-guard unlock <ip>.' );
			}
			return;
		}
		if ( ! $args ) {
			\WP_CLI::error( 'Give an IP address, or --all. Nothing changed.' );
		}
		foreach ( $args as $ip ) {
			if ( ! filter_var( $ip, FILTER_VALIDATE_IP ) ) {
				\WP_CLI::error( sprintf( '"%s" is not an IP address. Nothing changed.', $ip ) );
			}
		}
		foreach ( $args as $ip ) {
			if ( Features\Limit_Login::unlock( $ip ) ) {
				\WP_CLI::success( sprintf( '%s can log in again; its failed logins are cleared.', $ip ) );
			} else {
				\WP_CLI::log( sprintf( '%s was not locked and had no failed logins.', $ip ) );
			}
		}
	}

	/**
	 * Settings in the order of the settings page.
	 *
	 * @return Feature[]
	 */
	private function sorted() {
		$features = array_values( $this->features );
		usort(
			$features,
			static function ( Feature $a, Feature $b ) {
				return array( $a->tab(), $a->priority() ) <=> array( $b->tab(), $b->priority() );
			}
		);
		return $features;
	}
}
