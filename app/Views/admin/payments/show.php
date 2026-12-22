<?php
/**
 * CODE-13 · Admin tổng xử lý tiền của một đơn: chốt phí (P1), xác minh khoản thu (P3), ghi thu phần còn lại (P4).
 * Figma MH07-A…E · Xử lý đơn Admin (+ MH07 · Mobile Admin Detail): cột trái "Trạng thái vận hành" + "Xác minh khoản thu",
 * cột phải "Thanh toán & cọc" (4 ô) + "Nhật ký xử lý".
 *
 * @var array<string, mixed>       $order
 * @var list<array<string, mixed>> $items
 * @var list<array<string, mixed>> $payments
 * @var array<string, mixed>       $summary
 * @var array<string, bool>        $gate
 * @var array<string, mixed>       $quote
 * @var array<string, mixed>|null  $origin
 * @var string|null                $overdue  PaymentService::OVERDUE_*
 * @var string                     $balanceKey
 * @var array<string, string>      $errors
 */
use App\Libraries\PaymentService as P;
use CodeIgniter\I18n\Time;

helper(['catalog', 'form']);

$money  = static fn ($v): string => number_format((float) $v, 0, ',', '.') . ' đ';
$time   = static fn (?string $v): string => $v === null ? '—' : Time::parse($v)->format('H:i, d/m/Y');
$s      = $summary;
$id     = (int) $order['id'];
$code   = (string) $order['order_code'];
$units  = ['con' => 'con', 'cap' => 'cặp', 'bo' => 'bộ'];
$kinds  = ['DEPOSIT' => 'Cọc', 'BALANCE' => 'Phần còn lại'];
$states = ['PENDING' => ['tone-warning', 'Chờ xác minh'], 'VERIFIED' => ['tone-success', 'Đã xác minh'], 'REJECTED' => ['tone-danger', 'Từ chối']];
$feeConfirmed = $order['shipping_fee_status'] === 'CONFIRMED';
$status       = (string) $order['status'];
$closed       = in_array($status, ['HANDED_OVER', 'DELIVERED', 'CANCELLED'], true);
$delivered    = in_array($status, ['HANDED_OVER', 'DELIVERED'], true);
$deadline     = Time::parse((string) $order['deposit_deadline'])->format('H:i, d/m');
$depositDone  = $s['deposit_shortfall'] <= 0;
$overdueBranch = $overdue ?? null;
$farm         = $origin['name'] ?? null;
$pending      = array_values(array_filter($payments, static fn (array $p): bool => $p['status'] === 'PENDING'));
$err          = static fn (string $f): string => esc($errors[$f] ?? '');

