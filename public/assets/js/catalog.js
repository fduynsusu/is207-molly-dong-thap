/*
 * CODE-05 · MH01 Ajax catalog: search (header box), filters, sort and pagination via GET /api/catalog.
 * The first page is rendered on the server, so the page still works without JavaScript.
 * All API text is inserted with .text()/.attr() (never .html()) to avoid XSS.
 */
(function ($) {
    'use strict';

    var $form = $('#catalog-filter');
    if (!$form.length) {
        return;
    }

    var api = $form.data('api');
    var listUrl = $form.attr('action');
    var $grid = $('#catalog-grid');
    var $status = $('#catalog-status');
    var $count = $('#result-count');
    var $pager = $('#catalog-pager');
    var $results = $('.results');
    var $headerForm = $('.header-search');
    var $searchInputs = $('.js-search-input');
    var $q = $form.find('input[name=q]');
    var $toggle = $('.filter-toggle');
    var mobile = window.matchMedia('(max-width: 959px)');
    var $categoryBoxes = $form.find('input[name="category[]"]');
    var xhr = null;
    var debounceTimer = null;
    var lastParams = currentParams(1);

    /** Form → API params. List fields ("category[]") become arrays so $.param() sends category[]=1&category[]=2. */
    function currentParams(page) {
        var params = {};
        $.each($form.serializeArray(), function (_, field) {
            var value = $.trim(field.value);
            if (value === '') {
                return;
            }
            if (/\[\]$/.test(field.name)) {
                var key = field.name.slice(0, -2);
                (params[key] = params[key] || []).push(value);
            } else {
                params[field.name] = value;
            }
        });
        if (params.sort === 'featured') {
            delete params.sort;
        }
        // All "Loại cá" boxes ticked (the default) or none ticked = no category filter.
        if (params.category && params.category.length === $categoryBoxes.length) {
            delete params.category;
        }
        if (page > 1) {
            params.page = page;
        }
        return params;
    }

    function setLoading(loading) {
        $results.attr('aria-busy', loading ? 'true' : 'false');
        $grid.toggleClass('is-loading', loading);
        $form.find('button[type=submit]').prop('disabled', loading);
        if (loading) {
            $status.removeClass('is-empty is-error').addClass('is-loading').empty()
                .append($('<span class="spinner" aria-hidden="true"></span>'), $('<p>').text('Đang tải sản phẩm…'))
                .prop('hidden', false);
        }
    }

    function showEmpty() {
        $status.removeClass('is-loading is-error').addClass('is-empty').empty()
            .append($('<p class="notice-title">').text('Không tìm thấy sản phẩm phù hợp.'),
                $('<p>').text('Thử bỏ bớt bộ lọc hoặc tìm bằng từ khóa khác.'),
                $('<a class="btn btn-secondary js-clear-filters">').attr('href', listUrl).text('Xóa bộ lọc'))
            .prop('hidden', false);
    }

    function showError(message) {
        $status.removeClass('is-loading is-empty').addClass('is-error').empty()
            .append($('<p class="notice-title">').text(message || 'Không tải được danh sách sản phẩm. Vui lòng thử lại.'),
                $('<button type="button" class="btn btn-primary js-retry">').text('Thử lại'))
            .prop('hidden', false);
    }

    function hideStatus() {
        $status.removeClass('is-loading is-empty is-error').empty().prop('hidden', true);
    }

    /** Mirrors app/Views/catalog/_card.php. */
    function card(item) {
        var unit = item.sale_unit_label.toLowerCase();
        var $media = $('<a class="card-media" tabindex="-1" aria-hidden="true">').attr('href', item.url);
        if (item.image_url) {
            $media.append($('<img loading="lazy" alt="">').attr('src', item.image_url));
        } else {
            $media.append($('<span class="img-placeholder">'));
        }

        var $body = $('<div class="card-body">').append(
            $('<h3 class="card-title">').append($('<a>').attr('href', item.url).text(item.product_name)),
            $('<p class="card-spec">').text(item.variant_count > 1 ? item.variant_count + ' quy cách' : 'Quy cách: ' + item.sale_unit_spec),
            $('<p class="card-price">').text(item.variant_count > 1 ? item.price_range : item.price_text + ' / ' + unit),
            item.variant_count > 1
                ? $('<a class="btn btn-coral btn-block">').attr('href', item.url).text('Chọn quy cách')
                : $('<button type="button" class="btn btn-coral btn-block">')
                .attr('data-soon', 'Giỏ hàng đang được hoàn thiện, bạn xem chi tiết sản phẩm trước nhé.')
                .text('+ Thêm vào giỏ')
                .append($('<span class="visually-hidden">').text(' ' + item.product_name + ' (' + unit + ')'))
        );

        return $('<li class="product-card">').append($media, $body);
    }

    function pageLink(page, label, ariaLabel, rel) {
        var params = $.extend({}, lastParams);
        delete params.page;
        if (page > 1) {
            params.page = page;
        }
        var query = $.param(params);
        var $a = $('<a class="pager-btn">').attr({ href: listUrl + (query ? '?' + query : ''), 'data-page': page, 'aria-label': ariaLabel }).text(label);
        if (rel) {
            $a.attr('rel', rel);
        }
        return $a;
    }

    /** Mirrors app/Views/catalog/_pager.php (always rendered, like the design). */
    function renderPager(pager) {
        var page = pager.page;
        var last = pager.total_pages;
        var $list = $('<ul class="pager-list">');
        var disabled = function (label) {
            return $('<span class="pager-btn is-disabled" aria-hidden="true">').text(label);
        };

        $list.append($('<li class="pager-prev">').append(page > 1 ? pageLink(page - 1, '‹', 'Trang trước', 'prev') : disabled('‹')));
        for (var i = Math.max(1, page - 2); i <= Math.min(last, page + 2); i++) {
            $list.append($('<li class="pager-num">').append(i === page ? $('<span class="pager-btn" aria-current="page">').text(i) : pageLink(i, String(i), 'Trang ' + i)));
        }
        $list.append($('<li class="pager-summary" aria-hidden="true">').append($('<span class="pager-btn">').text('Trang ' + page + ' / ' + last)));
        $list.append($('<li class="pager-next">').append(page < last ? pageLink(page + 1, '›', 'Trang sau', 'next') : disabled('›')));
        $pager.empty().append($list);
    }

    function render(data) {
        $grid.empty();
        $.each(data.items, function (_, item) {
            $grid.append(card(item));
        });
        $count.text(data.pager.total + ' sản phẩm' + (lastParams.q ? ' cho “' + lastParams.q + '”' : ''));
        renderPager(data.pager);
        if (data.items.length === 0) {
            showEmpty();
        } else {
            hideStatus();
        }
    }

    function load(params) {
        lastParams = params;
        if (xhr) {
            xhr.abort();
        }
        setLoading(true);

        xhr = $.ajax({ url: api, data: params, dataType: 'json', timeout: 10000 })
            .done(function (data) {
                if (data.pager.page > 1) {
                    lastParams.page = data.pager.page;
                } else {
                    delete lastParams.page;
                }
                render(data);
                var query = $.param(lastParams);
                if (window.history && history.replaceState) {
                    history.replaceState(null, '', listUrl + (query ? '?' + query : ''));
                }
            })
            .fail(function (jqXHR, textStatus) {
                if (textStatus === 'abort') {
                    return;
                }
                var body = jqXHR.responseJSON || {};
                var message = body.message;
                if (jqXHR.status === 422 && body.errors) {
                    message = $.map(body.errors, function (text) { return text; }).join(' ');
                } else if (textStatus === 'timeout') {
                    message = 'Máy chủ phản hồi quá lâu. Vui lòng thử lại.';
                }
                $grid.empty();
                $pager.empty();
                $count.text('');
                showError(message);
            })
            .always(function (_, textStatus) {
                if (textStatus !== 'abort') {
                    setLoading(false);
                    $status.removeClass('is-loading');
                }
            });
    }

    function clearFilters() {
        $form.find('input[name="unit[]"], input[name=price]').prop('checked', false);
        $categoryBoxes.prop('checked', true);
        $('#f-sort').prop('selectedIndex', 0);
        $q.val('');
        $searchInputs.val('');
        load({});
    }

    function setPanel(open) {
        $toggle.attr('aria-expanded', open ? 'true' : 'false');
        $form.toggleClass('is-open', open);
    }

    // Mobile: the filter panel collapses behind a toggle button (Figma MFILTER overlay).
    // Without JavaScript the panel simply stays visible.
    function syncLayout() {
        $form.toggleClass('is-collapsible', mobile.matches);
        if (!mobile.matches) {
            setPanel(false);
        }
    }
    syncLayout();
    if (mobile.addEventListener) {
        mobile.addEventListener('change', syncLayout);
    }
    $toggle.on('click', function () {
        setPanel($toggle.attr('aria-expanded') !== 'true');
    });

    $form.on('submit', function (event) {
        event.preventDefault();
        clearTimeout(debounceTimer);
        load(currentParams(1));
        if (mobile.matches) {
            setPanel(false);
        }
    });

    // Checkbox / radio / sort changes apply immediately; "Áp dụng bộ lọc" also works without JS.
    $form.on('change', 'input[type=checkbox], input[type=radio]', function () {
        load(currentParams(1));
    });
    // Price presets are radios without an "all" option (as in Figma): clicking the ticked one clears it.
    $form.on('mousedown keydown', 'input[name=price]', function () {
        $(this).data('wasChecked', this.checked);
    });
    $form.on('click', 'input[name=price]', function () {
        if ($(this).data('wasChecked')) {
            this.checked = false;
            $(this).data('wasChecked', false);
            load(currentParams(1));
        }
    });
    $('#f-sort').on('change', function () {
        load(currentParams(1));
    });

    // The header search box (desktop) and the in-page box (mobile) drive q on this page.
    $headerForm.on('submit', function (event) {
        event.preventDefault();
        clearTimeout(debounceTimer);
        $q.val($.trim($(this).find('.js-search-input').val()));
        load(currentParams(1));
    });
    $searchInputs.on('input', function () {
        var input = this;
        clearTimeout(debounceTimer);
        debounceTimer = setTimeout(function () {
            $q.val($.trim($(input).val()));
            load(currentParams(1));
        }, 400);
    }).on('keydown', function (event) {
        if (event.key === 'Enter' && !$(this).closest('form').length) {
            event.preventDefault();
            clearTimeout(debounceTimer);
            $q.val($.trim($(this).val()));
            load(currentParams(1));
        }
    });

    $pager.on('click', 'a[data-page]', function (event) {
        event.preventDefault();
        var params = $.extend({}, lastParams);
        params.page = parseInt($(this).attr('data-page'), 10);
        if (params.page <= 1) {
            delete params.page;
        }
        load(params);
        var top = $results.offset().top - 16;
        if ($(window).scrollTop() > top) {
            $('html, body').scrollTop(top);
        }
    });

    $(document).on('click', '.js-clear-filters', function (event) {
        event.preventDefault();
        clearFilters();
    });

    $status.on('click', '.js-retry', function () {
        load(lastParams);
    });
}(jQuery));
