( function ( $ ) {
    'use strict';

    $( document ).ready( function () {
        $( '#soar-submit-rejection' ).on( 'click', submitRejection );
    } );

    function submitRejection() {
        var reason      = $( '#soar-reject-reason' ).val();
        var addBilling  = $( '#soar-add-billing' ).is( ':checked' ) ? '1' : '0';
        var addShipping = $( '#soar-add-shipping' ).is( ':checked' ) ? '1' : '0';
        var orderId     = $( '#soar-order-id' ).val();

        if ( ! reason ) {
            showMessage( soarMetaBox.strings.selectReason, 'error' );
            return;
        }

        if ( addBilling === '0' && addShipping === '0' ) {
            showMessage( soarMetaBox.strings.selectAddress, 'error' );
            return;
        }

        var $btn = $( '#soar-submit-rejection' );
        $btn.prop( 'disabled', true ).text( 'Processing...' );

        $.ajax( {
            url:  soarMetaBox.ajaxUrl,
            type: 'POST',
            data: {
                action:       'soar_add_address_to_rejection_list',
                nonce:        soarMetaBox.nonce,
                order_id:     orderId,
                reason:       reason,
                add_billing:  addBilling,
                add_shipping: addShipping,
            },
            success: function ( response ) {
                if ( response.success ) {
                    showMessage( response.data.message, 'success' );
                    setTimeout( function () { location.reload(); }, 1500 );
                } else {
                    showMessage( response.data.message, 'error' );
                    $btn.prop( 'disabled', false ).text( 'Add to Rejection List' );
                }
            },
            error: function () {
                showMessage( soarMetaBox.strings.error, 'error' );
                $btn.prop( 'disabled', false ).text( 'Add to Rejection List' );
            },
        } );
    }

    function showMessage( message, type ) {
        var $msg = $( '#soar-meta-box-message' );
        var cls  = type === 'success' ? 'notice-success' : 'notice-error';
        $msg.removeClass( 'notice-success notice-error' )
            .addClass( 'notice ' + cls )
            .html( '<p>' + message + '</p>' )
            .css( { 'margin-top': '10px', 'padding': '8px 12px' } )
            .show();
    }

} )( jQuery );
