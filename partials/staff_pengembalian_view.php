<?php
/**
 * Komponen Halaman Pengembalian & Laporan Denda (Admin & Petugas)
 * Membutuhkan $pinjamanAktif (array) dan $riwayatKembali (array)
 */

declare(strict_types=1);

$totalDenda = array_reduce($riwayatKembali, fn(float $carry, array $r) => $carry + (float) $r['denda'], 0.0);
$totalTelat = count(array_filter($riwayatKembali, fn(array $r) => (int) $r['hari_terlambat'] > 0));
?>

<!-- Ringkasan Singkat -->
<div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4 mb-6">
    <div class="rounded-2xl bg-white border border-amber-200 p-4">
        <div class="text-xs font-semibold uppercase text-amber-700">Pengembalian Mandiri Menunggu</div>
        <div class="mt-1 text-2xl font-extrabold text-slate-900"><?= count($pengajuanKembali) ?> <span class="text-xs font-medium text-slate-500">pengajuan</span></div>
    </div>
    <div class="rounded-2xl bg-white border border-slate-200/80 p-4">
        <div class="text-xs font-semibold uppercase text-sky-600">Menunggu Dikembalikan</div>
        <div class="mt-1 text-2xl font-extrabold text-slate-900"><?= count($pinjamanAktif) ?> <span class="text-xs font-medium text-slate-500">transaksi</span></div>
    </div>
    <div class="rounded-2xl bg-white border border-slate-200/80 p-4">
        <div class="text-xs font-semibold uppercase text-emerald-600">Total Pengembalian Selesai</div>
        <div class="mt-1 text-2xl font-extrabold text-slate-900"><?= count($riwayatKembali) ?> <span class="text-xs font-medium text-slate-500">(<?= $totalTelat ?> terlambat)</span></div>
    </div>
    <div class="rounded-2xl bg-white border border-slate-200/80 p-4">
        <div class="text-xs font-semibold uppercase text-rose-600">Total Denda Terkumpul</div>
        <div class="mt-1 text-2xl font-extrabold text-rose-700"><?= e(formatRupiah($totalDenda)) ?></div>
    </div>
</div>

