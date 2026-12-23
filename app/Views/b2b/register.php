<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>

<?php

$isCustomer = $user !== null
    && ($user['role'] ?? '') === 'CUSTOMER';

?>

<div class="af-service-page af-b2b-page">

    <nav class="af-service-breadcrumb" aria-label="Đường dẫn">

        <a href="<?= site_url('/') ?>">AquaFish</a>
        <span>/</span>
        <span aria-current="page">Mua sỉ B2B</span>

    </nav>

    <section class="af-b2b-hero">

        <div>

            <h1>Cùng AquaFish phát triển kinh doanh.</h1>

            <p>
                Chương trình mua sỉ dành cho cửa hàng cá cảnh,
                hộ kinh doanh và doanh nghiệp.
            </p>

        </div>

        <img src="<?= base_url('assets/img/demo/guppy-full-red.jpg') ?>"
             alt="Cá cảnh AquaFish">

    </section>

    <div class="af-service-grid af-b2b-grid">

        <aside class="af-service-guide">

            <h2>Quy trình đăng ký</h2>

            <ol class="af-b2b-process">

                <li>
                    <span>1</span>
                    <div>
                        <strong>Gửi hồ sơ</strong>
                        <p>Cung cấp thông tin cơ sở kinh doanh và giấy tờ.</p>
                    </div>
                </li>

                <?php if (!$isCustomer): ?>

                    <li>
                        <span>2</span>
                        <div>
                            <strong>Xác minh email</strong>
                            <p>Sử dụng OTP để xác minh quyền truy cập hồ sơ.</p>
                        </div>
                    </li>

                <?php endif; ?>

                <li>
                    <span><?= $isCustomer ? '2' : '3' ?></span>
                    <div>
                        <strong>Xét duyệt hồ sơ</strong>
                        <p>Quản trị viên xem xét hồ sơ trước khi áp dụng chính sách mua sỉ.</p>
                    </div>
                </li>

            </ol>

            <div class="af-service-help">

                <strong>Đã gửi hồ sơ trước đó?</strong>

                <?php if ($isCustomer): ?>

                    <a href="<?= site_url('b2b/my-profiles') ?>">
                        Hồ sơ B2B của tôi →
                    </a>

                <?php else: ?>

                    <a href="<?= site_url('b2b/verify') ?>">
                        Xác minh hồ sơ qua email →
                    </a>

                <?php endif; ?>

            </div>

        </aside>

        <section class="af-service-card">

            <h2>Đăng ký hồ sơ mua sỉ B2B</h2>

            <p class="af-service-muted">
                Vui lòng cung cấp đầy đủ các thông tin bắt buộc (*).
            </p>

            <?php if (session()->getFlashdata('error')): ?>

                <div class="af-service-alert is-error" role="alert">
                    <?= esc((string) session()->getFlashdata('error')) ?>
                </div>

            <?php endif; ?>

            <form method="post"
                  enctype="multipart/form-data"
                  action="<?= site_url('b2b/register') ?>">

                <?= csrf_field() ?>

                <fieldset class="af-form-section">

                    <legend>Thông tin kinh doanh</legend>

                    <div class="af-form-grid">

                        <div class="af-service-field af-full-field">

                            <label for="business_name">
                                Tên cơ sở kinh doanh cá cảnh *
                            </label>

                            <input id="business_name"
                                   type="text"
                                   name="business_name"
                                   value="<?= esc((string) old('business_name')) ?>"
                                   required>

                        </div>

                        <div class="af-service-field">

                            <label for="tax_code">
                                Mã số thuế / Số ĐKKD *
                            </label>

                            <input id="tax_code"
                                   type="text"
                                   name="tax_code"
                                   value="<?= esc((string) old('tax_code')) ?>"
                                   required>

                        </div>

                        <div class="af-service-field">

                            <label for="business_type">
                                Loại hình cơ sở *
                            </label>

                            <select id="business_type"
                                    name="business_type"
                                    required>

                                <?php

                                $types = [
                                    'HOUSEHOLD' => 'Hộ kinh doanh cá thể',
                                    'COMPANY' => 'Công ty / Doanh nghiệp',
                                    'PET_SHOP' => 'Cửa hàng thủy sinh / Pet shop'
                                ];

                                foreach ($types as $value => $label):

                                ?>

                                    <option value="<?= esc($value, 'attr') ?>"
                                        <?= old('business_type', 'HOUSEHOLD') === $value ? 'selected' : '' ?>>

                                        <?= esc($label) ?>

                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>

                        <div class="af-service-field af-full-field">

                            <label for="business_address">
                                Địa chỉ kinh doanh *
                            </label>

                            <input id="business_address"
                                   type="text"
                                   name="business_address"
                                   value="<?= esc((string) old('business_address')) ?>"
                                   required>

                        </div>

                    </div>

                </fieldset>


                <fieldset class="af-form-section">

                    <legend>Thông tin liên hệ</legend>

                    <div class="af-form-grid">

                        <div class="af-service-field af-full-field">

                            <label for="contact_name">
                                Người đại diện liên hệ *
                            </label>

                            <input id="contact_name"
                                   type="text"
                                   name="contact_name"
                                   value="<?= esc((string) old('contact_name')) ?>"
                                   required>

                        </div>

                        <div class="af-service-field">

                            <label for="email">Email đăng ký *</label>

                            <input id="email"
                                   type="email"
                                   name="email"
                                   value="<?= esc((string) old('email', $user['email'] ?? '')) ?>"
                                   aria-describedby="af-email-help"
                                   required>

                            <small id="af-email-help">
                                Dùng để nhận thông báo và xác minh OTP khi cần.
                            </small>

                        </div>

                        <div class="af-service-field">

                            <label for="phone">Số điện thoại *</label>

                            <input id="phone"
                                   type="text"
                                   name="phone"
                                   inputmode="tel"
                                   value="<?= esc((string) old('phone', $user['phone'] ?? '')) ?>"
                                   required>

                        </div>

                    </div>

                </fieldset>


                <fieldset class="af-form-section">

                    <legend>Giấy tờ xác minh</legend>

                    <div class="af-service-upload">

                        <label for="document">
                            Giấy tờ ĐKKD / MST *
                        </label>

                        <input id="document"
                               type="file"
                               name="document"
                               accept=".pdf,.jpg,.jpeg,.png,.webp"
                               aria-describedby="af-document-help"
                               required>

                        <small id="af-document-help">
                            PDF, JPG, PNG, WEBP · Tối đa 5MB.
                        </small>

                    </div>

                    <p class="af-service-muted">
                        Tài liệu hồ sơ được lưu trữ riêng tư,
                        không công khai trên website.
                    </p>

                </fieldset>

                <button type="submit"
                        class="af-service-button">

                    Gửi hồ sơ B2B →

                </button>

            </form>

        </section>

    </div>

</div>

<?= $this->endSection() ?>