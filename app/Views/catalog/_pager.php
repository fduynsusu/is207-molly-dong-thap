<?php
/**
 * Figma MH01 pagination (desktop: ‹ 1 2 › squares; mobile: "Trang x / y").
 * Always rendered, like the design, even with a single page.
 *
 * @var array $pager   {page, per_page, total, total_pages}
 * @var array $filters normalised filters (CatalogFilter)
 * Markup mirrors renderPager() in public/assets/js/catalog.js.
 */
use App\Libraries\CatalogFilter;

$page = $pager['page'];
$last = $pager['total_pages'];
$link = static fn (int $target): string => site_url('san-pham') . (($q = CatalogFilter::queryString($filters, ['page' => $target])) !== '' ? '?' . $q : '');
?>
<ul class="pager-list">
    <li class="pager-prev"><?php if ($page > 1): ?><a class="pager-btn" href="<?= esc($link($page - 1), 'attr') ?>" data-page="<?= $page - 1 ?>" rel="prev" aria-label="Trang trước">‹</a><?php else: ?><span class="pager-btn is-disabled" aria-hidden="true">‹</span><?php endif ?></li>
    <?php for ($i = max(1, $page - 2); $i <= min($last, $page + 2); $i++): ?>
        <li class="pager-num"><?php if ($i === $page): ?><span class="pager-btn" aria-current="page"><?= $i ?></span><?php else: ?><a class="pager-btn" href="<?= esc($link($i), 'attr') ?>" data-page="<?= $i ?>" aria-label="Trang <?= $i ?>"><?= $i ?></a><?php endif ?></li>
    <?php endfor ?>
    <li class="pager-summary" aria-hidden="true"><span class="pager-btn">Trang <?= $page ?> / <?= $last ?></span></li>
    <li class="pager-next"><?php if ($page < $last): ?><a class="pager-btn" href="<?= esc($link($page + 1), 'attr') ?>" data-page="<?= $page + 1 ?>" rel="next" aria-label="Trang sau">›</a><?php else: ?><span class="pager-btn is-disabled" aria-hidden="true">›</span><?php endif ?></li>
</ul>
