/**
 * SMSTunnel setup alert (Dashboard and Plugins screens).
 *
 * WordPress adds the close button to the alert and hides it. This tells the site, so the alert
 * stays hidden for this administrator for 7 days.
 */
(function($) {
    'use strict';

    if (typeof smstunnelSetupNotice === 'undefined') {
        return;
    }

    $(document).on('click', '.smstunnel-setup-notice .notice-dismiss', function() {
        $.post(smstunnelSetupNotice.ajaxUrl, {
            action: smstunnelSetupNotice.action,
            nonce: smstunnelSetupNotice.nonce,
            state: $(this).closest('.smstunnel-setup-notice').attr('data-state')
        });
    });
})(jQuery);
