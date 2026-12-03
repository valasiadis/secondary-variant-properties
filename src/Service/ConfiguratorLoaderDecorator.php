<?php declare(strict_types=1);

namespace Valasiadis\SecondaryVariantProperties\Service;

use Shopware\Core\Content\Product\SalesChannel\Detail\AbstractAvailableCombinationLoader;
use Shopware\Core\Content\Product\SalesChannel\Detail\AvailableCombinationResult;
use Shopware\Core\Content\Product\SalesChannel\Detail\ProductConfiguratorLoader;
use Shopware\Core\Content\Product\SalesChannel\SalesChannelProductEntity;
use Shopware\Core\Content\Property\PropertyGroupCollection;
use Shopware\Core\System\SalesChannel\SalesChannelContext;

/**
 * Hides variant values that do not fit the selected values of the levels above.
 *
 * The configured property groups form a hierarchy in display order, with any number of levels.
 * A value is offered if an available variant exists with this value and the selected values of
 * all levels above; the levels below are ignored. The selected value always stays visible.
 * If the product has no available variant at all, the values of existing variants are offered.
 *
 * ProductConfiguratorLoader is decorated (instead of the product detail route) because the
 * CMS buy box element calls it directly. ProductConfiguratorLoader has no abstract base class,
 * so this class extends it and only delegates; the parent constructor is intentionally not called.
 */
class ConfiguratorLoaderDecorator extends ProductConfiguratorLoader
{
    public function __construct(
        private readonly ProductConfiguratorLoader $decorated,
        private readonly SecondaryGroupConfig $config,
        private readonly AbstractAvailableCombinationLoader $combinationLoader,
    ) {
    }

    public function load(SalesChannelProductEntity $product, SalesChannelContext $context): PropertyGroupCollection
    {
        $groups = $this->decorated->load($product, $context);
        $parentId = $product->getParentId();

        if ($parentId === null || !$this->isRelevant($groups, $context)) {
            return $groups;
        }

        return $this->adjust($groups, $product, $this->combinationLoader->loadCombinations($parentId, $context), $context);
    }

    /**
     * Available since Shopware 6.7.15. Overridden so callers using it are adjusted as well.
     */
    public function loadFromCombinations(
        SalesChannelProductEntity $product,
        AvailableCombinationResult $combinations,
        SalesChannelContext $context,
    ): PropertyGroupCollection {
        // only needed for Shopware < 6.7.15, where the method does not exist yet
        // @phpstan-ignore function.alreadyNarrowedType
        if (!method_exists($this->decorated, 'loadFromCombinations')) {
            return $this->load($product, $context);
        }

        /** @var PropertyGroupCollection $groups */
        $groups = $this->decorated->loadFromCombinations($product, $combinations, $context);

        if ($product->getParentId() === null || !$this->isRelevant($groups, $context)) {
            return $groups;
        }

        return $this->adjust($groups, $product, $combinations, $context);
    }

    private function isRelevant(PropertyGroupCollection $groups, SalesChannelContext $context): bool
    {
        if ($groups->count() === 0) {
            return false;
        }

        // a hierarchy needs at least two levels
        return \count($this->levels($groups, $context)) > 1;
    }

    private function adjust(
        PropertyGroupCollection $groups,
        SalesChannelProductEntity $product,
        AvailableCombinationResult $combinations,
        SalesChannelContext $context,
    ): PropertyGroupCollection {
        // available combinations as lists of option IDs
        $all = [];
        $available = [];
        foreach ($combinations->getCombinations() as $optionIds) {
            $optionIds = array_values($optionIds);
            $all[] = $optionIds;
            if ($combinations->isAvailable($optionIds)) {
                $available[] = $optionIds;
            }
        }

        // currently selected option per property group
        $selectedIds = $product->getOptionIds() ?? [];
        $current = [];
        foreach ($groups as $group) {
            foreach ($group->getOptions() ?? [] as $option) {
                if (\in_array($option->getId(), $selectedIds, true)) {
                    $current[$group->getId()] = $option->getId();
                }
            }
        }
        $offered = $available === [] ? $all : $available;
        $above = [];

        foreach ($this->levels($groups, $context) as $groupId) {
            $selected = $current[$groupId] ?? null;
            $options = $groups->get($groupId)?->getOptions();
            if ($options === null) {
                continue;
            }

            foreach ($options as $option) {
                $required = [...$above, $option->getId()];

                if ($option->getId() !== $selected && !$this->exists($offered, $required)) {
                    $options->remove($option->getId());

                    continue;
                }

                $option->setCombinable($this->exists($available, $required));
            }

            if ($selected !== null) {
                $above[] = $selected;
            }
        }

        return $groups;
    }

    /**
     * Configured property groups of the product in display order.
     *
     * @return list<string>
     */
    private function levels(PropertyGroupCollection $groups, SalesChannelContext $context): array
    {
        return array_values(array_intersect(
            $groups->getIds(),
            $this->config->getHierarchyGroupIds($context->getSalesChannelId())
        ));
    }

    /**
     * @param list<list<string>> $combinations
     * @param list<string> $required
     */
    private function exists(array $combinations, array $required): bool
    {
        foreach ($combinations as $optionIds) {
            if (array_diff($required, $optionIds) === []) {
                return true;
            }
        }

        return false;
    }
}
