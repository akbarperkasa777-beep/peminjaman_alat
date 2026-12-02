<?php
/**
 * Kompatibilitas untuk URL landing lama; dashboard ditentukan oleh role.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$user = requireAuth();
redirect(dashboardPathForRole((string) $user['role']));
