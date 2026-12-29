<?php
declare(strict_types=1);

// Đọc/lưu Excel kế hoạch bảo dưỡng ĐVLTH, KTKT và PVT vào bảng tạm (cùng bộ cột).
require_once __DIR__ . '/kh_tam_dvlth_excel.php';

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/** @return array{sheet:Worksheet,header:int,cot:array<string,string>,nam:?int}|null */
function khTamBdTieuDe(Worksheet $sheet): ?array
{
    $lastCol = min(Coordinate::columnIndexFromString($sheet->getHighestDataColumn()), 40);
    for ($row = 1; $row <= min($sheet->getHighestDataRow(), 60); $row++) {
        if (mb_strtoupper(khTamExcelText($sheet, "A$row"), 'UTF-8') !== 'STT') {
            continue;
        }
        $cot = ['stt' => 'A'];
        $nam = null;
        for ($i = 2; $i <= $lastCol; $i++) {
            $col = Coordinate::stringFromColumnIndex($i);
            $top = str_replace("\n", ' ', khTamExcelText($sheet, $col . $row));
            $bottom = str_replace("\n", ' ', khTamExcelText($sheet, $col . ($row + 1)));
            foreach (['ten' => 'Tên thiết bị', 'so_may' => 'S/N', 'nam_sx' => 'Năm SX', 'ghi_chu' => 'Ghi chú'] as $key => $label) {
                if (!isset($cot[$key]) && mb_stripos($top, $label, 0, 'UTF-8') !== false) {
                    $cot[$key] = $col;
                }
            }
            if (preg_match('/\AChính\z/iu', $bottom)) $cot['donvi_chinh'] = $col;
            if (preg_match('/\APhụ\s*trợ\z/iu', $bottom)) $cot['donvi_phu'] = $col;
            if (preg_match('/\AQu[íýiỹ]\s*([1-4])\z/iu', $bottom, $m)) $cot['qui_' . $m[1]] = $col;
            if (preg_match('/Năm\s*(20\d{2})/iu', $top, $m)) $nam = (int)$m[1];
        }
        if (count(array_intersect(['stt', 'ten', 'so_may', 'nam_sx', 'donvi_chinh', 'donvi_phu',
                'qui_1', 'qui_2', 'qui_3', 'qui_4', 'ghi_chu'], array_keys($cot))) === 11) {
            return ['sheet' => $sheet, 'header' => $row, 'cot' => $cot, 'nam' => $nam];
        }
    }
    return null;
}

