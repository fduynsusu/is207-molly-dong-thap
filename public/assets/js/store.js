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

    // Add the selected SKU using the server-side cart service.
    $(document).on('click', '[data-cart-sku]', function () {
        var $button = $(this);
        var selector = $button.attr('data-cart-quantity');
        var quantity = selector ? $(selector).val() : 1;
        var data = {sku_code: $button.attr('data-cart-sku'), quantity: quantity};
        var $token = $('meta[name="csrf-hash"]');
        data[$('meta[name="csrf-name"]').attr('content')] = $token.attr('content');
        $button.prop('disabled', true);
        $.ajax({
            url: $('meta[name="cart-endpoint"]').attr('content'),
            method: 'POST',
            data: data,
            dataType: 'json'
        }).done(function (result) {
            $token.attr('content', result.csrf_hash);
            var count = Number(result.data.total_quantity) || 0;
            $('.js-cart-count').text(count > 99 ? '99+' : count).prop('hidden', count === 0);
            $('.js-cart-count-a11y').text(' (' + count + ' sản phẩm)');
            var redirect = $button.attr('data-cart-redirect');
            if (redirect) {
                window.location.assign(redirect);
                return;
            }
            window.AquaFish.toast('Đã thêm vào giỏ hàng.');
        }).fail(function (xhr) {
            var result = xhr.responseJSON || {};
            if (result.csrf_hash) $token.attr('content', result.csrf_hash);
            window.AquaFish.toast(result.message || 'Không thể thêm vào giỏ. Vui lòng thử lại.');
        }).always(function () {
            $button.prop('disabled', false);
        });
    });

    // Header search (desktop) and in-page search (mobile catalog) share one value.
    $(document).on('input', '.js-search-input', function () {
        $('.js-search-input').not(this).val($(this).val());
    });
}(jQuery));
