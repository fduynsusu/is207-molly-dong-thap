<?php

helper(['url', 'form']);

$id = (int) $order['id'];

$cancelled = $order['status'] === 'CANCELLED';

$handedOver = ! empty($order['handed_over_at']);

$moneyFormat = static fn ($value): string =>
    number_format((float) $value, 0, ',', '.') . ' đ';

$statusLabels = [
    'PENDING_SOURCE'     => 'Chờ xác nhận nguồn',
    'NEEDS_COORDINATION' => 'Chờ điều phối',
    'SOURCE_CONFIRMED'   => 'Đã xác nhận nguồn',
    'PREPARING'          => 'Đang chuẩn bị',
    'HANDED_OVER'        => 'Đã bàn giao',
    'DELIVERED'          => 'Đã giao hàng',
    'CANCELLED'          => 'Đã hủy',
];

$refundLabels = [
    'PENDING'   => 'Chờ hoàn tiền',
    'COMPLETED' => 'Đã hoàn tiền',
    'FAILED'    => 'Hoàn tiền thất bại',
];

$units = [
    'con' => 'con',
    'cap' => 'cặp',
    'bo'  => 'bộ',
];

$success = session()->getFlashdata('success');
$error = session()->getFlashdata('error');

$blocked = $canManage && (
    (int) ($money['pending_count'] ?? 0) > 0
    || (float) ($money['verified_balance'] ?? 0) > 0
);
?>

<?= $this->extend('layouts/admin') ?>
<?= $this->section('content') ?>

<h1 class="page-title">
    Xử lý đơn <?= esc($order['order_code']) ?>
</h1>

<p class="page-lead">
    <span class="badge <?= $cancelled
        ? 'tone-danger'
        : 'tone-info' ?>">

        <?= esc(
            $statusLabels[$order['status']]
            ?? $order['status']
        ) ?>

    </span>

    · <?= $handedOver
        ? 'Đã bàn giao vận chuyển'
        : 'Chưa bàn giao vận chuyển' ?>
</p>

<?php if ($success): ?>
    <div class="notice tone-success" role="status">
        <p class="notice-title"><?= esc($success) ?></p>
    </div>
<?php endif ?>

<?php if ($error): ?>
    <div class="notice tone-danger" role="alert">
        <p class="notice-title"><?= esc($error) ?></p>
    </div>
<?php endif ?>

