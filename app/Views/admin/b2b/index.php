<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Duyệt hồ sơ B2B - Admin tổng</title>
    <style>
        body { margin: 0; font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; background: #f0fdfa; color: #0f172a; padding: 24px 16px; }
        .wrap { max-width: 1100px; margin: 0 auto; }
        .card { background: #fff; border: 1px solid #ccfbf1; border-radius: 12px; padding: 20px; margin-bottom: 16px; }
        h1 { color: #0f766e; margin-top: 0; }
        table { width: 100%; border-collapse: collapse; font-size: 0.9rem; }
        th, td { border-bottom: 1px solid #e2e8f0; padding: 8px 6px; text-align: left; vertical-align: top; }
        select, input[type="text"] { padding: 6px 8px; border: 1px solid #cbd5e1; border-radius: 6px; }
        .btn { padding: 6px 12px; background: #0f766e; color: #fff; border: none; border-radius: 6px; font-weight: 600; cursor: pointer; }
        .alert-ok { padding: 10px 14px; background: #dcfce7; color: #166534; border-radius: 8px; margin-bottom: 12px; }
        .alert-err { padding: 10px 14px; background: #fee2e2; color: #991b1b; border-radius: 8px; margin-bottom: 12px; }
        a { color: #0f766e; font-weight: 600; text-decoration: none; }
    </style>
</head>
<body>
<div class="wrap">
    <p><a href="<?= site_url('admin') ?>">← Bảng điều khiển</a></p>
    <h1>Xét duyệt hồ sơ mua sỉ B2B (Admin tổng)</h1>

    <?php if (session()->getFlashdata('success')): ?>
        <div class="alert-ok"><?= esc((string) session()->getFlashdata('success')) ?></div>
    <?php endif; ?>
    <?php if (session()->getFlashdata('error')): ?>
        <div class="alert-err"><?= esc((string) session()->getFlashdata('error')) ?></div>
    <?php endif; ?>

    <form method="get" action="<?= site_url('admin/b2b') ?>" style="margin-bottom: 14px;">
        <select name="status">
            <option value="">Tất cả trạng thái</option>
            <?php foreach ($statuses as $st): ?>
                <option value="<?= esc($st) ?>" <?= $statusFilter === $st ? 'selected' : '' ?>><?= esc($st) ?></option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="btn">Lọc</button>
    </form>

    <section class="card">
        <table>
            <thead>
            <tr>
                <th>ID</th>
                <th>Cơ sở / MST</th>
                <th>Loại người mua</th>
                <th>Giấy tờ</th>
                <th>Trạng thái hiện tại</th>
                <th>Xử lý duyệt</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($profiles as $p): ?>
                <tr>
                    <td>#<?= esc((string) $p['id']) ?></td>
                    <td>
                        <strong><?= esc($p['business_name']) ?></strong><br>
                        MST: <code><?= esc($p['tax_code']) ?></code><br>
                        <?= esc($p['email']) ?> · <?= esc($p['phone']) ?>
                    </td>
                    <td>
                        <?= $p['user_id'] !== null ? 'Customer #' . (int) $p['user_id'] . ' (' . esc((string) $p['customer_name']) . ')' : 'Guest' ?>
                    </td>
                    <td><a href="<?= site_url('admin/b2b/' . (int) $p['id'] . '/document') ?>">Tải xem</a></td>
                    <td>
                        <strong><?= esc($p['status']) ?></strong><br>
                        <?php if (! empty($p['review_note'])): ?>
                            <small><?= esc($p['review_note']) ?></small>
                        <?php endif; ?>
                    </td>
                    <td>
                        <form method="post" action="<?= site_url('admin/b2b/' . (int) $p['id'] . '/review') ?>">
                            <?= csrf_field() ?>
                            <select name="status">
                                <?php foreach ($statuses as $st): ?>
                                    <option value="<?= esc($st) ?>" <?= $p['status'] === $st ? 'selected' : '' ?>><?= esc($st) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <input type="text" name="review_note" value="<?= esc((string) ($p['review_note'] ?? '')) ?>" placeholder="Ghi chú duyệt...">
                            <button type="submit" class="btn">Lưu</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </section>
</div>
</body>
</html>
