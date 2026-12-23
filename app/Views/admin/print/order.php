<?php
/**
 * CODE-16 · Figma MH16-A "Bản in đơn hàng" (Admin tổng, toàn đơn).
 * Theo Figma: không in thông tin cá nhân người nhận (chờ nhóm duyệt phạm vi). Tiền lấy từ PaymentService (CODE-13).
 *
 * @var array<string, mixed>       $order
 * @var list<array<string, mixed>> $items    mỗi dòng có 'sources' (phân bổ hiện hành)
 * @var string|null                $lead_farm
 * @var array<string, mixed>       $summary
 * @var bool                       $ready
 * @var array<int, string>         $farms    farm_id => tên trại có phân bổ
 */
helper('catalog');

$money  = static fn ($v): string => number_format((float) $v, 0, ',', '.') . ' đ';
$units  = ['con' => 'con', 'cap' => 'cặp', 'bo' => 'bộ'];
$qty    = static fn (int $n, string $u): string => $n . ' ' . ($units[$u] ?? $u);
$s      = $summary;
$id     = (int) $order['id'];
$code   = (string) $order['order_code'];
$status = view('admin/print/_status', ['status' => (string) $order['status']]);
$rate   = (float) $order['discount_rate'];
$fmtDt  = static fn (?string $v): string => $v === null ? 'Chưa ghi nhận' : date('H:i, d/m/Y', strtotime($v));
?>
<?= $this->extend('layouts/admin') ?>

