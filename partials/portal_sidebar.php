<?php
/**
 * Navigasi khusus portal Petugas dan Peminjam.
 * Membutuhkan $user, $activeMenu, $pageTitle, dan $pageSubtitle.
 */

declare(strict_types=1);

$activeMenu = $activeMenu ?? '';
$role = (string) $user['role'];
$portalHome = dashboardPathForRole($role);
$menuItems = match ($role) {
    'petugas' => [
        ['key' => 'dashboard', 'label' => 'Dashboard Petugas', 'icon' => 'layout-dashboard', 'href' => 'petugas/index.php'],
        ['key' => 'peminjaman', 'label' => 'Sirkulasi Peminjaman', 'icon' => 'clipboard-list', 'href' => 'petugas/peminjaman.php'],
        ['key' => 'pengembalian', 'label' => 'Pengembalian', 'icon' => 'rotate-ccw', 'href' => 'petugas/pengembalian.php'],
        ['key' => 'stok', 'label' => 'Cek Stok & Alat', 'icon' => 'package-search', 'href' => 'petugas/stok.php'],
        ['key' => 'laporan', 'label' => 'Laporan Sirkulasi', 'icon' => 'chart-no-axes-column', 'href' => 'laporan.php'],
    ],
    'peminjam' => [
        ['key' => 'dashboard', 'label' => 'Dashboard', 'icon' => 'layout-dashboard', 'href' => 'peminjam/dashboard.php'],
        ['key' => 'katalog', 'label' => 'Katalog & Pengajuan', 'icon' => 'package-search', 'href' => 'peminjam/index.php'],
        ['key' => 'riwayat', 'label' => 'Riwayat Saya', 'icon' => 'history', 'href' => 'peminjam/riwayat.php'],
    ],
    default => [],
};
?>
<div id="sidebarBackdrop" class="no-print fixed inset-0 z-40 bg-slate-900/50 backdrop-blur-xs hidden lg:hidden" onclick="toggleMobileSidebar(false)"></div>
<aside id="appSidebar" class="no-print fixed inset-y-0 left-0 z-50 w-72 -translate-x-full lg:translate-x-0 lg:sticky lg:top-0 lg:h-screen lg:self-start overflow-hidden bg-slate-950 text-slate-300 flex flex-col border-r border-slate-800/80 transition-transform duration-200 ease-out shrink-0">
    <div class="h-16 px-5 flex items-center justify-between border-b border-slate-800/80">
        <a href="<?= e(url($portalHome)) ?>" class="flex items-center gap-3">
            <img src="<?= e(url('assets/img/logo-smk-pgri2.jpg')) ?>" alt="Logo SMK PGRI 2 Ponorogo" class="h-10 w-10 shrink-0 rounded-xl bg-white p-1 object-contain">
            <div class="min-w-0">
                <div class="max-w-[11rem] text-xs font-extrabold leading-tight tracking-tight text-white"><?= e(APP_NAME) ?></div>
                <div class="mt-0.5 text-[10px] leading-tight text-slate-400"><?= e(INSTITUTION_NAME) ?> · <?= $role === 'petugas' ? 'Petugas' : 'Peminjam' ?></div>
            </div>
        </a>
        <button type="button" class="lg:hidden inline-flex h-11 w-11 items-center justify-center rounded-lg text-slate-400 hover:bg-slate-900 hover:text-white" onclick="toggleMobileSidebar(false)" aria-label="Tutup menu">
            <i data-lucide="x" class="w-5 h-5"></i>
        </button>
    </div>

    <nav class="flex-1 overflow-y-auto px-3.5 py-5 space-y-1">
        <?php foreach ($menuItems as $item): ?>
            <?php $isActive = $activeMenu === $item['key']; ?>
            <a href="<?= e(url($item['href'])) ?>" class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium transition <?= $isActive ? 'bg-gradient-to-r from-indigo-600 to-indigo-500 text-white' : 'text-slate-300 hover:bg-slate-900 hover:text-white' ?>">
                <i data-lucide="<?= e($item['icon']) ?>" class="w-4 h-4"></i>
                <span><?= e($item['label']) ?></span>
            </a>
        <?php endforeach; ?>
    </nav>

    <div class="p-4 border-t border-slate-800/80 bg-slate-900/60">
        <div class="mb-3">
            <div class="text-sm font-semibold text-white truncate"><?= e($user['nama_lengkap']) ?></div>
            <div class="text-xs text-slate-400">@<?= e($user['username']) ?> · <?= e(ucfirst($role)) ?></div>
        </div>
        <a href="<?= e(url('auth/logout.php')) ?>" class="min-h-11 w-full flex items-center justify-center gap-2 rounded-xl border border-slate-700/80 bg-slate-800/80 hover:bg-rose-600 text-slate-200 hover:text-white py-2 px-3 text-xs font-semibold transition">
            <i data-lucide="log-out" class="w-3.5 h-3.5"></i>
            <span>Keluar Sistem</span>
        </a>
    </div>
</aside>

<div class="flex-1 flex flex-col min-w-0">
    <header class="app-topbar no-print sticky top-0 z-30 h-16 bg-white/90 backdrop-blur-md border-b border-slate-200/80 px-4 sm:px-6 lg:px-8 flex items-center justify-between gap-4">
        <div class="flex items-center gap-3 min-w-0">
            <button type="button" onclick="toggleMobileSidebar(true)" class="lg:hidden inline-flex h-11 w-11 items-center justify-center rounded-xl border border-slate-200 text-slate-600 hover:bg-slate-100" aria-label="Buka menu">
                <i data-lucide="menu" class="w-5 h-5"></i>
            </button>
            <div class="min-w-0">
                <h1 class="text-base sm:text-lg font-bold text-slate-900 truncate"><?= e($pageTitle) ?></h1>
                <?php if (!empty($pageSubtitle)): ?>
                    <p class="text-xs text-slate-500 truncate hidden sm:block"><?= e($pageSubtitle) ?></p>
                <?php endif; ?>
            </div>
        </div>
        <div class="flex items-center gap-2 sm:gap-3 shrink-0">
            <div class="hidden md:flex items-center gap-2 rounded-xl bg-slate-100 px-3 py-1.5 text-xs font-medium text-slate-600"><?= e(formatTanggal(date('Y-m-d'))) ?></div>
            <?= roleBadge($role) ?>
            <a href="<?= e(url('auth/logout.php')) ?>" title="Keluar Sistem" aria-label="Keluar Sistem" class="inline-flex h-11 min-w-[2.75rem] items-center justify-center gap-2 rounded-xl bg-rose-50 px-2.5 sm:px-3 text-rose-700 ring-1 ring-rose-200 hover:bg-rose-600 hover:text-white transition">
                <i data-lucide="log-out" class="h-4 w-4"></i>
                <span class="hidden sm:inline text-xs font-semibold">Keluar Sistem</span>
            </a>
        </div>
    </header>
    <main class="flex-1 min-w-0 p-4 sm:p-6 lg:p-8 max-w-7xl w-full mx-auto">
