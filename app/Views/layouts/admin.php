<?php
helper('url');

$user = (new \App\Libraries\AuthService())->currentUser(false);
$super = ($user['role'] ?? '') === 'SUPER_ADMIN';
$scope = $super ? 'Admin tổng' : 'Trại #' . (int) ($user['farm_id'] ?? 0);

$nav = [
    'overview' => ['Tổng quan', site_url('admin'), 'i-grid'],
    'allocations' => ['Điều phối đơn', site_url('admin/allocations'), 'i-order'],
    'fulfillment' => ['Chuẩn bị & giao', site_url('admin/fulfillment'), 'i-order'],
    'payments' => ['Khoản thu', $super ? site_url('admin/payments') : null, 'i-order'],
    'cancellations' => ['Hủy đơn & hoàn trả', site_url('admin/cancellations'), 'i-order'],
    'catalog' => ['Sản phẩm', $super ? site_url('admin/catalog') : null, 'i-fish'],
    'stocks' => ['Tồn kho', site_url('admin/stocks'), 'i-grid'],
    'b2b' => ['Hồ sơ B2B', $super ? site_url('admin/b2b') : null, 'i-order'],
    'support' => ['Hỗ trợ khách', site_url('admin/support'), 'i-order'],
    'stats' => ['Thống kê', site_url('admin/statistics'), 'i-grid'],
];

$path = trim(uri_string(), '/');

$active = $adminActive ?? match (true) {
    str_starts_with($path, 'admin/allocations'),
    str_starts_with($path, 'admin/orders') => 'allocations',
    str_starts_with($path, 'admin/fulfillment') => 'fulfillment',
    str_starts_with($path, 'admin/payments') => 'payments',
    str_starts_with($path, 'admin/cancellations') => 'cancellations',
    str_starts_with($path, 'admin/catalog') => 'catalog',
    str_starts_with($path, 'admin/stocks') => 'stocks',
    str_starts_with($path, 'admin/b2b') => 'b2b',
    str_starts_with($path, 'admin/fulfillment') => 'fulfillment',
    str_starts_with($path, 'admin/support') => 'support',
    str_starts_with($path, 'admin/statistics') => 'stats',
    default => 'overview',
};

$adminCrumb ??= 'Quản trị / ' . $nav[$active][0];
$back = $adminBack ?? null;
?>
<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title><?= esc($title ?? 'Quản trị') ?> · AquaFish Admin</title>

    <link rel="preload"
          href="<?= base_url('assets/fonts/nunito-vietnamese-wght-normal.woff2') ?>"
          as="font"
          type="font/woff2"
          crossorigin>

    <link rel="stylesheet" href="<?= base_url('assets/css/app.css') ?>">
    <link rel="stylesheet" href="<?= base_url('assets/css/checkout.css') ?>">
    <link rel="stylesheet" href="<?= base_url('assets/css/admin.css') ?>">
    <link rel="stylesheet" href="<?= base_url('assets/css/admin-legacy.css') ?>">
    <link rel="stylesheet" href="<?= base_url('assets/css/support-chat.css') ?>">

    <?= $this->renderSection('styles') ?>

    <link rel="stylesheet" href="<?= base_url('assets/css/ui-polish.css') ?>">
    <link rel="stylesheet" href="<?= base_url('assets/css/commerce-refine.css') ?>">
    <link rel="stylesheet" href="<?= base_url('assets/css/friendly-theme.css') ?>">
</head>

<body class="admin-body">

<?= view('layouts/_icons') ?>

<svg xmlns="http://www.w3.org/2000/svg" hidden>
    <symbol id="i-grid" viewBox="0 0 20 20">
        <g fill="none" stroke="currentColor" stroke-width="1.6">
            <rect x="2.5" y="2.5" width="6" height="6" rx="1"/>
            <rect x="11.5" y="2.5" width="6" height="6" rx="1"/>
            <rect x="2.5" y="11.5" width="6" height="6" rx="1"/>
            <rect x="11.5" y="11.5" width="6" height="6" rx="1"/>
        </g>
    </symbol>
