<?php
/**
 * Service Layer Sirkulasi Peminjaman & Pengembalian
 * Mengorkestrasi Stored Procedure, Function, View, Trigger db_peminjaman_alat + Pelacakan Unit Fisik
 */

declare(strict_types=1);

require_once __DIR__ . '/functions.php';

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
    $cekAlat = $pdo->prepare('SELECT nama_alat, stok FROM alat WHERE id_alat = ? LIMIT 1');
    $cekAlat->execute([$idAlat]);
    $alat = $cekAlat->fetch();
    if (!$alat) {
        throw new RuntimeException('Alat tidak ditemukan.');
    }
    if ((int) $alat['stok'] <= 0) {
        throw new RuntimeException("Stok alat \"{$alat['nama_alat']}\" sedang kosong (0 unit).");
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

    $stmt = $pdo->prepare('CALL sp_ajukan_peminjaman(?, ?, ?, ?, ?)');
    $stmt->execute([$idUser, $idAlat, $jumlah, $tglPinjam, $tglKembali]);
    $row = $stmt->fetch();
    $stmt->closeCursor();

    $newId = (int) ($row['id_peminjaman_baru'] ?? 0);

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
    $stmt = $pdo->prepare('CALL sp_setujui_peminjaman(?, ?)');
    $stmt->execute([$idPeminjaman, $idPetugas]);
    $row = $stmt->fetch();
    $stmt->closeCursor();

    $pesan = (string) ($row['pesan'] ?? 'Proses persetujuan selesai.');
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

    $stmt = $pdo->prepare('CALL sp_tolak_peminjaman(?, ?, ?)');
    $stmt->execute([$idPeminjaman, $idPetugas, substr($catatan, 0, 255)]);
    $row = $stmt->fetch();
    $stmt->closeCursor();

    return (int) ($row['baris_terupdate'] ?? 0);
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
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tglKembali)) {
        throw new RuntimeException('Tanggal pengembalian tidak valid.');
    }
    if (!in_array($kondisi, ['baik', 'rusak ringan', 'rusak berat'], true)) {
        throw new RuntimeException('Kondisi pengembalian tidak valid.');
    }

    $stmt = $pdo->prepare('CALL sp_proses_pengembalian(?, ?, ?, ?)');
    $stmt->execute([$idPeminjaman, $idPetugas, $tglKembali, $kondisi]);
    $row = $stmt->fetch();
    $stmt->closeCursor();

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

    return [
        'hari_terlambat' => (int) ($row['hari_terlambat'] ?? 0),
        'denda'          => (float) ($row['denda'] ?? 0),
    ];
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
                   pg.id_pengembalian, pg.kondisi_kembali, pg.hari_terlambat, pg.catatan AS catatan_kembali,
                   CASE
                       WHEN p.status = "disetujui" AND p.tgl_kembali_rencana < CURDATE()
                       THEN DATEDIFF(CURDATE(), p.tgl_kembali_rencana)
                       ELSE 0
                   END AS telat_berjalan,
                   CASE
                       WHEN p.status = "disetujui" AND p.tgl_kembali_rencana < CURDATE()
                       THEN fn_hitung_denda(p.tgl_kembali_rencana, CURDATE(), p.jumlah)
                       ELSE 0
                   END AS denda_berjalan
            FROM v_laporan_peminjaman v
            JOIN peminjaman p ON v.id_peminjaman = p.id_peminjaman
            JOIN users u ON p.id_user = u.id_user
            JOIN alat a ON p.id_alat = a.id_alat
            LEFT JOIN users pt ON p.id_petugas = pt.id_user
            LEFT JOIN peminjaman_unit pu ON p.id_peminjaman = pu.id_peminjaman
            LEFT JOIN alat_unit au ON pu.id_unit = au.id_unit
            LEFT JOIN pengembalian pg ON p.id_peminjaman = pg.id_peminjaman';

    $params = [];
    if ($onlyUserId !== null) {
        $sql .= ' WHERE p.id_user = ?';
        $params[] = $onlyUserId;
    }

    $sql .= ' ORDER BY FIELD(v.status, "menunggu", "disetujui", "ditolak", "dikembalikan"), v.id_peminjaman DESC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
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
        'SELECT id_user, nama_lengkap, username, role, fn_pinjam_aktif(id_user) AS pinjam_aktif
         FROM users
         WHERE status = "aktif" AND role IN ("peminjam", "petugas", "admin")
         ORDER BY FIELD(role, "peminjam", "petugas", "admin"), nama_lengkap ASC'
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
            $idAlat     = (int) ($_POST['id_alat'] ?? 0);
            $idUnit     = (int) ($_POST['id_unit'] ?? 0);
            $jumlah     = (int) ($_POST['jumlah'] ?? 1);
            $tglPinjam  = trim((string) ($_POST['tgl_pinjam'] ?? ''));
            $tglKembali = trim((string) ($_POST['tgl_kembali_rencana'] ?? ''));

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
                u.nama_lengkap AS peminjam,
                pt.nama_lengkap AS petugas_kembali,
                a.kode_alat, a.barcode, a.nama_alat,
                au.kode_aset, au.lokasi AS unit_lokasi, au.kode_meja AS unit_meja
         FROM pengembalian pg
         JOIN peminjaman p ON pg.id_peminjaman = p.id_peminjaman
         JOIN users u ON p.id_user = u.id_user
         JOIN users pt ON pg.id_petugas = pt.id_user
         JOIN alat a ON p.id_alat = a.id_alat
         LEFT JOIN peminjaman_unit pu ON p.id_peminjaman = pu.id_peminjaman
         LEFT JOIN alat_unit au ON pu.id_unit = au.id_unit
         ORDER BY pg.tgl_kembali DESC, pg.id_pengembalian DESC'
    )->fetchAll();

    return [$pinjamanAktif, $riwayatKembali];
}
