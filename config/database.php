<?php
/**
 * Koneksi Database PDO (MySQL / MariaDB)
 * Database: db_peminjaman_alat
 */

declare(strict_types=1);

define('DB_HOST', '127.0.0.1');
define('DB_PORT', '3306');
define('DB_NAME', 'db_peminjaman_alat');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_CHARSET', 'utf8mb4');

/**
 * Mengembalikan instance PDO singleton dengan prepared statements aktif.
 */
function getDB(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=%s',
        DB_HOST,
        DB_PORT,
        DB_NAME,
        DB_CHARSET
    );

    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        return $pdo;
    } catch (PDOException $e) {
        http_response_code(500);
        $faviconUrl = function_exists('url') ? url('assets/img/logo-smk-pgri2.jpg') : '/assets/img/logo-smk-pgri2.jpg';
        die(
            '<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><link rel="icon" type="image/jpeg" href="'
            . htmlspecialchars($faviconUrl, ENT_QUOTES, 'UTF-8')
            . '"><link rel="shortcut icon" type="image/jpeg" href="'
            . htmlspecialchars($faviconUrl, ENT_QUOTES, 'UTF-8')
            . '"><title>Koneksi Database Gagal · Peminjaman Alat STERIDA</title>'
            . '<style>body{font-family:system-ui,sans-serif;background:#f8fafc;color:#0f172a;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0;padding:24px;}'
            . '.box{max-width:560px;background:#fff;border:1px solid #e2e8f0;border-radius:16px;padding:28px;box-shadow:0 10px 30px rgba(15,23,42,.08);}'
            . 'h1{margin:0 0 8px;font-size:20px;color:#b91c1c;}p{margin:0 0 12px;line-height:1.6;color:#475569;font-size:14px;}'
            . 'code{background:#f1f5f9;padding:2px 6px;border-radius:6px;font-size:13px;}</style></head>'
            . '<body><div class="box"><h1>Koneksi Database Gagal</h1>'
            . '<p>Aplikasi tidak dapat terhubung ke database <code>db_peminjaman_alat</code>.</p>'
            . '<p>Pastikan service <strong>MySQL/MariaDB</strong> di XAMPP sudah berjalan dan file <code>db/db_peminjaman_alat.sql</code> sudah di-import.</p>'
            . '<p style="font-size:12px;color:#94a3b8;">Detail: ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . '</p>'
            . '</div></body></html>'
        );
    }
}
