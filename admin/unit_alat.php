<?php
/**
 * Manajemen Unit Aset Fisik (Lapisan 2: `alat_unit`) - Admin Only
 * Kode aset unik KATEGORI-NOMOR (contoh: PC-0007), SN, tahun perolehan, lokasi, kode meja (RPL1-M07).
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/aset_service.php';

$user = requireRole('admin');
$pdo  = getDB();

if (isPost()) {
    if (!verifyCsrf()) {
        setFlash('error', 'Token CSRF tidak valid.');
        redirect('admin/unit_alat.php');
    }

    $action = (string) ($_POST['action'] ?? '');

    try {
        if ($action === 'create_single_unit') {
            $created = generateBatchUnits($pdo, array_merge($_POST, ['jumlah' => 1]), (int) $user['id_user']);
            setFlash('success', 'Unit fisik baru ' . $created[0]['kode_aset'] . ' berhasil ditambahkan.');
        } elseif ($action === 'update_unit') {
            $idUnit         = (int) ($_POST['id_unit'] ?? 0);
            $nomorSeri      = trim((string) ($_POST['nomor_seri'] ?? ''));
            $tahunPerolehan = trim((string) ($_POST['tahun_perolehan'] ?? ''));
            $lokasi         = trim((string) ($_POST['lokasi'] ?? ''));
            $kodeMeja       = strtoupper(trim((string) ($_POST['kode_meja'] ?? '')));
            $tingkatLabel   = (string) ($_POST['tingkat_label'] ?? 'unit');
            $statusUnit     = (string) ($_POST['status_unit'] ?? 'tersedia');
            $kondisi        = (string) ($_POST['kondisi'] ?? 'baik');
            $catatan        = trim((string) ($_POST['catatan'] ?? ''));

            if ($idUnit <= 0) {
                throw new RuntimeException('ID unit tidak valid.');
            }
            if (!in_array($tingkatLabel, ['unit', 'bendera', 'boks'], true)) {
                throw new RuntimeException('Tingkat pelabelan tidak valid.');
            }
            if (!in_array($statusUnit, ['tersedia', 'dipinjam', 'maintenance', 'rusak', 'dihapus'], true)) {
                throw new RuntimeException('Status unit tidak valid.');
            }
            if (!in_array($kondisi, ['baik', 'rusak ringan', 'rusak berat'], true)) {
                throw new RuntimeException('Kondisi unit tidak valid.');
            }

            $tahunVal = null;
            if ($tahunPerolehan !== '') {
                if (!preg_match('/^\d{4}$/', $tahunPerolehan)) {
                    throw new RuntimeException('Tahun perolehan harus 4 digit angka.');
                }
                $tahunVal = (int) $tahunPerolehan;
            }

            $cur = $pdo->prepare('SELECT kode_aset FROM alat_unit WHERE id_unit = ? LIMIT 1');
            $cur->execute([$idUnit]);
            $kodeAset = $cur->fetchColumn();
            if (!$kodeAset) {
                throw new RuntimeException('Unit aset tidak ditemukan.');
            }

            $upd = $pdo->prepare(
                'UPDATE alat_unit
                 SET nomor_seri = ?, tahun_perolehan = ?, lokasi = ?, kode_meja = ?,
                     tingkat_label = ?, status_unit = ?, kondisi = ?, catatan = ?
                 WHERE id_unit = ?'
            );
            $upd->execute([
                $nomorSeri !== '' ? substr($nomorSeri, 0, 80) : null,
                $tahunVal,
                $lokasi !== '' ? substr($lokasi, 0, 60) : null,
                $kodeMeja !== '' ? substr($kodeMeja, 0, 30) : null,
                $tingkatLabel,
                $statusUnit,
                $kondisi,
                $catatan !== '' ? substr($catatan, 0, 255) : null,
                $idUnit,
            ]);

            catatLog($pdo, $user['id_user'], 'EDIT UNIT ASET', "Memperbarui unit {$kodeAset} (lokasi={$lokasi}, meja={$kodeMeja}, status={$statusUnit})");
            setFlash('success', "Unit {$kodeAset} berhasil diperbarui (kode aset tetap tidak berubah saat dipindah).");
        } elseif ($action === 'deactivate_unit') {
            $idUnit = (int) ($_POST['id_unit'] ?? 0);
            $q = $pdo->prepare('SELECT kode_aset, status_unit FROM alat_unit WHERE id_unit = ? LIMIT 1');
            $q->execute([$idUnit]);
            $uRow = $q->fetch();
            if (!$uRow) {
                throw new RuntimeException('Unit aset tidak ditemukan.');
            }
            if ($uRow['status_unit'] === 'dipinjam') {
                throw new RuntimeException("Unit {$uRow['kode_aset']} sedang dipinjam dan tidak dapat dinonaktifkan.");
            }

            $upd = $pdo->prepare('UPDATE alat_unit SET status_unit = "dihapus" WHERE id_unit = ?');
            $upd->execute([$idUnit]);

            catatLog($pdo, $user['id_user'], 'NONAKTIF UNIT ASET', "Menonaktifkan unit {$uRow['kode_aset']} (nomor urut counter tetap dipertahankan)");
            setFlash('warning', "Unit {$uRow['kode_aset']} ditandai dihapus. Nomor urutnya tidak akan dipakai ulang.");
        }
    } catch (PDOException $e) {
        setFlash('error', extractSqlErrorMessage($e));
    } catch (RuntimeException $e) {
        setFlash('error', $e->getMessage());
    }

    redirect('admin/unit_alat.php');
}

$filterIdAlat = (int) ($_GET['id_alat'] ?? 0);
$scanKodeGet  = extractAssetScanCode((string) ($_GET['kode'] ?? ''));

$sql = 'SELECT * FROM v_unit_aset WHERE 1=1';
$params = [];
if ($filterIdAlat > 0) {
    $sql .= ' AND id_alat = ?';
    $params[] = $filterIdAlat;
}
$sql .= ' ORDER BY (status_unit = "dihapus") ASC, kode_aset ASC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$units = $stmt->fetchAll();

$modelOptions = $pdo->query(
    'SELECT a.id_alat, a.kode_alat, a.nama_alat, a.kode_aset_prefix, a.tingkat_pelabelan, k.kode_kategori
     FROM alat a
     JOIN kategori k ON a.id_kategori = k.id_kategori
     ORDER BY a.nama_alat ASC'
)->fetchAll();

$lokasiList = $pdo->query(
    'SELECT DISTINCT lokasi FROM alat_unit WHERE lokasi IS NOT NULL AND lokasi <> "" ORDER BY lokasi ASC'
)->fetchAll(PDO::FETCH_COLUMN);

$stats = ['tersedia' => 0, 'dipinjam' => 0, 'maintenance' => 0, 'rusak' => 0];
foreach ($units as $u) {
    if (isset($stats[$u['status_unit']])) {
        $stats[$u['status_unit']]++;
    }
}

$pageTitle     = 'Daftar Unit Aset Fisik (QR)';
$pageSubtitle  = 'Identitas per unit KATEGORI-NOMOR · nomor seri, lokasi ruangan & kode meja SMK PGRI 2 Ponorogo';
$activeMenu    = 'unit_alat';
$needQrScanner = true;

require __DIR__ . '/../partials/header.php';
require __DIR__ . '/../partials/sidebar.php';
?>

<!-- Ringkasan Status Unit -->
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
    <div class="rounded-2xl bg-white border border-slate-200/80 p-4">
        <div class="text-xs font-semibold text-emerald-600 uppercase">Unit Tersedia</div>
        <div class="mt-1 text-2xl font-extrabold text-emerald-700"><?= $stats['tersedia'] ?></div>
    </div>
    <div class="rounded-2xl bg-white border border-slate-200/80 p-4">
        <div class="text-xs font-semibold text-sky-600 uppercase">Sedang Dipinjam</div>
        <div class="mt-1 text-2xl font-extrabold text-sky-700"><?= $stats['dipinjam'] ?></div>
    </div>
    <div class="rounded-2xl bg-white border border-slate-200/80 p-4">
        <div class="text-xs font-semibold text-amber-600 uppercase">Maintenance</div>
        <div class="mt-1 text-2xl font-extrabold text-amber-700"><?= $stats['maintenance'] ?></div>
    </div>
    <div class="rounded-2xl bg-white border border-slate-200/80 p-4">
        <div class="text-xs font-semibold text-rose-600 uppercase">Rusak</div>
        <div class="mt-1 text-2xl font-extrabold text-rose-700"><?= $stats['rusak'] ?></div>
    </div>
</div>

<!-- Bar Pencarian & Scan QR Unit -->
<div class="rounded-2xl bg-white border border-slate-200/80 p-4 mb-5 shadow-xs space-y-3">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-2.5 flex-1">
            <div class="relative min-w-[240px] flex-1 max-w-md">
                <i data-lucide="scan-line" class="w-4 h-4 text-indigo-500 absolute left-3.5 top-1/2 -translate-y-1/2"></i>
                <input
                    type="text"
                    id="searchUnit"
                    value="<?= e($scanKodeGet) ?>"
                    placeholder="Scan QR / ketik kode aset (PC-0007), SN, atau kode meja (RPL1-M07)..."
                    class="w-full rounded-xl border border-indigo-200 bg-indigo-50/30 pl-10 pr-4 py-2.5 text-sm font-mono-code focus:bg-white focus:border-indigo-500 focus:ring-4 focus:ring-indigo-500/10 outline-none"
                >
            </div>
            <button type="button" id="unitCameraBtn" class="inline-flex items-center gap-1.5 rounded-xl border border-slate-300 bg-white hover:bg-slate-50 px-3.5 py-2.5 text-xs font-semibold text-slate-700">
                <i data-lucide="camera" class="w-4 h-4 text-indigo-600"></i>
                <span>Scan QR Kamera</span>
            </button>
            <select id="filterUnitLokasi" class="rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-xs font-medium text-slate-700 outline-none">
                <option value="">Semua Lokasi</option>
                <?php foreach ($lokasiList as $lok): ?>
                    <option value="<?= e($lok) ?>"><?= e($lok) ?></option>
                <?php endforeach; ?>
            </select>
            <select id="filterUnitStatus" class="rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-xs font-medium text-slate-700 outline-none">
                <option value="">Semua Status</option>
                <option value="tersedia">Tersedia</option>
                <option value="dipinjam">Dipinjam</option>
                <option value="maintenance">Maintenance</option>
                <option value="rusak">Rusak</option>
                <option value="dihapus">Dihapus</option>
            </select>
            <?php if ($filterIdAlat > 0 || $scanKodeGet !== ''): ?>
                <a href="<?= e(url('admin/unit_alat.php')) ?>" class="rounded-xl border border-slate-200 px-3 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-50">Reset Filter</a>
            <?php endif; ?>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <button type="button" onclick="printSelectedUnits()" class="inline-flex items-center gap-1.5 rounded-xl border border-slate-300 bg-white hover:bg-slate-50 px-3.5 py-2.5 text-xs font-semibold text-slate-700">
                <i data-lucide="printer" class="w-4 h-4 text-indigo-600"></i>
                <span id="btnPrintUnitLabel">Cetak Stiker QR</span>
            </button>
            <button type="button" onclick="window.RplInv.openModal('addSingleUnitModal')" class="inline-flex items-center gap-1.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 px-4 py-2.5 text-xs font-semibold text-white">
                <i data-lucide="plus" class="w-4 h-4"></i>
                <span>Tambah 1 Unit</span>
            </button>
        </div>
    </div>

    <div id="unitCameraBox" class="hidden rounded-xl bg-slate-950 p-3">
        <div id="unitQrReader" class="max-w-sm mx-auto rounded-lg overflow-hidden"></div>
    </div>
</div>

<!-- Tabel Unit Fisik -->
<div class="rounded-2xl bg-white border border-slate-200/80 shadow-xs overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full text-sm text-left">
            <thead class="bg-slate-50 text-xs uppercase text-slate-500 border-b border-slate-100">
                <tr>
                    <th class="pl-5 pr-2 py-3.5 w-10">
                        <input type="checkbox" id="selectAllUnits" class="h-4 w-4 rounded border-slate-300 text-indigo-600">
                    </th>
                    <th class="px-4 py-3.5 font-semibold">Kode Aset</th>
                    <th class="px-4 py-3.5 font-semibold">Model &amp; Barcode Pabrik</th>
                    <th class="px-4 py-3.5 font-semibold">SN &amp; Tahun</th>
                    <th class="px-4 py-3.5 font-semibold">Lokasi / Meja</th>
                    <th class="px-4 py-3.5 font-semibold">Pelabelan</th>
                    <th class="px-4 py-3.5 font-semibold">Status &amp; Kondisi</th>
                    <th class="px-5 py-3.5 font-semibold text-right">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                <?php if (empty($units)): ?>
                    <tr><td colspan="8" class="px-5 py-10 text-center text-slate-400">Belum ada unit fisik terdaftar. Gunakan tombol <strong>Generate Unit Aset</strong> di menu Inventaris Alat atau <strong>Tambah 1 Unit</strong>.</td></tr>
                <?php else: ?>
                    <?php foreach ($units as $u): ?>
                        <tr
                            class="unit-row hover:bg-slate-50/80 transition <?= $u['status_unit'] === 'dihapus' ? 'opacity-60' : '' ?>"
                            data-lokasi="<?= e($u['lokasi'] ?? '') ?>"
                            data-status="<?= e($u['status_unit']) ?>"
                            data-search="<?= e(strtolower($u['kode_aset'] . ' ' . $u['nama_alat'] . ' ' . ($u['barcode_pabrik'] ?? '') . ' ' . ($u['nomor_seri'] ?? '') . ' ' . ($u['lokasi'] ?? '') . ' ' . ($u['kode_meja'] ?? ''))) ?>"
                        >
                            <td class="pl-5 pr-2 py-3.5">
                                <input type="checkbox" class="unit-cb h-4 w-4 rounded border-slate-300 text-indigo-600" value="<?= (int) $u['id_unit'] ?>">
                            </td>
                            <td class="px-4 py-3.5">
                                <div class="inline-flex items-center gap-2">
                                    <span class="h-3 w-1.5 rounded-full" style="background-color: <?= e($u['warna_strip']) ?>;"></span>
                                    <span class="font-mono-code text-xs font-extrabold text-slate-900"><?= e($u['kode_aset']) ?></span>
                                </div>
                                <div class="text-[11px] text-slate-400 ml-3.5"><?= e($u['nama_kategori']) ?></div>
                            </td>
                            <td class="px-4 py-3.5">
                                <div class="font-semibold text-slate-900"><?= e($u['nama_alat']) ?></div>
                                <div class="font-mono-code text-[11px] text-slate-500">Model: <?= e($u['kode_alat']) ?> · Pabrik: <?= e($u['barcode_pabrik'] ?: '-') ?></div>
                            </td>
                            <td class="px-4 py-3.5 text-xs">
                                <div class="font-mono-code text-slate-700"><?= e($u['nomor_seri'] ?: '-') ?></div>
                                <div class="text-slate-400">Thn: <?= e($u['tahun_perolehan'] ?: '-') ?></div>
                            </td>
                            <td class="px-4 py-3.5 text-xs">
                                <div class="font-semibold text-slate-800"><?= e($u['lokasi'] ?: '-') ?></div>
                                <?php if (!empty($u['kode_meja'])): ?>
                                    <span class="inline-block mt-0.5 rounded bg-slate-100 px-1.5 py-0.5 font-mono-code text-[11px] font-semibold text-slate-700"><?= e($u['kode_meja']) ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="px-4 py-3.5"><?= tingkatLabelBadge($u['tingkat_label']) ?></td>
                            <td class="px-4 py-3.5 space-y-1">
                                <div><?= unitStatusBadge($u['status_unit']) ?></div>
                                <div><?= kondisiBadge($u['kondisi']) ?></div>
                            </td>
                            <td class="px-5 py-3.5 text-right whitespace-nowrap">
                                <div class="inline-flex items-center gap-1.5">
                                    <a
                                        href="<?= e(url('admin/cetak_label.php?unit_ids=' . (int) $u['id_unit'])) ?>"
                                        class="rounded-lg border border-slate-200 bg-white hover:bg-indigo-50 px-2.5 py-1.5 text-xs font-semibold text-slate-700 hover:text-indigo-700"
                                        title="Cetak Stiker QR Unit Ini"
                                    >
                                        <i data-lucide="qr-code" class="w-3.5 h-3.5"></i>
                                    </a>
                                    <button
                                        type="button"
                                        onclick='openEditUnitModal(<?= json_encode($u, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'
                                        class="rounded-lg border border-slate-200 bg-white hover:bg-slate-50 px-2.5 py-1.5 text-xs font-semibold text-slate-700"
                                    >
                                        Edit
                                    </button>
                                    <?php if ($u['status_unit'] !== 'dihapus' && $u['status_unit'] !== 'dipinjam'): ?>
                                        <form method="POST" class="inline" onsubmit="return confirm('Nonaktifkan unit <?= e($u['kode_aset']) ?>? Nomor aset tidak akan dipakai ulang.');">
                                            <?= csrfField() ?>
                                            <input type="hidden" name="action" value="deactivate_unit">
                                            <input type="hidden" name="id_unit" value="<?= (int) $u['id_unit'] ?>">
                                            <button type="submit" class="rounded-lg border border-rose-200 bg-rose-50 hover:bg-rose-100 px-2.5 py-1.5 text-xs font-semibold text-rose-700">
                                                Hapus
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                <tr data-empty-filter class="hidden">
                    <td colspan="8" class="px-5 py-8 text-center text-sm text-slate-400">Tidak ada unit fisik yang cocok dengan pencarian.</td>
                </tr>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal Tambah 1 Unit -->
<div id="addSingleUnitModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/60 backdrop-blur-xs p-4">
    <div class="bg-white rounded-2xl shadow-2xl border border-slate-200 w-full max-w-lg overflow-hidden">
        <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
            <h3 class="text-base font-bold text-slate-900">Tambah 1 Unit Aset Fisik</h3>
            <button type="button" onclick="window.RplInv.closeModal('addSingleUnitModal')" class="text-slate-400 hover:text-slate-600 p-1">
                <i data-lucide="x" class="w-5 h-5"></i>
            </button>
        </div>
        <form method="POST" class="p-6 space-y-4">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="create_single_unit">
            <input type="hidden" name="digits" value="4">

            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Model Alat *</label>
                <select name="id_alat" id="singleModelSel" required class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-indigo-500 outline-none">
                    <?php foreach ($modelOptions as $mo): ?>
                        <?php $pfx = $mo['kode_aset_prefix'] ?: ($mo['kode_kategori'] ?: 'PC'); ?>
                        <option value="<?= (int) $mo['id_alat'] ?>" data-prefix="<?= e($pfx) ?>" data-tingkat="<?= e($mo['tingkat_pelabelan']) ?>" <?= $filterIdAlat === (int) $mo['id_alat'] ? 'selected' : '' ?>>
                            [<?= e($mo['kode_alat']) ?>] <?= e($mo['nama_alat']) ?> (Prefix: <?= e($pfx) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Prefix Kode Aset *</label>
                    <select name="prefix" id="singlePrefixSel" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm font-mono-code font-bold focus:border-indigo-500 outline-none">
                        <?php foreach (ASSET_CATEGORY_PREFIXES as $pfx => $desc): ?>
                            <option value="<?= e($pfx) ?>"><?= e($pfx) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Tahun Perolehan</label>
                    <input type="number" name="tahun_perolehan" value="<?= date('Y') ?>" min="2000" max="2099" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-indigo-500 outline-none">
                </div>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Lokasi / Ruangan</label>
                    <input type="text" name="lokasi" value="Lab RPL 1" maxlength="60" class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm focus:border-indigo-500 outline-none">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Kode Meja / Kelompok</label>
                    <input type="text" name="kode_meja" placeholder="RPL1-M07" maxlength="30" class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm font-mono-code uppercase focus:border-indigo-500 outline-none">
                </div>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Tingkat Pelabelan</label>
                    <select name="tingkat_label" id="singleTingkatSel" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-indigo-500 outline-none">
                        <option value="unit">Per Unit</option>
                        <option value="bendera">Label Bendera</option>
                        <option value="boks">Boks / Massal</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Kondisi</label>
                    <select name="kondisi" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-indigo-500 outline-none">
                        <option value="baik">Baik</option>
                        <option value="rusak ringan">Rusak Ringan</option>
                        <option value="rusak berat">Rusak Berat</option>
                    </select>
                </div>
            </div>

            <label class="flex items-center gap-2 text-xs text-slate-700">
                <input type="checkbox" name="tambah_stok" value="1" checked class="h-4 w-4 rounded border-slate-300 text-indigo-600">
                <span>Tambahkan +1 ke stok model alat induk</span>
            </label>

            <div class="pt-3 border-t border-slate-100 flex justify-end gap-2">
                <button type="button" onclick="window.RplInv.closeModal('addSingleUnitModal')" class="rounded-xl border border-slate-200 px-4 py-2 text-sm font-semibold text-slate-700">Batal</button>
                <button type="submit" class="rounded-xl bg-indigo-600 hover:bg-indigo-700 px-5 py-2 text-sm font-semibold text-white">Simpan Unit</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Edit Unit Fisik -->
<div id="editUnitModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/60 backdrop-blur-xs p-4">
    <div class="bg-white rounded-2xl shadow-2xl border border-slate-200 w-full max-w-lg overflow-hidden">
        <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
            <h3 id="editUnitTitle" class="text-base font-bold text-slate-900">Edit Unit Aset</h3>
            <button type="button" onclick="window.RplInv.closeModal('editUnitModal')" class="text-slate-400 hover:text-slate-600 p-1">
                <i data-lucide="x" class="w-5 h-5"></i>
            </button>
        </div>
        <form method="POST" class="p-6 space-y-4">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="update_unit">
            <input type="hidden" name="id_unit" id="editUnitId" value="">

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Kode Aset (Tetap)</label>
                    <input type="text" id="editUnitKode" readonly class="w-full rounded-xl border border-slate-200 bg-slate-100 px-3.5 py-2 text-sm font-mono-code font-bold text-slate-700">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Nomor Seri (SN)</label>
                    <input type="text" name="nomor_seri" id="editUnitSn" maxlength="80" class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm font-mono-code focus:border-indigo-500 outline-none">
                </div>
            </div>

            <div class="grid grid-cols-3 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Tahun</label>
                    <input type="number" name="tahun_perolehan" id="editUnitTahun" min="1990" max="2099" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-indigo-500 outline-none">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Lokasi / Ruangan</label>
                    <input type="text" name="lokasi" id="editUnitLokasi" maxlength="60" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-indigo-500 outline-none">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Kode Meja</label>
                    <input type="text" name="kode_meja" id="editUnitMeja" maxlength="30" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm font-mono-code uppercase focus:border-indigo-500 outline-none">
                </div>
            </div>

            <div class="grid grid-cols-3 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Pelabelan</label>
                    <select name="tingkat_label" id="editUnitTingkat" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-indigo-500 outline-none">
                        <option value="unit">Per Unit</option>
                        <option value="bendera">Label Bendera</option>
                        <option value="boks">Boks / Massal</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Status Unit</label>
                    <select name="status_unit" id="editUnitStatus" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-indigo-500 outline-none">
                        <option value="tersedia">Tersedia</option>
                        <option value="dipinjam">Dipinjam</option>
                        <option value="maintenance">Maintenance</option>
                        <option value="rusak">Rusak</option>
                        <option value="dihapus">Dihapus</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Kondisi</label>
                    <select name="kondisi" id="editUnitKondisi" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-indigo-500 outline-none">
                        <option value="baik">Baik</option>
                        <option value="rusak ringan">Rusak Ringan</option>
                        <option value="rusak berat">Rusak Berat</option>
                    </select>
                </div>
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Catatan</label>
                <input type="text" name="catatan" id="editUnitCatatan" maxlength="255" class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm focus:border-indigo-500 outline-none">
            </div>

            <div class="pt-3 border-t border-slate-100 flex justify-end gap-2">
                <button type="button" onclick="window.RplInv.closeModal('editUnitModal')" class="rounded-xl border border-slate-200 px-4 py-2 text-sm font-semibold text-slate-700">Batal</button>
                <button type="submit" class="rounded-xl bg-indigo-600 hover:bg-indigo-700 px-5 py-2 text-sm font-semibold text-white">Simpan Perubahan</button>
            </div>
        </form>
    </div>
</div>

<script>
const CETAK_LABEL_URL = <?= json_encode(url('admin/cetak_label.php')) ?>;

document.addEventListener('DOMContentLoaded', () => {
    const lokSel = document.getElementById('filterUnitLokasi');
    const stSel = document.getElementById('filterUnitStatus');
    const applyFilter = window.RplInv.bindTableFilter('#searchUnit', '.unit-row', (row) => {
        const l = lokSel.value;
        const s = stSel.value;
        return (!l || row.dataset.lokasi === l) && (!s || row.dataset.status === s);
    });
    lokSel?.addEventListener('change', () => applyFilter && applyFilter());
    stSel?.addEventListener('change', () => applyFilter && applyFilter());
    if (document.getElementById('searchUnit').value.trim() !== '') {
        applyFilter && applyFilter();
    }

    // Sinkron default prefix pada tambah 1 unit
    const singleSel = document.getElementById('singleModelSel');
    singleSel?.addEventListener('change', () => {
        const opt = singleSel.options[singleSel.selectedIndex];
        if (opt?.dataset?.prefix) document.getElementById('singlePrefixSel').value = opt.dataset.prefix;
        if (opt?.dataset?.tingkat) document.getElementById('singleTingkatSel').value = opt.dataset.tingkat;
    });
    singleSel?.dispatchEvent(new Event('change'));

    // Checkbox pilih unit untuk cetak stiker
    const selectAll = document.getElementById('selectAllUnits');
    const cbs = document.querySelectorAll('.unit-cb');
    function updatePrintBtn() {
        const cnt = document.querySelectorAll('.unit-cb:checked').length;
        document.getElementById('btnPrintUnitLabel').textContent = cnt > 0 ? `Cetak Stiker QR (${cnt})` : 'Cetak Stiker QR';
    }
    selectAll?.addEventListener('change', () => {
        document.querySelectorAll('.unit-row').forEach((row) => {
            if (!row.classList.contains('hidden')) {
                const cb = row.querySelector('.unit-cb');
                if (cb) cb.checked = selectAll.checked;
            }
        });
        updatePrintBtn();
    });
    cbs.forEach((cb) => cb.addEventListener('change', updatePrintBtn));

    // Kamera scan QR untuk mencari unit cepat
    const camCtrl = window.RplInv.initFieldCameraScanner('unitCameraBtn', 'searchUnit', 'unitCameraBox', 'unitQrReader');
    document.getElementById('searchUnit')?.addEventListener('focus', () => applyFilter && applyFilter());
});

function printSelectedUnits() {
    const ids = Array.from(document.querySelectorAll('.unit-cb:checked')).map((c) => c.value);
    if (ids.length > 0) {
        window.location.href = `${CETAK_LABEL_URL}?unit_ids=${encodeURIComponent(ids.join(','))}`;
    } else {
        window.location.href = CETAK_LABEL_URL;
    }
}

function openEditUnitModal(u) {
    document.getElementById('editUnitTitle').textContent = 'Edit Unit: ' + u.kode_aset;
    document.getElementById('editUnitId').value = u.id_unit;
    document.getElementById('editUnitKode').value = u.kode_aset;
    document.getElementById('editUnitSn').value = u.nomor_seri || '';
    document.getElementById('editUnitTahun').value = u.tahun_perolehan || '';
    document.getElementById('editUnitLokasi').value = u.lokasi || '';
    document.getElementById('editUnitMeja').value = u.kode_meja || '';
    document.getElementById('editUnitTingkat').value = u.tingkat_label || 'unit';
    document.getElementById('editUnitStatus').value = u.status_unit || 'tersedia';
    document.getElementById('editUnitKondisi').value = u.kondisi || 'baik';
    document.getElementById('editUnitCatatan').value = u.catatan || '';
    window.RplInv.openModal('editUnitModal');
}
</script>

<?php require __DIR__ . '/../partials/footer.php'; ?>
