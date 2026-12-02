<?php
/**
 * Helper Umum Aplikasi
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/app.php';

/**
 * Escaping HTML untuk mencegah XSS.
 */
function e(string|int|float|null $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}

/**
 * Membuat URL lengkap relatif terhadap BASE_URL.
 */
function url(string $path = ''): string
{
    $clean = ltrim($path, '/');
    if ($clean === '') {
        return BASE_URL === '' ? '/' : BASE_URL . '/';
    }
    return (BASE_URL === '' ? '' : BASE_URL) . '/' . $clean;
}

/**
 * Redirect HTTP dan hentikan eksekusi.
 */
function redirect(string $path): never
{
    $target = str_starts_with($path, 'http://') || str_starts_with($path, 'https://') || str_starts_with($path, '/')
        ? $path
        : url($path);
    header('Location: ' . $target);
    exit;
}

/**
 * Menyimpan notifikasi flash ke session.
 * Type: success | error | warning | info
 */
function setFlash(string $type, string $message): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }
    $_SESSION['flashes'][] = [
        'type'    => $type,
        'message' => $message,
    ];
}

/**
 * Mengambil dan menghapus seluruh notifikasi flash dari session.
 */
function getFlashes(): array
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        return [];
    }
    $flashes = $_SESSION['flashes'] ?? [];
    unset($_SESSION['flashes']);
    return is_array($flashes) ? $flashes : [];
}

/**
 * Format angka menjadi mata uang Rupiah.
 */
function formatRupiah(float|int|string|null $amount): string
{
    $num = (float) ($amount ?? 0);
    return 'Rp ' . number_format($num, 0, ',', '.');
}

/**
 * Format tanggal Indonesia yang rapi.
 */
function formatTanggal(?string $date, bool $withTime = false): string
{
    if ($date === null || trim($date) === '' || $date === '0000-00-00') {
        return '-';
    }

    $timestamp = strtotime($date);
    if ($timestamp === false) {
        return e($date);
    }

    $bulan = [
        1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr',
        5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Agu',
        9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
    ];

    $tgl = date('d', $timestamp);
    $bln = $bulan[(int) date('n', $timestamp)] ?? date('M', $timestamp);
    $thn = date('Y', $timestamp);

    $formatted = "{$tgl} {$bln} {$thn}";
    if ($withTime) {
        $formatted .= ' ' . date('H:i', $timestamp);
    }

    return $formatted;
}

/**
 * Membuat kode transaksi struk yang konsisten dari id_peminjaman.
 */
function kodeTransaksi(int $idPeminjaman): string
{
    return sprintf('TRX-%05d', $idPeminjaman);
}

/**
 * Badge HTML untuk status peminjaman & status user.
 */
function statusBadge(string $status): string
{
    $map = [
        'menunggu' => [
            'bg'   => 'bg-amber-50 text-amber-700 ring-amber-600/20',
            'dot'  => 'bg-amber-500',
            'text' => 'Menunggu',
        ],
        'disetujui' => [
            'bg'   => 'bg-sky-50 text-sky-700 ring-sky-600/20',
            'dot'  => 'bg-sky-500',
            'text' => 'Disetujui',
        ],
        'ditolak' => [
            'bg'   => 'bg-rose-50 text-rose-700 ring-rose-600/20',
            'dot'  => 'bg-rose-500',
            'text' => 'Ditolak',
        ],
        'dikembalikan' => [
            'bg'   => 'bg-emerald-50 text-emerald-700 ring-emerald-600/20',
            'dot'  => 'bg-emerald-500',
            'text' => 'Dikembalikan',
        ],
        'menunggu_pengembalian' => [
            'bg'   => 'bg-amber-50 text-amber-700 ring-amber-600/20',
            'dot'  => 'bg-amber-500',
            'text' => 'Menunggu Persetujuan Kembali',
        ],
        'pengembalian_ditolak' => [
            'bg'   => 'bg-rose-50 text-rose-700 ring-rose-600/20',
            'dot'  => 'bg-rose-500',
            'text' => 'Pengembalian Ditolak · Tetap Dipinjam',
        ],
        'aktif' => [
            'bg'   => 'bg-emerald-50 text-emerald-700 ring-emerald-600/20',
            'dot'  => 'bg-emerald-500',
            'text' => 'Aktif',
        ],
        'nonaktif' => [
            'bg'   => 'bg-slate-100 text-slate-600 ring-slate-500/20',
            'dot'  => 'bg-slate-400',
            'text' => 'Nonaktif',
        ],
    ];

    $item = $map[$status] ?? [
        'bg'   => 'bg-slate-100 text-slate-700 ring-slate-500/20',
        'dot'  => 'bg-slate-500',
        'text' => ucfirst($status),
    ];

    return sprintf(
        '<span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold ring-1 ring-inset %s">'
        . '<span class="h-1.5 w-1.5 rounded-full %s"></span>%s</span>',
        $item['bg'],
        $item['dot'],
        e($item['text'])
    );
}

