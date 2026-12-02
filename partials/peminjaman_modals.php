<?php
/**
 * Modal Setujui, Tolak Peminjaman & Proses Pengembalian (Area Admin)
 * Membutuhkan $user dan $petugasOptions (opsional)
 */

declare(strict_types=1);

$petugasOptions = $petugasOptions ?? [
    [
        'id_user'      => (int) $user['id_user'],
        'nama_lengkap' => $user['nama_lengkap'],
        'username'     => $user['username'],
        'role'         => $user['role'],
    ],
];
?>
<!-- Modal Setujui Peminjaman -->
<div id="approveModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/60 backdrop-blur-xs p-4">
    <div class="modal-scroll-panel bg-white rounded-2xl shadow-2xl border border-slate-200 w-full max-w-md">
        <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
            <h3 class="text-base font-bold text-slate-900">Setujui Pengajuan Peminjaman</h3>
            <button type="button" onclick="window.RplInv.closeModal('approveModal')" class="inline-flex h-11 w-11 items-center justify-center rounded-lg text-slate-400 hover:bg-slate-100 hover:text-slate-600">
                <i data-lucide="x" class="w-5 h-5"></i>
            </button>
        </div>
        <form method="POST" class="p-6 space-y-4">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="setujui">
            <input type="hidden" name="id_peminjaman" id="approveIdPeminjaman" value="">

            <div class="rounded-xl bg-emerald-50 border border-emerald-200 p-3.5 text-xs text-emerald-900 space-y-1">
                <div class="font-bold text-sm" id="approveSummary"></div>
                <div id="approveDetail"></div>
            </div>

            <div>
                <label for="approvePetugas" class="block text-xs font-semibold text-slate-700 mb-1">Petugas Penyetuju</label>
                <select name="id_petugas" id="approvePetugas" class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-emerald-500 outline-none">
                    <?php foreach ($petugasOptions as $pt): ?>
                        <option value="<?= (int) $pt['id_user'] ?>" <?= (int) $pt['id_user'] === (int) $user['id_user'] ? 'selected' : '' ?>>
                            <?= e($pt['nama_lengkap']) ?> (@<?= e($pt['username']) ?> · <?= e($pt['role']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="pt-3 border-t border-slate-100 flex justify-end gap-2.5">
                <button type="button" onclick="window.RplInv.closeModal('approveModal')" class="min-h-11 rounded-xl border border-slate-200 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Batal</button>
                <button type="submit" class="min-h-11 rounded-xl bg-emerald-600 hover:bg-emerald-700 px-5 py-2 text-sm font-semibold text-white">Konfirmasi Setujui</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Tolak Peminjaman -->
<div id="rejectModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/60 backdrop-blur-xs p-4">
    <div class="modal-scroll-panel bg-white rounded-2xl shadow-2xl border border-slate-200 w-full max-w-md">
        <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
            <h3 class="text-base font-bold text-slate-900">Tolak Pengajuan Peminjaman</h3>
            <button type="button" onclick="window.RplInv.closeModal('rejectModal')" class="inline-flex h-11 w-11 items-center justify-center rounded-lg text-slate-400 hover:bg-slate-100 hover:text-slate-600">
                <i data-lucide="x" class="w-5 h-5"></i>
            </button>
        </div>
        <form method="POST" class="p-6 space-y-4">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="tolak">
            <input type="hidden" name="id_peminjaman" id="rejectIdPeminjaman" value="">

            <div class="rounded-xl bg-rose-50 border border-rose-200 p-3.5 text-xs text-rose-800">
                Transaksi: <strong id="rejectSummary" class="font-semibold"></strong>
            </div>

            <div>
                <label for="rejectPetugas" class="block text-xs font-semibold text-slate-700 mb-1">Petugas Pemroses</label>
                <select name="id_petugas" id="rejectPetugas" class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-rose-500 outline-none">
                    <?php foreach ($petugasOptions as $pt): ?>
                        <option value="<?= (int) $pt['id_user'] ?>" <?= (int) $pt['id_user'] === (int) $user['id_user'] ? 'selected' : '' ?>>
                            <?= e($pt['nama_lengkap']) ?> (@<?= e($pt['username']) ?> · <?= e($pt['role']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div>
                <label for="rejectCatatan" class="block text-xs font-semibold text-slate-700 mb-1">Alasan Penolakan *</label>
                <textarea name="catatan" id="rejectCatatan" rows="3" required maxlength="255" placeholder="Contoh: Stok alat tidak mencukupi / Alat sedang dalam perbaikan..." class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-rose-500 outline-none"></textarea>
            </div>

            <div class="pt-3 border-t border-slate-100 flex justify-end gap-2.5">
                <button type="button" onclick="window.RplInv.closeModal('rejectModal')" class="min-h-11 rounded-xl border border-slate-200 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Batal</button>
                <button type="submit" class="min-h-11 rounded-xl bg-rose-600 hover:bg-rose-700 px-5 py-2 text-sm font-semibold text-white">Konfirmasi Tolak</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Proses Pengembalian -->
<div id="returnModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/60 backdrop-blur-xs p-4">
    <div class="modal-scroll-panel bg-white rounded-2xl shadow-2xl border border-slate-200 w-full max-w-lg">
        <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
            <h3 class="text-base font-bold text-slate-900">Proses Pengembalian Alat</h3>
            <button type="button" onclick="window.RplInv.closeModal('returnModal')" class="inline-flex h-11 w-11 items-center justify-center rounded-lg text-slate-400 hover:bg-slate-100 hover:text-slate-600">
                <i data-lucide="x" class="w-5 h-5"></i>
            </button>
        </div>
        <form method="POST" class="p-6 space-y-4">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="kembalikan">
            <input type="hidden" name="id_peminjaman" id="returnIdPeminjaman" value="">

            <div class="rounded-xl bg-slate-50 border border-slate-200 p-3.5 text-xs space-y-1">
                <div class="font-bold text-slate-900 text-sm" id="returnSummary"></div>
                <div class="text-slate-600" id="returnDetail"></div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label for="returnTglKembali" class="block text-xs font-semibold text-slate-700 mb-1">Tanggal Kembali Aktual *</label>
                    <input type="date" name="tgl_kembali" id="returnTglKembali" value="<?= e(date('Y-m-d')) ?>" max="<?= e(date('Y-m-d')) ?>" required class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-indigo-500 outline-none">
                </div>
                <div>
                    <label for="returnKondisi" class="block text-xs font-semibold text-slate-700 mb-1">Kondisi Saat Kembali *</label>
                    <select name="kondisi_kembali" id="returnKondisi" required class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-indigo-500 outline-none">
                        <option value="baik">Baik</option>
                        <option value="rusak ringan">Rusak Ringan</option>
                        <option value="rusak berat">Rusak Berat</option>
                    </select>
                </div>
            </div>

            <div>
                <label for="returnPetugas" class="block text-xs font-semibold text-slate-700 mb-1">Petugas Penerima Pengembalian</label>
                <select name="id_petugas" id="returnPetugas" class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-indigo-500 outline-none">
                    <?php foreach ($petugasOptions as $pt): ?>
                        <option value="<?= (int) $pt['id_user'] ?>" <?= (int) $pt['id_user'] === (int) $user['id_user'] ? 'selected' : '' ?>>
                            <?= e($pt['nama_lengkap']) ?> (@<?= e($pt['username']) ?> · <?= e($pt['role']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Preview Denda Otomatis dari fn_hitung_denda -->
            <div id="returnFinePreview" class="rounded-xl border border-emerald-200 bg-emerald-50 p-3.5 flex items-center justify-between gap-3">
                <div class="min-w-0">
                    <div class="text-xs font-semibold text-slate-600">Kalkulasi Denda (<code class="font-mono-code">fn_hitung_denda</code>)</div>
                    <div id="returnLateText" class="text-xs font-medium text-emerald-700 mt-0.5">Menghitung keterlambatan...</div>
                </div>
                <div id="returnFineAmount" class="shrink-0 text-lg font-extrabold text-emerald-700">Rp 0</div>
            </div>

            <div>
                <label for="returnCatatan" class="block text-xs font-semibold text-slate-700 mb-1">Catatan Pengembalian (opsional)</label>
                <input type="text" name="catatan" id="returnCatatan" maxlength="255" placeholder="Catatan kondisi alat / pembayaran denda..." class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-indigo-500 outline-none">
            </div>

            <div class="pt-3 border-t border-slate-100 flex justify-end gap-2.5">
                <button type="button" onclick="window.RplInv.closeModal('returnModal')" class="min-h-11 rounded-xl border border-slate-200 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Batal</button>
                <button type="submit" class="min-h-11 rounded-xl bg-emerald-600 hover:bg-emerald-700 px-5 py-2 text-sm font-semibold text-white">Simpan Pengembalian</button>
            </div>
        </form>
    </div>
</div>

<script>
function openApproveModal(data) {
    document.getElementById('approveIdPeminjaman').value = data.id_peminjaman;
    document.getElementById('approveSummary').textContent = data.kode_trx + ' · ' + data.nama_alat;
    document.getElementById('approveDetail').textContent =
        'Peminjam: ' + data.peminjam + ' | Jumlah disetujui: ' + data.jumlah + ' unit (stok berkurang otomatis via sp_setujui_peminjaman)';
    window.RplInv.openModal('approveModal');
}

function openRejectModal(id, summary) {
    document.getElementById('rejectIdPeminjaman').value = id;
    document.getElementById('rejectSummary').textContent = summary;
    document.getElementById('rejectCatatan').value = '';
    window.RplInv.openModal('rejectModal');
}

function openReturnModal(data) {
    document.getElementById('returnIdPeminjaman').value = data.id_peminjaman;
    document.getElementById('returnSummary').textContent = data.kode_trx + ' · ' + data.nama_alat;
    document.getElementById('returnDetail').textContent =
        'Peminjam: ' + data.peminjam + ' | Jumlah: ' + data.jumlah + ' unit | Rencana Kembali: ' + data.tgl_rencana;
    document.getElementById('returnTglKembali').value = <?= json_encode(date('Y-m-d')) ?>;
    document.getElementById('returnKondisi').value = 'baik';
    document.getElementById('returnCatatan').value = '';
    window.RplInv.openModal('returnModal');
    refreshFinePreview();
}

async function refreshFinePreview() {
    const id = document.getElementById('returnIdPeminjaman')?.value;
    const tgl = document.getElementById('returnTglKembali')?.value;
    if (!id || !tgl) return;

    const box = document.getElementById('returnFinePreview');
    const lateText = document.getElementById('returnLateText');
    const amountEl = document.getElementById('returnFineAmount');

    try {
        const res = await fetch(<?= json_encode(url('api/preview_denda.php')) ?> + `?id_peminjaman=${encodeURIComponent(id)}&tgl_kembali=${encodeURIComponent(tgl)}`);
        const data = await res.json();
        if (!res.ok || !data.ok) return;

        amountEl.textContent = data.denda_formatted;
        if (data.hari_terlambat > 0) {
            box.className = 'rounded-xl border border-rose-200 bg-rose-50 p-3.5 flex items-center justify-between';
            lateText.className = 'text-xs font-semibold text-rose-700 mt-0.5';
            lateText.textContent = `Terlambat ${data.hari_terlambat} hari × ${data.jumlah} unit × Rp 2.000`;
            amountEl.className = 'text-lg font-extrabold text-rose-700';
        } else {
            box.className = 'rounded-xl border border-emerald-200 bg-emerald-50 p-3.5 flex items-center justify-between';
            lateText.className = 'text-xs font-semibold text-emerald-700 mt-0.5';
            lateText.textContent = 'Tepat waktu (0 hari terlambat)';
            amountEl.className = 'text-lg font-extrabold text-emerald-700';
        }
    } catch (_) {}
}

document.getElementById('returnTglKembali')?.addEventListener('change', refreshFinePreview);
</script>
