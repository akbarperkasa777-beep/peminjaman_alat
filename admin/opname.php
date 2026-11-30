<?php
/**
 * Stock Opname & Verifikasi Unit Fisik (Scan QR / Kode Aset) - Admin Only
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$user = requireRole('admin');
$pdo  = getDB();

if (isPost()) {
    if (!verifyCsrf()) {
        setFlash('error', 'Token CSRF tidak valid.');
        redirect('admin/opname.php');
    }

    $action = (string) ($_POST['action'] ?? '');

    try {
        if ($action === 'start_session') {
            $lokasiTarget = trim((string) ($_POST['lokasi_target'] ?? ''));
            $catatan      = trim((string) ($_POST['catatan'] ?? ''));
            $kodeOpname   = 'OPN-' . date('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(2)), 0, 4));

            $stmt = $pdo->prepare(
                'INSERT INTO opname_sesi (kode_opname, id_admin, lokasi_target, catatan, status)
                 VALUES (?, ?, ?, ?, "berjalan")'
            );
            $stmt->execute([
                $kodeOpname,
                (int) $user['id_user'],
                $lokasiTarget !== '' ? substr($lokasiTarget, 0, 60) : null,
                $catatan !== '' ? substr($catatan, 0, 255) : null,
            ]);

            $newOpnameId = (int) $pdo->lastInsertId();
            catatLog($pdo, $user['id_user'], 'MULAI OPNAME', "Memulai sesi opname {$kodeOpname}" . ($lokasiTarget !== '' ? " (target: {$lokasiTarget})" : ''));
            setFlash('success', "Sesi opname {$kodeOpname} dimulai. Silakan scan QR/kode aset unit.");
            redirect('admin/opname.php?sesi=' . $newOpnameId);
        } elseif ($action === 'scan_unit') {
            $idOpname    = (int) ($_POST['id_opname'] ?? 0);
            $rawScan     = (string) ($_POST['kode_scan'] ?? '');
            $kodeScan    = extractAssetScanCode($rawScan);
            $hasil       = (string) ($_POST['hasil'] ?? 'cocok');
            $lokasiTemu  = trim((string) ($_POST['lokasi_ditemukan'] ?? ''));
            $kondisiTemu = (string) ($_POST['kondisi_ditemukan'] ?? 'baik');
            $catatan     = trim((string) ($_POST['catatan'] ?? ''));
            $sinkronUnit = !empty($_POST['sinkron_unit']);

            if ($idOpname <= 0 || $kodeScan === '') {
                throw new RuntimeException('Sesi opname dan kode aset wajib diisi.');
            }
            if (!in_array($hasil, ['cocok', 'pindah_lokasi', 'rusak', 'hilang'], true)) {
                throw new RuntimeException('Hasil opname tidak valid.');
            }
            if (!in_array($kondisiTemu, ['baik', 'rusak ringan', 'rusak berat'], true)) {
                throw new RuntimeException('Kondisi tidak valid.');
            }

            // Cari unit berdasar kode_aset atau nomor_seri
            $qUnit = $pdo->prepare(
                'SELECT id_unit, kode_aset, lokasi, kondisi, status_unit
                 FROM alat_unit
                 WHERE LOWER(kode_aset) = LOWER(?) OR LOWER(COALESCE(nomor_seri, "")) = LOWER(?)
                 LIMIT 1'
            );
            $qUnit->execute([$kodeScan, $kodeScan]);
            $unit = $qUnit->fetch();

            if (!$unit) {
                throw new RuntimeException("Unit dengan kode \"{$kodeScan}\" tidak terdaftar di tabel alat_unit.");
            }

            $lokFinal = $lokasiTemu !== '' ? substr($lokasiTemu, 0, 60) : $unit['lokasi'];

            $ins = $pdo->prepare(
                'INSERT INTO opname_detail (id_opname, id_unit, hasil, lokasi_ditemukan, kondisi_ditemukan, catatan)
                 VALUES (?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE
                    hasil = VALUES(hasil),
                    lokasi_ditemukan = VALUES(lokasi_ditemukan),
                    kondisi_ditemukan = VALUES(kondisi_ditemukan),
                    catatan = VALUES(catatan),
                    waktu_scan = CURRENT_TIMESTAMP()'
            );
            $ins->execute([
                $idOpname,
                (int) $unit['id_unit'],
                $hasil,
                $lokFinal,
                $kondisiTemu,
                $catatan !== '' ? substr($catatan, 0, 255) : null,
            ]);

            if ($sinkronUnit) {
                $newStatus = $unit['status_unit'];
                if ($hasil === 'rusak' && $kondisiTemu === 'rusak berat') {
                    $newStatus = 'rusak';
                } elseif ($hasil === 'hilang') {
                    $newStatus = 'maintenance';
                }
                $updU = $pdo->prepare('UPDATE alat_unit SET lokasi = ?, kondisi = ?, status_unit = ? WHERE id_unit = ?');
                $updU->execute([$lokFinal, $kondisiTemu, $newStatus, (int) $unit['id_unit']]);
            }

            setFlash('success', "Unit {$unit['kode_aset']} tercatat pada opname ({$hasil}).");
            redirect('admin/opname.php?sesi=' . $idOpname);
        } elseif ($action === 'finish_session') {
            $idOpname = (int) ($_POST['id_opname'] ?? 0);
            $upd = $pdo->prepare('UPDATE opname_sesi SET status = "selesai", tgl_selesai = NOW() WHERE id_opname = ?');
            $upd->execute([$idOpname]);

            $qKode = $pdo->prepare('SELECT kode_opname FROM opname_sesi WHERE id_opname = ?');
            $qKode->execute([$idOpname]);
            $kodeOp = (string) ($qKode->fetchColumn() ?: $idOpname);

            catatLog($pdo, $user['id_user'], 'SELESAI OPNAME', "Menyelesaikan sesi opname {$kodeOp}");
            setFlash('success', "Sesi opname {$kodeOp} telah diselesaikan.");
            redirect('admin/opname.php?sesi=' . $idOpname);
        }
    } catch (PDOException $e) {
        setFlash('error', extractSqlErrorMessage($e));
    } catch (RuntimeException $e) {
        setFlash('error', $e->getMessage());
    }

    redirect('admin/opname.php');
}

$sesiList = $pdo->query(
    'SELECT s.*, u.nama_lengkap AS admin_nama, COUNT(d.id_opname_detail) AS jumlah_scan
     FROM opname_sesi s
     JOIN users u ON s.id_admin = u.id_user
     LEFT JOIN opname_detail d ON s.id_opname = d.id_opname
     GROUP BY s.id_opname
     ORDER BY (s.status = "berjalan") DESC, s.id_opname DESC
     LIMIT 20'
)->fetchAll();

$activeSesiId = (int) ($_GET['sesi'] ?? ($sesiList[0]['id_opname'] ?? 0));
$activeSesi   = null;
foreach ($sesiList as $s) {
    if ((int) $s['id_opname'] === $activeSesiId) {
        $activeSesi = $s;
        break;
    }
}

$lokasiOptions = $pdo->query(
    'SELECT DISTINCT lokasi FROM alat_unit WHERE lokasi IS NOT NULL AND lokasi <> "" ORDER BY lokasi ASC'
)->fetchAll(PDO::FETCH_COLUMN);

$scannedRows   = [];
$unscannedRows = [];
$totalTarget   = 0;

if ($activeSesi) {
    $stmtScanned = $pdo->prepare(
        'SELECT d.*, v.kode_aset, v.nama_alat, v.nama_kategori, v.lokasi AS lokasi_tercatat, v.kode_meja, v.warna_strip
         FROM opname_detail d
         JOIN v_unit_aset v ON d.id_unit = v.id_unit
         WHERE d.id_opname = ?
         ORDER BY d.waktu_scan DESC'
    );
    $stmtScanned->execute([$activeSesiId]);
    $scannedRows = $stmtScanned->fetchAll();

    $targetSql = 'SELECT v.* FROM v_unit_aset v
                  WHERE v.status_unit <> "dihapus"
                    AND v.id_unit NOT IN (SELECT id_unit FROM opname_detail WHERE id_opname = ?)';
    $targetParams = [$activeSesiId];
    if (!empty($activeSesi['lokasi_target'])) {
        $targetSql .= ' AND v.lokasi = ?';
        $targetParams[] = $activeSesi['lokasi_target'];
    }
    $targetSql .= ' ORDER BY v.kode_aset ASC';
    $stmtUnscanned = $pdo->prepare($targetSql);
    $stmtUnscanned->execute($targetParams);
    $unscannedRows = $stmtUnscanned->fetchAll();

    $totalTarget = count($scannedRows) + count($unscannedRows);
}

$pageTitle     = 'Stock Opname Unit Aset';
$pageSubtitle  = 'Verifikasi keberadaan & kondisi unit fisik menggunakan scan QR / kode aset';
$activeMenu    = 'opname';
$needQrScanner = true;

require __DIR__ . '/../partials/header.php';
require __DIR__ . '/../partials/sidebar.php';
?>

<div class="grid grid-cols-1 xl:grid-cols-12 gap-6 items-start">
    <!-- Kolom Kiri: Buat / Pilih Sesi Opname -->
    <div class="xl:col-span-4 space-y-5">
        <div class="rounded-2xl bg-white border border-slate-200/80 p-5 shadow-xs">
            <h2 class="text-sm font-bold text-slate-900 mb-3 flex items-center gap-2">
                <i data-lucide="clipboard-check" class="w-4 h-4 text-indigo-600"></i>
                Mulai Sesi Opname Baru
            </h2>
            <form method="POST" class="space-y-3">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="start_session">

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Target Lokasi (opsional)</label>
                    <input type="text" name="lokasi_target" list="opnameLokasiList" placeholder="Kosongkan untuk semua lokasi..." class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm focus:border-indigo-500 outline-none">
                    <datalist id="opnameLokasiList">
                        <?php foreach ($lokasiOptions as $lo): ?>
                            <option value="<?= e($lo) ?>">
                        <?php endforeach; ?>
                    </datalist>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Catatan Sesi</label>
                    <input type="text" name="catatan" maxlength="255" placeholder="Contoh: Opname Akhir Semester Ganjil..." class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm focus:border-indigo-500 outline-none">
                </div>

                <button type="submit" class="w-full rounded-xl bg-indigo-600 hover:bg-indigo-700 py-2.5 text-sm font-semibold text-white transition">
                    + Buat Sesi Opname
                </button>
            </form>
        </div>

        <div class="rounded-2xl bg-white border border-slate-200/80 shadow-xs overflow-hidden">
            <div class="px-4 py-3 border-b border-slate-100 text-xs font-bold uppercase tracking-wider text-slate-500">
                Riwayat Sesi Opname
            </div>
            <div class="divide-y divide-slate-100 max-h-[380px] overflow-y-auto">
                <?php if (empty($sesiList)): ?>
                    <div class="p-6 text-center text-xs text-slate-400">Belum ada sesi opname.</div>
                <?php else: ?>
                    <?php foreach ($sesiList as $s): ?>
                        <?php $isCurrent = (int) $s['id_opname'] === $activeSesiId; ?>
                        <a href="<?= e(url('admin/opname.php?sesi=' . (int) $s['id_opname'])) ?>" class="block px-4 py-3 hover:bg-slate-50 transition <?= $isCurrent ? 'bg-indigo-50/70 border-l-4 border-indigo-600' : '' ?>">
                            <div class="flex items-center justify-between gap-2">
                                <span class="font-mono-code text-xs font-bold text-slate-900"><?= e($s['kode_opname']) ?></span>
                                <span class="rounded-full px-2 py-0.5 text-[10px] font-bold <?= $s['status'] === 'berjalan' ? 'bg-amber-100 text-amber-700' : 'bg-emerald-100 text-emerald-700' ?>">
                                    <?= e(ucfirst($s['status'])) ?>
                                </span>
                            </div>
                            <div class="mt-1 text-xs text-slate-600">
                                Target: <strong><?= e($s['lokasi_target'] ?: 'Semua Ruangan') ?></strong> · <?= (int) $s['jumlah_scan'] ?> discan
                            </div>
                            <div class="text-[11px] text-slate-400 mt-0.5"><?= e(formatTanggal($s['tgl_mulai'], true)) ?></div>
                        </a>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Kolom Kanan: Workspace Scan Opname -->
    <div class="xl:col-span-8 space-y-5">
        <?php if (!$activeSesi): ?>
            <div class="rounded-2xl bg-white border border-slate-200 p-10 text-center text-slate-400">
                <i data-lucide="scan-line" class="w-10 h-10 mx-auto mb-2 text-slate-300"></i>
                <p class="text-sm font-semibold text-slate-600">Pilih atau mulai sesi opname di panel kiri</p>
            </div>
        <?php else: ?>
            <?php
            $scannedCount = count($scannedRows);
            $pct = $totalTarget > 0 ? round(($scannedCount / $totalTarget) * 100) : 0;
            ?>
            <!-- Header Sesi & Progress -->
            <div class="rounded-2xl bg-white border border-slate-200/80 p-5 shadow-xs">
                <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                    <div>
                        <div class="flex items-center gap-2">
                            <h2 class="font-mono-code text-base font-extrabold text-slate-900"><?= e($activeSesi['kode_opname']) ?></h2>
                            <span class="rounded-full px-2.5 py-0.5 text-xs font-bold <?= $activeSesi['status'] === 'berjalan' ? 'bg-amber-100 text-amber-700' : 'bg-emerald-100 text-emerald-700' ?>">
                                <?= e(ucfirst($activeSesi['status'])) ?>
                            </span>
                        </div>
                        <p class="text-xs text-slate-500 mt-0.5">
                            Target: <strong><?= e($activeSesi['lokasi_target'] ?: 'Semua Lokasi') ?></strong>
                            <?= !empty($activeSesi['catatan']) ? ' · ' . e($activeSesi['catatan']) : '' ?>
                        </p>
                    </div>
                    <?php if ($activeSesi['status'] === 'berjalan'): ?>
                        <form method="POST" onsubmit="return confirm('Selesaikan sesi opname <?= e($activeSesi['kode_opname']) ?>?');">
                            <?= csrfField() ?>
                            <input type="hidden" name="action" value="finish_session">
                            <input type="hidden" name="id_opname" value="<?= $activeSesiId ?>">
                            <button type="submit" class="rounded-xl bg-emerald-600 hover:bg-emerald-700 px-4 py-2 text-xs font-semibold text-white transition">
                                Selesaikan Sesi Opname
                            </button>
                        </form>
                    <?php endif; ?>
                </div>

                <div class="flex justify-between text-xs font-semibold text-slate-600 mb-1.5">
                    <span>Progres Verifikasi Unit</span>
                    <span><?= $scannedCount ?> / <?= $totalTarget ?> unit (<?= $pct ?>%)</span>
                </div>
                <div class="h-2.5 rounded-full bg-slate-100 overflow-hidden">
                    <div class="h-full bg-indigo-600 rounded-full transition-all" style="width: <?= $pct ?>%"></div>
                </div>
            </div>

            <!-- Form Scan QR Opname (aktif jika status = berjalan) -->
            <?php if ($activeSesi['status'] === 'berjalan'): ?>
                <div class="rounded-2xl bg-white border border-indigo-200/80 p-5 shadow-xs">
                    <h3 class="text-sm font-bold text-slate-900 mb-3 flex items-center gap-2">
                        <i data-lucide="qr-code" class="w-4 h-4 text-indigo-600"></i>
                        Scan QR / Kode Aset untuk Verifikasi Opname
                    </h3>
                    <form method="POST" id="opnameScanForm" class="space-y-3">
                        <?= csrfField() ?>
                        <input type="hidden" name="action" value="scan_unit">
                        <input type="hidden" name="id_opname" value="<?= $activeSesiId ?>">

                        <div class="flex flex-wrap sm:flex-nowrap gap-2">
                            <div class="relative flex-1 min-w-[200px]">
                                <i data-lucide="scan-line" class="w-4 h-4 text-indigo-600 absolute left-3.5 top-1/2 -translate-y-1/2"></i>
                                <input
                                    type="text"
                                    name="kode_scan"
                                    id="opnameScanInput"
                                    autofocus
                                    required
                                    autocomplete="off"
                                    placeholder="Scan QR unit (contoh: PC-0007 / LPT-0001)..."
                                    class="scanner-pulse w-full rounded-xl border border-indigo-300 bg-indigo-50/30 pl-10 pr-4 py-2.5 text-sm font-mono-code focus:bg-white focus:border-indigo-600 outline-none"
                                >
                            </div>
                            <button type="button" id="opnameCamBtn" class="inline-flex items-center gap-1.5 rounded-xl border border-slate-300 bg-white hover:bg-slate-50 px-3.5 py-2.5 text-xs font-semibold text-slate-700 shrink-0">
                                <i data-lucide="camera" class="w-4 h-4 text-indigo-600"></i>
                                <span>Kamera</span>
                            </button>
                        </div>

                        <div id="opnameCamBox" class="hidden rounded-xl bg-slate-950 p-3">
                            <div id="opnameQrReader" class="max-w-sm mx-auto rounded-lg overflow-hidden"></div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Hasil Pemeriksaan</label>
                                <select name="hasil" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs font-semibold focus:border-indigo-500 outline-none">
                                    <option value="cocok">Cocok (Sesuai)</option>
                                    <option value="pindah_lokasi">Pindah Lokasi</option>
                                    <option value="rusak">Rusak / Bermasalah</option>
                                    <option value="hilang">Hilang / Tidak Ditemukan</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Lokasi Ditemukan</label>
                                <input type="text" name="lokasi_ditemukan" value="<?= e($activeSesi['lokasi_target'] ?? '') ?>" placeholder="Sama dengan tercatat" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs focus:border-indigo-500 outline-none">
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Kondisi Fisik</label>
                                <select name="kondisi_ditemukan" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs focus:border-indigo-500 outline-none">
                                    <option value="baik">Baik</option>
                                    <option value="rusak ringan">Rusak Ringan</option>
                                    <option value="rusak berat">Rusak Berat</option>
                                </select>
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center justify-between gap-3 pt-1">
                            <label class="inline-flex items-center gap-2 text-xs text-slate-700 cursor-pointer">
                                <input type="checkbox" name="sinkron_unit" value="1" checked class="h-4 w-4 rounded border-slate-300 text-indigo-600">
                                <span>Sinkronkan lokasi &amp; kondisi ke data unit (<code class="font-mono-code">alat_unit</code>)</span>
                            </label>
                            <button type="submit" class="rounded-xl bg-indigo-600 hover:bg-indigo-700 px-5 py-2 text-xs font-semibold text-white">
                                Catat Verifikasi Unit
                            </button>
                        </div>
                    </form>
                </div>
            <?php endif; ?>

            <!-- Daftar Sudah Diverifikasi -->
            <div class="rounded-2xl bg-white border border-slate-200/80 shadow-xs overflow-hidden">
                <div class="px-5 py-3.5 border-b border-slate-100 flex items-center justify-between">
                    <h3 class="text-sm font-bold text-slate-900">Unit Terverifikasi (<?= count($scannedRows) ?>)</h3>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-xs text-left">
                        <thead class="bg-slate-50 text-slate-500 uppercase border-b border-slate-100">
                            <tr>
                                <th class="px-4 py-2.5 font-semibold">Kode Aset</th>
                                <th class="px-4 py-2.5 font-semibold">Model Alat</th>
                                <th class="px-4 py-2.5 font-semibold">Lokasi Temu</th>
                                <th class="px-4 py-2.5 font-semibold">Hasil &amp; Kondisi</th>
                                <th class="px-4 py-2.5 font-semibold">Waktu Scan</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <?php if (empty($scannedRows)): ?>
                                <tr><td colspan="5" class="px-4 py-6 text-center text-slate-400">Belum ada unit yang discan pada sesi ini.</td></tr>
                            <?php else: ?>
                                <?php foreach ($scannedRows as $sr): ?>
                                    <tr>
                                        <td class="px-4 py-2.5 font-mono-code font-bold text-indigo-700"><?= e($sr['kode_aset']) ?></td>
                                        <td class="px-4 py-2.5 font-medium text-slate-900"><?= e($sr['nama_alat']) ?></td>
                                        <td class="px-4 py-2.5 text-slate-600"><?= e($sr['lokasi_ditemukan'] ?: '-') ?></td>
                                        <td class="px-4 py-2.5 space-x-1">
                                            <span class="rounded-full px-2 py-0.5 font-semibold <?= $sr['hasil'] === 'cocok' ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-700' ?>">
                                                <?= e(str_replace('_', ' ', $sr['hasil'])) ?>
                                            </span>
                                            <?= kondisiBadge($sr['kondisi_ditemukan']) ?>
                                        </td>
                                        <td class="px-4 py-2.5 text-slate-400"><?= e(formatTanggal($sr['waktu_scan'], true)) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Daftar Belum Discan -->
            <div class="rounded-2xl bg-white border border-slate-200/80 shadow-xs overflow-hidden">
                <div class="px-5 py-3.5 border-b border-slate-100 flex items-center justify-between">
                    <h3 class="text-sm font-bold text-slate-900">Belum Discan pada Target Ini (<?= count($unscannedRows) ?>)</h3>
                </div>
                <div class="overflow-x-auto max-h-[280px] overflow-y-auto">
                    <table class="w-full text-xs text-left">
                        <thead class="bg-slate-50 text-slate-500 uppercase border-b border-slate-100 sticky top-0">
                            <tr>
                                <th class="px-4 py-2.5 font-semibold">Kode Aset</th>
                                <th class="px-4 py-2.5 font-semibold">Model Alat</th>
                                <th class="px-4 py-2.5 font-semibold">Lokasi / Meja</th>
                                <th class="px-4 py-2.5 font-semibold">Status</th>
                                <?php if ($activeSesi['status'] === 'berjalan'): ?>
                                    <th class="px-4 py-2.5 font-semibold text-right">Pilih</th>
                                <?php endif; ?>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <?php if (empty($unscannedRows)): ?>
                                <tr><td colspan="5" class="px-4 py-6 text-center text-emerald-600 font-semibold">Seluruh unit target sudah terverifikasi!</td></tr>
                            <?php else: ?>
                                <?php foreach ($unscannedRows as $ur): ?>
                                    <tr>
                                        <td class="px-4 py-2.5 font-mono-code font-bold text-slate-800"><?= e($ur['kode_aset']) ?></td>
                                        <td class="px-4 py-2.5 text-slate-800"><?= e($ur['nama_alat']) ?></td>
                                        <td class="px-4 py-2.5 text-slate-600"><?= e(trim(($ur['lokasi'] ?? '') . ($ur['kode_meja'] ? ' · ' . $ur['kode_meja'] : '')) ?: '-') ?></td>
                                        <td class="px-4 py-2.5"><?= unitStatusBadge($ur['status_unit']) ?></td>
                                        <?php if ($activeSesi['status'] === 'berjalan'): ?>
                                            <td class="px-4 py-2.5 text-right">
                                                <button type="button" onclick="quickFillOpname(<?= json_encode($ur['kode_aset']) ?>)" class="rounded-lg bg-indigo-50 hover:bg-indigo-100 px-2.5 py-1 font-semibold text-indigo-700">
                                                    Verifikasi
                                                </button>
                                            </td>
                                        <?php endif; ?>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const cam = window.RplInv.initFieldCameraScanner('opnameCamBtn', 'opnameScanInput', 'opnameCamBox', 'opnameQrReader');
});

function quickFillOpname(kodeAset) {
    const input = document.getElementById('opnameScanInput');
    if (!input) return;
    input.value = kodeAset;
    input.focus();
    window.scrollTo({ top: 0, behavior: 'smooth' });
}
</script>

<?php require __DIR__ . '/../partials/footer.php'; ?>
