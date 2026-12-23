<?= $this->extend('layouts/admin') ?>
<?= $this->section('content') ?>
<div class="support-admin">
    <div>
        <h1 class="page-title">Hỗ trợ khách hàng</h1>
        <p class="page-lead">Tiếp nhận câu hỏi từ khách và theo dõi phản hồi tự động.</p>
    </div>
    <?php if (session()->getFlashdata('success')): ?><p class="notice tone-success"><?= esc(session()->getFlashdata('success')) ?></p><?php endif ?>
    <?php if (session()->getFlashdata('error')): ?><p class="notice tone-danger"><?= esc(session()->getFlashdata('error')) ?></p><?php endif ?>

    <section class="support-admin-card">
        <h2 class="section-title">Hội thoại gần đây</h2>
        <?php if ($threads === []): ?>
            <p>Chưa có cuộc trò chuyện nào.</p>
        <?php else: ?>
            <div class="support-admin-list">
                <?php foreach ($threads as $thread): ?>
                    <a href="<?= site_url('admin/support/' . (int) $thread['id']) ?>">
                        <strong>#<?= (int) $thread['id'] ?> · <?= esc($thread['customer_name'] ?: 'Khách ẩn danh') ?></strong>
                        <span><?= esc($thread['status']) ?> · <?= esc($thread['last_message_at']) ?></span>
                    </a>
                <?php endforeach ?>
            </div>
        <?php endif ?>
    </section>

    <?php if (($user['role'] ?? '') === 'SUPER_ADMIN'): ?>
        <section class="support-admin-card">
            <h2 class="section-title">Hồ sơ kiến thức hỗ trợ khách hàng</h2>
            <p>Bot chỉ đọc bài đã duyệt. Tài liệu nhập từ nhóm hiện là bản nháp, cần đối chiếu trước khi duyệt. <?= $aiConfigured ? 'AI đã được cấu hình.' : 'Chưa có API key; các tin nhắn sẽ chuyển cho nhân viên.' ?></p>
            <form method="post" action="<?= site_url('admin/support/knowledge/create') ?>" class="support-admin-form">
                <?= csrf_field() ?>
                <label for="support-knowledge-title">Tiêu đề bài mới</label>
                <input id="support-knowledge-title" name="title" maxlength="180" required>
                <label for="support-knowledge-content">Nội dung đã được nhóm kiểm chứng</label>
                <textarea id="support-knowledge-content" name="content" maxlength="4000" required></textarea>
                <button type="submit">Lưu bản nháp</button>
            </form>
            <div class="support-admin-knowledge">
                <?php foreach ($knowledge as $item): ?>
                    <article>
                        <strong><?= esc($item['title']) ?> · <?= (int) $item['is_approved'] === 1 ? 'Đã duyệt' : 'Chờ duyệt' ?></strong>
                        <details>
                            <summary>Xem nội dung nguồn</summary>
                            <p><?= esc($item['content']) ?></p>
                        </details>
                        <form method="post" action="<?= site_url('admin/support/knowledge/' . (int) $item['id'] . '/approve') ?>" class="support-admin-actions">
                            <?= csrf_field() ?>
                            <input type="hidden" name="approved" value="<?= (int) $item['is_approved'] === 1 ? '0' : '1' ?>">
                            <button type="submit" class="is-secondary"><?= (int) $item['is_approved'] === 1 ? 'Thu hồi duyệt' : 'Duyệt cho bot dùng' ?></button>
                        </form>
                    </article>
                <?php endforeach ?>
            </div>
        </section>
    <?php endif ?>
</div>
<?= $this->endSection() ?>
