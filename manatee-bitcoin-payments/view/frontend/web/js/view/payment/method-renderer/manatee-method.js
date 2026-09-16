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
            return this.item.method;
        },

        getTitle: function () {
            return window.checkoutConfig.payment[this.getCode()].title;
        },

        getDescription: function () {
            return window.checkoutConfig.payment[this.getCode()].description;
        },

        isTestMode: function () {
            return ['test', 'stagenet'].indexOf(window.checkoutConfig.payment[this.getCode()].environment) !== -1;
        },

        afterPlaceOrder: function () {
            window.location.replace(window.checkoutConfig.payment[this.getCode()].instructionsUrl);
        }
    });
});
