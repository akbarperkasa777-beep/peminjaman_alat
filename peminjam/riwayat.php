<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/transaksi_service.php';

$user = requireRole('peminjam');
$pdo = getDB();

if (isPost()) {
    if (!verifyCsrf()) {
        setFlash('error', 'Token CSRF tidak valid.');
        redirect('peminjam/riwayat.php');
    }
    if ((string) ($_POST['action'] ?? '') !== 'kembalikan') {
        http_response_code(400);
        exit('Aksi pengembalian tidak valid.');
    }

    try {
        $idPeminjaman = (int) ($_POST['id_peminjaman'] ?? 0);
        $tglKembali = trim((string) ($_POST['tgl_kembali'] ?? ''));
        $kondisi = (string) ($_POST['kondisi_kembali'] ?? 'baik');
        $result = prosesPengembalianMandiri($pdo, $idPeminjaman, (int) $user['id_user'], $tglKembali, $kondisi);
        $message = 'Pengajuan pengembalian ' . kodeTransaksi($idPeminjaman) . ' berhasil dikirim dan menunggu pemeriksaan petugas.';
        $message .= $result['hari_terlambat'] > 0
            ? ' Estimasi denda database: ' . formatRupiah($result['denda']) . '.'
            : ' Estimasi denda: Rp 0.';
        setFlash('success', $message);
    } catch (PDOException $e) {
        setFlash('error', extractSqlErrorMessage($e));
    } catch (RuntimeException $e) {
        setFlash('error', $e->getMessage());
    }

    redirect('peminjam/riwayat.php');
}

$daftarPeminjaman = fetchDaftarPeminjaman($pdo, (int) $user['id_user']);
$pageTitle = 'Riwayat Peminjaman Saya';
$pageSubtitle = 'Status pengajuan dan transaksi milik akun Anda';
$activeMenu = 'riwayat';

require __DIR__ . '/../partials/header.php';
require __DIR__ . '/../partials/portal_sidebar.php';
?>
<section class="rounded-2xl bg-white border border-slate-200/80 overflow-hidden">
    <div class="px-5 py-4 border-b border-slate-100">
        <h2 class="font-bold text-slate-900">Pengajuan dan Transaksi Saya</h2>
        <p class="text-xs text-slate-500">Hanya transaksi yang diajukan oleh akun ini yang ditampilkan.</p>
    </div>
    <div class="overflow-x-auto">
        <table class="w-full text-sm text-left">
            <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                <tr><th class="px-5 py-3">Kode transaksi</th><th class="px-5 py-3">Alat</th><th class="px-5 py-3 text-center">Jumlah</th><th class="px-5 py-3">Jadwal</th><th class="px-5 py-3">Status</th><th class="px-5 py-3">Denda</th><th class="px-5 py-3">Aksi</th></tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                <?php foreach ($daftarPeminjaman as $row): ?>
                    <tr>
                        <td class="px-5 py-3">
                            <div class="font-mono-code text-xs font-bold"><?= e(kodeTransaksi((int) $row['id_peminjaman'])) ?></div>
                            <?php if (!empty($row['id_pengajuan'])): ?>
                                <div class="font-mono-code text-[10px] text-indigo-600">APJ-<?= e(str_pad((string) $row['id_pengajuan'], 5, '0', STR_PAD_LEFT)) ?></div>
                            <?php endif; ?>
                            <div class="text-[11px] text-slate-400"><?= e(formatTanggal($row['tgl_pengajuan'], true)) ?></div>
                        </td>
                        <td class="px-5 py-3">
                            <div class="font-semibold"><?= e($row['nama_alat']) ?></div>
                            <div class="text-xs text-slate-500"><?= e($row['kode_alat']) ?></div>
                        </td>
                        <td class="px-5 py-3 text-center"><?= (int) $row['jumlah'] ?></td>
                        <td class="px-5 py-3 text-xs">Pinjam <?= e(formatTanggal($row['tgl_pinjam'])) ?><br>Rencana kembali <?= e(formatTanggal($row['tgl_kembali_rencana'])) ?></td>
                        <td class="px-5 py-3">
                            <?php if ($row['status_pengembalian'] === 'menunggu'): ?>
                                <?= statusBadge('menunggu_pengembalian') ?>
                                <div class="mt-1 text-xs text-slate-500">Tanggal kembali diajukan: <?= e(formatTanggal($row['tgl_kembali_pengajuan'])) ?> · <?= e(ucfirst($row['kondisi_kembali_pengajuan'])) ?></div>
                            <?php elseif ($row['status_pengembalian'] === 'ditolak' && $row['status'] === 'disetujui'): ?>
                                <?= statusBadge('pengembalian_ditolak') ?>
                                <div class="mt-1 text-xs text-rose-600"><?= e($row['alasan_penolakan_pengembalian'] ?: 'Silakan hubungi petugas untuk keterangan.') ?></div>
                            <?php else: ?>
                                <?= statusBadge($row['status']) ?>
                            <?php endif; ?>
                            <?php if ($row['status'] === 'ditolak' && !empty($row['catatan'])): ?>
                                <div class="mt-1 text-xs text-rose-600"><?= e($row['catatan']) ?></div>
                            <?php endif; ?>
                            <?php if ($row['status_pengembalian'] === 'menunggu'): ?>
                                <div class="mt-1 text-xs text-amber-700">Estimasi denda: <?= e(formatRupiah($row['denda_pengajuan'])) ?></div>
                            <?php endif; ?>
                        </td>
                        <td class="px-5 py-3 text-sm"><?= e(formatRupiah($row['status_pengembalian'] === 'menunggu' ? $row['denda_pengajuan'] : ($row['status'] === 'dikembalikan' ? $row['denda'] : $row['denda_berjalan']))) ?></td>
                        <td class="px-5 py-3">
                            <?php if ($row['status'] === 'disetujui' && $row['status_pengembalian'] !== 'menunggu'): ?>
                                <form method="POST" class="min-w-52 space-y-2" onsubmit="return confirm('Konfirmasi pengembalian alat ini?');">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="id_peminjaman" value="<?= (int) $row['id_peminjaman'] ?>">
                                    <input type="hidden" name="action" value="kembalikan">
                                    <input type="date" id="return-date-<?= (int) $row['id_peminjaman'] ?>" name="tgl_kembali" aria-label="Tanggal kembali aktual" value="<?= e(date('Y-m-d')) ?>" max="<?= e(date('Y-m-d')) ?>" required class="w-full rounded-lg border border-slate-300 px-2 py-1.5 text-xs">
                                    <select name="kondisi_kembali" aria-label="Kondisi alat saat dikembalikan" class="w-full rounded-lg border border-slate-300 px-2 py-1.5 text-xs">
                                        <option value="baik">Kondisi baik</option>
                                        <option value="rusak ringan">Rusak ringan</option>
                                        <option value="rusak berat">Rusak berat</option>
                                    </select>
                                    <button type="submit" class="w-full rounded-lg bg-emerald-600 px-2.5 py-1.5 text-xs font-semibold text-white hover:bg-emerald-700">Kembalikan</button>
                                </form>
                            <?php else: ?>
                                <span class="text-xs text-slate-400">—</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$daftarPeminjaman): ?>
                    <tr><td colspan="7" class="px-5 py-10 text-center text-slate-400">Belum ada pengajuan peminjaman.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>
<?php require __DIR__ . '/../partials/footer.php'; ?>
