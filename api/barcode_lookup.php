<?php
/**
 * API Pencarian Dua Lapis:
 * 1) Layer Unit Fisik (kode_aset seperti PC-0007, nomor_seri, atau URL QR ?kode=PC-0007)
 * 2) Layer Model/Jenis Alat (barcode pabrik/model atau kode_alat seperti ALT-001)
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

header('Content-Type: application/json; charset=utf-8');

$user = currentUser();
if (!$user) {
    http_response_code(403);
    echo json_encode(['found' => false, 'message' => 'Silakan login untuk mencari barcode.']);
    exit;
}
$user = requireAuth();
if (!in_array(($user['role'] ?? ''), ['admin', 'petugas'], true)) {
    http_response_code(403);
    echo json_encode(['found' => false, 'message' => 'Akses ditolak. Khusus Admin dan Petugas.']);
    exit;
}

$rawCode = (string) ($_GET['code'] ?? '');
$code    = extractAssetScanCode($rawCode);
if ($code === '') {
    http_response_code(400);
    echo json_encode(['found' => false, 'message' => 'Parameter barcode/kode aset kosong.']);
    exit;
}

$pdo = getDB();

// Layer 2: Cek Unit Fisik (kode_aset atau nomor_seri)
$unitStmt = $pdo->prepare(
    'SELECT v.*, a.stok, a.keterangan
     FROM v_unit_aset v
     JOIN alat a ON v.id_alat = a.id_alat
     WHERE LOWER(v.kode_aset) = LOWER(?) OR LOWER(COALESCE(v.nomor_seri, "")) = LOWER(?)
     ORDER BY (LOWER(v.kode_aset) = LOWER(?)) DESC
     LIMIT 1'
);
$unitStmt->execute([$code, $code, $code]);
$unitRow = $unitStmt->fetch();

if ($unitRow) {
    echo json_encode([
        'found'      => true,
        'match_type' => 'unit',
        'alat'       => [
            'id_alat'           => (int) $unitRow['id_alat'],
            'id_kategori'       => (int) $unitRow['id_kategori'],
            'kode_alat'         => $unitRow['kode_alat'],
            'barcode'           => $unitRow['barcode_pabrik'] ?? $unitRow['kode_alat'],
            'nama_alat'         => $unitRow['nama_alat'],
            'nama_kategori'     => $unitRow['nama_kategori'],
            'stok'              => (int) $unitRow['stok'],
            'kondisi'           => $unitRow['kondisi'],
            'keterangan'        => $unitRow['keterangan'],
            'kode_aset_prefix'  => $unitRow['kode_aset_prefix'],
        ],
        'unit'       => [
            'id_unit'         => (int) $unitRow['id_unit'],
            'kode_aset'       => $unitRow['kode_aset'],
            'nomor_seri'      => $unitRow['nomor_seri'],
            'tahun_perolehan' => $unitRow['tahun_perolehan'],
            'lokasi'          => $unitRow['lokasi'],
            'kode_meja'       => $unitRow['kode_meja'],
            'tingkat_label'   => $unitRow['tingkat_label'],
            'status_unit'     => $unitRow['status_unit'],
            'kondisi'         => $unitRow['kondisi'],
            'warna_strip'     => $unitRow['warna_strip'],
        ],
    ]);
    exit;
}

// Layer 1: Cek Model/Jenis Alat (barcode pabrik atau kode_alat)
$stmt = $pdo->prepare(
    'SELECT a.id_alat, a.id_kategori, a.kode_alat, a.kode_aset_prefix, a.barcode, a.nama_alat, a.stok, a.kondisi, a.keterangan,
            k.nama_kategori, k.warna_strip
     FROM alat a
     JOIN kategori k ON a.id_kategori = k.id_kategori
     WHERE LOWER(a.barcode) = LOWER(?) OR LOWER(a.kode_alat) = LOWER(?)
     ORDER BY (LOWER(a.barcode) = LOWER(?)) DESC
     LIMIT 1'
);
$stmt->execute([$code, $code, $code]);
$alat = $stmt->fetch();

if (!$alat) {
    http_response_code(404);
    echo json_encode([
        'found'   => false,
        'message' => 'Alat atau unit dengan kode "' . $code . '" tidak ditemukan.',
    ]);
    exit;
}

$unitsStmt = $pdo->prepare(
    'SELECT id_unit, kode_aset, lokasi, kode_meja, status_unit, kondisi
     FROM alat_unit
     WHERE id_alat = ? AND status_unit = "tersedia"
     ORDER BY kode_aset ASC
     LIMIT 50'
);
$unitsStmt->execute([(int) $alat['id_alat']]);
$availableUnits = $unitsStmt->fetchAll();

echo json_encode([
    'found'           => true,
    'match_type'      => 'model',
    'alat'            => [
        'id_alat'          => (int) $alat['id_alat'],
        'id_kategori'      => (int) $alat['id_kategori'],
        'kode_alat'        => $alat['kode_alat'],
        'kode_aset_prefix' => $alat['kode_aset_prefix'],
        'barcode'          => $alat['barcode'] ?? $alat['kode_alat'],
        'nama_alat'        => $alat['nama_alat'],
        'nama_kategori'    => $alat['nama_kategori'],
        'stok'             => (int) $alat['stok'],
        'kondisi'          => $alat['kondisi'],
        'keterangan'       => $alat['keterangan'],
        'warna_strip'      => $alat['warna_strip'],
    ],
    'unit'            => null,
    'available_units' => $availableUnits,
]);
