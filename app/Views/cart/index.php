<?php
$items = $summary['items'];
$pricing = $summary['pricing'];
$unavailable = $summary['unavailable_sku_ids'];

function formatCartMoney($amount)
{
    return number_format($amount, 0, ',', '.') . ' đ';
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Giỏ hàng - AquaFish</title>

    <link rel="stylesheet" href="<?= base_url('assets/css/app.css') ?>">
    <link rel="stylesheet" href="<?= base_url('assets/css/cart.css') ?>">
    <link rel="stylesheet" href="<?= base_url('assets/css/ui-polish.css') ?>">

    <script src="<?= base_url('assets/lib/jquery-3.7.1.min.js') ?>"></script>
    <link rel="stylesheet" href="<?= base_url('assets/css/commerce-refine.css') ?>">
    <link rel="stylesheet" href="<?= base_url('assets/css/experience-refine.css') ?>">
    <link rel="stylesheet" href="<?= base_url('assets/css/friendly-theme.css') ?>">
<link rel="stylesheet" href="<?= base_url('assets/css/final-conversion.css') ?>">
<link rel="stylesheet" href="<?= base_url('assets/css/landing-repair.css') ?>?v=3">
<link rel="stylesheet" href="<?= base_url('assets/css/shared-finish.css') ?>?v=1">
</head>

<body>

<?= view('cart/_header') ?>

<div class="cart-container">

    <p class="breadcrumb">
        <a href="<?= site_url('/') ?>">AquaFish</a> / Giỏ hàng của bạn
    </p>

    <h1>Giỏ hàng của bạn</h1>

    <p class="cart-description">
        <span id="total-items"><?= count($items) ?></span>
        dòng sản phẩm đang bán
        ·
        <span id="total-quantity">
            <?= $summary['total_quantity'] ?>
        </span>
        đơn vị bán
        · Không bắt buộc đăng nhập
    </p>

    <div class="cart-columns">

        <!-- Danh sách sản phẩm -->
        <div class="cart-panel">

            <div class="table-wrapper">

                <table class="cart-table">

                    <thead>
                        <tr>
                            <th>Sản phẩm / Quy cách</th>
                            <th>Đơn giá</th>
                            <th>Số lượng</th>
                            <th>Thành tiền</th>
                            <th></th>
                        </tr>
                    </thead>

                    <tbody id="cart-items">

                    <?php if (empty($items) && empty($unavailable)): ?>

                        <tr>
                            <td colspan="5" class="empty-cart">
                                Giỏ hàng của bạn đang trống.
                            </td>
                        </tr>

                    <?php endif; ?>

                    <?php foreach ($items as $item): ?>

                        <tr data-sku-id="<?= esc($item['id']) ?>">

                            <td>

                                <div class="product-info">

                                    <div class="product-thumbnail"
                                         data-image-url="<?= esc($item['image_url'] ?? '', 'attr') ?>">

                                        <span class="image-placeholder">
                                            Chưa có ảnh
                                        </span>

                                    </div>

                                    <div class="product-detail">

                                        <strong>
                                            <?= esc($item['product_name']) ?>
                                        </strong>

                                        <p class="product-unit">

                                            <?= esc($item['sku_code']) ?>

                                            <br>

                                            Quy cách:
                                            <?= esc($item['sale_unit']) ?>

                                        </p>

                                    </div>

                                </div>

                            </td>

                            <td>
                                <?= formatCartMoney($item['unit_price']) ?>
                            </td>

                            <td>

                                <div class="quantity-control">

                                    <button type="button"
                                            class="btn-minus"
                                            aria-label="Giảm số lượng">
                                        −
                                    </button>

                                    <input type="number"
                                           class="quantity"
                                           min="1"
                                           max="999"
                                           step="1"
                                           aria-label="Số lượng"
                                           value="<?= esc($item['quantity']) ?>">

                                    <button type="button"
                                            class="btn-plus"
                                            aria-label="Tăng số lượng">
                                        +
                                    </button>

                                </div>

                            </td>

                            <td>

                                <strong class="line-total">
                                    <?= formatCartMoney($item['line_total']) ?>
                                </strong>

                            </td>

                            <td>

                                <button type="button"
                                        class="btn-remove"
                                        title="Xóa sản phẩm"
                                        aria-label="Xóa sản phẩm">

                                    <svg width="18" height="18"
                                         viewBox="0 0 24 24"
                                         fill="none"
                                         stroke="currentColor"
                                         stroke-width="1.8"
                                         aria-hidden="true">

                                        <path d="M3 6h18"/>
                                        <path d="M9 6V3h6v3"/>
                                        <path d="M5 6l1 15h12l1-15"/>
                                        <path d="M10 10v7M14 10v7"/>

                                    </svg>

                                </button>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                    <?php foreach ($unavailable as $skuId): ?>

                        <tr data-sku-id="<?= esc($skuId) ?>">

                            <td colspan="4" class="cart-error">

                                Sản phẩm không còn được bán
                                (SKU: <?= esc($skuId) ?>).

                            </td>

                            <td>

                                <button type="button"
                                        class="btn-remove"
                                        aria-label="Xóa sản phẩm ngừng bán">

                                    Xóa

                                </button>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                    </tbody>

                </table>

            </div>

            <p id="cart-warning"
               class="cart-error"
               <?= empty($unavailable) ? 'hidden' : '' ?>>

                Một số sản phẩm không còn được bán.
                Vui lòng xóa chúng trước khi đặt hàng.

            </p>

            <div class="cart-actions">

                <a href="<?= site_url('/') ?>"
                   class="btn-secondary">

                    Tiếp tục mua sắm

                </a>

                <button type="button"
                        id="btn-clear"
                        class="btn-secondary"
                        <?= $summary['total_quantity'] === 0 ? 'hidden' : '' ?>>

                    Xóa giỏ hàng

                </button>

            </div>

            <p id="cart-message"
               role="status"
               aria-live="polite"></p>

        </div>

        <!-- Tổng tiền giỏ hàng -->
        <div class="cart-panel">

            <h2>Tóm tắt đơn hàng</h2>

            <div class="summary-row">

                <span>Tiền hàng</span>

                <span id="subtotal">
                    <?= formatCartMoney($pricing['subtotal']) ?>
                </span>

            </div>

            <div class="summary-row">

                <span>Giảm giá</span>

                <span id="discount">
                    <?= formatCartMoney($pricing['discount_amount']) ?>
                </span>

            </div>

            <p class="cart-description">

                Phí giao sẽ được xác định theo địa chỉ

            </p>

            <hr>

            <div class="summary-row total">

                <strong>Tạm tính</strong>

                <strong id="goods-total">
                    <?= formatCartMoney($pricing['goods_total']) ?>
                </strong>

            </div>

            <button type="button"
                    id="btn-checkout"
                    class="btn-primary"
                    disabled>

                Tiến hành đặt hàng →

            </button>

            <div class="cart-notice">

                <strong>Không bắt buộc đăng nhập</strong>

                <p>
                    Giá và phí sẽ được kiểm tra lại ở bước đặt hàng.
                    Chưa giữ hàng khi thêm giỏ.
                </p>

            </div>

        </div>

    </div>

</div>

<script>
    var cartUrl = <?= json_encode(site_url('api/cart')) ?>;
    var assetBaseUrl = <?= json_encode(base_url()) ?>;
    var checkoutUrl = <?= json_encode(site_url('thanh-toan')) ?>;
</script>

<script src="<?= base_url('assets/js/cart.js') ?>"></script>

<?= view('layouts/_footer') ?>
</body>
</html>
