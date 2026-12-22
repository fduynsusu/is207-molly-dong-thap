<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Đăng ký hồ sơ mua sỉ B2B - AquaFish</title>
    <style>
        body { margin: 0; font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; background: #f0fdfa; color: #0f172a; padding: 28px 16px; }
        .card { max-width: 680px; margin: 0 auto; background: #fff; border: 1px solid #ccfbf1; border-radius: 14px; padding: 26px; box-shadow: 0 8px 24px rgba(15,118,110,0.08); }
        h1 { margin: 0 0 8px; color: #0f766e; font-size: 1.4rem; }
        label { display: block; font-weight: 600; font-size: 0.9rem; margin: 10px 0 4px; }
        input, select { width: 100%; box-sizing: border-box; padding: 9px 11px; border: 1px solid #cbd5e1; border-radius: 8px; font: inherit; }
        .btn { margin-top: 16px; padding: 10px 18px; background: #0f766e; color: #fff; border: none; border-radius: 8px; font-weight: 600; cursor: pointer; }
        .alert-err { padding: 10px 14px; background: #fee2e2; color: #991b1b; border-radius: 8px; margin-bottom: 12px; }
        .nav { margin-bottom: 14px; font-weight: 600; }
        .nav a { color: #0f766e; text-decoration: none; margin-right: 12px; }
    </style>
</head>
<body>
<main class="card">
    <div class="nav">
        <a href="<?= site_url('/') ?>">Trang chủ</a>
        <?php if ($user !== null && ($user['role'] ?? '') === 'CUSTOMER'): ?>
            <a href="<?= site_url('b2b/my-profiles') ?>">Hồ sơ B2B của tôi</a>
        <?php else: ?>
            <a href="<?= site_url('b2b/verify') ?>">Xác minh hồ sơ Guest (OTP)</a>
        <?php endif; ?>
    </div>

    <h1>Đăng ký hồ sơ mua sỉ B2B</h1>
    <p style="color:#475569; margin-top:0;">
        Hồ sơ được Admin tổng xét duyệt trước khi áp dụng bảng giá phân phối. Tài liệu đính kèm được lưu trữ bảo mật, không công khai.
    </p>

    <?php if (session()->getFlashdata('error')): ?>
        <div class="alert-err"><?= esc((string) session()->getFlashdata('error')) ?></div>
    <?php endif; ?>

    <form method="post" enctype="multipart/form-data" action="<?= site_url('b2b/register') ?>">
        <?= csrf_field() ?>
        <label for="business_name">Tên cơ sở kinh doanh cá cảnh</label>
        <input id="business_name" type="text" name="business_name" value="<?= esc((string) old('business_name')) ?>" required>

        <label for="tax_code">Mã số thuế / Số ĐKKD</label>
        <input id="tax_code" type="text" name="tax_code" value="<?= esc((string) old('tax_code')) ?>" required>

        <label for="business_type">Loại hình cơ sở</label>
        <select id="business_type" name="business_type" required>
            <option value="HOUSEHOLD">Hộ kinh doanh cá thể</option>
            <option value="COMPANY">Công ty / Doanh nghiệp</option>
            <option value="PET_SHOP">Cửa hàng thủy sinh / Pet shop</option>
        </select>

        <label for="business_address">Địa chỉ kinh doanh</label>
        <input id="business_address" type="text" name="business_address" value="<?= esc((string) old('business_address')) ?>" required>

        <label for="contact_name">Người đại diện liên hệ</label>
        <input id="contact_name" type="text" name="contact_name" value="<?= esc((string) old('contact_name')) ?>" required>

        <label for="email">Email đăng ký (dùng để nhận thông báo &amp; xác minh OTP)</label>
        <input id="email" type="email" name="email" value="<?= esc((string) old('email', $user['email'] ?? '')) ?>" required>

        <label for="phone">Số điện thoại</label>
        <input id="phone" type="text" name="phone" value="<?= esc((string) old('phone', $user['phone'] ?? '')) ?>" required>

        <label for="document">Giấy tờ ĐKKD / MST (PDF, JPG, PNG, WEBP tối đa 5MB)</label>
        <input id="document" type="file" name="document" accept=".pdf,.jpg,.jpeg,.png,.webp" required>

        <button type="submit" class="btn">Gửi hồ sơ B2B</button>
    </form>
</main>
</body>
</html>
