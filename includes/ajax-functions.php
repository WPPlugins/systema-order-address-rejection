<?php
/**
 * AJAX Handlers
 *
 * @package Systema_Order_Address_Rejection
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Meta box: add address to rejection list
add_action( 'wp_ajax_soar_add_address_to_rejection_list', 'soar_add_address_ajax' );

// Settings: save rejection reasons
add_action( 'wp_ajax_soar_save_reject_reasons', 'soar_save_reject_reasons_ajax' );

// Settings: save display message
add_action( 'wp_ajax_soar_save_display_message', 'soar_save_display_message_ajax' );

// Rejection list: get entries
add_action( 'wp_ajax_soar_get_rejection_list', 'soar_get_rejection_list_ajax' );

// Rejection list: delete entry
add_action( 'wp_ajax_soar_delete_rejection_entry', 'soar_delete_rejection_entry_ajax' );

// Rejection list: edit entry
add_action( 'wp_ajax_soar_edit_rejection_entry', 'soar_edit_rejection_entry_ajax' );

// Audit log: get entries
add_action( 'wp_ajax_soar_get_audit_log', 'soar_get_audit_log_ajax' );

/**
 * Add address(es) from an order to the rejection list
 */
function soar_add_address_ajax() {
    check_ajax_referer( 'soar_meta_box_nonce', 'nonce' );

    if ( ! current_user_can( 'manage_woocommerce' ) ) {
        wp_send_json_error( array( 'message' => __( 'Permission denied.', 'systema-order-address-rejection' ) ) );
    }

    $order_id    = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0;
    $reason      = isset( $_POST['reason'] ) ? sanitize_text_field( wp_unslash( $_POST['reason'] ) ) : '';
    $add_billing = isset( $_POST['add_billing'] ) && '1' === $_POST['add_billing'];
    $add_shipping = isset( $_POST['add_shipping'] ) && '1' === $_POST['add_shipping'];

    if ( ! $order_id || empty( $reason ) ) {
        wp_send_json_error( array( 'message' => __( 'Order ID and rejection reason are required.', 'systema-order-address-rejection' ) ) );
    }

    if ( ! $add_billing && ! $add_shipping ) {
        wp_send_json_error( array( 'message' => __( 'Please select at least one address to add.', 'systema-order-address-rejection' ) ) );
    }

    $order = wc_get_order( $order_id );
    if ( ! $order ) {
        wp_send_json_error( array( 'message' => __( 'Order not found.', 'systema-order-address-rejection' ) ) );
    }

    global $wpdb;
    $db     = SOAR_DB_Manager::get_instance();
    $added  = 0;
    $skipped = 0;
    $current_user_id = get_current_user_id();

    if ( $add_billing ) {
        $billing = array(
            'address_1' => $order->get_billing_address_1(),
            'address_2' => $order->get_billing_address_2(),
            'city'      => $order->get_billing_city(),
            'state'     => $order->get_billing_state(),
            'postcode'  => SOAR_Address_Matcher::normalize_postcode( $order->get_billing_postcode() ),
            'country'   => $order->get_billing_country(),
        );

        // Check for existing active entry with same address
        $existing = SOAR_Address_Matcher::match_address( $billing, 'billing' );

        if ( $existing ) {
            $skipped++;
        } else {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber,PluginCheck.Security.DirectDB.UnescapedDBParameter
            $wpdb->insert(
                $db->rejected_addresses_table,
                array(
                    'address_line_1'  => $billing['address_1'],
                    'address_line_2'  => $billing['address_2'],
                    'city'            => $billing['city'],
                    'state'           => $billing['state'],
                    'postcode'        => $billing['postcode'],
                    'country'         => $billing['country'],
                    'address_type'    => 'billing',
                    'reject_reason'   => $reason,
                    'source_order_id' => $order_id,
                    'added_by'        => $current_user_id,
                    'display_message' => '',
                    'is_active'       => 1,
                    'created_at'      => current_time( 'mysql', true ),
                    'updated_at'      => current_time( 'mysql', true ),
                ),
                array( '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%d', '%s', '%d', '%s', '%s' )
            );

            $address_id = $wpdb->insert_id;
            $added++;

            SOAR_Audit_Logger::log( 'address_added', array(
                'order_id'           => $order_id,
                'matched_address_id' => $address_id,
                'address_type'       => 'billing',
                'address_snapshot'   => $billing,
                'reject_reason'      => $reason,
                'admin_user_id'      => $current_user_id,
            ) );
        }
    }

    if ( $add_shipping ) {
        $shipping = array(
            'address_1' => $order->get_shipping_address_1(),
            'address_2' => $order->get_shipping_address_2(),
            'city'      => $order->get_shipping_city(),
            'state'     => $order->get_shipping_state(),
            'postcode'  => SOAR_Address_Matcher::normalize_postcode( $order->get_shipping_postcode() ),
            'country'   => $order->get_shipping_country(),
        );

        // Check for existing active entry with same address
        $existing = SOAR_Address_Matcher::match_address( $shipping, 'shipping' );

        if ( $existing ) {
            $skipped++;
        } else {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber,PluginCheck.Security.DirectDB.UnescapedDBParameter
            $wpdb->insert(
                $db->rejected_addresses_table,
                array(
                    'address_line_1'  => $shipping['address_1'],
                    'address_line_2'  => $shipping['address_2'],
                    'city'            => $shipping['city'],
                    'state'           => $shipping['state'],
                    'postcode'        => $shipping['postcode'],
                    'country'         => $shipping['country'],
                    'address_type'    => 'shipping',
                    'reject_reason'   => $reason,
                    'source_order_id' => $order_id,
                    'added_by'        => $current_user_id,
                    'display_message' => '',
                    'is_active'       => 1,
                    'created_at'      => current_time( 'mysql', true ),
                    'updated_at'      => current_time( 'mysql', true ),
                ),
                array( '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%d', '%s', '%d', '%s', '%s' )
            );

            $address_id = $wpdb->insert_id;
            $added++;

            SOAR_Audit_Logger::log( 'address_added', array(
                'order_id'           => $order_id,
                'matched_address_id' => $address_id,
                'address_type'       => 'shipping',
                'address_snapshot'   => $shipping,
                'reject_reason'      => $reason,
                'admin_user_id'      => $current_user_id,
            ) );
        }
    }

    if ( 0 === $added && $skipped > 0 ) {
        wp_send_json_error( array(
            'message' => __( 'Address(es) already exist in the rejection list.', 'systema-order-address-rejection' ),
        ) );
    }

    // Update order status to rejected if a reason was selected
    $order->set_status( 'rejected' );
    $order->update_meta_data( '_soar_rejected', 'yes' );
    $order->update_meta_data( '_soar_reject_reason', $reason );
    $order->add_order_note(
        sprintf(
            /* translators: 1: count, 2: reason */
            __( '%1$d address(es) added to rejection list. Reason: %2$s', 'systema-order-address-rejection' ),
            $added,
            $reason
        )
    );
    $order->save();

    $message = sprintf(
        /* translators: %d: number of addresses added */
        __( '%d address(es) added to the rejection list. Order marked as Rejected.', 'systema-order-address-rejection' ),
        $added
    );
    if ( $skipped > 0 ) {
        $message .= ' ' . sprintf(
            /* translators: %d: number of addresses skipped */
            __( '%d already existed and were skipped.', 'systema-order-address-rejection' ),
            $skipped
        );
    }

    wp_send_json_success( array( 'message' => $message ) );
}