<!-- Bagian 1: Pinjaman Sedang Berjalan (Siap Dikembalikan) -->
<div class="rounded-2xl bg-white border border-slate-200/80 shadow-xs overflow-hidden mb-6">
    <div class="px-5 py-4 border-b border-slate-100 flex flex-wrap items-center justify-between gap-3 bg-sky-50/40">
        <div>
            <h2 class="text-sm font-bold text-slate-900">Alat Sedang Dipinjam (Siap Proses Kembali)</h2>
            <p class="text-xs text-slate-500">Pengembalian petugas memperbarui stok melalui <code class="font-mono-code">trg_pengembalian_ai</code>; pengembalian mandiri menunggu persetujuan di bawah.</p>
        </div>
        <div class="relative min-w-[240px]">
            <i data-lucide="scan-line" class="w-4 h-4 text-sky-600 absolute left-3 top-1/2 -translate-y-1/2"></i>
            <input type="text" id="quickReturnScanInput" placeholder="Scan QR unit (MTR-0001) / TRX untuk kembali..." class="w-full rounded-xl border border-sky-200 bg-white pl-9 pr-3.5 py-2 text-xs font-mono-code focus:border-sky-500 outline-none">
        </div>
    </div>

    <div class="overflow-x-auto">
        <table class="w-full text-sm text-left">
            <thead class="bg-slate-50 text-xs uppercase text-slate-500 border-b border-slate-100">
                <tr>
                    <th class="px-4 py-3 font-semibold">Kode</th>
                    <th class="px-4 py-3 font-semibold">Peminjam</th>
                    <th class="px-4 py-3 font-semibold">Alat & Barcode</th>
                    <th class="px-4 py-3 font-semibold text-center">Jumlah</th>
                    <th class="px-4 py-3 font-semibold">Batas Rencana Kembali</th>
                    <th class="px-4 py-3 font-semibold">Estimasi Denda (Hari Ini)</th>
                    <th class="px-4 py-3 font-semibold text-right">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                <?php if (empty($pinjamanAktif)): ?>
                    <tr>
                        <td colspan="7" class="px-5 py-8 text-center text-slate-400">Tidak ada peminjaman aktif yang menunggu pengembalian.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($pinjamanAktif as $ak): ?>
                        <?php $kodeTrx = kodeTransaksi((int) $ak['id_peminjaman']); ?>
                        <tr class="hover:bg-slate-50/80 transition">
                            <td class="px-4 py-3.5 font-mono-code text-xs font-bold text-slate-900"><?= e($kodeTrx) ?></td>
                            <td class="px-4 py-3.5">
                                <div class="font-semibold text-slate-900"><?= e($ak['peminjam']) ?></div>
                                <div class="font-mono-code text-[11px] text-slate-500">@<?= e($ak['peminjam_username']) ?></div>
                            </td>
                            <td class="px-4 py-3.5">
                                <div class="font-semibold text-slate-900"><?= e($ak['nama_alat']) ?></div>
                                <div class="text-[11px] flex flex-wrap items-center gap-1.5">
                                    <?php if (!empty($ak['kode_aset'])): ?>
                                        <span class="rounded bg-indigo-600 px-1.5 py-0.5 font-mono-code text-[10px] font-bold text-white"><?= e($ak['kode_aset']) ?></span>
                                    <?php endif; ?>
                                    <span class="font-mono-code text-indigo-700"><?= e($ak['barcode'] ?: $ak['kode_alat']) ?></span>
                                </div>
                            </td>
                            <td class="px-4 py-3.5 text-center font-bold"><?= (int) $ak['jumlah'] ?></td>
                            <td class="px-4 py-3.5 text-xs">
                                <div class="font-semibold text-slate-800"><?= e(formatTanggal($ak['tgl_kembali_rencana'])) ?></div>
                                <div class="text-slate-400">Dipinjam <?= e(formatTanggal($ak['tgl_pinjam'])) ?></div>
                            </td>
                            <td class="px-4 py-3.5">
                                <?php if ((int) $ak['telat_berjalan'] > 0): ?>
                                    <span class="inline-flex items-center rounded-full bg-rose-50 px-2.5 py-1 text-xs font-bold text-rose-700 ring-1 ring-rose-600/20">
                                        Telat <?= (int) $ak['telat_berjalan'] ?> hr · <?= e(formatRupiah($ak['denda_berjalan'])) ?>
                                    </span>
                                <?php else: ?>
                                    <span class="inline-flex items-center rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-semibold text-emerald-700 ring-1 ring-emerald-600/20">
                                        Belum terlambat (Rp 0)
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td class="px-4 py-3.5 text-right whitespace-nowrap">
                                <div class="inline-flex items-center gap-1.5">
                                    <button
                                        type="button"
                                        data-return-trigger
                                        data-match="<?= e(strtolower($kodeTrx . '|' . ($ak['kode_aset'] ?? '') . '|' . ($ak['barcode'] ?: $ak['kode_alat']) . '|' . $ak['kode_alat'])) ?>"
                                        onclick='openReturnModal(<?= json_encode([
                                            'id_peminjaman' => (int) $ak['id_peminjaman'],
                                            'kode_trx'      => $kodeTrx,
                                            'peminjam'      => $ak['peminjam'],
                                            'nama_alat'     => $ak['nama_alat'],
                                            'jumlah'        => (int) $ak['jumlah'],
                                            'tgl_rencana'   => formatTanggal($ak['tgl_kembali_rencana']),
                                        ], JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'
                                        class="inline-flex items-center gap-1 rounded-lg bg-emerald-600 hover:bg-emerald-700 px-3 py-1.5 text-xs font-semibold text-white transition"
                                    >
                                        <i data-lucide="rotate-ccw" class="w-3.5 h-3.5"></i>
                                        Proses Kembali
                                    </button>
                                    <a href="<?= e(url('struk.php?id=' . (int) $ak['id_peminjaman'])) ?>" class="inline-flex items-center gap-1 rounded-lg border border-slate-200 px-2.5 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50">
                                        <i data-lucide="printer" class="w-3.5 h-3.5"></i>
                                    </a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Antrean pengembalian yang diajukan peminjam -->
