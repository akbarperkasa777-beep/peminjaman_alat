<?php
/**
 * Manajemen Users (Admin Only)
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$user = requireRole('admin');
$pdo  = getDB();

if (isPost()) {
    if (!verifyCsrf()) {
        setFlash('error', 'Token CSRF tidak valid.');
        redirect('admin/users.php');
    }

    $action = (string) ($_POST['action'] ?? '');

    try {
        if ($action === 'create') {
            $nama     = trim((string) ($_POST['nama_lengkap'] ?? ''));
            $username = trim((string) ($_POST['username'] ?? ''));
            $password = (string) ($_POST['password'] ?? '');
            $role     = (string) ($_POST['role'] ?? 'peminjam');
            $noTelp   = trim((string) ($_POST['no_telp'] ?? ''));
            $status   = (string) ($_POST['status'] ?? 'aktif');

            if ($nama === '' || $username === '' || $password === '') {
                throw new RuntimeException('Nama lengkap, username, dan password wajib diisi.');
            }
            if (strlen($password) < 6) {
                throw new RuntimeException('Password minimal 6 karakter.');
            }
            if (!in_array($role, ['admin', 'petugas', 'peminjam'], true)) {
                throw new RuntimeException('Role tidak valid.');
            }
            if (!in_array($status, ['aktif', 'nonaktif'], true)) {
                throw new RuntimeException('Status tidak valid.');
            }

            $hash = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare(
                'INSERT INTO users (nama_lengkap, username, password, role, no_telp, status)
                 VALUES (?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([$nama, $username, $hash, $role, $noTelp !== '' ? $noTelp : null, $status]);

            catatLog($pdo, $user['id_user'], 'TAMBAH USER', "Menambahkan user {$username} ({$role})");
            setFlash('success', "User {$nama} (@{$username}) berhasil ditambahkan.");
        } elseif ($action === 'update') {
            $idTarget = (int) ($_POST['id_user'] ?? 0);
            $nama     = trim((string) ($_POST['nama_lengkap'] ?? ''));
            $username = trim((string) ($_POST['username'] ?? ''));
            $password = (string) ($_POST['password'] ?? '');
            $role     = (string) ($_POST['role'] ?? 'peminjam');
            $noTelp   = trim((string) ($_POST['no_telp'] ?? ''));
            $status   = (string) ($_POST['status'] ?? 'aktif');

            if ($idTarget <= 0 || $nama === '' || $username === '') {
                throw new RuntimeException('Data user tidak lengkap.');
            }
            if (!in_array($role, ['admin', 'petugas', 'peminjam'], true) || !in_array($status, ['aktif', 'nonaktif'], true)) {
                throw new RuntimeException('Role atau status tidak valid.');
            }
            if ($idTarget === (int) $user['id_user'] && ($status !== 'aktif' || $role !== 'admin')) {
                throw new RuntimeException('Anda tidak dapat menonaktifkan atau menurunkan role akun Anda sendiri.');
            }

            if ($password !== '') {
                if (strlen($password) < 6) {
                    throw new RuntimeException('Password baru minimal 6 karakter.');
                }
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare(
                    'UPDATE users SET nama_lengkap = ?, username = ?, password = ?, role = ?, no_telp = ?, status = ?
                     WHERE id_user = ?'
                );
                $stmt->execute([$nama, $username, $hash, $role, $noTelp !== '' ? $noTelp : null, $status, $idTarget]);
            } else {
                $stmt = $pdo->prepare(
                    'UPDATE users SET nama_lengkap = ?, username = ?, role = ?, no_telp = ?, status = ?
                     WHERE id_user = ?'
                );
                $stmt->execute([$nama, $username, $role, $noTelp !== '' ? $noTelp : null, $status, $idTarget]);
            }

            catatLog($pdo, $user['id_user'], 'EDIT USER', "Memperbarui data user ID={$idTarget} ({$username})");
            setFlash('success', "Data user {$nama} berhasil diperbarui.");
        } elseif ($action === 'toggle_status') {
            $idTarget = (int) ($_POST['id_user'] ?? 0);
            if ($idTarget === (int) $user['id_user']) {
                throw new RuntimeException('Anda tidak dapat menonaktifkan akun Anda sendiri.');
            }

            $q = $pdo->prepare('SELECT username, status FROM users WHERE id_user = ?');
            $q->execute([$idTarget]);
            $target = $q->fetch();
            if (!$target) {
                throw new RuntimeException('User tidak ditemukan.');
            }

            $newStatus = $target['status'] === 'aktif' ? 'nonaktif' : 'aktif';
            $upd = $pdo->prepare('UPDATE users SET status = ? WHERE id_user = ?');
            $upd->execute([$newStatus, $idTarget]);

            catatLog($pdo, $user['id_user'], 'UBAH STATUS USER', "Status {$target['username']} diubah menjadi {$newStatus}");
            setFlash('success', "Status user @{$target['username']} diubah menjadi {$newStatus}.");
        } elseif ($action === 'delete') {
            $idTarget = (int) ($_POST['id_user'] ?? 0);
            if ($idTarget === (int) $user['id_user']) {
                throw new RuntimeException('Keamanan: Admin tidak diperbolehkan menghapus akunnya sendiri.');
            }

            $q = $pdo->prepare('SELECT username FROM users WHERE id_user = ?');
            $q->execute([$idTarget]);
            $target = $q->fetch();
            if (!$target) {
                throw new RuntimeException('User tidak ditemukan.');
            }

            $del = $pdo->prepare('DELETE FROM users WHERE id_user = ?');
            $del->execute([$idTarget]);

            catatLog($pdo, $user['id_user'], 'HAPUS USER', "Menghapus user {$target['username']} (ID={$idTarget})");
            setFlash('success', "User @{$target['username']} berhasil dihapus.");
        }
    } catch (PDOException $e) {
        setFlash('error', extractSqlErrorMessage($e));
    } catch (RuntimeException $e) {
        setFlash('error', $e->getMessage());
    }

    redirect('admin/users.php');
}

$usersList = $pdo->query(
    'SELECT u.id_user, u.nama_lengkap, u.username, u.role, u.no_telp, u.status, u.created_at,
            (SELECT COUNT(*) FROM peminjaman p
             WHERE p.id_user = u.id_user AND p.status IN ("menunggu", "disetujui")) AS pinjam_aktif
     FROM users u
     ORDER BY FIELD(u.role, "admin", "petugas", "peminjam"), u.id_user ASC'
)->fetchAll();

$pageTitle    = 'Manajemen Users';
$pageSubtitle = 'Kelola akun admin, petugas laboratorium, dan peminjam (siswa)';
$activeMenu   = 'users';

require __DIR__ . '/../partials/header.php';
require __DIR__ . '/../partials/sidebar.php';
?>

<div class="flex flex-wrap items-center justify-between gap-4 mb-6">
    <div class="flex flex-wrap items-center gap-3 flex-1">
        <div class="relative min-w-[240px] flex-1 max-w-md">
            <i data-lucide="search" class="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2"></i>
            <input type="text" id="searchUser" placeholder="Cari nama, username, role, no. telp..." class="w-full rounded-xl border border-slate-200 bg-white pl-10 pr-4 py-2.5 text-sm focus:border-indigo-500 focus:ring-4 focus:ring-indigo-500/10 outline-none">
        </div>
        <select id="filterRole" class="rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-sm text-slate-700 focus:border-indigo-500 outline-none">
            <option value="">Semua Role</option>
            <option value="admin">Admin</option>
            <option value="petugas">Petugas</option>
            <option value="peminjam">Peminjam</option>
        </select>
    </div>

    <button type="button" onclick="openAddUserModal()" class="inline-flex items-center gap-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 px-4 py-2.5 text-sm font-semibold text-white shadow-md shadow-indigo-600/20 transition">
        <i data-lucide="user-plus" class="w-4 h-4"></i>
        <span>Tambah User</span>
    </button>
</div>

<div class="rounded-2xl bg-white border border-slate-200/80 shadow-xs overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full text-sm text-left">
            <thead class="bg-slate-50 text-xs uppercase text-slate-500 border-b border-slate-100">
                <tr>
                    <th class="px-5 py-3.5 font-semibold">Pengguna</th>
                    <th class="px-5 py-3.5 font-semibold">Username</th>
                    <th class="px-5 py-3.5 font-semibold">Role</th>
                    <th class="px-5 py-3.5 font-semibold">No. Telp</th>
                    <th class="px-5 py-3.5 font-semibold text-center">Pinjaman Aktif</th>
                    <th class="px-5 py-3.5 font-semibold">Status</th>
                    <th class="px-5 py-3.5 font-semibold text-right">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                <?php foreach ($usersList as $u): ?>
                    <?php $isSelf = (int) $u['id_user'] === (int) $user['id_user']; ?>
                    <tr
                        class="user-row hover:bg-slate-50/80 transition"
                        data-role="<?= e($u['role']) ?>"
                        data-search="<?= e(strtolower($u['nama_lengkap'] . ' ' . $u['username'] . ' ' . $u['role'] . ' ' . ($u['no_telp'] ?? ''))) ?>"
                    >
                        <td class="px-5 py-3.5">
                            <div class="flex items-center gap-3">
                                <div class="h-9 w-9 rounded-xl bg-slate-100 text-slate-700 font-bold text-xs flex items-center justify-center shrink-0">
                                    <?= e(strtoupper(substr($u['nama_lengkap'], 0, 2))) ?>
                                </div>
                                <div>
                                    <div class="font-semibold text-slate-900 flex items-center gap-2">
                                        <?= e($u['nama_lengkap']) ?>
                                        <?php if ($isSelf): ?>
                                            <span class="rounded bg-indigo-50 px-1.5 py-0.5 text-[10px] font-bold text-indigo-700">Anda</span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="text-xs text-slate-400">Terdaftar <?= e(formatTanggal($u['created_at'])) ?></div>
                                </div>
                            </div>
                        </td>
                        <td class="px-5 py-3.5 font-mono-code text-xs font-semibold text-slate-700">@<?= e($u['username']) ?></td>
                        <td class="px-5 py-3.5"><?= roleBadge($u['role']) ?></td>
                        <td class="px-5 py-3.5 text-slate-600"><?= e($u['no_telp'] ?: '-') ?></td>
                        <td class="px-5 py-3.5 text-center">
                            <span class="inline-flex items-center rounded-lg bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-700">
                                <?= (int) $u['pinjam_aktif'] ?> / <?= MAX_PINJAM_AKTIF ?>
                            </span>
                        </td>
                        <td class="px-5 py-3.5"><?= statusBadge($u['status']) ?></td>
                        <td class="px-5 py-3.5 text-right">
                            <div class="inline-flex items-center justify-end gap-1.5">
                                <button
                                    type="button"
                                    onclick='openEditUserModal(<?= json_encode([
                                        'id_user'      => (int) $u['id_user'],
                                        'nama_lengkap' => $u['nama_lengkap'],
                                        'username'     => $u['username'],
                                        'role'         => $u['role'],
                                        'no_telp'      => $u['no_telp'] ?? '',
                                        'status'       => $u['status'],
                                    ], JSON_HEX_APOS | JSON_HEX_QUOT) ?>, <?= $isSelf ? 'true' : 'false' ?>)'
                                    class="rounded-lg border border-slate-200 bg-white hover:bg-slate-50 px-2.5 py-1.5 text-xs font-semibold text-slate-700 transition"
                                    title="Edit User"
                                >
                                    Edit
                                </button>

                                <?php if (!$isSelf): ?>
                                    <form method="POST" class="inline">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="action" value="toggle_status">
                                        <input type="hidden" name="id_user" value="<?= (int) $u['id_user'] ?>">
                                        <button
                                            type="submit"
                                            class="rounded-lg border border-slate-200 bg-white hover:bg-amber-50 px-2.5 py-1.5 text-xs font-semibold text-slate-700 hover:text-amber-700 transition"
                                        >
                                            <?= $u['status'] === 'aktif' ? 'Nonaktifkan' : 'Aktifkan' ?>
                                        </button>
                                    </form>

                                    <form method="POST" class="inline" onsubmit="return confirm('Hapus user <?= e($u['nama_lengkap']) ?>? Data yang memiliki riwayat transaksi tidak bisa dihapus.');">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id_user" value="<?= (int) $u['id_user'] ?>">
                                        <button
                                            type="submit"
                                            class="rounded-lg border border-rose-200 bg-rose-50 hover:bg-rose-100 px-2.5 py-1.5 text-xs font-semibold text-rose-700 transition"
                                        >
                                            Hapus
                                        </button>
                                    </form>
                                <?php else: ?>
                                    <span class="rounded-lg bg-slate-100 px-2.5 py-1.5 text-xs text-slate-400 cursor-not-allowed" title="Tidak bisa menghapus akun sendiri">
                                        Dilindungi
                                    </span>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <tr data-empty-filter class="hidden">
                    <td colspan="7" class="px-5 py-8 text-center text-sm text-slate-400">Tidak ada pengguna yang sesuai pencarian.</td>
                </tr>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal Tambah / Edit User -->
<div id="userModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/60 backdrop-blur-xs p-4">
    <div class="modal-scroll-panel bg-white rounded-2xl shadow-2xl border border-slate-200 w-full max-w-lg">
        <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
            <h3 id="userModalTitle" class="text-base font-bold text-slate-900">Tambah User Baru</h3>
            <button type="button" onclick="window.RplInv.closeModal('userModal')" class="inline-flex h-11 w-11 items-center justify-center rounded-lg text-slate-400 hover:bg-slate-100 hover:text-slate-600">
                <i data-lucide="x" class="w-5 h-5"></i>
            </button>
        </div>
        <form method="POST" class="p-6 space-y-4">
            <?= csrfField() ?>
            <input type="hidden" name="action" id="userAction" value="create">
            <input type="hidden" name="id_user" id="userId" value="">

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div class="sm:col-span-2">
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Nama Lengkap *</label>
                    <input type="text" name="nama_lengkap" id="userNama" required maxlength="100" class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-indigo-500 outline-none">
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Username *</label>
                    <input type="text" name="username" id="userUsername" required maxlength="50" class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm font-mono-code focus:border-indigo-500 outline-none">
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">No. Telepon</label>
                    <input type="text" name="no_telp" id="userTelp" maxlength="15" placeholder="0812..." class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-indigo-500 outline-none">
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Role *</label>
                    <select name="role" id="userRole" class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-indigo-500 outline-none">
                        <option value="peminjam">Peminjam</option>
                        <option value="petugas">Petugas</option>
                        <option value="admin">Admin</option>
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Status *</label>
                    <select name="status" id="userStatus" class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-indigo-500 outline-none">
                        <option value="aktif">Aktif</option>
                        <option value="nonaktif">Nonaktif</option>
                    </select>
                </div>

                <div class="sm:col-span-2">
                    <label class="block text-xs font-semibold text-slate-700 mb-1">
                        Password <span id="passwordHint" class="font-normal text-slate-400">(minimal 6 karakter)</span>
                    </label>
                    <input type="password" name="password" id="userPassword" minlength="6" class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-indigo-500 outline-none">
                </div>
            </div>

            <div class="pt-3 border-t border-slate-100 flex justify-end gap-2.5">
                <button type="button" onclick="window.RplInv.closeModal('userModal')" class="min-h-11 rounded-xl border border-slate-200 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Batal</button>
                <button type="submit" class="min-h-11 rounded-xl bg-indigo-600 hover:bg-indigo-700 px-5 py-2 text-sm font-semibold text-white">Simpan Data</button>
            </div>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const roleFilter = document.getElementById('filterRole');
    const applyFilter = window.RplInv.bindTableFilter('#searchUser', '.user-row', (row) => {
        const selected = roleFilter.value;
        return !selected || row.dataset.role === selected;
    });
    roleFilter?.addEventListener('change', () => applyFilter && applyFilter());
});

function openAddUserModal() {
    document.getElementById('userModalTitle').textContent = 'Tambah User Baru';
    document.getElementById('userAction').value = 'create';
    document.getElementById('userId').value = '';
    document.getElementById('userNama').value = '';
    document.getElementById('userUsername').value = '';
    document.getElementById('userTelp').value = '';
    document.getElementById('userRole').value = 'peminjam';
    document.getElementById('userStatus').value = 'aktif';
    document.getElementById('userRole').disabled = false;
    document.getElementById('userStatus').disabled = false;
    const pass = document.getElementById('userPassword');
    pass.value = '';
    pass.required = true;
    document.getElementById('passwordHint').textContent = '(wajib, minimal 6 karakter)';
    window.RplInv.openModal('userModal');
}

function openEditUserModal(data, isSelf) {
    document.getElementById('userModalTitle').textContent = 'Edit User: ' + data.nama_lengkap;
    document.getElementById('userAction').value = 'update';
    document.getElementById('userId').value = data.id_user;
    document.getElementById('userNama').value = data.nama_lengkap;
    document.getElementById('userUsername').value = data.username;
    document.getElementById('userTelp').value = data.no_telp || '';
    document.getElementById('userRole').value = data.role;
    document.getElementById('userStatus').value = data.status;

    const pass = document.getElementById('userPassword');
    pass.value = '';
    pass.required = false;
    document.getElementById('passwordHint').textContent = '(kosongkan jika tidak ingin mengganti password)';

    // Pastikan field akun sendiri tetap terkirim jika tidak berubah
    if (isSelf) {
        document.getElementById('userRole').value = 'admin';
        document.getElementById('userStatus').value = 'aktif';
    }
    window.RplInv.openModal('userModal');
}
</script>

<?php require __DIR__ . '/../partials/footer.php'; ?>
