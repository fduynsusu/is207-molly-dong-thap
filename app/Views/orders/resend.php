<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>

<?= view('orders/_access_form', [
    'mode' => 'resend',
    'message' => $message ?? null
]) ?>

<?= $this->endSection() ?>
