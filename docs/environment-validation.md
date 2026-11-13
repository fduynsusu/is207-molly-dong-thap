# Kiểm chứng nền môi trường – 13/11/2026

Thực hiện trên máy Windows hiện tại với Docker Desktop/WSL2. Đây là kết quả
của máy phát triển, chưa thay thế nghiệm thu trên máy một thành viên khác.

## Phiên bản thực tế

- Docker Desktop 4.59.0, Engine 29.2.0, Compose 5.0.2.
- PHP 8.3.36, CodeIgniter 4.7.6, Composer 2.11.2, MySQL 8.4.13.
- PHPUnit 10.5.66; dependency lock và image digests nằm trong repo.

## Kết quả đã chạy

| Kiểm tra | Kết quả |
| --- | --- |
| Setup bản dev, DB/volume mới | Thành công, web ở localhost:8080. |
| Composer install từ lock và check-platform-reqs | Đạt. |
| Composer validate --strict | Đạt. |
| Composer audit --locked | Không có advisory được công bố tại thời điểm chạy. |
| Lint PHP | Đạt. |
| PHPUnit Foundation | 2 tests, 7 assertions; đạt 200 khi DB sẵn sàng, 503 khi kết nối lỗi. |
| HTTP smoke qua Spark | /health trả 200 và JSON status ok. |
| Tắt DB dev rồi gọi HTTP thật | /health trả 503, chỉ có JSON status unavailable. |
| Bật lại DB dev | /health tự phục hồi 200. |
| Bản sao chỉ chứa file Git, không .env/vendor/runtime | Setup và test thành công với project aquafish_cleancheck, cổng 8081, DB/volume riêng. |
| Chạy lại setup trên bản kiểm chứng | Bảng thử environment_probe và 1 dòng dữ liệu còn nguyên. Bảng thử đã được xóa sau kiểm tra. |
| DB dev chính | 0 bảng nghiệp vụ; schema/migration/seed của TD chưa được nạp. |
| Git ignore | .env được ignore; .env.example và composer.lock được đưa vào Git. |

Bản kiểm chứng đã dừng sau thử nghiệm; bản dev chính tiếp tục chạy.

## Chưa xác nhận

- Kết quả CI GitHub cần xem trên PR/Actions của đúng commit.
- MT-01 trên máy một thành viên khác, thử quyền Write, review và các ca GH-01–03.
- API Rulesets trả 403 yêu cầu nâng GitHub Pro cho repo private. API branch
  protection trả 403 vì integration không có quyền đọc endpoint đó. Không
  khẳng định main đã khóa bằng kỹ thuật; chưa thay đổi Settings hoặc visibility.
- Các ca AQ/BB cần schema TD và chức năng nghiệp vụ; chưa triển khai email,
  WebSocket hoặc production deployment.

Không có dữ liệu nghiệp vụ hoặc tài khoản thật được thêm vào bộ thử.
