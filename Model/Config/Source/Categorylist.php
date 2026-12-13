<?php

declare(strict_types=1);

namespace Magelearn\RestrictPayment\Model\Config\Source;

use Magento\Catalog\Api\CategoryRepositoryInterface;
use Magento\Catalog\Model\ResourceModel\Category\CollectionFactory;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Data\OptionSourceInterface;
use Magento\Store\Model\StoreManagerInterface;

class Categorylist implements OptionSourceInterface
{
    public function __construct(
        private readonly CollectionFactory $categoryCollectionFactory,
        private readonly CategoryRepositoryInterface $categoryRepository,
        private readonly StoreManagerInterface $storeManager,
        private readonly RequestInterface $request
    ) {
    }

    /**
     * Return categories belonging to the selected store hierarchy.
     *
     * @return array<int, array{value: int, label: string}>
     */
    public function toOptionArray(): array
    {
        $store = $this->getSelectedStore();

        $rootCategoryId = (int) $store->getRootCategoryId();

        $rootCategory = $this->categoryRepository->get(
            $rootCategoryId,
            (int) $store->getId()
        );

        $rootCategoryPath = (string) $rootCategory->getPath();

        $collection = $this->categoryCollectionFactory->create();

        $collection->addAttributeToSelect(['name', 'path']);
        $collection->addFieldToFilter(
            'path',
            ['like' => $rootCategoryPath . '/%']
        );
        $collection->addAttributeToSort('path', 'ASC');

        $categoriesById = [];

        foreach ($collection as $category) {
            $categoriesById[(int) $category->getId()] = $category;
        }

        $options = [];

        foreach ($categoriesById as $category) {
            $pathIds = explode(
                '/',
                (string) $category->getPath()
            );

            $labels = [];

            foreach ($pathIds as $pathId) {
                $pathId = (int) $pathId;

                // Exclude global root and selected store root.
                if (
                    $pathId === 1
                    || $pathId === $rootCategoryId
                ) {
                    continue;
                }

                if (isset($categoriesById[$pathId])) {
                    $labels[] = (string) $categoriesById[$pathId]
                        ->getName();
                }
            }

            if ($labels === []) {
                continue;
            }

            $options[] = [
                'value' => (int) $category->getId(),
                'label' => implode(' > ', $labels)
            ];
        }

        return $options;
    }

    /**
     * Resolve store based on Admin configuration scope.
     */
    private function getSelectedStore(): \Magento\Store\Api\Data\StoreInterface
    {
        $storeId = $this->request->getParam('store');

        if ($storeId !== null) {
            return $this->storeManager->getStore($storeId);
        }

        $websiteId = $this->request->getParam('website');

        if ($websiteId !== null) {
            $website = $this->storeManager->getWebsite($websiteId);
            $defaultStore = $website->getDefaultStore();

            if ($defaultStore !== false) {
                return $defaultStore;
            }
        }

        return $this->storeManager->getDefaultStoreView();
    }
}
