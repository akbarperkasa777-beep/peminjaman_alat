<?php
/**
 * Generator Laporan Excel Asli (.xlsx / Office Open XML)
 * Tanpa `sep=`, lebar kolom terukur agar bebas `#########`, dan pemformatan rapi untuk Excel / WPS Spreadsheet.
 */

declare(strict_types=1);

/**
 * Mengonversi indeks kolom 1-based menjadi huruf kolom Excel (1 -> A, 13 -> M).
 */
function xlsxColumnLetter(int $index): string
{
    $letter = '';
    while ($index > 0) {
        $mod    = ($index - 1) % 26;
        $letter = chr(65 + $mod) . $letter;
        $index  = intdiv($index - 1, 26);
    }
    return $letter;
}

/**
 * Escaping teks XML aman untuk nilai inlineStr OOXML.
 */
function xlsxEscapeXml(string $value): string
{
    $clean = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $value) ?? '';
    return htmlspecialchars($clean, ENT_XML1 | ENT_QUOTES, 'UTF-8');
}

/**
 * Membangun XML satu baris sel untuk worksheet OOXML.
 *
 * @param array<int, array{type:string, value:mixed, style:int}> $cells
 */
function xlsxBuildRow(int $rowNumber, array $cells, ?float $height = null): string
{
    $htAttr = $height !== null ? sprintf(' ht="%.1F" customHeight="1"', $height) : '';
    $xml    = "<row r=\"{$rowNumber}\"{$htAttr}>";

    foreach ($cells as $colIndex => $cell) {
        $ref   = xlsxColumnLetter($colIndex + 1) . $rowNumber;
        $style = (int) ($cell['style'] ?? 0);
        $type  = $cell['type'] ?? 's';
        $val   = $cell['value'] ?? '';

        if ($type === 'n') {
            $num = is_numeric($val) ? (string) (0 + $val) : '0';
            $xml .= "<c r=\"{$ref}\" s=\"{$style}\"><v>{$num}</v></c>";
        } elseif ($type === 'f') {
            $formula = xlsxEscapeXml((string) $val);
            $xml .= "<c r=\"{$ref}\" s=\"{$style}\"><f>{$formula}</f></c>";
        } else {
            $text = xlsxEscapeXml((string) $val);
            $xml .= "<c r=\"{$ref}\" t=\"inlineStr\" s=\"{$style}\"><is><t xml:space=\"preserve\">{$text}</t></is></c>";
        }
    }

    $xml .= '</row>';
    return $xml;
}

/**
 * Menghasilkan isi biner file .xlsx (menggunakan ZipArchive bawaan PHP).
 *
 * @param array<int, array<string, mixed>> $loans
 * @param array<int, array<string, mixed>> $stock
 * @param array<string, mixed> $meta
 */
