<?php

namespace App\Libraries;

/**
 * Validates and normalises public catalog query parameters (search, filters, sort, page).
 * Only whitelisted values reach the query builder; anything else is reported as an error.
 */
final class CatalogFilter
{
    public const PER_PAGE = 12;
    public const UNITS    = ['con', 'cap', 'bo'];

    /**
     * TODO(CODE-05, chờ nhóm quyết): "featured" (Nổi bật) is a UI placeholder from Figma MH01.
     * There is no sales/curation data yet and the handoff forbids unproven "bán chạy" labels,
     * so it currently orders like "newest". Change CatalogModel::applySort() once the rule is agreed.
     */
    public const SORTS = ['featured', 'newest', 'price_asc', 'price_desc', 'name'];

    /** Price presets shown in the MH01 filter sidebar: key => [min, max] in VND (inclusive). */
    public const PRICE_RANGES = [
        'lt50'   => [null, 49_999],
        '50-150' => [50_000, 150_000],
        'gt150'  => [150_001, null],
    ];

    private const MAX_QUERY_LENGTH = 100;
    private const MAX_PRICE        = 1_000_000_000;
    private const MAX_PAGE         = 10_000;
    private const MAX_LIST         = 20;

    /**
     * @return array{q: string, category: list<int>, unit: list<string>, price: string|null, min_price: int|null, max_price: int|null, sort: string, page: int}
     */
    public static function defaults(): array
    {
        return ['q' => '', 'category' => [], 'unit' => [], 'price' => null, 'min_price' => null, 'max_price' => null, 'sort' => 'featured', 'page' => 1];
    }

    /**
     * Invalid fields keep their default value and are listed in `errors`, so an HTML page
     * can fall back silently while the JSON API rejects the request.
     * `category` and `unit` accept a single value or an array (category[]=1&category[]=2).
     *
     * @return array{filters: array, errors: array<string, string>}
     */
    public static function parse(array $input): array
    {
        $filters = self::defaults();
        $errors  = [];

        $query = $input['q'] ?? '';
        if (! is_string($query) || ($normalised = preg_replace('/\s+/u', ' ', $query)) === null) {
            $errors['q'] = 'Từ khóa không hợp lệ.';
        } elseif (mb_strlen(trim($normalised)) > self::MAX_QUERY_LENGTH) {
            $errors['q'] = 'Từ khóa tối đa ' . self::MAX_QUERY_LENGTH . ' ký tự.';
        } else {
            $filters['q'] = trim($normalised);
        }

        foreach (['min_price' => [0, self::MAX_PRICE], 'max_price' => [0, self::MAX_PRICE], 'page' => [1, self::MAX_PAGE]] as $field => [$min, $max]) {
            $raw = $input[$field] ?? '';
            if ($raw === '') {
                continue;
            }
            if (! self::isIntInRange($raw, $min, $max)) {
                $errors[$field] = self::label($field) . ' không hợp lệ.';

                continue;
            }
            $filters[$field] = (int) $raw;
        }

        $categories = self::listInput($input['category'] ?? []);
        if ($categories === null) {
            $errors['category'] = self::label('category') . ' không hợp lệ.';
        } else {
            foreach ($categories as $raw) {
                if (! self::isIntInRange($raw, 1, PHP_INT_MAX)) {
                    $errors['category'] = self::label('category') . ' không hợp lệ.';
                    break;
                }
                $filters['category'][] = (int) $raw;
            }
            $filters['category'] = isset($errors['category']) ? [] : array_values(array_unique($filters['category']));
        }

        $units = self::listInput($input['unit'] ?? []);
        if ($units === null || array_diff($units, self::UNITS) !== []) {
            $errors['unit'] = self::label('unit') . ' không hợp lệ.';
        } else {
            // Keep the canonical order con → cặp → bộ regardless of the query-string order.
            $filters['unit'] = array_values(array_intersect(self::UNITS, $units));
        }

        $sort = $input['sort'] ?? '';
        if ($sort !== '') {
            if (! is_string($sort) || ! in_array($sort, self::SORTS, true)) {
                $errors['sort'] = self::label('sort') . ' không hợp lệ.';
            } else {
                $filters['sort'] = $sort;
            }
        }

        $price = $input['price'] ?? '';
        if ($price !== '') {
            if (! is_string($price) || ! array_key_exists($price, self::PRICE_RANGES)) {
                $errors['price'] = self::label('price') . ' không hợp lệ.';
            } elseif ($filters['min_price'] !== null || $filters['max_price'] !== null) {
                $errors['price'] = 'Chỉ chọn khoảng giá có sẵn hoặc nhập giá từ/đến, không dùng cả hai.';
            } else {
                $filters['price'] = $price;
                [$filters['min_price'], $filters['max_price']] = self::PRICE_RANGES[$price];
            }
        }

        if ($filters['min_price'] !== null && $filters['max_price'] !== null && $filters['min_price'] > $filters['max_price']) {
            $errors['max_price'] = 'Giá đến phải lớn hơn hoặc bằng giá từ.';
            $filters['max_price'] = null;
        }

        return ['filters' => $filters, 'errors' => $errors];
    }

    /**
     * Query-string parameters for links: defaults are omitted so URLs stay short.
     * Prices coming from a preset are carried by `price` only.
     */
    public static function toQuery(array $filters, array $override = []): array
    {
        $merged = array_replace($filters, $override);
        if (($merged['price'] ?? null) !== null) {
            unset($merged['min_price'], $merged['max_price']);
        }
        $query = [];
        foreach (self::defaults() as $key => $default) {
            if (isset($merged[$key]) && $merged[$key] !== '' && $merged[$key] !== [] && $merged[$key] !== $default) {
                $query[$key] = $merged[$key];
            }
        }

        return $query;
    }

    /** http_build_query() with `key[]=` (instead of `key[0]=`) for list parameters, matching jQuery.param(). */
    public static function queryString(array $filters, array $override = []): string
    {
        return preg_replace('/%5B\d+%5D=/', '%5B%5D=', http_build_query(self::toQuery($filters, $override)));
    }

    /** @return list<string>|null null when the value is neither a string nor a flat list of strings. */
    private static function listInput(mixed $value): ?array
    {
        if (is_string($value)) {
            return $value === '' ? [] : [$value];
        }
        if (! is_array($value) || count($value) > self::MAX_LIST) {
            return null;
        }
        foreach ($value as $item) {
            if (! is_string($item)) {
                return null;
            }
        }

        return array_values(array_filter($value, static fn (string $item): bool => $item !== ''));
    }

    private static function isIntInRange(mixed $raw, int $min, int $max): bool
    {
        return is_string($raw) && preg_match('/^\d{1,19}$/', $raw) === 1 && (int) $raw >= $min && (int) $raw <= $max;
    }

    private static function label(string $field): string
    {
        return [
            'category'  => 'Loại cá',
            'min_price' => 'Giá từ',
            'max_price' => 'Giá đến',
            'price'     => 'Khoảng giá',
            'page'      => 'Trang',
            'unit'      => 'Quy cách bán',
            'sort'      => 'Cách sắp xếp',
        ][$field];
    }
}