/**
 * Save rejection reasons
 */
function soar_save_reject_reasons_ajax() {
    check_ajax_referer( 'soar_nonce', 'nonce' );

    if ( ! current_user_can( 'manage_woocommerce' ) ) {
        wp_send_json_error( array( 'message' => __( 'Permission denied.', 'systema-order-address-rejection' ) ) );
    }

    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON payload; each decoded value is sanitize_text_field'd below.
    $reasons_raw = isset( $_POST['reasons'] ) ? wp_unslash( $_POST['reasons'] ) : '[]';
    $reasons     = json_decode( $reasons_raw, true );

    if ( ! is_array( $reasons ) ) {
        wp_send_json_error( array( 'message' => __( 'Invalid data format.', 'systema-order-address-rejection' ) ) );
    }

    $sanitized = array_values( array_filter( array_map( 'sanitize_text_field', $reasons ) ) );
    update_option( 'soar_reject_reasons', $sanitized );

    wp_send_json_success( array( 'message' => __( 'Rejection reasons saved.', 'systema-order-address-rejection' ) ) );
}

/**
 * Save display message
 */
function soar_save_display_message_ajax() {
    check_ajax_referer( 'soar_nonce', 'nonce' );

    if ( ! current_user_can( 'manage_woocommerce' ) ) {
        wp_send_json_error( array( 'message' => __( 'Permission denied.', 'systema-order-address-rejection' ) ) );
    }

    $message = isset( $_POST['message'] ) ? sanitize_textarea_field( wp_unslash( $_POST['message'] ) ) : '';
    update_option( 'soar_display_message', $message );

    wp_send_json_success( array( 'message' => __( 'Display message saved.', 'systema-order-address-rejection' ) ) );
}