function buildLaporanXlsxBinary(array $loans, array $stock, array $meta): string
{
    if (!class_exists('ZipArchive')) {
        throw new RuntimeException('Ekstensi PHP ZipArchive tidak aktif untuk membuat file .xlsx.');
    }

    $colWidths = [
        1 => 14.0, // Kode
        2 => 22.0, // Peminjam
        3 => 26.0, // Nama Alat
        4 => 22.0, // Kode Alat / Unit
        5 => 16.0, // Kategori
        6 => 10.0, // Jumlah
        7 => 20.0, // Tgl Pengajuan
        8 => 16.0, // Tgl Pinjam
        9 => 16.0, // Rencana Kembali
        10 => 16.0, // Tgl Kembali
        11 => 28.0, // Status
        12 => 15.0, // Hari Terlambat
        13 => 18.0, // Denda (Rp)
    ];

    $colsXml = '<cols>';
    foreach ($colWidths as $colIdx => $width) {
        $colsXml .= sprintf('<col min="%d" max="%d" width="%.2F" customWidth="1"/>', $colIdx, $colIdx, $width);
    }
    $colsXml .= '</cols>';

    $rowsXml = [];
    $merges  = [];
    $r       = 1;

    // Baris 1: Judul Utama
    $rowsXml[] = xlsxBuildRow($r, [
        ['type' => 's', 'value' => 'LAPORAN SIRKULASI PEMINJAMAN DAN PENGEMBALIAN ALAT', 'style' => 1],
    ], 26.0);
    $merges[] = "A{$r}:M{$r}";
    $r++;

    // Baris 2: Identitas Sekolah & Aplikasi
    $rowsXml[] = xlsxBuildRow($r, [
        ['type' => 's', 'value' => APP_NAME . ' · ' . INSTITUTION_NAME . ' · Identitas: ' . APP_IDENTITY_CODE, 'style' => 2],
    ], 19.0);
    $merges[] = "A{$r}:M{$r}";
    $r++;

    // Baris 3: Filter Aktif & Tanggal Ekspor
    $filterSummary = sprintf(
        'Periode: %s s.d. %s | Status: %s | Kategori: %s | Diekspor: %s WIB',
        $meta['from'] !== '' ? formatTanggal($meta['from']) : 'Semua',
        $meta['to'] !== '' ? formatTanggal($meta['to']) : 'Semua',
        $meta['status_label'],
        $meta['category_label'],
        date('d/m/Y H:i')
    );
    $rowsXml[] = xlsxBuildRow($r, [
        ['type' => 's', 'value' => $filterSummary, 'style' => 2],
    ], 18.0);
    $merges[] = "A{$r}:M{$r}";
    $r++;

    // Baris 4: Ringkasan Metrik Singkat
    $rowsXml[] = xlsxBuildRow($r, [
        ['type' => 's', 'value' => 'Ringkasan:', 'style' => 11],
        ['type' => 's', 'value' => 'Transaksi: ' . count($loans), 'style' => 8],
        ['type' => 's', 'value' => 'Menunggu: ' . (int) ($meta['count_menunggu'] ?? 0), 'style' => 8],
        ['type' => 's', 'value' => 'Belum Kembali: ' . (int) ($meta['count_belum_kembali'] ?? 0), 'style' => 8],
        ['type' => 's', 'value' => 'Dikembalikan: ' . (int) ($meta['count_dikembalikan'] ?? 0), 'style' => 8],
        ['type' => 's', 'value' => 'Total Denda:', 'style' => 11],
        ['type' => 'n', 'value' => (float) ($meta['fine_total'] ?? 0), 'style' => 12],
    ], 20.0);
    $r += 2; // sisakan 1 baris kosong

    // Bagian 1: Rekap Peminjaman & Pengembalian
    $rowsXml[] = xlsxBuildRow($r, [
        ['type' => 's', 'value' => 'REKAP PEMINJAMAN DAN PENGEMBALIAN', 'style' => 3],
    ], 22.0);
    $merges[] = "A{$r}:M{$r}";
    $r++;

    $loanHeaders = [
        ['type' => 's', 'value' => 'Kode Transaksi', 'style' => 5],
        ['type' => 's', 'value' => 'Peminjam', 'style' => 4],
        ['type' => 's', 'value' => 'Nama Alat', 'style' => 4],
        ['type' => 's', 'value' => 'Kode Alat / Unit', 'style' => 4],
        ['type' => 's', 'value' => 'Kategori', 'style' => 4],
        ['type' => 's', 'value' => 'Jumlah', 'style' => 5],
        ['type' => 's', 'value' => 'Tgl Pengajuan', 'style' => 5],
        ['type' => 's', 'value' => 'Tgl Pinjam', 'style' => 5],
        ['type' => 's', 'value' => 'Rencana Kembali', 'style' => 5],
        ['type' => 's', 'value' => 'Tgl Kembali Aktual', 'style' => 5],
        ['type' => 's', 'value' => 'Status Transaksi', 'style' => 4],
        ['type' => 's', 'value' => 'Hari Terlambat', 'style' => 5],
        ['type' => 's', 'value' => 'Denda (Rp)', 'style' => 6],
    ];
    $rowsXml[] = xlsxBuildRow($r, $loanHeaders, 24.0);
    $r++;

    $firstLoanRow = $r;
    if (empty($loans)) {
        $rowsXml[] = xlsxBuildRow($r, [
            ['type' => 's', 'value' => 'Tidak ada transaksi yang sesuai filter.', 'style' => 7],
        ], 20.0);
        $merges[] = "A{$r}:M{$r}";
        $r++;
    } else {
        foreach ($loans as $loan) {
            $kodeAlatUnit = (string) $loan['kode_alat']
                . (!empty($loan['kode_aset']) ? ' - ' . $loan['kode_aset'] : '');

            $rowsXml[] = xlsxBuildRow($r, [
                ['type' => 's', 'value' => kodeTransaksi((int) $loan['id_peminjaman']), 'style' => 8],
                ['type' => 's', 'value' => (string) $loan['peminjam'], 'style' => 7],
                ['type' => 's', 'value' => (string) $loan['nama_alat'], 'style' => 7],
                ['type' => 's', 'value' => $kodeAlatUnit, 'style' => 7],
                ['type' => 's', 'value' => (string) $loan['nama_kategori'], 'style' => 7],
                ['type' => 'n', 'value' => (int) $loan['jumlah'], 'style' => 9],
                ['type' => 's', 'value' => formatTanggal((string) $loan['tgl_pengajuan'], true), 'style' => 8],
                ['type' => 's', 'value' => formatTanggal((string) $loan['tgl_pinjam']), 'style' => 8],
                ['type' => 's', 'value' => formatTanggal((string) $loan['tgl_kembali_rencana']), 'style' => 8],
                ['type' => 's', 'value' => !empty($loan['tgl_kembali']) ? formatTanggal((string) $loan['tgl_kembali']) : 'Belum kembali', 'style' => 8],
                ['type' => 's', 'value' => (string) $loan['status_text'], 'style' => 7],
                ['type' => 'n', 'value' => (int) $loan['hari_terlambat'], 'style' => 9],
                ['type' => 'n', 'value' => (float) $loan['denda'], 'style' => 10],
            ], 20.0);
            $r++;
        }

        $lastLoanRow = $r - 1;
        $rowsXml[] = xlsxBuildRow($r, [
            ['type' => 's', 'value' => 'TOTAL DENDA (fn_hitung_denda)', 'style' => 11],
            ['type' => 's', 'value' => '', 'style' => 11],
            ['type' => 's', 'value' => '', 'style' => 11],
            ['type' => 's', 'value' => '', 'style' => 11],
            ['type' => 's', 'value' => '', 'style' => 11],
            ['type' => 'f', 'value' => "SUM(F{$firstLoanRow}:F{$lastLoanRow})", 'style' => 11],
            ['type' => 's', 'value' => '', 'style' => 11],
            ['type' => 's', 'value' => '', 'style' => 11],
            ['type' => 's', 'value' => '', 'style' => 11],
            ['type' => 's', 'value' => '', 'style' => 11],
            ['type' => 's', 'value' => '', 'style' => 11],
            ['type' => 's', 'value' => '', 'style' => 11],
            ['type' => 'f', 'value' => "SUM(M{$firstLoanRow}:M{$lastLoanRow})", 'style' => 12],
        ], 22.0);
        $merges[] = "A{$r}:E{$r}";
        $r++;
    }

    $r++; // baris kosong pemisah

    // Bagian 2: Status Stok & Kondisi Alat
    $rowsXml[] = xlsxBuildRow($r, [
        ['type' => 's', 'value' => 'STATUS STOK DAN KONDISI ALAT', 'style' => 3],
    ], 22.0);
    $merges[] = "A{$r}:F{$r}";
    $r++;

    $rowsXml[] = xlsxBuildRow($r, [
        ['type' => 's', 'value' => 'Kode Alat', 'style' => 5],
        ['type' => 's', 'value' => 'Nama Alat', 'style' => 4],
        ['type' => 's', 'value' => 'Kategori', 'style' => 4],
        ['type' => 's', 'value' => 'Stok Tersedia', 'style' => 5],
        ['type' => 's', 'value' => 'Kondisi', 'style' => 5],
        ['type' => 's', 'value' => 'Status Stok', 'style' => 5],
    ], 22.0);
    $r++;

    if (empty($stock)) {
        $rowsXml[] = xlsxBuildRow($r, [
            ['type' => 's', 'value' => 'Data alat tidak tersedia.', 'style' => 7],
        ], 20.0);
        $merges[] = "A{$r}:F{$r}";
    } else {
        foreach ($stock as $item) {
            $stokNum = (int) $item['stok'];
            $rowsXml[] = xlsxBuildRow($r, [
                ['type' => 's', 'value' => (string) $item['kode_alat'], 'style' => 8],
                ['type' => 's', 'value' => (string) $item['nama_alat'], 'style' => 7],
                ['type' => 's', 'value' => (string) $item['nama_kategori'], 'style' => 7],
                ['type' => 'n', 'value' => $stokNum, 'style' => 9],
                ['type' => 's', 'value' => ucwords((string) $item['kondisi']), 'style' => 8],
                ['type' => 's', 'value' => $stokNum > 0 ? 'Tersedia' : 'Habis', 'style' => 8],
            ], 20.0);
            $r++;
        }
    }

    $mergesXml = '';
    if (!empty($merges)) {
        $mergesXml = '<mergeCells count="' . count($merges) . '">';
        foreach ($merges as $ref) {
            $mergesXml .= '<mergeCell ref="' . $ref . '"/>';
        }
        $mergesXml .= '</mergeCells>';
    }

    $sheetXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<sheetViews><sheetView workbookViewId="0" showGridLines="1"/></sheetViews>'
        . '<sheetFormatPr defaultRowHeight="18"/>'
        . $colsXml
        . '<sheetData>' . implode('', $rowsXml) . '</sheetData>'
        . $mergesXml
        . '<pageSetup orientation="landscape" paperSize="9" fitToWidth="1" fitToHeight="0"/>'
        . '</worksheet>';

    $stylesXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<numFmts count="1"><numFmt numFmtId="164" formatCode="&quot;Rp &quot;#,##0"/></numFmts>'
        . '<fonts count="5">'
        . '<font><sz val="10"/><color rgb="FF0F172A"/><name val="Calibri"/></font>'
        . '<font><b/><sz val="14"/><color rgb="FF0F172A"/><name val="Calibri"/></font>'
        . '<font><sz val="10"/><color rgb="FF475569"/><name val="Calibri"/></font>'
        . '<font><b/><sz val="10"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
        . '<font><b/><sz val="10"/><color rgb="FF1E1B4B"/><name val="Calibri"/></font>'
        . '</fonts>'
        . '<fills count="5">'
        . '<fill><patternFill patternType="none"/></fill>'
        . '<fill><patternFill patternType="gray125"/></fill>'
        . '<fill><patternFill patternType="solid"><fgColor rgb="FF1E293B"/></patternFill></fill>'
        . '<fill><patternFill patternType="solid"><fgColor rgb="FFE0E7FF"/></patternFill></fill>'
        . '<fill><patternFill patternType="solid"><fgColor rgb="FFF1F5F9"/></patternFill></fill>'
        . '</fills>'
        . '<borders count="3">'
        . '<border><left/><right/><top/><bottom/><diagonal/></border>'
        . '<border><left style="thin"><color rgb="FFCBD5E1"/></left><right style="thin"><color rgb="FFCBD5E1"/></right><top style="thin"><color rgb="FFCBD5E1"/></top><bottom style="thin"><color rgb="FFCBD5E1"/></bottom><diagonal/></border>'
        . '<border><left style="thin"><color rgb="FF334155"/></left><right style="thin"><color rgb="FF334155"/></right><top style="thin"><color rgb="FF334155"/></top><bottom style="thin"><color rgb="FF334155"/></bottom><diagonal/></border>'
        . '</borders>'
        . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
        . '<cellXfs count="13">'
        . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
        . '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1" applyAlignment="1"><alignment vertical="center"/></xf>'
        . '<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1" applyAlignment="1"><alignment vertical="center"/></xf>'
        . '<xf numFmtId="0" fontId="4" fillId="3" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="center"/></xf>'
        . '<xf numFmtId="0" fontId="3" fillId="2" borderId="2" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center" wrapText="1"/></xf>'
        . '<xf numFmtId="0" fontId="3" fillId="2" borderId="2" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>'
        . '<xf numFmtId="0" fontId="3" fillId="2" borderId="2" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center" wrapText="1"/></xf>'
        . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>'
        . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
        . '<xf numFmtId="3" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
        . '<xf numFmtId="164" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
        . '<xf numFmtId="0" fontId="4" fillId="4" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
        . '<xf numFmtId="164" fontId="4" fillId="4" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
        . '</cellXfs>'
        . '</styleSheet>';

    $contentTypesXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
        . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
        . '<Default Extension="xml" ContentType="application/xml"/>'
        . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
        . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
        . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
        . '</Types>';

    $relsXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
        . '</Relationships>';

    $workbookXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
        . '<sheets><sheet name="Laporan Sirkulasi" sheetId="1" r:id="rId1"/></sheets>'
        . '</workbook>';

    $workbookRelsXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
        . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
        . '</Relationships>';

    $tmpFile = tempnam(sys_get_temp_dir(), 'sterida_xlsx_');
    if ($tmpFile === false) {
        throw new RuntimeException('Tidak dapat membuat file sementara untuk ekspor Excel.');
    }

    $zip = new ZipArchive();
    if ($zip->open($tmpFile, ZipArchive::OVERWRITE) !== true) {
        @unlink($tmpFile);
        throw new RuntimeException('Gagal menginisialisasi arsip .xlsx.');
    }

    $zip->addFromString('[Content_Types].xml', $contentTypesXml);
    $zip->addFromString('_rels/.rels', $relsXml);
    $zip->addFromString('xl/workbook.xml', $workbookXml);
    $zip->addFromString('xl/_rels/workbook.xml.rels', $workbookRelsXml);
    $zip->addFromString('xl/styles.xml', $stylesXml);
    $zip->addFromString('xl/worksheets/sheet1.xml', $sheetXml);
    $zip->close();

    $binary = file_get_contents($tmpFile);
    @unlink($tmpFile);

    if (!is_string($binary)) {
        throw new RuntimeException('Gagal membaca hasil file .xlsx.');
    }

    return $binary;
}

/**
 * Mengirimkan respons unduhan file .xlsx laporan sirkulasi.
 *
 * @param array<int, array<string, mixed>> $loans
 * @param array<int, array<string, mixed>> $stock
 * @param array<string, mixed> $meta
 */
function exportLaporanExcel(array $loans, array $stock, array $meta): never
{
    $binary   = buildLaporanXlsxBinary($loans, $stock, $meta);
    $filename = 'laporan-sirkulasi-' . date('Ymd-His') . '.xlsx';

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . strlen($binary));
    header('Cache-Control: private, max-age=0, must-revalidate');
    echo $binary;
    exit;
}
