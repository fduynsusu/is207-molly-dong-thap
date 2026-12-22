# CODE-04 · Đối chiếu schema và hợp đồng nghiệp vụ

> **BẢN NHÁP** – TD lập ngày 26/11/2026 cho Issue #3. Các mục đánh dấu **[Leader duyệt]**
> chưa có hiệu lực cho tới khi Leader ghi quyết định ở mục 7.

Nguồn đối chiếu:

- `database/schema.sql` và migration `2026-11-22-000001_CreateReviewedTdSchema` (17 bảng, 29 FK) – **nguồn chuẩn**.
- Báo cáo mục 4.5.1–4.5.6, 5.2; TD bàn giao 10/11 (`Chuong_4_3_Thiet_ke_CSDL.docx`, `data_dictionary.xlsx`, `schema.sql` bản 10/11).

Ký hiệu nơi kiểm soát: **DB** = ràng buộc CSDL; **App** = máy chủ kiểm tra; **Tx** = trong transaction MySQL.

---

## 1. Vai trò và phạm vi quyền

| Mã vai trò | Lưu ở | Phạm vi |
| --- | --- | --- |
| `GUEST` | Không có bản ghi `users`; xác minh bằng `orders.order_code` + mã bí mật, hoặc email hồ sơ B2B | Chỉ đơn/hồ sơ mình chứng minh được quyền |
| `CUSTOMER` | `users.role` | Đơn có `orders.customer_id` = phiên; hồ sơ có `b2b_profiles.user_id` = phiên |
| `FARM_ADMIN` | `users.role`, **bắt buộc** `users.farm_id` (App) | Phân bổ / tồn / biến động có `farm_id` = `users.farm_id` |
| `SUPER_ADMIN` | `users.role`, `farm_id` = NULL | Toàn hệ thống: điều phối, duyệt B2B, xác minh thu, hủy/hoàn |

Mọi thao tác ghi đi qua bộ lọc CSRF; quyền kiểm tra lại ở máy chủ cho từng bản ghi (App).

## 2. Từ điển giá trị trạng thái (đề xuất chốt)

Schema chỉ khai báo `VARCHAR`; chỉ `b2b_profiles.status` và `orders.shipping_fee_status` có comment
giá trị (viết HOA). Đề xuất thống nhất **mã viết HOA** cho mọi cột phân loại, riêng `skus.sale_unit`
giữ `con`/`cap`/`bo` vì DemoSeeder đã dùng chữ thường. **[Leader duyệt – L2]**

| Cột | Giá trị | Ý nghĩa / điều kiện |
| --- | --- | --- |
| `users.role` | `CUSTOMER`, `FARM_ADMIN`, `SUPER_ADMIN` | `FARM_ADMIN` phải có `farm_id` |
| `skus.sale_unit` | `con`, `cap`, `bo` | Đơn vị bán (con / cặp / bộ) |
| `b2b_profiles.status` | `PENDING`, `NEED_MORE_INFO`, `APPROVED`, `REJECTED` | Theo comment schema; khớp 4.5.3.2 |
| `orders.order_type` | `B2C`, `B2B` | `B2B` ⇔ `b2b_profile_id` NOT NULL |
| `orders.selected_payment_method` | `TRANSFER`, `COD` | Cọc luôn chuyển khoản; COD là phần còn lại khi giao |
| `orders.allocation_type` | `SINGLE`, `MULTI` (NULL khi chưa có phương án) | `MULTI` ⇒ có `hub_farm_id` |
| `orders.shipping_fee_status` | `ESTIMATED`, `CONFIRMED` | Theo comment schema |
| `orders.status` | xem 2.1 | Trạng thái vận hành |
| `orders.payment_status` | `UNPAID`, `DEPOSIT_PARTIAL`, `DEPOSIT_PAID`, `PAID`, `REFUND_PENDING`, `REFUNDED` | Tính lại từ `payments` VERIFIED (2.2) |
| `order_allocations.source_status` | `ASSIGNED`, `CONFIRMED`, `PREPARING`, `HANDED_OVER` | Chỉ xét dòng `is_current = 1` |
| `payments.payment_kind` | `DEPOSIT`, `BALANCE` | |
| `payments.method` | `TRANSFER`, `COD` | |
| `payments.status` | `PENDING`, `VERIFIED`, `REJECTED` | Chỉ `VERIFIED` được cộng vào tiền đã thu |
| `cancellations.cancelled_by` | `BUYER`, `SELLER` | CANCEL01/02 = BUYER (+ `before_handover`), CANCEL03 = SELLER |
| `refunds.status` | `PENDING`, `COMPLETED`, `FAILED` | |
| `stock_movements.movement_type` | `DEDUCT`, `RESTORE`, `ADJUST` | `quantity_delta` âm khi DEDUCT, dương khi RESTORE |

