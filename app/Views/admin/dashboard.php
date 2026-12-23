<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
    <style>
        .card { max-width: 720px; margin: 24px auto; background: #fff; border: 1px solid #ccfbf1; border-radius: 14px; padding: 28px; box-shadow: 0 10px 30px rgba(15,118,110,0.08); }
        h1 { margin: 0 0 12px; color: #0f766e; font-size: 1.4rem; }
        .badge { display: inline-block; background: #ccfbf1; color: #115e59; padding: 3px 10px; border-radius: 999px; font-size: 0.85rem; font-weight: 600; }
        .farm-box { padding: 14px; border: 1px solid #cbd5e1; border-radius: 10px; background: #f8fafc; margin: 16px 0; }
        ul { padding-left: 20px; }
        li { margin-bottom: 8px; }
        a { color: #0f766e; font-weight: 600; text-decoration: none; }
        a:hover { text-decoration: underline; }
        .btn-logout { padding: 8px 14px; background: #fff; color: #b91c1c; border: 1px solid #fecaca; border-radius: 8px; font-weight: 600; cursor: pointer; }
    </style>
    <section class="card">
        <h1>Khu vực quản trị AquaFish</h1>

        <p>
            Xin chào <strong><?= esc($user['full_name'] ?? '') ?></strong>
            <span class="badge"><?= esc($user['role'] ?? '') ?></span>
            <?php if (! empty($user['farm_id'])): ?>
                · Chi nhánh phụ trách: <code>#<?= esc((string) $user['farm_id']) ?></code>
            <?php endif; ?>
        </p>

        <?php if (! empty($selectedFarm)): ?>
            <section class="farm-box">
                <h2 style="margin-top: 0; font-size: 1.1rem;">Thông tin chi nhánh #<?= esc((string) $selectedFarm['id']) ?></h2>
                <p style="margin: 4px 0;"><strong>Tên trại:</strong> <?= esc($selectedFarm['name']) ?></p>
                <p style="margin: 4px 0;"><strong>Địa chỉ:</strong> <?= esc($selectedFarm['address']) ?></p>
            </section>
        <?php endif; ?>

        <h2 style="font-size: 1.1rem;">Danh sách chi nhánh trong phạm vi quyền</h2>
        <ul>
            <?php foreach ($farms as $farm): ?>
                <li>
                    <a href="<?= site_url('admin/farms/' . (int) $farm['id']) ?>">
                        Trại #<?= esc((string) $farm['id']) ?> · <?= esc($farm['name']) ?>
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>

        <p>
            <?php if (($user['role'] ?? '') === 'SUPER_ADMIN'): ?>
                <a href="<?= site_url('admin/b2b') ?>">Duyệt hồ sơ B2B</a> ·
                <a href="<?= site_url('admin/payments') ?>">Phí giao, cọc &amp; khoản thu</a> ·
                <a href="<?= site_url('admin/catalog') ?>">Quản trị danh mục, SKU &amp; ảnh</a> ·
                <a href="<?= site_url('admin/catalog/import') ?>">Import CSV hàng loạt</a> ·
            <?php endif; ?>
            <a href="<?= site_url('admin/stocks') ?>">Quản lý tồn kho theo trại</a> ·
            <a href="<?= site_url('admin/cancellations') ?>">Hủy đơn &amp; hoàn trả</a> ·
            <a href="<?= site_url('admin/statistics') ?>">Thống kê</a> ·
            <a href="<?= site_url('admin/allocations') ?>">Điều phối &amp; phân bổ đơn</a> ·
            <a href="<?= site_url('admin/fulfillment') ?>">Chuẩn bị &amp; bàn giao đơn</a> ·
            <a href="<?= site_url('account/profile') ?>">Hồ sơ cá nhân</a> ·
            <a href="<?= site_url('/') ?>">Trang chủ</a>
        </p>

        <form method="post" action="<?= site_url('logout') ?>" style="margin-top: 16px;">
            <?= csrf_field() ?>
            <button type="submit" class="btn-logout">Đăng xuất</button>
        </form>
    </section>
<?= $this->endSection() ?>
