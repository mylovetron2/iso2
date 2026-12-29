<?php
declare(strict_types=1);

require_once __DIR__ . '/kh_tam_baoduong_nam_tiep.php';

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/** @return array{0:int,1:array<string,string>} dòng tiêu đề và cột theo tên */
function khTamBdXsctbdvlTieuDe(Worksheet $sheet): array
{
    $labels = [
        'ho_may' => '/\AHọ\s*máy/iu', 'ten' => '/\ATên\s*thiết\s*bị/iu', 'so_may' => '/S\/N/iu',
        'qui_1' => '/\AQu[íýiỹ]\s*1\z/iu', 'qui_2' => '/\AQu[íýiỹ]\s*2\z/iu',
        'qui_3' => '/\AQu[íýiỹ]\s*3\z/iu', 'qui_4' => '/\AQu[íýiỹ]\s*4\z/iu',
        'donvi_chinh' => '/Đơn\s*vị.*chính/iu', 'donvi_phu' => '/Đơn\s*vị.*phụ/iu', 'ghi_chu' => '/\AGhi\s*chú/iu',
    ];
    $lastCol = min(Coordinate::columnIndexFromString($sheet->getHighestDataColumn()), 40);
    for ($r = 1; $r <= min($sheet->getHighestDataRow(), 10); $r++) {
        $cot = [];
        for ($i = 1; $i <= $lastCol; $i++) {
            $col = Coordinate::stringFromColumnIndex($i);
            $text = khTamExcelText($sheet, $col . $r);
            foreach ($labels as $key => $pattern) {
                if (!isset($cot[$key]) && preg_match($pattern, $text)) $cot[$key] = $col;
            }
        }
        if (array_diff(array_keys($labels), array_keys($cot), ['ho_may']) === []) {
            return [$r, $cot];
        }
    }
    throw new RuntimeException('Không tìm thấy dòng tiêu đề có Tên thiết bị, Số S/N, Quí 1–4, Đơn vị làm chính/phụ và Ghi chú.');
}

/**
 * Đọc Excel kế hoạch theo quý: ô quý tô xanh = TO, ghi TO/TP thì theo chữ.
 * Chỉ lấy dòng do XSCTBĐVL làm chính; các dòng trùng tên + S/N được gộp quý.
 *
 * @return array{rows:array<int,array>,canh_bao:string[]}
 */
function khTamBdXsctbdvlDocExcel(Spreadsheet $workbook): array
{
    $sheet = $workbook->getActiveSheet();
    [$header, $cot] = khTamBdXsctbdvlTieuDe($sheet);
    if ($sheet->getHighestDataRow() - $header > 5000) throw new RuntimeException('Sheet có quá 5.000 dòng.');

    $limits = ['nhom' => 255, 'ten' => 500, 'so_may' => 255, 'donvi_phu' => 255, 'ghi_chu' => 65535];
    $rows = $warnings = [];
    $merged = 0;
    for ($r = $header + 1; $r <= $sheet->getHighestDataRow(); $r++) {
        $v = ['nhom' => ''];
        foreach ($cot as $key => $col) {
            $v[$key === 'ho_may' ? 'nhom' : $key] = khTamExcelText($sheet, $col . $r);
        }
        if ($v['ten'] === '') {
            if ($v['so_may'] !== '') $warnings[] = "Dòng $r không có tên thiết bị, không nhập.";
            continue;
        }
        if (!$sheet->getRowDimension($r)->getVisible()) {
            $warnings[] = "Dòng $r đang bị ẩn trong Excel, không nhập.";
            continue;
        }
        if (khTamBdDoi($v['donvi_chinh']) !== 'XSCTBĐVL') {
            $warnings[] = "Dòng $r không do XSCTBĐVL làm chính, không nhập.";
            continue;
        }
        $v['donvi_chinh'] = 'XSCTBĐVL';
        foreach ($limits as $field => $max) {
            if (strlen($v[$field]) > $max) throw new RuntimeException("Dòng $r: cột $field dài quá $max byte.");
        }
        for ($q = 1; $q <= 4; $q++) {
            $mark = mb_strtoupper($v["qui_$q"], 'UTF-8');
            if ($mark !== 'TO' && $mark !== 'TP') {
                $color = khTamExcelMauTo($sheet, $cot["qui_$q"] . $r);
                [$red, $green, $blue] = $color === '' ? [0, 0, 0] : array_map('hexdec', str_split($color, 2));
                $mark = $green > $red && $green > $blue ? 'TO' : '';
            }
            $v["qui_$q"] = $mark;
        }

        $key = khTamBdThietBiKey($v['ten'], $v['so_may']);
        if (!isset($rows[$key])) {
            $rows[$key] = $v;
            continue;
        }
        $merged++;
        for ($q = 1; $q <= 4; $q++) {
            if ($v["qui_$q"] === 'TP' || $rows[$key]["qui_$q"] === '') $rows[$key]["qui_$q"] = $v["qui_$q"];
        }
        foreach (['nhom', 'donvi_phu', 'ghi_chu'] as $field) {
            if ($rows[$key][$field] === '') $rows[$key][$field] = $v[$field];
        }
    }
    if (!$rows) throw new RuntimeException('Không có thiết bị nào do XSCTBĐVL làm chính trong file.');
    if ($merged > 0) $warnings[] = "Đã gộp quý của $merged dòng trùng tên + S/N.";
    return ['rows' => array_values($rows), 'canh_bao' => $warnings];
}

