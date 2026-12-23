<?php

$isResend = ($mode ?? 'lookup') === 'resend';

$pageTitle = $isResend
    ? 'Gửi lại mã tra cứu'
    : 'Theo dõi đơn hàng của bạn';

?>

<div class="af-service-page af-order-page">

    <nav class="af-service-breadcrumb" aria-label="Đường dẫn">

        <a href="<?= site_url('/') ?>">AquaFish</a>

        <span>/</span>

        <?php if ($isResend): ?>

            <a href="<?= site_url('orders/lookup') ?>">
                Tra cứu đơn hàng
            </a>

            <span>/</span>

            <span aria-current="page">Gửi lại mã</span>

        <?php else: ?>

            <span aria-current="page">Tra cứu đơn hàng</span>

        <?php endif; ?>

    </nav>

    <div class="af-service-heading">

        <h1><?= esc($pageTitle) ?></h1>

        <p>
            <?= $isResend
                ? 'Khôi phục mã tra cứu thông qua email đặt hàng.'
                : 'Kiểm tra thông tin và tình trạng xử lý đơn hàng tại AquaFish.' ?>
        </p>

    </div>

    <div class="af-service-grid">

        <aside class="af-service-guide">

            <h2>
                <?= $isResend
                    ? 'Bạn quên mã tra cứu?'
                    : 'Đơn hàng của bạn đang ở đâu?' ?>
            </h2>

            <p>
                <?= $isResend
                    ? 'Sử dụng địa chỉ email đã nhập khi đặt hàng để yêu cầu cấp lại mã.'
                    : 'Bạn có thể tra cứu đơn hàng ngay cả khi không có tài khoản thành viên.' ?>
            </p>

            <h3>Bạn cần chuẩn bị</h3>

            <ul>
                <li>Mã đơn hàng</li>
                <li>
                    <?= $isResend
                        ? 'Email đã sử dụng khi đặt hàng'
                        : 'Mã tra cứu trong email xác nhận' ?>
                </li>
            </ul>

            <img src="<?= base_url('assets/img/demo/guppy-full-red.jpg') ?>"
                 alt=""
                 loading="lazy">

        </aside>

        <section class="af-service-card">

            <h2>
                <?= $isResend
                    ? 'Thông tin nhận lại mã'
                    : 'Thông tin tra cứu' ?>
            </h2>

            <p class="af-service-muted">
                Vui lòng nhập chính xác các thông tin bên dưới.
            </p>

            <?php if (!empty($message)): ?>

                <div class="af-service-alert <?= $isResend ? 'is-info' : 'is-error' ?>"
                     role="<?= $isResend ? 'status' : 'alert' ?>">

                    <?= esc($message) ?>

                </div>

            <?php endif; ?>

            <form method="post"
                  action="<?= site_url(
                      $isResend ? 'orders/resend' : 'orders/lookup'
                  ) ?>">

                <?= csrf_field() ?>

                <div class="af-service-field">

                    <label for="order_code">Mã đơn hàng *</label>

                    <input type="text"
                           id="order_code"
                           name="order_code"
                           placeholder="Nhập mã đơn hàng"
                           maxlength="32"
                           required>

                </div>

                <?php if ($isResend): ?>

                    <div class="af-service-field">

                        <label for="email">Email đặt hàng *</label>

                        <input type="email"
                               id="email"
                               name="email"
                               placeholder="Nhập địa chỉ email"
                               maxlength="254"
                               required>

                    </div>

                <?php else: ?>

                    <div class="af-service-field">

                        <label for="secret">Mã tra cứu *</label>

                        <input type="password"
                               id="secret"
                               name="secret"
                               placeholder="Nhập mã tra cứu"
                               maxlength="128"
                               autocomplete="off"
                               required>

                    </div>

                <?php endif; ?>

                <button type="submit"
                        class="af-service-button">

                    <?= $isResend
                        ? 'Gửi lại mã tra cứu'
                        : 'Tra cứu đơn hàng' ?>

                </button>

            </form>

            <div class="af-service-help">

                <?php if ($isResend): ?>

                    <p>
                        Mã mới có hiệu lực trong 72 giờ.
                        Mã cũ hết hiệu lực sau khi cấp lại thành công.
                    </p>

                    <a href="<?= site_url('orders/lookup') ?>">
                        ← Quay lại tra cứu
                    </a>

                <?php else: ?>

                    <p>Bạn quên mã tra cứu?</p>

                    <a href="<?= site_url('orders/resend') ?>">
                        Gửi lại mã qua email →
                    </a>

                <?php endif; ?>

            </div>

        </section>

    </div>

</div>