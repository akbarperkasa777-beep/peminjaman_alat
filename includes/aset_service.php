<?php
/**
 * Service Layer Pelabelan Aset Dua Lapis, Unit Fisik, Counter Monotonik & Stock Opname
 */

declare(strict_types=1);

require_once __DIR__ . '/functions.php';

/**
 * Mengalokasikan nomor kode aset berikutnya dari unit yang pernah tersimpan untuk prefix.
 * Juga memastikan hasil kode tidak bentrok dengan alat_unit.kode_aset maupun alat.barcode (uq_alat_barcode).
 * Harus dipanggil di dalam transaksi database aktif.
 *
 * @return array<int, string>
 */
function allocateAssetCodes(PDO $pdo, string $prefix, int $count, int $digits = 4): array
{
    $prefix = strtoupper(preg_replace('/[^A-Z0-9]/', '', $prefix) ?? '');
    if ($prefix === '' || strlen($prefix) > 10) {
        throw new RuntimeException('Prefix kode kategori aset harus 1-10 karakter alfanumerik (contoh: PC, RTR, TLS).');
    }
    if ($count < 1 || $count > 200) {
        throw new RuntimeException('Jumlah unit yang dialokasikan harus antara 1 sampai 200.');
    }
    $digits = max(3, min(5, $digits));

    // Pastikan baris counter ada lalu kunci dengan FOR UPDATE
    $ins = $pdo->prepare('INSERT IGNORE INTO aset_counter (prefix, last_number) VALUES (?, 0)');
    $ins->execute([$prefix]);

    $sel = $pdo->prepare('SELECT last_number FROM aset_counter WHERE prefix = ? FOR UPDATE');
    $sel->execute([$prefix]);
    $lastNum = (int) $sel->fetchColumn();

    // Sinkronkan juga terhadap nomor tertinggi yang pernah ada di alat_unit atau alat.barcode
    $maxExistingStmt = $pdo->prepare(
        "SELECT COALESCE(MAX(CAST(SUBSTRING_INDEX(kode_aset, '-', -1) AS UNSIGNED)), 0)
         FROM alat_unit
         WHERE kode_aset LIKE CONCAT(?, '-%')"
    );
    $maxExistingStmt->execute([$prefix]);
    $maxExisting = (int) $maxExistingStmt->fetchColumn();

    $cekUnitStmt = $pdo->prepare('SELECT 1 FROM alat_unit WHERE kode_aset = ? LIMIT 1');
    $cekBarStmt  = $pdo->prepare('SELECT 1 FROM alat WHERE barcode = ? OR kode_alat = ? LIMIT 1');

    $cursor = $maxExisting > 0 ? max($lastNum, $maxExisting) : 0;
    $codes  = [];

    while (count($codes) < $count) {
        $cursor++;
        $candidate = $prefix . '-' . str_pad((string) $cursor, $digits, '0', STR_PAD_LEFT);

        $cekUnitStmt->execute([$candidate]);
        if ($cekUnitStmt->fetchColumn()) {
            continue;
        }

        $cekBarStmt->execute([$candidate, $candidate]);
        if ($cekBarStmt->fetchColumn()) {
            continue;
        }

        $codes[] = $candidate;
    }

    $upd = $pdo->prepare('UPDATE aset_counter SET last_number = ? WHERE prefix = ?');
    $upd->execute([$cursor, $prefix]);

    return $codes;
}

/**
 * Mengambil nomor urut berikutnya (hanya baca untuk preview form).
 */
function getNextCounterNumber(PDO $pdo, string $prefix): int
{
    $prefix = strtoupper(preg_replace('/[^A-Z0-9]/', '', $prefix) ?? '');
    if ($prefix === '') {
        return 1;
    }

    $stmt = $pdo->prepare('SELECT last_number FROM aset_counter WHERE prefix = ? LIMIT 1');
    $stmt->execute([$prefix]);
    $lastCounter = (int) ($stmt->fetchColumn() ?: 0);

    $maxStmt = $pdo->prepare(
        "SELECT COALESCE(MAX(CAST(SUBSTRING_INDEX(kode_aset, '-', -1) AS UNSIGNED)), 0)
         FROM alat_unit
         WHERE kode_aset LIKE CONCAT(?, '-%')"
    );
    $maxStmt->execute([$prefix]);
    $maxExisting = (int) $maxStmt->fetchColumn();

    return ($maxExisting > 0 ? max($lastCounter, $maxExisting) : 0) + 1;
}

