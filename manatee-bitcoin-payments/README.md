# Manatee Crypto Payments for Magento 2

Magento Open Source payment module for accepting non-custodial on-chain Bitcoin (BTC), Bitcoin Cash (BCH), and Monero (XMR) payments through the Manatee API.

## Requirements

- Magento Open Source 2.4.8
- PHP 8.3 or 8.4
- Per-method network-scoped Manatee API key and matching webhook secret

## Installation

Install this directory as the Composer package `manatee/magento2-bitcoin-payments`, or place it in `app/code/Manatee/BitcoinPayments`. For an application-code installation, add the QR dependency to the Magento project:

```sh
composer require chillerlan/php-qrcode:^5.0
bin/magento module:enable Manatee_BitcoinPayments --clear-static-content
bin/magento setup:upgrade
bin/magento cache:flush
```

Configure Bitcoin, Bitcoin Cash, and/or Monero under **Stores > Configuration > Sales > Payment Methods**. XMR has dedicated Stagenet/Mainnet credentials and defaults to Stagenet. Its exact piconero amount is represented by a Monero URI QR code; the module never converts XMR into Bitcoin units.
XMR is offered only when the selected API key reports a configured and synchronized
receive wallet on the matching network. Each payment method also has a read-only
connection test and a cached account-usage overview. Regtest is available for
local XMR development.

The module never requests or stores wallet seed phrases or private keys. Signed timestamped webhooks update Magento orders idempotently, and invoices are created only after a confirmed payment event. A later detected or confirmed payment on a cancelled order remains visible for manual review.

Full local-development and Docker instructions are provided in the repository-level README.