<?= $this->section('content') ?>
<article class="print-sheet" aria-labelledby="print-title">
    <header class="print-head">
        <p class="print-eyebrow only-print">AquaFish · Trại cá Molly Đồng Tháp</p>
        <h1 class="page-title" id="print-title">Bản in đơn hàng</h1>
        <p class="page-lead">Xem trước bản in toàn đơn · <?= esc($code) ?></p>
    </header>

    <?php if (! $ready && $order['status'] !== 'CANCELLED'): ?>
        <div class="notice tone-warning no-print" role="note">
            <p class="notice-title">Chưa đủ điều kiện chuẩn bị hàng</p>
            <p>Đơn chỉ chuyển sang chuẩn bị khi nguồn đã xác nhận và cọc đã xác minh đủ. Bản in dùng để đối chiếu.</p>
        </div>
    <?php endif ?>

    <section class="checkout-card print-card" aria-labelledby="h-info">
        <h2 class="section-title" id="h-info">Thông tin đơn</h2>
        <dl class="money-rows ledger print-rows">
            <div><dt>Mã đơn</dt><dd><?= esc($code) ?></dd></div>
            <div><dt>Ngày đặt</dt><dd><?= esc($fmtDt((string) $order['created_at'])) ?></dd></div>
            <div><dt>Loại đơn</dt><dd><?= $order['order_type'] === 'B2B' ? 'Mua sỉ (B2B)' : 'Bán lẻ' ?> · <?= $order['allocation_type'] === 'MULTI' ? 'Gom nhiều trại' : 'Một trại' ?></dd></div>
            <div><dt>Trại đầu mối</dt><dd><?= esc($lead_farm ?? 'Chưa chốt phương án') ?></dd></div>
            <div><dt>Trạng thái</dt><dd><?= $status ?></dd></div>
            <div><dt>Mốc bàn giao</dt><dd><?= esc($fmtDt($order['handed_over_at'])) ?></dd></div>
        </dl>
    </section>

    <section class="checkout-card print-card" aria-labelledby="h-lines">
        <h2 class="section-title" id="h-lines">Sản phẩm và phân bổ</h2>
        <div class="admin-table-wrap">
            <table class="admin-table print-table">
                <thead>
                <tr><th scope="col">SKU</th><th scope="col">Số lượng đặt</th><th scope="col" class="num">Đơn giá</th><th scope="col" class="num">Thành tiền</th><th scope="col">Trại nguồn</th></tr>
                </thead>
                <tbody>
                <?php foreach ($items as $item): ?>
                    <?php $unit = (string) $item['sale_unit_snapshot'] ?>
                    <tr>
                        <td>
                            <strong><?= esc($item['product_name_snapshot']) ?></strong>
                            <span class="print-sku"><?= esc($item['sku_code_snapshot']) ?><?= $item['grade_snapshot'] ? ' · Loại ' . esc($item['grade_snapshot']) : '' ?></span>
                        </td>
                        <td><?= esc($qty((int) $item['quantity'], $unit)) ?></td>
                        <td class="num"><?= $money($item['unit_price']) ?></td>
                        <td class="num"><?= $money($item['line_total']) ?></td>
                        <td>
                            <?php if ($item['sources'] === []): ?>
                                <span class="muted">Chưa phân bổ</span>
                            <?php else: ?>
                                <?= esc(implode(' · ', array_map(
                                    static fn (array $src): string => $src['farm_name'] . ': ' . $qty((int) $src['quantity'], $unit),
                                    $item['sources'],
                                ))) ?>
                            <?php endif ?>
                        </td>
                    </tr>
                <?php endforeach ?>
                </tbody>
            </table>
        </div>
    </section>

    <section class="checkout-card print-card" aria-labelledby="h-money">
        <h2 class="section-title" id="h-money">Thanh toán</h2>
        <dl class="money-rows ledger print-rows">
            <div><dt>Tạm tính</dt><dd><?= $money($order['subtotal']) ?></dd></div>
            <div><dt>Ưu đãi<?= $rate > 0 ? ' B2B ' . rtrim(rtrim(number_format($rate * 100, 2, ',', ''), '0'), ',') . '%' : '' ?></dt><dd><?= (float) $order['discount_amount'] > 0 ? '−' . $money($order['discount_amount']) : $money(0) ?></dd></div>
            <div><dt>Tiền hàng</dt><dd><?= $money($s['goods_total']) ?></dd></div>
            <div><dt>Phí giao<?= $s['fee_confirmed'] ? ' (đã chốt)' : ' (dự kiến)' ?></dt><dd><?= $s['fee_known'] ? $money($s['shipping_fee']) : 'Chưa có' ?></dd></div>
            <div class="ledger-strong ledger-sep"><dt>Tổng đơn</dt><dd><?= $money($s['total']) ?></dd></div>
            <div><dt>Cọc yêu cầu</dt><dd><?= $money($s['deposit_required']) ?></dd></div>
            <div><dt>Đã xác minh</dt><dd><?= $money($s['verified_all']) ?></dd></div>
            <div class="ledger-strong<?= $s['remaining'] > 0 ? ' ledger-warn' : '' ?>"><dt>Còn phải thu</dt><dd><?= $money($s['remaining']) ?></dd></div>
        </dl>
    </section>

    <aside class="notice tone-info print-scope" role="note">
        <p class="notice-title">Phạm vi in</p>
        <p>Admin tổng xem thông tin toàn đơn và các trại nguồn. Thông tin cá nhân trên bản in cần giới hạn theo quyền nhóm duyệt.</p>
    </aside>

    <?php if ($farms !== [] && $order['status'] !== 'CANCELLED'): ?>
        <nav class="print-farm-links no-print" aria-label="Phiếu chuẩn bị theo trại">
            <span>Phiếu chuẩn bị:</span>
            <?php foreach ($farms as $farmId => $farmName): ?>
                <a href="<?= site_url('admin/orders/' . $id . '/farms/' . $farmId . '/prep-sheet') ?>"><?= esc($farmName) ?></a>
            <?php endforeach ?>
        </nav>
    <?php endif ?>

    <div class="print-actions no-print">
        <button type="button" class="btn btn-primary" data-print>In đơn</button>
        <a class="btn btn-secondary" href="<?= site_url('admin/allocations') ?>">Về danh sách đơn</a>
    </div>
</article>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= base_url('assets/js/admin-print.js') ?>"></script>
<?= $this->endSection() ?>
