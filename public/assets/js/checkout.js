/* CODE-11 · MH04 Checkout: gửi form bằng jQuery/Ajax, hiển thị lỗi theo trường (Figma Input Field · State=Error).
 * Giá và tiền cọc luôn do máy chủ tính lại; script này không gửi giá lên. */
$(function () {
    "use strict";

    var $form = $("#checkout-form");
    if (!$form.length) {
        return;
    }

    var $buttons = $form.find("[data-place]");
    var $alert = $("#checkout-alert");
    var busy = false;

    $buttons.each(function () {
        $(this).data("label", $(this).text());
    });

    function setCsrf(name, hash) {
        if (name && hash) {
            $form.find('input[name="' + name + '"]').val(hash);
        }
    }

    function clearErrors() {
        $alert.attr("hidden", true).text("");
        $form.find(".field-hint").text("");
        $form.find(".is-invalid").removeClass("is-invalid").removeAttr("aria-invalid");
    }

    function showErrors(message, errors) {
        var $first = null;

        $.each(errors || {}, function (field, text) {
            var $input = $form.find('[name="' + field + '"]');
            $("#err-" + field).text(text);
            if ($input.hasClass("field-box")) {
                $input.addClass("is-invalid").attr("aria-invalid", "true");
                if (!$first && $input.is(":visible")) {
                    $first = $input;
                }
            }
        });

        $alert.text(message || "Không gửi được yêu cầu, vui lòng thử lại.").removeAttr("hidden");

        if ($first) {
            $first.trigger("focus");
        } else {
            $alert[0].scrollIntoView({ block: "center" });
        }
    }

    function setBusy(state, text) {
        busy = state;
        $buttons.prop("disabled", state).each(function () {
            $(this).text(state ? (text || "Đang xử lý…") : $(this).data("label"));
        });
    }

    // Đổi phương thức: cập nhật khung đang chọn.
    $form.on("change", 'input[name="payment_method"]', function () {
        $form.find('input[name="payment_method"]').closest(".choice").removeClass("is-selected");
        $(this).closest(".choice").addClass("is-selected");
        $("#err-payment_method").text("");
    });

    // Sửa trường nào thì bỏ báo lỗi của trường đó.
    $form.on("input", ".field-box", function () {
        $(this).removeClass("is-invalid").removeAttr("aria-invalid");
        $("#err-" + this.name).text("");
    });

    $form.on("submit", function (event) {
        event.preventDefault();

        // Chặn bấm lặp phía trình duyệt; máy chủ vẫn chống lặp bằng idempotency_key.
        if (busy) {
            return;
        }

        clearErrors();
        setBusy(true);

        $.ajax({
            url: $form.attr("action"),
            method: "POST",
            data: $form.serialize(),
            dataType: "json",
            headers: { "X-Requested-With": "XMLHttpRequest" }
        }).done(function (res) {
            if (res && res.success && res.redirect) {
                setBusy(true, "Đã gửi · đang chuyển trang…");
                window.location.assign(res.redirect);
                return;
            }
            setBusy(false);
            showErrors(res && res.message, res && res.errors);
        }).fail(function (xhr) {
            var res = xhr.responseJSON || {};
            setCsrf(res.csrf_name, res.csrf_hash);
            setBusy(false);

            if (xhr.status === 0) {
                showErrors("Mất kết nối. Kiểm tra mạng rồi bấm Đặt hàng lại — đơn sẽ không bị tạo trùng.");
            } else if (xhr.status === 403 && !res.message) {
                showErrors("Phiên làm việc đã hết hạn. Vui lòng tải lại trang rồi đặt hàng lại.");
            } else {
                showErrors(res.message, res.errors);
            }
        });
    });

    // CODE-13 · Tọa độ giao để tính phí theo khoảng cách (Geolocation API của trình duyệt, không bắt buộc).
    $form.on("click", "[data-geo]", function () {
        var $btn = $(this);
        var $status = $("#geo-status");
        if (!navigator.geolocation) {
            $btn.text("Trình duyệt không hỗ trợ vị trí");
            return;
        }
        $btn.prop("disabled", true).text("Đang lấy vị trí…");
        navigator.geolocation.getCurrentPosition(function (pos) {
            $form.find("[name=shipping_latitude]").val(pos.coords.latitude.toFixed(7));
            $form.find("[name=shipping_longitude]").val(pos.coords.longitude.toFixed(7));
            $btn.prop("disabled", false).text("Đã lấy vị trí ✓");
            $status.text("Đã lấy vị trí giao hàng để tính phí giao.");
        }, function () {
            $btn.prop("disabled", false).text("Không lấy được vị trí · thử lại");
            $status.text("Không lấy được vị trí. AquaFish sẽ xác định vị trí theo địa chỉ khi chốt phí.");
        }, { enableHighAccuracy: false, timeout: 10000, maximumAge: 600000 });
    });
});
