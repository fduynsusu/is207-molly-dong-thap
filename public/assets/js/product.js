
/*
 * CODE-05: Chi tiết sản phẩm
 * CODE-08: Tích hợp giỏ hàng
 * CODE-11: Chuyển đến Checkout
 */

(function ($) {
    'use strict';

    var MIN = 1;
    var MAX = 999;

    // 1. Định dạng tiền VND
    function vnd(amount) {
        return amount.toLocaleString('vi-VN') + ' đ';
    }

    // 2. Xử lý số lượng và thành tiền
    var $qty = $('.qty');

    if ($qty.length) {
        var price = parseInt($qty.attr('data-price'), 10) || 0;
        var unit = $qty.attr('data-unit');
        var $input = $qty.find('input');
        var $total = $('#buy-total');

        var update = function () {
            var value = parseInt($input.val(), 10);

            if (isNaN(value)) {
                return;
            }

            value = Math.min(MAX, Math.max(MIN, value));

            $total.text(
                value + ' ' + unit + ' × ' +
                vnd(price) + ' = ' + vnd(value * price)
            );
        };

        // Tăng giảm số lượng
        $qty.on('click', '.qty-btn', function () {
            var value = parseInt($input.val(), 10) || MIN;
            var step = parseInt($(this).attr('data-step'), 10);

            $input.val(
                Math.min(MAX, Math.max(MIN, value + step))
            );

            update();
        });

        // Nhập số lượng trực tiếp
        $input.on('input', update).on('blur', function () {
            var value = parseInt($input.val(), 10);

            $input.val(
                isNaN(value)
                    ? MIN
                    : Math.min(MAX, Math.max(MIN, value))
            );

            update();
        });

        update();
    }

    // 3. Thay đổi quy cách sản phẩm
    $('.js-variant').on('change', function () {
        window.location.href = $(this).val();
    });

    // 4. Thay đổi ảnh sản phẩm
    $('.detail-thumbs').on('click', '.detail-thumb', function () {
        $('#detail-photo').attr(
            'src',
            $(this).attr('data-src')
        );

        $('.detail-thumb').attr('aria-pressed', 'false');
        $(this).attr('aria-pressed', 'true');
    });

    // 5. Cấu hình giỏ hàng
    var $purchase = $('#purchase-config');
    var $buttons = $('#btn-add-cart, #btn-buy-now');

    var csrfName = '';
    var csrfHash = '';
    var isBusy = false;

    // 6. Cập nhật CSRF token
    function updateCsrf(result) {
        if (result && result.csrf_name && result.csrf_hash) {
            csrfName = result.csrf_name;
            csrfHash = result.csrf_hash;
        }
    }

    // 7. Khóa nút khi đang gửi request
    function setBusy(value) {
        isBusy = value;
        $buttons.prop('disabled', value);
    }

    // 8. Cập nhật số lượng giỏ hàng trên Header
    function updateCartCount(count) {
        $('.header-cart span').text('Giỏ hàng  ' + count);

        $('.mobile-action').filter(function () {
            return $(this).text().trim().indexOf('Giỏ ·') === 0;
        }).text('Giỏ · ' + count);
    }

    // 9. Thêm sản phẩm vào giỏ hàng
    function addToCart(buyNow) {

        if (isBusy) {
            return;
        }

        var skuId = Number($purchase.attr('data-sku-id'));
        var quantity = Number($('#qty').val());

        // Kiểm tra SKU
        if (!Number.isInteger(skuId) || skuId < 1) {
            AquaFish.toast('Sản phẩm không hợp lệ.');
            return;
        }

        // Kiểm tra số lượng
        if (!Number.isInteger(quantity) ||
            quantity < MIN || quantity > MAX) {

            AquaFish.toast('Số lượng phải từ 1 đến 999.');
            return;
        }

        setBusy(true);

        // Lấy CSRF token từ Cart API
        $.get(
            $purchase.attr('data-cart-url'),
            function (result) {

                updateCsrf(result);

                if (!result.success || !csrfName || !csrfHash) {
                    AquaFish.toast('Không thể xác thực yêu cầu.');
                    setBusy(false);
                    return;
                }

                var data = {
                    sku_id: skuId,
                    quantity: quantity
                };

                data[csrfName] = csrfHash;

                // Gửi yêu cầu thêm sản phẩm
                $.post(
                    $purchase.attr('data-add-url'),
                    data,
                    function (result) {

                        updateCsrf(result);

                        if (!result.success) {
                            AquaFish.toast(
                                result.message ||
                                'Không thể thêm sản phẩm.'
                            );
                            return;
                        }

                        // Cập nhật Header
                        updateCartCount(
                            result.data.total_quantity
                        );

                        // Mua ngay
                        if (buyNow) {

                            if (!result.data.can_checkout) {
                                AquaFish.toast(
                                    'Giỏ hàng chưa đủ điều kiện thanh toán.'
                                );
                                return;
                            }

                            window.location.href =
                                $purchase.attr('data-checkout-url');

                        } else {

                            AquaFish.toast(
                                'Đã thêm sản phẩm vào giỏ hàng.'
                            );
                        }

                    },
                    'json'

                ).fail(function (xhr) {

                    var result = xhr.responseJSON || {};

                    updateCsrf(result);

                    AquaFish.toast(
                        result.message ||
                        'Không thể thêm sản phẩm vào giỏ.'
                    );

                }).always(function () {
                    setBusy(false);
                });

            },
            'json'

        ).fail(function () {

            AquaFish.toast('Không thể kết nối giỏ hàng.');
            setBusy(false);

        });
    }

    // 10. Sự kiện Thêm vào giỏ
    $('#btn-add-cart').on('click', function () {
        addToCart(false);
    });

    // 11. Sự kiện Mua ngay
    $('#btn-buy-now').on('click', function () {
        addToCart(true);
    });

}(jQuery));
