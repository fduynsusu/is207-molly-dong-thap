/* CODE-11 · Kết quả đặt hàng: hộp thoại mã bí mật (Figma Overlay/*), dùng jQuery. */
$(function () {
    "use strict";

    var dialog = document.getElementById("access-code-dialog");
    if (!dialog) {
        return;
    }

    // Có JS: mở dạng modal (nền mờ, khóa trang phía sau). Không JS: dialog[open] vẫn hiển thị.
    if (typeof dialog.showModal === "function") {
        dialog.close();
        dialog.showModal();
    }

    $(dialog).on("click", "[data-close-dialog]", function () {
        dialog.close();
    });

    $(dialog).on("click", "[data-copy-code]", function () {
        var $button = $(this);
        var code = $("#access-code-value").text().trim();
        var done = function () { $button.text("Đã sao chép mã"); };

        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(code).then(done);
            return;
        }

        // http://127.0.0.1 không phải secure context ở một số trình duyệt: chọn sẵn để khách tự sao chép.
        var range = document.createRange();
        range.selectNodeContents(document.getElementById("access-code-value"));
        window.getSelection().removeAllRanges();
        window.getSelection().addRange(range);
        if (document.execCommand && document.execCommand("copy")) {
            done();
        }
    });
});
