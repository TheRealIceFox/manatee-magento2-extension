# Manatee Crypto Payments for Magento 2

[![Tests](https://github.com/TheRealIceFox/manatee-magento2-extension/actions/workflows/tests.yml/badge.svg?branch=main)](https://github.com/TheRealIceFox/manatee-magento2-extension/actions/workflows/tests.yml)
[![Module license: MIT](https://img.shields.io/badge/module%20license-MIT-blue?style=flat-square)](manatee-bitcoin-payments/LICENSE)
[![PHP: 8.3 or 8.4](https://img.shields.io/badge/PHP-8.3%20%7C%208.4-777BB4?style=flat-square&logo=php&logoColor=white)](manatee-bitcoin-payments/composer.json)
[![Magento Open Source: 2.4.8](https://img.shields.io/badge/Magento%20Open%20Source-2.4.8-EE672F?style=flat-square&logo=magento&logoColor=white)](#requirements)

Accept on-chain Bitcoin (BTC), Bitcoin Cash (BCH), and Monero (XMR) payments in
Magento Open Source through the Manatee Payment API. Each currency appears as a
separate payment method at checkout. The module displays the payment address,
exact amount, expiry, and QR code, then updates the order from signed webhooks.

## Requirements

- Magento Open Source 2.4.8 with PHP 8.3 or 8.4
- A Manatee API key and matching webhook secret for each enabled payment method
- A configured receive wallet on the selected network for Monero

## Installation

Place [`manatee-bitcoin-payments/`](manatee-bitcoin-payments/) in your Magento
installation as `app/code/Manatee/BitcoinPayments`. From the Magento root, install
the QR code dependency and enable the module:

```sh
composer require chillerlan/php-qrcode:^5.0
bin/magento module:enable Manatee_BitcoinPayments --clear-static-content
bin/magento setup:upgrade
bin/magento cache:flush
```

The module also has Composer metadata for package installation. It is not yet
published as a Composer package.

## Configuration

Open **Stores > Configuration > Sales > Payment Methods** and configure each
currency you want to offer. Set the API base URL, environment, API key, webhook
secret, required confirmations, and payment expiry. Save the settings before
using **Test saved API configuration**. The settings page shows account usage
and active webhook capacity for each saved API key.

BTC and BCH use separate Test or Live credentials. XMR uses separate Stagenet,
Regtest, or Mainnet credentials. XMR appears at checkout only when the receive
wallet is configured, synchronized, and on the selected network. Magento stores
API keys and webhook secrets in encrypted configuration fields.

The default webhook URL for store ID `1` is:

```text
https://your-shop.example/manatee/webhook/index/store/1
```

Use the URL for the relevant store when registering a webhook in Manatee. The
module verifies the event signature, timestamp, currency, and network before
changing an order. Webhook delivery must be able to reach the shop over HTTPS.

## Payment behavior

The customer sees payment instructions after placing the order. The page reads
the current payment state from Magento; signed webhooks update that state. A
confirmed payment creates and pays an invoice. An expired, failed, or cancelled
unpaid payment cancels the order. Payments detected after an order has already
been cancelled are recorded for manual review and do not reopen it automatically.

The module does not ask for or store wallet seed phrases or private keys. On
multi-node Magento installations, configure a shared lock backend so webhook
events for the same payment are processed in order.

## License

The Magento module is licensed under [MIT](manatee-bitcoin-payments/LICENSE).
