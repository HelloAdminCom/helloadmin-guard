<?php
/**
 * Applies a set of settings: builds the server rules, writes .htaccess, checks the site, turns off what could not
 * be applied. One place for the admin page and WP-CLI.
 *
 * @package HelloAdmin\Guard
 */

namespace HelloAdmin\Guard;

defined( 'ABSPATH' ) || exit;

/**
 * The core does not save the option and does not print anything. It returns:
 *
 * - settings:          the settings to save, after anything that could not be applied was turned off;
 * - rolled_back:       ids of settings that were asked to be on but stay off;
 * - kept:              ids that stay on because their rules are still in the file (see Htaccess::settle());
 * - messages:          list of array( type, code, text, data ); type is error, warning, info or success;
 * - skipped_duplicate: true when the same call came twice in one request (WordPress may run the sanitize
 *                      callback twice on the first save) and the first result was returned.
 *
 * The caller saves the settings (the admin page returns them from the sanitize callback, so WordPress writes the
 * option once; WP-CLI calls update_option()) and shows the messages its own way.
 */
class Settings_Apply {

	/**
	 * Features by id.
	 *
	 * @var Feature[]
	 */
	private $features;

	/**
	 * Results of this request by fingerprint (settings + context). A new request starts empty, so saving the same
	 * settings again, or running the same command again, always applies them.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private $done = array();

	/**
	 * Constructor.
	 *
	 * @param Feature[] $features Features by id.
	 */
	public function __construct( array $features ) {
		$this->features = $features;
	}

	/**
	 * Applies the settings.
	 *
	 * @param array<string, mixed> $settings Normalized settings about to be saved (enabled, skip, fields, prefs).
	 * @param array<string, mixed> $context  source: admin, cli or api; changed: ids the caller switched;
	 *                                       on: whether they were switched on (CLI enable / disable).
	 * @return array{settings: array<string, mixed>, rolled_back: string[], kept: string[], messages: array<int, array{type: string, code: string, text: string, data: array<string, mixed>}>, skipped_duplicate: bool}
	 */
	public function apply( array $settings, array $context = array() ) {
		$context = array_merge(
			array(
				'source'  => 'admin',
				'changed' => array(),
				'on'      => true,
			),
			$context
		);
		$changed = array_map( 'strval', (array) $context['changed'] );
		sort( $changed );
		$context['changed'] = $changed; // Stable order, so the same call gets the same fingerprint.
		$key                = md5( (string) wp_json_encode( array( $settings, $context ) ) );
		if ( isset( $this->done[ $key ] ) ) {
			$again                      = $this->done[ $key ];
			$again['skipped_duplicate'] = true;
			return $again;
		}

		if ( Htaccess::maintenance() ) {
			return $this->refuse_maintenance( $key, (string) $context['source'] );
		}

		$settings = Settings::on_means_rule( $settings );
		$messages = array();
		$enabled  = isset( $settings['enabled'] ) && is_array( $settings['enabled'] ) ? $settings['enabled'] : array();
		$fields   = isset( $settings['fields'] ) && is_array( $settings['fields'] ) ? $settings['fields'] : array();

		// Rules from the values about to be saved. A copy of each feature gets the values, so the shared objects that
		// run this request keep the stored ones.
		$rules = array();
		// On Nginx and other servers that do not read .htaccess, settings that work in PHP (XML-RPC, login URL,
		// headers) need no file: trying to write their extra rules would only report an error on every save.
		$no_file = in_array( Htaccess::server(), array( 'nginx', 'other' ), true );
		foreach ( $this->features as $id => $feature ) {
			if ( $no_file && ! $feature instanceof Htaccess_Feature ) {
				continue;
			}
			$copy = clone $feature;
			$copy->set_values( isset( $fields[ $id ] ) && is_array( $fields[ $id ] ) ? $fields[ $id ] : array() );
			if ( ( ! empty( $enabled[ $id ] ) || $copy->runs_while_off() ) && $copy->apache_rules() ) {
				$rules[ $id ] = $copy;
			}
		}

		$rolled = array();
		$kept   = array();
		if ( Pause::active() ) {
			// Paused: the settings are saved as they are and applied on Resume; .htaccess stays without the block.
			$out                = array(
				'settings'          => $settings,
				'rolled_back'       => array(),
				'kept'              => array(),
				'messages'          => array(
					array(
						'type' => 'warning',
						'code' => 'paused',
						'text' => self::text( 'paused', (string) $context['source'] ),
						'data' => array(),
					),
				),
				'skipped_duplicate' => false,
			);
			$this->done[ $key ] = $out;
			return $out;
		}
		$result = Htaccess::sync( $rules );
		if ( is_wp_error( $result ) && 'maintenance' === $result->get_error_code() ) {
			return $this->refuse_maintenance( $key, (string) $context['source'] ); // Updates started during this save.
		}
		if ( is_wp_error( $result ) ) {
			$code = (string) $result->get_error_code();
			if ( 'not_checked' !== $code ) {
				// settle() turns off the server rule settings whose rules were not written, and turns on every
				// setting whose rules are still in the file. rolled_back: asked on, now off. kept: not asked on,
				// still on because its rules stay in the file (an "off" that could not be written).
				$before  = $enabled;
				$enabled = Htaccess::settle( $enabled, $rules, $result );
				$rolled  = array_keys( array_diff_key( array_filter( $before ), array_filter( $enabled ) ) );
				$kept    = array_keys( array_diff_key( array_filter( $enabled ), array_filter( $before ) ) );
			}
			$messages[] = array(
				'type' => 'not_checked' === $code ? 'warning' : 'error',
				'code' => $code,
				'text' => self::text( $code, (string) $context['source'] ),
				'data' => array(
					'rolled_back' => $rolled,
					'kept'        => $kept,
				),
			);
		}

		$settings['enabled'] = $enabled;
		$settings            = Settings::on_means_rule( $settings ); // A setting kept on by settle() still sends its rule.
		$out                 = array(
			'settings'          => $settings,
			'rolled_back'       => $rolled,
			'kept'              => $kept,
			'messages'          => $messages,
			'skipped_duplicate' => false,
		);
		$this->done[ $key ]  = $out;
		return $out;
	}

