<?php
/**
 * Autentikasi, Session Guard, CSRF & Verifikasi Password berbasis role
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/functions.php';

/**
 * Memulai session PHP dengan konfigurasi cookie yang aman.
 */
function startSecureSession(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $isHttps = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';

    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'domain'   => '',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    ini_set('session.use_strict_mode', '1');
    session_name('RPL_INV_SESS');
    session_start();

    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
}

/**
 * Menghasilkan token CSRF.
 */
function csrfToken(): string
{
    startSecureSession();
    return $_SESSION['csrf_token'];
}

/**
 * Input hidden CSRF untuk disisipkan di dalam form HTML.
 */
function csrfField(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrfToken()) . '">';
}

/**
 * Validasi token CSRF pada request POST.
 */
function verifyCsrf(): bool
{
    startSecureSession();
    $submitted = (string) ($_POST['csrf_token'] ?? '');
    $session   = (string) ($_SESSION['csrf_token'] ?? '');
    return $submitted !== '' && $session !== '' && hash_equals($session, $submitted);
}

/**
 * Verifikasi password dengan password_verify() dan kompatibilitas SHA-256 data sampel jobsheet.
 */
function verifyPasswordCompat(string $plainPassword, string $storedHash): bool
{
    if ($storedHash === '') {
        return false;
    }

    // 1. Cek hash standar PHP password_hash() (bcrypt / argon2)
    if (password_verify($plainPassword, $storedHash)) {
        return true;
    }

    // 2. Kompatibilitas hash SHA-256 hex (64 karakter) pada dump SQL jobsheet
    if (preg_match('/^[a-f0-9]{64}$/i', $storedHash)) {
        return hash_equals(strtolower($storedHash), hash('sha256', $plainPassword));
    }

    return false;
}

/**
 * Mengembalikan halaman awal sesuai role setelah login.
 */
function dashboardPathForRole(string $role): string
{
    return match ($role) {
        'admin' => 'admin/index.php',
        'petugas' => 'petugas/index.php',
        'peminjam' => 'peminjam/dashboard.php',
        default => 'auth/login.php',
    };
}

/**
 * Mengambil data user yang sedang login dari session (atau null jika belum login).
 */
function currentUser(): ?array
{
    startSecureSession();
    $user = $_SESSION['user'] ?? null;
    return is_array($user) ? $user : null;
}

/**
 * Melakukan proses login user aktif dengan hash password yang valid.
 */
function attemptLogin(string $username, string $password): array
{
    startSecureSession();
    $pdo = getDB();

    $stmt = $pdo->prepare(
        'SELECT id_user, nama_lengkap, username, password, role, no_telp, status
         FROM users
         WHERE username = ?
         LIMIT 1'
    );
    $stmt->execute([trim($username)]);
    $user = $stmt->fetch();

    if (!$user) {
        return ['ok' => false, 'message' => 'Username atau password tidak sesuai.'];
    }

    if ($user['status'] !== 'aktif') {
        return ['ok' => false, 'message' => 'Akun Anda berstatus nonaktif. Silakan hubungi administrator.'];
    }

    if (!verifyPasswordCompat($password, $user['password'])) {
        return ['ok' => false, 'message' => 'Username atau password tidak sesuai.'];
    }

    session_regenerate_id(true);
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    $_SESSION['user'] = [
        'id_user'      => (int) $user['id_user'],
        'nama_lengkap' => $user['nama_lengkap'],
        'username'     => $user['username'],
        'role'         => $user['role'],
        'no_telp'      => $user['no_telp'],
        'status'       => $user['status'],
    ];

    catatLog(
        $pdo,
        (int) $user['id_user'],
        'LOGIN SISTEM',
        ucfirst($user['role']) . ' ' . $user['username'] . ' berhasil masuk ke sistem'
    );

    return ['ok' => true, 'user' => $_SESSION['user']];
}

/**
 * Memastikan user sudah login dan statusnya masih aktif di database.
 */
