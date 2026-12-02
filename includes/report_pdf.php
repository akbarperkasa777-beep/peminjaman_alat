<?php
/**
 * Generator Laporan PDF Murni (PDF 1.4, A4 Landscape, Zero External Dependencies)
 * Peminjaman Alat STERIDA - SMK PGRI 2 Ponorogo
 */

declare(strict_types=1);

class SteridaReportPdf
{
    private float $pageW = 841.89; // A4 Landscape width (pt)
    private float $pageH = 595.28; // A4 Landscape height (pt)
    private float $margin = 28.0;

    /** @var array<int, string> */
    private array $pages = [];
    private int $currentPage = -1;
    private float $y = 0.0;

    /** @var array<string, mixed>|null */
    private ?array $logoInfo = null;

    public function __construct(?string $logoJpgPath = null)
    {
        if ($logoJpgPath !== null && is_file($logoJpgPath)) {
            $info = @getimagesize($logoJpgPath);
            $raw  = @file_get_contents($logoJpgPath);
            if (is_array($info) && ($info[2] ?? 0) === IMAGETYPE_JPEG && is_string($raw) && $raw !== '') {
                $this->logoInfo = [
                    'width'    => (int) $info[0],
                    'height'   => (int) $info[1],
                    'bits'     => (int) ($info['bits'] ?? 8),
                    'channels' => (int) ($info['channels'] ?? 3),
                    'data'     => $raw,
                ];
            }
        }
    }

    public function usableWidth(): float
    {
        return $this->pageW - (2 * $this->margin);
    }

    public function getY(): float
    {
        return $this->y;
    }

    public function addPage(): void
    {
        $this->pages[]     = '';
        $this->currentPage = count($this->pages) - 1;
        $this->y           = $this->pageH - $this->margin;
    }

    private function appendCmd(string $cmd): void
    {
        if ($this->currentPage < 0) {
            $this->addPage();
        }
        $this->pages[$this->currentPage] .= $cmd . "\n";
    }