	/**
	 * Result when WordPress is installing updates: nothing changes, not even the settings that need no server rules,
	 * so a save is never half applied. The stored settings are returned for the caller to save back as they are.
	 *
	 * @param string $key    Fingerprint of the call.
	 * @param string $source admin, cli or api.
	 * @return array{settings: array<string, mixed>, rolled_back: string[], kept: string[], messages: array<int, array{type: string, code: string, text: string, data: array<string, mixed>}>, skipped_duplicate: bool}
	 */
	private function refuse_maintenance( $key, $source ) {
		$stored             = get_option( Settings::OPTION, array() );
		$out                = array(
			'settings'          => is_array( $stored ) ? $stored : array(),
			'rolled_back'       => array(),
			'kept'              => array(),
			'messages'          => array(
				array(
					'type' => 'error',
					'code' => 'maintenance',
					'text' => self::text( 'maintenance', $source ),
					'data' => array(),
				),
			),
			'skipped_duplicate' => false,
		);
		$this->done[ $key ] = $out;
		return $out;
	}

	/**
	 * Forgets the results of this request (tests, or code that applies the same settings twice on purpose).
	 *
	 * @return void
	 */
	public function reset_request_cache() {
		$this->done = array();
	}

	/**
	 * WP-CLI text when server rules could not be written because the server is not known to be Apache.
	 *
	 * @return string
	 */
	private static function cli_not_apache() {
		$off    = ' New server rule settings stay off.';
		$server = Htaccess::server();
		if ( 'unknown' === $server ) {
			return 'Server rules were not written: WP-CLI cannot tell which web server runs this site, and an existing .htaccess file does not prove it is Apache. Open the plugin settings page in the browser once (it remembers the server), or add --server=apache (Apache or LiteSpeed) or --server=nginx.' . $off;
		}
		if ( 'nginx' === $server ) {
			return 'Server rules were not written: this site runs on Nginx, which ignores .htaccess. Copy the Nginx rules from the Info tab into the server config.' . $off;
		}
		return 'Server rules were not written: this web server does not read .htaccess. Add the rules from the Info tab to the server config.' . $off;
	}

