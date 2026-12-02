<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/transaksi_service.php';

$user = requireRole('peminjam');
$pdo = getDB();

if (isPost()) {
    if (!verifyCsrf()) {
        setFlash('error', 'Token CSRF tidak valid. Muat ulang halaman dan coba kembali.');
        redirect('peminjam/index.php');
    }

    try {
        if ((string) ($_POST['action'] ?? '') !== 'ajukan') {
            throw new RuntimeException('Aksi pengajuan tidak dikenal.');
        }

        $itemIds = $_POST['item_ids'] ?? [];
        $itemQuantities = $_POST['item_quantities'] ?? [];
        if (!is_array($itemIds) || !is_array($itemQuantities) || count($itemIds) !== count($itemQuantities)) {
            throw new RuntimeException('Daftar item pengajuan tidak valid. Pilih ulang alat dan jumlahnya.');
        }
        $items = [];
        foreach ($itemIds as $index => $itemId) {
            $items[] = [
                'id_alat' => (int) $itemId,
                'jumlah' => (int) ($itemQuantities[$index] ?? 0),
            ];
        }
        $tglPinjam = trim((string) ($_POST['tgl_pinjam'] ?? ''));
        $tglKembali = trim((string) ($_POST['tgl_kembali_rencana'] ?? ''));
        foreach ([$tglPinjam, $tglKembali] as $dateValue) {
            $date = DateTimeImmutable::createFromFormat('!Y-m-d', $dateValue);
            if (!$date || $date->format('Y-m-d') !== $dateValue) {
                throw new RuntimeException('Tanggal pinjam dan rencana kembali harus valid.');
            }
        }

        $result = ajukanPeminjamanMultiSP(
            $pdo,
            (int) $user['id_user'],
            $items,
            $tglPinjam,
            $tglKembali
        );
        if (empty($result['id_peminjaman'])) {
            throw new RuntimeException('Pengajuan tidak menghasilkan transaksi. Silakan hubungi petugas.');
        }
        setFlash(
            'success',
            'Pengajuan APJ-' . str_pad((string) $result['id_pengajuan'], 5, '0', STR_PAD_LEFT)
            . ' untuk ' . count($result['id_peminjaman']) . ' jenis alat berhasil dikirim dan menunggu persetujuan petugas.'
        );
    } catch (PDOException $e) {
        setFlash('error', extractSqlErrorMessage($e));
    } catch (RuntimeException $e) {
        setFlash('error', $e->getMessage());
    }
    redirect('peminjam/index.php');
}

$alatList = $pdo->query(
    'SELECT id_alat, kode_alat, nama_alat, nama_kategori, kondisi, stok_tersedia
     FROM v_inventaris_alat
     ORDER BY nama_alat ASC'
)->fetchAll();
$kategoriList = array_values(array_unique(array_column($alatList, 'nama_kategori')));
$availableCount = count(array_filter($alatList, static fn(array $alat): bool => (int) $alat['stok_tersedia'] > 0));
$activeLoanCount = countActiveLoanTransactions($pdo, (int) $user['id_user']);
$remainingQuota = max(0, MAX_PINJAM_AKTIF - $activeLoanCount);
$clientAlatList = array_map(
    static fn(array $alat): array => [
        'id' => (int) $alat['id_alat'],
        'nama' => (string) $alat['nama_alat'],
        'kode' => (string) $alat['kode_alat'],
        'stok' => (int) $alat['stok_tersedia'],
    ],
    $alatList
);
$pageTitle = 'Katalog & Pengajuan';
$pageSubtitle = 'Cari alat yang tersedia dan kirim pengajuan peminjaman';
$activeMenu = 'katalog';

