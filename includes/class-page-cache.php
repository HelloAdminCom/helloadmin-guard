<?php
/**
 * Clears the page cache of the common cache plugins when what pages send changes (a setting switched on or off,
 * pause, resume). Pages cached before kept the old output: with "Hide the WordPress version" switched on, a cached
 * page still showed the version, and the check reported the setting as not working (compatibility test with
 * WP Super Cache and W3 Total Cache, 23.12.2026).
 *
 * @package HelloAdmin\Guard
 */

namespace HelloAdmin\Guard;

defined( 'ABSPATH' ) || exit;

/**
 * Only the public "clear everything" call of each plugin, and only when that plugin is loaded: nothing is deleted by
 * hand and nothing happens on a site without a cache plugin.
 */
class Page_Cache {

	/**
	 * Clears every page cache that is found. Runs once per request.
	 *
	 * @return string[] Names of the caches that were cleared.
	 */
	public static function purge() {
		static $done = null;
		if ( null !== $done ) {
			return $done;
		}
		$done = array();
		if ( function_exists( 'wp_cache_clear_cache' ) ) {
			wp_cache_clear_cache();
			$done[] = 'WP Super Cache';
		}
		if ( function_exists( 'w3tc_flush_all' ) ) {
			w3tc_flush_all();
			$done[] = 'W3 Total Cache';
		}
		if ( function_exists( 'rocket_clean_domain' ) ) {
			rocket_clean_domain();
			$done[] = 'WP Rocket';
		}
		if ( defined( 'LSCWP_V' ) ) {
			// Pages only ('*' = every cached page). 'litespeed_purge_all' also empties the object cache, CSS/JS and
			// OPcache: the next admin page then compiles every plugin again, about two seconds on a busy site.
			do_action( 'litespeed_purge', '*' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache hook.
			$done[] = 'LiteSpeed Cache';
		}
		if ( function_exists( 'wpfc_clear_all_cache' ) ) {
			wpfc_clear_all_cache( true );
			$done[] = 'WP Fastest Cache';
		}
		if ( function_exists( 'sg_cachepress_purge_cache' ) ) {
			sg_cachepress_purge_cache();
			$done[] = 'SiteGround Speed Optimizer';
		}
		if ( function_exists( 'wpo_cache_flush' ) ) {
			wpo_cache_flush();
			$done[] = 'WP-Optimize';
		}
		if ( class_exists( 'Cache_Enabler' ) ) {
			do_action( 'cache_enabler_clear_complete_cache' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Cache Enabler hook.
			$done[] = 'Cache Enabler';
		}
		if ( class_exists( 'Breeze_PurgeCache' ) ) {
			do_action( 'breeze_clear_all_cache' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Breeze hook.
			$done[] = 'Breeze';
		}
		if ( defined( 'WPHB_VERSION' ) ) {
			do_action( 'wphb_clear_page_cache' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Hummingbird hook.
			$done[] = 'Hummingbird';
		}
		/**
		 * Fires after the plugin asked the cache plugins to clear their pages: a hook for a host or a cache it does
		 * not know.
		 *
		 * @param string[] $done Names of the caches that were cleared.
		 */
		do_action( 'helloadmin_guard_purge_page_cache', $done );
		return $done;
	}
}
