<?php
/**
 * Cetak Stiker Label Barcode 1D Code128 SMK PGRI 2 Ponorogo (Admin Only)
 * - Mengubah jumlah di baris tercentang otomatis menghasilkan kode unik berbeda (LPT-0001 s.d. LPT-0006, dst.)
 * - Unit lanjutan yang belum ada di DB otomatis dibuat berurutan secara monotonik via api/ensure_units.php
 * - Opsi terpisah "Salinan Identik per Kode (Rangkap)" jika ingin menggandakan kode yang sama
 * - Barcode 1D Code 128 via JsBarcode + preset stiker 50x25 mm, 30x15 mm, dan 20x50 mm (bendera)
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/aset_service.php';

$user = requireRole('admin');
$pdo  = getDB();

$alatModels = $pdo->query(
    'SELECT a.id_alat, a.kode_alat, a.nama_alat, a.kode_aset_prefix, a.tingkat_pelabelan,
            k.nama_kategori, k.kode_kategori, k.warna_strip
     FROM alat a
     JOIN kategori k ON a.id_kategori = k.id_kategori
     ORDER BY a.nama_alat ASC'
)->fetchAll();

$allActiveUnits = $pdo->query(
    'SELECT * FROM v_unit_aset WHERE status_unit <> "dihapus" ORDER BY kode_aset ASC'
)->fetchAll();

$unitsByAlat = [];
$unitById    = [];
foreach ($allActiveUnits as $u) {
    $unitsByAlat[(int) $u['id_alat']][] = $u;
    $unitById[(int) $u['id_unit']]      = $u;
}

$kategoriList   = $pdo->query('SELECT nama_kategori FROM kategori ORDER BY nama_kategori ASC')->fetchAll(PDO::FETCH_COLUMN);
$nextCounterMap = fetchNextNumbersByPrefix($pdo);

// Pre-seleksi opsional dari ?unit_ids=1,2,3 atau ?batch_unit=1
$preselectedModelQty   = [];
$preselectedUnitSubset = [];
$requestedUnitIds      = [];

if (!empty($_GET['unit_ids'])) {
    foreach (explode(',', (string) $_GET['unit_ids']) as $part) {
        $uid = (int) trim($part);
        if ($uid > 0 && isset($unitById[$uid])) {
            $requestedUnitIds[] = $uid;
        }
    }
} elseif (!empty($_GET['batch_unit']) && !empty($_SESSION['last_unit_batch_ids']) && is_array($_SESSION['last_unit_batch_ids'])) {
    foreach ($_SESSION['last_unit_batch_ids'] as $bid) {
        $uid = (int) $bid;
        if ($uid > 0 && isset($unitById[$uid])) {
            $requestedUnitIds[] = $uid;
        }
    }
}

foreach ($requestedUnitIds as $uid) {
    $uRow    = $unitById[$uid];
    $idAlat  = (int) $uRow['id_alat'];
    $preselectedUnitSubset[$idAlat][] = $uRow;
    $preselectedModelQty[$idAlat]     = count($preselectedUnitSubset[$idAlat]);
}

$pageTitle    = 'Cetak Stiker Label Barcode';
$pageSubtitle = 'Lembar stiker barcode 1D Code128 SMK PGRI 2 Ponorogo · otomatis kode unik per jumlah unit';
$activeMenu   = 'cetak_label';

require __DIR__ . '/../partials/header.php';
require __DIR__ . '/../partials/sidebar.php';
?>

<style>
.sticker-sheet {
    --sticker-cols: 3;
    display: grid;
    grid-template-columns: repeat(var(--sticker-cols), max-content);
    gap: 4mm;
    justify-content: start;
}

/* Preset 1: 50 x 25 mm (Stiker Standar Aset) */
.sticker-card.preset-50x25 {
    width: 50mm;
    height: 25mm;
    background: #ffffff;
    border: 1px dashed #94a3b8;
    border-radius: 2px;
    display: grid;
    grid-template-columns: 2.2mm 1fr;
    overflow: hidden;
    break-inside: avoid;
    page-break-inside: avoid;
    box-sizing: border-box;
}
.sticker-card.preset-50x25 .cat-strip {
    width: 2.2mm;
    height: 100%;
}
.sticker-card.preset-50x25 .sticker-body {
    padding: 1.3mm 2mm;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    min-width: 0;
}
.sticker-card.preset-50x25 .barcode-wrap {
    width: 100%;
    display: flex;
    align-items: center;
    justify-content: center;
    overflow: hidden;
}
.sticker-card.preset-50x25 .barcode-wrap svg {
    width: 100%;
    max-height: 9.5mm;
    display: block;
}

