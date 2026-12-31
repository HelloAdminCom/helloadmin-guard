<?php
/**
 * Status tab: the security score, a ring per group and the settings in four lists.
 *
 * @package HelloAdmin\Guard
 */

namespace HelloAdmin\Guard;

defined( 'ABSPATH' ) || exit;

/**
 * The first tab of the page, in the manner of PageSpeed Insights: a score from 0 to 100, a ring for each of the
 * seven groups, then the settings that are not protected, the steps done by hand, the skipped ones and the closed
 * ones. Every toggle works the same: one click turns the setting on or off (through the same code as WP-CLI), and
 * a strip under the row says what changed with an Undo button. Settings that may break something carry a "!" mark.
 */
class Status_Tab {

	/**
	 * Action of the toggle form (admin-post.php).
	 */
	const ACTION = 'helloadmin_guard_toggle';

	/**
	 * Settings that may break a part of the site: the "!" mark before the toggle, and the strip stays until closed.
	 */
	const RISKY = array( 'login_url', 'rest_for_users', 'security_headers', 'hsts' );

	/**
	 * Steps the plugin cannot take: shown in "Done by hand" with a link to the tip.
	 */
	const MANUAL = array( 'two-factor', 'php' );

	/**
	 * Score colours: main, dark text, light tint (PageSpeed Insights palette).
	 */
	const COLORS = array(
		'low'  => array( '#ff4e42', '#cc0000', '#ffedeb' ),
		'mid'  => array( '#ffa400', '#c33300', '#fff4e0' ),
		'high' => array( '#0cce6b', '#018642', '#e6faf0' ),
	);

	/**
	 * Stored settings.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * All settings, keyed by id.
	 *
	 * @var Feature[]
	 */
	private $features;

	/**
	 * Status of the settings.
	 *
	 * @var Status
	 */
	private $status;

	/**
	 * Sets up the tab.
	 *
	 * @param Settings  $settings Stored settings.
	 * @param Feature[] $features All settings, keyed by id.
	 * @param Status    $status   Status of the settings.
	 */
	public function __construct( Settings $settings, array $features, Status $status ) {
		$this->settings = $settings;
		$this->features = $features;
		$this->status   = $status;
	}

