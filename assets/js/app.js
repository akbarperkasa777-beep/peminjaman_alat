/**
 * JavaScript Utama RPL-INV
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
   * Inisialisasi widget Scan Barcode pada form peminjaman.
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
    } = options;

    const scanInput = document.getElementById(scanInputId);
    const scanBtn = document.getElementById(scanBtnId);
    const cameraBtn = document.getElementById(cameraBtnId);
    const cameraBox = document.getElementById(cameraBoxId);
    const selectAlat = document.getElementById(selectAlatId);
    const selectUnit = document.getElementById('id_unit');
    const previewBox = document.getElementById(previewBoxId);
    const jumlahInput = document.getElementById(jumlahInputId);
    const availableUnitsByAlat = options.availableUnitsByAlat || {};

    if (!scanInput || !selectAlat) return;

    let html5Scanner = null;
    let cameraActive = false;

    function populateUnitSelect(idAlat, preferredUnitId = '') {
      if (!selectUnit) return;
      const units = availableUnitsByAlat[String(idAlat)] || [];
      selectUnit.innerHTML = '<option value="">-- Opsional: Pilih Unit Fisik --</option>';
      units.forEach((u) => {
        const opt = document.createElement('option');
        opt.value = String(u.id_unit);
        const loc = [u.lokasi, u.kode_meja].filter(Boolean).join(' · ');
        opt.textContent = `${u.kode_aset}${loc ? ' (' + loc + ')' : ''}`;
        selectUnit.appendChild(opt);
      });
      if (preferredUnitId) {
        selectUnit.value = String(preferredUnitId);
      }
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
          const unitInfo = unit ? ` · Unit ${unit.kode_aset}` : '';
          showToast('success', `Ditemukan: ${item.nama_alat}${unitInfo} (Stok: ${item.stok})`);
          if (jumlahInput) {
            jumlahInput.max = String(item.stok);
            if (unit) jumlahInput.value = '1';
            else if (Number(jumlahInput.value) < 1) jumlahInput.value = '1';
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
      }
    });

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

    return { lookupCode, stopCamera };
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
