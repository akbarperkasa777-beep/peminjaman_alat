<?php
/**
 * Halaman Login & Autentikasi (Khusus Role Admin)
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

startSecureSession();

$existingUser = currentUser();
if ($existingUser && ($existingUser['role'] ?? '') === 'admin') {
    redirect('admin/index.php');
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
                redirect('admin/index.php');
            } else {
                $error = $result['message'];
            }
        }
    }
}

$flashes = getFlashes();
$adminAccount = [
    'role'     => 'Admin · Akses Penuh',
    'badge'    => 'bg-indigo-100 text-indigo-700',
    'username' => 'admin',
    'password' => 'admin123',
    'nama'     => 'Administrator',
    'desc'     => 'Masuk ke Dashboard Admin untuk mengelola pengguna, kategori, inventaris alat, sirkulasi peminjaman, pengembalian, log aktivitas & cetak struk.',
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Masuk Admin - <?= e(APP_FULL_NAME) ?></title>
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
                        <div class="h-12 w-12 rounded-2xl bg-gradient-to-br from-indigo-600 to-cyan-500 flex items-center justify-center text-white shadow-lg shadow-indigo-500/30">
                            <i data-lucide="cpu" class="w-6 h-6"></i>
                        </div>
                        <div>
                            <div class="flex items-center gap-2">
                                <span class="text-xl font-extrabold tracking-tight text-slate-900"><?= e(APP_NAME) ?></span>
                                <span class="rounded-full bg-indigo-50 px-2.5 py-0.5 text-[11px] font-bold text-indigo-700 ring-1 ring-indigo-200">Panel Admin Lab RPL</span>
                            </div>
                            <p class="text-xs text-slate-500"><?= e(APP_SUBTITLE) ?></p>
                        </div>
                    </div>

                    <h1 class="text-2xl font-bold text-slate-900 tracking-tight mb-1.5">Masuk Administrator</h1>
                    <p class="text-sm text-slate-500 mb-6">Login dengan akun <code class="font-mono-code text-indigo-700 font-semibold">admin</code> untuk mengelola seluruh inventaris, sirkulasi peminjaman, pengembalian & struk.</p>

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
                            <span>Masuk ke Area Admin</span>
                        </button>
                    </form>
                </div>

                <div class="mt-7 pt-5 border-t border-slate-100 flex flex-wrap items-center justify-between gap-2 text-xs text-slate-400">
                    <span>Database: <code class="font-mono-code text-slate-600">db_peminjaman_alat</code></span>
                    <span>ASAS Ganjil XII RPL · PHP <?= e(PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION) ?></span>
                </div>
            </div>

            <!-- Panel Kanan: Info Akun Administrator -->
            <div class="lg:col-span-6 bg-slate-900/90 backdrop-blur-xl rounded-3xl border border-slate-800 p-7 sm:p-8 text-slate-100 flex flex-col justify-between shadow-2xl">
                <div>
                    <div class="flex items-center gap-3 mb-5">
                        <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-cyan-500/15 text-cyan-400 ring-1 ring-cyan-500/30 shrink-0">
                            <i data-lucide="key-round" class="w-5 h-5"></i>
                        </span>
                        <div>
                            <h2 class="text-base font-bold text-white">Info Akun Administrator</h2>
                            <p class="text-xs text-slate-400">Klik kartu akun di bawah untuk mengisi form login secara otomatis</p>
                        </div>
                    </div>

                    <div class="mb-6">
                        <button
                            type="button"
                            onclick="fillDemoLogin('<?= e($adminAccount['username']) ?>', '<?= e($adminAccount['password']) ?>')"
                            class="group w-full text-left rounded-2xl border border-slate-700/80 bg-gradient-to-br from-slate-800/90 to-slate-800/50 hover:border-indigo-500/70 hover:from-slate-800 hover:to-indigo-950/60 p-5 transition focus:outline-none focus:ring-2 focus:ring-indigo-500 shadow-lg"
                        >
                            <div class="flex items-center justify-between gap-2 mb-3">
                                <span class="inline-flex items-center rounded-md px-2.5 py-1 text-xs font-bold <?= $adminAccount['badge'] ?>">
                                    <?= e($adminAccount['role']) ?>
                                </span>
                                <span class="text-xs font-medium text-indigo-400 opacity-80 group-hover:opacity-100 transition flex items-center gap-1">
                                    Isi form login <i data-lucide="arrow-up-left" class="w-3.5 h-3.5"></i>
                                </span>
                            </div>

                            <div class="flex flex-wrap items-center justify-between gap-3">
                                <div>
                                    <div class="text-base font-bold text-white"><?= e($adminAccount['nama']) ?></div>
                                    <p class="mt-1 text-xs leading-relaxed text-slate-300"><?= e($adminAccount['desc']) ?></p>
                                </div>
                            </div>

                            <div class="mt-4 pt-3.5 border-t border-slate-700/70 flex flex-wrap items-center justify-between gap-2">
                                <div class="text-xs text-slate-400">Kredensial Login:</div>
                                <div class="font-mono-code text-xs sm:text-sm font-semibold text-cyan-300 bg-slate-950/70 px-3 py-1.5 rounded-lg border border-slate-700/80">
                                    <?= e($adminAccount['username']) ?> <span class="text-slate-500">/</span> <?= e($adminAccount['password']) ?>
                                </div>
                            </div>
                        </button>
                    </div>
                </div>

                <div class="rounded-2xl bg-slate-950/70 border border-slate-800 p-4">
                    <div class="text-xs font-bold uppercase tracking-wider text-slate-400 mb-2.5 flex items-center gap-1.5">
                        <i data-lucide="shield-check" class="w-4 h-4 text-emerald-400"></i>
                        Keamanan & Aturan Bisnis RPL-INV
                    </div>
                    <ul class="space-y-1.5 text-xs text-slate-300">
                        <li class="flex items-start gap-2">
                            <span class="mt-1 h-1.5 w-1.5 rounded-full bg-indigo-400 shrink-0"></span>
                            <span>Hanya akun <code class="font-mono-code text-cyan-300">role = 'admin'</code> & <code class="font-mono-code text-cyan-300">status = 'aktif'</code> yang dapat masuk ke dashboard admin.</span>
                        </li>
                        <li class="flex items-start gap-2">
                            <span class="mt-1 h-1.5 w-1.5 rounded-full bg-cyan-400 shrink-0"></span>
                            <span>Maks. <strong>3 pinjaman aktif</strong> per peminjam (<code class="font-mono-code text-cyan-300">fn_pinjam_aktif</code>) & denda <strong>Rp 2.000/hari/unit</strong> (<code class="font-mono-code text-cyan-300">fn_hitung_denda</code>).</span>
                        </li>
                        <li class="flex items-start gap-2">
                            <span class="mt-1 h-1.5 w-1.5 rounded-full bg-emerald-400 shrink-0"></span>
                            <span>Operasional peminjaman, persetujuan, pengembalian, scan barcode & cetak struk terpusat di modul Admin.</span>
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