	/**
	 * Hooks the toggle handler.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'admin_post_' . self::ACTION, array( $this, 'toggle' ) );
		add_action( 'admin_post_helloadmin_guard_status_view', array( __CLASS__, 'switch_view' ) );
	}

	/**
	 * Turns one setting on or off, like wp helloadmin-guard enable / disable, and goes back to the tab.
	 *
	 * @return void
	 */
	public function toggle() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do this.', 'helloadmin-guard' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::ACTION );
		$id = isset( $_POST['id'] ) ? sanitize_key( wp_unslash( $_POST['id'] ) ) : '';
		$on = ! empty( $_POST['on'] );
		$to = isset( $_POST['back'] ) ? sanitize_key( wp_unslash( $_POST['back'] ) ) : 'status';
		if ( ! isset( $this->features[ $id ] ) ) {
			wp_safe_redirect( Admin_Page::url( $to ) );
			exit;
		}
		// No login address entered or nothing ticked yet, so there is nothing to turn on: the panel asks for it.
		if ( $on && '' !== Setting_Panel::need( $this->features[ $id ], $this->settings ) ) {
			wp_safe_redirect( Setting_Panel::url( $id, array( 'need' => 1 ) ) );
			exit;
		}
		$option = get_option( Settings::OPTION, array() );
		$option = is_array( $option ) ? $option : array();
		foreach ( array( 'enabled', 'skip' ) as $key ) {
			$option[ $key ] = isset( $option[ $key ] ) && is_array( $option[ $key ] ) ? $option[ $key ] : array();
		}
		if ( $on ) {
			$option['enabled'][ $id ] = true;
			unset( $option['skip'][ $id ] );
		} else {
			unset( $option['enabled'][ $id ] );
		}
		// The registered sanitize callback (Admin_Page::sanitize) applies the server rules and adds the messages.
		update_option( Settings::OPTION, $option );
		// No Status::forget() here: the save marks only this setting for a new check (Status::changed()), and the
		// page checks just that one on load (run_pending()). Forgetting everything made the page run every check
		// again and reload a second time, about two seconds per switch.
		$errors = get_settings_errors( Settings::OPTION );
		$args   = array();
		// "Turned on" / "Turned off" only when the switch really moved: updates in progress or a .htaccess that could
		// not be written leave it as it was, and the error message says so.
		$saved = get_option( Settings::OPTION, array() );
		if ( ! empty( $saved['enabled'][ $id ] ) === $on ) {
			$args = array(
				'done' => $id,
				'on'   => $on ? 1 : 0,
			);
		} elseif ( $on && Setting_Panel::manual( $this->features[ $id ] ) ) {
			$args['open'] = $id; // The rules to copy by hand are there.
		}
		if ( $errors ) {
			set_transient( 'settings_errors', $errors, 30 );
			$args['settings-updated'] = 'true';
		}
		wp_safe_redirect( Admin_Page::url( $to, $args ) . '#hag-row-' . str_replace( '_', '-', $id ) );
		exit;
	}

	/**
	 * Saves the Modern / Classic choice of the user.
	 *
	 * @return void
	 */
	public static function switch_view() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do this.', 'helloadmin-guard' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'helloadmin_guard_status_view' );
		update_user_meta( get_current_user_id(), 'helloadmin_guard_status_view', isset( $_POST['view'] ) && 'classic' === $_POST['view'] ? 'classic' : 'modern' );
		wp_safe_redirect( Admin_Page::url( 'status' ) );
		exit;
	}

	/**
	 * Modern / Classic switch.
	 *
	 * @param string $view Current view.
	 * @return void
	 */
	private static function view_switch( $view ) {
		printf(
			'<form method="post" action="%1$s" class="hag2-vs hag2-sv"><input type="hidden" name="action" value="helloadmin_guard_status_view">%2$s<button name="view" value="modern" class="%3$s">%4$s</button><button name="view" value="classic" class="%5$s">%6$s</button></form>',
			esc_url( admin_url( 'admin-post.php' ) ),
			wp_nonce_field( 'helloadmin_guard_status_view', '_wpnonce', true, false ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core nonce field markup.
			'modern' === $view ? 'on' : '',
			esc_html__( 'Modern', 'helloadmin-guard' ),
			'classic' === $view ? 'on' : '',
			esc_html__( 'Classic', 'helloadmin-guard' )
		);
	}

	/**
	 * Colour of a score written without its ring. The dark orange of COLORS looks almost like the red one there.
	 *
	 * @param int $score 0-100.
	 * @return string
	 */
	private static function text_color( $score ) {
		$band = Score::band( $score );
		return 'mid' === $band ? '#b35900' : self::COLORS[ $band ][1];
	}

	/**
	 * Classic view: no rings, ranks or quotes; a table of every setting by group.
	 *
	 * @param Score $score Score.
	 * @param int   $total Total score.
	 * @return void
	 */
	private function render_classic( Score $score, $total ) {
		$groups = Score::groups();
		printf(
			'<div class="hag2-card hag2-classic-sum"><b>%1$s</b> <span style="color:%2$s;font-weight:700">%3$d / 100</span></div>',
			esc_html__( 'Site security', 'helloadmin-guard' ),
			esc_attr( self::text_color( $total ) ),
			(int) $total
		);
		Notify::render_failed();
		echo '<div class="hag2-classic-wrap">';
		$manual = array(
			'two-factor' => 'login',
			'php'        => 'code',
		);
		foreach ( $groups as $key => $group ) {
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
				'<details class="hag2-sec" open><summary><h3>%1$s</h3><span class="hag2-sub-t">%2$s</span><span class="hag2-cnt"%4$s>%3$s</span></summary>',
				esc_html( $group[0] ),
				esc_html( $group[1] ),
				$score->counted( $key ) ? (int) $score->of_group( $key ) . '%' : '–',
				$score->counted( $key ) ? ' style="color:' . esc_attr( self::text_color( $score->of_group( $key ) ) ) . ';font-weight:600"' : ''
			);
			foreach ( $ids as $id ) {
				$this->render_row( $id );
			}
			foreach ( $manual as $tip => $in ) {
				if ( $in === $key ) {
					$this->render_manual( $tip );
				}
			}
			echo '</details>';
		}
		echo '</div>';
	}

	/**
	 * Modern / Classic switch for the page header (Admin_Page::render(), Status tab only).
	 *
	 * @return void
	 */
	public static function header_switch() {
		self::view_switch( 'classic' === get_user_meta( get_current_user_id(), 'helloadmin_guard_status_view', true ) ? 'classic' : 'modern' );
	}

	/**
	 * Renders the tab.
	 *
	 * @return void
	 */
	public function render() {
		$score = new Score( $this->status, $this->features );
		$total = $score->total();
		$band  = Score::band( $total );
		$new   = Achievements::check( $this->settings, $this->features, $score, $this->status );
		if ( 'classic' === get_user_meta( get_current_user_id(), 'helloadmin_guard_status_view', true ) ) {
			$this->render_classic( $score, $total ); // Earned achievements show on the About tab, without a message here.
			return;
		}
		Achievements::render_toast( $new );
		echo '<div class="hag2-card hag2-score">';
		echo '<div class="hag2-rings">';
		foreach ( Score::groups() as $key => $group ) {
			printf(
				'<a class="hag2-ring-link" href="%s">%s<span>%s</span></a>',
				esc_url( Admin_Page::url( 'info' ) . '#hag-group-' . $key ),
				$score->counted( $key ) ? self::ring( $score->of_group( $key ), 64, 3.5, 20, '%', 10 ) : self::ring_empty( 64, 3.5, 20 ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG built from numbers.
				esc_html( $group[0] )
			);
		}
		echo '</div><div class="hag2-hero">';
		echo self::ring( $total, 150, 6, 46, _n( 'point', 'points', $total, 'helloadmin-guard' ), 13 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG built from numbers.
		$rank = self::rank( $total );
		printf(
			'<div class="hag2-hero-text"><h2>%1$s <span class="hag2-rank" style="background:%2$s;color:%3$s">%4$s %5$s</span></h2>',
			esc_html__( 'Site security', 'helloadmin-guard' ),
			esc_attr( self::COLORS[ $band ][2] ),
			esc_attr( self::COLORS[ $band ][1] ),
			Icons::svg( $rank[1], 18, self::COLORS[ $band ][0] ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG.
			esc_html( $rank[0] )
		);
		echo '<p>' . esc_html__( 'Every open gap takes its points away from the perfect 100.', 'helloadmin-guard' ) . '<br>' . esc_html__( 'Items you skipped or did by hand take nothing.', 'helloadmin-guard' ) . '</p>';
		// Gaps closed by the server or other plugins count too: without this line a score above zero with every switch
		// off looks like a mistake.
		$covered = 0;
		foreach ( array_keys( $this->features ) as $id ) {
			$covered += 'covered' === $this->status->of( $id ) ? 1 : 0;
		}
		if ( $covered ) {
			/* translators: %d: number of settings closed by the server or other plugins. */
			echo '<p>' . esc_html( sprintf( _n( '%d setting is already closed by the server or other plugins: this one does count in the score.', '%d settings are already closed by the server or other plugins: these do count in the score.', $covered, 'helloadmin-guard' ), $covered ) ) . '</p>';
		}
		$quotes = Achievements::quotes();
		$quote  = $total >= 90 ? $quotes[ wp_rand( 0, count( $quotes ) - 1 ) ] : $quotes[0];
		echo '<p class="hag2-quote">' . esc_html__( '100 – all basic attack vectors are closed. But do not relax.', 'helloadmin-guard' ) . '<br><span class="hag2-q">' . esc_html( $quote ) . '</span></p>';
		printf(
			'<p class="hag2-legend"><span>%1$s 0–49</span><span>%2$s 50–89</span><span>%3$s 90–100</span></p>',
			self::shape( 'off' ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG.
			self::shape( 'half' ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG.
			self::shape( 'on' ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG.
		);
		echo '</div></div></div>';
		Notify::render_failed();

		$lists = array(
			'off'    => array(),
			'manual' => self::MANUAL,
			'skip'   => array(),
			'on'     => array(),
		);
		foreach ( Score::sorted( $this->features ) as $id ) {
			$state = $this->status->of( $id );
			if ( 'on' === $state ) {
				$lists['on'][] = $id;
			} elseif ( in_array( $state, array( 'skipped', 'covered' ), true ) ) {
				$lists['skip'][] = $id;
			} else {
				$lists['off'][] = $id;
			}
		}
		$titles = array(
			'off'    => __( 'Not protected', 'helloadmin-guard' ),
			'manual' => __( 'Done by hand', 'helloadmin-guard' ),
			'skip'   => __( 'Skipped or closed by another', 'helloadmin-guard' ),
			'on'     => __( 'Closed by this plugin', 'helloadmin-guard' ),
		);
		foreach ( $lists as $list => $ids ) {
			if ( ! $ids ) {
				continue;
			}
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only opens the list after the checked toggle.
			$done   = isset( $_GET['done'] ) ? sanitize_key( wp_unslash( $_GET['done'] ) ) : '';
			$folded = 'on' === $list && ! in_array( $done, $ids, true ) && ! in_array( Setting_Panel::opened(), $ids, true );
			printf(
				'<details class="hag2-sec"%s><summary>%s<h3>%s</h3><span class="hag2-n">%d</span></summary>',
				$folded ? '' : ' open',
				self::shape( $list ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG.
				esc_html( $titles[ $list ] ),
				count( $ids )
			);
			foreach ( $ids as $id ) {
				if ( 'manual' === $list ) {
					$this->render_manual( $id );
				} else {
					$this->render_row( $id );
				}
			}
			echo '</details>';
		}
	}

	/**
	 * One setting: shape, title, why, group chip, points, "!" mark, toggle, the arrow and the panel it opens.
	 *
	 * @param string $id Setting id.
	 * @return void
	 */
	private function render_row( $id ) {
		$feature = $this->features[ $id ];
		$state   = $this->status->of( $id );
		$on      = $this->settings->is_enabled( $id );
		$shape   = 'on' === $state ? 'on' : ( in_array( $state, array( 'skipped', 'covered' ), true ) ? 'skip' : 'off' );
		$note    = '';
		if ( 'covered' === $state ) {
			$by   = $feature->covered_by();
			$note = '' !== $by ? $by : __( 'Closed by another', 'helloadmin-guard' );
		} elseif ( 'skipped' === $state ) {
			$note = __( 'Skipped by you', 'helloadmin-guard' );
		} elseif ( 'off' === $state ) {
			$note = __( 'Alert off', 'helloadmin-guard' );
		} elseif ( 'broken' === $state ) {
			$note = __( 'On, but not working', 'helloadmin-guard' );
		}
		$groups = Score::groups();
		$slug   = str_replace( '_', '-', $id );
		$risky  = in_array( $id, self::RISKY, true );

		// The script shows this line when the setting is turned on with nothing entered or ticked.
		$ask = Setting_Panel::ask( $feature );
		printf( '<div class="hag2-row" id="hag-row-%1$s"%2$s>', esc_attr( $slug ), '' !== $ask ? ' data-hag-need="' . esc_attr( $ask ) . '"' : '' );
		echo self::shape( $shape ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG.
		printf(
			'<div class="hag2-tx"><b>%s</b>%s<small>%s</small></div>',
			esc_html( $feature->title() ),
			'' !== $note ? '<span class="hag2-who">' . esc_html( $note ) . '</span>' : '',
			esc_html( self::short( $feature ) )
		);
		printf( '<span class="hag2-chip">%s</span>', esc_html( $groups[ Score::group_of( $id ) ][0] ) );
		self::render_points( Score::points( $id ), $state );
		if ( $risky ) {
			printf( '<span class="hag2-warn" role="img" tabindex="0" data-tip="%1$s" aria-label="%1$s">!</span>', esc_attr( self::first_sentence( $feature->may_break() ) ) );
		} else {
			echo '<span class="hag2-warn hag2-warn-0"></span>';
		}
		printf(
			'<form method="post" action="%1$s" class="hag2-toggle-form"><input type="hidden" name="action" value="%2$s"><input type="hidden" name="id" value="%3$s"><input type="hidden" name="on" value="%4$d"><input type="hidden" name="back" value="status">%5$s<button type="submit" class="hag2-tg%6$s" role="switch" aria-checked="%7$s" aria-label="%8$s"><i></i></button></form>',
			esc_url( admin_url( 'admin-post.php' ) ),
			esc_attr( self::ACTION ),
			esc_attr( $id ),
			$on ? 0 : 1,
			wp_nonce_field( self::ACTION, '_wpnonce', true, false ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core nonce field markup.
			$on ? ' hag2-tg-on' : '',
			$on ? 'true' : 'false',
			esc_attr( $feature->title() )
		);
		Setting_Panel::arrow( $feature );
		$this->render_strip( $id, $feature, $risky );
		Setting_Panel::render( $feature, $this->settings, $this->status );
		echo '</div>';
	}

	/**
	 * Points of a row: "+5" while the gap is open (the score grows by this once it is closed), "5" when closed, a dash
	 * when the setting is skipped.
	 *
	 * @param int    $points Points of the setting.
	 * @param string $state  State of the setting (Status::of()).
	 * @return void
	 */
	private static function render_points( $points, $state ) {
		if ( ! $points || 'skipped' === $state ) {
			echo '<span class="hag2-pts">–</span>';
			return;
		}
		$open = Score::takes( $state );
		if ( $open ) {
			/* translators: %d: number of points, 1-5. */
			$tip = sprintf( _n( 'Close this gap and the site score grows by %d point', 'Close this gap and the site score grows by %d points', $points, 'helloadmin-guard' ), $points );
		} else {
			/* translators: %d: number of points, 1-5. */
			$tip = sprintf( _n( '%d point in the site score', '%d points in the site score', $points, 'helloadmin-guard' ), $points );
		}
		printf(
			'<span class="hag2-pts%1$s" title="%2$s"><span aria-hidden="true">%3$s%4$d</span><span class="screen-reader-text">%2$s</span></span>',
			$open ? ' hag2-pts-add' : '',
			esc_attr( $tip ),
			$open ? '+' : '',
			(int) $points
		);
	}

	/**
	 * Strip under a row that was just switched: what changed, Undo. Shown only right after the switch.
	 *
	 * @param string  $id      Setting id.
	 * @param Feature $feature Setting.
	 * @param bool    $risky   Whether the setting may break something.
	 * @return void
	 */
	private function render_strip( $id, Feature $feature, $risky ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only shows a message after the checked toggle.
		$done = isset( $_GET['done'] ) ? sanitize_key( wp_unslash( $_GET['done'] ) ) : '';
		if ( $done !== $id ) {
			return;
		}
		$on   = $this->settings->is_enabled( $id );
		$text = $on && $risky ? self::first_sentence( $feature->may_break() ) : '';
		printf(
			'<div class="hag2-snack%1$s"><span class="hag2-ok">%2$s</span><b>%3$s</b>%4$s<form method="post" action="%5$s"><input type="hidden" name="action" value="%6$s"><input type="hidden" name="id" value="%7$s"><input type="hidden" name="on" value="%8$d"><input type="hidden" name="back" value="status">%9$s<button type="submit" class="hag2-undo">%10$s</button></form><button type="button" class="hag2-x" aria-label="%11$s">✕</button></div>',
			( $risky ? ' hag2-snack-keep' : '' ) . ( $on ? '' : ' hag2-snack-off' ),
			$on ? '✓' : '○',
			esc_html( $on ? __( 'Turned on.', 'helloadmin-guard' ) : __( 'Turned off.', 'helloadmin-guard' ) ),
			'' !== $text ? Icons::svg( 'exclamation-triangle-fill', 18, '#ffc107' ) . '<span>' . esc_html( $text ) . '</span>' : '', // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG and escaped text.
			esc_url( admin_url( 'admin-post.php' ) ),
			esc_attr( self::ACTION ),
			esc_attr( $id ),
			$on ? 0 : 1,
			wp_nonce_field( self::ACTION, '_wpnonce', true, false ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core nonce field markup.
			esc_html__( 'Undo', 'helloadmin-guard' ),
			esc_attr__( 'Close', 'helloadmin-guard' )
		);
	}

	/**
	 * A step done by hand: links to its tip.
	 *
	 * @param string $key Tip key.
	 * @return void
	 */
	private function render_manual( $key ) {
		$rows   = array(
			'two-factor' => array( __( 'Two-factor login for every admin', 'helloadmin-guard' ), __( 'This plugin does not do it, it is a separate step', 'helloadmin-guard' ), 'login' ),
			'php'        => array( __( 'A PHP version that still gets security fixes', 'helloadmin-guard' ), __( 'Changed in the hosting panel', 'helloadmin-guard' ), 'code' ),
		);
		$groups = Score::groups();
		$state  = Tips::state( $key );
		$check  = Tips::check( $key );
		if ( null !== $check ) {
			$rows[ $key ][1] = 'php' === $key ? Tips::php_line() : esc_html( $check['line'] );
		}
		// Half a year before the end of security support the step is still done, but the mark is yellow like the version.
		$done = 'php' === $key && 'mid' === Tips::php_state() ? 'mid' : 'on';
		printf(
			'<div class="hag2-row">%1$s<div class="hag2-tx"><b>%2$s</b><small>%3$s</small></div><span class="hag2-chip">%4$s</span><span class="hag2-pts%7$s">%8$s</span><span class="hag2-warn hag2-warn-0"></span><span class="hag2-tg-0"></span><a class="hag2-more hag2-go" href="%5$s" title="%6$s" aria-label="%6$s">%9$s</a></div>',
			self::shape( 'done' === $state ? $done : ( 'skip' === $state ? 'skip' : 'manual' ) ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG.
			esc_html( $rows[ $key ][0] ),
			wp_kses( $rows[ $key ][1], Monitor::TAGS ),
			esc_html( $groups[ $rows[ $key ][2] ][0] ),
			esc_url( Admin_Page::url( 'tips' ) . '#hag-tip-' . $key ),
			/* translators: %s: title of a step done by hand. */
			esc_attr( sprintf( __( 'How to do it: %s', 'helloadmin-guard' ), $rows[ $key ][0] ) ),
			'done' === $state ? ' hag2-pts-add' : '',
			'done' === $state ? '<span aria-hidden="true">✓</span><span class="screen-reader-text">' . esc_html__( 'Done', 'helloadmin-guard' ) . '</span>' : '–',
			Icons::svg( 'chevron-double-right', 18 ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG.
		);
	}

	/**
	 * Line under the title: why the setting matters, in one or two plain sentences.
	 *
	 * @param Feature $feature Setting.
	 * @return string
	 */
	private static function short( Feature $feature ) {
		$lines = array(
			'limit_login'            => __( 'After several wrong passwords, login from that IP address is closed for a while.', 'helloadmin-guard' ),
			'risky_logins'           => __( 'Bots start guessing with the most common user names, for example admin. Logging in with a user name no longer works.', 'helloadmin-guard' ),
			'login_url'              => __( 'Changes the standard login address /wp-login.php, which bots use to break into a site by guessing passwords (brute force).', 'helloadmin-guard' ),
			'user_enumeration'       => __( 'Unless this setting is on, user names are easy to find out, and a bot only has to guess the password.', 'helloadmin-guard' ),
			'admin_alert'            => __( 'We warn you about a new administrator and a changed administrator e-mail or password.', 'helloadmin-guard' ),
			'disable_xmlrpc'         => __( 'An old way of remote access that bots use to guess passwords. Do not turn it off if you use Jetpack or the WordPress app.', 'helloadmin-guard' ),
			'disable_app_passwords'  => __( 'We turn off application passwords: they give access past two-factor authentication.', 'helloadmin-guard' ),
			'hide_rest_index'        => __( 'We hide the list of API routes that tells bots which plugins are installed.', 'helloadmin-guard' ),
			'rest_for_users'         => __( 'We close the lists of posts and uploaded files to strangers.', 'helloadmin-guard' ),
			'block_hidden_files'     => __( 'They may hold passwords, keys and the whole code of the site. Nobody can open them by a direct link.', 'helloadmin-guard' ),
			'block_backups'          => __( 'One forgotten copy of the site or a database dump gives away all the code and data of the site. They can no longer be downloaded by a direct link.', 'helloadmin-guard' ),
			'forgotten_copies'       => __( 'Nobody updates old copies in folders like /old/ and /test/, and the main site gets hacked through them.', 'helloadmin-guard' ),
			'block_logs'             => __( 'debug.log and phpinfo show paths, versions and errors of the server. Strangers do not need them.', 'helloadmin-guard' ),
			'disable_listing'        => __( 'Without this, the server may show a list of all uploaded files.', 'helloadmin-guard' ),
			'block_dev_files'        => __( 'We close composer.json and other files that show the libraries of the site.', 'helloadmin-guard' ),
			'block_core_internals'   => __( 'We keep service PHP files from being opened directly: their errors show server paths.', 'helloadmin-guard' ),
			'disable_file_editor'    => __( 'Removes code editing from the admin area. It is harder for someone with a stolen admin password to add their own code.', 'helloadmin-guard' ),
			'no_php_in_uploads'      => __( 'If someone uploads a malicious file through a hole in a plugin, it cannot be run from the service folders.', 'helloadmin-guard' ),
			'block_inactive_plugins' => __( 'We close PHP files of inactive plugins, so that nobody attacks them by a direct link.', 'helloadmin-guard' ),
			'checksums'              => __( 'We warn you about changed and missing files: we compare them with WordPress.org.', 'helloadmin-guard' ),
			'mu_plugins_watch'       => __( 'We warn you about new and changed files in mu-plugins: malware is often hidden there.', 'helloadmin-guard' ),
			'old_plugins'            => __( 'We warn you about abandoned plugins: nobody will fix the holes in them.', 'helloadmin-guard' ),
			'file_permissions'       => __( 'We warn you about files that strangers can change and suggest the right permissions.', 'helloadmin-guard' ),
			'hide_wp_version'        => __( 'We remove the WordPress version from the page code. This does not replace updates.', 'helloadmin-guard' ),
			'hide_version_files'     => __( 'We close readme.html and other files that tell bots the versions.', 'helloadmin-guard' ),
			'https_redirect'         => __( 'Every visitor gets the secure version of the site, even when they use old links.', 'helloadmin-guard' ),
			'hsts'                   => __( 'The browser remembers this rule for a whole year, and even public Wi-Fi cannot get around it.', 'helloadmin-guard' ),
			'security_headers'       => __( 'We keep other sites from embedding your pages and turn off browser features you do not need.', 'helloadmin-guard' ),
			'ssl_expiry'             => __( 'We remind you to renew the certificate in advance: 14, 7, 3 and 1 day before it expires.', 'helloadmin-guard' ),
			'block_trace'            => __( 'Debugging requests the site does not need. Security scanners often point them out.', 'helloadmin-guard' ),
			'outgoing'               => __( 'Shows which plugin contacts which server and how often. Blocks nothing.', 'helloadmin-guard' ),
		);
		return isset( $lines[ $feature->id() ] ) ? $lines[ $feature->id() ] : self::first_sentence( $feature->what() );
	}

	/**
	 * First sentence of a text.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function first_sentence( $text ) {
		// A list ("<br>• …"): its lines are separate sentences, the dot of the first one is dropped.
		$text = trim( wp_strip_all_tags( str_replace( '<br>', ' ', (string) $text ) ) );
		$text = (string) preg_replace( '/^•\s*/u', '', $text );
		return preg_match( '/^(.+?[.!?])(\s|$)/u', $text, $m ) ? $m[1] : $text;
	}

	/**
	 * Rank of a score: name and icon.
	 *
	 * @param int $score 0-100.
	 * @return array{0: string, 1: string}
	 */
	public static function rank( $score ) {
		if ( $score <= 49 ) {
			return array( __( 'Open door', 'helloadmin-guard' ), 'door-open' );
		}
		if ( $score <= 89 ) {
			return array( __( 'Under lock', 'helloadmin-guard' ), 'shield-lock' );
		}
		return $score < 100 ? array( __( 'Fortress', 'helloadmin-guard' ), 'bricks' ) : array( __( 'Citadel', 'helloadmin-guard' ), 'trophy' );
	}

	/**
	 * Shape of a state, readable without colour: triangle, diamond, square, circle. The orange circle (half) stands only in
	 * the legend of the score, next to its numbers; Monitoring and Notifications use the orange square (mid).
	 *
	 * @param string $state off, manual, skip, mid, half or on.
	 * @return string SVG.
	 */
	public static function shape( $state ) {
		$shapes = array(
			'off'    => '<path d="M7 1 13 13H1z" fill="#ff4e42"/>',
			'manual' => '<path d="M7 1 13 7 7 13 1 7z" fill="#ffa400"/>',
			'skip'   => '<rect x="2" y="2" width="10" height="10" fill="#6c757d"/>',
			'mid'    => '<rect x="2" y="2" width="10" height="10" fill="#ffa400"/>',
			'half'   => '<circle cx="7" cy="7" r="6" fill="#ffa400"/>',
			'on'     => '<circle cx="7" cy="7" r="6" fill="#0cce6b"/>',
		);
		return '<svg class="hag2-shape" width="14" height="14" viewBox="0 0 14 14" aria-hidden="true">' . ( isset( $shapes[ $state ] ) ? $shapes[ $state ] : $shapes['off'] ) . '</svg>';
	}

	/**
	 * Grey ring with a dash: nothing in the group counts.
	 *
	 * @param int   $size   Diameter.
	 * @param float $stroke Line width.
	 * @param int   $font   Text size.
	 * @return string SVG.
	 */
	public static function ring_empty( $size, $stroke, $font ) {
		$r = ( $size - $stroke ) / 2;
		return sprintf( '<svg class="hag2-ring" width="%1$d" height="%1$d" viewBox="0 0 %1$d %1$d" role="img" aria-label="–"><circle cx="%2$s" cy="%2$s" r="%3$s" fill="none" stroke="#e8eaed" stroke-width="%4$s"/><text x="50%%" y="50%%" dy=".35em" text-anchor="middle" font-size="%5$d" fill="#6c757d">–</text></svg>', (int) $size, esc_attr( (string) ( $size / 2 ) ), esc_attr( (string) round( $r, 2 ) ), esc_attr( (string) $stroke ), (int) $font );
	}

	/**
	 * Score ring.
	 *
	 * @param int    $score  0-100.
	 * @param int    $size   Diameter in pixels.
	 * @param float  $stroke Line width.
	 * @param int    $font   Number size.
	 * @param string $unit   Small grey word or sign under the number, empty for none.
	 * @param int    $small  Size of the unit.
	 * @return string SVG.
	 */
	public static function ring( $score, $size, $stroke, $font, $unit = '', $small = 0 ) {
		$band = Score::band( $score );
		$r    = ( $size - $stroke ) / 2;
		$circ = 2 * M_PI * $r;
		$half = $size / 2;
		// The number and the unit under it stand in the middle together: capitals are 0.72 of the font size high.
		$tall = '' === $unit ? 0 : 0.92 * $font + 0.72 * $small;
		$mid  = '' === $unit ? $half : $half - $tall / 2 + 0.36 * $font;
		$word = '' === $unit ? '' : sprintf( '<text class="hag2-unit" x="50%%" y="%1$s" text-anchor="middle" font-size="%2$d" fill="#646970">%3$s</text>', esc_attr( (string) round( $half + $tall / 2, 1 ) ), (int) $small, esc_html( $unit ) );
		return sprintf(
			'<svg class="hag2-ring" width="%1$d" height="%1$d" viewBox="0 0 %1$d %1$d" role="img" aria-label="%8$d%13$s"><circle cx="%2$s" cy="%2$s" r="%3$s" fill="none" stroke="#e8eaed" stroke-width="%4$s"/><circle class="hag2-arc" cx="%2$s" cy="%2$s" r="%3$s" fill="none" stroke="%5$s" stroke-width="%4$s" stroke-linecap="round" stroke-dasharray="%6$s %7$s" transform="rotate(-90 %2$s %2$s)"/><text x="50%%" y="%11$s" dy=".35em" text-anchor="middle" font-size="%9$d" font-weight="500" fill="%10$s">%8$d</text>%12$s</svg>',
			(int) $size,
			esc_attr( (string) $half ),
			esc_attr( (string) round( $r, 2 ) ),
			esc_attr( (string) $stroke ),
			esc_attr( self::COLORS[ $band ][0] ),
			esc_attr( (string) round( $circ * $score / 100, 1 ) ),
			esc_attr( (string) round( $circ, 1 ) ),
			(int) $score,
			(int) $font,
			esc_attr( self::COLORS[ $band ][1] ),
			esc_attr( (string) round( $mid, 1 ) ),
			$word,
			esc_attr( '' === $unit || '%' === $unit ? $unit : ' ' . $unit )
		);
	}
}
