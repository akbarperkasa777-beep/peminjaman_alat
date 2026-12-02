<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/report_pdf.php';
require_once __DIR__ . '/includes/report_excel.php';

$user = requireRole(['admin', 'petugas']);
$pdo = getDB();

$statusOptions = [
    'menunggu'              => 'Menunggu',
    'disetujui'             => 'Disetujui',
    'belum_dikembalikan'    => 'Belum Dikembalikan',
    'menunggu_pengembalian' => 'Menunggu Persetujuan Kembali',
    'ditolak'               => 'Ditolak',
    'dikembalikan'          => 'Dikembalikan',
];

$from = trim((string) ($_GET['dari'] ?? ''));
$to = trim((string) ($_GET['sampai'] ?? ''));
$status = trim((string) ($_GET['status'] ?? ''));
$categoryId = (int) ($_GET['kategori'] ?? 0);
$export = (string) ($_GET['export'] ?? '');
$reportError = null;

foreach (['dari' => $from, 'sampai' => $to] as $label => $date) {
    if ($date !== '') {
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if (!$parsed || $parsed->format('Y-m-d') !== $date) {
            http_response_code(400);
            exit('Format tanggal laporan tidak valid.');
        }
    }
}
if ($from !== '' && $to !== '' && $from > $to) {
    http_response_code(400);
    exit('Tanggal awal laporan tidak boleh melewati tanggal akhir.');
}
if ($status !== '' && !array_key_exists($status, $statusOptions)) {
    http_response_code(400);
    exit('Status laporan tidak valid.');
}

$categories = $pdo->query('SELECT id_kategori, nama_kategori FROM kategori ORDER BY nama_kategori')->fetchAll();
$where = [];
$params = [];
if ($from !== '') {
    $where[] = 'COALESCE(DATE(pg.tgl_kembali), DATE(p.tgl_pengajuan)) >= ?';
    $params[] = $from;
}
if ($to !== '') {
    $where[] = 'COALESCE(DATE(pg.tgl_kembali), DATE(p.tgl_pengajuan)) <= ?';
    $params[] = $to;
}
if ($status === 'belum_dikembalikan') {
    $where[] = 'p.status = "disetujui" AND pg.id_pengembalian IS NULL';
} elseif ($status === 'menunggu_pengembalian') {
    $where[] = 'p.status = "disetujui" AND pg.id_pengembalian IS NULL AND EXISTS (
        SELECT 1 FROM pengembalian_pengajuan prx
        WHERE prx.id_peminjaman = p.id_peminjaman AND prx.status = "menunggu"
    )';
} elseif ($status !== '') {
    $where[] = 'p.status = ?';
    $params[] = $status;
}
if ($categoryId > 0) {
    $where[] = 'a.id_kategori = ?';
    $params[] = $categoryId;
}

$filterSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
$loans = [];
$stock = [];
try {
    $loanStmt = $pdo->prepare(
        'SELECT p.id_peminjaman, p.jumlah, p.tgl_pengajuan, p.tgl_pinjam,
                p.tgl_kembali_rencana, p.status,
                u.nama_lengkap AS peminjam, a.kode_alat, a.nama_alat,
                k.nama_kategori, pg.tgl_kembali, pg.kondisi_kembali,
                au.kode_aset,
                (SELECT pr2.status
                 FROM pengembalian_pengajuan pr2
                 WHERE pr2.id_peminjaman = p.id_peminjaman
                 ORDER BY pr2.id_pengembalian_pengajuan DESC
                 LIMIT 1) AS status_pengembalian,
                CASE
                    WHEN pg.id_pengembalian IS NOT NULL
                        THEN GREATEST(DATEDIFF(pg.tgl_kembali, p.tgl_kembali_rencana), 0)
                    WHEN p.status = "disetujui"
                        THEN GREATEST(DATEDIFF(CURDATE(), p.tgl_kembali_rencana), 0)
                    ELSE 0
                END AS hari_terlambat,
                CASE
                    WHEN pg.id_pengembalian IS NOT NULL
                        THEN fn_hitung_denda(p.tgl_kembali_rencana, pg.tgl_kembali, p.jumlah)
                    WHEN p.status = "disetujui"
                        THEN fn_hitung_denda(p.tgl_kembali_rencana, CURDATE(), p.jumlah)
                    ELSE 0
                END AS denda
         FROM peminjaman p
         JOIN users u ON u.id_user = p.id_user
         JOIN alat a ON a.id_alat = p.id_alat
         JOIN kategori k ON k.id_kategori = a.id_kategori
         LEFT JOIN peminjaman_unit pu ON pu.id_peminjaman = p.id_peminjaman
         LEFT JOIN alat_unit au ON au.id_unit = pu.id_unit
         LEFT JOIN pengembalian pg ON pg.id_peminjaman = p.id_peminjaman'
        . $filterSql .
        ' ORDER BY COALESCE(pg.tgl_kembali, DATE(p.tgl_pengajuan)) DESC, p.id_peminjaman DESC'
    );
    $loanStmt->execute($params);
    $loans = $loanStmt->fetchAll();

    $stockSql = 'SELECT a.kode_alat, a.nama_alat, k.nama_kategori, a.stok, a.kondisi
                 FROM alat a
                 JOIN kategori k ON k.id_kategori = a.id_kategori';
    if ($categoryId > 0) {
        $stockSql .= ' WHERE a.id_kategori = ?';
    }
    $stockSql .= ' ORDER BY k.nama_kategori, a.nama_alat';
    $stockStmt = $pdo->prepare($stockSql);
    $stockStmt->execute($categoryId > 0 ? [$categoryId] : []);
    $stock = $stockStmt->fetchAll();
} catch (PDOException $e) {
    if (!isMissingDatabaseRoutine($e, 'fn_hitung_denda')) {
        throw $e;
    }
    $reportError = 'Function fn_hitung_denda belum terpasang. Impor db/install_fn_hitung_denda.sql ke db_peminjaman_alat untuk menampilkan denda dari database.';
}

