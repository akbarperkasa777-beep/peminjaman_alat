<?php
/**
 * Sidebar Navigasi Responsif & Topbar (Khusus Role Admin)
 * Membutuhkan $user (dari requireRole('admin')) dan $activeMenu (opsional)
 */

declare(strict_types=1);

$activeMenu = $activeMenu ?? '';
$role       = $user['role'] ?? 'admin';

// Hitung badge antrian untuk sidebar admin
$pendingCount      = 0;
$activeBorrowCount = 0;
try {
    $pdoNav = getDB();
    $counts = $pdoNav->query(
        "SELECT
            SUM(CASE WHEN status = 'menunggu' THEN 1 ELSE 0 END) AS menunggu,
            SUM(CASE WHEN status = 'disetujui' THEN 1 ELSE 0 END) AS disetujui
         FROM peminjaman"
    )->fetch();
    $pendingCount      = (int) ($counts['menunggu'] ?? 0);
    $activeBorrowCount = (int) ($counts['disetujui'] ?? 0);
} catch (Throwable) {
    // Abaikan jika gagal
}

$menuGroups = [
    'Utama' => [
        ['key' => 'dashboard', 'label' => 'Dashboard Admin', 'icon' => 'layout-dashboard', 'href' => 'admin/index.php'],
    ],
    'Master Data' => [
        ['key' => 'users', 'label' => 'Manajemen Users', 'icon' => 'users', 'href' => 'admin/users.php'],
        ['key' => 'kategori', 'label' => 'Kategori & Warna', 'icon' => 'tags', 'href' => 'admin/kategori.php'],
        ['key' => 'prefix_aset', 'label' => 'Prefix Kode Aset', 'icon' => 'hash', 'href' => 'admin/prefix_aset.php'],
        ['key' => 'alat', 'label' => 'Model Alat', 'icon' => 'wrench', 'href' => 'admin/alat.php'],
        ['key' => 'cetak_label', 'label' => 'Cetak Stiker Barcode', 'icon' => 'barcode', 'href' => 'admin/cetak_label.php'],
    ],
    'Sirkulasi & Audit' => [
        ['key' => 'peminjaman', 'label' => 'Peminjaman', 'icon' => 'clipboard-list', 'href' => 'admin/peminjaman.php', 'badge' => $pendingCount, 'badgeColor' => 'bg-amber-500 text-white'],
        ['key' => 'pengembalian', 'label' => 'Pengembalian', 'icon' => 'rotate-ccw', 'href' => 'admin/pengembalian.php', 'badge' => $activeBorrowCount, 'badgeColor' => 'bg-sky-500 text-white'],
        ['key' => 'laporan', 'label' => 'Laporan', 'icon' => 'chart-no-axes-column', 'href' => 'laporan.php'],
        ['key' => 'backup', 'label' => 'Backup & Restore', 'icon' => 'database', 'href' => 'admin/opname.php'],
        ['key' => 'log', 'label' => 'Log Aktivitas', 'icon' => 'activity', 'href' => 'admin/log_aktivitas.php'],
    ],
];
?>

<!-- Backdrop mobile -->
<div id="sidebarBackdrop" class="no-print fixed inset-0 z-40 bg-slate-900/50 backdrop-blur-xs hidden lg:hidden" onclick="toggleMobileSidebar(false)"></div>

