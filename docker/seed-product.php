<?php

declare(strict_types=1);

use Magento\Catalog\Api\CategoryRepositoryInterface;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\CategoryFactory;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\ProductFactory;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Catalog\Model\Product\Visibility;
use Magento\Framework\App\Bootstrap;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\InventoryApi\Api\Data\SourceItemInterface;
use Magento\InventoryApi\Api\SourceItemsSaveInterface;
use Magento\Store\Model\StoreManagerInterface;

require '/var/www/html/app/bootstrap.php';

$bootstrap = Bootstrap::create(BP, $_SERVER);
$objectManager = $bootstrap->getObjectManager();
$state = $objectManager->get(\Magento\Framework\App\State::class);
try {
    $state->setAreaCode('adminhtml');
} catch (\Magento\Framework\Exception\LocalizedException) {
}

$repository = $objectManager->get(ProductRepositoryInterface::class);
$categoryFactory = $objectManager->get(CategoryFactory::class);
$categoryRepository = $objectManager->get(CategoryRepositoryInterface::class);
$storeManager = $objectManager->get(StoreManagerInterface::class);
$websiteId = (int) $storeManager->getStore()->getWebsiteId();
$rootCategoryId = (int) $storeManager->getStore()->getRootCategoryId();

$category = $categoryFactory->create()
    ->getCollection()
    ->addFieldToFilter('parent_id', $rootCategoryId)
    ->addAttributeToFilter('url_key', 'manatee-test-products')
    ->setPageSize(1)
    ->getFirstItem();

if (!$category->getId()) {
    $category = $categoryFactory->create();
}

$category->setStoreId(0);
$category->setParentId($rootCategoryId);
$category->setName('Bitcoin Test Products');
$category->setUrlKey('manatee-test-products');
$category->setIsActive(true);
$category->setIncludeInMenu(true);
$category->setIsAnchor(true);
$category->setDisplayMode('PRODUCTS');
$category = $categoryRepository->save($category);

try {
    $product = $repository->get('manatee-test-product');
} catch (NoSuchEntityException) {
    $product = $objectManager->get(ProductFactory::class)->create();
    $product->setSku('manatee-test-product');
    $product->setAttributeSetId(4);
    $product->setTypeId(Product\Type::TYPE_SIMPLE);
}

$product->setName('Handmade Ceramic Pour-Over Set');
$product->setUrlKey('handmade-ceramic-pour-over-set');
$product->setPrice(50.00);
$product->setStatus(Status::STATUS_ENABLED);
$product->setVisibility(Visibility::VISIBILITY_BOTH);
$product->setWebsiteIds([$websiteId]);
$product->setCategoryIds([(int) $category->getId()]);
$product->setStockData([
    'use_config_manage_stock' => 0,
    'manage_stock' => 1,
    'is_in_stock' => 1,
    'qty' => 100,
]);
$product = $repository->save($product);

$sourceItem = $objectManager->create(SourceItemInterface::class);
$sourceItem->setSourceCode('default');
$sourceItem->setSku($product->getSku());
$sourceItem->setQuantity(100);
$sourceItem->setStatus(SourceItemInterface::STATUS_IN_STOCK);
$objectManager->get(SourceItemsSaveInterface::class)->execute([$sourceItem]);

echo "Seeded Magento test product manatee-test-product." . PHP_EOL;