/* Preset 2: 30 x 15 mm (Stiker Mikro Perangkat Kecil) */
.sticker-card.preset-30x15 {
    width: 30mm;
    height: 15mm;
    background: #ffffff;
    border: 1px dashed #94a3b8;
    border-radius: 1.5px;
    display: grid;
    grid-template-columns: 1.5mm 1fr;
    overflow: hidden;
    break-inside: avoid;
    page-break-inside: avoid;
    box-sizing: border-box;
}
.sticker-card.preset-30x15 .cat-strip {
    width: 1.5mm;
    height: 100%;
}
.sticker-card.preset-30x15 .sticker-body {
    padding: 0.8mm 1.2mm;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    min-width: 0;
}
.sticker-card.preset-30x15 .barcode-wrap svg {
    width: 100%;
    max-height: 5.8mm;
    display: block;
}

/* Preset 3: 20 x 50 mm (Label Bendera Kabel / Adaptor) */
.sticker-card.preset-20x50 {
    width: 20mm;
    height: 50mm;
    background: #ffffff;
    border: 1px dashed #94a3b8;
    border-radius: 2px;
    display: flex;
    flex-direction: column;
    overflow: hidden;
    break-inside: avoid;
    page-break-inside: avoid;
    box-sizing: border-box;
}
.sticker-card.preset-20x50 .cat-strip-top {
    height: 2mm;
    width: 100%;
    flex-shrink: 0;
}
.sticker-card.preset-20x50 .flag-half {
    flex: 1;
    padding: 1.2mm 1.2mm;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    text-align: center;
    min-height: 0;
}
.sticker-card.preset-20x50 .flag-fold {
    border-top: 1px dashed #64748b;
    font-size: 5px;
    line-height: 1;
    padding: 0.7mm 0;
    text-align: center;
    color: #64748b;
    letter-spacing: 0.4px;
    text-transform: uppercase;
}
.sticker-card.preset-20x50 .barcode-flag-wrap {
    width: 100%;
    display: flex;
    justify-content: center;
    overflow: hidden;
}
.sticker-card.preset-20x50 .barcode-flag-wrap svg {
    width: 100%;
    max-height: 9mm;
    display: block;
}

@media print {
    @page {
        size: A4 portrait;
        margin: 8mm;
    }

    html, body {
        background: #ffffff !important;
        margin: 0 !important;
        padding: 0 !important;
    }

    .no-print,
    aside,
    header.app-topbar,
    footer,
    #toast-container {
        display: none !important;
    }

    main {
        max-width: 100% !important;
        margin: 0 !important;
        padding: 0 !important;
    }

    #printContainer {
        border: none !important;
        box-shadow: none !important;
        background: transparent !important;
        padding: 0 !important;
        margin: 0 !important;
    }

    .sticker-sheet {
        gap: 2.5mm !important;
    }

    .sticker-card {
        -webkit-print-color-adjust: exact !important;
        print-color-adjust: exact !important;
        color: #000000 !important;
    }
}
</style>

<!-- Toolbar Atas (Disembunyikan saat print) -->
<div class="no-print flex flex-wrap items-center justify-between gap-3 mb-5">
    <div class="flex items-center gap-2">
        <a href="<?= e(url('admin/alat.php')) ?>" class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 px-3.5 py-2 text-xs font-semibold text-slate-700 transition">
            <i data-lucide="arrow-left" class="w-4 h-4"></i>
            <span>Model Alat</span>
        </a>
    </div>

    <div class="flex flex-wrap items-center gap-2.5">
        <div id="syncStatusPill" class="rounded-xl bg-indigo-50 border border-indigo-200 px-3.5 py-2 text-xs font-semibold text-indigo-800">
            Kode Unik: <span id="uniqueCodeCount">0</span> · Total Stiker: <span id="totalStickerCount">0</span> lembar
        </div>
        <button
            type="button"
            id="syncUnitsBtn"
            onclick="syncMissingUnitsToDb(true)"
            class="hidden inline-flex items-center gap-1.5 rounded-xl border border-amber-300 bg-amber-50 hover:bg-amber-100 px-3.5 py-2 text-xs font-semibold text-amber-800 transition"
        >
            <i data-lucide="database" class="w-3.5 h-3.5"></i>
            <span id="syncUnitsBtnText">Simpan Unit Baru</span>
        </button>
        <button
            type="button"
            id="printNowBtn"
            onclick="handlePrintClick()"
            class="inline-flex items-center gap-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 px-5 py-2.5 text-sm font-semibold text-white shadow-md shadow-indigo-600/20 transition"
        >
            <i data-lucide="printer" class="w-4 h-4"></i>
            <span>Cetak Stiker Sekarang</span>
        </button>
    </div>
