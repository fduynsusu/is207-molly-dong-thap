<?php
/**
 * CODE-16 · Figma MH16-B "Phiếu chuẩn bị · Trại X" (Admin trại, chỉ phần được giao).
 * Không có tiền hay thông tin người nhận. Trại đầu mối của đơn gom thấy thêm "Phần đầu mối cần tiếp nhận";
 * trại vệ tinh thấy nơi bàn giao về đầu mối.
 *
 * @var array<string, mixed>       $order
 * @var array<string, mixed>       $farm
 * @var list<array<string, mixed>> $lines
 * @var list<array<string, mixed>> $inbound
 * @var array<string, mixed>|null  $hub_farm
 * @var bool                       $is_hub
 * @var bool                       $ready
 */
$units    = ['con' => 'con', 'cap' => 'cặp', 'bo' => 'bộ'];
$qty      = static fn (array $row): string => (int) $row['quantity'] . ' ' . ($units[$row['sale_unit_snapshot']] ?? $row['sale_unit_snapshot']);
$farmName = (string) $farm['name'];
$code     = (string) $order['order_code'];
$fmtDt    = static fn (?string $v): string => $v === null ? 'Chưa ghi nhận' : date('H:i, d/m/Y', strtotime($v));
?>
<?= $this->extend('layouts/admin') ?>

<?= $this->section('content') ?>
<article class="print-sheet" aria-labelledby="print-title">
    <header class="print-head">
        <p class="print-eyebrow only-print">AquaFish · Phiếu chuẩn bị hàng</p>
        <h1 class="page-title" id="print-title">Phiếu chuẩn bị · <?= esc($farmName) ?></h1>
        <p class="page-lead">Xem trước bản in theo phạm vi <?= esc($farmName) ?> · <?= esc($code) ?></p>
    </header>

    <?php if (! $ready): ?>
        <div class="notice tone-warning" role="note">
            <p class="notice-title">Chưa chuyển sang chuẩn bị hàng</p>
            <p>Đơn đang ở trạng thái <?= view('admin/print/_status', ['status' => (string) $order['status'], 'plain' => true]) ?>. Chỉ soạn hàng khi Admin tổng đã xác minh đủ cọc.</p>
        </div>
    <?php endif ?>

    <section class="checkout-card print-card" aria-labelledby="h-prep">
        <h2 class="section-title" id="h-prep">Phần chuẩn bị tại <?= esc($farmName) ?></h2>
        <div class="admin-table-wrap">
            <table class="admin-table print-table">
                <thead>
                <tr><th scope="col">SKU</th><th scope="col"><?= esc($farmName) ?> chuẩn bị</th><th scope="col">Đối soát</th></tr>
                </thead>
                <tbody>
                <?php foreach ($lines as $line): ?>
                    <tr>
                        <td>
                            <strong><?= esc($line['product_name_snapshot']) ?></strong>
                            <span class="print-sku"><?= esc($line['sku_code_snapshot']) ?><?= $line['grade_snapshot'] ? ' · Loại ' . esc($line['grade_snapshot']) : '' ?></span>
                        </td>
                        <td><?= esc($qty($line)) ?></td>
                        <td><?= $line['source_status'] === 'HANDED_OVER' ? '☑ Đã bàn giao' : '□ Đã soạn' ?></td>
                    </tr>
                <?php endforeach ?>
                </tbody>
            </table>
        </div>
    </section>

        <section class="checkout-card print-card" aria-labelledby="h-hub">
            <?php if ($is_hub): ?>
                <h2 class="section-title" id="h-hub">Phần đầu mối cần tiếp nhận</h2>
                <dl class="money-rows ledger print-rows">
                    <?php foreach ($inbound as $row): ?>
                        <div><dt><?= esc($row['product_name_snapshot']) ?> từ <?= esc($row['farm_name']) ?></dt><dd><?= esc($qty($row)) ?></dd></div>
                    <?php endforeach ?>
                    <div><dt>Mốc bàn giao</dt><dd><?= esc($fmtDt($order['handed_over_at'])) ?></dd></div>
                </dl>
            <?php elseif ($hub_farm !== null): ?>
                <h2 class="section-title" id="h-hub">Bàn giao về trại đầu mối</h2>
                <dl class="money-rows ledger print-rows">
                    <div><dt>Trại đầu mối</dt><dd><?= esc($hub_farm['name']) ?></dd></div>
                    <div><dt>Địa chỉ</dt><dd><?= esc($hub_farm['address']) ?></dd></div>
                    <div><dt>Mốc bàn giao</dt><dd><?= esc($fmtDt($order['handed_over_at'])) ?></dd></div>
                </dl>
            <?php else: ?>
                <h2 class="section-title" id="h-hub">Bàn giao vận chuyển</h2>
                <dl class="money-rows ledger print-rows">
                    <div><dt>Mốc bàn giao</dt><dd><?= esc($fmtDt($order['handed_over_at'])) ?></dd></div>
                </dl>
            <?php endif ?>
        </section>

    <aside class="notice tone-info print-scope" role="note">
        <p class="notice-title">Phạm vi phiếu trại</p>
        <p>Phiếu thể hiện phần <?= esc($farmName) ?> chuẩn bị<?= $is_hub ? ' và phần đầu mối cần nhận' : '' ?>. Kiểm tra đã xác minh đủ cọc trước khi chuyển sang chuẩn bị hàng.</p>
    </aside>

    <div class="print-actions no-print">
        <button type="button" class="btn btn-primary" data-print>In phiếu</button>
        <a class="btn btn-secondary" href="<?= site_url('admin/allocations') ?>">Về đơn của trại</a>
    </div>
</article>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= base_url('assets/js/admin-print.js') ?>"></script>
<?= $this->endSection() ?>