/** @return array{sheet:string,nam:?int,rows:array<int,array>,canh_bao:string[]} */
function khTamBdDocExcel(Spreadsheet $workbook): array
{
    $found = [];
    foreach ($workbook->getAllSheets() as $candidate) {
        if ($candidate->getSheetState() === Worksheet::SHEETSTATE_VISIBLE && ($info = khTamBdTieuDe($candidate))) {
            $found[] = $info;
        }
    }
    if (!$found) {
        throw new RuntimeException('Không tìm thấy sheet bảo dưỡng có đủ cột thiết bị, thực hiện, quý 1–4 và ghi chú.');
    }
    ['sheet' => $sheet, 'header' => $header, 'cot' => $cot, 'nam' => $nam] = $found[0];
    $warnings = [];
    if (count($found) > 1) $warnings[] = 'Có nhiều sheet đúng mẫu, chỉ đọc sheet "' . $sheet->getTitle() . '".';
    if ($nam === null) $warnings[] = 'Không tìm thấy năm trên tiêu đề Excel; hãy kiểm tra năm đã chọn.';
    if ($sheet->getHighestDataRow() - $header > 5000) throw new RuntimeException('Sheet có quá 5.000 dòng.');

    $noteMerges = $quarterMerges = [];
    $noteCol = Coordinate::columnIndexFromString($cot['ghi_chu']);
    $quarterCols = array_map(static fn(int $q): int => Coordinate::columnIndexFromString($cot["qui_$q"]), range(1, 4));
    foreach ($sheet->getMergeCells() as $range) {
        [[$c1, $r1], [$c2, $r2]] = Coordinate::rangeBoundaries($range);
        if (array_filter($quarterCols, static fn(int $c): bool => $c >= $c1 && $c <= $c2)) {
            // Chỉ báo lỗi khi vùng gộp chạm dòng thiết bị; dòng nhóm và phần chữ ký được phép gộp.
            $quarterMerges[$range] = [$r1, $r2];
        }
        if ($c1 === $noteCol && $c2 === $noteCol && $r2 > $r1) {
            $noteMerges[] = [$r1, $r2];
        }
    }

    $limits = ['nhom' => 255, 'stt' => 20, 'ten' => 500, 'so_may' => 255, 'nam_sx' => 32,
        'donvi_chinh' => 255, 'donvi_phu' => 255, 'qui_1' => 50, 'qui_2' => 50, 'qui_3' => 50, 'qui_4' => 50,
        'ghi_chu' => 65535];
    $rows = [];
    $nhom1 = $nhom2 = '';
    $mergedNotesUsed = [];
    for ($r = $header + 2; $r <= $sheet->getHighestDataRow(); $r++) {
        $v = [];
        foreach ($cot as $key => $col) $v[$key] = khTamExcelText($sheet, $col . $r);
        foreach (['stt', 'ten', 'donvi_chinh', 'qui_4'] as $field) {
            if (preg_match('/\A(?:Ch(?:u|ú)\p{M}*\s*th(?:i|í)\p{M}*ch|Người\s+lập|VISA)\b/iu', $v[$field])) break 2;
        }
        if ($v['stt'] === '' && $v['ten'] === '' && $v['so_may'] === '') continue;
        if ($v['stt'] === '' && $v['ten'] !== ''
            && ($v['so_may'] . $v['nam_sx'] . $v['donvi_chinh'] . $v['donvi_phu']
                . $v['qui_1'] . $v['qui_2'] . $v['qui_3'] . $v['qui_4'] . $v['ghi_chu']) === '') {
            $nhom1 = $v['ten'];
            $nhom2 = '';
            continue;
        }
        if (!$sheet->getRowDimension($r)->getVisible()) {
            $warnings[] = "Dòng $r đang bị ẩn trong Excel, không nhập.";
            continue;
        }
        $coStt = preg_match('/\A\d+(?:[.\-]\d+)*\.?\z/', $v['stt']) === 1;
        // Mẫu KTKT: số La Mã ở cột STT, tên nhóm ở cột Tên thiết bị.
        if ($v['ten'] !== '' && preg_match('/\A[IVXL]+\.?\z/', $v['stt'])
            && $v['so_may'] . $v['nam_sx'] . $v['donvi_chinh'] . $v['donvi_phu'] . $v['qui_1'] . $v['qui_2'] . $v['qui_3'] . $v['qui_4'] === '') {
            $nhom1 = rtrim($v['stt'], '.') . '. ' . $v['ten'];
            $nhom2 = '';
            continue;
        }
        if (!$coStt && $v['stt'] !== '' && $v['ten'] === '' && $v['so_may'] === '') {
            if (preg_match('/\A[IVX]+\s*\./u', $v['stt'])) {
                $nhom1 = $v['stt'];
                $nhom2 = '';
            } else {
                $nhom2 = $v['stt'];
            }
            continue;
        }
        if ($v['ten'] === '' || (!$coStt && $v['so_may'] === '')) {
            $warnings[] = "Dòng $r không đủ thông tin thiết bị, không nhập.";
            continue;
        }
        if (!$coStt) $warnings[] = "Dòng $r không có STT hợp lệ, vẫn nhập.";
        foreach ($quarterMerges as $range => [$first, $last]) {
            if ($r >= $first && $r <= $last) {
                throw new RuntimeException("Ô quý gộp tại $range, không thể xác định chính xác dữ liệu từng quý.");
            }
        }
        foreach ($noteMerges as [$first, $last]) {
            if ($r >= $first && $r <= $last) {
                $v['ghi_chu'] = khTamExcelText($sheet, $cot['ghi_chu'] . $first);
                $mergedNotesUsed["$first:$last"] = true;
                break;
            }
        }
        $v['dong_excel'] = $r;
        $v['nhom'] = trim("$nhom1\n$nhom2");
        for ($q = 1; $q <= 4; $q++) {
            $v["mau_qui_$q"] = khTamExcelMauTo($sheet, $cot["qui_$q"] . $r);
        }
        foreach ($limits as $field => $max) {
            if (strlen($v[$field]) > $max) throw new RuntimeException("Dòng $r: cột $field dài quá $max byte.");
        }
        $rows[] = $v;
    }
    foreach (array_keys($mergedNotesUsed) as $range) {
        $warnings[] = "Ghi chú gộp dòng $range được sao chép vào từng thiết bị trong vùng.";
    }
    if (!$rows) throw new RuntimeException('Sheet "' . $sheet->getTitle() . '" không có dòng thiết bị.');
    return ['sheet' => $sheet->getTitle(), 'nam' => $nam, 'rows' => $rows, 'canh_bao' => $warnings];
}

