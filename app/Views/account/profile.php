<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hồ sơ tài khoản - AquaFish</title>
</head>
<body>
    <main style="max-width: 520px; margin: 40px auto; font-family: sans-serif; padding: 0 16px;">
        <h1>Hồ sơ tài khoản</h1>

        <?php if (session('success')): ?>
            <p style="color: #15803d;"><?= esc(session('success')) ?></p>
        <?php endif; ?>

        <?php if (session('error')): ?>
            <p style="color: #b91c1c;"><?= esc(session('error')) ?></p>
        <?php endif; ?>

        <?php if (! empty($errors)): ?>
            <ul style="color: #b91c1c;">
                <?php foreach ($errors as $error): ?>
                    <li><?= esc($error) ?></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>

        <p>
            <strong>Email:</strong> <?= esc($user['email'] ?? '') ?><br>
            <strong>Vai trò:</strong> <?= esc($user['role'] ?? '') ?>
            <?php if (! empty($user['farm_id'])): ?>
                (Trại #<?= esc((string) $user['farm_id']) ?>)
            <?php endif; ?>
        </p>

        <form method="post" action="<?= site_url('account/profile') ?>">
            <?= csrf_field() ?>

            <div style="margin-bottom: 12px;">
                <label for="full_name">Họ và tên *</label><br>
                <input id="full_name" name="full_name" type="text" required maxlength="150"
                       value="<?= esc(old('full_name', $user['full_name'] ?? '')) ?>" style="width: 100%; padding: 8px;">
            </div>

            <div style="margin-bottom: 12px;">
                <label for="phone">Số điện thoại</label><br>
                <input id="phone" name="phone" type="text" maxlength="20"
                       value="<?= esc(old('phone', $user['phone'] ?? '')) ?>" style="width: 100%; padding: 8px;">
            </div>

            <hr style="margin: 20px 0;">
            <h2>Đổi mật khẩu (tùy chọn)</h2>

            <div style="margin-bottom: 12px;">
                <label for="current_password">Mật khẩu hiện tại</label><br>
                <input id="current_password" name="current_password" type="password" style="width: 100%; padding: 8px;">
            </div>

            <div style="margin-bottom: 12px;">
                <label for="new_password">Mật khẩu mới (tối thiểu 8 ký tự)</label><br>
                <input id="new_password" name="new_password" type="password" minlength="8" maxlength="72"
                       style="width: 100%; padding: 8px;">
            </div>

            <div style="margin-bottom: 16px;">
                <label for="new_password_confirm">Nhập lại mật khẩu mới</label><br>
                <input id="new_password_confirm" name="new_password_confirm" type="password" minlength="8" maxlength="72"
                       style="width: 100%; padding: 8px;">
            </div>

            <button type="submit" style="padding: 10px 18px;">Lưu thay đổi</button>
        </form>

        <form method="post" action="<?= site_url('logout') ?>" style="margin-top: 20px;">
            <?= csrf_field() ?>
            <button type="submit" style="padding: 8px 14px;">Đăng xuất</button>
        </form>
    </main>
</body>
</html>