/**
 * Mengambil peta prefix aktif dari tabel master `aset_prefix` (fallback ke ASSET_CATEGORY_PREFIXES bila tabel belum ada).
 *
 * @return array<string, string>
 */
function fetchActivePrefixMap(PDO $pdo): array
{
    try {
        $rows = $pdo->query(
            "SELECT prefix, nama_jenis
             FROM aset_prefix
             WHERE status = 'aktif'
             ORDER BY prefix ASC"
        )->fetchAll();

        if (!empty($rows)) {
            $map = [];
            foreach ($rows as $row) {
                $map[(string) $row['prefix']] = (string) $row['nama_jenis'];
            }
            return $map;
        }
    } catch (PDOException) {
        // Fallback aman jika tabel aset_prefix belum dimigrasikan
    }

    return ASSET_CATEGORY_PREFIXES;
}

/**
 * Mengambil seluruh data master prefix beserta jumlah pemakaian pada alat, kategori, dan unit fisik.
 *
 * @return array<int, array<string, mixed>>
 */
function fetchPrefixMasterList(PDO $pdo): array
{
    $rows = $pdo->query(
        'SELECT p.*,
                (SELECT COUNT(*) FROM alat a WHERE UPPER(COALESCE(a.kode_aset_prefix, "")) = p.prefix) AS alat_count,
                (SELECT COUNT(*) FROM kategori k WHERE UPPER(COALESCE(k.kode_kategori, "")) = p.prefix) AS kategori_count,
                (SELECT COUNT(*) FROM alat_unit u WHERE u.kode_aset LIKE CONCAT(p.prefix, "-%")) AS unit_count
         FROM aset_prefix p
         ORDER BY (p.status = "aktif") DESC, p.prefix ASC'
    )->fetchAll();

    foreach ($rows as &$row) {
        $row['alat_count']     = (int) $row['alat_count'];
        $row['kategori_count'] = (int) $row['kategori_count'];
        $row['unit_count']     = (int) $row['unit_count'];
        $row['total_usage']    = $row['alat_count'] + $row['kategori_count'] + $row['unit_count'];
        $row['next_number']    = getNextCounterNumber($pdo, (string) $row['prefix']);
    }
    unset($row);

    return $rows;
}

/**
 * Mengembalikan jumlah pemakaian sebuah kode prefix di tabel alat, kategori, dan alat_unit.
 *
 * @return array{alat:int, kategori:int, unit:int, total:int}
 */
function getPrefixUsageCounts(PDO $pdo, string $prefix): array
{
    $prefix = strtoupper(trim($prefix));

    $stmtAlat = $pdo->prepare('SELECT COUNT(*) FROM alat WHERE UPPER(COALESCE(kode_aset_prefix, "")) = ?');
    $stmtAlat->execute([$prefix]);
    $alatCnt = (int) $stmtAlat->fetchColumn();

    $stmtKat = $pdo->prepare('SELECT COUNT(*) FROM kategori WHERE UPPER(COALESCE(kode_kategori, "")) = ?');
    $stmtKat->execute([$prefix]);
    $katCnt = (int) $stmtKat->fetchColumn();

    $stmtUnit = $pdo->prepare("SELECT COUNT(*) FROM alat_unit WHERE kode_aset LIKE CONCAT(?, '-%')");
    $stmtUnit->execute([$prefix]);
    $unitCnt = (int) $stmtUnit->fetchColumn();

    return [
        'alat'     => $alatCnt,
        'kategori' => $katCnt,
        'unit'     => $unitCnt,
        'total'    => $alatCnt + $katCnt + $unitCnt,
    ];
}

/**
 * Mengambil peta nomor berikutnya untuk seluruh prefix aktif & yang ada di aset_counter.
 *
 * @return array<string, int>
 */
function fetchNextNumbersByPrefix(PDO $pdo): array
{
    $prefixes   = array_keys(fetchActivePrefixMap($pdo));
    $dbPrefixes = $pdo->query('SELECT prefix FROM aset_counter')->fetchAll(PDO::FETCH_COLUMN);
    $all        = array_unique(array_merge($prefixes, $dbPrefixes));

    $map = [];
    foreach ($all as $p) {
        $map[$p] = getNextCounterNumber($pdo, (string) $p);
    }
    return $map;
}

/**
 * Memastikan model alat memiliki minimal $targetQty unit fisik aktif (status_unit <> 'dihapus').
 * Jika unit yang ada masih kurang dari $targetQty, kekurangan unit dibuat otomatis berurutan
 * dengan nomor urut monotonik baru (tidak memakai ulang nomor lama/dihapus).
 *
 * @return array{units: array<int, array<string, mixed>>, created_count: int, next_number: int}
 */
