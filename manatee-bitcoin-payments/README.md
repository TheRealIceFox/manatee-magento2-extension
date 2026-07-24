# Manatee Bitcoin Payments for Magento 2

Magento Open Source payment module for accepting non-custodial on-chain Bitcoin payments through the Manatee API.

## Requirements

- Magento Open Source 2.4.8
- PHP 8.3 or 8.4
- A network-scoped Manatee API key
- The matching Manatee webhook secret

## Installation

Install this directory as the Composer package `manatee/magento2-bitcoin-payments`, or place it in `app/code/Manatee/BitcoinPayments`. For an application-code installation, add the QR dependency to the Magento project:

```sh
composer require chillerlan/php-qrcode:^5.0
bin/magento module:enable Manatee_BitcoinPayments --clear-static-content
bin/magento setup:upgrade
bin/magento cache:flush
```

Configure the module under **Stores > Configuration > Sales > Payment Methods > Manatee Bitcoin Payments**.

The module never requests or stores wallet seed phrases or private keys. Signed timestamped webhooks update Magento orders, and invoices are created only after a confirmed payment event.

Full local-development and Docker instructions are provided in the repository-level README.
