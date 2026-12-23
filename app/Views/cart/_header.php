<header class="af-cart-header">
    <div class="af-cart-header-inner">
        <a class="af-cart-brand" href="<?= site_url('/') ?>">
            <img src="<?= base_url('assets/img/aquafish-logo.png') ?>" alt="">
            <span>AquaFish</span>
        </a>

        <a class="af-cart-back" href="<?= site_url('san-pham') ?>">
            Tiếp tục mua sắm →
        </a>
    </div>
</header>

<nav class="af-cart-progress" aria-label="Tiến trình đặt hàng">
    <ol>
        <li class="is-active" aria-current="step">
            <span>1</span>
            <strong>Giỏ hàng</strong>
        </li>

        <li>
            <span>2</span>
            <strong>Thông tin giao hàng</strong>
        </li>

        <li>
            <span>3</span>
            <strong>Chờ xác nhận</strong>
        </li>
    </ol>
</nav>