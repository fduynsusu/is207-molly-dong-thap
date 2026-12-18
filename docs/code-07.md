# CODE-07 · SMTP, WebSocket và chuẩn bị server

CODE-07 cung cấp SMTP thử, WebSocket echo, cấu hình mẫu, hướng dẫn chạy lại và kết quả kiểm tra PHP/MySQL, HTTPS/WSS để bàn giao cho CODE-22. Các luồng nghiệp vụ được theo dõi tại CODE-10 (email B2B), CODE-14 (tra cứu Guest), CODE-19 (email giao dịch) và CODE-20 (thông báo quản trị).

## Chạy local

Từ thư mục gốc repo, mở Docker Desktop ở chế độ Linux containers rồi chạy PowerShell.

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File scripts/setup-dev.ps1
New-Item -ItemType Directory -Force build | Out-Null
powershell -NoProfile -ExecutionPolicy Bypass -File scripts/test-code07.ps1 |
    Tee-Object -FilePath build/code07-smoke.log
```

Script CODE-07 dùng `compose.code07.yaml` để chạy Mailpit, WebSocket echo và Caddy. Mỗi lần chạy gửi một thư thử mới và in phiên bản PHP cùng kết quả `SELECT VERSION()` từ MySQL. Log chạy lại nằm trong `build/`, được Git bỏ qua. Các cổng trên host chỉ bind `127.0.0.1`. Nếu chạy song song nhiều checkout, chọn `COMPOSE_PROJECT_NAME`, `WEB_PORT`, `CODE07_MAILPIT_PORT` và `CODE07_HTTPS_PORT` riêng trong `.env`.

- Mở inbox tại `http://127.0.0.1:8025/`, tìm tiêu đề `CODE-07 <mã>` xuất hiện trên terminal. CodeIgniter gửi SMTP đến `mailpit:1025` qua Docker network, Mailpit giữ thư trong inbox thử.
- Script gửi một chuỗi ngẫu nhiên tới WS nội bộ và tới WSS qua Caddy. Kết quả in từng URL và chuỗi echo. Caddy cũng chuyển tiếp `/health` sang CodeIgniter, nơi kiểm tra MySQL bằng `SELECT 1`.
- Caddy giữ chứng chỉ CA local trong volume. Smoke test tin cậy CA đó trong tiến trình kiểm thử và xác minh hostname. Có thể kiểm tra thêm từ máy host bằng các lệnh sau.

```powershell
$files = @('-f', 'compose.yaml', '-f', 'compose.code07.yaml')
$caFile = Join-Path ([IO.Path]::GetTempPath()) ('aquafish-code07-' + [guid]::NewGuid() + '.crt')
docker compose @files exec -T tls cat /data/caddy/pki/authorities/local/root.crt |
    Set-Content -Encoding ascii $caFile
# curl của Windows dùng Schannel. CA local không phát danh sách thu hồi.
curl.exe --fail --ssl-no-revoke --cacert $caFile https://localhost:8443/health
Remove-Item -LiteralPath $caFile
```

Đổi `8443` nếu đã đổi `CODE07_HTTPS_PORT`. Sau khi thu minh chứng, dừng dịch vụ thử và trả web về cấu hình ban đầu bằng `docker compose @files stop tls websocket mailpit` rồi `docker compose up -d web`. Volume MySQL dev được giữ lại.

## Bàn giao môi trường cho CODE-22

