<?php
/**
 * Chi tiết đơn phía người mua — dùng cho trang kết quả đặt hàng (CODE-11) và trang chi tiết đơn (CODE-13).
 * Figma: MH05-C · Mới tiếp nhận (+ Mobile Pending), MH05 · Đơn đã xác minh, MH05-D · Đã xác minh cọc,
 * MH09-C · Quá hạn cọc, MH09-E · Đang đối chiếu khoản bổ sung.
 *
 * @var array<string, mixed>       $order
 * @var list<array<string, mixed>> $items
 * @var array<string, mixed>       $summary  PaymentService::summary()
 * @var array<string, bool>        $gate     PaymentService::depositGate()
 * @var string                     $state    OrderDetailService::STATE_*
 * @var string|null                $overdue  PaymentService::OVERDUE_* (null nếu không quá hạn)
 * @var string|null                $farmName
 * @var bool                       $isHub
 * @var string|null                $accessCode
 * @var bool                       $justPlaced
 * @var string|null                $depositKey
 * @var array<string, string>      $formErrors
 * @var string|null                $formMessage
 * @var string|null                $flashOk
 */
use App\Libraries\OrderDetailService as S;
use App\Libraries\PaymentService as P;
use CodeIgniter\I18n\Time;

helper(['catalog', 'form']);

$money    = static fn ($v): string => number_format((float) $v, 0, ',', '.') . ' đ';
$units    = ['con' => 'con', 'cap' => 'cặp', 'bo' => 'bộ'];
$isB2b    = $order['order_type'] === 'B2B';
$deadline = Time::parse((string) $order['deposit_deadline'])->format('H:i, d/m');
$methods  = ['COD' => 'COD', 'TRANSFER' => 'Chuyển khoản'];
$code     = (string) $order['order_code'];
$phone    = (string) $order['recipient_phone'];
$phone    = preg_match('/^0\d{9}$/D', $phone) === 1 ? substr($phone, 0, 4) . ' ' . substr($phone, 4, 3) . ' ' . substr($phone, 7) : $phone;
$farm     = $farmName === null ? 'đang điều phối' : $farmName;
$farmLbl  = ($isHub ? 'Trại đầu mối: ' : 'Trại phụ trách: ') . $farm;

$s           = $summary;
$feeLabel    = $s['fee_confirmed'] ? 'Phí giao (đã chốt)' : 'Phí giao (dự kiến)';
$feeValue    = $s['fee_known'] ? $money($s['shipping_fee']) : 'Chưa chốt';
$verifiedDep = $s['verified_deposit'];
$shortfall   = $s['deposit_shortfall'];
$pendingNote = $s['pending_count'] > 0;

$soonHistory  = 'Lịch sử đơn của Customer đang được hoàn thiện (CODE-14).';
$soonTimeline = 'Tra cứu mốc hạn cọc và trạng thái nguồn đang được hoàn thiện (CODE-14).';

// Hàng badge trạng thái (Figma "Order and money status") và khung thông báo theo trạng thái đơn.
$sourceBadge = in_array($state, [S::STATE_PENDING_SOURCE], true) || ($state === S::STATE_OVERDUE && ! $gate['source_confirmed'])
    ? ['tone-warning', 'Chờ trại xác nhận', 'Chờ xác nhận']
    : ['tone-success', 'Đã xác nhận', 'Đã xác nhận'];
$moneyBadge = match (true) {
    $state === S::STATE_DEPOSIT_DONE => ['tone-success', 'Đã cọc'],
    $state === S::STATE_OVERDUE      => ['tone-danger', 'Quá hạn cọc'],
    $verifiedDep > 0                 => ['tone-warning', 'Cọc một phần'],
    $pendingNote                     => ['tone-info', 'Đang đối chiếu khoản thu'],
    default                          => ['tone-warning', 'Chưa xác minh khoản thu'],
};
$mobileBadge = match ($state) {
    S::STATE_PENDING_SOURCE => $sourceBadge,
    S::STATE_DEPOSIT_OPEN, S::STATE_AWAITING_FEE => ['tone-success', '', 'Đã xác nhận · ' . ($farmName ?? 'Trại')],
    default => array_merge($moneyBadge, [$moneyBadge[1]]),
};