	/**
	 * Text of a result code. The admin page shows translated texts; WP-CLI prints English, like the rest of its
	 * output.
	 *
	 * @param string $code   Error code from Htaccess::sync().
	 * @param string $source admin, cli or api.
	 * @return string
	 */
	public static function text( $code, $source ) {
		if ( 'cli' === $source ) {
			$cli = array(
				'restore_failed' => 'The home page answered with a server error after writing the rules, and the old .htaccess could not be written back. Delete everything between "# BEGIN HelloAdmin Guard" and "# END HelloAdmin Guard" in ' . Htaccess::path() . ' by hand.',
				'not_checked'    => 'Server rules were written, but the home page could not be opened to check them. Open the site to make sure it works.',
				'not_apache'     => self::cli_not_apache(),
				'busy'           => 'Server rules were not written: another request was writing .htaccess for more than 15 seconds. .htaccess is unchanged; run the command again.',
				'maintenance'    => 'WordPress is installing updates right now (maintenance mode), so nothing was changed. Run the command again in a minute.',
				'paused'         => 'Saved. The plugin is paused, so nothing of it works now: the settings apply after wp helloadmin-guard resume.',
			);
			return isset( $cli[ $code ] ) ? $cli[ $code ] : 'Server rules were not written (' . $code . '). .htaccess is unchanged: new server rule settings stay off.';
		}
		$admin = array(
			'not_apache'     => __( 'Server rules were not saved: this server is not Apache or LiteSpeed, so the plugin cannot write them. Open each setting with server rules on the Status tab and copy the rules into your server configuration instead.', 'helloadmin-guard' ),
			'not_writable'   => __( 'Server rules were not saved: WordPress cannot write the .htaccess file. Open each setting with server rules on the Status tab and copy the rules into .htaccess by hand, or ask your host to make the file writable.', 'helloadmin-guard' ),
			'write_failed'   => __( 'Server rules were not saved: writing the .htaccess file failed, so the file was not changed. The other settings were saved.', 'helloadmin-guard' ),
			'site_broken'    => __( 'Server rules were not saved: after writing them the home page answered with a server error, so the old .htaccess file was put back. The server may not support one of the rules.', 'helloadmin-guard' ),
			'restore_failed' => __( 'After writing the server rules the home page answered with a server error, and the old .htaccess file could not be written back. Open .htaccess in the site root over SFTP or in the hosting file manager and delete everything between "# BEGIN HelloAdmin Guard" and "# END HelloAdmin Guard".', 'helloadmin-guard' ),
			'not_checked'    => __( 'Server rules were saved, but the plugin could not open your home page to check them (some hosts block such requests). Open the site in a new tab to make sure it works.', 'helloadmin-guard' ),
			'busy'           => __( 'Server rules were not saved: another request was writing the .htaccess file at the same time, so the file was not changed. The other settings were saved; save again to write the server rules.', 'helloadmin-guard' ),
			'maintenance'    => __( 'Nothing was changed: WordPress is installing updates right now. Try again in a minute.', 'helloadmin-guard' ),
			'paused'         => __( 'Settings saved. The plugin is paused, so they start working after Resume (the "Something broke?" tab).', 'helloadmin-guard' ),
		);
		return isset( $admin[ $code ] ) ? $admin[ $code ] : $code;
	}
}