<!-- Sidebar -->
<aside id="appSidebar" class="no-print fixed inset-y-0 left-0 z-50 w-72 -translate-x-full lg:translate-x-0 lg:sticky lg:top-0 lg:h-screen lg:self-start overflow-hidden bg-slate-950 text-slate-300 flex flex-col border-r border-slate-800/80 transition-transform duration-200 ease-out shrink-0">
    <!-- Brand -->
    <div class="h-16 px-5 flex items-center justify-between border-b border-slate-800/80">
        <a href="<?= e(url('admin/index.php')) ?>" class="flex items-center gap-3">
            <img src="<?= e(url('assets/img/logo-smk-pgri2.jpg')) ?>" alt="Logo SMK PGRI 2 Ponorogo" class="h-10 w-10 shrink-0 rounded-xl bg-white p-1 object-contain shadow-lg">
            <div class="min-w-0">
                <div class="text-sm font-extrabold tracking-tight text-white flex items-center gap-1.5">
                    <?= e(APP_NAME) ?>
                    <span class="rounded px-1.5 py-0.5 text-[10px] font-bold bg-indigo-500/20 text-indigo-300 border border-indigo-500/30">ADMIN</span>
                </div>
                <div class="text-[11px] text-slate-400"><?= e(INSTITUTION_NAME) ?></div>
            </div>
        </a>
        <button type="button" class="lg:hidden inline-flex h-11 w-11 items-center justify-center rounded-lg text-slate-400 hover:bg-slate-900 hover:text-white" onclick="toggleMobileSidebar(false)" aria-label="Tutup menu">
            <i data-lucide="x" class="w-5 h-5"></i>
        </button>
    </div>

    <!-- Navigation -->
    <nav class="flex-1 overflow-y-auto px-3.5 py-5 space-y-6">
        <?php foreach ($menuGroups as $groupName => $items): ?>
            <div>
                <div class="px-3 mb-2 text-[11px] font-bold uppercase tracking-wider text-slate-500">
                    <?= e($groupName) ?>
                </div>
                <div class="space-y-1">
                    <?php foreach ($items as $item): ?>
                        <?php $isActive = $activeMenu === $item['key']; ?>
                        <a
                            href="<?= e(url($item['href'])) ?>"
                            class="flex items-center justify-between gap-3 rounded-xl px-3 py-2.5 text-sm font-medium transition <?= $isActive
                                ? 'bg-gradient-to-r from-indigo-600 to-indigo-500 text-white shadow-md shadow-indigo-600/20'
                                : 'text-slate-300 hover:bg-slate-900 hover:text-white' ?>"
                        >
                            <span class="flex items-center gap-3">
                                <i data-lucide="<?= e($item['icon']) ?>" class="w-4 h-4 <?= $isActive ? 'text-white' : 'text-slate-400' ?>"></i>
                                <span><?= e($item['label']) ?></span>
                            </span>
                            <?php if (!empty($item['badge']) && (int) $item['badge'] > 0): ?>
                                <span class="inline-flex items-center justify-center min-w-[20px] h-5 px-1.5 rounded-full text-[11px] font-bold <?= e($item['badgeColor']) ?>">
                                    <?= (int) $item['badge'] ?>
                                </span>
                            <?php endif; ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </nav>

    <!-- User Card Footer -->
    <div class="p-4 border-t border-slate-800/80 bg-slate-900/60">
        <div class="flex items-center gap-3 mb-3">
            <div class="h-10 w-10 rounded-xl bg-indigo-500/20 border border-indigo-400/30 flex items-center justify-center text-indigo-300 font-bold text-sm shrink-0">
                <?= e(strtoupper(substr($user['nama_lengkap'], 0, 2))) ?>
            </div>
            <div class="min-w-0 flex-1">
                <div class="text-sm font-semibold text-white truncate"><?= e($user['nama_lengkap']) ?></div>
                <div class="text-xs text-slate-400 truncate flex items-center gap-1.5">
                    <span class="font-mono-code"><?= e($user['username']) ?></span>
                    <span>·</span>
                    <span class="capitalize text-cyan-300 font-medium"><?= e($user['role']) ?></span>
                </div>
            </div>
        </div>
        <a
            href="<?= e(url('auth/logout.php')) ?>"
            class="min-h-11 w-full flex items-center justify-center gap-2 rounded-xl border border-slate-700/80 bg-slate-800/80 hover:bg-rose-600 hover:border-rose-500 text-slate-200 hover:text-white py-2 px-3 text-xs font-semibold transition"
        >
            <i data-lucide="log-out" class="w-3.5 h-3.5"></i>
            <span>Keluar Sistem</span>
        </a>
    </div>
</aside>

<!-- Area Konten Utama -->
<div class="flex-1 flex flex-col min-w-0">
    <!-- Topbar -->
    <header class="app-topbar no-print sticky top-0 z-30 h-16 bg-white/90 backdrop-blur-md border-b border-slate-200/80 px-4 sm:px-6 lg:px-8 flex items-center justify-between gap-4">
        <div class="flex items-center gap-3 min-w-0">
            <button
                type="button"
                onclick="toggleMobileSidebar(true)"
                class="lg:hidden inline-flex h-11 w-11 items-center justify-center rounded-xl border border-slate-200 text-slate-600 hover:bg-slate-100"
                aria-label="Buka menu"
            >
                <i data-lucide="menu" class="w-5 h-5"></i>
            </button>
            <div class="min-w-0">
                <h1 class="text-base sm:text-lg font-bold text-slate-900 truncate"><?= e($pageTitle ?? APP_NAME) ?></h1>
                <?php if (!empty($pageSubtitle)): ?>
                    <p class="text-xs text-slate-500 truncate hidden sm:block"><?= e($pageSubtitle) ?></p>
                <?php endif; ?>
            </div>
        </div>

        <div class="flex items-center gap-2 sm:gap-3 shrink-0">
            <div class="hidden md:flex items-center gap-2 rounded-xl bg-slate-100 px-3 py-1.5 text-xs font-medium text-slate-600">
                <span class="h-2 w-2 rounded-full bg-emerald-500 animate-pulse"></span>
                <span><?= e(formatTanggal(date('Y-m-d'))) ?></span>
            </div>
            <?= roleBadge($role) ?>
            <a href="<?= e(url('auth/logout.php')) ?>" title="Keluar Sistem" aria-label="Keluar Sistem" class="inline-flex h-11 min-w-[2.75rem] items-center justify-center gap-2 rounded-xl bg-rose-50 px-2.5 sm:px-3 text-rose-700 ring-1 ring-rose-200 hover:bg-rose-600 hover:text-white transition">
                <i data-lucide="log-out" class="h-4 w-4"></i>
                <span class="hidden sm:inline text-xs font-semibold">Keluar Sistem</span>
            </a>
        </div>
    </header>

    <main class="flex-1 min-w-0 p-4 sm:p-6 lg:p-8 max-w-7xl w-full mx-auto">
