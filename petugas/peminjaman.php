<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/transaksi_service.php';

$user = requireRole('petugas');
$pdo = getDB();
handleStaffCirculationPost($pdo, $user, 'petugas/peminjaman.php');

$daftarPeminjaman = fetchDaftarPeminjaman($pdo);
$alatOptions = fetchAlatOptions($pdo);
$availableUnitsByAlat = fetchAvailableUnitsGroupedByAlat($pdo);
$peminjamOptions = fetchPeminjamOptions($pdo);
$petugasOptions = fetchPetugasOptions($pdo);
$allowSelectUser = true;
$formTitle = 'Catat Pengajuan Peminjaman';
$pageTitle = 'Sirkulasi Peminjaman';
$pageSubtitle = 'Tinjau, setujui, atau tolak pengajuan peminjaman';
$activeMenu = 'peminjaman';
$needQrScanner = true;

require __DIR__ . '/../partials/header.php';
require __DIR__ . '/../partials/portal_sidebar.php';
require __DIR__ . '/../partials/borrow_form_card.php';
require __DIR__ . '/../partials/staff_peminjaman_table.php';
require __DIR__ . '/../partials/peminjaman_modals.php';
require __DIR__ . '/../partials/footer.php';