### 2.1. Vòng đời `orders.status`

```text
                 ┌──────────────── (trại từ chối / rollback / thiếu) ───────────────┐
                 ▼                                                                   │
[tạo đơn] → PENDING_SOURCE ──(xác nhận + trừ tồn)──→ SOURCE_CONFIRMED ──(cọc đủ)──→ PREPARING
     │           ▲                                         │                         │
     │           │ (Admin tổng chốt phương án)             │                  (bàn giao VC)
     └──→ NEEDS_COORDINATION ◄─────────────────────────────┘                         ▼
                                                                         HANDED_OVER → DELIVERED
   Mọi trạng thái trước DELIVERED ──(cancellations)──→ CANCELLED
```

| Trạng thái | Điều kiện vào | Cột liên quan |
| --- | --- | --- |
| `PENDING_SOURCE` | Có phương án hiện hành, chờ trại xác nhận | `order_allocations.is_current=1`, `source_status=ASSIGNED` |
| `NEEDS_COORDINATION` | Không trại nào đủ, địa chỉ chưa có tọa độ, trại từ chối hoặc rollback | `allocation_type` có thể NULL |
| `SOURCE_CONFIRMED` | Trừ tồn thành công | `stock_deducted_at` NOT NULL |
| `PREPARING` | Nguồn đã xác nhận **và** cọc VERIFIED ≥ `deposit_amount` | |
| `HANDED_OVER` | Bàn giao đơn vị vận chuyển | `handed_over_at` NOT NULL |
| `DELIVERED` | Giao thành công (vẫn có thể còn phải thu) | |
| `CANCELLED` | Có dòng `cancellations` (UNIQUE `order_id`) | |

Hướng dẫn chuyển cọc chỉ hiển thị khi: `status = SOURCE_CONFIRMED` **và** `shipping_fee_status = CONFIRMED`
**và** `NOW() < deposit_deadline` (4.5.1.3). Hạn gốc không bao giờ bị sửa.

### 2.2. Quy tắc tính `orders.payment_status`

Gọi `V_dep` = tổng `payments.amount` VERIFIED loại DEPOSIT, `V_all` = tổng VERIFIED mọi loại,
`Total` = `goods_total + shipping_fee` (phí đã CONFIRMED).

| Giá trị | Điều kiện |
| --- | --- |
| `UNPAID` | `V_all = 0` |
| `DEPOSIT_PARTIAL` | `0 < V_dep < deposit_amount` |
| `DEPOSIT_PAID` | `V_dep ≥ deposit_amount` và `V_all < Total` |
| `PAID` | `V_all ≥ Total` |
| `REFUND_PENDING` | Đơn CANCELLED, có `refunds.status = PENDING` |
| `REFUNDED` | `refunds.status = COMPLETED` |

## 3. Tham số tính tiền và giao hàng mô phỏng

Đặt trong cấu hình ứng dụng (đề xuất `app/Config/AquaFish.php`), **không cần bảng mới**. **[Leader duyệt – L9]**

