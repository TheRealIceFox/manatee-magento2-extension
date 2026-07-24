define([
    'Magento_Checkout/js/view/payment/default'
], function (Component) {
    'use strict';

    return Component.extend({
        defaults: {
            template: 'Manatee_BitcoinPayments/payment/manatee'
        },

        redirectAfterPlaceOrder: false,

        getCode: function () {
            return 'manatee_bitcoin';
        },

        getTitle: function () {
            return window.checkoutConfig.payment.manatee_bitcoin.title;
        },

        getDescription: function () {
            return window.checkoutConfig.payment.manatee_bitcoin.description;
        },

        isTestMode: function () {
            return window.checkoutConfig.payment.manatee_bitcoin.environment === 'test';
        },

        afterPlaceOrder: function () {
            window.location.replace(window.checkoutConfig.payment.manatee_bitcoin.instructionsUrl);
        }
    });
});
