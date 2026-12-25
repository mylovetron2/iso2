<?php
declare(strict_types=1);

require_once __DIR__ . '/kh_tam_baoduong.php';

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
