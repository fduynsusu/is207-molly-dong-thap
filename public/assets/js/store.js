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
}(jQuery));