/** Khóa tên + S/N của các thiết bị XSCTBĐVL đang có (chưa nạp lần nào thì là danh sách chép từ ảnh). */
function khTamBdXsctbdvlDaCo(PDO $db, int $nam): array
{
    $file = khTamBdBanMoiNhat($db, $nam, 'XSCTBĐVL');
    if ($file) {
        $stmt = $db->prepare('SELECT ten_thietbi AS ten, so_may FROM kh_tam_baoduong WHERE file_id = ?');
        $stmt->execute([$file['id']]);
        $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } else {
        $items = khTamBdXsctbdvlRows();
    }
    return array_fill_keys(array_map(static fn(array $r): string => khTamBdThietBiKey($r['ten'], $r['so_may']), $items), true);
}

/**
 * Thêm vào bản XSCTBĐVL mới nhất các thiết bị chưa có; giữ nguyên dòng đang có.
 * Chưa có bản nào thì tạo bản đầu từ danh sách chép từ ảnh rồi mới thêm.
 *
 * @return int số thiết bị đã thêm
 */
function khTamBdXsctbdvlGop(PDO $db, int $nam, array $rows, string $nguoi): int
{
    $db->beginTransaction();
    try {
        if (!khTamBdBanMoiNhat($db, $nam, 'XSCTBĐVL')) {
            khTamBdLuu($db, $nam, 'XSCTBĐVL', khTamBdXsctbdvlRows(), $nguoi, 'XSCTBĐVL_BDDK_2027_3_anh.png');
        }
        $fileId = (int)khTamBdBanMoiNhat($db, $nam, 'XSCTBĐVL')['id'];
        $existing = khTamBdXsctbdvlDaCo($db, $nam);
        $stmt = $db->prepare('SELECT dong_excel, stt FROM kh_tam_baoduong WHERE file_id = ?');
        $stmt->execute([$fileId]);
        $line = $stt = 0;
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $item) {
            $line = max($line, (int)$item['dong_excel']);
            $stt = max($stt, (int)$item['stt']);
        }

        $added = 0;
        $insert = null;
        foreach ($rows as $row) {
            if (isset($existing[khTamBdThietBiKey($row['ten'], $row['so_may'])])) continue;
            $values = [
                'file_id' => $fileId, 'dong_excel' => ++$line, 'stt' => (string)++$stt, 'nhom' => $row['nhom'],
                'ten_thietbi' => $row['ten'], 'so_may' => $row['so_may'], 'nam_sx' => '',
                'donvi_chinh' => $row['donvi_chinh'], 'donvi_phu' => $row['donvi_phu'], 'ghi_chu' => $row['ghi_chu'],
            ];
            for ($q = 1; $q <= 4; $q++) {
                $values["qui_$q"] = $row["qui_$q"];
            }
            for ($month = 1; $month <= 12; $month++) {
                $values["thang_$month"] = $row['qui_' . intdiv($month + 2, 3)] !== '' ? 1 : 0;
            }
            $insert ??= $db->prepare('INSERT INTO kh_tam_baoduong (' . implode(', ', array_keys($values)) . ') VALUES ('
                . implode(', ', array_fill(0, count($values), '?')) . ')');
            $insert->execute(array_values($values));
            $added++;
        }
        $db->commit();
        return $added;
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
}