</div>

<!-- Grid Kontrol & Pratinjau -->
<div class="grid grid-cols-1 xl:grid-cols-12 gap-6 items-start">

    <!-- Panel Kiri: Pengaturan & Pilihan Item (no-print) -->
    <div class="no-print xl:col-span-5 space-y-5">
        <!-- Pengaturan Stiker & Opsi Terpisah Salinan Identik -->
        <div class="rounded-2xl bg-white border border-slate-200/80 p-5 shadow-xs space-y-4">
            <h2 class="text-sm font-bold text-slate-900 flex items-center gap-2">
                <i data-lucide="sliders-horizontal" class="w-4 h-4 text-indigo-600"></i>
                Pengaturan Stiker Barcode 1D (SMK PGRI 2 Ponorogo)
            </h2>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label for="stickerPresetSelect" class="block text-xs font-semibold text-slate-600 mb-1">Preset Ukuran Stiker</label>
                    <select id="stickerPresetSelect" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs font-semibold focus:border-indigo-500 outline-none">
                        <option value="50x25" selected>50 × 25 mm (Stiker Aset)</option>
                        <option value="30x15">30 × 15 mm (Mikro)</option>
                        <option value="20x50">20 × 50 mm (Bendera Kabel)</option>
                    </select>
                </div>
                <div>
                    <label for="gridColsSelect" class="block text-xs font-semibold text-slate-600 mb-1">Kolom per Baris</label>
                    <select id="gridColsSelect" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs font-semibold focus:border-indigo-500 outline-none">
                        <option value="2">2 Kolom</option>
                        <option value="3" selected>3 Kolom (A4 50×25)</option>
                        <option value="4">4 Kolom</option>
                        <option value="5">5 Kolom (A4 30×15)</option>
                        <option value="6">6 Kolom (A4 20×50)</option>
                    </select>
                </div>
            </div>

            <!-- Lokasi Default untuk Unit Baru Otomatis -->
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label for="defaultLokasiInput" class="block text-xs font-semibold text-slate-600 mb-1">Lokasi Unit Baru</label>
                    <input type="text" id="defaultLokasiInput" value="Lab RPL 1" maxlength="60" placeholder="Lab RPL 1" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs focus:border-indigo-500 outline-none">
                </div>
                <div>
                    <label for="defaultMejaInput" class="block text-xs font-semibold text-slate-600 mb-1">Info Lab / Meja Default</label>
                    <input type="text" id="defaultMejaInput" value="RPL1-M" maxlength="30" placeholder="Contoh: RPL1-M" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs font-mono-code uppercase focus:border-indigo-500 outline-none">
                </div>
            </div>

            <!-- Kontrol Terpisah: Salinan Identik per Kode Unik -->
            <div class="rounded-xl border border-slate-200 bg-slate-50/80 p-3 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <div class="text-xs font-bold text-slate-800">Salinan Identik per Kode Unik</div>
                    <div class="text-[11px] text-slate-500">Opsional: isi &gt; 1 jika ingin mencetak rangkap kode yang sama</div>
                </div>
                <div class="flex items-center gap-1.5">
                    <input type="number" id="identicalCopiesInput" min="1" max="20" value="1" class="w-16 rounded-xl border border-slate-300 bg-white px-2.5 py-1.5 text-xs font-bold text-center text-slate-800 focus:border-indigo-500 outline-none">
                    <span class="text-xs text-slate-500">rangkap</span>
                </div>
            </div>
        </div>

        <!-- Daftar Item Model (Centang + Ubah Jumlah = Kode Unik Berbeda) -->
        <div class="rounded-2xl bg-white border border-slate-200/80 shadow-xs overflow-hidden">
            <div class="p-4 border-b border-slate-100 space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h2 class="text-sm font-bold text-slate-900">Pilih Alat &amp; Jumlah Unit Unik</h2>
                        <p class="text-[11px] text-slate-500">Mengubah angka di baris menghasilkan kode unik berbeda &amp; otomatis simpan ke DB</p>
                    </div>
                    <div class="flex gap-1.5">
                        <button type="button" onclick="selectAllVisible(true)" class="rounded-lg border border-slate-200 hover:bg-slate-50 px-2.5 py-1 text-xs font-semibold text-slate-700">
                            Pilih Semua
                        </button>
                        <button type="button" onclick="selectAllVisible(false)" class="rounded-lg border border-slate-200 hover:bg-slate-50 px-2.5 py-1 text-xs font-semibold text-slate-500">
                            Reset
                        </button>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                    <div class="relative">
                        <i data-lucide="search" class="w-3.5 h-3.5 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2"></i>
                        <input type="text" id="filterLabelSearch" placeholder="Cari alat, prefix, kode..." class="w-full rounded-xl border border-slate-200 bg-slate-50 pl-8 pr-3 py-2 text-xs focus:bg-white focus:border-indigo-500 outline-none">
                    </div>
                    <select id="filterLabelKategori" class="rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-xs text-slate-700 focus:bg-white outline-none">
                        <option value="">Semua Kategori</option>
                        <?php foreach ($kategoriList as $katNama): ?>
                            <option value="<?= e($katNama) ?>"><?= e($katNama) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="max-h-[460px] overflow-y-auto divide-y divide-slate-100">
                <?php foreach ($alatModels as $m): ?>
                    <?php
                    $idAlat      = (int) $m['id_alat'];
                    $prefix      = strtoupper((string) ($m['kode_aset_prefix'] ?: ($m['kode_kategori'] ?: 'PC')));
                    $existingCnt = count($unitsByAlat[$idAlat] ?? []);
                    $isChecked   = isset($preselectedModelQty[$idAlat]);
                    $defaultQty  = $isChecked ? (int) $preselectedModelQty[$idAlat] : max(1, $existingCnt);
                    ?>
                    <div
                        class="model-picker-row px-4 py-3 flex items-center justify-between gap-3 hover:bg-slate-50/80 transition"
                        data-id-alat="<?= $idAlat ?>"
                        data-kode-alat="<?= e($m['kode_alat']) ?>"
                        data-kategori="<?= e($m['nama_kategori']) ?>"
                        data-prefix="<?= e($prefix) ?>"
                        data-nama="<?= e($m['nama_alat']) ?>"
                        data-warna="<?= e($m['warna_strip'] ?: '#2563eb') ?>"
                        data-search="<?= e(strtolower($m['nama_alat'] . ' ' . $m['kode_alat'] . ' ' . $prefix . ' ' . $m['nama_kategori'])) ?>"
                    >
                        <label class="flex items-center gap-3 min-w-0 flex-1 cursor-pointer">
                            <input
                                type="checkbox"
                                class="model-item-cb h-4 w-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500 shrink-0"
                                value="<?= $idAlat ?>"
                                <?= $isChecked ? 'checked' : '' ?>
                            >
                            <span class="h-7 w-1.5 rounded-full shrink-0" style="background-color: <?= e($m['warna_strip'] ?: '#2563eb') ?>;"></span>
                            <div class="min-w-0">
                                <div class="text-xs font-bold text-slate-900 truncate"><?= e($m['nama_alat']) ?></div>
                                <div class="text-[11px] text-slate-500 flex flex-wrap items-center gap-1.5">
                                    <span class="font-mono-code font-bold text-indigo-700"><?= e($prefix) ?>-XXXX</span>
                                    <span>·</span>
                                    <span><?= e($m['nama_kategori']) ?></span>
                                    <span>·</span>
                                    <span class="db-count-label font-semibold text-emerald-700"><?= $existingCnt ?> unit di DB</span>
                                </div>
                            </div>
                        </label>
                        <div class="flex items-center gap-1.5 shrink-0">
                            <span class="text-[11px] text-slate-400">Jml:</span>
                            <input
                                type="number"
                                min="1"
                                max="200"
                                value="<?= $defaultQty ?>"
                                class="model-qty-input w-16 rounded-lg border border-slate-300 px-2 py-1 text-xs text-center font-bold text-slate-800 focus:border-indigo-500 outline-none"
                                title="Jumlah unit unik yang dicetak (otomatis membuat kode berurutan baru bila belum ada di DB)"
                            >
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <!-- Panel Kanan: Pratinjau & Lembar Cetak Stiker Barcode 1D -->
    <div id="printContainer" class="xl:col-span-7 rounded-2xl bg-white border border-slate-200/80 p-5 shadow-xs overflow-x-auto">
        <div class="no-print flex flex-wrap items-center justify-between gap-2 pb-4 mb-4 border-b border-slate-100">
            <div>
                <h2 class="text-sm font-bold text-slate-900">Pratinjau Lembar Stiker Barcode 1D (Code 128)</h2>
                <p class="text-xs text-slate-500">Header: <strong><?= e(INSTITUTION_NAME) ?></strong> · Setiap unit memiliki kode unik berurutan &amp; strip warna kategori</p>
            </div>
            <span id="presetBadgeInfo" class="rounded-lg bg-indigo-50 px-2.5 py-1 text-xs font-mono-code font-semibold text-indigo-700">50×25 mm</span>
        </div>

        <div id="emptyLabelPlaceholder" class="no-print rounded-2xl border-2 border-dashed border-slate-200 bg-slate-50/60 p-10 text-center text-slate-400">
            <i data-lucide="barcode" class="w-10 h-10 mx-auto mb-2 text-slate-300"></i>
            <p class="text-sm font-semibold text-slate-600">Belum ada alat yang dicentang</p>
            <p class="text-xs mt-1">Centang salah satu alat di panel kiri lalu atur jumlah unit (misal <strong>6</strong> atau <strong>20</strong>) untuk membuat stiker kode unik berurutan secara otomatis.</p>
        </div>

        <div id="stickerSheet" class="sticker-sheet hidden"></div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/jsbarcode@3.11.6/dist/JsBarcode.all.min.js"></script>
