<?php
/**
 * Membuat atau memperbarui akun lokal untuk pengujian role.
 * Jalankan dari terminal: php db/seed_test_accounts.php
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../config/database.php';

$accounts = [
    ['Administrator Uji', 'admin', 'admin123', 'admin'],
    ['Petugas Uji', 'petugas', 'petugas123', 'petugas'],
    ['Peminjam Uji', 'siswa', 'siswa123', 'peminjam'],
];

$pdo = getDB();
$stmt = $pdo->prepare(
    'INSERT INTO users (nama_lengkap, username, password, role, status)
     VALUES (?, ?, ?, ?, "aktif")
     ON DUPLICATE KEY UPDATE
        nama_lengkap = VALUES(nama_lengkap),
        password = VALUES(password),
        role = VALUES(role),
        status = "aktif"'
);

foreach ($accounts as [$nama, $username, $plainPassword, $role]) {
    $passwordHash = password_hash($plainPassword, PASSWORD_DEFAULT);
    if ($passwordHash === false) {
        throw new RuntimeException("Gagal membuat hash untuk akun {$username}.");
    }

    $stmt->execute([$nama, $username, $passwordHash, $role]);
    printf("Akun %-8s (%s) siap digunakan.\n", $username, $role);
}
