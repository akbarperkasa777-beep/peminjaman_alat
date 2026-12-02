/**
 * JavaScript Utama Peminjaman Alat STERIDA
 * - Notifikasi Toast dinamis
 * - Pencarian & filter tabel instan
 * - Modal helper
 * - Barcode Scanner (USB Keyboard & Kamera html5-qrcode)
 */

window.RplInv = (() => {
  function showToast(type, message, duration = 4500) {
    const container = document.getElementById('toast-container');
    if (!container) return;

    const styles = {
      success: 'border-emerald-200 bg-white text-emerald-900 shadow-emerald-500/10',
      error:   'border-rose-200 bg-white text-rose-900 shadow-rose-500/10',
      warning: 'border-amber-200 bg-white text-amber-900 shadow-amber-500/10',
      info:    'border-sky-200 bg-white text-sky-900 shadow-sky-500/10',
    };

    const badgeColors = {
      success: 'bg-emerald-100 text-emerald-600',
      error:   'bg-rose-100 text-rose-600',
      warning: 'bg-amber-100 text-amber-600',
      info:    'bg-sky-100 text-sky-600',
    };

    const icons = {
      success: 'check-circle-2',
      error:   'x-circle',
      warning: 'alert-triangle',
      info:    'info',
    };

    const toast = document.createElement('div');
    toast.className = `toast-enter pointer-events-auto flex items-start gap-3 rounded-2xl border p-4 shadow-xl max-w-sm w-full ${styles[type] || styles.info}`;
    toast.innerHTML = `
      <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl ${badgeColors[type] || badgeColors.info}">
        <i data-lucide="${icons[type] || 'info'}" class="w-4 h-4"></i>
      </span>
      <div class="flex-1 text-sm font-medium leading-snug pt-0.5">${escapeHtml(message)}</div>
      <button type="button" class="text-slate-400 hover:text-slate-600 p-0.5" aria-label="Tutup">
        <i data-lucide="x" class="w-4 h-4"></i>
      </button>
    `;

    const closeBtn = toast.querySelector('button');
    const removeToast = () => {
      toast.style.opacity = '0';
      toast.style.transform = 'translateY(-6px)';
      toast.style.transition = 'all 0.2s ease';
      setTimeout(() => toast.remove(), 200);
    };

    closeBtn?.addEventListener('click', removeToast);
    container.appendChild(toast);
    if (window.lucide) window.lucide.createIcons({ nodes: [toast] });

    if (duration > 0) {
      setTimeout(removeToast, duration);
    }
  }

  function escapeHtml(str) {
    return String(str ?? '')
      .replaceAll('&', '&amp;')
      .replaceAll('<', '&lt;')
      .replaceAll('>', '&gt;')
      .replaceAll('"', '&quot;')
      .replaceAll("'", '&#039;');
  }

  function openModal(id) {
    const el = document.getElementById(id);
    if (!el) return;
    el.classList.remove('hidden');
    el.classList.add('flex');
    document.body.classList.add('overflow-hidden');
  }

  function closeModal(id) {
    const el = document.getElementById(id);
    if (!el) return;
    el.classList.add('hidden');
    el.classList.remove('flex');
    document.body.classList.remove('overflow-hidden');
  }

  function bindTableFilter(inputSelector, rowSelector, extraFilterFn = null) {
    const input = document.querySelector(inputSelector);
    if (!input) return;

    const applyFilter = () => {
      const q = input.value.trim().toLowerCase();
      const rows = document.querySelectorAll(rowSelector);
      let visibleCount = 0;

      rows.forEach((row) => {
        const text = (row.dataset.search || row.textContent || '').toLowerCase();
        const matchText = q === '' || text.includes(q);
        const matchExtra = extraFilterFn ? extraFilterFn(row) : true;
        const show = matchText && matchExtra;
        row.classList.toggle('hidden', !show);
        if (show) visibleCount++;
      });

      const emptyEl = document.querySelector('[data-empty-filter]');
      if (emptyEl) {
        emptyEl.classList.toggle('hidden', visibleCount > 0);
      }
    };

    input.addEventListener('input', applyFilter);
    return applyFilter;
  }

  /**
   * Inisialisasi widget Scan Barcode & Keranjang Multi-Item pada form peminjaman staff.
   * Mendukung scanner USB (keyboard wedge + Enter) dan kamera browser (html5-qrcode).
   */
  function initBorrowBarcodeScanner(options) {
    const {
      apiUrl,
      scanInputId = 'scanBarcodeInput',
      scanBtnId = 'scanSearchBtn',
      cameraBtnId = 'toggleCameraBtn',
      cameraBoxId = 'cameraScannerBox',
      cameraReaderId = 'cameraQrReader',
      selectAlatId = 'id_alat',
      previewBoxId = 'barcodePreviewBox',
      jumlahInputId = 'jumlah',
      alatCatalog = [],
      maxPinjamAktif = 3,
      allowSelectUser = true,
    } = options;

    const form = document.getElementById('staffBorrowForm');
    const selectUser = document.getElementById('id_user');
    const borrowerQuotaInfo = document.getElementById('borrowerQuotaInfo');
    const scanInput = document.getElementById(scanInputId);
    const scanBtn = document.getElementById(scanBtnId);
    const autoAddOnScan = document.getElementById('autoAddOnScan');
    const cameraBtn = document.getElementById(cameraBtnId);
    const cameraBox = document.getElementById(cameraBoxId);
    const selectAlat = document.getElementById(selectAlatId);
    const selectUnit = document.getElementById('id_unit');
    const previewBox = document.getElementById(previewBoxId);
    const jumlahInput = document.getElementById(jumlahInputId);
    const addPickerBtn = document.getElementById('addPickerToCartBtn');
    const addBlankBtn = document.getElementById('addBlankStaffCartBtn');
    const cartContainer = document.getElementById('staffBorrowCart');
    const cartCountBadge = document.getElementById('staffCartCountBadge');
    const submitBtn = document.getElementById('submitStaffBorrowBtn');
    const tglPinjamInput = document.getElementById('tgl_pinjam');
    const tglKembaliInput = document.getElementById('tgl_kembali_rencana');
    const availableUnitsByAlat = options.availableUnitsByAlat || {};

    if (!scanInput || !selectAlat) return;

    let html5Scanner = null;
    let cameraActive = false;
    const cart = new Map();
    let nextCartKey = 1;

    function findCatalogItem(idAlat) {
      return alatCatalog.find((item) => String(item.id) === String(idAlat)) || null;
    }

    function getQuotaState() {
      if (!allowSelectUser || !selectUser) {
        return { selected: true, aktif: 0, sisa: maxPinjamAktif, nama: '' };
      }
      const opt = selectUser.options[selectUser.selectedIndex];
      if (!selectUser.value || !opt) {
        return { selected: false, aktif: 0, sisa: maxPinjamAktif, nama: '' };
      }
      const aktif = Number(opt.dataset.aktif ?? 0);
      const sisa = Math.max(0, Number(opt.dataset.sisa ?? (maxPinjamAktif - aktif)));
      return {
        selected: true,
        aktif,
        sisa,
        nama: opt.dataset.nama || opt.textContent || '',
      };
    }

    function updateQuotaUI() {
      const q = getQuotaState();
      const cartCount = cart.size;
      const remainingAfter = Math.max(0, q.sisa - cartCount);

      if (cartCountBadge) {
        cartCountBadge.textContent = `${cartCount} jenis alat`;
      }

      if (borrowerQuotaInfo) {
        if (!q.selected) {
          borrowerQuotaInfo.className = 'mt-2 rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-xs text-slate-600';
          borrowerQuotaInfo.textContent = `Pilih peminjam untuk melihat sisa kuota (maksimal ${maxPinjamAktif} transaksi aktif).`;
        } else if (q.sisa === 0) {
          borrowerQuotaInfo.className = 'mt-2 rounded-xl border border-rose-200 bg-rose-50 px-3 py-2 text-xs font-medium text-rose-700';
          borrowerQuotaInfo.innerHTML = `Kuota peminjam penuh (<strong>${q.aktif}/${maxPinjamAktif}</strong> aktif). <strong>Sisa kuota: 0</strong> — tidak dapat mengajukan pinjaman baru.`;
        } else if (cartCount > q.sisa) {
          borrowerQuotaInfo.className = 'mt-2 rounded-xl border border-rose-200 bg-rose-50 px-3 py-2 text-xs font-medium text-rose-700';
          borrowerQuotaInfo.innerHTML = `Aktif: <strong>${q.aktif}/${maxPinjamAktif}</strong> · Sisa kuota: <strong>${q.sisa}</strong> · Daftar berisi <strong>${cartCount}</strong> jenis (melebihi sisa kuota!).`;
        } else {
          const cls = remainingAfter === 0
            ? 'border-amber-200 bg-amber-50 text-amber-800'
            : 'border-indigo-200 bg-indigo-50/70 text-indigo-800';
          borrowerQuotaInfo.className = `mt-2 rounded-xl border px-3 py-2 text-xs ${cls}`;
          borrowerQuotaInfo.innerHTML = `Aktif saat ini: <strong>${q.aktif}/${maxPinjamAktif}</strong> · Sisa kuota awal: <strong>${q.sisa}</strong> · Di daftar: <strong>${cartCount}</strong> · Sisa kuota setelah ajukan: <strong>${remainingAfter}</strong>`;
        }
      }

      const quotaExhausted = q.selected && remainingAfter === 0;
      if (addBlankBtn) addBlankBtn.disabled = quotaExhausted;
      if (addPickerBtn) addPickerBtn.disabled = q.selected && q.sisa === 0;
      if (submitBtn) submitBtn.disabled = q.selected && q.sisa === 0;
    }

    function populateUnitSelectElement(targetSelect, idAlat, preferredUnitId = '') {
      if (!targetSelect) return;
      const units = availableUnitsByAlat[String(idAlat)] || [];
      targetSelect.innerHTML = '<option value="">-- Opsional: Pilih Unit Fisik --</option>';
      units.forEach((u) => {
        const opt = document.createElement('option');
        opt.value = String(u.id_unit);
        const loc = [u.lokasi, u.kode_meja].filter(Boolean).join(' · ');
        opt.textContent = `${u.kode_aset}${loc ? ' (' + loc + ')' : ''}`;
        targetSelect.appendChild(opt);
      });
      if (preferredUnitId) {
        targetSelect.value = String(preferredUnitId);
      }
    }

    function populateUnitSelect(idAlat, preferredUnitId = '') {
      populateUnitSelectElement(selectUnit, idAlat, preferredUnitId);
    }

    function renderCart() {
      if (!cartContainer) return;
      cartContainer.replaceChildren();

      if (cart.size === 0) {
        const empty = document.createElement('p');
        empty.className = 'rounded-xl border border-dashed border-slate-300 px-4 py-3 text-xs text-slate-500';
        empty.innerHTML = 'Belum ada item di daftar. Scan QR/barcode, klik <strong>Tambah ke Daftar</strong>, atau klik <strong>Tambah Baris Item</strong> untuk memasukkan 1 atau lebih jenis alat.';
        cartContainer.appendChild(empty);
        updateQuotaUI();
        return;
      }

      cart.forEach((entry, key) => {
        const row = document.createElement('div');
        row.className = 'grid grid-cols-1 md:grid-cols-12 items-end gap-3 rounded-xl border border-slate-200 bg-slate-50/80 p-3';

        // 1. Model alat
        const alatCol = document.createElement('div');
        alatCol.className = 'md:col-span-5 min-w-0';
        const alatLabel = document.createElement('label');
        alatLabel.className = 'block text-[11px] font-semibold text-slate-700 mb-1';
        alatLabel.textContent = 'Model / Jenis Alat *';
        const alatSel = document.createElement('select');
        alatSel.name = 'item_ids[]';
        alatSel.required = true;
        alatSel.dataset.cartSelect = key;
        alatSel.className = 'w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs focus:border-indigo-500 outline-none';
        const ph = document.createElement('option');
        ph.value = '';
        ph.textContent = '-- Pilih Jenis Alat --';
        alatSel.appendChild(ph);
        alatCatalog.forEach((cat) => {
          const opt = document.createElement('option');
          opt.value = String(cat.id);
          opt.textContent = `[${cat.kode}] ${cat.nama} (Stok: ${cat.stok})`;
          if (Number(cat.stok) < 1 && String(cat.id) !== entry.id_alat) {
            opt.disabled = true;
          }
          alatSel.appendChild(opt);
        });
        alatSel.value = entry.id_alat;
        const stokHint = document.createElement('div');
        stokHint.className = 'mt-1 text-[11px] text-slate-500';
        stokHint.textContent = entry.id_alat ? `Stok tersedia: ${entry.stok} unit` : 'Pilih jenis alat terlebih dahulu.';
        alatCol.append(alatLabel, alatSel, stokHint);

        // 2. Unit fisik opsional
        const unitCol = document.createElement('div');
        unitCol.className = 'md:col-span-4 min-w-0';
        const unitLabel = document.createElement('label');
        unitLabel.className = 'block text-[11px] font-semibold text-slate-700 mb-1';
        unitLabel.textContent = 'Unit Fisik (opsional)';
        const unitSel = document.createElement('select');
        unitSel.name = 'item_units[]';
        unitSel.dataset.cartUnit = key;
        unitSel.className = 'w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-mono-code focus:border-indigo-500 outline-none';
        if (entry.id_alat) {
          populateUnitSelectElement(unitSel, entry.id_alat, entry.id_unit);
        } else {
          unitSel.innerHTML = '<option value="">-- Opsional: Pilih Unit Fisik --</option>';
        }
        const unitHint = document.createElement('div');
        unitHint.className = 'mt-1 text-[11px] text-slate-400';
        const unitCount = entry.id_alat ? (availableUnitsByAlat[String(entry.id_alat)] || []).length : 0;
        unitHint.textContent = entry.id_alat
          ? (unitCount > 0 ? `${unitCount} unit tersedia untuk dipilih` : 'Tidak ada unit terdaftar / opsional')
          : 'Tersedia setelah memilih alat';
        unitCol.append(unitLabel, unitSel, unitHint);

        // 3. Jumlah
        const qtyCol = document.createElement('div');
        qtyCol.className = 'md:col-span-2 min-w-0';
        const qtyLabel = document.createElement('label');
        qtyLabel.className = 'block text-[11px] font-semibold text-slate-700 mb-1';
        qtyLabel.textContent = 'Jumlah *';
        const qtyInp = document.createElement('input');
        qtyInp.type = 'number';
        qtyInp.name = 'item_quantities[]';
        qtyInp.min = '1';
        if (entry.id_alat && entry.stok > 0) {
          qtyInp.max = String(entry.stok);
        }
        qtyInp.value = String(entry.jumlah);
        qtyInp.required = true;
        qtyInp.dataset.cartQty = key;
        qtyInp.className = 'w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs focus:border-indigo-500 outline-none';
        const qtyHint = document.createElement('div');
        qtyHint.className = 'mt-1 text-[11px] text-slate-400';
        qtyHint.textContent = entry.id_alat ? `Maks. ${entry.stok}` : 'Min. 1';
        qtyCol.append(qtyLabel, qtyInp, qtyHint);

        // 4. Hapus
        const actCol = document.createElement('div');
        actCol.className = 'md:col-span-1 flex md:justify-end';
        const delBtn = document.createElement('button');
        delBtn.type = 'button';
        delBtn.dataset.removeCart = key;
        delBtn.className = 'w-full md:w-auto inline-flex items-center justify-center gap-1 rounded-lg border border-rose-200 bg-white hover:bg-rose-50 px-2.5 py-2 text-xs font-semibold text-rose-700 transition';
        delBtn.title = 'Hapus item dari daftar';
        delBtn.innerHTML = '<i data-lucide="trash-2" class="w-3.5 h-3.5"></i><span class="md:hidden">Hapus</span>';
        actCol.appendChild(delBtn);

        row.append(alatCol, unitCol, qtyCol, actCol);
        cartContainer.appendChild(row);
      });

      if (window.lucide) {
        window.lucide.createIcons({ nodes: [cartContainer] });
      }
      updateQuotaUI();
    }

    function addItemToCart({ id_alat, id_unit = '', jumlah = 1 }) {
      const cat = findCatalogItem(id_alat);
      if (!cat) {
        showToast('error', 'Pilih model alat yang valid terlebih dahulu.');
        return false;
      }
      if (Number(cat.stok) < 1) {
        showToast('warning', `Stok "${cat.nama}" sedang kosong (0 unit).`);
        return false;
      }

      const qty = Math.max(1, Number(jumlah) || 1);
      if (qty > Number(cat.stok)) {
        showToast('warning', `Jumlah melebihi stok tersedia untuk "${cat.nama}" (${cat.stok} unit).`);
        return false;
      }

      const q = getQuotaState();
      if (q.selected && q.sisa === 0) {
        showToast('error', `Kuota peminjam sudah penuh (${q.aktif}/${maxPinjamAktif} aktif).`);
        return false;
      }

      // Cek apakah jenis alat sudah ada di daftar
      const existingEntry = [...cart.entries()].find(([, item]) => item.id_alat === String(cat.id));
      if (existingEntry) {
        const [key, item] = existingEntry;
        if (id_unit) {
          item.id_unit = String(id_unit);
          item.jumlah = qty;
          renderCart();
          showToast('info', `Unit untuk "${cat.nama}" diperbarui di daftar.`);
          return true;
        }
        const nextQty = item.jumlah + qty;
        if (nextQty > Number(cat.stok)) {
          showToast('warning', `Total jumlah "${cat.nama}" di daftar melebihi stok (${cat.stok} unit).`);
          return false;
        }
        item.jumlah = nextQty;
        renderCart();
        cartContainer?.querySelector(`[data-cart-qty="${key}"]`)?.focus();
        showToast('success', `Jumlah "${cat.nama}" ditambah menjadi ${nextQty} unit.`);
        return true;
      }

      // Gunakan baris kosong jika ada
      const blankEntry = [...cart.entries()].find(([, item]) => item.id_alat === '');
      if (blankEntry) {
        const [, item] = blankEntry;
        item.id_alat = String(cat.id);
        item.id_unit = id_unit ? String(id_unit) : '';
        item.nama = cat.nama;
        item.kode = cat.kode;
        item.stok = Number(cat.stok);
        item.jumlah = qty;
        renderCart();
        showToast('success', `"${cat.nama}" ditambahkan ke daftar.`);
        return true;
      }

      const limit = q.selected ? q.sisa : maxPinjamAktif;
      if (cart.size >= limit) {
        showToast(
          'error',
          q.selected
            ? `Melebihi sisa kuota peminjam (${q.sisa} transaksi tersedia dari maks. ${maxPinjamAktif}).`
            : `Maksimal ${maxPinjamAktif} jenis alat per pengajuan.`
        );
        return false;
      }

      const key = `row-${nextCartKey++}`;
      cart.set(key, {
        id_alat: String(cat.id),
        id_unit: id_unit ? String(id_unit) : '',
        nama: cat.nama,
        kode: cat.kode,
        stok: Number(cat.stok),
        jumlah: qty,
      });
      renderCart();
      showToast('success', `"${cat.nama}" ditambahkan ke daftar (${cart.size} item).`);
      return true;
    }

    function addBlankCartRow() {
      const q = getQuotaState();
      const limit = q.selected ? q.sisa : maxPinjamAktif;
      if (q.selected && q.sisa === 0) {
        showToast('error', `Kuota peminjam sudah penuh (${q.aktif}/${maxPinjamAktif} aktif).`);
        return;
      }
      if (cart.size >= limit) {
        showToast(
          'warning',
          q.selected
            ? `Sisa kuota peminjam hanya ${q.sisa} transaksi (${q.aktif}/${maxPinjamAktif} sedang aktif).`
            : `Maksimal ${maxPinjamAktif} jenis alat dalam 1 pengajuan.`
        );
        return;
      }
      const key = `row-${nextCartKey++}`;
      cart.set(key, {
        id_alat: '',
        id_unit: '',
        nama: '',
        kode: '',
        stok: 0,
        jumlah: 1,
      });
      renderCart();
      cartContainer?.querySelector(`[data-cart-select="${key}"]`)?.focus();
    }

    async function lookupCode(rawCode) {
      const code = (rawCode || '').trim();
      if (!code) {
        showToast('warning', 'Masukkan atau scan QR / kode aset / barcode terlebih dahulu.');
        scanInput.focus();
        return;
      }

      try {
        const res = await fetch(`${apiUrl}?code=${encodeURIComponent(code)}`, {
          headers: { 'Accept': 'application/json' },
        });
        const data = await res.json();

        if (!res.ok || !data.found) {
          renderNotFound(code, data.message || `Kode "${code}" tidak ditemukan.`);
          showToast('error', `Kode "${code}" tidak ditemukan di inventaris.`);
          return;
        }

        const item = data.alat;
        const unit = data.unit || null;

        selectAlat.value = String(item.id_alat);
        populateUnitSelect(item.id_alat, unit ? unit.id_unit : '');
        renderFound(item, unit);

        if (unit && unit.status_unit !== 'tersedia') {
          showToast('warning', `Unit ${unit.kode_aset} berstatus "${unit.status_unit}" dan tidak tersedia untuk dipinjam.`);
        } else if (Number(item.stok) <= 0) {
          showToast('warning', `${item.nama_alat} ditemukan, tetapi stok tersedia saat ini 0.`);
        } else {
          if (jumlahInput) {
            jumlahInput.max = String(item.stok);
            if (unit) jumlahInput.value = '1';
            else if (Number(jumlahInput.value) < 1) jumlahInput.value = '1';
          }
          if (autoAddOnScan?.checked) {
            const added = addItemToCart({
              id_alat: item.id_alat,
              id_unit: unit ? unit.id_unit : '',
              jumlah: 1,
            });
            if (added) {
              scanInput.value = '';
              scanInput.focus();
            }
          } else {
            const unitInfo = unit ? ` · Unit ${unit.kode_aset}` : '';
            showToast('success', `Ditemukan: ${item.nama_alat}${unitInfo} (Stok: ${item.stok})`);
          }
        }
      } catch (err) {
        showToast('error', 'Gagal menghubungi server pencarian barcode.');
      }
    }

    function renderFound(item, unit = null) {
      if (!previewBox) return;
      const stokOk = Number(item.stok) > 0;
      const unitBlocked = unit && unit.status_unit !== 'tersedia';
      const kondisiVal = unit ? unit.kondisi : item.kondisi;
      const kondisiCls =
        kondisiVal === 'baik'
          ? 'bg-emerald-100 text-emerald-700'
          : kondisiVal === 'rusak ringan'
            ? 'bg-amber-100 text-amber-700'
            : 'bg-rose-100 text-rose-700';

      const unitBadgeHtml = unit
        ? `<span class="font-mono-code text-xs font-extrabold px-2 py-0.5 rounded bg-indigo-600 text-white">UNIT: ${escapeHtml(unit.kode_aset)}</span>
           <span class="text-xs font-semibold px-2 py-0.5 rounded-full ${unit.status_unit === 'tersedia' ? 'bg-emerald-100 text-emerald-700' : 'bg-rose-100 text-rose-700'}">${escapeHtml(unit.status_unit)}</span>`
        : '';

      const unitLocHtml = unit
        ? `<div class="text-xs text-slate-600 mt-0.5">Lokasi: <strong>${escapeHtml(unit.lokasi || '-')}</strong>${unit.kode_meja ? ` · Meja: <code class="font-mono-code">${escapeHtml(unit.kode_meja)}</code>` : ''}</div>`
        : '';

      previewBox.classList.remove('hidden');
      previewBox.innerHTML = `
        <div class="rounded-xl border ${stokOk && !unitBlocked ? 'border-emerald-200 bg-emerald-50/70' : 'border-amber-200 bg-amber-50/70'} p-3.5">
          <div class="flex flex-wrap items-start justify-between gap-2">
            <div>
              <div class="flex items-center gap-2 flex-wrap">
                ${unitBadgeHtml}
                <span class="font-mono-code text-xs font-bold px-2 py-0.5 rounded bg-white border border-slate-200 text-slate-700">${escapeHtml(item.kode_alat)}</span>
                <span class="font-mono-code text-xs px-2 py-0.5 rounded bg-indigo-100 text-indigo-700">BC Model: ${escapeHtml(item.barcode)}</span>
                <span class="text-xs font-semibold px-2 py-0.5 rounded-full ${kondisiCls}">${escapeHtml(kondisiVal)}</span>
              </div>
              <div class="mt-1.5 text-sm font-bold text-slate-900">${escapeHtml(item.nama_alat)}</div>
              <div class="text-xs text-slate-600">Kategori: <strong>${escapeHtml(item.nama_kategori)}</strong></div>
              ${unitLocHtml}
            </div>
            <div class="text-right">
              <div class="text-[11px] uppercase tracking-wider text-slate-500 font-semibold">Stok Tersedia</div>
              <div class="text-xl font-extrabold ${stokOk ? 'text-emerald-700' : 'text-rose-600'}">${escapeHtml(item.stok)} unit</div>
            </div>
          </div>
        </div>
      `;
    }

    function renderNotFound(code, message) {
      if (!previewBox) return;
      previewBox.classList.remove('hidden');
      previewBox.innerHTML = `
        <div class="rounded-xl border border-rose-200 bg-rose-50 p-3.5 text-sm text-rose-800 flex items-center gap-2.5">
          <i data-lucide="scan-line" class="w-4 h-4 text-rose-600 shrink-0"></i>
          <div>
            <strong>Tidak Ditemukan:</strong> ${escapeHtml(message)}
            <span class="block text-xs text-rose-600 mt-0.5">Kode yang dipindai: <code class="font-mono-code">${escapeHtml(code)}</code></span>
          </div>
        </div>
      `;
      if (window.lucide) window.lucide.createIcons({ nodes: [previewBox] });
    }

    // Tangani Enter dari USB barcode scanner agar tidak langsung submit form peminjaman
    scanInput.addEventListener('keydown', (ev) => {
      if (ev.key === 'Enter') {
        ev.preventDefault();
        lookupCode(scanInput.value);
      }
    });

    scanBtn?.addEventListener('click', () => {
      lookupCode(scanInput.value);
    });

    // Jika user memilih dari dropdown secara manual, sinkronkan unit & preview
    selectAlat.addEventListener('change', () => {
      const opt = selectAlat.options[selectAlat.selectedIndex];
      if (!opt || !opt.value) {
        if (previewBox) previewBox.classList.add('hidden');
        if (selectUnit) selectUnit.innerHTML = '<option value="">-- Opsional: Pilih Unit Fisik --</option>';
        return;
      }
      populateUnitSelect(opt.value);
      const item = {
        id_alat: opt.value,
        kode_alat: opt.dataset.kode || '',
        barcode: opt.dataset.barcode || '',
        nama_alat: opt.dataset.nama || opt.textContent,
        nama_kategori: opt.dataset.kategori || '-',
        kondisi: opt.dataset.kondisi || 'baik',
        stok: opt.dataset.stok || '0',
      };
      renderFound(item, null);
      if (jumlahInput && Number(item.stok) > 0) {
        jumlahInput.max = String(item.stok);
        if (Number(jumlahInput.value) < 1 || Number(jumlahInput.value) > Number(item.stok)) {
          jumlahInput.value = '1';
        }
      }
    });

    selectUser?.addEventListener('change', updateQuotaUI);

    addPickerBtn?.addEventListener('click', () => {
      if (!selectAlat.value) {
        showToast('warning', 'Pilih model alat terlebih dahulu atau scan QR/barcode.');
        selectAlat.focus();
        return;
      }
      const added = addItemToCart({
        id_alat: selectAlat.value,
        id_unit: selectUnit ? selectUnit.value : '',
        jumlah: jumlahInput ? Number(jumlahInput.value) : 1,
      });
      if (added) {
        selectAlat.value = '';
        if (selectUnit) selectUnit.innerHTML = '<option value="">-- Opsional: Pilih Unit Fisik --</option>';
        if (jumlahInput) jumlahInput.value = '1';
      }
    });

    addBlankBtn?.addEventListener('click', addBlankCartRow);

    cartContainer?.addEventListener('change', (ev) => {
      const alatSel = ev.target.closest('[data-cart-select]');
      if (alatSel) {
        const key = alatSel.dataset.cartSelect;
        const entry = cart.get(key);
        if (!entry) return;

        if (!alatSel.value) {
          entry.id_alat = '';
          entry.id_unit = '';
          entry.nama = '';
          entry.kode = '';
          entry.stok = 0;
          entry.jumlah = 1;
          renderCart();
          return;
        }

        const duplicate = [...cart.entries()].some(
          ([otherKey, otherItem]) => otherKey !== key && otherItem.id_alat === alatSel.value
        );
        if (duplicate) {
          showToast('warning', 'Jenis alat tersebut sudah ada di daftar. Ubah jumlah pada baris yang sudah ada.');
          alatSel.value = entry.id_alat;
          return;
        }

        const cat = findCatalogItem(alatSel.value);
        if (!cat || Number(cat.stok) < 1) {
          showToast('warning', 'Alat tidak tersedia / stok 0.');
          alatSel.value = entry.id_alat;
          return;
        }

        entry.id_alat = String(cat.id);
        entry.id_unit = '';
        entry.nama = cat.nama;
        entry.kode = cat.kode;
        entry.stok = Number(cat.stok);
        entry.jumlah = Math.min(Math.max(1, entry.jumlah), entry.stok);
        renderCart();
        return;
      }

      const unitSel = ev.target.closest('[data-cart-unit]');
      if (unitSel) {
        const key = unitSel.dataset.cartUnit;
        const entry = cart.get(key);
        if (!entry) return;
        if (unitSel.value) {
          const dupUnit = [...cart.entries()].some(
            ([otherKey, otherItem]) => otherKey !== key && otherItem.id_unit === unitSel.value
          );
          if (dupUnit) {
            showToast('warning', 'Unit fisik tersebut sudah dipilih pada baris lain.');
            unitSel.value = entry.id_unit;
            return;
          }
        }
        entry.id_unit = unitSel.value;
      }
    });

    cartContainer?.addEventListener('input', (ev) => {
      const qtyInp = ev.target.closest('[data-cart-qty]');
      if (!qtyInp) return;
      const entry = cart.get(qtyInp.dataset.cartQty);
      if (!entry) return;
      const val = Number(qtyInp.value);
      if (!Number.isInteger(val) || val < 1) return;
      entry.jumlah = entry.stok > 0 ? Math.min(val, entry.stok) : val;
    });

    cartContainer?.addEventListener('click', (ev) => {
      const delBtn = ev.target.closest('[data-remove-cart]');
      if (!delBtn) return;
      cart.delete(delBtn.dataset.removeCart);
      renderCart();
    });

    form?.addEventListener('submit', (ev) => {
      const q = getQuotaState();
      if (allowSelectUser && !q.selected) {
        ev.preventDefault();
        showToast('error', 'Pilih peminjam terlebih dahulu.');
        selectUser?.focus();
        return;
      }

      if (tglPinjamInput?.value && tglKembaliInput?.value && tglKembaliInput.value < tglPinjamInput.value) {
        ev.preventDefault();
        showToast('error', 'Tanggal rencana kembali tidak boleh lebih awal dari tanggal pinjam.');
        tglKembaliInput.focus();
        return;
      }

      if (cart.size === 0 && selectAlat.value) {
        const ok = addItemToCart({
          id_alat: selectAlat.value,
          id_unit: selectUnit ? selectUnit.value : '',
          jumlah: jumlahInput ? Number(jumlahInput.value) : 1,
        });
        if (!ok) {
          ev.preventDefault();
          return;
        }
      }

      const entries = [...cart.values()];
      const validEntries = entries.filter((item) => item.id_alat !== '');
      if (validEntries.length === 0) {
        ev.preventDefault();
        showToast('error', 'Tambahkan minimal 1 jenis alat ke daftar peminjaman.');
        return;
      }
      if (validEntries.length !== entries.length) {
        ev.preventDefault();
        showToast('error', 'Lengkapi pilihan alat pada baris yang masih kosong atau hapus baris kosong tersebut.');
        return;
      }
      if (q.selected && validEntries.length > q.sisa) {
        ev.preventDefault();
        showToast('error', `Jumlah jenis alat (${validEntries.length}) melebihi sisa kuota peminjam (${q.sisa} dari maks. ${maxPinjamAktif} aktif).`);
        return;
      }
      for (const item of validEntries) {
        if (!Number.isInteger(item.jumlah) || item.jumlah < 1 || item.jumlah > item.stok) {
          ev.preventDefault();
          showToast('error', `Jumlah untuk "${item.nama}" harus antara 1 dan ${item.stok}.`);
          return;
        }
      }
    });

    updateQuotaUI();
    renderCart();

    // Opsional: Scan lewat kamera browser (html5-qrcode)
    async function stopCamera() {
      if (html5Scanner && cameraActive) {
        try {
          await html5Scanner.stop();
          await html5Scanner.clear();
        } catch (_) {}
      }
      cameraActive = false;
      cameraBox?.classList.add('hidden');
      if (cameraBtn) {
        cameraBtn.innerHTML = '<i data-lucide="camera" class="w-4 h-4"></i><span>Kamera</span>';
        if (window.lucide) window.lucide.createIcons({ nodes: [cameraBtn] });
      }
    }

    cameraBtn?.addEventListener('click', async () => {
      if (cameraActive) {
        await stopCamera();
        return;
      }

      if (typeof Html5Qrcode === 'undefined') {
        showToast('warning', 'Library kamera (html5-qrcode) tidak tersedia. Gunakan scanner USB atau ketik manual.');
        return;
      }

      cameraBox?.classList.remove('hidden');
      cameraBtn.innerHTML = '<i data-lucide="video-off" class="w-4 h-4"></i><span>Tutup Kamera</span>';
      if (window.lucide) window.lucide.createIcons({ nodes: [cameraBtn] });

      try {
        html5Scanner = new Html5Qrcode(cameraReaderId);
        cameraActive = true;
        await html5Scanner.start(
          { facingMode: 'environment' },
          { fps: 10, qrbox: { width: 250, height: 120 } },
          async (decodedText) => {
            scanInput.value = decodedText.trim();
            await stopCamera();
            await lookupCode(decodedText);
          },
          () => {}
        );
      } catch (err) {
        cameraActive = false;
        cameraBox?.classList.add('hidden');
        cameraBtn.innerHTML = '<i data-lucide="camera" class="w-4 h-4"></i><span>Kamera</span>';
        if (window.lucide) window.lucide.createIcons({ nodes: [cameraBtn] });
        showToast('error', 'Kamera tidak dapat diakses. Pastikan izin kamera aktif atau gunakan localhost/HTTPS.');
      }
    });

    return { lookupCode, stopCamera, addItemToCart };
  }

  /**
   * Scanner sederhana untuk mengisi field input teks barcode (misalnya di form tambah/edit alat).
   */
  function initFieldCameraScanner(triggerBtnId, targetInputId, modalBoxId, readerId) {
    const btn = document.getElementById(triggerBtnId);
    const input = document.getElementById(targetInputId);
    const box = document.getElementById(modalBoxId);
    if (!btn || !input || !box) return;

    let scanner = null;
    let running = false;

    async function stop() {
      if (scanner && running) {
        try {
          await scanner.stop();
          await scanner.clear();
        } catch (_) {}
      }
      running = false;
      box.classList.add('hidden');
    }

    btn.addEventListener('click', async () => {
      if (running) {
        await stop();
        return;
      }
      if (typeof Html5Qrcode === 'undefined') {
        showToast('warning', 'Library html5-qrcode tidak dimuat. Anda tetap dapat mengetik atau scan via USB scanner.');
        input.focus();
        return;
      }
      box.classList.remove('hidden');
      try {
        scanner = new Html5Qrcode(readerId);
        running = true;
        await scanner.start(
          { facingMode: 'environment' },
          { fps: 10, qrbox: { width: 240, height: 110 } },
          async (decodedText) => {
            input.value = decodedText.trim();
            await stop();
            showToast('success', 'Barcode berhasil dipindai: ' + input.value);
            input.focus();
          },
          () => {}
        );
      } catch (_) {
        running = false;
        box.classList.add('hidden');
        showToast('error', 'Tidak dapat membuka kamera browser.');
      }
    });

    return { stop };
  }

  return {
    showToast,
    openModal,
    closeModal,
    bindTableFilter,
    initBorrowBarcodeScanner,
    initFieldCameraScanner,
  };
})();
