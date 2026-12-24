<?php
/**
 * Settings page: HelloAdmin Guard menu after Settings.
 *
 * @package HelloAdmin\Guard
 */

namespace HelloAdmin\Guard;

defined( 'ABSPATH' ) || exit;

/**
 * Renders the tabs with one card per feature and saves the form through the Settings API.
 */
class Admin_Page {

	const SLUG  = 'helloadmin-guard';
	const GROUP = 'helloadmin_guard';

	/**
	 * Warnings shown on a closed card; "Details" opens the rest.
	 */
	const WARNINGS_SHOWN = 5;

	/**
	 * Stored settings.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Registered features, keyed by id.
	 *
	 * @var array<string, Feature>
	 */
	private $features;

	/**
	 * Check results and the count of open gaps.
	 *
	 * @var Status
	 */
	private $status;

	/**
	 * Status tab (score and one-click toggles).
	 *
	 * @var Status_Tab
	 */
	private $tab;

	/**
	 * Sets up the page.
	 *
	 * @param Settings               $settings Stored settings.
	 * @param array<string, Feature> $features Registered features.
	 * @param Status                 $status   Check results.
	 */
	public function __construct( Settings $settings, array $features, Status $status ) {
		$this->settings = $settings;
		$this->features = $features;
		$this->status   = $status;
		$this->tab      = new Status_Tab( $settings, $features, $status );
	}

	/**
	 * Adds the WordPress hooks for the page.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		$this->tab->register();
		Tips::register();
		add_action( 'admin_init', array( $this, 'register_setting' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( HELLOADMIN_GUARD_FILE ), array( $this, 'action_links' ) );
	}

	/**
	 * Tabs of the page: slug => array( label, Bootstrap icon ). The line in the list (null) separates the work tabs
	 * from the tools. Old slugs still open: general and advanced show the Info tab, outgoing and checksums the
	 * Monitoring tab (see nav_of()).
	 *
	 * @return array<string, array{0: string, 1: string}|null>
	 */
	private function tabs() {
		$score  = Score::band( ( new Score( $this->status, $this->features ) )->total() );
		$shield = array(
			'low'  => 'shield-x',
			'mid'  => 'shield-exclamation',
			'high' => 'shield-check',
		);
		return array(
			'status'        => array( __( 'Status', 'helloadmin-guard' ), $shield[ $score ] ),
			'monitoring'    => array( __( 'Monitoring', 'helloadmin-guard' ), 'activity' ),
			'notifications' => array( __( 'Notifications', 'helloadmin-guard' ), 'bell' ),
			'info'          => array( __( 'Info', 'helloadmin-guard' ), 'info-circle' ),
			'tips'          => array( __( 'Tips', 'helloadmin-guard' ), 'lightbulb' ),
			'-'             => null,
			'transfer'      => array( __( 'Transfer settings', 'helloadmin-guard' ), 'arrow-left-right' ),
			'pause'         => array( __( 'Something broke?', 'helloadmin-guard' ), 'pause-circle' ),
			'emergency'     => array( __( 'If hacked', 'helloadmin-guard' ), 'exclamation-octagon' ),
			'about'         => array( __( 'About', 'helloadmin-guard' ), 'heart' ),
		);
	}

	/**
	 * Tab of the list a page slug belongs to.
	 *
	 * @param string $tab Page slug from the URL.
	 * @return string
	 */
	private static function nav_of( $tab ) {
		if ( in_array( $tab, array( 'general', 'advanced' ), true ) ) {
			return 'info';
		}
		return in_array( $tab, array( 'outgoing', 'checksums' ), true ) ? 'monitoring' : $tab;
	}

