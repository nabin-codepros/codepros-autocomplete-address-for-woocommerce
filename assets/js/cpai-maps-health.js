/* global cpaiMapsHealth, jQuery */
jQuery(function ($) {
    'use strict';

    // Persist dismissal of the Google Maps auth-failure notice (fire-and-forget).
    $(document).on('click', '#cpai-maps-auth-notice .notice-dismiss', function () {
        $.post(cpaiMapsHealth.ajaxurl, {
            action: 'cpai_dismiss_maps_notice',
            nonce:  cpaiMapsHealth.nonce
        });
    });
});
