<?php
/**
 * Achievements and quotes: the small game on the Status tab.
 *
 * @package HelloAdmin\Guard
 */

namespace HelloAdmin\Guard;

defined( 'ABSPATH' ) || exit;

/**
 * Only for this site and its admins: no ratings, nothing leaves the site. An achievement, once earned, stays with
 * its date. The checks are cheap reads of what the plugin already stores; they run when the Status tab opens.
 */
class Achievements {

	/**
	 * Option: achievement key => Unix time it was earned.
	 */
	const OPTION = 'helloadmin_guard_achievements';

	/**
	 * Achievements: key => icon.
	 */
	const LIST = array(
		'first_shield' => 'shield-check',
		'fire_drill'   => 'bell',
		'clean_files'  => 'file-earmark-check',
		'invisible'    => 'eye-slash',
		'no_step_back' => 'arrow-up-circle',
		'own_hands'    => 'tools',
		'citadel'      => 'trophy',
	);

	/**
	 * Names and conditions.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function texts() {
		return array(
			'first_shield' => array( __( 'First shield', 'helloadmin-guard' ), __( 'Turned on the first protection', 'helloadmin-guard' ) ),
			'fire_drill'   => array( __( 'Fire drill', 'helloadmin-guard' ), __( 'Sent a test notification', 'helloadmin-guard' ) ),
			'clean_files'  => array( __( 'Clean files', 'helloadmin-guard' ), __( 'File check with no findings for 30 days', 'helloadmin-guard' ) ),
			'invisible'    => array( __( 'Invisible', 'helloadmin-guard' ), __( 'The Hide WordPress traces group at 100', 'helloadmin-guard' ) ),
			'no_step_back' => array( __( 'No step back', 'helloadmin-guard' ), __( 'Score 90 or more for 30 days', 'helloadmin-guard' ) ),
			'own_hands'    => array( __( 'Own hands', 'helloadmin-guard' ), __( 'All tips done except "not for me"', 'helloadmin-guard' ) ),
			'citadel'      => array( __( 'Citadel', 'helloadmin-guard' ), __( '100 of 100 and nothing skipped', 'helloadmin-guard' ) ),
		);
	}

	/**
	 * Earned achievements.
	 *
	 * @return array<string, int>
	 */
	public static function earned() {
		$got = get_option( self::OPTION, array() );
		return is_array( $got ) ? array_map( 'intval', $got ) : array();
	}

	/**
	 * Marks one as earned (once).
	 *
	 * @param string $key Achievement key.
	 * @return bool Whether it is new.
	 */
	public static function earn( $key ) {
		$got = self::earned();
		if ( isset( $got[ $key ] ) || ! isset( self::LIST[ $key ] ) ) {
			return false;
		}
		$got[ $key ] = time();
		update_option( self::OPTION, $got, false );
		return true;
	}

	/**
	 * Checks the achievements that come from the state of the site.
	 *
	 * @param Settings  $settings Settings.
	 * @param Feature[] $features Settings by id.
	 * @param Score     $score    Score.
	 * @param Status    $status   Status.
	 * @return string[] Keys earned just now.
	 */
	public static function check( Settings $settings, array $features, Score $score, Status $status ) {
		$new   = array();
		$total = $score->total();
		$any   = false;
		$skips = false;
		foreach ( array_keys( $features ) as $id ) {
			$any = $any || $settings->is_enabled( $id );
			// An alert that is off is left out of the score like a skipped setting.
			$skips = $skips || in_array( $status->of( $id ), array( 'skipped', 'off' ), true );
		}
		$tests   = array(
			'first_shield' => $any,
			'invisible'    => $score->counted( 'mask' ) && 100 === $score->of_group( 'mask' ),
			'citadel'      => 100 === $total && ! $skips,
		);
		$history = (array) get_option( Monitor::HISTORY, array() );
		// 30 days in a row, ending today: a missing day or one bad day starts the count again.
		$clean = 0;
		$high  = 0;
		for ( $i = 0; $i < 30; $i++ ) {
			$day    = isset( $history[ Monitor::day( $i ) ] ) ? (array) $history[ Monitor::day( $i ) ] : array();
			$clean += ( $clean === $i && isset( $day['checksums'] ) && 'ok' === $day['checksums'] ) ? 1 : 0;
			$high  += ( $high === $i && isset( $day['_score'] ) && (int) $day['_score'] >= 90 ) ? 1 : 0;
		}
		$tests['clean_files']  = 30 === $clean;
		$tests['no_step_back'] = 30 === $high;
		$tips                  = array();
		foreach ( Tips::groups() as $group ) {
			foreach ( array_keys( $group['tips'] ) as $key ) {
				$tips[] = Tips::state( $key );
			}
		}
		$tests['own_hands'] = $tips && ! in_array( 'todo', $tips, true );
		foreach ( $tests as $key => $ok ) {
			if ( $ok && self::earn( $key ) ) {
				$new[] = $key;
			}
		}
		return $new;
	}

