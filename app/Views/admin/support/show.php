<?= $this->extend('layouts/admin') ?>
<?= $this->section('content') ?>
<div class="support-admin">
    <p><a href="<?= site_url('admin/support') ?>">← Hộp thư hỗ trợ</a></p>
    <div>
        <h1 class="page-title">Hội thoại #<?= (int) $chat['id'] ?></h1>
        <p class="page-lead">Trạng thái: <?= esc($chat['status']) ?></p>
    </div>
    <?php if (session()->getFlashdata('success')): ?><p class="notice tone-success"><?= esc(session()->getFlashdata('success')) ?></p><?php endif ?>
    <?php if (session()->getFlashdata('error')): ?><p class="notice tone-danger"><?= esc(session()->getFlashdata('error')) ?></p><?php endif ?>

    <section class="support-admin-card support-admin-messages" aria-label="Tin nhắn hội thoại">
        <?php foreach ($chat['messages'] as $message): ?>
            <div class="support-chat-message is-<?= esc($message['sender'], 'attr') ?>">
                <small><?= match ($message['sender']) {
                    'visitor' => 'Khách', 'staff' => 'Nhân viên', 'bot' => 'Bot tư vấn', default => 'Thông báo'
                } ?> · <?= esc($message['created_at']) ?></small>
                <span><?= nl2br(esc($message['body'])) ?></span>
                <?php foreach ($message['links'] as $link): ?>
                    <a href="<?= esc($link['url'], 'attr') ?>"><?= esc($link['label']) ?></a>
                <?php endforeach ?>
            </div>
        <?php endforeach ?>
    </section>

    <section class="support-admin-card">
        <h2 class="section-title">Trả lời khách</h2>
        <form method="post" action="<?= site_url('admin/support/' . (int) $chat['id'] . '/reply') ?>" class="support-admin-form">
            <?= csrf_field() ?>
            <label for="support-reply">Nội dung phản hồi</label>
            <textarea id="support-reply" name="message" maxlength="2000" required></textarea>
            <button type="submit">Gửi phản hồi</button>
        </form>
    </section>

    <section class="support-admin-card">
        <h2 class="section-title">Chế độ hội thoại</h2>
        <div class="support-admin-actions">
            <?php foreach (['HUMAN' => 'Nhân viên tiếp nhận', 'BOT' => 'Chuyển về bot', 'CLOSED' => 'Đóng hội thoại'] as $value => $label): ?>
                <form method="post" action="<?= site_url('admin/support/' . (int) $chat['id'] . '/status') ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="status" value="<?= $value ?>">
                    <button type="submit" class="<?= $value === $chat['status'] ? '' : 'is-secondary' ?>"><?= $label ?></button>
                </form>
            <?php endforeach ?>
        </div>
    </section>
</div>
<?= $this->endSection() ?>
