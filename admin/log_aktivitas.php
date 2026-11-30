<?php
/**
 * Riwayat Log Aktivitas Sistem (Admin Only)
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$user = requireRole('admin');
$pdo  = getDB();

// Filter query server-side + instant search client-side
$filterAktivitas = trim((string) ($_GET['aktivitas'] ?? ''));
$filterTanggal   = trim((string) ($_GET['tanggal'] ?? ''));

$where  = [];
$params = [];

if ($filterAktivitas !== '') {
    $where[]  = 'l.aktivitas = ?';
    $params[] = $filterAktivitas;
}
if ($filterTanggal !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $filterTanggal)) {
    $where[]  = 'DATE(l.waktu) = ?';
    $params[] = $filterTanggal;
}

$sql = 'SELECT l.id_log, l.id_user, l.aktivitas, l.keterangan, l.waktu,
               u.nama_lengkap, u.username, u.role
        FROM log_aktivitas l
        LEFT JOIN users u ON l.id_user = u.id_user';
if (!empty($where)) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' ORDER BY l.waktu DESC, l.id_log DESC LIMIT 300';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$logs = $stmt->fetchAll();

$jenisAktivitas = $pdo->query(
    'SELECT DISTINCT aktivitas FROM log_aktivitas ORDER BY aktivitas ASC'
)->fetchAll(PDO::FETCH_COLUMN);

$pageTitle    = 'Log Aktivitas Sistem';
$pageSubtitle = 'Jejak audit lengkap dari trigger database (trg_peminjaman_ai_log, trg_peminjaman_au_log) & aktivitas pengguna';
$activeMenu   = 'log';

require __DIR__ . '/../partials/header.php';
require __DIR__ . '/../partials/sidebar.php';
?>

<!-- Filter Server & Pencarian Instan -->
<div class="rounded-2xl bg-white border border-slate-200/80 p-4 mb-6 shadow-xs">
    <form method="GET" class="flex flex-wrap items-end gap-3">
        <div class="flex-1 min-w-[220px]">
            <label class="block text-xs font-semibold text-slate-600 mb-1">Pencarian Instan</label>
            <div class="relative">
                <i data-lucide="search" class="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2"></i>
                <input type="text" id="searchLog" placeholder="Cari keterangan, nama user, aktivitas..." class="w-full rounded-xl border border-slate-200 bg-slate-50 pl-10 pr-4 py-2 text-sm focus:bg-white focus:border-indigo-500 outline-none">
            </div>
        </div>

        <div class="min-w-[200px]">
            <label class="block text-xs font-semibold text-slate-600 mb-1">Jenis Aktivitas</label>
            <select name="aktivitas" class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-sm focus:bg-white focus:border-indigo-500 outline-none">
                <option value="">Semua Aktivitas</option>
                <?php foreach ($jenisAktivitas as $ja): ?>
                    <option value="<?= e($ja) ?>" <?= $filterAktivitas === $ja ? 'selected' : '' ?>><?= e($ja) ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div>
            <label class="block text-xs font-semibold text-slate-600 mb-1">Tanggal</label>
            <input type="date" name="tanggal" value="<?= e($filterTanggal) ?>" class="rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-sm focus:bg-white focus:border-indigo-500 outline-none">
        </div>

        <div class="flex gap-2">
            <button type="submit" class="rounded-xl bg-indigo-600 hover:bg-indigo-700 px-4 py-2 text-sm font-semibold text-white transition">Terapkan</button>
            <?php if ($filterAktivitas !== '' || $filterTanggal !== ''): ?>
                <a href="<?= e(url('admin/log_aktivitas.php')) ?>" class="rounded-xl border border-slate-200 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Reset</a>
            <?php endif; ?>
        </div>
    </form>
</div>

<div class="rounded-2xl bg-white border border-slate-200/80 shadow-xs overflow-hidden">
    <div class="px-5 py-3.5 border-b border-slate-100 flex items-center justify-between text-xs text-slate-500">
        <span>Menampilkan <strong><?= count($logs) ?></strong> entri log terbaru</span>
        <span>Urutan: Terbaru &rarr; Terlama</span>
    </div>
    <div class="overflow-x-auto">
        <table class="w-full text-sm text-left">
            <thead class="bg-slate-50 text-xs uppercase text-slate-500 border-b border-slate-100">
                <tr>
                    <th class="px-5 py-3 font-semibold">Waktu</th>
                    <th class="px-5 py-3 font-semibold">Pengguna</th>
                    <th class="px-5 py-3 font-semibold">Aktivitas</th>
                    <th class="px-5 py-3 font-semibold">Keterangan</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                <?php if (empty($logs)): ?>
                    <tr>
                        <td colspan="4" class="px-5 py-10 text-center text-slate-400">Tidak ada log aktivitas yang tercatat.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($logs as $log): ?>
                        <?php
                        $akt = strtoupper((string) $log['aktivitas']);
                        $badgeCls = match (true) {
                            str_contains($akt, 'DISETUJUI')    => 'bg-sky-50 text-sky-700 ring-sky-600/20',
                            str_contains($akt, 'DIKEMBALIKAN') => 'bg-emerald-50 text-emerald-700 ring-emerald-600/20',
                            str_contains($akt, 'DITOLAK'),
                            str_contains($akt, 'HAPUS')        => 'bg-rose-50 text-rose-700 ring-rose-600/20',
                            str_contains($akt, 'PENGAJUAN')    => 'bg-amber-50 text-amber-700 ring-amber-600/20',
                            default                            => 'bg-indigo-50 text-indigo-700 ring-indigo-600/20',
                        };
                        ?>
                        <tr
                            class="log-row hover:bg-slate-50/80 transition"
                            data-search="<?= e(strtolower($log['aktivitas'] . ' ' . ($log['keterangan'] ?? '') . ' ' . ($log['nama_lengkap'] ?? '') . ' ' . ($log['username'] ?? ''))) ?>"
                        >
                            <td class="px-5 py-3.5 whitespace-nowrap">
                                <div class="font-medium text-slate-800 text-xs"><?= e(formatTanggal($log['waktu'], true)) ?></div>
                                <div class="font-mono-code text-[11px] text-slate-400">ID #<?= (int) $log['id_log'] ?></div>
                            </td>
                            <td class="px-5 py-3.5 whitespace-nowrap">
                                <div class="font-semibold text-slate-900"><?= e($log['nama_lengkap'] ?? 'Sistem') ?></div>
                                <?php if (!empty($log['username'])): ?>
                                    <div class="text-[11px] text-slate-500 flex items-center gap-1.5">
                                        <span class="font-mono-code">@<?= e($log['username']) ?></span>
                                        <?= roleBadge($log['role']) ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td class="px-5 py-3.5 whitespace-nowrap">
                                <span class="inline-flex items-center rounded-full px-2.5 py-1 text-xs font-bold ring-1 ring-inset <?= $badgeCls ?>">
                                    <?= e($log['aktivitas']) ?>
                                </span>
                            </td>
                            <td class="px-5 py-3.5 text-slate-700 text-xs leading-relaxed">
                                <?= e($log['keterangan']) ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                <tr data-empty-filter class="hidden">
                    <td colspan="4" class="px-5 py-8 text-center text-sm text-slate-400">Tidak ada log yang cocok dengan pencarian.</td>
                </tr>
            </tbody>
        </table>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    window.RplInv.bindTableFilter('#searchLog', '.log-row');
});
</script>

<?php require __DIR__ . '/../partials/footer.php'; ?>
