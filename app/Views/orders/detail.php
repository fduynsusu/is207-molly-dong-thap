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

$unitLabels = [
    'con' => 'con',
    'cap' => 'cặp',
    'bo' => 'bộ',
];

$backUrl = $isGuest
    ? site_url('orders/lookup')
    : site_url('account/orders');

$shippingConfirmed =
    $order['shipping_fee_status'] === 'CONFIRMED';

$goodsTotal = (float) $order['goods_total'];
$shippingFee = (float) $order['shipping_fee'];
$depositAmount = (float) $order['deposit_amount'];

$money = static function ($amount): string {
    return number_format((float) $amount, 0, ',', '.') . ' đ';
};

?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Chi tiết đơn hàng - AquaFish</title>

    <link rel="stylesheet" href="<?= base_url('assets/css/app.css') ?>">
    <link rel="stylesheet" href="<?= base_url('assets/css/order-lookup.css') ?>">
    <link rel="stylesheet" href="<?= base_url('assets/css/ui-polish.css') ?>">
    <link rel="stylesheet" href="<?= base_url('assets/css/commerce-refine.css') ?>">
    <link rel="stylesheet" href="<?= base_url('assets/css/friendly-theme.css') ?>">
</head>

<body>

<div class="order-container wide-container">

    <a class="back-link" href="<?= esc($backUrl, 'attr') ?>">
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

        <h2>Sản phẩm đã đặt</h2>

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

                            <?= esc(
                                $unitLabels[$item['sale_unit_snapshot']]
                                ?? $item['sale_unit_snapshot']
                            ) ?>
                        </td>

                        <td>
                            <?= $money($item['unit_price']) ?>
                        </td>

                        <td>
                            <?= $money($item['line_total']) ?>
                        </td>
                    </tr>

                <?php endforeach; ?>

                </tbody>

            </table>

        </div>

        <p class="description">
            Giá và quy cách bán được lưu theo đơn hàng,
            không thay đổi theo giá danh mục hiện tại.
        </p>

        <h2>Thông tin thanh toán</h2>

        <table class="summary-table">

            <tr>
                <td>Tạm tính</td>
                <td><?= $money($order['subtotal']) ?></td>
            </tr>

            <tr>
                <td>Giảm giá</td>
                <td><?= $money($order['discount_amount']) ?></td>
            </tr>

            <tr>
                <td>Tiền hàng sau giảm giá</td>
                <td><?= $money($goodsTotal) ?></td>
            </tr>

            <tr>
                <td>
                    Phí vận chuyển
                    <?= $shippingConfirmed ? '' : '(dự kiến)' ?>
                </td>

                <td>
                    <?php if ($shippingConfirmed): ?>

                        <?= $money($shippingFee) ?>

                    <?php elseif ($shippingFee > 0): ?>

                        <?= $money($shippingFee) ?>
                        (chưa chốt)

                    <?php else: ?>

                        Chưa chốt

                    <?php endif; ?>
                </td>
            </tr>

            <tr class="total-row">
                <td>
                    <?= $shippingConfirmed
                        ? 'Tổng giá trị đơn hàng'
                        : 'Tổng giá trị dự kiến' ?>
                </td>

                <td>
                    <?= $money($goodsTotal + $shippingFee) ?>

                    <?php if (!$shippingConfirmed && $shippingFee <= 0): ?>
                        + phí giao
                    <?php endif; ?>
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

        <h2>Thông tin tiền cọc</h2>

        <table class="summary-table">

            <tr class="total-row">
                <td>Cọc yêu cầu</td>
                <td><?= $money($depositAmount) ?></td>
            </tr>

            <tr>
                <td>Hạn cọc</td>

                <td>
                    <?= esc(
                        !empty($order['deposit_deadline'])
                            ? $order['deposit_deadline']
                            : 'Chưa xác định'
                    ) ?>
                </td>
            </tr>

            <tr>
                <td>Phương thức thanh toán đã chọn</td>

                <td>
                    <?= esc($order['selected_payment_method']) ?>
                </td>
            </tr>

        </table>

        <?php if (
            $order['payment_status'] === 'UNPAID'
            && in_array(
                $order['status'],
                ['PENDING_SOURCE', 'NEEDS_COORDINATION'],
                true
            )
        ): ?>

            <div class="message info-message">
                <strong>Đang kiểm tra nguồn hàng</strong>

                <p>
                    Vui lòng chưa chuyển tiền cọc
                    cho đến khi AquaFish xác nhận nguồn hàng.
                </p>
            </div>

        <?php endif; ?>

    </div>

</div>

</body>
</html>
