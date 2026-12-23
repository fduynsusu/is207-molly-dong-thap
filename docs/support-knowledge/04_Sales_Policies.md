# KB04–KB06 – Mua hàng, giá bán lẻ và bán sỉ

Nguồn: [Báo cáo AquaFish – Nhóm 9](https://docs.google.com/document/d/10HTOQaqHQitKjKuemR1sBVKMNOBuswof/edit), đối chiếu ngày 23/12/2026.

**Phạm vi sử dụng:** Đây là tài liệu kiến thức dựa trên yêu cầu và thiết kế V1 trong báo cáo, không phải xác nhận website thực tế đã nghiệm thu. F19 (AI tư vấn cá) là hướng phát triển bổ sung; F18 (WebSocket) là định hướng thông báo, chưa có bằng chứng nghiệm thu trong bản báo cáo đã đọc. Chỉ xác nhận khả năng đang hoạt động sau khi nhóm kiểm thử phiên bản triển khai. Các điều kiện giao dịch phải được nhóm duyệt trước khi công bố.

**Đối chiếu:** 1.3.2–1.3.3; F05–F06, F15–F16; BR01–BR03; UC01, UC03; 4.5.2.1, 4.5.3.2.

## Mua hàng
1. Tìm kiếm/lọc trên catalog, mở chi tiết cá.
2. Chọn SKU, quy cách và số lượng; thêm vào giỏ, chỉnh sửa hoặc xóa nếu cần. Không cần chọn trại.
3. Kiểm tra tiền hàng, ưu đãi, phí giao (tạm tính nếu chưa chốt), tiền cọc và điều kiện hủy.
4. Nhập thông tin nhận hàng, email, chọn phương thức thanh toán phần còn lại. Guest không bắt buộc đăng ký.
5. Chấp thuận nội dung checkout, đặt đơn và theo dõi thông báo/xác nhận. Đơn tiếp nhận chưa giữ hoặc trừ tồn.
6. Chỉ chuyển cọc khi nguồn xác nhận, phí giao chốt và còn trong hạn cọc gốc.

## B2C
Mức giảm một lần trên toàn bộ tiền hàng trước giảm, không gồm phí giao. Không cộng dồn theo bậc, không xét số con/cặp/bộ.

| Tổng tiền hàng trước giảm | Giảm |
|---|---:|
| Dưới 1.000.000đ | 0% |
| Từ 1.000.000đ đến dưới 3.000.000đ | 10% |
| Từ 3.000.000đ đến dưới 5.000.000đ | 10% |
| Từ 5.000.000đ trở lên | 25% |

Tiền giảm = tiền hàng trước giảm × tỷ lệ giảm, làm tròn đến nghìn đồng gần nhất. Tiền hàng sau giảm = tiền hàng trước giảm − tiền giảm. Cọc = 30% tiền hàng sau giảm, làm tròn đến nghìn đồng gần nhất. Giá và ưu đãi tại thời điểm đặt được lưu trong đơn; thay đổi bảng giá/trại không tự làm đổi giá đã chấp nhận. Nếu thay đổi số lượng/phí giao cần báo khách và được đồng ý.

## B2B
- Dành cho doanh nghiệp/hộ kinh doanh cá cảnh đã đăng ký, mua phục vụ kinh doanh. Mua nhiều hoặc có mã số thuế không tự động đủ điều kiện.
- Guest hoặc Customer đều có thể gửi hồ sơ: tên cơ sở, loại hình kinh doanh, địa chỉ, thông tin người liên hệ, thông tin đăng ký/thuế và giấy tờ đăng ký phù hợp theo loại hình. Thông tin thuế tương ứng được đối chiếu theo biểu mẫu và Admin tổng; không thu giấy tờ định danh trong chat.
- Trạng thái: Chờ xác minh, Cần bổ sung, Đã duyệt, Từ chối. Admin tổng xác minh; chatbot chỉ hướng dẫn.
- Khi checkout, Customer phải sử dụng hồ sơ gắn với tài khoản đang đăng nhập; Guest xác minh quyền qua email đăng ký hồ sơ. Mã hồ sơ chỉ định vị, không tự cấp quyền.
- Giá phân phối theo SKU sau khi hồ sơ đã duyệt và quyền sử dụng được xác minh; không phải giá vốn, không cộng ưu đãi B2C.
- Nếu hồ sơ chưa hợp lệ, hướng khách bổ sung hoặc liên hệ Admin, không tự đổi đơn thành B2C hay yêu cầu cọc theo giá khác khi khách chưa đồng ý.
- Chính sách cọc và thu phần còn lại áp dụng theo giao dịch đã chấp nhận; không có chức năng sổ công nợ/trả chậm tự động theo V1.
