<?php
/**
 * Header Layout Utama
 * Variabel opsional dari halaman pemanggil:
 * - $pageTitle (string)
 * - $needChart (bool)
 * - $needQrScanner (bool)
 */

declare(strict_types=1);

$pageTitle     = $pageTitle ?? APP_FULL_NAME;
$needChart     = $needChart ?? false;
$needQrScanner = $needQrScanner ?? false;
?>
<!DOCTYPE html>
<html lang="id" class="h-full bg-slate-50">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> · <?= e(APP_NAME) ?></title>
    <link rel="icon" type="image/jpeg" href="<?= e(url('assets/img/logo-smk-pgri2.jpg')) ?>">
    <link rel="shortcut icon" type="image/jpeg" href="<?= e(url('assets/img/logo-smk-pgri2.jpg')) ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://unpkg.com/lucide@latest"></script>
    <?php if ($needChart): ?>
        <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js"></script>
    <?php endif; ?>
    <?php if ($needQrScanner): ?>
        <script src="https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js"></script>
    <?php endif; ?>
    <link rel="stylesheet" href="<?= e(url('assets/css/app.css')) ?>?v=<?= e(APP_VERSION) ?>">
</head>
<body class="h-full text-slate-800 antialiased">
<!-- Container Toast Global -->
<div id="toast-container" class="no-print fixed top-4 right-4 z-[90] flex flex-col gap-2.5 pointer-events-none"></div>
<div class="min-h-screen flex bg-slate-50">
