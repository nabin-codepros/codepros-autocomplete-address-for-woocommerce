/* global cpaiApiKeyVerify */
jQuery(function ($) {
    'use strict';

    var $msg = $('#cpai-verify-api-key-message');

    function showMessage(text, isError) {
        $msg.text(text).css('color', isError ? '#cc1818' : '#2e7d32');
    }

    $(document).on('click', '#cpai-verify-api-key-btn', function (e) {
        e.preventDefault();

        var $btn   = $(this);
        var $input = $('#cpai_autocomplete_api_key');
        var key    = $input.val();
        // The field shows the saved key masked. While it still holds exactly
        // that masked value, ask the server to verify the saved key instead
        // of sending the masked text.
        var masked = $input.attr('data-cpai-masked') || '';

        $msg.text('');

        if (!key) {
            showMessage(cpaiApiKeyVerify.i18n.empty_key, true);
            return;
        }

        var data = {
            action: 'cpai_verify_api_key',
            scope:  cpaiApiKeyVerify.scope,
            nonce:  cpaiApiKeyVerify.nonce
        };

        if (masked && key === masked) {
            data.use_saved = 1;
        } else {
            data.api_key = key;
        }

        $btn.prop('disabled', true).text(cpaiApiKeyVerify.i18n.verifying);

        $.post(cpaiApiKeyVerify.ajaxurl, data)
        .done(function (res) {
            showMessage(res.data.message, !res.success);
        })
        .fail(function () {
            showMessage(cpaiApiKeyVerify.i18n.request_failed, true);
        })
        .always(function () {
            $btn.prop('disabled', false).text(cpaiApiKeyVerify.i18n.verify);
        });
    });
});
