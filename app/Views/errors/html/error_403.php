<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>403 - Không có quyền truy cập</title>
</head>
<body>
    <main style="max-width: 560px; margin: 48px auto; font-family: sans-serif; padding: 0 16px;">
        <h1>403 · Không có quyền truy cập</h1>
        <p><?= esc($message ?? 'Bạn không có quyền truy cập tài nguyên này.') ?></p>
        <p><a href="<?= site_url('/') ?>">Về trang chủ</a></p>
    </main>
</body>
</html>
