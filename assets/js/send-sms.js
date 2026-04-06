/**
 * SMSTunnel Send SMS JavaScript
 *
 * @package SMSTunnel
 */

(function($) {
    'use strict';

    $(function() {
        var config = window.smstunnelSendSMS || {};

        $('#smstunnel-send-test-sms').on('click', function() {
            var $btn = $(this);
            var $result = $('#smstunnel-send-result');
            var phone = $('#sms-phone').val().trim();
            var message = $('#sms-message').val().trim();

            if (!phone || !message) {
                var $errorSpan = $('<span style="color:red;"></span>').text(config.strings.phoneMessageRequired);
                $result.empty().append($errorSpan);
                return;
            }

            $btn.prop('disabled', true);
            var $loadingSpan = $('<span style="color:blue;"></span>').text(config.strings.sending);
            $result.empty().append($loadingSpan);

            $.post(config.ajaxUrl, {
                action: 'smstunnel_send_sms',
                nonce: config.nonce,
                phone: phone,
                message: message
            }, function(response) {
                $btn.prop('disabled', false);
                if (response.success) {
                    var $span = $('<span style="color:green;"></span>').text(response.data.message);
                    $result.empty().append($span);
                    $('#sms-message').val('');
                } else {
                    var errorMsg = (response.data ? response.data.message : 'Error');
                    var $span = $('<span style="color:red;"></span>').text(errorMsg);
                    $result.empty().append($span);
                }
            }).fail(function() {
                $btn.prop('disabled', false);
                var $failSpan = $('<span style="color:red;"></span>').text(config.strings.requestFailed);
                $result.empty().append($failSpan);
            });
        });
    });
})(jQuery);
