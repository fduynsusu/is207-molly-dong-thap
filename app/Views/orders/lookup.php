<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>

<?= view('orders/_access_form', [
    'mode' => 'lookup',
    'message' => $message ?? null
]) ?>

<?= $this->endSection() ?>
