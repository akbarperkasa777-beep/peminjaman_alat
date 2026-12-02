<?php
/**
 * Footer Layout Utama
 */

declare(strict_types=1);

$flashes = getFlashes();
?>
    </main>

    <footer class="no-print border-t border-slate-200/80 bg-white/60 px-6 py-3.5 text-xs text-slate-500 flex flex-wrap items-center justify-between gap-2">
        <span>&copy; <?= date('Y') ?> <strong><?= e(APP_FULL_NAME) ?></strong> · <?= e(INSTITUTION_NAME) ?> · Identitas: <strong><?= e(APP_IDENTITY_CODE) ?></strong></span>
        <span>Denda keterlambatan: <strong><?= e(formatRupiah(DENDA_PER_HARI)) ?>/hari/unit</strong> · Maks. <strong><?= MAX_PINJAM_AKTIF ?></strong> pinjaman aktif</span>
    </footer>
</div>
</div>

<script src="<?= e(url('assets/js/app.js')) ?>"></script>
<script>
    if (window.lucide) {
        window.lucide.createIcons();
    }

    function toggleMobileSidebar(open) {
        const sidebar = document.getElementById('appSidebar');
        const backdrop = document.getElementById('sidebarBackdrop');
        if (!sidebar || !backdrop) return;
        if (open) {
            sidebar.classList.remove('-translate-x-full');
            backdrop.classList.remove('hidden');
        } else {
            sidebar.classList.add('-translate-x-full');
            backdrop.classList.add('hidden');
        }
    }

    // Tampilkan flash message dari PHP session sebagai toast modern
    <?php foreach ($flashes as $flash): ?>
        window.RplInv.showToast(
            <?= json_encode((string) $flash['type']) ?>,
            <?= json_encode((string) $flash['message']) ?>
        );
    <?php endforeach; ?>
</script>
</body>
</html>
