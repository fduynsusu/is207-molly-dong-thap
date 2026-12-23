# CODE-20 · Thông báo quản trị bằng WebSocket

## Phạm vi

CODE-20 bổ sung kênh WebSocket xác thực cho Admin để nhận cập nhật sau khi thao tác điều phối, xác nhận nguồn, từ chối nguồn hoặc đổi nguồn ngoại lệ đã lưu thành công. Kênh được giới hạn theo `account:<id>`, `farm:<id>` và `role:SUPER_ADMIN`.

## Cấu trúc

- `app/Libraries/AdminNotificationService.php`: phát hành token HMAC ngắn hạn, tạo snapshot đơn hàng và gọi gateway nội bộ sau commit.
- `app/Commands/AdminNotificationOverdue.php`: quét đơn chưa thanh toán đã quá hạn đặt cọc và phát sự kiện `DEPOSIT_OVERDUE`.
- `app/Controllers/AdminAllocationController.php`: phát sự kiện sau các thao tác điều phối đã thành công.
- `infra/code07/websocket/server.mjs`: xác thực token, lọc kênh, broadcast, lưu snapshot mới nhất và heartbeat.
- `compose.code07.yaml`: cấu hình secret, URL gateway và cổng local `8081`.
- `app/Views/admin/allocations/index.php`: bảng thông báo vận hành, tự reconnect với backoff và hiển thị snapshot sau khi kết nối lại.

## Vận hành

```text
docker compose -f compose.yaml -f compose.code07.yaml up -d --build --wait websocket web
docker compose exec -T web php spark code20:notify-overdue
```

`CODE20_WS_SECRET` phải được đặt cùng giá trị cho `web` và `websocket`, không commit secret thật vào Git. Client không thể tự chọn kênh trái quyền vì gateway chỉ gửi sự kiện khi token có channel tương ứng.

## Giới hạn đã ghi nhận

Snapshot mới nhất được giữ trong bộ nhớ của gateway và được gửi lại khi client reconnect. Khi gateway khởi động lại, cần phát lại các sự kiện trạng thái từ nghiệp vụ hoặc chạy lại command quá hạn. Đây là chủ ý của CODE-20 để không thay đổi schema TD hiện tại.
