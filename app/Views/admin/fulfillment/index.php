<?= $this->extend('layouts/admin') ?>
<?= $this->section('content') ?>
<?php
$money = static fn ($v): string => number_format((float) $v, 0, ',', '.') . ' đ';
?>
<section class="admin-panel">
    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;margin-bottom:16px;">
        <h1 style="margin:0;">Chuẩn bị hàng, tập kết &amp; bàn giao</h1>
        <form method="get" action="<?= site_url('admin/fulfillment') ?>" style="display:flex;gap:8px;align-items:center;">
            <select name="status" style="padding:6px 10px;border:1px solid #cbd5e1;border-radius:6px;">
                <option value="">Tất cả trạng thái</option>
                <?php foreach ($validStatuses as $st): ?>
                    <option value="<?= esc($st) ?>" <?= $statusFilter === $st ? 'selected' : '' ?>><?= esc($st) ?></option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="btn btn-secondary">Lọc</button>
        </form>
    </div>

    <?php if (session()->getFlashdata('success')): ?>
        <div class="alert alert-success" style="margin-bottom:12px;"><?= esc((string) session()->getFlashdata('success')) ?></div>
    <?php endif; ?>
    <?php if (session()->getFlashdata('error')): ?>
        <div class="alert alert-error" style="margin-bottom:12px;"><?= esc((string) session()->getFlashdata('error')) ?></div>
    <?php endif; ?>

    <div style="overflow-x:auto;">
        <table class="admin-table" style="width:100%;border-collapse:collapse;">
            <thead>
            <tr>
                <th>Mã đơn</th>
                <th>Loại / Đầu mối</th>
                <th>Trạng thái vận hành</th>
                <th>Tập kết đơn gom</th>
                <th>Cọc đã xác minh</th>
                <th>COD còn lại</th>
                <th>Bàn giao VC</th>
                <th>Thao tác</th>
            </tr>
            </thead>
            <tbody>
            <?php if ($orders === []): ?>
                <tr><td colspan="8" style="text-align:center;color:#64748b;padding:20px;">Chưa có đơn hàng phù hợp.</td></tr>
            <?php endif; ?>
            <?php foreach ($orders as $o): ?>
                <?php $sum = $o['summary']; $con = $o['consolidation']; ?>
                <tr>
                    <td><code><?= esc($o['order_code']) ?></code><br><small>#<?= (int) $o['id'] ?></small></td>
                    <td>
                        <?= esc((string) ($o['allocation_type'] ?? 'Chưa phân bổ')) ?>
                        <?php if (! empty($o['hub_farm_name'])): ?>
                            <br><small>Đầu mối: <?= esc($o['hub_farm_name']) ?></small>
                        <?php endif; ?>
                    </td>
                    <td><strong><?= esc($o['status']) ?></strong><br><small><?= esc($o['payment_status']) ?></small></td>
                    <td>
                        <?php if (($o['allocation_type'] ?? '') === 'MULTI'): ?>
                            <?= (int) $con['ready'] ?> / <?= (int) $con['total'] ?> phần sẵn sàng
                        <?php else: ?>
                            <small>Đơn 1 trại</small>
                        <?php endif; ?>
                    </td>
                    <td><?= $money($sum['verified_deposit']) ?> / <?= $money($sum['deposit_required']) ?></td>
                    <td><strong><?= $money($sum['remaining']) ?></strong></td>
                    <td><?= $o['handed_over_at'] !== null ? esc($o['handed_over_at']) : '<span style="color:#64748b;">Chưa</span>' ?></td>
                    <td><a href="<?= site_url('admin/fulfillment/' . (int) $o['id']) ?>">Chi tiết</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<?= $this->endSection() ?>
