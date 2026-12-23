<?php
/**
 * CODE-13 · Admin tổng: việc cần xử lý về phí giao, cọc và khoản thu.
 *
 * @var list<array<string, mixed>> $pendingPayments
 * @var list<array<string, mixed>> $feeToConfirm
 * @var list<array<string, mixed>> $awaitingDeposit
 * @var list<array<string, mixed>> $slowSource
 * @var string                     $now
 */
use CodeIgniter\I18n\Time;

$money = static fn ($v): string => number_format((float) $v, 0, ',', '.') . ' đ';
$time  = static fn (?string $v): string => $v === null ? '—' : Time::parse($v)->format('H:i, d/m');
$kinds = ['DEPOSIT' => 'Cọc', 'BALANCE' => 'Phần còn lại'];
?>
<?= $this->extend('layouts/admin') ?>
<?= $this->section('content') ?>
<h1 class="page-title">Phí giao, cọc và khoản thu</h1>
    <p class="page-lead">Chỉ ghi nhận tiền sau khi kiểm chứng giao dịch. Ảnh chứng từ không tự cấp trạng thái đã thu.</p>

    <section class="checkout-card" aria-labelledby="h-pending">
        <h2 class="section-title" id="h-pending">Khoản thu chờ xác minh (<?= count($pendingPayments) ?>)</h2>
        <?php if ($pendingPayments === []): ?>
            <p class="receipt-meta">Không có khoản nào đang chờ.</p>
        <?php else: ?>
            <div class="admin-table-wrap"><table class="admin-table">
                <thead><tr><th>Đơn</th><th>Loại</th><th class="num">Số tiền</th><th>Khách chuyển lúc</th><th>Mã giao dịch</th><th>Hạn cọc</th></tr></thead>
                <tbody>
                <?php foreach ($pendingPayments as $p): ?>
                    <?php $late = $p['paid_at'] !== null && strtotime((string) $p['paid_at']) > strtotime((string) $p['deposit_deadline']) ?>
                    <tr>
                        <td><a href="<?= site_url('admin/payments/' . (int) $p['order_id']) ?>"><?= esc((string) $p['order_code']) ?></a></td>
                        <td><?= esc($kinds[$p['payment_kind']] ?? (string) $p['payment_kind']) ?></td>
                        <td class="num"><?= $money($p['amount']) ?></td>
                        <td><?= $time($p['paid_at']) ?><?= $late ? ' <span class="badge tone-danger is-small">sau hạn</span>' : '' ?></td>
                        <td><?= esc((string) ($p['reference_code'] ?? '—')) ?></td>
                        <td><?= $time($p['deposit_deadline']) ?></td>
                    </tr>
                <?php endforeach ?>
                </tbody>
            </table></div>
        <?php endif ?>
    </section>

    <section class="checkout-card" aria-labelledby="h-slow">
        <h2 class="section-title" id="h-slow">Cảnh báo nguồn chậm 12 giờ (<?= count($slowSource) ?>)</h2>
        <p class="receipt-meta">Đặt quá 12 giờ mà chưa xác nhận nguồn. Hạn cọc gốc giữ nguyên.</p>
        <?php if ($slowSource !== []): ?>
            <div class="admin-table-wrap"><table class="admin-table">
                <thead><tr><th>Đơn</th><th>Trạng thái</th><th>Đặt lúc</th><th>Hạn cọc</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($slowSource as $o): ?>
                    <tr>
                        <td><?= esc((string) $o['order_code']) ?></td>
                        <td><span class="badge tone-warning is-small"><?= esc((string) $o['status']) ?></span></td>
                        <td><?= $time($o['created_at']) ?></td>
                        <td><?= $time($o['deposit_deadline']) ?><?= strtotime((string) $o['deposit_deadline']) <= strtotime($now) ? ' <span class="badge tone-danger is-small">đã qua</span>' : '' ?></td>
                        <td><a href="<?= site_url('admin/allocations/' . (int) $o['id']) ?>">Điều phối nguồn →</a></td>
                    </tr>
                <?php endforeach ?>
                </tbody>
            </table></div>
        <?php endif ?>
    </section>

    <section class="checkout-card" aria-labelledby="h-fee">
        <h2 class="section-title" id="h-fee">Đơn cần chốt phí giao (<?= count($feeToConfirm) ?>)</h2>
        <?php if ($feeToConfirm === []): ?>
            <p class="receipt-meta">Không có đơn nào.</p>
        <?php else: ?>
            <div class="admin-table-wrap"><table class="admin-table">
                <thead><tr><th>Đơn</th><th>Trạng thái</th><th>Nguồn</th><th class="num">Phí dự kiến</th><th>Tọa độ giao</th></tr></thead>
                <tbody>
                <?php foreach ($feeToConfirm as $o): ?>
                    <tr>
                        <td><a href="<?= site_url('admin/payments/' . (int) $o['id']) ?>"><?= esc((string) $o['order_code']) ?></a></td>
                        <td><?= esc((string) $o['status']) ?></td>
                        <td><?= esc((string) ($o['allocation_type'] ?? '—')) ?></td>
                        <td class="num"><?= (float) $o['shipping_fee'] > 0 ? $money($o['shipping_fee']) : '—' ?></td>
                        <td><?= $o['shipping_latitude'] === null ? '<span class="badge tone-warning is-small">Chưa có</span>' : '<span class="badge tone-success is-small">Có</span>' ?></td>
                    </tr>
                <?php endforeach ?>
                </tbody>
            </table></div>
        <?php endif ?>
    </section>

    <section class="checkout-card" aria-labelledby="h-deposit">
        <h2 class="section-title" id="h-deposit">Đã xác nhận nguồn, chờ đủ cọc (<?= count($awaitingDeposit) ?>)</h2>
        <?php if ($awaitingDeposit === []): ?>
            <p class="receipt-meta">Không có đơn nào.</p>
        <?php else: ?>
            <div class="admin-table-wrap"><table class="admin-table">
                <thead><tr><th>Đơn</th><th class="num">Cọc yêu cầu</th><th>Khoản thu</th><th>Phí giao</th><th>Hạn cọc</th></tr></thead>
                <tbody>
                <?php foreach ($awaitingDeposit as $o): ?>
                    <tr>
                        <td><a href="<?= site_url('admin/payments/' . (int) $o['id']) ?>"><?= esc((string) $o['order_code']) ?></a></td>
                        <td class="num"><?= $money($o['deposit_amount']) ?></td>
                        <td><?= esc((string) $o['payment_status']) ?></td>
                        <td><?= $o['shipping_fee_status'] === 'CONFIRMED' ? '<span class="badge tone-success is-small">Đã chốt</span>' : '<span class="badge tone-warning is-small">Chưa chốt</span>' ?></td>
                        <td><?= $time($o['deposit_deadline']) ?><?= strtotime((string) $o['deposit_deadline']) <= strtotime($now) ? ' <span class="badge tone-danger is-small">đã qua</span>' : '' ?></td>
                    </tr>
                <?php endforeach ?>
                </tbody>
            </table></div>
        <?php endif ?>
    </section>
<?= $this->endSection() ?>
