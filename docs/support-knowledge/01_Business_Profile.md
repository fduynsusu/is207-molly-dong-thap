# KB01 – Thông tin doanh nghiệp

Nguồn: [Báo cáo AquaFish – Nhóm 9](https://docs.google.com/document/d/10HTOQaqHQitKjKuemR1sBVKMNOBuswof/edit), đối chiếu ngày 23/12/2026.

**Phạm vi sử dụng:** Đây là tài liệu kiến thức dựa trên yêu cầu và thiết kế V1 trong báo cáo, không phải xác nhận website thực tế đã nghiệm thu. F19 (AI tư vấn cá) là hướng phát triển bổ sung; F18 (WebSocket) là định hướng thông báo, chưa có bằng chứng nghiệm thu trong bản báo cáo đã đọc. Chỉ xác nhận khả năng đang hoạt động sau khi nhóm kiểm thử phiên bản triển khai. Các điều kiện giao dịch phải được nhóm duyệt trước khi công bố.

**Đối chiếu:** 1.1–1.4; 3.1; 3.2.1.

## Giới thiệu
AquaFish là website thương mại điện tử phục vụ kinh doanh cá cảnh của Trại cá Molly Đồng Tháp theo mô hình nhiều trại thành viên, cùng sử dụng một danh mục sản phẩm. Hai nhóm chủ lực của V1 là Guppy và Molly. Các nhóm cá khác chỉ được giới thiệu khi có dữ liệu đã công bố. Mô hình có thể sử dụng bốn trại mẫu để trình diễn; không coi đây là số cơ sở thực tế hoặc danh sách cửa hàng chính thức.

## Đối tượng
- Guest: khách chưa đăng nhập; có thể xem, tìm kiếm, chọn sản phẩm, đặt hàng và tra cứu sau xác minh.
- Customer: thành viên, có thêm quản lý hồ sơ và lịch sử/chi tiết đơn của mình.
- B2C: bán lẻ, chính sách giống nhau cho Guest và Customer.
- B2B: bán cho doanh nghiệp/hộ kinh doanh cá cảnh đã đăng ký và được xác minh; không phải vai trò tài khoản khác.
- Admin trại xử lý nguồn và đơn được giao; Admin tổng quản lý toàn hệ thống, duyệt B2B, điều phối gom hàng và ngoại lệ.

## Phạm vi hỗ trợ
Tìm mua, giỏ hàng, chính sách B2C/B2B, đặt cọc, thanh toán, phí vận chuyển, tra cứu, hướng dẫn yêu cầu hủy/hoàn; tư vấn cá chỉ từ nội dung đã duyệt. Email giao dịch và in đơn là yêu cầu bắt buộc F13/F14, không phải chứng cứ đã gửi/in thành công.

## Chưa xác minh / ngoài phạm vi
- Hotline, email hỗ trợ riêng, giờ làm việc, địa chỉ cụ thể, phạm vi giao hàng thực tế, thời gian phản hồi: chưa có dữ liệu chính thức. Hướng khách đến kênh liên hệ được công bố trên website nếu có; không tự tạo số điện thoại, địa chỉ hoặc đường dẫn.
- Không có căn cứ công bố chức năng đặt lịch setup bể cá, bảo dưỡng bể, dịch vụ tại nhà, bảo hành cá hay chính sách đổi trả sau nhận hàng.
- V1 chưa tích hợp cổng thanh toán trực tiếp VNPAY/MoMo; chưa có sổ công nợ B2B, hạch toán/đối soát giữa các trại hoặc hệ thống điều chuyển kho độc lập.
- Phiếu in đơn/chuẩn bị hàng không phải hóa đơn điện tử. Nếu khách cần hóa đơn, chuyển nhân viên xác nhận khả năng cung cấp.
