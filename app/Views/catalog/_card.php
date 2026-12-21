<?php /** @var array $item catalog_item() — Figma "Product Card"; markup mirrors card() in public/assets/js/catalog.js */ ?>
<li class="product-card">
    <a class="card-media" href="<?= esc($item['url'], 'attr') ?>" tabindex="-1" aria-hidden="true">
        <?php if ($item['image_url'] !== null): ?>
            <img src="<?= esc($item['image_url'], 'attr') ?>" alt="" loading="lazy">
        <?php else: ?>
            <span class="img-placeholder"></span>
        <?php endif ?>
    </a>
    <div class="card-body">
        <h3 class="card-title"><a href="<?= esc($item['url'], 'attr') ?>"><?= esc($item['product_name']) ?></a></h3>
        <?php if ($item['variant_count'] > 1): ?>
            <p class="card-spec"><?= $item['variant_count'] ?> quy cách</p>
            <p class="card-price"><?= esc($item['price_range']) ?></p>
            <a class="btn btn-coral btn-block" href="<?= esc($item['url'], 'attr') ?>">Chọn quy cách</a>
        <?php else: ?>
            <p class="card-spec">Quy cách: <?= esc($item['sale_unit_spec']) ?></p>
            <p class="card-price"><?= esc($item['price_text']) ?> / <?= esc(mb_strtolower($item['sale_unit_label'])) ?></p>
            <button type="button" class="btn btn-coral btn-block" data-soon="Giỏ hàng đang được hoàn thiện, bạn xem chi tiết sản phẩm trước nhé.">+ Thêm vào giỏ<span class="visually-hidden"> <?= esc($item['product_name']) ?> (<?= esc(mb_strtolower($item['sale_unit_label'])) ?>)</span></button>
        <?php endif ?>
    </div>
</li>