- Chọn server hỗ trợ PHP 8.3 và MySQL 8.4 theo bộ phiên bản repo. Server cần chạy được tiến trình WebSocket lâu dài và reverse proxy có HTTP Upgrade. Dùng PHP-FPM hoặc Apache cho ứng dụng, đặt document root là `public/`, cấp quyền ghi cho `writable/` và kiểm tra `composer check-platform-reqs` sau khi cài bằng `composer install --no-dev`.
- Điền các giá trị triển khai theo [env.server.example](../infra/code07/env.server.example) vào `.env` bị Git bỏ qua hoặc kho bí mật. Dùng tài khoản MySQL riêng của ứng dụng và SMTP sandbox hoặc nhà cung cấp gửi thử qua TLS. Giữ mật khẩu, khóa TLS, log chứa thông tin riêng và ảnh chụp credential ngoài Git.
- Dùng [Caddyfile.server.example](../infra/code07/Caddyfile.server.example) cho Caddy. Đặt `AQUAFISH_DOMAIN` thành domain thật và `AQUAFISH_APP_UPSTREAM`, `AQUAFISH_WS_UPSTREAM` thành địa chỉ `host:port` nội bộ của web và dịch vụ WebSocket. Trỏ DNS và mở TCP 80/443 để Caddy cấp chứng chỉ công khai. Chỉ công khai proxy, giữ MySQL và upstream trong mạng riêng. Ví dụ proxy chuyển nguyên đường dẫn `/ws` đến upstream, nên dịch vụ WS cần xử lý đường dẫn đó. Khi dùng thông báo nghiệp vụ, upstream phải xác thực kết nối và kiểm tra Origin trước khi nhận phiên.
- Khi có máy chủ, chạy `php -v` và `composer check-platform-reqs` trong môi trường PHP của ứng dụng. Dùng tài khoản DB ứng dụng chạy `SELECT VERSION()` với MySQL đích. Chạy `caddy validate --config Caddyfile --adapter caddyfile` sau khi nạp ba biến môi trường của mẫu. Chỉ lưu phiên bản và kết quả kiểm tra vào log bàn giao.
- Từ máy khách, kiểm tra HTTPS `/health` trả HTTP 200 với `status: ok` và WSS trả đúng thông điệp thử qua proxy. Nếu môi trường kiểm thử có endpoint echo qua `/ws`, có thể chạy lại trình kiểm tra sau với domain thực. Probe xác minh chuỗi tin cậy và hostname bằng CA của Node. Với CA nội bộ, cung cấp chứng chỉ CA công khai qua `NODE_EXTRA_CA_CERTS` trong container kiểm thử.

```powershell
$files = @('-f', 'compose.yaml', '-f', 'compose.code07.yaml')
docker compose @files run --rm --no-deps -T --build websocket node smoke.mjs `
    https://shop.example.test/health wss://shop.example.test/ws
```

- Kiểm tra SMTP sandbox trên server bằng `php spark code07:mail` kèm địa chỉ hộp thư thử, rồi đối chiếu mã trên terminal với tiêu đề và nội dung thư trong inbox. Ghi ngày, môi trường/URL, phiên bản PHP/MySQL, kết quả HTTPS/WSS và mã thư vào biên bản CODE-22.

## Minh chứng

| Môi trường | Phạm vi | Kết quả |
| --- | --- | --- |
| Local Docker · 04/12/2026 | CodeIgniter → SMTP → Mailpit, WS echo, HTTPS `/health` và WSS qua Caddy với CA local | Đạt với PHP 8.3.36, MySQL 8.4.13, Node 24.15.0, Caddy 2.10.2 và Mailpit 1.27.4. |
| Mẫu Caddy cho server · 04/12/2026 | Kiểm tra mẫu với domain và upstream giả lập | `caddy validate` trả `Valid configuration`. |
| Server nhóm | PHP/MySQL, HTTPS/WSS với chứng chỉ của máy chủ và SMTP sandbox | Chờ địa chỉ máy chủ/domain và cấu hình kiểm thử để chạy ca trên môi trường đích. |

Kết quả từ `scripts/test-code07.ps1` trên project `aquafish_code07_review`:

```text
PHP runtime: 8.3.36
MySQL server: 8.4.13
SMTP received: CODE-07 7b2fe502f6799e3a / code07@example.test / 4VgiQhVveXSMaPSESVzrbY
WebSocket echo OK: ws://127.0.0.1:8081/__code07/ws / CODE-07 1ae92cac-233d-4866-bd04-2d7d6449df0b
HTTPS + MySQL OK: https://code07.test:8443/health / HTTP 200 {"status":"ok"}
WebSocket echo OK: wss://code07.test:8443/__code07/ws / CODE-07 2b024301-6a7c-48ad-a0a0-813e4ed69886
```

Từ máy host, `https://localhost:18443/health` trả `status: ok` khi dùng CA local. Probe với hai URL cũng qua HTTPS/WSS local khi nạp CA và trả mã `1` với URL không mã hóa hoặc CA chưa được tin cậy. Lệnh mail từ chối địa chỉ sai với mã `1`. `scripts/test.ps1` qua kiểm tra Composer, lint PHP, HTTP smoke và PHPUnit (`3 tests, 28 assertions`).

Tham khảo [SMTP của Mailpit](https://mailpit.axllent.org/docs/configuration/smtp/) và [reverse proxy của Caddy](https://caddyserver.com/docs/caddyfile/directives/reverse_proxy).
