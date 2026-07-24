define([
    'jquery',
    'mage/translate'
], function ($, $t) {
    'use strict';

    return function (config, element) {
        var button = $(element).find('[data-role="manatee-test-connection"]');
        var result = $(element).find('[data-role="manatee-test-result"]');

        button.on('click', function () {
            button.prop('disabled', true);
            result.text($t('Testing saved configuration...'));

            $.post(config.url, {form_key: config.formKey})
                .done(function (response) {
                    result.text(response.message || $t('Connection test completed.'));
                })
                .fail(function (xhr) {
                    var response = xhr.responseJSON || {};
                    result.text(response.message || $t('The Manatee API connection failed.'));
                })
                .always(function () {
                    button.prop('disabled', false);
                });
        });
    };
});
