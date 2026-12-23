<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Tra cứu đơn hàng - AquaFish</title>

    <link rel="stylesheet" href="<?= base_url('assets/css/app.css') ?>">
    <link rel="stylesheet" href="<?= base_url('assets/css/order-lookup.css') ?>">
    <link rel="stylesheet" href="<?= base_url('assets/css/ui-polish.css') ?>">
</head>

<body>

<div class="order-container">

    <a class="back-link" href="<?= site_url('/') ?>">
        &larr; Về trang chủ
    </a>

    <div class="order-card">

        <h1>Tra cứu đơn hàng</h1>

        <p class="description">
            Nhập mã đơn hàng và mã tra cứu được gửi
            đến email xác nhận đơn hàng của bạn.
        </p>

        <?php if (!empty($message)): ?>
            <div class="message error-message" role="alert">
                <?= esc($message) ?>
            </div>
        <?php endif; ?>

        <form method="post"
              action="<?= site_url('orders/lookup') ?>">

            <?= csrf_field() ?>

            <div class="form-group">
                <label for="order_code">Mã đơn hàng</label>

                <input type="text"
                       id="order_code"
                       name="order_code"
                       placeholder="Nhập mã đơn hàng"
                       maxlength="32"
                       required>
            </div>

            <div class="form-group">
                <label for="secret">Mã tra cứu</label>

                <input type="password"
                       id="secret"
                       name="secret"
                       placeholder="Nhập mã tra cứu"
                       maxlength="128"
                       autocomplete="off"
                       required>
            </div>

            <button type="submit" class="primary-button">
                Tra cứu đơn hàng
            </button>

        </form>

        <div class="form-footer">
            Bạn quên mã tra cứu?

            <a href="<?= site_url('orders/resend') ?>">
                Gửi lại mã
            </a>
        </div>

    </div>

</div>

</body>
</html>
