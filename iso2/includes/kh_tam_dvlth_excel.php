<?php
declare(strict_types=1);

/**
 * Đọc mẫu Excel "Chuẩn chỉnh-Kiểm định" của Đội ĐVLTH: STT, Tên thiết bị, Đổi tên mới OH, Số S/N,
 * (Năm SX, Nước/Hãng, Thực hiện), tháng 1-12 đánh dấu bằng tô màu, Ghi chú.
 */

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

function khTamExcelText(Worksheet $sheet, string $address): string
{
    $cell = $sheet->getCell($address);
    $value = $cell->getValue();
    if ($value instanceof RichText) {
        $value = $value->getPlainText();
    } elseif (!is_string($value) || $cell->getDataType() === DataType::TYPE_FORMULA) {
        // Chuỗi giữ nguyên như trong ô (vd STT "1.1", S/N "006"), không áp định dạng số/ngày.
        $value = (string)$cell->getFormattedValue();
    }
    $value = preg_replace(['/\r\n?/', '/[^\S\n]+/u', '/ ?\n ?/'], ["\n", ' ', "\n"], $value);
    if ($value === null) {
        throw new RuntimeException("Ô $address không phải UTF-8 hợp lệ.");
    }
    return trim($value);
}

/** Màu tô của ô dạng RRGGBB, rỗng nếu không tô hoặc tô trắng. */
function khTamExcelMauTo(Worksheet $sheet, string $address): string
{
    $fill = $sheet->getParent()->getCellXfByIndex($sheet->getCell($address)->getXfIndex())->getFill();
    $rgb = $fill->getFillType() === 'none' ? '' : strtoupper((string)$fill->getStartColor()->getRGB());
    return $rgb === 'FFFFFF' ? '' : $rgb;
}

/** @return array{sheet:Worksheet,header:int,cot:array<string,string>,thang:array<int,string>,nam:?int}|null */
function khTamExcelTieuDe(Worksheet $sheet): ?array
{
    $lastCol = min(Coordinate::columnIndexFromString($sheet->getHighestDataColumn()), 40);
    for ($row = 1; $row <= min($sheet->getHighestDataRow(), 60); $row++) {
        if (mb_strtoupper(khTamExcelText($sheet, "A$row"), 'UTF-8') !== 'STT') {
            continue;
        }
        $cot = $thang = [];
        $nam = null;
        $labels = ['ten' => 'Tên thiết bị', 'ten_moi' => 'Đổi tên', 'so_may' => 'S/N', 'nam_sx' => 'Năm SX',
            'hang' => 'Hãng', 'noi' => 'Thực hiện', 'ghi_chu' => 'Ghi chú'];
        for ($i = 2; $i <= $lastCol; $i++) {
            $col = Coordinate::stringFromColumnIndex($i);
            $text = str_replace("\n", ' ', khTamExcelText($sheet, $col . $row));
            foreach ($labels as $field => $label) {
                if (!isset($cot[$field]) && mb_stripos($text, $label, 0, 'UTF-8') !== false) {
                    $cot[$field] = $col;
                }
            }
            if (preg_match('/Tháng.*?(20\d\d)/iu', $text, $match)) {
                $nam = (int)$match[1];
            }
            $so = khTamExcelText($sheet, $col . ($row + 1));
            if (preg_match('/\A(1[0-2]|[1-9])\z/', $so)) {
                $thang[(int)$so] = $col;
            }
        }
        if (isset($cot['ten'], $cot['so_may']) && count($thang) === 12) {
            return ['sheet' => $sheet, 'header' => $row, 'cot' => $cot, 'thang' => $thang, 'nam' => $nam];
        }
    }
    return null;
}

/**
 * @return array{sheet:string,nam:?int,rows:array<int,array>,canh_bao:string[]}
 */
