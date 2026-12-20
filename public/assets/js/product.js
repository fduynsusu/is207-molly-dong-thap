/*
 * CODE-05 · MH02 detail page: quantity stepper with live total, variant select, gallery thumbnails.
 * Display only — prices and quantities are re-validated on the server when the cart task lands.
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
        update();
    }

    // "Quy cách" select: each option is the URL of that SKU's detail page.
    $('.js-variant').on('change', function () {
        window.location.href = $(this).val();
    });

    $('.detail-thumbs').on('click', '.detail-thumb', function () {
        $('#detail-photo').attr('src', $(this).attr('data-src'));
        $('.detail-thumb').attr('aria-pressed', 'false');
        $(this).attr('aria-pressed', 'true');
    });
}(jQuery));
