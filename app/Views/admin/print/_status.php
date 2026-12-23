<?php
/** CODE-16 · Nhãn trạng thái đơn trên bản in (cùng từ ngữ với admin/payments/show). @var string $status · $plain = true → chỉ chữ (dùng trong câu). */
[$tone, $label] = match ($status) {
    'NEEDS_COORDINATION' => ['tone-warning', 'Chờ điều phối'],
    'PENDING_SOURCE'     => ['tone-warning', 'Chờ trại xác nhận'],
    'SOURCE_CONFIRMED'   => ['tone-success', 'Đã xác nhận phương án'],
    'PREPARING'          => ['tone-info', 'Đang chuẩn bị'],
    'HANDED_OVER'        => ['tone-info', 'Đã bàn giao vận chuyển'],
    'DELIVERED'          => ['tone-success', 'Đã giao'],
    'CANCELLED'          => ['tone-danger', 'Đã hủy'],
    default              => ['tone-neutral', $status],
};
?>
<?php if (! empty($plain)): ?>“<?= esc($label) ?>”<?php else: ?><span class="badge is-small <?= $tone ?>"><?= esc($label) ?></span><?php endif ?>