| Tham số | Giá trị | Nguồn |
| --- | --- | --- |
| Ngưỡng giảm B2C | < 1.000.000đ: 0% · 1.000.000–< 5.000.000đ: 10% · ≥ 5.000.000đ: 25% | 4.5.2.1 |
| Làm tròn | Tiền giảm và tiền cọc làm tròn đến **nghìn gần nhất** (`round(x, -3)`) | 4.5.2.1 |
| Tỷ lệ cọc | 30% `goods_total` (chưa gồm phí giao) | 4.5.2.3 |
| Hạn cọc gốc | `created_at + 24h` | 4.5.1.1 |
| Cảnh báo nguồn chậm | `created_at + 12h` mà chưa `SOURCE_CONFIRMED` | 4.5.1.3 |
| Hiệu lực mã tra cứu Guest | 72h; sai tối đa 5 lần / 15 phút / IP | 4.5.3.1 |
| Bán kính Trái Đất | 6.371 km (Haversine) | 4.5.2.2 |
| Phí cơ bản | 30.000đ cho 10 km đầu | 4.5.2.2 (tham số minh họa) |
| Phụ thu | 3.000đ / km vượt, **làm tròn lên** km | 4.5.2.2 |
| Điểm xuất phát | `SINGLE`: trại cung ứng · `MULTI`: `orders.hub_farm_id` | 4.5.2.2 |

Công thức: `fee = 30000 + 3000 × max(0, ceil(d − 10))`. Ví dụ 14 km → 42.000đ.

## 4. Ba khóa chống ghi lặp

| Thao tác | Cột | Ràng buộc schema | Cách cấp khóa (App) | Gửi lặp |
| --- | --- | --- | --- | --- |
| Tạo đơn | `orders.idempotency_key` | UNIQUE, **cho phép NULL** | UUID cấp khi render trang checkout, lưu trong form + session | Trả lại đơn đã tạo (cùng `order_code`) |
| Ghi nhận thanh toán | `payments.idempotency_key` | UNIQUE, **cho phép NULL** | UUID theo form khai báo/ghi thu | Trả lại khoản thu đã ghi |
| Biến động kho | `stock_movements.idempotency_key` | UNIQUE **NOT NULL** | Tất định: `DEDUCT:{allocation_id}`, `RESTORE:{allocation_id}:{cancellation_id}`, `ADJUST:{uuid form}` | INSERT lỗi 1062 → ROLLBACK, không trừ/hoàn lần 2 |

Vì MySQL cho phép nhiều NULL trong cột UNIQUE, App **bắt buộc** gán khóa cho đơn và thanh toán (4.5.4). **[Leader duyệt – L3]**

Chống lặp bổ sung sẵn có trong schema: `cancellations.order_id` UNIQUE (mỗi đơn hủy một lần),
`refunds.cancellation_id` UNIQUE (mỗi quyết định hủy hoàn một lần), `orders.stock_deducted_at`
(đã trừ thì không trừ lại).

## 5. Bảng mapping thao tác ↔ CSDL (mục 4.5.6)

### 5.1. Đơn hàng

| # | Thao tác | Quyền | Đầu vào | Đọc | Ghi | Trạng thái trước → sau | Đầu ra | Kiểm soát |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| O1 | Tạo đơn (checkout) | GUEST, CUSTOMER | Danh sách `sku_id`+số lượng; người nhận, SĐT, email, địa chỉ (+tọa độ); phương thức; `idempotency_key`; tùy chọn `b2b_profile_id` | `skus` (is_active, giá), `b2b_prices`, `b2b_profiles`, `farms`, `farm_stocks` | `orders`, `order_items` (snapshot), `allocation_changes` (`changed_by` NULL), `order_allocations` (nếu có trại đủ) | ∅ → `PENDING_SOURCE` (có trại đủ) / `NEEDS_COORDINATION`; `payment_status=UNPAID`; `shipping_fee_status=ESTIMATED` | `order_code`, mã bí mật (email), tiền hàng/giảm/cọc/hạn | Tx; App tính lại giá; UNIQUE `idempotency_key`; **không** đổi `farm_stocks` |
| O2 | Tra cứu đơn Guest | GUEST | `order_code`, mã bí mật | `orders` (`access_token_hash`, `access_token_expires_at`) | – (đếm sai trong cache) | – | Chi tiết đơn hoặc thông báo chung | App: so hash, hạn 72h, 5 lần / 15 phút / IP |
| O3 | Cấp lại mã | GUEST | `order_code`, email | `orders.buyer_email` | `orders.access_token_hash`, `access_token_expires_at` | – | Phản hồi chung | App: giới hạn tần suất; mã cũ mất hiệu lực |
| O4 | Lịch sử đơn | CUSTOMER | Phiên | `orders`, `order_items` | – | – | Danh sách / chi tiết | App: `customer_id` = phiên |
| O5 | Bàn giao vận chuyển | FARM_ADMIN (phần của trại), SUPER_ADMIN | `order_id` | `orders`, `order_allocations` | `orders.handed_over_at`, `source_status` | `PREPARING` → `HANDED_OVER` | – | App: chặn khi chưa `PREPARING` |
| O6 | Giao thành công | SUPER_ADMIN | `order_id` | `orders` | `orders.status` | `HANDED_OVER` → `DELIVERED` | Số còn phải thu (COD) | App |

