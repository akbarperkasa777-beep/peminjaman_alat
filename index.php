<?php
/**
 * Entry point aplikasi (redirect ke login atau dashboard berdasarkan role)
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

startSecureSession();
$user = currentUser();

if ($user) {
    redirect(dashboardPathForRole((string) ($user['role'] ?? '')));
}

redirect('auth/login.php');
