# AquaFish · Trại cá Molly Đồng Tháp

Đồ án học phần **IS207 – Phát triển ứng dụng Web**: xây dựng website bán cá cảnh cho Trại cá Molly Đồng Tháp, với catalog chung và tồn kho riêng tại từng trại thành viên.

> **Trạng thái ngày 13/11/2026:** dự án đang chuẩn bị môi trường phát triển. Repo hiện có tài liệu khởi đầu; chưa có mã ứng dụng, Docker Compose, schema, script cài đặt hay CI. Nội dung triển khai bên dưới là kế hoạch của nhóm, chưa phải hướng dẫn cài đặt đã nghiệm thu.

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
- WebSocket có xác thực cho thông báo theo yêu cầu triển khai; môi trường được bổ sung khi làm chức năng.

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

## 4. Công nghệ và môi trường dự kiến

| Thành phần | Kế hoạch |
| --- | --- |
| Backend | CodeIgniter 4 theo MVC, khởi tạo bằng App Starter. |
| Runtime | PHP 8.3; khóa phiên bản image cụ thể sau khi thử build. |
| CSDL | MySQL 8.4, InnoDB cho bảng có transaction và khóa ngoại. |
| Frontend | HTML, CSS, JavaScript/jQuery, Ajax; giao diện theo Figma đã rà soát. |
| Môi trường | Git, Docker Desktop/WSL2 trên Windows, Docker Compose. Mỗi máy có DB và volume riêng. |
| Phụ thuộc | Composer chạy trong môi trường Docker; commit `composer.lock`, dùng `composer install` ở local và CI. |
| Kiểm thử | PHPUnit tương thích với framework; CI GitHub Actions với check `aquafish-ci`. |
| Email dev | Bổ sung Mailpit hoặc adapter giả khi triển khai luồng email; giao diện hộp thư chỉ bind localhost. |

Đây là bộ phiên bản đề xuất trong kế hoạch. Leader chốt phiên bản framework, image PHP và Composer sau khi kiểm tra tương thích. Không mặc định sử dụng XAMPP làm môi trường chung.

## 5. Lộ trình dựng môi trường

| Bước | Công việc | Điều kiện hoàn thành |
| --- | --- | --- |
| 1 | Leader kiểm tra quyền repo private, gói GitHub, Actions, Rulesets và chốt phiên bản. | Ghi rõ khả năng khóa main và bộ phiên bản dùng chung. |
| 2 | Tạo app mẫu, Dockerfile, Compose, env mẫu, script và README; thử với MySQL trống. | Clone sạch chạy được app; `GET /health` trả 200 khi DB sẵn sàng, 503 khi DB lỗi. |
| 3 | Mở PR khởi tạo; chạy lint PHP và smoke test trên merge ref. | Check `aquafish-ci` xanh trước khi chọn làm check bắt buộc. |
| 4 | Cấu hình khóa main; một thành viên thử cài, push nhánh, mở/review PR và thử quyền. | Có bằng chứng chạy lại thành công và kiểm tra quyền thực tế. |
| 5 | TD bàn giao schema; leader tích hợp baseline, migration, seed và mở rộng CI. | Kiểm thử DB mới và DB đã có dữ liệu; các luồng cần schema thật bắt đầu. |

**Mốc làm song song:** sau bước 4, thành viên làm trên nhánh riêng theo README. Chức năng phụ thuộc CSDL nghiệp vụ bắt đầu khi schema ở bước 5 sẵn sàng.

## 6. Bắt đầu và hướng dẫn cài đặt

Hiện tại có thể clone repo để đọc tài liệu:

```powershell
git clone https://github.com/fduynsusu/is207-molly-dong-thap.git
cd is207-molly-dong-thap
```

**Chưa có bộ cài để chạy ứng dụng.** Khi hoàn tất bước 2, leader sẽ bổ sung và thử lại quy trình sau trên máy của một thành viên khác:

1. Kiểm tra Git, Docker Desktop/WSL2 và Docker Compose.
2. Copy cấu hình bằng `Copy-Item .env.example .env`; hướng dẫn URL, cổng và thông tin DB dev giả.
3. Build/khởi động bằng `docker compose up -d --build`; web đợi DB healthcheck, app kết nối qua service `db`.
4. Chạy `composer install` và `composer check-platform-reqs` trong service PHP đã được chốt.
5. Xác nhận URL local và `/health`; ghi lệnh xem log và chạy test thực tế.
6. Ở bước 5, bổ sung khởi tạo DB mới, migration, seed và DB test riêng.
7. Ghi cách đổi cổng, Compose project/volume riêng khi chạy nhiều bản, và cập nhật nhánh.

Tên service PHP, cổng mặc định, URL local, biến env và lệnh script sẽ được ghi sau khi có cấu hình thật. Không dùng các bước dự kiến này làm bằng chứng đã cài thành công.

### Các file sẽ bổ sung

| File/nhóm file | Mục đích |
| --- | --- |
| `compose.yaml`, `Dockerfile` | Runtime chung, MySQL healthcheck, cổng local và volume theo Compose project. |
| `composer.json`, `composer.lock` | Framework, PHPUnit và phiên bản phụ thuộc. |
| `.env.example`, `.gitignore`, `.gitattributes` | Cấu hình mẫu, loại dữ liệu riêng khỏi Git và chuẩn hóa LF. |
| `app/Config/Routes.php`, Health controller | `GET /health` chạy `SELECT 1`, không lộ thông tin kết nối. |
| `scripts/setup-dev.ps1`, `scripts/test.ps1` | Cài/chạy lại và kiểm thử; setup giữ dữ liệu dev. |
| `database/schema.sql`, `app/Database/Migrations/` | Baseline và thay đổi CSDL tăng dần. |
| `app/Database/Seeds/DemoSeeder.php` | Dữ liệu giả: SKU, trại, tồn, khách, B2B và đơn mẫu. |
| `phpunit.xml.dist`, `tests/` | Smoke test, kiểm tra DB và test nghiệp vụ theo PR. |
| `.github/workflows/pr-ci.yml` | Check `aquafish-ci`, xuất log khi lỗi. |
| `.github/pull_request_template.md` | Liên kết Issue, nội dung thay đổi và bằng chứng test. |

Baseline `schema.sql` chỉ dùng một lần cho DB mới; DB đã có dữ liệu chỉ chạy migration mới. Không nạp lại schema lên DB hiện hữu. Không commit `.env`, `vendor/`, dữ liệu upload, log/cache runtime hoặc dump local. DB test có tên riêng và dùng dữ liệu giả.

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
- Kiểm tra gói và Settings của repo private trước khi cam kết. Nếu chưa cấu hình/kiểm thử được, ghi rõ đang tuân thủ bằng quy ước và chưa nghiệm thu khóa kỹ thuật. Giữ repo private; phương án chuyển tổ chức cần nhóm thống nhất.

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

README được cập nhật theo kế hoạch đã đọc ngày **13/11/2026**. Sau PR dựng môi trường, cần thay phần cài đặt dự kiến bằng lệnh đã chạy thành công.
