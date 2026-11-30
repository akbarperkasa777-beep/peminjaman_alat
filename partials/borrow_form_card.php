<?php
/**
 * Komponen Form Pengajuan Peminjaman + Scan QR Unit / Barcode Pabrik (USB Scanner & Kamera)
 * Variabel yang diharapkan dari pemanggil:
 * - $alatOptions (array)
 * - $availableUnitsByAlat (array)
 * - $allowSelectUser (bool)
 * - $peminjamOptions (array, jika $allowSelectUser true)
 * - $user (array)
 * - $formTitle (string, opsional)
 */

declare(strict_types=1);

$allowSelectUser      = $allowSelectUser ?? false;
$availableUnitsByAlat = $availableUnitsByAlat ?? [];
$formTitle            = $formTitle ?? 'Ajukan Peminjaman Alat (Scan QR Unit / Barcode)';
$today                = date('Y-m-d');
$defaultReturn        = date('Y-m-d', strtotime('+3 days'));
?>
<div class="rounded-2xl bg-white border border-slate-200/80 shadow-xs overflow-hidden mb-6">
    <div class="px-5 py-4 border-b border-slate-100 bg-gradient-to-r from-indigo-50/70 via-white to-cyan-50/60 flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-3">
            <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-indigo-600 text-white shadow-md shadow-indigo-600/20">
                <i data-lucide="scan-barcode" class="w-5 h-5"></i>
            </span>
            <div>
                <h2 class="text-sm font-bold text-slate-900"><?= e($formTitle) ?></h2>
                <p class="text-xs text-slate-500">Scan stiker QR unit (<code class="font-mono-code">PC-0007</code>) atau barcode model (<code class="font-mono-code">ALT-001</code>) untuk memilih alat otomatis</p>
            </div>
        </div>
        <span class="inline-flex items-center gap-1.5 rounded-full bg-indigo-50 px-3 py-1 text-xs font-semibold text-indigo-700 ring-1 ring-indigo-200">
            <span class="h-2 w-2 rounded-full bg-indigo-500 animate-pulse"></span>
            Siap Scan QR / Barcode
        </span>
    </div>

    <form method="POST" class="p-5 space-y-4">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="ajukan">

        <!-- Baris Scan QR Unit / Barcode -->
        <div class="rounded-2xl border border-indigo-200/80 bg-indigo-50/40 p-4">
            <label for="scanBarcodeInput" class="block text-xs font-bold uppercase tracking-wider text-indigo-800 mb-2">
                Scan QR Unit / Barcode Pabrik / Kode Alat
            </label>
            <div class="flex flex-wrap sm:flex-nowrap gap-2">
                <div class="relative flex-1 min-w-[200px]">
                    <i data-lucide="barcode" class="w-4 h-4 text-indigo-600 absolute left-3.5 top-1/2 -translate-y-1/2"></i>
                    <input
                        type="text"
                        id="scanBarcodeInput"
                        autofocus
                        autocomplete="off"
                        placeholder="Contoh: LPT-0001, PC-0007, atau ALT-001 (scan QR/USB lalu tekan Enter)..."
                        class="scanner-pulse w-full rounded-xl border border-indigo-300 bg-white pl-10 pr-4 py-2.5 text-sm font-mono-code text-slate-900 placeholder-slate-400 focus:border-indigo-600 focus:ring-4 focus:ring-indigo-500/15 outline-none transition"
                    >
                </div>
                <button
                    type="button"
                    id="scanSearchBtn"
                    class="inline-flex items-center justify-center gap-1.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 px-4 py-2.5 text-xs font-semibold text-white transition shrink-0"
                >
                    <i data-lucide="search" class="w-4 h-4"></i>
                    <span>Cari Kode</span>
                </button>
                <button
                    type="button"
                    id="toggleCameraBtn"
                    class="inline-flex items-center justify-center gap-1.5 rounded-xl border border-slate-300 bg-white hover:bg-slate-50 px-3.5 py-2.5 text-xs font-semibold text-slate-700 transition shrink-0"
                >
                    <i data-lucide="camera" class="w-4 h-4 text-indigo-600"></i>
                    <span>Kamera</span>
                </button>
            </div>

            <!-- Area Scanner Kamera Opsional -->
            <div id="cameraScannerBox" class="hidden mt-3 rounded-xl bg-slate-950 p-3 border border-slate-800">
                <div class="text-xs text-slate-300 mb-2 flex items-center justify-between">
                    <span>Arahkan QR / barcode alat ke kamera...</span>
                    <span class="font-mono-code text-[11px] text-cyan-400">html5-qrcode</span>
                </div>
                <div id="cameraQrReader" class="max-w-sm mx-auto rounded-lg overflow-hidden"></div>
            </div>

            <!-- Preview Hasil Pencarian Barcode/QR -->
            <div id="barcodePreviewBox" class="hidden mt-3"></div>
        </div>

        <!-- Field Form Peminjaman -->
        <div class="grid grid-cols-1 md:grid-cols-12 gap-4">
            <?php if ($allowSelectUser): ?>
                <div class="md:col-span-4">
                    <label for="id_user" class="block text-xs font-semibold text-slate-700 mb-1">Peminjam *</label>
                    <select name="id_user" id="id_user" required class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm focus:border-indigo-500 outline-none">
                        <option value="">-- Pilih Peminjam --</option>
                        <?php foreach ($peminjamOptions as $po): ?>
                            <option value="<?= (int) $po['id_user'] ?>">
                                <?= e($po['nama_lengkap']) ?> (@<?= e($po['username']) ?> · Aktif: <?= (int) $po['pinjam_aktif'] ?>/<?= MAX_PINJAM_AKTIF ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>

            <div class="md:col-span-4">
                <label for="id_alat" class="block text-xs font-semibold text-slate-700 mb-1">Model / Alat Laboratorium *</label>
                <select name="id_alat" id="id_alat" required class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm focus:border-indigo-500 outline-none">
                    <option value="">-- Pilih atau Scan QR/Barcode --</option>
                    <?php foreach ($alatOptions as $al): ?>
                        <option
                            value="<?= (int) $al['id_alat'] ?>"
                            data-kode="<?= e($al['kode_alat']) ?>"
                            data-barcode="<?= e($al['barcode'] ?: $al['kode_alat']) ?>"
                            data-nama="<?= e($al['nama_alat']) ?>"
                            data-kategori="<?= e($al['nama_kategori']) ?>"
                            data-kondisi="<?= e($al['kondisi']) ?>"
                            data-stok="<?= (int) $al['stok'] ?>"
                        >
                            [<?= e($al['kode_alat']) ?>] <?= e($al['nama_alat']) ?> (Stok: <?= (int) $al['stok'] ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="md:col-span-4">
                <label for="id_unit" class="block text-xs font-semibold text-slate-700 mb-1">Unit Fisik Spesifik (opsional)</label>
                <select name="id_unit" id="id_unit" class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm font-mono-code focus:border-indigo-500 outline-none">
                    <option value="">-- Opsional: Pilih Unit Fisik --</option>
                </select>
            </div>

            <div class="md:col-span-2">
                <label for="jumlah" class="block text-xs font-semibold text-slate-700 mb-1">Jumlah *</label>
                <input type="number" name="jumlah" id="jumlah" min="1" value="1" required class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-indigo-500 outline-none">
            </div>

            <div class="md:col-span-3">
                <label for="tgl_pinjam" class="block text-xs font-semibold text-slate-700 mb-1">Tgl Pinjam *</label>
                <input type="date" name="tgl_pinjam" id="tgl_pinjam" value="<?= e($today) ?>" required class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-indigo-500 outline-none">
            </div>

            <div class="md:col-span-3">
                <label for="tgl_kembali_rencana" class="block text-xs font-semibold text-slate-700 mb-1">Rencana Kembali *</label>
                <input type="date" name="tgl_kembali_rencana" id="tgl_kembali_rencana" value="<?= e($defaultReturn) ?>" required class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-indigo-500 outline-none">
            </div>

            <div class="md:col-span-4 flex items-end justify-end">
                <button type="submit" class="w-full sm:w-auto inline-flex items-center justify-center gap-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 px-5 py-2.5 text-sm font-semibold text-white shadow-md shadow-indigo-600/20 transition">
                    <i data-lucide="send" class="w-4 h-4"></i>
                    <span>Ajukan Peminjaman</span>
                </button>
            </div>
        </div>
    </form>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    window.RplInv.initBorrowBarcodeScanner({
        apiUrl: <?= json_encode(url('api/barcode_lookup.php')) ?>,
        availableUnitsByAlat: <?= json_encode($availableUnitsByAlat) ?>
    });
});
</script>
