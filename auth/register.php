<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

startSecureSession();
if ($user = currentUser()) {
    redirect(dashboardPathForRole((string) $user['role']));
}

$errors = [];
$nameInput = '';
$usernameInput = '';
$phoneInput = '';

if (isPost()) {
    if (!verifyCsrf()) {
        $errors[] = 'Token keamanan tidak valid. Muat ulang halaman dan coba kembali.';
    } else {
        $nameInput = trim((string) ($_POST['nama_lengkap'] ?? ''));
        $usernameInput = trim((string) ($_POST['username'] ?? ''));
        $phoneInput = trim((string) ($_POST['no_telp'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        $passwordConfirm = (string) ($_POST['password_confirmation'] ?? '');

        $nameLength = preg_match_all('/./us', $nameInput);
        if ($nameInput === '' || $nameLength === false || $nameLength > 100) {
            $errors[] = 'Nama lengkap wajib diisi (maksimal 100 karakter).';
        }
        if (!preg_match('/^[A-Za-z0-9._-]{3,50}$/', $usernameInput)) {
            $errors[] = 'Username harus 3–50 karakter dan hanya boleh berisi huruf, angka, titik, garis bawah, atau tanda hubung.';
        }
        if (strlen($password) < 8 || strlen($password) > 72) {
            $errors[] = 'Password harus terdiri dari 8–72 karakter.';
        }
        if ($password !== $passwordConfirm) {
            $errors[] = 'Konfirmasi password tidak sama.';
        }

        $normalizedPhone = preg_replace('/[\s()-]/', '', $phoneInput) ?? '';
        if ($phoneInput !== '' && !preg_match('/^\+?[0-9]{6,14}$/', $normalizedPhone)) {
            $errors[] = 'Nomor telepon harus berisi 6–15 digit, boleh diawali tanda +.';
        }

        if (!$errors) {
            try {
                $pdo = getDB();
                $check = $pdo->prepare('SELECT 1 FROM users WHERE username = ? LIMIT 1');
                $check->execute([$usernameInput]);
                if ($check->fetchColumn()) {
                    $errors[] = 'Username sudah digunakan. Silakan pilih username lain.';
                } else {
                    $insert = $pdo->prepare(
                        'INSERT INTO users (nama_lengkap, username, password, role, no_telp, status)
                         VALUES (?, ?, ?, "peminjam", ?, "aktif")'
                    );
                    $insert->execute([
                        $nameInput,
                        $usernameInput,
                        password_hash($password, PASSWORD_DEFAULT),
                        $normalizedPhone !== '' ? $normalizedPhone : null,
                    ]);
                    setFlash('success', 'Pendaftaran akun peminjam berhasil. Silakan login dengan username ' . $usernameInput . '.');
                    redirect('auth/login.php');
                }
            } catch (PDOException $e) {
                if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                    $errors[] = 'Username sudah digunakan. Silakan pilih username lain.';
                } else {
                    $errors[] = extractSqlErrorMessage($e);
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Daftar Akun Peminjam · <?= e(APP_NAME) ?></title>
    <link rel="icon" type="image/jpeg" href="<?= e(url('assets/img/logo-smk-pgri2.jpg')) ?>">
    <link rel="shortcut icon" type="image/jpeg" href="<?= e(url('assets/img/logo-smk-pgri2.jpg')) ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://unpkg.com/lucide@latest"></script>
</head>
<body class="min-h-screen bg-slate-950 text-slate-900">
    <main class="min-h-screen flex items-center justify-center px-4 py-8">
        <section class="w-full max-w-xl rounded-3xl bg-white p-6 sm:p-9 shadow-2xl">
            <a href="<?= e(url('auth/login.php')) ?>" class="inline-flex items-center gap-2 text-sm font-semibold text-indigo-700 hover:underline">
                <i data-lucide="arrow-left" class="h-4 w-4"></i> Kembali ke login
            </a>
            <div class="mt-5 flex items-center gap-3">
                <img src="<?= e(url('assets/img/logo-smk-pgri2.jpg')) ?>" alt="Logo SMK PGRI 2 Ponorogo" class="h-12 w-12 rounded-2xl bg-white p-1 object-contain shadow-sm">
                <div>
                    <p class="text-xs font-bold uppercase tracking-wider text-indigo-600"><?= e(APP_NAME) ?></p>
                    <h1 class="text-2xl font-extrabold text-slate-900">Daftar Akun Peminjam</h1>
                </div>
            </div>
            <p class="mt-3 text-sm text-slate-500">Buat akun untuk mengajukan peminjaman alat dan melihat riwayat Anda. Akun baru otomatis dibuat dengan role <strong>peminjam</strong>.</p>

            <?php if ($errors): ?>
                <div role="alert" class="mt-5 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">
                    <ul class="list-disc space-y-1 pl-5">
                        <?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <form method="POST" class="mt-6 space-y-4">
                <?= csrfField() ?>
                <div>
                    <label for="nama_lengkap" class="mb-1.5 block text-sm font-semibold text-slate-700">Nama lengkap *</label>
                    <input id="nama_lengkap" name="nama_lengkap" type="text" maxlength="100" required autocomplete="name" value="<?= e($nameInput) ?>" class="w-full rounded-xl border border-slate-300 px-3.5 py-3 text-sm outline-none focus:border-indigo-500 focus:ring-4 focus:ring-indigo-500/10">
                </div>
                <div>
                    <label for="username" class="mb-1.5 block text-sm font-semibold text-slate-700">Username *</label>
                    <input id="username" name="username" type="text" maxlength="50" minlength="3" pattern="[A-Za-z0-9._\-]{3,50}" required autocomplete="username" value="<?= e($usernameInput) ?>" class="w-full rounded-xl border border-slate-300 px-3.5 py-3 text-sm outline-none focus:border-indigo-500 focus:ring-4 focus:ring-indigo-500/10">
                    <p class="mt-1 text-xs text-slate-500">3–50 karakter: huruf, angka, titik, garis bawah, atau tanda hubung.</p>
                </div>
                <div>
                    <label for="no_telp" class="mb-1.5 block text-sm font-semibold text-slate-700">Nomor telepon <span class="font-normal text-slate-400">(opsional)</span></label>
                    <input id="no_telp" name="no_telp" type="tel" maxlength="20" autocomplete="tel" value="<?= e($phoneInput) ?>" placeholder="Contoh: 081234567890" class="w-full rounded-xl border border-slate-300 px-3.5 py-3 text-sm outline-none focus:border-indigo-500 focus:ring-4 focus:ring-indigo-500/10">
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="password" class="mb-1.5 block text-sm font-semibold text-slate-700">Password *</label>
                        <input id="password" name="password" type="password" minlength="8" maxlength="72" required autocomplete="new-password" class="w-full rounded-xl border border-slate-300 px-3.5 py-3 text-sm outline-none focus:border-indigo-500 focus:ring-4 focus:ring-indigo-500/10">
                    </div>
                    <div>
                        <label for="password_confirmation" class="mb-1.5 block text-sm font-semibold text-slate-700">Ulangi password *</label>
                        <input id="password_confirmation" name="password_confirmation" type="password" minlength="8" maxlength="72" required autocomplete="new-password" class="w-full rounded-xl border border-slate-300 px-3.5 py-3 text-sm outline-none focus:border-indigo-500 focus:ring-4 focus:ring-indigo-500/10">
                    </div>
                </div>
                <div class="rounded-xl border border-indigo-100 bg-indigo-50 px-4 py-3 text-xs text-indigo-800">
                    <span class="font-semibold">Role akun: Peminjam.</span> Form pendaftaran tidak menyediakan pilihan role admin atau petugas.
                </div>
                <button type="submit" class="inline-flex w-full items-center justify-center gap-2 rounded-xl bg-indigo-600 px-4 py-3 text-sm font-bold text-white hover:bg-indigo-700 focus:outline-none focus:ring-4 focus:ring-indigo-500/20">
                    <i data-lucide="user-plus" class="h-4 w-4"></i> Daftar Akun
                </button>
            </form>
        </section>
    </main>
    <script>if (window.lucide) window.lucide.createIcons();</script>
</body>
</html>
