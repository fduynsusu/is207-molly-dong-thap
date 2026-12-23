<?= $this->extend('layouts/admin') ?>
<?= $this->section('content') ?>
<?php
$money         = static fn ($v): string => number_format((float) $v, 0, ',', '.') . ' đ';
$isSuper       = ($user['role'] ?? '') === 'SUPER_ADMIN';
$isMulti       = ($order['allocation_type'] ?? '') === 'MULTI';
$sourceReady   = $order['stock_deducted_at'] !== null;
$depositReady  = $summary['verified_deposit'] >= $summary['deposit_required'];
$canPrepare    = $sourceReady && $depositReady && in_array($order['status'], ['SOURCE_CONFIRMED', 'PREPARING'], true);
$canHandover   = $sourceReady && $depositReady && $order['status'] === 'PREPARING' && (! $isMulti || ($isSuper && $consolidation['all_ready']));
$canDeliver    = $isSuper && $order['status'] === 'HANDED_OVER';
?>
<section class="admin-panel" style="margin-bottom:16px;">
    <h1 style="margin-top:0;">Vận hành đơn <?= esc($order['order_code']) ?> (#<?= (int) $order['id'] ?>)</h1>

    <?php if (session()->getFlashdata('success')): ?>
        <div class="alert alert-success" style="margin-bottom:12px;"><?= esc((string) session()->getFlashdata('success')) ?></div>
    <?php endif; ?>
    <?php if (session()->getFlashdata('error')): ?>
        <div class="alert alert-error" style="margin-bottom:12px;"><?= esc((string) session()->getFlashdata('error')) ?></div>
    <?php endif; ?>

    <p>
        <strong>Trạng thái vận hành:</strong> <?= esc($order['status']) ?> ·
        <strong>Thanh toán:</strong> <?= esc($order['payment_status']) ?> ·
        <strong>Loại đơn:</strong> <?= esc((string) ($order['allocation_type'] ?? 'Chưa phân bổ')) ?>
        <?php if (! empty($order['hub_farm_name'])): ?>
            · <strong>Trại đầu mối:</strong> <?= esc($order['hub_farm_name']) ?>
        <?php endif; ?>
    </p>
    <p>
        <strong>Xác nhận nguồn (trừ tồn):</strong> <?= $sourceReady ? esc($order['stock_deducted_at']) : 'Chưa xác nhận' ?> ·
        <strong>Bàn giao vận chuyển:</strong> <?= $order['handed_over_at'] !== null ? esc($order['handed_over_at']) : 'Chưa bàn giao' ?>
    </p>
    <p>
        <strong>Cọc yêu cầu:</strong> <?= $money($summary['deposit_required']) ?> ·
        <strong>Cọc đã xác minh:</strong> <?= $money($summary['verified_deposit']) ?> ·
        <strong>Tổng đã thu:</strong> <?= $money($summary['verified_all']) ?> ·
        <strong>Số còn phải thu (COD):</strong> <strong style="color:#b91c1c;"><?= $money($summary['remaining']) ?></strong>
    </p>

    <?php if ($order['status'] === 'DELIVERED' && $summary['remaining'] > 0): ?>
        <div class="alert alert-error" style="margin-top:8px;">
            Đơn đã giao thành công nhưng vẫn còn phải thu (COD) <strong><?= $money($summary['remaining']) ?></strong>.
            <?php if ($isSuper): ?>
                <a href="<?= site_url('admin/payments/' . (int) $order['id']) ?>">Ghi thu phần còn lại →</a>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <?php if (! $sourceReady || ! $depositReady): ?>
        <p style="color:#b45309;font-weight:600;">
            Chặn chuẩn bị &amp; bàn giao: cần hoàn tất xác nhận nguồn và cọc đã xác minh đủ <?= $money($summary['deposit_required']) ?>.
        </p>
    <?php endif; ?>

    <?php if ($isMulti): ?>
        <p>
            <strong>Tiến độ tập kết đơn gom tại đầu mối:</strong>
            <?= (int) $consolidation['ready'] ?> / <?= (int) $consolidation['total'] ?> phần hàng đã chuẩn bị
            <?= $consolidation['all_ready'] ? '(Sẵn sàng bàn giao)' : '(Chờ các trại hoàn tất)' ?>
        </p>
    <?php endif; ?>

    <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:14px;">
        <?php if ($canPrepare && $order['status'] === 'SOURCE_CONFIRMED'): ?>
            <form method="post" action="<?= site_url('admin/fulfillment/' . (int) $order['id'] . '/prepare') ?>">
                <?= csrf_field() ?>
                <button type="submit" class="btn btn-primary">Bắt đầu chuẩn bị hàng (PREPARING)</button>
            </form>
        <?php endif; ?>

        <?php if ($canHandover): ?>
            <form method="post" action="<?= site_url('admin/fulfillment/' . (int) $order['id'] . '/handover') ?>">
                <?= csrf_field() ?>
                <button type="submit" class="btn btn-primary">Bàn giao vận chuyển (HANDED_OVER)</button>
            </form>
        <?php endif; ?>

        <?php if ($canDeliver): ?>
            <form method="post" action="<?= site_url('admin/fulfillment/' . (int) $order['id'] . '/deliver') ?>">
                <?= csrf_field() ?>
                <button type="submit" class="btn btn-primary">Xác nhận giao thành công (DELIVERED)</button>
            </form>
        <?php endif; ?>
    </div>
</section>

<section class="admin-panel">
    <h2 style="margin-top:0;">Phần hàng theo trại</h2>
    <div style="overflow-x:auto;">
        <table class="admin-table" style="width:100%;border-collapse:collapse;">
            <thead>
            <tr>
                <th>Trại</th>
                <th>SKU</th>
                <th>Sản phẩm</th>
                <th>Số lượng</th>
                <th>Trạng thái nguồn</th>
                <th>Thao tác</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($allocations as $a): ?>
                <tr>
                    <td>#<?= (int) $a['farm_id'] ?> · <?= esc($a['farm_name']) ?></td>
                    <td><code><?= esc($a['sku_code_snapshot']) ?></code></td>
                    <td><?= esc($a['product_name_snapshot']) ?></td>
                    <td><?= (int) $a['quantity'] ?> <?= esc($a['sale_unit_snapshot']) ?></td>
                    <td><strong><?= esc($a['source_status']) ?></strong></td>
                    <td>
                        <?php if ($canPrepare && $a['source_status'] === 'CONFIRMED'): ?>
                            <form method="post" action="<?= site_url('admin/fulfillment/' . (int) $order['id'] . '/prepare') ?>">
                                <?= csrf_field() ?>
                                <input type="hidden" name="allocation_id" value="<?= (int) $a['id'] ?>">
                                <button type="submit" class="btn btn-secondary">Chuẩn bị xong phần này</button>
                            </form>
                        <?php else: ?>
                            <span style="color:#64748b;">—</span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<?= $this->endSection() ?>