<script>
const INSTITUTION = <?= json_encode(INSTITUTION_NAME) ?>;
const CSRF_TOKEN = <?= json_encode(csrfToken()) ?>;
const ENSURE_UNITS_API = <?= json_encode(url('api/ensure_units.php')) ?>;
const UNITS_BY_ALAT = <?= json_encode($unitsByAlat) ?>;
const PRESELECTED_SUBSET = <?= json_encode($preselectedUnitSubset) ?>;
const NEXT_COUNTER_MAP = <?= json_encode($nextCounterMap) ?>;

let isSyncingUnits = false;

document.addEventListener('DOMContentLoaded', () => {
    const searchEl = document.getElementById('filterLabelSearch');
    const katEl = document.getElementById('filterLabelKategori');
    const presetEl = document.getElementById('stickerPresetSelect');
    const colsEl = document.getElementById('gridColsSelect');
    const identicalEl = document.getElementById('identicalCopiesInput');
    const lokEl = document.getElementById('defaultLokasiInput');
    const mejaEl = document.getElementById('defaultMejaInput');

    function filterPicker() {
        const q = (searchEl.value || '').trim().toLowerCase();
        const k = katEl.value;
        document.querySelectorAll('.model-picker-row').forEach((row) => {
            const okText = !q || (row.dataset.search || '').includes(q);
            const okKat = !k || row.dataset.kategori === k;
            row.classList.toggle('hidden', !(okText && okKat));
        });
    }

    searchEl?.addEventListener('input', filterPicker);
    katEl?.addEventListener('change', filterPicker);

    presetEl?.addEventListener('change', () => {
        if (presetEl.value === '50x25') colsEl.value = '3';
        if (presetEl.value === '30x15') colsEl.value = '5';
        if (presetEl.value === '20x50') colsEl.value = '6';
        renderStickers();
    });

    [colsEl, identicalEl, lokEl, mejaEl].forEach((el) => {
        el?.addEventListener('input', renderStickers);
        el?.addEventListener('change', renderStickers);
    });

    document.querySelectorAll('.model-picker-row').forEach((row) => {
        const cb = row.querySelector('.model-item-cb');
        const qtyInput = row.querySelector('.model-qty-input');

        cb?.addEventListener('change', async () => {
            renderStickers();
            if (cb.checked) {
                await syncMissingUnitsToDb(false);
            }
        });

        qtyInput?.addEventListener('input', () => {
            // Saat user mengetik angka di baris yang belum dicentang, otomatis centang baris tersebut
            if (cb && !cb.checked && parseInt(qtyInput.value || '0', 10) > 0) {
                cb.checked = true;
            }
            renderStickers();
        });

        // Saat selesai mengubah angka (Enter / blur / klik stepper), simpan unit baru ke database secara otomatis
        qtyInput?.addEventListener('change', async () => {
            const val = Math.max(1, Math.min(200, parseInt(qtyInput.value || '1', 10)));
            qtyInput.value = String(val);
            if (cb && !cb.checked) cb.checked = true;
            renderStickers();
            await syncMissingUnitsToDb(false);
        });
    });

    renderStickers();
});

