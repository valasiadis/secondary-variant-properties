<?php declare(strict_types=1);

namespace Valasiadis\SecondaryVariantProperties\Service;

use Shopware\Core\Content\Product\ProductEntity;
use Shopware\Core\Content\Product\SearchKeyword\AnalyzedKeywordCollection;
use Shopware\Core\Content\Product\SearchKeyword\ProductSearchKeywordAnalyzerInterface;
use Shopware\Core\Content\Property\Aggregate\PropertyGroupOption\PropertyGroupOptionEntity;
use Shopware\Core\Framework\Context;

/**
 * Leaves the values of excluded properties out of the product search keywords, so that searching for
 * e.g. a weight class does not return products. Applies when the search configuration
 * indexes option or property names. All other fields are unchanged.
 */
class SearchKeywordAnalyzerDecorator implements ProductSearchKeywordAnalyzerInterface
{
    public function __construct(
        private readonly ProductSearchKeywordAnalyzerInterface $decorated,
        private readonly SecondaryGroupConfig $config,
    ) {
    }

    public function analyze(ProductEntity $product, Context $context, array $configFields): AnalyzedKeywordCollection
    {
        $excluded = $this->config->getExcludedGroupIds(null);

        if ($excluded === [] || !$this->config->excludeFromSearch()) {
            return $this->decorated->analyze($product, $context, $configFields);
        }

        $isIndexed = static fn (PropertyGroupOptionEntity $option): bool => !\in_array($option->getGroupId(), $excluded, true);

        // work on a copy, the caller may still use the product
        $copy = clone $product;
        $options = $product->getOptions();
        if ($options !== null) {
            $copy->setOptions($options->filter($isIndexed));
        }
        $properties = $product->getProperties();
        if ($properties !== null) {
            $copy->setProperties($properties->filter($isIndexed));
        }

        return $this->decorated->analyze($copy, $context, $configFields);
    }
}