function khTamDocExcelDvlth(Spreadsheet $workbook): array
{
    // Sheet bảo dưỡng dùng cột Quí nên không khớp điều kiện đủ 12 tháng.
    $found = [];
    foreach ($workbook->getAllSheets() as $candidate) {
        if ($candidate->getSheetState() === Worksheet::SHEETSTATE_VISIBLE && ($info = khTamExcelTieuDe($candidate))) {
            $found[] = $info;
        }
    }
    if ($found === []) {
        throw new RuntimeException('Không tìm thấy sheet có các cột STT, Tên thiết bị, Số S/N và tháng 1–12.');
    }
    ['sheet' => $sheet, 'header' => $header, 'cot' => $cot, 'thang' => $thang, 'nam' => $nam] = $found[0];
    $canhBao = [];
    if (count($found) > 1) {
        $canhBao[] = 'File có nhiều sheet đúng mẫu, chỉ đọc sheet "' . $sheet->getTitle() . '".';
    }

    $merges = array_map([Coordinate::class, 'rangeBoundaries'], array_values($sheet->getMergeCells()));
    $lastRow = $sheet->getHighestDataRow();
    if ($lastRow - $header > 5000) {
        throw new RuntimeException('Sheet có quá 5.000 dòng.');
    }
    $limits = ['stt' => 20, 'ten' => 500, 'ten_moi' => 500, 'so_may' => 255, 'nam_sx' => 32,
        'hang' => 255, 'noi' => 255, 'ghi_chu' => 2000, 'ghi_chu_thang' => 255, 'nhom' => 255];
    $rows = [];
    $nhom1 = $nhom2 = '';
    for ($r = $header + 2; $r <= $lastRow; $r++) {
        foreach (['A', 'B', 'E', 'F'] as $col) {
            if (preg_match('/\A(Chú thích|Người lập)/iu', khTamExcelText($sheet, $col . $r))) {
                break 2;
            }
        }
        $v = ['stt' => khTamExcelText($sheet, "A$r")];
        foreach (['ten', 'ten_moi', 'so_may', 'nam_sx', 'hang', 'noi', 'ghi_chu'] as $field) {
            $v[$field] = isset($cot[$field]) ? khTamExcelText($sheet, $cot[$field] . $r) : '';
        }
        if ($v['stt'] === '' && $v['ten'] === '' && $v['so_may'] === '') {
            continue;
        }
        if (!$sheet->getRowDimension($r)->getVisible()) {
            $canhBao[] = "Dòng $r đang bị ẩn trong Excel, không nhập.";
            continue;
        }
        $coStt = preg_match('/\A\d+([.\-]\d+)*\.?\z/', $v['stt']) === 1;
        if (!$coStt && $v['stt'] !== '' && $v['ten'] === '' && $v['so_may'] === '') {
            if (preg_match('/\A[IVX]+\s*\./', $v['stt'])) {
                $nhom1 = $v['stt'];
                $nhom2 = '';
            } else {
                $nhom2 = $v['stt'];
            }
            $mau = [];
            foreach ($thang as $m => $col) {
                $rgb = khTamExcelMauTo($sheet, $col . $r);
                // Tiêu đề nhóm thường tô xám; chỉ cảnh báo màu khác.
                if ($rgb !== '' && !(substr($rgb, 0, 2) === substr($rgb, 2, 2) && substr($rgb, 2, 2) === substr($rgb, 4, 2))) {
                    $mau[] = $m;
                }
            }
            if ($mau) {
                sort($mau);
                $canhBao[] = "Dòng $r là tiêu đề nhóm nhưng có tô tháng " . implode(', ', $mau) . ', phần tô này không được nhập.';
            }
            continue;
        }
        if ($v['ten'] === '' || (!$coStt && $v['so_may'] === '')) {
            $canhBao[] = "Dòng $r không đủ thông tin thiết bị, không nhập.";
            continue;
        }
        if (!$coStt) {
            $canhBao[] = "Dòng $r không có STT hợp lệ (\"{$v['stt']}\"), vẫn nhập: " . str_replace("\n", ' ', $v['ten']);
        }

        $months = $covered = $notes = [];
        ksort($thang);
        foreach ($thang as $m => $col) {
            if (isset($covered[$m])) {
                continue;
            }
            $text = khTamExcelText($sheet, $col . $r);
            if ($text !== '' && !preg_match('/\A[xv✓]\z/iu', $text)) {
                $notes[] = $text;
                $index = Coordinate::columnIndexFromString($col);
                foreach ($merges as [[$c1, $r1], [$c2, $r2]]) {
                    if ($r >= $r1 && $r <= $r2 && $index >= $c1 && $index <= $c2) {
                        foreach ($thang as $other => $otherCol) {
                            $i = Coordinate::columnIndexFromString($otherCol);
                            if ($i >= $c1 && $i <= $c2) {
                                $covered[$other] = true;
                            }
                        }
                    }
                }
            } elseif ($text !== '' || khTamExcelMauTo($sheet, $col . $r) !== '') {
                $months[] = $m;
            }
        }

        $row = ['nhom' => trim("$nhom1\n$nhom2"), 'stt' => $v['stt'], 'ten' => $v['ten'], 'ky_hieu' => '',
            'so_may' => $v['so_may'], 'hang' => $v['hang'], 'noi' => $v['noi'], 'months' => $months,
            'ten_moi' => $v['ten_moi'], 'nam_sx' => $v['nam_sx'], 'ghi_chu' => $v['ghi_chu'],
            'ghi_chu_thang' => implode('; ', $notes)];
        foreach ($limits as $field => $max) {
            // Độ dài tính theo byte vì bảng và kết nối dùng latin1.
            if (strlen($row[$field]) > $max) {
                throw new RuntimeException("Dòng $r: cột $field dài quá $max byte.");
            }
        }
        $rows[] = $row;
    }
    if ($rows === []) {
        throw new RuntimeException('Sheet "' . $sheet->getTitle() . '" không có dòng thiết bị.');
    }
    return ['sheet' => $sheet->getTitle(), 'nam' => $nam, 'rows' => $rows, 'canh_bao' => $canhBao];
}

function khTamTaiExcelDvlth(string $path, string $extension): array
{
    $reader = IOFactory::createReader($extension === 'xls' ? 'Xls' : 'Xlsx');
    if (!$reader->canRead($path)) {
        throw new RuntimeException('File không đúng định dạng Excel.');
    }
    $workbook = $reader->load($path);
    try {
        return khTamDocExcelDvlth($workbook);
    } finally {
        $workbook->disconnectWorksheets();
    }
}
