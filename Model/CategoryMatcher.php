<?php

declare(strict_types=1);

namespace Magelearn\RestrictPayment\Model;

use Magento\Catalog\Api\CategoryRepositoryInterface;
use Magento\Catalog\Model\ResourceModel\Category\CollectionFactory;
use Magento\Framework\App\ResourceConnection;
use Magento\Store\Model\StoreManagerInterface;

class CategoryMatcher
{
    public function __construct(
        private readonly CollectionFactory $categoryCollectionFactory,
        private readonly ResourceConnection $resourceConnection,
        private readonly CategoryRepositoryInterface $categoryRepository,
        private readonly StoreManagerInterface $storeManager
    ) {
    }

    /**
     * Check whether any product belongs to a selected category
     * or one of its descendants.
     *
     * @param int[] $productIds
     * @param int[] $selectedCategoryIds
     */
    public function hasMatchingCategory(
        array $productIds,
        array $selectedCategoryIds,
        int $storeId
    ): bool {
        $productIds = array_values(array_unique(array_filter(
            array_map('intval', $productIds)
        )));

        $selectedCategoryIds = array_values(array_unique(array_filter(
            array_map('intval', $selectedCategoryIds)
        )));

        if ($productIds === [] || $selectedCategoryIds === []) {
            return false;
        }

        $selectedCategoryPaths = $this->getCategoryPaths(
            $selectedCategoryIds,
            $storeId
        );

        if ($selectedCategoryPaths === []) {
            return false;
        }

        $productCategoryPaths = $this->getProductCategoryPaths(
            $productIds
        );

        foreach ($productCategoryPaths as $categoryPath) {
            foreach ($selectedCategoryPaths as $selectedPath) {
                if (
                    $categoryPath === $selectedPath
                    || str_starts_with(
                        $categoryPath,
                        $selectedPath . '/'
                    )
                ) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Retrieve selected category paths belonging to the store root.
     *
     * @param int[] $categoryIds
     * @return string[]
     */
    private function getCategoryPaths(
        array $categoryIds,
        int $storeId
    ): array {
        $store = $this->storeManager->getStore($storeId);

        $rootCategory = $this->categoryRepository->get(
            (int) $store->getRootCategoryId(),
            $storeId
        );

        $rootPath = (string) $rootCategory->getPath();

        $collection = $this->categoryCollectionFactory->create();

        $collection->addIdFilter($categoryIds);
        $collection->addAttributeToSelect('path');
        $collection->addFieldToFilter(
            'path',
            ['like' => $rootPath . '/%']
        );

        $paths = [];

        foreach ($collection as $category) {
            $paths[] = (string) $category->getPath();
        }

        return $paths;
    }

    /**
     * Retrieve product category paths using one database query.
     *
     * @param int[] $productIds
     * @return string[]
     */
    private function getProductCategoryPaths(array $productIds): array
    {
        $connection = $this->resourceConnection->getConnection();

        $categoryProductTable = $this->resourceConnection->getTableName(
            'catalog_category_product'
        );

        $categoryEntityTable = $this->resourceConnection->getTableName(
            'catalog_category_entity'
        );

        $select = $connection->select()
            ->from(
                ['category_product' => $categoryProductTable],
                []
            )
            ->joinInner(
                ['category' => $categoryEntityTable],
                'category.entity_id = category_product.category_id',
                ['path']
            )
            ->where(
                'category_product.product_id IN (?)',
                $productIds
            );

        return array_values(array_unique(
            $connection->fetchCol($select)
        ));
    }
}