<div class="admin-columns">

    <!-- CỘT TRÁI: HỦY ĐƠN VÀ HOÀN TỒN -->
    <div class="admin-col">

        <?php if ($canManage): ?>

            <section class="checkout-card">

                <h2 class="section-title">Xử lý hủy đơn</h2>

                <p>
                    Mốc bàn giao:
                    <strong>
                        <?= $handedOver
                            ? esc($order['handed_over_at'])
                            : 'Chưa bàn giao' ?>
                    </strong>
                </p>

                <?php if ($cancellation): ?>

                    <div class="notice tone-neutral">
                        <p class="notice-title">
                            Đơn đã được hủy
                        </p>
                    </div>

                    <ul class="audit-list">
                        <li>
                            Bên yêu cầu:
                            <?= $cancellation['cancelled_by'] === 'BUYER'
                                ? 'Khách hàng'
                                : 'Bên bán' ?>
                        </li>

                        <li>
                            Lý do: <?= esc($cancellation['reason']) ?>
                        </li>

                        <li>
                            Thời điểm:
                            <?= esc($cancellation['cancelled_at']) ?>
                        </li>

                        <li>
                            Người xử lý:
                            #<?= (int) $cancellation['performed_by'] ?>
                        </li>
                    </ul>

                <?php elseif ($canCancel): ?>

                    <?php if ($blocked): ?>
                        <div class="notice tone-warning">
                            <p class="notice-title">
                                Cần đối soát khoản thu trước khi hủy.
                            </p>

                            <p>
                                Đơn còn khoản thu chờ xác minh
                                hoặc đã thu tiền ngoài cọc.
                            </p>

                            <?php if ($super): ?>
                                <a href="<?= site_url(
                                    'admin/payments/' . $id
                                ) ?>">
                                    Xem khoản thu
                                </a>
                            <?php endif ?>
                        </div>
                    <?php endif ?>

                    <form class="admin-form"
                          method="post"
                          action="<?= site_url(
                              'admin/cancellations/' . $id . '/cancel'
                          ) ?>">

                        <?= csrf_field() ?>

                        <div class="field">
                            <label class="field-label" for="cancelled-by">
                                Bên yêu cầu hủy
                            </label>

                            <select id="cancelled-by"
                                    name="cancelled_by"
                                    class="field-box"
                                    required>

                                <option value="">Chọn bên yêu cầu</option>
                                <option value="BUYER">Khách hàng</option>
                                <option value="SELLER">Bên bán / thiếu hàng</option>

                            </select>
                        </div>

                        <div class="field">
                            <label class="field-label" for="cancel-reason">
                                Lý do hủy
                            </label>

                            <textarea id="cancel-reason"
                                      name="reason"
                                      class="field-box"
                                      rows="3"
                                      maxlength="400"
                                      required></textarea>
                        </div>

                        <?php if ($handedOver): ?>

                            <div class="notice tone-warning">

                                <p class="notice-title">
                                    Đơn đã bàn giao vận chuyển
                                </p>

                                <p>
                                    Nếu khách chủ động hủy,
                                    chỉ khấu trừ cọc sau khi
                                    xác nhận điều kiện giao dịch đã được
                                    khách chấp thuận.
                                </p>

                                <label>
                                    <input type="checkbox"
                                           name="policy_accepted"
                                           value="1">

                                    Đã đối chiếu điều kiện khấu trừ cọc
                                    được khách hàng chấp thuận.
                                </label>

                            </div>

                        <?php endif ?>

                        <button type="submit"
                                class="btn btn-danger-soft btn-block"
                                <?= $blocked ? 'disabled' : '' ?>>

                            Xác nhận hủy đơn
                        </button>

                    </form>

                <?php else: ?>

                    <p class="receipt-meta">
                        Trạng thái hiện tại không cho phép hủy đơn.
                    </p>

                <?php endif ?>

            </section>

        <?php endif ?>


        <!-- HOÀN TỒN -->
        <section class="checkout-card">

            <h2 class="section-title">Hoàn tồn theo nguồn hàng</h2>

            <?php if (! $cancelled): ?>

                <p class="receipt-meta">
                    Chỉ được hoàn tồn sau khi đơn đã được hủy.
                </p>

            <?php elseif (empty($order['stock_deducted_at'])): ?>

                <div class="notice tone-neutral">
                    <p class="notice-title">
                        Đơn chưa trừ tồn, không phát sinh hoàn tồn.
                    </p>
                </div>

            <?php elseif ($allocations === []): ?>

                <p class="receipt-meta">
                    Không có phân bổ nguồn hàng trong phạm vi của bạn.
                </p>

            <?php else: ?>

                <?php foreach ($allocations as $allocation): ?>

                    <?php
                    $allocationId = (int) $allocation['id'];

                    $unit = $units[$allocation['sale_unit_snapshot']]
                        ?? $allocation['sale_unit_snapshot'];
                    ?>

                    <div class="receipt">

                        <p class="receipt-head">
                            <?= esc($allocation['product_name_snapshot']) ?>
                        </p>

                        <p class="receipt-meta">
                            SKU: <?= esc($allocation['sku_code_snapshot']) ?>
                            · <?= esc($allocation['farm_name']) ?>
                        </p>

                        <div class="admin-table-wrap">

                            <table class="admin-table">
                                <tbody>
                                    <tr>
                                        <td>Đã trừ tồn</td>
                                        <td class="num">
                                            <?= $allocation['deducted'] ?>
                                            <?= esc($unit) ?>
                                        </td>
                                    </tr>

                                    <tr>
                                        <td>Đã hoàn tồn</td>
                                        <td class="num">
                                            <?= $allocation['restored'] ?>
                                            <?= esc($unit) ?>
                                        </td>
                                    </tr>

                                    <tr>
                                        <td>Chưa hoàn tồn</td>
                                        <td class="num">
                                            <?= $allocation['remaining'] ?>
                                            <?= esc($unit) ?>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>

                        </div>

                        <?php if ($allocation['completed']): ?>

                            <span class="badge tone-success">
                                Đã xử lý hoàn tồn
                            </span>

                            <p class="receipt-meta">
                                Quyết định hoàn tồn đã được ghi nhận.
                            </p>

                        <?php elseif ($allocation['remaining'] > 0): ?>

                            <form class="admin-form"
                                  method="post"
                                  action="<?= site_url(
                                      'admin/cancellations/'
                                      . $id
                                      . '/restore/'
                                      . $allocationId
                                  ) ?>">

                                <?= csrf_field() ?>

                                <div class="field">
                                    <label class="field-label">
                                        Trại thực nhận
                                    </label>

                                    <select name="receiving_farm_id"
                                            class="field-box"
                                            required>

                                        <?php foreach ($farms as $farm): ?>

                                            <option
                                                value="<?= (int) $farm['id'] ?>"
                                                <?= (int) $farm['id']
                                                    === (int) $allocation['farm_id']
                                                    ? 'selected'
                                                    : '' ?>>

                                                <?= esc($farm['name']) ?>

                                            </option>

                                        <?php endforeach ?>

                                    </select>
                                </div>

                                <div class="field">
                                    <label class="field-label">
                                        Số lượng đạt kiểm tra
                                    </label>

                                    <input type="number"
                                           name="quantity"
                                           class="field-box"
                                           min="1"
                                           max="<?= $allocation['remaining'] ?>"
                                           step="1"
                                           required>
                                </div>

                                <div class="field">
                                    <label class="field-label">
                                        Kết quả kiểm tra
                                    </label>

                                    <textarea name="inspection_note"
                                              class="field-box"
                                              maxlength="400"
                                              rows="2"
                                              required></textarea>
                                </div>

                                <label>
                                    <input type="checkbox"
                                           name="inspected"
                                           value="1"
                                           required>

                                    Hàng đã thực nhận và đủ điều kiện nhập tồn.
                                </label>

                                <button type="submit"
                                        class="btn btn-primary">

                                    Xác nhận hoàn tồn
                                </button>

                            </form>

                        <?php else: ?>

                            <p class="receipt-meta">
                                Không còn số lượng được phép hoàn tồn.
                            </p>

                        <?php endif ?>

                    </div>

                <?php endforeach ?>

            <?php endif ?>

        </section>

    </div>


    <!-- CỘT PHẢI: CỌC VÀ HOÀN TIỀN -->
    <div class="admin-col">

        <?php if ($canManage): ?>

            <section class="checkout-card">

                <h2 class="section-title">Xử lý tiền cọc</h2>

                <table class="admin-table">

                    <tbody>
                        <tr>
                            <td>Cọc đã xác minh</td>
                            <td class="num">
                                <strong>
                                    <?= $moneyFormat(
                                        $money['verified_deposit'] ?? 0
                                    ) ?>
                                </strong>
                            </td>
                        </tr>

                        <tr>
                            <td>Cọc khấu trừ</td>
                            <td class="num">
                                <?= $moneyFormat(
                                    $cancellation['deposit_forfeited'] ?? 0
                                ) ?>
                            </td>
                        </tr>

                        <tr>
                            <td>Số tiền cần hoàn</td>
                            <td class="num">
                                <?= $moneyFormat($refund['amount'] ?? 0) ?>
                            </td>
                        </tr>

                        <tr>
                            <td>Đã hoàn thực tế</td>
                            <td class="num">
                                <?= $moneyFormat(
                                    ($refund['status'] ?? '') === 'COMPLETED'
                                        ? $refund['amount']
                                        : 0
                                ) ?>
                            </td>
                        </tr>
                    </tbody>

                </table>

                <?php if ($refund): ?>

                    <span class="badge <?= match ($refund['status']) {
                        'COMPLETED' => 'tone-success',
                        'FAILED'    => 'tone-danger',
                        default     => 'tone-warning',
                    } ?>">

                        <?= esc(
                            $refundLabels[$refund['status']]
                            ?? $refund['status']
                        ) ?>

                    </span>

                    <?php if (! empty($refund['reference_code'])): ?>
                        <p>
                            Mã giao dịch:
                            <?= esc($refund['reference_code']) ?>
                        </p>
                    <?php endif ?>

                    <?php if (! empty($refund['processed_at'])): ?>
                        <p class="receipt-meta">
                            Xử lý lúc:
                            <?= esc($refund['processed_at']) ?>
                            · Người xử lý:
                            #<?= (int) $refund['processed_by'] ?>
                        </p>
                    <?php endif ?>

                    <?php if (
                        $super
                        && $refund['status'] !== 'COMPLETED'
                    ): ?>

                        <form class="admin-form"
                              method="post"
                              action="<?= site_url(
                                  'admin/cancellations/'
                                  . $id
                                  . '/refund/'
                                  . (int) $refund['id']
                              ) ?>">

                            <?= csrf_field() ?>

                            <div class="field">
                                <label class="field-label">
                                    Mã giao dịch hoàn tiền
                                </label>

                                <input type="text"
                                       class="field-box"
                                       name="reference_code"
                                       maxlength="120">
                            </div>

                            <p class="receipt-meta">
                                Chỉ xác nhận thành công sau khi
                                đã hoàn tiền thực tế.
                            </p>

                            <button type="submit"
                                    name="decision"
                                    value="COMPLETED"
                                    class="btn btn-primary">

                                Xác nhận đã hoàn tiền
                            </button>

                            <button type="submit"
                                    name="decision"
                                    value="FAILED"
                                    class="btn btn-secondary">

                                Ghi nhận hoàn thất bại
                            </button>

                        </form>

                    <?php endif ?>

                <?php else: ?>

                    <p class="receipt-meta">
                        Chưa phát sinh yêu cầu hoàn tiền.
                    </p>

                <?php endif ?>

            </section>

        <?php endif ?>

        <section class="checkout-card">

            <h2 class="section-title">Quy tắc xử lý</h2>

            <ul class="audit-list">
                <li>Khách hủy trước bàn giao: hoàn cọc thực nhận.</li>
                <li>Khách hủy sau bàn giao: xử lý theo điều kiện đã chấp thuận.</li>
                <li>Bên bán hủy: hoàn toàn bộ cọc thực nhận.</li>
                <li>Hoàn tiền và hoàn tồn được thực hiện độc lập.</li>
            </ul>

            <a class="btn btn-secondary btn-block"
               href="<?= site_url('admin/cancellations') ?>">

                Quay lại danh sách
            </a>

        </section>

    </div>

</div>

<?= $this->endSection() ?>