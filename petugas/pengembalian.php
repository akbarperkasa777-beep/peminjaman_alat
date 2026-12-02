<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/transaksi_service.php';

$user = requireRole('petugas');
$pdo = getDB();
handleStaffCirculationPost($pdo, $user, 'petugas/pengembalian.php');

[$pinjamanAktif, $riwayatKembali, $pengajuanKembali] = fetchPengembalianData($pdo);
$petugasOptions = fetchPetugasOptions($pdo);
$pageTitle = 'Pengembalian Alat';
$pageSubtitle = 'Proses pengembalian dan tinjau denda keterlambatan';
$activeMenu = 'pengembalian';

require __DIR__ . '/../partials/header.php';
require __DIR__ . '/../partials/portal_sidebar.php';
require __DIR__ . '/../partials/staff_pengembalian_view.php';
require __DIR__ . '/../partials/peminjaman_modals.php';
require __DIR__ . '/../partials/footer.php';
