<?php
/**
 * Service Layer Sirkulasi Peminjaman & Pengembalian
 * Mengorkestrasi Stored Procedure, Function, View, Trigger db_peminjaman_alat + Pelacakan Unit Fisik
 */

declare(strict_types=1);

require_once __DIR__ . '/functions.php';

function countActiveLoanTransactions(PDO $pdo, int $idUser): int
{
    $stmt = $pdo->prepare(
        'SELECT COUNT(*)
         FROM peminjaman
         WHERE id_user = ? AND status IN ("menunggu", "disetujui")'
    );
    $stmt->execute([$idUser]);

    return (int) $stmt->fetchColumn();
}

/**
 * Mengajukan peminjaman baru melalui sp_ajukan_peminjaman (opsional menautkan id_unit fisik).
 */
function ajukanPeminjamanSP(
    PDO $pdo,
    int $idUser,
    int $idAlat,
    int $jumlah,
    string $tglPinjam,
    string $tglKembali,
    ?int $idUnit = null
): int {
    if ($idUser <= 0 || $idAlat <= 0) {
        throw new RuntimeException('Peminjam dan alat wajib dipilih.');
    }
    if ($jumlah < 1) {
        throw new RuntimeException('Jumlah pinjam minimal 1 unit.');
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tglPinjam) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tglKembali)) {
        throw new RuntimeException('Format tanggal tidak valid.');
    }
    if ($tglKembali < $tglPinjam) {
        throw new RuntimeException('Tanggal rencana kembali tidak boleh lebih awal dari tanggal pinjam.');
    }

    // Cek ketersediaan alat
    $cekAlat = $pdo->prepare(
        'SELECT a.nama_alat, COALESCE(v.stok_tersedia, 0) AS stok_tersedia
         FROM alat a
         LEFT JOIN v_inventaris_alat v ON v.id_alat = a.id_alat
         WHERE a.id_alat = ?
         LIMIT 1'
    );
    $cekAlat->execute([$idAlat]);
    $alat = $cekAlat->fetch();
    if (!$alat) {
        throw new RuntimeException('Alat tidak ditemukan.');
    }
    $stokTersedia = (int) $alat['stok_tersedia'];
    if ($stokTersedia <= 0) {
        throw new RuntimeException("Stok alat \"{$alat['nama_alat']}\" sedang kosong (0 unit).");
    }
    if ($jumlah > $stokTersedia) {
        throw new RuntimeException("Jumlah melebihi stok tersedia untuk \"{$alat['nama_alat']}\" ({$stokTersedia} unit).");
    }

    // Validasi unit fisik bila dipilih
    if ($idUnit !== null && $idUnit > 0) {
        $cekUnit = $pdo->prepare('SELECT id_alat, kode_aset, status_unit FROM alat_unit WHERE id_unit = ? LIMIT 1');
        $cekUnit->execute([$idUnit]);
        $uRow = $cekUnit->fetch();
        if (!$uRow || (int) $uRow['id_alat'] !== $idAlat) {
            throw new RuntimeException('Unit fisik tidak cocok dengan jenis alat yang dipilih.');
        }
        if ($uRow['status_unit'] !== 'tersedia') {
            throw new RuntimeException("Unit {$uRow['kode_aset']} berstatus \"{$uRow['status_unit']}\" dan tidak tersedia untuk dipinjam.");
        }
    }

    try {
        $stmt = $pdo->prepare('CALL sp_ajukan_peminjaman(?, ?, ?, ?, ?)');
        $stmt->execute([$idUser, $idAlat, $jumlah, $tglPinjam, $tglKembali]);
        $row = $stmt->fetch();
        $stmt->closeCursor();
        $newId = (int) ($row['id_peminjaman_baru'] ?? 0);
    } catch (PDOException $e) {
        if (!isMissingDatabaseRoutine($e, 'sp_ajukan_peminjaman')
            && !isMissingDatabaseRoutine($e, 'fn_pinjam_aktif')) {
            throw $e;
        }

        $ownsTransaction = !$pdo->inTransaction();
        if ($ownsTransaction) {
            $pdo->beginTransaction();
        }
        try {
            $lockUser = $pdo->prepare(
                'SELECT id_user
                 FROM users
                 WHERE id_user = ? AND status = "aktif"
                   AND role IN ("peminjam", "petugas", "admin")
                 FOR UPDATE'
            );
            $lockUser->execute([$idUser]);
            if (!$lockUser->fetchColumn()) {
                throw new RuntimeException('Akun peminjam tidak ditemukan atau tidak aktif.');
            }

            $activeCount = countActiveLoanTransactions($pdo, $idUser);
            if ($activeCount >= MAX_PINJAM_AKTIF) {
                throw new RuntimeException(
                    'Batas maksimal peminjaman aktif (' . MAX_PINJAM_AKTIF . ') telah tercapai.'
                );
            }

            $insert = $pdo->prepare(
                'INSERT INTO peminjaman (id_user, id_alat, jumlah, tgl_pinjam, tgl_kembali_rencana, status)
                 VALUES (?, ?, ?, ?, ?, "menunggu")'
            );
            $insert->execute([$idUser, $idAlat, $jumlah, $tglPinjam, $tglKembali]);
            $newId = (int) $pdo->lastInsertId();
            if ($ownsTransaction) {
                $pdo->commit();
            }
        } catch (Throwable $fallbackError) {
            if ($ownsTransaction && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $fallbackError;
        }
    }

    if ($newId > 0 && $idUnit !== null && $idUnit > 0) {
        $link = $pdo->prepare('INSERT IGNORE INTO peminjaman_unit (id_peminjaman, id_unit) VALUES (?, ?)');
        $link->execute([$newId, $idUnit]);
    }

    return $newId;
}

