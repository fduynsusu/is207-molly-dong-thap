$(document).ready(function () {

    var csrfName = "";
    var csrfHash = "";
    var isBusy = false;
    var cartReady = false;
    var canCheckout = false;

    // 1. Định dạng tiền VND
    function formatMoney(amount) {

        return Number(amount).toLocaleString("vi-VN") + " đ";
    }

    // 2. Cập nhật CSRF token
    function updateCsrf(result) {

        if (result.csrf_name && result.csrf_hash) {

            csrfName = result.csrf_name;
            csrfHash = result.csrf_hash;
        }
    }

    // 3. Hiển thị thông báo
    function showMessage(message, success) {

        $("#cart-message")
            .removeClass("message-success message-error")
            .addClass(success ? "message-success" : "message-error")
            .text(message);
    }

    // 4. Khóa thao tác khi đang gửi request
    function setBusy(value) {

        isBusy = value;

        var disabled = value || !cartReady;

        $(".btn-plus, .btn-minus, .quantity, .btn-remove")
            .prop("disabled", disabled);

        $("#btn-clear").prop("disabled", disabled);

        $("#btn-checkout").prop(
            "disabled",
            disabled || !canCheckout
        );
    }

    // 5. Hiển thị ảnh sản phẩm
    function loadProductImage(thumbnail, imageUrl, productName) {

        thumbnail.empty();

        var placeholder = $("<span>")
            .addClass("image-placeholder")
            .text("Chưa có ảnh");

        thumbnail.append(placeholder);

        // Không có ảnh trong database
        if (!imageUrl) {
            return;
        }

        var imagePath;

        // Kiểm tra đường dẫn ảnh
        try {

            imagePath = new URL(imageUrl, assetBaseUrl);

            if (imagePath.protocol !== "http:" &&
                imagePath.protocol !== "https:") {

                return;
            }

        } catch (error) {

            return;
        }

        var image = $("<img>")
            .attr("alt", productName)
            .prop("hidden", true);

        // Ảnh tải thành công
        image.on("load", function () {

            placeholder.prop("hidden", true);
            $(this).prop("hidden", false);
        });

        // Ảnh bị lỗi
        image.on("error", function () {

            $(this).remove();
            placeholder.prop("hidden", false);
        });

        thumbnail.append(image);

        image.attr("src", imagePath.href);
    }

    // 6. Tạo nút xóa sản phẩm
    function createRemoveButton() {

        var button = $("<button>")
            .attr({
                type: "button",
                title: "Xóa sản phẩm",
                "aria-label": "Xóa sản phẩm"
            })
            .addClass("btn-remove");

        button.html(
            '<svg width="18" height="18" ' +
            'viewBox="0 0 24 24" fill="none" ' +
            'stroke="currentColor" stroke-width="1.8" ' +
            'aria-hidden="true">' +
            '<path d="M3 6h18"/>' +
            '<path d="M9 6V3h6v3"/>' +
            '<path d="M5 6l1 15h12l1-15"/>' +
            '<path d="M10 10v7M14 10v7"/>' +
            '</svg>'
        );

        return button;
    }

    // 7. Hiển thị dữ liệu giỏ hàng
    function renderCart(data) {

        var items = data.items;
        var pricing = data.pricing;
        var unavailable = data.unavailable_sku_ids;

        $("#cart-items").empty();

        // Giỏ hàng trống
        if (items.length === 0 && unavailable.length === 0) {

            $("#cart-items").append(
                '<tr><td colspan="5" class="empty-cart">' +
                'Giỏ hàng của bạn đang trống.' +
                '</td></tr>'
            );
        }

        // Danh sách sản phẩm
        $.each(items, function (index, item) {

            var row = $("<tr>")
                .attr("data-sku-id", item.id);

            // Thông tin sản phẩm
            var product = $("<td>");

            var productInfo = $("<div>")
                .addClass("product-info");

            var thumbnail = $("<div>")
                .addClass("product-thumbnail");

            loadProductImage(
                thumbnail,
                item.image_url,
                item.product_name
            );

            var productDetail = $("<div>")
                .addClass("product-detail");

            productDetail.append(
                $("<strong>").text(item.product_name)
            );

            productDetail.append(
                $("<p>")
                    .addClass("product-unit")
                    .text(item.sku_code)
                    .append("<br>")
                    .append(
                        document.createTextNode(
                            "Quy cách: " + item.sale_unit
                        )
                    )
            );

            productInfo.append(thumbnail);
            productInfo.append(productDetail);

            product.append(productInfo);

            row.append(product);

            // Đơn giá
            row.append(
                $("<td>").text(formatMoney(item.unit_price))
            );

            // Số lượng
            var quantityControl = $("<div>")
                .addClass("quantity-control");

            quantityControl.append(
                '<button type="button" class="btn-minus" ' +
                'aria-label="Giảm số lượng">−</button>'
            );

            quantityControl.append(
                $("<input>")
                    .attr({
                        type: "number",
                        min: 1,
                        max: 999,
                        step: 1,
                        "aria-label": "Số lượng"
                    })
                    .addClass("quantity")
                    .val(item.quantity)
            );

            quantityControl.append(
                '<button type="button" class="btn-plus" ' +
                'aria-label="Tăng số lượng">+</button>'
            );

            row.append(
                $("<td>").append(quantityControl)
            );

            // Thành tiền
            row.append(
                $("<td>").append(
                    $("<strong>")
                        .addClass("line-total")
                        .text(formatMoney(item.line_total))
                )
            );

            // Nút xóa
            row.append(
                $("<td>").append(createRemoveButton())
            );

            $("#cart-items").append(row);

        });

        // Sản phẩm ngừng bán
        $.each(unavailable, function (index, skuId) {

            var row = $("<tr>")
                .attr("data-sku-id", skuId);

            row.append(
                $("<td>")
                    .attr("colspan", 4)
                    .addClass("cart-error")
                    .text(
                        "Sản phẩm không còn được bán (SKU: " +
                        skuId + ")."
                    )
            );

            row.append(
                $("<td>").append(createRemoveButton())
            );

            $("#cart-items").append(row);

        });

        // Cập nhật số lượng
        $("#total-items").text(items.length);

        $("#total-quantity").text(data.total_quantity);

        // Cập nhật tổng tiền
        $("#subtotal").text(
            formatMoney(pricing.subtotal)
        );

        $("#discount").text(
            formatMoney(pricing.discount_amount)
        );

        $("#goods-total").text(
            formatMoney(pricing.goods_total)
        );

        // Cập nhật trạng thái giỏ hàng
        $("#cart-warning").prop(
            "hidden",
            unavailable.length === 0
        );

        $("#btn-clear").prop(
            "hidden",
            data.total_quantity === 0
        );

        canCheckout = data.can_checkout === true;
    }

    // 8. Lấy dữ liệu giỏ hàng từ API
    function loadCart() {

        cartReady = false;

        csrfName = "";
        csrfHash = "";

        setBusy(true);

        return $.get(cartUrl, function (result) {

            if (result.success) {

                updateCsrf(result);

                renderCart(result.data);

                cartReady = csrfName !== "" && csrfHash !== "";

            } else {

                showMessage("Không thể tải giỏ hàng.", false);
            }

        }, "json").fail(function () {

            showMessage("Không thể tải giỏ hàng.", false);

        }).always(function () {

            setBusy(false);
        });
    }

    // 9. Gửi request POST
    function sendCartPost(action, data, message) {

        if (isBusy || !cartReady) {
            return;
        }

        setBusy(true);

        data[csrfName] = csrfHash;

        $.post(cartUrl + "/" + action, data, function (result) {

            if (result.success) {

                updateCsrf(result);

                renderCart(result.data);

                showMessage(message, true);

                setBusy(false);

            } else {

                loadCart();

                showMessage(
                    "Thao tác không thành công.",
                    false
                );
            }

        }, "json").fail(function (xhr) {

            var result = xhr.responseJSON;
            var errorMessage = "Không thể thực hiện thao tác.";

            if (result) {

                updateCsrf(result);

                if (result.message) {

                    errorMessage = result.message;
                }
            }

            if (xhr.status === 403) {

                errorMessage =
                    "Phiên bảo mật đã thay đổi. Vui lòng thử lại.";
            }

            loadCart();

            showMessage(errorMessage, false);
        });
    }

    // 10. Cập nhật số lượng
    function updateQuantity(skuId, quantity) {

        if (!Number.isInteger(quantity) ||
            quantity < 1 || quantity > 999) {

            loadCart();

            showMessage(
                "Số lượng phải từ 1 đến 999.",
                false
            );

            return;
        }

        sendCartPost("update", {

            sku_id: skuId,
            quantity: quantity

        }, "Đã cập nhật số lượng.");
    }

    // 11. Tăng số lượng
    $(document).on("click", ".btn-plus", function () {

        var row = $(this).closest("tr");
        var skuId = row.data("sku-id");
        var quantity = Number(row.find(".quantity").val());

        updateQuantity(skuId, quantity + 1);
    });

    // 12. Giảm số lượng
    $(document).on("click", ".btn-minus", function () {

        var row = $(this).closest("tr");
        var skuId = row.data("sku-id");
        var quantity = Number(row.find(".quantity").val());

        if (quantity > 1) {

            updateQuantity(skuId, quantity - 1);
        }
    });

    // 13. Nhập số lượng trực tiếp
    $(document).on("change", ".quantity", function () {

        var skuId = $(this).closest("tr").data("sku-id");
        var quantity = Number($(this).val());

        updateQuantity(skuId, quantity);
    });

    // 14. Xóa sản phẩm
    $(document).on("click", ".btn-remove", function () {

        var skuId = $(this).closest("tr").data("sku-id");

        if (confirm("Bạn có muốn xóa sản phẩm này không?")) {

            sendCartPost("remove", {

                sku_id: skuId

            }, "Đã xóa sản phẩm.");
        }
    });

    // 15. Xóa toàn bộ giỏ hàng
    $("#btn-clear").click(function () {

        if (confirm("Bạn có muốn xóa toàn bộ giỏ hàng không?")) {

            sendCartPost(
                "clear",
                {},
                "Đã xóa giỏ hàng."
            );
        }
    });

    // 16. Checkout
    $("#btn-checkout").click(function () {

        if (!canCheckout || isBusy || !cartReady) {
            return;
        }

        showMessage(
            "Giỏ hàng hợp lệ. Chức năng Checkout chưa được tích hợp.",
            true
        );
    });

    // 17. Hiển thị ảnh từ View PHP
    $(".product-thumbnail").each(function () {

        var thumbnail = $(this);

        var productName = thumbnail
            .closest(".product-info")
            .find(".product-detail strong")
            .text()
            .trim();

        loadProductImage(
            thumbnail,
            thumbnail.attr("data-image-url"),
            productName
        );
    });

    // 18. Tải giỏ hàng khi mở trang
    loadCart();

});