	/**
	 * Page slug from the URL, or 'status'.
	 *
	 * @return string
	 */
	private function current_tab() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only tab switch, nothing is saved.
		$tab   = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'status';
		$known = array_merge( array_keys( array_filter( $this->tabs() ) ), array( 'general', 'advanced', 'outgoing', 'checksums' ) );
		return in_array( $tab, $known, true ) ? $tab : 'status';
	}

	/**
	 * URL of the settings page, optionally on a tab and with query arguments.
	 *
	 * @param string               $tab  Tab slug or empty.
	 * @param array<string, mixed> $args More query arguments.
	 * @return string
	 */
	public static function url( $tab = '', array $args = array() ) {
		$url = admin_url( 'admin.php?page=' . self::SLUG );
		if ( $tab ) {
			$args = array( 'tab' => $tab ) + $args;
		}
		return $args ? add_query_arg( $args, $url ) : $url;
	}

	/**
	 * Adds the HelloAdmin Guard menu right after Settings.
	 *
	 * @return void
	 */
	public function add_menu() {
		global $plugin_page;
		// On the settings page, check what the last save changed before the menu number is counted.
		if ( self::SLUG === $plugin_page ) {
			$this->status->run_pending();
		}
		add_menu_page(
			__( 'HelloAdmin Guard', 'helloadmin-guard' ),
			$this->menu_title(),
			'manage_options',
			self::SLUG,
			array( $this, 'render' ),
			$this->svg_icon(),
			81
		);
	}

	/**
	 * Menu label: the short name, fits on one line.
	 *
	 * @return string
	 */
	private function menu_title() {
		/* translators: Short plugin name in the admin menu. HeAd = He(llo) Ad(min), reads as "head guard". */
		$title = esc_html__( 'HeAd Guard', 'helloadmin-guard' );
		if ( Pause::active() ) {
			// A pause sign instead of the number: while paused every gap is open, the number would only alarm.
			return $title . sprintf( ' <span class="awaiting-mod hag-paused-mark" title="%1$s"><span class="hag-bars" aria-hidden="true"></span><span class="screen-reader-text">%1$s</span></span>', esc_attr__( 'paused', 'helloadmin-guard' ) );
		}
		$count = $this->settings->menu_count() ? $this->status->count() : 0;
		if ( $count > 0 ) {
			// Same markup as the number of pending comments, so it looks like the rest of the menu.
			$title .= sprintf(
				' <span class="awaiting-mod count-%1$d"><span class="pending-count" aria-hidden="true">%1$d</span><span class="screen-reader-text">%2$s</span></span>',
				$count,
				/* translators: %d: number of open security gaps. */
				esc_html( sprintf( _n( '%d open gap', '%d open gaps', $count, 'helloadmin-guard' ), $count ) )
			);
		}
		return $title;
	}

	/**
	 * Menu icon argument. The icon itself comes from the inline CSS in enqueue(): WordPress repaints data URI SVG
	 * icons in one colour with JavaScript, which would also repaint the score dot.
	 *
	 * @return string
	 */
	private function svg_icon() {
		return 'none';
	}

	/**
	 * Menu icon as SVG: the head with the score dot in place of the gears (red, yellow or green), or an orange
	 * pause sign while the plugin is paused. The head takes the icon colour of the admin colour scheme.
	 *
	 * @return string
	 */
	private function menu_svg() {
		global $_wp_admin_css_colors, $plugin_page;
		if ( empty( $_wp_admin_css_colors ) && function_exists( 'register_admin_color_schemes' ) ) {
			register_admin_color_schemes();
		}
		$scheme = (string) get_user_option( 'admin_color' );
		$scheme = isset( $_wp_admin_css_colors[ $scheme ] ) ? $scheme : 'fresh';
		$colors = isset( $_wp_admin_css_colors[ $scheme ]->icon_colors ) ? (array) $_wp_admin_css_colors[ $scheme ]->icon_colors : array();
		$key    = self::SLUG === $plugin_page ? 'current' : 'base';
		$head   = ! empty( $colors[ $key ] ) ? $colors[ $key ] : '#a7aaad';
		$svg    = (string) file_get_contents( HELLOADMIN_GUARD_DIR . 'assets/img/icon.svg' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local plugin file.
		// The first two sub-paths draw the head; the gears are left out, the dot is drawn on top (menu_dot_css()).
		$path = preg_match( '/ d="([^"]+)"/', $svg, $m ) && preg_match_all( '/M[^M]*/', $m[1], $parts ) ? implode( '', array_slice( $parts[0], 0, 2 ) ) : '';
		return sprintf( '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><path fill="%1$s" fill-rule="evenodd" d="%2$s"/></svg>', esc_attr( $head ), esc_attr( $path ) );
	}

	/**
	 * The dot in the score colour (or the pause sign) as a layer over the menu icon. WordPress repaints every colour
	 * of an SVG menu icon after the page loads (svg-painter.js), so the dot cannot live inside the icon.
	 *
	 * @return string CSS.
	 */
	private function menu_dot_css() {
		$sel = '#adminmenu #toplevel_page_' . self::SLUG . ' .wp-menu-image';
		if ( Pause::active() ) {
			$pause = str_replace( '<svg ', '<svg xmlns="http://www.w3.org/2000/svg" ', Icons::svg( 'pause-circle-fill', 20, '#ffa400' ) );
			return $sel . '{position:relative;background:none!important}' . $sel . '::after{content:"";position:absolute;left:8px;top:7px;width:20px;height:20px;background:url("data:image/svg+xml;base64,' . base64_encode( $pause ) . '") no-repeat center/20px}'; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- data URI.
		}
		$dot  = array(
			'low'  => '#ff4e42',
			'mid'  => '#ffa400',
			'high' => '#0cce6b',
		);
		$band = Score::band( ( new Score( $this->status, $this->features ) )->total() );
		return $sel . '{position:relative}' . $sel . '::after{content:"";position:absolute;left:15px;top:11px;width:5px;height:5px;border-radius:50%;background:' . $dot[ $band ] . ';box-shadow:0 0 0 1.5px #1d2327}';
	}


	/**
	 * URL of the settings page, optionally on a tab.
	 *
	 * @param string $tab Tab slug or empty.
	 * @return string
	 */
	private function page_url( $tab = '' ) {
		return self::url( $tab );
	}

	/**
	 * Registers the option so options.php can save it.
	 *
	 * @return void
	 */
	public function register_setting() {
		register_setting(
			self::GROUP,
			Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize' ),
				'default'           => array(),
			)
		);
	}

	/**
	 * Saves only the features of the submitted tab; the other tabs keep their stored values.
	 *
	 * Input without a tab is treated as the full option: that is how update_option() calls this
	 * a second time (through add_option()) when the option does not exist yet, with the already
	 * cleaned value, and how code outside the form saves it.
	 *
	 * @param mixed $input Raw form data.
	 * @return array<string, mixed>
	 */
	public function sanitize( $input ) {
		$input = is_array( $input ) ? $input : array();
		$tab   = isset( $input['tab'] ) ? sanitize_key( $input['tab'] ) : '';
		// The second call of the first save (through add_option()) gets the value the first call returned: cleaning it
		// again would repeat the checks and add their errors a second time.
		if ( '' === $tab && null !== $this->sanitized && $input === $this->sanitized ) {
			return $this->sanitized;
		}
		$this->sanitized = $this->sanitize_input( $input, $tab );
		return $this->sanitized;
	}

	/**
	 * The work of sanitize().
	 *
	 * @param array<string, mixed> $input Raw form data.
	 * @param string               $tab   Tab of the form, empty for the full option.
	 * @return array<string, mixed>
	 */
	private function sanitize_input( array $input, $tab ) {
		if ( '' === $tab ) {
			$clean = Settings::sanitize( $input, $this->features );
			if ( isset( $input['prefs'] ) && is_array( $input['prefs'] ) ) {
				$clean['prefs'] = array( 'menu_count' => ! empty( $input['prefs']['menu_count'] ) );
			} else {
				// A save from code without prefs keeps the stored display preferences.
				$stored         = get_option( Settings::OPTION, array() );
				$clean['prefs'] = is_array( $stored ) && isset( $stored['prefs'] ) && is_array( $stored['prefs'] ) ? $stored['prefs'] : array();
			}
			return $this->apply_htaccess( $clean );
		}

		// The Info tab sends every setting in one form ('all'); the old General and Advanced forms send their own.
		$on_tab = array();
		foreach ( $this->features as $id => $feature ) {
			if ( 'all' === $tab || $feature->tab() === $tab ) {
				$on_tab[ $id ] = $feature;
			}
		}

		$clean = Settings::sanitize( $input, $on_tab );
		$this->report_emails( $input, $on_tab );
		$stored = get_option( Settings::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();

		foreach ( array( 'enabled', 'fields', 'skip' ) as $key ) {
			$keep = isset( $stored[ $key ] ) && is_array( $stored[ $key ] ) ? array_diff_key( $stored[ $key ], $on_tab ) : array();

			$clean[ $key ] = array_merge( $keep, $clean[ $key ] );
		}
		// Display preferences live on the General tab (on the Info tab since 1.0).
		if ( in_array( $tab, array( 'general', 'all' ), true ) ) {
			$clean['prefs'] = array( 'menu_count' => ! empty( $input['prefs']['menu_count'] ) );
		} else {
			$clean['prefs'] = isset( $stored['prefs'] ) && is_array( $stored['prefs'] ) ? $stored['prefs'] : array();
		}
		return $this->apply_htaccess( $clean );
	}

	/**
	 * Says which "Also send to" addresses of the form were not saved, so a field does not lose them in silence.
	 *
	 * @param array<string, mixed>   $input    Raw form data.
	 * @param array<string, Feature> $features Settings of the saved tab.
	 * @return void
	 */
	private function report_emails( array $input, array $features ) {
		if ( ! function_exists( 'add_settings_error' ) ) {
			return;
		}
		foreach ( $features as $id => $feature ) {
			if ( ! isset( $feature->fields()['email'], $input['fields'][ $id ]['email'] ) ) {
				continue;
			}
			$split = Feature::split_emails( $input['fields'][ $id ]['email'] );
			if ( $split['bad'] ) {
				add_settings_error(
					Settings::OPTION,
					'helloadmin_guard_email_' . $id,
					/* translators: 1: setting title, 2: what was entered and refused, comma-separated. */
					sprintf( __( 'Settings saved, but in "%1$s" these are not e-mail addresses and were not saved: %2$s. Separate the addresses with commas.', 'helloadmin-guard' ), $feature->title(), implode( ', ', $split['bad'] ) ),
					'warning'
				);
			}
			if ( $split['over'] ) {
				add_settings_error(
					Settings::OPTION,
					'helloadmin_guard_email_over_' . $id,
					/* translators: 1: setting title, 2: the most addresses, 3: addresses not saved, comma-separated. */
					sprintf( __( 'Settings saved, but "%1$s" keeps up to %2$d addresses. Not saved: %3$s.', 'helloadmin-guard' ), $feature->title(), Feature::MAX_EMAILS, implode( ', ', $split['over'] ) ),
					'warning'
				);
			}
		}
	}

	/**
	 * Applies the settings about to be saved (Settings_Apply): server rules written and checked, settings that could
	 * not be applied turned off, messages shown on the next page. WordPress then saves what this returns, once.
	 *
	 * @param array<string, mixed> $clean Sanitized option value.
	 * @return array<string, mixed>
	 */
	private function apply_htaccess( array $clean ) {
		if ( null === $this->applier ) {
			// One instance per request: WordPress may run the sanitize callback twice on the first save, and the
			// second identical call gets the first result instead of writing the file again.
			$this->applier = new Settings_Apply( $this->features );
		}
		$result = $this->applier->apply( $clean, array( 'source' => 'admin' ) );
		if ( ! $result['skipped_duplicate'] && function_exists( 'add_settings_error' ) ) {
			foreach ( $result['messages'] as $message ) {
				add_settings_error( Settings::OPTION, 'helloadmin_guard_htaccess', $message['text'], in_array( $message['type'], array( 'error', 'warning', 'info', 'success' ), true ) ? $message['type'] : 'warning' );
			}
			// The custom login URL is on and another plugin moves the login page too: say it right after the save, not
			// only on the card (the admin may be locked out at the other plugin's address).
			if ( ! empty( $result['settings']['enabled']['login_url'] ) && isset( $this->features['login_url'] ) ) {
				foreach ( $this->features['login_url']->warnings() as $warning ) {
					add_settings_error( Settings::OPTION, 'helloadmin_guard_login_movers', wp_strip_all_tags( $warning ), 'warning' );
				}
			}
		}
		return $result['settings'];
	}

	/**
	 * Applies the settings of a save (created on the first save of the request).
	 *
	 * @var Settings_Apply|null
	 */
	private $applier = null;

	/**
	 * What sanitize() returned last in this request.
	 *
	 * @var array<string, mixed>|null
	 */
	private $sanitized = null;

	/**
	 * Place of the card being rendered in the list (CSS order when the columns dissolve into one grid).
	 *
	 * @var int
	 */
	private $card_order = 0;

	/**
	 * Menu number colour on every admin page; the page CSS and JS on this page only.
	 *
	 * @param string $hook_suffix Current admin page.
	 * @return void
	 */
	public function enqueue( $hook_suffix ) {
		// The open gaps number in the menu stays red in every admin color scheme, also on the plugin's own page.
		wp_add_inline_style( 'admin-menu', '#adminmenu #toplevel_page_' . self::SLUG . ' .awaiting-mod{background:#ff4e42;color:#fff}#adminmenu #toplevel_page_' . self::SLUG . ' .awaiting-mod.hag-paused-mark{background:#ffa400;color:#1d2327}#adminmenu .hag-paused-mark .hag-bars{display:inline-block;width:8px;height:8px;border-left:3px solid currentColor;border-right:3px solid currentColor;box-sizing:border-box;vertical-align:-.5px}.hag-paused-notice{display:flex;align-items:center;gap:12px;flex-wrap:wrap}.hag-paused-notice .hag-inline-form{margin:6px 0}' );
		// Menu icon on every admin page: head with the score dot, or a pause sign.
		wp_add_inline_style( 'admin-menu', '#adminmenu #toplevel_page_' . self::SLUG . ' .wp-menu-image{background:url("data:image/svg+xml;base64,' . base64_encode( $this->menu_svg() ) . '") no-repeat center;background-size:20px 20px}' . $this->menu_dot_css() ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- data URI for the menu icon.
		if ( ! in_array( $hook_suffix, array( 'toplevel_page_' . self::SLUG ), true ) ) {
			return;
		}
		// The file time joins the version: an edited file is not served from the browser cache.
		$css = HELLOADMIN_GUARD_VERSION . '.' . (int) filemtime( HELLOADMIN_GUARD_DIR . 'assets/css/admin.css' );
		$js  = HELLOADMIN_GUARD_VERSION . '.' . (int) filemtime( HELLOADMIN_GUARD_DIR . 'assets/js/admin.js' );
		wp_enqueue_style( 'helloadmin-guard-admin', HELLOADMIN_GUARD_URL . 'assets/css/admin.css', array(), $css );
		wp_enqueue_script( 'helloadmin-guard-admin', HELLOADMIN_GUARD_URL . 'assets/js/admin.js', array(), $js, array( 'in_footer' => true ) );
		wp_localize_script( 'helloadmin-guard-admin', 'helloadminGuard', array_merge( Welcome::script_data(), Status::script_data(), User_Names::script_data(), Card_View::script_data(), Features\Checksums::script_data(), Features\Risky_Logins::script_data() ) );
	}

	/**
	 * Adds a Settings link on the Plugins screen.
	 *
	 * @param string[] $links Existing links.
	 * @return string[]
	 */
	public function action_links( $links ) {
		$url = $this->page_url();
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'helloadmin-guard' ) . '</a>' );
		return $links;
	}

	/**
	 * "Settings saved" and the server rule messages after a save. WordPress shows them by itself only on pages under
	 * Settings, not on pages with their own menu item.
	 *
	 * @return void
	 */
	private function render_notices() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only shows a message, set by options.php after a checked save.
		if ( empty( $_GET['settings-updated'] ) ) {
			return;
		}
		$notices = get_settings_errors( Settings::OPTION );
		if ( ! $notices ) {
			$notices = array(
				array(
					'message' => __( 'Settings saved.', 'helloadmin-guard' ),
					'type'    => 'success',
				),
			);
		}
		// The plugin head and its name in bold go in front, the message itself in plain text, so our message stands
		// out among the notices other plugins put on every admin page.
		$icon = sprintf(
			'<img class="hag-notice-icon" src="%s" width="20" height="20" alt="">',
			esc_url( add_query_arg( 'ver', (string) filemtime( HELLOADMIN_GUARD_DIR . 'assets/img/icon.svg' ), HELLOADMIN_GUARD_URL . 'assets/img/icon.svg' ) )
		);
		foreach ( $notices as $notice ) {
			wp_admin_notice(
				$icon . '<span><strong>' . esc_html__( 'HelloAdmin Guard', 'helloadmin-guard' ) . ':</strong> ' . esc_html( $notice['message'] ) . '</span>',
				array(
					'type'               => 'updated' === $notice['type'] ? 'success' : $notice['type'],
					'dismissible'        => true,
					'additional_classes' => array( 'hag-notice' ),
				)
			);
		}
	}

	/**
	 * Renders the page.
	 *
	 * @return void
	 */
	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$tab = $this->current_tab();
		$nav = self::nav_of( $tab );
		echo '<div class="wrap hag hag2 hag-tab-' . esc_attr( $tab ) . ( Pause::active() ? ' hag-is-paused' : '' ) . '">';
		// Notices (other plugins' and ours) go above the plugin header: WordPress moves them after this line.
		echo '<hr class="wp-header-end">';
		$this->render_notices();
		printf(
			'<div class="hag2-top"><h1 class="hag-heading"><img class="hag-logo" src="%1$s" width="32" height="32" alt="">%2$s <span class="hag2-ver">%3$s</span></h1>',
			esc_url( add_query_arg( 'ver', (string) filemtime( HELLOADMIN_GUARD_DIR . 'assets/img/icon.svg' ), HELLOADMIN_GUARD_URL . 'assets/img/icon.svg' ) ),
			esc_html__( 'HelloAdmin Guard', 'helloadmin-guard' ),
			esc_html( HELLOADMIN_GUARD_VERSION )
		);
		// Modern / Classic belongs to the Status tab only; in the header it leaves the first card in line with the menu.
		if ( 'status' === $tab ) {
			Status_Tab::header_switch();
		}
		printf(
			'<a class="hag2-pause" href="%1$s">%2$s %3$s</a></div>',
			esc_url( self::url( 'pause' ) ),
			Icons::svg( 'pause-circle', 15, '#ff4e42' ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG.
			esc_html__( 'Something broke? Pause the plugin', 'helloadmin-guard' )
		);

		echo '<div class="hag2-lay"><nav class="hag2-nav" aria-label="' . esc_attr__( 'HelloAdmin Guard sections', 'helloadmin-guard' ) . '">';
		foreach ( $this->tabs() as $slug => $item ) {
			if ( null === $item ) {
				echo '<hr>';
				continue;
			}
			$active = $slug === $nav;
			$fixed  = array(
				'emergency' => '#ff4e42',
				'tips'      => '#ffa400',
				'info'      => '#1a73e8',
			);
			$color  = isset( $fixed[ $slug ] ) ? $fixed[ $slug ] : '#50575e';
			if ( 'status' === $slug ) {
				$band  = Score::band( ( new Score( $this->status, $this->features ) )->total() );
				$color = Status_Tab::COLORS[ $band ][0];
			}
			printf(
				'<a href="%1$s" class="%2$s"%3$s>%4$s<span>%5$s</span></a>',
				esc_url( self::url( $slug ) ),
				$active ? 'hag2-act' : '',
				$active ? ' aria-current="page"' : '',
				Icons::svg( $item[1], 18, $active && ! in_array( $slug, array( 'status', 'emergency', 'tips', 'info' ), true ) ? '#1a73e8' : $color ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG.
				esc_html( $item[0] )
			);
		}
		echo '</nav><div class="hag2-cont">';
		if ( 'about' === $tab ) {
			Welcome::render( $tab );
		}

		if ( 'status' === $tab ) {
			// No check results (first visit, update, a day has passed): the line starts the check and the page reloads. Without
			// it the score stays too low, as gaps closed by others are not known yet.
			if ( null === Status::cached() ) {
				$this->render_check_line();
			}
			$this->tab->render();
		} elseif ( 'about' === $tab ) {
			$this->render_about();
		} elseif ( 'emergency' === $tab ) {
			Emergency::render();
		} elseif ( 'tips' === $tab ) {
			Tips::render();
		} elseif ( 'transfer' === $tab ) {
			Transfer::render_block();
		} elseif ( 'notifications' === $tab ) {
			Notify::render();
		} elseif ( 'pause' === $tab ) {
			Pause::render_block();
		} elseif ( 'monitoring' === $nav ) {
			$this->render_monitoring( $tab );
		} else {
			$this->render_info_tab( 'info' === $tab ? 'general' : $tab );
		}
		echo '</div></div></div>';
	}

	/**
	 * Info tab: every setting in one form, by group. Each group has its score ring and folds; each card folds to one
	 * line in the short views. Search, the group list and the state filters work in the browser (admin.js).
	 *
	 * @param string $sub Old slug (general, advanced): opens the same page.
	 * @return void
	 */
	private function render_info_tab( $sub ) {
		unset( $sub );
		$score  = new Score( $this->status, $this->features );
		$groups = Score::groups();
		$counts = array(
			'off'  => 0,
			'skip' => 0,
			'on'   => 0,
		);
		$states = array();
		foreach ( array_keys( $this->features ) as $id ) {
			$state         = $this->status->of( $id );
			$states[ $id ] = 'on' === $state ? 'on' : ( in_array( $state, array( 'skipped', 'covered', 'off' ), true ) ? 'skip' : 'off' );
			++$counts[ $states[ $id ] ];
		}

		echo '<div class="hag2-card hag2-tool">';
		printf(
			'<label class="hag2-search">%1$s<input type="search" id="hag2-search" placeholder="%2$s" aria-label="%2$s"></label>',
			Icons::svg( 'search', 15, '#8c8f94' ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG.
			esc_attr__( 'Find a setting…', 'helloadmin-guard' )
		);
		echo '<select id="hag2-group" aria-label="' . esc_attr__( 'Group', 'helloadmin-guard' ) . '"><option value="">' . esc_html__( 'All groups', 'helloadmin-guard' ) . '</option>';
		foreach ( $groups as $key => $group ) {
			printf( '<option value="%s">%s</option>', esc_attr( $key ), esc_html( $group[0] ) );
		}
		echo '</select>';
		$chips = array(
			''     => array( __( 'All', 'helloadmin-guard' ), array_sum( $counts ) ),
			'off'  => array( __( 'Not protected', 'helloadmin-guard' ), $counts['off'] ),
			'skip' => array( __( 'Skipped', 'helloadmin-guard' ), $counts['skip'] ),
			'on'   => array( __( 'Closed', 'helloadmin-guard' ), $counts['on'] ),
		);
		foreach ( $chips as $key => $chip ) {
			printf(
				'<button type="button" class="hag2-f%1$s" data-state="%2$s" aria-pressed="%3$s">%4$s%5$s <span>%6$d</span></button>',
				'' === $key ? ' hag2-f-on' : '',
				esc_attr( $key ),
				'' === $key ? 'true' : 'false',
				'' === $key ? '' : Status_Tab::shape( $key ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG.
				esc_html( $chip[0] ),
				(int) $chip[1]
			);
		}
		Card_View::render_switch();
		echo '</div>';

		$this->render_server_note();
		$this->render_check_line();

		echo '<form method="post" action="options.php" class="hag2-info-form">';
		settings_fields( self::GROUP );
		printf( '<input type="hidden" name="%s[tab]" value="all">', esc_attr( Settings::OPTION ) );
		foreach ( $groups as $key => $group ) {
			// Settings that also show in a second group stay in their first one: a card is in the form only once.
			$ids = array_filter(
				$score->ids( $key ),
				static function ( $id ) use ( $key ) {
					return Score::group_of( $id ) === $key;
				}
			);
			if ( ! $ids ) {
				continue;
			}
			printf(
				'<details class="hag2-grp" id="hag-group-%1$s" data-group="%1$s" open><summary>%2$s<h3>%3$s</h3><span class="hag2-sub-t">%4$s</span><span class="hag2-cnt">%5$s</span></summary>',
				esc_attr( $key ),
				$score->counted( $key ) ? Status_Tab::ring( $score->of_group( $key ), 36, 2.5, 12 ) : Status_Tab::ring_empty( 36, 2.5, 12 ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG built from numbers.
				esc_html( $group[0] ),
				esc_html( $group[1] ),
				/* translators: %d: number of settings in the group. */
				esc_html( sprintf( _n( '%d setting', '%d settings', count( $ids ), 'helloadmin-guard' ), count( $ids ) ) )
			);
			printf( '<div class="hag-cards hag2-one hag-view-%s"><div class="hag-col">', esc_attr( Card_View::current() ) );
			foreach ( array_values( $ids ) as $i => $id ) {
				$feature          = $this->features[ $id ];
				$this->card_order = $i;
				printf(
					'<div class="hag2-item" data-state="%s" data-text="%s">',
					esc_attr( $states[ $id ] ),
					esc_attr( function_exists( 'mb_strtolower' ) ? mb_strtolower( $feature->title() . ' ' . wp_strip_all_tags( $feature->what() ) ) : strtolower( $feature->title() ) )
				);
				$this->render_card( $feature );
				echo '</div>';
			}
			echo '</div></div></details>';
		}
		echo '<p class="hag2-nothing" hidden>' . esc_html__( 'Nothing found. Try another word or show all settings.', 'helloadmin-guard' ) . '</p>';
		printf(
			'<p class="hag-pref"><label><input type="checkbox" name="%s[prefs][menu_count]" value="1"%s> %s</label></p>',
			esc_attr( Settings::OPTION ),
			checked( $this->settings->menu_count(), true, false ),
			esc_html__( 'Show the number of open gaps next to HeAd Guard in the admin menu', 'helloadmin-guard' )
		);
		submit_button();
		echo '</form>';
	}

	/**
	 * Monitoring tab: outside servers and the file check, while their settings are on.
	 *
	 * @param string $tab monitoring, outgoing or checksums.
	 * @return void
	 */
	private function render_monitoring( $tab ) {
		$subs = array();
		if ( $this->settings->is_enabled( 'outgoing' ) ) {
			$subs['outgoing'] = __( 'Outgoing requests', 'helloadmin-guard' );
		}
		if ( $this->settings->is_enabled( 'checksums' ) && isset( $this->features['checksums'] ) ) {
			$subs['checksums'] = __( 'File check', 'helloadmin-guard' );
		}
		if ( 'monitoring' === $tab || ! $subs ) {
			( new Monitor( $this->settings, $this->features ) )->render();
			return;
		}
		$tab = isset( $subs[ $tab ] ) ? $tab : (string) array_key_first( $subs );
		echo '<nav class="nav-tab-wrapper hag2-sub">';
		printf( '<a href="%s" class="nav-tab">%s</a>', esc_url( self::url( 'monitoring' ) ), esc_html__( 'All monitors', 'helloadmin-guard' ) );
		foreach ( $subs as $slug => $label ) {
			printf( '<a href="%s" class="nav-tab%s">%s</a>', esc_url( self::url( $slug ) ), $slug === $tab ? ' nav-tab-active' : '', esc_html( $label ) );
		}
		echo '</nav>';
		if ( 'outgoing' === $tab ) {
			Features\Outgoing_Table::render_tab();
		} elseif ( $this->features['checksums'] instanceof Features\Checksums ) {
			Features\Checksums_Table::render_tab( $this->features['checksums'] );
		}
	}

	/**
	 * Renders one feature: toggle, explanation, extra fields.
	 *
	 * @param Feature $feature Feature to render.
	 * @return void
	 */
	private function render_card( Feature $feature ) {
		$id   = $feature->id();
		$name = Settings::OPTION . '[enabled][' . $id . ']';
		$html = 'hag-' . str_replace( '_', '-', $id );

		// Server rules can be switched on only where the plugin can write them; elsewhere the card shows them to copy.
		$manual = $feature instanceof Htaccess_Feature && ( 'apache' !== Htaccess::server() || ! Htaccess::writable() );

		printf( '<div class="hag-card" id="%s" style="order: %d"><div class="hag-head">', esc_attr( $html . '-card' ), (int) $this->card_order );
		// A disabled box sends nothing. On Apache with a read-only .htaccess, a setting whose rules are in the file
		// keeps its value, so saving the tab unchanged does not try to remove rules it cannot remove. On other
		// servers the rules do nothing, so the setting goes off.
		if ( $manual && 'apache' === Htaccess::server() && $this->settings->is_enabled( $id ) ) {
			printf( '<input type="hidden" name="%s" value="1">', esc_attr( $name ) );
		}
		printf(
			'<label class="hag-toggle" for="%1$s"><input type="checkbox" role="switch" id="%1$s" name="%2$s" value="1" %3$s%5$s><span class="hag-switch" aria-hidden="true"></span><span class="hag-title">%4$s</span></label>',
			esc_attr( $html ),
			esc_attr( $name ),
			checked( $this->settings->is_enabled( $id ), true, false ),
			esc_html( $feature->title() ),
			$manual ? ' disabled' : ''
		);
		list( $class, $chip, $note ) = $this->status_parts( $feature );
		printf( '<span class="hag-chip hag-chip-%s">%s</span></div>', esc_attr( $class ), esc_html( $chip ) );
		if ( '' !== $note ) {
			printf( '<p class="hag-note">%s</p>', esc_html( $note ) );
		}
		$feature->render_head();
		$warnings = $feature->warnings();
		foreach ( array_values( $warnings ) as $n => $warning ) {
			// Warnings may put names in bold, commands in code and break lines; any other markup is removed. A closed
			// card shows the first WARNINGS_SHOWN, "Details" opens the rest.
			printf(
				'<p class="hag-warning%s">%s</p>',
				$n >= self::WARNINGS_SHOWN ? ' hag-warning-rest' : '',
				wp_kses(
					$warning,
					array(
						'strong' => array(),
						'code'   => array(),
						'br'     => array(),
					)
				)
			);
		}
		if ( count( $warnings ) > self::WARNINGS_SHOWN ) {
			$rest = count( $warnings ) - self::WARNINGS_SHOWN;
			/* translators: %d: number of warnings not shown on the closed card. */
			printf( '<p class="hag-warning-count">%s</p>', esc_html( sprintf( _n( 'And %d more warning: open Details.', 'And %d more warnings: open Details.', $rest, 'helloadmin-guard' ), $rest ) ) );
		}
		// The short view shows the first sentence of the description; the full one stays in the texts below.
		printf( '<p class="hag-lead">%s</p>', esc_html( self::lead( $feature->what() ) ) );
		// Everything else is the body: always in the page (fields are saved in every view), hidden by the view.
		printf( '<div class="hag-body" id="%s">', esc_attr( $html . '-body' ) );
		$feature->render_extra();

		// "Learn more" closes the last text of the card: the last field hint, or "How to undo".
		$more = '';
		if ( $feature->learn_more() ) {
			$more = sprintf(
				' <a class="hag-more" href="%s" target="_blank" rel="noopener">%s</a>',
				esc_url( $feature->learn_more() ),
				esc_html__( 'Learn more', 'helloadmin-guard' )
			);
		}
		$fields    = $feature->fields();
		$last_hint = '';
		foreach ( $fields as $field => $args ) {
			// Hints of checkboxes are short notes next to them; "Learn more" never goes there, nor to a field that
			// hides with show_when (the link would hide with it).
			if ( ! empty( $args['description'] ) && ( ! isset( $args['type'] ) || 'checkbox' !== $args['type'] ) && empty( $args['show_when'] ) ) {
				$last_hint = $field;
			}
		}

		echo '<dl class="hag-explain">';
		printf( '<dt>%s</dt><dd>%s</dd>', esc_html__( 'Description', 'helloadmin-guard' ), esc_html( $feature->what() ) );
		printf( '<dt>%s</dt><dd>%s</dd>', esc_html__( 'Downsides', 'helloadmin-guard' ), esc_html( $feature->may_break() ) );
		printf(
			'<dt>%s</dt><dd>%s%s</dd>',
			esc_html__( 'How to undo', 'helloadmin-guard' ),
			esc_html( $feature->undo() ),
			'' === $last_hint ? $more : '' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts above.
		);

		$in_group = false;
		foreach ( $fields as $field => $args ) {
			$field_id = $html . '-' . str_replace( '_', '-', $field );
			$has_hint = ! empty( $args['description'] );
			// 'show_when' => array( radio field => value ): the field shows only while that option is chosen (admin.js).
			// Without JavaScript it stays visible.
			$when = '';
			if ( ! empty( $args['show_when'] ) && is_array( $args['show_when'] ) ) {
				$when = sprintf(
					' data-hag-when-name="%s" data-hag-when-value="%s"',
					esc_attr( Settings::OPTION . '[fields][' . $id . '][' . (string) key( $args['show_when'] ) . ']' ),
					esc_attr( (string) current( $args['show_when'] ) )
				);
			}
			if ( isset( $args['type'] ) && 'info' === $args['type'] ) {
				$in_group = false;
				$this->render_info( $args, $field_id, $when );
				continue;
			}
			if ( isset( $args['type'] ) && 'checkbox' === $args['type'] ) {
				if ( ! empty( $args['group'] ) ) {
					$in_group = true;
					$this->render_checkbox_group( $feature, $field, $html );
				} elseif ( ! $in_group ) {
					// A box of its own (no group before it): one row across the card, the box with its label in bold and
					// the hint under it.
					printf(
						'<dd class="hag-wide"%6$s><p class="hag-check-field"><input type="hidden" name="%2$s" value="0"><label for="%1$s"><input type="checkbox" id="%1$s" name="%2$s" value="1"%3$s%4$s> <strong>%5$s</strong></label></p>%7$s</dd>',
						esc_attr( $field_id ),
						esc_attr( Settings::OPTION . '[fields][' . $id . '][' . $field . ']' ),
						checked( '1' === $this->settings->field( $id, $field, $args['default'] ), true, false ),
						$has_hint ? ' aria-describedby="' . esc_attr( $field_id . '-help' ) . '"' : '',
						esc_html( $args['label'] ),
						$when, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- attributes escaped above.
						$has_hint ? '<p class="description" id="' . esc_attr( $field_id . '-help' ) . '">' . esc_html( (string) $args['description'] ) . '</p>' : ''
					); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped parts.
				}
				continue;
			}
			$in_group = false;
			if ( isset( $args['type'] ) && 'radio' === $args['type'] && ! empty( $args['options'] ) && is_array( $args['options'] ) ) {
				$current = $this->settings->field( $id, $field, $args['default'] );
				printf(
					'<dt class="hag-field-label" id="%1$s-label"%4$s>%2$s</dt><dd%4$s><fieldset class="hag-radios" aria-labelledby="%1$s-label"%3$s>',
					esc_attr( $field_id ),
					esc_html( $args['label'] ),
					$has_hint ? ' aria-describedby="' . esc_attr( $field_id . '-help' ) . '"' : '',
					$when // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- attributes escaped above.
				);
				foreach ( $args['options'] as $value => $label ) {
					printf(
						'<label class="hag-radio"><input type="radio" name="%s" value="%s"%s> %s</label><br>',
						esc_attr( Settings::OPTION . '[fields][' . $id . '][' . $field . ']' ),
						esc_attr( (string) $value ),
						checked( $current, (string) $value, false ),
						esc_html( (string) $label )
					);
				}
				echo '</fieldset>';
				if ( $has_hint ) {
					printf(
						'<p class="description" id="%s">%s%s</p>',
						esc_attr( $field_id . '-help' ),
						esc_html( $args['description'] ),
						$field === $last_hint ? $more : '' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts above.
					);
				}
				echo '</dd>';
				continue;
			}
			printf(
				'<dt class="hag-field-label"%6$s><label for="%1$s">%2$s</label></dt><dd%6$s><input type="text" class="hag-input" id="%1$s" name="%3$s" value="%4$s"%5$s>',
				esc_attr( $field_id ),
				esc_html( $args['label'] ),
				esc_attr( Settings::OPTION . '[fields][' . $id . '][' . $field . ']' ),
				esc_attr( $this->settings->field( $id, $field, $args['default'] ) ),
				$has_hint ? ' aria-describedby="' . esc_attr( $field_id . '-help' ) . '"' : '',
				$when // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- attributes escaped above.
			);
			if ( $has_hint && is_array( $args['description'] ) ) {
				// A list of lines, each its own paragraph; a line given as array( label, text ) starts with the label
				// in bold (the same as group_hint); **word** inside a line is bold too.
				printf( '<div class="hag-help" id="%s">', esc_attr( $field_id . '-help' ) );
				$lines = array_values( $args['description'] );
				// 'description_more' => N: only the first N lines show, a "Details" button at the end of line N opens
				// the rest (like the cards). Without JavaScript everything shows and the button is hidden.
				$shown = isset( $args['description_more'] ) ? max( 1, (int) $args['description_more'] ) : 0;
				foreach ( $lines as $n => $line ) {
					$tail = $field === $last_hint && count( $lines ) - 1 === $n ? $more : '';
					if ( $shown && $shown === $n ) {
						printf( '<div class="hag-help-more" id="%s">', esc_attr( $field_id . '-more' ) );
					}
					if ( $shown && $shown - 1 === $n && count( $lines ) > $shown ) {
						$tail .= sprintf(
							' <button type="button" class="button-link hag-help-toggle hide-if-no-js" aria-expanded="false" aria-controls="%s">%s</button>',
							esc_attr( $field_id . '-more' ),
							esc_html__( 'Details', 'helloadmin-guard' )
						);
					}
					if ( is_array( $line ) && 2 === count( $line ) ) {
						printf( '<p class="description"><strong>%s</strong> %s%s</p>', esc_html( (string) reset( $line ) ), esc_html( (string) end( $line ) ), $tail ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $tail built from escaped parts above.
					} else {
						// **word** inside a line is shown in bold (after escaping, so no other markup gets through).
						$text = (string) preg_replace( '/\*\*(.+?)\*\*/u', '<strong>$1</strong>', esc_html( is_scalar( $line ) ? (string) $line : '' ) );
						printf( '<p class="description">%s%s</p>', $text, $tail ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above, only <strong> added; $tail built from escaped parts.
					}
				}
				if ( $shown && count( $lines ) > $shown ) {
					echo '</div>';
				}
				echo '</div>';
			} elseif ( $has_hint ) {
				printf(
					'<p class="description" id="%s">%s%s</p>',
					esc_attr( $field_id . '-help' ),
					esc_html( $args['description'] ),
					$field === $last_hint ? $more : '' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts above.
				);
			}
			echo '</dd>';
		}
		echo '</dl>';
		echo '<div class="hag-foot">';
		if ( ! $this->settings->is_enabled( $id ) ) {
			printf(
				'<p class="hag-skip"><label><input type="checkbox" name="%s" value="1"%s> %s</label></p>',
				esc_attr( Settings::OPTION . '[skip][' . $id . ']' ),
				checked( $this->settings->is_skipped( $id ), true, false ),
				esc_html__( 'I do not need this on this site (it stops counting as an open gap)', 'helloadmin-guard' )
			);
		}
		if ( $feature->apache_rules() ) {
			$this->render_rules( $feature, $manual );
		}
		echo '</div></div>';
		printf(
			'<button type="button" class="button-link hag-toggle-body hide-if-no-js" aria-expanded="false" aria-controls="%s">%s</button>',
			esc_attr( $html . '-body' ),
			esc_html__( 'Details', 'helloadmin-guard' )
		);
		echo '</div>';
	}

	/**
	 * First sentence of a text, for the short view.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function lead( $text ) {
		return preg_match( '/^(.+?[.!?])(\s|$)/us', $text, $m ) ? $m[1] : $text;
	}

	/**
	 * A field that only shows text: the label on the left, hint lines and a numbered list on the right.
	 * 'rows' => list of array( 'strong' => name in bold, 'label' => text in brackets after it, 'note' => short note
	 * after the row, 'more' => true for another row of the name above: it goes into the same list item).
	 * 'empty' => line shown when there are no rows. 'rows_more' => N: only the first N list items show; a "Full list"
	 * link under the list opens the rest. The link is printed only when something is hidden.
	 * A row may also have 'note_class' (CSS class of the note, red 'hag-closes' by default), 'action' => array(
	 * 'route' => route, 'target' => name of a text field): a "Keep open" button that adds the route to that field
	 * (admin.js), and 'done' => short text shown instead of the button. 'links' => list of array( 'url', 'text',
	 * 'confirm' ): links on the line under the list, asking 'confirm' first.
	 *
	 * @param array<string, mixed> $args     Field arguments.
	 * @param string               $field_id HTML id of the field.
	 * @param string               $when     Escaped show_when attributes, or ''.
	 * @return void
	 */
	private function render_info( array $args, $field_id, $when ) {
		printf(
			'<dt class="hag-field-label" id="%1$s-label"%3$s>%2$s</dt><dd%3$s><div class="hag-info" role="group" aria-labelledby="%1$s-label">',
			esc_attr( $field_id ),
			esc_html( (string) $args['label'] ),
			$when // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- attributes escaped by the caller.
		);
		foreach ( ! empty( $args['group_hint'] ) ? (array) $args['group_hint'] : array() as $line ) {
			if ( is_array( $line ) && 2 === count( $line ) ) {
				printf( '<p class="description"><strong>%s</strong> %s</p>', esc_html( (string) reset( $line ) ), esc_html( (string) end( $line ) ) );
			} else {
				printf( '<p class="description">%s</p>', esc_html( is_scalar( $line ) ? (string) $line : '' ) );
			}
		}
		// One list item per name: the rows marked 'more' join the item above. Each row has the markup of a checkbox
		// row without the box (name line, the note on the line under it), so both lists look the same.
		$items = array();
		foreach ( ! empty( $args['rows'] ) ? (array) $args['rows'] : array() as $row ) {
			$row   = (array) $row;
			$label = esc_html( isset( $row['label'] ) ? (string) $row['label'] : '' );
			if ( ! empty( $row['strong'] ) ) {
				$label = '<strong>' . esc_html( (string) $row['strong'] ) . '</strong> (' . $label . ')';
			}
			$more = ! empty( $row['more'] ) && $items;
			$tail = '';
			if ( ! empty( $row['action']['route'] ) && ! empty( $row['action']['target'] ) ) {
				$tail = sprintf(
					' <button type="button" class="button-link hag-keep-open" data-hag-route="%1$s" data-hag-target="%2$s" data-hag-added="%3$s">%4$s</button>',
					esc_attr( (string) $row['action']['route'] ),
					esc_attr( (string) $row['action']['target'] ),
					/* translators: %s: a route, for example /fluentform/v1/submit. */
					esc_attr( sprintf( __( '%s is added to "Open for visitors": save the changes', 'helloadmin-guard' ), (string) $row['action']['route'] ) ),
					esc_html__( 'Keep open', 'helloadmin-guard' )
				);
			} elseif ( ! empty( $row['done'] ) ) {
				$tail = ' <span class="hag-log-done">' . esc_html( (string) $row['done'] ) . '</span>';
			}
			$line = sprintf(
				'<p class="%s"><span class="hag-info-name">%s%s</span>%s</p>',
				$more ? 'hag-check-field hag-check-more' : 'hag-check-field',
				$label,
				$tail,
				! empty( $row['note'] ) ? ' <span class="' . esc_attr( ! empty( $row['note_class'] ) ? (string) $row['note_class'] : 'hag-closes' ) . '">' . esc_html( (string) $row['note'] ) . '</span>' : ''
			);
			if ( $more ) {
				$items[ count( $items ) - 1 ] .= $line;
			} else {
				$items[] = $line;
			}
		}
		if ( ! $items ) {
			if ( ! empty( $args['empty'] ) ) {
				printf( '<p class="description">%s</p>', esc_html( (string) $args['empty'] ) );
			}
			echo '</div></dd>';
			return;
		}
		$shown = isset( $args['rows_more'] ) ? max( 1, (int) $args['rows_more'] ) : count( $items );
		$parts = array( array_slice( $items, 0, $shown ), array_slice( $items, $shown ) );
		echo '<ol class="hag-info-list">';
		foreach ( $parts[0] as $item ) {
			echo '<li>' . $item . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts above.
		}
		echo '</ol>';
		if ( $parts[1] ) {
			// Without JavaScript the rest shows and the link is hidden.
			printf( '<div class="hag-help-more" id="%s"><ol class="hag-info-list" start="%d">', esc_attr( $field_id . '-more' ), (int) $shown + 1 );
			foreach ( $parts[1] as $item ) {
				echo '<li>' . $item . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts above.
			}
			echo '</ol></div>';
		}
		// The line under the list: "Full list" (only when something is hidden) and the links of the field.
		$controls = array();
		if ( $parts[1] ) {
			$controls[] = $this->full_list_button( $field_id . '-more' );
		}
		foreach ( ! empty( $args['links'] ) ? (array) $args['links'] : array() as $link ) {
			$link       = (array) $link;
			$controls[] = sprintf(
				'<a class="hag-confirm" href="%s" data-hag-confirm="%s">%s</a>',
				esc_url( isset( $link['url'] ) ? (string) $link['url'] : '' ),
				esc_attr( isset( $link['confirm'] ) ? (string) $link['confirm'] : '' ),
				esc_html( isset( $link['text'] ) ? (string) $link['text'] : '' )
			);
		}
		if ( $controls ) {
			echo '<p class="hag-info-toggle">' . implode( '<span class="hag-info-sep" aria-hidden="true"> · </span>', $controls ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts above.
		}
		echo '</div></dd>';
	}

	/**
	 * A row of checkboxes that starts at $first and goes on while the fields are checkboxes without their own group:
	 * the 'group' text on the left, the boxes on the right. A hidden "0" goes before each box, so an unticked box is
	 * saved as unticked and not replaced by its default.
	 *
	 * @param Feature $feature Feature.
	 * @param string  $first   Field name with the 'group' text.
	 * @param string  $html    HTML id prefix of the card.
	 * @return void
	 */
	private function render_checkbox_group( Feature $feature, $first, $html ) {
		$id      = $feature->id();
		$fields  = $feature->fields();
		$started = false;
		// 'rows_more' => N on the first field: only the first N names show (rows marked 'more' belong to the name
		// above), a "Full list" link under the group opens the rest. Printed only when something is hidden.
		$fold_at = 0;
		$names   = 0;
		$folded  = false;
		$more_id = $html . '-' . str_replace( '_', '-', $first ) . '-more';
		foreach ( $fields as $field => $args ) {
			if ( $field === $first ) {
				$started = true;
				$fold_at = isset( $args['rows_more'] ) ? max( 1, (int) $args['rows_more'] ) : 0;
				// 'show_when' => array( radio field => value ): the group shows only while that option is chosen (admin.js).
				// Without JavaScript it stays visible.
				$when = '';
				if ( ! empty( $args['show_when'] ) && is_array( $args['show_when'] ) ) {
					$when = sprintf(
						' data-hag-when-name="%s" data-hag-when-value="%s"',
						esc_attr( Settings::OPTION . '[fields][' . $id . '][' . (string) key( $args['show_when'] ) . ']' ),
						esc_attr( (string) current( $args['show_when'] ) )
					);
				}
				// 'show_when_on' => true: the group shows only while the main switch of the card is on (admin.js).
				if ( ! empty( $args['show_when_on'] ) ) {
					$when .= sprintf( ' data-hag-when-on="%s"', esc_attr( Settings::OPTION . '[enabled][' . $id . ']' ) );
				}
				printf(
					'<dt class="hag-field-label" id="%1$s-label"%3$s>%2$s</dt><dd%3$s><fieldset class="hag-checks" aria-labelledby="%1$s-label">',
					esc_attr( $html . '-' . str_replace( '_', '-', $field ) ),
					esc_html( $args['group'] ),
					$when // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- attributes escaped above.
				);
				// A hint can be one text or a list of lines, each on its own line. A line given as array( label, text )
				// starts with the label in bold.
				foreach ( ! empty( $args['group_hint'] ) ? (array) $args['group_hint'] : array() as $line ) {
					if ( is_array( $line ) && 2 === count( $line ) ) {
						printf( '<p class="description"><strong>%s</strong> %s</p>', esc_html( (string) reset( $line ) ), esc_html( (string) end( $line ) ) );
					} else {
						printf( '<p class="description">%s</p>', esc_html( is_scalar( $line ) ? (string) $line : '' ) );
					}
				}
			} elseif ( ! $started ) {
				continue;
			} elseif ( ! isset( $args['type'] ) || 'checkbox' !== $args['type'] || ! empty( $args['group'] ) ) {
				break;
			}
			if ( empty( $args['more'] ) ) {
				++$names;
				if ( $fold_at && $names === $fold_at + 1 ) {
					$folded = true;
					printf( '<div class="hag-help-more" id="%s">', esc_attr( $more_id ) );
				}
			}
			$name     = Settings::OPTION . '[fields][' . $id . '][' . $field . ']';
			$field_id = $html . '-' . str_replace( '_', '-', $field );
			$has_hint = ! empty( $args['description'] );
			$is_on    = '1' === $this->settings->field( $id, $field, $args['default'] );
			$label    = esc_html( $args['label'] );
			if ( ! empty( $args['label_strong'] ) ) {
				$label = '<strong>' . esc_html( (string) $args['label_strong'] ) . '</strong> (' . $label . ')';
			}
			printf(
				'<p class="%6$s"><input type="hidden" name="%1$s" value="0"><label for="%2$s"><input type="checkbox" id="%2$s" name="%1$s" value="1"%3$s%4$s> %5$s</label>',
				esc_attr( $name ),
				esc_attr( $field_id ),
				checked( $is_on, true, false ),
				$has_hint ? ' aria-describedby="' . esc_attr( $field_id . '-help' ) . '"' : '',
				$label, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- both parts escaped above.
				empty( $args['more'] ) ? 'hag-check-field' : 'hag-check-field hag-check-more' // 'more': another namespace of the plugin above.
			);
			if ( $has_hint ) {
				// 'description_checked': the note for the ticked box; admin.js swaps the two notes on a click.
				$swap = '';
				if ( isset( $args['description_checked'] ) ) {
					$swap = sprintf( ' data-hag-on="%s" data-hag-off="%s"', esc_attr( (string) $args['description_checked'] ), esc_attr( (string) $args['description'] ) );
				}
				printf(
					' <span class="hag-found" id="%s"%s>%s</span>',
					esc_attr( $field_id . '-help' ),
					$swap, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- attributes escaped above.
					esc_html( $is_on && isset( $args['description_checked'] ) ? (string) $args['description_checked'] : (string) $args['description'] )
				);
			}
			echo '</p>';
		}
		if ( $folded ) {
			// Without JavaScript the rest shows and the link is hidden.
			echo '</div>';
			$this->print_full_list_link( $more_id );
		}
		echo '</fieldset></dd>';
	}

	/**
	 * The "Full list" / "Collapse the list" link under a folded list (admin.js swaps the texts).
	 *
	 * @param string $target HTML id of the folded part.
	 * @return void
	 */
	private function print_full_list_link( $target ) {
		echo '<p class="hag-info-toggle hide-if-no-js">' . $this->full_list_button( $target ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in full_list_button().
	}

	/**
	 * The "Full list" button itself (hidden without JavaScript, then the whole list shows).
	 *
	 * @param string $target HTML id of the folded part.
	 * @return string
	 */
	private function full_list_button( $target ) {
		return sprintf(
			'<button type="button" class="button-link hag-help-toggle hide-if-no-js" aria-expanded="false" aria-controls="%1$s" data-hag-show="%2$s" data-hag-hide="%3$s">%2$s</button>',
			esc_attr( $target ),
			esc_attr__( 'Full list', 'helloadmin-guard' ),
			esc_attr__( 'Collapse the list', 'helloadmin-guard' )
		);
	}

	/**
	 * One label for the card head, from what the last check found, and an optional line under it.
	 * While the gap is open the label carries the risk; once it is closed the risk no longer matters.
	 *
	 * @param Feature $feature Feature.
	 * @return array{0: string, 1: string, 2: string} CSS class suffix, label, note.
	 */
	private function status_parts( Feature $feature ) {
		$risk  = in_array( $feature->risk(), array( 'high', 'medium', 'low' ), true ) ? $feature->risk() : 'low';
		$risks = array(
			'high'   => __( 'high risk', 'helloadmin-guard' ),
			'medium' => __( 'medium risk', 'helloadmin-guard' ),
			'low'    => __( 'low risk', 'helloadmin-guard' ),
		);
		switch ( $this->status->of( $feature->id() ) ) {
			case 'on':
				return array( 'on', __( 'Closed by this plugin', 'helloadmin-guard' ), '' );
			case 'broken':
				return array( 'broken', __( 'Not working', 'helloadmin-guard' ), __( 'The setting is on, but the last check still found this gap open. Server rules may not work on this server, or another plugin undoes the setting.', 'helloadmin-guard' ) );
			case 'covered':
				$by       = $feature->covered_by();
				$suspects = Status::suspects();
				if ( '' !== $by ) {
					/* translators: %s: what closes the gap, for example "wp-config.php (DISALLOW_FILE_EDIT)". */
					$note = sprintf( __( 'Closed by %s. You can leave this off.', 'helloadmin-guard' ), $by );
				} elseif ( $suspects ) {
					/* translators: %s: names of active security plugins. */
					$note = sprintf( __( 'Probably by %s, the theme or the server settings. You can leave this off.', 'helloadmin-guard' ), implode( ', ', $suspects ) );
				} else {
					$note = __( 'By the theme, the server settings or another plugin. You can leave this off.', 'helloadmin-guard' );
				}
				return array( 'covered', __( 'Already closed', 'helloadmin-guard' ), $note );
			case 'open':
				/* translators: %s: "high risk", "medium risk" or "low risk". */
				return array( 'open-' . $risk, sprintf( __( 'Open, %s', 'helloadmin-guard' ), $risks[ $risk ] ), '' );
			case 'skipped':
				return array( 'skipped', __( 'Not needed', 'helloadmin-guard' ), '' );
			case 'off':
				/* translators: %s: "high risk", "medium risk" or "low risk". */
				return array( 'off', sprintf( __( 'Off, %s', 'helloadmin-guard' ), $risks[ $risk ] ), '' );
			default:
				/* translators: %s: "high risk", "medium risk" or "low risk". */
				$label = null === Status::cached() ? __( 'Not checked yet, %s', 'helloadmin-guard' ) : __( 'Cannot be checked, %s', 'helloadmin-guard' );
				return array( 'unknown', sprintf( $label, $risks[ $risk ] ), '' );
		}
	}

	/**
	 * When the site was last checked, with a button to check again.
	 *
	 * @return void
	 */
	private function render_check_line() {
		$cached = Status::cached();
		if ( null === $cached ) {
			$text = __( 'Checking what your site answers to visitors...', 'helloadmin-guard' );
		} else {
			/* translators: %s: time since the last check, for example "5 minutes". */
			$text = sprintf( __( 'Last check: %s ago.', 'helloadmin-guard' ), human_time_diff( $cached['time'] ) );
		}
		printf(
			'<p class="hag-check"><span class="hag-check-text">%s</span> <button type="button" class="button button-small hag-check-now">%s</button></p>',
			esc_html( $text ),
			esc_html__( 'Check again', 'helloadmin-guard' )
		);
	}

	/**
	 * The exact server rules of a card: folded for Apache (the plugin writes them), open on other servers (copy them).
	 *
	 * @param Feature $feature Feature.
	 * @param bool    $manual  True if the admin has to add the rules by hand.
	 * @return void
	 */
	private function render_rules( Feature $feature, $manual ) {
		// General tab settings work in PHP; their server rules only do the same earlier (and for static files).
		$extra  = ! $feature instanceof Htaccess_Feature;
		$server = Htaccess::server();
		if ( 'nginx' === $server ) {
			$label = $extra ? __( 'Optional: the same for Nginx, to add to the server block', 'helloadmin-guard' ) : __( 'Rules to add to the server block, above the PHP location', 'helloadmin-guard' );
			$lines = $feature->nginx_rules();
		} elseif ( 'apache' === $server ) {
			if ( $extra ) {
				$label = Htaccess::writable() ? __( 'Also added to .htaccess, so the server answers before PHP starts', 'helloadmin-guard' ) : __( 'Optional: the same in .htaccess, to add by hand', 'helloadmin-guard' );
			} else {
				$label = $manual ? __( 'Rules to add to .htaccess by hand', 'helloadmin-guard' ) : __( 'Rules the plugin adds to .htaccess', 'helloadmin-guard' );
			}
			$lines = $feature->apache_rules();
		} else {
			if ( ! $extra ) {
				echo '<p class="description">' . esc_html__( 'This setting needs Apache, LiteSpeed or Nginx.', 'helloadmin-guard' ) . '</p>';
			}
			return;
		}
		if ( ! $lines ) {
			return;
		}
		printf(
			'<details class="hag-rules"%s><summary>%s</summary><pre><code>%s</code></pre></details>',
			$manual && ! $extra ? ' open' : '',
			esc_html( $label ),
			esc_html( implode( "\n", $lines ) )
		);
	}

	/**
	 * Server type and .htaccess state above the settings on the Info tab.
	 *
	 * @return void
	 */
	private function render_server_note() {
		$server = Htaccess::server();
		if ( 'apache' === $server && Htaccess::writable() ) {
			$text = __( 'Some settings on this tab write rules into the .htaccess file in the site root. Before every change the plugin keeps a copy of the file and then opens your home page; if the page answers with a server error, the old file is put back.', 'helloadmin-guard' );
		} elseif ( 'apache' === $server ) {
			$text = __( 'WordPress cannot write the .htaccess file on this site, so the rules below cannot be switched on here. Copy them into .htaccess by hand, or ask your host to make the file writable.', 'helloadmin-guard' );
		} elseif ( 'nginx' === $server ) {
			$text = __( 'This site runs on Nginx, which does not read .htaccess files. Copy the rules from each card into the server block of your site, or send them to your host.', 'helloadmin-guard' );
		} else {
			$text = __( 'The server rules below need Apache, LiteSpeed or Nginx.', 'helloadmin-guard' );
		}
		echo '<p class="hag-intro">' . esc_html( $text ) . '</p>';
	}

	/**
	 * Renders the About tab.
	 *
	 * @return void
	 */
	private function render_about() {
		printf(
			'<div class="hag2-card hag2-about-hero"><img src="%1$s" width="84" height="84" alt=""><div><h2>%2$s</h2><p>%3$s</p><p class="hag2-quote">%4$s</p><p class="hag2-facts-row"><span>%5$s</span><span>%6$s</span><span>%7$s</span><span>GPL</span></p></div></div>',
			esc_url( add_query_arg( 'ver', (string) filemtime( HELLOADMIN_GUARD_DIR . 'assets/img/icon.svg' ), HELLOADMIN_GUARD_URL . 'assets/img/icon.svg' ) ),
			esc_html__( 'Free, and will stay free', 'helloadmin-guard' ),
			esc_html__( 'No paid version, no locked settings, no ads, no calls to outside servers.', 'helloadmin-guard' ),
			esc_html__( '"Complexity is the worst enemy of security." – Bruce Schneier', 'helloadmin-guard' ),
			/* translators: %s: plugin version. */
			esc_html( sprintf( __( 'version %s', 'helloadmin-guard' ), HELLOADMIN_GUARD_VERSION ) ),
			esc_html__( 'talks only to WordPress.org', 'helloadmin-guard' ),
			/* translators: %d: number of protection settings. */
			esc_html( sprintf( _n( '%d protection setting', '%d protection settings', count( $this->features ), 'helloadmin-guard' ), count( $this->features ) ) )
		);
		$principles = array(
			array( 'info-circle', __( 'Clear', 'helloadmin-guard' ), __( 'Every setting tells you what it changes, what may break and how to turn it back. A security setting you do not understand is a risk too.', 'helloadmin-guard' ) ),
			array( 'feather', __( 'Light', 'helloadmin-guard' ), __( 'Does not slow the site: checks run at night, pages load only what is needed that second.', 'helloadmin-guard' ) ),
			array( 'arrow-counterclockwise', __( 'Reversible', 'helloadmin-guard' ), __( 'Any protection can be undone with one button, the whole plugin can be paused.', 'helloadmin-guard' ) ),
		);
		echo '<div class="hag2-principles">';
		foreach ( $principles as $p ) {
			printf( '<div class="hag2-card"><b>%1$s %2$s</b><p>%3$s</p></div>', Icons::svg( $p[0], 18, '#1a73e8' ), esc_html( $p[1] ), esc_html( $p[2] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG.
		}
		echo '</div>';
		printf(
			'<div class="hag2-card hag2-help"><div><h3>%1$s</h3><p>%2$s</p></div><p class="hag-about-actions"><a class="button button-primary" href="%3$s" target="_blank" rel="noopener">%4$s</a> <a class="button" href="%5$s" target="_blank" rel="noopener">%6$s</a></p></div>',
			esc_html__( 'Need help with your site?', 'helloadmin-guard' ),
			esc_html__( 'This plugin was built and is maintained by a developer with more than 10 years of experience with WordPress and WooCommerce. Is your site slow, showing errors, broken after an update or hacked? Need someone to look after it? Write.', 'helloadmin-guard' ),
			esc_url( 'https://helloadmin.com/#contact' ),
			esc_html__( 'Contact HelloAdmin', 'helloadmin-guard' ),
			esc_url( 'https://github.com/HelloAdminCom/helloadmin-guard/issues' ),
			esc_html__( 'Report a problem', 'helloadmin-guard' )
		);
		Achievements::render_gallery();
		$links = array(
			array( 'emoji-smile', Welcome::url( 'show', 'about' ), __( 'Show the welcome message again', 'helloadmin-guard' ), false ),
			array( 'stars', self_admin_url( 'plugin-install.php?tab=plugin-information&plugin=helloadmin-guard&section=changelog' ), __( "What's new", 'helloadmin-guard' ), false ),
			array( 'star', 'https://wordpress.org/support/plugin/helloadmin-guard/reviews/', __( 'Rate on WordPress.org', 'helloadmin-guard' ), true ),
			array( 'github', 'https://github.com/HelloAdminCom/helloadmin-guard', 'GitHub', true ),
			array( 'globe', 'https://helloadmin.com/', 'HelloAdmin', true ),
		);
		echo '<p class="hag2-foot">';
		foreach ( $links as $l ) {
			printf( '<a href="%1$s"%2$s>%3$s%4$s</a>', esc_url( $l[1] ), $l[3] ? ' target="_blank" rel="noopener"' : '', Icons::svg( $l[0], 15, '#1a73e8' ), esc_html( $l[2] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG.
		}
		echo '</p>';
	}
}