[$noticeTone, $noticeTitle, $noticeText, $noticeTitleM, $noticeTextM] = match ($state) {
    S::STATE_PENDING_SOURCE => ['tone-warning', 'Đã tiếp nhận yêu cầu',
        'AquaFish đang kiểm tra nguồn. Chưa chuyển cọc. Hạn cọc: ' . $deadline . ' (giờ VN), tính từ lúc đặt.',
        'Đang kiểm tra nguồn', 'Chưa chuyển cọc. Hạn: ' . $deadline . ' (giờ VN), tính từ lúc đặt đơn.'],
    S::STATE_AWAITING_FEE => ['tone-success', ($farmName ?? 'Trại') . ' đã xác nhận nguồn cung',
        'AquaFish đang chốt phí giao. Chưa chuyển cọc. Hạn cọc: ' . $deadline . ' (giờ VN), tính từ lúc đặt.',
        'Đã xác nhận nguồn', 'Đang chốt phí giao. Chưa chuyển cọc. Hạn: ' . $deadline . ' (giờ VN).'],
    S::STATE_DEPOSIT_OPEN => $pendingNote
        ? ['tone-info', 'Đã ghi nhận thông báo của bạn',
            'Số tiền đã xác minh vẫn là ' . $money($verifiedDep) . ' trong lúc Admin đối chiếu. Khi xác minh thêm đủ ' . $money($shortfall) . ', đơn sẽ hiển thị trạng thái Đủ cọc.',
            'Đang đối chiếu khoản thu', 'Đã xác minh ' . $money($verifiedDep) . '. Khi xác minh thêm đủ ' . $money($shortfall) . ', đơn đủ cọc.']
        : ['tone-success', ($farmName ?? 'Trại') . ' đã xác nhận nguồn cung',
            ($verifiedDep > 0 ? 'Thiếu cọc ' . $money($shortfall) . '. Hạn ' : 'Cọc ' . $money($s['deposit_required']) . ' trước ') . $deadline . ' (giờ VN). Hạn tính 24 giờ từ lúc đặt đơn.',
            'Có thể thực hiện cọc', 'Nguồn đã xác nhận. Cọc ' . $money($shortfall) . ' trước ' . $deadline . ' (giờ VN).'],
    S::STATE_DEPOSIT_DONE => ['tone-success', ($farmName ?? 'Trại') . ' đã xác nhận nguồn cung',
        'Cọc ' . $money($verifiedDep) . ' đã được xác minh. Bạn còn thanh toán ' . $money($s['remaining']) . ' khi nhận hàng.',
        'Đã cọc', 'Cọc đã xác minh. Còn ' . $money($s['remaining']) . ' khi nhận hàng.'],
    S::STATE_OVERDUE => ['tone-danger', 'Đơn đã quá hạn cọc',
        'Hạn cọc ' . $deadline . ' (giờ VN) đã qua. Khoản ' . $money($verifiedDep) . ' đã được xác minh. '
            . ($shortfall <= 0 ? 'AquaFish đang đối soát khoản chuyển sau hạn để quyết định tiếp tục đơn.' : 'Liên hệ AquaFish để biết bước xử lý của đơn.'),
        'Quá hạn cọc', 'Hạn ' . $deadline . ' (giờ VN) đã qua. Liên hệ AquaFish để biết bước xử lý.'],
    default => ['tone-neutral', 'Đơn đã hủy', 'Đơn này đã được hủy. Khoản hoàn (nếu có) được AquaFish xử lý riêng.', 'Đã hủy', 'Đơn đã hủy.'],
};

