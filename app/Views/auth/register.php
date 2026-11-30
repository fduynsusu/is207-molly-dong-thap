<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Đăng ký tài khoản - AquaFish</title>
</head>
<body>
    <main style="max-width: 460px; margin: 40px auto; font-family: sans-serif; padding: 0 16px;">
        <h1>Đăng ký tài khoản Customer</h1>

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

        <form method="post" action="<?= site_url('register') ?>">
            <?= csrf_field() ?>

            <div style="margin-bottom: 12px;">
                <label for="full_name">Họ và tên *</label><br>
                <input id="full_name" name="full_name" type="text" required maxlength="150"
                       value="<?= esc(old('full_name', '')) ?>" style="width: 100%; padding: 8px;">
            </div>

            <div style="margin-bottom: 12px;">
                <label for="email">Email *</label><br>
                <input id="email" name="email" type="email" required maxlength="254"
                       value="<?= esc(old('email', '')) ?>" style="width: 100%; padding: 8px;">
            </div>

            <div style="margin-bottom: 12px;">
                <label for="phone">Số điện thoại</label><br>
                <input id="phone" name="phone" type="text" maxlength="20"
                       value="<?= esc(old('phone', '')) ?>" style="width: 100%; padding: 8px;">
            </div>

            <div style="margin-bottom: 12px;">
                <label for="password">Mật khẩu (tối thiểu 8 ký tự) *</label><br>
                <input id="password" name="password" type="password" required minlength="8" maxlength="72"
                       style="width: 100%; padding: 8px;">
            </div>

            <div style="margin-bottom: 16px;">
                <label for="password_confirm">Nhập lại mật khẩu *</label><br>
                <input id="password_confirm" name="password_confirm" type="password" required minlength="8" maxlength="72"
                       style="width: 100%; padding: 8px;">
            </div>

            <button type="submit" style="padding: 10px 18px;">Đăng ký</button>
        </form>

        <p style="margin-top: 16px;">
            Đã có tài khoản? <a href="<?= site_url('login') ?>">Đăng nhập</a>
        </p>
    </main>
</body>
</html>
