<?php
declare(strict_types=1);

const ALLOW_EMPTY_DB_ADMIN_RECOVERY = true;

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/database_backup.php';

$user = requireRole('admin');
$pdo = getDB();

function sendDatabaseBackupDownload(string $path, string $filename): never
{
    header('Content-Type: application/sql; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . (string) filesize($path));
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store, max-age=0');
    readfile($path);
    exit;
}

if (isset($_GET['download'])) {
    try {
        $filename = (string) $_GET['download'];
        sendDatabaseBackupDownload(databaseBackupPath($filename), $filename);
    } catch (Throwable $e) {
        setFlash('error', $e->getMessage());
        redirect('admin/opname.php');
    }
}

if (isPost()) {
    if (!verifyCsrf()) {
        setFlash('error', 'Token CSRF tidak valid.');
        redirect('admin/opname.php');
    }

    $action = (string) ($_POST['action'] ?? '');
    try {
        if ($action === 'backup_save' || $action === 'backup_download') {
            if (!databaseHasObjects($pdo)) {
                throw new RuntimeException('Database saat ini kosong (0 tabel). Pulihkan database dari file backup sebelum membuat backup baru.');
            }
            $filename = createDatabaseBackup($pdo);
            if ($action === 'backup_download') {
                sendDatabaseBackupDownload(databaseBackupPath($filename), $filename);
            }
            setFlash('success', 'Backup database berhasil disimpan (' . $filename . ') dan tersedia pada riwayat backup.');
        } elseif ($action === 'delete_backup') {
            $filename = (string) ($_POST['filename'] ?? '');
            $path = databaseBackupPath($filename);
            if (!unlink($path)) {
                throw new RuntimeException('File backup tidak dapat dihapus.');
            }
            setFlash('success', 'File backup berhasil dihapus.');
        } elseif ($action === 'restore') {
            if (!hash_equals('RESTORE db_peminjaman_alat', trim((string) ($_POST['confirm_restore'] ?? '')))) {
                throw new RuntimeException('Konfirmasi restore tidak cocok. Ketik tepat: RESTORE db_peminjaman_alat.');
            }

            $source = (string) ($_POST['restore_source'] ?? 'saved');
            if ($source === 'saved') {
                $sourcePath = databaseBackupPath((string) ($_POST['filename'] ?? ''));
            } elseif ($source === 'upload') {
                $upload = $_FILES['sql_file'] ?? null;
                if (!is_array($upload) || (int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                    throw new RuntimeException('Pilih file .sql yang valid untuk diunggah.');
                }
                if (strtolower(pathinfo((string) $upload['name'], PATHINFO_EXTENSION)) !== 'sql'
                    || (int) $upload['size'] > DATABASE_BACKUP_MAX_BYTES
                    || !is_uploaded_file((string) $upload['tmp_name'])) {
                    throw new RuntimeException('File harus berekstensi .sql, berasal dari unggahan, dan berukuran maksimal 64 MB.');
                }
                validateDatabaseRestoreFile((string) $upload['tmp_name']);
                $filename = databaseBackupFilename('backup');
                $sourcePath = databaseBackupDirectory() . DIRECTORY_SEPARATOR . $filename;
                if (!move_uploaded_file((string) $upload['tmp_name'], $sourcePath)) {
                    throw new RuntimeException('File upload tidak dapat dipindahkan ke penyimpanan backup.');
                }
                @chmod($sourcePath, 0600);
            } else {
                throw new RuntimeException('Sumber restore tidak valid.');
            }

            $safetyFilename = restoreDatabaseBackup($pdo, $sourcePath);
            if ($safetyFilename !== '') {
                catatLog($pdo, (int) $user['id_user'], 'RESTORE DATABASE', 'Restore db_peminjaman_alat; snapshot keselamatan: ' . $safetyFilename);
                setFlash('success', 'Restore database berhasil. Snapshot sebelum restore tersimpan sebagai ' . $safetyFilename . '.');
            } else {
                catatLog($pdo, (int) $user['id_user'], 'RESTORE DATABASE', 'Restore db_peminjaman_alat dari kondisi database kosong.');
                setFlash('success', 'Restore database berhasil. Seluruh tabel, data, dan fungsi fn_hitung_denda telah dipulihkan.');
            }
        } elseif ($action === 'purge_database') {
            if (($_POST['confirm_purge_checkbox'] ?? '') !== '1') {
                throw new RuntimeException('Centang kotak konfirmasi terlebih dahulu sebelum mengosongkan database.');
            }
            if (!hash_equals('HAPUS db_peminjaman_alat', trim((string) ($_POST['confirm_purge_text'] ?? '')))) {
                throw new RuntimeException('Teks konfirmasi tidak cocok. Ketik tepat: HAPUS db_peminjaman_alat.');
            }

            $dropped = purgeDatabaseObjects($pdo);
            $summaryText = sprintf(
                '%d tabel, %d view, %d function/procedure, %d trigger, %d event',
                $dropped['tables'],
                $dropped['views'],
                $dropped['routines'],
                $dropped['triggers'],
                $dropped['events']
            );
            setFlash(
                'warning',
                'Database db_peminjaman_alat berhasil dikosongkan (' . $summaryText . ' dihapus). Gunakan panel Restore Database di bawah untuk memulihkan kembali.'
            );
        } else {
            throw new RuntimeException('Aksi backup/restore tidak dikenal.');
        }
    } catch (PDOException $e) {
        error_log('Backup/restore database gagal: ' . $e->getMessage());
        setFlash('error', extractSqlErrorMessage($e));
    } catch (Throwable $e) {
        error_log('Backup/restore database gagal: ' . $e->getMessage());
        setFlash('error', $e->getMessage());
    }
    redirect('admin/opname.php');
}

$dbStatus = inspectDatabaseStatus($pdo);
$backups = listDatabaseBackups();
$pageTitle = 'Backup & Restore Database';
$pageSubtitle = 'Kelola salinan aman, uji kosongkan database, dan pulihkan db_peminjaman_alat';
$activeMenu = 'backup';

require __DIR__ . '/../partials/header.php';
require __DIR__ . '/../partials/sidebar.php';
?>

<!-- Status Langsung Database -->
<?php if ($dbStatus['is_empty']): ?>
    <section class="mb-6 rounded-2xl border border-amber-300 bg-amber-50 p-5 shadow-sm">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div class="flex items-start gap-3">
                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-amber-500 text-white">
                    <i data-lucide="alert-triangle" class="h-5 w-5"></i>
                </span>
                <div>
                    <h2 class="text-sm font-bold text-amber-950">Database Sedang Kosong (Mode Pemulihan Admin)</h2>
                    <p class="mt-1 text-xs leading-5 text-amber-900">
                        Saat ini <code class="font-mono-code font-bold"><?= e(DB_NAME) ?></code> memiliki <strong>0 tabel</strong>, <strong>0 view</strong>, dan function <code class="font-mono-code font-bold">fn_hitung_denda</code> belum terpasang.
                        Gunakan panel <strong>Restore Database</strong> di bawah (dari <em>Backup tersimpan</em> atau <em>Unggah file .sql</em>) untuk memulihkan seluruh struktur dan data.
                    </p>
                </div>
            </div>
            <span class="inline-flex items-center gap-1.5 rounded-full bg-amber-200/80 px-3 py-1 text-xs font-bold text-amber-950">
                Menunggu Restore
            </span>
        </div>
    </section>
<?php else: ?>
    <section class="mb-6 rounded-2xl border border-slate-200 bg-white px-5 py-3.5 shadow-sm flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-2.5 text-xs text-slate-600">
            <span class="h-2.5 w-2.5 rounded-full <?= $dbStatus['has_fn_hitung_denda'] ? 'bg-emerald-500' : 'bg-amber-500' ?>"></span>
            <span>
                Status <code class="font-mono-code font-semibold text-slate-800"><?= e(DB_NAME) ?></code>:
                <strong class="text-slate-900"><?= (int) $dbStatus['tables'] ?></strong> tabel ·
                <strong class="text-slate-900"><?= (int) $dbStatus['views'] ?></strong> view ·
                <strong class="text-slate-900"><?= (int) $dbStatus['routines'] ?></strong> function/procedure ·
                <strong class="text-slate-900"><?= (int) $dbStatus['triggers'] ?></strong> trigger
            </span>
        </div>
        <div class="flex items-center gap-2 text-xs">
            <span class="rounded-full px-2.5 py-1 font-semibold <?= $dbStatus['has_fn_hitung_denda'] ? 'bg-emerald-50 text-emerald-700 ring-1 ring-emerald-600/20' : 'bg-rose-50 text-rose-700 ring-1 ring-rose-600/20' ?>">
                fn_hitung_denda: <?= $dbStatus['has_fn_hitung_denda'] ? 'Aktif' : 'Tidak ditemukan' ?>
            </span>
        </div>
    </section>
<?php endif; ?>

<section class="grid gap-5 lg:grid-cols-2">
    <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
        <div class="flex items-start gap-3">
            <div class="rounded-xl bg-indigo-50 p-3 text-indigo-700"><i data-lucide="database" class="h-5 w-5"></i></div>
            <div><h2 class="font-bold text-slate-900">Backup Database</h2><p class="mt-1 text-sm text-slate-500">Ekspor struktur, isi tabel, trigger, event, procedure, dan function termasuk fn_hitung_denda.</p></div>
        </div>
        <div class="mt-4 rounded-xl bg-slate-50 p-3 text-xs leading-5 text-slate-600">
            File disimpan di <code>storage/backups</code>, dilindungi aturan Apache dan hanya dapat diunduh oleh admin setelah login.
            <?= databaseClientAvailable('mysqldump') ? 'Ekspor menggunakan mysqldump.' : 'mysqldump tidak tersedia; ekspor memakai PDO sebagai fallback.' ?>
        </div>
        <div class="mt-4 flex flex-wrap gap-2">
            <form method="POST">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="backup_save">
                <button class="min-h-11 rounded-lg border border-indigo-200 bg-indigo-50 px-4 py-2 text-sm font-semibold text-indigo-800 hover:bg-indigo-100 disabled:opacity-50 disabled:cursor-not-allowed" type="submit" <?= $dbStatus['is_empty'] ? 'disabled' : '' ?>>Simpan Backup</button>
            </form>
            <form method="POST">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="backup_download">
                <button class="min-h-11 rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700 disabled:opacity-50 disabled:cursor-not-allowed" type="submit" <?= $dbStatus['is_empty'] ? 'disabled' : '' ?>>Backup &amp; Unduh .sql</button>
            </form>
        </div>
    </article>

    <article class="rounded-2xl border border-rose-200 bg-white p-5 shadow-sm">
        <div class="flex items-start gap-3">
            <div class="rounded-xl bg-rose-50 p-3 text-rose-700"><i data-lucide="rotate-ccw" class="h-5 w-5"></i></div>
            <div><h2 class="font-bold text-slate-900">Restore Database</h2><p class="mt-1 text-sm text-slate-500">Restore akan mengganti atau memulihkan struktur dan data database saat ini.</p></div>
        </div>
        <div class="mt-4 rounded-xl border border-amber-200 bg-amber-50 p-3 text-xs leading-5 text-amber-900">
            Saat database masih berisi data, sistem membuat snapshot keselamatan sebelum restore. Jika database sedang kosong, restore langsung memulihkan seluruh struktur, data, dan <code class="font-mono-code">fn_hitung_denda</code>. Unggah maksimal 64 MB.
        </div>
        <form method="POST" enctype="multipart/form-data" class="mt-4 space-y-3" onsubmit="return confirm('PERINGATAN: restore akan menimpa/memulihkan data db_peminjaman_alat. Lanjutkan hanya jika Anda yakin.');">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="restore">
            <label class="block text-xs font-semibold text-slate-700">Sumber file
                <select name="restore_source" id="restoreSource" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" onchange="toggleRestoreSource()">
                    <option value="saved">Backup tersimpan</option>
                    <option value="upload">Unggah file .sql</option>
                </select>
            </label>
            <label id="savedBackupField" class="block text-xs font-semibold text-slate-700">Pilih backup tersimpan
                <select name="filename" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    <option value="">Pilih file backup</option>
                    <?php foreach ($backups as $backup): ?>
                        <option value="<?= e($backup['filename']) ?>"><?= e($backup['filename']) ?> (<?= e($backup['kind']) ?>)</option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label id="uploadBackupField" class="hidden block text-xs font-semibold text-slate-700">File SQL (maksimal 64 MB)
                <input type="file" name="sql_file" accept=".sql,application/sql,text/plain" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
            </label>
            <label class="block text-xs font-semibold text-slate-700">Ketik <code>RESTORE db_peminjaman_alat</code> untuk konfirmasi
                <input type="text" name="confirm_restore" autocomplete="off" required class="mt-1 w-full rounded-lg border border-rose-300 px-3 py-2 text-sm font-mono-code">
            </label>
            <button type="submit" class="min-h-11 rounded-lg bg-rose-600 px-4 py-2 text-sm font-semibold text-white hover:bg-rose-700">Pulihkan Database</button>
        </form>
    </article>
</section>

<!-- Panel Aksi Berbahaya: Hapus / Kosongkan Database -->
<section class="mt-6 rounded-2xl border-2 border-rose-300 bg-rose-50/40 p-5 shadow-sm">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div class="flex items-start gap-3">
            <div class="rounded-xl bg-rose-600 p-3 text-white shadow-sm">
                <i data-lucide="triangle-alert" class="h-5 w-5"></i>
            </div>
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <h2 class="font-bold text-rose-950">Zona Berbahaya: Hapus / Kosongkan Database</h2>
                    <span class="rounded-full bg-rose-100 px-2.5 py-0.5 text-[11px] font-bold text-rose-800 ring-1 ring-rose-300">Khusus Uji Coba Backup &amp; Restore</span>
                </div>
                <p class="mt-1 text-xs leading-5 text-rose-900">
                    Menghapus seluruh tabel, view, trigger, event, stored procedure, dan function (termasuk <code class="font-mono-code">fn_hitung_denda</code>) pada <code class="font-mono-code font-bold"><?= e(DB_NAME) ?></code> dengan <code class="font-mono-code">SET FOREIGN_KEY_CHECKS = 0</code> lalu mengembalikannya ke <code class="font-mono-code">1</code>.
                    Setelah dikosongkan, halaman ini tetap dapat diakses oleh Admin untuk menguji pemulihan melalui <strong>Restore Database</strong>.
                </p>
            </div>
        </div>

        <?php if (!$dbStatus['is_empty']): ?>
            <div class="flex w-full min-w-0 flex-wrap gap-2 sm:w-auto sm:shrink-0">
                <form method="POST" class="w-full sm:w-auto">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="backup_save">
                    <button type="submit" class="inline-flex min-h-11 w-full items-center justify-center gap-1.5 rounded-lg border border-indigo-300 bg-white px-3.5 py-2 text-xs font-semibold text-indigo-800 hover:bg-indigo-50 transition sm:w-auto">
                        <i data-lucide="save" class="h-3.5 w-3.5"></i>
                        <span>Buat Backup .sql Dulu</span>
                    </button>
                </form>
                <form method="POST" class="w-full sm:w-auto">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="backup_download">
                    <button type="submit" class="inline-flex min-h-11 w-full items-center justify-center gap-1.5 rounded-lg bg-indigo-600 px-3.5 py-2 text-xs font-semibold text-white hover:bg-indigo-700 transition sm:w-auto">
                        <i data-lucide="download" class="h-3.5 w-3.5"></i>
                        <span>Unduh Backup .sql</span>
                    </button>
                </form>
            </div>
        <?php endif; ?>
    </div>

    <div class="mt-4 rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 text-xs leading-5 text-amber-950 flex items-start gap-2.5">
        <i data-lucide="shield-alert" class="h-4 w-4 text-amber-700 shrink-0 mt-0.5"></i>
        <div>
            <strong>Pengingat Penting:</strong> Pastikan Anda sudah membuat/menyimpan minimal 1 file backup <code class="font-mono-code">.sql</code> (di <em>Riwayat File Backup</em> atau di komputer Anda) sebelum menjalankan aksi pengosongan ini.
            <?php if (count($backups) === 0): ?>
                <span class="font-bold text-rose-700">Saat ini belum ada file backup tersimpan!</span>
            <?php else: ?>
                <span>Saat ini tersedia <strong><?= count($backups) ?></strong> file backup di penyimpanan.</span>
            <?php endif; ?>
        </div>
    </div>

    <form method="POST" id="purgeDatabaseForm" class="mt-4 space-y-3" onsubmit="return confirm('PERINGATAN KERAS: Seluruh tabel, data, view, trigger, dan function di db_peminjaman_alat akan DIHAPUS/DIKOSONGKAN sekarang! Lanjutkan hanya jika Anda sudah memiliki backup .sql dan siap menguji restore.');">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="purge_database">

        <label class="flex items-start gap-2.5 rounded-xl border border-rose-200 bg-white px-3.5 py-2.5 text-xs text-slate-700 cursor-pointer">
            <input type="checkbox" name="confirm_purge_checkbox" id="confirmPurgeCheckbox" value="1" class="mt-0.5 h-4 w-4 rounded border-rose-300 text-rose-600 focus:ring-rose-500" <?= $dbStatus['is_empty'] ? 'disabled' : '' ?>>
            <span>Saya sudah membuat cadangan <code class="font-mono-code">.sql</code> dan memahami bahwa aksi ini menghapus seluruh isi &amp; objek <code class="font-mono-code font-semibold"><?= e(DB_NAME) ?></code> untuk uji coba restore.</span>
        </label>

        <div class="flex flex-col sm:flex-row sm:items-end gap-3">
            <label class="flex-1 block text-xs font-semibold text-rose-950">
                Ketik tepat <code class="font-mono-code bg-white px-1.5 py-0.5 rounded border border-rose-200">HAPUS db_peminjaman_alat</code> untuk mengaktifkan tombol
                <input
                    type="text"
                    name="confirm_purge_text"
                    id="confirmPurgeText"
                    autocomplete="off"
                    placeholder="HAPUS db_peminjaman_alat"
                    <?= $dbStatus['is_empty'] ? 'disabled' : '' ?>
                    class="mt-1 w-full rounded-lg border border-rose-300 bg-white px-3 py-2 text-sm font-mono-code text-slate-900 focus:border-rose-600 outline-none"
                >
            </label>
            <button
                type="submit"
                id="purgeDatabaseBtn"
                disabled
                class="inline-flex items-center justify-center gap-2 rounded-lg bg-rose-700 hover:bg-rose-800 disabled:bg-slate-300 disabled:text-slate-500 disabled:cursor-not-allowed px-4 py-2.5 text-sm font-semibold text-white transition shrink-0"
            >
                <i data-lucide="trash-2" class="h-4 w-4"></i>
                <span>Kosongkan Database</span>
            </button>
        </div>
    </form>
</section>

<section class="mt-6 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 px-5 py-4">
        <div><h2 class="font-bold text-slate-900">Riwayat File Backup</h2><p class="text-xs text-slate-500">File backup dan snapshot sebelum restore yang masih tersimpan.</p></div>
        <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-600"><?= count($backups) ?> file</span>
    </div>
    <div class="overflow-x-auto">
        <table class="w-full text-left text-sm">
            <thead class="bg-slate-50 text-xs uppercase text-slate-500"><tr><th class="px-5 py-3">Nama file</th><th class="px-5 py-3">Jenis</th><th class="px-5 py-3">Ukuran</th><th class="px-5 py-3">Waktu</th><th class="px-5 py-3 text-right">Aksi</th></tr></thead>
            <tbody class="divide-y divide-slate-100">
                <?php foreach ($backups as $backup): ?>
                    <tr>
                        <td class="whitespace-nowrap px-5 py-3 font-mono-code text-xs"><?= e($backup['filename']) ?></td>
                        <td class="px-5 py-3"><?= e($backup['kind']) ?></td>
                        <td class="px-5 py-3"><?= e(number_format($backup['size'] / 1024, 1, ',', '.')) ?> KB</td>
                        <td class="whitespace-nowrap px-5 py-3"><?= e(date('d-m-Y H:i:s', $backup['modified'])) ?></td>
                        <td class="px-5 py-3 text-right">
                            <div class="inline-flex items-center gap-2">
                                <a href="<?= e(url('admin/opname.php?download=' . rawurlencode($backup['filename']))) ?>" class="rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50">Unduh</a>
                                <form method="POST" onsubmit="return confirm('Hapus file backup ini?');">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="action" value="delete_backup">
                                    <input type="hidden" name="filename" value="<?= e($backup['filename']) ?>">
                                    <button type="submit" class="rounded-lg border border-rose-200 px-3 py-1.5 text-xs font-semibold text-rose-700 hover:bg-rose-50">Hapus</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$backups): ?><tr><td colspan="5" class="px-5 py-10 text-center text-slate-400">Belum ada file backup tersimpan.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<script>
function toggleRestoreSource() {
    const upload = document.getElementById('restoreSource').value === 'upload';
    document.getElementById('savedBackupField').classList.toggle('hidden', upload);
    document.getElementById('uploadBackupField').classList.toggle('hidden', !upload);
}

document.addEventListener('DOMContentLoaded', () => {
    const cb = document.getElementById('confirmPurgeCheckbox');
    const txt = document.getElementById('confirmPurgeText');
    const btn = document.getElementById('purgeDatabaseBtn');
    const syncPurgeBtn = () => {
        if (!cb || !txt || !btn) return;
        const ok = cb.checked && txt.value.trim() === 'HAPUS db_peminjaman_alat';
        btn.disabled = !ok;
    };
    cb?.addEventListener('change', syncPurgeBtn);
    txt?.addEventListener('input', syncPurgeBtn);
    syncPurgeBtn();
});
</script>
<?php require __DIR__ . '/../partials/footer.php'; ?>
