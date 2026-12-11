<?php
/**
 * Removes everything the plugin stored when it is deleted from the Plugins screen.
 * Pages keep their content; any version classes left on them simply stop doing anything.
 *
 * @package CoyoteABTestingForDivi
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

foreach ( array( 'cabt_settings', 'cabt_tests', 'cabt_version', 'cabt_db_version', 'cabt_cache_state' ) as $cabt_option ) {
	delete_option( $cabt_option );
}

// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.DirectDatabaseQuery.SchemaChange -- the plugin's own table.
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'cabt_stats' ) );

// Backups made when tidying pages.
delete_post_meta_by_key( '_cabt_backup' );