function requireAuth(): array
{
    startSecureSession();
    $sessionUser = currentUser();

    if (!$sessionUser) {
        setFlash('warning', 'Silakan login terlebih dahulu.');
        redirect('auth/login.php');
    }

    // Sinkronkan status & role terbaru dari database agar penonaktifan/perubahan role langsung berlaku
    $pdo = getDB();
    $allowEmptyAdminRecovery = defined('ALLOW_EMPTY_DB_ADMIN_RECOVERY')
        && ALLOW_EMPTY_DB_ADMIN_RECOVERY === true
        && (($sessionUser['role'] ?? '') === 'admin');

    try {
        $stmt = $pdo->prepare(
            'SELECT id_user, nama_lengkap, username, role, no_telp, status
             FROM users
             WHERE id_user = ?
             LIMIT 1'
        );
        $stmt->execute([(int) $sessionUser['id_user']]);
        $freshUser = $stmt->fetch();
    } catch (PDOException $e) {
        $isMissingUsersTable = ((int) ($e->errorInfo[1] ?? 0) === 1146) || ($e->getCode() === '42S02');
        if ($allowEmptyAdminRecovery && $isMissingUsersTable) {
            $GLOBALS['rplInvDatabaseRecoveryEmpty'] = true;
            return $sessionUser;
        }
        throw $e;
    }

    if (!$freshUser && $allowEmptyAdminRecovery) {
        try {
            $userCount = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
            if ($userCount === 0) {
                $GLOBALS['rplInvDatabaseRecoveryEmpty'] = true;
                return $sessionUser;
            }
        } catch (Throwable) {
            // Biarkan jatuh ke invalidasi normal di bawah
        }
    }

    if (!$freshUser || $freshUser['status'] !== 'aktif') {
        $_SESSION = [];
        session_destroy();
        startSecureSession();
        setFlash('error', 'Sesi dihentikan karena akun tidak ditemukan atau berstatus nonaktif.');
        redirect('auth/login.php');
    }

    $_SESSION['user'] = [
        'id_user'      => (int) $freshUser['id_user'],
        'nama_lengkap' => $freshUser['nama_lengkap'],
        'username'     => $freshUser['username'],
        'role'         => $freshUser['role'],
        'no_telp'      => $freshUser['no_telp'],
        'status'       => $freshUser['status'],
    ];

    return $_SESSION['user'];
}

/**
 * Role guard untuk membatasi akses halaman berdasarkan role yang diizinkan.
 *
 * @param string|array<int, string> $allowedRoles
 */
function requireRole(string|array $allowedRoles = 'admin'): array
{
    $user    = requireAuth();
    $allowed = is_array($allowedRoles) ? $allowedRoles : [$allowedRoles];

    if (!in_array($user['role'], $allowed, true)) {
        http_response_code(403);
        $dashboardUrl = url(dashboardPathForRole((string) $user['role']));
        ?>
        <!DOCTYPE html>
        <html lang="id">
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <title>403 Akses Ditolak - <?= e(APP_NAME) ?></title>
            <link rel="icon" type="image/jpeg" href="<?= e(url('assets/img/logo-smk-pgri2.jpg')) ?>">
            <link rel="shortcut icon" type="image/jpeg" href="<?= e(url('assets/img/logo-smk-pgri2.jpg')) ?>">
            <script src="https://cdn.tailwindcss.com"></script>
        </head>
        <body class="min-h-screen bg-slate-50 flex items-center justify-center p-6 text-slate-800">
            <div class="max-w-md w-full bg-white rounded-2xl border border-slate-200 shadow-xl p-8 text-center">
                <div class="mx-auto mb-4 flex h-14 w-14 items-center justify-center rounded-2xl bg-rose-50 text-rose-600 ring-1 ring-rose-200">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-7 w-7" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                    </svg>
                </div>
                <span class="inline-block rounded-full bg-rose-100 px-3 py-1 text-xs font-semibold text-rose-700 mb-3">HTTP 403 · Akses Ditolak</span>
                <h1 class="text-xl font-bold text-slate-900 mb-2">Akses Tidak Diizinkan</h1>
                <p class="text-sm text-slate-600 mb-6">
                    Akun Anda (<code><?= e($user['username']) ?></code>) memiliki role <strong><?= e(ucfirst($user['role'])) ?></strong>.
                    Role tersebut tidak diizinkan membuka halaman ini.
                </p>
                <a href="<?= e($dashboardUrl) ?>" class="inline-flex items-center justify-center rounded-xl bg-indigo-600 px-5 py-2.5 text-sm font-semibold text-white hover:bg-indigo-700 transition">
                    Kembali ke Beranda Akun
                </a>
            </div>
        </body>
        </html>
        <?php
        exit;
    }

    return $user;
}
