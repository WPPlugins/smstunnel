/**
 * SMSTunnel Admin Settings JavaScript
 * Handles test connection, API key, and E2E pairing functionality
 */
(function($) {
    'use strict';

    // Ensure smstunnelAdmin is available
    if (typeof smstunnelAdmin === 'undefined') {
        console.error('smstunnelAdmin not defined');
        return;
    }

    var i18n = smstunnelAdmin.i18n || {};

    // Show a fresh phone status in the connection box at the top of the page, without reloading it
    // (a reload would lose settings not saved yet).
    function updateConnectionBox(status) {
        var tone = (smstunnelAdmin.tones || {})[status.tone];
        var $box = $('#smstunnel-connection-box');
        if (!tone || !$box.length) {
            return;
        }
        $box.css({ 'background': tone.background, 'border-color': tone.border });
        $('#smstunnel-connection-icon').attr('class', 'dashicons ' + tone.icon).css('color', tone.color);
        $('#smstunnel-connection-title').text(status.title).css('color', tone.color);
        $('#smstunnel-connection-text').text(status.text).toggle(status.text !== '');
    }

    $(function() {
        // Test Connection button
        $('#smstunnel-test-connection').on('click', function() {
            var $btn = $(this);
            var $result = $('#smstunnel-test-result');

            $btn.prop('disabled', true);
            $result.empty().append($('<span style="color:blue;"></span>').text(i18n.testing || 'Testing...'));

            $.post(smstunnelAdmin.ajaxUrl, {
                action: 'smstunnel_test_connection',
                nonce: smstunnelAdmin.nonce
            }, function(response) {
                $btn.prop('disabled', false);
                if (response.success) {
                    var $span = $('<span style="color:green;"></span>').text(response.data.message);
                    $result.empty().append($span);
                } else {
                    var errorMsg = (response.data ? response.data.message : 'Error');
                    var $span = $('<span style="color:red;"></span>').text(errorMsg);
                    $result.empty().append($span);
                }
                if (response.data && response.data.status) {
                    updateConnectionBox(response.data.status);
                }
            }).fail(function() {
                $btn.prop('disabled', false);
                $result.empty().append($('<span style="color:red;"></span>').text(i18n.requestFailed || 'Request failed.'));
            });
        });

        // API Key connect button
        var $apiKeyInput = $('#smstunnel-api-key-input');
        var $apiKeyConnect = $('#smstunnel-api-key-connect');
        var $apiKeyStatus = $('#smstunnel-api-key-status');
        var $apiKeyHidden = $('#smstunnel-api-key-hidden');

        // Enable/disable connect button based on input
        $apiKeyInput.on('input', function() {
            var val = $(this).val().trim();
            $apiKeyConnect.prop('disabled', val.length < 10);
            $apiKeyStatus.empty();
        });

        // Connect button click
        $apiKeyConnect.on('click', function() {
            var apiKey = $apiKeyInput.val().trim();
            if (!apiKey) return;

            var $btn = $(this);
            $btn.prop('disabled', true);
            $apiKeyStatus.empty().append($('<span style="color:blue;"></span>').text(i18n.connecting || 'Connecting...'));

            $.ajax({
                url: smstunnelAdmin.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'smstunnel_verify_api_key',
                    nonce: smstunnelAdmin.nonce,
                    api_key: apiKey
                },
                success: function(response) {
                    if (response.success) {
                        $apiKeyStatus.empty().append($('<span style="color:green;"></span>').text(i18n.connected || 'Connected! Reloading...'));
                        $apiKeyHidden.val(apiKey);
                        setTimeout(function() {
                            window.location.reload();
                        }, 1000);
                    } else {
                        var errorMsg = response.data ? response.data.message : (i18n.connectionFailed || 'Connection failed');
                        $apiKeyStatus.empty().append($('<span style="color:red;"></span>').text(errorMsg));
                        $btn.prop('disabled', false);
                    }
                },
                error: function() {
                    $apiKeyStatus.empty().append($('<span style="color:red;"></span>').text(i18n.requestFailed || 'Request failed.'));
                    $btn.prop('disabled', false);
                }
            });
        });

        // E2E Pairing functionality
        var pairingToken = null;
        var pollInterval = null;

        // Start E2E Pairing button
        $('#smstunnel-start-e2e').on('click', function() {
            var $btn = $(this);
            var $qrContainer = $('#smstunnel-e2e-qr');
            var $status = $('#smstunnel-e2e-status');

            $btn.prop('disabled', true).text(i18n.starting || 'Starting...');
            $status.empty();

            $.ajax({
                url: smstunnelAdmin.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'smstunnel_e2e_start',
                    nonce: smstunnelAdmin.nonce
                },
                success: function(response) {
                    if (response.success) {
                        pairingToken = response.data.token;
                        var qrData = response.data.qrData;

                        // Generate QR code using local library
                        $qrContainer.empty();
                        var qrWrapper = $('<div></div>').css({
                            'background': 'white',
                            'padding': '15px',
                            'display': 'inline-block',
                            'border-radius': '8px'
                        });
                        var qrDiv = $('<div></div>').attr('id', 'smstunnel-e2e-qrcode');
                        qrWrapper.append(qrDiv);
                        $qrContainer.append(qrWrapper);

                        if (typeof QRCode !== 'undefined') {
                            new QRCode(document.getElementById('smstunnel-e2e-qrcode'), {
                                text: qrData,
                                width: 250,
                                height: 250,
                                colorDark: '#000000',
                                colorLight: '#ffffff',
                                correctLevel: QRCode.CorrectLevel.M
                            });
                        } else {
                            qrDiv.text('QR Code library not available');
                        }
                        $qrContainer.show();

                        var $waitDiv = $('<div style="padding: 10px; background: #fff3cd; border: 1px solid #ffc107; border-radius: 4px; margin-top: 10px;"></div>');
                        $waitDiv.append($('<strong></strong>').text(i18n.waitingForPhone || 'Waiting for phone...'));
                        $waitDiv.append('<br>');
                        $waitDiv.append($('<span style="font-size: 12px;"></span>').text(i18n.scanInstructions || 'Open SMSTunnel app → Settings → Encryption Settings → Scan E2E QR'));
                        $status.empty().append($waitDiv);

                        $btn.text(i18n.cancelPairing || 'Cancel Pairing').prop('disabled', false);
                        $btn.off('click').on('click', cancelPairing);

                        // Start polling for completion
                        startPolling();
                    } else {
                        var $span = $('<span style="color: red;"></span>').text(response.data.message);
                        $status.empty().append($span);
                        $btn.text(i18n.startE2EPairing || 'Start E2E Pairing').prop('disabled', false);
                    }
                },
                error: function() {
                    $status.empty().append($('<span style="color: red;"></span>').text(i18n.requestFailed || 'Request failed. Please try again.'));
                    $btn.text(i18n.startE2EPairing || 'Start E2E Pairing').prop('disabled', false);
                }
            });
        });

        function startPolling() {
            pollInterval = setInterval(function() {
                $.ajax({
                    url: smstunnelAdmin.ajaxUrl,
                    type: 'POST',
                    data: {
                        action: 'smstunnel_e2e_status',
                        nonce: smstunnelAdmin.nonce,
                        token: pairingToken
                    },
                    success: function(response) {
                        if (response.success) {
                            if (response.data.status === 'completed') {
                                // Success! Pairing complete
                                stopPolling();
                                $('#smstunnel-e2e-qr').hide();

                                var deviceName = response.data.deviceName || 'Phone';
                                var fingerprint = response.data.fingerprint || '';

                                var $container = $('<div style="padding: 15px; background: #e7f5e7; border: 1px solid #46b450; border-radius: 8px;"></div>');
                                var $title = $('<strong style="color: #2e7d32;"></strong>').text('✓ ' + (i18n.e2eComplete || 'E2E Pairing Complete!'));
                                var $device = $('<span style="font-size: 12px;"></span>').text((i18n.device || 'Device:') + ' ');
                                var $deviceName = $('<span style="font-size: 12px;"></span>').text(deviceName);
                                var $fpLabel = $('<code style="font-size: 11px;"></code>').text((i18n.fingerprint || 'Fingerprint:') + ' ');
                                var $fpValue = $('<span></span>').text(fingerprint);

                                $device.append($deviceName);
                                $fpLabel.append($fpValue);
                                $container.append($title).append('<br>').append($device).append('<br>').append($fpLabel);

                                var $refresh = $('<p style="margin-top: 10px; color: #2e7d32; font-weight: bold;"></p>').text(i18n.refreshing || 'Refreshing page...');
                                $('#smstunnel-e2e-status').empty().append($container).append($refresh);

                                // Reload page to show active state
                                setTimeout(function() {
                                    window.location.reload();
                                }, 1500);
                            }
                        } else {
                            if (response.data.expired) {
                                stopPolling();
                                cancelPairing();
                                $('#smstunnel-e2e-status').empty().append($('<span style="color: red;"></span>').text(i18n.pairingExpired || 'Pairing expired. Please try again.'));
                            }
                        }
                    }
                });
            }, 2000); // Poll every 2 seconds
        }

        function stopPolling() {
            if (pollInterval) {
                clearInterval(pollInterval);
                pollInterval = null;
            }
        }

        function cancelPairing() {
            stopPolling();
            pairingToken = null;
            $('#smstunnel-e2e-qr').hide().empty();
            $('#smstunnel-e2e-status').empty();
            var $btn = $('#smstunnel-start-e2e');
            $btn.empty().append('<svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor"><path d="M18 8h-1V6c0-2.76-2.24-5-5-5S7 3.24 7 6v2H6c-1.1 0-2 .9-2 2v10c0 1.1.9 2 2 2h12c1.1 0 2-.9 2-2V10c0-1.1-.9-2-2-2zm-6 9c-1.1 0-2-.9-2-2s.9-2 2-2 2 .9 2 2-.9 2-2 2zm3.1-9H8.9V6c0-1.71 1.39-3.1 3.1-3.1 1.71 0 3.1 1.39 3.1 3.1v2z"/></svg> ').append($('<span></span>').text(i18n.startE2EPairing || 'Start E2E Pairing'));
            $btn.off('click').on('click', function() { window.location.reload(); });
        }

        // Remove E2E pairing
        $('#smstunnel-remove-e2e').on('click', function() {
            if (!confirm(i18n.removeE2EConfirm || 'Are you sure you want to remove E2E encryption? Messages will no longer be encrypted.')) {
                return;
            }

            var $btn = $(this);
            $btn.prop('disabled', true).text(i18n.removing || 'Removing...');

            $.ajax({
                url: smstunnelAdmin.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'smstunnel_e2e_remove',
                    nonce: smstunnelAdmin.nonce
                },
                success: function(response) {
                    if (response.success) {
                        window.location.reload();
                    } else {
                        alert(response.data.message || 'Error');
                        $btn.prop('disabled', false).text(i18n.removeE2EPairing || 'Remove E2E Pairing');
                    }
                },
                error: function() {
                    alert(i18n.requestFailed || 'Request failed');
                    $btn.prop('disabled', false).text(i18n.removeE2EPairing || 'Remove E2E Pairing');
                }
            });
        });
    });
})(jQuery);
