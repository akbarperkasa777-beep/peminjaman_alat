<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$user = requireRole('peminjam');
$pdo = getDB();
$idUser = (int) $user['id_user'];

$summaryStmt = $pdo->prepare(
    'SELECT
        SUM(CASE WHEN p.status = "disetujui" THEN 1 ELSE 0 END) AS aktif,
        SUM(CASE WHEN p.status = "menunggu" THEN 1 ELSE 0 END) AS menunggu,
        SUM(CASE WHEN p.status = "dikembalikan" THEN 1 ELSE 0 END) AS selesai,
        COALESCE(SUM(
            CASE WHEN p.status = "disetujui"
                 THEN fn_hitung_denda(p.tgl_kembali_rencana, CURDATE(), p.jumlah)
                 ELSE 0 END
        ), 0) AS denda_berjalan
     FROM peminjaman p
     WHERE p.id_user = ?'
);
$summaryStmt->execute([$idUser]);
$summary = $summaryStmt->fetch();

$activeStmt = $pdo->prepare(
    'SELECT p.id_peminjaman, p.id_alat, p.jumlah, p.tgl_pinjam, p.tgl_kembali_rencana,
            a.nama_alat, a.kode_alat,
            fn_hitung_denda(p.tgl_kembali_rencana, CURDATE(), p.jumlah) AS denda_berjalan
     FROM peminjaman p
     JOIN alat a ON a.id_alat = p.id_alat
     WHERE p.id_user = ? AND p.status = "disetujui"
     ORDER BY p.tgl_kembali_rencana ASC, p.id_peminjaman DESC
     LIMIT 6'
);
$activeStmt->execute([$idUser]);
$activeLoans = $activeStmt->fetchAll();
$nearestDue = $activeLoans[0]['tgl_kembali_rencana'] ?? null;

$cards = [
    ['Pinjaman aktif', (int) ($summary['aktif'] ?? 0), 'repeat', 'text-sky-700', 'bg-sky-50'],
    ['Menunggu persetujuan', (int) ($summary['menunggu'] ?? 0), 'clock-3', 'text-amber-700', 'bg-amber-50'],
    ['Riwayat selesai', (int) ($summary['selesai'] ?? 0), 'circle-check', 'text-emerald-700', 'bg-emerald-50'],
    ['Denda berjalan', formatRupiah($summary['denda_berjalan'] ?? 0), 'calendar-clock', 'text-rose-700', 'bg-rose-50'],
];

$pageTitle = 'Dashboard Peminjam';
$pageSubtitle = 'Ringkasan pinjaman dan jadwal pengembalian akun Anda';
$activeMenu = 'dashboard';
require __DIR__ . '/../partials/header.php';
require __DIR__ . '/../partials/portal_sidebar.php';
?>
<section class="rounded-2xl bg-gradient-to-br from-indigo-700 via-indigo-600 to-cyan-600 p-6 sm:p-8 text-white shadow-lg shadow-indigo-900/10">
    <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-5">
        <div>
            <p class="text-sm font-medium text-indigo-100">Halo, <?= e($user['nama_lengkap']) ?></p>
            <h2 class="mt-1 text-2xl sm:text-3xl font-extrabold tracking-tight">Siap meminjam alat praktik?</h2>
            <p class="mt-2 max-w-2xl text-sm text-indigo-100">Cari alat laboratorium yang tersedia, kirim pengajuan, lalu pantau status dan tanggal pengembalian di sini.</p>
        </div>
        <div class="flex flex-wrap gap-2 shrink-0">
            <a href="<?= e(url('peminjam/index.php')) ?>" class="inline-flex items-center gap-2 rounded-xl bg-white px-4 py-2.5 text-sm font-bold text-indigo-700 hover:bg-indigo-50">
                <i data-lucide="search" class="h-4 w-4"></i> Buka katalog
            </a>
            <a href="<?= e(url('peminjam/riwayat.php')) ?>" class="inline-flex items-center gap-2 rounded-xl border border-white/40 bg-white/10 px-4 py-2.5 text-sm font-semibold text-white hover:bg-white/20">
                <i data-lucide="history" class="h-4 w-4"></i> Riwayat saya
            </a>
        </div>
    </div>
