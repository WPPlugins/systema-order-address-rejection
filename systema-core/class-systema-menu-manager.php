<?php
/**
 * Systema Menu Manager - Version-Based Parent Menu Creation
 *
 * This file handles the creation of the shared "Systema" parent menu across all
 * Systema plugins. Uses version-based override to ensure the newest implementation
 * is always used.
 *
 * IMPORTANT: This file is part of the systema-core module. Do not edit directly.
 * When updating, increment SYSTEMA_CORE_VERSION in systema-core.php and copy
 * the entire systema-core/ directory to all plugins.
 *
 * @phpcs:disable WordPress.WP.I18n.TextDomainMismatch -- Shared module uses its own text domain
 *
 * @package    Systema
 * @subpackage Core
 * @author     SystemaObscura
 * @copyright  2025 SystemaObscura
 * @license    GPL-2.0-or-later
 * @version    1.11.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Systema Menu Manager class.
 *
 * Handles the shared parent menu creation with version-based override.
 * Multiple plugins can safely include this file - highest version wins.
 *
 * @since 1.0.0
 */
if ( ! class_exists( 'Systema_Menu_Manager' ) ) {

    /**
     * Class Systema_Menu_Manager
     */
    class Systema_Menu_Manager {

        /**
         * Single instance of this class.
         *
         * @since 1.0.0
         * @var Systema_Menu_Manager|null
         */
        private static $instance = null;

        /**
         * The version of this menu manager instance.
         *
         * @since 1.0.0
         * @var string
         */
        private $version = '1.0.0';

        /**
         * Registered plugins with their callbacks.
         *
         * @since 1.0.0
         * @var array
         */
        private $registered_plugins = array();

        /**
         * Whether the menu has been created.
         *
         * @since 1.0.0
         * @var bool
         */
        private $menu_created = false;

        /**
         * Get single instance of this class.
         *
         * Handles version comparison - if a newer version is registered,
         * it takes over the instance.
         *
         * @since 1.0.0
         *
         * @param string $version The version of the calling plugin's menu manager.
         * @return Systema_Menu_Manager Single instance of the class.
         */
        public static function get_instance( $version = '1.0.0' ) {
            if ( null === self::$instance ) {
                self::$instance = new self( $version );
            } elseif ( version_compare( $version, self::$instance->version, '>' ) ) {
                // Newer version - transfer registered plugins to new instance.
                $old_plugins = self::$instance->registered_plugins;
                self::$instance = new self( $version );
                self::$instance->registered_plugins = $old_plugins;
            }
            return self::$instance;
        }

        /**
         * Constructor.
         *
         * @since 1.0.0
         * @since 1.7.0 Added bug report AJAX handler.
         *
         * @param string $version The version of this menu manager.
         */
        private function __construct( $version ) {
            $this->version = $version;

            // Register AJAX handler for bug reports
            add_action( 'wp_ajax_systema_submit_bug_report', array( $this, 'handle_bug_report_submission' ) );
        }

        /**
         * Register a plugin with the menu manager.
         *
         * @since 1.0.0
         *
         * @param string   $slug             The plugin's submenu slug.
         * @param string   $title            The plugin's menu title.
         * @param callable $callback         The callback to render the plugin's page.
         * @param string   $capability       Required capability (default: manage_options).
         * @param string   $icon             Optional icon URL or dashicon class.
         * @param int      $position         Optional submenu position.
         * @return void
         */
        public function register_plugin( $slug, $title, $callback, $capability = 'manage_options', $icon = '', $position = null ) {
            $this->registered_plugins[ $slug ] = array(
                'slug'       => $slug,
                'title'      => $title,
                'callback'   => $callback,
                'capability' => $capability,
                'icon'       => $icon,
                'position'   => $position,
            );
        }

        /**
         * Initialize the menu system.
         *
         * Should be called once after all plugins have registered.
         * Uses late priority (999) to ensure all plugins have registered.
         *
         * @since 1.0.0
         *
         * @return void
         */
        public function init() {
            if ( ! has_action( 'admin_menu', array( $this, 'create_menu' ) ) ) {
                add_action( 'admin_menu', array( $this, 'create_menu' ), 999 );
            }
            if ( ! has_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) ) ) {
                add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
            }
        }

        /**
         * Create the Systema menu and all submenus.
         *
         * Creates a parent "Systema" menu with a dashboard page showing all
         * registered plugins, plus submenus for each registered plugin.
         *
         * @since 1.0.0
         * @since 1.4.0 Removed dashboard page, parent links to first plugin.
         * @since 1.5.0 Restored dashboard page with plugin launcher grid.
         *
         * @return void
         */
        public function create_menu() {
            if ( $this->menu_created ) {
                return;
            }

            if ( empty( $this->registered_plugins ) ) {
                return;
            }

            global $menu;

            $parent_menu_exists = false;

            // Check if Systema menu already exists.
            if ( is_array( $menu ) ) {
                foreach ( $menu as $item ) {
                    if ( isset( $item[2] ) && 'systema' === $item[2] ) {
                        $parent_menu_exists = true;
                        break;
                    }
                }
            }

            // Create parent menu if it doesn't exist.
            if ( ! $parent_menu_exists ) {
                add_menu_page(
                    __( 'Systema', 'systema-order-address-rejection' ),
                    __( 'Systema', 'systema-order-address-rejection' ),
                    'manage_options',
                    'systema',
                    array( $this, 'render_dashboard' ),
                    'dashicons-store',
                    58  // Position after WooCommerce.
                );
            }

            // Add all registered plugin submenus.
            foreach ( $this->registered_plugins as $plugin ) {
                add_submenu_page(
                    'systema',
                    $plugin['title'],
                    $plugin['title'],
                    $plugin['capability'],
                    $plugin['slug'],
                    $plugin['callback'],
                    $plugin['position']
                );
            }

            $this->menu_created = true;
        }

        /**
         * Render the main Systema dashboard with plugin launcher.
         *
         * Displays a grid of all registered Systema plugins with icons and links.
         *
         * @since 1.0.0
         * @since 1.5.0 Restored after being removed in 1.4.0.
         * @since 1.5.1 Added plugin dashboard content sections below cards.
         *
         * @return void
         */
        public function render_dashboard() {
            $controlling_plugin = function_exists( 'systema_core_get_controlling_plugin' )
                ? systema_core_get_controlling_plugin()
                : array( 'name' => 'Unknown', 'version' => '' );
            ?>
            <div class="wrap systema-dashboard">
                <h1><?php esc_html_e( 'Systema Plugins', 'systema-order-address-rejection' ); ?></h1>
                <p class="description"><?php esc_html_e( 'Welcome to the Systema plugin suite. Select a plugin below to get started.', 'systema-order-address-rejection' ); ?></p>

                <div class="systema-plugin-grid">
                    <?php foreach ( $this->registered_plugins as $plugin ) : ?>
                        <a href="<?php echo esc_url( admin_url( 'admin.php?page=' . $plugin['slug'] ) ); ?>" class="systema-plugin-card">
                            <div class="systema-plugin-icon">
                                <?php if ( ! empty( $plugin['icon'] ) && filter_var( $plugin['icon'], FILTER_VALIDATE_URL ) ) : ?>
                                    <img src="<?php echo esc_url( $plugin['icon'] ); ?>" alt="<?php echo esc_attr( $plugin['title'] ); ?>" />
                                <?php elseif ( ! empty( $plugin['icon'] ) ) : ?>
                                    <span class="dashicons <?php echo esc_attr( $plugin['icon'] ); ?>"></span>
                                <?php else : ?>
                                    <span class="dashicons dashicons-admin-plugins"></span>
                                <?php endif; ?>
                            </div>
                            <div class="systema-plugin-title"><?php echo esc_html( $plugin['title'] ); ?></div>
                        </a>
                    <?php endforeach; ?>
                </div>

                <?php
                // Allow plugins to add their dashboard content sections
                do_action( 'systema_dashboard_content' );
                ?>

                <!-- Bug Report Button -->
                <div class="systema-bug-report-section">
                    <button type="button" id="systema-bug-report-btn" class="button button-secondary">
                        <span class="dashicons dashicons-warning"></span>
                        <?php esc_html_e( 'Report a Bug', 'systema-order-address-rejection' ); ?>
                    </button>
                </div>

                <!-- Bug Report Modal -->
                <div id="systema-bug-report-modal" class="systema-modal" style="display: none;">
                    <div class="systema-modal-content">
                        <span class="systema-modal-close">&times;</span>
                        <h2><?php esc_html_e( 'Report a Bug', 'systema-order-address-rejection' ); ?></h2>
                        <p class="description"><?php esc_html_e( 'Please describe the issue you are experiencing. We will get back to you as soon as possible.', 'systema-order-address-rejection' ); ?></p>

                        <form id="systema-bug-report-form">
                            <?php wp_nonce_field( 'systema_bug_report', 'systema_bug_report_nonce' ); ?>

                            <div class="systema-form-field">
                                <label for="systema-bug-name"><?php esc_html_e( 'Your Name', 'systema-order-address-rejection' ); ?> <span class="required">*</span></label>
                                <input type="text" id="systema-bug-name" name="bug_name" required />
                            </div>

                            <div class="systema-form-field">
                                <label for="systema-bug-email"><?php esc_html_e( 'Contact Email', 'systema-order-address-rejection' ); ?> <span class="required">*</span></label>
                                <input type="email" id="systema-bug-email" name="bug_email" required />
                            </div>

                            <div class="systema-form-field">
                                <label for="systema-bug-domain"><?php esc_html_e( 'Website Domain', 'systema-order-address-rejection' ); ?></label>
                                <input type="text" id="systema-bug-domain" name="bug_domain" value="<?php echo esc_attr( wp_parse_url( get_site_url(), PHP_URL_HOST ) ); ?>" readonly />
                            </div>

                            <div class="systema-form-field">
                                <label for="systema-bug-plugin"><?php esc_html_e( 'Affected Plugin', 'systema-order-address-rejection' ); ?></label>
                                <select id="systema-bug-plugin" name="bug_plugin">
                                    <option value=""><?php esc_html_e( '— Select a plugin —', 'systema-order-address-rejection' ); ?></option>
                                    <?php foreach ( $this->get_installed_systema_plugins() as $systema_plugin_name ) : ?>
                                        <option value="<?php echo esc_attr( $systema_plugin_name ); ?>"><?php echo esc_html( $systema_plugin_name ); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="systema-form-field">
                                <label for="systema-bug-description"><?php esc_html_e( 'Describe the Problem', 'systema-order-address-rejection' ); ?> <span class="required">*</span></label>
                                <textarea id="systema-bug-description" name="bug_description" rows="6" required></textarea>
                            </div>

                            <p class="description systema-bug-report-disclosure"><?php esc_html_e( 'To help us diagnose the issue, this report also includes your site URL, WordPress and PHP versions, and the list of active Systema plugins.', 'systema-order-address-rejection' ); ?></p>

                            <div class="systema-form-actions">
                                <button type="submit" class="button button-primary">
                                    <?php esc_html_e( 'Submit Report', 'systema-order-address-rejection' ); ?>
                                </button>
                                <span class="systema-form-spinner spinner"></span>
                            </div>

                            <div id="systema-bug-report-message" class="systema-form-message" style="display: none;"></div>
                        </form>
                    </div>
                </div>

                <?php // Welcome content slot. Static copy lands here in a later release. ?>

                <!-- Systema Core Info Footer -->
                <div class="systema-core-info">
                    <span class="dashicons dashicons-info-outline"></span>
                    <strong><?php esc_html_e( 'Systema Core', 'systema-order-address-rejection' ); ?></strong>
                    v<?php echo esc_html( SYSTEMA_CORE_VERSION ); ?>
                    &mdash;
                    <?php esc_html_e( 'Loaded by:', 'systema-order-address-rejection' ); ?>
                    <em><?php echo esc_html( $controlling_plugin['name'] ); ?></em>
                    <?php if ( ! empty( $controlling_plugin['version'] ) ) : ?>
                        (v<?php echo esc_html( $controlling_plugin['version'] ); ?>)
                    <?php endif; ?>
                </div>
            </div>

            <?php
        }

        /**
         * Get the current menu manager version.
         *
         * @since 1.0.0
         *
         * @return string The version string.
         */
        /**
         * Enqueue dashboard CSS + bug-report JS on the Systema dashboard only.
         *
         * @since 2.6.0 Moved inline style/script blocks to enqueued assets (wp.org).
         *
         * @param string $hook Current admin page hook.
         * @return void
         */
        public function enqueue_admin_assets( $hook ) {
            if ( 'toplevel_page_systema' !== $hook ) {
                return;
            }
            wp_enqueue_style( 'systema-core-dashboard', systema_core_url( 'assets/css/admin-dashboard.css' ), array(), SYSTEMA_CORE_VERSION );
            wp_enqueue_script( 'systema-core-bug-report', systema_core_url( 'assets/js/bug-report.js' ), array( 'jquery' ), SYSTEMA_CORE_VERSION, true );
            wp_localize_script( 'systema-core-bug-report', 'SystemaBugReport', array(
                'errorMsg' => __( 'An error occurred. Please try again.', 'systema-order-address-rejection' ),
            ) );
        }

        public function get_version() {
            return $this->version;
        }

        /**
         * Get all registered plugins.
         *
         * @since 1.0.0
         *
         * @return array Array of registered plugins.
         */
        public function get_registered_plugins() {
            return $this->registered_plugins;
        }

        /**
         * List installed Systema plugins — active OR inactive.
         *
         * Uses get_plugins() (which scans the plugins directory) rather than
         * the active_plugins option, so inactive plugins are included. Filters
         * to the "Systema " name convention used for menu auto-discovery.
         *
         * @return array<string,string> Plugin file => Plugin Name, sorted by name.
         */
        private function get_installed_systema_plugins() {
            if ( ! function_exists( 'get_plugins' ) ) {
                require_once ABSPATH . 'wp-admin/includes/plugin.php';
            }
            $list = array();
            foreach ( get_plugins() as $file => $data ) {
                $name = isset( $data['Name'] ) ? $data['Name'] : '';
                if ( 0 === stripos( $name, 'Systema ' ) || 'Systema' === trim( $name ) ) {
                    $list[ $file ] = $name;
                }
            }
            asort( $list );
            return $list;
        }

        /**
         * Handle bug report form submission via AJAX.
         *
         * Validates the form data and sends an email to the support address.
         *
         * @since 1.7.0
         *
         * @return void Sends JSON response.
         */
        public function handle_bug_report_submission() {
            // Verify nonce
            $nonce = isset( $_POST['systema_bug_report_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['systema_bug_report_nonce'] ) ) : '';
            if ( ! wp_verify_nonce( $nonce, 'systema_bug_report' ) ) {
                wp_send_json_error( array(
                    'message' => __( 'Security check failed. Please refresh the page and try again.', 'systema-order-address-rejection' ),
                ) );
            }

            // Check user capabilities
            if ( ! current_user_can( 'manage_options' ) ) {
                wp_send_json_error( array(
                    'message' => __( 'You do not have permission to submit bug reports.', 'systema-order-address-rejection' ),
                ) );
            }

            // Sanitize and validate input
            $name = isset( $_POST['bug_name'] ) ? sanitize_text_field( wp_unslash( $_POST['bug_name'] ) ) : '';
            $email = isset( $_POST['bug_email'] ) ? sanitize_email( wp_unslash( $_POST['bug_email'] ) ) : '';
            $domain = isset( $_POST['bug_domain'] ) ? sanitize_text_field( wp_unslash( $_POST['bug_domain'] ) ) : wp_parse_url( get_site_url(), PHP_URL_HOST );
            $affected_plugin = isset( $_POST['bug_plugin'] ) ? sanitize_text_field( wp_unslash( $_POST['bug_plugin'] ) ) : '';
            $description = isset( $_POST['bug_description'] ) ? sanitize_textarea_field( wp_unslash( $_POST['bug_description'] ) ) : '';

            // Validate required fields
            if ( empty( $name ) ) {
                wp_send_json_error( array(
                    'message' => __( 'Please enter your name.', 'systema-order-address-rejection' ),
                ) );
            }

            if ( empty( $email ) || ! is_email( $email ) ) {
                wp_send_json_error( array(
                    'message' => __( 'Please enter a valid email address.', 'systema-order-address-rejection' ),
                ) );
            }

            if ( empty( $description ) ) {
                wp_send_json_error( array(
                    'message' => __( 'Please describe the problem you are experiencing.', 'systema-order-address-rejection' ),
                ) );
            }

            // Gather system information
            $site_url = get_site_url();
            $wp_version = get_bloginfo( 'version' );
            $php_version = phpversion();

            // Get list of active Systema plugins
            $systema_plugins = array();
            foreach ( $this->registered_plugins as $slug => $plugin ) {
                $systema_plugins[] = $plugin['title'];
            }
            $systema_plugins_list = ! empty( $systema_plugins ) ? implode( ', ', $systema_plugins ) : 'None detected';

            // Build email content
            $to = 'officeofinquiry@systemaobscura.com';
            $subject = sprintf(
                /* translators: %s: site URL */
                __( '[Systema Bug Report] from %s', 'systema-order-address-rejection' ),
                wp_parse_url( $site_url, PHP_URL_HOST )
            );

            // Build email body without translation (email is internal, not user-facing)
            $body = "Bug Report Submission\n";
            $body .= "=====================\n\n";
            $body .= "Name: {$name}\n";
            $body .= "Email: {$email}\n";
            $body .= "Domain: {$domain}\n";
            $body .= 'Affected Plugin: ' . ( '' !== $affected_plugin ? $affected_plugin : 'Not specified' ) . "\n\n";
            $body .= "Problem Description:\n";
            $body .= "--------------------\n";
            $body .= "{$description}\n\n";
            $body .= "System Information:\n";
            $body .= "-------------------\n";
            $body .= "Site URL: {$site_url}\n";
            $body .= "WordPress Version: {$wp_version}\n";
            $body .= "PHP Version: {$php_version}\n";
            $body .= "Active Systema Plugins: {$systema_plugins_list}\n";

            $headers = array(
                'Content-Type: text/plain; charset=UTF-8',
                'Reply-To: ' . $name . ' <' . $email . '>',
            );

            // Send the email. (Ticketing tie-in reverted — pending a secure
            // auth design that doesn't ship a dev key. See git history.)
            $sent = wp_mail( $to, $subject, $body, $headers );

            if ( $sent ) {
                wp_send_json_success( array(
                    'message' => __( 'Thank you! Your bug report has been submitted successfully. We will review it and get back to you.', 'systema-order-address-rejection' ),
                ) );
            } else {
                wp_send_json_error( array(
                    'message' => __( 'Failed to send the bug report. Please try again or contact support directly.', 'systema-order-address-rejection' ),
                ) );
            }
        }
    }
}

/**
 * Get the Systema Menu Manager instance.
 *
 * Helper function for easy access to the menu manager.
 *
 * @since 1.0.0
 *
 * @param string $version Optional version for version-based override.
 * @return Systema_Menu_Manager The menu manager instance.
 */
if ( ! function_exists( 'systema_menu_manager' ) ) {
    function systema_menu_manager( $version = '1.0.0' ) {
        return Systema_Menu_Manager::get_instance( $version );
    }
}
