<?= $this->extend('layouts/admin') ?>
<?= $this->section('content') ?>
<?php
$notificationService = new \App\Libraries\AdminNotificationService();
$notificationToken = $notificationService->issueToken($user ?? []);
?>
    <style>
        .wrap { max-width: 1080px; margin: 24px auto; }
        .card { background: #fff; border: 1px solid #ccfbf1; border-radius: 12px; padding: 20px; }
        .wrap h1 { color: #0f766e; margin-top: 0; }
        .wrap table { width: 100%; border-collapse: collapse; font-size: 0.9rem; }
        .wrap th, .wrap td { border-bottom: 1px solid #e2e8f0; padding: 8px 6px; text-align: left; }
        .wrap a { color: #0f766e; font-weight: 600; text-decoration: none; }
        .notification-card { margin-bottom: 16px; border-color: #99f6e4; }
        .notification-head { display: flex; justify-content: space-between; gap: 16px; align-items: center; }
        .notification-head h2 { color: #0f766e; font-size: 1.05rem; margin: 0; }
        .notification-status { color: #64748b; font-size: .85rem; }
        .notification-status.is-live { color: #047857; }
        .notification-list { display: grid; gap: 8px; margin-top: 12px; }
        .notification-item { background: #f0fdfa; border: 1px solid #ccfbf1; border-radius: 9px; padding: 10px 12px; }
        .notification-item strong { color: #134e4a; }
        .notification-item small { color: #64748b; display: block; margin-top: 3px; }
    </style>
<div class="wrap">
    <p><a href="<?= site_url('admin') ?>">← Bảng điều khiển</a></p>
    <h1>Điều phối &amp; phân bổ nguồn đơn hàng</h1>
    <section class="card notification-card" aria-labelledby="notification-title">
        <div class="notification-head">
            <h2 id="notification-title">Thông báo vận hành</h2>
            <span id="notification-status" class="notification-status" role="status">Đang kết nối…</span>
        </div>
        <div id="notification-list" class="notification-list" aria-live="polite">
            <div class="notification-item"><strong>Chưa có thông báo mới</strong><small>Thông báo chỉ hiển thị trong kênh tài khoản hoặc trại được cấp quyền.</small></div>
        </div>
    </section>
    <section class="card">
        <table>
            <thead>
            <tr>
                <th>Mã đơn</th>
                <th>Trạng thái</th>
                <th>Loại phân bổ</th>
                <th>Trại đầu mối</th>
                <th>Phí giao</th>
                <th>Thao tác</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($orders as $o): ?>
                <tr>
                    <td><code><?= esc($o['order_code']) ?></code> (#<?= (int) $o['id'] ?>)</td>
                    <td><strong><?= esc($o['status']) ?></strong></td>
                    <td><?= esc((string) ($o['allocation_type'] ?? 'Chưa phân bổ')) ?></td>
                    <td><?= esc((string) ($o['hub_farm_name'] ?? '-')) ?></td>
                    <td><?= number_format((float) $o['shipping_fee'], 0, ',', '.') ?>đ (<?= esc($o['shipping_fee_status']) ?>)</td>
                    <td><a href="<?= site_url('admin/allocations/' . (int) $o['id']) ?>">Chi tiết / Điều phối</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </section>
</div>
<?= $this->endSection() ?>
<?= $this->section('scripts') ?>
<script>
(() => {
    const status = document.getElementById('notification-status');
    const list = document.getElementById('notification-list');
    const token = <?= json_encode($notificationToken, JSON_UNESCAPED_SLASHES) ?>;
    const endpoint = <?= json_encode($notificationService->publicUrl(), JSON_UNESCAPED_SLASHES) ?>;
    let retry = 1000;
    const add = (event, snapshot = false) => {
        const empty = list.querySelector('.notification-item strong');
        if (empty && empty.textContent === 'Chưa có thông báo mới') list.innerHTML = '';
        const item = document.createElement('div'); item.className = 'notification-item';
        const title = document.createElement('strong'); title.textContent = (snapshot ? 'Trạng thái hiện tại · ' : '') + (event.message || event.event_type || 'Cập nhật đơn hàng');
        const detail = document.createElement('small'); detail.textContent = `${event.order?.code || 'Đơn hàng'} · ${event.order?.status || ''} · ${event.occurred_at || ''}`;
        item.append(title, detail); list.prepend(item);
        while (list.children.length > 6) list.lastElementChild.remove();
    };
    const connect = () => {
        status.textContent = 'Đang kết nối…'; status.classList.remove('is-live');
        const socket = new WebSocket(endpoint + '?token=' + encodeURIComponent(token));
        socket.onopen = () => { retry = 1000; status.textContent = 'Đã kết nối'; status.classList.add('is-live'); };
        socket.onmessage = ({ data }) => { try { const event = JSON.parse(data); if (event.type === 'notification' || event.type === 'snapshot') add(event, event.type === 'snapshot'); } catch (_) {} };
        socket.onclose = () => { status.textContent = 'Mất kết nối · đang thử lại'; status.classList.remove('is-live'); setTimeout(connect, retry); retry = Math.min(retry * 2, 10000); };
        socket.onerror = () => socket.close();
    };
    connect();
})();
</script>
<?= $this->endSection() ?>
