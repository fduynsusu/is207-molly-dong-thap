<?php

helper('url');

$money = static function ($cents): string {
    $cents = (int) $cents;

    return number_format(
        $cents / 100,
        $cents % 100 === 0 ? 0 : 2,
        ',',
        '.'
    ) . ' đ';
};

$overview = $stats['overview'] ?? null;
$isAll = ($stats['scope'] ?? '') === 'ALL';
?>

<?= $this->extend('layouts/admin') ?>

<?= $this->section('styles') ?>

<style>
    .statistics-grid {
        display: grid;
        grid-template-columns: repeat(
            auto-fit,
            minmax(190px, 1fr)
        );
        gap: 16px;
    }

    .statistics-metric {
        background: #fff;
        border: 1px solid var(--line);
        border-radius: 12px;
        padding: 20px;
        min-width: 0;
    }

    .statistics-metric p {
        color: var(--muted);
        font-size: 14px;
        margin: 0 0 10px;
    }

    .statistics-metric strong {
        display: block;
        color: var(--ink);
        font-size: 24px;
        line-height: 1.3;
        overflow-wrap: anywhere;
    }

    .statistics-metric.highlight {
        border-color: #0d9488;
    }

    .statistics-filter {
        display: flex;
        gap: 16px;
        align-items: end;
        flex-wrap: wrap;
    }

    .statistics-filter .field {
        flex: 1 1 150px;
    }

    .statistics-note {
        color: var(--muted);
        font-size: 13px;
        line-height: 1.6;
    }

    .statistics-bars {
        display: grid;
        gap: 16px;
    }

    .statistics-bar-track {
        background: #e8f0ef;
        height: 10px;
        border-radius: 5px;
        overflow: hidden;
    }

    .statistics-bar-fill {
        background: #0d9488;
        height: 100%;
        border-radius: 5px;
    }

    .statistics-bar-label {
        display: flex;
        justify-content: space-between;
        gap: 12px;
        margin-bottom: 7px;
        font-size: 14px;
    }
</style>

<?= $this->endSection() ?>

<?= $this->section('content') ?>

<h1 class="page-title">Thống kê quản trị</h1>

<p class="page-lead">
    <?= $isAll
        ? 'Tổng quan toàn hệ thống AquaFish'
        : 'Thống kê trong phạm vi trại phụ trách' ?>
</p>

<section class="checkout-card">

    <h2 class="section-title">Thời gian đặt đơn</h2>

    <form method="get"
          action="<?= site_url('admin/statistics') ?>"
          class="statistics-filter">

        <div class="field">
            <label class="field-label" for="from">
                Từ ngày
            </label>

            <input class="field-box"
                   type="date"
                   id="from"
                   name="from"
                   value="<?= esc($from ?? '', 'attr') ?>">
        </div>

        <div class="field">
            <label class="field-label" for="to">
                Đến ngày
            </label>

            <input class="field-box"
                   type="date"
                   id="to"
                   name="to"
                   value="<?= esc($to ?? '', 'attr') ?>">
        </div>

        <button type="submit" class="btn btn-primary">
            Áp dụng
        </button>

        <a href="<?= site_url('admin/statistics') ?>"
           class="btn btn-secondary">

            Tất cả thời gian
        </a>

    </form>

    <p class="statistics-note">
        Các khoản thu và khoản hoàn được tổng hợp theo nhóm đơn
        tạo trong thời gian đã chọn, tại trạng thái hiện tại.
    </p>

</section>

<?php if ($error): ?>

    <div class="notice tone-danger" role="alert">
        <p class="notice-title"><?= esc($error) ?></p>
    </div>