    /**
     * Konversi UTF-8 ke WinAnsi / ASCII aman untuk font standar Type1 PDF.
     */
    private function encodeText(string $text): string
    {
        $text = str_replace(
            ["\u{2014}", "\u{2013}", "\u{00B7}", "\u{2018}", "\u{2019}", "\u{201C}", "\u{201D}", "\r", "\n"],
            ['-', '-', '-', "'", "'", '"', '"', ' ', ' '],
            $text
        );
        $converted = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $text);
        if (!is_string($converted)) {
            $converted = preg_replace('/[^\x20-\x7E]/', '?', $text) ?? '';
        }
        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $converted);
    }

    /**
     * Estimasi lebar teks untuk Helvetica (unit pt) agar wrapping dan alignment akurat.
     */
    private function textWidth(string $text, float $fontSize, bool $bold = false): float
    {
        $factor = $bold ? 0.54 : 0.49;
        $narrow = substr_count($text, 'i') + substr_count($text, 'l') + substr_count($text, 'I')
            + substr_count($text, '.') + substr_count($text, ',') + substr_count($text, ':')
            + substr_count($text, ' ') + substr_count($text, '-');
        $wide   = preg_match_all('/[WMmwA-Z]/', $text) ?: 0;
        $len    = strlen($text);

        return max(0.0, (($len - $narrow - $wide) * $factor + $narrow * 0.28 + $wide * 0.64) * $fontSize);
    }

    /**
     * Memecah teks menjadi beberapa baris sesuai lebar maksimum sel.
     *
     * @return array<int, string>
     */
    public function wrapText(string $text, float $maxWidth, float $fontSize, bool $bold = false): array
    {
        $clean = trim(preg_replace('/\s+/', ' ', $text) ?? '');
        if ($clean === '') {
            return ['-'];
        }

        $words = explode(' ', $clean);
        $lines = [];
        $line  = '';

        foreach ($words as $word) {
            $candidate = $line === '' ? $word : $line . ' ' . $word;
            if ($this->textWidth($candidate, $fontSize, $bold) <= $maxWidth) {
                $line = $candidate;
            } else {
                if ($line !== '') {
                    $lines[] = $line;
                }
                // Potong kata yang terlalu panjang
                if ($this->textWidth($word, $fontSize, $bold) > $maxWidth) {
                    $buf = '';
                    $chars = str_split($word);
                    foreach ($chars as $ch) {
                        if ($this->textWidth($buf . $ch, $fontSize, $bold) > $maxWidth && $buf !== '') {
                            $lines[] = $buf;
                            $buf = $ch;
                        } else {
                            $buf .= $ch;
                        }
                    }
                    $line = $buf;
                } else {
                    $line = $word;
                }
            }
        }
        if ($line !== '') {
            $lines[] = $line;
        }

        return $lines ?: ['-'];
    }

    /** @param array{int,int,int} $rgb */
    private function setFillColor(array $rgb): void
    {
        $this->appendCmd(sprintf('%.3F %.3F %.3F rg', $rgb[0] / 255, $rgb[1] / 255, $rgb[2] / 255));
    }

    /** @param array{int,int,int} $rgb */
    private function setStrokeColor(array $rgb): void
    {
        $this->appendCmd(sprintf('%.3F %.3F %.3F RG', $rgb[0] / 255, $rgb[1] / 255, $rgb[2] / 255));
    }

    /**
     * Menggambar persegi panjang (dari koordinat top-down $yTop).
     *
     * @param array{int,int,int}|null $fillRgb
     * @param array{int,int,int}|null $strokeRgb
     */
    public function rect(float $x, float $yTop, float $w, float $h, ?array $fillRgb = null, ?array $strokeRgb = null, float $lineWidth = 0.5): void
    {
        $yBottom = $yTop - $h;
        if ($fillRgb !== null) {
            $this->setFillColor($fillRgb);
        }
        if ($strokeRgb !== null) {
            $this->setStrokeColor($strokeRgb);
            $this->appendCmd(sprintf('%.2F w', $lineWidth));
        }

        $op = match (true) {
            $fillRgb !== null && $strokeRgb !== null => 'B',
            $fillRgb !== null                        => 'f',
            default                                  => 'S',
        };
        $this->appendCmd(sprintf('%.2F %.2F %.2F %.2F re %s', $x, $yBottom, $w, $h, $op));
    }

    /** @param array{int,int,int} $rgb */
    public function text(float $x, float $yBaseline, string $text, float $fontSize = 9.0, bool $bold = false, array $rgb = [15, 23, 42]): void
    {
        $fontRef = $bold ? '/F2' : '/F1';
        $this->setFillColor($rgb);
        $this->appendCmd(sprintf(
            "BT %s %.2F Tf 1 0 0 1 %.2F %.2F Tm (%s) Tj ET",
            $fontRef,
            $fontSize,
            $x,
            $yBaseline,
            $this->encodeText($text)
        ));
    }

    public function drawHeader(string $appName, string $institution, string $identityCode, string $filterLine, string $printedAt): void
    {
        $xStart = $this->margin;
        $w      = $this->usableWidth();
        $headerH = 56.0;

        // Latar kop halus + aksen garis bawah indigo
        $this->rect($xStart, $this->y, $w, $headerH, [248, 250, 252], [203, 213, 225], 0.6);
        $this->rect($xStart, $this->y - $headerH + 2.5, $w, 2.5, [67, 56, 202], null);

        $textX = $xStart + 12.0;
        if ($this->logoInfo !== null) {
            $imgH = 40.0;
            $imgW = $imgH * ($this->logoInfo['width'] / max(1, $this->logoInfo['height']));
            $imgX = $xStart + 10.0;
            $imgY = $this->y - 8.0 - $imgH;
            $this->appendCmd(sprintf('q %.2F 0 0 %.2F %.2F %.2F cm /Im1 Do Q', $imgW, $imgH, $imgX, $imgY));
            $textX = $imgX + $imgW + 10.0;
        }

        $this->text($textX, $this->y - 19.0, $appName . ' - LAPORAN SIRKULASI PEMINJAMAN & PENGEMBALIAN', 12.5, true, [15, 23, 42]);
        $this->text($textX, $this->y - 33.0, $institution . ' | Identitas: ' . $identityCode, 9.0, true, [67, 56, 202]);
        $this->text($textX, $this->y - 46.0, 'Filter: ' . $filterLine, 8.0, false, [71, 85, 105]);

        // Tanggal cetak di kanan atas kop
        $printStr = 'Dicetak: ' . $printedAt;
        $pw = $this->textWidth($printStr, 8.0, false);
        $this->text($xStart + $w - $pw - 10.0, $this->y - 19.0, $printStr, 8.0, false, [100, 116, 139]);

        $this->y -= ($headerH + 12.0);
    }

    /**
     * @param array<int, array{label:string, value:string, accent:array{int,int,int}}> $cards
     */
    public function drawSummaryCards(array $cards): void
    {
        $gap   = 8.0;
        $count = count($cards);
        $cardW = ($this->usableWidth() - ($gap * ($count - 1))) / $count;
        $cardH = 42.0;
        $x     = $this->margin;

        foreach ($cards as $card) {
            $this->rect($x, $this->y, $cardW, $cardH, [255, 255, 255], [226, 232, 240], 0.6);
            $this->rect($x, $this->y, 3.0, $cardH, $card['accent'], null);
            $this->text($x + 9.0, $this->y - 14.0, $card['label'], 7.5, false, [100, 116, 139]);
            $this->text($x + 9.0, $this->y - 31.0, $card['value'], 11.5, true, [15, 23, 42]);
            $x += $cardW + $gap;
        }

        $this->y -= ($cardH + 14.0);
    }

    public function drawSectionTitle(string $title, string $subtitle = ''): void
    {
        if ($this->y < $this->margin + 75.0) {
            $this->addPage();
        }
        $this->text($this->margin, $this->y - 11.0, $title, 10.5, true, [15, 23, 42]);
        if ($subtitle !== '') {
            $sw = $this->textWidth($title, 10.5, true);
            $this->text($this->margin + $sw + 8.0, $this->y - 11.0, '(' . $subtitle . ')', 8.0, false, [100, 116, 139]);
        }
        $this->y -= 18.0;
    }

    /**
     * Menggambar tabel dengan wrapping otomatis dan pengulangan header saat ganti halaman.
     *
     * @param array<int, array{label:string, width:float, align?:string}> $columns
     * @param array<int, array<int, string>> $rows
     */
    public function drawTable(array $columns, array $rows, float $fontSize = 7.6): void
    {
        $headerH  = 22.0;
        $lineH    = 10.2;
        $padX     = 4.0;
        $padY     = 4.5;

        $drawHeaderRow = function () use ($columns, $headerH, $padX, $fontSize): void {
            $x = $this->margin;
            foreach ($columns as $col) {
                $this->rect($x, $this->y, $col['width'], $headerH, [30, 41, 59], [51, 65, 85], 0.5);
                $align = $col['align'] ?? 'L';
                $label = $col['label'];
                $tw    = $this->textWidth($label, $fontSize, true);
                $tx    = match ($align) {
                    'R'     => $x + $col['width'] - $padX - $tw,
                    'C'     => $x + max($padX, ($col['width'] - $tw) / 2),
                    default => $x + $padX,
                };
                $this->text($tx, $this->y - 14.0, $label, $fontSize, true, [255, 255, 255]);
                $x += $col['width'];
            }
            $this->y -= $headerH;
        };

        if ($this->y - $headerH - 24.0 < $this->margin + 18.0) {
            $this->addPage();
        }
        $drawHeaderRow();

        if (empty($rows)) {
            $totalW = $this->usableWidth();
            $this->rect($this->margin, $this->y, $totalW, 24.0, [255, 255, 255], [226, 232, 240], 0.5);
            $this->text($this->margin + 10.0, $this->y - 15.0, 'Tidak ada data yang sesuai filter.', $fontSize, false, [100, 116, 139]);
            $this->y -= 32.0;
            return;
        }

        foreach ($rows as $rowIndex => $row) {
            $wrappedCells = [];
            $maxLines     = 1;
            foreach ($columns as $idx => $col) {
                $cellVal = (string) ($row[$idx] ?? '');
                $lines   = $this->wrapText($cellVal, $col['width'] - (2 * $padX), $fontSize, false);
                $wrappedCells[$idx] = $lines;
                $maxLines = max($maxLines, count($lines));
            }

            $rowH = max(19.0, ($maxLines * $lineH) + (2 * $padY));
            if ($this->y - $rowH < $this->margin + 22.0) {
                $this->addPage();
                $drawHeaderRow();
            }

            $bg = $rowIndex % 2 === 1 ? [248, 250, 252] : [255, 255, 255];
            $x  = $this->margin;

            foreach ($columns as $idx => $col) {
                $this->rect($x, $this->y, $col['width'], $rowH, $bg, [226, 232, 240], 0.4);
                $align = $col['align'] ?? 'L';
                $lines = $wrappedCells[$idx];
                $lineY = $this->y - $padY - $fontSize + 1.0;

                foreach ($lines as $lineText) {
                    $tw = $this->textWidth($lineText, $fontSize, false);
                    $tx = match ($align) {
                        'R'     => $x + $col['width'] - $padX - $tw,
                        'C'     => $x + max($padX, ($col['width'] - $tw) / 2),
                        default => $x + $padX,
                    };
                    $this->text($tx, $lineY, $lineText, $fontSize, false, [15, 23, 42]);
                    $lineY -= $lineH;
                }
                $x += $col['width'];
            }

            $this->y -= $rowH;
        }

        $this->y -= 14.0;
    }

    /**
     * Menyusun biner PDF 1.4 lengkap beserta footer nomor halaman.
     */
    public function output(string $footerLeft): string
    {
        $totalPages = count($this->pages);
        if ($totalPages === 0) {
            $this->addPage();
            $totalPages = 1;
        }

        // Tambahkan footer di setiap halaman
        foreach ($this->pages as $idx => $content) {
            $pageNumText = sprintf('Halaman %d dari %d', $idx + 1, $totalPages);
            $this->currentPage = $idx;
            $this->rect($this->margin, 22.0, $this->usableWidth(), 0.5, [203, 213, 225], null);
            $this->text($this->margin, 12.0, $footerLeft, 7.5, false, [100, 116, 139]);
            $pw = $this->textWidth($pageNumText, 7.5, false);
            $this->text($this->margin + $this->usableWidth() - $pw, 12.0, $pageNumText, 7.5, true, [71, 85, 105]);
        }

        $objects = [];
        $addObj = static function (string $body) use (&$objects): int {
            $objects[] = $body;
            return count($objects);
        };

        $catalogId = $addObj(''); // placeholder 1
        $pagesId   = $addObj(''); // placeholder 2
        $font1Id   = $addObj("<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>");
        $font2Id   = $addObj("<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>");

        $imageId = null;
        if ($this->logoInfo !== null) {
            $cs = $this->logoInfo['channels'] === 1 ? '/DeviceGray' : '/DeviceRGB';
            $imgStream = $this->logoInfo['data'];
            $imageId = $addObj(
                "<< /Type /XObject /Subtype /Image /Width {$this->logoInfo['width']} /Height {$this->logoInfo['height']} "
                . "/ColorSpace {$cs} /BitsPerComponent {$this->logoInfo['bits']} /Filter /DCTDecode "
                . "/Length " . strlen($imgStream) . " >>\nstream\n{$imgStream}\nendstream"
            );
        }

        $xObjectRef = $imageId !== null ? "/XObject << /Im1 {$imageId} 0 R >>" : '';
        $resources  = "<< /Font << /F1 {$font1Id} 0 R /F2 {$font2Id} 0 R >> {$xObjectRef} >>";

        $pageIds = [];
        foreach ($this->pages as $stream) {
            $compressed = gzcompress($stream);
            if (is_string($compressed)) {
                $contentId = $addObj(
                    "<< /Filter /FlateDecode /Length " . strlen($compressed) . " >>\nstream\n{$compressed}\nendstream"
                );
            } else {
                $contentId = $addObj(
                    "<< /Length " . strlen($stream) . " >>\nstream\n{$stream}\nendstream"
                );
            }

            $pageIds[] = $addObj(
                "<< /Type /Page /Parent {$pagesId} 0 R /MediaBox [0 0 {$this->pageW} {$this->pageH}] "
                . "/Resources {$resources} /Contents {$contentId} 0 R >>"
            );
        }

        $kidsStr = implode(' ', array_map(static fn(int $id): string => "{$id} 0 R", $pageIds));
        $objects[$catalogId - 1] = "<< /Type /Catalog /Pages {$pagesId} 0 R >>";
        $objects[$pagesId - 1]   = "<< /Type /Pages /Kids [{$kidsStr}] /Count " . count($pageIds) . " >>";

        $pdf     = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [0];
        foreach ($objects as $num => $objBody) {
            $offsets[$num + 1] = strlen($pdf);
            $pdf .= ($num + 1) . " 0 obj\n{$objBody}\nendobj\n";
        }

        $xrefPos = strlen($pdf);
        $count   = count($objects) + 1;
        $pdf .= "xref\n0 {$count}\n0000000000 65535 f \n";
        for ($i = 1; $i < $count; $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }
        $pdf .= "trailer\n<< /Size {$count} /Root {$catalogId} 0 R >>\nstartxref\n{$xrefPos}\n%%EOF";

        return $pdf;
    }
}

