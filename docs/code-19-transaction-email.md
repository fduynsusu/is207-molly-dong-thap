# CODE-19 · Email giao dịch theo sự kiện

## Phạm vi

Task CODE-19 (hàng 20, tab Triển khai code) sử dụng SMTP CODE-07. Email giao dịch gửi đến `orders.buyer_email` cho cả Guest và Customer. Mã bí mật tra cứu do CODE-14 quản lý và gửi riêng; email CODE-19 gửi mã đơn hàng và nội dung nghiệp vụ, không lưu mã bí mật, chứng từ hay thông tin ngân hàng trong queue.

Nội dung thư dạng văn bản UTF-8, không phát sinh màn hình website. Vì vậy không có thành phần UI mới cần cập nhật Figma. Các màn hình hiện tại giữ nguyên design system AquaFish.

## Cấu trúc code

| File | Vai trò |
| --- | --- |
| `app/Libraries/TransactionEmailService.php` | Phát hiện sự kiện từ dữ liệu đã commit, tính tiền từ khoản VERIFIED, ghi snapshot thư và xử lý SMTP; khóa claim và retry theo lịch. |
| `app/Database/Migrations/2026-12-22-000001_CreateTransactionEmailOutbox.php` | Bảng kỹ thuật `transaction_email_outbox`: khóa sự kiện UNIQUE, trạng thái, số lần gửi, mốc thử lại. Baseline 17 bảng TD giữ nguyên. |
| `app/Commands/TransactionEmailDispatch.php` | Lệnh Spark dùng theo đơn riêng hoặc nhóm đơn kể từ ngày triển khai. |
| `app/Controllers/AdminAllocationController.php` | Sau khi CODE-15 xác nhận nguồn và commit thành công, ghi sự kiện mail. Nếu ghi lỗi, ghi log và dispatcher phát hiện lại. |
| `tests/Feature/TransactionEmailTest.php` | Kiểm tra nội dung, người nhận, thời hạn, trạng thái, chống trùng và thử lại. Có chế độ SMTP thật qua Mailpit. |

## Sự kiện

| Sự kiện | Điều kiện đã lưu |
| --- | --- |
| Xác nhận đặt | Có đơn đã commit. Gửi tiền hàng, cọc yêu cầu, hạn gốc và hướng dẫn chờ xác nhận. |
| Nhắc hạn cọc | Còn dưới hoặc bằng 2 giờ, còn thiếu cọc, nguồn đã trừ tồn và phí giao CONFIRMED. |
| Đến hạn cọc | Đơn còn chờ xác nhận/chờ cọc, đã quá hạn và còn thiếu cọc. Tạm dừng chuyển tiền, liên hệ đối soát. |
| Xác minh thu | Mỗi payment VERIFIED hoặc REJECTED. Chỉ VERIFIED được cộng vào tổng đã thu; còn phải trả chỉ tính khi phí giao đã chốt. |
| Tiến độ | SOURCE_CONFIRMED, PREPARING, HANDED_OVER, DELIVERED. Các điều kiện chuyển nghiệp vụ do task nguồn/tiền/giao chịu trách nhiệm. |
| Hủy/hoàn | CANCELLED có cancellation; refund PENDING, COMPLETED hoặc FAILED. Chỉ báo kết quả đã ghi nhận. |

Mỗi sự kiện có khóa riêng theo order ID, loại sự kiện và payment ID nếu có. Worker không tạo, hủy, đổi trạng thái đơn hoặc thay đổi tồn kho/thanh toán. Gửi thất bại giữ trạng thái PENDING, log theo loại sự kiện và ID đơn, thử lại sau 60 giây rồi tăng dần đến tối đa 1 giờ. Lease 5 phút giúp worker khác tiếp quản nếu tiến trình dừng giữa chừng. Thư đã SENT không được gửi lại khi chạy lặp. SMTP đã nhận thư nhưng tiến trình chết trước khi ghi SENT vẫn có khả năng gửi lặp (SMTP và MySQL không có commit chung).

## Nghiệm thu local bằng Mailpit

Mở PowerShell tại thư mục gốc dự án, Docker Desktop chạy Linux containers.

```powershell
docker compose -f compose.yaml -f compose.code07.yaml up -d --wait web mailpit
powershell -NoProfile -ExecutionPolicy Bypass -File scripts/test.ps1
docker compose exec -T -e CODE19_SMTP_TEST=1 web php vendor/bin/phpunit -c phpunit.xml.dist --filter TransactionEmailTest
```