	/**
	 * Quotes for a score of 90 and more, one at random on each visit.
	 *
	 * @return string[]
	 */
	public static function quotes() {
		return array(
			__( '"Security is a process, not a product." – Bruce Schneier', 'helloadmin-guard' ),
			__( '"Complexity is the worst enemy of security." – Bruce Schneier', 'helloadmin-guard' ),
			__( '"Amateurs hack systems, professionals hack people." – Bruce Schneier', 'helloadmin-guard' ),
			__( '"There are two kinds of companies: those that have been hacked, and those that do not know it yet." – John Chambers', 'helloadmin-guard' ),
			__( '"There is no patch for human stupidity." – Kevin Mitnick', 'helloadmin-guard' ),
			__( '"The weakest link sits in the chair." – as admins say', 'helloadmin-guard' ),
		);
	}

	/**
	 * Gallery for the About tab.
	 *
	 * @return void
	 */
	public static function render_gallery() {
		$got   = self::earned();
		$texts = self::texts();
		/* translators: 1: earned, 2: all achievements. */
		printf( '<div class="hag2-card"><div class="hag2-ach-h"><h3>%1$s</h3><span>%2$s</span></div><div class="hag2-achs">', esc_html__( 'Achievements', 'helloadmin-guard' ), esc_html( sprintf( __( '%1$d of %2$d', 'helloadmin-guard' ), count( $got ), count( self::LIST ) ) ) );
		foreach ( self::LIST as $key => $icon ) {
			$on = isset( $got[ $key ] );
			printf(
				'<div class="hag2-ach%1$s">%2$s<b>%3$s</b><small>%4$s</small><span>%5$s</span></div>',
				$on ? ' on' : '',
				Icons::svg( $icon, 22, $on ? '#1a73e8' : '#adb5bd' ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG.
				esc_html( $texts[ $key ][0] ),
				esc_html( $texts[ $key ][1] ),
				/* translators: %s: date. */
				( $on ? '' : Icons::svg( 'lock', 11, '#8c8f94' ) . ' ' ) . esc_html( $on ? sprintf( __( 'earned %s', 'helloadmin-guard' ), wp_date( wp_date( 'Y' ) === wp_date( 'Y', $got[ $key ] ) ? 'd.m' : 'd.m.Y', $got[ $key ] ) ) : __( 'not yet', 'helloadmin-guard' ) ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG.
			);
		}
		echo '</div></div>';
	}

	/**
	 * Toast for achievements earned just now.
	 *
	 * @param string[] $keys Keys.
	 * @return void
	 */
	public static function render_toast( array $keys ) {
		$texts = self::texts();
		foreach ( $keys as $key ) {
			printf(
				'<div class="hag2-toast" role="status">%1$s %2$s</div>',
				Icons::svg( 'award', 18, '#ffa400' ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG.
				/* translators: %s: achievement name. */
				esc_html( sprintf( __( 'Achievement earned: %s', 'helloadmin-guard' ), $texts[ $key ][0] ) )
			);
		}
	}
}
