<?php
/**
 * MH02 · Chi tiết cá — Figma "MH02 · Chi tiết cá" / "MH02-B" and "MH02 · Mobile Detail".
 * Quantity stepper, variant options and gallery are enhanced by public/assets/js/product.js.
 */
$unitLower = mb_strtolower($item['sale_unit_label']);
$specLine  = $item['sale_unit'] === 'cap' ? '1 cặp = 2 con' : $unitLower;
$catLink   = site_url('san-pham') . '?category%5B%5D=' . $categoryId;
$soon      = 'Giỏ hàng và đặt hàng đang được hoàn thiện.';
?>
<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<nav class="breadcrumb only-desktop" aria-label="Đường dẫn">
    <a href="<?= site_url('/') ?>">AquaFish</a><span aria-hidden="true">/</span>
    <span aria-current="page"><?= esc($item['product_name']) ?></span>
</nav>
<h1 class="page-title"><?= esc($item['product_name']) ?></h1>
<p class="page-lead only-desktop">Cá nước ngọt&nbsp;&nbsp;/&nbsp;&nbsp;<a href="<?= esc($catLink, 'attr') ?>"><?= esc($item['category']) ?></a>&nbsp;&nbsp;/&nbsp;&nbsp;<span id="detail-sku"><?= esc($item['sku_code']) ?></span></p>

<div class="product-detail">
    <section class="detail-gallery" aria-label="Ảnh sản phẩm">
        <?php if ($images === []): ?>
            <div class="detail-photo img-placeholder" role="img" aria-label="Chưa có ảnh sản phẩm"></div>
        <?php else: ?>
            <img class="detail-photo" id="detail-photo" src="<?= esc($images[0], 'attr') ?>" alt="<?= esc($item['product_name'], 'attr') ?>">
            <?php if ($images !== []): ?>
                <ul class="detail-thumbs only-desktop">
                    <?php foreach ($images as $index => $image): ?>
                        <li><button type="button" class="detail-thumb" data-src="<?= esc($image, 'attr') ?>" aria-pressed="<?= $index === 0 ? 'true' : 'false' ?>">
                            <img src="<?= esc($image, 'attr') ?>" alt="<?= esc($item['product_name'] . ' – ảnh ' . ($index + 1), 'attr') ?>" loading="lazy">
                        </button></li>
                    <?php endforeach ?>
                </ul>
            <?php endif ?>
            <p class="caption only-desktop">Ảnh minh họa AI · Không cam kết giao đúng cá thể trong ảnh</p>
        <?php endif ?>
    </section>

    <section class="buy-panel" aria-label="Thông tin mua">
        <span class="badge only-desktop">Nước ngọt · Cá cảnh</span>
        <p class="buy-name only-desktop"><?= esc($item['product_name']) ?></p>
        <p class="buy-price" aria-live="polite"><?= esc($item['price_text']) ?> / <?= esc($unitLower) ?></p>
        <p class="buy-spec only-desktop">Quy cách bán: <?= esc($specLine) ?><?php if ($item['grade'] !== null && $item['grade'] !== ''): ?> · Loại <?= esc($item['grade']) ?><?php endif ?></p>
        <p class="buy-note only-desktop">Đơn vị bán được giữ nguyên trong giỏ, checkout và chi tiết đơn.</p>
        <p class="buy-note only-mobile"><span id="mobile-spec"><?= esc($specLine) ?></span><?= $images !== [] ? ' · Ảnh minh họa AI' : '' ?></p>

        <div class="field">
            <span class="field-label" id="variant-label">Phân loại</span>
            <div class="variant-options" role="group" aria-labelledby="variant-label">
                <?php foreach ($variants as $variant): ?>
                    <?php
                    $label = mb_strtolower(sale_unit_label($variant['sale_unit']));
                    $spec = $variant['sale_unit'] === 'cap' ? '1 cặp = 2 con' : $label;
                    $grade = (string) ($variant['grade'] ?? '');
                    ?>
                    <a class="variant-option js-variant"
                       href="<?= esc(site_url('san-pham/' . rawurlencode($variant['sku_code'])), 'attr') ?>"
                       data-sku="<?= esc($variant['sku_code'], 'attr') ?>"
                       data-price="<?= (int) round((float) $variant['unit_price']) ?>"
                       data-unit="<?= esc($label, 'attr') ?>"
                       data-spec="<?= esc($spec, 'attr') ?>"
                       data-grade="<?= esc($grade, 'attr') ?>"
                       aria-current="<?= $variant['sku_code'] === $item['sku_code'] ? 'true' : 'false' ?>">
                        <span>1 <?= esc($label) ?><?= $grade !== '' ? ' · Loại ' . esc($grade) : '' ?></span>
                        <small><?= esc(format_vnd($variant['unit_price'])) ?></small>
                    </a>
                <?php endforeach ?>
            </div>
        </div>

        <div class="field">
            <label class="field-label only-mobile" for="qty">Số lượng</label>
            <div class="qty" data-price="<?= (int) $item['unit_price'] ?>" data-unit="<?= esc($unitLower, 'attr') ?>">
                <button type="button" class="btn btn-secondary qty-btn" data-step="-1" aria-label="Giảm số lượng">−</button>
                <input id="qty" class="qty-input" type="number" inputmode="numeric" min="1" max="999" step="1" value="1" aria-label="Số lượng (<?= esc($unitLower, 'attr') ?>)">
                <button type="button" class="btn btn-secondary qty-btn" data-step="1" aria-label="Tăng số lượng">+</button>
            </div>
        </div>
        <p class="buy-total only-desktop" id="buy-total" aria-live="polite">1 <?= esc($unitLower) ?> × <?= esc($item['price_text']) ?> = <?= esc($item['price_text']) ?></p>

        <?php /* TODO(giỏ hàng / đặt hàng): wire to MH03 cart and MH04 checkout when those tasks land. */ ?>
        <button type="button" class="btn btn-coral btn-block" data-cart-sku="<?= esc($item['sku_code'], 'attr') ?>" data-cart-quantity="#qty">Thêm vào giỏ</button>
        <button type="button" class="btn btn-primary btn-block" data-cart-sku="<?= esc($item['sku_code'], 'attr') ?>" data-cart-quantity="#qty" data-cart-redirect="<?= esc(site_url('thanh-toan'), 'attr') ?>">Mua ngay</button>

        <div class="notice only-desktop">
            <p class="notice-title">Kiểm tra nguồn cung khi đặt hàng</p>
            <p>Trại được chọn theo địa chỉ và khả năng đáp ứng toàn đơn. Không cam kết từ tổng tồn nhiều trại.</p>
        </div>
        <div class="notice only-mobile">
            <p class="notice-title">Kiểm tra theo địa chỉ</p>
            <p>AquaFish kiểm tra nguồn theo địa chỉ giao hàng.</p>
        </div>
    </section>
</div>

<section class="detail-description only-desktop">
    <h2 class="section-title">Thông tin sản phẩm &amp; chăm sóc</h2>
    <p class="muted"><?= trim($description) !== '' ? nl2br(esc($description)) : 'Thông tin chăm sóc chi tiết đang được cập nhật.' ?></p>
    <p class="price-note">Giá đang hiển thị: B2C. Hồ sơ doanh nghiệp đã được xác minh mới nhận bảng giá B2B.</p>
</section>
<?= view('support/widget') ?>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= base_url('assets/js/product.js') ?>"></script>
<script src="<?= base_url('assets/js/support-chat.js') ?>"></script>
<?= $this->endSection() ?>