/**
 * Menyetujui peminjaman melalui sp_setujui_peminjaman & menandai unit fisik (jika ada) sebagai 'dipinjam'.
 */
function setujuiPeminjamanSP(PDO $pdo, int $idPeminjaman, int $idPetugas, ?int $overrideUnitId = null): array
{
    try {
        $stmt = $pdo->prepare('CALL sp_setujui_peminjaman(?, ?)');
        $stmt->execute([$idPeminjaman, $idPetugas]);
        $row = $stmt->fetch();
        $stmt->closeCursor();
        $pesan = (string) ($row['pesan'] ?? 'Proses persetujuan selesai.');
    } catch (PDOException $e) {
        if (!isMissingDatabaseRoutine($e, 'sp_setujui_peminjaman')) {
            throw $e;
        }

        $ownsTransaction = !$pdo->inTransaction();
        if ($ownsTransaction) {
            $pdo->beginTransaction();
        }
        try {
            $lock = $pdo->prepare(
                'SELECT p.status, p.id_alat, p.jumlah, a.stok
                 FROM peminjaman p
                 JOIN alat a ON a.id_alat = p.id_alat
                 WHERE p.id_peminjaman = ?
                 FOR UPDATE'
            );
            $lock->execute([$idPeminjaman]);
            $borrow = $lock->fetch();
            if (!$borrow || $borrow['status'] !== 'menunggu' || (int) $borrow['stok'] < (int) $borrow['jumlah']) {
                if ($ownsTransaction) {
                    $pdo->rollBack();
                }
                return ['ok' => false, 'message' => 'GAGAL: Peminjaman tidak berstatus menunggu atau stok alat tidak cukup.'];
            }

            if ($overrideUnitId !== null && $overrideUnitId > 0) {
                $unitCheck = $pdo->prepare('SELECT id_alat, status_unit FROM alat_unit WHERE id_unit = ? FOR UPDATE');
                $unitCheck->execute([$overrideUnitId]);
                $unit = $unitCheck->fetch();
                if (!$unit || (int) $unit['id_alat'] !== (int) $borrow['id_alat'] || $unit['status_unit'] !== 'tersedia') {
                    throw new RuntimeException('Unit yang dipilih tidak tersedia untuk peminjaman ini.');
                }
            }

            $decreaseStock = $pdo->prepare('UPDATE alat SET stok = stok - ? WHERE id_alat = ?');
            $decreaseStock->execute([(int) $borrow['jumlah'], (int) $borrow['id_alat']]);
            $approve = $pdo->prepare(
                'UPDATE peminjaman
                 SET status = "disetujui", id_petugas = ?
                 WHERE id_peminjaman = ? AND status = "menunggu"'
            );
            $approve->execute([$idPetugas, $idPeminjaman]);
            if ($approve->rowCount() !== 1) {
                throw new RuntimeException('Pengajuan berubah sebelum dapat disetujui. Muat ulang daftar transaksi.');
            }
            if ($ownsTransaction) {
                $pdo->commit();
            }
            $pesan = 'BERHASIL: Peminjaman disetujui';
        } catch (Throwable $fallbackError) {
            if ($ownsTransaction && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $fallbackError;
        }
    }

    $ok    = str_starts_with(strtoupper($pesan), 'BERHASIL');

    if ($ok) {
        if ($overrideUnitId !== null && $overrideUnitId > 0) {
            $delOld = $pdo->prepare('DELETE FROM peminjaman_unit WHERE id_peminjaman = ?');
            $delOld->execute([$idPeminjaman]);
            $insNew = $pdo->prepare('INSERT IGNORE INTO peminjaman_unit (id_peminjaman, id_unit) VALUES (?, ?)');
            $insNew->execute([$idPeminjaman, $overrideUnitId]);
        }

        $updUnit = $pdo->prepare(
            'UPDATE alat_unit u
             JOIN peminjaman_unit pu ON u.id_unit = pu.id_unit
             SET u.status_unit = "dipinjam"
             WHERE pu.id_peminjaman = ?'
        );
        $updUnit->execute([$idPeminjaman]);
    }

    return ['ok' => $ok, 'message' => $pesan];
}

/**
 * Menolak peminjaman melalui sp_tolak_peminjaman.
 */
function tolakPeminjamanSP(PDO $pdo, int $idPeminjaman, int $idPetugas, string $catatan): int
{
    $catatan = trim($catatan);
    if ($catatan === '') {
        throw new RuntimeException('Alasan penolakan wajib diisi.');
    }

    try {
        $stmt = $pdo->prepare('CALL sp_tolak_peminjaman(?, ?, ?)');
        $stmt->execute([$idPeminjaman, $idPetugas, substr($catatan, 0, 255)]);
        $row = $stmt->fetch();
        $stmt->closeCursor();
        return (int) ($row['baris_terupdate'] ?? 0);
    } catch (PDOException $e) {
        if (!isMissingDatabaseRoutine($e, 'sp_tolak_peminjaman')) {
            throw $e;
        }
        $stmt = $pdo->prepare(
            'UPDATE peminjaman
             SET status = "ditolak", id_petugas = ?, catatan = ?
             WHERE id_peminjaman = ? AND status = "menunggu"'
        );
        $stmt->execute([$idPetugas, substr($catatan, 0, 255), $idPeminjaman]);
        return $stmt->rowCount();
    }
}

/**
 * Memproses pengembalian alat melalui sp_proses_pengembalian & memulihkan status unit fisik.
 */
function prosesPengembalianSP(
    PDO $pdo,
    int $idPeminjaman,
    int $idPetugas,
    string $tglKembali,
    string $kondisi,
    string $catatan = ''
): array {
    validasiTanggalPengembalian($tglKembali);
    if (!in_array($kondisi, ['baik', 'rusak ringan', 'rusak berat'], true)) {
        throw new RuntimeException('Kondisi pengembalian tidak valid.');
    }

    try {
        $stmt = $pdo->prepare('CALL sp_proses_pengembalian(?, ?, ?, ?)');
        $stmt->execute([$idPeminjaman, $idPetugas, $tglKembali, $kondisi]);
        $row = $stmt->fetch();
        $stmt->closeCursor();
    } catch (PDOException $e) {
        if (!isMissingDatabaseRoutine($e, 'sp_proses_pengembalian')
            && !isMissingDatabaseRoutine($e, 'fn_hitung_denda')) {
            throw $e;
        }

        $ownsTransaction = !$pdo->inTransaction();
        if ($ownsTransaction) {
            $pdo->beginTransaction();
        }
        try {
            $lock = $pdo->prepare(
                'SELECT id_alat, jumlah, tgl_kembali_rencana, status
                 FROM peminjaman
                 WHERE id_peminjaman = ?
                 FOR UPDATE'
            );
            $lock->execute([$idPeminjaman]);
            $borrow = $lock->fetch();
            if (!$borrow || $borrow['status'] !== 'disetujui') {
                throw new RuntimeException('Peminjaman tidak ditemukan atau tidak berstatus disetujui.');
            }

            $fineStmt = $pdo->prepare(
                'SELECT GREATEST(DATEDIFF(?, ?), 0) AS hari_terlambat,
                        fn_hitung_denda(?, ?, ?) AS denda'
            );
            $fineStmt->execute([
                $tglKembali,
                $borrow['tgl_kembali_rencana'],
                $borrow['tgl_kembali_rencana'],
                $tglKembali,
                (int) $borrow['jumlah'],
            ]);
            $fineData = $fineStmt->fetch();
            $lateDays = (int) $fineData['hari_terlambat'];
            $fine = (float) $fineData['denda'];

            $insert = $pdo->prepare(
                'INSERT INTO pengembalian (id_peminjaman, id_petugas, tgl_kembali, kondisi_kembali, hari_terlambat, denda)
                 VALUES (?, ?, ?, ?, ?, ?)'
            );
            $insert->execute([$idPeminjaman, $idPetugas, $tglKembali, $kondisi, $lateDays, $fine]);
            if ($ownsTransaction) {
                $pdo->commit();
            }
            $row = ['hari_terlambat' => $lateDays, 'denda' => $fine];
        } catch (Throwable $fallbackError) {
            if ($ownsTransaction && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $fallbackError;
        }
    }

    $catatan = trim($catatan);
    if ($catatan !== '') {
        $upd = $pdo->prepare('UPDATE pengembalian SET catatan = ? WHERE id_peminjaman = ?');
        $upd->execute([substr($catatan, 0, 255), $idPeminjaman]);
    }

    // Pulihkan status & kondisi unit fisik terkait jika tertaut
    $newUnitStatus = $kondisi === 'rusak berat' ? 'rusak' : 'tersedia';
    $updUnit = $pdo->prepare(
        'UPDATE alat_unit u
         JOIN peminjaman_unit pu ON u.id_unit = pu.id_unit
         SET u.status_unit = ?, u.kondisi = ?
         WHERE pu.id_peminjaman = ?'
    );
    $updUnit->execute([$newUnitStatus, $kondisi, $idPeminjaman]);

    $finalizeRequest = $pdo->prepare(
        'UPDATE pengembalian_pengajuan
         SET status = "disetujui", id_petugas = ?, processed_at = NOW(), catatan_penolakan = NULL
         WHERE id_peminjaman = ? AND status IN ("menunggu", "ditolak")'
    );
    $finalizeRequest->execute([$idPetugas, $idPeminjaman]);

    return [
        'hari_terlambat' => (int) ($row['hari_terlambat'] ?? 0),
        'denda'          => (float) ($row['denda'] ?? 0),
    ];
}

function validasiTanggalPengembalian(string $tglKembali): void
{
    $tanggal = DateTimeImmutable::createFromFormat('!Y-m-d', $tglKembali);
    if (!$tanggal || $tanggal->format('Y-m-d') !== $tglKembali) {
        throw new RuntimeException('Tanggal pengembalian tidak valid.');
    }
    if ($tglKembali > date('Y-m-d')) {
        throw new RuntimeException('Tanggal pengembalian tidak boleh di masa depan.');
    }
}

/**
 * Pengembalian mandiri hanya boleh dilakukan oleh pemilik pinjaman yang masih aktif.
 */
function prosesPengembalianMandiri(
    PDO $pdo,
    int $idPeminjaman,
    int $idPeminjam,
    string $tglKembali,
    string $kondisi
): array {
    validasiTanggalPengembalian($tglKembali);
    if (!in_array($kondisi, ['baik', 'rusak ringan', 'rusak berat'], true)) {
        throw new RuntimeException('Kondisi pengembalian tidak valid.');
    }

    $pdo->beginTransaction();
    try {
        $lock = $pdo->prepare(
            'SELECT id_alat, jumlah, tgl_kembali_rencana, status
             FROM peminjaman
             WHERE id_peminjaman = ? AND id_user = ?
             FOR UPDATE'
        );
        $lock->execute([$idPeminjaman, $idPeminjam]);
        $borrow = $lock->fetch();
        if (!$borrow || $borrow['status'] !== 'disetujui') {
            throw new RuntimeException('Peminjaman aktif milik Anda tidak ditemukan.');
        }

        $pendingCheck = $pdo->prepare(
            'SELECT status FROM pengembalian_pengajuan WHERE id_peminjaman = ? FOR UPDATE'
        );
        $pendingCheck->execute([$idPeminjaman]);
        $existingRequest = $pendingCheck->fetchColumn();
        if ($existingRequest === 'menunggu') {
            throw new RuntimeException('Pengajuan pengembalian ini masih menunggu persetujuan petugas.');
        }

        $fineStmt = $pdo->prepare(
            'SELECT GREATEST(DATEDIFF(?, ?), 0) AS hari_terlambat,
                    fn_hitung_denda(?, ?, ?) AS denda'
        );
        $fineStmt->execute([
            $tglKembali,
            $borrow['tgl_kembali_rencana'],
            $borrow['tgl_kembali_rencana'],
            $tglKembali,
            (int) $borrow['jumlah'],
        ]);
        $fineData = $fineStmt->fetch();
        $lateDays = (int) $fineData['hari_terlambat'];
        $fine = (float) $fineData['denda'];

        $saveRequest = $pdo->prepare(
            'INSERT INTO pengembalian_pengajuan
                (id_peminjaman, id_user, tgl_kembali, kondisi_kembali, status, hari_terlambat, denda, catatan_penolakan, id_petugas, processed_at)
             VALUES (?, ?, ?, ?, "menunggu", ?, ?, NULL, NULL, NULL)
             ON DUPLICATE KEY UPDATE
                id_user = VALUES(id_user),
                tgl_kembali = VALUES(tgl_kembali),
                kondisi_kembali = VALUES(kondisi_kembali),
                status = "menunggu",
                hari_terlambat = VALUES(hari_terlambat),
                denda = VALUES(denda),
                catatan_penolakan = NULL,
                id_petugas = NULL,
                processed_at = NULL'
        );
        $saveRequest->execute([$idPeminjaman, $idPeminjam, $tglKembali, $kondisi, $lateDays, $fine]);

        catatLog($pdo, $idPeminjam, 'PENGAJUAN PENGEMBALIAN', 'Pengajuan pengembalian mandiri peminjaman ID=' . $idPeminjaman);
        $pdo->commit();

        return ['hari_terlambat' => $lateDays, 'denda' => $fine];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function setujuiPengembalianMandiri(PDO $pdo, int $idRequest, int $idPetugas): array
{
    $pdo->beginTransaction();
    try {
        $lock = $pdo->prepare(
            'SELECT r.id_peminjaman, r.id_user, r.tgl_kembali, r.kondisi_kembali,
                    p.tgl_kembali_rencana, p.jumlah, p.status
             FROM pengembalian_pengajuan r
             JOIN peminjaman p ON p.id_peminjaman = r.id_peminjaman
             WHERE r.id_pengembalian_pengajuan = ? AND r.status = "menunggu"
             FOR UPDATE'
        );
        $lock->execute([$idRequest]);
        $request = $lock->fetch();
        if (!$request || $request['status'] !== 'disetujui') {
            throw new RuntimeException('Pengajuan pengembalian tidak ditemukan atau peminjaman tidak lagi aktif.');
        }

        $fineStmt = $pdo->prepare(
            'SELECT GREATEST(DATEDIFF(?, ?), 0) AS hari_terlambat,
                    fn_hitung_denda(?, ?, ?) AS denda'
        );
        $fineStmt->execute([
            $request['tgl_kembali'],
            $request['tgl_kembali_rencana'],
            $request['tgl_kembali_rencana'],
            $request['tgl_kembali'],
            (int) $request['jumlah'],
        ]);
        $fine = $fineStmt->fetch();
        $insert = $pdo->prepare(
            'INSERT INTO pengembalian
                (id_peminjaman, id_petugas, tgl_kembali, kondisi_kembali, hari_terlambat, denda)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        $insert->execute([
            (int) $request['id_peminjaman'],
            $idPetugas,
            $request['tgl_kembali'],
            $request['kondisi_kembali'],
            (int) $fine['hari_terlambat'],
            (float) $fine['denda'],
        ]);

        $approve = $pdo->prepare(
            'UPDATE pengembalian_pengajuan
             SET status = "disetujui", id_petugas = ?, processed_at = NOW(), catatan_penolakan = NULL
             WHERE id_pengembalian_pengajuan = ? AND status = "menunggu"'
        );
        $approve->execute([$idPetugas, $idRequest]);
        if ($approve->rowCount() !== 1) {
            throw new RuntimeException('Pengajuan berubah sebelum dapat disetujui. Muat ulang halaman.');
        }

        catatLog($pdo, $idPetugas, 'PERSETUJUAN PENGEMBALIAN', 'Menyetujui pengembalian peminjaman ID=' . (int) $request['id_peminjaman']);
        $pdo->commit();
        return [
            'hari_terlambat' => (int) $fine['hari_terlambat'],
            'denda' => (float) $fine['denda'],
            'id_peminjaman' => (int) $request['id_peminjaman'],
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function tolakPengembalianMandiri(PDO $pdo, int $idRequest, int $idPetugas, string $catatan): int
{
    $catatan = trim($catatan);
    if ($catatan === '') {
        throw new RuntimeException('Alasan penolakan pengembalian wajib diisi.');
    }

    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare(
            'UPDATE pengembalian_pengajuan
             SET status = "ditolak", id_petugas = ?, processed_at = NOW(), catatan_penolakan = ?
             WHERE id_pengembalian_pengajuan = ? AND status = "menunggu"'
        );
        $stmt->execute([$idPetugas, substr($catatan, 0, 255), $idRequest]);
        if ($stmt->rowCount() !== 1) {
            throw new RuntimeException('Pengajuan pengembalian tidak lagi menunggu persetujuan.');
        }

        catatLog($pdo, $idPetugas, 'PENOLAKAN PENGEMBALIAN', 'Menolak pengajuan pengembalian ID=' . $idRequest . ': ' . substr($catatan, 0, 200));
        $pdo->commit();
        return $stmt->rowCount();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function ajukanPeminjamanMultiSP(
    PDO $pdo,
    int $idUser,
    array $items,
    string $tglPinjam,
    string $tglKembali,
    bool $allowStaffBorrowers = false
): array {
    if ($idUser <= 0 || count($items) < 1) {
        throw new RuntimeException('Pilih peminjam dan sedikitnya satu jenis alat untuk pengajuan.');
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tglPinjam)
        || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tglKembali)
        || $tglKembali < $tglPinjam) {
        throw new RuntimeException('Tanggal pinjam dan rencana kembali tidak valid.');
    }
    foreach ([$tglPinjam, $tglKembali] as $dateVal) {
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $dateVal);
        if (!$parsed || $parsed->format('Y-m-d') !== $dateVal) {
            throw new RuntimeException('Tanggal pinjam dan rencana kembali harus valid.');
        }
    }

    $normalized = [];
    $seenUnits = [];
    foreach ($items as $item) {
        $idAlat = (int) ($item['id_alat'] ?? 0);
        $jumlah = (int) ($item['jumlah'] ?? 0);
        $idUnit = isset($item['id_unit']) ? (int) $item['id_unit'] : 0;
        if ($idAlat <= 0 || $jumlah < 1 || isset($normalized[$idAlat])) {
            throw new RuntimeException('Daftar alat tidak valid atau memuat jenis alat yang sama lebih dari sekali.');
        }
        if ($idUnit > 0) {
            if (isset($seenUnits[$idUnit])) {
                throw new RuntimeException('Unit fisik yang sama tidak dapat dipilih lebih dari sekali.');
            }
            $seenUnits[$idUnit] = true;
        }
        $normalized[$idAlat] = [
            'jumlah'  => $jumlah,
            'id_unit' => $idUnit > 0 ? $idUnit : null,
        ];
    }
    ksort($normalized);

    $pdo->beginTransaction();
    try {
        $allowedRoleSql = $allowStaffBorrowers
            ? 'role IN ("peminjam", "petugas", "admin")'
            : 'role = "peminjam"';
        $userLock = $pdo->prepare(
            'SELECT id_user FROM users
             WHERE id_user = ? AND status = "aktif" AND ' . $allowedRoleSql . '
             FOR UPDATE'
        );
        $userLock->execute([$idUser]);
        if (!$userLock->fetchColumn()) {
            throw new RuntimeException('Akun peminjam tidak ditemukan atau tidak aktif.');
        }

        $activeCount = countActiveLoanTransactions($pdo, $idUser);
        $remainingQuota = max(0, MAX_PINJAM_AKTIF - $activeCount);
        $requestedTransactions = count($normalized);
        if ($requestedTransactions > $remainingQuota) {
            $ownerText = $allowStaffBorrowers
                ? 'Sisa kuota peminjam adalah ' . $remainingQuota . ' transaksi'
                : 'Sisa kuota Anda ' . $remainingQuota . ' transaksi';
            throw new RuntimeException(
                $ownerText . ', sedangkan pengajuan ini berisi '
                . $requestedTransactions . ' jenis alat. Batas maksimal peminjaman aktif adalah '
                . MAX_PINJAM_AKTIF . ' transaksi.'
            );
        }

        $alatLock = $pdo->prepare(
            'SELECT a.nama_alat, a.stok AS stok_tersedia
             FROM alat a WHERE a.id_alat = ? FOR UPDATE'
        );
        $unitLock = $pdo->prepare(
            'SELECT id_alat, kode_aset, status_unit
             FROM alat_unit WHERE id_unit = ? FOR UPDATE'
        );
        foreach ($normalized as $idAlat => $row) {
            $jumlah = $row['jumlah'];
            $idUnit = $row['id_unit'];

            $alatLock->execute([$idAlat]);
            $alat = $alatLock->fetch();
            if (!$alat) {
                throw new RuntimeException('Salah satu alat yang dipilih tidak lagi tersedia.');
            }
            if ($jumlah > (int) $alat['stok_tersedia']) {
                throw new RuntimeException(
                    'Jumlah untuk "' . $alat['nama_alat'] . '" melebihi stok tersedia (' . (int) $alat['stok_tersedia'] . ').'
                );
            }

            if ($idUnit !== null) {
                $unitLock->execute([$idUnit]);
                $uRow = $unitLock->fetch();
                if (!$uRow || (int) $uRow['id_alat'] !== $idAlat) {
                    throw new RuntimeException('Unit fisik tidak cocok dengan jenis alat "' . $alat['nama_alat'] . '".');
                }
                if ($uRow['status_unit'] !== 'tersedia') {
                    throw new RuntimeException('Unit ' . $uRow['kode_aset'] . ' berstatus "' . $uRow['status_unit'] . '" dan tidak tersedia untuk dipinjam.');
                }
            }
        }

        $header = $pdo->prepare(
            'INSERT INTO peminjaman_pengajuan (id_user, tgl_pinjam, tgl_kembali_rencana)
             VALUES (?, ?, ?)'
        );
        $header->execute([$idUser, $tglPinjam, $tglKembali]);
        $idPengajuan = (int) $pdo->lastInsertId();

        $insert = $pdo->prepare(
            'INSERT INTO peminjaman
                (id_user, id_alat, jumlah, tgl_pinjam, tgl_kembali_rencana, status, id_pengajuan)
             VALUES (?, ?, ?, ?, ?, "menunggu", ?)'
        );
        $linkUnit = $pdo->prepare('INSERT IGNORE INTO peminjaman_unit (id_peminjaman, id_unit) VALUES (?, ?)');
        $idPeminjaman = [];
        foreach ($normalized as $idAlat => $row) {
            $insert->execute([$idUser, $idAlat, $row['jumlah'], $tglPinjam, $tglKembali, $idPengajuan]);
            $newId = (int) $pdo->lastInsertId();
            $idPeminjaman[] = $newId;
            if ($newId > 0 && $row['id_unit'] !== null) {
                $linkUnit->execute([$newId, $row['id_unit']]);
            }
        }

        $pdo->commit();
        return ['id_pengajuan' => $idPengajuan, 'id_peminjaman' => $idPeminjaman];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/**
 * Mengambil daftar lengkap peminjaman berbasis view v_laporan_peminjaman + detail barcode & unit fisik.
 */
function fetchDaftarPeminjaman(PDO $pdo, ?int $onlyUserId = null): array
{
    $sql = 'SELECT v.*, p.id_user, p.id_alat, p.id_petugas, p.tgl_pengajuan, p.catatan,
                   u.username AS peminjam_username,
                   pt.nama_lengkap AS nama_petugas,
                   a.kode_alat, a.barcode, a.stok AS stok_alat,
                   au.id_unit, au.kode_aset, au.lokasi AS unit_lokasi, au.kode_meja AS unit_meja,
                   pg.id_pengembalian, pg.kondisi_kembali, pg.hari_terlambat,
                   pg.catatan AS catatan_kembali,
                   p.id_pengajuan,
                   pr.id_pengembalian_pengajuan, pr.status AS status_pengembalian,
                   pr.tgl_kembali AS tgl_kembali_pengajuan,
                   pr.kondisi_kembali AS kondisi_kembali_pengajuan,
                   pr.hari_terlambat AS hari_terlambat_pengajuan,
                   pr.denda AS denda_pengajuan,
                   pr.catatan_penolakan AS alasan_penolakan_pengembalian,
                   CASE
                       WHEN pg.id_pengembalian IS NOT NULL
                           THEN fn_hitung_denda(p.tgl_kembali_rencana, pg.tgl_kembali, p.jumlah)
                       WHEN p.status = "disetujui"
                           THEN fn_hitung_denda(p.tgl_kembali_rencana, CURDATE(), p.jumlah)
                       ELSE 0
                   END AS denda_database,
                   CASE
                       WHEN p.status = "disetujui" AND p.tgl_kembali_rencana < CURDATE()
                       THEN DATEDIFF(CURDATE(), p.tgl_kembali_rencana)
                       ELSE 0
                   END AS telat_berjalan
            FROM v_laporan_peminjaman v
            JOIN peminjaman p ON v.id_peminjaman = p.id_peminjaman
            JOIN users u ON p.id_user = u.id_user
            JOIN alat a ON p.id_alat = a.id_alat
            LEFT JOIN users pt ON p.id_petugas = pt.id_user
            LEFT JOIN peminjaman_unit pu ON p.id_peminjaman = pu.id_peminjaman
            LEFT JOIN alat_unit au ON pu.id_unit = au.id_unit
            LEFT JOIN pengembalian pg ON p.id_peminjaman = pg.id_peminjaman
            LEFT JOIN pengembalian_pengajuan pr ON p.id_peminjaman = pr.id_peminjaman';

    $params = [];
    if ($onlyUserId !== null) {
        $sql .= ' WHERE p.id_user = ?';
        $params[] = $onlyUserId;
    }

    $sql .= ' ORDER BY FIELD(v.status, "menunggu", "disetujui", "ditolak", "dikembalikan"), v.id_peminjaman DESC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();
    foreach ($rows as &$row) {
        $row['denda'] = (float) $row['denda_database'];
        $row['denda_berjalan'] = $row['status'] === 'disetujui' ? (float) $row['denda_database'] : 0.0;
        $row['denda_pengajuan'] = (float) ($row['denda_pengajuan'] ?? 0);
    }
    unset($row);
    return $rows;
}

/**
 * Mengambil daftar alat beserta nama kategori untuk dropdown & barcode sync.
 */
function fetchAlatOptions(PDO $pdo): array
{
    return $pdo->query(
        'SELECT a.id_alat, a.kode_alat, a.kode_aset_prefix, a.barcode, a.nama_alat, a.stok, a.kondisi, k.nama_kategori
         FROM alat a
         JOIN kategori k ON a.id_kategori = k.id_kategori
         ORDER BY (a.stok > 0) DESC, a.nama_alat ASC'
    )->fetchAll();
}

/**
 * Mengambil daftar unit tersedia untuk pemetaan peminjaman per unit fisik.
 *
 * @return array<int, array<int, array<string, mixed>>>
 */
function fetchAvailableUnitsGroupedByAlat(PDO $pdo): array
{
    $rows = $pdo->query(
        'SELECT id_unit, id_alat, kode_aset, lokasi, kode_meja, kondisi
         FROM alat_unit
         WHERE status_unit = "tersedia"
         ORDER BY kode_aset ASC'
    )->fetchAll();

    $grouped = [];
    foreach ($rows as $r) {
        $grouped[(int) $r['id_alat']][] = $r;
    }
    return $grouped;
}

/**
 * Mengambil daftar user aktif untuk dipilih saat admin menginput peminjaman.
 */
function fetchPeminjamOptions(PDO $pdo): array
{
    $stmt = $pdo->prepare(
        'SELECT u.id_user, u.nama_lengkap, u.username, u.role,
                (SELECT COUNT(*) FROM peminjaman p
                 WHERE p.id_user = u.id_user AND p.status IN ("menunggu", "disetujui")) AS pinjam_aktif
         FROM users u
         WHERE u.status = "aktif" AND u.role IN ("peminjam", "petugas", "admin")
         ORDER BY FIELD(u.role, "peminjam", "petugas", "admin"), u.nama_lengkap ASC'
    );
    $stmt->execute();
    return $stmt->fetchAll();
}

/**
 * Mengambil daftar user aktif ber-role admin/petugas untuk dipilih sebagai petugas pelaksana.
 */
function fetchPetugasOptions(PDO $pdo): array
{
    $stmt = $pdo->prepare(
        'SELECT id_user, nama_lengkap, username, role
         FROM users
         WHERE status = "aktif" AND role IN ("admin", "petugas")
         ORDER BY FIELD(role, "admin", "petugas"), nama_lengkap ASC'
    );
    $stmt->execute();
    return $stmt->fetchAll();
}

/**
 * Memvalidasi ID petugas pelaksana (harus aktif & role admin/petugas), fallback ke user login.
 */
function resolvePetugasId(PDO $pdo, int $requestedId, int $fallbackUserId): int
{
    if ($requestedId > 0) {
        $stmt = $pdo->prepare(
            'SELECT id_user FROM users WHERE id_user = ? AND status = "aktif" AND role IN ("admin", "petugas") LIMIT 1'
        );
        $stmt->execute([$requestedId]);
        $found = $stmt->fetchColumn();
        if ($found) {
            return (int) $found;
        }
    }
    return $fallbackUserId;
}

/**
 * Handler terpadu untuk request POST sirkulasi peminjaman/pengembalian oleh Admin.
 */
function handleStaffCirculationPost(PDO $pdo, array $user, string $redirectPath): void
{
    if (!isPost()) {
        return;
    }

    if (!verifyCsrf()) {
        setFlash('error', 'Token CSRF tidak valid.');
        redirect($redirectPath);
    }

    $action = (string) ($_POST['action'] ?? '');

    try {
        if ($action === 'ajukan') {
            $idPeminjam = (int) ($_POST['id_user'] ?? 0);
            $tglPinjam  = trim((string) ($_POST['tgl_pinjam'] ?? ''));
            $tglKembali = trim((string) ($_POST['tgl_kembali_rencana'] ?? ''));

            $itemIds = $_POST['item_ids'] ?? null;
            $itemQuantities = $_POST['item_quantities'] ?? null;
            $itemUnits = $_POST['item_units'] ?? [];

            if (is_array($itemIds) && count($itemIds) > 0) {
                if (!is_array($itemQuantities) || count($itemIds) !== count($itemQuantities)) {
                    throw new RuntimeException('Daftar item pengajuan tidak valid.');
                }
                $items = [];
                foreach ($itemIds as $index => $itemId) {
                    $items[] = [
                        'id_alat' => (int) $itemId,
                        'jumlah'  => (int) ($itemQuantities[$index] ?? 0),
                        'id_unit' => is_array($itemUnits) ? (int) ($itemUnits[$index] ?? 0) : 0,
                    ];
                }
                $result = ajukanPeminjamanMultiSP($pdo, $idPeminjam, $items, $tglPinjam, $tglKembali, true);
                $ids = $result['id_peminjaman'];
                $kodePengajuan = 'APJ-' . str_pad((string) $result['id_pengajuan'], 5, '0', STR_PAD_LEFT);
                $kodeTransaksiList = implode(', ', array_map('kodeTransaksi', $ids));
                if (count($ids) === 1) {
                    setFlash('success', "Pengajuan {$kodePengajuan} ({$kodeTransaksiList}) berhasil dibuat (status: menunggu).");
                } else {
                    setFlash(
                        'success',
                        "Pengajuan {$kodePengajuan} untuk " . count($ids) . " jenis alat berhasil dibuat ({$kodeTransaksiList} · status: menunggu)."
                    );
                }
            } else {
                $idAlat = (int) ($_POST['id_alat'] ?? 0);
                $idUnit = (int) ($_POST['id_unit'] ?? 0);
                $jumlah = (int) ($_POST['jumlah'] ?? 1);

                $newId = ajukanPeminjamanSP(
                    $pdo,
                    $idPeminjam,
                    $idAlat,
                    $jumlah,
                    $tglPinjam,
                    $tglKembali,
                    $idUnit > 0 ? $idUnit : null
                );
                setFlash('success', 'Pengajuan peminjaman ' . kodeTransaksi($newId) . ' berhasil dibuat (status: menunggu).');
            }
        } elseif ($action === 'setujui') {
            $idPeminjaman = (int) ($_POST['id_peminjaman'] ?? 0);
            $idPetugas    = resolvePetugasId($pdo, (int) ($_POST['id_petugas'] ?? 0), (int) $user['id_user']);
            $idUnit       = (int) ($_POST['id_unit'] ?? 0);
            $res = setujuiPeminjamanSP($pdo, $idPeminjaman, $idPetugas, $idUnit > 0 ? $idUnit : null);
            setFlash($res['ok'] ? 'success' : 'error', $res['message']);
        } elseif ($action === 'tolak') {
            $idPeminjaman = (int) ($_POST['id_peminjaman'] ?? 0);
            $idPetugas    = resolvePetugasId($pdo, (int) ($_POST['id_petugas'] ?? 0), (int) $user['id_user']);
            $catatan      = (string) ($_POST['catatan'] ?? '');
            $updated      = tolakPeminjamanSP($pdo, $idPeminjaman, $idPetugas, $catatan);
            if ($updated > 0) {
                setFlash('warning', 'Peminjaman ' . kodeTransaksi($idPeminjaman) . ' telah ditolak.');
            } else {
                setFlash('error', 'Gagal menolak: transaksi tidak berstatus menunggu.');
            }
        } elseif ($action === 'kembalikan') {
            $idPeminjaman = (int) ($_POST['id_peminjaman'] ?? 0);
            $idPetugas    = resolvePetugasId($pdo, (int) ($_POST['id_petugas'] ?? 0), (int) $user['id_user']);
            $tglKembali   = trim((string) ($_POST['tgl_kembali'] ?? date('Y-m-d')));
            $kondisi      = (string) ($_POST['kondisi_kembali'] ?? 'baik');
            $catatan      = (string) ($_POST['catatan'] ?? '');

            $res = prosesPengembalianSP($pdo, $idPeminjaman, $idPetugas, $tglKembali, $kondisi, $catatan);
            $msg = 'Pengembalian ' . kodeTransaksi($idPeminjaman) . ' berhasil diproses.';
            if ($res['hari_terlambat'] > 0) {
                $msg .= " Terlambat {$res['hari_terlambat']} hari, denda: " . formatRupiah($res['denda']) . '.';
            } else {
                $msg .= ' Tepat waktu (denda Rp 0).';
            }
            setFlash('success', $msg);
        } elseif ($action === 'setujui_pengembalian') {
            $idRequest = (int) ($_POST['id_pengembalian_pengajuan'] ?? 0);
            $idPetugas = resolvePetugasId($pdo, (int) ($_POST['id_petugas'] ?? 0), (int) $user['id_user']);
            $res = setujuiPengembalianMandiri($pdo, $idRequest, $idPetugas);
            $msg = 'Pengembalian ' . kodeTransaksi($res['id_peminjaman']) . ' disetujui; stok telah diperbarui.';
            $msg .= $res['hari_terlambat'] > 0
                ? ' Terlambat ' . $res['hari_terlambat'] . ' hari, denda ' . formatRupiah($res['denda']) . '.'
                : ' Tidak ada denda keterlambatan.';
            setFlash('success', $msg);
        } elseif ($action === 'tolak_pengembalian') {
            $idRequest = (int) ($_POST['id_pengembalian_pengajuan'] ?? 0);
            $idPetugas = resolvePetugasId($pdo, (int) ($_POST['id_petugas'] ?? 0), (int) $user['id_user']);
            $catatan = (string) ($_POST['catatan_penolakan'] ?? '');
            tolakPengembalianMandiri($pdo, $idRequest, $idPetugas, $catatan);
            setFlash('warning', 'Pengajuan pengembalian ditolak. Peminjaman tetap aktif dan stok tidak berubah.');
        }
    } catch (PDOException $e) {
        setFlash('error', extractSqlErrorMessage($e));
    } catch (RuntimeException $e) {
        setFlash('error', $e->getMessage());
    }

    redirect($redirectPath);
}

/**
 * Mengambil data pinjaman aktif ('disetujui') dan riwayat pengembalian lengkap.
 */
function fetchPengembalianData(PDO $pdo): array
{
    $pinjamanAktif = $pdo->query(
        'SELECT p.id_peminjaman, p.jumlah, p.tgl_pinjam, p.tgl_kembali_rencana,
                u.nama_lengkap AS peminjam, u.username AS peminjam_username,
                a.kode_alat, a.barcode, a.nama_alat,
                au.kode_aset, au.lokasi AS unit_lokasi, au.kode_meja AS unit_meja,
                GREATEST(DATEDIFF(CURDATE(), p.tgl_kembali_rencana), 0) AS telat_berjalan,
                fn_hitung_denda(p.tgl_kembali_rencana, CURDATE(), p.jumlah) AS denda_berjalan
         FROM peminjaman p
         JOIN users u ON p.id_user = u.id_user
         JOIN alat a ON p.id_alat = a.id_alat
         LEFT JOIN peminjaman_unit pu ON p.id_peminjaman = pu.id_peminjaman
         LEFT JOIN alat_unit au ON pu.id_unit = au.id_unit
         WHERE p.status = "disetujui"
         ORDER BY p.tgl_kembali_rencana ASC, p.id_peminjaman ASC'
    )->fetchAll();

    $riwayatKembali = $pdo->query(
        'SELECT pg.*, p.jumlah, p.tgl_pinjam, p.tgl_kembali_rencana,
                fn_hitung_denda(p.tgl_kembali_rencana, pg.tgl_kembali, p.jumlah) AS denda_database,
                u.nama_lengkap AS peminjam,
                COALESCE(pt.nama_lengkap, "Dikembalikan mandiri") AS petugas_kembali,
                a.kode_alat, a.barcode, a.nama_alat,
                au.kode_aset, au.lokasi AS unit_lokasi, au.kode_meja AS unit_meja
         FROM pengembalian pg
         JOIN peminjaman p ON pg.id_peminjaman = p.id_peminjaman
         JOIN users u ON p.id_user = u.id_user
         LEFT JOIN users pt ON pg.id_petugas = pt.id_user
         JOIN alat a ON p.id_alat = a.id_alat
         LEFT JOIN peminjaman_unit pu ON p.id_peminjaman = pu.id_peminjaman
         LEFT JOIN alat_unit au ON pu.id_unit = au.id_unit
         ORDER BY pg.tgl_kembali DESC, pg.id_pengembalian DESC'
    )->fetchAll();
    foreach ($riwayatKembali as &$riwayat) {
        $riwayat['denda'] = (float) $riwayat['denda_database'];
    }
    unset($riwayat);

    $pengajuanKembali = $pdo->query(
        'SELECT r.id_pengembalian_pengajuan, r.id_peminjaman, r.id_user, r.tgl_kembali,
                r.kondisi_kembali, r.hari_terlambat, r.denda, r.created_at,
                p.jumlah, p.tgl_kembali_rencana, p.tgl_pinjam,
                u.nama_lengkap AS peminjam, u.username AS peminjam_username,
                a.kode_alat, a.barcode, a.nama_alat
         FROM pengembalian_pengajuan r
         JOIN peminjaman p ON p.id_peminjaman = r.id_peminjaman
         JOIN users u ON u.id_user = r.id_user
         JOIN alat a ON a.id_alat = p.id_alat
         WHERE r.status = "menunggu" AND p.status = "disetujui"
         ORDER BY r.created_at ASC, r.id_pengembalian_pengajuan ASC'
    )->fetchAll();
    foreach ($pengajuanKembali as &$request) {
        $request['denda'] = (float) $request['denda'];
    }
    unset($request);

    return [$pinjamanAktif, $riwayatKembali, $pengajuanKembali];
}
