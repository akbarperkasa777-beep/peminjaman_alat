<?php
/**
 * Halaman Login & Autentikasi Multi-role
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

startSecureSession();

$existingUser = currentUser();
if ($existingUser) {
    redirect(dashboardPathForRole((string) ($existingUser['role'] ?? '')));
}

$error = '';
$usernameInput = '';

if (isPost()) {
    if (!verifyCsrf()) {
        $error = 'Token keamanan tidak valid. Silakan muat ulang halaman dan coba lagi.';
    } else {
        $usernameInput = trim((string) ($_POST['username'] ?? ''));
        $passwordInput = (string) ($_POST['password'] ?? '');

        if ($usernameInput === '' || $passwordInput === '') {
            $error = 'Username dan password wajib diisi.';
        } else {
            $result = attemptLogin($usernameInput, $passwordInput);
            if ($result['ok']) {
                $user = $result['user'];
                setFlash('success', 'Selamat datang kembali, ' . $user['nama_lengkap'] . '!');
                redirect(dashboardPathForRole((string) $user['role']));
            } else {
                $error = $result['message'];
            }
        }
    }
}

$flashes = getFlashes();
$testAccounts = [
    [
        'role' => 'Admin',
        'badge' => 'bg-indigo-100 text-indigo-700',
        'username' => 'admin',
        'password' => 'admin123',
        'nama' => 'Administrator Uji',
    ],
    [
        'role' => 'Petugas',
        'badge' => 'bg-cyan-100 text-cyan-800',
        'username' => 'petugas',
        'password' => 'petugas123',
        'nama' => 'Petugas Uji',
    ],
    [
        'role' => 'Peminjam',
        'badge' => 'bg-emerald-100 text-emerald-800',
        'username' => 'siswa',
        'password' => 'siswa123',
        'nama' => 'Peminjam Uji',
    ],
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Masuk - <?= e(APP_FULL_NAME) ?></title>
    <link rel="icon" type="image/jpeg" href="<?= e(url('assets/img/logo-smk-pgri2.jpg')) ?>">
    <link rel="shortcut icon" type="image/jpeg" href="<?= e(url('assets/img/logo-smk-pgri2.jpg')) ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@400;600&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://unpkg.com/lucide@latest"></script>
    <style>
        body { font-family: 'Plus Jakarta Sans', system-ui, sans-serif; }
        .font-mono-code { font-family: 'JetBrains Mono', monospace; }
    </style>
</head>
<body class="min-h-screen bg-slate-950 text-slate-900 relative overflow-x-hidden">
    <!-- Background dekoratif -->
    <div class="pointer-events-none fixed inset-0 overflow-hidden">
        <div class="absolute -top-40 -left-32 h-96 w-96 rounded-full bg-indigo-600/25 blur-3xl"></div>
        <div class="absolute top-1/3 -right-32 h-96 w-96 rounded-full bg-cyan-500/20 blur-3xl"></div>
        <div class="absolute -bottom-32 left-1/3 h-80 w-80 rounded-full bg-emerald-500/15 blur-3xl"></div>
    </div>

    <div class="relative z-10 min-h-screen flex items-center justify-center px-4 py-10">
        <div class="w-full max-w-5xl grid grid-cols-1 lg:grid-cols-12 gap-6 items-stretch">

            <!-- Panel Kiri: Form Login -->
            <div class="lg:col-span-6 bg-white rounded-3xl shadow-2xl border border-slate-200/80 p-7 sm:p-10 flex flex-col justify-between">
                <div>
                    <div class="flex items-center gap-3 mb-7">
                        <img src="<?= e(url('assets/img/logo-smk-pgri2.jpg')) ?>" alt="Logo SMK PGRI 2 Ponorogo" class="h-12 w-12 shrink-0 rounded-2xl bg-white p-1 object-contain shadow-md">
                        <div class="min-w-0">
                            <div class="flex items-center gap-2">
                                <span class="text-base sm:text-lg font-extrabold leading-tight tracking-tight text-slate-900"><?= e(APP_NAME) ?></span>
                            </div>
                            <p class="mt-1 text-xs text-slate-500"><?= e(INSTITUTION_NAME) ?></p>
                        </div>
                    </div>

                    <h1 class="text-2xl font-bold text-slate-900 tracking-tight mb-1.5">Masuk Sistem</h1>
                    <p class="text-sm text-slate-500 mb-6">Masuk menggunakan akun yang tersedia sesuai role Anda.</p>

                    <?php foreach ($flashes as $flash): ?>
                        <?php
                        $flashStyle = match ($flash['type']) {
                            'success' => 'bg-emerald-50 border-emerald-200 text-emerald-800',
                            'warning' => 'bg-amber-50 border-amber-200 text-amber-800',
                            default   => 'bg-rose-50 border-rose-200 text-rose-800',
                        };
                        ?>
                        <div class="mb-4 rounded-xl border px-4 py-3 text-sm font-medium flex items-start gap-2.5 <?= $flashStyle ?>">
                            <i data-lucide="info" class="w-4 h-4 mt-0.5 shrink-0"></i>
                            <span><?= e($flash['message']) ?></span>
                        </div>
                    <?php endforeach; ?>

                    <?php if ($error !== ''): ?>
                        <div class="mb-5 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-medium text-rose-800 flex items-start gap-2.5">
                            <i data-lucide="shield-alert" class="w-4 h-4 mt-0.5 shrink-0 text-rose-600"></i>
                            <span><?= e($error) ?></span>
                        </div>
                    <?php endif; ?>

                    <form method="POST" action="" id="loginForm" class="space-y-4">
                        <?= csrfField() ?>

                        <div>
                            <label for="username" class="block text-sm font-semibold text-slate-700 mb-1.5">Username</label>
                            <div class="relative">
                                <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center text-slate-400">
                                    <i data-lucide="user" class="w-4 h-4"></i>
                                </span>
                                <input
                                    type="text"
                                    id="username"
                                    name="username"
                                    value="<?= e($usernameInput) ?>"
                                    required
                                    autofocus
                                    autocomplete="username"
                                    placeholder="Masukkan username..."
                                    class="w-full rounded-xl border border-slate-300 bg-slate-50/70 pl-10 pr-4 py-2.5 text-sm text-slate-900 placeholder-slate-400 focus:bg-white focus:border-indigo-500 focus:ring-4 focus:ring-indigo-500/10 outline-none transition"
                                >
                            </div>
                        </div>

                        <div>
                            <label for="password" class="block text-sm font-semibold text-slate-700 mb-1.5">Password</label>
                            <div class="relative">
                                <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center text-slate-400">
                                    <i data-lucide="lock" class="w-4 h-4"></i>
                                </span>
                                <input
                                    type="password"
                                    id="password"
                                    name="password"
                                    required
                                    autocomplete="current-password"
                                    placeholder="Masukkan password..."
                                    class="w-full rounded-xl border border-slate-300 bg-slate-50/70 pl-10 pr-11 py-2.5 text-sm text-slate-900 placeholder-slate-400 focus:bg-white focus:border-indigo-500 focus:ring-4 focus:ring-indigo-500/10 outline-none transition"
                                >
                                <button
                                    type="button"
                                    id="togglePasswordBtn"
                                    class="absolute inset-y-0 right-0 pr-3.5 flex items-center text-slate-400 hover:text-slate-600"
                                    title="Tampilkan / sembunyikan password"
                                >
                                    <i data-lucide="eye" class="w-4 h-4" id="eyeIcon"></i>
                                </button>
                            </div>
                        </div>

                        <button
                            type="submit"
                            class="w-full rounded-xl bg-gradient-to-r from-indigo-600 to-indigo-700 hover:from-indigo-700 hover:to-indigo-800 text-white font-semibold py-3 px-4 text-sm shadow-lg shadow-indigo-600/25 flex items-center justify-center gap-2 transition active:scale-[0.99]"
                        >
                            <i data-lucide="log-in" class="w-4 h-4"></i>
                            <span>Masuk ke Sistem</span>
                        </button>
                    </form>

                    <div class="mt-4 text-center">
                        <span class="text-sm text-slate-500">Belum punya akun peminjam?</span>
                        <a href="<?= e(url('auth/register.php')) ?>" class="ml-1 text-sm font-bold text-indigo-700 hover:underline">Daftar sekarang</a>
                    </div>
                </div>

                <div class="mt-7 pt-5 border-t border-slate-100 flex flex-wrap items-center justify-between gap-2 text-xs text-slate-400">
                    <span>Database: <code class="font-mono-code text-slate-600">db_peminjaman_alat</code></span>
                    <span>Identitas <?= e(APP_IDENTITY_CODE) ?> · PHP <?= e(PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION) ?></span>
                </div>
            </div>

            <!-- Panel Kanan: Info Akun Pengujian -->
            <div class="lg:col-span-6 bg-slate-900/90 backdrop-blur-xl rounded-3xl border border-slate-800 p-7 sm:p-8 text-slate-100 flex flex-col justify-between shadow-2xl">
                <div>
                    <div class="flex items-center gap-3 mb-5">
                        <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-cyan-500/15 text-cyan-400 ring-1 ring-cyan-500/30 shrink-0">
                            <i data-lucide="key-round" class="w-5 h-5"></i>
                        </span>
                        <div>
                            <h2 class="text-base font-bold text-white">Akun Pengujian</h2>
                            <p class="text-xs text-slate-400">Klik kartu untuk mengisi form login secara otomatis</p>
                        </div>
                    </div>

                    <div class="mb-5 space-y-3">
                        <?php foreach ($testAccounts as $testAccount): ?>
                        <button
                            type="button"
                            onclick="fillDemoLogin('<?= e($testAccount['username']) ?>', '<?= e($testAccount['password']) ?>')"
                            class="group w-full text-left rounded-xl border border-slate-700/80 bg-slate-800/70 hover:border-indigo-500/70 hover:bg-indigo-950/50 p-4 transition focus:outline-none focus:ring-2 focus:ring-indigo-500"
                        >
                            <div class="flex items-center justify-between gap-2">
                                <span class="inline-flex items-center rounded-md px-2.5 py-1 text-xs font-bold <?= e($testAccount['badge']) ?>">
                                    <?= e($testAccount['role']) ?>
                                </span>
                                <span class="font-mono-code text-xs font-semibold text-cyan-300">
                                    <?= e($testAccount['username']) ?> / <?= e($testAccount['password']) ?>
                                </span>
                            </div>
                            <div class="mt-2 text-sm font-bold text-white"><?= e($testAccount['nama']) ?></div>
                        </button>
                        <?php endforeach; ?>
                    </div>
                    <p class="text-[11px] leading-relaxed text-amber-300">Akun dan password ini hanya untuk pengujian lokal. Ganti atau hapus sebelum aplikasi dipublikasikan.</p>
                </div>

                <div class="rounded-2xl bg-slate-950/70 border border-slate-800 p-4">
                    <div class="text-xs font-bold uppercase tracking-wider text-slate-400 mb-2.5 flex items-center gap-1.5">
                        <i data-lucide="shield-check" class="w-4 h-4 text-emerald-400"></i>
                        Keamanan & Aturan Sistem STERIDA
                    </div>
                    <ul class="space-y-1.5 text-xs text-slate-300">
                        <li class="flex items-start gap-2">
                            <span class="mt-1 h-1.5 w-1.5 rounded-full bg-indigo-400 shrink-0"></span>
                            <span>Hanya akun <code class="font-mono-code text-cyan-300">role = 'admin'</code> yang dapat membuka dashboard admin.</span>
                        </li>
                        <li class="flex items-start gap-2">
                            <span class="mt-1 h-1.5 w-1.5 rounded-full bg-cyan-400 shrink-0"></span>
                            <span>Maks. <strong>3 pinjaman aktif</strong> per peminjam (<code class="font-mono-code text-cyan-300">fn_pinjam_aktif</code>) & denda <strong>Rp 2.000/hari/unit</strong> (<code class="font-mono-code text-cyan-300">fn_hitung_denda</code>).</span>
                        </li>
                        <li class="flex items-start gap-2">
                            <span class="mt-1 h-1.5 w-1.5 rounded-full bg-emerald-400 shrink-0"></span>
                            <span>Petugas memiliki menu sirkulasi dan laporan; peminjam dapat mengajukan alat serta melihat riwayat miliknya.</span>
                        </li>
                    </ul>
                </div>
            </div>
        </div>
    </div>

    <script>
        lucide.createIcons();

        function fillDemoLogin(username, password) {
            const u = document.getElementById('username');
            const p = document.getElementById('password');
            u.value = username;
            p.value = password;
            u.classList.add('ring-2', 'ring-indigo-400');
            p.classList.add('ring-2', 'ring-indigo-400');
            setTimeout(() => {
                u.classList.remove('ring-2', 'ring-indigo-400');
                p.classList.remove('ring-2', 'ring-indigo-400');
            }, 600);
            u.focus();
        }

        const toggleBtn = document.getElementById('togglePasswordBtn');
        const passInput = document.getElementById('password');
        toggleBtn?.addEventListener('click', () => {
            const isPass = passInput.type === 'password';
            passInput.type = isPass ? 'text' : 'password';
            toggleBtn.innerHTML = isPass
                ? '<i data-lucide="eye-off" class="w-4 h-4"></i>'
                : '<i data-lucide="eye" class="w-4 h-4"></i>';
            lucide.createIcons();
        });
    </script>
</body>
</html>
