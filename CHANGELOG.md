# 1.1.0
- New option "Hierarchy" (off by default): each property only depends on the properties displayed before it. Greyed-out values cannot be clicked, and switching a value never changes the values before it

# 1.0.2
- Square plugin icon without own rounded corners, so it fits the frame of the administration

# 1.0.1
- Sharper plugin icon (256 × 256 instead of 40 × 40)

# 1.0.0
- Initial release: secondary variant properties that do not affect the selectability of the other properties
- Variant switch keeps primary values and selects the first available secondary value
- Hide or grey out non-matching secondary values (configurable per sales channel)
- Secondary values are excluded from the product search and the listing filter (configurable)
- Variant switch respects the core setting to hide sold-out closeout products
- Supports `ProductConfiguratorLoader::loadFromCombinations()` (Shopware 6.7.15+)