$countByStatus = ['menunggu' => 0, 'disetujui' => 0, 'ditolak' => 0, 'dikembalikan' => 0];
$unreturnedCount = 0;
$fineTotal = 0.0;

foreach ($loans as &$loan) {
    $st = (string) $loan['status'];
    $countByStatus[$st] = ($countByStatus[$st] ?? 0) + 1;
    $isUnreturned = ($st === 'disetujui' && empty($loan['tgl_kembali']));
    $loan['is_belum_kembali'] = $isUnreturned;

    if ($isUnreturned) {
        $unreturnedCount++;
        $returnReqStatus = (string) ($loan['status_pengembalian'] ?? '');
        if ($returnReqStatus === 'menunggu') {
            $loan['status_text'] = 'Menunggu Persetujuan Kembali (Belum Dikembalikan)';
            $loan['badge_key']   = 'menunggu_pengembalian';
        } elseif ($returnReqStatus === 'ditolak') {
            $loan['status_text'] = 'Pengembalian Ditolak · Belum Dikembalikan';
            $loan['badge_key']   = 'pengembalian_ditolak';
        } else {
            $loan['status_text'] = 'Disetujui (Belum Dikembalikan)';
            $loan['badge_key']   = 'disetujui';
        }
    } else {
        $loan['status_text'] = ucfirst($st);
        $loan['badge_key']   = $st;
    }

    $fineTotal += (float) $loan['denda'];
}
unset($loan);

$categoryLabel = 'Semua kategori';
if ($categoryId > 0) {
    foreach ($categories as $cat) {
        if ((int) $cat['id_kategori'] === $categoryId) {
            $categoryLabel = (string) $cat['nama_kategori'];
            break;
        }
    }
}

$exportMeta = [
    'from'                => $from,
    'to'                  => $to,
    'status'              => $status,
    'status_label'        => $status !== '' ? $statusOptions[$status] : 'Semua status',
    'category_label'      => $categoryLabel,
    'count_menunggu'      => (int) $countByStatus['menunggu'],
    'count_belum_kembali' => $unreturnedCount,
    'count_dikembalikan'  => (int) $countByStatus['dikembalikan'],
    'fine_total'          => $fineTotal,
];

if ($reportError === null) {
    if ($export === 'pdf') {
        exportLaporanPdf($loans, $stock, $exportMeta);
    }
    if (in_array($export, ['xlsx', 'excel', 'csv'], true)) {
        exportLaporanExcel($loans, $stock, $exportMeta);
    }
}

$queryFilters = array_filter([
    'dari'     => $from,
    'sampai'   => $to,
    'status'   => $status,
    'kategori' => $categoryId > 0 ? (string) $categoryId : '',
], static fn(string $value): bool => $value !== '');

$pageTitle = 'Laporan Sirkulasi';
$pageSubtitle = 'Rekap peminjaman, pengembalian, status stok, dan denda';
$activeMenu = 'laporan';
require __DIR__ . '/partials/header.php';
if ($user['role'] === 'admin') {
    require __DIR__ . '/partials/sidebar.php';
} else {
    require __DIR__ . '/partials/portal_sidebar.php';
}
?>