<div class="rounded-2xl bg-white border border-amber-200 shadow-xs overflow-hidden mb-6">
    <div class="px-5 py-4 border-b border-amber-100 bg-amber-50/60">
        <h2 class="text-sm font-bold text-slate-900">Pengajuan Pengembalian Mandiri</h2>
        <p class="mt-1 text-xs text-slate-600">Periksa tanggal, kondisi barang, dan estimasi denda sebelum menyetujui. Stok baru berubah setelah disetujui.</p>
    </div>
    <div class="overflow-x-auto">
        <table class="w-full text-sm text-left">
            <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                <tr>
                    <th class="px-4 py-3">Transaksi / Peminjam</th>
                    <th class="px-4 py-3">Alat</th>
                    <th class="px-4 py-3">Tanggal Kembali</th>
                    <th class="px-4 py-3">Kondisi</th>
                    <th class="px-4 py-3">Estimasi Denda</th>
                    <th class="px-4 py-3 text-right">Tindakan</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                <?php if (!$pengajuanKembali): ?>
                    <tr><td colspan="6" class="px-5 py-8 text-center text-slate-400">Tidak ada pengajuan pengembalian mandiri yang menunggu.</td></tr>
                <?php else: ?>
                    <?php foreach ($pengajuanKembali as $request): ?>
                        <tr>
                            <td class="px-4 py-3">
                                <div class="font-mono-code text-xs font-bold"><?= e(kodeTransaksi((int) $request['id_peminjaman'])) ?></div>
                                <div class="text-xs text-slate-600"><?= e($request['peminjam']) ?> (@<?= e($request['peminjam_username']) ?>)</div>
                            </td>
                            <td class="px-4 py-3">
                                <div class="font-semibold"><?= e($request['nama_alat']) ?> × <?= (int) $request['jumlah'] ?></div>
                                <div class="text-xs text-slate-500"><?= e($request['barcode'] ?: $request['kode_alat']) ?></div>
                            </td>
                            <td class="px-4 py-3 text-xs">
                                <div class="font-semibold"><?= e(formatTanggal($request['tgl_kembali'])) ?></div>
                                <div class="text-slate-500">Rencana: <?= e(formatTanggal($request['tgl_kembali_rencana'])) ?></div>
                            </td>
                            <td class="px-4 py-3"><?= kondisiBadge($request['kondisi_kembali']) ?></td>
                            <td class="px-4 py-3">
                                <div class="font-semibold <?= (float) $request['denda'] > 0 ? 'text-rose-700' : 'text-emerald-700' ?>"><?= e(formatRupiah($request['denda'])) ?></div>
                                <div class="text-xs text-slate-500"><?= (int) $request['hari_terlambat'] ?> hari terlambat</div>
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex flex-wrap justify-end gap-2">
                                    <form method="POST" onsubmit="return confirm('Setujui pengembalian ini? Stok dan status transaksi akan diperbarui.');">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="action" value="setujui_pengembalian">
                                        <input type="hidden" name="id_pengembalian_pengajuan" value="<?= (int) $request['id_pengembalian_pengajuan'] ?>">
                                        <button type="submit" class="rounded-lg bg-emerald-600 px-3 py-2 text-xs font-semibold text-white hover:bg-emerald-700">Setujui</button>
                                    </form>
                                    <form method="POST" class="flex flex-wrap justify-end gap-2" onsubmit="return confirm('Tolak pengajuan pengembalian ini? Peminjaman tetap aktif.');">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="action" value="tolak_pengembalian">
                                        <input type="hidden" name="id_pengembalian_pengajuan" value="<?= (int) $request['id_pengembalian_pengajuan'] ?>">
                                        <input type="text" name="catatan_penolakan" required maxlength="255" placeholder="Alasan penolakan" aria-label="Alasan penolakan pengembalian" class="w-40 rounded-lg border border-slate-300 px-2 py-1.5 text-xs">
                                        <button type="submit" class="rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-xs font-semibold text-rose-700 hover:bg-rose-100">Tolak</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Bagian 2: Riwayat Pengembalian & Denda -->
