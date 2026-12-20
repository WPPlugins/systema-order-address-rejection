<?php
/**
 * Checkout Validator — intercepts checkout and checks addresses against rejection list
 *
 * @package Systema_Order_Address_Rejection
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( 'SOAR_Checkout_Validator' ) ) {

    class SOAR_Checkout_Validator {

        private static $instance = null;

        public static function get_instance() {
            if ( null === self::$instance ) {
                self::$instance = new self();
            }
            return self::$instance;
        }

        private function __construct() {
            // Classic checkout: hook after order is created but before payment
            add_action( 'woocommerce_checkout_order_processed', array( $this, 'validate_order_address' ), 5, 3 );

            // Blocks checkout: hook after order is created but before payment
            add_action( 'woocommerce_store_api_checkout_order_processed', array( $this, 'validate_order_address_blocks' ), 5, 1 );
        }

        /**
         * Blocks checkout handler — adapts to the single-argument signature
         *
         * @param WC_Order $order The order object
         */
        public function validate_order_address_blocks( $order ) {
            $this->validate_order_address( $order->get_id(), $this->extract_address_data_from_order( $order ), $order );
        }

        /**
         * Extract address data from a WC_Order in the same format as posted_data
         */
        private function extract_address_data_from_order( $order ) {
            return array(
                'billing_address_1'      => $order->get_billing_address_1(),
                'billing_address_2'      => $order->get_billing_address_2(),
                'billing_city'           => $order->get_billing_city(),
                'billing_state'          => $order->get_billing_state(),
                'billing_postcode'       => $order->get_billing_postcode(),
                'billing_country'        => $order->get_billing_country(),
                'shipping_address_1'     => $order->get_shipping_address_1(),
                'shipping_address_2'     => $order->get_shipping_address_2(),
                'shipping_city'          => $order->get_shipping_city(),
                'shipping_state'         => $order->get_shipping_state(),
                'shipping_postcode'      => $order->get_shipping_postcode(),
                'shipping_country'       => $order->get_shipping_country(),
                'ship_to_different_address' => $order->get_shipping_address_1() !== $order->get_billing_address_1() ? '1' : '',
            );
        }

        /**
         * Validate order addresses against the rejection list
         *
         * @param int      $order_id    The order ID
         * @param array    $posted_data The posted checkout data
         * @param WC_Order $order       The order object
         */
        public function validate_order_address( $order_id, $posted_data, $order ) {
            // Re-entry guard
            static $processing = array();
            if ( isset( $processing[ $order_id ] ) ) {
                return;
            }
            $processing[ $order_id ] = true;

            // Free plugin — address rejection runs for everyone (no licence gate).

            $match         = null;
            $matched_type  = '';

            // Check billing address
            $billing = array(
                'address_1' => isset( $posted_data['billing_address_1'] ) ? $posted_data['billing_address_1'] : '',
                'address_2' => isset( $posted_data['billing_address_2'] ) ? $posted_data['billing_address_2'] : '',
                'city'      => isset( $posted_data['billing_city'] ) ? $posted_data['billing_city'] : '',
                'state'     => isset( $posted_data['billing_state'] ) ? $posted_data['billing_state'] : '',
                'postcode'  => isset( $posted_data['billing_postcode'] ) ? $posted_data['billing_postcode'] : '',
                'country'   => isset( $posted_data['billing_country'] ) ? $posted_data['billing_country'] : '',
            );

            $match = SOAR_Address_Matcher::match_address( $billing, 'billing' );
            if ( $match ) {
                $matched_type = 'billing';
            }

            // Check shipping address if not already matched
            if ( ! $match && ! empty( $posted_data['ship_to_different_address'] ) ) {
                $shipping = array(
                    'address_1' => isset( $posted_data['shipping_address_1'] ) ? $posted_data['shipping_address_1'] : '',
                    'address_2' => isset( $posted_data['shipping_address_2'] ) ? $posted_data['shipping_address_2'] : '',
                    'city'      => isset( $posted_data['shipping_city'] ) ? $posted_data['shipping_city'] : '',
                    'state'     => isset( $posted_data['shipping_state'] ) ? $posted_data['shipping_state'] : '',
                    'postcode'  => isset( $posted_data['shipping_postcode'] ) ? $posted_data['shipping_postcode'] : '',
                    'country'   => isset( $posted_data['shipping_country'] ) ? $posted_data['shipping_country'] : '',
                );

                $match = SOAR_Address_Matcher::match_address( $shipping, 'shipping' );
                if ( $match ) {
                    $matched_type = 'shipping';
                }
            }

            // Also check shipping address against billing rejection entries when shipping same as billing
            if ( ! $match && empty( $posted_data['ship_to_different_address'] ) ) {
                $match = SOAR_Address_Matcher::match_address( $billing, 'shipping' );
                if ( $match ) {
                    $matched_type = 'shipping';
                }
            }

            if ( ! $match ) {
                return;
            }

            // Reject the order
            $order->set_status( 'rejected' );
            $order->update_meta_data( '_soar_rejected', 'yes' );
            $order->update_meta_data( '_soar_reject_reason', $match['reject_reason'] );
            $order->update_meta_data( '_soar_matched_address_id', $match['id'] );
            $order->update_meta_data( '_soar_matched_address_type', $matched_type );

            $order->add_order_note(
                sprintf(
                    /* translators: 1: address entry ID, 2: address type, 3: rejection reason */
                    __( 'Order automatically rejected: %2$s address matched rejection list entry #%1$d. Reason: %3$s', 'systema-order-address-rejection' ),
                    $match['id'],
                    $matched_type,
                    $match['reject_reason']
                )
            );

            $order->save();

            // Audit log
            $address_snapshot = 'billing' === $matched_type ? $billing : ( isset( $shipping ) ? $shipping : $billing );
            SOAR_Audit_Logger::log( 'checkout_rejected', array(
                'order_id'           => $order_id,
                'customer_id'        => $order->get_customer_id(),
                'matched_address_id' => $match['id'],
                'address_type'       => $matched_type,
                'address_snapshot'   => $address_snapshot,
                'reject_reason'      => $match['reject_reason'],
                'ip_address'         => $order->get_customer_ip_address(),
            ) );

            // Determine display message
            $display_message = ! empty( $match['display_message'] )
                ? $match['display_message']
                : get_option( 'soar_display_message', __( 'Your order could not be processed. Please contact support for assistance.', 'systema-order-address-rejection' ) );

            wc_add_notice( $display_message, 'error' );

            // Blocks checkout uses Store API — throw an exception to halt payment
            if ( did_action( 'woocommerce_store_api_checkout_order_processed' ) ) {
                throw new \Exception( esc_html( $display_message ) );
            }

            // Classic checkout — send failure JSON response with redirect to cart
            wp_send_json( array(
                'result'   => 'failure',
                'messages' => wc_print_notices( true ),
                'redirect' => wc_get_cart_url(),
            ) );

            exit;
        }
    }
}