require __DIR__ . '/../partials/header.php';
require __DIR__ . '/../partials/portal_sidebar.php';
?>
<section id="borrowForm" class="borrow-form-card box-border w-full min-w-0 max-w-full rounded-2xl bg-white border border-slate-200/80 overflow-hidden scroll-mt-24">
    <div class="px-5 py-4 border-b border-slate-100 flex items-start gap-3">
        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-indigo-50 text-indigo-700">
            <i data-lucide="send" class="h-5 w-5"></i>
        </span>
        <div>
            <h2 class="font-bold text-slate-900">Ajukan Peminjaman</h2>
            <p class="mt-1 text-xs text-slate-500">Pilih alat langsung dari katalog atau tambahkan baris item di bawah.</p>
        </div>
    </div>
    <form method="POST" class="box-border grid w-full min-w-0 grid-cols-1 items-start gap-4 p-5 sm:grid-cols-2">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="ajukan">
        <div class="min-w-0">
            <label for="tgl_pinjam" class="mb-1.5 block text-xs font-semibold text-slate-700">Tanggal pinjam *</label>
            <input type="date" name="tgl_pinjam" id="tgl_pinjam" value="<?= e(date('Y-m-d')) ?>" required class="box-border min-h-11 w-full min-w-0 max-w-full rounded-xl border border-slate-300 px-3 py-2.5 text-sm">
        </div>
        <div class="min-w-0">
            <label for="tgl_kembali_rencana" class="mb-1.5 block text-xs font-semibold text-slate-700">Rencana kembali *</label>
            <input type="date" name="tgl_kembali_rencana" id="tgl_kembali_rencana" value="<?= e(date('Y-m-d', strtotime('+3 days'))) ?>" required class="box-border min-h-11 w-full min-w-0 max-w-full rounded-xl border border-slate-300 px-3 py-2.5 text-sm">
        </div>
        <div class="min-w-0 sm:col-span-2">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <button type="button" id="addCartItem" <?= $remainingQuota === 0 ? 'disabled' : '' ?> class="inline-flex min-h-10 items-center justify-center gap-2 rounded-xl border border-indigo-200 bg-indigo-50 px-4 py-2 text-sm font-semibold text-indigo-700 hover:bg-indigo-100 disabled:cursor-not-allowed disabled:opacity-50">
                    <i data-lucide="plus" class="h-4 w-4"></i> Tambahkan jenis alat
                </button>
            </div>
            <p id="cartQuotaHint" class="mt-2 text-xs text-slate-500" aria-live="polite"></p>
            <div id="borrowCart" class="mt-3 space-y-2" aria-live="polite">
                <p id="borrowCartEmpty" class="rounded-xl border border-dashed border-slate-300 px-4 py-3 text-sm text-slate-500">Belum ada item. Tambahkan baris di sini atau pilih alat langsung dari katalog.</p>
            </div>
        </div>
        <div class="min-w-0 sm:col-span-2 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 border-t border-slate-100 pt-4">
            <span class="text-xs leading-5 text-slate-500">
                Pinjaman aktif: <strong class="text-slate-700"><?= $activeLoanCount ?>/<?= MAX_PINJAM_AKTIF ?>.</strong>
                Sisa kuota: <strong class="text-slate-700"><?= $remainingQuota ?> transaksi.</strong>
                Batas maksimal pinjaman aktif: <strong class="text-slate-700"><?= MAX_PINJAM_AKTIF ?> transaksi.</strong>
            </span>
            <button type="submit" <?= $availableCount === 0 || $remainingQuota === 0 ? 'disabled' : '' ?> class="inline-flex min-h-11 w-full sm:w-auto shrink-0 items-center justify-center gap-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 disabled:opacity-50 px-5 py-2.5 text-sm font-semibold text-white">
                <i data-lucide="send" class="w-4 h-4"></i> Kirim Pengajuan
            </button>
        </div>
    </form>
</section>

