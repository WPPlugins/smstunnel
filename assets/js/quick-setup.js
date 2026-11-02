/**
 * SMSTunnel Quick Setup JavaScript
 *
 * Uses v2 pairing tokens from smstunnel.io server
 * QR code works from both initial setup and Connections tab in the app
 */

(function($) {
    'use strict';

    var SMSTunnelQuickSetup = {
        pollInterval: null,
        pollDelay: 2000,
        maxPollTime: 300000,
        startTime: null,

        init: function() {
            this.startTime = Date.now();

            // A QR code kept from an earlier visit may have less than the usual 5 minutes left.
            var expiresIn = parseInt(smstunnelQuickSetup.expiresIn, 10);
            if (expiresIn > 0) {
                this.maxPollTime = Math.min(this.maxPollTime, expiresIn * 1000);
            }

            if (smstunnelQuickSetup.pairingError) {
                this.showError(smstunnelQuickSetup.pairingError + ' ' + smstunnelQuickSetup.strings.qrError);
                return;
            }

            this.generateQRCode();

            if (smstunnelQuickSetup.status === 'pending' && smstunnelQuickSetup.pairingToken) {
                this.startPolling();
            }

            $(document).on('click', '.smstunnel-reset-btn', this.handleReset.bind(this));
        },

        generateQRCode: function() {
            var container = document.getElementById('qrcode');
            if (!container || !smstunnelQuickSetup.qrData) {
                return;
            }

            while (container.firstChild) {
                container.removeChild(container.firstChild);
            }

            if (typeof QRCode !== 'undefined') {
                new QRCode(container, {
                    text: smstunnelQuickSetup.qrData,
                    width: 256,
                    height: 256,
                    colorDark: '#000000',
                    colorLight: '#ffffff',
                    correctLevel: QRCode.CorrectLevel.M
                });
            } else {
                var errorMsg = document.createElement('p');
                errorMsg.style.color = 'red';
                errorMsg.textContent = 'QR Code library not loaded. Please refresh the page.';
                container.appendChild(errorMsg);
            }
        },

        startPolling: function() {
            var self = this;

            if (this.pollInterval) {
                clearInterval(this.pollInterval);
            }

            this.checkStatus();

            this.pollInterval = setInterval(function() {
                if (Date.now() - self.startTime > self.maxPollTime) {
                    self.stopPolling();
                    self.showTimeout();
                    return;
                }
                self.checkStatus();
            }, this.pollDelay);
        },

        stopPolling: function() {
            if (this.pollInterval) {
                clearInterval(this.pollInterval);
                this.pollInterval = null;
            }
        },

        checkStatus: function() {
            var self = this;

            // Poll WordPress REST API with cache-busting
            $.ajax({
                url: smstunnelQuickSetup.rest_url + 'setup-status',
                method: 'GET',
                cache: false,
                data: { _t: Date.now() },
                beforeSend: function(xhr) {
                    xhr.setRequestHeader('X-WP-Nonce', smstunnelQuickSetup.nonce);
                },
                success: function(response) {
                    if (response.status === 'completed') {
                        self.stopPolling();
                        self.showSuccess(response.device_name);
                    } else if (response.status === 'error') {
                        self.stopPolling();
                        self.showError(response.error || smstunnelQuickSetup.strings.error);
                    }
                },
                error: function(xhr, status, error) {
                    console.log('SMSTunnel poll error:', status, error);
                }
            });
        },

        showSuccess: function(deviceName) {
            var $status = $('#setup-status');
            $status.removeClass('status-error').addClass('status-success');
            var $icon = $('<span class="status-icon dashicons dashicons-yes-alt"></span>');
            var $text = $('<span class="status-text"></span>');
            var statusText = smstunnelQuickSetup.strings.completed;
            if (deviceName) {
                statusText += ' - ' + smstunnelQuickSetup.strings.connected + ' ';
            }
            $text.text(statusText);
            if (deviceName) {
                $text.append($('<strong></strong>').text(deviceName));
            }
            $status.empty().append($icon).append($text);

            setTimeout(function() {
                window.location.reload();
            }, 2000);
        },

        showError: function(message) {
            var $status = $('#setup-status');
            $status.removeClass('status-success').addClass('status-error');
            var $icon = $('<span class="status-icon dashicons dashicons-warning"></span>');
            var $text = $('<span class="status-text"></span>').text(message);
            $status.empty().append($icon).append($text);
        },

        showTimeout: function() {
            var $status = $('#setup-status');
            $status.removeClass('status-success').addClass('status-error');
            var $icon = $('<span class="status-icon dashicons dashicons-clock"></span>');
            var $text = $('<span class="status-text"></span>');
            $text.text('QR code expired. ');
            $text.append($('<a href="#" class="smstunnel-reset-btn"></a>').text(smstunnelQuickSetup.strings.regenerate || 'Generate new code'));
            $status.empty().append($icon).append($text);
        },

        handleReset: function(e) {
            e.preventDefault();
            window.location.reload();
        }
    };

    $(document).ready(function() {
        SMSTunnelQuickSetup.init();
    });

})(jQuery);