/**
 * Get rejection list entries
 */
function soar_get_rejection_list_ajax() {
    check_ajax_referer( 'soar_nonce', 'nonce' );

    if ( ! current_user_can( 'manage_woocommerce' ) ) {
        wp_send_json_error( array( 'message' => __( 'Permission denied.', 'systema-order-address-rejection' ) ) );
    }

    global $wpdb;
    $db = SOAR_DB_Manager::get_instance();

    $page     = isset( $_POST['page'] ) ? absint( $_POST['page'] ) : 1;
    $per_page = isset( $_POST['per_page'] ) ? absint( $_POST['per_page'] ) : 20;
    $search   = isset( $_POST['search'] ) ? sanitize_text_field( wp_unslash( $_POST['search'] ) ) : '';
    $status   = isset( $_POST['status'] ) ? sanitize_text_field( wp_unslash( $_POST['status'] ) ) : 'active';

    $where  = array();
    $values = array();

    if ( 'active' === $status ) {
        $where[] = 'is_active = 1';
    } elseif ( 'inactive' === $status ) {
        $where[] = 'is_active = 0';
    }

    if ( ! empty( $search ) ) {
        $where[]  = '(address_line_1 LIKE %s OR city LIKE %s OR postcode LIKE %s OR reject_reason LIKE %s)';
        $like     = '%' . $wpdb->esc_like( $search ) . '%';
        $values[] = $like;
        $values[] = $like;
        $values[] = $like;
        $values[] = $like;
    }

    $where_sql = ! empty( $where ) ? 'WHERE ' . implode( ' AND ', $where ) : '';
    $offset    = ( $page - 1 ) * $per_page;

    // Count
    if ( ! empty( $values ) ) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber,PluginCheck.Security.DirectDB.UnescapedDBParameter
        $total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$db->rejected_addresses_table} {$where_sql}", $values ) );
    } else {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber,PluginCheck.Security.DirectDB.UnescapedDBParameter
        $total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$db->rejected_addresses_table} {$where_sql}" );
    }

    // Items
    $values[] = $per_page;
    $values[] = $offset;

    if ( count( $values ) > 2 ) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber,PluginCheck.Security.DirectDB.UnescapedDBParameter
        $items = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$db->rejected_addresses_table} {$where_sql} ORDER BY created_at DESC LIMIT %d OFFSET %d", $values ), ARRAY_A );
    } else {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber,PluginCheck.Security.DirectDB.UnescapedDBParameter
        $items = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$db->rejected_addresses_table} {$where_sql} ORDER BY created_at DESC LIMIT %d OFFSET %d", $per_page, $offset ), ARRAY_A );
    }

    wp_send_json_success( array(
        'items'    => $items ? $items : array(),
        'total'    => $total,
        'page'     => $page,
        'per_page' => $per_page,
        'pages'    => ceil( $total / $per_page ),
    ) );
}

/**
 * Delete (soft) a rejection list entry
 */