<?php elseif ($overview): ?>

    <section class="statistics-grid">

        <article class="statistics-metric">
            <p>Tổng số đơn</p>
            <strong><?= number_format($overview['order_count']) ?></strong>
        </article>

        <article class="statistics-metric">
            <p>Đơn đã giao</p>
            <strong><?= number_format($overview['delivered_count']) ?></strong>
        </article>

        <article class="statistics-metric">
            <p>Đơn đã hủy</p>
            <strong><?= number_format($overview['cancelled_count']) ?></strong>
        </article>

        <article class="statistics-metric">
            <p>Giá trị đơn sau ưu đãi</p>
            <strong><?= $money($overview['order_value']) ?></strong>
        </article>

        <article class="statistics-metric">
            <p>Giá trị đơn không hủy</p>
            <strong><?= $money($overview['active_value']) ?></strong>
        </article>

        <article class="statistics-metric">
            <p>Cọc đã xác minh</p>
            <strong><?= $money($overview['deposit_received']) ?></strong>
        </article>

        <article class="statistics-metric">
            <p>Tổng tiền đã thu</p>
            <strong><?= $money($overview['received']) ?></strong>
        </article>

        <article class="statistics-metric">
            <p>Tiền đã hoàn</p>
            <strong><?= $money($overview['refunded']) ?></strong>
        </article>

        <article class="statistics-metric highlight">
            <p>Tiền thu ròng</p>
            <strong><?= $money($overview['net_received']) ?></strong>
        </article>

    </section>

    <section class="checkout-card">

        <h2 class="section-title">Chi tiết tổng hợp</h2>

        <div class="admin-table-wrap">
            <table class="admin-table">
                <tbody>

                    <tr>
                        <td>Số lượng theo đơn vị bán</td>
                        <td class="num"><?= $overview['quantity'] ?></td>
                    </tr>

                    <tr>
                        <td>Giá trị đơn đã hủy</td>
                        <td class="num">
                            <?= $money($overview['cancelled_value']) ?>
                        </td>
                    </tr>

                    <tr>
                        <td>Cọc yêu cầu của các đơn</td>
                        <td class="num">
                            <?= $money($overview['deposit_required']) ?>
                        </td>
                    </tr>

                    <tr>
                        <td>Tiền thu ròng</td>
                        <td class="num">
                            <strong>
                                <?= $money($overview['net_received']) ?>
                            </strong>
                        </td>
                    </tr>

                </tbody>
            </table>
        </div>

    </section>

    <?php if ($isAll): ?>

        <section class="checkout-card">

            <h2 class="section-title">
                Giá trị đơn không hủy theo nguồn cung ứng
            </h2>

            <?php
            $values = array_column(
                $stats['farms'],
                'active_value'
            );

            $maxValue = max([1, ...$values]);
            ?>

            <div class="statistics-bars">

                <?php foreach ($stats['farms'] as $farm): ?>

                    <?php
                    $width = min(
                        100,
                        max(0, $farm['active_value'] / $maxValue * 100)
                    );
                    ?>

                    <div>

                        <div class="statistics-bar-label">

                            <span><?= esc($farm['name']) ?></span>

                            <strong>
                                <?= $money($farm['active_value']) ?>
                            </strong>

                        </div>

                        <div class="statistics-bar-track">
                            <div class="statistics-bar-fill"
                                 style="width: <?= $width ?>%">
                            </div>
                        </div>

                    </div>

                <?php endforeach ?>

            </div>

        </section>

    <?php endif ?>

    <section class="checkout-card">

        <h2 class="section-title">
            <?= $isAll
                ? 'Chi tiết theo trại'
                : 'Thống kê trại phụ trách' ?>
        </h2>

        <div class="admin-table-wrap">

            <table class="admin-table">

                <thead>
                    <tr>
                        <th>Trại</th>
                        <th class="num">Số đơn</th>
                        <th class="num">Đơn hủy</th>
                        <th class="num">Số lượng</th>
                        <th class="num">Giá trị đơn</th>
                        <th class="num">Giá trị không hủy</th>
                        <th class="num">Cọc thực nhận</th>
                        <th class="num">Tiền thu</th>
                        <th class="num">Tiền hoàn</th>
                        <th class="num">Thu ròng</th>
                    </tr>
                </thead>

                <tbody>

                    <?php foreach ($stats['farms'] as $farm): ?>

                        <tr>
                            <td><?= esc($farm['name']) ?></td>
                            <td class="num"><?= $farm['order_count'] ?></td>
                            <td class="num"><?= $farm['cancelled_count'] ?></td>
                            <td class="num"><?= $farm['quantity'] ?></td>
                            <td class="num"><?= $money($farm['order_value']) ?></td>
                            <td class="num"><?= $money($farm['active_value']) ?></td>
                            <td class="num"><?= $money($farm['deposit_received']) ?></td>
                            <td class="num"><?= $money($farm['received']) ?></td>
                            <td class="num"><?= $money($farm['refunded']) ?></td>
                            <td class="num">
                                <strong><?= $money($farm['net_received']) ?></strong>
                            </td>
                        </tr>

                    <?php endforeach ?>

                </tbody>

            </table>

        </div>

        <p class="statistics-note">
            Giá trị và các khoản tiền theo trại được phân bổ dựa trên
            tỷ trọng giá trị phần hàng cung ứng. Một đơn gom có thể
            xuất hiện tại nhiều trại, nhưng tổng toàn hệ thống chỉ
            đếm một đơn. Tiền thu ròng không đồng nghĩa với lợi nhuận.
        </p>

    </section>

<?php endif ?>

<?= $this->endSection() ?>