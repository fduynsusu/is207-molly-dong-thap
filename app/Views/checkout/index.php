<?php
/**
 * MH04 · Checkout — Figma "MH04 · Checkout", "MH04 · Checkout B2B" và "MH04 · Mobile Checkout".
 * Giá, giảm, cọc do máy chủ tính (CheckoutService::quote); checkout.js gửi form bằng jQuery/Ajax.
 *
 * @var array<string, mixed>|null              $quote
 * @var string|null                            $quoteError
 * @var array<int, array<string, mixed>>       $profiles
 * @var array<string, mixed>|null              $profile
 * @var string|null                            $b2bError
 * @var string                                 $idempotencyKey
 * @var array<string, mixed>|null              $user
 * @var array<string, string>                  $errors
 * @var string|null                            $formError
 */
helper(['form', 'catalog']);

$money   = static fn ($v): string => number_format((float) $v, 0, ',', '.') . ' đ';
$units   = ['con' => 'con', 'cap' => 'cặp', 'bo' => 'bộ'];
$isB2b   = $profile !== null;
$pricing = $quote['pricing'] ?? null;
$value   = static fn (string $field, string $default = ''): string => (string) old($field, $default);
$method  = $value('payment_method', 'COD');

/** Figma "Input Field": nhãn · ô 50px · dòng gợi ý/lỗi 18px (State=Error đổi viền + chữ đỏ). */
$input = static function (string $name, string $label, array $attrs, string $default = '', ?string $mobileLabel = null) use ($errors, $value): string {
    $error = $errors[$name] ?? '';
    $html  = '<div class="field">'
        . '<label class="field-label" for="f-' . $name . '">'
        . ($mobileLabel === null ? esc($label) : '<span class="only-desktop">' . esc($label) . '</span><span class="only-mobile">' . esc($mobileLabel) . '</span>')
        . '</label><input class="field-box' . ($error !== '' ? ' is-invalid' : '') . '" id="f-' . $name . '" name="' . $name . '"'
        . ' value="' . esc($value($name, $default), 'attr') . '" aria-describedby="err-' . $name . '"' . ($error !== '' ? ' aria-invalid="true"' : '');
    foreach ($attrs as $key => $attr) {
        $html .= ' ' . $key . ($attr === true ? '' : '="' . esc((string) $attr, 'attr') . '"');
    }

    return $html . '><p class="field-hint" id="err-' . $name . '">' . esc($error) . '</p></div>';
};
?>
<?= $this->extend('layouts/main') ?>
<?= $this->section('styles') ?>
<link rel="stylesheet" href="<?= base_url('assets/css/checkout.css') ?>">
<?= $this->endSection() ?>
<?= $this->section('content') ?>
<div class="checkout-page">
<nav class="breadcrumb only-desktop" aria-label="Đường dẫn">
    <a href="<?= site_url('/') ?>">AquaFish</a><span aria-hidden="true">/</span>
    <span aria-current="page">Hoàn tất yêu cầu đặt hàng</span>
</nav>
<h1 class="page-title"><span class="only-desktop"><?= $isB2b ? 'Checkout giá sỉ' : 'Hoàn tất yêu cầu đặt hàng' ?></span><span class="only-mobile">Đặt hàng</span></h1>
<p class="page-lead only-desktop">
    <?php if ($isB2b): ?>
        Hồ sơ B2B #<?= esc((string) $profile['id']) ?> · <?= esc((string) $profile['business_name']) ?> đang áp dụng. Không cộng ưu đãi B2C.
    <?php else: ?>
        Mua hàng không cần tài khoản. Trại sẽ xác nhận nguồn cung trước khi bạn chuyển cọc.
    <?php endif ?>
</p>

<ol class="checkout-steps only-desktop" aria-label="Tiến trình đặt hàng">
    <li class="badge tone-success">01&nbsp;&nbsp;Giỏ hàng</li>
    <li class="badge tone-info" aria-current="step">02&nbsp;&nbsp;Thông tin giao hàng</li>
    <li class="badge tone-neutral">03&nbsp;&nbsp;Chờ xác nhận</li>
</ol>

<div class="notice only-mobile">
    <p class="notice-title">Mua không cần tài khoản</p>
    <p>Hạn cọc 24 giờ từ lúc đặt. Chỉ chuyển sau khi AquaFish xác nhận nguồn.</p>
