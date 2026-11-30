<?php
/**
 * Konfigurasi Global Aplikasi
 * Sistem Informasi Peminjaman Alat Laboratorium RPL (RPL-INV)
 */

declare(strict_types=1);

date_default_timezone_set('Asia/Jakarta');

define('APP_NAME', 'RPL-INV');
define('APP_FULL_NAME', 'Sistem Peminjaman Alat Lab RPL');
define('APP_SUBTITLE', 'Inventaris & Sirkulasi Peralatan Laboratorium');
define('INSTITUTION_NAME', 'SMK PGRI 2 PONOROGO');
define('APP_VERSION', '1.1.0');
define('MAX_PINJAM_AKTIF', 3);
define('DENDA_PER_HARI', 2000);

define('ASSET_CATEGORY_PREFIXES', [
    'PC'  => 'PC / Komputer Desktop',
    'LPT' => 'Laptop / Notebook',
    'MON' => 'Monitor / Display',
    'RTR' => 'Router / Access Point',
    'SWT' => 'Switch / Hub Jaringan',
    'KBD' => 'Keyboard',
    'MSE' => 'Mouse',
    'PRJ' => 'Proyektor / Presentasi',
    'MTR' => 'Multimeter / Alat Ukur',
    'TLS' => 'Perkakas / Solder / Crimping',
    'KBL' => 'Kabel / Adaptor (Bendera)',
    'BKS' => 'Barang Habis Pakai / Boks',
]);

// Hitung BASE_URL secara dinamis agar bekerja di XAMPP subfolder maupun virtual host
$docRoot = str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: '');
$appRoot = str_replace('\\', '/', realpath(__DIR__ . '/..') ?: '');
$detectedBaseUrl = '';

if ($docRoot !== '' && $appRoot !== '' && str_starts_with(strtolower($appRoot), strtolower($docRoot))) {
    $detectedBaseUrl = rtrim(substr($appRoot, strlen($docRoot)), '/');
}

define('BASE_URL', $detectedBaseUrl);
