<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Đăng nhập - AquaFish</title>
</head>
<body>
    <main style="max-width: 440px; margin: 40px auto; font-family: sans-serif; padding: 0 16px;">
        <h1>Đăng nhập</h1>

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

        <form method="post" action="<?= site_url('login') ?>">
            <?= csrf_field() ?>

            <div style="margin-bottom: 12px;">
                <label for="email">Email</label><br>
                <input id="email" name="email" type="email" required maxlength="254"
                       value="<?= esc(old('email', '')) ?>" style="width: 100%; padding: 8px;">
            </div>

            <div style="margin-bottom: 16px;">
                <label for="password">Mật khẩu</label><br>
                <input id="password" name="password" type="password" required
                       style="width: 100%; padding: 8px;">
            </div>

            <button type="submit" style="padding: 10px 18px;">Đăng nhập</button>
        </form>

        <p style="margin-top: 16px;">
            Chưa có tài khoản? <a href="<?= site_url('register') ?>">Đăng ký Customer</a>
        </p>
    </main>
</body>
</html>
