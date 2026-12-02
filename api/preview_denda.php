<?php
/**
 * API Preview Hitung Denda Pengembalian.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

header('Content-Type: application/json; charset=utf-8');

$user = currentUser();
if (!$user) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'message' => 'Silakan login untuk mengakses preview denda.']);
    exit;
}
$user = requireAuth();
if (!in_array(($user['role'] ?? ''), ['admin', 'petugas'], true)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'message' => 'Akses ditolak. Hanya petugas sirkulasi yang dapat melihat preview denda.']);
    exit;
}

$idPeminjaman = (int) ($_GET['id_peminjaman'] ?? 0);
$tglKembali   = trim((string) ($_GET['tgl_kembali'] ?? date('Y-m-d')));

$parsedDate = DateTimeImmutable::createFromFormat('!Y-m-d', $tglKembali);
if ($idPeminjaman <= 0 || !$parsedDate || $parsedDate->format('Y-m-d') !== $tglKembali || $tglKembali > date('Y-m-d')) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'message' => 'Parameter tidak valid.']);
    exit;
}

try {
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
} catch (PDOException $e) {
    error_log('Gagal mengambil preview denda: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['ok' => false, 'message' => extractSqlErrorMessage($e)]);
    exit;
}

if (!$row) {
    http_response_code(404);
    echo json_encode(['ok' => false, 'message' => 'Data peminjaman aktif tidak ditemukan.']);
    exit;
}

$denda = (float) $row['denda'];

echo json_encode([
    'ok'                  => true,
    'tgl_kembali_rencana' => $row['tgl_kembali_rencana'],
    'jumlah'              => (int) $row['jumlah'],
    'hari_terlambat'      => (int) $row['hari_terlambat'],
    'denda'               => $denda,
    'denda_formatted'     => formatRupiah($denda),
]);
