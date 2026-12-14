<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Đăng nhập - AquaFish Molly Đồng Tháp</title>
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
            --success-bg: #f0fdf4;
            --success-text: #15803d;
            --soft: #f8fafc;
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
            margin-bottom: 18px;
        }
        .brand h1 {
            margin: 0;
            font-size: 1.35rem;
            color: var(--primary);
        }
        .brand a {
            font-size: 0.9rem;
            color: var(--muted);
            text-decoration: none;
        }
        .brand a:hover { text-decoration: underline; }
        .tabs {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 8px;
            background: var(--soft);
            padding: 6px;
            border-radius: 10px;
            border: 1px solid var(--border);
            margin-bottom: 18px;
        }
        .tab-btn {
            border: 0;
            background: transparent;
            padding: 10px 12px;
            border-radius: 8px;
            font-weight: 600;
            font-size: 0.92rem;
            color: var(--muted);
            cursor: pointer;
            transition: all 0.15s ease;
        }
        .tab-btn.active {
            background: var(--primary);
            color: #ffffff;
        }
        .tab-btn small {
            display: block;
            font-weight: 400;
            font-size: 0.76rem;
            opacity: 0.9;
            margin-top: 2px;
        }
        .alert {
            padding: 10px 12px;
            border-radius: 8px;
            font-size: 0.9rem;
            margin-bottom: 14px;
        }
        .alert-error { background: var(--danger-bg); color: var(--danger-text); border: 1px solid #fecaca; }
        .alert-success { background: var(--success-bg); color: var(--success-text); border: 1px solid #bbf7d0; }
        .alert ul { margin: 0; padding-left: 18px; }
        .portal-note {
            background: #f0fdfa;
            border-left: 3px solid var(--primary);
            padding: 10px 12px;
            border-radius: 6px;
            font-size: 0.88rem;
            color: var(--muted);
            margin-bottom: 16px;
        }
        .field { margin-bottom: 14px; }
        .field label {
            display: block;
            font-size: 0.9rem;
            font-weight: 600;
            margin-bottom: 6px;
        }
        .field input, .field select {
            width: 100%;
            padding: 10px 12px;
            border: 1px solid var(--border);
            border-radius: 8px;
            font-size: 0.95rem;
            background: #ffffff;
        }
        .field input:focus, .field select:focus {
            outline: 2px solid #99f6e4;
            border-color: var(--primary);
        }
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
        .divider {
            border: 0;
            border-top: 1px solid #e2e8f0;
            margin: 20px 0;
        }
        .guest-box {
            background: var(--soft);
            border: 1px dashed var(--border);
            border-radius: 10px;
            padding: 14px;
            text-align: center;
        }
        .guest-box p {
            margin: 0 0 10px;
            font-size: 0.88rem;
            color: var(--muted);
        }
        .actions-row {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            justify-content: center;
        }
        .btn-outline {
            display: inline-block;
            padding: 8px 14px;
            border: 1px solid var(--primary);
            color: var(--primary);
            border-radius: 8px;
            text-decoration: none;
            font-size: 0.88rem;
            font-weight: 600;
            background: #ffffff;
        }
        .btn-outline:hover { background: #f0fdfa; }
        .hidden { display: none; }
    </style>
</head>
<body>
    <?php $portal = ($activePortal ?? 'buyer') === 'seller' ? 'seller' : 'buyer'; ?>
    <main class="auth-card">
        <div class="brand">
            <h1>AquaFish · Đăng nhập</h1>
            <a href="<?= site_url('/') ?>">← Trang chủ</a>
        </div>

        <div class="tabs" role="tablist" aria-label="Chọn phân quyền đăng nhập">
            <button type="button"
                    class="tab-btn <?= $portal === 'buyer' ? 'active' : '' ?>"
                    data-portal="buyer"
                    role="tab"
                    aria-selected="<?= $portal === 'buyer' ? 'true' : 'false' ?>">
                Người mua
                <small>Thành viên / Khách mới</small>
            </button>
            <button type="button"
                    class="tab-btn <?= $portal === 'seller' ? 'active' : '' ?>"
                    data-portal="seller"
                    role="tab"
                    aria-selected="<?= $portal === 'seller' ? 'true' : 'false' ?>">
                Người bán
                <small>Quản trị chi nhánh / Admin</small>
            </button>
        </div>

        <?php if (session('success')): ?>
            <div class="alert alert-success"><?= esc(session('success')) ?></div>
        <?php endif; ?>

        <?php if (session('error')): ?>
            <div class="alert alert-error"><?= esc(session('error')) ?></div>
        <?php endif; ?>

        <?php if (! empty($errors)): ?>
            <div class="alert alert-error">
                <ul>
                    <?php foreach ($errors as $error): ?>
                        <li><?= esc($error) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <div id="note-buyer" class="portal-note <?= $portal === 'buyer' ? '' : 'hidden' ?>">
            Đăng nhập tài khoản <strong>Thành viên (Customer)</strong> để lưu hồ sơ và theo dõi đơn hàng. Khách mới có thể đặt hàng trực tiếp không cần đăng nhập.
        </div>

        <div id="note-seller" class="portal-note <?= $portal === 'seller' ? '' : 'hidden' ?>">
            Khu vực dành cho <strong>Admin chi nhánh (Trại cá)</strong> và <strong>Admin tổng</strong>. Tài khoản quản trị do hệ thống cấp, không tự đăng ký.
        </div>

        <form method="post" action="<?= site_url('login') ?>">
            <?= csrf_field() ?>
            <input type="hidden" id="login_type" name="login_type" value="<?= esc($portal) ?>">

            <div id="seller-branch-group" class="field <?= $portal === 'seller' ? '' : 'hidden' ?>">
                <label for="farm_id">Chi nhánh làm việc (tùy chọn cho Admin trại)</label>
                <select id="farm_id" name="farm_id">
                    <option value="">Tự động theo chi nhánh được phân công (hoặc Admin tổng)</option>
                    <?php foreach (($farms ?? []) as $farm): ?>
                        <?php $farmIdStr = (string) $farm['id']; ?>
                        <option value="<?= esc($farmIdStr) ?>" <?= old('farm_id') === $farmIdStr ? 'selected' : '' ?>>
                            Trại #<?= esc($farmIdStr) ?> · <?= esc($farm['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="field">
                <label for="email">Email</label>
                <input id="email" name="email" type="email" required maxlength="254"
                       placeholder="nhap-email@example.com"
                       value="<?= esc(old('email', '')) ?>">
            </div>

            <div class="field">
                <label for="password">Mật khẩu</label>
                <input id="password" name="password" type="password" required placeholder="Nhập mật khẩu">
            </div>

            <button type="submit" id="submit-btn" class="btn-primary">
                <?= $portal === 'seller' ? 'Đăng nhập quản trị chi nhánh' : 'Đăng nhập tài khoản mua hàng' ?>
            </button>
        </form>

        <div id="buyer-footer" class="<?= $portal === 'buyer' ? '' : 'hidden' ?>">
            <hr class="divider">
            <div class="guest-box">
                <p>Chưa có tài khoản thành viên? Bạn vẫn có thể mua ngay với tư cách <strong>Khách mới</strong> hoặc tạo tài khoản mới.</p>
                <div class="actions-row">
                    <a class="btn-outline" href="<?= site_url('register') ?>">Đăng ký Thành viên</a>
                    <a class="btn-outline" href="<?= site_url('/') ?>">Tiếp tục như Khách mới</a>
                </div>
            </div>
        </div>
    </main>

    <script>
        (function () {
            var buttons = document.querySelectorAll('.tab-btn');
            var loginTypeInput = document.getElementById('login_type');
            var branchGroup = document.getElementById('seller-branch-group');
            var noteBuyer = document.getElementById('note-buyer');
            var noteSeller = document.getElementById('note-seller');
            var buyerFooter = document.getElementById('buyer-footer');
            var submitBtn = document.getElementById('submit-btn');

            function switchPortal(portal) {
                loginTypeInput.value = portal;
                buttons.forEach(function (btn) {
                    var active = btn.getAttribute('data-portal') === portal;
                    btn.classList.toggle('active', active);
                    btn.setAttribute('aria-selected', active ? 'true' : 'false');
                });

                var isSeller = portal === 'seller';
                branchGroup.classList.toggle('hidden', !isSeller);
                noteSeller.classList.toggle('hidden', !isSeller);
                noteBuyer.classList.toggle('hidden', isSeller);
                buyerFooter.classList.toggle('hidden', isSeller);
                submitBtn.textContent = isSeller ? 'Đăng nhập quản trị chi nhánh' : 'Đăng nhập tài khoản mua hàng';
            }

            buttons.forEach(function (btn) {
                btn.addEventListener('click', function () {
                    switchPortal(btn.getAttribute('data-portal'));
                });
            });
        })();
    </script>
</body>
</html>
