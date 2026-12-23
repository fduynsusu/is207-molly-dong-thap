<?php

$profiles = [

    'all' => [
        'name' => 'Tất cả sản phẩm',
        'page' => 'Khám phá sản phẩm',
        'badge' => 'AQUAFISH · THẾ GIỚI THỦY SINH',
        'title' => 'Mọi điều bạn cần cho hồ cá',
        'lead' => 'Khám phá cá cảnh, cây thủy sinh, thiết bị và phụ kiện.',
        'sub' => 'Tạo nên không gian thủy sinh theo phong cách của bạn.',
        'image' => 'assets/img/demo/guppy-full-red.jpg',
        'background' => '#F0EEE3',
        'accent' => '#0F766E'
    ],

    'fish' => [
        'name' => 'Cá cảnh',
        'page' => 'Khám phá cá cảnh',
        'badge' => 'AQUAFISH · CÁ CẢNH',
        'title' => 'Sắc màu sống động cho hồ cá của bạn.',
        'lead' => 'Khám phá các dòng cá cảnh nước ngọt theo phân loại và mức giá.',
        'sub' => 'Guppy, Molly và Endler · Giá rõ theo quy cách.',
        'image' => 'assets/img/demo/guppy-full-red.jpg',
        'background' => '#F0EEE3',
        'accent' => '#0F766E'
    ],

    'plants' => [
        'name' => 'Cây thủy sinh',
        'page' => 'Khám phá cây thủy sinh',
        'badge' => 'AQUAFISH · CÂY THỦY SINH',
        'title' => 'Mang sắc xanh vào thế giới dưới nước.',
        'lead' => 'Khám phá cây thủy sinh và rêu trang trí phù hợp cho hồ của bạn.',
        'sub' => 'Tạo điểm nhấn xanh tự nhiên cho không gian thủy sinh.',
        'image' => 'assets/demo-products/af26-plt-01.jpg',
        'background' => '#E6EFE0',
        'accent' => '#487340'
    ],

    'equipment' => [
        'name' => 'Thiết bị & Hồ cá',
        'page' => 'Thiết bị & Hồ cá',
        'badge' => 'AQUAFISH · THIẾT BỊ & HỒ CÁ',
        'title' => 'Kiến tạo môi trường sống cho hồ cá.',
        'lead' => 'Lựa chọn hồ kính, thiết bị lọc và hệ thống chiếu sáng.',
        'sub' => 'Trang bị những thiết bị phù hợp cho hồ cá của bạn.',
        'image' => 'assets/img/category-banners/equipment.jpg',
        'background' => '#E5EFF2',
        'accent' => '#28667B'
    ],

    'accessories' => [
        'name' => 'Phụ kiện & Thức ăn',
        'page' => 'Phụ kiện & Thức ăn',
        'badge' => 'AQUAFISH · PHỤ KIỆN & THỨC ĂN',
        'title' => 'Chăm sóc hồ cá từ những điều nhỏ nhất.',
        'lead' => 'Khám phá thức ăn, dụng cụ chăm sóc và phụ kiện trang trí.',
        'sub' => 'Những lựa chọn thiết thực cho việc chăm sóc hồ mỗi ngày.',
        'image' => 'assets/img/category-banners/accessories.jpg',
        'background' => '#F5EADF',
        'accent' => '#A16A37'
    ]

];


/* Liên kết ID danh mục thật với nhóm giao diện */

$categoryMap = [];

foreach (($categories ?? []) as $category) {

    $name = $category['name'];
    $id = (string) $category['id'];

    $categoryMap[$id] = match ($name) {

        'Guppy', 'Molly', 'Endler' => 'fish',

        'Cây thủy sinh' => 'plants',

        'Thiết bị & Hồ cá' => 'equipment',

        'Phụ kiện & Thức ăn' => 'accessories',

        default => 'all'
    };
}


/* Xác định danh mục đang được chọn */

$selected = $filters['category'] ?? [];

$groups = [];

foreach ($selected as $id) {
    $groups[] = $categoryMap[(string) $id] ?? 'all';
}

$groups = array_values(array_unique($groups));

$activeKey = count($groups) === 1
    ? $groups[0]
    : 'all';

foreach ($profiles as &$profile) {
    $profile['image'] = base_url($profile['image']);
}

unset($profile);

$active = $profiles[$activeKey] ?? $profiles['all'];

?>

<nav class="breadcrumb only-desktop"
     aria-label="Đường dẫn">

    <a href="<?= site_url('/') ?>">AquaFish</a>

    <span aria-hidden="true">/</span>

    <span id="af-category-breadcrumb"
          aria-current="page">
        <?= esc($active['name']) ?>
    </span>

</nav>

<h1 class="page-title" id="af-category-title">
    <?= esc($active['page']) ?>
</h1>