// Figma trang 04 (MH09-A/C/E): bố cục riêng khi đã có khoản thu một phần, đang đối chiếu hoặc quá hạn cọc.
$view = match (true) {
    $state === S::STATE_OVERDUE && ($overdue ?? null) === P::OVERDUE_FARM_LATE => 'farm_late', // MH09-G
    $state === S::STATE_OVERDUE                                  => 'overdue',   // MH09-C
    $state === S::STATE_DEPOSIT_OPEN && $pendingNote             => 'reviewing', // MH09-E
    $state === S::STATE_DEPOSIT_OPEN && $verifiedDep > 0         => 'partial',   // MH09-A
    default                                                      => 'base',      // MH05-C / MH05 / MH05-D
};
$placedAt = Time::parse((string) $order['created_at'])->format('H:i, d/m');
$verifiedTone = $verifiedDep > 0 ? 'tone-success' : 'tone-neutral';
$shortTone    = $shortfall > 0 ? 'tone-warning' : 'tone-success';

$lead = $justPlaced ? 'Vừa đặt từ thiết bị này' : 'Quyền truy cập đã được xác minh';
$receiverNote = match (true) {
    $farmName === null => 'Đơn đang chờ điều phối nguồn · Không tự chọn hoặc chia trại',
    $isHub             => 'Đơn gom, ' . $farmName . ' là trại đầu mối · Không tự chọn hoặc chia trại',
    default            => 'Đơn do ' . $farmName . ' phụ trách · Không tự chọn hoặc chia trại',
};
$err = static fn (string $f): string => esc($formErrors[$f] ?? ' ');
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
<?php if ($view !== 'base'): ?>
    <?php
    /* Figma MH09-A · Cọc một phần / MH09-C · Quá hạn cọc / MH09-E · Đang đối chiếu (+ M09-A mobile). */
    [$vBadge, $vTitle, $vTitleM, $vLead] = match ($view) {
        'partial'   => [['tone-warning', 'Còn thiếu cọc', 'Cần cọc thêm'], 'Chi tiết đơn · Cọc một phần', 'Còn thiếu cọc',
            ($farmName ?? 'Trại') . ' đã xác nhận nguồn · ' . ($methods[$order['selected_payment_method']] ?? 'COD') . ' phần còn lại'],
        'overdue'   => [['tone-danger', 'Quá hạn cọc', 'Quá hạn cọc'], 'Chi tiết đơn · Quá hạn cọc', 'Quá hạn cọc',
            'Trạng thái khoản thu và trạng thái đơn hiển thị riêng'],
        'farm_late' => [['tone-warning', 'Quá hạn cọc', 'Quá hạn cọc'],
            $gate['source_confirmed'] ? 'Nguồn xác nhận sau khi đơn đã quá hạn' : 'Đơn đã hết hạn cọc khi chờ nguồn',
            'Quá hạn khi chờ nguồn', 'Hạn cọc gốc giữ nguyên · không chuyển cọc cho đơn này'],
        default     => [['tone-info', 'Chờ đối chiếu', 'Chờ đối chiếu'], $verifiedDep > 0 ? 'Đang đối chiếu khoản bổ sung' : 'Đang đối chiếu khoản cọc',
            'Đang đối chiếu', 'Trạng thái sau khi khách báo đã chuyển'],
    };
    [$nTone, $nTitle, $nText] = match ($view) {
        'partial' => ['tone-warning', 'Bạn cần cọc thêm ' . $money($shortfall),
            'Khoản ' . $money($verifiedDep) . ' đã được xác minh. Cọc thêm trước ' . $deadline . ' (giờ VN). Sau khi đủ cọc, COD còn ' . $money($s['after_deposit']) . '.'],
        'overdue' => [$noticeTone, $noticeTitle, $noticeText],
        'farm_late' => ['tone-warning', 'Không chuyển cọc cho đơn cũ',
            ($gate['source_confirmed'] ? 'Nguồn được xác nhận sau hạn cọc.' : 'Hạn cọc đã qua trong lúc chờ nguồn.')
            . ' Nếu vẫn muốn mua, liên hệ AquaFish để xác nhận lại và tạo đơn mới có hạn mới; khoản đã xác minh (nếu có) được đối soát riêng.'],
        default   => ['tone-info', 'Đã ghi nhận thông báo của bạn', $noticeText],
    };
    ?>
    <div class="detail-head">
        <span class="badge <?= $vBadge[0] ?>"><span class="only-desktop"><?= esc($vBadge[1]) ?></span><span class="only-mobile"><?= esc($vBadge[2]) ?></span></span>
        <h1 class="page-title"><span class="only-desktop"><?= esc($vTitle) ?></span><span class="only-mobile"><?= esc($vTitleM) ?></span></h1>
        <p class="page-lead"><?= esc($code) ?> · <span class="only-desktop"><?= esc($vLead) ?></span><span class="only-mobile"><?= $view === 'partial' ? 'Đã xác nhận nguồn' : esc($vLead) ?></span></p>
    </div>

    <div class="checkout-columns detail-columns">
        <div class="checkout-form">
            <div class="notice <?= $nTone ?>" role="status">
                <p class="notice-title"><?= esc($nTitle) ?></p>
                <p><?= esc($nText) ?></p>
            </div>

            <?php if ($view === 'partial' || $view === 'overdue'): ?>
                <section class="checkout-card only-desktop" aria-labelledby="items-title">
                    <h2 class="section-title" id="items-title">Sản phẩm đã đặt</h2>
                    <ul class="order-lines compact">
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
                                    <span class="order-line-spec"><?= (int) $item['quantity'] ?> <?= esc($units[$item['sale_unit_snapshot']] ?? (string) $item['sale_unit_snapshot']) ?> × <?= $money($item['unit_price']) ?>&nbsp;&nbsp;·&nbsp;&nbsp;<?= $money($item['line_total']) ?></span>
                                </span>
                            </li>
                        <?php endforeach ?>
                    </ul>
                </section>
            <?php endif ?>

            <?php if ($view === 'partial'): ?>
                <section class="checkout-card only-desktop" aria-labelledby="topup-title">
                    <h2 class="section-title" id="topup-title">Chuyển phần cọc còn thiếu</h2>
                    <p class="detail-text">Nội dung chuyển khoản: <?= esc($code) ?></p>
                    <p class="detail-text">Thông tin tài khoản minh họa. Khoản bổ sung chỉ được ghi nhận sau đối chiếu.</p>
                </section>
                <div class="detail-actions only-desktop">
                    <button type="button" class="btn btn-coral" data-open-dialog="deposit-dialog">Đã chuyển · Chờ đối chiếu</button>
                    <?php /* TODO(CODE-18): yêu cầu hủy theo điều kiện. */ ?>
                    <a class="btn btn-primary" href="#" role="button" data-soon="Yêu cầu hủy đơn đang được hoàn thiện (CODE-18).">Yêu cầu hủy</a>
                </div>
            <?php elseif ($view === 'overdue'): ?>
                <section class="checkout-card next-steps" aria-labelledby="next-title">
                    <h2 class="section-title" id="next-title">Bước tiếp theo</h2>
                    <?php /* Nhánh khách trễ (README "Quá hạn cọc"): Admin tổng đối soát rồi quyết định tiếp tục hay đóng đơn. */ ?>
                    <p><a href="#" role="button" data-soon="Trang hỗ trợ đơn hàng đang được hoàn thiện.">Xem hỗ trợ xử lý đơn →</a><span>Kênh liên hệ sẽ do nhóm điền.</span></p>
                    <p><a href="#" role="button" data-soon="<?= esc($soonTimeline, 'attr') ?>">Xem trạng thái chờ nguồn →</a><span>Trường hợp cần đối chiếu mốc nguồn và mốc cọc.</span></p>
                </section>
            <?php elseif ($view === 'farm_late'): ?>
                <section class="checkout-card" aria-labelledby="farm-late-timeline">
                    <h2 class="section-title" id="farm-late-timeline">Mốc thời gian (giờ VN)</h2>
                    <dl class="money-rows ledger">
                        <div><dt>Đặt đơn</dt><dd><?= esc($placedAt) ?></dd></div>
                        <div><dt>Hết hạn cọc</dt><dd><?= esc($deadline) ?></dd></div>
                        <div><dt><?= $order['stock_deducted_at'] ? 'Nguồn xác nhận sau hạn' : 'Nguồn' ?></dt>
                            <dd><?= $order['stock_deducted_at'] ? esc(Time::parse((string) $order['stock_deducted_at'])->format('H:i, d/m')) : 'Chưa xác nhận' ?></dd></div>
                    </dl>
                </section>
                <?php /* TODO(CODE-18/P7): trang hỗ trợ + đóng đơn cũ, tạo đơn mới (README "Quá hạn cọc"). */ ?>
                <a class="btn btn-coral btn-block" href="#" role="button" data-soon="Trang hỗ trợ đơn hàng đang được hoàn thiện.">Xem hỗ trợ</a>
            <?php endif ?>
        </div>

        <aside class="checkout-summary" aria-labelledby="summary-title">
            <div class="summary-box">
                <h2 class="section-title" id="summary-title"><?= $isB2b ? 'Giá sỉ & tiền cọc' : 'Thanh toán & cọc' ?></h2>
                <dl class="money-rows ledger">
                    <div><dt>Tiền hàng</dt><dd><?= $money($order['subtotal']) ?></dd></div>
                    <div><dt><?= $isB2b ? 'Ưu đãi B2C' : 'Giảm giá' ?></dt>
                        <dd><?= $isB2b ? 'Không áp dụng' : ((float) $order['discount_amount'] > 0 ? '−' . $money($order['discount_amount']) : '0 đ') ?></dd></div>
                    <div><dt><span class="only-desktop"><?= esc($feeLabel) ?></span><span class="only-mobile">Phí giao</span></dt><dd><?= esc($feeValue) ?></dd></div>
                    <div class="ledger-strong ledger-sep"><dt>Tổng đơn</dt><dd><?= $money($s['total']) ?></dd></div>
                    <div><dt>Cọc yêu cầu</dt><dd><?= $money($s['deposit_required']) ?></dd></div>
                    <div><dt>Đã xác minh</dt><dd><?= $money($verifiedDep) ?></dd></div>
                    <div class="ledger-strong ledger-sep ledger-warn"><dt>Còn thiếu cọc</dt><dd><?= $money($shortfall) ?></dd></div>
                    <div class="ledger-strong ledger-sep"><dt><?= $view === 'farm_late' ? 'Còn phải trả của đơn cũ' : 'Tổng còn phải thanh toán' ?></dt><dd><?= $money($s['remaining']) ?></dd></div>
                </dl>
            </div>
            <?php if ($view === 'partial' || $view === 'overdue'): ?>
                <section class="checkout-card" aria-labelledby="timeline-title">
                    <h2 class="section-title" id="timeline-title">Mốc thời gian</h2>
                    <p class="detail-text">Đặt đơn <?= esc($placedAt) ?> · Hạn cọc <?= esc($deadline) ?> (giờ VN).</p>
                    <p class="detail-text">Hạn cọc được tính 24 giờ từ thời điểm đặt đơn.</p>
                </section>
            <?php endif ?>
            <?php if ($view === 'partial'): ?>
                <button type="button" class="btn btn-coral btn-block only-mobile" data-open-dialog="deposit-dialog">Đã chuyển · Chờ đối chiếu</button>
                <a class="btn btn-primary btn-block only-mobile" href="#" role="button" data-soon="Yêu cầu hủy đơn đang được hoàn thiện (CODE-18).">Yêu cầu hủy</a>
            <?php endif ?>
        </aside>
    </div>

    <?php if ($view === 'reviewing'): ?>
        <div class="detail-actions">
            <a class="btn btn-primary" href="<?= site_url('/') ?>">Về danh mục cá</a>
            <?php if ($gate['open']): ?>
                <button type="button" class="btn btn-primary" data-open-dialog="deposit-dialog">Báo thêm khoản đã chuyển</button>
            <?php endif ?>
        </div>
    <?php endif ?>