### 5.2. Chọn nguồn

| # | Thao tác | Quyền | Đầu vào | Đọc | Ghi | Trạng thái trước → sau | Đầu ra | Kiểm soát |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| S1 | Đề xuất trại tự động (trong O1) | Hệ thống | Tọa độ giao, dòng hàng | `farms` (is_active, lat/lng), `farm_stocks` | `allocation_changes` (`changed_by` NULL), `order_allocations` (`ASSIGNED`); `orders.allocation_type=SINGLE` | – → `PENDING_SOURCE` / `NEEDS_COORDINATION` | Trại đề xuất, phí dự kiến | App: Haversine, chọn trại gần nhất đủ **toàn bộ** đơn |
| S2 | Điều phối / gom nhiều trại | SUPER_ADMIN | Mỗi dòng: `farm_id`, số lượng; `hub_farm_id`; lý do | `order_items`, `farm_stocks`, `farms` | `order_allocations` cũ `is_current=0`; `allocation_changes` mới (`changed_by`, `reason`); phân bổ mới; `orders.allocation_type`, `hub_farm_id` | `NEEDS_COORDINATION` / `PENDING_SOURCE` → `PENDING_SOURCE` | Phương án mới | Tx; App: `stock_deducted_at IS NULL`; Σ phân bổ hiện hành = `order_items.quantity`; trại active |
| S3 | Trại từ chối nguồn | FARM_ADMIN (trại mình) | `order_id`, lý do | `order_allocations` | `allocation_changes` (lý do) | `PENDING_SOURCE` → `NEEDS_COORDINATION` | Cảnh báo Admin tổng | App: `farm_id` = `users.farm_id` |
| S4 | Cảnh báo nguồn chậm 12h | Hệ thống | Đồng hồ | `orders.created_at`, `status` | – | Không đổi | Thông báo Admin tổng | App (truy vấn định kỳ); hạn cọc giữ nguyên |

### 5.3. Kho

| # | Thao tác | Quyền | Đầu vào | Đọc | Ghi | Trạng thái trước → sau | Đầu ra | Kiểm soát |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| K1 | Xác nhận nguồn và trừ tồn | FARM_ADMIN (đơn `SINGLE` của trại mình), SUPER_ADMIN (đơn `MULTI`) | `order_id` | `order_allocations` hiện hành, `farm_stocks` **FOR UPDATE** | `farm_stocks` (−), `stock_movements` (`DEDUCT`, khóa `DEDUCT:{allocation_id}`), `source_status=CONFIRMED`, `confirmed_at`, `orders.stock_deducted_at` | `PENDING_SOURCE` → `SOURCE_CONFIRMED`; thiếu/lỗi → ROLLBACK rồi `NEEDS_COORDINATION` | Kết quả xác nhận | **Tx** + khóa dòng; đủ mọi nguồn mới COMMIT; gọi lại khi đã trừ → trả kết quả cũ |
| K2 | Điều chỉnh tồn thủ công | FARM_ADMIN (trại mình), SUPER_ADMIN | `farm_id`, `sku_id`, `delta`, lý do, khóa form | `farm_stocks` FOR UPDATE | `farm_stocks`, `stock_movements` (`ADJUST`, `performed_by`, lý do ở `inspection_note`) | – | Tồn mới | Tx; App chặn tồn âm và chéo trại |
| K3 | Hoàn tồn khi hủy | FARM_ADMIN tại trại thực nhận | `allocation_id`, số lượng đạt kiểm tra, ghi chú | `orders.stock_deducted_at`, `handed_over_at`, `stock_movements` DEDUCT | `farm_stocks` (+), `stock_movements` (`RESTORE`, `inspection_note`) | Đơn đã `CANCELLED` | – | Tx; chỉ khi đã trừ; ≤ lượng đã trừ; sau bàn giao chỉ nhập phần đạt kiểm tra |

