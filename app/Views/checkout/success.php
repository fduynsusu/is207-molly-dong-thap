<?php
/**
 * Kết quả đặt hàng — Figma "MH05-C · Mới tiếp nhận" và "MH05-C · Mobile Pending" (Đặt hàng → MH05/Pending).
 * Mã bí mật tra cứu chỉ hiển thị một lần (chưa có trong Figma: CODE-14 sẽ gửi qua email).
 *
 * @var array<string, mixed>       $order
 * @var list<array<string, mixed>> $items
 * @var string|null                $accessCode
 */
use CodeIgniter\I18n\Time;

helper('catalog');

$money    = static fn ($v): string => number_format((float) $v, 0, ',', '.') . ' đ';
$units    = ['con' => 'con', 'cap' => 'cặp', 'bo' => 'bộ'];
$isB2b    = $order['order_type'] === 'B2B';
$deadline = Time::parse((string) $order['deposit_deadline'])->format('H:i, d/m');
$methods  = ['COD' => 'COD', 'TRANSFER' => 'Chuyển khoản'];
$goods    = (float) $order['goods_total'];
$soonHistory  = 'Lịch sử đơn của Customer đang được hoàn thiện (CODE-14).';
$soonTimeline = 'Tra cứu mốc hạn cọc và trạng thái nguồn đang được hoàn thiện (CODE-14).';
$deposit  = (float) $order['deposit_amount'];
$phone    = (string) $order['recipient_phone'];
$phone    = preg_match('/^0\d{9}$/D', $phone) === 1 ? substr($phone, 0, 4) . ' ' . substr($phone, 4, 3) . ' ' . substr($phone, 7) : $phone;
?>
<?= $this->extend('layouts/main') ?>
<?= $this->section('styles') ?>
<link rel="stylesheet" href="<?= base_url('assets/css/checkout.css') ?>">
<?= $this->endSection() ?>
<?= $this->section('scripts') ?>
<script src="<?= base_url('assets/js/order-result.js') ?>"></script>
<?= $this->endSection() ?>
<?= $this->section('content') ?>
<div class="checkout-page">
<nav class="breadcrumb only-desktop" aria-label="Đường dẫn">
    <a href="<?= site_url('/') ?>">AquaFish</a><span aria-hidden="true">/</span><span aria-current="page">Chi tiết đơn hàng</span>
</nav>
<h1 class="page-title"><span class="only-desktop">Chi tiết đơn hàng</span><span class="only-mobile">Chi tiết đơn</span></h1>
<p class="page-lead only-desktop"><?= esc((string) $order['order_code']) ?> · <?= $isB2b ? 'Đơn giá sỉ B2B' : 'Đơn mua lẻ' ?> · Vừa đặt từ thiết bị này</p>

<ul class="order-status" aria-label="Trạng thái đơn">
    <li class="badge tone-warning"><span class="only-desktop">Chờ trại xác nhận</span><span class="only-mobile">Chờ xác nhận</span></li>
    <li class="badge tone-warning only-desktop">Chưa xác minh khoản thu</li>
    <li class="badge tone-info only-desktop">Trại phụ trách: đang điều phối</li>
</ul>

<div class="notice tone-warning" role="status">
    <p class="notice-title"><span class="only-desktop">Đã tiếp nhận yêu cầu</span><span class="only-mobile">Đang kiểm tra nguồn</span></p>
    <p><span class="only-desktop">AquaFish đang kiểm tra nguồn. Chưa chuyển cọc. Hạn cọc: <?= esc($deadline) ?> (giờ VN), tính từ lúc đặt.</span><span class="only-mobile">Chưa chuyển cọc. Hạn: <?= esc($deadline) ?> (giờ VN), tính từ lúc đặt đơn.</span></p>
</div>

