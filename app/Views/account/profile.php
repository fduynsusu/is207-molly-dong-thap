<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hồ sơ tài khoản - AquaFish</title>
    <style>
        :root {
            --bg: #f0fdfa;
            --card: #ffffff;
            --text: #0f172a;
            --muted: #475569;
            --border: #cbd5e1;
            --primary: #0f766e;
            --primary-hover: #115e59;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
            background: var(--bg);
            color: var(--text);
            padding: 32px 16px;
        }
        .card {
            max-width: 560px;
            margin: 0 auto;
            background: var(--card);
            border: 1px solid #ccfbf1;
            border-radius: 14px;
            box-shadow: 0 10px 30px rgba(15, 118, 110, 0.08);
            padding: 28px;
        }
        .header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px; }
        .header h1 { margin: 0; font-size: 1.35rem; color: var(--primary); }
        .badge {
            display: inline-block;
            background: #ccfbf1;
            color: #115e59;
            padding: 4px 10px;
            border-radius: 999px;
            font-size: 0.82rem;
            font-weight: 600;
        }
        .meta { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 12px; margin-bottom: 18px; font-size: 0.92rem; }
        .alert-success { background: #f0fdf4; color: #15803d; border: 1px solid #bbf7d0; padding: 10px 12px; border-radius: 8px; margin-bottom: 14px; }
        .alert-error { background: #fef2f2; color: #b91c1c; border: 1px solid #fecaca; padding: 10px 12px; border-radius: 8px; margin-bottom: 14px; }
        .field { margin-bottom: 14px; }
        .field label { display: block; font-size: 0.9rem; font-weight: 600; margin-bottom: 6px; }
        .field input { width: 100%; padding: 10px 12px; border: 1px solid var(--border); border-radius: 8px; font-size: 0.95rem; }
        .btn-primary {
            padding: 10px 18px;
            background: var(--primary);
            color: #fff;
            border: 0;
            border-radius: 8px;
            font-weight: 600;
            cursor: pointer;
        }
        .btn-primary:hover { background: var(--primary-hover); }
        .btn-logout {
            padding: 9px 14px;
            background: #ffffff;
            color: #b91c1c;
            border: 1px solid #fecaca;
            border-radius: 8px;
            font-weight: 600;
            cursor: pointer;
        }
        .actions { display: flex; justify-content: space-between; align-items: center; margin-top: 20px; gap: 12px; flex-wrap: wrap; }
        .nav-link { color: var(--primary); text-decoration: none; font-weight: 600; font-size: 0.9rem; }
    </style>
</head>
<body>
    <main class="card">
        <div class="header">
            <h1>Hồ sơ tài khoản</h1>
            <span class="badge"><?= esc($user['role'] ?? '') ?></span>
        </div>

        <?php if (session('success')): ?>
            <div class="alert-success"><?= esc(session('success')) ?></div>
        <?php endif; ?>

        <?php if (session('error')): ?>
            <div class="alert-error"><?= esc(session('error')) ?></div>
        <?php endif; ?>

        <?php if (! empty($errors)): ?>
            <div class="alert-error">
                <ul style="margin: 0; padding-left: 18px;">
                    <?php foreach ($errors as $error): ?>
                        <li><?= esc($error) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <div class="meta">
            <div><strong>Email:</strong> <?= esc($user['email'] ?? '') ?></div>
            <?php if (! empty($user['farm_id'])): ?>
                <div><strong>Chi nhánh phụ trách:</strong> Trại #<?= esc((string) $user['farm_id']) ?></div>
            <?php endif; ?>
        </div>

        <form method="post" action="<?= site_url('account/profile') ?>">
            <?= csrf_field() ?>

            <div class="field">
                <label for="full_name">Họ và tên *</label>
                <input id="full_name" name="full_name" type="text" required maxlength="150"
                       value="<?= esc(old('full_name', $user['full_name'] ?? '')) ?>">
            </div>

            <div class="field">
                <label for="phone">Số điện thoại</label>
                <input id="phone" name="phone" type="text" maxlength="20"
                       value="<?= esc(old('phone', $user['phone'] ?? '')) ?>">
            </div>

            <hr style="margin: 20px 0; border: 0; border-top: 1px solid #e2e8f0;">
            <h2 style="font-size: 1.05rem; margin: 0 0 12px;">Đổi mật khẩu (tùy chọn)</h2>

            <div class="field">
                <label for="current_password">Mật khẩu hiện tại</label>
                <input id="current_password" name="current_password" type="password">
            </div>

            <div class="field">
                <label for="new_password">Mật khẩu mới (tối thiểu 8 ký tự)</label>
                <input id="new_password" name="new_password" type="password" minlength="8" maxlength="72">
            </div>

            <div class="field">
                <label for="new_password_confirm">Nhập lại mật khẩu mới</label>
                <input id="new_password_confirm" name="new_password_confirm" type="password" minlength="8" maxlength="72">
            </div>

            <button type="submit" class="btn-primary">Lưu thay đổi</button>
        </form>

        <div class="actions">
            <div>
                <a class="nav-link" href="<?= site_url('/') ?>">← Trang chủ</a>
                <?php if (in_array($user['role'] ?? '', ['FARM_ADMIN', 'SUPER_ADMIN'], true)): ?>
                    · <a class="nav-link" href="<?= site_url('admin') ?>">Khu quản trị</a>
                <?php endif; ?>
            </div>
            <form method="post" action="<?= site_url('logout') ?>">
                <?= csrf_field() ?>
                <button type="submit" class="btn-logout">Đăng xuất</button>
            </form>
        </div>
    </main>
</body>
</html>