$statusBadge = match ($status) {
    'NEEDS_COORDINATION' => ['tone-warning', 'Chờ điều phối'],
    'PENDING_SOURCE'     => ['tone-warning', 'Chờ trại xác nhận'],
    'SOURCE_CONFIRMED'   => ['tone-success', 'Đã xác nhận'],
    'PREPARING'          => ['tone-info', 'Đang chuẩn bị'],
    'HANDED_OVER'        => ['tone-info', 'Đã bàn giao vận chuyển'],
    'DELIVERED'          => ['tone-success', 'Đã giao'],
    'CANCELLED'          => ['tone-danger', 'Đã hủy'],
    default              => ['tone-neutral', $status],
};
// Figma MH07: nút "Chuẩn bị / Đóng gói" khóa khi chưa đủ cọc (A/B), mở khi đủ (C), "Đã giao hàng" khi đã giao (E).
[$prepLabel, $prepEnabled] = match (true) {
    $delivered                          => ['Đã giao hàng', false],
    $status === 'CANCELLED'             => ['Đơn đã hủy', false],
    $depositDone && $overdueBranch === null && $status !== 'NEEDS_COORDINATION' && $status !== 'PENDING_SOURCE' => ['Chuẩn bị / Đóng gói', true],
    default                             => ['Chuẩn bị / Đóng gói', false],
};
$opsNotice = match (true) {
    $delivered && $s['remaining'] > 0 => ['tone-warning', 'Đã giao · chưa thu đủ', 'Đã giao hàng. Còn phải thu ' . $money($s['remaining']) . '. Đối chiếu khoản thu trước khi cập nhật thanh toán.'],
    $status === 'CANCELLED'           => ['tone-neutral', 'Đơn đã hủy', 'Không xác minh thêm khoản thu cho đơn đã hủy.'],
    $overdueBranch === P::OVERDUE_FARM_LATE => ['tone-danger', 'Quá hạn · nguồn xác nhận trễ',
        'Hạn ' . $deadline . ' (giờ VN) đã qua khi ' . ($order['stock_deducted_at'] ? 'nguồn được xác nhận sau hạn' : 'nguồn chưa xác nhận')
        . '. Khách không chuyển cọc cho đơn này. Liên hệ khách; nếu khách tiếp tục: đóng đơn cũ và tạo đơn mới có hạn mới.'],
    $overdueBranch === P::OVERDUE_CUSTOMER_LATE => ['tone-danger', 'Quá hạn · khách chưa đủ cọc',
        'Hạn ' . $deadline . ' (giờ VN) đã qua, nguồn đã xác nhận trong hạn. '
        . ($depositDone ? 'Cọc đã xác minh đủ (có khoản chuyển sau hạn): đối soát rồi quyết định tiếp tục hoặc đóng đơn.'
                        : 'Còn thiếu cọc ' . $money($s['deposit_shortfall']) . '. Đối soát khoản thu trước khi quyết định tiếp tục hay đóng đơn.')],
    ! $depositDone                    => ['tone-warning', 'Chưa thể chuẩn bị hàng', 'Thiếu cọc ' . $money($s['deposit_shortfall']) . '. Hạn ' . $deadline . ' (giờ VN).'],
    default                           => null,
};
$summaryNote = match (true) {
    $s['remaining'] <= 0 && $feeConfirmed => 'Đã thu đủ.',
    $depositDone && $delivered            => 'Cọc đã xác minh đủ. Còn phải thu ' . $money($s['remaining']) . '.',
    $depositDone                          => 'Cọc đã xác minh đủ. Có thể bắt đầu chuẩn bị.',
    default                               => 'Dự kiến còn sau cọc đủ: ' . $money($s['after_deposit']),
};
$missing = array_keys(array_filter([
    'trại chưa xác nhận nguồn' => ! $gate['source_confirmed'],
    'phí giao chưa chốt'       => ! $gate['fee_confirmed'],
    'đã qua hạn cọc'           => ! $gate['before_deadline'],
]));
$verifiedTone = $s['verified_deposit'] > 0 ? 'tone-success' : 'tone-neutral';
$shortTone    = $depositDone ? 'tone-success' : 'tone-warning';
?>
<?= $this->extend('layouts/admin') ?>
<?= $this->section('content') ?>
<h1 class="page-title"><span class="only-desktop">Xử lý đơn <?= esc($code) ?></span><span class="only-mobile">Xử lý đơn</span></h1>
<p class="page-lead">
    <span class="only-desktop">Admin tổng · Chốt phí giao, xác minh khoản thu và ghi thu phần còn lại. Đặt <?= $time($order['created_at']) ?> · Hạn cọc gốc <?= $time($order['deposit_deadline']) ?>.</span>
    <span class="only-mobile"><span class="badge <?= $statusBadge[0] ?> admin-mobile-badge"><?= esc($statusBadge[1]) ?><?= $farm ? ' · ' . esc($farm) : '' ?></span><br><?= esc($code) ?></span>
</p>

<?php if (session()->getFlashdata('success')): ?>
    <div class="notice tone-success" role="status"><p class="notice-title"><?= esc((string) session()->getFlashdata('success')) ?></p></div>
<?php endif ?>
<?php if (session()->getFlashdata('error')): ?>
    <div class="notice tone-danger" role="alert"><p class="notice-title"><?= esc((string) session()->getFlashdata('error')) ?></p></div>
<?php endif ?>

