( function ( $ ) {
    'use strict';

    $( document ).ready( function () {
        initSettingsHandlers();
        initRejectionListHandlers();
        initAuditLogHandlers();
        initLicenseHandlers();

        // Auto-load data on list/log tabs
        if ( $( '#soar-rejection-tbody' ).length ) {
            loadRejectionList();
        }
        if ( $( '#soar-audit-tbody' ).length ) {
            loadAuditLog();
        }
    } );

    // -------------------------------------------------------------------------
    // Settings tab
    // -------------------------------------------------------------------------

    function initSettingsHandlers() {
        $( '#soar-add-reason' ).on( 'click', function () {
            $( '#soar-reasons-list' ).append(
                '<div class="soar-reason-row" style="margin-bottom:5px;">' +
                '<input type="text" class="soar-reason-input regular-text" value="">' +
                ' <button type="button" class="button soar-remove-reason">&times;</button>' +
                '</div>'
            );
        } );

        $( document ).on( 'click', '.soar-remove-reason', function () {
            $( this ).closest( '.soar-reason-row' ).remove();
        } );

        $( '#soar-save-reasons' ).on( 'click', function () {
            var reasons = [];
            $( '.soar-reason-input' ).each( function () {
                var val = $( this ).val().trim();
                if ( val ) {
                    reasons.push( val );
                }
            } );

            $.ajax( {
                url:  soarAdmin.ajaxUrl,
                type: 'POST',
                data: {
                    action:  'soar_save_reject_reasons',
                    nonce:   soarAdmin.nonce,
                    reasons: JSON.stringify( reasons ),
                },
                success: function ( response ) {
                    showSettingsMessage( response.success ? response.data.message : response.data.message, response.success ? 'success' : 'error' );
                },
                error: function () {
                    showSettingsMessage( soarAdmin.strings.networkError, 'error' );
                },
            } );
        } );

        $( '#soar-save-message' ).on( 'click', function () {
            $.ajax( {
                url:  soarAdmin.ajaxUrl,
                type: 'POST',
                data: {
                    action:  'soar_save_display_message',
                    nonce:   soarAdmin.nonce,
                    message: $( '#soar-display-message' ).val(),
                },
                success: function ( response ) {
                    showSettingsMessage( response.success ? response.data.message : response.data.message, response.success ? 'success' : 'error' );
                },
                error: function () {
                    showSettingsMessage( soarAdmin.strings.networkError, 'error' );
                },
            } );
        } );
    }

    function showSettingsMessage( message, type ) {
        var $msg = $( '#soar-settings-message' );
        $msg.removeClass( 'notice-success notice-error' )
            .addClass( type === 'success' ? 'notice-success' : 'notice-error' )
            .html( '<p>' + message + '</p>' )
            .show();
        setTimeout( function () { $msg.fadeOut(); }, 3000 );
    }

    // -------------------------------------------------------------------------
    // Rejection List tab
    // -------------------------------------------------------------------------

    var rejectionListPage = 1;

    function initRejectionListHandlers() {
        $( '#soar-list-refresh' ).on( 'click', function () {
            rejectionListPage = 1;
            loadRejectionList();
        } );

        $( '#soar-list-search' ).on( 'keypress', function ( e ) {
            if ( e.which === 13 ) {
                rejectionListPage = 1;
                loadRejectionList();
            }
        } );
    }

    function loadRejectionList() {
        var $tbody = $( '#soar-rejection-tbody' );
        $tbody.html( '<tr><td colspan="8">Loading...</td></tr>' );

        $.ajax( {
            url:  soarAdmin.ajaxUrl,
            type: 'POST',
            data: {
                action:   'soar_get_rejection_list',
                nonce:    soarAdmin.nonce,
                page:     rejectionListPage,
                per_page: 20,
                search:   $( '#soar-list-search' ).val(),
                status:   $( '#soar-list-status' ).val(),
            },
            success: function ( response ) {
                if ( ! response.success || ! response.data.items.length ) {
                    $tbody.html( '<tr><td colspan="8">No entries found.</td></tr>' );
                    $( '#soar-list-pagination' ).empty();
                    return;
                }

                var html = '';
                $.each( response.data.items, function ( i, item ) {
                    var addr = item.address_line_1;
                    if ( item.address_line_2 ) addr += ', ' + item.address_line_2;
                    addr += ', ' + item.city + ', ' + item.state + ' ' + item.postcode + ' ' + item.country;

                    var itemId      = parseInt( item.id, 10 ) || 0;
                    var orderId     = parseInt( item.source_order_id, 10 ) || 0;
                    var statusLabel = parseInt( item.is_active, 10 ) ? '<span style="color:green;">Active</span>' : '<span style="color:#999;">Inactive</span>';
                    var orderLink   = orderId ? '<a href="' + ajaxurl.replace( 'admin-ajax.php', 'post.php?post=' + orderId + '&action=edit' ) + '">#' + orderId + '</a>' : '—';

                    html += '<tr>';
                    html += '<td>' + itemId + '</td>';
                    html += '<td>' + escHtml( addr ) + '</td>';
                    html += '<td>' + escHtml( item.address_type ) + '</td>';
                    html += '<td>' + escHtml( item.reject_reason ) + '</td>';
                    html += '<td>' + orderLink + '</td>';
                    html += '<td>' + statusLabel + '</td>';
                    html += '<td>' + escHtml( item.created_at ) + '</td>';
                    html += '<td>';
                    if ( parseInt( item.is_active, 10 ) ) {
                        html += '<button type="button" class="button button-small soar-delete-entry" data-id="' + itemId + '">Remove</button>';
                    }
                    html += '</td>';
                    html += '</tr>';
                } );

                $tbody.html( html );
                renderPagination( '#soar-list-pagination', response.data, function ( page ) {
                    rejectionListPage = page;
                    loadRejectionList();
                } );

                // Bind delete buttons
                $( '.soar-delete-entry' ).off( 'click' ).on( 'click', function () {
                    var entryId = $( this ).data( 'id' );
                    if ( ! confirm( soarAdmin.strings.confirmDelete ) ) return;

                    $.ajax( {
                        url:  soarAdmin.ajaxUrl,
                        type: 'POST',
                        data: {
                            action:   'soar_delete_rejection_entry',
                            nonce:    soarAdmin.nonce,
                            entry_id: entryId,
                        },
                        success: function () {
                            loadRejectionList();
                        },
                    } );
                } );
            },
            error: function () {
                $tbody.html( '<tr><td colspan="8">Error loading data.</td></tr>' );
            },
        } );
    }

    // -------------------------------------------------------------------------
    // Audit Log tab
    // -------------------------------------------------------------------------

    var auditLogPage = 1;

    function initAuditLogHandlers() {
        $( '#soar-log-refresh' ).on( 'click', function () {
            auditLogPage = 1;
            loadAuditLog();
        } );
    }

    function loadAuditLog() {
        var $tbody = $( '#soar-audit-tbody' );
        $tbody.html( '<tr><td colspan="7">Loading...</td></tr>' );

        $.ajax( {
            url:  soarAdmin.ajaxUrl,
            type: 'POST',
            data: {
                action:     'soar_get_audit_log',
                nonce:      soarAdmin.nonce,
                page:       auditLogPage,
                per_page:   20,
                event_type: $( '#soar-log-event-type' ).val(),
                date_from:  $( '#soar-log-date-from' ).val(),
                date_to:    $( '#soar-log-date-to' ).val(),
            },
            success: function ( response ) {
                if ( ! response.success || ! response.data.items.length ) {
                    $tbody.html( '<tr><td colspan="7">No entries found.</td></tr>' );
                    $( '#soar-log-pagination' ).empty();
                    return;
                }

                var html = '';
                $.each( response.data.items, function ( i, item ) {
                    var eventLabel = item.event_type.replace( /_/g, ' ' ).replace( /\b\w/g, function ( l ) { return l.toUpperCase(); } );
                    var logOrderId      = parseInt( item.order_id, 10 ) || 0;
                    var logCustomerId   = parseInt( item.customer_id, 10 ) || 0;
                    var logAdminId      = parseInt( item.admin_user_id, 10 ) || 0;
                    var orderLink       = logOrderId ? '<a href="' + ajaxurl.replace( 'admin-ajax.php', 'post.php?post=' + logOrderId + '&action=edit' ) + '">#' + logOrderId + '</a>' : '—';
                    var customerDisplay = logCustomerId ? '#' + logCustomerId : 'Guest';
                    var adminDisplay    = logAdminId ? '#' + logAdminId : '—';

                    html += '<tr>';
                    html += '<td>' + escHtml( item.created_at ) + '</td>';
                    html += '<td>' + escHtml( eventLabel ) + '</td>';
                    html += '<td>' + orderLink + '</td>';
                    html += '<td>' + escHtml( customerDisplay ) + '</td>';
                    html += '<td>' + escHtml( item.address_type || '—' ) + '</td>';
                    html += '<td>' + escHtml( item.reject_reason || '—' ) + '</td>';
                    html += '<td>' + escHtml( adminDisplay ) + '</td>';
                    html += '</tr>';
                } );

                $tbody.html( html );
                renderPagination( '#soar-log-pagination', response.data, function ( page ) {
                    auditLogPage = page;
                    loadAuditLog();
                } );
            },
            error: function () {
                $tbody.html( '<tr><td colspan="7">Error loading data.</td></tr>' );
            },
        } );
    }

    // -------------------------------------------------------------------------
    // License handlers
    // -------------------------------------------------------------------------

    function initLicenseHandlers() {
        $( '#soar-activate-btn' ).on( 'click', function () {
            var key   = $( '#soar-license-key' ).val().trim();
            var email = $( '#soar-license-email' ).val().trim();

            if ( ! key || ! email ) {
                showLicenseMessage( soarAdmin.strings.keyEmailRequired, 'error' );
                return;
            }

            $.ajax( {
                url:  soarAdmin.ajaxUrl,
                type: 'POST',
                data: {
                    action:      'soar_activate_license',
                    nonce:       $( '#soar-license-nonce' ).val(),
                    licence_key: key,
                    email:       email,
                },
                success: function ( response ) {
                    showLicenseMessage( response.success ? response.data.message : response.data.message, response.success ? 'success' : 'error' );
                    if ( response.success ) {
                        setTimeout( function () { location.reload(); }, 1500 );
                    }
                },
                error: function () {
                    showLicenseMessage( soarAdmin.strings.networkError, 'error' );
                },
            } );
        } );

        $( '#soar-deactivate-btn' ).on( 'click', function () {
            $.ajax( {
                url:  soarAdmin.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'soar_deactivate_license',
                    nonce:  $( '#soar-license-nonce' ).val(),
                },
                success: function () {
                    location.reload();
                },
            } );
        } );

        $( '#soar-check-btn' ).on( 'click', function () {
            $.ajax( {
                url:  soarAdmin.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'soar_check_license',
                    nonce:  $( '#soar-license-nonce' ).val(),
                },
                success: function ( response ) {
                    showLicenseMessage( response.success ? response.data.message : response.data.message, response.success ? 'success' : 'error' );
                },
            } );
        } );
    }

    function showLicenseMessage( message, type ) {
        var $msg = $( '#soar-license-message' );
        $msg.removeClass( 'notice-success notice-error' )
            .addClass( 'notice ' + ( type === 'success' ? 'notice-success' : 'notice-error' ) )
            .html( '<p>' + message + '</p>' )
            .show();
    }

    // -------------------------------------------------------------------------
    // Utilities
    // -------------------------------------------------------------------------

    function escHtml( str ) {
        if ( ! str ) return '';
        var div = document.createElement( 'div' );
        div.appendChild( document.createTextNode( str ) );
        return div.innerHTML;
    }

    function renderPagination( selector, data, callback ) {
        var $el   = $( selector );
        var pages = data.pages || 1;
        var page  = data.page || 1;

        if ( pages <= 1 ) {
            $el.empty();
            return;
        }

        var html = '<span class="displaying-num">' + data.total + ' items</span> ';
        html += '<span class="pagination-links">';

        if ( page > 1 ) {
            html += '<a class="button soar-page-btn" data-page="' + ( page - 1 ) + '">&laquo; Prev</a> ';
        }

        html += ' Page ' + page + ' of ' + pages + ' ';

        if ( page < pages ) {
            html += '<a class="button soar-page-btn" data-page="' + ( page + 1 ) + '">Next &raquo;</a>';
        }

        html += '</span>';
        $el.html( html );

        $el.find( '.soar-page-btn' ).on( 'click', function () {
            callback( parseInt( $( this ).data( 'page' ) ) );
        } );
    }

} )( jQuery );