Bộ test tự migrate trên db-test riêng, tạo đơn thử, giả lập các mốc trạng thái đã commit, và rollback database test khi kết thúc. Chế độ SMTP thật chỉ dùng địa chỉ `guest@example.test` với host Mailpit. Mở http://localhost:18026 (hoặc cổng CODE07_MAILPIT_PORT trong .env), lọc tiêu đề AquaFish hoặc tìm mã đơn AQ-... của từng thư. Kiểm tra các thư xác nhận, nhắc/đến hạn, xác minh 50.000đ, chuẩn bị, bàn giao, giao thành công, hủy và hoàn. Ca lỗi SMTP được giả lập bằng transport trả false; lần thử lại tiếp theo đi qua SMTP thực khi bật chế độ trên.

Để kiểm tra lặp, kiểm tra PHPUnit xác nhận số mail không tăng khi gọi cùng sự kiện. Quan sát log CODE-19 báo lần đầu thất bại và lên lịch thử lại. Database dev và các đơn thật không bị test thay đổi.

## Chạy trên môi trường tích hợp

Trên database dev đã có baseline migration, chạy migration tăng dần:

```powershell
docker compose exec -T web php spark migrate
docker compose exec -T web php spark code19:dispatch order 123
docker compose exec -T web php spark code19:dispatch since "2026-12-22 09:00:00"
```

Thay 123 bằng ID đơn thử có email hợp lệ. Lệnh since yêu cầu thời điểm triển khai rõ ràng theo múi giờ ứng dụng, chỉ phát hiện các đơn tạo kể từ mốc đó. Khi triển khai server, cấu hình lịch chạy lệnh since mỗi phút với cùng mốc go-live, kiểm tra exit code, log và các hàng PENDING trong queue:

```sql
SELECT event_type, state, attempts, next_attempt_at, sent_at
FROM transaction_email_outbox WHERE order_id = 123 ORDER BY id;
```

Không chạy worker đối với đơn cũ ngoài phạm vi nghiệm thu hoặc SMTP production khi đang chạy thử.

## Tích hợp task phía trước và phía sau

- CODE-07: dùng cấu hình SMTP hiện có, SMTP test qua Mailpit.
- CODE-14: PR #18 có mã tra cứu/checkout. Bản full-review dùng cho lần triển khai này chưa có các controller đó. Sau merge, giữ luồng gửi mã tra cứu riêng; CODE-19 đọc đơn mới đã commit và gửi thông tin đơn. Nên đặt tiêu đề thư CODE-14 là mã tra cứu để phân biệt với xác nhận giao dịch.
- CODE-13, CODE-17, CODE-18: khi các task ghi kết quả xác minh thu, giao hàng và hủy/hoàn vào schema hiện hành, dispatcher sẽ phát hiện các trạng thái tương ứng. Để ghi nhận mọi bước tiến độ kể cả khi hai trạng thái chuyển giữa hai lượt quét, gọi `(new TransactionEmailService())->recordOrder($orderId)` sau mỗi business commit; bắt và ghi log lỗi queue ở ngoài transaction nghiệp vụ. CODE-15 đã dùng cách này.
- Kiểm thử hiện tại dùng dữ liệu giả lập các kết quả nghiệp vụ. Cần chạy lại E2E checkout/tra cứu, xác minh tiền, giao và hủy/hoàn khi các PR phụ thuộc có trong bản tích hợp.

## Kết quả nghiệm thu ngày 22/12/2026

- Kiểm thử migration và TransactionEmailTest với SMTP Mailpit thật: **5 tests, 107 assertions**, thành công. Test kiểm tra nội dung và địa chỉ người nhận từ API Mailpit; luồng lỗi được mô phỏng trước khi thử lại gửi thật.
- Mailpit nhận 17 thư gửi đến `guest@example.test`. Mã tra cứu tiêu đề minh chứng: `AQ-4F13178A` (đặt, nhắc cọc, xác minh và tiến độ giao), `AQ-75C3217B` (thử lại sau lỗi và đến hạn), `AQ-7D03822A` (hủy/hoàn), `AQ-981B77EF` (khoản thu bị từ chối).
- PHP lint đạt; HTTP `/health` trả 200.
- Regression cuối bằng `scripts/test.ps1`: **79 tests, 639 assertions**, tất cả thành công.
- Migration CODE-19 đã chạy trên dev hiện tại, batch 2. Baseline và dữ liệu dev còn nguyên.
