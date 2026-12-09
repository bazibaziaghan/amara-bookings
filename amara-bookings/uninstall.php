<?php
/**
 * Runs when the plugin is deleted from Plugins → Delete.
 *
 * Removes the plugin's tables and options. Service posts are left in place
 * because they are the salon's own content.
 *
 * @package Amara_Bookings
 */

// Only WordPress may run this file, and only during an uninstall.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;

foreach ( array( 'amara_bookings', 'amara_locks' ) as $amara_table ) {
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . $amara_table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange
}

delete_option( 'amara_settings' );
delete_option( 'amara_db_version' );
