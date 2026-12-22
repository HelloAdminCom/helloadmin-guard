<?php
/**
 * Option writes that exactly one of several parallel requests wins.
 *
 * @package HelloAdmin\Guard
 */

namespace HelloAdmin\Guard;

defined( 'ABSPATH' ) || exit;

/**
 * Locks and "send once" marks. add_option() is not a lock: its INSERT ... ON DUPLICATE KEY UPDATE succeeds for two
 * requests at the same moment. INSERT IGNORE adds the row for one request only, and an UPDATE with the old value in
 * its WHERE changes it for one request only. Values are plain strings (no serialization).
 */
class Atomic {

	/**
	 * Adds the option if it does not exist yet.
	 *
	 * @param string $option Option name.
	 * @param string $value  Value.
	 * @return bool Whether this request added it.
	 */
	public static function insert( $option, $value ) {
		global $wpdb;
		$done = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", $option, (string) $value ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- atomic insert, must hit the database.
		wp_cache_delete( $option, 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		return 1 === (int) $done;
	}

	/**
	 * Current value straight from the database (no cache).
	 *
	 * @param string $option Option name.
	 * @return string|null Null when there is no row.
	 */
	public static function read( $option ) {
		global $wpdb;
		$value = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $option ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- must read the database, not the cache.
		return null === $value ? null : (string) $value;
	}

	/**
	 * Changes the option only if it still holds the old value (compare and swap).
	 *
	 * @param string $option Option name.
	 * @param string $old    Value this request read.
	 * @param string $value  New value.
	 * @return bool Whether this request changed it.
	 */
	public static function swap( $option, $old, $value ) {
		global $wpdb;
		$done = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", (string) $value, $option, (string) $old ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- compare-and-swap.
		wp_cache_delete( $option, 'options' );
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		return 1 === (int) $done;
	}

	/**
	 * Stores a new value unless it is already there or another request changed it first.
	 *
	 * @param string $option Option name.
	 * @param string $value  New value.
	 * @return bool Whether this request stored it.
	 */
	public static function set( $option, $value ) {
		$old = self::read( $option );
		if ( null === $old ) {
			return self::insert( $option, $value );
		}
		return $old !== (string) $value && self::swap( $option, $old, $value );
	}

	/**
	 * Releases a lock only if it is still this request's (same deadline value): a lock that ran out and was taken
	 * over by another request stays with that request.
	 *
	 * @param string $option Option name.
	 * @param int    $until  The value this request locked with.
	 * @return void
	 */
	public static function release( $option, $until ) {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", $option, (string) $until ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- conditional delete.
		wp_cache_delete( $option, 'options' );
		wp_cache_delete( 'notoptions', 'options' );
	}

	/**
	 * Takes a lock that holds until a given time; a lock past its time is taken over by one request only.
	 *
	 * @param string $option Option name.
	 * @param int    $until  Unix time the lock ends at the latest.
	 * @return bool Whether this request holds the lock.
	 */
	public static function lock( $option, $until ) {
		if ( self::insert( $option, (string) $until ) ) {
			return true;
		}
		$held = self::read( $option );
		return null !== $held && time() > (int) $held && self::swap( $option, $held, (string) $until );
	}
}
