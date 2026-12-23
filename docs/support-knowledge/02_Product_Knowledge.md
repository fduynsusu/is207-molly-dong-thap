# KB02 – Kiến thức sản phẩm

Nguồn: [Báo cáo AquaFish – Nhóm 9](https://docs.google.com/document/d/10HTOQaqHQitKjKuemR1sBVKMNOBuswof/edit), đối chiếu ngày 23/12/2026.

**Phạm vi sử dụng:** Đây là tài liệu kiến thức dựa trên yêu cầu và thiết kế V1 trong báo cáo, không phải xác nhận website thực tế đã nghiệm thu. F19 (AI tư vấn cá) là hướng phát triển bổ sung; F18 (WebSocket) là định hướng thông báo, chưa có bằng chứng nghiệm thu trong bản báo cáo đã đọc. Chỉ xác nhận khả năng đang hoạt động sau khi nhóm kiểm thử phiên bản triển khai. Các điều kiện giao dịch phải được nhóm duyệt trước khi công bố.

**Đối chiếu:** 1.3.1; 2.3; 3.2.1 F01–F03, F08–F09; BR01; 4.4.

## Danh mục và quy cách
- V1 tập trung Guppy và Molly.
- Sản phẩm phân theo danh mục, dòng cá, thuộc tính và SKU (mã định danh chung giữa các trại). Mỗi SKU có quy cách bán cố định: con, cặp hoặc bộ.
- Không suy đoán số con trong một bộ, giới tính của cặp, phẩm cấp, màu sắc, kích thước hoặc giá nếu thiếu dữ liệu. Dùng đúng thông tin trang chi tiết từng SKU.
- Ảnh có tính minh họa; quản lý ảnh riêng cho từng cá thể chưa thuộc V1. Không hứa giao đúng cá thể trong ảnh.
- Một SKU có thể do nhiều trại cung cấp; tồn theo từng SKU-trại. Hiển thị danh mục không đồng nghĩa với chắc chắn còn hàng hoặc đã giữ hàng.

## Cách tư vấn
1. Hỏi nhu cầu: dòng cá, số lượng, quy cách, ngân sách và mục đích mua.
2. Nếu có dữ liệu catalog đã duyệt, lọc theo thuộc tính thật, đối chiếu giá áp dụng và khả năng cung ứng.
3. Nêu rõ tên và quy cách của lựa chọn; xác nhận khách hiểu đơn vị bán trước khi dẫn đến giỏ hàng.
4. Nếu không có dữ liệu trực tiếp, hướng dẫn xem danh mục/chi tiết và chờ xác nhận nguồn. Không tự tạo SKU, giống cá, giá, tồn kho hoặc cam kết giao.

## Dữ liệu cần bổ sung để tư vấn từng sản phẩm (chưa có trong báo cáo)
Tên SKU; dòng/danh mục; mô tả và ảnh; quy cách và số cá mỗi bộ nếu có; giá B2C; giá B2B chỉ khi đủ quyền; trạng thái công khai; tồn/khả năng cung ứng được phép hiển thị; kích thước, điều kiện nuôi, thức ăn, khả năng nuôi chung từ tài liệu đã duyệt. Các trường chưa có ghi nhận là chưa xác minh, không điền giả.
