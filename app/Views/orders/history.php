<?php

$statusLabels = [
    'PENDING_SOURCE' => 'Chờ xác nhận nguồn hàng',
    'NEEDS_COORDINATION' => 'Cần điều phối',
    'SOURCE_CONFIRMED' => 'Đã xác nhận nguồn hàng',
    'PREPARING' => 'Đang chuẩn bị',
    'HANDED_OVER' => 'Đã bàn giao',
    'DELIVERED' => 'Đã giao hàng',
    'CANCELLED' => 'Đã hủy',
];

$paymentLabels = [
    'UNPAID' => 'Chưa thanh toán',
    'DEPOSIT_PARTIAL' => 'Đã cọc một phần',
    'DEPOSIT_PAID' => 'Đã thanh toán tiền cọc',
    'PAID' => 'Đã thanh toán',
    'REFUND_PENDING' => 'Chờ hoàn tiền',
    'REFUNDED' => 'Đã hoàn tiền',
];

?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1">

    <title>Lịch sử đơn hàng - AquaFish</title>

    <link rel="stylesheet" href="<?= base_url('assets/css/app.css') ?>">
    <link rel="stylesheet" href="<?= base_url('assets/css/order-lookup.css') ?>">
    <link rel="stylesheet" href="<?= base_url('assets/css/ui-polish.css') ?>">
    <link rel="stylesheet" href="<?= base_url('assets/css/commerce-refine.css') ?>">
    <link rel="stylesheet" href="<?= base_url('assets/css/friendly-theme.css') ?>">
</head>

<body>

<div class="order-container wide-container">

    <a class="back-link"
       href="<?= site_url('account/profile') ?>">
        &larr; Quay lại tài khoản
    </a>

    <div class="order-card">

        <h1>Lịch sử đơn hàng</h1>

        <p class="description">
            Theo dõi các đơn hàng bạn đã đặt tại AquaFish.
        </p>

        <?php if (empty($orders)): ?>

            <div class="empty-state">

                <h2>Bạn chưa có đơn hàng</h2>

                <p class="description">
                    Các đơn hàng của bạn sẽ được hiển thị tại đây.
                </p>

                <a class="primary-button link-button"
                   href="<?= site_url('/') ?>">
                    Về trang chủ
                </a>

            </div>

        <?php else: ?>

            <div class="table-wrapper">

                <table class="order-table">

                    <thead>
                        <tr>
                            <th>Mã đơn hàng</th>
                            <th>Ngày đặt</th>
                            <th>Giá trị đơn</th>
                            <th>Trạng thái</th>
                            <th>Thanh toán</th>
                            <th>Thao tác</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php foreach ($orders as $order): ?>

                        <?php
                        $shippingConfirmed =
                            $order['shipping_fee_status'] === 'CONFIRMED';

                        $shippingFee = (float) $order['shipping_fee'];

                        $total = (float) $order['goods_total']
                            + $shippingFee;
                        ?>

                        <tr>

                            <td>
                                <?= esc($order['order_code']) ?>
                            </td>

                            <td>
                                <?= esc($order['created_at']) ?>
                            </td>

                            <td>
                                <?= number_format(
                                    $total,
                                    0, ',', '.'
                                ) ?> đ

                                <?php if (!$shippingConfirmed): ?>

                                    <br>

                                    <small>
                                        <?= $shippingFee > 0
                                            ? 'Dự kiến'
                                            : '+ phí giao chưa chốt' ?>
                                    </small>

                                <?php endif; ?>
                            </td>

                            <td>
                                <span class="status-box">
                                    <?= esc(
                                        $statusLabels[$order['status']]
                                        ?? $order['status']
                                    ) ?>
                                </span>
                            </td>

                            <td>
                                <?= esc(
                                    $paymentLabels[$order['payment_status']]
                                    ?? $order['payment_status']
                                ) ?>
                            </td>

                            <td>
                                <a href="<?= esc(site_url(
                                    'account/orders/'
                                    . rawurlencode($order['order_code'])
                                ), 'attr') ?>">
                                    Xem chi tiết
                                </a>
                            </td>

                        </tr>

                    <?php endforeach; ?>

                    </tbody>

                </table>

            </div>

        <?php endif; ?>

    </div>

</div>

</body>
</html>