<section class="catalog-card box-border mt-6 w-full min-w-0 max-w-full rounded-2xl bg-white border border-slate-200/80 overflow-hidden">
    <div class="px-5 py-4 border-b border-slate-100">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="font-bold text-slate-900">Katalog Alat Laboratorium</h2>
                <p class="text-xs text-slate-500">Cari dan saring katalog secara langsung; klik nama alat untuk menambahkannya ke pengajuan.</p>
            </div>
            <a href="<?= e(url('peminjam/riwayat.php')) ?>" class="text-sm font-semibold text-indigo-700 hover:underline">Riwayat saya</a>
        </div>
        <div class="mt-4 grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-3">
            <label class="relative">
                <span class="sr-only">Cari nama atau kode alat</span>
                <i data-lucide="search" class="absolute left-3 top-1/2 -translate-y-1/2 h-4 w-4 text-slate-400"></i>
                <input id="catalogSearch" type="search" placeholder="Cari nama / kode alat..." class="w-full rounded-xl border border-slate-300 bg-white py-2.5 pl-9 pr-3 text-sm outline-none focus:border-indigo-500">
            </label>
            <label>
                <span class="sr-only">Filter kategori</span>
                <select id="categoryFilter" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm outline-none focus:border-indigo-500">
                    <option value="">Semua kategori</option>
                    <?php foreach ($kategoriList as $kategori): ?>
                        <option value="<?= e(mb_strtolower($kategori, 'UTF-8')) ?>"><?= e($kategori) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>
                <span class="sr-only">Filter kondisi</span>
                <select id="conditionFilter" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm outline-none focus:border-indigo-500">
                    <option value="">Semua kondisi</option>
                    <option value="baik">Baik</option>
                    <option value="rusak ringan">Rusak ringan</option>
                    <option value="rusak berat">Rusak berat</option>
                </select>
            </label>
            <label class="flex items-center gap-2 rounded-xl border border-slate-200 px-3 py-2.5 text-sm text-slate-700">
                <input id="hideEmptyStock" type="checkbox" checked class="h-4 w-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500">
                <span>Sembunyikan stok kosong</span>
            </label>
        </div>
        <p id="catalogCount" aria-live="polite" class="mt-3 text-xs text-slate-500"></p>
    </div>
    <div class="overflow-x-auto">
        <table class="w-full text-sm text-left">
            <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                <tr><th class="px-5 py-3">Kode</th><th class="px-5 py-3">Alat</th><th class="px-5 py-3">Kategori</th><th class="px-5 py-3">Kondisi</th><th class="px-5 py-3 text-center">Stok tersedia</th></tr>
            </thead>
            <tbody id="catalogRows" class="divide-y divide-slate-100">
                <?php foreach ($alatList as $alat): ?>
                    <tr
                        data-catalog-row
                        data-search="<?= e(mb_strtolower($alat['kode_alat'] . ' ' . $alat['nama_alat'], 'UTF-8')) ?>"
                        data-category="<?= e(mb_strtolower($alat['nama_kategori'], 'UTF-8')) ?>"
                        data-condition="<?= e($alat['kondisi']) ?>"
                        data-stock="<?= (int) $alat['stok_tersedia'] ?>"
                    >
                        <td class="px-5 py-3 font-mono-code text-xs"><?= e($alat['kode_alat']) ?></td>
                        <td class="px-5 py-3">
                            <?php if ((int) $alat['stok_tersedia'] > 0): ?>
                                <button type="button" data-pick-alat="<?= (int) $alat['id_alat'] ?>" class="text-left font-semibold text-indigo-700 hover:text-indigo-900 hover:underline focus:outline-none focus:ring-2 focus:ring-indigo-400 rounded">
                                    <?= e($alat['nama_alat']) ?>
                                </button>
                            <?php else: ?>
                                <span class="font-semibold text-slate-700"><?= e($alat['nama_alat']) ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="px-5 py-3"><?= e($alat['nama_kategori']) ?></td>
                        <td class="px-5 py-3"><?= kondisiBadge($alat['kondisi']) ?></td>
                        <td class="px-5 py-3 text-center font-bold <?= (int) $alat['stok_tersedia'] > 0 ? 'text-emerald-700' : 'text-rose-700' ?>">
                            <?= (int) $alat['stok_tersedia'] ?><?= (int) $alat['stok_tersedia'] === 0 ? ' · Kosong' : '' ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <tr id="catalogEmptyState" class="<?= $alatList ? 'hidden' : '' ?>">
                    <td colspan="5" class="px-5 py-8 text-center text-slate-400"><?= $alatList ? 'Tidak ada alat yang cocok dengan filter.' : 'Belum ada data alat.' ?></td>
                </tr>
            </tbody>
        </table>
    </div>
