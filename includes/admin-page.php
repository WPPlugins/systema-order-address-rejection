<?php
/**
 * Admin Page — tab navigation and content
 *
 * @package Systema_Order_Address_Rejection
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$soar_allowed_tabs = array( 'overview', 'settings', 'rejection-list', 'audit-log' );
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only tab selection for display; no state change.
$soar_requested_tab = isset( $_GET['tab'] ) ? sanitize_text_field( wp_unslash( $_GET['tab'] ) ) : '';
$soar_current_tab   = in_array( $soar_requested_tab, $soar_allowed_tabs, true ) ? $soar_requested_tab : 'overview';

$soar_tab_labels = array(
    'overview'       => __( 'Overview', 'systema-order-address-rejection' ),
    'settings'       => __( 'Settings', 'systema-order-address-rejection' ),
    'rejection-list' => __( 'Rejection List', 'systema-order-address-rejection' ),
    'audit-log'      => __( 'Audit Log', 'systema-order-address-rejection' ),
);
?>
<div class="wrap soar-wrap">
    <h1><?php echo esc_html( get_admin_page_title() ); ?></h1>

    <nav class="nav-tab-wrapper">
        <?php foreach ( $soar_allowed_tabs as $tab ) : ?>
            <a href="<?php echo esc_url( add_query_arg( 'tab', $tab ) ); ?>"
               class="nav-tab <?php echo $soar_current_tab === $tab ? 'nav-tab-active' : ''; ?>">
                <?php echo esc_html( $soar_tab_labels[ $tab ] ); ?>
            </a>
        <?php endforeach; ?>
    </nav>

    <div class="soar-tab-content" style="margin-top:20px;">

    <?php if ( 'overview' === $soar_current_tab ) : ?>

        <div class="soar-overview">
            <h2><?php esc_html_e( 'Systema Order Address Rejection', 'systema-order-address-rejection' ); ?></h2>
            <p><?php esc_html_e( 'Automatically reject orders at checkout when the billing or shipping address matches an entry on your rejection list.', 'systema-order-address-rejection' ); ?></p>

            <h3><?php esc_html_e( 'How It Works', 'systema-order-address-rejection' ); ?></h3>
            <ol>
                <li><?php esc_html_e( 'Add addresses to the rejection list from any order page using the sidebar card.', 'systema-order-address-rejection' ); ?></li>
                <li><?php esc_html_e( 'Review, search, and remove existing entries in the Rejection List tab.', 'systema-order-address-rejection' ); ?></li>
                <li><?php esc_html_e( 'When a customer places an order, their billing and shipping addresses are checked against the list.', 'systema-order-address-rejection' ); ?></li>
                <li><?php esc_html_e( 'If a match is found, the order is created with "Rejected" status, payment is not processed, and the customer is redirected to the cart page with your configured message.', 'systema-order-address-rejection' ); ?></li>
                <li><?php esc_html_e( 'All rejection events are logged in the Audit Log for review.', 'systema-order-address-rejection' ); ?></li>
            </ol>

        </div>

    <?php elseif ( 'settings' === $soar_current_tab ) : ?>

        <div class="soar-settings">
            <h2><?php esc_html_e( 'Rejection Reasons', 'systema-order-address-rejection' ); ?></h2>
            <p class="description"><?php esc_html_e( 'Configure the rejection reasons available in the dropdown menu on order pages.', 'systema-order-address-rejection' ); ?></p>

            <div id="soar-reasons-list">
                <?php
                $soar_reasons = get_option( 'soar_reject_reasons', array( 'Fraud', 'Invalid address', 'Repeat offender' ) );
                if ( ! empty( $soar_reasons ) ) :
                    foreach ( $soar_reasons as $soar_i => $soar_reason ) :
                ?>
                    <div class="soar-reason-row" style="margin-bottom:5px;">
                        <input type="text" class="soar-reason-input regular-text" value="<?php echo esc_attr( $soar_reason ); ?>">
                        <button type="button" class="button soar-remove-reason">&times;</button>
                    </div>
                <?php
                    endforeach;
                endif;
                ?>
            </div>

            <p>
                <button type="button" id="soar-add-reason" class="button"><?php esc_html_e( '+ Add Reason', 'systema-order-address-rejection' ); ?></button>
                <button type="button" id="soar-save-reasons" class="button button-primary"><?php esc_html_e( 'Save Reasons', 'systema-order-address-rejection' ); ?></button>
            </p>

            <hr style="margin:30px 0;">

            <h2><?php esc_html_e( 'Customer Display Message', 'systema-order-address-rejection' ); ?></h2>
            <p class="description"><?php esc_html_e( 'This message is shown to the customer on the cart page when their order is rejected. Individual rejection list entries can override this message.', 'systema-order-address-rejection' ); ?></p>

            <textarea id="soar-display-message" class="large-text" rows="4"><?php echo esc_textarea( get_option( 'soar_display_message', 'Your order could not be processed. Please contact support for assistance.' ) ); ?></textarea>

            <p>
                <button type="button" id="soar-save-message" class="button button-primary"><?php esc_html_e( 'Save Message', 'systema-order-address-rejection' ); ?></button>
            </p>

            <div id="soar-settings-message" style="display:none;" class="notice inline"></div>
        </div>

        <?php if ( function_exists( 'soar_render_licence_field' ) ) { soar_render_licence_field(); } ?>

    <?php elseif ( 'rejection-list' === $soar_current_tab ) : ?>

        <div class="soar-rejection-list">
            <h2><?php esc_html_e( 'Rejection List', 'systema-order-address-rejection' ); ?></h2>

            <div class="soar-list-controls" style="margin-bottom:15px;">
                <input type="text" id="soar-list-search" class="regular-text" placeholder="<?php esc_attr_e( 'Search addresses...', 'systema-order-address-rejection' ); ?>">
                <select id="soar-list-status">
                    <option value="active"><?php esc_html_e( 'Active', 'systema-order-address-rejection' ); ?></option>
                    <option value="inactive"><?php esc_html_e( 'Inactive', 'systema-order-address-rejection' ); ?></option>
                    <option value="all"><?php esc_html_e( 'All', 'systema-order-address-rejection' ); ?></option>
                </select>
                <button type="button" id="soar-list-refresh" class="button"><?php esc_html_e( 'Search', 'systema-order-address-rejection' ); ?></button>
            </div>

            <table class="wp-list-table widefat fixed striped" id="soar-rejection-table">
                <thead>
                    <tr>
                        <th><?php esc_html_e( 'ID', 'systema-order-address-rejection' ); ?></th>
                        <th><?php esc_html_e( 'Address', 'systema-order-address-rejection' ); ?></th>
                        <th><?php esc_html_e( 'Type', 'systema-order-address-rejection' ); ?></th>
                        <th><?php esc_html_e( 'Reason', 'systema-order-address-rejection' ); ?></th>
                        <th><?php esc_html_e( 'Source Order', 'systema-order-address-rejection' ); ?></th>
                        <th><?php esc_html_e( 'Status', 'systema-order-address-rejection' ); ?></th>
                        <th><?php esc_html_e( 'Added', 'systema-order-address-rejection' ); ?></th>
                        <th><?php esc_html_e( 'Actions', 'systema-order-address-rejection' ); ?></th>
                    </tr>
                </thead>
                <tbody id="soar-rejection-tbody">
                    <tr><td colspan="8"><?php esc_html_e( 'Loading...', 'systema-order-address-rejection' ); ?></td></tr>
                </tbody>
            </table>

            <div id="soar-list-pagination" class="tablenav bottom" style="margin-top:10px;"></div>
        </div>

    <?php elseif ( 'audit-log' === $soar_current_tab ) : ?>

        <div class="soar-audit-log">
            <h2><?php esc_html_e( 'Audit Log', 'systema-order-address-rejection' ); ?></h2>

            <div class="soar-log-controls" style="margin-bottom:15px;">
                <select id="soar-log-event-type">
                    <option value=""><?php esc_html_e( 'All Events', 'systema-order-address-rejection' ); ?></option>
                    <option value="checkout_rejected"><?php esc_html_e( 'Checkout Rejected', 'systema-order-address-rejection' ); ?></option>
                    <option value="address_added"><?php esc_html_e( 'Address Added', 'systema-order-address-rejection' ); ?></option>
                    <option value="address_removed"><?php esc_html_e( 'Address Removed', 'systema-order-address-rejection' ); ?></option>
                    <option value="address_edited"><?php esc_html_e( 'Address Edited', 'systema-order-address-rejection' ); ?></option>
                </select>
                <input type="date" id="soar-log-date-from" placeholder="<?php esc_attr_e( 'From', 'systema-order-address-rejection' ); ?>">
                <input type="date" id="soar-log-date-to" placeholder="<?php esc_attr_e( 'To', 'systema-order-address-rejection' ); ?>">
                <button type="button" id="soar-log-refresh" class="button"><?php esc_html_e( 'Filter', 'systema-order-address-rejection' ); ?></button>
            </div>

            <table class="wp-list-table widefat fixed striped" id="soar-audit-table">
                <thead>
                    <tr>
                        <th><?php esc_html_e( 'Date', 'systema-order-address-rejection' ); ?></th>
                        <th><?php esc_html_e( 'Event', 'systema-order-address-rejection' ); ?></th>
                        <th><?php esc_html_e( 'Order', 'systema-order-address-rejection' ); ?></th>
                        <th><?php esc_html_e( 'Customer', 'systema-order-address-rejection' ); ?></th>
                        <th><?php esc_html_e( 'Address Type', 'systema-order-address-rejection' ); ?></th>
                        <th><?php esc_html_e( 'Reason', 'systema-order-address-rejection' ); ?></th>
                        <th><?php esc_html_e( 'User', 'systema-order-address-rejection' ); ?></th>
                    </tr>
                </thead>
                <tbody id="soar-audit-tbody">
                    <tr><td colspan="7"><?php esc_html_e( 'Loading...', 'systema-order-address-rejection' ); ?></td></tr>
                </tbody>
            </table>

            <div id="soar-log-pagination" class="tablenav bottom" style="margin-top:10px;"></div>
        </div>

    <?php endif; ?>

    </div>
</div>
