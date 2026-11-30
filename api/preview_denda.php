<?php
/**
 * API Preview Hitung Denda Pengembalian via Function MySQL fn_hitung_denda()
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

header('Content-Type: application/json; charset=utf-8');

$user = currentUser();
if (!$user || ($user['role'] ?? '') !== 'admin') {
    http_response_code(403);
    echo json_encode(['ok' => false, 'message' => 'Akses ditolak. Khusus Administrator.']);
    exit;
}

$idPeminjaman = (int) ($_GET['id_peminjaman'] ?? 0);
$tglKembali   = trim((string) ($_GET['tgl_kembali'] ?? date('Y-m-d')));

if ($idPeminjaman <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tglKembali)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'message' => 'Parameter tidak valid.']);
    exit;
}

$pdo = getDB();
$stmt = $pdo->prepare(
    'SELECT tgl_kembali_rencana, jumlah,
            GREATEST(DATEDIFF(?, tgl_kembali_rencana), 0) AS hari_terlambat,
            fn_hitung_denda(tgl_kembali_rencana, ?, jumlah) AS denda
     FROM peminjaman
     WHERE id_peminjaman = ? AND status = "disetujui"
     LIMIT 1'
);
$stmt->execute([$tglKembali, $tglKembali, $idPeminjaman]);
$row = $stmt->fetch();

if (!$row) {
    http_response_code(404);
    echo json_encode(['ok' => false, 'message' => 'Data peminjaman aktif tidak ditemukan.']);
    exit;
}

echo json_encode([
    'ok'                  => true,
    'tgl_kembali_rencana' => $row['tgl_kembali_rencana'],
    'jumlah'              => (int) $row['jumlah'],
    'hari_terlambat'      => (int) $row['hari_terlambat'],
    'denda'               => (float) $row['denda'],
    'denda_formatted'     => formatRupiah($row['denda']),
]);
