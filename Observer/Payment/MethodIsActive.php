<?php

declare(strict_types=1);

namespace Magelearn\RestrictPayment\Observer\Payment;

use Magelearn\RestrictPayment\Helper\Data as DataHelper;
use Magelearn\RestrictPayment\Model\CategoryMatcher;
use Magento\Checkout\Model\Session;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;

class MethodIsActive implements ObserverInterface
{
    private const RESTRICTED_PAYMENT_METHOD = 'cashondelivery';

    public function __construct(
        private readonly Session $checkoutSession,
        private readonly CategoryMatcher $categoryMatcher,
        private readonly DataHelper $dataHelper
    ) {
    }

    /**
     * Disable payment method when cart contains a restricted category.
     */
    public function execute(Observer $observer): void
    {
        $methodInstance = $observer->getEvent()->getMethodInstance();

        if (
            $methodInstance->getCode()
            !== self::RESTRICTED_PAYMENT_METHOD
        ) {
            return;
        }

        $configuredCategoryIds = $this->getConfiguredCategoryIds();

        if ($configuredCategoryIds === []) {
            return;
        }

        $quote = $this->checkoutSession->getQuote();

        $productIds = [];

        foreach ($quote->getAllItems() as $item) {
            $productIds[] = (int) $item->getProductId();
        }

        $hasMatchingCategory = $this->categoryMatcher->hasMatchingCategory(
            $productIds,
            $configuredCategoryIds,
            (int) $quote->getStoreId()
        );

        if ($hasMatchingCategory) {
            $observer->getEvent()
                ->getResult()
                ->setData('is_available', false);
        }
    }

    /**
     * Retrieve configured category IDs.
     *
     * @return int[]
     */
    private function getConfiguredCategoryIds(): array
    {
        $configuredValue = (string) $this->dataHelper->getConfig(
            'magelearn_restrictPayment/categoryselection_setting/categorylist'
        );

        if ($configuredValue === '') {
            return [];
        }

        return array_values(array_unique(array_filter(
            array_map('intval', explode(',', $configuredValue))
        )));
    }
}
