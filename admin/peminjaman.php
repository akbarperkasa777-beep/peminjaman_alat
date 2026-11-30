<?php
/**
 * Monitoring & Eksekusi Peminjaman (Admin Only)
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/transaksi_service.php';

$user = requireRole('admin');
$pdo  = getDB();

handleStaffCirculationPost($pdo, $user, 'admin/peminjaman.php');

$daftarPeminjaman      = fetchDaftarPeminjaman($pdo);
$alatOptions           = fetchAlatOptions($pdo);
$availableUnitsByAlat  = fetchAvailableUnitsGroupedByAlat($pdo);
$peminjamOptions       = fetchPeminjamOptions($pdo);
$petugasOptions        = fetchPetugasOptions($pdo);
$allowSelectUser       = true;

$pageTitle     = 'Manajemen & Monitoring Peminjaman';
$pageSubtitle  = 'Input peminjaman dengan scan barcode, persetujuan, penolakan, dan cetak struk';
$activeMenu    = 'peminjaman';
$needQrScanner = true;

require __DIR__ . '/../partials/header.php';
require __DIR__ . '/../partials/sidebar.php';

require __DIR__ . '/../partials/borrow_form_card.php';
require __DIR__ . '/../partials/staff_peminjaman_table.php';
require __DIR__ . '/../partials/peminjaman_modals.php';

require __DIR__ . '/../partials/footer.php';
