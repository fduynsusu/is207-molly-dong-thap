# KB09–KB11 – Tra cứu, hủy/hoàn cọc và hỗ trợ sau mua

Nguồn: [Báo cáo AquaFish – Nhóm 9](https://docs.google.com/document/d/10HTOQaqHQitKjKuemR1sBVKMNOBuswof/edit), đối chiếu ngày 23/12/2026.

**Phạm vi sử dụng:** Đây là tài liệu kiến thức dựa trên yêu cầu và thiết kế V1 trong báo cáo, không phải xác nhận website thực tế đã nghiệm thu. F19 (AI tư vấn cá) là hướng phát triển bổ sung; F18 (WebSocket) là định hướng thông báo, chưa có bằng chứng nghiệm thu trong bản báo cáo đã đọc. Chỉ xác nhận khả năng đang hoạt động sau khi nhóm kiểm thử phiên bản triển khai. Các điều kiện giao dịch phải được nhóm duyệt trước khi công bố.

**Đối chiếu:** F07, F10–F11, F13–F14; BR09; UC03; 4.5.1.5; 4.5.3.1.

## Tra cứu
- Customer đăng nhập, xem lịch sử và chi tiết đơn thuộc tài khoản mình.
- Guest tra cứu trên biểu mẫu chính thức bằng mã đơn + mã bí mật được gửi qua email xác nhận. Mã có hiệu lực 72 giờ từ lúc cấp, tối đa 5 lần nhập sai trong 15 phút trên mỗi IP. Không yêu cầu mã bí mật qua chat.
- Mã hết hạn/sai: kiểm tra mã trên biểu mẫu; có thể yêu cầu gửi lại (có giới hạn tần suất), mã mới gửi vào email đã lưu của đơn thay mã cũ. Không tiết lộ đơn có tồn tại, người nhận/email hay dữ liệu riêng trước xác minh.
- Email giao dịch theo thiết kế gồm xác nhận đặt đơn, hạn cọc, xác nhận khoản thu, cập nhật tiến độ, kết quả hủy/hoàn. Nếu chưa nhận, kiểm tra hộp thư/spam, kiểm tra email đã nhập hoặc liên hệ kênh hỗ trợ chính thức; không tự cam kết email đã gửi.

## Trạng thái
Luồng vận hành dự kiến: Chờ phân bổ → Chờ xác nhận → Đã xác nhận → Đang chuẩn bị → Đang giao → Đã giao. Có nhánh Chờ điều phối nếu không trại nào đủ, và xử lý thiếu hàng/hủy.
- Chờ phân bổ/chờ xác nhận: chưa giữ hàng; không xác nhận đã có hàng.
- Chờ điều phối: Admin tổng đang cần lập phương án gom, chưa cam kết giao.
- Đã xác nhận: nguồn đã xác nhận; chưa đồng nghĩa đủ cọc hoặc đã đóng gói.
- Đang chuẩn bị: nguồn đã xác nhận và cọc được xác minh đủ.
- Đang giao: hàng đã được bàn giao cho vận chuyển theo tiến độ ghi nhận.
- Đã giao: giao thành công; vẫn có thể còn khoản phải thu.
Trạng thái thanh toán riêng: chưa cọc, chờ đối chiếu, đã cọc, thanh toán đủ, chờ hoàn, đã hoàn, cọc đã khấu trừ. Chỉ xác nhận trạng thái cụ thể từ dữ liệu hệ thống đã xác thực.

## Hủy và hoàn cọc
Khách liên hệ yêu cầu hủy, người phụ trách kiểm tra lý do, thời điểm bàn giao thực tế và điều kiện giao dịch. Không dựa riêng vào nhãn trạng thái hoặc suy đoán thời điểm bàn giao.

| Tình huống | Xử lý theo nghiệp vụ |
|---|---|
| CANCEL01 – Khách hủy trước bàn giao đơn vị vận chuyển | Hoàn toàn bộ cọc thực nhận |
| CANCEL02 – Khách chủ động hủy sau bàn giao | Khấu trừ toàn bộ cọc theo điều kiện đã thông báo và khách chấp thuận |
| CANCEL03 – Bên bán hủy hoặc thiếu hàng phải hủy | Hoàn toàn bộ cọc thực nhận nếu có |

Admin xử lý hoàn thủ công, ghi nhận căn cứ, số tiền và kết quả. Không có thời gian hoàn hoặc phương thức hoàn cố định được xác minh; không hứa hoàn ngay. Nếu chưa trừ tồn thì không hoàn tồn; chỉ nhập lại hàng đã thực nhận, kiểm tra đủ điều kiện bán, không hoàn trùng. Đây là thỏa thuận trong mô hình đồ án; khi bên bán vi phạm hoặc có tranh chấp, chuyển nhân viên xem xét quyền lợi, điều kiện đã chấp thuận và quy định áp dụng, không khẳng định hoàn cọc là giới hạn duy nhất của quyền khách.

## Phản ánh sau giao
Chưa có chính sách riêng được xác minh cho cá chết khi nhận, sai cá, thiếu cá, hư hỏng, đổi trả, bảo hành. Hướng khách đối chiếu đơn và ghi lại tình trạng, ảnh nếu có, liên hệ nhân viên qua kênh đã công bố. Không đồng nhất khiếu nại sau nhận với hủy chủ động sau bàn giao. Không từ chối quyền lợi hoặc tự cam kết đổi/hoàn/bồi thường, thời hạn gửi phản ánh hay thời hạn xử lý.

## Hóa đơn
Phiếu in đơn và phiếu chuẩn bị hàng phục vụ vận hành, không thay thế hóa đơn điện tử. Chuyển nhân viên xác nhận nhu cầu hóa đơn/chứng từ.
