<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;

/**
 * Store header menu and account actions (Figma "Store Header" and "Mobile header").
 *
 * Each item is one of:
 *   - ['label' => ..., 'url' => 'path']              → always a link (site_url(path)).
 *   - ['label' => ..., 'category' => 'Tên danh mục'] → links to the catalog filtered by that category
 *     as soon as the category exists in `categories` and has an active SKU; until then it is a
 *     placeholder ("Sắp có"). Adding the data is enough, no code change needed.
 *   - ['label' => ..., 'url' => null]                → placeholder for a page built by a later task;
 *     set 'url' when that route exists.
 * Placeholders look the same as links (as in Figma) but show a "sắp có" toast when clicked.
 */
class StoreNav extends BaseConfig
{
    /** @var list<array{label: string, url?: string|null, category?: string}> */
    public array $menu = [
        ['label' => 'Trang chủ', 'url' => '/'],
        ['label' => 'Cá cảnh', 'url' => 'san-pham'],
        ['label' => 'Cây thủy sinh', 'category' => 'Cây thủy sinh'],
        ['label' => 'Thiết bị & Hồ cá', 'category' => 'Thiết bị & Hồ cá'],
        ['label' => 'Phụ kiện & Thức ăn', 'category' => 'Phụ kiện & Thức ăn'],
        ['label' => 'Tra cứu đơn hàng', 'url' => 'orders/lookup'],
        ['label' => 'Mua sỉ B2B', 'url' => 'b2b/register'],
    ];

    /** Header actions (desktop); `icon` is a symbol id in app/Views/layouts/_icons.php. */
    public array $actions = [
        ['label' => 'Tài khoản', 'icon' => 'user', 'url' => 'login'],
        ['label' => 'Đơn hàng', 'icon' => 'order', 'url' => 'account/orders'],
        ['label' => 'Yêu thích', 'icon' => 'heart', 'url' => null],
    ];

    /** Cart link; the header shows the quantity in a badge on the cart icon. */
    public ?string $cartUrl = 'gio-hang';

    /** Mobile header links (Figma "Mobile actions"). */
    public array $mobileMenu = [
        ['label' => 'Cá cảnh', 'url' => 'san-pham'],
        ['label' => 'Tra cứu đơn', 'url' => 'orders/lookup'],
        ['label' => 'Tài khoản', 'url' => 'login'],
    ];

    /** B2B registration page (catalog CTA). TODO(B2B): set when the registration route exists. */
    public ?string $b2bUrl = 'b2b/register';
}
