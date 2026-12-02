<?php
/**
 * Rute kompatibilitas untuk halaman unit aset yang sudah dinonaktifkan.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

requireRole('admin');
setFlash('warning', 'Halaman Unit Aset Fisik sudah dinonaktifkan. Kelola model dan cetak label dari menu Model Alat.');
redirect('admin/alat.php');
