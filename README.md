# Variant Hierarchy for Shopware 6

Shopware greys out a variant value if no variant exists with this value **and all other currently
selected values**. Clicking a greyed-out value can silently change another property.

This plugin turns variant properties into a **hierarchy** with any number of levels, in the order
they are displayed, e.g. straightness > spine > weight class:

- Each level only offers values with an *available* variant for the selection **above**. Levels
  below are ignored. Other values are hidden; the selected value always stays visible.
- **Switching a value** never changes the levels above. Below, the previous values are kept as far
  as possible, otherwise the first available value is selected.
- If a product is completely sold out, the values of all existing variants stay visible.
- **Search and filter:** chosen properties can be left out of the product search and the filter.

Products with fewer than two properties of the hierarchy are not affected.
The technical name is still `SecondaryVariantProperties`, so existing installations can be updated.

## Requirements

- Shopware 6.7.x
- PHP 8.2 or newer

## Installation

Download the zip from the [releases](https://github.com/valasiadis/secondary-variant-properties/releases)
(or build it, see below) and upload it in the administration under
**Extensions → My extensions → Upload extension**. Install and activate it.

Or via Composer in a Shopware project (the package is not on Packagist yet, so add the repository first):

```bash
composer config repositories.secondary-variant-properties vcs https://github.com/valasiadis/secondary-variant-properties
composer require valasiadis/secondary-variant-properties
bin/console plugin:refresh
bin/console plugin:install --activate SecondaryVariantProperties
bin/console cache:clear
```

## Configuration

**Extensions → My extensions → Variant hierarchy → Configure** (per sales channel):

| Setting | Description |
|---|---|
| Properties of the hierarchy | The levels. Their order is the order on the product page. |
| Excluded properties | Properties left out of filter and search, independent of the hierarchy. |
| Hide these properties in the product filter … | On (default): not shown in the filter of category listings and search results. |
| Exclude values … from the product search | On (default): searching for such a value does not find the product. Only the "All sales channels" value is used, because the search index is shared. |

Clear the cache after changing the configuration. After changing the search setting, rebuild the
search index (**Settings → Search → Rebuild search index**, or `bin/console dal:refresh:index`).

The search setting only matters if your search configuration indexes property or option names.

## How it works

- `ProductConfiguratorLoader` is decorated. It is used by the product detail route, the CMS buy box
  element and the Store API, so all of them get the adjusted configurator. Since Shopware 6.7.15
  `loadFromCombinations()` is decorated as well.
- `FindProductVariantRoute` is decorated to choose the variant when a value is switched. Like the
  core lookup, it respects "Hide products after clearance" (sold-out closeout variants are never picked).
- `ProductSearchKeywordAnalyzer` is decorated to leave excluded values out of the search keywords.
- A subscriber removes excluded groups from the property filter of listings and search results.
- No product data is written; the plugin only changes how variants are offered.

## Development

```bash
composer install
composer test       # PHPUnit
composer phpstan    # PHPStan level 8
bin/build-zip.sh    # builds SecondaryVariantProperties-<version>.zip from HEAD
```

### Releasing

1. Set the new version in `composer.json` and add a `# <version>` section to `CHANGELOG.md`
   (English) and `CHANGELOG_de-DE.md` (German).
2. Commit, then tag and push: `git tag v<version> && git push origin v<version>`.

The release workflow checks the tag against `composer.json`, builds the zip and publishes a GitHub
release with the changelog section as release notes.

## Roadmap

- Distinguish "not available in this combination" from "sold out" in the storefront texts.

## License

[MIT](LICENSE)
