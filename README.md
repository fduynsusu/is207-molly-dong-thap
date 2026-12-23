# AquaFish · Trại cá Molly Đồng Tháp

Đồ án học phần **IS207 – Phát triển ứng dụng Web**: xây dựng website bán cá cảnh cho Trại cá Molly Đồng Tháp, với catalog chung và tồn kho riêng tại từng trại thành viên.

> **Trạng thái ngày 22/11/2026:** đã tích hợp schema MySQL TD bàn giao (17 bảng, 29 khóa ngoại), migration, DemoSeeder và kiểm thử DB sạch/rollback. Xem [hướng dẫn CSDL và minh chứng](database/README.md). Xem trạng thái CI trên PR trước khi tích hợp vào main.

## 1. Tổng quan dự án

Phiên bản V1 ưu tiên cá **Guppy và Molly**, quản lý sản phẩm theo SKU và quy cách bán (con, cặp hoặc bộ). Khách đặt hàng trên một catalog chung; hệ thống chọn trại cung ứng dựa trên địa chỉ nhận và khả năng đáp ứng đơn.

Các nhóm sử dụng:

| Nhóm | Phạm vi |
| --- | --- |
| Guest | Xem sản phẩm, dùng giỏ, đặt hàng không cần tài khoản và tra cứu đơn sau xác minh. |
| Customer | Mua hàng, lưu thông tin và xem lịch sử đơn của mình. |
| Admin trại | Xác nhận nguồn, quản lý tồn và xử lý phần việc trong phạm vi trại được giao. |
| Admin tổng | Quản lý dữ liệu chung, duyệt hồ sơ B2B, điều phối nhiều trại và xử lý ngoại lệ. |

**B2B là loại giao dịch, không phải vai trò tài khoản.** Guest và Customer đều có thể gửi hồ sơ cơ sở kinh doanh để được xác minh quyền mua giá sỉ.

## 2. Phạm vi V1

- Trang chủ, catalog, phân trang, tìm kiếm, bộ lọc và chi tiết sản phẩm.
- Đăng ký, đăng nhập, hồ sơ Customer; giỏ hàng và checkout cho cả Guest.
- Giá B2C/B2B, ưu đãi, đặt cọc và ghi nhận thanh toán đã xác minh.
- Chọn trại đủ hàng gần nhất; Admin tổng điều phối gom nhiều trại khi cần.
- Quản lý SKU, tồn theo trại, đơn hàng, lịch sử xử lý và thống kê theo quyền.
- Email giao dịch, tra cứu đơn Guest và in đơn/phiếu chuẩn bị hàng.
- WebSocket có xác thực cho thông báo theo yêu cầu triển khai. Môi trường thử kết nối có trong [CODE-07](docs/code-07.md).

V1 dùng COD hoặc chuyển khoản, **xác minh thanh toán thủ công**. Chưa tích hợp thanh toán VNPAY/MoMo thực tế, sổ công nợ B2B hoặc đối soát nội bộ giữa các trại. AI tư vấn cá là hướng mở rộng, không can thiệp vào giá, tồn kho hay xác nhận thanh toán.

## 3. Quy tắc nghiệp vụ cần giữ thống nhất

Các quy tắc dưới đây bám báo cáo và tab Feedback Chương 4; mọi thay đổi phải đồng bộ tài liệu, CSDL, giao diện và kiểm thử.