<p class="page-lead only-desktop"
   id="af-category-lead">

    <?= esc($active['lead']) ?>

</p>

<section class="catalog-hero only-desktop"
         id="af-category-hero"
         aria-label="Giới thiệu danh mục"
         style="
            --category-bg: <?= esc($active['background'], 'attr') ?>;
            --category-accent: <?= esc($active['accent'], 'attr') ?>;
         ">

    <div class="catalog-hero-copy">

        <span class="badge" id="af-category-badge">
            <?= esc($active['badge']) ?>
        </span>

        <p class="catalog-hero-title"
           id="af-category-headline">

            <?= esc($active['title']) ?>

        </p>

        <p class="catalog-hero-sub"
           id="af-category-sub">

            <?= esc($active['sub']) ?>

        </p>

    </div>

    <img class="catalog-hero-photo"
         id="af-category-photo"
         src="<?= esc($active['image'], 'attr') ?>"
         alt="<?= esc($active['name'], 'attr') ?>">

</section>


<style>

#af-category-hero {
    background: var(--category-bg) !important;
    border-radius: 26px !important;
    transition: background .25s ease;
}

#af-category-hero .badge {
    background: rgba(255, 255, 255, .65) !important;
    color: var(--category-accent) !important;
}

#af-category-hero .catalog-hero-title {
    color: #073b4c !important;
    font-size: clamp(30px, 3.4vw, 48px) !important;
    font-weight: 900;
    line-height: 1.15;
    letter-spacing: -1.4px;
}

#af-category-hero .catalog-hero-photo {
    border-radius: 20px !important;
    width: 100%;
    object-fit: cover;
    object-position: center;
}

.main-nav .nav-link.af-category-active {
    background: #e3f2ed !important;
    color: #0f766e !important;
    border-radius: 50px;
    font-weight: 800;
}

</style>


<script>

document.addEventListener('DOMContentLoaded', function () {

    const profiles = <?= json_encode(
        $profiles,
        JSON_UNESCAPED_UNICODE |
        JSON_HEX_TAG |
        JSON_HEX_AMP |
        JSON_HEX_APOS |
        JSON_HEX_QUOT
    ) ?>;

    const categoryMap = <?= json_encode(
        $categoryMap,
        JSON_HEX_TAG |
        JSON_HEX_AMP |
        JSON_HEX_APOS |
        JSON_HEX_QUOT
    ) ?>;

    const apiUrl = <?= json_encode(
        site_url('api/catalog'),
        JSON_HEX_TAG |
        JSON_HEX_AMP |
        JSON_HEX_APOS |
        JSON_HEX_QUOT
    ) ?>;

    function updateCategory(selectedIds) {

        const groups = [...new Set(

            selectedIds.map(function (id) {

                return categoryMap[id] || 'all';

            })

        )];

        const key = groups.length === 1
            ? groups[0]
            : 'all';

        const profile = profiles[key] || profiles.all;

        document.getElementById(
            'af-category-breadcrumb'
        ).textContent = profile.name;

        document.getElementById(
            'af-category-title'
        ).textContent = profile.page;

        document.getElementById(
            'af-category-lead'
        ).textContent = profile.lead;

        document.getElementById(
            'af-category-badge'
        ).textContent = profile.badge;

        document.getElementById(
            'af-category-headline'
        ).textContent = profile.title;

        document.getElementById(
            'af-category-sub'
        ).textContent = profile.sub;

        const image = document.getElementById(
            'af-category-photo'
        );

        image.src = profile.image;
        image.alt = profile.name;

        const hero = document.getElementById(
            'af-category-hero'
        );

        hero.style.setProperty(
            '--category-bg',
            profile.background
        );

        hero.style.setProperty(
            '--category-accent',
            profile.accent
        );

        document.title = profile.page + ' · AquaFish';

        document.querySelectorAll(
            '.main-nav .nav-link'
        ).forEach(function (link) {

            const active =
                key !== 'all' &&
                link.textContent.trim() === profile.name;

            link.classList.toggle(
                'af-category-active',
                active
            );

        });
    }


    /* Cập nhật khi truy cập từ menu */

    const params = new URLSearchParams(
        window.location.search
    );

    updateCategory(
        params.getAll('category[]')
    );


    /* Cập nhật khi API lọc sản phẩm thành công */

    if (window.jQuery) {

        jQuery(document).ajaxSuccess(
            function (event, xhr, settings) {

                const request = new URL(
                    settings.url,
                    window.location.href
                );

                const endpoint = new URL(
                    apiUrl,
                    window.location.href
                );

                if (
                    request.origin !== endpoint.origin ||
                    request.pathname !== endpoint.pathname
                ) {
                    return;
                }

                updateCategory(
                    request.searchParams.getAll('category[]')
                );

            }
        );
    }

});

</script>