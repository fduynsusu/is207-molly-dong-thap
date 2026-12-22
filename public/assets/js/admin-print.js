/* CODE-16 · Nút "In đơn" / "In phiếu" mở hộp thoại in của trình duyệt. */
$(function () {
    $(document).on('click', '[data-print]', function () {
        window.print();
    });
});