<?php if ($reportError !== null): ?>
    <div class="mb-5 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900" role="alert"><?= e($reportError) ?></div>
<?php endif; ?>

<section class="no-print rounded-2xl border border-slate-200 bg-white p-5">
    <form method="GET" class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-5 items-end">
        <label class="text-xs font-semibold text-slate-600">Dari tanggal
            <input type="date" name="dari" value="<?= e($from) ?>" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
        </label>
        <label class="text-xs font-semibold text-slate-600">Sampai tanggal
            <input type="date" name="sampai" value="<?= e($to) ?>" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
        </label>
        <label class="text-xs font-semibold text-slate-600">Status transaksi
            <select name="status" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                <option value="">Semua status</option>
                <?php foreach ($statusOptions as $value => $label): ?>
                    <option value="<?= e($value) ?>" <?= $status === $value ? 'selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label class="text-xs font-semibold text-slate-600">Kategori alat
            <select name="kategori" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                <option value="0">Semua kategori</option>
                <?php foreach ($categories as $category): ?>
                    <option value="<?= (int) $category['id_kategori'] ?>" <?= $categoryId === (int) $category['id_kategori'] ? 'selected' : '' ?>><?= e($category['nama_kategori']) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <div class="flex flex-wrap gap-2">
            <button type="submit" class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700">Terapkan</button>
            <a href="<?= e(url('laporan.php')) ?>" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Reset</a>
        </div>
    </form>
</section>

<div class="no-print mt-4 flex flex-wrap items-center justify-between gap-3">
    <div class="text-xs text-slate-500">
        Filter aktif:
        <strong class="text-slate-700"><?= e($exportMeta['status_label']) ?></strong> ·
        <strong class="text-slate-700"><?= e($categoryLabel) ?></strong>
    </div>
    <div class="flex flex-wrap gap-2">
        <a href="<?= e(url('laporan.php?' . http_build_query($queryFilters + ['export' => 'xlsx']))) ?>" class="inline-flex items-center gap-2 rounded-lg border border-emerald-300 bg-emerald-50 px-4 py-2 text-sm font-semibold text-emerald-800 hover:bg-emerald-100 transition">
            <i data-lucide="file-spreadsheet" class="w-4 h-4"></i>
            <span>Unduh Excel (.xlsx)</span>
        </a>
        <a href="<?= e(url('laporan.php?' . http_build_query($queryFilters + ['export' => 'pdf']))) ?>" class="inline-flex items-center gap-2 rounded-lg bg-slate-800 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-900 transition">
            <i data-lucide="file-down" class="w-4 h-4"></i>
            <span>Unduh PDF (.pdf)</span>
        </a>
    </div>
</div>

<section class="mt-5 grid grid-cols-2 gap-3 lg:grid-cols-5">
    <article class="report-card rounded-xl border border-slate-200 bg-white p-4"><div class="text-xs text-slate-500">Jumlah transaksi</div><div class="mt-1 text-2xl font-extrabold"><?= count($loans) ?></div></article>
    <article class="report-card rounded-xl border border-slate-200 bg-white p-4"><div class="text-xs text-slate-500">Menunggu</div><div class="mt-1 text-2xl font-extrabold text-amber-700"><?= (int) $countByStatus['menunggu'] ?></div></article>
    <article class="report-card rounded-xl border border-slate-200 bg-white p-4"><div class="text-xs text-slate-500">Belum dikembalikan</div><div class="mt-1 text-2xl font-extrabold text-sky-700"><?= $unreturnedCount ?></div></article>
    <article class="report-card rounded-xl border border-slate-200 bg-white p-4"><div class="text-xs text-slate-500">Dikembalikan</div><div class="mt-1 text-2xl font-extrabold text-emerald-700"><?= (int) $countByStatus['dikembalikan'] ?></div></article>
    <article class="report-card rounded-xl border border-slate-200 bg-white p-4"><div class="text-xs text-slate-500">Total denda (hasil function DB)</div><div class="mt-1 text-xl font-extrabold text-rose-700"><?= e(formatRupiah($fineTotal)) ?></div></article>
</section>

