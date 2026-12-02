<?php
/**
 * Manajemen Kategori Alat & Warna Strip Label (Admin Only)
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/aset_service.php';

$user = requireRole('admin');
$pdo  = getDB();

if (isPost()) {
    if (!verifyCsrf()) {
        setFlash('error', 'Token CSRF tidak valid.');
        redirect('admin/kategori.php');
    }

    $action = (string) ($_POST['action'] ?? '');

    try {
        if ($action === 'create') {
            $nama         = trim((string) ($_POST['nama_kategori'] ?? ''));
            $kodeKategori = strtoupper(preg_replace('/[^A-Z0-9]/', '', strtoupper(trim((string) ($_POST['kode_kategori'] ?? '')))) ?? '');
            $warnaStrip   = trim((string) ($_POST['warna_strip'] ?? '#2563eb'));
            $deskripsi    = trim((string) ($_POST['deskripsi'] ?? ''));

            if ($nama === '') {
                throw new RuntimeException('Nama kategori wajib diisi.');
            }
            if (!preg_match('/^#[0-9a-fA-F]{6}$/', $warnaStrip)) {
                $warnaStrip = '#2563eb';
            }

            $stmt = $pdo->prepare(
                'INSERT INTO kategori (nama_kategori, kode_kategori, warna_strip, deskripsi) VALUES (?, ?, ?, ?)'
            );
            $stmt->execute([
                $nama,
                $kodeKategori !== '' ? substr($kodeKategori, 0, 10) : null,
                $warnaStrip,
                $deskripsi !== '' ? $deskripsi : null,
            ]);

            catatLog($pdo, $user['id_user'], 'TAMBAH KATEGORI', "Menambahkan kategori {$nama} (kode={$kodeKategori})");
            setFlash('success', "Kategori \"{$nama}\" berhasil ditambahkan.");
        } elseif ($action === 'update') {
            $id           = (int) ($_POST['id_kategori'] ?? 0);
            $nama         = trim((string) ($_POST['nama_kategori'] ?? ''));
            $kodeKategori = strtoupper(preg_replace('/[^A-Z0-9]/', '', strtoupper(trim((string) ($_POST['kode_kategori'] ?? '')))) ?? '');
            $warnaStrip   = trim((string) ($_POST['warna_strip'] ?? '#2563eb'));
            $deskripsi    = trim((string) ($_POST['deskripsi'] ?? ''));

            if ($id <= 0 || $nama === '') {
                throw new RuntimeException('Data kategori tidak valid.');
            }
            if (!preg_match('/^#[0-9a-fA-F]{6}$/', $warnaStrip)) {
                $warnaStrip = '#2563eb';
            }

            $stmt = $pdo->prepare(
                'UPDATE kategori SET nama_kategori = ?, kode_kategori = ?, warna_strip = ?, deskripsi = ? WHERE id_kategori = ?'
            );
            $stmt->execute([
                $nama,
                $kodeKategori !== '' ? substr($kodeKategori, 0, 10) : null,
                $warnaStrip,
                $deskripsi !== '' ? $deskripsi : null,
                $id,
            ]);

            catatLog($pdo, $user['id_user'], 'EDIT KATEGORI', "Memperbarui kategori ID={$id} ({$nama})");
            setFlash('success', "Kategori \"{$nama}\" berhasil diperbarui.");
        } elseif ($action === 'delete') {
            $id = (int) ($_POST['id_kategori'] ?? 0);
            $q  = $pdo->prepare('SELECT nama_kategori FROM kategori WHERE id_kategori = ?');
            $q->execute([$id]);
            $kat = $q->fetch();
            if (!$kat) {
                throw new RuntimeException('Kategori tidak ditemukan.');
            }

            $del = $pdo->prepare('DELETE FROM kategori WHERE id_kategori = ?');
            $del->execute([$id]);

            catatLog($pdo, $user['id_user'], 'HAPUS KATEGORI', "Menghapus kategori {$kat['nama_kategori']} (ID={$id})");
            setFlash('success', "Kategori \"{$kat['nama_kategori']}\" berhasil dihapus.");
        }
    } catch (PDOException $e) {
        setFlash('error', extractSqlErrorMessage($e));
    } catch (RuntimeException $e) {
        setFlash('error', $e->getMessage());
    }

    redirect('admin/kategori.php');
}

$kategoriList = $pdo->query(
    'SELECT k.*, COUNT(a.id_alat) AS jumlah_jenis_alat, COALESCE(SUM(a.stok), 0) AS total_stok
     FROM kategori k
     LEFT JOIN alat a ON k.id_kategori = a.id_kategori
     GROUP BY k.id_kategori
     ORDER BY k.nama_kategori ASC'
)->fetchAll();

$prefixOptions = fetchActivePrefixMap($pdo);

$pageTitle    = 'Kategori Alat & Warna Label';
$pageSubtitle = 'Kelompok peralatan laboratorium, kode kategori aset, dan strip warna stiker QR';
$activeMenu   = 'kategori';

require __DIR__ . '/../partials/header.php';
require __DIR__ . '/../partials/sidebar.php';
?>

<div class="flex flex-wrap items-center justify-between gap-4 mb-6">
    <div class="relative min-w-[240px] flex-1 max-w-md">
        <i data-lucide="search" class="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2"></i>
        <input type="text" id="searchKategori" placeholder="Cari nama, kode kategori, atau deskripsi..." class="w-full rounded-xl border border-slate-200 bg-white pl-10 pr-4 py-2.5 text-sm focus:border-indigo-500 focus:ring-4 focus:ring-indigo-500/10 outline-none">
    </div>

    <button type="button" onclick="openAddKategoriModal()" class="inline-flex items-center gap-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 px-4 py-2.5 text-sm font-semibold text-white shadow-md shadow-indigo-600/20 transition">
        <i data-lucide="plus" class="w-4 h-4"></i>
        <span>Tambah Kategori</span>
    </button>
</div>

<div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4" id="kategoriGrid">
    <?php foreach ($kategoriList as $k): ?>
        <?php $stripColor = $k['warna_strip'] ?: '#2563eb'; ?>
        <div
            class="kategori-card rounded-2xl bg-white border border-slate-200/80 overflow-hidden shadow-xs hover:shadow-md transition flex flex-col justify-between"
            data-search="<?= e(strtolower($k['nama_kategori'] . ' ' . ($k['kode_kategori'] ?? '') . ' ' . ($k['deskripsi'] ?? ''))) ?>"
        >
            <div class="h-2 w-full" style="background-color: <?= e($stripColor) ?>;"></div>
            <div class="p-5 flex-1 flex flex-col justify-between">
                <div>
                    <div class="flex items-start justify-between gap-3 mb-3">
                        <div class="flex items-center gap-3">
                            <span class="flex h-10 w-10 items-center justify-center rounded-xl text-white font-mono-code text-xs font-extrabold" style="background-color: <?= e($stripColor) ?>;">
                                <?= e($k['kode_kategori'] ?: 'KAT') ?>
                            </span>
                            <div>
                                <h3 class="text-base font-bold text-slate-900"><?= e($k['nama_kategori']) ?></h3>
                                <p class="text-xs text-slate-400">
                                    Prefix default: <span class="font-mono-code font-semibold text-slate-600"><?= e($k['kode_kategori'] ?: '-') ?></span>
                                </p>
                            </div>
                        </div>
                        <span class="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-700">
                            <?= (int) $k['jumlah_jenis_alat'] ?> model
                        </span>
                    </div>
                    <p class="text-sm text-slate-600 leading-relaxed mb-4">
                        <?= e($k['deskripsi'] ?: 'Belum ada deskripsi untuk kategori ini.') ?>
                    </p>
                </div>

                <div class="pt-3 border-t border-slate-100 flex items-center justify-between gap-2">
                    <span class="text-xs font-medium text-slate-500">
                        Stok model: <strong class="text-slate-800"><?= (int) $k['total_stok'] ?> unit</strong>
                    </span>
                    <div class="flex items-center gap-1.5">
                        <button
                            type="button"
                            onclick='openEditKategoriModal(<?= json_encode([
                                'id_kategori'   => (int) $k['id_kategori'],
                                'nama_kategori' => $k['nama_kategori'],
                                'kode_kategori' => $k['kode_kategori'] ?? '',
                                'warna_strip'   => $stripColor,
                                'deskripsi'     => $k['deskripsi'] ?? '',
                            ], JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'
                            class="rounded-lg border border-slate-200 px-2.5 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                        >
                            Edit
                        </button>
                        <form method="POST" class="inline" onsubmit="return confirm('Hapus kategori <?= e($k['nama_kategori']) ?>?');">
                            <?= csrfField() ?>
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id_kategori" value="<?= (int) $k['id_kategori'] ?>">
                            <button type="submit" class="rounded-lg border border-rose-200 bg-rose-50 px-2.5 py-1.5 text-xs font-semibold text-rose-700 hover:bg-rose-100">
                                Hapus
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<div data-empty-filter class="hidden rounded-2xl bg-white border border-slate-200 p-10 text-center text-sm text-slate-400">
    Tidak ada kategori yang cocok dengan kata kunci pencarian.
</div>

<!-- Modal Kategori -->
<div id="kategoriModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/60 backdrop-blur-xs p-4">
    <div class="modal-scroll-panel bg-white rounded-2xl shadow-2xl border border-slate-200 w-full max-w-md">
        <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
            <h3 id="kategoriModalTitle" class="text-base font-bold text-slate-900">Tambah Kategori</h3>
            <button type="button" onclick="window.RplInv.closeModal('kategoriModal')" class="inline-flex h-11 w-11 items-center justify-center rounded-lg text-slate-400 hover:bg-slate-100 hover:text-slate-600">
                <i data-lucide="x" class="w-5 h-5"></i>
            </button>
        </div>
        <form method="POST" class="p-6 space-y-4">
            <?= csrfField() ?>
            <input type="hidden" name="action" id="katAction" value="create">
            <input type="hidden" name="id_kategori" id="katId" value="">

            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Nama Kategori *</label>
                <input type="text" name="nama_kategori" id="katNama" required maxlength="50" placeholder="Contoh: Komputer, Jaringan..." class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-indigo-500 outline-none">
            </div>

            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Kode Prefix Default</label>
                    <input type="text" name="kode_kategori" id="katKode" list="prefixMasterDatalist" maxlength="10" placeholder="PC / RTR / PRBT" class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm font-mono-code uppercase focus:border-indigo-500 outline-none">
                    <datalist id="prefixMasterDatalist">
                        <?php foreach ($prefixOptions as $pfx => $desc): ?>
                            <option value="<?= e($pfx) ?>"><?= e($pfx) ?> — <?= e($desc) ?></option>
                        <?php endforeach; ?>
                    </datalist>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Warna Strip Stiker</label>
                    <div class="flex items-center gap-2">
                        <input type="color" name="warna_strip" id="katWarna" value="#2563eb" class="h-10 w-12 rounded-lg border border-slate-300 cursor-pointer p-0.5">
                        <span id="katWarnaHex" class="font-mono-code text-xs text-slate-600">#2563eb</span>
                    </div>
                </div>
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Deskripsi</label>
                <textarea name="deskripsi" id="katDeskripsi" rows="3" maxlength="255" placeholder="Deskripsi singkat kategori..." class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-indigo-500 outline-none"></textarea>
            </div>

            <div class="pt-3 border-t border-slate-100 flex justify-end gap-2.5">
                <button type="button" onclick="window.RplInv.closeModal('kategoriModal')" class="min-h-11 rounded-xl border border-slate-200 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Batal</button>
                <button type="submit" class="min-h-11 rounded-xl bg-indigo-600 hover:bg-indigo-700 px-5 py-2 text-sm font-semibold text-white">Simpan</button>
            </div>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    window.RplInv.bindTableFilter('#searchKategori', '.kategori-card');
    const warnaInput = document.getElementById('katWarna');
    const warnaHex = document.getElementById('katWarnaHex');
    warnaInput?.addEventListener('input', () => {
        if (warnaHex) warnaHex.textContent = warnaInput.value;
    });
});

function openAddKategoriModal() {
    document.getElementById('kategoriModalTitle').textContent = 'Tambah Kategori Baru';
    document.getElementById('katAction').value = 'create';
    document.getElementById('katId').value = '';
    document.getElementById('katNama').value = '';
    document.getElementById('katKode').value = '';
    document.getElementById('katWarna').value = '#2563eb';
    document.getElementById('katWarnaHex').textContent = '#2563eb';
    document.getElementById('katDeskripsi').value = '';
    window.RplInv.openModal('kategoriModal');
}

function openEditKategoriModal(data) {
    document.getElementById('kategoriModalTitle').textContent = 'Edit Kategori';
    document.getElementById('katAction').value = 'update';
    document.getElementById('katId').value = data.id_kategori;
    document.getElementById('katNama').value = data.nama_kategori;
    document.getElementById('katKode').value = data.kode_kategori || '';
    document.getElementById('katWarna').value = data.warna_strip || '#2563eb';
    document.getElementById('katWarnaHex').textContent = data.warna_strip || '#2563eb';
    document.getElementById('katDeskripsi').value = data.deskripsi || '';
    window.RplInv.openModal('kategoriModal');
}
</script>

<?php require __DIR__ . '/../partials/footer.php'; ?>
