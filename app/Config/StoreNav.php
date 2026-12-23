<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;

class StoreNav extends BaseConfig
{
    // Menu điều hướng chính
    public array $menu = [
        ['label' => 'Trang chủ', 'url' => '/'],
        ['label' => 'Cá cảnh', 'url' => 'san-pham'],
        ['label' => 'Cây thủy sinh', 'category' => 'Cây thủy sinh'],
        ['label' => 'Thiết bị & Hồ cá', 'category' => 'Thiết bị & Hồ cá'],
        ['label' => 'Phụ kiện & Thức ăn', 'category' => 'Phụ kiện & Thức ăn'],
        ['label' => 'Tra cứu đơn hàng', 'url' => 'orders/lookup'],
        ['label' => 'Mua sỉ B2B', 'url' => 'b2b/register'],
    ];

    // Các chức năng trên Header Desktop
    public array $actions = [
        ['label' => 'Tài khoản', 'icon' => 'user', 'url' => 'login'],
        ['label' => 'Đơn hàng', 'icon' => 'order', 'url' => 'account/orders'],
        ['label' => 'Yêu thích', 'icon' => 'heart', 'url' => null],
    ];

    // Đường dẫn giỏ hàng CODE-08
    public ?string $cartUrl = 'gio-hang';

    // Menu trên Mobile
    public array $mobileMenu = [
        ['label' => 'Cá cảnh', 'url' => 'san-pham'],
        ['label' => 'Tra cứu đơn', 'url' => 'orders/lookup'],
        ['label' => 'Đơn hàng', 'url' => 'account/orders'],
    ];

    /** B2B registration page (catalog CTA). TODO(B2B): set when the registration route exists. */
    public ?string $b2bUrl = 'b2b/register';
}