/** Danh sách 2027 được chép từ ba ảnh kế hoạch tháng của XSCTBĐVL. */
function khTamBdXsctbdvlRows(): array
{
    $source = [
        ['Biến áp nguồn cấp cho máy RSCT Halliburton', '02', 'Vũ Xuân Diệu', [1, 2, 3]],
        ['Biến áp nguồn cấp cho máy Halliburton hệ DITS', '01', 'Vũ Xuân Diệu', [1, 2, 3]],
        ['D4MP-C', '02', 'Vũ Xuân Diệu', [1, 2, 3]],
        ['D4MP-C', '01', 'Vũ Xuân Diệu', [1, 2, 3]],
        ['Laptest-máy tính và phần mềm Insite Toshiba', '02', 'Vũ Xuân Diệu', [1, 2, 3]],
        ['Máy đo điện trở suất dung dịch Faan 930', '10099930', 'Trần Quốc Huy', [1, 2, 3]],
        ['Máy nạp từ cho CCL PMPA-0F018', '3.2559', 'Vũ Anh Đức', [1, 2, 3]],
        ['Phần mềm Warrior 7.03', '', 'Vũ Xuân Diệu', [1, 2, 3]],
        ['Bảng STIP - Nguồn 220VAC', '01', 'Vũ Xuân Diệu', [1, 2, 3]],
        ['Nguồn KIKUSUI PCR-500L', 'BM005854', 'Trương Ngọc Sang', [1, 2, 3]],
        ['Nguồn KIKUSUI PCR-500L', 'AG002747', 'Trương Ngọc Sang', [1, 2, 3]],
        ['Nguồn KIKUSUI PCR-500L', 'CJ001668', 'Trương Ngọc Sang', [1, 2, 3]],
        ['Nguồn KIKUSUI PCR-500L', 'CJ001667', 'Trương Ngọc Sang', [1, 2, 3]],
        ['Nguồn KIKUSUI PCR-500L', 'FE002653', 'Trương Ngọc Sang', [1, 2, 3]],
        ['Nguồn GW INSTEK ASR-2050 R', 'GEY 200521', 'Vũ Xuân Diệu', [1, 2, 3]],
        ['Nguồn GW INSTEK ASR-2100 R', 'GEY170610', 'Vũ Xuân Diệu', [1, 2, 3]],
        ['Nguồn GW INSTEK GPR-30H10D', 'GEW871029', 'Vũ Xuân Diệu', [1, 2, 3]],
        ['INVERTER ARES 10kVA', '8080020', 'Vũ Xuân Diệu', [1, 2, 3]],
        ['INVERTER ARES 3kVA', '001', 'Vũ Xuân Diệu', [1, 2, 3]],
        ['Trạm đo KasKad, dùng để sửa chữa máy giếng KasKad', '03712', 'Vũ Anh Đức', [2, 3, 4]],
        ['Trạm đoMemory, dùng để sửa chữa máy giếng Memory', '03110', 'Vũ Anh Đức', [2, 3, 4]],
        ['Bộ chuẩn máy đo điện trở suất giếng khoan BK', '189.057', 'Vũ Anh Đức', [5, 6, 7]],
        ['Buồng chuẩn cho máy đo EMR', '', 'Trương Ngọc Sang', [5, 6, 7]],
        ['Bộ đĩa cân chuẩn máy cho thử vỉa - DHI', '', 'Trương Ngọc Sang', [5, 6, 7]],
        ['Nguồn Kikusui PCR-SGOMA', 'FU004609', 'Vũ Xuân Diệu', [1, 2, 3]],
        ['Lò nung nhiệt máy giếng', '158506', 'Vũ Xuân Diệu', [4, 5, 6]],
        ['Lò nung nhiệt máy giếng', '158507', 'Vũ Xuân Diệu', [4, 5, 6]],
        ['Lò nung nhiệt máy giếng', '158505', 'Trương Ngọc Sang', [4, 5, 6]],
        ['Lò chuẩn áp suất nhiệt độ', '001', 'Vũ Xuân Diệu', [1, 2, 3]],
    ];

    $rows = [];
    foreach ($source as $index => [$name, $serial, $manager, $months]) {
        $row = [
            'dong_excel' => $index + 1,
            'nhom' => '',
            'stt' => (string)($index + 1),
            'ten' => $name,
            'so_may' => $serial,
            'nam_sx' => '',
            'donvi_chinh' => '',
            'donvi_phu' => '',
            'ghi_chu' => 'Người/Đơn vị quản lý thiết bị: ' . $manager,
            'mau_qui_1' => '',
            'mau_qui_2' => '',
            'mau_qui_3' => '',
            'mau_qui_4' => '',
        ];
        for ($month = 1; $month <= 12; $month++) {
            $row['thang_' . $month] = in_array($month, $months, true) ? 1 : 0;
        }
        for ($quarter = 1; $quarter <= 4; $quarter++) {
            $firstMonth = ($quarter - 1) * 3 + 1;
            $row['qui_' . $quarter] = array_intersect($months, range($firstMonth, $firstMonth + 2)) !== [] ? 'TO' : '';
        }
        $rows[] = $row;
    }
    return $rows;
}
