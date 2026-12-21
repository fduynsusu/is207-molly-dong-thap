<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Quản lý tồn kho theo trại - AquaFish</title>
    <style>
        body { margin: 0; font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; background: #f0fdfa; color: #0f172a; padding: 24px 16px; }
        .wrap { max-width: 1120px; margin: 0 auto; }
        .card { background: #fff; border: 1px solid #ccfbf1; border-radius: 12px; padding: 20px; margin-bottom: 18px; box-shadow: 0 6px 20px rgba(15,118,110,0.06); }
        h1, h2 { margin-top: 0; color: #0f766e; }
        .nav { display: flex; flex-wrap: wrap; gap: 14px; margin-bottom: 16px; font-weight: 600; }
        .nav a { color: #0f766e; text-decoration: none; }
        .alert { padding: 10px 14px; border-radius: 8px; margin-bottom: 14px; font-weight: 500; }
        .alert-ok { background: #dcfce7; color: #166534; border: 1px solid #86efac; }
        .alert-err { background: #fee2e2; color: #991b1b; border: 1px solid #fca5a5; }
        table { width: 100%; border-collapse: collapse; font-size: 0.9rem; }
        th, td { border-bottom: 1px solid #e2e8f0; padding: 8px 6px; text-align: left; }
        th { color: #475569; }
        input[type="text"], input[type="number"], select { padding: 6px 8px; border: 1px solid #cbd5e1; border-radius: 6px; font: inherit; }
        .btn { padding: 6px 12px; border-radius: 6px; border: 1px solid #0f766e; background: #0f766e; color: #fff; font-weight: 600; cursor: pointer; }
        .inline-form { display: inline-flex; gap: 6px; align-items: center; flex-wrap: wrap; }
    </style>
</head>
<body>
<div class="wrap">
    <div class="nav">
        <a href="<?= site_url('admin') ?>">← Bảng điều khiển</a>
        <?php if (($user['role'] ?? '') === 'SUPER_ADMIN'): ?>
            <a href="<?= site_url('admin/catalog') ?>">Quản trị danh mục &amp; SKU</a>
            <a href="<?= site_url('admin/catalog/import') ?>">Import CSV hàng loạt</a>
        <?php endif; ?>
    </div>

    <h1>Quản lý &amp; điều chỉnh tồn kho theo trại</h1>

    <?php if (session()->getFlashdata('success')): ?>
        <div class="alert alert-ok"><?= esc((string) session()->getFlashdata('success')) ?></div>
    <?php endif; ?>
    <?php if (session()->getFlashdata('error')): ?>
        <div class="alert alert-err"><?= esc((string) session()->getFlashdata('error')) ?></div>
    <?php endif; ?>

    <?php if (($user['role'] ?? '') === 'SUPER_ADMIN'): ?>
        <form method="get" action="<?= site_url('admin/stocks') ?>" class="inline-form" style="margin-bottom: 14px;">
            <label for="farm-filter"><strong>Lọc theo trại:</strong></label>
            <select id="farm-filter" name="farm_id">
                <option value="0">Tất cả các trại</option>
                <?php foreach ($farms as $f): ?>
                    <option value="<?= (int) $f['id'] ?>" <?= $selectedFarmId === (int) $f['id'] ? 'selected' : '' ?>>
                        Trại #<?= esc((string) $f['id']) ?> · <?= esc($f['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="btn">Xem</button>
        </form>
    <?php endif; ?>

    <section class="card">
        <h2>Tồn kho hiện tại theo SKU – Trại</h2>
        <table>
            <thead>
            <tr>
                <th>Trại</th>
                <th>Mã SKU</th>
                <th>Sản phẩm</th>
                <th>Quy cách</th>
                <th>Tồn hiện tại</th>
                <th>Điều chỉnh (+/-) &amp; Lý do</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($stocks as $row): ?>
                <tr>
                    <td>#<?= esc((string) $row['farm_id']) ?> · <?= esc($row['farm_name']) ?></td>
                    <td><code><?= esc($row['sku_code']) ?></code></td>
                    <td><?= esc($row['product_name']) ?> (<?= esc($row['category_name']) ?>)</td>
                    <td><?= esc($row['sale_unit']) ?></td>
                    <td><strong><?= esc((string) $row['stock_quantity']) ?></strong></td>
                    <td>
                        <form method="post" action="<?= site_url('admin/stocks/adjust') ?>" class="inline-form">
                            <?= csrf_field() ?>
                            <input type="hidden" name="farm_id" value="<?= (int) $row['farm_id'] ?>">
                            <input type="hidden" name="sku_id" value="<?= (int) $row['sku_id'] ?>">
                            <input type="hidden" name="idempotency_key" value="<?= esc(bin2hex(random_bytes(8))) ?>">
                            <input type="number" name="quantity_delta" placeholder="+/- SL" required style="width: 75px;">
                            <input type="text" name="reason" placeholder="Lý do điều chỉnh" required style="width: 180px;">
                            <button type="submit" class="btn">Cập nhật</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </section>

    <section class="card">
        <h2>Lịch sử biến động kho gần đây</h2>
        <table>
            <thead>
            <tr>
                <th>Thời gian</th>
                <th>Trại</th>
                <th>SKU</th>
                <th>Loại</th>
                <th>Thay đổi</th>
                <th>Người thực hiện</th>
                <th>Lý do / Ghi chú</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($movements as $mv): ?>
                <tr>
                    <td><?= esc($mv['created_at']) ?></td>
                    <td>#<?= esc((string) $mv['farm_id']) ?> · <?= esc($mv['farm_name']) ?></td>
                    <td><code><?= esc($mv['sku_code']) ?></code></td>
                    <td><?= esc($mv['movement_type']) ?></td>
                    <td><?= (int) $mv['quantity_delta'] > 0 ? '+' . (int) $mv['quantity_delta'] : (int) $mv['quantity_delta'] ?></td>
                    <td><?= esc((string) ($mv['performer_name'] ?? 'Hệ thống')) ?></td>
                    <td><?= esc((string) ($mv['inspection_note'] ?? '')) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </section>
</div>
</body>
</html>