</svg>

<a class="skip-link" href="#main">
    Bỏ qua đến nội dung chính
</a>

<header class="admin-topbar">

    <a class="admin-brand" href="<?= site_url('admin') ?>">
        <svg class="admin-brand-icon" aria-hidden="true">
            <use href="#i-fish"></use>
        </svg>

        <span>
            AquaFish / Admin
            <span class="only-mobile">
                · <?= $super ? 'Tổng' : esc($scope) ?>
            </span>
        </span>
    </a>

    <p class="admin-crumbs only-desktop">
        <?= esc($adminCrumb ?? 'Vận hành') ?>
    </p>

    <span class="badge tone-info admin-scope only-desktop">
        <?= esc($scope) ?>
    </span>

    <a class="admin-store-link" href="<?= site_url('/') ?>">
        Xem cửa hàng ↗
    </a>

    <?php if ($back !== null): ?>
        <a class="admin-back only-mobile"
           href="<?= esc($back[0], 'attr') ?>">
            ← <?= esc($back[1]) ?>
        </a>
    <?php endif ?>

</header>

<nav class="admin-mobile-nav" aria-label="Điều hướng quản trị">

    <?php foreach ($nav as $key => [$label, $href]): ?>

        <?php if ($href !== null): ?>

            <a href="<?= esc($href, 'attr') ?>"
               class="<?= $key === $active ? 'is-active' : '' ?>"
               <?= $key === $active ? 'aria-current="page"' : '' ?>>

                <?= esc($label) ?>

            </a>

        <?php endif ?>

    <?php endforeach ?>

    <a href="<?= site_url('account/profile') ?>">
        Hồ sơ
    </a>

    <form method="post"
          action="<?= site_url('logout') ?>"
          class="admin-mobile-logout">

        <?= csrf_field() ?>

        <button type="submit">
            Đăng xuất
        </button>

    </form>

</nav>

<div class="admin-workspace">

    <nav class="admin-sidebar only-desktop" aria-label="Quản trị">

        <p class="admin-sidebar-label">
            <?= esc(mb_strtoupper($scope)) ?>
        </p>

        <ul>

            <?php foreach ($nav as $key => [$label, $href, $icon]): ?>

                <?php if ($href === null) continue; ?>

                <li>

                    <a class="admin-nav<?= $key === $active ? ' is-active' : '' ?>"
                       href="<?= esc($href, 'attr') ?>"
                       <?= $key === $active ? 'aria-current="page"' : '' ?>>

                        <svg aria-hidden="true">
                            <use href="#<?= $icon ?>"></use>
                        </svg>

                        <span><?= esc($label) ?></span>

                    </a>

                </li>

            <?php endforeach ?>

        </ul>

        <p class="admin-sidebar-note">
            <?= $super
                ? 'Admin tổng xem dữ liệu mọi trại.'
                : 'Không truy cập dữ liệu trại khác.' ?>
        </p>

        <a class="admin-sidebar-link"
           href="<?= site_url('account/profile') ?>">
            Hồ sơ cá nhân
        </a>

        <form method="post"
              action="<?= site_url('logout') ?>"
              class="admin-logout">

            <?= csrf_field() ?>

            <button type="submit">
                Đăng xuất
            </button>

        </form>

    </nav>

    <main class="admin-content" id="main">

        <?= $this->renderSection('content') ?>

    </main>

</div>

<div id="toast"
     class="toast"
     role="status"
     aria-live="polite"
     hidden>
</div>

<script src="<?= base_url('assets/lib/jquery-3.7.1.min.js') ?>"></script>
<script src="<?= base_url('assets/js/store.js') ?>"></script>

<?= $this->renderSection('scripts') ?>

</body>
</html>
