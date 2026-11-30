<?php
/**
 * API Auto-Generate & Simpan Unit Fisik Berurutan untuk Cetak Stiker Label (Admin Only)
 * Menerima daftar {id_alat, target_qty} via JSON POST + CSRF token.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/aset_service.php';

header('Content-Type: application/json; charset=utf-8');

$user = currentUser();
if (!$user || ($user['role'] ?? '') !== 'admin') {
    http_response_code(403);
    echo json_encode(['ok' => false, 'message' => 'Akses ditolak. Khusus Administrator.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'message' => 'Metode harus POST.']);
    exit;
}

$rawBody = file_get_contents('php://input');
$payload = json_decode($rawBody ?: '{}', true);

if (!is_array($payload)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'message' => 'Payload JSON tidak valid.']);
    exit;
}

$csrfSubmitted = (string) ($payload['csrf_token'] ?? '');
$csrfSession   = (string) ($_SESSION['csrf_token'] ?? '');
if ($csrfSubmitted === '' || $csrfSession === '' || !hash_equals($csrfSession, $csrfSubmitted)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'message' => 'Token CSRF tidak valid. Silakan muat ulang halaman.']);
    exit;
}

$items = $payload['items'] ?? [];
$opts  = is_array($payload['options'] ?? null) ? $payload['options'] : [];

if (!is_array($items) || empty($items)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'message' => 'Tidak ada item yang dikirim.']);
    exit;
}

$pdo = getDB();

try {
    $results      = [];
    $totalCreated = 0;

    foreach ($items as $entry) {
        $idAlat    = (int) ($entry['id_alat'] ?? 0);
        $targetQty = (int) ($entry['target_qty'] ?? 0);
        if ($idAlat <= 0 || $targetQty < 1) {
            continue;
        }

        $res = ensureUnitsUpToQuantity($pdo, $idAlat, $targetQty, $opts, (int) $user['id_user']);
        $totalCreated += (int) $res['created_count'];
        $results[$idAlat] = [
            'units'         => $res['units'],
            'created_count' => $res['created_count'],
            'next_number'   => $res['next_number'],
        ];
    }

    echo json_encode([
        'ok'            => true,
        'total_created' => $totalCreated,
        'results'       => $results,
        'next_counters' => fetchNextNumbersByPrefix($pdo),
    ]);
} catch (PDOException $e) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'message' => extractSqlErrorMessage($e)]);
} catch (RuntimeException $e) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'message' => $e->getMessage()]);
}
