<?php
/**
 * Komponen Tabel Monitoring & Eksekusi Peminjaman (Admin & Petugas)
 * Membutuhkan $daftarPeminjaman (array)
 */

declare(strict_types=1);
?>
<div class="rounded-2xl bg-white border border-slate-200/80 shadow-xs overflow-hidden">
    <div class="px-5 py-4 border-b border-slate-100 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="text-sm font-bold text-slate-900">Daftar Transaksi & Laporan Peminjaman</h2>
            <p class="text-xs text-slate-500">Data dari <code class="font-mono-code">v_laporan_peminjaman</code> · Persetujuan mengurangi stok, pengembalian menambah stok & menghitung denda</p>
        </div>

        <div class="flex flex-wrap items-center gap-2.5">
            <div class="relative min-w-[220px]">
                <i data-lucide="search" class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2"></i>
                <input type="text" id="searchPinjam" placeholder="Cari peminjam, alat, kode..." class="w-full rounded-xl border border-slate-200 bg-slate-50 pl-9 pr-3.5 py-2 text-xs focus:bg-white focus:border-indigo-500 outline-none">
            </div>
            <select id="filterStatusPinjam" class="rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-xs font-medium text-slate-700 outline-none focus:border-indigo-500">
                <option value="">Semua Status</option>
                <option value="menunggu">Menunggu</option>
                <option value="disetujui">Disetujui</option>
                <option value="ditolak">Ditolak</option>
                <option value="dikembalikan">Dikembalikan</option>
            </select>
        </div>
    </div>

    <div class="overflow-x-auto">
        <table class="w-full text-sm text-left">
            <thead class="bg-slate-50 text-xs uppercase text-slate-500 border-b border-slate-100">
                <tr>
                    <th class="px-4 py-3 font-semibold">Transaksi</th>
                    <th class="px-4 py-3 font-semibold">Peminjam</th>
                    <th class="px-4 py-3 font-semibold">Alat & Barcode</th>
                    <th class="px-4 py-3 font-semibold text-center">Jml</th>
                    <th class="px-4 py-3 font-semibold">Jadwal Pinjam</th>
                    <th class="px-4 py-3 font-semibold">Status & Denda</th>
                    <th class="px-4 py-3 font-semibold text-right">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                <?php if (empty($daftarPeminjaman)): ?>
                    <tr>
                        <td colspan="7" class="px-5 py-10 text-center text-slate-400">Belum ada data transaksi peminjaman.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($daftarPeminjaman as $row): ?>
                        <?php
                        $kodeTrx = kodeTransaksi((int) $row['id_peminjaman']);
                        $barcode = $row['barcode'] ?: $row['kode_alat'];
                        $kodeAset = $row['kode_aset'] ?? '';
                        ?>
                        <tr
                            class="pinjam-row hover:bg-slate-50/80 transition"
                            data-status="<?= e($row['status']) ?>"
                            data-search="<?= e(strtolower($kodeTrx . ' ' . $row['peminjam'] . ' ' . $row['peminjam_username'] . ' ' . $row['nama_alat'] . ' ' . $row['kode_alat'] . ' ' . $barcode . ' ' . $kodeAset)) ?>"
                        >
                            <td class="px-4 py-3.5 whitespace-nowrap">
                                <div class="font-mono-code text-xs font-bold text-slate-900"><?= e($kodeTrx) ?></div>
                                <?php if (!empty($row['id_pengajuan'])): ?>
                                    <div class="font-mono-code text-[10px] text-indigo-600">APJ-<?= e(str_pad((string) $row['id_pengajuan'], 5, '0', STR_PAD_LEFT)) ?></div>
                                <?php endif; ?>
                                <div class="text-[11px] text-slate-400"><?= e(formatTanggal($row['tgl_pengajuan'], true)) ?></div>
                            </td>
                            <td class="px-4 py-3.5">
                                <div class="font-semibold text-slate-900"><?= e($row['peminjam']) ?></div>
                                <div class="font-mono-code text-[11px] text-slate-500">@<?= e($row['peminjam_username']) ?></div>
                            </td>
                            <td class="px-4 py-3.5">
                                <div class="font-semibold text-slate-900"><?= e($row['nama_alat']) ?></div>
                                <div class="text-[11px] text-slate-500 flex flex-wrap items-center gap-1.5">
                                    <?php if ($kodeAset !== ''): ?>
                                        <span class="rounded bg-indigo-600 px-1.5 py-0.5 font-mono-code text-[10px] font-bold text-white"><?= e($kodeAset) ?></span>
                                    <?php endif; ?>
                                    <span><?= e($row['nama_kategori']) ?></span>
                                    <span>·</span>
                                    <span class="font-mono-code text-indigo-700"><?= e($barcode) ?></span>
                                </div>
                            </td>
                            <td class="px-4 py-3.5 text-center font-bold text-slate-800"><?= (int) $row['jumlah'] ?></td>
                            <td class="px-4 py-3.5 text-xs">
                                <div class="text-slate-700">Pinjam: <strong><?= e(formatTanggal($row['tgl_pinjam'])) ?></strong></div>
                                <div class="text-slate-500">Rencana: <strong><?= e(formatTanggal($row['tgl_kembali_rencana'])) ?></strong></div>
                                <?php if (!empty($row['tgl_kembali'])): ?>
                                    <div class="text-emerald-700">Kembali: <strong><?= e(formatTanggal($row['tgl_kembali'])) ?></strong></div>
                                <?php endif; ?>
                            </td>
                            <td class="px-4 py-3.5">
                                <div><?= statusBadge($row['status']) ?></div>

                                <?php if ($row['status'] === 'disetujui' && (int) $row['telat_berjalan'] > 0): ?>
                                    <div class="mt-1 text-[11px] font-semibold text-rose-600">
                                        Telat <?= (int) $row['telat_berjalan'] ?> hr · Est. <?= e(formatRupiah($row['denda_berjalan'])) ?>
                                    </div>
                                <?php elseif ($row['status'] === 'dikembalikan'): ?>
                                    <div class="mt-1 text-[11px] <?= (float) $row['denda'] > 0 ? 'font-semibold text-rose-600' : 'text-emerald-600' ?>">
                                        Denda: <?= e(formatRupiah($row['denda'])) ?>
                                        <?php if ((int) ($row['hari_terlambat'] ?? 0) > 0): ?>
                                            (<?= (int) $row['hari_terlambat'] ?> hr)
                                        <?php endif; ?>
                                    </div>
                                <?php elseif ($row['status'] === 'ditolak' && !empty($row['catatan'])): ?>
                                    <div class="mt-1 text-[11px] text-rose-600 max-w-[200px] truncate" title="<?= e($row['catatan']) ?>">
                                        Alasan: <?= e($row['catatan']) ?>
                                    </div>
                                <?php endif; ?>

                                <?php if (!empty($row['nama_petugas'])): ?>
                                    <div class="mt-0.5 text-[11px] text-slate-400">Petugas: <?= e($row['nama_petugas']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="px-4 py-3.5 text-right whitespace-nowrap">
                                <div class="inline-flex items-center justify-end gap-1.5">
                                    <?php if ($row['status'] === 'menunggu'): ?>
                                        <button
                                            type="button"
                                            onclick='openApproveModal(<?= json_encode([
                                                'id_peminjaman' => (int) $row['id_peminjaman'],
                                                'kode_trx'      => $kodeTrx,
                                                'peminjam'      => $row['peminjam'],
                                                'nama_alat'     => $row['nama_alat'],
                                                'jumlah'        => (int) $row['jumlah'],
                                            ], JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'
                                            class="inline-flex items-center gap-1 rounded-lg bg-emerald-600 hover:bg-emerald-700 px-2.5 py-1.5 text-xs font-semibold text-white transition"
                                        >
                                            <i data-lucide="check" class="w-3.5 h-3.5"></i>
                                            Setujui
                                        </button>
                                        <button
                                            type="button"
                                            onclick='openRejectModal(<?= (int) $row['id_peminjaman'] ?>, <?= json_encode($kodeTrx . " · " . $row['peminjam'] . " (" . $row['nama_alat'] . ")") ?>)'
                                            class="inline-flex items-center gap-1 rounded-lg border border-rose-200 bg-rose-50 hover:bg-rose-100 px-2.5 py-1.5 text-xs font-semibold text-rose-700 transition"
                                        >
                                            <i data-lucide="x" class="w-3.5 h-3.5"></i>
                                            Tolak
                                        </button>
                                    <?php elseif ($row['status'] === 'disetujui'): ?>
                                        <button
                                            type="button"
                                            onclick='openReturnModal(<?= json_encode([
                                                'id_peminjaman' => (int) $row['id_peminjaman'],
                                                'kode_trx'      => $kodeTrx,
                                                'peminjam'      => $row['peminjam'],
                                                'nama_alat'     => $row['nama_alat'],
                                                'jumlah'        => (int) $row['jumlah'],
                                                'tgl_rencana'   => formatTanggal($row['tgl_kembali_rencana']),
                                            ], JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'
                                            class="inline-flex items-center gap-1 rounded-lg bg-sky-600 hover:bg-sky-700 px-2.5 py-1.5 text-xs font-semibold text-white transition"
                                        >
                                            <i data-lucide="rotate-ccw" class="w-3.5 h-3.5"></i>
                                            Kembalikan
                                        </button>
                                    <?php endif; ?>

                                    <a
                                        href="<?= e(url('struk.php?id=' . (int) $row['id_peminjaman'])) ?>"
                                        class="inline-flex items-center gap-1 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 px-2.5 py-1.5 text-xs font-semibold text-slate-700 transition"
                                        title="Cetak Struk Transaksi"
                                    >
                                        <i data-lucide="printer" class="w-3.5 h-3.5"></i>
                                        Struk
                                    </a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                <tr data-empty-filter class="hidden">
                    <td colspan="7" class="px-5 py-8 text-center text-sm text-slate-400">Tidak ada transaksi yang sesuai filter.</td>
                </tr>
            </tbody>
        </table>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const statusFilter = document.getElementById('filterStatusPinjam');
    const applyFilter = window.RplInv.bindTableFilter('#searchPinjam', '.pinjam-row', (row) => {
        const selected = statusFilter.value;
        return !selected || row.dataset.status === selected;
    });
    statusFilter?.addEventListener('change', () => applyFilter && applyFilter());
});
</script>
