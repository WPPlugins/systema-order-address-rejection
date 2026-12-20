<?php
/**
 * Plugin Name: Systema Order Address Rejection
 * Plugin URI: https://systemaobscura.com/plugins/systema-order-address-rejection
 * Description: Reject orders at checkout based on billing/shipping address matching against a configurable rejection list
 * Version: 01.00.008
 * Author: SystemaObscura
 * Author URI: https://systemaobscura.com
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: systema-order-address-rejection
 * Domain Path: /languages
 * Requires at least: 5.0
 * Requires PHP: 7.2
 * WC requires at least: 7.0
 * WC tested up to: 11.3
 * Requires Plugins: woocommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Plugin constants
define( 'SOAR_VERSION', '01.00.008' );
define( 'SOAR_PLUGIN_FILE', __FILE__ );
define( 'SOAR_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'SOAR_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'SOAR_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

// Systema Core — shared module
require_once SOAR_PLUGIN_DIR . 'systema-core/bootstrap.php';


// Core classes
require_once SOAR_PLUGIN_DIR . 'includes/class-db-manager.php';
require_once SOAR_PLUGIN_DIR . 'includes/class-address-matcher.php';
require_once SOAR_PLUGIN_DIR . 'includes/class-audit-logger.php';

/**
 * Check if WooCommerce is active
 */
function soar_is_woocommerce_active() {
    return class_exists( 'WooCommerce' );
}

/**
 * Main plugin class
 */
