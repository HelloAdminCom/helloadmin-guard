<?php
/**
 * Settings page: HelloAdmin Guard menu after Settings.
 *
 * @package HelloAdmin\Guard
 */

namespace HelloAdmin\Guard;

defined( 'ABSPATH' ) || exit;

/**
 * Renders the tabs and cleans the option on every save (Settings API).
 */
class Admin_Page {

	const SLUG  = 'helloadmin-guard';
	const GROUP = 'helloadmin_guard';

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
		Setting_Panel::register();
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
		return $sel . '{position:relative}' . $sel . '::after{content:"";position:absolute;left:15px;top:11px;width:5px;height:5px;border-radius:50%;background:' . $dot[ $band ] . '}';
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
	 * Cleans the full option before WordPress saves it: every form of the plugin sends the whole option with its change in
	 * it. update_option() calls this a second time (through add_option()) when the option does not exist yet, with the
	 * already cleaned value.
	 *
	 * @param mixed $input Option value.
	 * @return array<string, mixed>
	 */
	public function sanitize( $input ) {
		$input = is_array( $input ) ? $input : array();
		// The second call of the first save gets the value the first call returned: cleaning it again would repeat the checks
		// and add their errors a second time.
		if ( null !== $this->sanitized && $input === $this->sanitized ) {
			return $this->sanitized;
		}
		$clean = Settings::sanitize( $input, $this->features );
		if ( isset( $input['prefs'] ) && is_array( $input['prefs'] ) ) {
			$clean['prefs'] = array( 'menu_count' => ! empty( $input['prefs']['menu_count'] ) );
		} else {
			// A save from code without prefs keeps the stored display preferences.
			$stored         = get_option( Settings::OPTION, array() );
			$clean['prefs'] = is_array( $stored ) && isset( $stored['prefs'] ) && is_array( $stored['prefs'] ) ? $stored['prefs'] : array();
		}
		$this->sanitized = $this->apply_htaccess( $clean );
		return $this->sanitized;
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
	 * "Settings saved" and the server rule messages after a save. An opened setting shows them itself (Setting_Panel). WordPress shows them by itself only on pages under
	 * Settings, not on pages with their own menu item.
	 *
	 * @return void
	 */
	private function render_notices() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only shows a message, set by options.php after a checked save.
		if ( empty( $_GET['settings-updated'] ) || ( 'status' === $this->current_tab() && isset( $this->features[ Setting_Panel::opened() ] ) ) ) {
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
			$checked = null !== Status::cached();
			if ( ! $checked ) {
				$this->render_check_line( true );
			}
			$this->tab->render();
			if ( $checked ) {
				$this->render_check_line();
			}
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
			$this->render_info_tab();
		}
		echo '</div></div></div>';
	}

	/**
	 * Info tab: a reference article for every setting, by group. Each group has its score ring and folds; each card folds
	 * to one line in the short views. Search, the group list and the state filters work in the browser (admin.js).
	 *
	 * @return void
	 */
	private function render_info_tab() {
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
			esc_attr__( 'Find an attack or a setting…', 'helloadmin-guard' )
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

		echo '<p class="hag-intro">' . esc_html__( 'How each attack works, how to notice it and what stops it. The settings themselves are on the Status tab.', 'helloadmin-guard' ) . '</p>';
		echo '<div class="hag2-info">';
		foreach ( $groups as $key => $group ) {
			// Settings that also show in a second group stay in their first one: each card is on the page once.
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
			foreach ( $ids as $id ) {
				$feature = $this->features[ $id ];
				$article = Articles::get( $id, $this->settings );
				$text    = wp_strip_all_tags( ( $article ? $article['name'] . ' ' . $article['lead'] . ' ' : '' ) . $feature->title() . ' ' . $feature->what() );
				printf( '<div class="hag2-item" data-state="%s" data-text="%s">', esc_attr( $states[ $id ] ), esc_attr( function_exists( 'mb_strtolower' ) ? mb_strtolower( $text ) : strtolower( $text ) ) );
				Setting_Panel::render_article( $feature, $this->settings, $this->status );
				echo '</div>';
			}
			echo '</div></div></details>';
		}
		echo '<p class="hag2-nothing" hidden>' . esc_html__( 'Nothing found. Try another word or show all settings.', 'helloadmin-guard' ) . '</p>';
		echo '</div>';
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
	 * When the site was last checked, with a button to check again.
	 *
	 * @param bool $first True when there are no results yet: the check starts by itself.
	 * @return void
	 */
	private function render_check_line( $first = false ) {
		$cached = Status::cached();
		if ( null === $cached ) {
			$text = __( 'Checking what your site answers to visitors...', 'helloadmin-guard' );
		} else {
			/* translators: %s: time since the last check, for example "5 minutes". */
			$text = sprintf( __( 'Last check: %s ago.', 'helloadmin-guard' ), human_time_diff( $cached['time'] ) );
		}
		printf(
			'<p class="hag-check%3$s"><span class="hag-check-text">%1$s</span> <button type="button" class="button button-small hag-check-now">%2$s</button></p>',
			esc_html( $text ),
			esc_html__( 'Check again', 'helloadmin-guard' ),
			$first ? ' hag-check-first' : ''
		);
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
