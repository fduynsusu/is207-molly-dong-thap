# Dữ liệu demo cho khu vực quản trị

Sau khi khởi động Docker, chạy trong thư mục dự án:

```powershell
docker compose exec -T web php spark migrate
docker compose exec -T web php spark db:seed CatalogDemoSeeder
docker compose exec -T web php spark db:seed AuthDemoSeeder
docker compose exec -T web php spark db:seed CatalogUiExpansionSeeder
docker compose exec -T web php spark db:seed AdminShowcaseSeeder
```

`AdminShowcaseSeeder` tạo 10 đơn có mã bắt đầu `AQ-DEMO-ADMIN-`: 5 đơn chờ xác nhận nguồn và 5 đơn đã hủy, đã hoàn cọc. Dữ liệu này xuất hiện tại **Điều phối đơn**, **Khoản thu**, **Hủy đơn & hoàn trả** và **Thống kê**. Seeder cũng tạo 8 hội thoại chờ nhân viên ở **Hỗ trợ khách hàng**. Các thông tin này là dữ liệu minh họa, không phải giao dịch thật.

Seeder chỉ chạy ngoài production và có thể chạy lại mà không tạo trùng các bản ghi demo. Nó không xóa hay ghi đè đơn hàng và hội thoại hiện có. Database MySQL không nằm trong ZIP source code; cần chạy các lệnh trên khi dùng một database mới.
