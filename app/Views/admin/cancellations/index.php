<?php

$statusLabels = [
    'PENDING_SOURCE'     => 'Chờ xác nhận nguồn',
    'NEEDS_COORDINATION' => 'Chờ điều phối',
    'SOURCE_CONFIRMED'   => 'Đã xác nhận nguồn',
    'PREPARING'          => 'Đang chuẩn bị',
    'HANDED_OVER'        => 'Đã bàn giao',
    'CANCELLED'          => 'Đã hủy',
];

helper('url');
?>

<?= $this->extend('layouts/admin') ?>
<?= $this->section('content') ?>

<h1 class="page-title">Hủy đơn và hoàn trả</h1>

<p class="page-lead">
    Tiếp nhận yêu cầu hủy, xử lý cọc và hoàn tồn theo phạm vi quản trị.
</p>

<section class="checkout-card">
    <h2 class="section-title">
        Danh sách đơn hàng (<?= count($orders) ?>)
    </h2>

    <?php if ($orders === []): ?>

        <p class="receipt-meta">
            Chưa có đơn hàng cần xử lý trong phạm vi của bạn.
        </p>

    <?php else: ?>

        <div class="admin-table-wrap">
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>Mã đơn</th>
                        <th>Trạng thái</th>
                        <th>Nguồn hàng</th>
                        <th>Bàn giao vận chuyển</th>
                        <th>Thao tác</th>
                    </tr>
                </thead>

                <tbody>
                    <?php foreach ($orders as $order): ?>

                        <tr>
                            <td>
                                <a href="<?= site_url(
                                    'admin/cancellations/' . (int) $order['id']
                                ) ?>">
                                    <?= esc($order['order_code']) ?>
                                </a>
                            </td>

                            <td>
                                <span class="badge is-small <?= $order['status'] === 'CANCELLED'
                                    ? 'tone-danger'
                                    : 'tone-info' ?>">

                                    <?= esc(
                                        $statusLabels[$order['status']]
                                        ?? $order['status']
                                    ) ?>

                                </span>
                            </td>

                            <td>
                                <?= match ($order['allocation_type']) {
                                    'SINGLE' => 'Một trại',
                                    'MULTI'  => 'Gom nhiều trại',
                                    default  => 'Chưa phân bổ',
                                } ?>
                            </td>

                            <td>
                                <?= empty($order['handed_over_at'])
                                    ? 'Chưa bàn giao'
                                    : esc($order['handed_over_at']) ?>
                            </td>

                            <td>
                                <a href="<?= site_url(
                                    'admin/cancellations/' . (int) $order['id']
                                ) ?>">
                                    Xử lý đơn
                                </a>
                            </td>
                        </tr>

                    <?php endforeach ?>
                </tbody>
            </table>
        </div>

    <?php endif ?>
</section>

<?= $this->endSection() ?>