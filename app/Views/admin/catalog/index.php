<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Quản trị danh mục, SKU &amp; ảnh - AquaFish</title>
    <style>
        body { margin: 0; font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; background: #f0fdfa; color: #0f172a; padding: 24px 16px; }
        .wrap { max-width: 1120px; margin: 0 auto; }
        .card { background: #fff; border: 1px solid #ccfbf1; border-radius: 12px; padding: 20px; margin-bottom: 18px; box-shadow: 0 6px 20px rgba(15,118,110,0.06); }
        h1, h2, h3 { margin-top: 0; color: #0f766e; }
        .nav { display: flex; flex-wrap: wrap; gap: 12px; margin-bottom: 16px; font-weight: 600; }
        .nav a { color: #0f766e; text-decoration: none; }
        .nav a:hover { text-decoration: underline; }
        .alert { padding: 10px 14px; border-radius: 8px; margin-bottom: 14px; font-weight: 500; }
        .alert-ok { background: #dcfce7; color: #166534; border: 1px solid #86efac; }
        .alert-err { background: #fee2e2; color: #991b1b; border: 1px solid #fca5a5; }
        .grid-2 { display: grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap: 16px; }
        label { display: block; font-size: 0.88rem; font-weight: 600; margin: 8px 0 4px; }
        input[type="text"], input[type="number"], select, textarea { width: 100%; box-sizing: border-box; padding: 8px 10px; border: 1px solid #cbd5e1; border-radius: 8px; font: inherit; }
        .btn { display: inline-block; padding: 7px 12px; border-radius: 8px; border: 1px solid #0f766e; background: #0f766e; color: #fff; font-weight: 600; cursor: pointer; font-size: 0.88rem; }
        .btn-sec { background: #fff; color: #0f766e; }
        .btn-warn { background: #fff; color: #b45309; border-color: #f59e0b; }
        .btn-del { background: #fff; color: #b91c1c; border-color: #fca5a5; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; font-size: 0.9rem; }
        th, td { border-bottom: 1px solid #e2e8f0; padding: 8px 6px; text-align: left; vertical-align: top; }
        th { color: #475569; font-weight: 700; }
        .badge { display: inline-block; padding: 2px 8px; border-radius: 999px; font-size: 0.78rem; font-weight: 600; }
        .badge-on { background: #dcfce7; color: #166534; }
        .badge-off { background: #e2e8f0; color: #475569; }
        .thumb { width: 56px; height: 42px; object-fit: cover; border-radius: 6px; border: 1px solid #cbd5e1; }
        .inline-form { display: inline-flex; gap: 6px; align-items: center; flex-wrap: wrap; }
    </style>
</head>
<body>
<div class="wrap">
    <div class="nav">
        <a href="<?= site_url('admin') ?>">← Bảng điều khiển</a>
        <a href="<?= site_url('admin/catalog/import') ?>">Import CSV hàng loạt</a>
        <a href="<?= site_url('admin/stocks') ?>">Quản lý tồn kho</a>
    </div>

    <h1>Quản trị danh mục, sản phẩm, ảnh &amp; SKU</h1>

    <?php if (session()->getFlashdata('success')): ?>
        <div class="alert alert-ok"><?= esc((string) session()->getFlashdata('success')) ?></div>
    <?php endif; ?>
    <?php if (session()->getFlashdata('error')): ?>
        <div class="alert alert-err"><?= esc((string) session()->getFlashdata('error')) ?></div>
    <?php endif; ?>

    <div class="grid-2">
        <section class="card">
            <h2>Danh mục cá cảnh</h2>
            <form method="post" action="<?= site_url('admin/catalog/categories') ?>" class="inline-form" style="margin-bottom: 12px;">
                <?= csrf_field() ?>
                <input type="text" name="name" placeholder="Tên danh mục mới..." required style="width: 220px;">
                <button type="submit" class="btn">Thêm danh mục</button>
            </form>
            <table>
                <thead><tr><th>ID</th><th>Tên danh mục</th><th>Sửa</th></tr></thead>
                <tbody>
                <?php foreach ($categories as $cat): ?>
                    <tr>
                        <td>#<?= esc((string) $cat['id']) ?></td>
                        <td><?= esc($cat['name']) ?></td>
                        <td>
                            <form method="post" action="<?= site_url('admin/catalog/categories/' . (int) $cat['id']) ?>" class="inline-form">
                                <?= csrf_field() ?>
                                <input type="text" name="name" value="<?= esc($cat['name']) ?>" required style="width: 150px;">
                                <button type="submit" class="btn btn-sec">Lưu</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </section>

        <section class="card">
            <h2>Thêm sản phẩm mới</h2>
            <form method="post" action="<?= site_url('admin/catalog/products') ?>">
                <?= csrf_field() ?>
                <label for="prod-cat">Danh mục</label>
                <select id="prod-cat" name="category_id" required>
                    <option value="">-- Chọn danh mục --</option>
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?= (int) $cat['id'] ?>"><?= esc($cat['name']) ?></option>
                    <?php endforeach; ?>
                </select>
                <label for="prod-name">Tên sản phẩm</label>
                <input id="prod-name" type="text" name="name" required placeholder="VD: Molly Vàng Chanh">
                <label for="prod-desc">Mô tả</label>
                <textarea id="prod-desc" name="description" rows="2" placeholder="Đặc điểm giống cá, kích thước..."></textarea>
                <div style="margin-top: 10px;">
                    <button type="submit" class="btn">Tạo sản phẩm</button>
                </div>
            </form>
        </section>
    </div>

    <section class="card">
        <h2>Danh sách sản phẩm &amp; SKU (<?= count($products) ?> sản phẩm)</h2>
        <form method="get" action="<?= site_url('admin/catalog') ?>" class="inline-form" style="margin-bottom: 12px;">
            <select name="category_id" style="width: 180px;">
                <option value="0">Tất cả danh mục</option>
                <?php foreach ($categories as $cat): ?>
                    <option value="<?= (int) $cat['id'] ?>" <?= $selectedCatId === (int) $cat['id'] ? 'selected' : '' ?>>
                        <?= esc($cat['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <input type="text" name="q" value="<?= esc($keyword) ?>" placeholder="Tìm theo tên hoặc mô tả..." style="width: 240px;">
            <button type="submit" class="btn btn-sec">Lọc</button>
        </form>

        <?php foreach ($products as $product): ?>
            <?php
            $pid    = (int) $product['id'];
            $images = $imagesByProduct[$pid] ?? [];
            $skus   = $skusByProduct[$pid] ?? [];
            ?>
            <div style="border: 1px solid #cbd5e1; border-radius: 10px; padding: 14px; margin-bottom: 14px;">
                <div style="display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap;">
                    <div>
                        <strong>#<?= $pid ?> · <?= esc($product['name']) ?></strong>
                        <span class="badge"><?= esc((string) $product['category_name']) ?></span>
                        <?php if ((int) $product['is_active'] === 1): ?>
                            <span class="badge badge-on">Đang bán</span>
                        <?php else: ?>
                            <span class="badge badge-off">Đã ẩn / Ngừng bán</span>
                        <?php endif; ?>
                    </div>
                    <form method="post" action="<?= site_url('admin/catalog/products/' . $pid . '/toggle') ?>">
                        <?= csrf_field() ?>
                        <button type="submit" class="btn btn-warn">
                            <?= (int) $product['is_active'] === 1 ? 'Ẩn / Ngừng bán' : 'Hiển thị lại' ?>
                        </button>
                    </form>
                </div>

                <form method="post" action="<?= site_url('admin/catalog/products/' . $pid) ?>" class="inline-form" style="margin-top: 8px;">
                    <?= csrf_field() ?>
                    <select name="category_id" style="width: 140px;">
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?= (int) $cat['id'] ?>" <?= (int) $product['category_id'] === (int) $cat['id'] ? 'selected' : '' ?>>
                                <?= esc($cat['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <input type="text" name="name" value="<?= esc($product['name']) ?>" required style="width: 220px;">
                    <input type="text" name="description" value="<?= esc((string) ($product['description'] ?? '')) ?>" placeholder="Mô tả" style="width: 280px;">
                    <button type="submit" class="btn btn-sec">Cập nhật SP</button>
                </form>

                <div style="margin-top: 10px; display: flex; gap: 10px; align-items: center; flex-wrap: wrap;">
                    <strong>Ảnh:</strong>
                    <?php foreach ($images as $img): ?>
                        <div class="inline-form">
                            <img src="<?= esc($img['image_url']) ?>" alt="<?= esc($product['name']) ?>" class="thumb">
                            <form method="post" action="<?= site_url('admin/catalog/images/' . (int) $img['id'] . '/delete') ?>">
                                <?= csrf_field() ?>
                                <button type="submit" class="btn btn-del" style="padding: 3px 7px;">Xóa</button>
                            </form>
                        </div>
                    <?php endforeach; ?>
                    <form method="post" enctype="multipart/form-data" action="<?= site_url('admin/catalog/products/' . $pid . '/images') ?>" class="inline-form">
                        <?= csrf_field() ?>
                        <input type="file" name="image" accept=".jpg,.jpeg,.png,.webp" required style="width: 200px;">
                        <button type="submit" class="btn btn-sec">Tải ảnh</button>
                    </form>
                </div>

                <table>
                    <thead>
                    <tr>
                        <th>Mã SKU</th>
                        <th>Quy cách</th>
                        <th>Phân hạng</th>
                        <th>Giá lẻ (đ)</th>
                        <th>Giá B2B (đ)</th>
                        <th>Trạng thái</th>
                        <th>Thao tác</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($skus as $sku): ?>
                        <tr>
                            <td><code><?= esc($sku['sku_code']) ?></code></td>
                            <td>
                                <form method="post" action="<?= site_url('admin/catalog/skus/' . (int) $sku['id']) ?>" class="inline-form">
                                    <?= csrf_field() ?>
                                    <select name="sale_unit" style="width: 75px;">
                                        <?php foreach (['con', 'cap', 'bo'] as $u): ?>
                                            <option value="<?= $u ?>" <?= $sku['sale_unit'] === $u ? 'selected' : '' ?>><?= $u ?></option>
                                        <?php endforeach; ?>
                                    </select>
                            </td>
                            <td><input type="text" name="grade" value="<?= esc((string) ($sku['grade'] ?? '')) ?>" style="width: 90px;"></td>
                            <td><input type="number" name="unit_price" step="1000" min="1000" value="<?= esc((string) (int) $sku['unit_price']) ?>" style="width: 105px;"></td>
                            <td><input type="number" name="b2b_price" step="1000" min="1000" value="<?= $sku['b2b_unit_price'] !== null ? esc((string) (int) $sku['b2b_unit_price']) : '' ?>" placeholder="Tuỳ chọn" style="width: 105px;"></td>
                            <td>
                                <?php if ((int) $sku['is_active'] === 1): ?>
                                    <span class="badge badge-on">Đang bán</span>
                                <?php else: ?>
                                    <span class="badge badge-off">Đã ẩn</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                    <button type="submit" class="btn btn-sec">Lưu</button>
                                </form>
                                <form method="post" action="<?= site_url('admin/catalog/skus/' . (int) $sku['id'] . '/toggle') ?>" style="display:inline;">
                                    <?= csrf_field() ?>
                                    <button type="submit" class="btn btn-warn">
                                        <?= (int) $sku['is_active'] === 1 ? 'Ẩn SKU' : 'Bật SKU' ?>
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>

                <form method="post" action="<?= site_url('admin/catalog/products/' . $pid . '/skus') ?>" class="inline-form" style="margin-top: 8px;">
                    <?= csrf_field() ?>
                    <input type="text" name="sku_code" placeholder="Mã SKU mới" required style="width: 150px;">
                    <select name="sale_unit" style="width: 80px;">
                        <option value="con">con</option>
                        <option value="cap">cap</option>
                        <option value="bo">bo</option>
                    </select>
                    <input type="text" name="grade" placeholder="Hạng (A/Tuyển)" style="width: 110px;">
                    <input type="number" name="unit_price" step="1000" min="1000" placeholder="Giá lẻ" required style="width: 110px;">
                    <input type="number" name="b2b_price" step="1000" min="1000" placeholder="Giá B2B" style="width: 110px;">
                    <button type="submit" class="btn">+ Thêm SKU</button>
                </form>
            </div>
        <?php endforeach; ?>
    </section>
</div>
</body>
</html>
