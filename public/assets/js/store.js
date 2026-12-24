/*
 * CODE-05 · shared store behaviour: toast for placeholders ([data-soon]) and search-box sync.
 */
(function ($) {
    'use strict';

    var $toast = $('#toast');
    var timer = null;

    window.AquaFish = window.AquaFish || {};
    window.AquaFish.toast = function (message) {
        clearTimeout(timer);
        $toast.text(message).prop('hidden', false).addClass('is-visible');
        timer = setTimeout(function () {
            $toast.removeClass('is-visible').prop('hidden', true);
        }, 2600);
    };

    // Placeholders for pages/features delivered by later tasks (menu, account, cart, B2B…).
    $(document).on('click', '[data-soon]', function (event) {
        event.preventDefault();
        window.AquaFish.toast($(this).attr('data-soon'));
    });

    // Header search (desktop) and in-page search (mobile catalog) share one value.
    $(document).on('input', '.js-search-input', function () {
        $('.js-search-input').not(this).val($(this).val());
    });

    // Wire [data-cart-sku] buttons ("Thêm vào giỏ" / "Mua ngay") to /api/cart/add.
    $(document).on('click', '[data-cart-sku]', function (event) {
        event.preventDefault();
        var $btn = $(this);
        if ($btn.prop('disabled')) {
            return;
        }
        var skuCode = $btn.attr('data-cart-sku');
        var qtySel = $btn.attr('data-cart-quantity');
        var qty = qtySel ? (parseInt($(qtySel).val(), 10) || 1) : 1;
        var redirectUrl = $btn.attr('data-cart-redirect') || '';

        $btn.prop('disabled', true);
        $.getJSON('/api/cart').done(function (info) {
            var payload = { sku_code: skuCode, quantity: qty };
            if (info && info.csrf_name && info.csrf_hash) {
                payload[info.csrf_name] = info.csrf_hash;
            }
            $.ajax({
                url: '/api/cart/add',
                method: 'POST',
                dataType: 'json',
                data: payload
            }).done(function (res) {
                var count = (res && res.data && typeof res.data.total_quantity !== 'undefined')
                    ? res.data.total_quantity
                    : ((res && typeof res.total_quantity !== 'undefined') ? res.total_quantity : null);
                if (count !== null) {
                    $('.header-cart span').text('Giỏ hàng\u00A0\u00A0' + count);
                    $('.mobile-actions .mobile-action:last').text('Giỏ · ' + count);
                }
                if (redirectUrl) {
                    window.location.href = redirectUrl;
                    return;
                }
                window.AquaFish.toast('Đã thêm vào giỏ hàng.');
            }).fail(function (xhr) {
                var msg = (xhr.responseJSON && xhr.responseJSON.message)
                    ? xhr.responseJSON.message
                    : 'Không thể thêm vào giỏ hàng. Vui lòng thử lại.';
                window.AquaFish.toast(msg);
            }).always(function () {
                $btn.prop('disabled', false);
            });
        }).fail(function () {
            $btn.prop('disabled', false);
            window.AquaFish.toast('Không thể kết nối giỏ hàng. Vui lòng thử lại.');
        });
    });
}(jQuery));
