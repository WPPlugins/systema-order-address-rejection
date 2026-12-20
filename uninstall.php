<?php
/**
 * Uninstall — cleanup when the plugin is deleted
 *
 * @package Systema_Order_Address_Rejection
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

global $wpdb;

// Drop custom tables
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}soar_rejected_addresses" ); // phpcs:ignore
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}soar_audit_log" ); // phpcs:ignore

// Delete options
$soar_options = array(
    'soar_reject_reasons',
    'soar_display_message',
    'soar_db_version',
    'soar_licence_key',
    'soar_licence_email',
    'soar_licence_data',
    'soar_licence_fallback',
    'soar_licence_network_failures',
);

foreach ( $soar_options as $soar_option ) {
    delete_option( $soar_option );
}

// Clear transients
$wpdb->query( // phpcs:ignore
    $wpdb->prepare(
        "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
        '_transient_soar_licence_%',
        '_transient_timeout_soar_licence_%'
    )
);

// Clear scheduled events
wp_clear_scheduled_hook( 'soar_license_check_event' );
