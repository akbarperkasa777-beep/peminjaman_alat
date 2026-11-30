<?php
/**
 * Logout & Bersihkan Session
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

startSecureSession();
$user = currentUser();

if ($user) {
    $pdo = getDB();
    catatLog(
        $pdo,
        (int) $user['id_user'],
        'LOGOUT SISTEM',
        'User ' . $user['username'] . ' keluar dari sistem'
    );
}

$_SESSION = [];

if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params['path'],
        $params['domain'],
        $params['secure'],
        $params['httponly']
    );
}

session_destroy();

startSecureSession();
setFlash('info', 'Anda telah keluar dari sistem.');
redirect('auth/login.php');
