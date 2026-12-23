<?php

helper('url');

if (! function_exists('format_vnd')) {
    /** 45000 → "45.000 đ" (Figma format, non-breaking space so the unit never wraps alone). */
    function format_vnd(float|int|string $amount): string
    {
        return number_format((float) $amount, 0, ',', '.') . "\u{00A0}đ";
    }
}

if (! function_exists('sale_unit_label')) {
    /** Database code (con/cap/bo) → display label. */
    function sale_unit_label(string $unit): string
    {
        return ['con' => 'Con', 'cap' => 'Cặp', 'bo' => 'Bộ'][$unit] ?? $unit;
    }
}

if (! function_exists('sale_unit_spec')) {
    /**
     * Lower-case sale unit with its fish count where it is fixed: "con", "cặp (2 con)", "bộ".
     * A "bộ" has no fixed size in the schema, so no count is claimed for it.
     */
    function sale_unit_spec(string $unit): string
    {
        return ['con' => 'con', 'cap' => 'cặp (2 con)', 'bo' => 'bộ'][$unit] ?? $unit;
    }
}

if (! function_exists('catalog_image_url')) {
    /** Only http(s) URLs or site-relative paths are rendered; anything else falls back to the placeholder. */
    function catalog_image_url(?string $path): ?string
    {
        if ($path === null || trim($path) === '') {
            return null;
        }
        if (preg_match('#^https?://#i', $path) === 1) {
            return $path;
        }
        if (preg_match('#^[a-z][a-z0-9+.-]*:#i', $path) === 1 || str_starts_with($path, '//')) {
            return null;
        }

        return base_url(ltrim($path, '/'));
    }
}

if (! function_exists('catalog_item')) {
    /** Public representation of one SKU row, shared by the HTML views and the JSON API. */
    function catalog_item(array $row): array
    {
        return [
            'sku_code'        => $row['sku_code'],
            'product_name'    => $row['product_name'],
            'category'        => $row['category_name'],
            'sale_unit'       => $row['sale_unit'],
            'sale_unit_label' => sale_unit_label($row['sale_unit']),
            'sale_unit_spec'  => sale_unit_spec($row['sale_unit']),
            'grade'           => $row['grade'],
            'unit_price'      => (int) round((float) $row['unit_price']),
            'price_text'      => format_vnd($row['unit_price']),
            'image_url'       => catalog_image_url($row['image_url'] ?? null),
            'url'             => site_url('san-pham/' . rawurlencode($row['sku_code'])),
            'variant_count'   => (int) ($row['variant_count'] ?? 1),
            'price_range'     => (float) ($row['max_price'] ?? $row['unit_price']) > (float) $row['unit_price']
                ? format_vnd($row['unit_price']) . ' – ' . format_vnd($row['max_price'])
                : format_vnd($row['unit_price']),
        ];
    }
}

if (! function_exists('store_link')) {
    /** site_url() for a configured path, or null for a placeholder (url => null). */
    function store_link(?string $path): ?string
    {
        return $path === null ? null : site_url($path);
    }
}

if (! function_exists('store_menu')) {
    /**
     * Resolves Config\StoreNav::$menu into [label, href|null].
     * Category items link to the filtered catalog only once that category has visible SKUs.
     *
     * @param list<array{id: int|string, name: string}> $categories visible categories (CatalogModel::categories())
     */
    function store_menu(array $categories): array
    {
        $ids   = array_column($categories, 'id', 'name');
        $items = [];
        foreach (config('StoreNav')->menu as $item) {
            $href = null;
            if (array_key_exists('category', $item)) {
                if (isset($ids[$item['category']])) {
                    $href = site_url('san-pham') . '?category%5B%5D=' . (int) $ids[$item['category']];
                }
            } elseif ($item['label'] === 'Cá cảnh') {
                $fishIds = [];
                foreach (['Molly', 'Guppy', 'Endler'] as $fishCat) {
                    if (isset($ids[$fishCat])) {
                        $fishIds[] = 'category%5B%5D=' . (int) $ids[$fishCat];
                    }
                }
                $href = $fishIds !== []
                    ? site_url('san-pham') . '?' . implode('&', $fishIds)
                    : store_link($item['url'] ?? null);
            } else {
                $href = store_link($item['url'] ?? null);
            }
            $items[] = ['label' => $item['label'], 'href' => $href];
        }

        return $items;
    }
}
