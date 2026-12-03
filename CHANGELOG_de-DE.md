# 1.3.0
- Statt sekundärer Eigenschaften gibt es eine Hierarchie mit beliebig vielen Ebenen, in Anzeigereihenfolge
- Auf jeder Ebene werden Werte ausgeblendet, zu denen es mit der Auswahl darüber keine lieferbare Variante gibt
- Achtung: Nach dem Update die „Eigenschaften der Hierarchie“ auswählen. Die bisherigen sekundären Eigenschaften bleiben von Filter und Suche ausgeschlossen; die Einstellungen zum Ausblenden und zur Hierarchie entfallen

# 1.1.0
- Neue Option „Hierarchie“ (standardmäßig aus): Jede Eigenschaft hängt nur von den davor angezeigten ab. Ausgegraute Werte sind nicht anklickbar, und ein Wechsel ändert nie die davor angezeigten Werte

# 1.0.2
- Quadratisches Plugin-Icon ohne eigene Rundung, damit es in den Rahmen der Administration passt

# 1.0.1
- Schärferes Plugin-Icon (256 × 256 statt 40 × 40)

# 1.0.0
- Erste Version: sekundäre Varianteneigenschaften, die die Wählbarkeit der übrigen Eigenschaften nicht beeinflussen
- Beim Variantenwechsel bleiben primäre Werte erhalten, der erste lieferbare sekundäre Wert wird gewählt
- Nicht passende sekundäre Werte ausblenden oder ausgrauen (pro Verkaufskanal einstellbar)
- Sekundäre Werte werden von der Produktsuche und dem Produktfilter in Listings ausgeschlossen (einstellbar)
- Beim Variantenwechsel wird die Core-Einstellung zum Ausblenden ausverkaufter Abverkaufsartikel beachtet
- Unterstützt `ProductConfiguratorLoader::loadFromCombinations()` (Shopware 6.7.15+)
