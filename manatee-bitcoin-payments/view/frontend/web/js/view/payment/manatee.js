define([
    'uiComponent',
    'Magento_Checkout/js/model/payment/renderer-list'
], function (Component, rendererList) {
    'use strict';

    rendererList.push({
        type: 'manatee_bitcoin',
        component: 'Manatee_BitcoinPayments/js/view/payment/method-renderer/manatee-method'
    });
    rendererList.push({
        type: 'manatee_bitcoin_cash',
        component: 'Manatee_BitcoinPayments/js/view/payment/method-renderer/manatee-method'
    });
    rendererList.push({
        type: 'manatee_monero',
        component: 'Manatee_BitcoinPayments/js/view/payment/method-renderer/manatee-method'
    });

    return Component.extend({});
});