<?php else: ?>
<h1 class="page-title"><span class="only-desktop">Chi tiết đơn hàng</span><span class="only-mobile">Chi tiết đơn</span></h1>
<p class="page-lead only-desktop"><?= esc($code) ?> · <?= $isB2b ? 'Đơn giá sỉ B2B' : 'Đơn mua lẻ' ?> · <?= esc($lead) ?></p>

<ul class="order-status" aria-label="Trạng thái đơn">
    <li class="badge <?= $sourceBadge[0] ?> only-desktop"><?= esc($sourceBadge[1]) ?></li>
    <li class="badge <?= $mobileBadge[0] ?> only-mobile"><?= esc($mobileBadge[2]) ?></li>
    <li class="badge <?= $moneyBadge[0] ?> only-desktop"><?= esc($moneyBadge[1]) ?></li>
    <li class="badge tone-info only-desktop"><?= esc($farmLbl) ?></li>
</ul>

<div class="notice <?= $noticeTone ?> only-desktop" role="status">
    <p class="notice-title"><?= esc($noticeTitle) ?></p>
    <p><?= esc($noticeText) ?></p>
</div>
<div class="notice <?= $state === S::STATE_DEPOSIT_OPEN ? 'tone-info' : $noticeTone ?> only-mobile" role="status">
    <p class="notice-title"><?= esc($noticeTitleM) ?></p>
    <p><?= esc($noticeTextM) ?></p>