<div class="checkout-columns">
    <div class="checkout-form">
        <section class="checkout-card" aria-labelledby="items-title">
            <h2 class="section-title only-desktop" id="items-title">Sản phẩm đã đặt</h2>
            <p class="order-code-title only-mobile"><?= esc((string) $order['order_code']) ?></p>
            <ul class="order-lines">
                <?php foreach ($items as $item): ?>
                    <?php $img = catalog_image_url($item['image_url'] ?? null) ?>
                    <li class="order-line">
                        <?php if ($img !== null): ?>
                            <img class="order-line-photo" src="<?= esc($img, 'attr') ?>" alt="" loading="lazy">
                        <?php else: ?>
                            <span class="order-line-photo img-placeholder" aria-hidden="true"></span>
                        <?php endif ?>
                        <span class="order-line-desc">
                            <span class="order-line-name"><?= esc((string) $item['product_name_snapshot']) ?></span>
                            <span class="order-line-spec"><?= (int) $item['quantity'] ?> <?= esc($units[$item['sale_unit_snapshot']] ?? (string) $item['sale_unit_snapshot']) ?> × <?= $money($item['unit_price']) ?></span>
                        </span>
                        <span class="order-line-total"><?= $money($item['line_total']) ?></span>
                    </li>
                <?php endforeach ?>
            </ul>
            <p class="caption only-desktop">Giá và quy cách được lưu theo đơn, không thay đổi theo giá catalog mới.</p>
            <p class="order-line-spec only-mobile">Người nhận: <?= esc((string) $order['recipient_name']) ?><br><?= esc((string) $order['shipping_address']) ?></p>
        </section>

        <section class="checkout-card only-desktop" aria-labelledby="receiver-title">
            <h2 class="section-title" id="receiver-title">Người nhận & giao hàng</h2>
            <p class="receiver-line"><?= esc((string) $order['recipient_name']) ?>&nbsp;&nbsp;·&nbsp;&nbsp;<?= esc($phone) ?></p>
            <p class="receiver-meta"><?= esc((string) $order['shipping_address']) ?><br>
                Phương thức phần còn lại: <?= esc($methods[$order['selected_payment_method']] ?? (string) $order['selected_payment_method']) ?><br>
                Đơn đang chờ điều phối nguồn · Không tự chọn hoặc chia trại</p>
        </section>
    </div>

    <aside class="checkout-summary" aria-labelledby="summary-title">
        <div class="summary-box">
            <h2 class="section-title only-desktop" id="summary-title"><?= $isB2b ? 'Giá sỉ & tiền cọc' : 'Thanh toán & cọc' ?></h2>
            <dl class="money-rows">
                <div><dt>Tiền hàng</dt><dd><?= $money($order['subtotal']) ?></dd></div>
                <div><dt><?= $isB2b ? 'Ưu đãi B2C' : 'Giảm giá' ?></dt>
                    <dd><?= $isB2b ? 'Không áp dụng' : ((float) $order['discount_amount'] > 0 ? '−' . $money($order['discount_amount']) : '0 đ') ?></dd></div>
                <div><dt>Phí giao (dự kiến)</dt><dd>Chưa chốt</dd></div>
                <div class="money-total"><dt>Tổng thanh toán</dt><dd><?= $money($goods) ?></dd></div>
            </dl>
            <div class="metric-grid result-metrics">
                <div class="metric"><span class="badge tone-info">Cọc yêu cầu</span><strong><?= $money($deposit) ?></strong></div>
                <div class="metric"><span class="badge tone-neutral">Đã xác minh</span><strong>0 đ</strong></div>
                <div class="metric"><span class="badge tone-warning">Còn thiếu cọc</span><strong><?= $money($deposit) ?></strong></div>
                <div class="metric"><span class="badge tone-neutral">Còn phải thanh toán</span><strong><?= $money($goods) ?></strong></div>
            </div>
            <p class="summary-after">Dự kiến còn sau cọc đủ: <?= $money($goods - $deposit) ?> + phí giao</p>
            <a class="btn btn-secondary btn-block only-desktop" href="<?= site_url('/') ?>">Về danh mục cá</a>
        </div>
        <a class="btn btn-secondary btn-block only-mobile" href="<?= site_url('/') ?>">Về catalog</a>
        <?php /* TODO(CODE-14): lịch sử đơn Customer và tra cứu mốc hạn cọc/trạng thái nguồn. */ ?>
        <a class="btn btn-primary btn-block only-mobile" href="#" role="button" data-soon="<?= esc($soonHistory, 'attr') ?>">Mở lịch sử đơn Customer</a>
        <a class="btn btn-primary btn-block only-mobile" href="#" role="button" data-soon="<?= esc($soonTimeline, 'attr') ?>">Xem mốc hạn cọc và trạng thái nguồn</a>
    </aside>
</div>

<a class="btn btn-primary order-timeline-btn only-desktop" href="#" role="button" data-soon="<?= esc($soonTimeline, 'attr') ?>">Xem mốc hạn cọc và trạng thái nguồn</a>
</div>

<?php if ($accessCode !== null): ?>
    <?php /* Mã bí mật chỉ hiển thị một lần: hộp thoại theo kiểu Figma Overlay/* để không đẩy lệch bố cục MH05-C. */ ?>
    <dialog class="overlay-dialog" id="access-code-dialog" aria-labelledby="code-title" open>
        <h2 class="section-title" id="code-title">Lưu mã tra cứu đơn</h2>
        <p class="overlay-body">Dùng mã đơn <strong><?= esc((string) $order['order_code']) ?></strong> và mã bí mật dưới đây để tra cứu khi không đăng nhập. Mã có hiệu lực 72 giờ và chỉ hiển thị một lần.</p>
        <p class="access-code-value" id="access-code-value"><?= esc($accessCode) ?></p>
        <button type="button" class="btn btn-primary btn-block" data-copy-code>Sao chép mã bí mật</button>
        <button type="button" class="btn btn-secondary btn-block" data-close-dialog>Đóng</button>
    </dialog>
<?php endif ?>
<?= $this->endSection() ?>
