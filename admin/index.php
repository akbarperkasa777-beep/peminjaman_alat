<?php
/**
 * Dashboard Administrator
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$user = requireRole('admin');
$pdo  = getDB();

// Metrik Inventaris dari View v_inventaris_alat
$invStats = $pdo->query(
    'SELECT COUNT(*) AS total_jenis,
            COALESCE(SUM(stok_tersedia), 0) AS total_tersedia,
            COALESCE(SUM(sedang_dipinjam), 0) AS total_dipinjam,
            COALESCE(SUM(total_aset), 0) AS total_aset
     FROM v_inventaris_alat'
)->fetch();

// Metrik Peminjaman & Status
$pinjamStats = $pdo->query(
    "SELECT
        SUM(CASE WHEN status = 'menunggu' THEN 1 ELSE 0 END) AS menunggu,
        SUM(CASE WHEN status = 'disetujui' THEN 1 ELSE 0 END) AS disetujui,
        SUM(CASE WHEN status = 'ditolak' THEN 1 ELSE 0 END) AS ditolak,
        SUM(CASE WHEN status = 'dikembalikan' THEN 1 ELSE 0 END) AS dikembalikan,
        SUM(CASE WHEN status IN ('menunggu','disetujui') THEN 1 ELSE 0 END) AS aktif
     FROM peminjaman"
)->fetch();
$pendingReturnCount = (int) $pdo->query(
    'SELECT COUNT(*)
     FROM pengembalian_pengajuan r
     JOIN peminjaman p ON p.id_peminjaman = r.id_peminjaman
     WHERE r.status = "menunggu" AND p.status = "disetujui"'
)->fetchColumn();

$dendaFunctionWarning = null;
try {
    $dendaStats = $pdo->query(
        'SELECT COALESCE(SUM(fn_hitung_denda(p.tgl_kembali_rencana, pg.tgl_kembali, p.jumlah)), 0) AS total_denda,
                COUNT(*) AS total_pengembalian
         FROM pengembalian pg
         JOIN peminjaman p ON p.id_peminjaman = pg.id_peminjaman'
    )->fetch();
} catch (PDOException $e) {
    if (!isMissingDatabaseRoutine($e, 'fn_hitung_denda')) {
        throw $e;
    }
    $dendaStats = ['total_denda' => 0, 'total_pengembalian' => 0];
    $dendaFunctionWarning = 'Function fn_hitung_denda belum terpasang. Jalankan db/install_fn_hitung_denda.sql pada database db_peminjaman_alat; perhitungan denda tidak dialihkan ke PHP.';
}

// Jumlah Pengguna
$userStats = $pdo->query(
    "SELECT COUNT(*) AS total_user,
            SUM(CASE WHEN status = 'aktif' THEN 1 ELSE 0 END) AS user_aktif
     FROM users"
)->fetch();

// Kondisi Alat dari v_inventaris_alat
$kondisiRows = $pdo->query(
    'SELECT kondisi, COUNT(*) AS jumlah_jenis, COALESCE(SUM(total_aset), 0) AS total_unit
     FROM v_inventaris_alat
     GROUP BY kondisi'
)->fetchAll();
$kondisiMap = ['baik' => 0, 'rusak ringan' => 0, 'rusak berat' => 0];
foreach ($kondisiRows as $kr) {
    $kondisiMap[$kr['kondisi']] = (int) $kr['jumlah_jenis'];
}

// Pinjaman disetujui yang melewati batas rencana kembali
try {
    $overdueLoans = $pdo->query(
        "SELECT p.id_peminjaman, u.nama_lengkap, a.nama_alat, a.kode_alat, p.jumlah,
                p.tgl_kembali_rencana,
                DATEDIFF(CURDATE(), p.tgl_kembali_rencana) AS hari_terlambat,
                fn_hitung_denda(p.tgl_kembali_rencana, CURDATE(), p.jumlah) AS estimasi_denda
         FROM peminjaman p
         JOIN users u ON p.id_user = u.id_user
         JOIN alat a ON p.id_alat = a.id_alat
         WHERE p.status = 'disetujui' AND p.tgl_kembali_rencana < CURDATE()
         ORDER BY p.tgl_kembali_rencana ASC
         LIMIT 5"
    )->fetchAll();
} catch (PDOException $e) {
    if (!isMissingDatabaseRoutine($e, 'fn_hitung_denda')) {
        throw $e;
    }

    $overdueLoans = [];
    $dendaFunctionWarning ??= 'Function fn_hitung_denda belum terpasang. Jalankan db/install_fn_hitung_denda.sql pada database db_peminjaman_alat; perhitungan denda tidak dialihkan ke PHP.';
}

// Feed Log Aktivitas Terbaru
$recentLogs = $pdo->query(
    'SELECT l.id_log, l.aktivitas, l.keterangan, l.waktu, u.nama_lengkap, u.username, u.role
     FROM log_aktivitas l
     LEFT JOIN users u ON l.id_user = u.id_user
     ORDER BY l.waktu DESC, l.id_log DESC
     LIMIT 8'
)->fetchAll();

// Peminjaman terbaru dari v_laporan_peminjaman
$latestLoans = $pdo->query(
    'SELECT * FROM v_laporan_peminjaman ORDER BY id_peminjaman DESC LIMIT 6'
)->fetchAll();

$pageTitle    = 'Dashboard Admin';
$pageSubtitle = 'Ringkasan real-time inventaris, sirkulasi peminjaman, denda, dan aktivitas lab RPL';
$activeMenu   = 'dashboard';
$needChart    = true;

require __DIR__ . '/../partials/header.php';
require __DIR__ . '/../partials/sidebar.php';
?>

<?php if ($dendaFunctionWarning !== null): ?>
    <div class="mb-5 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900" role="status">
        <?= e($dendaFunctionWarning) ?>
    </div>
<?php endif; ?>

<!-- Kartu Metrik Real-Time -->
<div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-5 gap-4 mb-6">
    <!-- Total Alat & Stok -->
    <div class="rounded-2xl bg-white border border-slate-200/80 p-5 shadow-xs hover:shadow-md transition">
        <div class="flex items-start justify-between gap-3">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Inventaris Alat</p>
                <p class="mt-2 text-2xl font-extrabold text-slate-900">
                    <?= (int) $invStats['total_jenis'] ?> <span class="text-sm font-semibold text-slate-500">Jenis</span>
                </p>
            </div>
            <span class="flex h-11 w-11 items-center justify-center rounded-2xl bg-indigo-50 text-indigo-600">
                <i data-lucide="boxes" class="w-5 h-5"></i>
            </span>
        </div>
        <div class="mt-4 pt-3 border-t border-slate-100 flex items-center justify-between text-xs">
            <span class="text-emerald-600 font-semibold">Tersedia: <?= (int) $invStats['total_tersedia'] ?> unit</span>
            <span class="text-sky-600 font-semibold">Dipinjam: <?= (int) $invStats['total_dipinjam'] ?> unit</span>
        </div>
    </div>

    <!-- Peminjaman Aktif -->
    <div class="rounded-2xl bg-white border border-slate-200/80 p-5 shadow-xs hover:shadow-md transition">
        <div class="flex items-start justify-between gap-3">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Peminjaman Aktif</p>
                <p class="mt-2 text-2xl font-extrabold text-slate-900">
                    <?= (int) ($pinjamStats['aktif'] ?? 0) ?> <span class="text-sm font-semibold text-slate-500">Transaksi</span>
                </p>
            </div>
            <span class="flex h-11 w-11 items-center justify-center rounded-2xl bg-amber-50 text-amber-600">
                <i data-lucide="clipboard-list" class="w-5 h-5"></i>
            </span>
        </div>
        <div class="mt-4 pt-3 border-t border-slate-100 flex items-center justify-between text-xs">
            <span class="text-amber-600 font-semibold">Menunggu: <?= (int) ($pinjamStats['menunggu'] ?? 0) ?></span>
            <span class="text-sky-600 font-semibold">Disetujui: <?= (int) ($pinjamStats['disetujui'] ?? 0) ?></span>
        </div>
    </div>

    <a href="<?= e(url('admin/pengembalian.php')) ?>" class="rounded-2xl bg-white border border-amber-200 p-5 shadow-xs hover:shadow-md transition">
        <p class="text-xs font-semibold uppercase tracking-wider text-amber-700">Pengembalian Mandiri Menunggu</p>
        <p class="mt-2 text-2xl font-extrabold text-slate-900"><?= $pendingReturnCount ?> <span class="text-sm font-semibold text-slate-500">Pengajuan</span></p>
        <div class="mt-4 border-t border-slate-100 pt-3 text-xs font-semibold text-indigo-600">Periksa & setujui &rarr;</div>
    </a>

    <!-- Total Denda Terkumpul -->
    <div class="rounded-2xl bg-white border border-slate-200/80 p-5 shadow-xs hover:shadow-md transition">
        <div class="flex items-start justify-between gap-3">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Total Denda Terkumpul</p>
                <p class="mt-2 text-2xl font-extrabold text-slate-900"><?= e(formatRupiah($dendaStats['total_denda'])) ?></p>
            </div>
            <span class="flex h-11 w-11 items-center justify-center rounded-2xl bg-emerald-50 text-emerald-600">
                <i data-lucide="wallet" class="w-5 h-5"></i>
            </span>
        </div>
        <div class="mt-4 pt-3 border-t border-slate-100 flex items-center justify-between text-xs text-slate-500">
            <span>Pengembalian selesai: <strong><?= (int) $dendaStats['total_pengembalian'] ?></strong></span>
            <a href="<?= e(url('admin/pengembalian.php')) ?>" class="text-indigo-600 font-semibold hover:underline">Detail &rarr;</a>
        </div>
    </div>

    <!-- Pengguna Sistem -->
    <div class="rounded-2xl bg-white border border-slate-200/80 p-5 shadow-xs hover:shadow-md transition">
        <div class="flex items-start justify-between gap-3">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Pengguna Terdaftar</p>
                <p class="mt-2 text-2xl font-extrabold text-slate-900">
                    <?= (int) $userStats['total_user'] ?> <span class="text-sm font-semibold text-slate-500">Akun</span>
                </p>
            </div>
            <span class="flex h-11 w-11 items-center justify-center rounded-2xl bg-cyan-50 text-cyan-600">
                <i data-lucide="users" class="w-5 h-5"></i>
            </span>
        </div>
        <div class="mt-4 pt-3 border-t border-slate-100 flex items-center justify-between text-xs text-slate-500">
            <span>Status aktif: <strong class="text-emerald-600"><?= (int) $userStats['user_aktif'] ?></strong></span>
            <a href="<?= e(url('admin/users.php')) ?>" class="text-indigo-600 font-semibold hover:underline">Kelola &rarr;</a>
        </div>
    </div>
</div>

<!-- Peringatan Keterlambatan Real-time -->
<?php if (!empty($overdueLoans)): ?>
    <div class="mb-6 rounded-2xl border border-rose-200 bg-rose-50/80 p-4 sm:p-5">
        <div class="flex flex-wrap items-center justify-between gap-3 mb-3">
            <div class="flex items-center gap-2.5">
                <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-rose-100 text-rose-600">
                    <i data-lucide="clock-alert" class="w-5 h-5"></i>
                </span>
                <div>
                    <h2 class="text-sm font-bold text-rose-900">Peringatan Peminjaman Melewati Batas Kembali</h2>
                    <p class="text-xs text-rose-700">Denda berjalan dihitung oleh function database fn_hitung_denda (Rp 2.000/hari/unit).</p>
                </div>
            </div>
            <a href="<?= e(url('admin/pengembalian.php')) ?>" class="rounded-xl bg-rose-600 hover:bg-rose-700 px-3.5 py-2 text-xs font-semibold text-white transition">
                Proses Pengembalian
            </a>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-3">
            <?php foreach ($overdueLoans as $ov): ?>
                <div class="rounded-xl bg-white border border-rose-200 p-3 flex items-center justify-between gap-3">
                    <div class="min-w-0">
                        <div class="text-xs font-bold text-slate-900 truncate"><?= e($ov['nama_lengkap']) ?></div>
                        <div class="text-xs text-slate-600 truncate"><?= e($ov['nama_alat']) ?> (<?= (int) $ov['jumlah'] ?> unit)</div>
                        <div class="text-[11px] text-rose-600 font-medium mt-0.5">
                            Terlambat <?= (int) $ov['hari_terlambat'] ?> hari · Rencana <?= e(formatTanggal($ov['tgl_kembali_rencana'])) ?>
                        </div>
                    </div>
                    <div class="text-right shrink-0">
                        <div class="text-[10px] uppercase text-slate-400 font-semibold">Est. Denda</div>
                        <div class="text-sm font-extrabold text-rose-700"><?= e(formatRupiah($ov['estimasi_denda'])) ?></div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
<?php endif; ?>

<!-- Grafik Ringkasan + Stok Tersedia vs Dipinjam -->
<div class="grid grid-cols-1 lg:grid-cols-12 gap-6 mb-6">
    <div class="lg:col-span-5 rounded-2xl bg-white border border-slate-200/80 p-5 shadow-xs">
        <div class="flex items-center justify-between mb-4">
            <div>
                <h2 class="text-sm font-bold text-slate-900">Status Sirkulasi Peminjaman</h2>
                <p class="text-xs text-slate-500">Distribusi transaksi seluruh status</p>
            </div>
            <span class="rounded-lg bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-600">Live DB</span>
        </div>
        <div class="h-56 flex items-center justify-center">
            <canvas id="statusChart"></canvas>
        </div>
    </div>

    <div class="lg:col-span-7 rounded-2xl bg-white border border-slate-200/80 p-5 shadow-xs">
        <div class="flex items-center justify-between mb-4">
            <div>
                <h2 class="text-sm font-bold text-slate-900">Kondisi Alat & Rasio Ketersediaan</h2>
                <p class="text-xs text-slate-500">Data terintegrasi dari <code class="font-mono-code">v_inventaris_alat</code></p>
            </div>
            <a href="<?= e(url('admin/alat.php')) ?>" class="text-xs font-semibold text-indigo-600 hover:underline">Lihat Inventaris &rarr;</a>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-5 items-center">
            <div class="h-52 flex items-center justify-center">
                <canvas id="kondisiChart"></canvas>
            </div>
            <div class="space-y-3">
                <?php
                $totalAset = max(1, (int) $invStats['total_aset']);
                $pctTersedia = round(((int) $invStats['total_tersedia'] / $totalAset) * 100);
                $pctDipinjam = round(((int) $invStats['total_dipinjam'] / $totalAset) * 100);
                ?>
                <div class="rounded-xl bg-slate-50 border border-slate-200/80 p-3.5">
                    <div class="flex justify-between text-xs font-semibold mb-1.5">
                        <span class="text-slate-700">Stok Tersedia</span>
                        <span class="text-emerald-700"><?= (int) $invStats['total_tersedia'] ?> / <?= (int) $invStats['total_aset'] ?> unit (<?= $pctTersedia ?>%)</span>
                    </div>
                    <div class="h-2 rounded-full bg-slate-200 overflow-hidden">
                        <div class="h-full bg-emerald-500 rounded-full" style="width: <?= $pctTersedia ?>%"></div>
                    </div>
                </div>
                <div class="rounded-xl bg-slate-50 border border-slate-200/80 p-3.5">
                    <div class="flex justify-between text-xs font-semibold mb-1.5">
                        <span class="text-slate-700">Sedang Dipinjam</span>
                        <span class="text-sky-700"><?= (int) $invStats['total_dipinjam'] ?> / <?= (int) $invStats['total_aset'] ?> unit (<?= $pctDipinjam ?>%)</span>
                    </div>
                    <div class="h-2 rounded-full bg-slate-200 overflow-hidden">
                        <div class="h-full bg-sky-500 rounded-full" style="width: <?= $pctDipinjam ?>%"></div>
                    </div>
                </div>
                <div class="flex flex-wrap gap-2 pt-1">
                    <?= kondisiBadge('baik') ?> <span class="text-xs text-slate-600 self-center"><?= $kondisiMap['baik'] ?> jenis</span>
                    <?= kondisiBadge('rusak ringan') ?> <span class="text-xs text-slate-600 self-center"><?= $kondisiMap['rusak ringan'] ?> jenis</span>
                    <?= kondisiBadge('rusak berat') ?> <span class="text-xs text-slate-600 self-center"><?= $kondisiMap['rusak berat'] ?> jenis</span>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Peminjaman Terbaru & Feed Log Aktivitas -->
<div class="grid grid-cols-1 xl:grid-cols-12 gap-6">
    <!-- Tabel Ringkas Transaksi Terbaru -->
    <div class="xl:col-span-7 rounded-2xl bg-white border border-slate-200/80 shadow-xs overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between gap-3">
            <div>
                <h2 class="text-sm font-bold text-slate-900">Transaksi Peminjaman Terbaru</h2>
                <p class="text-xs text-slate-500">Sumber: <code class="font-mono-code">v_laporan_peminjaman</code></p>
            </div>
            <a href="<?= e(url('admin/peminjaman.php')) ?>" class="text-xs font-semibold text-indigo-600 hover:underline">Semua Transaksi &rarr;</a>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm text-left">
                <thead class="bg-slate-50 text-xs uppercase text-slate-500 border-b border-slate-100">
                    <tr>
                        <th class="px-4 py-3 font-semibold">Kode</th>
                        <th class="px-4 py-3 font-semibold">Peminjam</th>
                        <th class="px-4 py-3 font-semibold">Alat</th>
                        <th class="px-4 py-3 font-semibold text-center">Jml</th>
                        <th class="px-4 py-3 font-semibold">Status</th>
                        <th class="px-4 py-3 font-semibold text-right">Struk</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (empty($latestLoans)): ?>
                        <tr><td colspan="6" class="px-4 py-8 text-center text-slate-400">Belum ada transaksi peminjaman.</td></tr>
                    <?php else: ?>
                        <?php foreach ($latestLoans as $row): ?>
                            <tr class="hover:bg-slate-50/80 transition">
                                <td class="px-4 py-3 font-mono-code text-xs font-bold text-slate-700"><?= e(kodeTransaksi((int) $row['id_peminjaman'])) ?></td>
                                <td class="px-4 py-3 font-medium text-slate-900"><?= e($row['peminjam']) ?></td>
                                <td class="px-4 py-3">
                                    <div class="text-slate-800 font-medium"><?= e($row['nama_alat']) ?></div>
                                    <div class="text-[11px] text-slate-400"><?= e($row['nama_kategori']) ?></div>
                                </td>
                                <td class="px-4 py-3 text-center font-semibold"><?= (int) $row['jumlah'] ?></td>
                                <td class="px-4 py-3"><?= statusBadge($row['status']) ?></td>
                                <td class="px-4 py-3 text-right">
                                    <a href="<?= e(url('struk.php?id=' . (int) $row['id_peminjaman'])) ?>" class="inline-flex items-center gap-1 rounded-lg border border-slate-200 px-2.5 py-1 text-xs font-semibold text-slate-700 hover:bg-slate-100">
                                        <i data-lucide="printer" class="w-3.5 h-3.5"></i>
                                        Struk
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Feed Log Aktivitas Terbaru -->
    <div class="xl:col-span-5 rounded-2xl bg-white border border-slate-200/80 shadow-xs overflow-hidden flex flex-col">
        <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between gap-3">
            <div>
                <h2 class="text-sm font-bold text-slate-900">Aktivitas Sistem Terbaru</h2>
                <p class="text-xs text-slate-500">Tercatat otomatis oleh trigger & aplikasi</p>
            </div>
            <a href="<?= e(url('admin/log_aktivitas.php')) ?>" class="text-xs font-semibold text-indigo-600 hover:underline">Semua Log &rarr;</a>
        </div>
        <div class="p-4 space-y-3 flex-1 overflow-y-auto max-h-[420px]">
            <?php if (empty($recentLogs)): ?>
                <div class="text-center py-8 text-sm text-slate-400">Belum ada log aktivitas.</div>
            <?php else: ?>
                <?php foreach ($recentLogs as $log): ?>
                    <?php
                    $akt = strtoupper((string) $log['aktivitas']);
                    $dotColor = match (true) {
                        str_contains($akt, 'DISETUJUI')    => 'bg-sky-500',
                        str_contains($akt, 'DIKEMBALIKAN') => 'bg-emerald-500',
                        str_contains($akt, 'DITOLAK')      => 'bg-rose-500',
                        str_contains($akt, 'PENGAJUAN')    => 'bg-amber-500',
                        default                            => 'bg-indigo-500',
                    };
                    ?>
                    <div class="flex items-start gap-3 rounded-xl border border-slate-100 bg-slate-50/60 p-3">
                        <span class="mt-1.5 h-2.5 w-2.5 rounded-full shrink-0 <?= $dotColor ?>"></span>
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center justify-between gap-1">
                                <span class="text-xs font-bold text-slate-800"><?= e($log['aktivitas']) ?></span>
                                <span class="text-[11px] text-slate-400"><?= e(formatTanggal($log['waktu'], true)) ?></span>
                            </div>
                            <p class="text-xs text-slate-600 mt-0.5 leading-relaxed"><?= e($log['keterangan']) ?></p>
                            <div class="mt-1 text-[11px] text-slate-400">
                                Oleh: <strong class="text-slate-600"><?= e($log['nama_lengkap'] ?? 'Sistem') ?></strong>
                                <?php if (!empty($log['role'])): ?>
                                    (<?= e($log['role']) ?>)
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    if (typeof Chart === 'undefined') return;

    new Chart(document.getElementById('statusChart'), {
        type: 'doughnut',
        data: {
            labels: ['Menunggu', 'Disetujui', 'Ditolak', 'Dikembalikan'],
            datasets: [{
                data: [
                    <?= (int) ($pinjamStats['menunggu'] ?? 0) ?>,
                    <?= (int) ($pinjamStats['disetujui'] ?? 0) ?>,
                    <?= (int) ($pinjamStats['ditolak'] ?? 0) ?>,
                    <?= (int) ($pinjamStats['dikembalikan'] ?? 0) ?>
                ],
                backgroundColor: ['#f59e0b', '#0ea5e9', '#f43f5e', '#10b981'],
                borderWidth: 2,
                borderColor: '#ffffff'
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            cutout: '64%',
            plugins: {
                legend: { position: 'bottom', labels: { boxWidth: 12, padding: 14, font: { size: 11 } } }
            }
        }
    });

    new Chart(document.getElementById('kondisiChart'), {
        type: 'bar',
        data: {
            labels: ['Baik', 'Rusak Ringan', 'Rusak Berat'],
            datasets: [{
                label: 'Jenis Alat',
                data: [
                    <?= $kondisiMap['baik'] ?>,
                    <?= $kondisiMap['rusak ringan'] ?>,
                    <?= $kondisiMap['rusak berat'] ?>
                ],
                backgroundColor: ['#10b981', '#f59e0b', '#f43f5e'],
                borderRadius: 8,
                barThickness: 28
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { display: false } },
            scales: {
                y: { beginAtZero: true, ticks: { precision: 0, font: { size: 11 } }, grid: { color: '#f1f5f9' } },
                x: { grid: { display: false }, ticks: { font: { size: 11 } } }
            }
        }
    });
});
</script>

<?php require __DIR__ . '/../partials/footer.php'; ?>