<div class="rounded-2xl bg-white border border-slate-200/80 shadow-xs overflow-hidden">
    <div class="px-5 py-4 border-b border-slate-100 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="text-sm font-bold text-slate-900">Riwayat Pengembalian & Laporan Denda</h2>
            <p class="text-xs text-slate-500">Tarif denda keterlambatan: Rp 2.000 / hari / unit</p>
        </div>
        <div class="relative min-w-[220px]">
            <i data-lucide="search" class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2"></i>
            <input type="text" id="searchKembali" placeholder="Cari peminjam, alat, kode..." class="w-full rounded-xl border border-slate-200 bg-slate-50 pl-9 pr-3.5 py-2 text-xs focus:bg-white focus:border-indigo-500 outline-none">
        </div>
    </div>

    <div class="overflow-x-auto">
        <table class="w-full text-sm text-left">
            <thead class="bg-slate-50 text-xs uppercase text-slate-500 border-b border-slate-100">
                <tr>
                    <th class="px-4 py-3 font-semibold">Kode</th>
                    <th class="px-4 py-3 font-semibold">Peminjam</th>
                    <th class="px-4 py-3 font-semibold">Alat</th>
                    <th class="px-4 py-3 font-semibold text-center">Jml</th>
                    <th class="px-4 py-3 font-semibold">Tgl Kembali</th>
                    <th class="px-4 py-3 font-semibold">Kondisi</th>
                    <th class="px-4 py-3 font-semibold">Telat & Denda</th>
                    <th class="px-4 py-3 font-semibold">Petugas</th>
                    <th class="px-4 py-3 font-semibold text-right">Struk</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                <?php if (empty($riwayatKembali)): ?>
                    <tr>
                        <td colspan="9" class="px-5 py-8 text-center text-slate-400">Belum ada riwayat pengembalian.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($riwayatKembali as $rk): ?>
                        <?php $kodeTrx = kodeTransaksi((int) $rk['id_peminjaman']); ?>
                        <tr
                            class="kembali-row hover:bg-slate-50/80 transition"
                            data-search="<?= e(strtolower($kodeTrx . ' ' . $rk['peminjam'] . ' ' . $rk['nama_alat'] . ' ' . $rk['kode_alat'] . ' ' . ($rk['barcode'] ?? ''))) ?>"
                        >
                            <td class="px-4 py-3.5 font-mono-code text-xs font-bold text-slate-800"><?= e($kodeTrx) ?></td>
                            <td class="px-4 py-3.5 font-medium text-slate-900"><?= e($rk['peminjam']) ?></td>
                            <td class="px-4 py-3.5">
                                <div class="font-medium text-slate-800"><?= e($rk['nama_alat']) ?></div>
                                <div class="font-mono-code text-[11px] text-slate-400"><?= e($rk['barcode'] ?: $rk['kode_alat']) ?></div>
                            </td>
                            <td class="px-4 py-3.5 text-center font-semibold"><?= (int) $rk['jumlah'] ?></td>
                            <td class="px-4 py-3.5 text-xs">
                                <div class="font-semibold text-slate-800"><?= e(formatTanggal($rk['tgl_kembali'])) ?></div>
                                <div class="text-slate-400">Rencana: <?= e(formatTanggal($rk['tgl_kembali_rencana'])) ?></div>
                            </td>
                            <td class="px-4 py-3.5"><?= kondisiBadge($rk['kondisi_kembali']) ?></td>
                            <td class="px-4 py-3.5">
                                <div class="font-bold <?= (float) $rk['denda'] > 0 ? 'text-rose-700' : 'text-emerald-700' ?>">
                                    <?= e(formatRupiah($rk['denda'])) ?>
                                </div>
                                <div class="text-[11px] text-slate-500"><?= (int) $rk['hari_terlambat'] ?> hari terlambat</div>
                            </td>
                            <td class="px-4 py-3.5 text-xs text-slate-600"><?= e($rk['petugas_kembali']) ?></td>
                            <td class="px-4 py-3.5 text-right">
                                <a href="<?= e(url('struk.php?id=' . (int) $rk['id_peminjaman'])) ?>" class="inline-flex items-center gap-1 rounded-lg border border-slate-200 px-2.5 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50">
                                    <i data-lucide="printer" class="w-3.5 h-3.5"></i>
                                    Struk
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                <tr data-empty-filter class="hidden">
                    <td colspan="9" class="px-5 py-8 text-center text-sm text-slate-400">Tidak ada riwayat pengembalian yang cocok.</td>
                </tr>
            </tbody>
        </table>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    window.RplInv.bindTableFilter('#searchKembali', '.kembali-row');

    const quickInput = document.getElementById('quickReturnScanInput');
    quickInput?.addEventListener('keydown', (e) => {
        if (e.key !== 'Enter') return;
        e.preventDefault();
        let raw = (quickInput.value || '').trim();
        if (raw.includes('kode=')) {
            try { raw = new URL(raw, window.location.origin).searchParams.get('kode') || raw; } catch (_) {}
        }
        const q = raw.toLowerCase();
        if (!q) return;

        const btns = Array.from(document.querySelectorAll('[data-return-trigger]'));
        const hit = btns.find((btn) => (btn.dataset.match || '').split('|').some((tok) => tok && tok === q))
            || btns.find((btn) => (btn.dataset.match || '').includes(q));

        if (hit) {
            hit.click();
            quickInput.value = '';
        } else {
            window.RplInv.showToast('error', `Transaksi aktif untuk kode "${raw}" tidak ditemukan.`);
        }
    });
});
</script>
