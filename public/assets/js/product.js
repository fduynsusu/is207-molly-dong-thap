/*
 * CODE-05 · MH02 detail page: quantity stepper, live variant selection, gallery thumbnails.
 * The selected SKU is available to the cart integration when CODE-08 lands.
 */
(function ($) {
    'use strict';

    var MIN = 1;
    var MAX = 999;

    function vnd(amount) {
        return amount.toLocaleString('vi-VN') + ' đ';
    }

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
            $total.text(value + ' ' + unit + ' × ' + vnd(price) + ' = ' + vnd(value * price));
        };

        $qty.on('click', '.qty-btn', function () {
            var value = parseInt($input.val(), 10) || MIN;
            $input.val(Math.min(MAX, Math.max(MIN, value + parseInt($(this).attr('data-step'), 10))));
            update();
        });
        $input.on('input', update).on('blur', function () {
            var value = parseInt($input.val(), 10);
            $input.val(isNaN(value) ? MIN : Math.min(MAX, Math.max(MIN, value)));
            update();
        });
        // Every option has a real detail URL for browsers without JavaScript.
        $('.js-variant').on('click', function (event) {
            if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) {
                return;
            }
            event.preventDefault();
            var $variant = $(this);
            price = Number($variant.attr('data-price'));
            unit = $variant.attr('data-unit');
            var sku = $variant.attr('data-sku');
            var spec = $variant.attr('data-spec');
            var grade = $variant.attr('data-grade');

            $('.js-variant').attr('aria-current', 'false');
            $variant.attr('aria-current', 'true');
            $('.buy-price').text(vnd(price) + ' / ' + unit);
            $('.buy-spec').text('Quy cách bán: ' + spec + (grade ? ' · Loại ' + grade : ''));
            $('#mobile-spec').text(spec);
            $('#detail-sku').text(sku);
            $qty.attr({'data-price': price, 'data-unit': unit});
            $input.attr('aria-label', 'Số lượng (' + unit + ')');
            $('.buy-panel [data-cart-sku]').attr('data-cart-sku', sku);
            update();
            if (window.history && window.history.replaceState) {
                window.history.replaceState(null, '', $variant.attr('href'));
            }
        });
        update();
    }

    $('.detail-thumbs').on('click', '.detail-thumb', function () {
        $('#detail-photo').attr('src', $(this).attr('data-src'));
        $('.detail-thumb').attr('aria-pressed', 'false');
        $(this).attr('aria-pressed', 'true');
    });
}(jQuery));
