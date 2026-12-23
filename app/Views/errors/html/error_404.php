<?php helper('url'); ?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Không tìm thấy trang · AquaFish</title>
    <link rel="stylesheet" href="<?= base_url('assets/css/app.css') ?>">
    <link rel="stylesheet" href="<?= base_url('assets/css/ui-polish.css') ?>">
</head>
<body>
<main class="container site-main error-page">
    <p class="error-code">404</p>
    <h1 class="page-title">Không tìm thấy trang</h1>
    <p>
        <?php if (ENVIRONMENT !== 'production') : ?>
            <?= nl2br(esc($message)) ?>
        <?php else : ?>
            Trang hoặc sản phẩm bạn tìm không tồn tại hoặc đã ngừng bán.
        <?php endif; ?>
    </p>
    <a class="btn btn-primary" href="<?= site_url('/') ?>">Khám phá cá cảnh</a>
</main>
</body>
</html>
