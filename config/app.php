<?php
/**
 * Konfigurasi Global Aplikasi
 * Peminjaman Alat STERIDA untuk SMK PGRI 2 Ponorogo
 */

declare(strict_types=1);

date_default_timezone_set('Asia/Jakarta');

define('APP_NAME', 'Peminjaman Alat STERIDA');
define('APP_FULL_NAME', 'Peminjaman Alat STERIDA');
define('APP_SUBTITLE', 'Sistem Peminjaman dan Inventaris · SMK PGRI 2 Ponorogo');
define('INSTITUTION_NAME', 'SMK PGRI 2 Ponorogo');
define('APP_IDENTITY_CODE', '002225022120262008');
define('APP_VERSION', '1.1.2');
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
