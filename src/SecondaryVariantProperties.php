<?php declare(strict_types=1);

namespace Valasiadis\SecondaryVariantProperties;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Plugin;
use Shopware\Core\Framework\Plugin\Context\UpdateContext;

class SecondaryVariantProperties extends Plugin
{
    /**
     * 1.3.0: the former secondary properties stay excluded from filter and search.
     */
    public function update(UpdateContext $updateContext): void
    {
        parent::update($updateContext);

        $connection = $this->container?->get(Connection::class);
        if (!$connection instanceof Connection || version_compare($updateContext->getCurrentPluginVersion(), '1.3.0', '>=')) {
            return;
        }

        $prefix = 'SecondaryVariantProperties.config.';
        $connection->update(
            'system_config',
            ['configuration_key' => $prefix . 'excludedGroups'],
            ['configuration_key' => $prefix . 'secondaryGroups']
        );
        foreach (['hideUnavailableSecondary', 'hierarchical'] as $key) {
            $connection->delete('system_config', ['configuration_key' => $prefix . $key]);
        }
    }
}
