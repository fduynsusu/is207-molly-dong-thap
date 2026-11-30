<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Khu vực quản trị - AquaFish</title>
</head>
<body>
    <main style="max-width: 680px; margin: 40px auto; font-family: sans-serif; padding: 0 16px;">
        <h1>Khu vực quản trị AquaFish</h1>

        <p>
            Xin chào <strong><?= esc($user['full_name'] ?? '') ?></strong>
            (Vai trò: <code><?= esc($user['role'] ?? '') ?></code>
            <?php if (! empty($user['farm_id'])): ?>
                · Trại phụ trách: <code>#<?= esc((string) $user['farm_id']) ?></code>
            <?php endif; ?>)
        </p>

        <?php if (! empty($selectedFarm)): ?>
            <section style="padding: 12px; border: 1px solid #cbd5e1; margin-bottom: 16px;">
                <h2>Thông tin trại #<?= esc((string) $selectedFarm['id']) ?></h2>
                <p><strong>Tên trại:</strong> <?= esc($selectedFarm['name']) ?></p>
                <p><strong>Địa chỉ:</strong> <?= esc($selectedFarm['address']) ?></p>
            </section>
        <?php endif; ?>

        <h2>Danh sách trại trong phạm vi quyền</h2>
        <ul>
            <?php foreach ($farms as $farm): ?>
                <li>
                    <a href="<?= site_url('admin/farms/' . (int) $farm['id']) ?>">
                        #<?= esc((string) $farm['id']) ?> · <?= esc($farm['name']) ?>
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>

        <p><a href="<?= site_url('account/profile') ?>">Hồ sơ cá nhân</a></p>

        <form method="post" action="<?= site_url('logout') ?>" style="margin-top: 16px;">
            <?= csrf_field() ?>
            <button type="submit" style="padding: 8px 14px;">Đăng xuất</button>
        </form>
    </main>
</body>
</html>