### 5.4. B2B

| # | Thao tác | Quyền | Đầu vào | Đọc | Ghi | Trạng thái trước → sau | Đầu ra | Kiểm soát |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| B1 | Gửi hồ sơ | GUEST, CUSTOMER | Tên cơ sở, MST, loại hình, địa chỉ, liên hệ, email, SĐT, giấy tờ | – | `b2b_profiles` (`user_id` = phiên hoặc NULL) | ∅ → `PENDING` | Mã hồ sơ | App: kiểm tra tệp; giấy tờ không công khai |
| B2 | Duyệt hồ sơ | SUPER_ADMIN | `status`, ghi chú | `b2b_profiles` | `status`, `reviewed_by`, `reviewed_at`, `review_note` | `PENDING` → `NEED_MORE_INFO` / `APPROVED` / `REJECTED` | Thông báo cho người gửi | App |
| B3 | Bổ sung hồ sơ | Chủ hồ sơ | Trường cần sửa | `b2b_profiles` | Các trường hồ sơ | `NEED_MORE_INFO` → `PENDING` | – | App: đúng chủ hồ sơ |
| B4 | Kiểm tra quyền giá sỉ khi checkout | CUSTOMER, GUEST | `b2b_profile_id` (+ OTP email với Guest) | `b2b_profiles`, `b2b_prices` | (trong O1) `orders.order_type=B2B`, `b2b_profile_id`, `discount_rate=0`; `order_items.unit_price` = giá sỉ | Hồ sơ phải `APPROVED` | Giá sỉ hoặc từ chối | App: Customer → `user_id` = phiên; Guest → OTP gửi `b2b_profiles.email` **[L5]**; không cộng ưu đãi B2C |

### 5.5. Thu / hoàn

| # | Thao tác | Quyền | Đầu vào | Đọc | Ghi | Trạng thái trước → sau | Đầu ra | Kiểm soát |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| P1 | Chốt phí giao | SUPER_ADMIN; khách đồng ý nếu phí đổi | Trại xuất phát, tọa độ | `orders`, `farms` | `orders.shipping_fee`, `shipping_fee_status` | `ESTIMATED` → `CONFIRMED` | Phí chốt | App: phí khác dự kiến thì chờ khách đồng ý **[L4]** |
| P2 | Khai báo chuyển cọc | GUEST (mã bí mật), CUSTOMER | Số tiền, `paid_at`, chứng từ, mã giao dịch, khóa form | `orders` | `payments` (`DEPOSIT`, `TRANSFER`, `PENDING`) | – | Đã ghi nhận chờ xác minh | App: đủ 3 điều kiện ở 2.1; UNIQUE `idempotency_key` |
| P3 | Xác minh khoản thu | SUPER_ADMIN | `payment_id`, `received_at`, kết quả | `payments`, `orders` | `payments.status`, `verified_by`, `verified_at`; `orders.payment_status` | `PENDING` → `VERIFIED`/`REJECTED`; đơn `SOURCE_CONFIRMED` → `PREPARING` khi cọc đủ | Cọc thiếu, còn phải trả | Tx; App: dùng `paid_at` để xét trong hạn; `verified_at` riêng |
| P4 | Ghi thu COD / phần còn lại | SUPER_ADMIN | Số tiền, khóa form | `orders`, `payments` | `payments` (`BALANCE`, `COD`, `VERIFIED`) | `payment_status` → `PAID` khi đủ | Số còn lại | UNIQUE `idempotency_key` |
| P5 | Hủy đơn | BUYER (qua Admin) / SELLER | `order_id`, bên hủy, lý do | `orders.handed_over_at`, `payments` | `cancellations` (`before_handover`, `deposit_forfeited`) ; `orders.status` | Mọi trạng thái trước `DELIVERED` → `CANCELLED`; `payment_status` → `REFUND_PENDING` nếu có hoàn | Số tiền hoàn dự kiến | UNIQUE `cancellations.order_id`; CANCEL01/02/03 |
| P6 | Hoàn tiền | SUPER_ADMIN | `cancellation_id`, mã giao dịch | `cancellations`, `payments` VERIFIED | `refunds` (`amount` = cọc thực nhận − `deposit_forfeited`) | `PENDING` → `COMPLETED`/`FAILED`; `payment_status` → `REFUNDED` | – | UNIQUE `refunds.cancellation_id`; hoàn tiền tách hoàn tồn (K3) |
| P7 | Đóng đơn quá hạn, tạo đơn mới | SUPER_ADMIN | Đơn cũ, phương án mới | `orders` | P5 cho đơn cũ (`SELLER`) + O1 cho đơn mới | Đơn cũ → `CANCELLED` | Mã đơn mới | Liên kết ghi trong `cancellations.reason` **[L6]** |

