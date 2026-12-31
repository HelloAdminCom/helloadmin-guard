<?php
/**
 * Base class for one hardening setting (one toggle on the settings page).
 *
 * @package HelloAdmin\Guard
 */

namespace HelloAdmin\Guard;

defined( 'ABSPATH' ) || exit;

/**
 * A feature is off by default. When the user turns it on, enable() adds its hooks on every request.
 *
 * Every feature must explain itself in plain words: what it does, what may break and how to undo it.
 * These texts are shown next to the toggle, so nobody has to guess.
 */
abstract class Feature {

	/**
	 * Most addresses in an "Also send to" field.
	 */
	const MAX_EMAILS = 5;

	/**
	 * Values of the extra fields: saved ones, or the ones being saved while the server rules are written.
	 *
	 * @var array<string, string>
	 */
	private $values = array();

	/**
	 * Sets the values of the extra fields (see fields()).
	 *
	 * @param array<string, string> $values Field name => value.
	 * @return void
	 */
	public function set_values( array $values ) {
		$this->values = $values;
	}

	/**
	 * Saved value of an extra field without looking at fields(), for code that runs before translations load
	 * (fields() builds translated labels).
	 *
	 * @param string $field    Field name.
	 * @param string $fallback Value when nothing is saved.
	 * @return string
	 */
	protected function saved_value( $field, $fallback ) {
		return isset( $this->values[ $field ] ) ? (string) $this->values[ $field ] : $fallback;
	}

	/**
	 * All saved values of the extra fields, for settings whose fields depend on the site (one box per folder found).
	 *
	 * @return array<string, string>
	 */
	protected function saved_values() {
		return $this->values;
	}

	/**
	 * Value of an extra field, or its default when nothing is saved.
	 *
	 * @param string $field Field name from fields().
	 * @return string
	 */
	public function value( $field ) {
		if ( isset( $this->values[ $field ] ) ) {
			return (string) $this->values[ $field ];
		}
		$fields = $this->fields();
		return isset( $fields[ $field ]['default'] ) ? (string) $fields[ $field ]['default'] : '';
	}

	/**
	 * Unique key, used in the option array and in HTML ids. Lowercase, underscores.
	 *
	 * @return string
	 */
	abstract public function id();

	/**
	 * Short title shown next to the toggle.
	 *
	 * @return string
	 */
	abstract public function title();

	/**
	 * What the setting does, one or two sentences.
	 *
	 * @return string
	 */
	abstract public function what();

	/**
	 * What may stop working when the setting is on.
	 *
	 * @return string
	 */
	abstract public function may_break();

	/**
	 * What each mode does and what stops working with it, for a setting with modes: shown as a list instead of
	 * may_break(). The name of the mode goes in <strong>.
	 *
	 * @return string[] Empty for a setting without modes.
	 */
	public function changes() {
		return array();
	}

	/**
	 * How to undo it, including the case when the admin area is not reachable.
	 *
	 * @return string
	 */
	abstract public function undo();

	/**
	 * Adds the hooks that do the work. Called on every request while the setting is on.
	 *
	 * @param Settings $settings Plugin settings, for features with extra fields.
	 * @return void
	 */
	abstract public function enable( Settings $settings );

	/**
	 * Settings page tab: 'general' or 'advanced'.
	 *
	 * @return string
	 */
	public function tab() {
		return 'general';
	}

	/**
	 * Topic of the setting (login, leaks, legacy, headers, files). Not shown since 0.2: cards are ordered by priority().
	 *
	 * @return string
	 */
	public function group() {
		return 'other';
	}

	/**
	 * How bad the gap is while the setting is off: 'high', 'medium' or 'low'. Shown on the Info tab.
	 *
	 * @return string
	 */
	public function risk() {
		return 'low';
	}

	/**
	 * Is this an alert (it e-mails about changes) rather than a gap? An alert that is off cannot be checked from
	 * outside and is a choice, so it does not count as an open gap.
	 *
	 * @return bool
	 */
	public function is_alert() {
		return false;
	}

