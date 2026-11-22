# CSDL TD và dữ liệu demo

Nguồn: file `TRẠI CÁ MOLLY.sql` được người dùng xác nhận là thiết kế nhóm đã chốt, cung cấp ngày 22/11/2026. Đây là **MySQL**, dùng backtick, `AUTO_INCREMENT`, `BOOLEAN`, không phải SQL Server (`IDENTITY`, `GO`). `schema.sql` giữ nguyên file gốc: 17 bảng, 29 khóa ngoại; SHA-256 file nhận được: `8c3cca14dbd319fb2d636c75a7082a3bc74447b298b75397e53b3c224f2fbf4b`.

Migration `2026-11-22-000001_CreateReviewedTdSchema.php` nhúng nguyên 46 câu DDL, độc lập với việc sửa schema.sql về sau. Không đổi cột, kiểu, unique hay quan hệ. File gốc không có INSERT; seeder tạo riêng dữ liệu giả cho catalog và tồn kho. Không tạo thêm đơn hàng/tài khoản hay suy diễn giá trị trạng thái nghiệp vụ.

## DB dev mới

Sau `scripts/setup-dev.ps1`, chỉ với DB chưa có bảng nghiệp vụ:

```powershell
docker compose exec -T web php spark migrate
docker compose exec -T web php spark db:seed DemoSeeder
docker compose exec -T web php spark demo:stock
```

Không import schema.sql trước khi migrate. Nếu DB đã chứa bảng từ SQL nhập thủ công, dừng và lập kế hoạch chuyển đổi; baseline chủ động từ chối bảng có sẵn. DDL MySQL tự commit: lỗi giữa migration có thể để lại bảng; không chạy lại mù quáng hoặc reset volume dev. Chỉ rollback trên DB thử nghiệm có thể bỏ dữ liệu. Các thay đổi tiếp theo dùng migration mới, không sửa baseline đã chạy.

Seeder chạy trong transaction, từ chối production và catalog có sẵn, không ghi đè tồn kho khi chạy lại. Dữ liệu: 2 trại giả, 2 nhóm, 2 sản phẩm, 3 SKU, 3 giá sỉ, 6 dòng tồn. Đơn vị tồn theo `sale_unit`: `con` hoặc `cap`; số cặp không phải số cá lẻ. Các bảng nghiệp vụ khác để trống theo thiết kế.

## Kiểm thử và demo riêng trên MySQL sạch

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File scripts/test.ps1
powershell -NoProfile -ExecutionPolicy Bypass -File scripts/demo-test.ps1
# Xem lại dữ liệu demo, không seed lại:
docker compose exec -T web sh scripts/with-test-db.sh php spark demo:stock
```

Test yêu cầu `db-test`/tên DB kết thúc `_test` và DB trống; chạy migrate, rollback, migrate lại, seed, kiểm tra ràng buộc rồi dọn bảng test. Demo chạy sau test và để lại dữ liệu để xem. Wrapper chỉ ánh xạ kết nối CLI sang db-test, không dùng bootstrap `CI_ENVIRONMENT=testing` của PHPUnit cho Spark.

Nếu đã có dữ liệu demo và muốn chạy lại test, xóa riêng dữ liệu tmpfs của **db-test** bằng cách dừng container test, rồi chạy test (script tự khởi động lại). Lệnh này chỉ áp dụng cho service test dùng dữ liệu giả:

```powershell
docker compose --profile test stop db-test
powershell -NoProfile -ExecutionPolicy Bypass -File scripts/test.ps1
```

Không dùng `down -v` hoặc xóa volume dev. `setup-dev.ps1` vẫn không tự migrate/seed. CI hiện có chạy `scripts/test.ps1`, vì vậy test CSDL mới cũng nằm trong check `aquafish-ci`.

## Minh chứng chạy thực tế ngày 22/11/2026

- Docker: PHP 8.3.36, CodeIgniter 4.7.6, MySQL **8.4.13**, DB `aquafish_test`.
- `scripts/setup-dev.ps1`: thành công; Composer install/platform requirements và HTTP health 200.
- `scripts/test.ps1`: Composer validate/platform, lint PHP thành công; **3 tests, 28 assertions**; HTTP health 200.
- Kiểm tra 17 bảng + bảng migrations, 29 khóa ngoại, rollback/migrate lại, truy vấn 6 dòng, từ chối seed lần hai không đổi tồn; chặn FK không tồn tại (1452) và trùng khóa `(farm_id, sku_id)` (1062).
- `scripts/demo-test.ps1`: migration và DemoSeeder chạy thành công trên DB test sạch; `demo:stock` chạy truy vấn trong `database/demo-stock.sql` và cho kết quả:

| SKU | Đơn vị | Giá lẻ (VND) | Giá sỉ (VND) | Cao Lãnh | Sa Đéc |
| --- | --- | ---: | ---: | ---: | ---: |
| MOLLY-DEN-CON | con | 25000 | 20000 | 120 | 80 |
| MOLLY-DEN-CAP | cap | 45000 | 36000 | 35 | 20 |
| GUPPY-FR-CAP | cap | 120000 | 95000 | 0 | 25 |

Đây là nghiệm thu tích hợp schema/catalog, chưa phải nghiệm thu các luồng đơn hàng, thanh toán, phân bổ, B2B hoặc đối chiếu ERD/báo cáo/Figma. SQL gốc không định nghĩa CHECK cho số âm hay tập trạng thái; migration giữ nguyên, không tự bổ sung quy tắc TD chưa giao.
