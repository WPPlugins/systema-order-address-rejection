<?php
/**
 * Systema Core Configuration
 * Returns plugin registration data for the shared Systema admin menu.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

return array(
    'menu_slug'  => 'systema-order-address-rejection',
    'menu_title' => 'Address Rejection',
    'icon'       => 'dashicons-dismiss',
    'capability' => 'manage_woocommerce',
    'callback'   => array( Systema_Order_Address_Rejection::get_instance(), 'render_plugin_page' ),
);
