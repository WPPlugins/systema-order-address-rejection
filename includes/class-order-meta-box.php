<?php
/**
 * Order Meta Box — sidebar card on WooCommerce order edit page
 *
 * @package Systema_Order_Address_Rejection
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( 'SOAR_Order_Meta_Box' ) ) {

    class SOAR_Order_Meta_Box {

        private static $instance = null;

        public static function get_instance() {
            if ( null === self::$instance ) {
                self::$instance = new self();
            }
            return self::$instance;
        }

        private function __construct() {
            add_action( 'add_meta_boxes', array( $this, 'add_meta_box' ) );
        }

        /**
         * Register the meta box on all order edit screens
         */
        public function add_meta_box() {
            $screen = $this->get_order_screen_id();

            add_meta_box(
                'soar-reject-address',
                __( 'Address Rejection', 'systema-order-address-rejection' ),
                array( $this, 'render_meta_box' ),
                $screen,
                'side',
                'default'
            );
        }

        /**
         * Get the correct screen ID for HPOS compatibility
         */
        private function get_order_screen_id() {
            if ( class_exists( '\Automattic\WooCommerce\Internal\DataStores\Orders\CustomOrdersTableController' ) ) {
                $controller = wc_get_container()->get(
                    \Automattic\WooCommerce\Internal\DataStores\Orders\CustomOrdersTableController::class
                );
                if ( $controller->custom_orders_table_usage_is_enabled() ) {
                    return wc_get_page_screen_id( 'shop-order' );
                }
            }
            return 'shop_order';
        }

        /**
         * Render the meta box contents
         *
         * @param WP_Post|WC_Order $post_or_order
         */
        public function render_meta_box( $post_or_order ) {
            $order = $post_or_order instanceof WC_Order ? $post_or_order : wc_get_order( $post_or_order->ID );

            if ( ! $order ) {
                echo '<p>' . esc_html__( 'Order not found.', 'systema-order-address-rejection' ) . '</p>';
                return;
            }

            $reasons        = get_option( 'soar_reject_reasons', array( 'Fraud', 'Invalid address', 'Repeat offender' ) );
            $is_rejected    = 'yes' === $order->get_meta( '_soar_rejected', true );
            $reject_reason  = $order->get_meta( '_soar_reject_reason', true );

            // Show rejection status if applicable
            if ( $is_rejected ) {
                echo '<div class="soar-rejection-status" style="background:#fef1f1;border-left:4px solid #dc3232;padding:8px 12px;margin-bottom:12px;">';
                echo '<strong>' . esc_html__( 'Rejected', 'systema-order-address-rejection' ) . '</strong>';
                if ( $reject_reason ) {
                    /* translators: %s: the configured rejection reason shown on the order */
                    echo '<br>' . esc_html( sprintf( __( 'Reason: %s', 'systema-order-address-rejection' ), $reject_reason ) );
                }
                echo '</div>';
            }

            wp_nonce_field( 'soar_meta_box_action', 'soar_meta_box_nonce' );
            ?>
            <div class="soar-meta-box-content">
                <p>
                    <label for="soar-reject-reason"><strong><?php esc_html_e( 'Rejection Reason', 'systema-order-address-rejection' ); ?></strong></label>
                    <select id="soar-reject-reason" style="width:100%;margin-top:4px;">
                        <option value=""><?php esc_html_e( 'Allow Order', 'systema-order-address-rejection' ); ?></option>
                        <?php foreach ( $reasons as $reason ) : ?>
                            <option value="<?php echo esc_attr( $reason ); ?>"><?php echo esc_html( $reason ); ?></option>
                        <?php endforeach; ?>
                    </select>
                </p>

                <p>
                    <strong><?php esc_html_e( 'Add to Rejection List', 'systema-order-address-rejection' ); ?></strong>
                </p>
                <p>
                    <label>
                        <input type="checkbox" id="soar-add-billing" value="1">
                        <?php esc_html_e( 'Billing Address', 'systema-order-address-rejection' ); ?>
                    </label>
                </p>
                <p>
                    <label>
                        <input type="checkbox" id="soar-add-shipping" value="1">
                        <?php esc_html_e( 'Shipping Address', 'systema-order-address-rejection' ); ?>
                    </label>
                </p>

                <input type="hidden" id="soar-order-id" value="<?php echo esc_attr( $order->get_id() ); ?>">

                <p>
                    <button type="button" id="soar-submit-rejection" class="button button-primary" style="width:100%;">
                        <?php esc_html_e( 'Add to Rejection List', 'systema-order-address-rejection' ); ?>
                    </button>
                </p>

                <div id="soar-meta-box-message" style="display:none;"></div>
            </div>
            <?php
        }
    }
}
