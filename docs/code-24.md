# CODE-24 · Hỏi đáp và hỗ trợ khách hàng

Yêu cầu nguồn: tab **Triển khai code**, dòng CODE-24 của bảng IS207_WEB_PCCV. Chatbox xuất hiện ở trang danh mục và chi tiết sản phẩm cho Guest/Customer. Nhân viên (Admin trại hoặc Admin tổng) xử lý hội thoại tại `/admin/support`.

## Cài đặt trên database hiện có

Chạy migration tăng dần sau khi cập nhật code:

```powershell
docker compose exec -T web php spark migrate
```

Migration thêm `support_threads`, `support_messages`, `support_knowledge`; không thay thế bảng nghiệp vụ của TD. Không seed hoặc reset database đang dùng.

Nhóm đã cung cấp bộ Markdown hỗ trợ khách hàng. Sau migration, nạp bản nháp vào hồ sơ bằng `docker compose exec -T web php spark code24:import-knowledge`. Nguồn và quy tắc duyệt nằm ở [docs/support-knowledge/README.md](support-knowledge/README.md). Bản tổng hợp và tài liệu prompt được giữ để tham khảo, không nạp trùng và không tự biến thành chỉ dẫn hệ thống.

## Chế độ nhân viên và AI

- Mặc định `SUPPORT_AI_API_KEY` để trống. Tin nhắn đầu tiên được lưu và chuyển cho nhân viên. Khách vẫn nhắn tiếp; nhân viên mở `/admin/support`, chọn hội thoại và trả lời. Widget cập nhật phản hồi khi đang mở.
- Admin tổng có thể thêm bài chăm sóc ở `/admin/support`. Bài mới luôn ở trạng thái nháp; bot chỉ đọc bài đã được admin tổng duyệt. Có thể bổ sung/duyệt tài liệu sau khi code đã triển khai.
- Có thể chọn `SUPPORT_AI_PROVIDER=gemini` hoặc `openai`. Với Gemini, đặt `GEMINI_API_KEY` và `GEMINI_MODEL` (mặc định `gemini-3.5-flash-lite`) trong `.env` riêng; adapter dùng Interactions API và structured JSON output. Với OpenAI, đặt `SUPPORT_AI_API_KEY` và `SUPPORT_AI_MODEL`. Khởi tạo lại container web để Compose chuyển biến môi trường. Không commit key. Key chỉ được dùng từ PHP server, giới hạn request 8 giây; nếu dịch vụ lỗi, hội thoại tự chuyển nhân viên.
- Bot chỉ nhận SKU đang bán và bài chăm sóc đã duyệt từ máy chủ. Mã SKU do bot đề xuất được máy chủ đối chiếu lại trước khi tạo liên kết `/san-pham/{sku}`. Khi chưa có bài chăm sóc được duyệt, bot báo thiếu căn cứ và mời khách gặp nhân viên.

## Ca nghiệm thu

1. Guest hỏi cách chăm sóc Molly khi chưa duyệt bài: chat báo chưa đủ tài liệu (nếu AI bật), hoặc chuyển nhân viên (nếu chưa có key). Sau khi thêm và duyệt bài, bot có thể dùng nội dung đó.
2. Guest hỏi chọn cá phù hợp: với AI đã cấu hình, kiểm tra câu hỏi làm rõ khi thiếu nhu cầu và liên kết SKU đang bán mở đúng trang chi tiết.
3. Guest hỏi thông tin ngoài catalog/bài đã duyệt: bot phải báo chưa đủ căn cứ hoặc hỏi lại. Nhấn **Gặp nhân viên** và thử phản hồi từ `/admin/support`.
4. Thử desktop và mobile, gửi tin bằng Guest và Customer, kiểm tra Admin trại/Admin tổng nhận được hội thoại. Tin nhắn và bài chăm sóc được lưu trong database của môi trường đang chạy; chúng không tự đồng bộ qua GitHub.

API key và nội dung chăm sóc hiện chưa được cung cấp nên phần gọi AI thật cần được nghiệm thu sau khi cấu hình. CODE-25 tiếp tục kiểm thử giá/tồn theo thời gian thực, giới hạn gọi và lỗi dịch vụ trên server.