function ensureUnitsUpToQuantity(PDO $pdo, int $idAlat, int $targetQty, array $opts, int $adminId): array
{
    if ($idAlat <= 0) {
        throw new RuntimeException('ID alat tidak valid.');
    }
    if ($targetQty < 1 || $targetQty > 200) {
        throw new RuntimeException('Jumlah unit per item harus antara 1 sampai 200.');
    }

    $alatStmt = $pdo->prepare(
        'SELECT a.id_alat, a.kode_alat, a.nama_alat, a.kode_aset_prefix, a.tingkat_pelabelan, a.kondisi,
                k.kode_kategori, k.nama_kategori, k.warna_strip
         FROM alat a
         JOIN kategori k ON a.id_kategori = k.id_kategori
         WHERE a.id_alat = ?
         LIMIT 1'
    );
    $alatStmt->execute([$idAlat]);
    $alat = $alatStmt->fetch();
    if (!$alat) {
        throw new RuntimeException('Model alat tidak ditemukan.');
    }

    $prefix = strtoupper((string) ($alat['kode_aset_prefix'] ?: ($alat['kode_kategori'] ?: 'PC')));
    $digits = max(3, min(5, (int) ($opts['digits'] ?? 4)));
    $lokasi = trim((string) ($opts['lokasi'] ?? 'Lab RPL 1'));
    $meja   = strtoupper(trim((string) ($opts['kode_meja'] ?? '')));

    $existingStmt = $pdo->prepare(
        'SELECT * FROM v_unit_aset WHERE id_alat = ? AND status_unit <> "dihapus" ORDER BY kode_aset ASC'
    );
    $existingStmt->execute([$idAlat]);
    $existing = $existingStmt->fetchAll();

    $needed = $targetQty - count($existing);
    $createdCount = 0;

    if ($needed > 0) {
        $pdo->beginTransaction();
        try {
            $codes = allocateAssetCodes($pdo, $prefix, $needed, $digits);

            $ins = $pdo->prepare(
                'INSERT INTO alat_unit (id_alat, kode_aset, nomor_seri, tahun_perolehan, lokasi, kode_meja, tingkat_label, status_unit, kondisi, catatan)
                 VALUES (?, ?, NULL, ?, ?, ?, ?, "tersedia", ?, ?)'
            );

            $tahun = (int) date('Y');
            foreach ($codes as $idx => $kodeAset) {
                $mejaUnit = $meja;
                if ($mejaUnit === '' && $lokasi === 'Lab RPL 1') {
                    // Jika tidak ditentukan, biarkan null agar rapi
                    $mejaUnit = '';
                } elseif ($mejaUnit !== '' && !empty($opts['meja_berurutan'])) {
                    $seqNum   = count($existing) + $idx + 1;
                    $mejaUnit = $mejaUnit . str_pad((string) $seqNum, 2, '0', STR_PAD_LEFT);
                }

                $ins->execute([
                    $idAlat,
                    $kodeAset,
                    $tahun,
                    $lokasi !== '' ? substr($lokasi, 0, 60) : null,
                    $mejaUnit !== '' ? substr($mejaUnit, 0, 30) : null,
                    $alat['tingkat_pelabelan'] ?: 'unit',
                    $alat['kondisi'] ?: 'baik',
                    'Auto-generate dari Cetak Stiker Label',
                ]);
            }

            $pdo->commit();
            $createdCount = count($codes);

            catatLog(
                $pdo,
                $adminId,
                'AUTO GENERATE UNIT LABEL',
                sprintf(
                    'Menambahkan otomatis %d unit %s (%s s.d. %s) dari halaman Cetak Stiker Label',
                    $createdCount,
                    $alat['nama_alat'],
                    $codes[0],
                    $codes[$createdCount - 1]
                )
            );
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        $existingStmt->execute([$idAlat]);
        $existing = $existingStmt->fetchAll();
    }

    return [
        'units'         => array_slice($existing, 0, $targetQty),
        'created_count' => $createdCount,
        'next_number'   => getNextCounterNumber($pdo, $prefix),
    ];
}

/**
 * Membuat banyak unit fisik berurutan secara atomik di dalam transaksi database.
 *
 * @return array<int, array{id_unit:int, kode_aset:string}>
 */
function generateBatchUnits(PDO $pdo, array $input, int $adminId): array
{
    $idAlat         = (int) ($input['id_alat'] ?? 0);
    $prefix         = strtoupper(trim((string) ($input['prefix'] ?? '')));
    $jumlah         = (int) ($input['jumlah'] ?? 0);
    $digits         = (int) ($input['digits'] ?? 4);
    $lokasi         = trim((string) ($input['lokasi'] ?? ''));
    $kodeMejaInput  = strtoupper(trim((string) ($input['kode_meja'] ?? '')));
    $mejaBerurutan  = !empty($input['meja_berurutan']);
    $mejaNomorAwal  = max(1, (int) ($input['meja_nomor_awal'] ?? 1));
    $tahunPerolehan = trim((string) ($input['tahun_perolehan'] ?? ''));
    $tingkatLabel   = (string) ($input['tingkat_label'] ?? 'unit');
    $kondisi        = (string) ($input['kondisi'] ?? 'baik');
    $catatan        = trim((string) ($input['catatan'] ?? ''));
    $tambahStok     = !empty($input['tambah_stok']);

    if ($idAlat <= 0) {
        throw new RuntimeException('Model/jenis alat wajib dipilih.');
    }
    if (!in_array($tingkatLabel, ['unit', 'bendera', 'boks'], true)) {
        throw new RuntimeException('Tingkat pelabelan tidak valid.');
    }
    if (!in_array($kondisi, ['baik', 'rusak ringan', 'rusak berat'], true)) {
        throw new RuntimeException('Kondisi unit tidak valid.');
    }

    $tahunVal = null;
    if ($tahunPerolehan !== '') {
        if (!preg_match('/^\d{4}$/', $tahunPerolehan) || (int) $tahunPerolehan < 1990 || (int) $tahunPerolehan > 2099) {
            throw new RuntimeException('Tahun perolehan harus berupa 4 digit tahun yang valid.');
        }
        $tahunVal = (int) $tahunPerolehan;
    }

    $cekAlat = $pdo->prepare('SELECT id_alat, nama_alat, kode_aset_prefix FROM alat WHERE id_alat = ? LIMIT 1');
    $cekAlat->execute([$idAlat]);
    $alatRow = $cekAlat->fetch();
    if (!$alatRow) {
        throw new RuntimeException('Jenis alat induk tidak ditemukan.');
    }

    if ($prefix === '') {
        $prefix = (string) ($alatRow['kode_aset_prefix'] ?? '');
    }

    $pdo->beginTransaction();
    $created = [];
    try {
        $codes = allocateAssetCodes($pdo, $prefix, $jumlah, $digits);

        $stmtUnit = $pdo->prepare(
            'INSERT INTO alat_unit (id_alat, kode_aset, nomor_seri, tahun_perolehan, lokasi, kode_meja, tingkat_label, status_unit, kondisi, catatan)
             VALUES (?, ?, ?, ?, ?, ?, ?, "tersedia", ?, ?)'
        );

        foreach ($codes as $idx => $kodeAset) {
            $kodeMeja = $kodeMejaInput;
            if ($mejaBerurutan && $kodeMejaInput !== '') {
                $mejaNum  = $mejaNomorAwal + $idx;
                $kodeMeja = $kodeMejaInput . str_pad((string) $mejaNum, 2, '0', STR_PAD_LEFT);
            }

            $stmtUnit->execute([
                $idAlat,
                $kodeAset,
                null,
                $tahunVal,
                $lokasi !== '' ? substr($lokasi, 0, 60) : null,
                $kodeMeja !== '' ? substr($kodeMeja, 0, 30) : null,
                $tingkatLabel,
                $kondisi,
                $catatan !== '' ? substr($catatan, 0, 255) : null,
            ]);

            $created[] = [
                'id_unit'   => (int) $pdo->lastInsertId(),
                'kode_aset' => $kodeAset,
            ];
        }

        if ($tambahStok) {
            $updStok = $pdo->prepare('UPDATE alat SET stok = stok + ? WHERE id_alat = ?');
            $updStok->execute([$jumlah, $idAlat]);
        }

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    $firstCode = $created[0]['kode_aset'];
    $lastCode  = $created[count($created) - 1]['kode_aset'];
    catatLog(
        $pdo,
        $adminId,
        'GENERATE UNIT ASET',
        sprintf(
            'Generate %d unit %s (%s s.d. %s, lokasi=%s, tambah_stok=%s)',
            count($created),
            $alatRow['nama_alat'],
            $firstCode,
            $lastCode,
            $lokasi !== '' ? $lokasi : '-',
            $tambahStok ? 'ya' : 'tidak'
        )
    );

    return $created;
}