| Nội dung | Quy tắc |
| --- | --- |
| Giá B2C | Tính trên tiền hàng trước phí giao: dưới 1.000.000đ giảm 0%; từ 1.000.000đ đến dưới 5.000.000đ giảm 10%; từ 5.000.000đ giảm 25%. |
| Giá B2B | Giá sỉ theo SKU, chỉ áp dụng sau khi xác minh hồ sơ và quyền sử dụng tại checkout; không cộng ưu đãi B2C. |
| Hồ sơ B2B | Chờ xác minh → Cần bổ sung / Đã duyệt / Từ chối. Customer kiểm tra liên kết tài khoản; Guest xác minh qua email đăng ký hồ sơ. |
| Cọc | 30% tiền hàng sau giảm, chưa gồm phí giao; hạn gốc 24 giờ từ lúc đặt. Quy tắc làm tròn đến nghìn được BD cụ thể hóa trong mục 4.5. |
| Phí giao | Hiển thị dự kiến khi chưa chốt nguồn. Khách xác nhận phí mới trước khi nhận hướng dẫn cọc nếu phí thay đổi. Đơn gom tính chặng giao đến khách từ trại đầu mối. |
| Chọn nguồn | Xếp trại theo Haversine; ưu tiên trại gần nhất đủ toàn bộ SKU và số lượng. Không trại nào đủ thì Admin tổng chọn nguồn và trại đầu mối. |
| Tồn kho | Đơn chờ chưa giữ/trừ tồn. Khi xác nhận, dùng transaction và `SELECT ... FOR UPDATE`; kiểm tra, trừ tồn và ghi lịch sử đúng một lần. Thiếu một nguồn hoặc gặp lỗi thì rollback toàn bộ. |
| Đổi nguồn | Chỉ đổi theo luồng thông thường trước khi trừ tồn. Sau khi trừ tồn, xử lý qua ngoại lệ/hủy và đối soát tồn đã trừ. |
| Nguồn chậm | Sau 12 giờ chưa xác nhận thì cảnh báo Admin tổng. Chỉ hướng dẫn chuyển cọc khi nguồn đã xác nhận, phí đã chốt và đơn còn hạn. |
| Quá hạn cọc | Giữ hạn gốc. Nguồn chưa xác nhận hoặc xác nhận sau hạn: tạm dừng hướng dẫn chuyển cọc; Admin liên hệ, đóng đơn cũ và tạo đơn mới nếu khách tiếp tục. Nguồn đã xác nhận nhưng cọc thiếu/chưa xác minh: Admin đối soát trước khi quyết định tiếp tục hay đóng đơn. |
| Trạng thái | Tách `orders.status` và `orders.payment_status`. Chỉ chuẩn bị/gửi khi nguồn đã xác nhận và cọc đã xác minh đủ. |
| Tra cứu Guest | Mã đơn + mã bí mật gửi email, hiệu lực 72 giờ. Lưu `access_token_hash`, `access_token_expires_at`; giới hạn 5 lần sai/15 phút/IP. Gửi lại mã làm mã cũ hết hiệu lực, có giới hạn gửi và phản hồi chung. |
| Hủy/hoàn | Bên bán hủy hoặc khách hủy trước bàn giao: hoàn cọc thực nhận. Khách chủ động hủy sau bàn giao: xử lý cọc theo điều kiện đã thông báo và chấp thuận. Hoàn tiền và hoàn tồn là hai xử lý riêng. |
| Nhập lại tồn | Trước bàn giao chỉ hoàn phần đã trừ và còn ở trại. Sau bàn giao chỉ nhập phần thực nhận, đã kiểm tra đủ điều kiện. |
| Bảo vệ thao tác | Kiểm tra quyền tại máy chủ, CSRF và chống ghi lặp cho tạo đơn, ghi khoản thu, cập nhật tồn. |

Công thức theo dõi tiền:

```text
Cọc còn thiếu = max(0, cọc yêu cầu − tiền cọc đã xác minh)
Tổng còn phải trả = tiền hàng sau giảm + phí giao đã xác nhận
                   − tổng tiền đã xác minh cho đơn
```

Ví dụ nghiệm thu: tiền hàng sau giảm 300.000đ, phí giao 30.000đ, đã xác minh cọc 50.000đ → cọc yêu cầu 90.000đ, cọc thiếu 40.000đ, tổng còn phải trả 280.000đ.

## 4. Công nghệ đã khóa

| Thành phần | Phiên bản/cấu hình |
| --- | --- |
| Framework | CodeIgniter **4.7.6** từ App Starter; phiên bản cài thực tế nằm trong `composer.lock`. |
| Runtime | PHP **8.3.36**, CLI Debian Bookworm; image khóa bằng digest trong Dockerfile. |
| CSDL | MySQL **8.4.13** (nhánh LTS 8.4); image khóa bằng digest trong Compose. |
| Composer | **2.11.2**, lấy từ image chính thức đã khóa digest. |
| Kiểm thử | PHPUnit **10.5.66** theo lock; MySQL test nằm trong container riêng. |
| Frontend | HTML, CSS, JavaScript/jQuery, Ajax; màn nghiệp vụ sẽ theo Figma đã rà soát. |
| Máy Windows | Git, Docker Desktop chạy Linux containers qua WSL2; Docker Compose v2.20+; PowerShell 5.1 hoặc 7. |
| CI | GitHub Actions, job `aquafish-ci`; chạy cùng script PowerShell và Compose như local. |

Máy thành viên không cần cài PHP, Composer hoặc MySQL riêng. Không sử dụng PHP/MySQL của XAMPP cho môi trường chung. Chỉ leader cập nhật phiên bản/phụ thuộc có chủ đích và kiểm tra lại trước khi đổi lock/digest.

