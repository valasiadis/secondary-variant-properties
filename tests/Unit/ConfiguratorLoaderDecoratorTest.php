<?php declare(strict_types=1);

namespace Valasiadis\SecondaryVariantProperties\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Shopware\Core\Content\Product\SalesChannel\Detail\AvailableCombinationResult;
use Shopware\Core\Content\Product\SalesChannel\Detail\ProductConfiguratorLoader;
use Shopware\Core\Content\Product\SalesChannel\SalesChannelProductEntity;
use Shopware\Core\Content\Property\PropertyGroupCollection;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Valasiadis\SecondaryVariantProperties\Service\ConfiguratorLoaderDecorator;

final class ConfiguratorLoaderDecoratorTest extends TestCase
{
    public function testEachLevelOnlyDependsOnTheLevelsAbove(): void
    {
        $groups = $this->load(['s1', 'p1', 'w1']);

        static::assertSame(['s1' => true], $this->state($groups, 'S')); // s2 is sold out
        static::assertSame(['p1' => true, 'p2' => true], $this->state($groups, 'P'));
        static::assertSame(['w1' => true, 'w2' => true], $this->state($groups, 'W'));
    }

    public function testTopLevelIgnoresLowerSelectionAndLowerLevelIsHidden(): void
    {
        $groups = $this->load(['s1', 'p2', 'w4'], [[['s1', 'p2', 'w4'], true], [['s2', 'p1', 'w4'], true]]);

        static::assertSame(['s1' => true, 's2' => true], $this->state($groups, 'S'));
        static::assertSame(['p2' => true], $this->state($groups, 'P'));
    }

    public function testSelectedSoldOutValuesStayVisible(): void
    {
        static::assertSame(['w3' => false, 'w4' => true], $this->state($this->load(['s1', 'p2', 'w3']), 'W'));

        $groups = $this->load(['s2', 'p1', 'w4']);
        static::assertSame(['s1' => true, 's2' => false], $this->state($groups, 'S'));
        static::assertSame(['p1' => false], $this->state($groups, 'P'));
        static::assertSame(['w4' => false], $this->state($groups, 'W'));
    }

    public function testCompletelySoldOutProductShowsExistingVariants(): void
    {
        $groups = $this->load(['s1', 'p1', 'w1'], [[['s1', 'p1', 'w1'], false], [['s1', 'p2', 'w2'], false], [['s2', 'p1', 'w3'], false]]);

        static::assertSame(['s1' => false, 's2' => false], $this->state($groups, 'S'));
        static::assertSame(['p1' => false, 'p2' => false], $this->state($groups, 'P'));
        static::assertSame(['w1' => false], $this->state($groups, 'W'));
    }

    public function testFourLevels(): void
    {
        $groups = $this->load(['s1', 'p1', 'w1', 'x1'], [
            [['s1', 'p1', 'w1', 'x1'], true],
            [['s1', 'p1', 'w2', 'x2'], true],
            [['s1', 'p2', 'w3', 'x2'], true],
        ], ['S', 'P', 'W', 'X']);

        static::assertSame(['p1' => true, 'p2' => true], $this->state($groups, 'P'));
        static::assertSame(['w1' => true, 'w2' => true], $this->state($groups, 'W'));
        static::assertSame(['x1' => true], $this->state($groups, 'X'));
    }

    public function testProductWithLessThanTwoLevelsIsUntouched(): void
    {
        $groups = $this->load(['s1', 'p1', 'w1'], hierarchy: ['W', 'OTHER']);

        static::assertSame(['w1' => true, 'w2' => true, 'w3' => true, 'w4' => true], $this->state($groups, 'W'));
    }

    public function testPropertyOutsideTheHierarchyIsUntouched(): void
    {
        $groups = $this->load(['s1', 'p1', 'w1'], hierarchy: ['S', 'P']);

        static::assertSame(['w1' => true, 'w2' => true, 'w3' => true, 'w4' => true], $this->state($groups, 'W'));
    }

    public function testLoadUsesTheCombinationLoader(): void
    {
        $decorator = new ConfiguratorLoaderDecorator($this->inner(['S', 'P', 'W']), Fixture::config(), Fixture::combinationLoader());
        $groups = $decorator->load(Fixture::product('current', ['s1', 'p1', 'w1']), Fixture::context());

        static::assertSame(['w1' => true, 'w2' => true], $this->state($groups, 'W'));
    }

    /**
     * @param list<string> $current
     * @param list<array{list<string>, bool}>|null $variants
     * @param list<string> $hierarchy
     */
    private function load(array $current, ?array $variants = null, array $hierarchy = ['S', 'P', 'W']): PropertyGroupCollection
    {
        $combinations = new AvailableCombinationResult();
        foreach ($variants ?? Fixture::VARIANTS as [$optionIds, $available]) {
            $combinations->addCombination($optionIds, $available);
        }
        $groupIds = \in_array('X', $hierarchy, true) ? ['S', 'P', 'W', 'X'] : ['S', 'P', 'W'];
        $decorator = new ConfiguratorLoaderDecorator($this->inner($groupIds), Fixture::config($hierarchy), Fixture::combinationLoader());

        return $decorator->loadFromCombinations(Fixture::product('current', $current), $combinations, Fixture::context());
    }

    /**
     * Inner loader returning all options as combinable, like an unfiltered core result.
     *
     * @param list<string> $groupIds
     */
    private function inner(array $groupIds): ProductConfiguratorLoader
    {
        return new class($groupIds) extends ProductConfiguratorLoader {
            /**
             * @param list<string> $groupIds
             */
            public function __construct(private readonly array $groupIds)
            {
            }

            public function load(SalesChannelProductEntity $product, SalesChannelContext $context): PropertyGroupCollection
            {
                $groups = Fixture::groups($this->groupIds);
                foreach ($groups as $group) {
                    foreach ($group->getOptions() ?? [] as $option) {
                        $option->setCombinable(true);
                    }
                }

                return $groups;
            }

            public function loadFromCombinations(SalesChannelProductEntity $product, mixed $combinations, SalesChannelContext $context): PropertyGroupCollection
            {
                return $this->load($product, $context);
            }
        };
    }

    /**
     * @return array<string, bool> option id => combinable
     */
    private function state(PropertyGroupCollection $groups, string $groupId): array
    {
        $result = [];
        foreach ($groups->get($groupId)?->getOptions() ?? [] as $option) {
            $result[$option->getId()] = $option->getCombinable();
        }

        return $result;
    }
}
