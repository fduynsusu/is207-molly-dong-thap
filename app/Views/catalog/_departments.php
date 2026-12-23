
<?php
$departmentImages = [
    'Cá cảnh' => 'assets/img/demo/guppy-full-red.jpg',
    'Cây thủy sinh' => 'assets/demo-products/af26-plt-01.jpg',
    'Thiết bị & Hồ cá' => 'assets/demo-products/af26-eqp-01.jpg',
    'Phụ kiện & Thức ăn' => 'assets/demo-products/af26-acc-01.jpg',
];

$departments = [];

foreach (store_menu($categories ?? []) as $entry) {
    if (
        isset($departmentImages[$entry['label']])
        && $entry['href'] !== null
    ) {
        $departments[] = $entry;
    }
}
?>

<?php if ($departments !== []): ?>

<section class="aquafish-departments"
         aria-labelledby="aquafish-departments-title">

    <h2 id="aquafish-departments-title">
        Khám phá theo danh mục
    </h2>

    <div class="aquafish-departments-grid">

        <?php foreach ($departments as $entry): ?>

            <a class="aquafish-department"
               href="<?= esc($entry['href'], 'attr') ?>">

                <img
                    src="<?= esc(base_url($departmentImages[$entry['label']]), 'attr') ?>"
                    alt=""
                    loading="lazy"
                >

                <strong><?= esc($entry['label']) ?></strong>

            </a>

        <?php endforeach ?>

    </div>

</section>

<?php endif ?>