/**
 * Mengirimkan respons file PDF laporan sirkulasi langsung untuk diunduh.
 *
 * @param array<int, array<string, mixed>> $loans
 * @param array<int, array<string, mixed>> $stock
 * @param array<string, mixed> $meta
 */
function exportLaporanPdf(array $loans, array $stock, array $meta): never
{
    $logoPath = __DIR__ . '/../assets/img/logo-smk-pgri2.jpg';
    $pdf      = new SteridaReportPdf($logoPath);
    $pdf->addPage();

    $filterLine = sprintf(
        'Periode: %s s.d. %s | Status: %s | Kategori: %s',
        $meta['from'] !== '' ? $meta['from'] : 'Semua',
        $meta['to'] !== '' ? $meta['to'] : 'Semua',
        $meta['status_label'],
        $meta['category_label']
    );

    $pdf->drawHeader(
        APP_NAME,
        INSTITUTION_NAME,
        APP_IDENTITY_CODE,
        $filterLine,
        date('d/m/Y H:i') . ' WIB'
    );

    $pdf->drawSummaryCards([
        ['label' => 'Jumlah Transaksi', 'value' => (string) count($loans), 'accent' => [79, 70, 229]],
        ['label' => 'Menunggu', 'value' => (string) ($meta['count_menunggu'] ?? 0), 'accent' => [217, 119, 6]],
        ['label' => 'Belum Dikembalikan', 'value' => (string) ($meta['count_belum_kembali'] ?? 0), 'accent' => [14, 165, 233]],
        ['label' => 'Dikembalikan', 'value' => (string) ($meta['count_dikembalikan'] ?? 0), 'accent' => [16, 185, 129]],
        ['label' => 'Total Denda (fn_hitung_denda)', 'value' => formatRupiah($meta['fine_total'] ?? 0), 'accent' => [225, 29, 72]],
    ]);

    $pdf->drawSectionTitle('Rekap Peminjaman dan Pengembalian', count($loans) . ' transaksi');

    $loanColumns = [
        ['label' => 'No', 'width' => 22.0, 'align' => 'C'],
        ['label' => 'Kode', 'width' => 58.0, 'align' => 'L'],
        ['label' => 'Peminjam', 'width' => 92.0, 'align' => 'L'],
        ['label' => 'Alat & Kode Unit', 'width' => 136.0, 'align' => 'L'],
        ['label' => 'Kategori', 'width' => 64.0, 'align' => 'L'],
        ['label' => 'Jml', 'width' => 26.0, 'align' => 'C'],
        ['label' => 'Pinjam', 'width' => 58.0, 'align' => 'C'],
        ['label' => 'Rencana', 'width' => 58.0, 'align' => 'C'],
        ['label' => 'Aktual', 'width' => 58.0, 'align' => 'C'],
        ['label' => 'Status', 'width' => 116.0, 'align' => 'L'],
        ['label' => 'Telat', 'width' => 34.0, 'align' => 'C'],
        ['label' => 'Denda (Rp)', 'width' => 63.89, 'align' => 'R'],
    ];

    $loanRows = [];
    foreach ($loans as $idx => $loan) {
        $alatLabel = $loan['nama_alat'] . ' (' . $loan['kode_alat']
            . (!empty($loan['kode_aset']) ? ' - ' . $loan['kode_aset'] : '') . ')';

        $loanRows[] = [
            (string) ($idx + 1),
            kodeTransaksi((int) $loan['id_peminjaman']),
            (string) $loan['peminjam'],
            $alatLabel,
            (string) $loan['nama_kategori'],
            (string) ((int) $loan['jumlah']),
            formatTanggal((string) $loan['tgl_pinjam']),
            formatTanggal((string) $loan['tgl_kembali_rencana']),
            !empty($loan['tgl_kembali']) ? formatTanggal((string) $loan['tgl_kembali']) : '-',
            (string) $loan['status_text'],
            (int) $loan['hari_terlambat'] > 0 ? ((int) $loan['hari_terlambat'] . ' hr') : '-',
            number_format((float) $loan['denda'], 0, ',', '.'),
        ];
    }
    $pdf->drawTable($loanColumns, $loanRows, 7.5);

    $pdf->drawSectionTitle('Status Stok dan Kondisi Alat', count($stock) . ' jenis alat');

    $stockColumns = [
        ['label' => 'No', 'width' => 26.0, 'align' => 'C'],
        ['label' => 'Kode Alat', 'width' => 92.0, 'align' => 'L'],
        ['label' => 'Nama Alat', 'width' => 250.0, 'align' => 'L'],
        ['label' => 'Kategori', 'width' => 145.0, 'align' => 'L'],
        ['label' => 'Stok Tersedia', 'width' => 88.0, 'align' => 'C'],
        ['label' => 'Kondisi', 'width' => 96.0, 'align' => 'C'],
        ['label' => 'Status Stok', 'width' => 88.89, 'align' => 'C'],
    ];

    $stockRows = [];
    foreach ($stock as $idx => $item) {
        $stokNum = (int) $item['stok'];
        $stockRows[] = [
            (string) ($idx + 1),
            (string) $item['kode_alat'],
            (string) $item['nama_alat'],
            (string) $item['nama_kategori'],
            $stokNum . ' unit',
            ucwords((string) $item['kondisi']),
            $stokNum > 0 ? 'Tersedia' : 'Habis',
        ];
    }
    $pdf->drawTable($stockColumns, $stockRows, 8.0);

    $binaryPdf = $pdf->output(APP_NAME . ' - ' . INSTITUTION_NAME . ' (Identitas: ' . APP_IDENTITY_CODE . ')');
    $filename  = 'laporan-sirkulasi-' . date('Ymd-His') . '.pdf';

    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . strlen($binaryPdf));
    header('Cache-Control: private, max-age=0, must-revalidate');
    echo $binaryPdf;
    exit;
}