/**
 * Badge HTML untuk kondisi alat.
 */
function kondisiBadge(string $kondisi): string
{
    $map = [
        'baik'         => 'bg-emerald-50 text-emerald-700 ring-emerald-600/20',
        'rusak ringan' => 'bg-amber-50 text-amber-700 ring-amber-600/20',
        'rusak berat'  => 'bg-rose-50 text-rose-700 ring-rose-600/20',
    ];

    $cls = $map[$kondisi] ?? 'bg-slate-100 text-slate-700 ring-slate-500/20';

    return sprintf(
        '<span class="inline-flex items-center rounded-full px-2.5 py-1 text-xs font-semibold ring-1 ring-inset %s">%s</span>',
        $cls,
        e(ucwords($kondisi))
    );
}

/**
 * Badge HTML untuk role user.
 */
function roleBadge(string $role): string
{
    $map = [
        'admin'    => 'bg-indigo-50 text-indigo-700 ring-indigo-600/20',
        'petugas'  => 'bg-cyan-50 text-cyan-700 ring-cyan-600/20',
        'peminjam' => 'bg-slate-100 text-slate-700 ring-slate-500/20',
    ];

    $cls = $map[$role] ?? 'bg-slate-100 text-slate-700 ring-slate-500/20';

    return sprintf(
        '<span class="inline-flex items-center rounded-md px-2 py-0.5 text-xs font-semibold ring-1 ring-inset %s">%s</span>',
        $cls,
        e(ucfirst($role))
    );
}

/**
 * Mencatat aktivitas ke tabel log_aktivitas.
 */
function catatLog(PDO $pdo, ?int $idUser, string $aktivitas, string $keterangan): void
{
    try {
        $stmt = $pdo->prepare('INSERT INTO log_aktivitas (id_user, aktivitas, keterangan) VALUES (?, ?, ?)');
        $stmt->execute([$idUser, substr($aktivitas, 0, 100), $keterangan]);
    } catch (Throwable) {
        // Jangan gagalkan transaksi utama jika pencatatan log tambahan bermasalah
    }
}

/**
 * Mendeteksi error MySQL/MariaDB saat function atau procedure belum terpasang.
 */
function isMissingDatabaseRoutine(PDOException $e, string $routineName): bool
{
    return (int) ($e->errorInfo[1] ?? 0) === 1305
        && stripos($e->getMessage(), $routineName) !== false;
}

/**
 * Mengambil pesan error yang bersih dari PDOException (termasuk SIGNAL SQLSTATE 45000).
 */
