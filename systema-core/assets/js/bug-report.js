            jQuery(document).ready(function($) {
                var modal = $('#systema-bug-report-modal');
                var btn = $('#systema-bug-report-btn');
                var closeBtn = $('.systema-modal-close');
                var form = $('#systema-bug-report-form');
                var messageDiv = $('#systema-bug-report-message');
                var spinner = $('.systema-form-spinner');

                // Open modal
                btn.on('click', function() {
                    modal.fadeIn(200);
                });

                // Close modal
                closeBtn.on('click', function() {
                    modal.fadeOut(200);
                });

                // Close modal when clicking outside
                modal.on('click', function(e) {
                    if (e.target === this) {
                        modal.fadeOut(200);
                    }
                });

                // Close modal on escape key
                $(document).on('keydown', function(e) {
                    if (e.key === 'Escape' && modal.is(':visible')) {
                        modal.fadeOut(200);
                    }
                });

                // Handle form submission
                form.on('submit', function(e) {
                    e.preventDefault();

                    var submitBtn = form.find('button[type="submit"]');
                    submitBtn.prop('disabled', true);
                    spinner.addClass('is-active');
                    messageDiv.hide();

                    $.ajax({
                        url: ajaxurl,
                        type: 'POST',
                        data: {
                            action: 'systema_submit_bug_report',
                            bug_name: $('#systema-bug-name').val(),
                            bug_email: $('#systema-bug-email').val(),
                            bug_domain: $('#systema-bug-domain').val(),
                            bug_plugin: $('#systema-bug-plugin').val(),
                            bug_description: $('#systema-bug-description').val(),
                            systema_bug_report_nonce: $('#systema_bug_report_nonce').val()
                        },
                        success: function(response) {
                            spinner.removeClass('is-active');
                            submitBtn.prop('disabled', false);

                            if (response.success) {
                                messageDiv.removeClass('error').addClass('success')
                                    .html(response.data.message).fadeIn();
                                form[0].reset();
                                // Close modal after 3 seconds on success
                                setTimeout(function() {
                                    modal.fadeOut(200);
                                    messageDiv.hide();
                                }, 3000);
                            } else {
                                messageDiv.removeClass('success').addClass('error')
                                    .html(response.data.message).fadeIn();
                            }
                        },
                        error: function() {
                            spinner.removeClass('is-active');
                            submitBtn.prop('disabled', false);
                            messageDiv.removeClass('success').addClass('error')
                                .html(SystemaBugReport.errorMsg).fadeIn();
                        }
                    });
                });
            });
