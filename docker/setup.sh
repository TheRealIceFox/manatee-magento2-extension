#!/usr/bin/env bash

set -euo pipefail

MAGENTO_ROOT=/var/www/html
MAGENTO_VERSION=${MAGENTO_VERSION:-2.4.8-p4}
COMPOSER_HOME=${COMPOSER_HOME:-/tmp/manatee-composer}
export COMPOSER_HOME

if [[ ! -f "${MAGENTO_ROOT}/app/etc/env.php" ]]; then
    if [[ -z "${MAGENTO_PUBLIC_KEY:-}" || -z "${MAGENTO_PRIVATE_KEY:-}" ]]; then
        echo "MAGENTO_PUBLIC_KEY and MAGENTO_PRIVATE_KEY are required for the initial Magento Composer download." >&2
        exit 1
    fi

    rm -rf /tmp/manatee-magento
    mkdir -p "${COMPOSER_HOME}"
    composer config --global http-basic.repo.magento.com "${MAGENTO_PUBLIC_KEY}" "${MAGENTO_PRIVATE_KEY}"
    composer create-project \
        --repository-url=https://repo.magento.com/ \
        "magento/project-community-edition=${MAGENTO_VERSION}" \
        /tmp/manatee-magento \
        --no-interaction
    cp -a /tmp/manatee-magento/. "${MAGENTO_ROOT}/"

    cd "${MAGENTO_ROOT}"
    composer require chillerlan/php-qrcode:^5.0 --no-interaction --with-all-dependencies

    bin/magento setup:install \
        --base-url="${MAGENTO_BASE_URL:-http://localhost:8383/}" \
        --backend-frontname="${MAGENTO_BACKEND_FRONTNAME:-admin}" \
        --db-host=db \
        --db-name=magento \
        --db-user=magento \
        --db-password="${MAGENTO_DB_PASSWORD:?MAGENTO_DB_PASSWORD is required}" \
        --search-engine=opensearch \
        --opensearch-host=opensearch \
        --opensearch-port=9200 \
        --admin-user="${MAGENTO_ADMIN_USER:-admin}" \
        --admin-password="${MAGENTO_ADMIN_PASSWORD:?MAGENTO_ADMIN_PASSWORD is required}" \
        --admin-email="${MAGENTO_ADMIN_EMAIL:-admin@example.test}" \
        --admin-firstname="${MAGENTO_ADMIN_FIRSTNAME:-Local}" \
        --admin-lastname="${MAGENTO_ADMIN_LASTNAME:-Admin}" \
        --language=en_US \
        --currency=EUR \
        --timezone=Europe/Berlin \
        --use-rewrites=1 \
        --cleanup-database
fi

cd "${MAGENTO_ROOT}"

if [[ ! -f "${MAGENTO_ROOT}/nginx.conf" && -f "${MAGENTO_ROOT}/nginx.conf.sample" ]]; then
    sed 's/fastcgi_pass[[:space:]]*fastcgi_backend;/fastcgi_pass   $fastcgi_backend;/g' \
        "${MAGENTO_ROOT}/nginx.conf.sample" > "${MAGENTO_ROOT}/nginx.conf"
fi

if bin/magento module:status Magento_TwoFactorAuth 2>/dev/null | grep -q "is enabled"; then
    bin/magento module:disable Magento_AdminAdobeImsTwoFactorAuth Magento_TwoFactorAuth --clear-static-content
fi

bin/magento module:enable Manatee_BitcoinPayments --clear-static-content
bin/magento setup:upgrade --keep-generated
bin/magento deploy:mode:set developer
bin/magento config:set web/unsecure/base_url "${MAGENTO_BASE_URL:-http://localhost:8383/}"
bin/magento config:set web/secure/base_url "${MAGENTO_BASE_URL:-http://localhost:8383/}"
bin/magento config:set currency/options/base EUR
bin/magento config:set currency/options/default EUR
bin/magento config:set currency/options/allow EUR
php /opt/manatee/seed-product.php
# Seeded catalog and inventory data must be indexed before storefront requests.
bin/magento indexer:reindex
bin/magento cache:flush

# The setup container runs as root so it can initialize the image-provided
# Magento directories. Return ownership to the runtime user before PHP-FPM
# starts; the module source is a read-only bind mount and must be skipped.
find "${MAGENTO_ROOT}" \
    -path "${MAGENTO_ROOT}/app/code/Manatee/BitcoinPayments" -prune -o \
    -exec chown app:app {} +

echo "Magento setup is complete at ${MAGENTO_BASE_URL:-http://localhost:8383/}."
