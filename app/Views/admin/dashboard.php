<?= $this->extend('layouts/admin') ?>

<?= $this->section('content') ?>

<div class="admin-dashboard">

    <div class="admin-dashboard-heading">

        <div>
            <p class="admin-dashboard-eyebrow">
                Khu vực quản trị
            </p>

            <h1 class="page-title">
                Tổng quan vận hành
            </h1>

            <p class="page-lead">
                Xin chào <?= esc($user['full_name'] ?? '') ?>.
                Chọn công việc cần xử lý bên dưới.
            </p>
        </div>

        <span class="badge tone-info">
            <?= ($user['role'] ?? '') === 'SUPER_ADMIN'
                ? 'Admin tổng'
                : 'Admin trại' ?>
        </span>

    </div>

    <section class="admin-dashboard-section"
             aria-labelledby="quick-actions-title">

        <h2 class="section-title" id="quick-actions-title">
            Công việc quản trị
        </h2>

        <div class="admin-dashboard-grid">

            <?php if (($user['role'] ?? '') === 'SUPER_ADMIN'): ?>

                <a class="admin-dashboard-tile"
                   href="<?= site_url('admin/catalog') ?>">

                    <strong>Sản phẩm &amp; danh mục</strong>
                    <span>Quản lý sản phẩm, SKU, ảnh và trạng thái bán</span>

                </a>

                <a class="admin-dashboard-tile"
                   href="<?= site_url('admin/catalog/import') ?>">

                    <strong>Import CSV</strong>
                    <span>Nhập hàng hóa và cập nhật tồn kho hàng loạt</span>

                </a>

                <a class="admin-dashboard-tile"
                   href="<?= site_url('admin/b2b') ?>">

                    <strong>Hồ sơ B2B</strong>
                    <span>Duyệt hồ sơ khách mua sỉ</span>

                </a>

                <a class="admin-dashboard-tile"
                   href="<?= site_url('admin/payments') ?>">

                    <strong>Khoản thu</strong>
                    <span>Kiểm tra phí giao, cọc và thanh toán</span>

                </a>

            <?php endif ?>

            <a class="admin-dashboard-tile"
               href="<?= site_url('admin/stocks') ?>">

                <strong>Tồn kho</strong>
                <span>Xem và điều chỉnh số lượng theo trại</span>

            </a>

            <a class="admin-dashboard-tile"
               href="<?= site_url('admin/support') ?>">

                <strong>Hỗ trợ khách</strong>
                <span>Tiếp nhận và trả lời các cuộc trò chuyện</span>

            </a>

            <a class="admin-dashboard-tile"
               href="<?= site_url('admin/allocations') ?>">

                <strong>Điều phối đơn</strong>
                <span>Phân bổ nguồn và theo dõi xác nhận từ trại</span>

            </a>

            <a class="admin-dashboard-tile"
               href="<?= site_url('admin/fulfillment') ?>">

                <strong>Chuẩn bị &amp; giao hàng</strong>
                <span>Chuẩn bị, bàn giao và theo dõi giao hàng</span>

            </a>

            <a class="admin-dashboard-tile"
               href="<?= site_url('admin/cancellations') ?>">

                <strong>Hủy đơn &amp; hoàn trả</strong>
                <span>Xử lý yêu cầu hủy và hoàn tồn</span>

            </a>

            <a class="admin-dashboard-tile"
               href="<?= site_url('admin/statistics') ?>">

                <strong>Thống kê</strong>
                <span>Theo dõi số liệu vận hành</span>

            </a>

        </div>

    </section>

    <section class="admin-dashboard-section"
             aria-labelledby="farm-list-title">

        <h2 class="section-title" id="farm-list-title">
            Trại trong phạm vi quản lý
        </h2>

        <?php if (! empty($selectedFarm)): ?>

            <p class="admin-dashboard-selected">
                Đang xem:
                <strong><?= esc($selectedFarm['name']) ?></strong>
                · <?= esc($selectedFarm['address']) ?>
            </p>

        <?php endif ?>

        <ul class="admin-dashboard-farms">

            <?php foreach ($farms as $farm): ?>

                <li>

                    <a href="<?= site_url('admin/farms/' . (int) $farm['id']) ?>">

                        Trại #<?= esc((string) $farm['id']) ?>
                        · <?= esc($farm['name']) ?>

                    </a>

                </li>

            <?php endforeach ?>

        </ul>

    </section>

</div>

<?= $this->endSection() ?>