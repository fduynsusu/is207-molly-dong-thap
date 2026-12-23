/* CODE-11/13 · Chi tiết đơn: hộp thoại mã bí mật và báo chuyển cọc (Figma Overlay/*), dùng jQuery. */
$(function () {
    "use strict";

    var canModal = typeof HTMLDialogElement === "function" && typeof HTMLDialogElement.prototype.showModal === "function";

    function openDialog(dialog) {
        if (!dialog) {
            return;
        }
        if (canModal) {
            if (dialog.open) {
                dialog.close();
            }
            dialog.showModal(); // Nền mờ, khóa trang phía sau.
        } else {
            dialog.setAttribute("open", "");
        }
    }

    // Không có JS thì dialog[open] vẫn hiển thị; có JS thì mở lại dạng modal.
    $("dialog[data-auto-open]").each(function () {
        openDialog(this);
    });

    $(document).on("click", "[data-open-dialog]", function () {
        openDialog(document.getElementById($(this).data("open-dialog")));
    });

    $(document).on("click", "[data-close-dialog]", function () {
        var dialog = $(this).closest("dialog").get(0);
        if (dialog) {
            dialog.close ? dialog.close() : dialog.removeAttribute("open");
        }
    });

    // Chống bấm gửi hai lần; máy chủ vẫn chặn lặp bằng idempotency_key.
    $(document).on("submit", ".deposit-form", function () {
        $(this).find("button[type=submit]").prop("disabled", true).text("Đang gửi…");
    });

    $(document).on("click", "[data-copy-code]", function () {
        var $button = $(this);
        var node = document.getElementById("access-code-value");
        var code = $(node).text().trim();
        var done = function () { $button.text("Đã sao chép mã"); };

        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(code).then(done);
            return;
        }

        // http://127.0.0.1 không phải secure context ở một số trình duyệt: chọn sẵn để khách tự sao chép.
        var range = document.createRange();
        range.selectNodeContents(node);
        window.getSelection().removeAllRanges();
        window.getSelection().addRange(range);
        if (document.execCommand && document.execCommand("copy")) {
            done();
        }
    });
});
