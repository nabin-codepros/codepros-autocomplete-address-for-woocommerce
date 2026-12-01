/* global cpaiLicense, ajaxurl */
jQuery(function ($) {
    'use strict';

    var $msg = $('#cpai-license-message');

    // "Get Pro" badge on premium-only rows. Rendered here rather than via CSS
    // ::after because pseudo-elements cannot be links, and WooCommerce escapes
    // the checkbox title so the anchor cannot come from PHP either.
    if (cpaiLicense.purchaseUrl) {
        $('.cpai-pro-row th.titledesc').append(
            $('<a>', {
                'class': 'cpai-pro-badge',
                href:    cpaiLicense.purchaseUrl,
                target:  '_blank',
                rel:     'noopener noreferrer',
                text:    cpaiLicense.i18n.get_pro
            })
        );
    }

    function showMessage(text, isError) {
        $msg.text(text).css('color', isError ? '#cc1818' : '#2e7d32');
    }

    // Activate License
    $(document).on('click', '#cpai-activate-license-btn', function (e) {
        e.preventDefault();

        var $btn = $(this);
        var key  = $('#cpai_license_key').val();

        $btn.prop('disabled', true).text(cpaiLicense.i18n.activating);
        $msg.text('');

        $.post(cpaiLicense.ajaxurl, {
            action:      'cpai_activate_license',
            license_key: key,
            scope:       cpaiLicense.scope,
            nonce:       cpaiLicense.nonce
        })
        .done(function (res) {
            if (res.success) {
                location.reload();
            } else {
                showMessage(res.data.message, true);
                $btn.prop('disabled', false).text(cpaiLicense.i18n.activate);
            }
        })
        .fail(function () {
            showMessage(cpaiLicense.i18n.request_failed, true);
            $btn.prop('disabled', false).text(cpaiLicense.i18n.activate);
        });
    });

    // Deactivate License
    $(document).on('click', '#cpai-deactivate-license-btn', function (e) {
        e.preventDefault();

        if (!window.confirm(cpaiLicense.i18n.confirm_deactivate)) {
            return;
        }
        var $btn = $(this);
        $btn.prop('disabled', true).text(cpaiLicense.i18n.deactivating);
        $msg.text('');

        $.post(cpaiLicense.ajaxurl, {
            action: 'cpai_deactivate_license',
            scope:  cpaiLicense.scope,
            nonce:  cpaiLicense.nonce
        })
        .done(function () {
            location.reload();
        })
        .fail(function () {
            showMessage(cpaiLicense.i18n.request_failed, true);
            $btn.prop('disabled', false).text(cpaiLicense.i18n.deactivate);
        });
    });

    // Persist dismissal of the "license active" admin notice (fire-and-forget).
    $(document).on('click', '#cpai-license-active-notice .notice-dismiss', function () {
        $.post(cpaiLicense.ajaxurl, {
            action: 'cpai_dismiss_license_notice',
            nonce:  cpaiLicense.nonce
        });
    });
});
