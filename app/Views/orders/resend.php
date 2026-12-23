<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Gửi lại mã tra cứu - AquaFish</title>

    <link rel="stylesheet" href="<?= base_url('assets/css/app.css') ?>">
    <link rel="stylesheet" href="<?= base_url('assets/css/order-lookup.css') ?>">
    <link rel="stylesheet" href="<?= base_url('assets/css/ui-polish.css') ?>">
</head>

<body>

<div class="order-container">

    <a class="back-link"
       href="<?= site_url('orders/lookup') ?>">
        &larr; Quay lại tra cứu
    </a>

    <div class="order-card">

        <h1>Gửi lại mã tra cứu</h1>

        <p class="description">
            Nhập mã đơn hàng và địa chỉ email
            đã sử dụng khi đặt hàng.
        </p>

        <?php if (!empty($message)): ?>
            <div class="message info-message" role="status">
                <?= esc($message) ?>
            </div>
        <?php endif; ?>

        <form method="post"
              action="<?= site_url('orders/resend') ?>">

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
                <label for="email">Email đặt hàng</label>

                <input type="email"
                       id="email"
                       name="email"
                       placeholder="Nhập địa chỉ email"
                       maxlength="254"
                       required>
            </div>

            <button type="submit" class="primary-button">
                Gửi lại mã tra cứu
            </button>

        </form>

        <p class="description form-footer">
            Mã mới có hiệu lực trong 72 giờ.
            Mã cũ sẽ không còn hiệu lực sau khi cấp lại thành công.
        </p>

    </div>

</div>

</body>
</html>
