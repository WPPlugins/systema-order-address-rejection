<?php
/**
 * Audit Logger — logs rejection events for reporting
 *
 * @package Systema_Order_Address_Rejection
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( 'SOAR_Audit_Logger' ) ) {

    class SOAR_Audit_Logger {

        /**
         * Log a rejection event
         *
         * @param string $event_type  'checkout_rejected', 'address_added', 'address_removed', 'address_edited'
         * @param array  $data        Event data
         */
        public static function log( $event_type, $data = array() ) {
            global $wpdb;

            $db = SOAR_DB_Manager::get_instance();

            $address_snapshot = '';
            if ( isset( $data['address_snapshot'] ) ) {
                $address_snapshot = is_array( $data['address_snapshot'] ) ? wp_json_encode( $data['address_snapshot'] ) : $data['address_snapshot'];
            }

            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber,PluginCheck.Security.DirectDB.UnescapedDBParameter
            $wpdb->insert(
                $db->audit_log_table,
                array(
                    'event_type'         => sanitize_text_field( $event_type ),
                    'order_id'           => isset( $data['order_id'] ) ? absint( $data['order_id'] ) : null,
                    'customer_id'        => isset( $data['customer_id'] ) ? absint( $data['customer_id'] ) : null,
                    'matched_address_id' => isset( $data['matched_address_id'] ) ? absint( $data['matched_address_id'] ) : null,
                    'address_type'       => isset( $data['address_type'] ) ? sanitize_text_field( $data['address_type'] ) : null,
                    'address_snapshot'   => $address_snapshot,
                    'reject_reason'      => isset( $data['reject_reason'] ) ? sanitize_text_field( $data['reject_reason'] ) : null,
                    'admin_user_id'      => isset( $data['admin_user_id'] ) ? absint( $data['admin_user_id'] ) : null,
                    'ip_address'         => isset( $data['ip_address'] ) ? sanitize_text_field( $data['ip_address'] ) : null,
                    'created_at'         => current_time( 'mysql', true ),
                ),
                array( '%s', '%d', '%d', '%d', '%s', '%s', '%s', '%d', '%s', '%s' )
            );

            return $wpdb->insert_id;
        }

        /**
         * Get audit log entries with pagination
         *
         * @param array $args Query args: page, per_page, event_type, date_from, date_to, order_id
         * @return array       [ 'items' => [], 'total' => int ]
         */
        public static function get_entries( $args = array() ) {
            global $wpdb;

            $db = SOAR_DB_Manager::get_instance();

            $defaults = array(
                'page'       => 1,
                'per_page'   => 20,
                'event_type' => '',
                'date_from'  => '',
                'date_to'    => '',
                'order_id'   => 0,
            );
            $args = wp_parse_args( $args, $defaults );

            $where  = array( '1=1' );
            $values = array();

            if ( ! empty( $args['event_type'] ) ) {
                $where[]  = 'event_type = %s';
                $values[] = $args['event_type'];
            }
            if ( ! empty( $args['date_from'] ) ) {
                $where[]  = 'created_at >= %s';
                $values[] = $args['date_from'] . ' 00:00:00';
            }
            if ( ! empty( $args['date_to'] ) ) {
                $where[]  = 'created_at <= %s';
                $values[] = $args['date_to'] . ' 23:59:59';
            }
            if ( ! empty( $args['order_id'] ) ) {
                $where[]  = 'order_id = %d';
                $values[] = absint( $args['order_id'] );
            }

            $where_sql = implode( ' AND ', $where );
            $offset    = ( absint( $args['page'] ) - 1 ) * absint( $args['per_page'] );

            // Count total
            if ( ! empty( $values ) ) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber,PluginCheck.Security.DirectDB.UnescapedDBParameter
                $total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$db->audit_log_table} WHERE {$where_sql}", $values ) );
            } else {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber,PluginCheck.Security.DirectDB.UnescapedDBParameter
                $total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$db->audit_log_table} WHERE {$where_sql}" );
            }

            // Get items
            $query = "SELECT * FROM {$db->audit_log_table} WHERE {$where_sql} ORDER BY created_at DESC LIMIT %d OFFSET %d";
            $values[] = absint( $args['per_page'] );
            $values[] = $offset;

            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber,PluginCheck.Security.DirectDB.UnescapedDBParameter
            $items = $wpdb->get_results( $wpdb->prepare( $query, $values ), ARRAY_A );

            return array(
                'items' => $items ? $items : array(),
                'total' => $total,
            );
        }
    }
}