</div>

<div class="checkout-columns">
    <div class="checkout-form">
        <section class="checkout-card" aria-labelledby="items-title">
            <h2 class="section-title only-desktop" id="items-title">Sản phẩm đã đặt</h2>
            <p class="order-code-title only-mobile"><?= esc($code) ?></p>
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
                <?= esc($receiverNote) ?></p>
        </section>

        <?php if ($gate['open']): ?>
            <?php /* Figma MH05 "Deposit instructions unlocked": chỉ hiện khi đủ ba điều kiện (contract 2.1). */ ?>
            <section class="checkout-card deposit-guide only-desktop" aria-labelledby="guide-title">
                <h2 class="section-title" id="guide-title">Hướng dẫn cọc sau xác nhận</h2>
                <p class="deposit-guide-lines">
                    Cọc yêu cầu: <?= $money($shortfall) ?> · Hạn: <?= esc($deadline) ?> (giờ VN)<br>
                    Thông tin tài khoản minh họa<br>
                    Nội dung chuyển khoản: <?= esc($code) ?>
                </p>
                <p class="deposit-guide-note">Không dùng QR/ngân hàng thật trong bản demo. Gửi chứng từ chưa đồng nghĩa tiền đã được xác minh.</p>
                <button type="button" class="btn btn-primary deposit-guide-btn" data-open-dialog="deposit-dialog">Đã chuyển · chờ đối chiếu</button>
            </section>
        <?php endif ?>
    </div>

    <aside class="checkout-summary" aria-labelledby="summary-title">
        <div class="summary-box">
            <h2 class="section-title only-desktop" id="summary-title"><?= $isB2b ? 'Giá sỉ & tiền cọc' : 'Thanh toán & cọc' ?></h2>
            <dl class="money-rows">
                <div><dt>Tiền hàng</dt><dd><?= $money($order['subtotal']) ?></dd></div>
                <div><dt><?= $isB2b ? 'Ưu đãi B2C' : 'Giảm giá' ?></dt>
                    <dd><?= $isB2b ? 'Không áp dụng' : ((float) $order['discount_amount'] > 0 ? '−' . $money($order['discount_amount']) : '0 đ') ?></dd></div>
                <div><dt><?= esc($feeLabel) ?></dt><dd><?= esc($feeValue) ?></dd></div>
                <div class="money-total"><dt>Tổng thanh toán</dt><dd><?= $money($s['total']) ?></dd></div>
            </dl>
            <div class="metric-grid result-metrics">
                <div class="metric"><span class="badge tone-info">Cọc yêu cầu</span><strong><?= $money($s['deposit_required']) ?></strong></div>
                <div class="metric"><span class="badge <?= $verifiedTone ?>">Đã xác minh</span><strong><?= $money($verifiedDep) ?></strong></div>
                <div class="metric"><span class="badge <?= $shortTone ?>">Còn thiếu cọc</span><strong><?= $money($shortfall) ?></strong></div>
                <div class="metric"><span class="badge tone-neutral">Còn phải thanh toán</span><strong><?= $money($s['remaining']) ?></strong></div>
            </div>
            <?php if ($state === S::STATE_DEPOSIT_DONE): ?>
                <p class="summary-after">Cọc đã xác minh đủ.</p>
                <div class="verified-box">
                    <p class="verified-title">Khoản thu đã được xác minh</p>
                    <p><?= $money($verifiedDep) ?> đã ghi nhận. COD chỉ còn <?= $money($s['remaining']) ?>.</p>
                </div>
            <?php else: ?>
                <p class="summary-after">Dự kiến còn sau cọc đủ: <?= $money($s['after_deposit']) ?><?= $s['fee_known'] ? '' : ' + phí giao' ?></p>
            <?php endif ?>
            <a class="btn btn-secondary btn-block only-desktop" href="<?= site_url('/') ?>">Về danh mục cá</a>
        </div>
        <a class="btn btn-secondary btn-block only-mobile" href="<?= site_url('/') ?>">Về catalog</a>
        <?php if ($gate['open']): ?>
            <button type="button" class="btn btn-primary btn-block only-mobile" data-open-dialog="deposit-dialog">Đã chuyển · chờ đối chiếu</button>
        <?php elseif ($state === S::STATE_PENDING_SOURCE || $state === S::STATE_AWAITING_FEE): ?>
            <?php /* TODO(CODE-14): lịch sử đơn Customer và tra cứu mốc hạn cọc/trạng thái nguồn. */ ?>
            <a class="btn btn-primary btn-block only-mobile" href="#" role="button" data-soon="<?= esc($soonHistory, 'attr') ?>">Mở lịch sử đơn Customer</a>
            <a class="btn btn-primary btn-block only-mobile" href="#" role="button" data-soon="<?= esc($soonTimeline, 'attr') ?>">Xem mốc hạn cọc và trạng thái nguồn</a>
        <?php endif ?>
    </aside>
