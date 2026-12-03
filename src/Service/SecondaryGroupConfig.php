<?php declare(strict_types=1);

namespace Valasiadis\SecondaryVariantProperties\Service;

use Shopware\Core\System\SystemConfig\SystemConfigService;

/**
 * Reads the plugin configuration (per sales channel, falling back to the global value).
 */
class SecondaryGroupConfig
{
    private const PREFIX = 'SecondaryVariantProperties.config.';

    public function __construct(private readonly SystemConfigService $systemConfig)
    {
    }

    /**
     * IDs of the property groups that form the hierarchy. The order of the levels is the display order.
     *
     * @return list<string>
     */
    public function getHierarchyGroupIds(?string $salesChannelId): array
    {
        return $this->getIds('hierarchyGroups', $salesChannelId);
    }

    /**
     * IDs of the property groups that are left out of the listing filter and the product search.
     *
     * @return list<string>
     */
    public function getExcludedGroupIds(?string $salesChannelId): array
    {
        return $this->getIds('excludedGroups', $salesChannelId);
    }

    /**
     * Whether the excluded property groups are removed from the listing filter.
     */
    public function hideInListingFilter(?string $salesChannelId): bool
    {
        $value = $this->systemConfig->get(self::PREFIX . 'hideInListingFilter', $salesChannelId);

        return $value === null ? true : (bool) $value;
    }

    /**
     * Whether values of the excluded groups are left out of the product search keywords.
     * The search index is not built per sales channel, so only the global value is used.
     */
    public function excludeFromSearch(): bool
    {
        $value = $this->systemConfig->get(self::PREFIX . 'excludeFromSearch');

        return $value === null ? true : (bool) $value;
    }

    /**
     * Core setting: sold-out closeout products are hidden in the storefront.
     */
    public function hideSoldOutCloseouts(?string $salesChannelId): bool
    {
        return $this->systemConfig->getBool('core.listing.hideCloseoutProductsWhenOutOfStock', $salesChannelId);
    }

    /**
     * @return list<string>
     */
    private function getIds(string $key, ?string $salesChannelId): array
    {
        $ids = $this->systemConfig->get(self::PREFIX . $key, $salesChannelId);

        return \is_array($ids) ? array_values(array_filter($ids, 'is_string')) : [];
    }
}
