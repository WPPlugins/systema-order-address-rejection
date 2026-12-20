<?php
/**
 * Address Matcher — normalizes and matches addresses against the rejection list
 *
 * @package Systema_Order_Address_Rejection
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( 'SOAR_Address_Matcher' ) ) {

    class SOAR_Address_Matcher {

        /**
         * Normalize an address string for comparison
         * Trims, lowercases, collapses whitespace
         */
        public static function normalize( $str ) {
            $str = trim( $str );
            $str = strtolower( $str );
            $str = preg_replace( '/\s+/', ' ', $str );
            return $str;
        }

        /**
         * Extract the first 5 digits from a postcode
         */
        public static function normalize_postcode( $postcode ) {
            $postcode = trim( $postcode );
            if ( preg_match( '/^(\d{5})/', $postcode, $matches ) ) {
                return $matches[1];
            }
            return strtolower( $postcode );
        }

        /**
         * Build a normalized full address string from address components
         *
         * @param array $data Keys: address_1, address_2, city, state, postcode, country
         * @return string Normalized concatenated address
         */
        public static function build_full_address( $data ) {
            $parts = array(
                isset( $data['address_1'] ) ? $data['address_1'] : '',
                isset( $data['address_2'] ) ? $data['address_2'] : '',
                isset( $data['city'] ) ? $data['city'] : '',
                isset( $data['state'] ) ? $data['state'] : '',
                isset( $data['postcode'] ) ? self::normalize_postcode( $data['postcode'] ) : '',
                isset( $data['country'] ) ? $data['country'] : '',
            );

            $full = implode( ' ', array_filter( $parts, 'strlen' ) );
            return self::normalize( $full );
        }

        /**
         * Match a checkout address against the rejection list
         *
         * @param array  $address_data Keys: address_1, address_2, city, state, postcode, country
         * @param string $address_type 'billing' or 'shipping'
         * @return array|null Matched DB row or null
         */
        public static function match_address( $address_data, $address_type = 'billing' ) {
            global $wpdb;

            $db       = SOAR_DB_Manager::get_instance();
            $postcode = self::normalize_postcode( isset( $address_data['postcode'] ) ? $address_data['postcode'] : '' );

            if ( empty( $postcode ) ) {
                return null;
            }

            // Query by postcode first to narrow results, then compare full address in PHP
            // Trusted internal table name interpolated; all user values bound via prepare().
            // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
            $rows = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT * FROM {$db->rejected_addresses_table} WHERE postcode = %s AND is_active = 1 AND address_type = %s",
                    $postcode,
                    $address_type
                ),
                ARRAY_A
            );
            // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter

            if ( empty( $rows ) ) {
                return null;
            }

            $checkout_full = self::build_full_address( $address_data );

            foreach ( $rows as $row ) {
                $db_address = self::build_full_address( array(
                    'address_1' => $row['address_line_1'],
                    'address_2' => $row['address_line_2'],
                    'city'      => $row['city'],
                    'state'     => $row['state'],
                    'postcode'  => $row['postcode'],
                    'country'   => $row['country'],
                ) );

                if ( $checkout_full === $db_address ) {
                    return $row;
                }
            }

            return null;
        }
    }
}
