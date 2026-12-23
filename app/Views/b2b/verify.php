<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
    <style>
        .b2b-card { max-width: 660px; margin: 24px auto 16px; background: #fff; border: 1px solid #ccfbf1; border-radius: 12px; padding: 22px; }
        .b2b-card h1, .b2b-card h2 { color: #0f766e; margin-top: 0; }
        .b2b-card label { display: block; font-weight: 600; margin: 8px 0 4px; }
        .b2b-card input { width: 100%; box-sizing: border-box; padding: 8px 10px; border: 1px solid #cbd5e1; border-radius: 8px; }
        .b2b-card .btn { margin-top: 10px; padding: 9px 14px; background: #0f766e; color: #fff; border: none; border-radius: 8px; font-weight: 600; cursor: pointer; }
        .alert-ok { padding: 10px 14px; background: #dcfce7; color: #166534; border-radius: 8px; margin-bottom: 12px; }
        .alert-err { padding: 10px 14px; background: #fee2e2; color: #991b1b; border-radius: 8px; margin-bottom: 12px; }
    </style>
<div class="b2b-card">
    <p><a href="<?= site_url('/') ?>">Trang chủ</a> · <a href="<?= site_url('b2b/register') ?>">Đăng ký hồ sơ B2B</a></p>
    <h1>Xác minh hồ sơ B2B (Guest) qua Email</h1>

    <?php if (session()->getFlashdata('success')): ?>
        <div class="alert-ok"><?= esc((string) session()->getFlashdata('success')) ?></div>
    <?php endif; ?>
    <?php if (session()->getFlashdata('error')): ?>
        <div class="alert-err"><?= esc((string) session()->getFlashdata('error')) ?></div>
    <?php endif; ?>

    <form method="post" action="<?= site_url('b2b/send-otp') ?>">
        <?= csrf_field() ?>
        <label for="otp-pid">Mã hồ sơ B2B</label>
        <input id="otp-pid" type="number" name="profile_id" value="<?= $profileId > 0 ? $profileId : '' ?>" required>
        <label for="otp-email">Email đã đăng ký trong hồ sơ</label>
        <input id="otp-email" type="email" name="email" required>
        <button type="submit" class="btn">Gửi mã OTP xác minh</button>
    </form>

    <hr style="margin: 18px 0; border: none; border-top: 1px solid #e2e8f0;">

    <form method="post" action="<?= site_url('b2b/verify-otp') ?>">
        <?= csrf_field() ?>
        <label for="v-pid">Mã hồ sơ B2B</label>
        <input id="v-pid" type="number" name="profile_id" value="<?= $profileId > 0 ? $profileId : '' ?>" required>
        <label for="v-email">Email đã đăng ký</label>
        <input id="v-email" type="email" name="email" required>
        <label for="v-otp">Mã OTP (6 chữ số)</label>
        <input id="v-otp" type="text" name="otp" maxlength="6" required>
        <button type="submit" class="btn">Xác minh OTP</button>
    </form>
</div>

<?php if (is_array($verifiedProfile)): ?>
    <div class="b2b-card">
        <h2>Hồ sơ #<?= esc((string) $verifiedProfile['id']) ?> · <?= esc($verifiedProfile['business_name']) ?></h2>
        <p><strong>Trạng thái:</strong> <?= esc($verifiedProfile['status']) ?></p>
        <p><a href="<?= site_url('b2b/profiles/' . (int) $verifiedProfile['id'] . '/document') ?>">Tải xem giấy tờ đã nộp</a></p>
        <?php if (! empty($verifiedProfile['review_note'])): ?>
            <p><strong>Ghi chú duyệt:</strong> <?= esc($verifiedProfile['review_note']) ?></p>
        <?php endif; ?>
    </div>
<?php endif; ?>
<?= $this->endSection() ?>
