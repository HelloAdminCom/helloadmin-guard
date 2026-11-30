<?php
/**
 * Removes the plugin's data when it is deleted from the Plugins screen.
 *
 * @package HelloAdmin\Guard
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

// Deactivation already removes the .htaccess block. This covers a block left behind, for example when the file
// was restored from a backup after that. Only the plugin's own block between its markers is removed.
require_once __DIR__ . '/includes/class-htaccess.php';
\HelloAdmin\Guard\Htaccess::sync( array() );
require_once __DIR__ . '/includes/class-upgrade-helper.php';
\HelloAdmin\Guard\Upgrade_Helper::remove();

/**
 * Removes the plugin's options and transients of the current site: everything named helloadmin_guard_*, plus the
 * login limit counters (hag_login_*). By prefix, so options added in later versions go too.
 *
 * @return void
 */
function helloadmin_guard_uninstall_site() {
	global $wpdb;
	wp_clear_scheduled_hook( 'helloadmin_guard_check_admins' );
	wp_clear_scheduled_hook( 'helloadmin_guard_check_mu_plugins' );
	$where = "option_name LIKE 'helloadmin\\_guard\\_%'"
		. " OR option_name LIKE '\\_transient\\_helloadmin\\_guard\\_%' OR option_name LIKE '\\_transient\\_timeout\\_helloadmin\\_guard\\_%'"
		. " OR option_name LIKE '\\_transient\\_hag\\_login\\_%' OR option_name LIKE '\\_transient\\_timeout\\_hag\\_login\\_%'";
	$names = $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE {$where}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- fixed patterns, uninstall.
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE {$where}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- fixed patterns, uninstall.
	// A persistent object cache keeps options that are not autoloaded as keys of their own, and autoloaded ones in
	// alloptions: drop both, or a new install would read the old values.
	foreach ( $names as $name ) {
		wp_cache_delete( (string) $name, 'options' );
	}
	wp_cache_delete( 'alloptions', 'options' );
	wp_cache_delete( 'notoptions', 'options' );
	// With an external object cache transients never reach the options table: drop the group where the cache can.
	if ( wp_cache_supports( 'flush_group' ) ) {
		wp_cache_flush_group( 'transient' );
	}
}

if ( is_multisite() ) {
	foreach ( get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	) as $helloadmin_guard_site ) {
		switch_to_blog( (int) $helloadmin_guard_site );
		helloadmin_guard_uninstall_site();
		restore_current_blog();
	}
} else {
	helloadmin_guard_uninstall_site();
}

// Per-user choices (welcome message, card view): user meta is shared by every site of a network.
// This file is included inside a WordPress function, so $wpdb has to be pulled in.
global $wpdb;
foreach ( $wpdb->get_col( "SELECT DISTINCT meta_key FROM {$wpdb->usermeta} WHERE meta_key LIKE 'helloadmin\\_guard\\_%'" ) as $helloadmin_guard_key ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- uninstall, no cache to keep.
	delete_metadata( 'user', 0, (string) $helloadmin_guard_key, '', true );
}