function selectAllVisible(checked) {
    document.querySelectorAll('.model-picker-row').forEach((row) => {
        if (!row.classList.contains('hidden')) {
            const cb = row.querySelector('.model-item-cb');
            if (cb) cb.checked = checked;
        }
    });
    renderStickers();
    if (checked) {
        syncMissingUnitsToDb(false);
    }
}

function escapeTxt(s) {
    return String(s ?? '')
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;');
}

/**
 * Menghitung daftar unit (eksisting DB + calon unit baru berurutan) untuk setiap baris tercentang.
 */
function buildStickerPlan() {
    const defaultLokasi = (document.getElementById('defaultLokasiInput')?.value || 'Lab RPL 1').trim();
    const defaultMejaBase = (document.getElementById('defaultMejaInput')?.value || '').trim().toUpperCase();
    const simulatedNext = { ...NEXT_COUNTER_MAP };

    const planItems = [];
    const missingItemsPayload = [];
    let pendingNewTotal = 0;

    document.querySelectorAll('.model-picker-row').forEach((row) => {
        const cb = row.querySelector('.model-item-cb');
        const qtyInput = row.querySelector('.model-qty-input');
        if (!cb || !cb.checked) return;

        const idAlat = String(row.dataset.idAlat || '');
        const kodeAlat = (row.dataset.kodeAlat || '').trim();
        const prefix = (row.dataset.prefix || 'PC').toUpperCase();
        const nama = row.dataset.nama || '';
        const warna = row.dataset.warna || '#2563eb';
        const targetQty = Math.max(1, Math.min(200, parseInt(qtyInput?.value || '1', 10)));

        // Gunakan subset preselected jika datang dari ?unit_ids=... dan qty masih sama dengan jumlah subset
        const subset = PRESELECTED_SUBSET[idAlat] || null;
        const dbUnits = (subset && targetQty === subset.length)
            ? subset
            : (UNITS_BY_ALAT[idAlat] || []);

        const resolvedUnits = [];
        const takeExisting = Math.min(targetQty, dbUnits.length);

        for (let i = 0; i < takeExisting; i++) {
            const u = dbUnits[i];
            resolvedUnits.push({
                kode_alat: u.kode_alat || kodeAlat,
                kode_aset: u.kode_aset,
                nama_alat: u.nama_alat || nama,
                meja: u.kode_meja || u.lokasi || defaultLokasi || 'LAB RPL',
                warna: u.warna_strip || warna,
                fromDb: true,
            });
        }

        const missingCount = targetQty - takeExisting;
        if (missingCount > 0) {
            pendingNewTotal += missingCount;
            missingItemsPayload.push({ id_alat: Number(idAlat), target_qty: targetQty });

            let cursor = parseInt(simulatedNext[prefix] || 1, 10);
            for (let m = 0; m < missingCount; m++) {
                const kodeAset = `${prefix}-${String(cursor).padStart(4, '0')}`;
                cursor++;
                const seqMeja = defaultMejaBase
                    ? `${defaultMejaBase}${String(takeExisting + m + 1).padStart(2, '0')}`
                    : (defaultLokasi || 'LAB RPL');
                resolvedUnits.push({
                    kode_alat: kodeAlat,
                    kode_aset: kodeAset,
                    nama_alat: nama,
                    meja: seqMeja,
                    warna,
                    fromDb: false,
                });
            }
            simulatedNext[prefix] = cursor;
        }

        planItems.push({ idAlat, units: resolvedUnits });
    });

    return { planItems, missingItemsPayload, pendingNewTotal };
}