Ví dụ nghiệm thu tiền (README): `goods_total` 300.000đ, phí 30.000đ, đã xác minh cọc 50.000đ →
cọc yêu cầu 90.000đ, cọc thiếu 40.000đ, tổng còn phải trả 280.000đ.

## 6. Danh sách lệch giữa schema, tài liệu TD và báo cáo

| Mã | Lệch / thiếu | Ảnh hưởng | Đề xuất của TD |
| --- | --- | --- | --- |
| L1 | Schema repo **không có CHECK nào**; Chương 4.3 ghi "khóa ngoại và CHECK trong schema.sql"; bản TD 10/11 có 21 CHECK | Dữ liệu sai (số lượng âm, mã lạ) chỉ bị App chặn | Migration mới thêm CHECK tối thiểu: `quantity > 0`, `stock_quantity >= 0`, các số tiền `>= 0`. Hoặc giữ nguyên và sửa câu chữ 4.3 |
| L2 | Không có danh mục giá trị cho `orders.status`, `payment_status`, `payments.status`… Bản 10/11 dùng chữ thường, schema repo dùng chữ HOA | Các task CODE-08→18 dễ dùng mã khác nhau | Chốt từ điển mục 2 (chữ HOA) |
| L3 | `orders.idempotency_key`, `payments.idempotency_key` cho phép NULL | Quên gán khóa thì mất chống lặp | Giữ schema, App bắt buộc gán (đúng 4.5.4) và có test chứng minh UNIQUE |
| L4 | Không lưu phí dự kiến cũ và thời điểm khách đồng ý phí mới | Không chứng minh được khách đã đồng ý (R12, 4.5.1.3) | Migration thêm `orders.shipping_fee_confirmed_at` DATETIME NULL; hoặc chấp nhận giới hạn V1 |
| L5 | Guest dùng hồ sơ B2B "xác minh qua email" nhưng không có cột lưu mã xác minh | Cần cơ chế ngoài schema | OTP lưu băm trong cache/session có hạn; không đổi schema |
| L6 | Không có liên kết đơn cũ → đơn mới khi đóng đơn quá hạn | Truy vết bằng văn bản | Ghi mã đơn mới trong `cancellations.reason` (V1) |
| L7 | Không lưu mốc đã gửi cảnh báo 12h | Có thể cảnh báo lặp | App tự loại trùng (cache); không đổi schema |
| L8 | `payments.reference_code` không UNIQUE | Hai khoản cùng mã giao dịch ngân hàng | App cảnh báo khi trùng; không đổi schema |
| L9 | Tham số phí giao / ưu đãi / hạn không có nơi lưu | – | File cấu hình (mục 3) |
| L10 | `stock_movements` không có cột lý do riêng cho `ADJUST` | – | Dùng `inspection_note` làm lý do + `performed_by` |
| L11 | `FARM_ADMIN` ⇒ `farm_id` NOT NULL; `B2B` ⇔ `b2b_profile_id` NOT NULL chưa có ràng buộc | – | App kiểm tra (có thể gộp vào CHECK của L1) |
| L12 | Tài liệu TD lỗi thời: 4.3 ghi "thời hạn token chưa chốt", từ điển thiếu `access_token_expires_at`, `shipping_fee_status`, `idempotency_key` của orders/payments | Báo cáo không khớp schema | TD cập nhật 4.3 và `data_dictionary.xlsx` |
| L13 | Báo cáo 4.5.5 ghi PHP 8.2 / MySQL 8.0; môi trường thực tế PHP 8.3.36 / MySQL 8.4.13. Mục 5.2 đánh số con nhầm "5.1.2" | Sai lệch báo cáo | Sửa báo cáo |