function soar_delete_rejection_entry_ajax() {
    check_ajax_referer( 'soar_nonce', 'nonce' );

    if ( ! current_user_can( 'manage_woocommerce' ) ) {
        wp_send_json_error( array( 'message' => __( 'Permission denied.', 'systema-order-address-rejection' ) ) );
    }

    $entry_id = isset( $_POST['entry_id'] ) ? absint( $_POST['entry_id'] ) : 0;

    if ( ! $entry_id ) {
        wp_send_json_error( array( 'message' => __( 'Entry ID is required.', 'systema-order-address-rejection' ) ) );
    }

    global $wpdb;
    $db = SOAR_DB_Manager::get_instance();

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber,PluginCheck.Security.DirectDB.UnescapedDBParameter
    $wpdb->update(
        $db->rejected_addresses_table,
        array(
            'is_active'  => 0,
            'updated_at' => current_time( 'mysql', true ),
        ),
        array( 'id' => $entry_id ),
        array( '%d', '%s' ),
        array( '%d' )
    );

    SOAR_Audit_Logger::log( 'address_removed', array(
        'matched_address_id' => $entry_id,
        'admin_user_id'      => get_current_user_id(),
        'address_snapshot'   => array( 'entry_id' => $entry_id ),
    ) );

    wp_send_json_success( array( 'message' => __( 'Entry removed from rejection list.', 'systema-order-address-rejection' ) ) );
}

/**
 * Edit a rejection list entry
 */
function soar_edit_rejection_entry_ajax() {
    check_ajax_referer( 'soar_nonce', 'nonce' );

    if ( ! current_user_can( 'manage_woocommerce' ) ) {
        wp_send_json_error( array( 'message' => __( 'Permission denied.', 'systema-order-address-rejection' ) ) );
    }

    $entry_id       = isset( $_POST['entry_id'] ) ? absint( $_POST['entry_id'] ) : 0;
    $reject_reason  = isset( $_POST['reject_reason'] ) ? sanitize_text_field( wp_unslash( $_POST['reject_reason'] ) ) : '';
    $display_message = isset( $_POST['display_message'] ) ? sanitize_textarea_field( wp_unslash( $_POST['display_message'] ) ) : '';
    $is_active      = isset( $_POST['is_active'] ) ? absint( $_POST['is_active'] ) : 1;

    if ( ! $entry_id ) {
        wp_send_json_error( array( 'message' => __( 'Entry ID is required.', 'systema-order-address-rejection' ) ) );
    }

    global $wpdb;
    $db = SOAR_DB_Manager::get_instance();

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber,PluginCheck.Security.DirectDB.UnescapedDBParameter
    $wpdb->update(
        $db->rejected_addresses_table,
        array(
            'reject_reason'  => $reject_reason,
            'display_message' => $display_message,
            'is_active'      => $is_active,
            'updated_at'     => current_time( 'mysql', true ),
        ),
        array( 'id' => $entry_id ),
        array( '%s', '%s', '%d', '%s' ),
        array( '%d' )
    );

    SOAR_Audit_Logger::log( 'address_edited', array(
        'matched_address_id' => $entry_id,
        'admin_user_id'      => get_current_user_id(),
        'reject_reason'      => $reject_reason,
        'address_snapshot'   => array( 'entry_id' => $entry_id, 'is_active' => $is_active ),
    ) );

    wp_send_json_success( array( 'message' => __( 'Entry updated.', 'systema-order-address-rejection' ) ) );
}

/**
 * Get audit log entries
 */
function soar_get_audit_log_ajax() {
    check_ajax_referer( 'soar_nonce', 'nonce' );

    if ( ! current_user_can( 'manage_woocommerce' ) ) {
        wp_send_json_error( array( 'message' => __( 'Permission denied.', 'systema-order-address-rejection' ) ) );
    }

    $args = array(
        'page'       => isset( $_POST['page'] ) ? absint( $_POST['page'] ) : 1,
        'per_page'   => isset( $_POST['per_page'] ) ? absint( $_POST['per_page'] ) : 20,
        'event_type' => isset( $_POST['event_type'] ) ? sanitize_text_field( wp_unslash( $_POST['event_type'] ) ) : '',
        'date_from'  => isset( $_POST['date_from'] ) ? sanitize_text_field( wp_unslash( $_POST['date_from'] ) ) : '',
        'date_to'    => isset( $_POST['date_to'] ) ? sanitize_text_field( wp_unslash( $_POST['date_to'] ) ) : '',
        'order_id'   => isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0,
    );

    $result = SOAR_Audit_Logger::get_entries( $args );

    wp_send_json_success( array(
        'items'    => $result['items'],
        'total'    => $result['total'],
        'page'     => $args['page'],
        'per_page' => $args['per_page'],
        'pages'    => ceil( $result['total'] / $args['per_page'] ),
    ) );
}
