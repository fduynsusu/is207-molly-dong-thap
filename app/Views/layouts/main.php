<?php
/**
 * Shared store layout (Figma "Store Header", "Mobile header" and footer) for catalog and detail.
 * Optional view data: $title, $headerQuery, $categories (resolves category menu items).
 */
helper(['url', 'catalog']);
$nav       = config('StoreNav');
$menu      = store_menu($categories ?? []);
$cartHref  = store_link($nav->cartUrl);
$cartCount = (new \App\Libraries\CartService())->count();
$cartBadge = $cartCount > 99 ? '99+' : (string) $cartCount;
$cartInner = '<span class="cart-icon-wrap" aria-hidden="true">'
    . '<svg class="icon icon-cart"><use href="#i-cart"></use></svg>'
    . '<span class="cart-count js-cart-count"' . ($cartCount === 0 ? ' hidden' : '') . '>' . $cartBadge . '</span>'
    . '</span><span class="cart-label">Giỏ hàng</span>'
    . '<span class="visually-hidden js-cart-count-a11y"> (' . $cartCount . ' sản phẩm)</span>';
$user = session()->get(\App\Libraries\AuthService::SESSION_KEY);
$accountUrl = $user ? (($user['role'] ?? '') === 'CUSTOMER' ? 'account/profile' : 'admin') : 'login';

/** Link when $href is set, otherwise a same-looking placeholder that shows a "sắp có" toast. */
$anchor = static function (?string $href, string $class, string $inner): string {
    return $href !== null
        ? '<a class="' . $class . '" href="' . esc($href, 'attr') . '">' . $inner . '</a>'
        : '<a class="' . $class . '" href="#" role="button" aria-disabled="true" data-soon="Tính năng này đang được hoàn thiện.">' . $inner . '</a>';
};
?>
<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="cart-endpoint" content="<?= esc(site_url('api/cart/add'), 'attr') ?>">
    <meta name="csrf-name" content="<?= esc(csrf_token(), 'attr') ?>">
    <meta name="csrf-hash" content="<?= esc(csrf_hash(), 'attr') ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= esc($title ?? 'AquaFish') ?> · AquaFish</title>
    <meta name="description" content="AquaFish – cá Guppy và Molly từ các trại thành viên Trại cá Molly Đồng Tháp.">
    <link rel="preload" href="<?= base_url('assets/fonts/nunito-vietnamese-wght-normal.woff2') ?>" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="<?= base_url('assets/css/app.css') ?>">
    <link rel="stylesheet" href="<?= base_url('assets/css/support-chat.css') ?>">
    <?= $this->renderSection('styles') ?>
    <link rel="stylesheet" href="<?= base_url('assets/css/ui-polish.css') ?>">
</head>
<body class="store-body">
<?= view('layouts/_icons') ?>
<a class="skip-link" href="#main">Bỏ qua đến nội dung chính</a>

<header class="site-header">
    <!-- Desktop: Figma "Store Header" -->
    <div class="desktop-header">
        <div class="topbar">
            <div class="container topbar-inner">
                <p class="topbar-left">Hỗ trợ: hotline demo&nbsp;&nbsp;&nbsp;•&nbsp;&nbsp;&nbsp;Showroom Đồng Tháp (demo)</p>
                <p>Nguồn hàng được xác nhận trước khi chuyển cọc</p>
            </div>
        </div>

        <div class="container header-main">
            <a class="logo" href="<?= site_url('/') ?>">
                <svg class="icon-logo" aria-hidden="true"><use href="#i-fish"></use></svg>
                <span>AquaFish</span>
            </a>

            <form class="header-search" action="<?= site_url('san-pham') ?>" method="get" role="search">
                <label class="visually-hidden" for="header-q">Tìm cá, danh mục hoặc sản phẩm</label>
                <svg class="icon icon-search" aria-hidden="true"><use href="#i-search"></use></svg>
                <input id="header-q" class="js-search-input" type="search" name="q" maxlength="100"
                       placeholder="Tìm cá, danh mục hoặc sản phẩm…" value="<?= esc($headerQuery ?? '', 'attr') ?>" autocomplete="off">
                <button type="submit" class="visually-hidden">Tìm</button>
            </form>

            <ul class="header-actions">
                <?php foreach ($nav->actions as $action): ?>
                    <li><?= $anchor(store_link($action['icon'] === 'user' ? $accountUrl : ($action['url'] ?? null)), 'header-action',
                        '<svg class="icon" aria-hidden="true"><use href="#i-' . esc($action['icon'], 'attr') . '"></use></svg><span>' . esc($action['label']) . '</span>') ?></li>
                <?php endforeach ?>
                <li><?= $anchor($cartHref, 'header-cart', $cartInner) ?></li>
            </ul>
        </div>

        <nav class="main-nav" aria-label="Danh mục chính">
            <ul class="container main-nav-list">
                <?php foreach ($menu as $item): ?>
                    <li><?= $anchor($item['href'], 'nav-link', esc($item['label'])) ?></li>
                <?php endforeach ?>
            </ul>
        </nav>
    </div>

    <!-- Mobile: Figma "Mobile header" -->
    <div class="mobile-header">
        <a class="mobile-logo" href="<?= site_url('/') ?>">AquaFish</a>
        <nav class="mobile-actions" aria-label="Điều hướng nhanh">
            <?php foreach ($nav->mobileMenu as $item): ?>
                <?= $anchor(store_link(($item['url'] ?? null) === 'login' ? $accountUrl : ($item['url'] ?? null)), 'mobile-action', esc($item['label'])) ?>
            <?php endforeach ?>
            <?= $anchor($cartHref, 'mobile-action mobile-cart', $cartInner) ?>
        </nav>
        <p class="mobile-tagline">Xác nhận nguồn trước khi chuyển cọc</p>
    </div>
</header>

<main id="main" class="container site-main">
    <?= $this->renderSection('content') ?>
</main>

<footer class="site-footer">
    <div class="container footer-inner">
        <p class="footer-left">AquaFish · Kết nối những dòng nước trong lành</p>
        <p class="footer-right">UI demo · Ảnh và dữ liệu minh họa</p>
    </div>
</footer>

<div id="toast" class="toast" role="status" aria-live="polite" hidden></div>

<script src="<?= base_url('assets/lib/jquery-3.7.1.min.js') ?>"></script>
<script src="<?= base_url('assets/js/store.js') ?>"></script>
<?= $this->renderSection('scripts') ?>
</body>
</html>
