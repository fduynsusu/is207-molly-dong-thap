<?php
$chatUser = session()->get(\App\Libraries\AuthService::SESSION_KEY);
?>
<?php if (! is_array($chatUser) || ($chatUser['role'] ?? '') === 'CUSTOMER'): ?>
<div class="support-chat" data-history-url="<?= esc(site_url('api/support'), 'attr') ?>"
     data-send-url="<?= esc(site_url('api/support/messages'), 'attr') ?>"
     data-handoff-url="<?= esc(site_url('api/support/handoff'), 'attr') ?>">
    <button type="button" class="support-chat-toggle" aria-expanded="false" aria-controls="support-chat-panel">
        <svg class="icon" aria-hidden="true"><use href="#i-order"></use></svg>
        <span>Hỏi đáp &amp; hỗ trợ</span>
    </button>
    <section id="support-chat-panel" class="support-chat-panel" aria-label="Hỏi đáp và hỗ trợ khách hàng" hidden>
        <div class="support-chat-head">
            <div><strong>AquaFish hỗ trợ</strong><small class="support-chat-status" role="status">Sẵn sàng hỗ trợ</small></div>
            <button type="button" class="support-chat-close" aria-label="Đóng hộp thoại">×</button>
        </div>
        <div class="support-chat-messages" role="log" aria-live="polite" aria-label="Nội dung cuộc trò chuyện">
            <p class="support-chat-welcome">Bạn cần chọn cá hay hỏi cách chăm sóc? Hãy gửi câu hỏi. Nếu bot chưa có căn cứ, nhân viên có thể tiếp nhận.</p>
        </div>
        <form class="support-chat-form">
            <label class="visually-hidden" for="support-chat-input">Nhập câu hỏi</label>
            <textarea id="support-chat-input" name="message" rows="2" maxlength="800" placeholder="Nhập câu hỏi của bạn…" required></textarea>
            <div class="support-chat-controls">
                <button type="button" class="support-chat-handoff">Gặp nhân viên</button>
                <button type="submit" class="support-chat-send">Gửi</button>
            </div>
            <p class="support-chat-error" role="alert" hidden></p>
        </form>
    </section>
</div>
<?php endif ?>
