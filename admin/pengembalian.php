<?php
/**
 * Proses Pengembalian & Laporan Denda (Admin Only)
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/transaksi_service.php';

$user = requireRole('admin');
$pdo  = getDB();

handleStaffCirculationPost($pdo, $user, 'admin/pengembalian.php');

[$pinjamanAktif, $riwayatKembali, $pengajuanKembali] = fetchPengembalianData($pdo);
$petugasOptions = fetchPetugasOptions($pdo);

$pageTitle    = 'Pengembalian & Denda';
$pageSubtitle = 'Proses pengembalian alat via sp_proses_pengembalian dan rekapitulasi denda';
$activeMenu   = 'pengembalian';

require __DIR__ . '/../partials/header.php';
require __DIR__ . '/../partials/sidebar.php';

require __DIR__ . '/../partials/staff_pengembalian_view.php';
require __DIR__ . '/../partials/peminjaman_modals.php';

require __DIR__ . '/../partials/footer.php';
