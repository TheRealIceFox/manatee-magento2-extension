define([
    'jquery',
    'mage/translate'
], function ($, $t) {
    'use strict';

    var labels = {
        pending: [$t('Waiting for payment'), $t('No matching transaction has been detected yet.')],
        detected: [$t('Payment detected'), $t('The transaction was detected and is waiting for confirmations.')],
        confirmed: [$t('Payment confirmed'), $t('The order payment has been confirmed.')],
        expired: [$t('Payment expired'), $t('This payment request has expired.')],
        failed: [$t('Payment failed'), $t('The payment could not be completed.')],
        cancelled: [$t('Payment cancelled'), $t('This payment request was cancelled.')]
    };

    var allowedCurrentStatuses = {
        detected: ['pending', 'detected'],
        confirmed: ['pending', 'detected', 'confirmed'],
        expired: ['pending', 'expired'],
        failed: ['pending', 'detected', 'failed'],
        cancelled: ['pending', 'cancelled']
    };

    return function (config, element) {
        var root = $(element);
        var statusNode = root.find('[data-role="manatee-payment-status"]');
        var detailNode = root.find('[data-role="manatee-payment-detail"]');
        var cancelledNotice = root.find('[data-role="manatee-order-cancelled-notice"]');
        var stopped = false;
        var timer;
        var currentStatus = config.initialStatus || 'pending';

        function clearCancelledAfterPaymentNotice() {
            cancelledNotice
                .removeClass('message warning')
                .removeAttr('role')
                .empty();
        }

        function showCancelledAfterPaymentNotice(response) {
            var status = response.status || 'pending';
            var cancelled = response.order_cancelled_after_payment === true
                || (config.orderCancelledAfterPayment === true && ['detected', 'confirmed'].indexOf(status) !== -1);
            var asset = config.assetLabel || $t('crypto');
            var copy = status === 'detected'
                ? [$t('Order cancelled after payment was detected'), $t('Your %1 payment was detected, but this order was cancelled. Do not send another payment. Please contact the store; the payment must be reviewed manually and the store will advise you about a possible refund.').replace('%1', asset)]
                : status === 'confirmed'
                    ? [$t('Order cancelled after payment was confirmed'), $t('Your %1 payment was confirmed, but this order was cancelled. Do not send another payment. The store must review this payment manually. Please contact the store about fulfilment or a possible refund.').replace('%1', asset)]
                    : null;

            if (!cancelled || !copy) {
                clearCancelledAfterPaymentNotice();
                return false;
            }

            cancelledNotice
                .addClass('message warning')
                .attr('role', 'alert')
                .empty()
                .append($('<strong>').text(copy[0]))
                .append(' ')
                .append($('<span>').text(copy[1]));
            return true;
        }

        function update(response) {
            var nextStatus = response.status || 'pending';
            var allowedStatuses = allowedCurrentStatuses[nextStatus] || [];

            if (nextStatus !== currentStatus && allowedStatuses.indexOf(currentStatus) === -1) {
                return;
            }

            currentStatus = nextStatus;
            var copy = labels[currentStatus] || labels.pending;
            var cancelledAfterPayment = showCancelledAfterPaymentNotice(response);
            statusNode.text(copy[0]);
            detailNode.text(copy[1]);
            root.attr('data-payment-status', currentStatus);

            if (currentStatus === 'confirmed' && response.redirect_url && !cancelledAfterPayment) {
                stopped = true;
                window.setTimeout(function () {
                    window.location.replace(response.redirect_url);
                }, 900);
                return;
            }

            if (response.terminal) {
                stopped = true;
            }
        }

        function poll() {
            if (stopped || document.hidden) {
                return;
            }

            $.getJSON(config.statusUrl).done(update);
        }

        root.on('click', '[data-manatee-copy]', function () {
            var value = String($(this).attr('data-manatee-copy'));
            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(value);
            }
        });

        document.addEventListener('visibilitychange', function () {
            if (!document.hidden) {
                poll();
            }
        });

        update({
            status: currentStatus,
            terminal: currentStatus === 'confirmed',
            order_cancelled_after_payment: config.orderCancelledAfterPayment === true
        });
        poll();
        timer = window.setInterval(poll, Math.max(3000, Number(config.intervalMs) || 5000));
        window.addEventListener('beforeunload', function () {
            window.clearInterval(timer);
        });
    };
});
