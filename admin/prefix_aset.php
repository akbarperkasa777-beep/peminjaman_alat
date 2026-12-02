<?php
/**
 * Manajemen Master Prefix Kode Aset Unit (Admin Only)
 * Mengelola tabel `aset_prefix` yang menjadi sumber dropdown Prefix Kode Aset Unit di form alat & cetak label.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/aset_service.php';

$user = requireRole('admin');
$pdo  = getDB();

if (isPost()) {
    if (!verifyCsrf()) {
        setFlash('error', 'Token CSRF tidak valid.');
        redirect('admin/prefix_aset.php');
    }

    $action = (string) ($_POST['action'] ?? '');

    try {
        if ($action === 'create') {
            $prefix     = strtoupper(preg_replace('/[^A-Z0-9]/', '', strtoupper(trim((string) ($_POST['prefix'] ?? '')))) ?? '');
            $namaJenis  = trim((string) ($_POST['nama_jenis'] ?? ''));
            $keterangan = trim((string) ($_POST['keterangan'] ?? ''));
            $status     = (string) ($_POST['status'] ?? 'aktif');

            if ($prefix === '' || strlen($prefix) > 10) {
                throw new RuntimeException('Kode prefix wajib diisi (1-10 karakter huruf/angka, contoh: PC, LPT, PRBT).');
            }
            if ($namaJenis === '') {
                throw new RuntimeException('Label / nama jenis aset wajib diisi.');
            }
            if (!in_array($status, ['aktif', 'nonaktif'], true)) {
                throw new RuntimeException('Status prefix tidak valid.');
            }

            $cek = $pdo->prepare('SELECT id_prefix FROM aset_prefix WHERE prefix = ? LIMIT 1');
            $cek->execute([$prefix]);
            if ($cek->fetch()) {
                throw new RuntimeException("Kode prefix \"{$prefix}\" sudah terdaftar.");
            }

            $pdo->beginTransaction();
            try {
                $ins = $pdo->prepare(
                    'INSERT INTO aset_prefix (prefix, nama_jenis, keterangan, status) VALUES (?, ?, ?, ?)'
                );
                $ins->execute([
                    $prefix,
                    substr($namaJenis, 0, 100),
                    $keterangan !== '' ? substr($keterangan, 0, 255) : null,
                    $status,
                ]);

                $insCounter = $pdo->prepare('INSERT IGNORE INTO aset_counter (prefix, last_number) VALUES (?, 0)');
                $insCounter->execute([$prefix]);

                $pdo->commit();
            } catch (Throwable $txErr) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $txErr;
            }

            catatLog($pdo, $user['id_user'], 'TAMBAH PREFIX ASET', "Menambahkan prefix {$prefix} ({$namaJenis})");
            setFlash('success', "Prefix kode aset \"{$prefix}\" ({$namaJenis}) berhasil ditambahkan.");
        } elseif ($action === 'update') {
            $idPrefix   = (int) ($_POST['id_prefix'] ?? 0);
            $newPrefix  = strtoupper(preg_replace('/[^A-Z0-9]/', '', strtoupper(trim((string) ($_POST['prefix'] ?? '')))) ?? '');
            $namaJenis  = trim((string) ($_POST['nama_jenis'] ?? ''));
            $keterangan = trim((string) ($_POST['keterangan'] ?? ''));
            $status     = (string) ($_POST['status'] ?? 'aktif');

            if ($idPrefix <= 0 || $newPrefix === '' || strlen($newPrefix) > 10 || $namaJenis === '') {
                throw new RuntimeException('Data prefix tidak lengkap atau tidak valid.');
            }
            if (!in_array($status, ['aktif', 'nonaktif'], true)) {
                throw new RuntimeException('Status prefix tidak valid.');
            }

            $curStmt = $pdo->prepare('SELECT * FROM aset_prefix WHERE id_prefix = ? LIMIT 1');
            $curStmt->execute([$idPrefix]);
            $current = $curStmt->fetch();
            if (!$current) {
                throw new RuntimeException('Data prefix tidak ditemukan.');
            }

            $oldPrefix = (string) $current['prefix'];
            $usage     = getPrefixUsageCounts($pdo, $oldPrefix);

            if ($newPrefix !== $oldPrefix) {
                if ($usage['total'] > 0) {
                    throw new RuntimeException(
                        "Kode prefix \"{$oldPrefix}\" tidak dapat diubah karena masih dipakai oleh {$usage['alat']} model alat, {$usage['kategori']} kategori, dan {$usage['unit']} unit fisik. Anda tetap dapat mengedit label atau statusnya."
                    );
                }

                $dupStmt = $pdo->prepare('SELECT id_prefix FROM aset_prefix WHERE prefix = ? AND id_prefix <> ? LIMIT 1');
                $dupStmt->execute([$newPrefix, $idPrefix]);
                if ($dupStmt->fetch()) {
                    throw new RuntimeException("Kode prefix \"{$newPrefix}\" sudah digunakan.");
                }
            }

            $pdo->beginTransaction();
            try {
                $upd = $pdo->prepare(
                    'UPDATE aset_prefix SET prefix = ?, nama_jenis = ?, keterangan = ?, status = ? WHERE id_prefix = ?'
                );
                $upd->execute([
                    $newPrefix,
                    substr($namaJenis, 0, 100),
                    $keterangan !== '' ? substr($keterangan, 0, 255) : null,
                    $status,
                    $idPrefix,
                ]);

                if ($newPrefix !== $oldPrefix) {
                    $updCounter = $pdo->prepare('UPDATE aset_counter SET prefix = ? WHERE prefix = ?');
                    $updCounter->execute([$newPrefix, $oldPrefix]);
                    $insCounter = $pdo->prepare('INSERT IGNORE INTO aset_counter (prefix, last_number) VALUES (?, 0)');
                    $insCounter->execute([$newPrefix]);
                }

                $pdo->commit();
            } catch (Throwable $txErr) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $txErr;
            }

            catatLog($pdo, $user['id_user'], 'EDIT PREFIX ASET', "Memperbarui prefix {$newPrefix} ({$namaJenis}, status={$status})");
            setFlash('success', "Prefix \"{$newPrefix}\" berhasil diperbarui.");
        } elseif ($action === 'toggle_status') {
            $idPrefix = (int) ($_POST['id_prefix'] ?? 0);
            $q = $pdo->prepare('SELECT prefix, status FROM aset_prefix WHERE id_prefix = ? LIMIT 1');
            $q->execute([$idPrefix]);
            $row = $q->fetch();
            if (!$row) {
                throw new RuntimeException('Data prefix tidak ditemukan.');
            }

            $newStatus = $row['status'] === 'aktif' ? 'nonaktif' : 'aktif';
            $upd = $pdo->prepare('UPDATE aset_prefix SET status = ? WHERE id_prefix = ?');
            $upd->execute([$newStatus, $idPrefix]);

            catatLog($pdo, $user['id_user'], 'UBAH STATUS PREFIX ASET', "Status prefix {$row['prefix']} diubah menjadi {$newStatus}");
            setFlash('success', "Status prefix \"{$row['prefix']}\" diubah menjadi {$newStatus}.");
        } elseif ($action === 'delete') {
            $idPrefix = (int) ($_POST['id_prefix'] ?? 0);
            $q = $pdo->prepare('SELECT prefix, nama_jenis FROM aset_prefix WHERE id_prefix = ? LIMIT 1');
            $q->execute([$idPrefix]);
            $row = $q->fetch();
            if (!$row) {
                throw new RuntimeException('Data prefix tidak ditemukan.');
            }

            $prefix = (string) $row['prefix'];
            $usage  = getPrefixUsageCounts($pdo, $prefix);

            if ($usage['total'] > 0) {
                throw new RuntimeException(
                    "Prefix \"{$prefix}\" tidak dapat dihapus karena masih digunakan oleh {$usage['alat']} model alat, {$usage['kategori']} kategori, dan {$usage['unit']} unit fisik."
                );
            }

            $pdo->beginTransaction();
            try {
                $del = $pdo->prepare('DELETE FROM aset_prefix WHERE id_prefix = ?');
                $del->execute([$idPrefix]);

                $delCounter = $pdo->prepare('DELETE FROM aset_counter WHERE prefix = ? AND last_number = 0');
                $delCounter->execute([$prefix]);

                $pdo->commit();
            } catch (Throwable $txErr) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $txErr;
            }

            catatLog($pdo, $user['id_user'], 'HAPUS PREFIX ASET', "Menghapus prefix {$prefix} ({$row['nama_jenis']})");
            setFlash('success', "Prefix \"{$prefix}\" berhasil dihapus.");
        }
    } catch (PDOException $e) {
        setFlash('error', extractSqlErrorMessage($e));
    } catch (RuntimeException $e) {
        setFlash('error', $e->getMessage());
    }

    redirect('admin/prefix_aset.php');
}

$prefixList = fetchPrefixMasterList($pdo);

$totalPrefix    = count($prefixList);
$activePrefix   = count(array_filter($prefixList, static fn(array $r): bool => $r['status'] === 'aktif'));
$usedPrefix     = count(array_filter($prefixList, static fn(array $r): bool => (int) $r['total_usage'] > 0));
$totalUnitCount = array_sum(array_column($prefixList, 'unit_count'));

$pageTitle    = 'Master Prefix Kode Aset Unit';
$pageSubtitle = 'Kelola kode prefix unit aset (PC, LPT, PRBT, dll.) untuk form alat & cetak stiker barcode';
$activeMenu   = 'prefix_aset';

require __DIR__ . '/../partials/header.php';
require __DIR__ . '/../partials/sidebar.php';
?>

<!-- Ringkasan Prefix -->
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
    <div class="rounded-2xl bg-white border border-slate-200/80 p-4">
        <div class="text-xs font-semibold text-slate-500 uppercase">Total Prefix Master</div>
        <div class="mt-1 text-2xl font-extrabold text-slate-900"><?= $totalPrefix ?></div>
    </div>
    <div class="rounded-2xl bg-white border border-slate-200/80 p-4">
        <div class="text-xs font-semibold text-emerald-600 uppercase">Prefix Aktif</div>
        <div class="mt-1 text-2xl font-extrabold text-emerald-700"><?= $activePrefix ?></div>
    </div>
    <div class="rounded-2xl bg-white border border-slate-200/80 p-4">
        <div class="text-xs font-semibold text-indigo-600 uppercase">Prefix Terpakai</div>
        <div class="mt-1 text-2xl font-extrabold text-indigo-700"><?= $usedPrefix ?></div>
    </div>
    <div class="rounded-2xl bg-white border border-slate-200/80 p-4">
        <div class="text-xs font-semibold text-sky-600 uppercase">Total Unit Fisik</div>
        <div class="mt-1 text-2xl font-extrabold text-sky-700"><?= $totalUnitCount ?> <span class="text-xs font-medium">unit</span></div>
    </div>
</div>

<!-- Toolbar Filter & Tambah -->
<div class="flex flex-wrap items-center justify-between gap-3 mb-5">
    <div class="flex flex-wrap items-center gap-2.5 flex-1">
        <div class="relative min-w-[240px] flex-1 max-w-md">
            <i data-lucide="search" class="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2"></i>
            <input type="text" id="searchPrefix" placeholder="Cari kode prefix, jenis aset, atau keterangan..." class="w-full rounded-xl border border-slate-200 bg-white pl-10 pr-4 py-2.5 text-sm focus:border-indigo-500 focus:ring-4 focus:ring-indigo-500/10 outline-none">
        </div>
        <select id="filterPrefixStatus" class="rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-sm text-slate-700 outline-none focus:border-indigo-500">
            <option value="">Semua Status</option>
            <option value="aktif">Aktif</option>
            <option value="nonaktif">Nonaktif</option>
        </select>
    </div>

    <div class="flex items-center gap-2">
        <a href="<?= e(url('admin/alat.php')) ?>" class="inline-flex items-center gap-2 rounded-xl border border-slate-300 bg-white hover:bg-slate-50 px-3.5 py-2.5 text-sm font-semibold text-slate-700 transition">
            <i data-lucide="wrench" class="w-4 h-4 text-slate-500"></i>
            <span>Ke Model Alat</span>
        </a>
        <button type="button" onclick="openAddPrefixModal()" class="inline-flex items-center gap-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 px-4 py-2.5 text-sm font-semibold text-white shadow-md shadow-indigo-600/20 transition">
            <i data-lucide="plus-circle" class="w-4 h-4"></i>
            <span>Tambah Prefix</span>
        </button>
    </div>
</div>

<!-- Tabel Master Prefix -->
<div class="rounded-2xl bg-white border border-slate-200/80 shadow-xs overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full text-sm text-left">
            <thead class="bg-slate-50 text-xs uppercase text-slate-500 border-b border-slate-100">
                <tr>
                    <th class="px-5 py-3.5 font-semibold">Kode Prefix</th>
                    <th class="px-5 py-3.5 font-semibold">Label / Jenis Aset</th>
                    <th class="px-5 py-3.5 font-semibold">Kode Berikutnya</th>
                    <th class="px-5 py-3.5 font-semibold">Pemakaian di DB</th>
                    <th class="px-5 py-3.5 font-semibold">Status</th>
                    <th class="px-5 py-3.5 font-semibold text-right">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                <?php if (empty($prefixList)): ?>
                    <tr><td colspan="6" class="px-5 py-10 text-center text-slate-400">Belum ada master prefix terdaftar.</td></tr>
                <?php else: ?>
                    <?php foreach ($prefixList as $p): ?>
                        <?php
                        $isUsed   = (int) $p['total_usage'] > 0;
                        $nextCode = $p['prefix'] . '-' . str_pad((string) $p['next_number'], 4, '0', STR_PAD_LEFT);
                        ?>
                        <tr
                            class="prefix-row hover:bg-slate-50/80 transition"
                            data-status="<?= e($p['status']) ?>"
                            data-search="<?= e(strtolower($p['prefix'] . ' ' . $p['nama_jenis'] . ' ' . ($p['keterangan'] ?? ''))) ?>"
                        >
                            <td class="px-5 py-3.5">
                                <span class="inline-flex items-center rounded-lg bg-indigo-50 px-2.5 py-1 font-mono-code text-xs font-extrabold text-indigo-700 ring-1 ring-indigo-600/20">
                                    <?= e($p['prefix']) ?>
                                </span>
                            </td>
                            <td class="px-5 py-3.5">
                                <div class="font-semibold text-slate-900"><?= e($p['nama_jenis']) ?></div>
                                <?php if (!empty($p['keterangan'])): ?>
                                    <div class="text-xs text-slate-400 max-w-md truncate"><?= e($p['keterangan']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="px-5 py-3.5 font-mono-code text-xs font-semibold text-slate-700">
                                <?= e($nextCode) ?>
                            </td>
                            <td class="px-5 py-3.5 text-xs">
                                <?php if ($isUsed): ?>
                                    <div class="flex flex-wrap gap-1.5">
                                        <?php if ($p['alat_count'] > 0): ?>
                                            <span class="rounded bg-slate-100 px-2 py-0.5 font-semibold text-slate-700"><?= (int) $p['alat_count'] ?> model</span>
                                        <?php endif; ?>
                                        <?php if ($p['kategori_count'] > 0): ?>
                                            <span class="rounded bg-amber-50 px-2 py-0.5 font-semibold text-amber-700"><?= (int) $p['kategori_count'] ?> kategori</span>
                                        <?php endif; ?>
                                        <?php if ($p['unit_count'] > 0): ?>
                                            <span class="rounded bg-sky-50 px-2 py-0.5 font-semibold text-sky-700"><?= (int) $p['unit_count'] ?> unit</span>
                                        <?php endif; ?>
                                    </div>
                                <?php else: ?>
                                    <span class="text-slate-400">Belum dipakai</span>
                                <?php endif; ?>
                            </td>
                            <td class="px-5 py-3.5"><?= statusBadge($p['status']) ?></td>
                            <td class="px-5 py-3.5 text-right whitespace-nowrap">
                                <div class="inline-flex items-center justify-end gap-1.5">
                                    <button
                                        type="button"
                                        onclick='openEditPrefixModal(<?= json_encode([
                                            'id_prefix'   => (int) $p['id_prefix'],
                                            'prefix'      => $p['prefix'],
                                            'nama_jenis'  => $p['nama_jenis'],
                                            'keterangan'  => $p['keterangan'] ?? '',
                                            'status'      => $p['status'],
                                            'is_used'     => $isUsed,
                                        ], JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'
                                        class="rounded-lg border border-slate-200 bg-white hover:bg-slate-50 px-2.5 py-1.5 text-xs font-semibold text-slate-700 transition"
                                    >
                                        Edit
                                    </button>
                                    <form method="POST" class="inline">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="action" value="toggle_status">
                                        <input type="hidden" name="id_prefix" value="<?= (int) $p['id_prefix'] ?>">
                                        <button type="submit" class="rounded-lg border border-slate-200 bg-white hover:bg-amber-50 px-2.5 py-1.5 text-xs font-semibold text-slate-700 hover:text-amber-700 transition">
                                            <?= $p['status'] === 'aktif' ? 'Nonaktifkan' : 'Aktifkan' ?>
                                        </button>
                                    </form>
                                    <?php if (!$isUsed): ?>
                                        <form method="POST" class="inline" onsubmit="return confirm('Hapus prefix <?= e($p['prefix']) ?>?');">
                                            <?= csrfField() ?>
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="id_prefix" value="<?= (int) $p['id_prefix'] ?>">
                                            <button type="submit" class="rounded-lg border border-rose-200 bg-rose-50 hover:bg-rose-100 px-2.5 py-1.5 text-xs font-semibold text-rose-700 transition">
                                                Hapus
                                            </button>
                                        </form>
                                    <?php else: ?>
                                        <span class="rounded-lg bg-slate-100 px-2.5 py-1.5 text-xs text-slate-400 cursor-not-allowed" title="Tidak dapat dihapus karena masih digunakan alat/kategori/unit">
                                            Terpakai
                                        </span>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                <tr data-empty-filter class="hidden">
                    <td colspan="6" class="px-5 py-8 text-center text-sm text-slate-400">Tidak ada prefix yang cocok dengan filter.</td>
                </tr>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal Tambah / Edit Prefix -->
<div id="prefixModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/60 backdrop-blur-xs p-4">
    <div class="modal-scroll-panel bg-white rounded-2xl shadow-2xl border border-slate-200 w-full max-w-md">
        <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
            <h3 id="prefixModalTitle" class="text-base font-bold text-slate-900">Tambah Prefix Kode Aset</h3>
            <button type="button" onclick="window.RplInv.closeModal('prefixModal')" class="inline-flex h-11 w-11 items-center justify-center rounded-lg text-slate-400 hover:bg-slate-100 hover:text-slate-600">
                <i data-lucide="x" class="w-5 h-5"></i>
            </button>
        </div>
        <form method="POST" class="p-6 space-y-4">
            <?= csrfField() ?>
            <input type="hidden" name="action" id="pfxAction" value="create">
            <input type="hidden" name="id_prefix" id="pfxId" value="">

            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Kode Prefix *</label>
                    <input type="text" name="prefix" id="pfxKode" required maxlength="10" pattern="[A-Za-z0-9]{1,10}" placeholder="Contoh: PRBT" class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm font-mono-code uppercase focus:border-indigo-500 outline-none">
                    <p id="pfxLockHint" class="hidden mt-1 text-[11px] text-amber-700">Prefix dikunci karena sudah dipakai alat/unit.</p>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Status *</label>
                    <select name="status" id="pfxStatus" class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-indigo-500 outline-none">
                        <option value="aktif">Aktif</option>
                        <option value="nonaktif">Nonaktif</option>
                    </select>
                </div>
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Label / Nama Jenis Aset *</label>
                <input type="text" name="nama_jenis" id="pfxNama" required maxlength="100" placeholder="Contoh: Perabotan / Benda Mati" class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-indigo-500 outline-none">
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Keterangan (opsional)</label>
                <textarea name="keterangan" id="pfxKeterangan" rows="2" maxlength="255" placeholder="Contoh: Meja praktik, kursi, lemari, rak inventaris..." class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-indigo-500 outline-none"></textarea>
            </div>

            <div class="pt-3 border-t border-slate-100 flex justify-end gap-2.5">
                <button type="button" onclick="window.RplInv.closeModal('prefixModal')" class="min-h-11 rounded-xl border border-slate-200 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Batal</button>
                <button type="submit" class="min-h-11 rounded-xl bg-indigo-600 hover:bg-indigo-700 px-5 py-2 text-sm font-semibold text-white">Simpan Prefix</button>
            </div>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const statusSel = document.getElementById('filterPrefixStatus');
    const applyFilter = window.RplInv.bindTableFilter('#searchPrefix', '.prefix-row', (row) => {
        const s = statusSel.value;
        return !s || row.dataset.status === s;
    });
    statusSel?.addEventListener('change', () => applyFilter && applyFilter());

    const kodeInput = document.getElementById('pfxKode');
    kodeInput?.addEventListener('input', () => {
        kodeInput.value = kodeInput.value.toUpperCase().replace(/[^A-Z0-9]/g, '');
    });
});

function openAddPrefixModal() {
    document.getElementById('prefixModalTitle').textContent = 'Tambah Prefix Kode Aset Baru';
    document.getElementById('pfxAction').value = 'create';
    document.getElementById('pfxId').value = '';
    const kodeEl = document.getElementById('pfxKode');
    kodeEl.value = '';
    kodeEl.readOnly = false;
    kodeEl.classList.remove('bg-slate-100', 'text-slate-500');
    document.getElementById('pfxLockHint').classList.add('hidden');
    document.getElementById('pfxNama').value = '';
    document.getElementById('pfxKeterangan').value = '';
    document.getElementById('pfxStatus').value = 'aktif';
    window.RplInv.openModal('prefixModal');
    setTimeout(() => kodeEl.focus(), 100);
}

function openEditPrefixModal(data) {
    document.getElementById('prefixModalTitle').textContent = 'Edit Prefix: ' + data.prefix;
    document.getElementById('pfxAction').value = 'update';
    document.getElementById('pfxId').value = data.id_prefix;
    const kodeEl = document.getElementById('pfxKode');
    kodeEl.value = data.prefix;
    kodeEl.readOnly = Boolean(data.is_used);
    kodeEl.classList.toggle('bg-slate-100', Boolean(data.is_used));
    kodeEl.classList.toggle('text-slate-500', Boolean(data.is_used));
    document.getElementById('pfxLockHint').classList.toggle('hidden', !data.is_used);
    document.getElementById('pfxNama').value = data.nama_jenis || '';
    document.getElementById('pfxKeterangan').value = data.keterangan || '';
    document.getElementById('pfxStatus').value = data.status || 'aktif';
    window.RplInv.openModal('prefixModal');
}
</script>

<?php require __DIR__ . '/../partials/footer.php'; ?>
