<?php
/**
 * Database Manager — table creation and migrations
 *
 * @package Systema_Order_Address_Rejection
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( 'SOAR_DB_Manager' ) ) {

    class SOAR_DB_Manager {

        private static $instance = null;

        const DB_VERSION = '1.0.0';

        public $rejected_addresses_table;
        public $audit_log_table;

        public static function get_instance() {
            if ( null === self::$instance ) {
                self::$instance = new self();
            }
            return self::$instance;
        }

        private function __construct() {
            global $wpdb;
            $this->rejected_addresses_table = $wpdb->prefix . 'soar_rejected_addresses';
            $this->audit_log_table          = $wpdb->prefix . 'soar_audit_log';
        }

        /**
         * Create or update database tables
         */
        public function create_tables() {
            global $wpdb;

            $charset_collate = $wpdb->get_charset_collate();

            require_once ABSPATH . 'wp-admin/includes/upgrade.php';

            $sql_addresses = "CREATE TABLE {$this->rejected_addresses_table} (
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                address_line_1 varchar(255) NOT NULL,
                address_line_2 varchar(255) NOT NULL DEFAULT '',
                city varchar(100) NOT NULL DEFAULT '',
                state varchar(100) NOT NULL DEFAULT '',
                postcode varchar(10) NOT NULL DEFAULT '',
                country varchar(2) NOT NULL DEFAULT '',
                address_type varchar(10) NOT NULL DEFAULT 'billing',
                reject_reason varchar(255) NOT NULL DEFAULT '',
                source_order_id bigint(20) unsigned DEFAULT NULL,
                added_by bigint(20) unsigned NOT NULL DEFAULT 0,
                display_message text NOT NULL,
                is_active tinyint(1) NOT NULL DEFAULT 1,
                created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY  (id),
                KEY idx_postcode (postcode),
                KEY idx_active (is_active),
                KEY idx_address_lookup (address_line_1(100), postcode, is_active)
            ) {$charset_collate};";

            $sql_audit = "CREATE TABLE {$this->audit_log_table} (
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                event_type varchar(50) NOT NULL,
                order_id bigint(20) unsigned DEFAULT NULL,
                customer_id bigint(20) unsigned DEFAULT NULL,
                matched_address_id bigint(20) unsigned DEFAULT NULL,
                address_type varchar(10) DEFAULT NULL,
                address_snapshot text NOT NULL,
                reject_reason varchar(255) DEFAULT NULL,
                admin_user_id bigint(20) unsigned DEFAULT NULL,
                ip_address varchar(45) DEFAULT NULL,
                created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY  (id),
                KEY idx_order_id (order_id),
                KEY idx_customer_id (customer_id),
                KEY idx_event_type (event_type),
                KEY idx_created_at (created_at)
            ) {$charset_collate};";

            dbDelta( $sql_addresses );
            dbDelta( $sql_audit );

            update_option( 'soar_db_version', self::DB_VERSION );
        }

        /**
         * Check if tables exist and are current version
         */
        public function needs_update() {
            return get_option( 'soar_db_version', '0' ) !== self::DB_VERSION;
        }

        /**
         * Drop all plugin tables (used by uninstall.php)
         */
        public static function drop_tables() {
            global $wpdb;
            $prefix = $wpdb->prefix;
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber,PluginCheck.Security.DirectDB.UnescapedDBParameter
            $wpdb->query( "DROP TABLE IF EXISTS {$prefix}soar_rejected_addresses" );
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber,PluginCheck.Security.DirectDB.UnescapedDBParameter
            $wpdb->query( "DROP TABLE IF EXISTS {$prefix}soar_audit_log" );
        }
    }
}
