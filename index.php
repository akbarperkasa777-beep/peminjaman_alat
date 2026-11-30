<?php
/**
 * Entry Point Aplikasi (Redirect ke Login atau Dashboard Admin)
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

startSecureSession();
$user = currentUser();

if ($user && ($user['role'] ?? '') === 'admin') {
    redirect('admin/index.php');
}

redirect('auth/login.php');