</section>

<section class="mt-5 grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
    <?php foreach ($cards as $index => [$label, $value, $icon, $color, $background]): ?>
        <article class="rounded-2xl bg-white border border-slate-200/80 p-5">
            <div class="flex items-start justify-between gap-3">
                <span class="text-xs font-semibold uppercase leading-relaxed text-slate-500"><?= e($label) ?></span>
                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl <?= e($background) ?>">
                    <i data-lucide="<?= e($icon) ?>" class="h-5 w-5 <?= e($color) ?>"></i>
                </span>
            </div>
            <div class="mt-2 text-2xl font-extrabold text-slate-900"><?= e($value) ?></div>
            <?php if ($index === 3): ?>
                <p class="mt-1 text-xs text-slate-500"><?= $nearestDue ? 'Jatuh tempo terdekat: ' . e(formatTanggal($nearestDue)) : 'Tidak ada pinjaman aktif' ?></p>
            <?php endif; ?>
        </article>
    <?php endforeach; ?>
</section>

<section class="mt-6 rounded-2xl bg-white border border-slate-200/80 overflow-hidden">
    <div class="px-5 py-4 border-b border-slate-100 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="font-bold text-slate-900">Pinjaman aktif dan jatuh tempo terdekat</h2>
            <p class="mt-1 text-xs text-slate-500">Hanya transaksi milik akun <?= e($user['username']) ?></p>
        </div>
        <a href="<?= e(url('peminjam/riwayat.php')) ?>" class="text-sm font-semibold text-indigo-700 hover:underline">Kelola di Riwayat Saya</a>
    </div>
    <?php if ($activeLoans): ?>
        <div class="overflow-x-auto">
            <table class="w-full text-sm text-left">
                <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                    <tr>
                        <th class="px-5 py-3">Alat</th>
                        <th class="px-5 py-3 text-center">Jumlah</th>
                        <th class="px-5 py-3">Tanggal pinjam</th>
                        <th class="px-5 py-3">Jatuh tempo</th>
                        <th class="px-5 py-3 text-right">Denda berjalan</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php foreach ($activeLoans as $loan): ?>
                        <?php $late = $loan['tgl_kembali_rencana'] < date('Y-m-d'); ?>
                        <tr>
                            <td class="px-5 py-3">
                                <div class="font-semibold text-slate-800"><?= e($loan['nama_alat']) ?></div>
                                <div class="font-mono-code text-xs text-slate-500"><?= e($loan['kode_alat']) ?> · <?= e(kodeTransaksi((int) $loan['id_peminjaman'])) ?></div>
                            </td>
                            <td class="px-5 py-3 text-center"><?= (int) $loan['jumlah'] ?></td>
                            <td class="px-5 py-3"><?= e(formatTanggal($loan['tgl_pinjam'])) ?></td>
                            <td class="px-5 py-3">
                                <span class="<?= $late ? 'font-semibold text-rose-700' : 'text-slate-700' ?>"><?= e(formatTanggal($loan['tgl_kembali_rencana'])) ?></span>
                                <?php if ($late): ?><div class="text-xs text-rose-600">Terlambat</div><?php endif; ?>
                            </td>
                            <td class="px-5 py-3 text-right font-semibold <?= (float) $loan['denda_berjalan'] > 0 ? 'text-rose-700' : 'text-slate-600' ?>"><?= e(formatRupiah($loan['denda_berjalan'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <div class="px-5 py-10 text-center">
            <i data-lucide="package-open" class="mx-auto h-8 w-8 text-slate-300"></i>
            <p class="mt-2 text-sm text-slate-500">Belum ada pinjaman yang sedang aktif.</p>
            <a href="<?= e(url('peminjam/index.php')) ?>" class="mt-3 inline-flex items-center gap-1 text-sm font-semibold text-indigo-700 hover:underline">Jelajahi katalog <i data-lucide="arrow-right" class="h-4 w-4"></i></a>
        </div>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/../partials/footer.php'; ?>
