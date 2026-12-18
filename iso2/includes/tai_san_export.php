<?php
declare(strict_types=1);

use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;

/**
 * Xuất danh sách tài sản ra Excel theo mẫu nhập liệu 36 cột.
 * Mỗi cột: [tiêu đề, kiểu (text|num|date), hàm lấy giá trị từ [dòng tài sản, dòng khấu hao mới nhất]].
 *
 * @return array<int, array{0:string, 1:string, 2:callable}>
 */
function taiSanExportColumns(): array
{
    $asset = static fn(string $field): callable => static fn(array $a, array $k) => $a[$field] ?? null;
    $code = static fn(string $field): callable => static fn(array $a, array $k) => $a[$field . '__code'] ?? null;
    $depreciation = static fn(string $field): callable => static fn(array $a, array $k) => $k[$field] ?? null;
    $yesNo = static fn(string $field): callable => static fn(array $a, array $k) => ($a[$field] ?? null) === null ? null : ((int)$a[$field] === 1 ? 'CÓ' : 'KHÔNG');
    $unit = [
        'NGAY' => 'Ngày', 'THANG' => 'Tháng', 'NAM' => 'Năm',
    ];
    $unitLabel = static fn(array $row, string $field): ?string => ($row[$field] ?? null) === null ? null : ($unit[$row[$field]] ?? $row[$field]);

    return [
        ["Mã đơn vị quản lý (*)", 'text', $code('don_vi_quan_ly_id')],
        ["Mã người quản lý (*)", 'text', $asset('nguoi_quan_ly')],
        ["Mã loại tài sản (*)\nLấy ở sheet 4", 'text', $code('loai_ts_id')],
        ["Mã tài sản (*)", 'text', $asset('ma_tai_san')],
        ["Tên tài sản (*)", 'text', $asset('ten_tai_san')],
        ["Ngày mua (*)", 'date', $asset('ngay_mua')],
        ["Số lượng (*)", 'num', $asset('so_luong')],
        ["Đơn vị tính", 'text', $asset('don_vi_tinh')],
        ["Đơn giá", 'num', $asset('don_gia')],
        ["Thành tiền", 'num', $asset('thanh_tien')],
        ["Mã vị trí tài sản (*)\n(lấy ở sheet số 2)", 'text', $code('vi_tri_id')],
        ["Là tài sản cố định\n(điền CÓ hoặc KHÔNG)", 'text', $yesNo('la_tscd')],
        ["Có đồng bộ sang Amis kế toán\n(điền CÓ hoặc KHÔNG)", 'text', $yesNo('dong_bo_amis')],
        ["Số serial", 'text', $asset('so_serial')],
        ["Quy cách tài sản", 'text', $asset('quy_cach')],
        ["Nguồn gốc", 'text', $asset('nguon_goc')],
        ["Mã nhà cung cấp", 'text', $code('ncc_id')],
        ["Số hợp đồng", 'text', $asset('so_hop_dong')],
        ["Ghi chú", 'text', $asset('ghi_chu')],
        ["Thời gian bảo hành", 'num', $asset('thoi_gian_bao_hanh')],
        ["Đơn vị tính thời gian bảo hành", 'text', static fn(array $a, array $k) => $unitLabel($a, 'dvt_thoi_gian_bao_hanh')],
        ["Hạn bảo hành", 'date', $asset('han_bao_hanh')],
        ["Điều kiện bảo hành", 'text', $asset('dieu_kien_bao_hanh')],
        ["Đối tượng sử dụng\n(điền PHÒNG BAN hoặc NHÂN VIÊN)", 'text', static function (array $a, array $k): ?string {
            return ['PHONG_BAN' => 'PHÒNG BAN', 'NHAN_VIEN' => 'NHÂN VIÊN'][$a['doi_tuong_su_dung'] ?? ''] ?? null;
        }],
        ["Mã nhân viên\n(nếu đối tượng sử dụng là nhân viên thì điền mã nhân viên)", 'text', $asset('nhan_vien')],
        ["Mã phòng ban\n(nếu đối tượng sử dụng là phòng ban thì điền mã phòng ban)", 'text', $code('phong_ban_id')],
        ["Mã người đại diện", 'text', $asset('nguoi_dai_dien')],
        ["Ngày cấp phát", 'date', $asset('ngay_cap_phat')],
        ["Số biên bản (*)", 'text', $asset('so_bien_ban')],
        ["Giá trị tính khấu hao/phân bổ", 'num', $depreciation('gia_tri_tinh_khau_hao')],
        ["Thời gian khấu hao/phân bổ", 'num', $depreciation('thoi_gian_khau_hao')],
        ["Đơn vị tính thời gian khấu hao/phân bổ", 'text', static fn(array $a, array $k) => $unitLabel($k, 'dvt_thoi_gian_khau_hao')],
        ["Ngày bắt đầu khấu hao/phân bổ", 'date', $depreciation('ngay_bat_dau_khau_hao')],
        ["Thời gian còn lại", 'num', $depreciation('thoi_gian_con_lai')],
        ["Khấu hao/phân bổ lũy kế", 'num', $depreciation('khau_hao_luy_ke')],
        ["Giá trị còn lại", 'num', $depreciation('gia_tri_con_lai')],
    ];
}