async function syncMissingUnitsToDb(showNoNeedToast = false) {
    if (isSyncingUnits) return true;
    const { missingItemsPayload, pendingNewTotal } = buildStickerPlan();

    if (pendingNewTotal === 0 || missingItemsPayload.length === 0) {
        if (showNoNeedToast) {
            window.RplInv.showToast('info', 'Seluruh unit yang dipilih sudah tersimpan di database.');
        }
        return true;
    }

    isSyncingUnits = true;
    const syncBtn = document.getElementById('syncUnitsBtn');
    const syncText = document.getElementById('syncUnitsBtnText');
    if (syncText) syncText.textContent = 'Menyimpan ke DB...';

    try {
        const res = await fetch(ENSURE_UNITS_API, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
            body: JSON.stringify({
                csrf_token: CSRF_TOKEN,
                items: missingItemsPayload,
                options: {
                    lokasi: (document.getElementById('defaultLokasiInput')?.value || 'Lab RPL 1').trim(),
                    kode_meja: (document.getElementById('defaultMejaInput')?.value || '').trim().toUpperCase(),
                    meja_berurutan: true,
                    digits: 4,
                },
            }),
        });

        const data = await res.json();
        if (!res.ok || !data.ok) {
            window.RplInv.showToast('error', data.message || 'Gagal menyimpan unit lanjutan ke database.');
            return false;
        }

        // Perbarui cache unit DB lokal & counter monotonik
        if (data.results) {
            Object.entries(data.results).forEach(([idAlat, info]) => {
                UNITS_BY_ALAT[String(idAlat)] = info.units || [];
                delete PRESELECTED_SUBSET[String(idAlat)];
                const row = document.querySelector(`.model-picker-row[data-id-alat="${idAlat}"]`);
                const cntLabel = row?.querySelector('.db-count-label');
                if (cntLabel) {
                    cntLabel.textContent = `${(info.units || []).length} unit di DB`;
                }
            });
        }
        if (data.next_counters) {
            Object.assign(NEXT_COUNTER_MAP, data.next_counters);
        }

        if (data.total_created > 0) {
            window.RplInv.showToast('success', `${data.total_created} unit baru berurutan otomatis disimpan ke database!`);
        }
        renderStickers();
        return true;
    } catch (_) {
        window.RplInv.showToast('error', 'Terjadi kesalahan jaringan saat menyimpan unit ke database.');
        return false;
    } finally {
        isSyncingUnits = false;
        if (syncBtn && syncText) {
            syncText.textContent = 'Simpan Unit Baru';
        }
    }
}

