# Hồ sơ hỗ trợ khách hàng AquaFish

Các file Markdown ở thư mục này do nhóm cung cấp ngày 23/12/2026. `AquaFish_Knowledge_Base_Full.md` là bản tổng hợp của 01–08, được giữ làm bản tham chiếu nhưng không nạp lần nữa. `08_Chatbot_System_Prompt.md` là tài liệu thiết kế để tham khảo khi xây dựng bot, không được thực thi nguyên văn như chỉ dẫn hệ thống và không được nạp làm sự thật về sản phẩm/chính sách.

Chạy `docker compose exec -T web php spark code24:import-knowledge` sau migration CODE-24 để nạp 01–07 vào `support_knowledge`. Lệnh chạy lại an toàn: cập nhật bản nháp khi nguồn đổi, nhưng không ghi đè nội dung đã duyệt. Mọi bản ghi nhập từ file đều bắt đầu ở trạng thái **chờ duyệt**. Admin tổng kiểm tra tại `/admin/support` trước khi cho bot dùng.

Các tài liệu này mô tả yêu cầu và thiết kế V1, chưa xác nhận mọi chính sách đã vận hành trên website thật. Riêng `03_Fish_Care_Guide.md` là quy trình hỏi đáp và giới hạn tư vấn, chưa có thông số chăm sóc cụ thể cho từng dòng cá. Trước khi duyệt cho bot, đối chiếu chính sách với code và thực tế bán hàng, sau đó bổ sung hướng dẫn chăm sóc đã được trại xác nhận. Tồn kho, giá, phí giao và trạng thái đơn cụ thể phải lấy từ hệ thống hiện hành theo đúng quyền truy cập.
