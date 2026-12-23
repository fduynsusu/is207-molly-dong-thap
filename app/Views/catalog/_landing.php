
<div class="af-landing">

    <!-- HERO -->
    <section class="af-home-hero">

        <div class="af-home-hero-content">

            <span class="af-home-kicker">
                AquaFish · Trại cá Molly Đồng Tháp
            </span>

            <h1>
                Mang sắc màu thiên nhiên
                <span>vào không gian sống.</span>
            </h1>

            <p>
                Khám phá thế giới cá cảnh, cây thủy sinh
                và những sản phẩm chăm sóc hồ cá
                tại AquaFish.
            </p>

            <div class="af-home-actions">

                <a class="af-home-primary"
                   href="<?= site_url('san-pham') ?>">
                    Khám phá sản phẩm →
                </a>

                <a class="af-home-secondary"
                   href="#af-home-about">
                    Tìm hiểu AquaFish
                </a>

            </div>

        </div>

        <div class="af-home-hero-media">

            <img src="<?= base_url('assets/img/demo/guppy-full-red.jpg') ?>"
                 alt="Cá Guppy Full Red">

        </div>

    </section>

    <!-- BENEFITS -->
    <section class="af-home-benefits"
             aria-label="Mua hàng tại AquaFish">

        <div class="af-home-benefit">
            <span class="af-benefit-icon">✓</span>
            <div>
                <strong>Thông tin sản phẩm rõ ràng</strong>
                <p>Giá bán theo đúng phân loại.</p>
            </div>
        </div>

        <div class="af-home-benefit">
            <span class="af-benefit-icon">✓</span>
            <div>
                <strong>Xác nhận nguồn trước khi cọc</strong>
                <p>Kiểm tra khả năng đáp ứng đơn.</p>
            </div>
        </div>

        <div class="af-home-benefit">
            <span class="af-benefit-icon">✓</span>
            <div>
                <strong>Mua hàng linh hoạt</strong>
                <p>Không bắt buộc đăng ký tài khoản.</p>
            </div>
        </div>

    </section>

    <!-- CATEGORIES -->
    <?= view('catalog/_departments', [
        'categories' => $categories
    ]) ?>

    <!-- ABOUT -->
    <section class="af-home-about" id="af-home-about">

        <div class="af-home-about-media">

            <img src="<?= base_url('assets/img/demo/black-molly.jpg') ?>"
                 alt="Cá Molly đen">

        </div>

        <div class="af-home-about-content">

            <span class="af-home-kicker">
                Về AquaFish
            </span>

            <h2>
                Kết nối những dòng nước trong lành.
            </h2>

            <p>
                AquaFish là nền tảng thương mại điện tử
                cá cảnh của Trại cá Molly Đồng Tháp,
                kết nối danh mục sản phẩm và các trại
                cung ứng trên cùng một hệ thống.
            </p>

            <p>
                Từ cá cảnh nước ngọt đến cây thủy sinh
                và thiết bị chăm sóc hồ, AquaFish giúp
                bạn tìm kiếm và lựa chọn sản phẩm phù
                hợp với nhu cầu một cách thuận tiện.
            </p>

            <a class="af-home-primary"
               href="<?= site_url('san-pham') ?>">
                Khám phá cửa hàng →
            </a>

        </div>

    </section>

    <!-- PRODUCTS -->
    <?php if (!empty($items)): ?>

        <section class="af-home-products">

            <div class="af-home-section-heading">

                <div>
                    <span class="af-home-kicker">
                        Cửa hàng AquaFish
                    </span>

                    <h2>Gợi ý sản phẩm cho bạn</h2>

                    <p>
                        Khám phá những lựa chọn hiện có
                        trong danh mục sản phẩm.
                    </p>
                </div>

                <a class="af-home-secondary"
                   href="<?= site_url('san-pham') ?>">
                    Xem tất cả →
                </a>

            </div>

            <ul class="product-grid af-home-product-grid">

                <?php foreach (array_slice($items, 0, 4) as $item): ?>

                    <?= view('catalog/_card', [
                        'item' => $item
                    ]) ?>

                <?php endforeach ?>

            </ul>

        </section>

    <?php endif ?>

    <!-- HOW TO BUY -->
    <section class="af-home-process">

        <div class="af-home-centered-heading">

            <span class="af-home-kicker">
                Mua sắm cùng AquaFish
            </span>

            <h2>Đặt hàng chỉ với 3 bước</h2>

        </div>

        <div class="af-home-process-grid">

            <div class="af-home-step">
                <span>01</span>
                <h3>Chọn sản phẩm</h3>
                <p>
                    Chọn loại cá, quy cách hoặc phụ kiện
                    phù hợp rồi thêm vào giỏ hàng.
                </p>
            </div>

            <div class="af-home-step">
                <span>02</span>
                <h3>Gửi yêu cầu đặt hàng</h3>
                <p>
                    Cung cấp thông tin nhận hàng để
                    AquaFish kiểm tra nguồn cung.
                </p>
            </div>

            <div class="af-home-step">
                <span>03</span>
                <h3>Xác nhận và theo dõi</h3>
                <p>
                    Theo dõi trạng thái đơn và thực hiện
                    chuyển cọc sau khi được xác nhận.
                </p>
            </div>

        </div>

    </section>

    <!-- B2B -->
    <section class="af-home-b2b">

        <div>

            <h2>Đồng hành cùng khách mua sỉ</h2>

            <p>
                Đăng ký hồ sơ B2B để được xác minh
                điều kiện mua hàng theo chính sách giá sỉ
                của AquaFish.
            </p>

        </div>

        <a href="<?= site_url('b2b/register') ?>"
           class="af-home-white-btn">
            Đăng ký hồ sơ B2B →
        </a>

    </section>

</div>
