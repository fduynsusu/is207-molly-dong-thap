# CODE-05 · Cải tiến danh sách và biến thể sản phẩm

## Phạm vi nhánh PR

Nhánh này dựa trên CODE-05 (PR #10). Các nút giỏ hàng vẫn hiển thị thông báo chờ CODE-08; JavaScript hỗ trợ cập nhật data-cart-sku khi tích hợp CODE-08. Các kiểm tra giỏ hàng, SMTP và WebSocket bên dưới được thực hiện trên bản full-review tích hợp local, không phải trên nhánh CODE-05 độc lập.

## Mục tiêu

- Mỗi sản phẩm xuất hiện một lần trong catalog và kết quả tìm kiếm.
- Các quy cách bán có nút chọn riêng ở trang chi tiết.
- Khi chọn quy cách, giá, thành tiền và mã SKU cập nhật ngay; hỗ trợ đồng bộ thông tin thêm vào giỏ khi tích hợp CODE-08.

## Cấu trúc và vai trò các file

| Đường dẫn | Nội dung |
| --- | --- |
| `app/Models/CatalogModel.php` | `search()` lọc SKU đang hoạt động, đếm sản phẩm theo product_id, sử dụng hàm cửa sổ của MySQL để chọn SKU có giá thấp nhất trong nhóm và tính giá cao nhất, số SKU phù hợp. Sắp xếp và phân trang theo sản phẩm. `findBySkuCode()` lấy SKU đang chọn và các biến thể đang bán thuộc cùng sản phẩm. |
| `app/Helpers/catalog_helper.php` | `catalog_item()` định dạng giá, ảnh và URL; thêm variant_count và price_range cho giao diện và API. |
| `app/Controllers/Catalog.php` | Điều phối trang danh sách và trang chi tiết. Tiêu đề trình duyệt dùng tên sản phẩm chung để phù hợp khi thay đổi biến thể. |
| `app/Controllers/Api/Catalog.php` | Trả dữ liệu catalog dạng JSON khi tìm kiếm, lọc hoặc phân trang. |
| `app/Views/catalog/_card.php` | Hiển thị thẻ sản phẩm. Với nhiều SKU phù hợp, hiển thị khoảng giá và nút Chọn quy cách. Với một SKU phù hợp, hiển thị giá theo đơn vị và nút thêm giỏ nhanh. |
| `public/assets/js/catalog.js` | Dựng thẻ sản phẩm tương ứng từ dữ liệu API sau khi lọc, tìm kiếm, phân trang. |
| `app/Views/catalog/show.php` | Hiển thị danh sách biến thể, giá và grade của từng SKU, trạng thái đang chọn, dữ liệu cần thiết cho JavaScript. Mỗi lựa chọn có liên kết chi tiết riêng để vẫn sử dụng được khi JavaScript tắt. |
| `public/assets/js/product.js` | Bắt sự kiện chọn biến thể, cập nhật giá, quy cách, grade, mã SKU, thành tiền, đường dẫn và data-cart-sku. Tính lại tổng theo số lượng hiện tại. |
| `public/assets/css/app.css` | Định dạng ô lựa chọn quy cách, trạng thái đang chọn, hover và focus. |
| `public/assets/js/store.js` | Đọc SKU và số lượng từ nút thêm giỏ khi khách bấm. |
| `app/Controllers/Cart.php`, `app/Libraries/CartService.php` | Tra cứu và xác minh SKU ở máy chủ; xử lý giỏ hàng. |
| `tests/Feature/Catalog/CatalogTest.php` | Kiểm tra gom SKU, khoảng giá, lọc, phân trang theo sản phẩm và dữ liệu lựa chọn biến thể. |

## Luồng dữ liệu

products (1) → skus (N) → CatalogModel → Controller/API → View/JavaScript.

Ví dụ Molly đen có MOLLY-DEN-CON (25.000đ) và MOLLY-DEN-CAP (45.000đ), cùng product_id. Catalog hiển thị một thẻ với khoảng giá 25.000đ – 45.000đ. Khi mở trang chi tiết, SKU giá thấp nhất phù hợp bộ lọc được chọn sẵn; khách có thể đổi sang cặp. Khi chọn số lượng 2 cặp, thành tiền hiển thị 90.000đ. Giỏ hàng nhận SKU MOLLY-DEN-CAP và quantity = 2.

Bộ lọc giá/quy cách áp dụng trên SKU trước khi gom sản phẩm. Sắp xếp giá dùng giá thấp nhất phù hợp của mỗi sản phẩm. Trang chi tiết vẫn liệt kê các SKU đang hoạt động của sản phẩm.

## Kiểm tra trên máy phát triển

1. Mở website tại địa chỉ và cổng được cấu hình trong .env.
2. Mở catalog, tìm Molly đen, kiểm tra chỉ có một thẻ.
3. Mở chi tiết, lần lượt chọn con và cặp, kiểm tra giá đổi từ 25.000đ sang 45.000đ.
4. Chọn hai cặp, kiểm tra tổng 90.000đ và thêm vào giỏ.
5. Lọc quy cách cặp, kiểm tra các sản phẩm có SKU bán theo cặp.
6. Chạy `./scripts/test.ps1` khi Docker Desktop đang hoạt động.

Giá ví dụ lấy từ DemoSeeder. CSDL hiện có tiếp tục sử dụng quan hệ products/skus.

## Kết quả kiểm tra cục bộ

- Kiểm tra cú pháp PHP cho các file thay đổi và kiểm thử catalog thành công.
- Kiểm tra cú pháp JavaScript với Node.js thành công.
- Nghiệm thu local ngày 21/12/2026 trên nhánh tích hợp `review/all-code-20261220` với Docker Desktop: `scripts/test.ps1` thành công, 69 tests, 546 assertions, PHP lint thành công và `/health` trả HTTP 200.
- Kiểm tra catalog thực tế tại cổng 18090: 22 sản phẩm, 2 trang, không trùng tên trong dữ liệu hiện tại; bộ lọc cặp trả các SKU quy cách cặp.
- Kiểm tra trình duyệt: Endler Japan Blue 26.000đ/con → 50.000đ/cặp, chọn 2 cặp thành 100.000đ, đổi trên cùng trang.
- Kiểm tra API giỏ hàng trong phiên thử nghiệm riêng: SKU AF26-END-02-CAP, số lượng 2, đơn giá 50.000đ, thành tiền 100.000đ.
- Chạy `scripts/test-code07.ps1` thành công: Mailpit nhận email kiểm thử, HTTPS health trả 200, WebSocket WS/WSS echo hoạt động.
- Một số tên, grade và mô tả trong database dev hiện có bị lỗi mã hóa tiếng Việt; cần rà soát dữ liệu nhập mẫu riêng. Các bài kiểm thử dùng database test riêng.

- Kiểm thử bản CODE-05 độc lập trên commit gốc của PR #10 (`7efeb116`) cùng các file của nhánh CODE-05.1: PHP lint đạt, PHPUnit 17 tests, 288 assertions. Các nút giỏ hàng vẫn là placeholder theo phạm vi CODE-05.