<section class="report-table mt-5 overflow-hidden rounded-2xl border border-slate-200 bg-white">
    <div class="border-b border-slate-100 px-5 py-4 flex flex-wrap items-center justify-between gap-2">
        <h2 class="font-bold">Rekap Peminjaman dan Pengembalian</h2>
        <span class="text-xs text-slate-500"><?= count($loans) ?> transaksi</span>
    </div>
    <div class="overflow-x-auto">
        <table class="w-full text-left text-sm">
            <thead class="bg-slate-50 text-xs uppercase text-slate-500"><tr><th class="px-4 py-3">Kode</th><th class="px-4 py-3">Peminjam / Alat</th><th class="px-4 py-3">Kategori</th><th class="px-4 py-3 text-center">Jumlah</th><th class="px-4 py-3">Jadwal / Aktual</th><th class="px-4 py-3">Status</th><th class="px-4 py-3 text-right">Denda</th></tr></thead>
            <tbody class="divide-y divide-slate-100">
                <?php foreach ($loans as $loan): ?>
                    <?php
                    $kodeUnitLabel = $loan['kode_alat'] . (!empty($loan['kode_aset']) ? ' - ' . $loan['kode_aset'] : '');
                    ?>
                    <tr>
                        <td class="whitespace-nowrap px-4 py-3 font-mono-code text-xs"><?= e(kodeTransaksi((int) $loan['id_peminjaman'])) ?></td>
                        <td class="px-4 py-3">
                            <div class="font-semibold"><?= e($loan['peminjam']) ?></div>
                            <div>
                                <?= e($loan['nama_alat']) ?>
                                <span class="font-mono-code text-xs text-slate-500"><?= e($kodeUnitLabel) ?></span>
                            </div>
                        </td>
                        <td class="px-4 py-3"><?= e($loan['nama_kategori']) ?></td>
                        <td class="px-4 py-3 text-center font-semibold"><?= (int) $loan['jumlah'] ?></td>
                        <td class="whitespace-nowrap px-4 py-3 text-xs">
                            Pinjam: <?= e(formatTanggal($loan['tgl_pinjam'])) ?><br>
                            Rencana: <?= e(formatTanggal($loan['tgl_kembali_rencana'])) ?><br>
                            Aktual: <?= $loan['tgl_kembali'] ? e(formatTanggal($loan['tgl_kembali'])) : '<span class="font-semibold text-amber-700">Belum dikembalikan</span>' ?>
                        </td>
                        <td class="px-4 py-3 space-y-1">
                            <div><?= statusBadge((string) $loan['badge_key']) ?></div>
                            <?php if (!empty($loan['is_belum_kembali'])): ?>
                                <div class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[11px] font-semibold <?= (int) $loan['hari_terlambat'] > 0 ? 'bg-rose-50 text-rose-700 ring-1 ring-rose-600/20' : 'bg-amber-50 text-amber-800 ring-1 ring-amber-600/20' ?>">
                                    Belum Dikembalikan<?= (int) $loan['hari_terlambat'] > 0 ? ' · Telat ' . (int) $loan['hari_terlambat'] . ' hr' : '' ?>
                                </div>
                            <?php endif; ?>
                        </td>
                        <td class="px-4 py-3 text-right font-semibold <?= (float) $loan['denda'] > 0 ? 'text-rose-700' : 'text-slate-700' ?>"><?= e(formatRupiah($loan['denda'])) ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$loans): ?><tr><td colspan="7" class="px-4 py-8 text-center text-slate-400">Tidak ada transaksi yang sesuai filter.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="report-table mt-5 overflow-hidden rounded-2xl border border-slate-200 bg-white">
    <div class="border-b border-slate-100 px-5 py-4"><h2 class="font-bold">Status Stok dan Kondisi Alat</h2></div>
    <div class="overflow-x-auto">
        <table class="w-full text-left text-sm">
            <thead class="bg-slate-50 text-xs uppercase text-slate-500"><tr><th class="px-4 py-3">Kode</th><th class="px-4 py-3">Alat</th><th class="px-4 py-3">Kategori</th><th class="px-4 py-3 text-center">Stok tersedia</th><th class="px-4 py-3">Kondisi</th><th class="px-4 py-3">Status</th></tr></thead>
            <tbody class="divide-y divide-slate-100">
                <?php foreach ($stock as $item): ?>
                    <tr><td class="px-4 py-3 font-mono-code text-xs"><?= e($item['kode_alat']) ?></td><td class="px-4 py-3 font-semibold"><?= e($item['nama_alat']) ?></td><td class="px-4 py-3"><?= e($item['nama_kategori']) ?></td><td class="px-4 py-3 text-center"><?= (int) $item['stok'] ?></td><td class="px-4 py-3"><?= e($item['kondisi']) ?></td><td class="px-4 py-3"><?= (int) $item['stok'] > 0 ? 'Tersedia' : 'Habis' ?></td></tr>
                <?php endforeach; ?>
                <?php if (!$stock): ?><tr><td colspan="6" class="px-4 py-8 text-center text-slate-400">Data alat tidak tersedia.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</section>
<?php require __DIR__ . '/partials/footer.php'; ?>
