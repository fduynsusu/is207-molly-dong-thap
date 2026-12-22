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
    'DEPOSIT_PARTIAL' => 'Đã thanh toán một phần tiền cọc',
    'DEPOSIT_PAID' => 'Đã thanh toán tiền cọc',
    'PAID' => 'Đã thanh toán',
    'REFUND_PENDING' => 'Chờ hoàn tiền',
    'REFUNDED' => 'Đã hoàn tiền',
];

$backUrl = $isGuest
    ? site_url('orders/lookup')
    : site_url('account/orders');

?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Chi tiết đơn hàng - AquaFish</title>

    <link rel="stylesheet"
          href="<?= base_url('assets/css/order-lookup.css') ?>">
</head>

<body>

<div class="order-container wide-container">

    <a class="back-link" href="<?= $backUrl ?>">
        &larr; Quay lại
    </a>

    <div class="order-card">

        <h1>Chi tiết đơn hàng</h1>

        <h2><?= esc($order['order_code']) ?></h2>

        <div class="status-box">
            <?= esc(
                $statusLabels[$order['status']]
                ?? $order['status']
            ) ?>
        </div>

        <p>
            Ngày đặt:
            <?= esc($order['created_at']) ?>
        </p>

        <h2>Thông tin nhận hàng</h2>

        <p>
            Người nhận:
            <?= esc($order['recipient_name']) ?>
        </p>

        <p>
            Số điện thoại:
            <?= esc($order['recipient_phone']) ?>
        </p>

        <p>
            Địa chỉ:
            <?= esc($order['shipping_address']) ?>
        </p>

        <h2>Sản phẩm</h2>

        <div class="table-wrapper">
            <table class="order-table">

                <thead>
                    <tr>
                        <th>Sản phẩm</th>
                        <th>Số lượng</th>
                        <th>Đơn giá</th>
                        <th>Thành tiền</th>
                    </tr>
                </thead>

                <tbody>

                <?php foreach ($order['items'] as $item): ?>

                    <tr>
                        <td>
                            <?= esc($item['product_name_snapshot']) ?>
                            <br>

                            <small>
                                <?= esc($item['sku_code_snapshot']) ?>
                            </small>
                        </td>

                        <td>
                            <?= esc($item['quantity']) ?>
                        </td>

                        <td>
                            <?= number_format(
                                (float) $item['unit_price'],
                                0, ',', '.'
                            ) ?> đ
                        </td>

                        <td>
                            <?= number_format(
                                (float) $item['line_total'],
                                0, ',', '.'
                            ) ?> đ
                        </td>
                    </tr>

                <?php endforeach; ?>

                </tbody>

            </table>
        </div>

        <h2>Thông tin thanh toán</h2>

        <table class="summary-table">

            <tr>
                <td>Tạm tính</td>
                <td>
                    <?= number_format(
                        (float) $order['subtotal'],
                        0, ',', '.'
                    ) ?> đ
                </td>
            </tr>

            <tr>
                <td>Giảm giá</td>
                <td>
                    <?= number_format(
                        (float) $order['discount_amount'],
                        0, ',', '.'
                    ) ?> đ
                </td>
            </tr>

            <tr>
                <td>Tiền hàng sau giảm giá</td>
                <td>
                    <?= number_format(
                        (float) $order['goods_total'],
                        0, ',', '.'
                    ) ?> đ
                </td>
            </tr>

            <tr>
                <td>
                    Phí vận chuyển

                    <?php if ($order['shipping_fee_status'] !== 'CONFIRMED'): ?>
                        (dự kiến)
                    <?php endif; ?>
                </td>

                <td>
                    <?= number_format(
                        (float) $order['shipping_fee'],
                        0, ',', '.'
                    ) ?> đ
                </td>
            </tr>

            <tr class="total-row">
                <td>
                    <?= $order['shipping_fee_status'] === 'CONFIRMED'
                        ? 'Tổng giá trị đơn hàng'
                        : 'Tổng giá trị dự kiến' ?>
                </td>

                <td>
                    <?= number_format(
                        (float) $order['goods_total']
                        + (float) $order['shipping_fee'],
                        0, ',', '.'
                    ) ?> đ
                </td>
            </tr>

            <tr>
                <td>Trạng thái thanh toán</td>

                <td>
                    <?= esc(
                        $paymentLabels[$order['payment_status']]
                        ?? $order['payment_status']
                    ) ?>
                </td>
            </tr>

        </table>

    </div>

</div>

</body>
</html>