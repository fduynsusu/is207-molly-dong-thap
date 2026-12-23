<?= $this->extend('layouts/admin') ?>
<?= $this->section('content') ?>
<div class="wrap admin-legacy">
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
<?= $this->endSection() ?>