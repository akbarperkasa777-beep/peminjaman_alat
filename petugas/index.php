<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$user = requireRole('petugas');
$pdo = getDB();

$summary = $pdo->query(
    'SELECT COUNT(*) AS jenis,
            COALESCE(SUM(stok_tersedia), 0) AS tersedia
     FROM v_inventaris_alat'
)->fetch();
$queue = $pdo->query(
    'SELECT
        SUM(CASE WHEN status = "menunggu" THEN 1 ELSE 0 END) AS menunggu,
        SUM(CASE WHEN status = "disetujui" THEN 1 ELSE 0 END) AS aktif,
        SUM(CASE WHEN status = "disetujui" AND tgl_kembali_rencana < CURDATE() THEN 1 ELSE 0 END) AS terlambat
     FROM peminjaman'
)->fetch();
$queue['menunggu_pengembalian'] = (int) $pdo->query(
    'SELECT COUNT(*)
     FROM pengembalian_pengajuan r
     JOIN peminjaman p ON p.id_peminjaman = r.id_peminjaman
     WHERE r.status = "menunggu" AND p.status = "disetujui"'
)->fetchColumn();
$pendingLoans = $pdo->query(
    'SELECT p.id_peminjaman, p.jumlah, p.tgl_pinjam, p.tgl_kembali_rencana,
            p.tgl_pengajuan, u.nama_lengkap, a.nama_alat, a.kode_alat
     FROM peminjaman p
     JOIN users u ON u.id_user = p.id_user
     JOIN alat a ON a.id_alat = p.id_alat
     WHERE p.status = "menunggu"
     ORDER BY p.tgl_pengajuan DESC
     LIMIT 6'
)->fetchAll();
$dueLoans = $pdo->query(
    'SELECT p.id_peminjaman, p.jumlah, p.tgl_kembali_rencana,
            u.nama_lengkap, a.nama_alat, a.kode_alat,
            fn_hitung_denda(p.tgl_kembali_rencana, CURDATE(), p.jumlah) AS denda_berjalan
     FROM peminjaman p
     JOIN users u ON u.id_user = p.id_user
     JOIN alat a ON a.id_alat = p.id_alat
     WHERE p.status = "disetujui"
       AND p.tgl_kembali_rencana <= DATE_ADD(CURDATE(), INTERVAL 7 DAY)
     ORDER BY p.tgl_kembali_rencana ASC, p.tgl_pengajuan ASC
     LIMIT 8'
)->fetchAll();
$criticalStock = $pdo->query(
    'SELECT id_alat, kode_alat, nama_alat, nama_kategori, kondisi, stok_tersedia
     FROM v_inventaris_alat
     WHERE stok_tersedia <= 2
     ORDER BY stok_tersedia ASC, nama_alat ASC
     LIMIT 8'
)->fetchAll();

$cards = [
    ['Pengajuan menunggu', (int) ($queue['menunggu'] ?? 0), 'clock-3', 'text-amber-700', 'bg-amber-50'],
    ['Peminjaman aktif', (int) ($queue['aktif'] ?? 0), 'repeat', 'text-sky-700', 'bg-sky-50'],
    ['Terlambat / berpotensi denda', (int) ($queue['terlambat'] ?? 0), 'triangle-alert', 'text-rose-700', 'bg-rose-50'],
    ['Pengembalian menunggu persetujuan', (int) ($queue['menunggu_pengembalian'] ?? 0), 'clipboard-check', 'text-amber-700', 'bg-amber-50'],
    ['Total stok tersedia', (int) ($summary['tersedia'] ?? 0), 'package-check', 'text-emerald-700', 'bg-emerald-50'],
];

$pageTitle = 'Dashboard Petugas';
$pageSubtitle = 'Ringkasan operasional sirkulasi dan ketersediaan alat';
$activeMenu = 'dashboard';
require __DIR__ . '/../partials/header.php';
require __DIR__ . '/../partials/portal_sidebar.php';
?>
<section class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-5 gap-4">
    <?php foreach ($cards as [$label, $value, $icon, $color, $background]): ?>
        <article class="rounded-2xl bg-white border border-slate-200/80 p-5">
            <div class="flex items-start justify-between gap-3">
                <span class="text-xs font-semibold uppercase leading-relaxed text-slate-500"><?= e($label) ?></span>
                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl <?= e($background) ?>">
                    <i data-lucide="<?= e($icon) ?>" class="w-5 h-5 <?= e($color) ?>"></i>
                </span>
            </div>
            <div class="mt-2 text-3xl font-extrabold text-slate-900"><?= (int) $value ?></div>
            <?php if ($label === 'Terlambat / berpotensi denda'): ?>
                <p class="mt-1 text-xs text-slate-500">Transaksi yang melewati tanggal kembali</p>
            <?php elseif ($label === 'Total stok tersedia'): ?>
                <p class="mt-1 text-xs text-slate-500"><?= (int) ($summary['jenis'] ?? 0) ?> model alat</p>
            <?php elseif ($label === 'Pengembalian menunggu persetujuan'): ?>
                <a href="<?= e(url('petugas/pengembalian.php')) ?>" class="mt-1 inline-block text-xs font-semibold text-indigo-700 hover:underline">Tinjau pengajuan &rarr;</a>
            <?php endif; ?>
        </article>
    <?php endforeach; ?>
</section>

