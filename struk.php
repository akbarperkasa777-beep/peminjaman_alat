<?php
/**
 * Cetak Struk Bukti Transaksi Peminjaman & Pengembalian
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

$user = requireRole(['admin', 'petugas']);
$pdo  = getDB();
$circulationPath = $user['role'] === 'petugas' ? 'petugas/peminjaman.php' : 'admin/peminjaman.php';
$returnPath = $user['role'] === 'petugas' ? 'petugas/pengembalian.php' : 'admin/pengembalian.php';

$idPeminjaman   = (int) ($_GET['id'] ?? 0);
$idPengembalian = (int) ($_GET['id_pengembalian'] ?? 0);

if ($idPeminjaman <= 0 && $idPengembalian > 0) {
    $q = $pdo->prepare('SELECT id_peminjaman FROM pengembalian WHERE id_pengembalian = ? LIMIT 1');
    $q->execute([$idPengembalian]);
    $idPeminjaman = (int) ($q->fetchColumn() ?: 0);
}

if ($idPeminjaman <= 0) {
    setFlash('error', 'ID transaksi struk tidak valid.');
    redirect($circulationPath);
}

$stmt = $pdo->prepare(
    'SELECT p.*,
            u.nama_lengkap AS peminjam_nama, u.username AS peminjam_username, u.no_telp AS peminjam_telp,
            pt.nama_lengkap AS petugas_pinjam_nama,
            a.kode_alat, a.barcode, a.nama_alat, a.kondisi AS kondisi_alat,
            k.nama_kategori,
            au.kode_aset, au.nomor_seri, au.lokasi AS unit_lokasi, au.kode_meja AS unit_meja,
            pg.id_pengembalian, pg.tgl_kembali, pg.kondisi_kembali, pg.hari_terlambat,
            fn_hitung_denda(p.tgl_kembali_rencana, pg.tgl_kembali, p.jumlah) AS denda_hasil,
            pg.catatan AS catatan_kembali,
            COALESCE(pk.nama_lengkap, "Dikembalikan mandiri") AS petugas_kembali_nama
     FROM peminjaman p
     JOIN users u ON p.id_user = u.id_user
     JOIN alat a ON p.id_alat = a.id_alat
     JOIN kategori k ON a.id_kategori = k.id_kategori
     LEFT JOIN users pt ON p.id_petugas = pt.id_user
     LEFT JOIN peminjaman_unit pu ON p.id_peminjaman = pu.id_peminjaman
     LEFT JOIN alat_unit au ON pu.id_unit = au.id_unit
     LEFT JOIN pengembalian pg ON p.id_peminjaman = pg.id_peminjaman
     LEFT JOIN users pk ON pg.id_petugas = pk.id_user
     WHERE p.id_peminjaman = ?
     LIMIT 1'
);
$stmt->execute([$idPeminjaman]);
$trx = $stmt->fetch();

if (!$trx) {
    setFlash('error', 'Data transaksi tidak ditemukan.');
    redirect($circulationPath);
}

$isReturned = !empty($trx['id_pengembalian']);
$trx['denda'] = (float) ($trx['denda_hasil'] ?? 0);
$kodeTrx    = kodeTransaksi((int) $trx['id_peminjaman']);
$barcodeVal = $trx['barcode'] ?: $trx['kode_alat'];
$backUrl    = $isReturned ? url($returnPath) : url($circulationPath);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Struk <?= e($kodeTrx) ?> - <?= e(APP_NAME) ?></title>
    <link rel="icon" type="image/jpeg" href="<?= e(url('assets/img/logo-smk-pgri2.jpg')) ?>">
    <link rel="shortcut icon" type="image/jpeg" href="<?= e(url('assets/img/logo-smk-pgri2.jpg')) ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@400;600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://unpkg.com/lucide@latest"></script>
    <script src="https://cdn.jsdelivr.net/npm/jsbarcode@3.11.6/dist/JsBarcode.all.min.js"></script>
    <style>
        body {
            font-family: 'Plus Jakarta Sans', system-ui, sans-serif;
            background: #f1f5f9;
            color: #0f172a;
        }
        .font-mono-code {
            font-family: 'JetBrains Mono', monospace;
        }
        .receipt-paper {
            max-width: 720px;
            margin: 0 auto;
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 20px;
            box-shadow: 0 20px 40px -15px rgba(15, 23, 42, 0.12);
        }
        .dashed-divider {
            border-top: 2px dashed #cbd5e1;
        }
        @media print {
            @page {
                size: A5 portrait;
                margin: 10mm;
            }
            body {
                background: #ffffff !important;
                margin: 0 !important;
                padding: 0 !important;
            }
            .no-print {
                display: none !important;
            }
            .receipt-wrap {
                padding: 0 !important;
                margin: 0 !important;
            }
            .receipt-paper {
                max-width: 100% !important;
                border: 1px solid #cbd5e1 !important;
                border-radius: 0 !important;
                box-shadow: none !important;
                padding: 16px !important;
            }
        }
    </style>
</head>
<body class="min-h-screen py-8 px-4">

    <!-- Toolbar Aksi (Disembunyikan saat print) -->
    <div class="no-print max-w-[720px] mx-auto mb-5 flex flex-wrap items-center justify-between gap-3">
        <a href="<?= e($backUrl) ?>" class="inline-flex items-center gap-2 rounded-xl border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50 shadow-xs transition">
            <i data-lucide="arrow-left" class="w-4 h-4"></i>
            <span>Kembali</span>
        </a>
        <div class="flex items-center gap-2.5">
            <button type="button" onclick="window.print()" class="inline-flex items-center gap-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 px-5 py-2.5 text-sm font-semibold text-white shadow-lg shadow-indigo-600/20 transition">
                <i data-lucide="printer" class="w-4 h-4"></i>
                <span>Cetak Struk</span>
            </button>
        </div>
    </div>

    <!-- Kertas Struk -->
    <div class="receipt-wrap">
        <div class="receipt-paper p-6 sm:p-9">
            <!-- Kop Lab -->
            <div class="flex flex-wrap items-start justify-between gap-4 pb-5">
                <div>
                    <div class="flex items-center gap-3">
                        <img src="<?= e(url('assets/img/logo-smk-pgri2.jpg')) ?>" alt="Logo SMK PGRI 2 Ponorogo" class="h-12 w-12 shrink-0 rounded-lg bg-white p-0.5 object-contain">
                        <div>
                            <h1 class="text-lg font-extrabold tracking-tight text-slate-900"><?= e(APP_NAME) ?></h1>
                            <p class="text-xs text-slate-500"><?= e(INSTITUTION_NAME) ?> · Identitas <?= e(APP_IDENTITY_CODE) ?></p>
                        </div>
                    </div>
                </div>
                <div class="text-left sm:text-right">
                    <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400">
                        <?= $isReturned ? 'Bukti Pengembalian Alat' : 'Bukti Transaksi Peminjaman' ?>
                    </div>
                    <div class="font-mono-code text-lg font-extrabold text-slate-900"><?= e($kodeTrx) ?></div>
                    <?php if ($isReturned): ?>
                        <div class="font-mono-code text-xs text-slate-500">No. Kembali: KMB-<?= e(str_pad((string) $trx['id_pengembalian'], 5, '0', STR_PAD_LEFT)) ?></div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="dashed-divider my-4"></div>

            <!-- Metadata Transaksi & Pihak Terkait -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-sm py-2">
                <div class="space-y-1.5">
                    <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Data Peminjam</div>
                    <div class="font-bold text-slate-900"><?= e($trx['peminjam_nama']) ?></div>
                    <div class="text-xs text-slate-600">Username: <span class="font-mono-code"><?= e($trx['peminjam_username']) ?></span></div>
                    <div class="text-xs text-slate-600">No. Telp: <?= e($trx['peminjam_telp'] ?: '-') ?></div>
                </div>
                <div class="space-y-1.5 sm:text-right">
                    <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Status & Petugas</div>
                    <div><?= statusBadge($trx['status']) ?></div>
                    <div class="text-xs text-slate-600">
                        Petugas Pinjam: <strong><?= e($trx['petugas_pinjam_nama'] ?: 'Belum diproses') ?></strong>
                    </div>
                    <?php if ($isReturned): ?>
                        <div class="text-xs text-slate-600">
                            Petugas Kembali: <strong><?= e($trx['petugas_kembali_nama'] ?: '-') ?></strong>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Detail Alat -->
            <div class="mt-4 overflow-x-auto rounded-xl border border-slate-200">
                <table class="min-w-[34rem] w-full text-sm text-left">
                    <thead class="bg-slate-50 border-b border-slate-200 text-xs uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-4 py-2.5 font-semibold">Alat & Kode</th>
                            <th class="px-4 py-2.5 font-semibold">Kategori</th>
                            <th class="px-4 py-2.5 font-semibold text-center">Jumlah</th>
                            <th class="px-4 py-2.5 font-semibold">Kondisi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr>
                            <td class="px-4 py-3">
                                <div class="font-bold text-slate-900"><?= e($trx['nama_alat']) ?></div>
                                <div class="mt-0.5 flex flex-wrap items-center gap-2 text-xs text-slate-500">
                                    <?php if (!empty($trx['kode_aset'])): ?>
                                        <span>Kode Aset: <strong class="font-mono-code text-slate-900"><?= e($trx['kode_aset']) ?></strong></span>
                                        <span>·</span>
                                    <?php endif; ?>
                                    <span>Model: <strong class="font-mono-code text-slate-700"><?= e($trx['kode_alat']) ?></strong></span>
                                    <span>·</span>
                                    <span>Barcode: <strong class="font-mono-code text-indigo-700"><?= e($barcodeVal) ?></strong></span>
                                </div>
                                <?php if (!empty($trx['unit_lokasi']) || !empty($trx['unit_meja']) || !empty($trx['nomor_seri'])): ?>
                                    <div class="mt-0.5 text-[11px] text-slate-500">
                                        <?= !empty($trx['unit_lokasi']) ? 'Lokasi: ' . e($trx['unit_lokasi']) : '' ?>
                                        <?= !empty($trx['unit_meja']) ? ' (' . e($trx['unit_meja']) . ')' : '' ?>
                                        <?= !empty($trx['nomor_seri']) ? ' · SN: ' . e($trx['nomor_seri']) : '' ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td class="px-4 py-3 text-slate-700"><?= e($trx['nama_kategori']) ?></td>
                            <td class="px-4 py-3 text-center font-bold text-slate-900"><?= (int) $trx['jumlah'] ?> unit</td>
                            <td class="px-4 py-3">
                                <?= kondisiBadge($isReturned ? $trx['kondisi_kembali'] : $trx['kondisi_alat']) ?>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Rincian Tanggal & Denda -->
            <div class="mt-5 grid grid-cols-2 sm:grid-cols-4 gap-3 rounded-xl bg-slate-50 border border-slate-200 p-4 text-xs">
                <div>
                    <div class="text-slate-500">Tgl Pengajuan</div>
                    <div class="mt-0.5 font-semibold text-slate-900"><?= e(formatTanggal($trx['tgl_pengajuan'], true)) ?></div>
                </div>
                <div>
                    <div class="text-slate-500">Tgl Pinjam</div>
                    <div class="mt-0.5 font-semibold text-slate-900"><?= e(formatTanggal($trx['tgl_pinjam'])) ?></div>
                </div>
                <div>
                    <div class="text-slate-500">Rencana Kembali</div>
                    <div class="mt-0.5 font-semibold text-slate-900"><?= e(formatTanggal($trx['tgl_kembali_rencana'])) ?></div>
                </div>
                <div>
                    <div class="text-slate-500">Tgl Kembali Aktual</div>
                    <div class="mt-0.5 font-semibold text-slate-900"><?= $isReturned ? e(formatTanggal($trx['tgl_kembali'])) : '-' ?></div>
                </div>
            </div>

            <?php if ($isReturned): ?>
                <div class="mt-4 rounded-xl border <?= (float) $trx['denda'] > 0 ? 'border-rose-200 bg-rose-50' : 'border-emerald-200 bg-emerald-50' ?> p-4 flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <div class="text-xs font-semibold uppercase tracking-wider <?= (float) $trx['denda'] > 0 ? 'text-rose-700' : 'text-emerald-700' ?>">
                            Rincian Keterlambatan & Denda
                        </div>
                        <div class="text-sm font-medium mt-0.5 <?= (float) $trx['denda'] > 0 ? 'text-rose-900' : 'text-emerald-900' ?>">
                            Terlambat: <strong><?= (int) $trx['hari_terlambat'] ?> hari</strong>
                            (Tarif <?= e(formatRupiah(DENDA_PER_HARI)) ?>/hari/unit)
                        </div>
                    </div>
                    <div class="text-right">
                        <div class="text-xs text-slate-500">Total Denda</div>
                        <div class="text-xl font-extrabold <?= (float) $trx['denda'] > 0 ? 'text-rose-700' : 'text-emerald-700' ?>">
                            <?= e(formatRupiah($trx['denda'])) ?>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <?php if (!empty($trx['catatan']) || !empty($trx['catatan_kembali'])): ?>
                <div class="mt-4 rounded-xl border border-slate-200 bg-slate-50/70 p-3.5 text-xs text-slate-700 space-y-1">
                    <?php if (!empty($trx['catatan'])): ?>
                        <div><strong>Catatan Peminjaman:</strong> <?= e($trx['catatan']) ?></div>
                    <?php endif; ?>
                    <?php if (!empty($trx['catatan_kembali'])): ?>
                        <div><strong>Catatan Pengembalian:</strong> <?= e($trx['catatan_kembali']) ?></div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <div class="dashed-divider my-6"></div>

            <!-- Barcode Visual & Tanda Tangan -->
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-6 items-end">
                <div class="text-center sm:text-left">
                    <svg id="receiptBarcode" class="max-w-[180px] mx-auto sm:mx-0"></svg>
                    <div class="font-mono-code text-[11px] text-slate-500 mt-1">Alat: <?= e($barcodeVal) ?> · <?= e($kodeTrx) ?></div>
                </div>
                <div class="text-center text-xs">
                    <div class="text-slate-500 mb-12">Peminjam,</div>
                    <div class="font-bold text-slate-900 border-t border-slate-300 pt-1.5"><?= e($trx['peminjam_nama']) ?></div>
                </div>
                <div class="text-center text-xs">
                    <div class="text-slate-500 mb-12">Petugas Lab RPL,</div>
                    <div class="font-bold text-slate-900 border-t border-slate-300 pt-1.5">
                        <?= e($trx['petugas_kembali_nama'] ?: ($trx['petugas_pinjam_nama'] ?: '.......................')) ?>
                    </div>
                </div>
            </div>

            <div class="mt-6 pt-3 border-t border-slate-100 flex flex-wrap items-center justify-between text-[11px] text-slate-400">
                <span>Dicetak oleh: <?= e($user['nama_lengkap']) ?> (<?= e($user['role']) ?>)</span>
                <span>Waktu cetak: <?= e(date('d/m/Y H:i:s')) ?> WIB</span>
            </div>
        </div>
    </div>

    <script>
        if (window.lucide) lucide.createIcons();
        if (typeof JsBarcode !== 'undefined') {
            try {
                JsBarcode('#receiptBarcode', <?= json_encode($barcodeVal) ?>, {
                    format: 'CODE128',
                    width: 1.5,
                    height: 42,
                    displayValue: true,
                    fontSize: 11,
                    margin: 0
                });
            } catch (_) {}
        }
    </script>
</body>
</html>
