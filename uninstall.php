<?php
// Removes flows and incomplete-order records. WooCommerce orders are never touched.
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;
$amarco_settings = (array) get_option( 'amarco_settings', array() );
if ( empty( $amarco_settings['wipe'] ) ) {
	return; // Flows stay, so installing the plugin again brings them back.
}
global $wpdb;
foreach ( get_posts( array( 'post_type' => array( 'amarco', 'amarco_step' ), 'post_status' => array( 'any', 'trash', 'auto-draft' ), 'numberposts' => -1, 'fields' => 'ids' ) ) as $amarco_id ) {
	wp_delete_post( $amarco_id, true );
}
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}amarco_leads" ); // phpcs:ignore
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}amarco_daily" ); // phpcs:ignore
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}amarco_hits" ); // phpcs:ignore
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}amarco_orders" ); // phpcs:ignore
delete_option( 'amarco_sales' );
delete_option( 'amarco_capi' );
delete_option( 'amarco_guard' );
delete_option( 'amarco_db' );
delete_option( 'amarco_rules' );
delete_option( 'amarco_settings' );
delete_option( 'amarco_updates' );