async function handlePrintClick() {
    const { pendingNewTotal } = buildStickerPlan();
    if (pendingNewTotal > 0) {
        const ok = await syncMissingUnitsToDb(false);
        if (!ok) return;
    }
    window.print();
}

function renderStickers() {
    const sheet = document.getElementById('stickerSheet');
    const emptyBox = document.getElementById('emptyLabelPlaceholder');
    const uniqueCountEl = document.getElementById('uniqueCodeCount');
    const totalCountEl = document.getElementById('totalStickerCount');
    const printBtn = document.getElementById('printNowBtn');
    const syncBtn = document.getElementById('syncUnitsBtn');
    const syncBtnText = document.getElementById('syncUnitsBtnText');
    const presetBadge = document.getElementById('presetBadgeInfo');

    const preset = document.getElementById('stickerPresetSelect')?.value || '50x25';
    const cols = document.getElementById('gridColsSelect')?.value || '3';
    const identicalCopies = Math.max(1, Math.min(20, parseInt(document.getElementById('identicalCopiesInput')?.value || '1', 10)));

    if (presetBadge) {
        presetBadge.textContent = preset === '20x50'
            ? '20×50 mm (Bendera)'
            : (preset === '30x15' ? '30×15 mm (Mikro)' : '50×25 mm (Standar)');
    }

    const { planItems, pendingNewTotal } = buildStickerPlan();
    sheet.style.setProperty('--sticker-cols', cols);
    sheet.innerHTML = '';

    let uniqueCodes = 0;
    let totalStickers = 0;
    const htmlChunks = [];

    planItems.forEach((group) => {
        group.units.forEach((u) => {
            uniqueCodes++;
            for (let r = 0; r < identicalCopies; r++) {
                totalStickers++;
                const kodeSafe = escapeTxt(u.kode_aset);
                const fullCodeLabel = escapeTxt(u.kode_alat ? `${u.kode_alat} - ${u.kode_aset}` : u.kode_aset);
                const namaSafe = escapeTxt(u.nama_alat);
                const mejaSafe = escapeTxt(u.meja);
                const warnaSafe = escapeTxt(u.warna);

                if (preset === '50x25') {
                    htmlChunks.push(`
                        <div class="sticker-card preset-50x25">
                            <div class="cat-strip" style="background-color:${warnaSafe};"></div>
                            <div class="sticker-body">
                                <div style="display:flex;justify-content:space-between;align-items:center;gap:4px;">
                                    <span style="font-size:5.5px;font-weight:800;letter-spacing:0.35px;color:#0f172a;white-space:nowrap;">${escapeTxt(INSTITUTION)}</span>
                                    <span style="font-size:6px;font-weight:700;font-family:'JetBrains Mono',monospace;color:#334155;white-space:nowrap;">${mejaSafe}</span>
                                </div>
                                <div class="barcode-wrap">
                                    <svg class="barcode-1d" data-code="${kodeSafe}"></svg>
                                </div>
                                <div style="display:flex;justify-content:space-between;align-items:baseline;gap:4px;">
                                    <span style="font-size:7.2px;font-weight:900;font-family:'JetBrains Mono',monospace;color:#000000;white-space:nowrap;">${fullCodeLabel}</span>
                                    <span style="font-size:6.2px;font-weight:700;color:#1e293b;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;text-align:right;">${namaSafe}</span>
                                </div>
                            </div>
                        </div>
                    `);
                } else if (preset === '30x15') {
                    htmlChunks.push(`
                        <div class="sticker-card preset-30x15">
                            <div class="cat-strip" style="background-color:${warnaSafe};"></div>
                            <div class="sticker-body">
                                <div style="display:flex;justify-content:space-between;align-items:center;gap:2px;">
                                    <span style="font-size:4.2px;font-weight:800;color:#0f172a;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">${escapeTxt(INSTITUTION)}</span>
                                    <span style="font-size:4.2px;font-weight:700;font-family:'JetBrains Mono',monospace;color:#475569;white-space:nowrap;">${mejaSafe}</span>
                                </div>
                                <div class="barcode-wrap">
                                    <svg class="barcode-1d" data-code="${kodeSafe}"></svg>
                                </div>
                                <div style="display:flex;justify-content:space-between;align-items:baseline;gap:2px;">
                                    <span style="font-size:5.2px;font-weight:900;font-family:'JetBrains Mono',monospace;color:#000000;white-space:nowrap;">${fullCodeLabel}</span>
                                    <span style="font-size:4.5px;font-weight:700;color:#334155;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">${namaSafe}</span>
                                </div>
                            </div>
                        </div>
                    `);
                } else {
                    // Label bendera 20 x 50 mm (2 sisi lipat kabel)
                    htmlChunks.push(`
                        <div class="sticker-card preset-20x50">
                            <div class="cat-strip-top" style="background-color:${warnaSafe};"></div>
                            <div class="flag-half">
                                <div style="font-size:4.8px;font-weight:800;color:#0f172a;line-height:1.1;margin-bottom:0.8mm;">${escapeTxt(INSTITUTION)}</div>
                                <div class="barcode-flag-wrap">
                                    <svg class="barcode-1d" data-code="${kodeSafe}"></svg>
                                </div>
                                <div style="font-size:6.2px;font-weight:900;font-family:'JetBrains Mono',monospace;color:#000000;margin-top:0.8mm;line-height:1;">${fullCodeLabel}</div>
                            </div>
                            <div class="flag-fold">-- lipat kabel --</div>
                            <div class="flag-half">
                                <div style="font-size:4.8px;font-weight:800;color:#0f172a;line-height:1.1;">${escapeTxt(INSTITUTION)}</div>
                                <div style="font-size:6.4px;font-weight:900;font-family:'JetBrains Mono',monospace;color:#000000;margin-top:0.8mm;">${fullCodeLabel}</div>
                                <div style="font-size:5.8px;font-weight:700;color:#1e293b;margin-top:0.8mm;line-height:1.15;max-width:100%;overflow:hidden;">${namaSafe}</div>
                                <div style="font-size:5.2px;font-weight:700;color:#475569;font-family:'JetBrains Mono',monospace;margin-top:0.8mm;">${mejaSafe}</div>
                            </div>
                        </div>
                    `);
                }
            }
        });
    });

    sheet.innerHTML = htmlChunks.join('');
    uniqueCountEl.textContent = String(uniqueCodes);
    totalCountEl.textContent = String(totalStickers);

    if (syncBtn && syncBtnText) {
        syncBtn.classList.toggle('hidden', pendingNewTotal === 0);
        syncBtnText.textContent = `Simpan ${pendingNewTotal} Unit Baru`;
    }

    const hasStickers = totalStickers > 0;
    sheet.classList.toggle('hidden', !hasStickers);
    emptyBox.classList.toggle('hidden', hasStickers);
    if (printBtn) {
        printBtn.disabled = !hasStickers;
        printBtn.classList.toggle('opacity-50', !hasStickers);
        printBtn.classList.toggle('cursor-not-allowed', !hasStickers);
    }

    // Render seluruh barcode 1D Code 128 via JsBarcode
    if (hasStickers && typeof JsBarcode !== 'undefined') {
        const barHeight = preset === '30x15' ? 20 : preset === '20x50' ? 28 : 32;
        const barWidth = preset === '30x15' ? 1.1 : preset === '20x50' ? 1.0 : 1.35;

        sheet.querySelectorAll('svg.barcode-1d').forEach((svgEl) => {
            const codeVal = svgEl.dataset.code || '';
            if (!codeVal) return;
            try {
                JsBarcode(svgEl, codeVal, {
                    format: 'CODE128',
                    width: barWidth,
                    height: barHeight,
                    displayValue: false,
                    margin: 0,
                    lineColor: '#000000',
                    background: '#ffffff'
                });
            } catch (_) {}
        });
    }
}
</script>

<?php require __DIR__ . '/../partials/footer.php'; ?>