/**
 * @param array<int, array> $assets       dòng tài sản (kèm các cột "<field>__code" của lookup)
 * @param array<int, array> $depreciation dòng khấu hao mới nhất theo id tài sản
 */
function taiSanExportSpreadsheet(array $assets, array $depreciation): Spreadsheet
{
    $columns = taiSanExportColumns();
    $book = new Spreadsheet();
    $sheet = $book->getActiveSheet();
    $sheet->setTitle('Tai san');

    foreach ($columns as $index => [$header]) {
        $sheet->setCellValueExplicit([$index + 1, 1], $header, DataType::TYPE_STRING);
    }
    $lastColumn = $sheet->getHighestColumn();
    $sheet->getStyle("A1:{$lastColumn}1")->applyFromArray([
        'font' => ['bold' => true],
        'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_BOTTOM, 'wrapText' => true],
        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'DDE8C8']],
    ]);
    $sheet->getRowDimension(1)->setRowHeight(75);
    $sheet->freezePane('A2');

    foreach (array_values($assets) as $rowIndex => $asset) {
        $excelRow = $rowIndex + 2;
        $khauHao = $depreciation[(int)$asset['id']] ?? [];

        foreach ($columns as $index => [, $type, $getter]) {
            $value = $getter($asset, $khauHao);
            if ($value === null || $value === '') {
                continue;
            }
            $cell = [$index + 1, $excelRow];
            if ($type === 'num') {
                $sheet->setCellValueExplicit($cell, (float)$value, DataType::TYPE_NUMERIC);
            } elseif ($type === 'date') {
                // Dựng ngày từ chuỗi Y-m-d, không qua timestamp để không bị lệch theo múi giờ
                $date = DateTime::createFromFormat('!Y-m-d', substr((string)$value, 0, 10), new DateTimeZone('UTC'));
                if (!$date) {
                    continue;
                }
                $sheet->setCellValueExplicit($cell, ExcelDate::PHPToExcel($date), DataType::TYPE_NUMERIC);
                $sheet->getStyle($cell)->getNumberFormat()->setFormatCode('dd/mm/yyyy');
            } else {
                // Mã có số 0 đầu hoặc dạng số (vd. 13461) phải giữ nguyên là chữ
                $sheet->setCellValueExplicit($cell, (string)$value, DataType::TYPE_STRING);
            }
        }
    }

    foreach (range(1, count($columns)) as $number) {
        $sheet->getColumnDimensionByColumn($number)->setWidth($columns[$number - 1][1] === 'date' ? 14 : 20);
    }
    $sheet->getColumnDimensionByColumn(5)->setWidth(45);

    return $book;
}
