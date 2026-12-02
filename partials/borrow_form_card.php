<?php
/**
 * Komponen Form Pengajuan Peminjaman Multi-Item + Scan QR Unit / Barcode Pabrik (USB Scanner & Kamera)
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
$formTitle            = $formTitle ?? 'Ajukan Peminjaman Alat (Multi-Item & Scan QR / Barcode)';
$today                = date('Y-m-d');
$defaultReturn        = date('Y-m-d', strtotime('+3 days'));

$clientAlatCatalog = array_map(
    static fn(array $al): array => [
        'id'       => (int) $al['id_alat'],
        'kode'     => (string) $al['kode_alat'],
        'barcode'  => (string) ($al['barcode'] ?: $al['kode_alat']),
        'nama'     => (string) $al['nama_alat'],
        'kategori' => (string) $al['nama_kategori'],
        'kondisi'  => (string) $al['kondisi'],
        'stok'     => (int) $al['stok'],
    ],
    $alatOptions
);
?>
<div class="rounded-2xl bg-white border border-slate-200/80 shadow-xs overflow-hidden mb-6">
    <div class="px-5 py-4 border-b border-slate-100 bg-gradient-to-r from-indigo-50/70 via-white to-cyan-50/60 flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-3">
            <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-indigo-600 text-white shadow-md shadow-indigo-600/20">
                <i data-lucide="scan-barcode" class="w-5 h-5"></i>
            </span>
            <div>
                <h2 class="text-sm font-bold text-slate-900"><?= e($formTitle) ?></h2>
                <p class="text-xs text-slate-500">Scan stiker QR unit (<code class="font-mono-code">PC-0007</code>) / barcode model (<code class="font-mono-code">ALT-001</code>) atau tambahkan beberapa jenis alat dalam 1 pengajuan</p>
            </div>
        </div>
        <span class="inline-flex items-center gap-1.5 rounded-full bg-indigo-50 px-3 py-1 text-xs font-semibold text-indigo-700 ring-1 ring-indigo-200">
            <span class="h-2 w-2 rounded-full bg-indigo-500 animate-pulse"></span>
            Multi-Item · Maks. <?= MAX_PINJAM_AKTIF ?> Aktif
        </span>
    </div>

    <form method="POST" id="staffBorrowForm" class="p-5 space-y-5">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="ajukan">

        <!-- Baris Scan QR Unit / Barcode -->
        <div class="rounded-2xl border border-indigo-200/80 bg-indigo-50/40 p-4">
            <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
                <label for="scanBarcodeInput" class="block text-xs font-bold uppercase tracking-wider text-indigo-800">
                    Scan QR Unit / Barcode Pabrik / Kode Alat
                </label>
                <label class="inline-flex items-center gap-2 text-xs font-medium text-indigo-900 cursor-pointer select-none">
                    <input type="checkbox" id="autoAddOnScan" checked class="h-4 w-4 rounded border-indigo-300 text-indigo-600 focus:ring-indigo-500">
                    <span>Otomatis masukkan ke daftar item setelah scan</span>
                </label>
            </div>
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

        <!-- Baris Identitas Peminjam & Jadwal -->
        <div class="grid grid-cols-1 md:grid-cols-12 gap-4 items-start">
            <?php if ($allowSelectUser): ?>
                <div class="md:col-span-6">
                    <label for="id_user" class="block text-xs font-semibold text-slate-700 mb-1">Peminjam *</label>
                    <select name="id_user" id="id_user" required class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm focus:border-indigo-500 outline-none">
                        <option value="">-- Pilih Peminjam --</option>
                        <?php foreach ($peminjamOptions as $po): ?>
                            <?php
                            $aktifCount = (int) $po['pinjam_aktif'];
                            $sisaQuota  = max(0, MAX_PINJAM_AKTIF - $aktifCount);
                            ?>
                            <option
                                value="<?= (int) $po['id_user'] ?>"
                                data-aktif="<?= $aktifCount ?>"
                                data-sisa="<?= $sisaQuota ?>"
                                data-nama="<?= e($po['nama_lengkap']) ?>"
                                data-username="<?= e($po['username']) ?>"
                            >
                                <?= e($po['nama_lengkap']) ?> (@<?= e($po['username']) ?> · Aktif: <?= $aktifCount ?>/<?= MAX_PINJAM_AKTIF ?> · Sisa: <?= $sisaQuota ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <div id="borrowerQuotaInfo" class="mt-2 rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-xs text-slate-600" aria-live="polite">
                        Pilih peminjam untuk melihat sisa kuota (maksimal <?= MAX_PINJAM_AKTIF ?> transaksi aktif).
                    </div>
                </div>
            <?php endif; ?>

            <div class="<?= $allowSelectUser ? 'md:col-span-3' : 'md:col-span-6' ?>">
                <label for="tgl_pinjam" class="block text-xs font-semibold text-slate-700 mb-1">Tgl Pinjam *</label>
                <input type="date" name="tgl_pinjam" id="tgl_pinjam" value="<?= e($today) ?>" required class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-indigo-500 outline-none">
            </div>

            <div class="<?= $allowSelectUser ? 'md:col-span-3' : 'md:col-span-6' ?>">
                <label for="tgl_kembali_rencana" class="block text-xs font-semibold text-slate-700 mb-1">Rencana Kembali *</label>
                <input type="date" name="tgl_kembali_rencana" id="tgl_kembali_rencana" value="<?= e($defaultReturn) ?>" required class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-indigo-500 outline-none">
            </div>
        </div>

        <!-- Baris Pilih Cepat & Tambah Item ke Daftar -->
        <div class="rounded-2xl border border-slate-200 bg-slate-50/70 p-4">
            <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                <div>
                    <h3 class="text-xs font-bold uppercase tracking-wider text-slate-700">Tambah Item dari Pilihan Manual</h3>
                    <p class="text-[11px] text-slate-500">Pilih model alat, unit fisik opsional, dan jumlah lalu klik <strong>Tambah ke Daftar</strong>.</p>
                </div>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-12 gap-3 items-end">
                <div class="md:col-span-5">
                    <label for="id_alat" class="block text-xs font-semibold text-slate-700 mb-1">Model / Alat Laboratorium</label>
                    <select id="id_alat" class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm focus:border-indigo-500 outline-none">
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

                <div class="md:col-span-3">
                    <label for="id_unit" class="block text-xs font-semibold text-slate-700 mb-1">Unit Fisik Spesifik (opsional)</label>
                    <select id="id_unit" class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm font-mono-code focus:border-indigo-500 outline-none">
                        <option value="">-- Opsional: Pilih Unit Fisik --</option>
                    </select>
                </div>

                <div class="md:col-span-2">
                    <label for="jumlah" class="block text-xs font-semibold text-slate-700 mb-1">Jumlah</label>
                    <input type="number" id="jumlah" min="1" value="1" class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm focus:border-indigo-500 outline-none">
                </div>

                <div class="md:col-span-2">
                    <button
                        type="button"
                        id="addPickerToCartBtn"
                        class="w-full inline-flex items-center justify-center gap-1.5 rounded-xl bg-slate-900 hover:bg-slate-800 disabled:opacity-50 disabled:cursor-not-allowed px-3.5 py-2.5 text-xs font-semibold text-white transition"
                    >
                        <i data-lucide="plus" class="w-4 h-4"></i>
                        <span>Tambah ke Daftar</span>
                    </button>
                </div>
            </div>
        </div>

        <!-- Daftar / Keranjang Item Peminjaman (Multi-Item) -->
        <div class="rounded-2xl border border-slate-200 bg-white p-4">
            <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                <div class="flex items-center gap-2">
                    <h3 class="text-xs font-bold uppercase tracking-wider text-slate-700">Daftar Item Peminjaman</h3>
                    <span id="staffCartCountBadge" class="rounded-full bg-indigo-50 px-2.5 py-0.5 text-[11px] font-bold text-indigo-700 ring-1 ring-indigo-200">0 item</span>
                </div>
                <button
                    type="button"
                    id="addBlankStaffCartBtn"
                    class="inline-flex items-center gap-1.5 rounded-xl border border-indigo-200 bg-indigo-50 hover:bg-indigo-100 disabled:opacity-50 disabled:cursor-not-allowed px-3 py-1.5 text-xs font-semibold text-indigo-700 transition"
                >
                    <i data-lucide="list-plus" class="w-3.5 h-3.5"></i>
                    <span>Tambah Baris Item</span>
                </button>
            </div>

            <div id="staffBorrowCart" class="space-y-2.5" aria-live="polite">
                <p class="rounded-xl border border-dashed border-slate-300 px-4 py-3 text-xs text-slate-500">
                    Belum ada item di daftar. Scan QR/barcode, klik <strong>Tambah ke Daftar</strong>, atau klik <strong>Tambah Baris Item</strong> untuk memasukkan 1 atau lebih jenis alat.
                </p>
            </div>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-3 pt-1 border-t border-slate-100">
            <p class="text-xs text-slate-500">
                Setiap jenis alat di daftar dicatat terpisah dalam 1 pengajuan (<code class="font-mono-code">APJ-...</code>) secara atomik dan menghitung batas maksimal <?= MAX_PINJAM_AKTIF ?> transaksi aktif.
            </p>
            <button
                type="submit"
                id="submitStaffBorrowBtn"
                class="w-full sm:w-auto inline-flex items-center justify-center gap-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 disabled:opacity-50 disabled:cursor-not-allowed px-5 py-2.5 text-sm font-semibold text-white shadow-md shadow-indigo-600/20 transition"
            >
                <i data-lucide="send" class="w-4 h-4"></i>
                <span>Ajukan Peminjaman</span>
            </button>
        </div>
    </form>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    window.RplInv.initBorrowBarcodeScanner({
        apiUrl: <?= json_encode(url('api/barcode_lookup.php')) ?>,
        availableUnitsByAlat: <?= json_encode($availableUnitsByAlat, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>,
        alatCatalog: <?= json_encode($clientAlatCatalog, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>,
        maxPinjamAktif: <?= (int) MAX_PINJAM_AKTIF ?>,
        allowSelectUser: <?= $allowSelectUser ? 'true' : 'false' ?>
    });
});
</script>
