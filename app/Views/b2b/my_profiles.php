<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hồ sơ B2B của tôi - AquaFish</title>
    <style>
        body { margin: 0; font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; background: #f0fdfa; color: #0f172a; padding: 28px 16px; }
        .wrap { max-width: 960px; margin: 0 auto; }
        .card { background: #fff; border: 1px solid #ccfbf1; border-radius: 12px; padding: 20px; margin-bottom: 16px; }
        h1 { color: #0f766e; margin-top: 0; }
        .badge { display: inline-block; padding: 3px 10px; border-radius: 999px; font-size: 0.82rem; font-weight: 700; background: #e2e8f0; }
        .alert-ok { padding: 10px 14px; background: #dcfce7; color: #166534; border-radius: 8px; margin-bottom: 12px; }
        .alert-err { padding: 10px 14px; background: #fee2e2; color: #991b1b; border-radius: 8px; margin-bottom: 12px; }
        input { padding: 7px 9px; border: 1px solid #cbd5e1; border-radius: 6px; margin: 4px 4px 4px 0; }
        .btn { padding: 7px 14px; background: #0f766e; color: #fff; border: none; border-radius: 6px; font-weight: 600; cursor: pointer; }
        a { color: #0f766e; font-weight: 600; text-decoration: none; }
    </style>
</head>
<body>
<div class="wrap">
    <p><a href="<?= site_url('account/profile') ?>">← Hồ sơ cá nhân</a> · <a href="<?= site_url('b2b/register') ?>">+ Đăng ký hồ sơ B2B mới</a></p>
    <h1>Hồ sơ mua sỉ B2B gắn tài khoản</h1>

    <?php if (session()->getFlashdata('success')): ?>
        <div class="alert-ok"><?= esc((string) session()->getFlashdata('success')) ?></div>
    <?php endif; ?>
    <?php if (session()->getFlashdata('error')): ?>
        <div class="alert-err"><?= esc((string) session()->getFlashdata('error')) ?></div>
    <?php endif; ?>

    <?php foreach ($profiles as $p): ?>
        <section class="card">
            <p>
                <strong>Hồ sơ #<?= esc((string) $p['id']) ?> · <?= esc($p['business_name']) ?></strong>
                <span class="badge"><?= esc($p['status']) ?></span>
            </p>
            <p>MST/ĐKKD: <code><?= esc($p['tax_code']) ?></code> · Loại hình: <?= esc($p['business_type']) ?> · Email: <?= esc($p['email']) ?></p>
            <p>Địa chỉ: <?= esc($p['business_address']) ?> · <a href="<?= site_url('b2b/profiles/' . (int) $p['id'] . '/document') ?>">Tải xem giấy tờ đã nộp</a></p>
            <?php if (! empty($p['review_note'])): ?>
                <p><strong>Ghi chú duyệt:</strong> <?= esc($p['review_note']) ?></p>
            <?php endif; ?>

            <?php if ($p['status'] === 'NEED_MORE_INFO'): ?>
                <form method="post" enctype="multipart/form-data" action="<?= site_url('b2b/profiles/' . (int) $p['id'] . '/resubmit') ?>">
                    <?= csrf_field() ?>
                    <input type="text" name="business_name" value="<?= esc($p['business_name']) ?>" required>
                    <input type="text" name="tax_code" value="<?= esc($p['tax_code']) ?>" required>
                    <input type="text" name="business_type" value="<?= esc($p['business_type']) ?>" required>
                    <input type="text" name="business_address" value="<?= esc($p['business_address']) ?>" required>
                    <input type="text" name="contact_name" value="<?= esc($p['contact_name']) ?>" required>
                    <input type="email" name="email" value="<?= esc($p['email']) ?>" required>
                    <input type="text" name="phone" value="<?= esc($p['phone']) ?>" required>
                    <input type="file" name="document" accept=".pdf,.jpg,.jpeg,.png,.webp">
                    <button type="submit" class="btn">Bổ sung &amp; gửi lại</button>
                </form>
            <?php endif; ?>
        </section>
    <?php endforeach; ?>
</div>
</body>
</html>