## 7. Quyết định của Leader

| Mã | Quyết định | Người duyệt / ngày |
| --- | --- | --- |
| L1 | _chờ_ | |
| L2 | _chờ_ | |
| L3 | _chờ_ | |
| L4 | _chờ_ | |
| L5–L11 | _chờ_ | |

## 8. Test mẫu (`tests/Feature/Contract/`)

Chạy bằng `scripts/test.ps1` trên `db-test` sạch. Lớp nền `tests/_support/ContractTestCase.php` migrate baseline,
nạp DemoSeeder trước mỗi ca và trả `db-test` về rỗng sau mỗi lớp. Kết quả 26/11/2026: **28 tests, 127 assertions – OK**
(gồm 21 ca hợp đồng mới).

| Nhóm | File | Ca kiểm thử |
| --- | --- | --- |
| Đơn | `OrderContractTest` | Snapshot giá Guest không đổi khi sửa giá SKU, tạo đơn không đổi tồn · Gửi lại cùng khóa → 1062, 1 đơn · Khóa NULL không được chống lặp (L3) · Mã tra cứu chỉ lưu hash, hạn 72h, cấp lại làm mã cũ mất hiệu lực |
| Nguồn | `SourceContractTest` | Haversine "gần thiếu, xa đủ" chọn Sa Đéc · Không trại nào đủ → `NEEDS_COORDINATION` · Gom 2 trại: Σ phân bổ hiện hành = số lượng đặt, có trại đầu mối · Đổi nguồn trước trừ tồn giữ lịch sử · Phân bổ phải thuộc `allocation_changes` (1452) |
| Kho | `StockContractTest` | Mọi bảng InnoDB · Trừ tồn đơn gom trong Tx, ghi `DEDUCT` · Thiếu ở một nguồn → ROLLBACK, tồn mọi trại giữ nguyên · Gửi lặp cùng khóa chỉ trừ một lần · Thiếu khóa → 1048 · Schema chưa chặn tồn âm (L1) |
| B2B | `B2bContractTest` | Hồ sơ Guest `user_id` NULL, mặc định `PENDING` · Duyệt lưu người/thời điểm · Một giá sỉ/SKU · Quyền giá sỉ: `APPROVED` + đúng chủ (Customer) hoặc đúng email (Guest) · Đơn B2B giá sỉ, giảm 0% dù ≥ 1 triệu |
| Thu/hoàn | `PaymentRefundContractTest` | Ví dụ README 90.000 / 40.000 / 280.000 chỉ tính khoản VERIFIED · `paid_at` tách `verified_at` · Ghi thu lặp → 1062 · Hủy lặp → 1062 · CANCEL02: hoàn = cọc thực nhận − khấu trừ, hoàn một lần |

Các ca đánh dấu L1/L3 ghi nhận hành vi **hiện tại** của schema; nếu Leader duyệt thêm ràng buộc thì đổi kỳ vọng
của ca tương ứng trong cùng migration mới.
