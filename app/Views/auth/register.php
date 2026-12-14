<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Đăng ký Thành viên - AquaFish Molly Đồng Tháp</title>
    <style>
        :root {
            --bg: #f0fdfa;
            --card: #ffffff;
            --text: #0f172a;
            --muted: #475569;
            --border: #cbd5e1;
            --primary: #0f766e;
            --primary-hover: #115e59;
            --danger-bg: #fef2f2;
            --danger-text: #b91c1c;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
            background: var(--bg);
            color: var(--text);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px 16px;
        }
        .auth-card {
            width: 100%;
            max-width: 480px;
            background: var(--card);
            border: 1px solid #ccfbf1;
            border-radius: 14px;
            box-shadow: 0 10px 30px rgba(15, 118, 110, 0.08);
            padding: 28px;
        }
        .brand {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 14px;
        }
        .brand h1 { margin: 0; font-size: 1.3rem; color: var(--primary); }
        .brand a { font-size: 0.9rem; color: var(--muted); text-decoration: none; }
        .subtitle { margin: 0 0 18px; font-size: 0.9rem; color: var(--muted); }
        .alert-error {
            background: var(--danger-bg);
            color: var(--danger-text);
            border: 1px solid #fecaca;
            padding: 10px 12px;
            border-radius: 8px;
            font-size: 0.9rem;
            margin-bottom: 14px;
        }
        .alert-error ul { margin: 0; padding-left: 18px; }
        .field { margin-bottom: 14px; }
        .field label { display: block; font-size: 0.9rem; font-weight: 600; margin-bottom: 6px; }
        .field input {
            width: 100%;
            padding: 10px 12px;
            border: 1px solid var(--border);
            border-radius: 8px;
            font-size: 0.95rem;
        }
        .field input:focus { outline: 2px solid #99f6e4; border-color: var(--primary); }
        .btn-primary {
            width: 100%;
            padding: 11px 16px;
            background: var(--primary);
            color: #ffffff;
            border: 0;
            border-radius: 8px;
            font-size: 0.98rem;
            font-weight: 600;
            cursor: pointer;
        }
        .btn-primary:hover { background: var(--primary-hover); }
        .footer-links {
            margin-top: 16px;
            text-align: center;
            font-size: 0.9rem;
            color: var(--muted);
        }
        .footer-links a { color: var(--primary); font-weight: 600; text-decoration: none; }
    </style>
</head>
<body>
    <main class="auth-card">
        <div class="brand">
            <h1>Đăng ký Thành viên</h1>
            <a href="<?= site_url('/') ?>">← Trang chủ</a>
        </div>
        <p class="subtitle">Tạo tài khoản Khách hàng (Customer) để lưu thông tin và theo dõi đơn hàng.</p>

        <?php if (session('error')): ?>
            <div class="alert-error"><?= esc(session('error')) ?></div>
        <?php endif; ?>

        <?php if (! empty($errors)): ?>
            <div class="alert-error">
                <ul>
                    <?php foreach ($errors as $error): ?>
                        <li><?= esc($error) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form method="post" action="<?= site_url('register') ?>">
            <?= csrf_field() ?>

            <div class="field">
                <label for="full_name">Họ và tên *</label>
                <input id="full_name" name="full_name" type="text" required maxlength="150"
                       value="<?= esc(old('full_name', '')) ?>">
            </div>

            <div class="field">
                <label for="email">Email *</label>
                <input id="email" name="email" type="email" required maxlength="254"
                       value="<?= esc(old('email', '')) ?>">
            </div>

            <div class="field">
                <label for="phone">Số điện thoại</label>
                <input id="phone" name="phone" type="text" maxlength="20"
                       value="<?= esc(old('phone', '')) ?>">
            </div>

            <div class="field">
                <label for="password">Mật khẩu (tối thiểu 8 ký tự) *</label>
                <input id="password" name="password" type="password" required minlength="8" maxlength="72">
            </div>

            <div class="field">
                <label for="password_confirm">Nhập lại mật khẩu *</label>
                <input id="password_confirm" name="password_confirm" type="password" required minlength="8" maxlength="72">
            </div>

            <button type="submit" class="btn-primary">Đăng ký tài khoản</button>
        </form>

        <div class="footer-links">
            Đã có tài khoản? <a href="<?= site_url('login') ?>">Đăng nhập</a>
        </div>
    </main>
</body>
</html>