</div>

<?php if ($quoteError !== null): ?>
    <div class="notice is-error checkout-blocking" role="alert">
        <p class="notice-title">Chưa thể đặt hàng</p>
        <p><?= esc($quoteError) ?></p>
        <a class="btn btn-secondary" href="<?= site_url('gio-hang') ?>">Quay lại giỏ</a>
    </div>
<?php else: ?>

<form id="checkout-form" class="checkout-columns" action="<?= site_url('thanh-toan') ?>" method="post" novalidate>
    <?= csrf_field() ?>
    <input type="hidden" name="idempotency_key" value="<?= esc($idempotencyKey, 'attr') ?>">
    <input type="hidden" name="b2b_profile_id" value="<?= $isB2b ? esc((string) $profile['id'], 'attr') : '' ?>">

    <div class="checkout-form">
        <div id="checkout-alert" class="notice is-error" role="alert" <?= $formError === null ? 'hidden' : '' ?>><?= esc((string) $formError) ?></div>

        <section class="checkout-card" aria-labelledby="receiver-title">
            <h2 class="section-title only-desktop" id="receiver-title">Thông tin người nhận</h2>
            <?php if ($user === null): ?>
                <p class="checkout-hint only-desktop">Đã có tài khoản? <a href="<?= site_url('login') ?>">Đăng nhập</a> · hoặc đặt hàng với tư cách khách</p>
            <?php else: ?>
                <p class="checkout-hint only-desktop">Đang đặt hàng bằng tài khoản <?= esc((string) $user['email']) ?></p>
            <?php endif ?>

            <div class="field-row">
                <?= $input('recipient_name', 'Họ tên người nhận *', ['type' => 'text', 'required' => true, 'maxlength' => 150, 'autocomplete' => 'name', 'placeholder' => 'Khách hàng demo'], (string) ($user['full_name'] ?? ''), 'Người nhận *') ?>
                <?= $input('recipient_phone', 'Số điện thoại *', ['type' => 'tel', 'required' => true, 'maxlength' => 20, 'autocomplete' => 'tel', 'placeholder' => '0900 000 000'], (string) ($user['phone'] ?? '')) ?>
            </div>
            <?= $input('buyer_email', 'Email nhận thông báo *', ['type' => 'email', 'required' => true, 'maxlength' => 254, 'autocomplete' => 'email', 'placeholder' => 'khach.demo@example.com'], (string) ($user['email'] ?? ''), 'Email nhận mã *') ?>
            <div class="geo-field">
                <?= $input('shipping_address', 'Địa chỉ giao hàng *', ['type' => 'text', 'required' => true, 'maxlength' => 250, 'autocomplete' => 'street-address', 'placeholder' => 'Địa chỉ minh họa · không dùng để giao thật']) ?>
                <?php /* CODE-13: tọa độ giao (contract O1 "+tọa độ nếu có") để tính phí giao theo khoảng cách. Geolocation API của trình duyệt, không thêm thư viện. */ ?>
                <button type="button" class="geo-btn" data-geo aria-describedby="geo-status"><?= $value('shipping_latitude') !== '' ? 'Đã lấy vị trí ✓' : 'Dùng vị trí hiện tại' ?></button>
                <input type="hidden" name="shipping_latitude" value="<?= esc($value('shipping_latitude'), 'attr') ?>">
                <input type="hidden" name="shipping_longitude" value="<?= esc($value('shipping_longitude'), 'attr') ?>">
                <span class="visually-hidden" id="geo-status" aria-live="polite"></span>
            </div>
            <div class="field-row">
                <?= $input('province', 'Tỉnh / Thành phố *', ['type' => 'text', 'required' => true, 'maxlength' => 100, 'autocomplete' => 'address-level1', 'placeholder' => 'TP. Hồ Chí Minh']) ?>
                <?= $input('ward', 'Phường / Xã *', ['type' => 'text', 'required' => true, 'maxlength' => 100, 'autocomplete' => 'address-level3', 'placeholder' => 'Nhập phường / xã']) ?>
            </div>
            <div class="only-desktop">
                <?= $input('note', 'Ghi chú', ['type' => 'text', 'maxlength' => 200, 'placeholder' => 'Ghi chú cho trại (không bắt buộc)']) ?>
            </div>
        </section>

        <?php if ($profiles !== [] || $b2bError !== null): ?>
            <section class="checkout-card" aria-labelledby="price-title">
                <h2 class="section-title" id="price-title">Bảng giá áp dụng</h2>
                <?php if ($b2bError !== null): ?>
                    <p class="notice is-error"><?= esc($b2bError) ?></p>
                <?php endif ?>
                <a class="choice<?= $isB2b ? '' : ' is-selected' ?>" href="<?= site_url('thanh-toan') ?>" <?= $isB2b ? '' : 'aria-current="true"' ?>>
                    <span class="choice-title">Giá lẻ (B2C)</span>
                    <span class="choice-note">Ưu đãi theo tiền hàng: từ 1.000.000 đ giảm 10%, từ 5.000.000 đ giảm 25%.</span>
                </a>
                <?php foreach ($profiles as $id => $p): ?>
                    <?php $on = $isB2b && (int) $profile['id'] === $id ?>
                    <a class="choice<?= $on ? ' is-selected' : '' ?>" href="<?= site_url('thanh-toan') . '?b2b=' . $id ?>" <?= $on ? 'aria-current="true"' : '' ?>>
                        <span class="choice-title">Giá sỉ · Hồ sơ #<?= $id ?> · <?= esc((string) $p['business_name']) ?></span>
                        <span class="choice-note">Đơn giá sỉ theo SKU, không cộng ưu đãi B2C.</span>
                    </a>
                <?php endforeach ?>
            </section>
        <?php endif ?>

        <fieldset class="checkout-card payment-card" aria-describedby="err-payment_method">
            <legend class="section-title only-desktop">Phương thức trả phần còn lại</legend>
            <label class="choice only-desktop<?= $method === 'COD' ? ' is-selected' : '' ?>">
                <input type="radio" name="payment_method" value="COD" <?= $method === 'COD' ? 'checked' : '' ?>>
                <span class="choice-title">COD — thanh toán khi nhận hàng</span>
                <span class="choice-note"><?= $isB2b
                    ? 'Phần còn lại được thanh toán khi nhận hàng. Tiền cọc 30% theo giá sỉ được chuyển sau khi trại xác nhận nguồn.'
                    : 'COD dùng để trả phần còn lại. Đơn này cần cọc ' . $money($pricing['deposit_amount']) . ' trong 24 giờ từ lúc đặt.' ?></span>
            </label>
            <label class="choice only-desktop<?= $method === 'TRANSFER' ? ' is-selected' : '' ?>">
                <input type="radio" name="payment_method" value="TRANSFER" <?= $method === 'TRANSFER' ? 'checked' : '' ?>>
                <span class="choice-title">Chuyển khoản phần còn lại</span>
            </label>
            <p class="field-hint only-desktop" id="err-payment_method"><?= esc($errors['payment_method'] ?? '') ?></p>
            <div class="notice tone-warning only-desktop">
                <p class="notice-title">Chưa chuyển tiền ở bước này</p>
                <p><?= $isB2b
                    ? 'Sau khi trại xác nhận nguồn, hệ thống hiển thị giá sỉ, phí giao và khoản cọc để bạn kiểm tra.'
                    : 'Bạn sẽ thấy hướng dẫn chuyển cọc sau khi trại xác nhận nguồn.' ?></p>
            </div>
            <div class="only-mobile mobile-payment">
                <p class="mobile-payment-title">Phần còn lại: COD</p>
                <p class="muted">Trả phần còn lại khi nhận hàng.</p>
            </div>
        </fieldset>
    </div>

    <aside class="checkout-summary" aria-labelledby="summary-title">
        <div class="summary-box">
            <h2 class="section-title only-desktop" id="summary-title"><?= $isB2b ? 'Giá sỉ & tiền cọc' : 'Thanh toán & cọc' ?></h2>

            <dl class="money-rows">
                <div><dt>Tiền hàng</dt><dd><?= $money($pricing['subtotal']) ?></dd></div>
                <div><dt><?= $isB2b ? 'Ưu đãi B2C' : 'Giảm giá' ?></dt>
                    <dd><?= $isB2b ? 'Không áp dụng' : ($pricing['discount_amount'] > 0 ? '−' . $money($pricing['discount_amount']) . ' (' . round($pricing['discount_rate'] * 100) . '%)' : '0 đ') ?></dd></div>
                <div><dt>Phí giao (dự kiến)</dt><dd>Chưa chốt</dd></div>
                <div class="money-total"><dt><?= $isB2b ? 'Tổng theo giá sỉ' : 'Tổng thanh toán' ?></dt><dd><?= $money($pricing['goods_total']) ?></dd></div>
            </dl>

            <div class="metric-grid only-desktop">
                <div class="metric"><span class="badge tone-info">Cọc yêu cầu</span><strong><?= $money($pricing['deposit_amount']) ?></strong></div>
                <div class="metric"><span class="badge tone-neutral">Đã xác minh</span><strong>0 đ</strong></div>
                <div class="metric"><span class="badge tone-warning">Còn thiếu cọc</span><strong><?= $money($pricing['deposit_amount']) ?></strong></div>
                <div class="metric"><span class="badge tone-neutral">Còn phải thanh toán</span><strong><?= $money($pricing['goods_total']) ?></strong></div>
            </div>
            <p class="summary-after only-desktop">Sau khi xác minh đủ cọc, còn <?= $money($pricing['goods_total'] - $pricing['deposit_amount']) ?> + phí giao.</p>

            <p class="mobile-deposit only-mobile">
                Cọc yêu cầu: <?= $money($pricing['deposit_amount']) ?><br>
                Còn <?= $money($pricing['goods_total'] - $pricing['deposit_amount']) ?> sau khi đủ cọc<br>
                Hiện còn phải thanh toán: <?= $money($pricing['goods_total']) ?>
            </p>

            <ul class="order-lines only-desktop">
                <?php foreach ($quote['items'] as $item): ?>
                    <?php $img = catalog_image_url($item['image_url'] ?? null) ?>
                    <li class="order-line">
                        <?php if ($img !== null): ?>
                            <img class="order-line-photo" src="<?= esc($img, 'attr') ?>" alt="" loading="lazy">
                        <?php else: ?>
                            <span class="order-line-photo img-placeholder" aria-hidden="true"></span>
                        <?php endif ?>
                        <span class="order-line-desc">
                            <span class="order-line-name"><?= esc($item['product_name']) ?></span>
                            <span class="order-line-spec"><?= $item['quantity'] ?> <?= esc($units[$item['sale_unit']] ?? $item['sale_unit']) ?> × <?= $money($item['unit_price']) ?><?= $isB2b ? ' · giá sỉ' : '' ?></span>
                        </span>
                        <span class="order-line-total"><?= $money($item['line_total']) ?></span>
                    </li>
                <?php endforeach ?>
            </ul>
            <p class="caption only-desktop">Đơn gồm: <?= esc(implode(' + ', array_map(static fn ($i) => $i['quantity'] . ' ' . ($units[$i['sale_unit']] ?? $i['sale_unit']) . ' ' . $i['product_name'], $quote['items']))) ?></p>

            <button type="submit" class="btn btn-coral btn-block only-desktop" data-place><?= $isB2b ? 'Gửi yêu cầu đặt hàng' : 'Đặt hàng · ' . $money($pricing['goods_total']) ?></button>
            <a class="btn btn-secondary btn-block only-desktop" href="<?= site_url('gio-hang') ?>">Quay lại giỏ</a>
            <p class="caption only-desktop">Gửi yêu cầu chưa giữ hoặc trừ tồn. Nếu một trại không đủ, chuyển chờ điều phối.</p>
        </div>

        <button type="submit" class="btn btn-coral btn-block only-mobile" data-place><?= $isB2b ? 'Gửi yêu cầu đặt hàng' : 'Đặt hàng · ' . $money($pricing['goods_total']) ?></button>
        <p class="caption only-mobile">AquaFish sẽ kiểm tra nguồn sau khi nhận đơn.</p>
    </aside>
</form>
<?php endif ?>
</div>
<?= $this->endSection() ?>
<?= $this->section('scripts') ?>
<script src="<?= base_url('assets/js/checkout.js') ?>"></script>
<?= $this->endSection() ?>