if ( ! class_exists( 'Systema_Order_Address_Rejection' ) ) {

    class Systema_Order_Address_Rejection {

        private static $instance = null;

        public static function get_instance() {
            if ( null === self::$instance ) {
                self::$instance = new self();
            }
            return self::$instance;
        }

        private function __construct() {
            $this->init_hooks();
        }

        private function init_hooks() {
            add_action( 'before_woocommerce_init', array( $this, 'declare_compatibility' ) );

            // Register custom order status
            add_action( 'init', array( $this, 'register_rejected_order_status' ) );
            add_filter( 'wc_order_statuses', array( $this, 'add_rejected_order_status' ) );

            // Admin-only classes
            if ( is_admin() || wp_doing_ajax() || wp_doing_cron() ) {
                require_once SOAR_PLUGIN_DIR . 'includes/class-order-meta-box.php';
                require_once SOAR_PLUGIN_DIR . 'includes/ajax-functions.php';

                SOAR_Order_Meta_Box::get_instance();
            }

            // Checkout validation — loaded unconditionally because Blocks checkout
            // uses the Store API (not admin-ajax.php), and classic checkout uses AJAX
            require_once SOAR_PLUGIN_DIR . 'includes/class-checkout-validator.php';
            SOAR_Checkout_Validator::get_instance();

            add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
            add_action( 'admin_init', array( $this, 'register_settings' ) );
        }

        /**
         * Declare HPOS + Cart/Checkout Blocks compatibility (Woo Marketplace baseline).
         */
        public function declare_compatibility() {
            if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
                \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', SOAR_PLUGIN_FILE, true );
                \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', SOAR_PLUGIN_FILE, true );
            }
        }

        /**
         * Register the 'Rejected' order status
         */
        public function register_rejected_order_status() {
            register_post_status( 'wc-rejected', array(
                'label'                     => __( 'Rejected', 'systema-order-address-rejection' ),
                'public'                    => true,
                'show_in_admin_all_list'    => true,
                'show_in_admin_status_list' => true,
                'exclude_from_search'       => false,
                /* translators: %s: number of rejected orders */
                'label_count'               => _n_noop(
                    'Rejected <span class="count">(%s)</span>',
                    'Rejected <span class="count">(%s)</span>',
                    'systema-order-address-rejection'
                ),
            ) );
        }

        /**
         * Add 'Rejected' to WooCommerce order statuses dropdown
         */
        public function add_rejected_order_status( $statuses ) {
            $new = array();
            foreach ( $statuses as $key => $status ) {
                $new[ $key ] = $status;
                if ( 'wc-cancelled' === $key ) {
                    $new['wc-rejected'] = __( 'Rejected', 'systema-order-address-rejection' );
                }
            }
            return $new;
        }

        /**
         * Render the main admin page
         */
        public function render_plugin_page() {
            if ( ! current_user_can( 'manage_woocommerce' ) ) {
                wp_die( esc_html__( 'You do not have sufficient permissions.', 'systema-order-address-rejection' ) );
            }
            include_once SOAR_PLUGIN_DIR . 'includes/admin-page.php';
        }

        /**
         * Register settings
         */
        public function register_settings() {
            register_setting( 'soar_settings', 'soar_reject_reasons', array(
                'type'              => 'array',
                'sanitize_callback' => array( $this, 'sanitize_reject_reasons' ),
                'default'           => array( 'Fraud', 'Invalid address', 'Repeat offender' ),
            ) );
            register_setting( 'soar_settings', 'soar_display_message', array(
                'type'              => 'string',
                'sanitize_callback' => 'sanitize_textarea_field',
                'default'           => 'Your order could not be processed. Please contact support for assistance.',
            ) );
        }

        /**
         * Sanitize reject reasons array
         */
        public function sanitize_reject_reasons( $input ) {
            if ( ! is_array( $input ) ) {
                return array();
            }
            return array_values( array_filter( array_map( 'sanitize_text_field', $input ) ) );
        }

        /**
         * Enqueue admin assets
         */
        public function enqueue_admin_assets( $hook ) {
            // Settings page
            if ( 'systema_page_systema-order-address-rejection' === $hook ) {
                wp_enqueue_style(
                    'soar-admin',
                    SOAR_PLUGIN_URL . 'assets/css/admin.css',
                    array(),
                    SOAR_VERSION
                );
                wp_enqueue_script(
                    'soar-admin',
                    SOAR_PLUGIN_URL . 'assets/js/admin.js',
                    array( 'jquery' ),
                    SOAR_VERSION,
                    true
                );
                wp_localize_script( 'soar-admin', 'soarAdmin', array(
                    'ajaxUrl' => admin_url( 'admin-ajax.php' ),
                    'nonce'   => wp_create_nonce( 'soar_nonce' ),
                    'strings' => array(
                        'confirmDelete'    => __( 'Are you sure you want to delete this entry?', 'systema-order-address-rejection' ),
                        'saved'            => __( 'Settings saved.', 'systema-order-address-rejection' ),
                        'error'            => __( 'An error occurred. Please try again.', 'systema-order-address-rejection' ),
                        'networkError'     => __( 'Network error. Please try again.', 'systema-order-address-rejection' ),
                        'keyEmailRequired' => __( 'Licence key and email are required.', 'systema-order-address-rejection' ),
                    ),
                ) );
            }

            // Order edit screen — meta box JS
            $screen = get_current_screen();
            if ( $screen && in_array( $screen->id, array( 'shop_order', 'woocommerce_page_wc-orders' ), true ) ) {
                wp_enqueue_style(
                    'soar-meta-box',
                    SOAR_PLUGIN_URL . 'assets/css/admin.css',
                    array(),
                    SOAR_VERSION
                );
                wp_enqueue_script(
                    'soar-meta-box',
                    SOAR_PLUGIN_URL . 'assets/js/order-meta-box.js',
                    array( 'jquery' ),
                    SOAR_VERSION,
                    true
                );
                wp_localize_script( 'soar-meta-box', 'soarMetaBox', array(
                    'ajaxUrl' => admin_url( 'admin-ajax.php' ),
                    'nonce'   => wp_create_nonce( 'soar_meta_box_nonce' ),
                    'strings' => array(
                        'selectAddress' => __( 'Please select at least one address.', 'systema-order-address-rejection' ),
                        'selectReason'  => __( 'Please select a rejection reason.', 'systema-order-address-rejection' ),
                        'added'         => __( 'Address added to rejection list.', 'systema-order-address-rejection' ),
                        'error'         => __( 'An error occurred. Please try again.', 'systema-order-address-rejection' ),
                    ),
                ) );
            }
        }

        /**
         * Plugin activation
         */
        public static function activate() {
            SOAR_DB_Manager::get_instance()->create_tables();
            // Clean up the scheduled check from the retired licence manager.
            wp_clear_scheduled_hook( 'soar_license_check_event' );
            // Set default options
            if ( false === get_option( 'soar_reject_reasons' ) ) {
                update_option( 'soar_reject_reasons', array( 'Fraud', 'Invalid address', 'Repeat offender' ) );
            }
            if ( false === get_option( 'soar_display_message' ) ) {
                update_option( 'soar_display_message', 'Your order could not be processed. Please contact support for assistance.' );
            }
        }
    }
}

/**
 * Initialize the plugin
 */
function soar_init() {
    if ( ! soar_is_woocommerce_active() ) {
        add_action( 'admin_notices', 'soar_woocommerce_missing_notice' );
        return null;
    }
    return Systema_Order_Address_Rejection::get_instance();
}

add_action( 'plugins_loaded', 'soar_init' );

/**
 * WooCommerce missing notice
 */
function soar_woocommerce_missing_notice() {
    ?>
    <div class="notice notice-error">
        <p><?php esc_html_e( 'Systema Order Address Rejection requires WooCommerce to be installed and activated.', 'systema-order-address-rejection' ); ?></p>
    </div>
    <?php
}

// Activation hook
register_activation_hook( __FILE__, array( 'Systema_Order_Address_Rejection', 'activate' ) );

// Deactivation hook — clear the scheduled check left by the retired licence manager.
function soar_deactivate() {
    wp_clear_scheduled_hook( 'soar_license_check_event' );
}
register_deactivation_hook( __FILE__, 'soar_deactivate' );