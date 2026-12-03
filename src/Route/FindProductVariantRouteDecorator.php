<?php declare(strict_types=1);

namespace Valasiadis\SecondaryVariantProperties\Route;

use Valasiadis\SecondaryVariantProperties\Service\SecondaryGroupConfig;
use Shopware\Core\Content\Product\ProductCollection;
use Shopware\Core\Content\Product\SalesChannel\AbstractProductCloseoutFilterFactory;
use Shopware\Core\Content\Product\SalesChannel\Detail\ProductConfiguratorLoader;
use Shopware\Core\Content\Product\SalesChannel\FindVariant\AbstractFindProductVariantRoute;
use Shopware\Core\Content\Product\SalesChannel\FindVariant\FindProductVariantRouteResponse;
use Shopware\Core\Content\Product\SalesChannel\FindVariant\FoundCombination;
use Shopware\Core\Content\Product\SalesChannel\SalesChannelProductEntity;
use Shopware\Core\Framework\Adapter\Request\RequestParamHelper;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\System\SalesChannel\Entity\SalesChannelRepository;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Component\HttpFoundation\Request;

/**
 * Variant lookup when the customer switches a value.
 *
 * The switched value and the values of all levels above are kept. Below, the previous values are
 * kept as far as an available variant exists; otherwise the first available value (in sort order)
 * is selected. Shopware's default would instead drop properties from the top, which can silently
 * change a value above.
 */
class FindProductVariantRouteDecorator extends AbstractFindProductVariantRoute
{
    /**
     * @param SalesChannelRepository<ProductCollection> $productRepository
     */
    public function __construct(
        private readonly AbstractFindProductVariantRoute $decorated,
        private readonly SecondaryGroupConfig $config,
        private readonly SalesChannelRepository $productRepository,
        private readonly AbstractProductCloseoutFilterFactory $closeoutFilterFactory,
        private readonly ProductConfiguratorLoader $configuratorLoader,
    ) {
    }

    public function getDecorated(): AbstractFindProductVariantRoute
    {
        return $this->decorated;
    }

    public function load(string $productId, Request $request, SalesChannelContext $context): FindProductVariantRouteResponse
    {
        $levels = $this->config->getHierarchyGroupIds($context->getSalesChannelId());
        $options = RequestParamHelper::get($request, 'options', []);
        $switchedGroup = RequestParamHelper::get($request, 'switchedGroup');

        if (!\is_array($options) || \count(array_intersect(array_keys($options), $levels)) < 2) {
            return $this->decorated->load($productId, $request, $context);
        }
        foreach ($options as $optionId) {
            if (!\is_string($optionId)) {
                return $this->decorated->load($productId, $request, $context);
            }
        }
        // a property outside the hierarchy was switched: default behaviour
        if (\is_string($switchedGroup) && !\in_array($switchedGroup, $levels, true)) {
            return $this->decorated->load($productId, $request, $context);
        }

        /** @var array<string, string> $options */
        $variant = $this->find($productId, $context, $options, $levels, $switchedGroup);

        return $variant === null ? $this->decorated->load($productId, $request, $context) : $this->found($variant);
    }

    /**
     * @param array<string, string> $options
     * @param list<string> $levels
     */
    private function find(
        string $parentId,
        SalesChannelContext $context,
        array $options,
        array $levels,
        mixed $switchedGroup,
    ): ?SalesChannelProductEntity {
        $ordered = $this->sortByLevel($parentId, $context, $options, $levels);
        $position = array_search($switchedGroup, array_keys($ordered), true);
        $depth = $position === false ? \count($ordered) : $position + 1;

        // keep the switched value and everything above it; if that does not exist, go up level by level
        for (; $depth > 0; --$depth) {
            $candidates = $this->search($parentId, $context, array_values(\array_slice($ordered, 0, $depth)));
            if ($candidates === []) {
                continue;
            }

            $lower = \array_slice($ordered, $depth);
            usort($candidates, fn (SalesChannelProductEntity $a, SalesChannelProductEntity $b): int => $this->hierarchyKey($a, $lower) <=> $this->hierarchyKey($b, $lower));

            return $candidates[0];
        }

        return null;
    }

    /**
     * Levels in display order, then properties outside the hierarchy. The order of the request is not
     * used, because the storefront always sends select fields last.
     *
     * @param array<string, string> $options
     * @param list<string> $levels
     *
     * @return array<string, string>
     */
    private function sortByLevel(string $parentId, SalesChannelContext $context, array $options, array $levels): array
    {
        $isLevel = array_flip($levels);
        $any = $this->search($parentId, $context, [], 1)[0] ?? null;
        $displayed = $any === null ? [] : array_flip(array_values($this->configuratorLoader->load($any, $context)->getIds()));

        $inLevels = array_intersect_key($options, $isLevel);
        uksort($inLevels, static fn (string $a, string $b): int => ($displayed[$a] ?? \PHP_INT_MAX) <=> ($displayed[$b] ?? \PHP_INT_MAX));

        return [...$inLevels, ...array_diff_key($options, $isLevel)];
    }

    /**
     * Available variants first, then level by level: the previous value, otherwise sort order.
     *
     * @param array<string, string> $lower
     *
     * @return list<int|string>
     */
    private function hierarchyKey(SalesChannelProductEntity $variant, array $lower): array
    {
        $key = [$variant->getAvailable() ? 0 : 1];

        foreach ($lower as $groupId => $previous) {
            $key[] = \in_array($previous, $variant->getOptionIds() ?? [], true) ? 0 : 1;
            array_push($key, ...$this->sortKey($variant, $groupId));
        }

        return $key;
    }

    /**
     * @param list<string> $optionIds
     *
     * @return list<SalesChannelProductEntity>
     */
    private function search(string $parentId, SalesChannelContext $context, array $optionIds, ?int $limit = null): array
    {
        $criteria = (new Criteria())
            ->addFilter(new EqualsFilter('product.parentId', $parentId))
            ->addAssociation('options')
            ->setLimit($limit);

        foreach ($optionIds as $optionId) {
            $criteria->addFilter(new EqualsFilter('product.optionIds', $optionId));
        }

        // same as the core lookup: never pick a variant the storefront hides
        if ($this->config->hideSoldOutCloseouts($context->getSalesChannelId())) {
            $criteria->addFilter($this->closeoutFilterFactory->create($context));
        }

        /** @var list<SalesChannelProductEntity> $result */
        $result = array_values($this->productRepository->search($criteria, $context)->getEntities()->getElements());

        return $result;
    }

    /**
     * Position and name of the variant's value in the given group.
     *
     * @return list<int|string>
     */
    private function sortKey(SalesChannelProductEntity $variant, string $groupId): array
    {
        foreach ($variant->getOptions() ?? [] as $option) {
            if ($option->getGroupId() === $groupId) {
                return [$option->getPosition() ?? 0, $this->naturalKey((string) $option->getTranslation('name'))];
            }
        }

        return [0, ''];
    }

    /**
     * Pads numbers so that a plain string comparison sorts naturally ("9,5" < "10,1").
     */
    private function naturalKey(string $name): string
    {
        return (string) preg_replace_callback('/\d+/', static fn (array $m): string => str_pad($m[0], 10, '0', \STR_PAD_LEFT), $name);
    }

    private function found(SalesChannelProductEntity $variant): FindProductVariantRouteResponse
    {
        $options = [];
        foreach ($variant->getOptions() ?? [] as $option) {
            $options[$option->getGroupId()] = $option->getId();
        }

        return new FindProductVariantRouteResponse(new FoundCombination($variant->getId(), $options));
    }
}