<section class="mt-6 grid grid-cols-1 xl:grid-cols-2 gap-5">
    <article class="rounded-2xl bg-white border border-slate-200/80 overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-100 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="font-bold text-slate-900">Antrean pengajuan terbaru</h2>
                <p class="mt-1 text-xs text-slate-500">Pengajuan menunggu persetujuan petugas</p>
            </div>
            <a href="<?= e(url('petugas/peminjaman.php')) ?>" class="inline-flex items-center gap-1 text-sm font-semibold text-indigo-700 hover:underline">
                Proses pengajuan <i data-lucide="arrow-up-right" class="h-4 w-4"></i>
            </a>
        </div>
        <div class="divide-y divide-slate-100">
            <?php foreach ($pendingLoans as $loan): ?>
                <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-3.5">
                    <div class="min-w-0">
                        <div class="font-semibold text-slate-800"><?= e($loan['nama_alat']) ?> <span class="font-mono-code text-xs font-normal text-slate-500"><?= e($loan['kode_alat']) ?></span></div>
                        <div class="mt-0.5 text-xs text-slate-500"><?= e($loan['nama_lengkap']) ?> · <?= (int) $loan['jumlah'] ?> unit · Diajukan <?= e(formatTanggal($loan['tgl_pengajuan'], true)) ?></div>
                    </div>
                    <a href="<?= e(url('petugas/peminjaman.php')) ?>" class="shrink-0 rounded-lg bg-indigo-50 px-3 py-2 text-xs font-semibold text-indigo-700 hover:bg-indigo-100">Tinjau</a>
                </div>
            <?php endforeach; ?>
            <?php if (!$pendingLoans): ?>
                <p class="px-5 py-8 text-center text-sm text-slate-400">Tidak ada pengajuan yang menunggu.</p>
            <?php endif; ?>
        </div>
    </article>

    <article class="rounded-2xl bg-white border border-slate-200/80 overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-100 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="font-bold text-slate-900">Jatuh tempo dan pengembalian</h2>
                <p class="mt-1 text-xs text-slate-500">Aktif, terlambat, atau jatuh tempo dalam 7 hari</p>
            </div>
            <a href="<?= e(url('petugas/pengembalian.php')) ?>" class="inline-flex items-center gap-1 text-sm font-semibold text-sky-700 hover:underline">
                Proses kembali <i data-lucide="arrow-up-right" class="h-4 w-4"></i>
            </a>
        </div>
        <div class="divide-y divide-slate-100">
            <?php foreach ($dueLoans as $loan): ?>
                <?php $late = $loan['tgl_kembali_rencana'] < date('Y-m-d'); ?>
                <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-3.5">
                    <div class="min-w-0">
                        <div class="font-semibold text-slate-800"><?= e($loan['nama_alat']) ?> <span class="font-mono-code text-xs font-normal text-slate-500"><?= e($loan['kode_alat']) ?></span></div>
                        <div class="mt-0.5 text-xs text-slate-500"><?= e($loan['nama_lengkap']) ?> · <?= (int) $loan['jumlah'] ?> unit · Kembali <?= e(formatTanggal($loan['tgl_kembali_rencana'])) ?></div>
                    </div>
                    <div class="flex items-center gap-2">
                        <span class="rounded-lg px-2.5 py-1.5 text-xs font-semibold <?= $late ? 'bg-rose-50 text-rose-700' : 'bg-slate-100 text-slate-600' ?>">
                            <?= $late ? e(formatRupiah($loan['denda_berjalan'])) : 'Jatuh tempo' ?>
                        </span>
                        <a href="<?= e(url('petugas/pengembalian.php')) ?>" class="shrink-0 rounded-lg bg-sky-50 px-3 py-2 text-xs font-semibold text-sky-700 hover:bg-sky-100">Buka</a>
                    </div>
                </div>
            <?php endforeach; ?>
            <?php if (!$dueLoans): ?>
                <p class="px-5 py-8 text-center text-sm text-slate-400">Tidak ada peminjaman yang jatuh tempo dalam 7 hari.</p>
            <?php endif; ?>
        </div>
    </article>
</section>

<section class="mt-5 rounded-2xl bg-white border border-slate-200/80 overflow-hidden">
    <div class="px-5 py-4 border-b border-slate-100 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="font-bold text-slate-900">Stok kritis / hampir habis</h2>
            <p class="mt-1 text-xs text-slate-500">Alat dengan ketersediaan 2 unit atau kurang</p>
        </div>
        <a href="<?= e(url('petugas/stok.php')) ?>" class="text-sm font-semibold text-indigo-700 hover:underline">Lihat semua stok</a>
    </div>
    <?php if ($criticalStock): ?>
        <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-3 p-4">
            <?php foreach ($criticalStock as $alat): ?>
                <div class="rounded-xl border <?= (int) $alat['stok_tersedia'] === 0 ? 'border-rose-200 bg-rose-50/60' : 'border-amber-200 bg-amber-50/60' ?> p-4">
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <div class="font-semibold text-slate-800 truncate"><?= e($alat['nama_alat']) ?></div>
                            <div class="mt-1 font-mono-code text-xs text-slate-500"><?= e($alat['kode_alat']) ?> · <?= e($alat['nama_kategori']) ?></div>
                        </div>
                        <span class="shrink-0 rounded-lg bg-white px-2.5 py-1 text-sm font-extrabold <?= (int) $alat['stok_tersedia'] === 0 ? 'text-rose-700' : 'text-amber-700' ?>">
                            <?= (int) $alat['stok_tersedia'] ?>
                        </span>
                    </div>
                    <div class="mt-3"><?= kondisiBadge($alat['kondisi']) ?></div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <p class="px-5 py-8 text-center text-sm text-emerald-700">Tidak ada stok kritis. Ketersediaan alat dalam kondisi aman.</p>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/../partials/footer.php'; ?>
