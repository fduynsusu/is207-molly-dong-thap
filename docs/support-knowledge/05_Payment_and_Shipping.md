# KB07–KB08 – Đặt cọc, thanh toán và vận chuyển

Nguồn: [Báo cáo AquaFish – Nhóm 9](https://docs.google.com/document/d/10HTOQaqHQitKjKuemR1sBVKMNOBuswof/edit), đối chiếu ngày 23/12/2026.

**Phạm vi sử dụng:** Đây là tài liệu kiến thức dựa trên yêu cầu và thiết kế V1 trong báo cáo, không phải xác nhận website thực tế đã nghiệm thu. F19 (AI tư vấn cá) là hướng phát triển bổ sung; F18 (WebSocket) là định hướng thông báo, chưa có bằng chứng nghiệm thu trong bản báo cáo đã đọc. Chỉ xác nhận khả năng đang hoạt động sau khi nhóm kiểm thử phiên bản triển khai. Các điều kiện giao dịch phải được nhóm duyệt trước khi công bố.

**Đối chiếu:** 1.3.3–1.3.4; BR04–BR08; F06, F10, F17; 4.5.1.1–4.5.1.4; 4.5.2.

## Quy tắc cọc
- Cọc yêu cầu = 30% tiền hàng sau ưu đãi (B2B là tiền hàng theo giá phân phối), chưa gồm phí giao; làm tròn đến nghìn đồng gần nhất.
- Hạn gốc: 24 giờ tính từ lúc đặt đơn, không kéo dài tự động sau khi xác nhận nguồn.
- Chỉ hướng dẫn chuyển cọc khi nguồn đã xác nhận, phí giao đã chốt và đơn còn trong hạn gốc. Không tự cung cấp tài khoản nhận tiền hoặc mã QR; sử dụng hướng dẫn chính thức của đơn.
- Sau 12 giờ chưa xác nhận nguồn: cảnh báo Admin tổng để nhắc/điều phối; hạn cọc không đổi.
- Nguồn chưa xác nhận khi hết hạn hoặc xác nhận sau hạn: tạm thời không chuyển cọc đơn cũ. Admin tổng liên hệ; nếu khách tiếp tục, xác nhận lại phương án, tạo đơn mới với hạn mới, đóng đơn cũ và đối soát tồn/khoản đã nhận nếu có.
- Nguồn đã xác nhận nhưng hết hạn mà cọc thiếu/chưa được xác minh: Admin đối chiếu chứng từ và thời điểm chuyển tiền. Nếu chuyển đủ đúng hạn, Admin xác minh và tiếp tục; nếu chưa đủ, Admin liên hệ quyết định đóng đơn hoặc hướng dẫn đặt lại. Không mặc định đơn bị hủy hoặc mất cọc vì quá hạn.
- Đơn chỉ được chuẩn bị hàng khi nguồn đã xác nhận và cọc được xác minh đủ.

## Thanh toán
COD hoặc chuyển khoản, xác minh thủ công. Chọn phương thức, gửi chứng từ, hoặc trạng thái giao thành công không đồng nghĩa đã thu đủ tiền. Không yêu cầu khách chuyển lại nếu khoản cũ chưa đối soát. Một đơn gom chỉ có một khoản cọc chung.

Cọc còn thiếu = max(0, cọc yêu cầu − tổng cọc đã xác minh).
Tổng còn phải trả = max(0, tiền hàng sau giảm + phí giao đã xác nhận − tổng thanh toán đã xác minh).
COD chỉ thu phần còn phải trả. Khi phí chưa xác nhận, mọi tổng bao gồm phí chỉ là tạm tính.

Ví dụ minh họa: giỏ B2C 2.000.000đ giảm 200.000đ, tiền hàng còn 1.800.000đ, cọc 540.000đ. Sau khi cọc đủ, tiền hàng còn 1.260.000đ cộng phí giao đã chốt (giả sử không có khoản thu khác). Nếu phí chốt 42.000đ (giả định), còn 1.302.000đ.

## Phân bổ và vận chuyển
- Chọn trại đang hoạt động gần nhất đáp ứng toàn bộ SKU, quy cách, số lượng. Trại gần nhưng thiếu thì xét trại kế tiếp; không phải lúc nào trại gần nhất cũng cung cấp.
- Không trại nào đủ: Admin tổng lập phương án gom theo SKU/số lượng, chỉ định trại đầu mối; chưa tự tối ưu gom. Nếu tổng hàng thiếu, trao đổi điều chỉnh (cần khách đồng ý) hoặc hủy; hoàn toàn bộ cọc đã nhận nếu hủy do thiếu hàng.
- Địa chỉ không rõ hoặc không xác định được khoảng cách: hướng dẫn kiểm tra thông tin và chuyển Admin tổng xử lý; không tự xác nhận nguồn.
- Đơn chờ chưa giữ/trừ hàng; nguồn xác nhận mới trừ tồn một lần. Nếu nguồn không đủ khi xác nhận, điều phối lại.
- Khoảng cách theo đường chim bay (Haversine), không phải khoảng cách đường bộ. Tính từ trại cung ứng (một trại) hoặc trại đầu mối (đơn gom); chi phí điều chuyển giữa trại là nội bộ.
- Phí cuối chốt sau xác nhận nguồn; nếu thay đổi so với dự kiến cần khách đồng ý.
- Báo cáo minh họa phí cơ bản 30.000đ/10 km đầu và 3.000đ mỗi km vượt ngưỡng, làm tròn lên phần km; 14 km => 42.000đ. Đây là tham số mô phỏng, **không phải biểu phí thực tế**. Chỉ báo phí thực tế từ đơn đã chốt hoặc dữ liệu cấu hình đã duyệt.
- Chưa xác minh khu vực giao, nhà vận chuyển, thời gian giao, miễn phí vận chuyển hay giao hỏa tốc. Không hứa ngày đến hàng.