function khTamBdTaiExcel(string $path, string $extension): array
{
    $reader = IOFactory::createReader($extension === 'xls' ? 'Xls' : 'Xlsx');
    if (!$reader->canRead($path)) throw new RuntimeException('File không đúng định dạng Excel.');
    $workbook = $reader->load($path);
    try {
        return khTamBdDocExcel($workbook);
    } finally {
        $workbook->disconnectWorksheets();
    }
}

function khTamBdBanMoiNhat(PDO $db, int $nam, string $donVi): array|false
{
    $stmt = $db->prepare("SELECT id, phien_ban, trang_thai FROM kh_tam_file
        WHERE loai = 'BDDK' AND nam = ? AND don_vi = ? AND trang_thai <> 'huy'
        ORDER BY phien_ban DESC LIMIT 1");
    $stmt->execute([$nam, $donVi]);
    return $stmt->fetch(PDO::FETCH_ASSOC);
}

function khTamBdDocBanLuu(PDO $db, int $fileId): array
{
    $stmt = $db->prepare('SELECT dong_excel, nhom, stt, ten_thietbi AS ten, so_may, nam_sx, donvi_chinh, donvi_phu,
        qui_1, qui_2, qui_3, qui_4, mau_qui_1, mau_qui_2, mau_qui_3, mau_qui_4, ghi_chu
        FROM kh_tam_baoduong WHERE file_id = ? ORDER BY dong_excel, id');
    $stmt->execute([$fileId]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/** Mỗi lần nhập tạo bản mới; không xóa dữ liệu hay liên kết của các bản cũ. */
function khTamBdLuu(PDO $db, int $nam, string $donVi, array $rows, string $nguoi, string $tenFile): int
{
    if (!$rows) throw new RuntimeException('Không có dữ liệu để lưu.');
    $monthColumns = [];
    if (array_key_exists('thang_1', $rows[0])) {
        $monthColumns = array_map(static fn(int $month): string => 'thang_' . $month, range(1, 12));
        foreach ($rows as $index => $row) {
            foreach ($monthColumns as $column) {
                if (!isset($row[$column]) || !in_array((int)$row[$column], [0, 1], true)) {
                    throw new InvalidArgumentException('Tháng kế hoạch không hợp lệ tại dòng ' . ($index + 1) . '.');
                }
            }
        }
    }
    $ownsTransaction = !$db->inTransaction();
    if ($ownsTransaction) $db->beginTransaction();
    try {
        $stmt = $db->prepare("SELECT COALESCE(MAX(phien_ban), 0) + 1 FROM kh_tam_file
            WHERE loai = 'BDDK' AND nam = ? AND don_vi = ?");
        $stmt->execute([$nam, $donVi]);
        $version = (int)$stmt->fetchColumn();
        $db->prepare("INSERT INTO kh_tam_file (loai, nam, don_vi, phien_ban, ten_file, nguoi_nhap)
            VALUES ('BDDK', ?, ?, ?, ?, ?)")
            ->execute([$nam, $donVi, $version, mb_strcut($tenFile, 0, 255, 'UTF-8'), mb_strcut($nguoi, 0, 100, 'UTF-8')]);
        $id = (int)$db->lastInsertId();
        $columns = ['file_id', 'dong_excel', 'nhom', 'stt', 'ten_thietbi', 'so_may', 'nam_sx', 'donvi_chinh',
            'donvi_phu', 'qui_1', 'qui_2', 'qui_3', 'qui_4', 'mau_qui_1', 'mau_qui_2', 'mau_qui_3', 'mau_qui_4'];
        $columns = array_merge($columns, $monthColumns, ['ghi_chu']);
        $insert = $db->prepare('INSERT INTO kh_tam_baoduong (' . implode(', ', $columns) . ') VALUES ('
            . implode(', ', array_fill(0, count($columns), '?')) . ')');
        foreach ($rows as $row) {
            $values = [$id, $row['dong_excel'], $row['nhom'], $row['stt'], $row['ten'], $row['so_may'],
                $row['nam_sx'], $row['donvi_chinh'], $row['donvi_phu'], $row['qui_1'], $row['qui_2'],
                $row['qui_3'], $row['qui_4'], $row['mau_qui_1'], $row['mau_qui_2'], $row['mau_qui_3'],
                $row['mau_qui_4']];
            foreach ($monthColumns as $column) {
                $values[] = (int)$row[$column];
            }
            $values[] = $row['ghi_chu'];
            $insert->execute($values);
        }
        if ($ownsTransaction) $db->commit();
        return $version;
    } catch (Throwable $e) {
        if ($ownsTransaction && $db->inTransaction()) $db->rollBack();
        throw $e;
    }
}