</section>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const search = document.getElementById('catalogSearch');
    const category = document.getElementById('categoryFilter');
    const condition = document.getElementById('conditionFilter');
    const hideEmpty = document.getElementById('hideEmptyStock');
    const rows = [...document.querySelectorAll('[data-catalog-row]')];
    const count = document.getElementById('catalogCount');
    const emptyState = document.getElementById('catalogEmptyState');
    const cartNode = document.getElementById('borrowCart');
    const addCartButton = document.getElementById('addCartItem');
    const quotaHint = document.getElementById('cartQuotaHint');
    const remainingQuota = <?= (int) $remainingQuota ?>;
    const availableItems = <?= json_encode(
        $clientAlatList,
        JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
    ) ?>;
    const cart = new Map();
    let nextCartKey = 1;

    const updateQuotaHint = () => {
        const remainingTypes = Math.max(0, remainingQuota - cart.size);
        addCartButton.disabled = remainingTypes === 0;
        quotaHint.textContent = remainingQuota === 0
            ? 'Kuota pinjaman aktif Anda telah habis. Selesaikan pinjaman yang masih aktif sebelum mengajukan lagi.'
            : `Sisa kuota pengajuan ini: ${remainingTypes} jenis alat.`;
    };

    const findCatalogItem = (id) => availableItems.find((item) => String(item.id) === String(id));

    const createCartEntry = (item = null) => {
        const key = `item-${nextCartKey++}`;
        cart.set(key, {
            id_alat: item ? String(item.id) : '',
            nama: item ? item.nama : '',
            kode: item ? item.kode : '',
            stok: item ? Number(item.stok) : 0,
            jumlah: 1,
        });
        return key;
    };

    const applyFilters = () => {
        const query = search.value.trim().toLocaleLowerCase('id');
        let visible = 0;
        rows.forEach((row) => {
            const matches = row.dataset.search.includes(query)
                && (!category.value || row.dataset.category === category.value)
                && (!condition.value || row.dataset.condition === condition.value)
                && (!hideEmpty.checked || Number(row.dataset.stock) > 0);
            row.classList.toggle('hidden', !matches);
            if (matches) visible++;
        });
        count.textContent = `Menampilkan ${visible} dari ${rows.length} alat`;
        emptyState.classList.toggle('hidden', visible > 0);
    };

    const renderCart = () => {
        cartNode.replaceChildren();
        if (cart.size === 0) {
            const empty = document.createElement('p');
            empty.className = 'rounded-xl border border-dashed border-slate-300 px-4 py-3 text-sm text-slate-500';
            empty.textContent = 'Belum ada item. Tambahkan baris di sini atau pilih alat langsung dari katalog.';
            cartNode.append(empty);
            updateQuotaHint();
            return;
        }

        cart.forEach((item, key) => {
            const row = document.createElement('div');
            row.className = 'grid min-w-0 grid-cols-1 items-end gap-3 rounded-xl border border-slate-200 bg-slate-50 p-3 sm:grid-cols-[minmax(0,1fr)_7rem_auto]';

            const alatField = document.createElement('div');
            alatField.className = 'min-w-0';
            const alatLabel = document.createElement('label');
            alatLabel.className = 'mb-1.5 block text-xs font-semibold text-slate-700';
            alatLabel.textContent = 'Alat *';
            const alatSelect = document.createElement('select');
            alatSelect.required = true;
            alatSelect.name = 'item_ids[]';
            alatSelect.dataset.cartSelect = key;
            alatSelect.setAttribute('aria-label', 'Alat untuk item pengajuan');
            alatSelect.className = 'box-border min-h-10 w-full min-w-0 rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm';
            const placeholder = document.createElement('option');
            placeholder.value = '';
            placeholder.textContent = 'Pilih alat';
            alatSelect.append(placeholder);
            availableItems.forEach((availableItem) => {
                const option = document.createElement('option');
                option.value = String(availableItem.id);
                option.textContent = `${availableItem.nama} (${availableItem.kode} · tersedia ${availableItem.stok})`;
                option.disabled = Number(availableItem.stok) < 1;
                alatSelect.append(option);
            });
            alatSelect.value = item.id_alat;
            alatLabel.append(alatSelect);
            const stockHint = document.createElement('p');
            stockHint.className = 'mt-1 text-[11px] leading-4 text-slate-500';
            stockHint.textContent = item.id_alat ? `Maksimal ${item.stok} unit tersedia.` : 'Pilih alat untuk melihat stok.';
            alatField.append(alatLabel, stockHint);

            const quantityField = document.createElement('div');
            quantityField.className = 'min-w-0';
            const quantityLabel = document.createElement('label');
            quantityLabel.className = 'mb-1.5 block text-xs font-semibold text-slate-700';
            quantityLabel.textContent = 'Jumlah *';
            const qty = document.createElement('input');
            qty.type = 'number';
            qty.min = '1';
            if (item.id_alat) qty.max = String(item.stok);
            qty.value = String(item.jumlah);
            qty.required = true;
            qty.setAttribute('aria-label', `Jumlah ${item.nama || 'alat'}`);
            qty.className = 'box-border min-h-10 w-full min-w-0 rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm';
            qty.dataset.cartQuantity = key;
            qty.name = 'item_quantities[]';
            quantityLabel.append(qty);
            quantityField.append(quantityLabel);

            const remove = document.createElement('button');
            remove.type = 'button';
            remove.className = 'min-h-10 rounded-lg px-3 py-2 text-xs font-semibold text-rose-700 hover:bg-rose-50';
            remove.textContent = 'Hapus';
            remove.dataset.removeCartItem = key;
            row.append(alatField, quantityField, remove);
            cartNode.append(row);
        });
        updateQuotaHint();
    };

    const addBlankCartEntry = () => {
        if (cart.size >= remainingQuota) {
            window.alert(`Sisa kuota pengajuan ini ${Math.max(0, remainingQuota - cart.size)} jenis alat.`);
            return;
        }
        const key = createCartEntry();
        renderCart();
        cartNode.querySelector(`[data-cart-select="${key}"]`)?.focus();
    };

    const addCatalogItem = (id) => {
        const item = findCatalogItem(id);
        if (!item || Number(item.stok) < 1) return;

        const existing = [...cart.entries()].find(([, cartItem]) => cartItem.id_alat === String(item.id));
        if (existing) {
            const [key, cartItem] = existing;
            if (cartItem.jumlah + 1 > Number(item.stok)) {
                window.alert(`Jumlah ${item.nama} tidak boleh melebihi stok tersedia (${item.stok} unit).`);
                return;
            }
            cartItem.jumlah += 1;
            renderCart();
            cartNode.querySelector(`[data-cart-quantity="${key}"]`)?.focus();
            return;
        }

        const blankEntry = [...cart.entries()].find(([, cartItem]) => !cartItem.id_alat);
        if (blankEntry) {
            const [key, cartItem] = blankEntry;
            cartItem.id_alat = String(item.id);
            cartItem.nama = item.nama;
            cartItem.kode = item.kode;
            cartItem.stok = Number(item.stok);
            renderCart();
            cartNode.querySelector(`[data-cart-quantity="${key}"]`)?.focus();
            return;
        }

        if (cart.size >= remainingQuota) {
            window.alert(`Anda hanya dapat menambahkan maksimal ${remainingQuota} jenis alat pada pengajuan ini.`);
            return;
        }
        const key = createCartEntry(item);
        renderCart();
        cartNode.querySelector(`[data-cart-quantity="${key}"]`)?.focus();
    };

    search.addEventListener('input', applyFilters);
    category.addEventListener('change', applyFilters);
    condition.addEventListener('change', applyFilters);
    hideEmpty.addEventListener('change', applyFilters);
    addCartButton.addEventListener('click', addBlankCartEntry);
    cartNode.addEventListener('change', (event) => {
        const select = event.target.closest('[data-cart-select]');
        if (!select) return;

        const key = select.dataset.cartSelect;
        const cartItem = cart.get(key);
        if (!cartItem) return;
        if (!select.value) {
            cartItem.id_alat = '';
            cartItem.nama = '';
            cartItem.kode = '';
            cartItem.stok = 0;
            renderCart();
            return;
        }

        const selectedItem = findCatalogItem(select.value);
        const duplicate = [...cart.entries()].some(
            ([otherKey, otherItem]) => otherKey !== key && otherItem.id_alat === select.value
        );
        if (duplicate) {
            window.alert('Alat tersebut sudah ada di daftar. Ubah jumlah pada baris alat yang sudah dipilih.');
            select.value = cartItem.id_alat;
            return;
        }
        if (!selectedItem || Number(selectedItem.stok) < 1) {
            select.value = cartItem.id_alat;
            return;
        }

        cartItem.id_alat = String(selectedItem.id);
        cartItem.nama = selectedItem.nama;
        cartItem.kode = selectedItem.kode;
        cartItem.stok = Number(selectedItem.stok);
        cartItem.jumlah = Math.min(Math.max(1, cartItem.jumlah), cartItem.stok);
        renderCart();
    });
    cartNode.addEventListener('input', (event) => {
        const input = event.target.closest('[data-cart-quantity]');
        if (!input) return;
        const item = cart.get(input.dataset.cartQuantity);
        const amount = Number(input.value);
        if (!item || !item.id_alat || !Number.isInteger(amount) || amount < 1 || amount > item.stok) return;
        item.jumlah = amount;
    });
    cartNode.addEventListener('click', (event) => {
        const button = event.target.closest('[data-remove-cart-item]');
        if (!button) return;
        cart.delete(button.dataset.removeCartItem);
        renderCart();
    });

    document.querySelectorAll('[data-pick-alat]').forEach((button) => {
        button.addEventListener('click', () => {
            addCatalogItem(button.dataset.pickAlat);
            document.getElementById('borrowForm').scrollIntoView({ behavior: 'smooth', block: 'center' });
        });
    });

    document.querySelector('#borrowForm form').addEventListener('submit', (event) => {
        const selectedItems = [...cart.values()].filter((item) => item.id_alat);
        if (selectedItems.length === 0) {
            event.preventDefault();
            window.alert('Tambahkan minimal satu jenis alat sebelum mengirim pengajuan.');
        } else if (selectedItems.length !== cart.size) {
            event.preventDefault();
            window.alert('Pilih alat untuk setiap baris atau hapus baris yang masih kosong.');
        } else if (selectedItems.length > remainingQuota) {
            event.preventDefault();
            window.alert(`Jumlah jenis alat melebihi sisa kuota ${remainingQuota} transaksi.`);
        }
    });

    applyFilters();
    renderCart();
});
</script>
<?php require __DIR__ . '/../partials/footer.php'; ?>
