<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Import CSV hàng loạt - AquaFish</title>
    <style>
        body { margin: 0; font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; background: #f0fdfa; color: #0f172a; padding: 24px 16px; }
        .wrap { max-width: 860px; margin: 0 auto; }
        .card { background: #fff; border: 1px solid #ccfbf1; border-radius: 12px; padding: 22px; margin-bottom: 18px; box-shadow: 0 6px 20px rgba(15,118,110,0.06); }
        h1, h2 { margin-top: 0; color: #0f766e; }
        .nav { display: flex; gap: 14px; margin-bottom: 16px; font-weight: 600; }
        .nav a { color: #0f766e; text-decoration: none; }
        .alert { padding: 12px 14px; border-radius: 8px; margin-bottom: 14px; }
        .alert-ok { background: #dcfce7; color: #166534; border: 1px solid #86efac; }
        .alert-err { background: #fee2e2; color: #991b1b; border: 1px solid #fca5a5; }
        .btn { display: inline-block; padding: 8px 14px; border-radius: 8px; border: 1px solid #0f766e; background: #0f766e; color: #fff; font-weight: 600; cursor: pointer; text-decoration: none; font-size: 0.9rem; }
        .btn-sec { background: #fff; color: #0f766e; }
        ul.err-list { margin: 6px 0 0; padding-left: 20px; }
        code { background: #f1f5f9; padding: 2px 6px; border-radius: 4px; }
    </style>
</head>
<body>
<div class="wrap">
    <div class="nav">
        <a href="<?= site_url('admin') ?>">← Bảng điều khiển</a>
        <a href="<?= site_url('admin/catalog') ?>">Quản trị danh mục &amp; SKU</a>
        <a href="<?= site_url('admin/stocks') ?>">Quản lý tồn kho</a>
    </div>

    <h1>Import hàng loạt từ file CSV (Admin tổng)</h1>

    <?php if (session()->getFlashdata('success')): ?>
        <div class="alert alert-ok"><?= esc((string) session()->getFlashdata('success')) ?></div>
    <?php endif; ?>
    <?php if (session()->getFlashdata('error')): ?>
        <div class="alert alert-err"><?= esc((string) session()->getFlashdata('error')) ?></div>
    <?php endif; ?>
    <?php $importErrors = session()->getFlashdata('import_errors'); ?>
    <?php if (is_array($importErrors) && $importErrors !== []): ?>
        <div class="alert alert-err">
            <strong>Import thất bại — vui lòng kiểm tra các lỗi theo dòng dưới đây:</strong>
            <ul class="err-list">
                <?php foreach ($importErrors as $err): ?>
                    <li><?= esc((string) $err) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <section class="card">
        <h2>1. Import danh sách hàng hóa (Danh mục, Sản phẩm, Ảnh, SKU, Giá &amp; Tồn)</h2>
        <p>
            Các cột bắt buộc: <code>category_name</code>, <code>product_name</code>, <code>sku_code</code>, <code>sale_unit</code> (<code>con</code>/<code>cap</code>/<code>bo</code>), <code>unit_price</code>.<br>
            Các cột tuỳ chọn: <code>description</code>, <code>grade</code>, <code>b2b_price</code>, <code>image_url</code>, <code>farm_1_stock</code>, <code>farm_2_stock</code>, <code>farm_3_stock</code>.
        </p>
        <p>
            <a href="<?= site_url('admin/catalog/import/sample-catalog') ?>" class="btn btn-sec">Tải file CSV mẫu hàng hóa</a>
        </p>
        <form method="post" enctype="multipart/form-data" action="<?= site_url('admin/catalog/import/catalog') ?>">
            <?= csrf_field() ?>
            <input type="file" name="catalog_csv" accept=".csv" required>
            <button type="submit" class="btn">Import CSV hàng hóa</button>
        </form>
    </section>

    <section class="card">
        <h2>2. Import cập nhật tồn kho theo trại (<code>stocks.csv</code>)</h2>
        <p>
            Định dạng cột: <code>sku_code</code>, <code>farm_id</code>, <code>stock_quantity</code>. Hệ thống kiểm tra SKU tồn tại, trại hợp lệ và chặn tồn âm.
        </p>
        <p>
            <a href="<?= site_url('admin/catalog/import/sample-stocks') ?>" class="btn btn-sec">Tải file mẫu stocks.csv</a>
        </p>
        <form method="post" enctype="multipart/form-data" action="<?= site_url('admin/catalog/import/stocks') ?>">
            <?= csrf_field() ?>
            <input type="file" name="stocks_csv" accept=".csv" required>
            <button type="submit" class="btn">Import CSV tồn kho</button>
        </form>
    </section>
</div>
</body>
</html>