Nguồn framework: [App Starter và Composer](https://codeigniter.com/user_guide/installation/installing_composer.html), [yêu cầu hệ thống](https://codeigniter.com/user_guide/intro/requirements.html). File LICENSE đi kèm giữ thông tin bản quyền MIT của App Starter.

## 5. Tiến độ môi trường

| Bước | Trạng thái |
| --- | --- |
| 1. Kiểm tra công cụ/quyền và phiên bản | Docker/WSL2 hoạt động; khóa bộ phiên bản ở mục 4. GitHub Rulesets trả 403 yêu cầu nâng gói cho repo private; chưa xác nhận khóa quyền main. |
| 2. Dựng môi trường tối thiểu | Có app, Docker, env mẫu, script, lock và `/health`; đã chạy local với MySQL trống. |
| 3. CI trên PR khởi tạo | Có workflow `aquafish-ci`; xem kết quả thực tế tại Pull Requests/Actions, không coi việc có YAML là CI đã xanh. |
| 4. Bàn giao và thử quyền | Chờ một thành viên khác clone, cài, review và kiểm tra quyền Write. Chưa nghiệm thu khóa main. |
| 5. Schema/migration/seed | Đã tích hợp SQL TD cung cấp ngày 22/11/2026, migration và demo tồn kho hai trại; đã chạy MySQL 8.4.13 sạch và rollback. Đối chiếu ERD/mục 4.5 thuộc review của TD/BD. |

Sau bước 4, thành viên làm feature song song. Các luồng cần CSDL thật bắt đầu sau bước 5. Xem [hướng dẫn và minh chứng SMTP, WebSocket, HTTPS/WSS](docs/code-07.md).

## 6. Cài và chạy local

### Cài lần đầu

1. Cài Git và Docker Desktop; bật WSL2/Linux containers, mở Docker Desktop và chờ engine sẵn sàng.
2. Clone repo và checkout nhánh chứa môi trường nếu PR chưa merge vào main.
3. Trong PowerShell chạy:

```powershell
git clone https://github.com/fduynsusu/is207-molly-dong-thap.git
cd is207-molly-dong-thap
# Chỉ cần khi PR môi trường chưa được merge:
git switch chore/environment-foundation
Copy-Item .env.example .env
powershell -NoProfile -ExecutionPolicy Bypass -File scripts/setup-dev.ps1
```

Nếu main đã có môi trường, dùng main cập nhật làm gốc nhánh mới. Trên Linux/CI dùng `pwsh -File scripts/setup-dev.ps1`.

Script tự tạo `.env` nếu chưa có, build PHP, đợi MySQL, chạy `composer install` trong container và kiểm tra platform requirements trước khi mở web. Chạy lại script giữ nguyên `.env`, DB và volume; không import SQL, migrate hay seed.

Để nạp catalog, tài khoản và dữ liệu minh họa cho các màn hình quản trị trên một database mới, xem [hướng dẫn dữ liệu demo admin](docs/ADMIN_DEMO_DATA.md). Source ZIP từ GitHub không chứa MySQL volume.

- App: **http://localhost:8080/**
- Health: **http://localhost:8080/health**, trả `{"status":"ok"}` khi DB sẵn sàng; lỗi DB trả HTTP 503 với `{"status":"unavailable"}`.
- Trang gốc hiện là trang chào của CodeIgniter, chưa phải giao diện cửa hàng.
- Chỉ bind web vào localhost. MySQL không publish cổng ra máy host; ứng dụng kết nối service `db:3306`.
- `.env.example` chỉ chứa mật khẩu dev giả; không dùng cho production. Không commit `.env`, log, upload hay dump cá nhân.
- Các biến bắt đầu `DB_` trong `.env` được Compose ánh xạ vào cấu hình CodeIgniter. Không sửa `app/Config/Database.php` để điền mật khẩu riêng.

### Kiểm thử

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File scripts/test.ps1
```

Script khởi động `db-test`, kiểm tra Composer/lock/platform, lint PHP, chạy PHPUnit với `phpunit.xml.dist` và smoke test HTTP. Bộ test gồm health và migration/seed trên MySQL test sạch: 17 bảng, 29 khóa ngoại, rollback/migrate lại, khóa chính kép và từ chối seed lại. Chạy test trước demo; nếu đã demo, dừng riêng `db-test` để xóa dữ liệu tmpfs của test trước khi chạy test lại (xem database/README.md).

DB dev là `aquafish`, DB test là `aquafish_test`, ở hai container riêng. DB test dùng tmpfs, dữ liệu sẽ mất khi dừng container; DB dev dùng volume bền vững. Bộ test nền kiểm tra 200 khi DB sẵn sàng và 503 không lộ thông tin kết nối khi DB lỗi.

### Các lệnh thường dùng

```powershell
docker compose ps
docker compose logs -f --tail 100 web db
docker compose exec web php spark routes
docker compose exec web composer install
docker compose exec web composer check-platform-reqs
docker compose --profile test stop db-test
docker compose --profile test down
```

`down` giữ volume DB dev và vendor. Không thêm `-v` khi cần giữ dữ liệu. Chỉ xóa volume khi đã xác định rõ dữ liệu có thể bỏ.

Sau khi `git fetch origin` và `git merge origin/main` trên nhánh feature đã commit, chạy lại setup nếu cấu hình/lock thay đổi rồi chạy test. Các lệnh Composer ở host không dùng vendor trong named volume; dùng `docker compose exec web ...`.

### Trùng cổng hoặc chạy hai bản

Mỗi bản checkout/worktree có `.env` riêng. Ở bản thứ hai đổi:

```dotenv
COMPOSE_PROJECT_NAME=aquafish_member2
WEB_PORT=8081
```

Sau đó chạy setup trong bản thứ hai; mở **http://localhost:8081/**. Volume được Compose đặt theo project, nên DB và vendor độc lập. Không tự đặt `container_name` hoặc tên volume toàn cục dùng chung.

Nếu thay đổi tên DB/mật khẩu trong `.env` sau khi DB đã khởi tạo, MySQL không tự đổi tài khoản trong volume cũ. Đổi cổng không cần đổi DB credentials. Với môi trường mới, chọn project khác; với DB đang có dữ liệu, cập nhật tài khoản có chủ đích và sao lưu trước.

### Cấu trúc nền

```text
app/                       MVC của CodeIgniter; chưa có nghiệp vụ
  Config/Routes.php        / và /health
  Controllers/Health.php   SELECT 1; phản hồi 200/503
public/                    Document root
writable/                  Log/cache/session, cần quyền ghi
scripts/
  setup-dev.ps1            Dựng và chạy lại môi trường, giữ dữ liệu
  test.ps1                 Lint + PHPUnit + HTTP smoke
  common.ps1               Kiểm tra Docker và mã thoát
  lint.php / smoke.php     Kiểm tra dùng chung local/CI
tests/Feature/HealthTest.php
compose.yaml / Dockerfile  PHP + MySQL dev + MySQL test
.env.example               Cấu hình local mẫu
composer.json / composer.lock
phpunit.xml.dist
.github/workflows/pr-ci.yml
.github/pull_request_template.md
```

`database/schema.sql` giữ SQL TD bàn giao; migration nghiệp vụ và `DemoSeeder` đã tích hợp. Xem [lệnh migrate/seed/demo và minh chứng](database/README.md). Baseline chỉ dùng một lần cho DB mới; DB đang có dữ liệu chỉ chạy migration tăng dần. Không nạp lại schema lên DB hiện hữu.

## 7. Phân công

| Phụ trách | Công việc |
| --- | --- |
| Leader | Môi trường, README/script, CI, Rulesets, tích hợp schema/seed và merge PR. |
| TD | Mục 4.3: ERD, DBML, từ điển dữ liệu, schema; đối chiếu transaction, khóa và ràng buộc chống ghi lặp. |
| BD | Mục 4.1, 4.2, 4.5: MVC, Use Case, Activity, quy tắc nghiệp vụ; cụ thể hóa phí giao và làm tròn tiền. |
| XQ | Mục 4.4: sitemap, Figma desktop/mobile, view và trạng thái giao diện. |
| Thành viên được chọn | Thử clone sạch trên máy khác, kiểm tra quyền Write và review PR của leader khi yêu cầu approval được bật. |

Dùng tên viết tắt theo kế hoạch/PCCV; phân công feature cụ thể qua Issues. Chỉ cập nhật hoàn thành sau review và có minh chứng.

## 8. Quy trình Git và Pull Request

Mỗi Issue dùng một nhánh riêng. Ví dụ dưới đây chỉ minh họa tên nhánh; thay `12-guest-lookup` bằng Issue thực tế.

```powershell
git fetch origin
git switch -c feat/12-guest-lookup origin/main
# Làm việc, kiểm thử và commit thay đổi
git push -u origin feat/12-guest-lookup
```

Khi main thay đổi, commit phần đang làm rồi cập nhật nhánh:

```powershell
git fetch origin
git switch feat/12-guest-lookup
git merge origin/main
```

Nếu conflict: xem `git status`, phối hợp người sửa cùng file, xử lý trên nhánh feature, add/commit và chạy lại test trước khi push. Có thể dùng `git merge --abort` để hủy lần merge đang xử lý. Với SQL, TD kiểm tra thứ tự migration và chạy thử DB sạch.

PR vào `main` cần có:

- `Closes #<issue>`, phạm vi thay đổi và hướng dẫn test.
- Ảnh với thay đổi UI; ghi chú migration và ảnh hưởng đến luồng mục 4.5.
- Nhánh đã cập nhật với main, hết conflict, review hợp lệ và CI xanh.

Leader dự kiến squash merge theo lượt, cập nhật Issue và dọn nhánh sau merge. Khi bật yêu cầu 1 approval, PR do leader mở phải được người khác review.

### Chính sách main dự kiến

- Ruleset A: hạn chế cập nhật main; chỉ leader có bypass A.
- Ruleset B độc lập, không bypass: bắt buộc PR, 1 approval khác tác giả, hủy approval cũ khi thay đổi, giải quyết hội thoại, check `aquafish-ci` và strict up-to-date; chặn force push/xóa main.
- Tắt auto-merge. Workflow YAML chỉ cung cấp check, không tự khóa quyền merge.
- Kiểm tra ngày 13/11/2026: API Rulesets trả 403 với thông báo cần nâng GitHub Pro cho repo private; API branch protection không được integration cho truy cập. Chưa xác nhận khóa kỹ thuật main. Tạm tuân thủ bằng quy ước review/CI. Giữ repo private; nâng gói hoặc chuyển tổ chức cần nhóm thống nhất.

## 9. Kiểm thử và bàn giao

Theo tab **Nghiệm thu** trong kế hoạch, cần lưu kết quả thực tế và link commit/PR/ảnh:

- **MT-01–02:** clone sạch; hai bản cùng máy có project, cổng, DB/volume độc lập.
- **GH-01–03:** quyền push/merge main, PR conflict, CI đỏ và main đi trước.
- **AQ-01–02:** Guest hết hạn/cấp lại mã và quyền checkout B2B.
- **AQ-03–04:** rollback đơn gom thiếu một nguồn; mốc 12h/24h và hai tình huống quá hạn cọc.
- **AQ-05–06:** tính cọc, chống ghi khoản thu lặp; hủy/hoàn trước và sau bàn giao.
- **BB-01:** đồng bộ mục 4.5, ERD/Excel/schema và Figma trước khi cập nhật PCCV.

Dùng đồng hồ giả để kiểm thử các mốc 12h, 24h và 72h. Chưa ghi ca nào đạt nếu chưa chạy và lưu bằng chứng.

Bàn giao dự kiến gồm mã nguồn, hướng dẫn cài sạch, cấu hình mẫu, schema/migration/seed, báo cáo, bộ kiểm thử và minh chứng server. Khi công bố cần môi trường PHP/MySQL/WebSocket phù hợp, HTTPS/WSS, tắt debug và hướng dẫn sao lưu/khôi phục. Hiện chưa có URL production được xác nhận.

## 10. Tài liệu nhóm

- [Kế hoạch môi trường GitHub – 4 tab kế hoạch, file, nhánh/merge và nghiệm thu](https://docs.google.com/spreadsheets/d/1ol4qbwt9EPfhgiASGce8KApMWHaiY556E5zjG18osrE/edit?gid=1587549801#gid=1587549801)
- [Báo cáo đồ án IS207](https://docs.google.com/document/d/1L5jBLwgzi4xoKmUbRbCFvAKUPb9QRRwhwgTc6S9Sx10/edit)
- [Feedback Chương 4 – quy tắc nghiệp vụ và phần cần đồng bộ](https://docs.google.com/document/d/1L5jBLwgzi4xoKmUbRbCFvAKUPb9QRRwhwgTc6S9Sx10/edit?tab=t.8btcbu3n4471)
- [GitHub Issues – chia việc và theo dõi minh chứng](https://github.com/fduynsusu/is207-molly-dong-thap/issues)

README cập nhật ngày **13/11/2026**. Lệnh setup/test đã được chạy trên máy phát triển; nghiệm thu trên máy thành viên khác và các ca quyền GitHub vẫn cần bằng chứng riêng.
