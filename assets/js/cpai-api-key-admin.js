/* global cpaiApiKeyVerify */
jQuery(function ($) {
    'use strict';

    var $msg = $('#cpai-verify-api-key-message');

    function showMessage(text, isError) {
        $msg.text(text).css('color', isError ? '#cc1818' : '#2e7d32');
    }

    $(document).on('click', '#cpai-verify-api-key-btn', function (e) {
        e.preventDefault();

        var $btn = $(this);
        var key  = $('#cpai_autocomplete_api_key').val();

        $msg.text('');

        if (!key) {
            showMessage(cpaiApiKeyVerify.i18n.empty_key, true);
            return;
        }

        $btn.prop('disabled', true).text(cpaiApiKeyVerify.i18n.verifying);

        $.post(cpaiApiKeyVerify.ajaxurl, {
            action:  'cpai_verify_api_key',
            api_key: key,
            scope:   cpaiApiKeyVerify.scope,
            nonce:   cpaiApiKeyVerify.nonce
        })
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