</div>

<?php if ($state === S::STATE_PENDING_SOURCE || $state === S::STATE_AWAITING_FEE): ?>
    <a class="btn btn-primary order-timeline-btn only-desktop" href="#" role="button" data-soon="<?= esc($soonTimeline, 'attr') ?>">Xem mốc hạn cọc và trạng thái nguồn</a>
<?php endif ?>
<?php endif ?>
</div>

<?php if ($flashOk): ?>
    <?php /* Figma Overlay/WAIT_VERIFY (520 × 248): sau khi khách báo đã chuyển. */ ?>
    <dialog class="overlay-dialog" id="wait-verify-dialog" aria-labelledby="wait-title" open data-auto-open>
        <h2 class="section-title" id="wait-title">Đang chờ đối chiếu</h2>
        <p class="overlay-body">Thông tin chuyển khoản đã được gửi. Chỉ Admin xác minh giao dịch mới làm thay đổi số tiền đã thu.</p>
        <button type="button" class="btn btn-secondary btn-block" data-close-dialog>Đóng</button>
    </dialog>
<?php endif ?>

<?php if ($gate['open'] && $depositKey !== null): ?>
    <?php /* P2 · Báo đã chuyển cọc — hộp thoại theo Figma Overlay/WAIT_VERIFY (520, padding 32, gap 16). */ ?>
    <dialog class="overlay-dialog" id="deposit-dialog" aria-labelledby="deposit-title" <?= $formMessage ? 'open data-auto-open' : '' ?>>
        <form method="post" action="<?= site_url('don-hang/' . rawurlencode($code) . '/bao-chuyen-coc') ?>" enctype="multipart/form-data" class="deposit-form" novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="idempotency_key" value="<?= esc($depositKey, 'attr') ?>">
            <h2 class="section-title" id="deposit-title">Báo đã chuyển cọc</h2>
            <p class="overlay-body">Nội dung chuyển khoản: <strong><?= esc($code) ?></strong>. AquaFish đối chiếu với sao kê rồi mới xác minh; trong lúc chờ, số tiền đã xác minh chưa thay đổi.</p>
            <?php if ($formMessage): ?><p class="field-hint" role="alert"><?= esc($formMessage) ?></p><?php endif ?>

            <div class="field">
                <label class="field-label" for="d-amount">Số tiền đã chuyển *</label>
                <input class="field-box<?= isset($formErrors['amount']) ? ' is-invalid' : '' ?>" id="d-amount" name="amount" inputmode="numeric" required
                       value="<?= esc(old('amount', number_format(max($shortfall, 0), 0, ',', '.')), 'attr') ?>" aria-describedby="err-amount">
                <p class="field-hint" id="err-amount"><?= $err('amount') ?></p>
            </div>
            <div class="field">
                <label class="field-label" for="d-paid">Thời điểm chuyển *</label>
                <input class="field-box<?= isset($formErrors['paid_at']) ? ' is-invalid' : '' ?>" id="d-paid" name="paid_at" type="datetime-local" required
                       value="<?= esc(old('paid_at', date('Y-m-d\TH:i')), 'attr') ?>" aria-describedby="err-paid_at">
                <p class="field-hint" id="err-paid_at"><?= $err('paid_at') ?></p>
            </div>
            <div class="field">
                <label class="field-label" for="d-ref">Mã giao dịch ngân hàng *</label>
                <input class="field-box<?= isset($formErrors['reference_code']) ? ' is-invalid' : '' ?>" id="d-ref" name="reference_code" maxlength="120" required
                       value="<?= esc(old('reference_code', ''), 'attr') ?>" placeholder="Ví dụ: FT26355123456" aria-describedby="err-reference_code">
                <p class="field-hint" id="err-reference_code"><?= $err('reference_code') ?></p>
            </div>
            <div class="field">
                <label class="field-label" for="d-proof">Ảnh chứng từ (không bắt buộc)</label>
                <input class="field-box field-file<?= isset($formErrors['proof']) ? ' is-invalid' : '' ?>" id="d-proof" name="proof" type="file" accept="image/jpeg,image/png,image/webp,application/pdf" aria-describedby="err-proof">
                <p class="field-hint" id="err-proof"><?= $err('proof') ?></p>
            </div>
            <button type="submit" class="btn btn-primary btn-block">Gửi thông báo đã chuyển</button>
            <button type="button" class="btn btn-secondary btn-block" data-close-dialog>Đóng</button>
        </form>
    </dialog>
<?php endif ?>

<?php if ($accessCode !== null): ?>
    <?php /* Mã bí mật chỉ hiển thị một lần: hộp thoại theo kiểu Figma Overlay/* để không đẩy lệch bố cục MH05-C. */ ?>
    <dialog class="overlay-dialog" id="access-code-dialog" aria-labelledby="code-title" open data-auto-open>
        <h2 class="section-title" id="code-title">Lưu mã tra cứu đơn</h2>
        <p class="overlay-body">Dùng mã đơn <strong><?= esc($code) ?></strong> và mã bí mật dưới đây để tra cứu khi không đăng nhập. Mã có hiệu lực 72 giờ và chỉ hiển thị một lần.</p>
        <p class="access-code-value" id="access-code-value"><?= esc($accessCode) ?></p>
        <button type="button" class="btn btn-primary btn-block" data-copy-code>Sao chép mã bí mật</button>
        <button type="button" class="btn btn-secondary btn-block" data-close-dialog>Đóng</button>
    </dialog>
<?php endif ?>
<?= $this->endSection() ?>
