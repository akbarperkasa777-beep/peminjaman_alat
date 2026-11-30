<?php
/**
 * Manajemen Alat & Generate Massal Unit Aset Dua Lapis (Admin Only)
 * - Lapisan 1: Model/Jenis Alat (`alat`) dengan Barcode Pabrik (`uq_alat_barcode`) & `v_inventaris_alat`
 * - Lapisan 2: Generate Unit Fisik Berurutan (`alat_unit` via `aset_counter` monotonik)
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/aset_service.php';

$user = requireRole('admin');
$pdo  = getDB();

if (isPost()) {
    if (!verifyCsrf()) {
        setFlash('error', 'Token CSRF tidak valid.');
        redirect('admin/alat.php');
    }

    $action = (string) ($_POST['action'] ?? '');

    try {
        if ($action === 'create') {
            $idKategori      = (int) ($_POST['id_kategori'] ?? 0);
            $kodeAlat        = strtoupper(trim((string) ($_POST['kode_alat'] ?? '')));
            $kodeAsetPrefix  = strtoupper(preg_replace('/[^A-Z0-9]/', '', strtoupper(trim((string) ($_POST['kode_aset_prefix'] ?? '')))) ?? '');
            $barcode         = trim((string) ($_POST['barcode'] ?? ''));
            $namaAlat        = trim((string) ($_POST['nama_alat'] ?? ''));
            $stok            = (int) ($_POST['stok'] ?? 0);
            $kondisi         = (string) ($_POST['kondisi'] ?? 'baik');
            $tingkatLabel    = (string) ($_POST['tingkat_pelabelan'] ?? 'unit');
            $keterangan      = trim((string) ($_POST['keterangan'] ?? ''));

            if ($idKategori <= 0 || $kodeAlat === '' || $namaAlat === '') {
                throw new RuntimeException('Kategori, kode alat, dan nama alat wajib diisi.');
            }
            if ($stok < 0) {
                throw new RuntimeException('Stok alat tidak boleh negatif.');
            }
            if (!in_array($kondisi, ['baik', 'rusak ringan', 'rusak berat'], true)) {
                throw new RuntimeException('Kondisi alat tidak valid.');
            }
            if (!in_array($tingkatLabel, ['unit', 'bendera', 'boks'], true)) {
                $tingkatLabel = 'unit';
            }

            if ($kodeAsetPrefix === '') {
                $qKat = $pdo->prepare('SELECT kode_kategori FROM kategori WHERE id_kategori = ?');
                $qKat->execute([$idKategori]);
                $kodeAsetPrefix = (string) ($qKat->fetchColumn() ?: 'PC');
            }

            // Validasi keunikan barcode pabrik/model (fallback otomatis oleh trg_alat_bi_barcode jika kosong)
            $effectiveBarcode = $barcode !== '' ? $barcode : $kodeAlat;
            $cekBarcode = $pdo->prepare('SELECT id_alat FROM alat WHERE barcode = ? LIMIT 1');
            $cekBarcode->execute([$effectiveBarcode]);
            if ($cekBarcode->fetch()) {
                throw new RuntimeException("Barcode pabrik/model \"{$effectiveBarcode}\" sudah digunakan oleh alat lain.");
            }

            $stmt = $pdo->prepare(
                'INSERT INTO alat (id_kategori, kode_alat, kode_aset_prefix, barcode, nama_alat, stok, kondisi, tingkat_pelabelan, keterangan)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $idKategori,
                $kodeAlat,
                substr($kodeAsetPrefix, 0, 10),
                $barcode !== '' ? $barcode : null,
                $namaAlat,
                $stok,
                $kondisi,
                $tingkatLabel,
                $keterangan !== '' ? $keterangan : null,
            ]);

            catatLog($pdo, $user['id_user'], 'TAMBAH ALAT', "Menambahkan model {$kodeAlat} - {$namaAlat} (prefix={$kodeAsetPrefix}, barcode={$effectiveBarcode}, stok={$stok})");
            setFlash('success', "Model alat \"{$namaAlat}\" berhasil ditambahkan (Barcode Model: {$effectiveBarcode}).");
        } elseif ($action === 'generate_units') {
            $created = generateBatchUnits($pdo, $_POST, (int) $user['id_user']);
            $_SESSION['last_unit_batch_ids']   = array_column($created, 'id_unit');
            $_SESSION['last_unit_batch_label'] = $created[0]['kode_aset'] . ' s.d. ' . $created[count($created) - 1]['kode_aset'];

            setFlash(
                'success',
                sprintf(
                    '%d unit fisik berhasil di-generate (%s s.d. %s). Klik tombol Cetak Stiker QR untuk mencetak label!',
                    count($created),
                    $created[0]['kode_aset'],
                    $created[count($created) - 1]['kode_aset']
                )
            );
        } elseif ($action === 'update') {
            $idAlat          = (int) ($_POST['id_alat'] ?? 0);
            $idKategori      = (int) ($_POST['id_kategori'] ?? 0);
            $kodeAlat        = strtoupper(trim((string) ($_POST['kode_alat'] ?? '')));
            $kodeAsetPrefix  = strtoupper(preg_replace('/[^A-Z0-9]/', '', strtoupper(trim((string) ($_POST['kode_aset_prefix'] ?? '')))) ?? '');
            $barcode         = trim((string) ($_POST['barcode'] ?? ''));
            $namaAlat        = trim((string) ($_POST['nama_alat'] ?? ''));
            $stok            = (int) ($_POST['stok'] ?? 0);
            $kondisi         = (string) ($_POST['kondisi'] ?? 'baik');
            $tingkatLabel    = (string) ($_POST['tingkat_pelabelan'] ?? 'unit');
            $keterangan      = trim((string) ($_POST['keterangan'] ?? ''));

            if ($idAlat <= 0 || $idKategori <= 0 || $kodeAlat === '' || $namaAlat === '') {
                throw new RuntimeException('Data alat tidak lengkap.');
            }
            if (!in_array($kondisi, ['baik', 'rusak ringan', 'rusak berat'], true)) {
                throw new RuntimeException('Kondisi alat tidak valid.');
            }
            if (!in_array($tingkatLabel, ['unit', 'bendera', 'boks'], true)) {
                $tingkatLabel = 'unit';
            }

            $effectiveBarcode = $barcode !== '' ? $barcode : $kodeAlat;
            $cekBarcode = $pdo->prepare('SELECT id_alat FROM alat WHERE barcode = ? AND id_alat <> ? LIMIT 1');
            $cekBarcode->execute([$effectiveBarcode, $idAlat]);
            if ($cekBarcode->fetch()) {
                throw new RuntimeException("Barcode \"{$effectiveBarcode}\" sudah dipakai alat lain.");
            }

            $stmt = $pdo->prepare(
                'UPDATE alat
                 SET id_kategori = ?, kode_alat = ?, kode_aset_prefix = ?, barcode = ?, nama_alat = ?, stok = ?, kondisi = ?, tingkat_pelabelan = ?, keterangan = ?
                 WHERE id_alat = ?'
            );
            $stmt->execute([
                $idKategori,
                $kodeAlat,
                $kodeAsetPrefix !== '' ? substr($kodeAsetPrefix, 0, 10) : null,
                $effectiveBarcode,
                $namaAlat,
                $stok,
                $kondisi,
                $tingkatLabel,
                $keterangan !== '' ? $keterangan : null,
                $idAlat,
            ]);

            catatLog($pdo, $user['id_user'], 'EDIT ALAT', "Memperbarui alat ID={$idAlat} ({$kodeAlat} - {$namaAlat}, stok={$stok})");
            setFlash('success', "Data model alat \"{$namaAlat}\" berhasil diperbarui.");
        } elseif ($action === 'delete') {
            $idAlat = (int) ($_POST['id_alat'] ?? 0);
            $q = $pdo->prepare('SELECT kode_alat, nama_alat FROM alat WHERE id_alat = ?');
            $q->execute([$idAlat]);
            $alatRow = $q->fetch();
            if (!$alatRow) {
                throw new RuntimeException('Alat tidak ditemukan.');
            }

            $del = $pdo->prepare('DELETE FROM alat WHERE id_alat = ?');
            $del->execute([$idAlat]);

            catatLog($pdo, $user['id_user'], 'HAPUS ALAT', "Menghapus alat {$alatRow['kode_alat']} - {$alatRow['nama_alat']}");
            setFlash('success', "Alat \"{$alatRow['nama_alat']}\" berhasil dihapus.");
        }
    } catch (PDOException $e) {
        setFlash('error', extractSqlErrorMessage($e));
    } catch (RuntimeException $e) {
        setFlash('error', $e->getMessage());
    }

    redirect('admin/alat.php');
}

// Ringkasan dan daftar inventaris dari view v_inventaris_alat + kolom layer 2
$ringkasan = $pdo->query(
    'SELECT COUNT(*) AS jenis,
            COALESCE(SUM(stok_tersedia), 0) AS tersedia,
            COALESCE(SUM(sedang_dipinjam), 0) AS dipinjam,
            COALESCE(SUM(total_aset), 0) AS total_aset
     FROM v_inventaris_alat'
)->fetch();

$unitTotalCount = (int) $pdo->query('SELECT COUNT(*) FROM alat_unit WHERE status_unit <> "dihapus"')->fetchColumn();

$alatList = $pdo->query(
    'SELECT v.*, a.id_kategori, a.kode_aset_prefix, a.tingkat_pelabelan, a.keterangan,
            k.kode_kategori, k.warna_strip,
            COUNT(CASE WHEN u.status_unit <> "dihapus" THEN u.id_unit END) AS jumlah_unit_terdaftar,
            COUNT(CASE WHEN u.status_unit = "tersedia" THEN u.id_unit END) AS jumlah_unit_tersedia
     FROM v_inventaris_alat v
     JOIN alat a ON v.id_alat = a.id_alat
     JOIN kategori k ON a.id_kategori = k.id_kategori
     LEFT JOIN alat_unit u ON a.id_alat = u.id_alat
     GROUP BY v.id_alat
     ORDER BY v.kode_alat ASC'
)->fetchAll();

$kategoriList = $pdo->query('SELECT id_kategori, nama_kategori, kode_kategori, warna_strip FROM kategori ORDER BY nama_kategori ASC')->fetchAll();
$nextNumbersMap = fetchNextNumbersByPrefix($pdo);

$lastUnitBatchIds   = $_SESSION['last_unit_batch_ids'] ?? [];
$lastUnitBatchLabel = $_SESSION['last_unit_batch_label'] ?? '';

$nextCodeNum   = (int) ($pdo->query('SELECT COALESCE(MAX(id_alat), 0) + 1 FROM alat')->fetchColumn());
$suggestedCode = sprintf('ALT-%03d', $nextCodeNum);

$pageTitle     = 'Inventaris Model & Generate Unit Aset';
$pageSubtitle  = 'Lapisan 1 (Model/Jenis + Barcode Pabrik) & Generator Lapisan 2 (Unit Fisik Monotonik SMK PGRI 2 Ponorogo)';
$activeMenu    = 'alat';
$needQrScanner = true;

require __DIR__ . '/../partials/header.php';
require __DIR__ . '/../partials/sidebar.php';
?>

<!-- Ringkasan Dua Lapis -->
<div class="grid grid-cols-2 lg:grid-cols-5 gap-4 mb-6">
    <div class="rounded-2xl bg-white border border-slate-200/80 p-4">
        <div class="text-xs font-semibold text-slate-500 uppercase">Model / Jenis Alat</div>
        <div class="mt-1 text-2xl font-extrabold text-slate-900"><?= (int) $ringkasan['jenis'] ?></div>
    </div>
    <div class="rounded-2xl bg-white border border-slate-200/80 p-4">
        <div class="text-xs font-semibold text-emerald-600 uppercase">Stok Tersedia</div>
        <div class="mt-1 text-2xl font-extrabold text-emerald-700"><?= (int) $ringkasan['tersedia'] ?> <span class="text-xs font-medium">unit</span></div>
    </div>
    <div class="rounded-2xl bg-white border border-slate-200/80 p-4">
        <div class="text-xs font-semibold text-sky-600 uppercase">Sedang Dipinjam</div>
        <div class="mt-1 text-2xl font-extrabold text-sky-700"><?= (int) $ringkasan['dipinjam'] ?> <span class="text-xs font-medium">unit</span></div>
    </div>
    <div class="rounded-2xl bg-white border border-slate-200/80 p-4">
        <div class="text-xs font-semibold text-indigo-600 uppercase">Total Aset Model</div>
        <div class="mt-1 text-2xl font-extrabold text-indigo-700"><?= (int) $ringkasan['total_aset'] ?> <span class="text-xs font-medium">unit</span></div>
    </div>
    <div class="col-span-2 lg:col-span-1 rounded-2xl bg-gradient-to-br from-indigo-600 to-cyan-600 text-white p-4">
        <div class="text-xs font-semibold text-indigo-100 uppercase">Unit Berlabel QR</div>
        <div class="mt-1 flex items-baseline justify-between">
            <span class="text-2xl font-extrabold"><?= $unitTotalCount ?></span>
            <a href="<?= e(url('admin/unit_alat.php')) ?>" class="text-xs font-semibold underline text-white/90 hover:text-white">Daftar Unit &rarr;</a>
        </div>
    </div>
</div>

<!-- Banner Shortcut Cetak Stiker QR Hasil Generate Unit Terakhir -->
<?php if (!empty($lastUnitBatchIds) && is_array($lastUnitBatchIds)): ?>
    <div class="mb-5 rounded-2xl border border-indigo-200 bg-gradient-to-r from-indigo-50 to-cyan-50 p-4 flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-3">
            <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-indigo-600 text-white shrink-0">
                <i data-lucide="qr-code" class="w-5 h-5"></i>
            </span>
            <div>
                <div class="text-sm font-bold text-indigo-950">
                    Unit Baru Siap Dicetak: <?= count($lastUnitBatchIds) ?> Stiker (<?= e($lastUnitBatchLabel) ?>)
                </div>
                <p class="text-xs text-indigo-700">Cetak stiker QR + kode aset SMK PGRI 2 Ponorogo sekarang (50×25 mm, 30×15 mm, atau label bendera 20×50 mm).</p>
            </div>
        </div>
        <a href="<?= e(url('admin/cetak_label.php?batch_unit=1')) ?>" class="inline-flex items-center gap-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 px-4 py-2 text-xs font-semibold text-white shadow-sm transition">
            <i data-lucide="printer" class="w-4 h-4"></i>
            <span>Cetak <?= count($lastUnitBatchIds) ?> Stiker Label</span>
        </a>
    </div>
<?php endif; ?>

<!-- Toolbar Filter & Aksi -->
<div class="flex flex-wrap items-center justify-between gap-3 mb-5">
    <div class="flex flex-wrap items-center gap-2.5 flex-1">
        <div class="relative min-w-[240px] flex-1 max-w-md">
            <i data-lucide="search" class="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2"></i>
            <input type="text" id="searchAlat" placeholder="Cari model alat, kode, prefix, atau barcode pabrik..." class="w-full rounded-xl border border-slate-200 bg-white pl-10 pr-4 py-2.5 text-sm focus:border-indigo-500 focus:ring-4 focus:ring-indigo-500/10 outline-none">
        </div>
        <select id="filterKategori" class="rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-sm text-slate-700 outline-none focus:border-indigo-500">
            <option value="">Semua Kategori</option>
            <?php foreach ($kategoriList as $k): ?>
                <option value="<?= e($k['nama_kategori']) ?>"><?= e($k['nama_kategori']) ?></option>
            <?php endforeach; ?>
        </select>
        <select id="filterKondisi" class="rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-sm text-slate-700 outline-none focus:border-indigo-500">
            <option value="">Semua Kondisi</option>
            <option value="baik">Baik</option>
            <option value="rusak ringan">Rusak Ringan</option>
            <option value="rusak berat">Rusak Berat</option>
        </select>
    </div>

    <div class="flex flex-wrap items-center gap-2">
        <a href="<?= e(url('admin/cetak_label.php')) ?>" class="inline-flex items-center gap-2 rounded-xl border border-slate-300 bg-white hover:bg-slate-50 px-3.5 py-2.5 text-sm font-semibold text-slate-700 transition">
            <i data-lucide="printer" class="w-4 h-4 text-indigo-600"></i>
            <span>Cetak Stiker QR</span>
        </a>

        <button
            type="button"
            onclick="openGenerateUnitsModal()"
            class="inline-flex items-center gap-2 rounded-xl border border-indigo-200 bg-indigo-50 hover:bg-indigo-100 px-3.5 py-2.5 text-sm font-semibold text-indigo-700 transition"
        >
            <i data-lucide="layers" class="w-4 h-4"></i>
            <span>Generate Unit Aset</span>
        </button>

        <button
            type="button"
            onclick="openAddAlatModal()"
            class="inline-flex items-center gap-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 px-4 py-2.5 text-sm font-semibold text-white shadow-md shadow-indigo-600/20 transition"
        >
            <i data-lucide="plus-circle" class="w-4 h-4"></i>
            <span>Tambah Model Alat</span>
        </button>
    </div>
</div>

<!-- Tabel Inventaris Model (Layer 1) -->
<div class="rounded-2xl bg-white border border-slate-200/80 shadow-xs overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full text-sm text-left">
            <thead class="bg-slate-50 text-xs uppercase text-slate-500 border-b border-slate-100">
                <tr>
                    <th class="px-5 py-3.5 font-semibold">Kode Model &amp; Barcode Pabrik</th>
                    <th class="px-5 py-3.5 font-semibold">Nama Model Alat</th>
                    <th class="px-5 py-3.5 font-semibold">Kategori &amp; Pelabelan</th>
                    <th class="px-5 py-3.5 font-semibold">Kondisi</th>
                    <th class="px-4 py-3.5 font-semibold text-center">Tersedia</th>
                    <th class="px-4 py-3.5 font-semibold text-center">Dipinjam</th>
                    <th class="px-4 py-3.5 font-semibold text-center">Unit Fisik (QR)</th>
                    <th class="px-5 py-3.5 font-semibold text-right">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                <?php foreach ($alatList as $a): ?>
                    <?php $prefixEff = $a['kode_aset_prefix'] ?: ($a['kode_kategori'] ?: 'PC'); ?>
                    <tr
                        class="alat-row hover:bg-slate-50/80 transition"
                        data-kategori="<?= e($a['nama_kategori']) ?>"
                        data-kondisi="<?= e($a['kondisi']) ?>"
                        data-search="<?= e(strtolower($a['kode_alat'] . ' ' . $prefixEff . ' ' . ($a['barcode'] ?? '') . ' ' . $a['nama_alat'] . ' ' . $a['nama_kategori'])) ?>"
                    >
                        <td class="px-5 py-3.5">
                            <div class="flex items-center gap-1.5">
                                <span class="font-mono-code text-xs font-bold text-slate-900"><?= e($a['kode_alat']) ?></span>
                                <span class="rounded px-1.5 py-0.5 font-mono-code text-[10px] font-bold text-white" style="background-color: <?= e($a['warna_strip']) ?>;">
                                    <?= e($prefixEff) ?>
                                </span>
                            </div>
                            <div class="mt-1 inline-flex items-center gap-1 rounded bg-slate-100 px-1.5 py-0.5 font-mono-code text-[11px] text-slate-600" title="Barcode Pabrik / Model">
                                <i data-lucide="barcode" class="w-3 h-3"></i>
                                <?= e($a['barcode'] ?: $a['kode_alat']) ?>
                            </div>
                        </td>
                        <td class="px-5 py-3.5">
                            <div class="font-semibold text-slate-900"><?= e($a['nama_alat']) ?></div>
                            <?php if (!empty($a['keterangan'])): ?>
                                <div class="text-xs text-slate-400 truncate max-w-xs"><?= e($a['keterangan']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td class="px-5 py-3.5">
                            <div class="text-slate-800 font-medium"><?= e($a['nama_kategori']) ?></div>
                            <div class="mt-0.5"><?= tingkatLabelBadge($a['tingkat_pelabelan']) ?></div>
                        </td>
                        <td class="px-5 py-3.5"><?= kondisiBadge($a['kondisi']) ?></td>
                        <td class="px-4 py-3.5 text-center">
                            <span class="inline-flex min-w-[36px] justify-center rounded-lg px-2 py-1 text-xs font-bold <?= (int) $a['stok_tersedia'] > 0 ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-700' ?>">
                                <?= (int) $a['stok_tersedia'] ?>
                            </span>
                        </td>
                        <td class="px-4 py-3.5 text-center">
                            <span class="inline-flex min-w-[36px] justify-center rounded-lg bg-sky-50 px-2 py-1 text-xs font-bold text-sky-700">
                                <?= (int) $a['sedang_dipinjam'] ?>
                            </span>
                        </td>
                        <td class="px-4 py-3.5 text-center">
                            <a
                                href="<?= e(url('admin/unit_alat.php?id_alat=' . (int) $a['id_alat'])) ?>"
                                class="inline-flex items-center gap-1 rounded-lg border border-indigo-200 bg-indigo-50/70 hover:bg-indigo-100 px-2.5 py-1 text-xs font-bold text-indigo-700 transition"
                                title="Kelola unit berlabel QR untuk model ini"
                            >
                                <i data-lucide="qr-code" class="w-3.5 h-3.5"></i>
                                <span><?= (int) $a['jumlah_unit_terdaftar'] ?> unit</span>
                            </a>
                        </td>
                        <td class="px-5 py-3.5 text-right whitespace-nowrap">
                            <div class="inline-flex items-center justify-end gap-1.5">
                                <button
                                    type="button"
                                    onclick='openGenerateUnitsForModel(<?= (int) $a['id_alat'] ?>, <?= json_encode($prefixEff) ?>, <?= json_encode($a['tingkat_pelabelan']) ?>)'
                                    class="rounded-lg border border-indigo-200 bg-indigo-50 hover:bg-indigo-100 px-2.5 py-1.5 text-xs font-semibold text-indigo-700 transition"
                                    title="Generate Unit Fisik Berurutan"
                                >
                                    +Unit
                                </button>
                                <button
                                    type="button"
                                    onclick='openEditAlatModal(<?= json_encode([
                                        'id_alat'           => (int) $a['id_alat'],
                                        'id_kategori'       => (int) $a['id_kategori'],
                                        'kode_alat'         => $a['kode_alat'],
                                        'kode_aset_prefix'  => $prefixEff,
                                        'barcode'           => $a['barcode'] ?? '',
                                        'nama_alat'         => $a['nama_alat'],
                                        'stok'              => (int) $a['stok_tersedia'],
                                        'kondisi'           => $a['kondisi'],
                                        'tingkat_pelabelan' => $a['tingkat_pelabelan'],
                                        'keterangan'        => $a['keterangan'] ?? '',
                                    ], JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'
                                    class="rounded-lg border border-slate-200 bg-white hover:bg-slate-50 px-2.5 py-1.5 text-xs font-semibold text-slate-700 transition"
                                >
                                    Edit
                                </button>
                                <form method="POST" class="inline" onsubmit="return confirm('Hapus model alat <?= e($a['nama_alat']) ?>? Model yang memiliki transaksi atau unit fisik tidak bisa dihapus.');">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id_alat" value="<?= (int) $a['id_alat'] ?>">
                                    <button type="submit" class="rounded-lg border border-rose-200 bg-rose-50 hover:bg-rose-100 px-2.5 py-1.5 text-xs font-semibold text-rose-700 transition">
                                        Hapus
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <tr data-empty-filter class="hidden">
                    <td colspan="8" class="px-5 py-8 text-center text-sm text-slate-400">Tidak ada model alat yang cocok dengan filter.</td>
                </tr>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal Tambah / Edit Model Alat (Layer 1) -->
<div id="alatModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/60 backdrop-blur-xs p-4 overflow-y-auto">
    <div class="bg-white rounded-2xl shadow-2xl border border-slate-200 w-full max-w-xl overflow-hidden my-8">
        <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
            <h3 id="alatModalTitle" class="text-base font-bold text-slate-900">Tambah Model Alat Baru</h3>
            <button type="button" onclick="closeAlatModal()" class="text-slate-400 hover:text-slate-600 p-1">
                <i data-lucide="x" class="w-5 h-5"></i>
            </button>
        </div>
        <form method="POST" id="alatForm" class="p-6 space-y-4">
            <?= csrfField() ?>
            <input type="hidden" name="action" id="alatAction" value="create">
            <input type="hidden" name="id_alat" id="alatId" value="">

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Kode Model Alat *</label>
                    <input type="text" name="kode_alat" id="alatKode" required maxlength="20" placeholder="<?= e($suggestedCode) ?>" class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm font-mono-code uppercase focus:border-indigo-500 outline-none">
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Kategori *</label>
                    <select name="id_kategori" id="alatKategori" required class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-indigo-500 outline-none">
                        <?php foreach ($kategoriList as $k): ?>
                            <option value="<?= (int) $k['id_kategori'] ?>" data-prefix="<?= e($k['kode_kategori'] ?: 'PC') ?>">
                                <?= e($k['nama_kategori']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Prefix Kode Aset Unit *</label>
                    <select name="kode_aset_prefix" id="alatPrefix" class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm font-mono-code focus:border-indigo-500 outline-none">
                        <?php foreach (ASSET_CATEGORY_PREFIXES as $pfx => $desc): ?>
                            <option value="<?= e($pfx) ?>"><?= e($pfx) ?> — <?= e($desc) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Tingkat Pelabelan *</label>
                    <select name="tingkat_pelabelan" id="alatTingkat" class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-indigo-500 outline-none">
                        <option value="unit">Per Unit (Aset Bernilai / Perangkat)</option>
                        <option value="bendera">Label Bendera (Kabel / Adaptor)</option>
                        <option value="boks">Boks / Massal (Habis Pakai)</option>
                    </select>
                </div>

                <!-- Input Barcode Pabrik/Model (USB & Kamera) -->
                <div class="sm:col-span-2">
                    <label class="block text-xs font-semibold text-slate-700 mb-1">
                        Barcode Pabrik / Model
                        <span class="font-normal text-slate-400">(Scan barcode kemasan/pabrik; kosongkan untuk otomatis mengikuti Kode Model)</span>
                    </label>
                    <div class="flex gap-2">
                        <div class="relative flex-1">
                            <i data-lucide="scan-barcode" class="w-4 h-4 text-indigo-500 absolute left-3.5 top-1/2 -translate-y-1/2"></i>
                            <input
                                type="text"
                                name="barcode"
                                id="alatBarcode"
                                maxlength="30"
                                placeholder="Scan barcode pabrik atau ketik manual..."
                                class="w-full rounded-xl border border-slate-300 bg-indigo-50/30 pl-10 pr-4 py-2.5 text-sm font-mono-code focus:bg-white focus:border-indigo-500 outline-none"
                            >
                        </div>
                        <button type="button" id="alatCameraScanBtn" class="inline-flex items-center gap-1.5 rounded-xl border border-slate-300 bg-white hover:bg-slate-50 px-3.5 py-2.5 text-xs font-semibold text-slate-700 shrink-0">
                            <i data-lucide="camera" class="w-4 h-4 text-indigo-600"></i>
                            <span>Scan Kamera</span>
                        </button>
                    </div>
                    <div id="alatCameraBox" class="hidden mt-3 rounded-xl border border-indigo-200 bg-slate-950 p-2">
                        <div id="alatQrReader" class="w-full overflow-hidden rounded-lg"></div>
                    </div>
                </div>

                <div class="sm:col-span-2">
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Nama Model Alat *</label>
                    <input type="text" name="nama_alat" id="alatNama" required maxlength="100" placeholder="Contoh: PC Kantor Core i5, Router MikroTik RB941..." class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-indigo-500 outline-none">
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Stok Tersedia (Model) *</label>
                    <input type="number" name="stok" id="alatStok" min="0" required value="0" class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-indigo-500 outline-none">
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Kondisi Umum *</label>
                    <select name="kondisi" id="alatKondisi" required class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-indigo-500 outline-none">
                        <option value="baik">Baik</option>
                        <option value="rusak ringan">Rusak Ringan</option>
                        <option value="rusak berat">Rusak Berat</option>
                    </select>
                </div>

                <div class="sm:col-span-2">
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Keterangan</label>
                    <input type="text" name="keterangan" id="alatKeterangan" maxlength="255" placeholder="Spesifikasi umum model / merek..." class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-indigo-500 outline-none">
                </div>
            </div>

            <div class="pt-3 border-t border-slate-100 flex justify-end gap-2.5">
                <button type="button" onclick="closeAlatModal()" class="rounded-xl border border-slate-200 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Batal</button>
                <button type="submit" class="rounded-xl bg-indigo-600 hover:bg-indigo-700 px-5 py-2 text-sm font-semibold text-white">Simpan Model</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Generate Massal Unit Aset (Layer 2 Monotonik) -->
<div id="generateUnitsModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/60 backdrop-blur-xs p-4 overflow-y-auto">
    <div class="bg-white rounded-2xl shadow-2xl border border-slate-200 w-full max-w-4xl overflow-hidden my-6">
        <div class="px-6 py-4 border-b border-slate-100 bg-gradient-to-r from-indigo-50/80 to-cyan-50/70 flex items-center justify-between">
            <div class="flex items-center gap-3">
                <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-indigo-600 text-white">
                    <i data-lucide="layers" class="w-4 h-4"></i>
                </span>
                <div>
                    <h3 class="text-base font-bold text-slate-900">Generate Massal Unit Aset Fisik (Kode Unik Monotonik)</h3>
                    <p class="text-xs text-slate-500">Format kode aset: <code class="font-mono-code">PREFIX-0001</code> (tanpa ruang/tahun, nomor urut tidak pernah dipakai ulang)</p>
                </div>
            </div>
            <button type="button" onclick="window.RplInv.closeModal('generateUnitsModal')" class="text-slate-400 hover:text-slate-600 p-1">
                <i data-lucide="x" class="w-5 h-5"></i>
            </button>
        </div>

        <form method="POST" class="p-6 space-y-5">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="generate_units">

            <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
                <div class="lg:col-span-6 space-y-3.5">
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Model / Jenis Alat Induk *</label>
                        <select name="id_alat" id="genIdAlat" required class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-indigo-500 outline-none">
                            <?php foreach ($alatList as $a): ?>
                                <?php $pfx = $a['kode_aset_prefix'] ?: ($a['kode_kategori'] ?: 'PC'); ?>
                                <option value="<?= (int) $a['id_alat'] ?>" data-prefix="<?= e($pfx) ?>" data-tingkat="<?= e($a['tingkat_pelabelan']) ?>" data-nama="<?= e($a['nama_alat']) ?>">
                                    [<?= e($a['kode_alat']) ?>] <?= e($a['nama_alat']) ?> (Prefix: <?= e($pfx) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="grid grid-cols-3 gap-3">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Prefix Kategori *</label>
                            <select name="prefix" id="genPrefix" class="w-full rounded-xl border border-slate-300 px-3 py-2.5 text-sm font-mono-code font-bold focus:border-indigo-500 outline-none">
                                <?php foreach (ASSET_CATEGORY_PREFIXES as $pfx => $desc): ?>
                                    <option value="<?= e($pfx) ?>"><?= e($pfx) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Jumlah Unit *</label>
                            <input type="number" name="jumlah" id="genJumlah" min="1" max="200" value="20" required class="w-full rounded-xl border border-slate-300 px-3 py-2.5 text-sm font-bold focus:border-indigo-500 outline-none">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Digit Nomor</label>
                            <select name="digits" id="genDigits" class="w-full rounded-xl border border-slate-300 px-3 py-2.5 text-sm focus:border-indigo-500 outline-none">
                                <option value="4" selected>4 digit (0001)</option>
                                <option value="3">3 digit (001)</option>
                                <option value="5">5 digit (00001)</option>
                            </select>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Lokasi / Ruangan</label>
                            <input type="text" name="lokasi" id="genLokasi" maxlength="60" value="Lab RPL 1" placeholder="Contoh: Lab RPL 1" class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm focus:border-indigo-500 outline-none">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Tahun Perolehan</label>
                            <input type="number" name="tahun_perolehan" id="genTahun" min="2000" max="2099" value="<?= date('Y') ?>" class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm focus:border-indigo-500 outline-none">
                        </div>
                    </div>

                    <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-3 space-y-2.5">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Kode Kelompok / Meja</label>
                                <input type="text" name="kode_meja" id="genMeja" maxlength="30" value="RPL1-M" placeholder="Contoh: RPL1-M atau RPL1-M07" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm font-mono-code uppercase focus:border-indigo-500 outline-none">
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">No. Awal Meja (jika berurutan)</label>
                                <input type="number" name="meja_nomor_awal" id="genMejaAwal" min="1" value="1" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm focus:border-indigo-500 outline-none">
                            </div>
                        </div>
                        <label class="inline-flex items-center gap-2 text-xs text-slate-700 cursor-pointer">
                            <input type="checkbox" name="meja_berurutan" id="genMejaUrut" value="1" checked class="h-4 w-4 rounded border-slate-300 text-indigo-600">
                            <span>Penomoran meja berurutan (contoh: <code class="font-mono-code">RPL1-M01</code> s.d. <code class="font-mono-code">RPL1-M20</code>)</span>
                        </label>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Tingkat Pelabelan</label>
                            <select name="tingkat_label" id="genTingkat" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-indigo-500 outline-none">
                                <option value="unit">Per Unit</option>
                                <option value="bendera">Label Bendera</option>
                                <option value="boks">Boks / Massal</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Kondisi Awal</label>
                            <select name="kondisi" id="genKondisi" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-indigo-500 outline-none">
                                <option value="baik">Baik</option>
                                <option value="rusak ringan">Rusak Ringan</option>
                                <option value="rusak berat">Rusak Berat</option>
                            </select>
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Catatan Unit (opsional)</label>
                        <input type="text" name="catatan" maxlength="255" placeholder="Contoh: Pengadaan APBS / BOS 2026..." class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm focus:border-indigo-500 outline-none">
                    </div>

                    <label class="flex items-start gap-2.5 rounded-xl border border-emerald-200 bg-emerald-50/70 p-3 text-xs text-emerald-900 cursor-pointer">
                        <input type="checkbox" name="tambah_stok" value="1" checked class="mt-0.5 h-4 w-4 rounded border-emerald-400 text-emerald-600">
                        <span>Tambahkan jumlah unit yang di-generate ke stok model alat (<code class="font-mono-code">alat.stok + jumlah</code>) agar langsung siap dipinjam.</span>
                    </label>
                </div>

                <!-- Live Preview Penomoran Monotonik -->
                <div class="lg:col-span-6 flex flex-col">
                    <div class="flex items-center justify-between mb-2">
                        <span class="text-xs font-bold uppercase tracking-wider text-slate-600">Pratinjau Kode Aset (Monotonik)</span>
                        <span id="genPreviewBadge" class="rounded-full bg-indigo-100 px-2.5 py-0.5 text-xs font-bold text-indigo-700">20 unit</span>
                    </div>
                    <div class="mb-2.5 rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-xs text-slate-600" id="genCounterInfo"></div>

                    <div class="rounded-xl border border-slate-200 bg-slate-50/70 flex-1 overflow-hidden flex flex-col max-h-[380px]">
                        <div class="overflow-y-auto flex-1">
                            <table class="w-full text-xs text-left">
                                <thead class="bg-slate-100 text-slate-500 sticky top-0 border-b border-slate-200">
                                    <tr>
                                        <th class="px-3 py-2 font-semibold w-10">#</th>
                                        <th class="px-3 py-2 font-semibold">Kode Aset Unik</th>
                                        <th class="px-3 py-2 font-semibold">Model Alat</th>
                                        <th class="px-3 py-2 font-semibold">Lokasi / Meja</th>
                                    </tr>
                                </thead>
                                <tbody id="genPreviewBody" class="divide-y divide-slate-200/70 bg-white"></tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <div class="pt-4 border-t border-slate-100 flex flex-wrap items-center justify-between gap-3">
                <span class="text-xs text-slate-500">
                    <i data-lucide="shield-check" class="w-3.5 h-3.5 inline text-emerald-600"></i>
                    Transaksi atomik (<code class="font-mono-code">aset_counter FOR UPDATE</code>) mencegah duplikasi &amp; pengulangan nomor.
                </span>
                <div class="flex gap-2.5">
                    <button type="button" onclick="window.RplInv.closeModal('generateUnitsModal')" class="rounded-xl border border-slate-200 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Batal</button>
                    <button type="submit" class="inline-flex items-center gap-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 px-5 py-2 text-sm font-semibold text-white transition">
                        <i data-lucide="sparkles" class="w-4 h-4"></i>
                        <span>Generate Unit &amp; Simpan</span>
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

<script>
let alatCameraCtrl = null;
const NEXT_COUNTER_MAP = <?= json_encode($nextNumbersMap) ?>;

document.addEventListener('DOMContentLoaded', () => {
    const katFilter = document.getElementById('filterKategori');
    const konFilter = document.getElementById('filterKondisi');

    const applyFilter = window.RplInv.bindTableFilter('#searchAlat', '.alat-row', (row) => {
        const k = katFilter.value;
        const c = konFilter.value;
        return (!k || row.dataset.kategori === k) && (!c || row.dataset.kondisi === c);
    });
    katFilter?.addEventListener('change', () => applyFilter && applyFilter());
    konFilter?.addEventListener('change', () => applyFilter && applyFilter());

    // Sinkron default prefix saat ganti kategori di modal tambah model
    document.getElementById('alatKategori')?.addEventListener('change', (e) => {
        const opt = e.target.options[e.target.selectedIndex];
        const pfx = opt?.dataset?.prefix;
        if (pfx && document.getElementById('alatAction').value === 'create') {
            document.getElementById('alatPrefix').value = pfx;
        }
    });

    // Cegah USB barcode scanner langsung mensubmit form
    const barcodeInput = document.getElementById('alatBarcode');
    barcodeInput?.addEventListener('keydown', (e) => {
        if (e.key === 'Enter') {
            e.preventDefault();
            window.RplInv.showToast('info', 'Barcode pabrik terbaca: ' + (barcodeInput.value || '(kosong)'));
            document.getElementById('alatNama')?.focus();
        }
    });

    alatCameraCtrl = window.RplInv.initFieldCameraScanner(
        'alatCameraScanBtn',
        'alatBarcode',
        'alatCameraBox',
        'alatQrReader'
    );

    initGenerateUnitsPreview();
});

function initGenerateUnitsPreview() {
    const modelSel = document.getElementById('genIdAlat');
    const prefixSel = document.getElementById('genPrefix');
    const jumlahEl = document.getElementById('genJumlah');
    const digitsSel = document.getElementById('genDigits');
    const lokasiEl = document.getElementById('genLokasi');
    const mejaEl = document.getElementById('genMeja');
    const mejaAwalEl = document.getElementById('genMejaAwal');
    const mejaUrutEl = document.getElementById('genMejaUrut');
    const tingkatSel = document.getElementById('genTingkat');
    const bodyEl = document.getElementById('genPreviewBody');
    const badgeEl = document.getElementById('genPreviewBadge');
    const infoEl = document.getElementById('genCounterInfo');

    if (!modelSel || !bodyEl) return;

    modelSel.addEventListener('change', () => {
        const opt = modelSel.options[modelSel.selectedIndex];
        if (opt?.dataset?.prefix) prefixSel.value = opt.dataset.prefix;
        if (opt?.dataset?.tingkat) tingkatSel.value = opt.dataset.tingkat;
        renderPreview();
    });

    function renderPreview() {
        const opt = modelSel.options[modelSel.selectedIndex];
        const namaModel = opt?.dataset?.nama || 'Alat';
        const prefix = (prefixSel.value || 'PC').toUpperCase();
        const count = Math.max(1, Math.min(200, parseInt(jumlahEl.value || '1', 10)));
        const digits = parseInt(digitsSel.value || '4', 10);
        const startNum = parseInt(NEXT_COUNTER_MAP[prefix] || 1, 10);
        const lokasi = (lokasiEl.value || '').trim();
        const mejaBase = (mejaEl.value || '').trim().toUpperCase();
        const mejaAwal = Math.max(1, parseInt(mejaAwalEl.value || '1', 10));
        const mejaUrut = mejaUrutEl.checked;

        badgeEl.textContent = `${count} unit`;
        infoEl.innerHTML = `Nomor counter berikutnya untuk prefix <strong class="font-mono-code text-indigo-700">${prefix}</strong> dimulai dari <strong>#${startNum}</strong> (tidak mengulang nomor lama).`;

        const rows = [];
        for (let i = 0; i < count; i++) {
            const code = `${prefix}-${String(startNum + i).padStart(digits, '0')}`;
            let meja = mejaBase;
            if (mejaUrut && mejaBase !== '') {
                meja = `${mejaBase}${String(mejaAwal + i).padStart(2, '0')}`;
            }
            const locText = [lokasi, meja].filter(Boolean).join(' · ') || '-';
            rows.push(`
                <tr class="hover:bg-slate-50">
                    <td class="px-3 py-1.5 text-slate-400 font-mono-code">${i + 1}</td>
                    <td class="px-3 py-1.5 font-mono-code font-bold text-indigo-700">${code}</td>
                    <td class="px-3 py-1.5 font-medium text-slate-800">${escapeHtmlText(namaModel)}</td>
                    <td class="px-3 py-1.5 text-slate-600">${escapeHtmlText(locText)}</td>
                </tr>
            `);
        }
        bodyEl.innerHTML = rows.join('');
    }

    function escapeHtmlText(str) {
        return String(str).replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;');
    }

    [prefixSel, jumlahEl, digitsSel, lokasiEl, mejaEl, mejaAwalEl, mejaUrutEl].forEach((el) => {
        el.addEventListener('input', renderPreview);
        el.addEventListener('change', renderPreview);
    });

    renderPreview();
}

function openGenerateUnitsModal() {
    window.RplInv.openModal('generateUnitsModal');
    document.getElementById('genIdAlat')?.dispatchEvent(new Event('change'));
}

function openGenerateUnitsForModel(idAlat, prefix, tingkat) {
    const sel = document.getElementById('genIdAlat');
    sel.value = String(idAlat);
    document.getElementById('genPrefix').value = prefix || 'PC';
    document.getElementById('genTingkat').value = tingkat || 'unit';
    window.RplInv.openModal('generateUnitsModal');
    document.getElementById('genJumlah')?.dispatchEvent(new Event('input'));
}

function openAddAlatModal() {
    document.getElementById('alatModalTitle').textContent = 'Tambah Model Alat Baru';
    document.getElementById('alatAction').value = 'create';
    document.getElementById('alatId').value = '';
    document.getElementById('alatKode').value = <?= json_encode($suggestedCode) ?>;
    document.getElementById('alatBarcode').value = '';
    document.getElementById('alatNama').value = '';
    document.getElementById('alatStok').value = '0';
    document.getElementById('alatKondisi').value = 'baik';
    document.getElementById('alatTingkat').value = 'unit';
    document.getElementById('alatKeterangan').value = '';
    document.getElementById('alatKategori')?.dispatchEvent(new Event('change'));
    window.RplInv.openModal('alatModal');
    setTimeout(() => document.getElementById('alatBarcode')?.focus(), 100);
}

function openEditAlatModal(data) {
    document.getElementById('alatModalTitle').textContent = 'Edit Model Alat: ' + data.nama_alat;
    document.getElementById('alatAction').value = 'update';
    document.getElementById('alatId').value = data.id_alat;
    document.getElementById('alatKode').value = data.kode_alat;
    document.getElementById('alatKategori').value = data.id_kategori;
    document.getElementById('alatPrefix').value = data.kode_aset_prefix || 'PC';
    document.getElementById('alatTingkat').value = data.tingkat_pelabelan || 'unit';
    document.getElementById('alatBarcode').value = data.barcode || '';
    document.getElementById('alatNama').value = data.nama_alat;
    document.getElementById('alatStok').value = data.stok;
    document.getElementById('alatKondisi').value = data.kondisi;
    document.getElementById('alatKeterangan').value = data.keterangan || '';
    window.RplInv.openModal('alatModal');
}

function closeAlatModal() {
    alatCameraCtrl?.stop();
    window.RplInv.closeModal('alatModal');
}
</script>

<?php require __DIR__ . '/../partials/footer.php'; ?>
