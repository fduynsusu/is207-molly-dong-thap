<?= $this->extend('layouts/admin') ?>
<?= $this->section('content') ?>
<?php
$resolveThumb = static function (?string $url): string {
    $clean = trim((string) $url);
    if ($clean === '') {
        return base_url('assets/img/fish-placeholder.svg');
    }
    if (str_starts_with($clean, 'http://') || str_starts_with($clean, 'https://') || str_starts_with($clean, '/')) {
        return $clean;
    }

    return base_url($clean);
};
?>
    <style>
        .wrap { max-width: 1080px; margin: 24px auto; }
        .card { background: #fff; border: 1px solid #ccfbf1; border-radius: 12px; padding: 20px; margin-bottom: 16px; }
        .wrap h1, .wrap h2 { color: #0f766e; margin-top: 0; }
        .wrap table { width: 100%; border-collapse: collapse; font-size: 0.9rem; margin-top: 8px; }
        .wrap th, .wrap td { border-bottom: 1px solid #e2e8f0; padding: 8px 6px; text-align: left; vertical-align: middle; }
        .wrap input[type="number"], .wrap input[type="text"], .wrap select { padding: 6px 8px; border: 1px solid #cbd5e1; border-radius: 6px; }
        .wrap .btn { padding: 8px 14px; background: #0f766e; color: #fff; border: none; border-radius: 8px; font-weight: 600; cursor: pointer; }
        .alert-ok { padding: 10px 14px; background: #dcfce7; color: #166534; border-radius: 8px; margin-bottom: 12px; }
        .alert-err { padding: 10px 14px; background: #fee2e2; color: #991b1b; border-radius: 8px; margin-bottom: 12px; }
        .wrap a { color: #0f766e; font-weight: 600; text-decoration: none; }
        .fish-thumb { width: 48px; height: 36px; object-fit: cover; border-radius: 6px; border: 1px solid #cbd5e1; vertical-align: middle; margin-right: 6px; }
    </style>
<div class="wrap">
    <p><a href="<?= site_url('admin/allocations') ?>">← Danh sách phân bổ</a></p>
    <h1>Đơn <?= esc($order['order_code']) ?> (#<?= (int) $order['id'] ?>)</h1>

    <?php if (session()->getFlashdata('success')): ?>
        <div class="alert-ok"><?= esc((string) session()->getFlashdata('success')) ?></div>
    <?php endif; ?>
    <?php if (session()->getFlashdata('error')): ?>
        <div class="alert-err"><?= esc((string) session()->getFlashdata('error')) ?></div>
    <?php endif; ?>

    <section class="card">
        <p>
            <strong>Trạng thái đơn:</strong> <?= esc($order['status']) ?> ·
            <strong>Loại:</strong> <?= esc((string) ($order['allocation_type'] ?? 'Chưa có')) ?> ·
            <strong>Đã trừ tồn:</strong> <?= $order['stock_deducted_at'] !== null ? esc($order['stock_deducted_at']) : 'Chưa' ?>
        </p>

        <?php /* CODE-16: lối vào bản in (Admin tổng) / phiếu chuẩn bị của trại mình (Admin trại). */ ?>
        <?php if ($currentAllocations !== [] && $order['status'] !== 'CANCELLED'): ?>
            <p>
                <?php if (($user['role'] ?? '') === 'SUPER_ADMIN'): ?>
                    <a href="<?= site_url('admin/orders/' . (int) $order['id'] . '/print') ?>">In đơn</a>
                <?php else: ?>
                    <a href="<?= site_url('admin/orders/' . (int) $order['id'] . '/farms/' . (int) ($user['farm_id'] ?? 0) . '/prep-sheet') ?>">In phiếu chuẩn bị</a>
                <?php endif ?>
            </p>
        <?php endif ?>

        <h2>Phương án phân bổ hiện hành</h2>
        <table>
            <thead><tr><th>SKU</th><th>Trại cung ứng</th><th>Số lượng</th><th>Trạng thái nguồn</th></tr></thead>
            <tbody>
            <?php foreach ($currentAllocations as $ca): ?>
                <tr>
                    <td>
                        <img src="<?= esc($resolveThumb($ca['image_url'] ?? null), 'attr') ?>" alt="<?= esc($ca['sku_code_snapshot']) ?>" class="fish-thumb">
                        <code><?= esc($ca['sku_code_snapshot']) ?></code>
                    </td>
                    <td>#<?= (int) $ca['farm_id'] ?> · <?= esc($ca['farm_name']) ?></td>
                    <td><?= (int) $ca['quantity'] ?></td>
                    <td><?= esc($ca['source_status']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>

        <?php if ($order['status'] === 'PENDING_SOURCE' && $order['stock_deducted_at'] === null): ?>
            <div style="margin-top: 14px; display: flex; gap: 12px; flex-wrap: wrap; align-items: center;">
                <?php if (($user['role'] ?? '') === 'SUPER_ADMIN' || ($order['allocation_type'] ?? '') === 'SINGLE'): ?>
                    <form method="post" action="<?= site_url('admin/allocations/' . (int) $order['id'] . '/confirm') ?>">
                        <?= csrf_field() ?>
                        <button type="submit" class="btn">Xác nhận nguồn &amp; Trừ tồn nguyên tử</button>
                    </form>
                <?php endif; ?>

                <?php if (($user['role'] ?? '') === 'FARM_ADMIN'): ?>
                    <form method="post" action="<?= site_url('admin/allocations/' . (int) $order['id'] . '/reject') ?>">
                        <?= csrf_field() ?>
                        <input type="text" name="reason" required placeholder="Lý do từ chối nguồn...">
                        <button type="submit" class="btn" style="background: #b91c1c;">Từ chối nguồn</button>
                    </form>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </section>

    <?php if (($user['role'] ?? '') === 'SUPER_ADMIN' && $order['stock_deducted_at'] !== null && ! in_array($order['status'], ['HANDED_OVER', 'DELIVERED', 'CANCELLED'], true)): ?>
        <section class="card">
            <h2>Đổi nguồn ngoại lệ sau trừ tồn (Admin tổng)</h2>
            <form method="post" action="<?= site_url('admin/allocations/' . (int) $order['id'] . '/exception-change') ?>">
                <?= csrf_field() ?>
                <table>
                    <thead>
                    <tr>
                        <th>SKU</th>
                        <th>SL đặt</th>
                        <?php foreach ($farms as $f): ?>
                            <th>Trại #<?= (int) $f['id'] ?> (<?= esc($f['name']) ?>)</th>
                        <?php endforeach; ?>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($items as $it): ?>
                        <tr>
                            <td><code><?= esc($it['sku_code_snapshot']) ?></code></td>
                            <td><strong><?= (int) $it['quantity'] ?></strong></td>
                            <?php foreach ($farms as $f): ?>
                                <?php $avail = $stockMatrix[(int) $it['sku_id']][(int) $f['id']] ?? 0; ?>
                                <td>
                                    <small>Tồn: <?= $avail ?></small><br>
                                    <input type="number" min="0" name="alloc[<?= (int) $it['id'] ?>][<?= (int) $f['id'] ?>]" value="0" style="width: 75px;">
                                </td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <p style="margin-top: 12px;">
                    <label><strong>Trại đầu mối (nếu gom ≥ 2 trại):</strong></label>
                    <select name="hub_farm_id">
                        <option value="">-- Không chọn --</option>
                        <?php foreach ($farms as $f): ?>
                            <option value="<?= (int) $f['id'] ?>">Trại #<?= (int) $f['id'] ?> · <?= esc($f['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </p>
                <p>
                    <input type="text" name="reason" required placeholder="Lý do đổi nguồn ngoại lệ..." style="width: 360px;">
                    <button type="submit" class="btn" style="background: #b45309;">Thực hiện đổi nguồn ngoại lệ</button>
                </p>
            </form>
        </section>
    <?php endif; ?>

    <?php if (($user['role'] ?? '') === 'SUPER_ADMIN' && $order['stock_deducted_at'] === null): ?>
        <section class="card">
            <h2>Điều phối / Gom nhiều trại (Admin tổng)</h2>
            <form method="post" action="<?= site_url('admin/allocations/' . (int) $order['id'] . '/coordinate') ?>">
                <?= csrf_field() ?>
                <table>
                    <thead>
                    <tr>
                        <th>SKU</th>
                        <th>SL đặt</th>
                        <?php foreach ($farms as $f): ?>
                            <th>Trại #<?= (int) $f['id'] ?> (<?= esc($f['name']) ?>)</th>
                        <?php endforeach; ?>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($items as $it): ?>
                        <tr>
                            <td>
                                <img src="<?= esc($resolveThumb($it['image_url'] ?? null), 'attr') ?>" alt="<?= esc($it['sku_code_snapshot']) ?>" class="fish-thumb">
                                <code><?= esc($it['sku_code_snapshot']) ?></code>
                            </td>
                            <td><strong><?= (int) $it['quantity'] ?></strong></td>
                            <?php foreach ($farms as $f): ?>
                                <?php $avail = $stockMatrix[(int) $it['sku_id']][(int) $f['id']] ?? 0; ?>
                                <td>
                                    <small>Tồn: <?= $avail ?></small><br>
                                    <input type="number" min="0" max="<?= $avail ?>" name="alloc[<?= (int) $it['id'] ?>][<?= (int) $f['id'] ?>]" value="0" style="width: 75px;">
                                </td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>

                <p style="margin-top: 12px;">
                    <label for="hub_farm_id"><strong>Trại đầu mối (bắt buộc nếu gom ≥ 2 trại):</strong></label>
                    <select id="hub_farm_id" name="hub_farm_id">
                        <option value="">-- Không chọn (đơn 1 trại) --</option>
                        <?php foreach ($farms as $f): ?>
                            <option value="<?= (int) $f['id'] ?>" <?= (int) ($order['hub_farm_id'] ?? 0) === (int) $f['id'] ? 'selected' : '' ?>>
                                Trại #<?= (int) $f['id'] ?> · <?= esc($f['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </p>
                <p>
                    <label for="reason"><strong>Lý do điều phối / đổi nguồn:</strong></label>
                    <input id="reason" type="text" name="reason" required placeholder="VD: Gom 2 trại, chọn đầu mối Cao Lãnh" style="width: 360px;">
                    <button type="submit" class="btn">Lưu phương án điều phối</button>
                </p>
            </form>
        </section>
    <?php endif; ?>

    <section class="card">
        <h2>Lịch sử thay đổi nguồn (<code>allocation_changes</code>)</h2>
        <table>
            <thead><tr><th>Thời gian</th><th>Người thực hiện</th><th>Lý do</th></tr></thead>
            <tbody>
            <?php foreach ($changes as $ch): ?>
                <tr>
                    <td><?= esc($ch['created_at']) ?></td>
                    <td><?= esc((string) ($ch['actor_name'] ?? 'Hệ thống tự động')) ?></td>
                    <td><?= esc($ch['reason']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>

        <?php if ($order['status'] === 'PENDING_SOURCE' && $order['stock_deducted_at'] === null): ?>
            <div style="margin-top: 14px; display: flex; gap: 12px; flex-wrap: wrap; align-items: center;">
                <?php if (($user['role'] ?? '') === 'SUPER_ADMIN' || ($order['allocation_type'] ?? '') === 'SINGLE'): ?>
                    <form method="post" action="<?= site_url('admin/allocations/' . (int) $order['id'] . '/confirm') ?>">
                        <?= csrf_field() ?>
                        <button type="submit" class="btn">Xác nhận nguồn &amp; Trừ tồn nguyên tử</button>
                    </form>
                <?php endif; ?>

                <?php if (($user['role'] ?? '') === 'FARM_ADMIN'): ?>
                    <form method="post" action="<?= site_url('admin/allocations/' . (int) $order['id'] . '/reject') ?>">
                        <?= csrf_field() ?>
                        <input type="text" name="reason" required placeholder="Lý do từ chối nguồn...">
                        <button type="submit" class="btn" style="background: #b91c1c;">Từ chối nguồn</button>
                    </form>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </section>

    <?php if (($user['role'] ?? '') === 'SUPER_ADMIN' && $order['stock_deducted_at'] !== null && ! in_array($order['status'], ['HANDED_OVER', 'DELIVERED', 'CANCELLED'], true)): ?>
        <section class="card">
            <h2>Đổi nguồn ngoại lệ sau trừ tồn (Admin tổng)</h2>
            <form method="post" action="<?= site_url('admin/allocations/' . (int) $order['id'] . '/exception-change') ?>">
                <?= csrf_field() ?>
                <table>
                    <thead>
                    <tr>
                        <th>SKU</th>
                        <th>SL đặt</th>
                        <?php foreach ($farms as $f): ?>
                            <th>Trại #<?= (int) $f['id'] ?> (<?= esc($f['name']) ?>)</th>
                        <?php endforeach; ?>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($items as $it): ?>
                        <tr>
                            <td><code><?= esc($it['sku_code_snapshot']) ?></code></td>
                            <td><strong><?= (int) $it['quantity'] ?></strong></td>
                            <?php foreach ($farms as $f): ?>
                                <?php $avail = $stockMatrix[(int) $it['sku_id']][(int) $f['id']] ?? 0; ?>
                                <td>
                                    <small>Tồn: <?= $avail ?></small><br>
                                    <input type="number" min="0" name="alloc[<?= (int) $it['id'] ?>][<?= (int) $f['id'] ?>]" value="0" style="width: 75px;">
                                </td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <p style="margin-top: 12px;">
                    <label><strong>Trại đầu mối (nếu gom ≥ 2 trại):</strong></label>
                    <select name="hub_farm_id">
                        <option value="">-- Không chọn --</option>
                        <?php foreach ($farms as $f): ?>
                            <option value="<?= (int) $f['id'] ?>">Trại #<?= (int) $f['id'] ?> · <?= esc($f['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </p>
                <p>
                    <input type="text" name="reason" required placeholder="Lý do đổi nguồn ngoại lệ..." style="width: 360px;">
                    <button type="submit" class="btn" style="background: #b45309;">Thực hiện đổi nguồn ngoại lệ</button>
                </p>
            </form>
        </section>
    <?php endif; ?>
</div>
<?= $this->endSection() ?>