	/**
	 * Checks whether the gap is closed right now, by anyone: this plugin, another plugin or the server.
	 * Most checks ask the site itself as a visitor (see Probe), so they see what a bot sees.
	 *
	 * @return bool|null True if closed, false if open, null if it cannot be checked here.
	 */
	public function probe() {
		return null;
	}

	/**
	 * What closes the gap when the check finds it closed while this setting is off, if the plugin can tell exactly.
	 *
	 * @return string Empty when unknown.
	 */
	public function covered_by() {
		return '';
	}

	/**
	 * What has to be chosen before the setting can be turned on with these values: a setting that closes ticked folders
	 * does nothing without a tick, and a green switch would only look like protection.
	 *
	 * @param array<string, mixed> $values Values of the fields.
	 * @return string Text for the panel, empty when nothing is missing.
	 */
	public function missing( array $values ) {
		unset( $values );
		return '';
	}

	/**
	 * Why the gap is still open while the setting is on, when the setting can tell.
	 *
	 * @return string Empty for the usual line.
	 */
	public function broken_note() {
		return $this->missing( $this->saved_values() );
	}

	/**
	 * The line of the panel in that case, when "Closed by ..." does not fit.
	 *
	 * @return string Empty for the usual line.
	 */
	public function covered_note() {
		return '';
	}

	/**
	 * Optional Apache rules (written into .htaccess) that do the same before PHP starts, also for static files.
	 * Settings on the General tab keep working without them; on the Advanced tab the rules are the setting.
	 *
	 * @return string[]
	 */
	public function apache_rules() {
		return array();
	}

	/**
	 * The same rules for Nginx, shown to copy.
	 *
	 * @return string[]
	 */
	public function nginx_rules() {
		return array();
	}

	/**
	 * Things on this site the setting cannot fix by itself, shown in the panel as warnings.
	 *
	 * @return string[]
	 */
	public function warnings() {
		return array();
	}

	/**
	 * Optional block at the top of the panel (a result with its own button). Nothing by default.
	 *
	 * @return void
	 */
	public function render_head() {
	}

	/**
	 * Extra controls in the panel, after the warnings (they get a form of their own) (prints escaped HTML). Nothing by default.
	 *
	 * @return void
	 */
	public function render_extra() {
	}

	/**
	 * The logged-in admin, or the first administrator when there is none (WP-CLI, cron).
	 *
	 * @return int User ID, 0 if the site has no administrator.
	 */
	protected static function admin_id() {
		$id = get_current_user_id();
		if ( $id ) {
			return $id;
		}
		$admins = get_users(
			array(
				'role'    => 'administrator',
				'number'  => 1,
				'fields'  => 'ID',
				'orderby' => 'ID',
			)
		);
		return $admins ? (int) $admins[0] : 0;
	}

	/**
	 * The address field of the settings that send e-mail alerts. It shows the main address first ('emails' => true, see
	 * shown_emails()); only the addresses added to it are saved.
	 *
	 * @return array<string, array<string, string|bool>>
	 */
	protected static function email_field() {
		return array(
			'email' => array(
				'label'        => __( 'E-mail addresses for notifications', 'helloadmin-guard' ),
				'label_hidden' => true,
				'type'         => 'text',
				'emails'       => true,
				'default'      => '',
				'description'  => __( 'By default the field has the administration address from Settings → General. Up to 5 recipients. Enter the e-mail addresses that should get the notifications, separated by commas.', 'helloadmin-guard' ),
			),
		);
	}

	/**
	 * The address that gets every alert: the first one on the Notifications tab, by default the administration e-mail
	 * of Settings → General.
	 *
	 * @return string
	 */
	private static function main_email() {
		return (string) Notify::get()['emails'][0];
	}

	/**
	 * Text of the address field: the main address, the saved ones, and a comma to go on typing. The main address is not
	 * saved with them, so a change in Settings → General works for the alerts at once.
	 *
	 * @param string $saved Saved addresses.
	 * @return string
	 */
	public static function shown_emails( $saved ) {
		$list = array_filter( array( self::main_email() ) );
		foreach ( self::email_list( $saved ) as $email ) {
			if ( ! in_array( strtolower( $email ), array_map( 'strtolower', $list ), true ) ) {
				$list[] = $email;
			}
		}
		return implode( ', ', $list ) . ( $list && count( $list ) < self::MAX_EMAILS ? ', ' : '' );
	}