<div class="admin-columns">
    <div class="admin-col">
        <section class="checkout-card m-order-2" aria-labelledby="h-ops">
            <h2 class="section-title only-desktop" id="h-ops">Trạng thái vận hành</h2>
            <span class="badge <?= $statusBadge[0] ?> ops-badge only-desktop"><?= esc($statusBadge[1]) ?></span>
            <ul class="order-lines only-desktop">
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
            <p class="ops-stock">
                <?php if ($order['stock_deducted_at'] !== null): ?>
                    Đã kiểm tra / trừ tồn một lần lúc <?= $time($order['stock_deducted_at']) ?><br>
                    <?= $farm ? ($order['allocation_type'] === 'MULTI' ? 'Đơn gom · trại đầu mối: ' : 'Trại cung ứng: ') . esc($farm) : '' ?>
                <?php else: ?>
                    Chưa trừ tồn · chờ trại xác nhận nguồn. <a href="<?= site_url('admin/allocations/' . $id) ?>">Điều phối nguồn đơn này →</a>
                <?php endif ?>
            </p>
            <?php if ($prepEnabled): ?>
                <?php /* Đơn tự sang PREPARING khi đủ cọc đúng hạn (PaymentService); đóng gói/bàn giao thuộc luồng vận hành trại. */ ?>
                <a class="btn btn-coral btn-block" href="#" role="button" data-soon="Đơn đã đủ cọc (<?= esc($status) ?>). Thao tác đóng gói/bàn giao thuộc luồng vận hành trại.">Chuẩn bị / Đóng gói</a>
            <?php else: ?>
                <button type="button" class="btn btn-block" disabled><?= esc($prepLabel) ?></button>
            <?php endif ?>
            <?php if ($opsNotice !== null): ?>
                <div class="notice <?= $opsNotice[0] ?>" role="status">
                    <p class="notice-title"><?= esc($opsNotice[1]) ?></p>
                    <p><?= esc($opsNotice[2]) ?></p>
                </div>
            <?php endif ?>
            <?php if ($overdueBranch !== null): ?>
                <?php /* README "Quá hạn cọc": không tự hủy; Admin tổng quyết định. Đóng đơn/tạo đơn mới = P5/P7 (CODE-18). */ ?>
                <div class="admin-actions">
                    <?php if ($overdueBranch === P::OVERDUE_CUSTOMER_LATE): ?>
                        <form method="post" action="<?= site_url('admin/payments/' . $id . '/continue') ?>">
                            <?= csrf_field() ?>
                            <button class="btn btn-primary" type="submit" <?= $depositDone && $feeConfirmed ? '' : 'disabled' ?>>Đối soát xong · tiếp tục đơn</button>
                        </form>
                    <?php endif ?>
                    <a class="btn btn-danger-soft" href="#" role="button" data-soon="Đóng đơn quá hạn và tạo đơn mới (P5/P7) đang được hoàn thiện (CODE-18).">Đóng đơn<?= $overdueBranch === P::OVERDUE_FARM_LATE ? ' cũ · tạo đơn mới' : '' ?></a>
                </div>
            <?php endif ?>
        </section>

        <?php if (! $feeConfirmed): ?>
            <section class="checkout-card m-order-3" aria-labelledby="h-fee">
                <h2 class="section-title" id="h-fee">Chốt phí giao hàng</h2>
                <p class="receipt-meta">Phí dự kiến khách đã thấy: <?= (float) $order['shipping_fee'] > 0 ? $money($order['shipping_fee']) : 'chưa có' ?> · Địa chỉ: <?= esc((string) $order['shipping_address']) ?></p>
                <?php if ($quote['ok']): ?>
                    <p class="fee-quote">Điểm xuất phát: <strong><?= esc((string) $quote['origin']['name']) ?></strong>
                        (<?= $order['allocation_type'] === 'MULTI' ? 'trại đầu mối' : 'trại cung ứng' ?>) ·
                        <?= number_format((float) $quote['distance_km'], 2, ',', '.') ?> km → <strong><?= $money($quote['fee']) ?></strong></p>
                    <p class="admin-caption">30.000 đ cho 10 km đầu, thêm 3.000 đ mỗi km vượt (làm tròn lên).</p>
                    <form class="admin-form" method="post" action="<?= site_url('admin/payments/' . $id . '/confirm-fee') ?>">
                        <?= csrf_field() ?>
                        <button class="btn btn-primary btn-block" type="submit" <?= $closed ? 'disabled' : '' ?>>Chốt phí <?= $money($quote['fee']) ?></button>
                    </form>
                <?php else: ?>
                    <div class="notice tone-warning" role="status"><p><?= esc((string) $quote['message']) ?></p></div>
                <?php endif ?>
                <form class="admin-form" method="post" action="<?= site_url('admin/payments/' . $id . '/coordinates') ?>">
                    <?= csrf_field() ?>
                    <div class="field-row-2">
                        <div class="field">
                            <label class="field-label" for="a-lat">Vĩ độ giao</label>
                            <input class="field-box<?= isset($errors['coordinates']) ? ' is-invalid' : '' ?>" id="a-lat" name="latitude" inputmode="decimal" placeholder="10.4550"
                                   value="<?= esc((string) old('latitude', (string) ($order['shipping_latitude'] ?? '')), 'attr') ?>">
                        </div>
                        <div class="field">
                            <label class="field-label" for="a-lng">Kinh độ giao</label>
                            <input class="field-box<?= isset($errors['coordinates']) ? ' is-invalid' : '' ?>" id="a-lng" name="longitude" inputmode="decimal" placeholder="105.6400"
                                   value="<?= esc((string) old('longitude', (string) ($order['shipping_longitude'] ?? '')), 'attr') ?>">
                        </div>
                    </div>
                    <p class="field-hint" role="alert"><?= $err('coordinates') ?></p>
                    <button class="btn btn-secondary btn-block" type="submit" <?= $closed ? 'disabled' : '' ?>>Lưu tọa độ giao</button>
                </form>
            </section>
        <?php endif ?>

        <section class="checkout-card m-order-4" aria-labelledby="h-verify">
            <h2 class="section-title" id="h-verify">Xác minh khoản thu</h2>
            <?php foreach ($pending as $p): ?>
                <?php $late = $p['payment_kind'] === 'DEPOSIT' && $p['paid_at'] !== null && strtotime((string) $p['paid_at']) > strtotime((string) $order['deposit_deadline']) ?>
                <form class="admin-form receipt" method="post" action="<?= site_url('admin/payments/verify/' . (int) $p['id']) ?>">
                    <?= csrf_field() ?>
                    <p class="receipt-head">Khách báo chuyển <?= $money($p['amount']) ?>
                        <span class="badge tone-warning is-small">Chờ xác minh</span>
                        <?= $late ? '<span class="badge tone-danger is-small">Chuyển sau hạn cọc</span>' : '' ?>
                        <?= $p['duplicate_reference'] ? '<span class="badge tone-danger is-small">Trùng mã với khoản khác</span>' : '' ?></p>
                    <p class="receipt-meta">Khách chuyển lúc <?= $time($p['paid_at']) ?> · Mã giao dịch <?= esc((string) ($p['reference_code'] ?? '—')) ?>
                        <?php if ($p['proof_url']): ?> · <a href="<?= site_url('admin/payments/proof/' . (int) $p['id']) ?>" target="_blank" rel="noopener">Xem chứng từ</a><?php endif ?></p>
                    <div class="field">
                        <label class="field-label" for="recv-<?= (int) $p['id'] ?>">Tiền vào tài khoản lúc</label>
                        <input class="field-box<?= isset($errors['received_at']) ? ' is-invalid' : '' ?>" id="recv-<?= (int) $p['id'] ?>" type="datetime-local" name="received_at"
                               value="<?= esc((string) old('received_at', date('Y-m-d\TH:i')), 'attr') ?>">
                        <p class="field-hint"><?= $err('received_at') ?></p>
                    </div>
                    <div class="admin-actions">
                        <button class="btn btn-secondary" type="submit" name="decision" value="REJECTED">Từ chối</button>
                        <button class="btn btn-primary" type="submit" name="decision" value="VERIFIED">Xác minh <?= $money($p['amount']) ?></button>
                    </div>
                </form>
            <?php endforeach ?>

            <?php if ($pending === [] && ! $depositDone): ?>
                <p class="receipt-meta">Chưa có khoản khách báo đã chuyển. Khi khách báo chuyển, khoản sẽ hiện ở đây để đối chiếu với sao kê.</p>
            <?php endif ?>

            <?php if ($depositDone && $feeConfirmed && $s['remaining'] > 0 && $status !== 'CANCELLED'): ?>
                <?php /* P4 · Ghi thu phần còn lại (COD/chuyển khoản), theo khung "Xác minh khoản thu" của MH07-C/E. */ ?>
                <form class="admin-form" method="post" action="<?= site_url('admin/payments/' . $id . '/balance') ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="idempotency_key" value="<?= esc($balanceKey, 'attr') ?>">
                    <div class="field">
                        <label class="field-label" for="b-amount">Số tiền thực nhận (đồng)</label>
                        <input class="field-box<?= isset($errors['amount']) ? ' is-invalid' : '' ?>" id="b-amount" name="amount" inputmode="numeric"
                               value="<?= esc((string) old('amount', number_format($s['remaining'], 0, ',', '.')), 'attr') ?>">
                        <p class="field-hint"><?= $err('amount') ?></p>
                    </div>
                    <div class="field">
                        <label class="field-label" for="b-ref">Tham chiếu / ghi chú</label>
                        <input class="field-box" id="b-ref" name="reference_code" maxlength="120" placeholder="Mã giao dịch hoặc số phiếu thu COD"
                               value="<?= esc((string) old('reference_code', ''), 'attr') ?>">
                    </div>
                    <div class="field-row-2">
                        <div class="field">
                            <label class="field-label" for="b-method">Hình thức</label>
                            <select class="field-box" id="b-method" name="method"><option value="COD">COD khi giao</option><option value="TRANSFER">Chuyển khoản</option></select>
                        </div>
                        <div class="field">
                            <label class="field-label" for="b-recv">Nhận lúc</label>
                            <input class="field-box<?= isset($errors['received_at']) ? ' is-invalid' : '' ?>" id="b-recv" type="datetime-local" name="received_at"
                                   value="<?= esc((string) old('received_at', date('Y-m-d\TH:i')), 'attr') ?>">
                            <p class="field-hint"><?= $err('received_at') ?></p>
                        </div>
                    </div>
                    <p class="admin-caption">Chỉ ghi nhận sau khi kiểm chứng giao dịch. Mỗi khoản thu cần mã tham chiếu, người và thời điểm xác minh. Đã giao không đồng nghĩa đã thu đủ.</p>
                    <div class="admin-actions">
                        <button class="btn" type="button" disabled>Khoản cọc đã ghi nhận</button>
                        <button class="btn btn-primary" type="submit">Ghi nhận <?= $money($s['remaining']) ?></button>
                    </div>
                </form>
            <?php elseif ($depositDone && $pending === []): ?>
                <p class="admin-caption">Chỉ ghi nhận sau khi kiểm chứng giao dịch. Mỗi khoản thu cần mã tham chiếu, người và thời điểm xác minh.</p>
                <div class="admin-actions">
                    <button class="btn" type="button" disabled>Khoản cọc đã ghi nhận</button>
                    <button class="btn" type="button" disabled><?= $s['remaining'] <= 0 && $feeConfirmed ? 'Đã thu đủ' : 'Chốt phí trước khi ghi thu' ?></button>
                </div>
            <?php else: ?>
                <p class="admin-caption">Chỉ ghi nhận sau khi kiểm chứng giao dịch. Mỗi khoản thu cần mã tham chiếu, người và thời điểm xác minh.</p>
            <?php endif ?>
        </section>
    </div>

    <div class="admin-col admin-col-side">
        <section class="summary-box m-order-1" aria-labelledby="h-money">
            <h2 class="section-title" id="h-money">Thanh toán & cọc</h2>
            <dl class="money-rows">
                <div><dt>Tiền hàng</dt><dd><?= $money($order['subtotal']) ?></dd></div>
                <div><dt>Giảm giá</dt><dd><?= (float) $order['discount_amount'] > 0 ? '−' . $money($order['discount_amount']) : '0 đ' ?></dd></div>
                <div><dt>Phí giao hàng<?= $feeConfirmed ? '' : ' (dự kiến)' ?></dt><dd><?= $s['fee_known'] ? $money($s['shipping_fee']) : 'Chưa chốt' ?></dd></div>
                <div class="money-total"><dt>Tổng thanh toán</dt><dd><?= $money($s['total']) ?></dd></div>
            </dl>
            <div class="metric-grid">
                <div class="metric"><span class="badge tone-info">Cọc yêu cầu</span><strong><?= $money($s['deposit_required']) ?></strong></div>
                <div class="metric"><span class="badge <?= $verifiedTone ?>">Đã xác minh</span><strong><?= $money($s['verified_deposit']) ?></strong></div>
                <div class="metric"><span class="badge <?= $shortTone ?>">Còn thiếu cọc</span><strong><?= $money($s['deposit_shortfall']) ?></strong></div>
                <div class="metric"><span class="badge tone-neutral">Còn phải thanh toán</span><strong><?= $money($s['remaining']) ?></strong></div>
            </div>
            <p class="summary-after"><?= esc($summaryNote) ?><?= $s['pending_amount'] > 0 ? ' · Đang chờ xác minh: ' . $money($s['pending_amount']) : '' ?></p>
            <p class="admin-caption"><?= $gate['open'] ? 'Khách đang thấy hướng dẫn chuyển cọc.' : 'Khách chưa thấy hướng dẫn chuyển cọc' . ($missing === [] ? '.' : ': ' . esc(implode(', ', $missing)) . '.') ?></p>
        </section>

        <section class="checkout-card m-order-5" aria-labelledby="h-log">
            <h2 class="section-title" id="h-log">Nhật ký xử lý</h2>
            <ul class="audit-list">
                <li>Tiếp nhận yêu cầu <?= $time($order['created_at']) ?> — chưa trừ tồn</li>
                <?php if ($farm): ?><li>Phân bổ <?= esc($farm) ?><?= $order['allocation_type'] === 'MULTI' ? ' (đầu mối)' : '' ?></li><?php endif ?>
                <?php if ($order['stock_deducted_at'] !== null): ?><li>Xác nhận nguồn — trừ tồn một lần</li><?php endif ?>
                <?php if ($feeConfirmed): ?><li>Chốt phí giao <?= $money($order['shipping_fee']) ?></li><?php endif ?>
                <?php foreach ($payments as $p): ?>
                    <?php [$tone, $label] = $states[$p['status']] ?? ['tone-neutral', (string) $p['status']] ?>
                    <li><?= esc($kinds[$p['payment_kind']] ?? (string) $p['payment_kind']) ?> <?= $money($p['amount']) ?> · <?= esc((string) $p['method']) ?> · <?= esc($label) ?>
                        <br>Khách chuyển <?= $time($p['paid_at']) ?> · Tiền vào TK <?= $time($p['received_at']) ?>
                        <?php if ($p['verified_at'] !== null): ?><br>Xử lý <?= $time($p['verified_at']) ?><?= $p['verifier'] ? ' bởi ' . esc((string) $p['verifier']) : '' ?><?php endif ?>
                        <br>Mã <?= esc((string) ($p['reference_code'] ?? '—')) ?><?= $p['duplicate_reference'] ? ' · <strong>trùng mã với khoản khác</strong>' : '' ?></li>
                <?php endforeach ?>
                <li>Khoản thu đã xác minh: <?= $money($s['verified_all']) ?></li>
            </ul>
            <a class="btn btn-secondary btn-block" href="<?= site_url('admin/orders/' . $id . '/print') ?>">In đơn</a>
            <a class="btn btn-secondary btn-block" href="<?= site_url('admin/payments') ?>">Quay lại danh sách</a>
            <?php /* TODO(CODE-18): hủy/hoàn theo điều kiện. */ ?>
            <a class="btn btn-danger-soft btn-block" href="#" role="button" data-soon="Yêu cầu hủy theo điều kiện đang được hoàn thiện (CODE-18).">Yêu cầu hủy theo điều kiện</a>
        </section>
    </div>
</div>
<?= $this->endSection() ?>
