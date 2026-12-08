# Manatee Crypto Payments for Magento 2

[![Tests](https://github.com/TheRealIceFox/manatee-magento2-extension/actions/workflows/tests.yml/badge.svg?branch=main)](https://github.com/TheRealIceFox/manatee-magento2-extension/actions/workflows/tests.yml)
[![License: MIT](https://img.shields.io/badge/license-MIT-blue?style=flat-square)](LICENSE)
[![PHP: 8.3 or 8.4](https://img.shields.io/badge/PHP-8.3%20%7C%208.4-777BB4?style=flat-square&logo=php&logoColor=white)](manatee-bitcoin-payments/composer.json)
[![Magento Open Source: 2.4.8](https://img.shields.io/badge/Magento%20Open%20Source-2.4.8-EE672F?style=flat-square&logo=magento&logoColor=white)](#compatibility)

This directory contains a Magento Open Source payment extension for Bitcoin (BTC), Bitcoin Cash (BCH), and Monero (XMR) through the Manatee Payment API, plus a reproducible local Docker environment.

## Compatibility

- Magento Open Source 2.4.8
- PHP 8.3 and PHP 8.4
- MariaDB 11.4
- OpenSearch 2 or 3, depending on the selected Magento 2.4.8 patch release

The included development stack defaults to Magento Open Source 2.4.8-p4, PHP 8.4, MariaDB 11.4, and OpenSearch 3.
PHP 8.4 is the newest supported PHP version for Magento 2.4.8. PHP 8.5 requires
Magento 2.4.9 and a separate compatibility test of this extension; the Composer
constraint intentionally does not claim that support yet.

## Checkout Flow

1. The customer selects Bitcoin, Bitcoin Cash, or Monero as a distinct Magento payment method.
2. The module creates a payment through `POST /v1/btc/payments`, `POST /v1/bch/payments`, or `POST /v1/xmr/payments` while Magento places the order.
3. A stable key based on the Magento increment ID makes retries idempotent.
4. Magento stores the Manatee payment ID on the order payment and in `manatee_payment`.
5. The customer is redirected to a local instruction page containing the exact asset amount, address, expiry, and a locally rendered QR code. XMR is always shown as an exact piconero and XMR amount.
6. The page polls Magento for locally persisted status. Signed webhooks remain the authoritative state update path.
7. `payment.confirmed` creates and pays the Magento invoice. Terminal unpaid events cancel the order and restore Magento inventory.

No seed phrase or private key is stored in Magento or sent to Manatee.

## Module Installation

For application-code development, copy or link the module to:

```text
app/code/Manatee/BitcoinPayments
```

Install the QR dependency in the Magento project and enable the module:

```sh
composer require chillerlan/php-qrcode:^5.0
bin/magento module:enable Manatee_BitcoinPayments --clear-static-content
bin/magento setup:upgrade
bin/magento cache:flush
```

The module's own `composer.json` uses the `magento2-module` package type so it can later be distributed as a Composer package. Composer-based installation automatically resolves the QR dependency.

## Configuration

Open **Stores > Configuration > Sales > Payment Methods** and configure each required Manatee method:

- Enabled
- Checkout title and description
- Test or Live environment
- API base URL
- API key
- Webhook secret
- Optional webhook URL override
- Required confirmations (1–6 for BTC/BCH, 10–60 for XMR)
- Payment expiry
- Local HTTP allowance for development only
- Debug logging

BTC and BCH use their own per-method test/live credentials. XMR has independent encrypted API and webhook credentials and defaults to Stagenet; Mainnet requires explicit selection and matching production credentials. Save the configuration before using **Test saved API configuration**. API keys and webhook secrets use Magento's encrypted configuration backend.
XMR Regtest is available for a locally scoped API credential; it is not a
production network.
XMR is shown at checkout only while its API-key-scoped receive wallet is configured,
synchronized, and on the selected network. Magento caches this readiness for one minute.
Each payment method shows account usage and active webhook capacity for its saved
API key in the Magento settings. The read-only connection test also uses the
selected method's credentials.

Default webhook endpoint for store ID `1`:

```text
https://your-shop.example/manatee/webhook/index/store/1
```

The endpoint requires:

- `X-Manatee-Event-Id`
- `X-Manatee-Event-Type`
- `X-Manatee-Timestamp`
- `X-Manatee-Signature: sha256=<hex hmac>`

The signature covers `X-Manatee-Timestamp + "." + raw_body`. Requests outside a five-minute window are rejected. Event IDs are persisted for replay protection and duplicate delivery handling. Signed XMR events use the dedicated XMR secret; all events must match the asset and network persisted for the order payment.

## Local Magento Shop

Magento Open Source packages are downloaded from `repo.magento.com`. Create free Marketplace access keys and copy the environment template:

```sh
cp .env.example .env
```

Set `MAGENTO_PUBLIC_KEY`, `MAGENTO_PRIVATE_KEY`, `MAGENTO_DB_PASSWORD`,
`MAGENTO_DB_ROOT_PASSWORD`, and `MAGENTO_ADMIN_PASSWORD` in `.env`, then start the stack:

```sh
docker compose up -d
docker compose logs -f setup
```

The first installation downloads Magento and can take several minutes. Subsequent starts reuse the Docker volumes and only run module upgrades and cache maintenance.

Storefront:

```text
http://localhost:8383/
```

Admin:

```text
http://localhost:8383/admin
```

Choose unique local credentials; `.env` is ignored by Git. The setup creates a €50 product named `Handmade Ceramic Pour-Over Set` for checkout testing. The product is assigned to the `Bitcoin Test Products` category, which is available from the storefront navigation at:

```text
http://localhost:8383/manatee-test-products.html
```

When the Manatee API runs directly on the Docker host on port `8080`, configure:

```text
API Base URL: http://host.docker.internal:8080
Allow HTTP for Local Development: Yes
```

For a host-run API, the generated local webhook URL is reachable at:

```text
http://localhost:8383/manatee/webhook/index/store/1
```

The API must explicitly allow local webhook URLs in this development scenario. Never enable local HTTP or private webhook targets in production.
The Docker ports bind to localhost. Local HTTP is only accepted for Test,
Stagenet, or Regtest mode and
the explicit local hosts `localhost`, `127.0.0.1`, `::1`, and
`host.docker.internal`.

Stop the environment without deleting data:

```sh
docker compose down
```

Delete the local shop and start clean:

```sh
docker compose down --volumes
```

## Payment State Mapping

- `pending`: Magento order remains `pending_payment`
- `detected`: Magento order remains `pending_payment` with an asset-specific history entry
- `confirmed`: Magento creates and pays an invoice, then moves the order to `processing`
- `expired`, `failed`, `cancelled`: Magento cancels an unpaid order

A confirmation received after an order is already cancelled, closed, or complete is recorded for manual review and never reopens the order automatically.

## Tests

Install development dependencies through the module Composer package or run PHPUnit from a Magento project, then execute:

```sh
vendor/bin/phpunit -c app/code/Manatee/BitcoinPayments/phpunit.xml.dist
```

The unit suite covers asset routing and scope validation, exact XMR atomic values, signed XMR webhooks, webhook authentication, idempotent status transitions, and structured plan-capacity errors. Full checkout, invoice, webhook, and cancellation behavior should additionally be exercised in the included Magento Docker shop.
Multi-node Magento installations must use a shared lock backend for webhook
processing so concurrent events for one payment are serialized across nodes.
Pull requests run the unit suite, PHP syntax checks, and Composer metadata validation
on PHP 8.3 and 8.4, plus a Gitleaks scan of Git history and publishable source.
The scanner excludes the ignored local `.env` file. On Linux x86_64, run the same
scan locally with:

```sh
sh tools/install-gitleaks.sh /tmp/manatee-gitleaks
GITLEAKS=/tmp/manatee-gitleaks/gitleaks python3 tools/scan-secrets.py
```

Before a public release, complete a Docker checkout and webhook smoke test for
BTC, BCH, and XMR in the applicable test networks. Verify production credentials
and webhooks separately in a controlled shop before accepting live payments.
