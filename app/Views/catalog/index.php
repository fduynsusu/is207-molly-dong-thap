<?php
/**
 * MH01 · Catalog (also the home page) — Figma "MH01 · Catalog" and "MH01 · Mobile Catalog".
 * First page rendered on the server; catalog.js then loads search / filter / sort / pagination
 * from /api/catalog without reloading. "Loại cá" boxes are all ticked when no category filter
 * is applied (= every category), as in the design.
 */
use App\Libraries\CatalogFilter;

$priceLabels = ['lt50' => 'Dưới 50.000 đ', '50-150' => '50.000–150.000 đ', 'gt150' => 'Trên 150.000 đ'];
// TODO(CODE-05, chờ nhóm quyết): "nổi bật" is a placeholder from Figma; see CatalogFilter::SORTS.
$sortLabels = ['featured' => 'nổi bật', 'newest' => 'mới nhất', 'price_asc' => 'giá tăng dần', 'price_desc' => 'giá giảm dần', 'name' => 'tên A–Z'];
$b2bHref    = store_link(config('StoreNav')->b2bUrl);
$b2bAttrs   = $b2bHref !== null ? 'href="' . esc($b2bHref, 'attr') . '"' : 'href="#" role="button" aria-disabled="true" data-soon="Đăng ký hồ sơ mua sỉ B2B đang được hoàn thiện."';
$countText  = $pager['total'] . ' sản phẩm' . ($filters['q'] !== '' ? ' cho “' . $filters['q'] . '”' : '');
?>
<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<nav class="breadcrumb only-desktop" aria-label="Đường dẫn">
    <a href="<?= site_url('/') ?>">AquaFish</a><span aria-hidden="true">/</span><span aria-current="page">Khám phá cá cảnh</span>
</nav>
<h1 class="page-title">Khám phá cá cảnh</h1>
<p class="page-lead only-desktop">Xem giá và phân loại theo con hoặc cặp trước khi chọn cá cho hồ.</p>

<section class="catalog-hero only-desktop" aria-label="Giới thiệu">
    <div class="catalog-hero-copy">
        <span class="badge">AQUAFISH · CÁ CẢNH</span>
        <p class="catalog-hero-title">Cá cảnh nước ngọt<br>cho hồ của bạn</p>
        <p class="catalog-hero-sub">Guppy và Molly · Giá rõ theo con hoặc cặp</p>
    </div>
    <img class="catalog-hero-photo" src="<?= base_url('assets/img/demo/guppy-full-red.jpg') ?>" alt="Hai cá Guppy Full Red (ảnh minh họa AI)">
</section>

<a class="btn btn-primary b2b-cta" <?= $b2bAttrs ?>>
    <span class="only-desktop">Khách mua sỉ&nbsp;&nbsp;→&nbsp;&nbsp;Đăng ký hồ sơ B2B</span>
    <span class="only-mobile">Đăng ký mua sỉ B2B</span>
</a>

<div class="field only-mobile">
    <label class="field-label" for="mobile-q">Tìm kiếm</label>
    <input id="mobile-q" class="field-box js-search-input" type="search" maxlength="100" placeholder="Tìm Guppy, Molly…"
           value="<?= esc($filters['q'], 'attr') ?>" autocomplete="off">
</div>

<div class="catalog-layout">
    <button type="button" class="btn btn-secondary btn-block filter-toggle only-mobile" aria-expanded="false" aria-controls="catalog-filter">
        Loại cá · Giá · Phân loại&nbsp;&nbsp;<span aria-hidden="true">▾</span>
    </button>

    <form id="catalog-filter" class="filter-panel" action="<?= site_url('san-pham') ?>" method="get"
          data-api="<?= esc(site_url('api/catalog'), 'attr') ?>" aria-label="Bộ lọc" novalidate>
        <p class="filter-title">Bộ lọc</p>
        <input type="hidden" name="q" value="<?= esc($filters['q'], 'attr') ?>">

        <?php if ($categories !== []): ?>
            <fieldset class="filter-group">
                <legend>Loại cá</legend>
                <?php foreach ($categories as $category): ?>
                    <label class="check"><input type="checkbox" name="category[]" value="<?= (int) $category['id'] ?>"
                        <?= $filters['category'] === [] || in_array((int) $category['id'], $filters['category'], true) ? 'checked' : '' ?>> <?= esc($category['name']) ?></label>
                <?php endforeach ?>
            </fieldset>
        <?php endif ?>

        <fieldset class="filter-group">
            <legend>Khoảng giá</legend>
            <?php foreach (CatalogFilter::PRICE_RANGES as $key => $_): ?>
                <label class="check"><input type="radio" name="price" value="<?= esc($key, 'attr') ?>" <?= $filters['price'] === $key ? 'checked' : '' ?>> <?= esc($priceLabels[$key]) ?></label>
            <?php endforeach ?>
        </fieldset>

        <fieldset class="filter-group">
            <legend>Phân loại</legend>
            <?php foreach (CatalogFilter::UNITS as $unit): ?>
                <label class="check"><input type="checkbox" name="unit[]" value="<?= $unit ?>" <?= in_array($unit, $filters['unit'], true) ? 'checked' : '' ?>> <?= esc(sale_unit_label($unit)) ?></label>
            <?php endforeach ?>
        </fieldset>

        <button type="submit" class="btn btn-primary btn-block">Áp dụng bộ lọc</button>
    </form>

    <section class="results" aria-labelledby="result-count">
        <div class="result-toolbar">
            <p id="result-count" class="result-count" aria-live="polite"><?= esc($countText) ?></p>
            <label class="visually-hidden" for="f-sort">Sắp xếp</label>
            <select id="f-sort" class="sort-select" name="sort" form="catalog-filter">
                <?php foreach ($sortLabels as $value => $label): ?>
                    <option value="<?= $value ?>" <?= $filters['sort'] === $value ? 'selected' : '' ?>>Sắp xếp: <?= $label ?></option>
                <?php endforeach ?>
            </select>
        </div>

        <div id="catalog-status" class="notice<?= $items === [] ? ' is-empty' : '' ?>" role="status" aria-live="polite" <?= $items === [] ? '' : 'hidden' ?>>
            <?php if ($items === []): ?>
                <p class="notice-title">Không tìm thấy sản phẩm phù hợp.</p>
                <p>Thử bỏ bớt bộ lọc hoặc tìm bằng từ khóa khác.</p>
                <a class="btn btn-secondary js-clear-filters" href="<?= site_url('san-pham') ?>">Xóa bộ lọc</a>
            <?php endif ?>
        </div>

        <ul id="catalog-grid" class="product-grid">
            <?php foreach ($items as $item): ?>
                <?= view('catalog/_card', ['item' => $item]) ?>
            <?php endforeach ?>
        </ul>

        <nav id="catalog-pager" class="pager" aria-label="Phân trang">
            <?= view('catalog/_pager', ['pager' => $pager, 'filters' => $filters]) ?>
        </nav>

        <aside class="notice only-desktop">
            <p class="notice-title">AquaFish xác nhận nguồn trước khi bạn chuyển cọc</p>
            <p>Nguồn cá được kiểm tra theo địa chỉ giao hàng. Nếu cần gom từ nhiều trại, bạn vẫn theo dõi trên cùng một đơn.</p>
        </aside>
    </section>
</div>
<?= view('support/widget') ?>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= base_url('assets/js/catalog.js') ?>"></script>
<script src="<?= base_url('assets/js/support-chat.js') ?>"></script>
<?= $this->endSection() ?>