function extractSqlErrorMessage(PDOException $e): string
{
    $msg = $e->getMessage();
    if ((int) ($e->errorInfo[1] ?? 0) === 1305
        && preg_match('/(FUNCTION|PROCEDURE|TRIGGER)\s+([^\s]+)\s+does not exist/i', $msg, $matches)
    ) {
        $routineName = $matches[2];
        $setupInstruction = stripos($routineName, 'fn_hitung_denda') !== false
            ? 'Jalankan db/install_fn_hitung_denda.sql pada database db_peminjaman_alat.'
            : 'Pasang routine yang diperlukan dari db/db_peminjaman_alat.sql pada database db_peminjaman_alat.';
        return "Database belum memiliki {$matches[1]} {$routineName}. {$setupInstruction}";
    }
    if (preg_match('/1644\s+(.+)$/', $msg, $matches)) {
        return trim($matches[1]);
    }
    if ($e->getCode() === '23000') {
        if (str_contains($msg, 'uq_alat_barcode')) {
            return 'Barcode sudah digunakan oleh alat lain.';
        }
        if (str_contains($msg, 'uq_alat_kode')) {
            return 'Kode alat sudah terdaftar.';
        }
        if (str_contains($msg, 'uq_users_username')) {
            return 'Username sudah terdaftar, gunakan username lain.';
        }
        if (str_contains($msg, 'uq_kategori_nama')) {
            return 'Nama kategori sudah ada.';
        }
        if (str_contains($msg, 'foreign key constraint fails')) {
            return 'Data tidak dapat dihapus karena masih digunakan pada transaksi terkait.';
        }
        return 'Data duplikat atau melanggar relasi database.';
    }
    return 'Terjadi kesalahan database: ' . $msg;
}

/**
 * Mengecek apakah request saat ini adalah POST.
 */
function isPost(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

/**
 * Mengekstrak kode aset/barcode dari teks scan langsung maupun tautan pendek QR (?kode=... / ?code=...).
 */
function extractAssetScanCode(string $raw): string
{
    $trimmed = trim($raw);
    if ($trimmed === '') {
        return '';
    }

    if (preg_match('/^https?:\/\//i', $trimmed) || str_contains($trimmed, '?kode=') || str_contains($trimmed, '?code=')) {
        $query = parse_url($trimmed, PHP_URL_QUERY);
        if (is_string($query)) {
            parse_str($query, $params);
            if (!empty($params['kode'])) {
                return trim((string) $params['kode']);
            }
            if (!empty($params['code'])) {
                return trim((string) $params['code']);
            }
        }
    }

    // Ekstrak KODE_UNIT jika input berformat "<KODE_ALAT> - <KODE_UNIT>" (mis. "ALT-009 - KBD-0001")
    if (preg_match('/^[A-Z0-9-]+\s+-\s+([A-Z0-9]+-\d+)$/i', $trimmed, $m)) {
        return strtoupper($m[1]);
    }

    return $trimmed;
}

/**
 * Badge HTML untuk status unit fisik (alat_unit).
 */
function unitStatusBadge(string $status): string
{
    $map = [
        'tersedia'    => 'bg-emerald-50 text-emerald-700 ring-emerald-600/20',
        'dipinjam'    => 'bg-sky-50 text-sky-700 ring-sky-600/20',
        'maintenance' => 'bg-amber-50 text-amber-700 ring-amber-600/20',
        'rusak'       => 'bg-rose-50 text-rose-700 ring-rose-600/20',
        'dihapus'     => 'bg-slate-100 text-slate-500 ring-slate-400/20 line-through',
    ];
    $cls = $map[$status] ?? 'bg-slate-100 text-slate-700 ring-slate-500/20';

    return sprintf(
        '<span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold ring-1 ring-inset %s">%s</span>',
        $cls,
        e(ucfirst($status))
    );
}

/**
 * Badge HTML untuk tingkat pelabelan aset.
 */
function tingkatLabelBadge(string $tingkat): string
{
    return match ($tingkat) {
        'bendera' => '<span class="inline-flex items-center rounded-md bg-violet-50 px-2 py-0.5 text-[11px] font-semibold text-violet-700 ring-1 ring-violet-600/20">Label Bendera</span>',
        'boks'    => '<span class="inline-flex items-center rounded-md bg-amber-50 px-2 py-0.5 text-[11px] font-semibold text-amber-700 ring-1 ring-amber-600/20">Boks / Massal</span>',
        default   => '<span class="inline-flex items-center rounded-md bg-indigo-50 px-2 py-0.5 text-[11px] font-semibold text-indigo-700 ring-1 ring-indigo-600/20">Per Unit</span>',
    };
}
