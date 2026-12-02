<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$user = requireRole('petugas');
$alatList = getDB()->query(
    'SELECT kode_alat, nama_alat, nama_kategori, kondisi, stok_tersedia, sedang_dipinjam
     FROM v_inventaris_alat
     ORDER BY nama_alat ASC'
)->fetchAll();
$pageTitle = 'Cek Stok & Alat';
$pageSubtitle = 'Ketersediaan model alat laboratorium';
$activeMenu = 'stok';

require __DIR__ . '/../partials/header.php';
require __DIR__ . '/../partials/portal_sidebar.php';
?>
<div class="rounded-2xl bg-white border border-slate-200/80 overflow-hidden">
    <div class="px-5 py-4 border-b border-slate-100">
        <h2 class="font-bold text-slate-900">Ketersediaan Alat</h2>
        <p class="text-xs text-slate-500">Stok tersedia mengikuti jumlah yang dapat diajukan saat ini.</p>
    </div>
    <div class="overflow-x-auto">
        <table class="w-full text-sm text-left">
            <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                <tr>
                    <th class="px-5 py-3">Kode</th><th class="px-5 py-3">Nama Alat</th><th class="px-5 py-3">Kategori</th>
                    <th class="px-5 py-3">Kondisi</th><th class="px-5 py-3 text-center">Tersedia</th><th class="px-5 py-3 text-center">Dipinjam</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                <?php foreach ($alatList as $alat): ?>
                    <tr>
                        <td class="px-5 py-3 font-mono-code text-xs"><?= e($alat['kode_alat']) ?></td>
                        <td class="px-5 py-3 font-semibold"><?= e($alat['nama_alat']) ?></td>
                        <td class="px-5 py-3"><?= e($alat['nama_kategori']) ?></td>
                        <td class="px-5 py-3"><?= kondisiBadge($alat['kondisi']) ?></td>
                        <td class="px-5 py-3 text-center font-bold"><?= (int) $alat['stok_tersedia'] ?></td>
                        <td class="px-5 py-3 text-center"><?= (int) $alat['sedang_dipinjam'] ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$alatList): ?>
                    <tr><td colspan="6" class="px-5 py-8 text-center text-slate-400">Belum ada data alat.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php require __DIR__ . '/../partials/footer.php'; ?>