	/**
	 * The visitor's IP address. REMOTE_ADDR, except when it is a Cloudflare server: then the address Cloudflare
	 * passes in CF-Connecting-IP. That header is trusted only from Cloudflare's own addresses, so a visitor who
	 * connects directly cannot pick an address with it. X-Forwarded-For is never used: anyone can set it.
	 *
	 * @return string Empty when unknown.
	 */
	public static function visitor_ip() {
		static $memo = array();
		$ip          = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$cf          = isset( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ? trim( sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) ) : '';
		$key         = $ip . '|' . $cf;
		if ( ! isset( $memo[ $key ] ) ) {
			// The Cloudflare range check runs once per request (it walks every range).
			$memo[ $key ] = ( '' !== $cf && filter_var( $cf, FILTER_VALIDATE_IP ) && self::is_cloudflare( $ip ) ) ? $cf : $ip;
		}
		$ip = $memo[ $key ];
		/**
		 * Visitor IP address used for login limits and shown in alert e-mails. Change it only if your server puts
		 * the real address elsewhere and you trust that source.
		 *
		 * @param string $ip REMOTE_ADDR, or CF-Connecting-IP when the request came from Cloudflare.
		 */
		return (string) apply_filters( 'helloadmin_guard_client_ip', $ip );
	}

	/**
	 * Whether an address belongs to Cloudflare.
	 *
	 * @param string $ip Address.
	 * @return bool
	 */
	public static function is_cloudflare( $ip ) {
		/**
		 * Cloudflare address ranges (https://www.cloudflare.com/ips/). The plugin ships the list of its release;
		 * a site can pass a newer one here.
		 *
		 * @param string[] $ranges CIDR ranges.
		 */
		foreach ( (array) apply_filters( 'helloadmin_guard_cloudflare_ranges', Features\Limit_Login::CLOUDFLARE ) as $range ) {
			if ( is_string( $range ) && Features\Limit_Login::in_range( $ip, $range ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * E-mail that the plugin was deactivated: with it every setting and alert stops, so an intruder with an
	 * administrator account would turn it off first. Sent once, by the first alert setting that is on.
	 *
	 * @param string[] $extra Extra addresses of all alert settings that are on.
	 * @return void
	 */
	public function send_deactivation_mail( array $extra = array() ) {
		$actor = function_exists( 'wp_get_current_user' ) ? wp_get_current_user() : null;
		$by    = $actor && $actor->exists() ? sprintf( /* translators: %s: user name. */ __( 'user %s', 'helloadmin-guard' ), Mail::b( $actor->user_login ) ) : __( 'nobody logged in to WordPress (WP-CLI, a scheduled task or code)', 'helloadmin-guard' );
		$ip    = defined( 'WP_CLI' ) && WP_CLI ? '' : self::visitor_ip();

		$lines = array();
		/* translators: %s: site name and address. */
		$lines[] = sprintf( __( 'On the site %s, the HelloAdmin Guard plugin was deactivated. Its settings and e-mail alerts no longer work.', 'helloadmin-guard' ), Mail::site() );
		$lines[] = '';
		/* translators: %s: user name or a short explanation. */
		$lines[] = sprintf( __( '**Changed by:** %s', 'helloadmin-guard' ), $by );
		if ( $ip ) {
			/* translators: %s: IP address. */
			$lines[] = sprintf( __( '**From IP address:** %s', 'helloadmin-guard' ), $ip );
		}
		$lines[] = '';
		$lines[] = __( 'If you or your team did it, nothing to do.', 'helloadmin-guard' );
		$lines[] = __( '**If not:** someone with an administrator account did it. Log in, check the list of administrators, change the passwords of all administrators and of the hosting, and turn the plugin back on.', 'helloadmin-guard' );
		$lines[] = '';
		$lines[] = Mail::link( __( 'Plugins', 'helloadmin-guard' ), admin_url( 'plugins.php' ) );

		$this->send_alert_mail( __( 'HelloAdmin Guard was deactivated', 'helloadmin-guard' ), $lines, $extra );
	}

	/**
	 * Called once when the setting is switched on (settings page or WP-CLI). Alert settings store what they see
	 * now, so only later changes are reported.
	 *
	 * @return void
	 */
	public function switched_on() {
	}

	/**
	 * Called once when the setting is switched off (settings page or WP-CLI): settings with a WP-Cron event of their
	 * own remove it here.
	 *
	 * @return void
	 */
	public function switched_off() {
	}

	/**
	 * Watch lists this setting keeps with save_list(), and how to rebuild each one when the WordPress salts change.
	 * The signature is made with the salts, so after new salts every list looks changed outside the plugin; the
	 * plugin then saves them again with the new salts and sends one e-mail instead of one per list
	 * (Plugin::check_salts()).
	 *
	 * @return array<string, callable|null> Option name => callback that returns the list as it is now, or null to
	 *                                      keep the stored list and only sign it again.
	 */
	public function signed_lists() {
		return array();
	}

	/**
	 * Lines for the one e-mail about new salts: what this alert watches now, in full, so a list planted in the
	 * database together with new salts cannot hide anything.
	 *
	 * @return array<int, string|array{item: string, text: string}> Mail lines.
	 */
	public function salts_lines() {
		return array();
	}

	/**
	 * Signs a stored watch list again with the current salts, keeping or rebuilding its content.
	 *
	 * @param string        $option  Option name.
	 * @param callable|null $rebuild Callback that returns the list as it is now, or null to keep the stored list.
	 * @return bool Whether the list existed.
	 */
	public static function sign_again( $option, $rebuild = null ) {
		$stored = get_option( $option, null );
		if ( ! is_array( $stored ) ) {
			return false;
		}
		$items = null !== $rebuild ? (array) call_user_func( $rebuild ) : ( isset( $stored['list'] ) && is_array( $stored['list'] ) ? $stored['list'] : array() );
		self::save_list( $option, $items );
		return true;
	}

	/**
	 * Stores a watch list with a signature. The key comes from the WordPress salts (wp-config.php), not from the
	 * database, so someone who can only write to the database (for example through SQL injection in another
	 * plugin) cannot change the list without the plugin noticing.
	 *
	 * @param string       $option Option name.
	 * @param array<mixed> $items  List to store.
	 * @return void
	 */
	protected static function save_list( $option, array $items ) {
		update_option(
			$option,
			array(
				'list' => $items,
				'sig'  => self::sign_list( $option, $items ),
			),
			true
		);
	}

	/**
	 * Saves a watch list only if no parallel request saved it first, for the checks that send an e-mail about the
	 * difference: two requests that see the same change at the same time would otherwise both e-mail it. One
	 * UPDATE with the old value in its WHERE: exactly one request gets the row. When there is no row yet, one
	 * INSERT IGNORE: exactly one request adds it (add_option() would not tell, its ON DUPLICATE KEY UPDATE succeeds
	 * for both).
	 *
	 * @param string       $option Option name.
	 * @param array<mixed> $items  List to store.
	 * @return bool True if this request stored the list (so it sends the e-mail), false if another one did.
	 */
	protected static function claim_list( $option, array $items ) {
		global $wpdb;
		$new = maybe_serialize(
			array(
				'list' => $items,
				'sig'  => self::sign_list( $option, $items ),
			)
		);
		$raw = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $option ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- compare-and-swap, must hit the database.
		if ( null === $raw ) {
			// 'yes' is autoloaded on every supported WordPress version (6.6+ also reads 'on').
			$done = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- see above.
				$wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'yes')", $option, $new )
			);
			wp_cache_delete( 'notoptions', 'options' );
		} else {
			if ( $raw === $new ) {
				return false; // Another request already stored exactly this.
			}
			$done = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- see above.
				$wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", $new, $option, $raw )
			);
		}
		wp_cache_delete( $option, 'options' );
		wp_cache_delete( 'alloptions', 'options' );
		return 1 === (int) $done;
	}

	/**
	 * Reads a watch list stored by save_list().
	 *
	 * @param string $option Option name.
	 * @return array{0: array<mixed>, 1: bool} The list, and whether it was changed or removed outside the plugin
	 *                                  (a missing signature counts as changed).
	 */
	protected static function load_list( $option ) {
		$stored = get_option( $option, null );
		if ( ! is_array( $stored ) ) {
			return array( array(), true );
		}
		// Every released version signs its lists (since 0.5.0), so a list without a signature was changed outside
		// the plugin: someone with write access to the database could otherwise drop "sig" and plant a list.
		if ( ! array_key_exists( 'sig', $stored ) ) {
			return array( array(), true );
		}
		$items = isset( $stored['list'] ) && is_array( $stored['list'] ) ? $stored['list'] : array();
		$sig   = is_string( $stored['sig'] ) ? $stored['sig'] : '';
		return array( $items, ! hash_equals( self::sign_list( $option, $items ), $sig ) );
	}

	/**
	 * Whether the stored list already has a signature (lists from an earlier build are re-saved once).
	 *
	 * @param string $option Option name.
	 * @return bool
	 */
	protected static function list_is_signed( $option ) {
		$stored = get_option( $option, null );
		return is_array( $stored ) && array_key_exists( 'sig', $stored );
	}

	/**
	 * HMAC of a watch list.
	 *
	 * @param string       $option Option name (so one list cannot be copied over another).
	 * @param array<mixed> $items  List.
	 * @return string
	 */
	private static function sign_list( $option, array $items ) {
		return hash_hmac( 'sha256', $option . '|' . (string) wp_json_encode( $items ), wp_salt( 'auth' ) );
	}

	/**
	 * Runs a watch check (alert settings) on the moments that matter, without WP-Cron. WP-Cron runs only when the
	 * site gets visits and never when DISABLE_WP_CRON is set without a server cron, so an hourly event can be late
	 * or never run. Instead the check runs at the end of the request:
	 * - after every login, with the login form or an application password (a planted account has to log in to
	 *   be used);
	 * - on admin pages, at most every 5 minutes;
	 * - on any other request, at most once an hour.
	 *
	 * @param callable $callback Check to run.
	 * @param string   $option   Option that keeps the time of the last run (autoloaded, so reading it is free).
	 * @return void
	 */
	protected function watch( $callback, $option ) {
		$run = static function ( $every ) use ( $callback, $option ) {
			if ( time() - (int) get_option( $option, 0 ) < $every ) {
				return;
			}
			update_option( $option, time(), true );
			add_action( 'shutdown', $callback );
		};
		$now = static function () use ( $run ) {
			$run( 0 );
		};
		add_action( 'wp_login', $now );
		add_action( 'application_password_did_authenticate', $now );
		add_action(
			'admin_init',
			static function () use ( $run ) {
				$run( 5 * MINUTE_IN_SECONDS );
			}
		);
		add_action(
			'init',
			static function () use ( $run ) {
				$run( HOUR_IN_SECONDS );
			}
		);
	}

	/**
	 * Sends a plain text alert to the site e-mail address, and to the "email" field address if it is set.
	 *
	 * @param string                                   $subject Subject without the site name (it is added in brackets).
	 * @param array<int, string|array<string, string>> $lines Lines of the message; array( "bold" => …, "text" => … ) makes a bold lead.
	 * @param string[]                                 $extra   More addresses besides the site address and this setting's own extra address.
	 * @return bool Whether wp_mail() accepted the message.
	 */
	protected function send_alert_mail( $subject, array $lines, array $extra = array() ) {
		$to = array( (string) get_option( 'admin_email' ) );
		foreach ( array_merge( self::email_list( $this->value( 'email' ) ), $extra ) as $address ) {
			if ( $address && is_email( $address ) && ! in_array( $address, $to, true ) ) {
				$to[] = $address;
			}
		}
		/* translators: %s: tab and title of the setting, for example "Info → E-mail me about new administrators". */
		$footer = sprintf( __( 'This e-mail was sent by the HelloAdmin Guard plugin. To stop these e-mails, turn off "**%s**" in the settings of the HelloAdmin Guard plugin.', 'helloadmin-guard' ), __( 'Info', 'helloadmin-guard' ) . ' → ' . $this->title() );
		return Mail::send( $to, $subject, $lines, $footer );
	}

	/**
	 * Place on the tab: lower numbers first. The list goes from the biggest risk down to the cheap rules.
	 *
	 * @return int
	 */
	public function priority() {
		return 100;
	}

	/**
	 * Link to an article that explains the problem in detail, or an empty string.
	 *
	 * @return string
	 */
	public function learn_more() {
		return '';
	}

	/**
	 * Extra fields shown in the panel under the row (Setting_Fields), keyed by field name.
	 * Each field: array( 'label' => string, 'type' => 'text', 'checkbox' or 'radio', 'default' => string, 'description' => string ).
	 * The first checkbox of a group also has 'group' (its label) and may have 'group_hint': a text or a list of lines (a line can be array( bold label, text )), 'group_after': a text under the boxes, and 'show_when':
	 * array( radio field => value ) to show the group only while that option is chosen. A checkbox may have
	 * 'description_checked': its note while ticked (the note switches at once on a click), and 'label_strong': a bold
	 * name shown before the label, which then goes in brackets. Several boxes of one name: 'under' => name on each,
	 * 'heading' => name on the first, it is shown above them with a box that ticks or clears them all.
	 * 'tone_off' => tone of the note while unticked ('warn', 'bad').
	 * A radio field may have 'off' => value of the option that turns the setting off when it is saved.
	 * A checkbox saves '1' or '0'. Checkboxes that follow each other are shown as one group under 'group' of the first.
	 * A radio field also has 'options' => array( value => label ) and saves the chosen value.
	 * A text or radio field may have 'show_when' too: it shows only while that option of the other radio is chosen,
	 * or, for a checkbox field, while that box is ticked (value '1').
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function fields() {
		return array();
	}

	/**
	 * Whether the setting has work to do while it is off (HSTS: tells browsers to forget the rule). enable() and the
	 * server rules run then too, the setting still counts as off.
	 *
	 * @return bool
	 */
	public function runs_while_off() {
		return false;
	}

	/**
	 * Whether a saved field that fields() does not list right now is kept on save (for example the choice for a
	 * plugin that is switched off for a while). Kept values go through sanitize_field() again.
	 *
	 * @param string $field Saved field name.
	 * @return bool
	 */
	public function keeps_unlisted_field( $field ) {
		unset( $field );
		return false;
	}

	/**
	 * Cleans the value of one extra field before it is saved.
	 *
	 * @param string $field Field name from fields().
	 * @param mixed  $value Raw value from the form.
	 * @return string
	 */
	public function sanitize_field( $field, $value ) {
		unset( $field );
		return sanitize_text_field( is_scalar( $value ) ? (string) $value : '' );
	}

	/**
	 * The added e-mail addresses for the alerts, as saved: "a@example.com, b@example.com", or empty. The main address,
	 * which the field shows first, is left out.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function clean_email( $value ) {
		$main = strtolower( self::main_email() );
		$more = array_filter(
			self::split_emails( $value )['good'],
			static function ( $email ) use ( $main ) {
				return strtolower( $email ) !== $main;
			}
		);
		return implode( ', ', $more );
	}

	/**
	 * Addresses of an "Also send to" value, for sending.
	 *
	 * @param mixed $value Saved value.
	 * @return string[]
	 */
	public static function email_list( $value ) {
		return self::split_emails( $value )['good'];
	}

	/**
	 * Splits an "Also send to" value at commas (or semicolons): up to MAX_EMAILS valid addresses without repeats,
	 * plus what was refused. A value with a control character anywhere (a line break that would smuggle a "Bcc:"
	 * header) is refused whole. An address with a space inside is refused, not glued together: sanitize_email()
	 * would only cut such characters out and make another, valid-looking address.
	 *
	 * @param mixed $value Raw value.
	 * @return array{good: string[], bad: string[], over: string[]} bad: not an e-mail address; over: valid, but past
	 *         the limit.
	 */
	public static function split_emails( $value ) {
		$value = trim( is_scalar( $value ) ? (string) $value : '' );
		$out   = array(
			'good' => array(),
			'bad'  => array(),
			'over' => array(),
		);
		if ( '' === $value ) {
			return $out;
		}
		if ( preg_match( '/[\x00-\x1F\x7F]/', $value ) ) {
			$out['bad'][] = self::brief( trim( (string) preg_replace( '/[\x00-\x1F\x7F]+/', ' ', $value ) ), 60 );
			return $out;
		}
		$seen = array();
		foreach ( (array) preg_split( '/[,;]/', $value ) as $part ) {
			$part = trim( (string) $part );
			if ( '' === $part ) {
				continue;
			}
			$email = sanitize_email( $part );
			if ( preg_match( '/\s/', $part ) || $email !== $part || ! self::can_send_to( $email ) ) {
				$out['bad'][] = self::brief( $part, 60 );
				continue;
			}
			if ( isset( $seen[ strtolower( $email ) ] ) ) {
				continue;
			}
			$seen[ strtolower( $email ) ] = true;
			if ( count( $out['good'] ) >= self::MAX_EMAILS ) {
				$out['over'][] = $email;
				continue;
			}
			$out['good'][] = $email;
		}
		return $out;
	}

	/**
	 * Whether WordPress can send to this address. is_email() has no upper limit, but the mailer of WordPress skips an
	 * address longer than the standard allows (64 characters before the @, 254 in all) without an error: the e-mail
	 * would never go out.
	 *
	 * @param string $email Address.
	 * @return bool
	 */
	public static function can_send_to( $email ) {
		return is_email( $email ) && strlen( $email ) <= 254 && (int) strrpos( $email, '@' ) <= 64;
	}

	/**
	 * Long text with the middle left out: the start and the end stay.
	 *
	 * @param string $text Text.
	 * @param int    $max  The most characters.
	 * @return string
	 */
	public static function brief( $text, $max ) {
		if ( mb_strlen( $text ) <= $max ) {
			return $text;
		}
		$end = (int) floor( ( $max - 1 ) / 2 );
		return rtrim( mb_substr( $text, 0, $max - 1 - $end ), '.' ) . '…' . ltrim( mb_substr( $text, -$end ), '.' );
	}

	/**
	 * Whether a REST request came over HTTP: the route of this REST request, or any item of a batch call. Requests that
	 * code dispatches inside PHP (rest_do_request, WP-CLI commands that read the index) are not from HTTP.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return bool
	 */
	protected static function from_http( $request ) {
		if ( ! defined( 'REST_REQUEST' ) || ! REST_REQUEST ) {
			return false;
		}
		// ?_embed: WordPress dispatches the linked routes itself, with context "embed". They answer the visitor too.
		// Only when the visitor asked for _embed: a plugin's own internal call with that context stays internal.
		if ( 'embed' === $request->get_param( 'context' ) && isset( $_GET['_embed'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only checks that the parameter is there, like WordPress does.
			return true;
		}
		global $wp;
		$outer = isset( $wp->query_vars['rest_route'] ) ? strtolower( '/' . ltrim( (string) $wp->query_vars['rest_route'], '/' ) ) : '';
		$outer = untrailingslashit( $outer );
		if ( '/batch/v1' === $outer ) {
			return true;
		}
		return untrailingslashit( strtolower( '/' . ltrim( $request->get_route(), '/' ) ) ) === $outer;
	}

	/**
	 * File of the first route handler callback.
	 *
	 * @param array<mixed> $handlers Route handlers.
	 * @return string Normalized path, or empty when unknown.
	 */
	protected static function rest_handler_file( array $handlers ) {
		foreach ( $handlers as $handler ) {
			$callback = is_array( $handler ) && isset( $handler['callback'] ) ? $handler['callback'] : null;
			try {
				if ( is_array( $callback ) && 2 === count( $callback ) && ( is_object( $callback[0] ) || is_string( $callback[0] ) ) && is_string( $callback[1] ) && method_exists( $callback[0], $callback[1] ) ) {
					$reflection = new \ReflectionMethod( $callback[0], $callback[1] );
				} elseif ( $callback instanceof \Closure || ( is_string( $callback ) && function_exists( $callback ) ) ) {
					$reflection = new \ReflectionFunction( $callback );
				} else {
					continue;
				}
			} catch ( \ReflectionException $e ) {
				continue;
			}
			$file = $reflection->getFileName();
			return is_string( $file ) ? wp_normalize_path( $file ) : '';
		}
		return '';
	}
}
