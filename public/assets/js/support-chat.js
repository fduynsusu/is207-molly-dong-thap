/* CODE-24: small progressive chat client; all answers and links come from the server. */
(function () {
    'use strict';
    var root = document.querySelector('.support-chat');
    if (!root) return;

    var toggle = root.querySelector('.support-chat-toggle');
    var panel = root.querySelector('.support-chat-panel');
    var close = root.querySelector('.support-chat-close');
    var log = root.querySelector('.support-chat-messages');
    var form = root.querySelector('.support-chat-form');
    var input = root.querySelector('#support-chat-input');
    var status = root.querySelector('.support-chat-status');
    var error = root.querySelector('.support-chat-error');
    var handoff = root.querySelector('.support-chat-handoff');
    var poll = null;

    function showError(message) {
        error.textContent = message || 'Không thể kết nối. Vui lòng thử lại.';
        error.hidden = false;
    }

    function render(data) {
        status.textContent = data.status === 'HUMAN' ? 'Nhân viên đang hỗ trợ'
            : data.status === 'BOT' ? 'Bot AI đang hỗ trợ'
                : data.status === 'CLOSED' ? 'Đã đóng' : 'Sẵn sàng hỗ trợ';
        handoff.hidden = data.status === 'HUMAN';
        if (!Array.isArray(data.messages) || data.messages.length === 0) return;
        var nearBottom = log.scrollHeight - log.scrollTop - log.clientHeight < 70;
        log.replaceChildren();
        data.messages.forEach(function (message) {
            var item = document.createElement('div');
            item.className = 'support-chat-message is-' + message.sender;
            var sender = document.createElement('small');
            sender.textContent = message.sender === 'visitor' ? 'Bạn' : message.sender === 'staff' ? 'Nhân viên' : message.sender === 'bot' ? 'Bot tư vấn' : 'Thông báo';
            var body = document.createElement('span');
            body.textContent = message.body;
            item.append(sender, body);
            (message.links || []).forEach(function (link) {
                try {
                    var url = new URL(link.url, window.location.origin);
                    if (url.origin !== window.location.origin || !url.pathname.includes('/san-pham/')) return;
                    var a = document.createElement('a');
                    a.href = url.href;
                    a.textContent = 'Xem SKU ' + link.label;
                    item.append(a);
                } catch (_) { /* Ignore an invalid server link. */ }
            });
            log.append(item);
        });
        if (nearBottom) log.scrollTop = log.scrollHeight;
    }

    async function load() {
        try {
            var response = await fetch(root.dataset.historyUrl, {credentials: 'same-origin'});
            if (!response.ok) throw new Error();
            render(await response.json());
        } catch (_) {
            showError('Chưa tải được hội thoại. Vui lòng thử lại.');
        }
    }

    async function post(url, fields) {
        var csrfName = document.querySelector('meta[name="csrf-name"]').content;
        var csrfHash = document.querySelector('meta[name="csrf-hash"]');
        fields[csrfName] = csrfHash.content;
        var response = await fetch(url, {
            method: 'POST', credentials: 'same-origin',
            headers: {'Content-Type': 'application/x-www-form-urlencoded'},
            body: new URLSearchParams(fields)
        });
        var data = await response.json();
        if (data.csrf_hash) csrfHash.content = data.csrf_hash;
        if (!response.ok) throw new Error(data.message || 'Không gửi được tin nhắn.');
        return data;
    }

    function setOpen(open) {
        panel.hidden = !open;
        toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        if (open) {
            load();
            input.focus();
            poll = window.setInterval(load, 6000);
        } else {
            window.clearInterval(poll);
            toggle.focus();
        }
    }

    toggle.addEventListener('click', function () { setOpen(panel.hidden); });
    close.addEventListener('click', function () { setOpen(false); });
    form.addEventListener('submit', async function (event) {
        event.preventDefault();
        error.hidden = true;
        var message = input.value.trim();
        if (!message) return;
        form.querySelector('.support-chat-send').disabled = true;
        try {
            render(await post(root.dataset.sendUrl, {message: message}));
            input.value = '';
            log.scrollTop = log.scrollHeight;
        } catch (failure) {
            showError(failure.message);
        } finally {
            form.querySelector('.support-chat-send').disabled = false;
        }
    });
    handoff.addEventListener('click', async function () {
        error.hidden = true;
        handoff.disabled = true;
        try {
            render(await post(root.dataset.handoffUrl, {}));
            log.scrollTop = log.scrollHeight;
        } catch (failure) {
            showError(failure.message);
        } finally {
            handoff.disabled = false;
        }
    });
}());
