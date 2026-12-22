<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
    <style>
        .wrap { max-width: 1080px; margin: 24px auto; }
        .card { background: #fff; border: 1px solid #ccfbf1; border-radius: 12px; padding: 20px; }
        .wrap h1 { color: #0f766e; margin-top: 0; }
        .wrap table { width: 100%; border-collapse: collapse; font-size: 0.9rem; }
        .wrap th, .wrap td { border-bottom: 1px solid #e2e8f0; padding: 8px 6px; text-align: left; }
        .wrap a { color: #0f766e; font-weight: 600; text-decoration: none; }
    </style>
<div class="wrap">
    <p><a href="<?= site_url('admin') ?>">← Bảng điều khiển</a></p>
    <h1>Điều phối &amp; phân bổ nguồn đơn hàng</h1>
    <section class="card">
        <table>
            <thead>
            <tr>
                <th>Mã đơn</th>
                <th>Trạng thái</th>
                <th>Loại phân bổ</th>
                <th>Trại đầu mối</th>
                <th>Phí giao</th>
                <th>Thao tác</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($orders as $o): ?>
                <tr>
                    <td><code><?= esc($o['order_code']) ?></code> (#<?= (int) $o['id'] ?>)</td>
                    <td><strong><?= esc($o['status']) ?></strong></td>
                    <td><?= esc((string) ($o['allocation_type'] ?? 'Chưa phân bổ')) ?></td>
                    <td><?= esc((string) ($o['hub_farm_name'] ?? '-')) ?></td>
                    <td><?= number_format((float) $o['shipping_fee'], 0, ',', '.') ?>đ (<?= esc($o['shipping_fee_status']) ?>)</td>
                    <td><a href="<?= site_url('admin/allocations/' . (int) $o['id']) ?>">Chi tiết / Điều phối</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </section>
</div>
<?= $this->endSection() ?>
