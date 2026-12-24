<?php
declare(strict_types=1);

/**
 * Nhập kế hoạch hiệu chuẩn/kiểm định vào bảng tạm kh_tam_file + kh_tam_hieuchuan.
 * Định dạng văn bản: STT|Tên|Ký hiệu|Số máy|Nước/Hãng SX|Nơi thực hiện|Tháng; dòng bắt đầu bằng # là tên nhóm.
 */

// Dữ liệu Đội KTKT chép từ 11 ảnh 1.png..11.png.
const KH_TAM_KTKT_DU_LIEU = <<<'DATA'
# I. Máy Đo Nhiệt Độ
1|Máy Đo Nhiệt Độ|CFT003|1743|CAD/HUNTER|L&TD|4,5,6
2|Máy Đo Nhiệt Độ|CFT003|1744|CAD/HUNTER|L&TD|4,5,6
3|Máy Đo Nhiệt Độ|CFT101|1171|CAD/HUNTER|L&TD|7,8,9
4|Máy Đo Nhiệt Độ|CFT101|1175|CAD/HUNTER|L&TD|7,8,9
5|Máy Đo Nhiệt Độ|CFT104|2087|CAD/HUNTER|L&TD|6,7,8
6|Máy Đo Nhiệt Độ|CFT104|2088|CAD/HUNTER|L&TD|6,7,8
7|Máy Đo Nhiệt Độ|CFT003|1869|CAD/HUNTER|L&TD|3,4,5
8|Máy Đo Nhiệt Độ|CFT003|1918|CAD/HUNTER|L&TD|3,4,5
9|Máy Đo Nhiệt Độ|CTF004|11710091|UK/SONDEX|L&TD|8,9,10
10|Máy Đo Nhiệt Độ|CTF201|16321295|UK/SONDEX|L&TD|10,11,12
11|Máy Đo Nhiệt Độ|CTF201|16322649|UK/SONDEX|L&TD|10,11,12
# II. Máy Đo Gamma
1|Máy Đo Gamma|PGR020|10003682|UK/SONDEX|Xưởng SCTB|2,3,4
2|Máy Đo Gamma|PGR020|10003683|UK/SONDEX|Xưởng SCTB|2,3,4
3|Máy Đo Gamma|PGR020|9248|UK/SONDEX|Xưởng SCTB|10,11,12
4|Máy Đo Gamma|PGR020|9538|UK/SONDEX|Xưởng SCTB|10,11,12
5|Máy Đo Gamma|GCL101|1159|CAD/HUNTER|Xưởng SCTB|5,6,7
6|Máy Đo Gamma|GCL101|1164|CAD/HUNTER|Xưởng SCTB|5,6,7
7|Máy Đo Gamma|GCL001|1710|CAD/HUNTER|Xưởng SCTB|8,9,10
8|Máy Đo Gamma|GCL001|1682|CAD/HUNTER|Xưởng SCTB|8,9,10
9|Máy Đo Gamma|GCL001|1344|CAD/HUNTER|Xưởng SCTB|6,7,8
10|Máy Đo Gamma|GCL001|1345|CAD/HUNTER|Xưởng SCTB|6,7,8
11|Máy Đo Gamma|GCL001|1942|CAD/HUNTER|Xưởng SCTB|8,9,10
12|Máy Đo Gamma|GCL001|2006|CAD/HUNTER|Xưởng SCTB|8,9,10
13|Máy Đo Gamma|GCL101|1161|CAD/HUNTER|Xưởng SCTB|3,4,5
14|Máy Đo Gamma|GCL101|1163|CAD/HUNTER|Xưởng SCTB|3,4,5
# III. Thiết Bị Chịu Áp Lực
1|Test áp suất và kiểm định bộ PCE 2,5”ID||LUB 01|Eastern|KĐ|2,3
2|Test áp suất và kiểm định bộ PCE 2,5”ID||LUB 02|Eastern|KĐ|5,6
3|Test áp suất và kiểm định bộ PCE 3”ID||LUB 03|Eastern|KĐ|7,8
4|Test áp suất và kiểm định bộ PCE 3”ID||LUB 04|Exwell|KĐ|1,2
5|Test áp suất và kiểm định bộ PCE 4”ID||LUB 05|Asep|KĐ|4,5
6|Test áp suất và kiểm định bộ PCE 4”ID||LUB 06|Hunting|KĐ|8,9
7|Test áp suất và kiểm định bộ PCE 4”ID||LUB 07|Siva|KĐ|1,2
8|Test áp suất và kiểm định ống chuẩn chuẩn máy xi măng 4.5”ID||CH-CAL-PIPE 91|Eastern|KĐ|7,8
9|Test áp suất và kiểm định ống chuẩn máy xi măng 7”ID||CH-CAL-PIPE 93|VN|KĐ|7,8
10|Bình nén khí (máy nén khí motor điện)|(CP-09/ATK-CP-09)||Việt Nam|L&TD|1,2
11|Bình nén khí trên trạm tời WLU-15|40 lít x 7 at||Canada|L&TD|11,12
12|Bình tích năng trên trạm tời WLU-05|10 lít x 175 at||NOV|L&TD|7,8
13|Bình tích năng trên trạm tời WLU-24|10 lít x 175 at||NOV|L&TD|7,8
# IV. Đồng Hồ Áp Kế (Theo thiết bị cố định)
1|Thiết bị bơm Test áp suất PCE|02 cái|576-0000-002|Hunting/Singapore|XN cơ điện|5
2|Thiết bị bơm Test áp suất PCE|02 cái||PSBV|XN cơ điện|5
3|Thiết bị bơm kiểm soát suất van an toàn|03 cái||PSBV|XN cơ điện|5
4|Bơm tay thủy lực|04 cái||Enerpac|XN cơ điện|5
5|Máy nén khí KTKT(CP-09/ATK-CP-09)|01 cái||Việt Nam|XN cơ điện|5
6|Load cell căng chỉnh sức căng|01 cái|Crosby|UK||5
7|Tời WLU-01|01 cái||Stauff|XN cơ điện|5
8|Tời WLU-02|08 cái||N/A|XN cơ điện|5
9|Tời WLU-03|04 cái||Stauff|XN cơ điện|10
10|Tời WLU-04|04 cái||Stauff|XN cơ điện|10
11|Tời WLU-05|05 cái||Stauff|XN cơ điện|5
12|Tời WLU-15|02 cái||Stauff|XN cơ điện|5
13|Tời WLU-24|09 cái||Stauff|XN cơ điện|5
14|Trạm bơm mỡ CH-GIU-01|07 cái||Stauff|XN cơ điện|10
15|Trạm bơm mỡ CH-GIU-02|07 cái||Stauff|XN cơ điện|10
16|Trạm bơm mỡ CH-GIU-03|07 cái||Stauff|XN cơ điện|10
17|Trạm bơm mỡ CH-GIU-04|07 cái||Stauff|XN cơ điện|5
18|Trạm bơm mỡ CH-GIU-05|07 cái||Stauff|XN cơ điện|5
19|Trạm bơm mỡ CH-GIU-06|07 cái||Stauff|XN cơ điện|5
20|Tháp cẩu WLM-70Ff|02 cái||N/A|XN cơ điện|5
21|Tháp cẩu WLM-80Ff|03 cái||Stauff|XN cơ điện|5
22|Động cơ WLM CH-MAST-P1|06 cái||N/A|XN cơ điện|5
23|Động cơ WLM CH-MAST-P2|06 cái||N/A|XN cơ điện|5
# V. Đồng Hồ Điện Tử
1|Đồng hồ FLUKE|1587|47510148|USA|XN Cơ điện|1,2,3
2|Đồng hồ FLUKE|1587|33710109|USA|XN Cơ điện|4,5,6
3|Đồng hồ BLASTER (đo kíp)|Model 109|B001(15264)|USA|XN Cơ điện|2,3,4,8,9,10
4|Đồng hồ BLASTER (đo kíp)|Model 109|B002(15279)|USA|XN Cơ điện|1,2,3,9,10,11
# VI. Kiểm Định Thiết Bị Nâng Hạ
1|Container||CH-CON-01|VN|KĐ|3,10
2|Container||CH-CON-02|VN|KĐ|1,7
3|Container||CH-CON-03|VN|KĐ|4,10
4|Container||CH-CON-04|VN|KĐ|4,10
5|Container||CH-CON-05|VN|KĐ|3,9
6|Container||CH-CON-06|VN|KĐ|6,12
7|Container||CH-CON-07|VN|KĐ|6,12
8|Container||CH-CON-08|VN|KĐ|2,8
9|Container||CH-CON-09|VN|KĐ|4,10
10|Container||CH-CON-10|VN|KĐ|2,8
11|Container||CH-CON-11|VN|KĐ|2,8
12|Container||CH-CON-12|VN|KĐ|1,7
13|Container||CH-CON-13|VN|KĐ|2,8
14|Container||CH-CON-15|VN|KĐ|3,9
15|Container||CH-CON-16|VN|KĐ|6,12
16|Container||CH-CON-17|VN|KĐ|4,10
17|Container||CH-CON-22|VN|KĐ|1,7
18|Container||CH-CON-23|VN|KĐ|6,12
19|Container||CH-CON-24|VN|KĐ|6,12
20|Giá Tang Cáp||CH-DR-01|VN|KĐ|5,11
21|Giá Tang Cáp||CH-DR-02|VN|KĐ|6,12
22|Giá Tang Cáp||CH-DR-03|VN|KĐ|1,7
23|Giá Tang Cáp||CH-DR-05|VN|KĐ|6,12
24|Giá Tang Cáp||CH-DR-06|VN|KĐ|1,7
25|Giá Tang Cáp||CH-DR-07|VN|KĐ|4,10
26|Giá Tang Cáp||CH-DR-08|VN|KĐ|3,9
27|Bơm mỡ||CH-GIU-01|Estern|KĐ|6,12
28|Bơm mỡ||CH-GIU-02|Estern|KĐ|2,8
29|Bơm mỡ||CH-GIU-03|Estern|KĐ|6,12
30|Bơm mỡ||CH-GIU-04|Hunting|KĐ|3,9
31|Bơm mỡ||CH-GIU-05|NOV|KĐ|5,11
32|Bơm mỡ||CH-GIU-06|Siva|KĐ|6,12
33|Trạm Đo||CH-LGU-01|VN|KĐ|3,9
34|Trạm Đo||CH-LGU-02|VN|KĐ|2,8
35|Trạm Đo||CH-LGU-03|VN|KĐ|5,11
36|Trạm Đo||CH-LGU-06|VN|KĐ|1,7
37|Trạm Đo||CH-LGU-07|VN|KĐ|2,8
38|Trạm Đo||CH-LGU-08|VN|KĐ|2,8
39|Trạm Đo||CH-LGU-09|VN|KĐ|1,7
40|Trạm Đo||CH-LGU-10|VN|KĐ|6,12
41|Trạm Đo||CH-LGU-11|VN|KĐ|5,11
42|Trạm Đo||CH-LGU-12|VN|KĐ|1,7
43|Container||CH-MAST-B2|VN|KĐ|6,12
44|Container||CH-MAST-C1|VN|KĐ|6,12
45|Container||CH-MAST-C2|VN|KĐ|6,12
46|Động cơ WL Mast||CH-MAST-P1|NOV/UK|KĐ|6,12
47|Wireline Mast||CH-WM-70|NOV/UK|KĐ|6,12
48|Động cơ WL Mast||CH-MAST-P2|NOV/UK|KĐ|6,12
49|Wireline Mast||CH-WM-80|NOV/UK|KĐ|6,12
50|Giá Lubricator||CH-PCE- 01|VN|KĐ|5,11
51|Giá Lubricator||CH-PCE- 02|VN|KĐ|6,12
52|Giá Lubricator||CH-PCE- 03|VN|KĐ|6,12
53|Giá Lubricator||CH-PCE-04.1|VN|KĐ|4,10
54|Giá Lubricator||CH-PCE-04.2|VN|KĐ|4,10
55|Giá Lubricator||CH-PCE-05.1|VN|KĐ|5,11
56|Giá Lubricator||CH-PCE-05.2|VN|KĐ|5,11
57|Giá Lubricator||CH-PCE- 06|VN|KĐ|2,8
58|Giá Lubricator||CH-PCE- 07|VN|KĐ|2,8
59|Giá Lubricator||CH-PCE- 08|VN|KĐ|2,8
60|Tời||WLU - 01|Computalog/USA|KĐ|5,11
61|Tời||WLU - 02|NOV/UK|KĐ|4,10
62|Tời||WLU - 03|NOV/UK|KĐ|3,9
63|Tời||WLU - 04|NOV/UK|KĐ|4,10
64|Tời||WLU - 05|NOV/UK|KĐ|3,9
65|Tời||WLU-15C|Dynawinch|KĐ|1,7
66|Động cơ Tời||WLU-15P|Dynawinch|KĐ|1,7
67|Cabin Tời||WLU-24C|NOV/UK|KĐ|6,12
68|Động cơ Tời||WLU-24P|NOV/UK|KĐ|6,12
69|Khối tang Tời||WLU-24D1|NOV/UK|KĐ|6,12
70|Khối tang Tời||WLU-24D2|NOV/UK|KĐ|6,12
71|Container thiết bị||CH-DH-01|VN|KĐ|4,10
72|Container thiết bị||CH-DH-02|VN|KĐ|6,12
73|Container thiết bị||CH-DH-03|VN|KĐ|1,7
74|Container vật liệu nổ||CH-EXP-21|VN|KĐ|4,10
75|Container vật liệu nổ||CH-EXP-22|VN|KĐ|4,10
76|Container vật liệu nổ||CH-EXP-23|VN|KĐ|4,10
77|Container chứa nguồn xạ||CH-RAD-01|VN|KĐ|3,9
78|Container chứa nguồn xạ||CH-RAD-01|VN|KĐ|3,9
79|Các thiết bị nâng hạ loại rời, di động||||KĐ|
80|Khung Chuẩn Sức Căng Zone-2|||NOV/UK|KĐ|1,7
# VII. Thiết Bị An Toàn Nghiêm Ngặt ATVSLĐ
1|Bảng bắn mìn|PROBE|FW1408-002|USA|KĐ|1,2,3
2|Bảng bắn mìn|PROBE|FW1404-013|USA|KĐ|1,2,3
3|Bảng bắn mìn|PROBE|FW2505-038|USA|KĐ|10,11,12
4|Bảng bắn mìn|Lee|0411-141|USA|KĐ|1,2,3
5|Bảng bắn mìn|Lee|0506-233|USA|KĐ|6,7,8
6|Bảng bắn mìn|Hunting|SPS0920|USA|KĐ|1,2,3
7|Tháp cẩu di động Wireline Mast 80Ft||CH-WM-80|NOV/UK|KĐ|12
8|Tháp cẩu di động Wireline Mast 70Ft||CH-WM-70|NOV/UK|KĐ|8
DATA;

/** @return array<int, array{nhom:string,stt:string,ten:string,ky_hieu:string,so_may:string,hang:string,noi:string,months:int[]}> */
function khTamDocDuLieu(string $text): array
{
    // Độ dài tính theo byte vì bảng dùng latin1 và kết nối latin1.
    $limits = ['stt' => 20, 'ten' => 500, 'ky_hieu' => 255, 'so_may' => 255, 'hang' => 255, 'noi' => 255];
    $rows = [];
    $nhom = '';
    foreach (preg_split('/\r\n|\r|\n/', $text) as $i => $line) {
        $line = trim($line);
        $dong = 'Dòng ' . ($i + 1);
        if ($line === '') {
            continue;
        }
        if ($line[0] === '#') {
            $nhom = trim(substr($line, 1));
            if (strlen($nhom) > 255) {
                throw new RuntimeException("$dong: tên nhóm quá dài.");
            }
            continue;
        }
        $c = array_map('trim', explode('|', $line));
        if (count($c) !== 7 || $c[1] === '') {
            throw new RuntimeException("$dong: cần đủ 7 cột (6 dấu |) và có tên thiết bị.");
        }
        $months = [];
        foreach ($c[6] === '' ? [] : explode(',', $c[6]) as $m) {
            $m = trim($m);
            if (!ctype_digit($m) || (int)$m < 1 || (int)$m > 12) {
                throw new RuntimeException("$dong: tháng không hợp lệ.");
            }
            $months[] = (int)$m;
        }
        $months = array_values(array_unique($months));
        sort($months);
        $row = ['nhom' => $nhom, 'stt' => $c[0], 'ten' => $c[1], 'ky_hieu' => $c[2],
            'so_may' => $c[3], 'hang' => $c[4], 'noi' => $c[5], 'months' => $months];
        foreach ($limits as $field => $max) {
            if (strlen($row[$field]) > $max) {
                throw new RuntimeException("$dong: cột $field quá dài.");
            }
        }
        $rows[] = $row;
    }
    if ($rows === []) {
        throw new RuntimeException('Không có dòng dữ liệu nào.');
    }
    return $rows;
}

function khTamBanMoiNhat(PDO $db, int $nam, string $donVi): array|false
{
    $stmt = $db->prepare("SELECT id, phien_ban, trang_thai FROM kh_tam_file
        WHERE loai = 'HCKD' AND nam = ? AND don_vi = ? AND trang_thai <> 'huy'
        ORDER BY phien_ban DESC LIMIT 1");
    $stmt->execute([$nam, $donVi]);
    return $stmt->fetch(PDO::FETCH_ASSOC);
}

function khTamVanBan(PDO $db, int $fileId): string
{
    $stmt = $db->prepare('SELECT * FROM kh_tam_hieuchuan WHERE file_id = ? ORDER BY dong_excel');
    $stmt->execute([$fileId]);
    $text = '';
    $nhom = null;
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
        if ((string)$r['nhom'] !== $nhom) {
            $nhom = (string)$r['nhom'];
            $text .= "# $nhom\n";
        }
        $months = array_filter(range(1, 12), static fn(int $m): bool => (int)$r["t$m"] === 1);
        $text .= implode('|', [$r['stt'], $r['ten_thietbi'], $r['ky_hieu'], $r['so_may'],
            $r['hang_sx'], $r['noi_thuc_hien'], implode(',', $months)]) . "\n";
    }
    return $text;
}

/** Phân biệt các dòng trùng nhau bằng thứ tự xuất hiện. */
function khTamKhoaDong(array &$dem, string $ten, string $kyHieu, string $soMay): string
{
    $key = "$ten|$kyHieu|$soMay";
    $dem[$key] = ($dem[$key] ?? 0) + 1;
    return $key . '|' . $dem[$key];
}

/** Đọc bản đã lưu về cùng cấu trúc dòng dùng khi nhập. */
function khTamDocBanLuu(PDO $db, int $fileId): array
{
    $stmt = $db->prepare('SELECT * FROM kh_tam_hieuchuan WHERE file_id = ? ORDER BY dong_excel');
    $stmt->execute([$fileId]);
    return array_map(static fn(array $r): array => [
        'nhom' => (string)$r['nhom'], 'stt' => (string)$r['stt'], 'ten' => (string)$r['ten_thietbi'],
        'ky_hieu' => (string)$r['ky_hieu'], 'so_may' => (string)$r['so_may'], 'hang' => (string)$r['hang_sx'],
        'noi' => (string)$r['noi_thuc_hien'],
        'months' => array_values(array_filter(range(1, 12), static fn(int $m): bool => (int)$r["t$m"] === 1)),
        'ten_moi' => (string)($r['ten_moi'] ?? ''), 'nam_sx' => (string)($r['nam_sx'] ?? ''),
        'ghi_chu' => (string)($r['ghi_chu'] ?? ''), 'ghi_chu_thang' => (string)($r['ghi_chu_thang'] ?? ''),
    ], $stmt->fetchAll(PDO::FETCH_ASSOC));
}

/**
 * Lưu bản nháp mới, thay bản nháp cũ. Bản đã trình ký được giữ lại.
 *
 * @return int số phiên bản vừa lưu
 */
function khTamLuu(PDO $db, int $nam, string $donVi, array $rows, string $nguoi, string $tenFile = ''): int
{
    // Chỉ ghi các cột bổ sung khi dữ liệu nguồn có.
    $them = array_values(array_intersect(['ten_moi', 'nam_sx', 'ghi_chu', 'ghi_chu_thang'], array_keys($rows[0] ?? [])));
    $db->beginTransaction();
    try {
        // Giữ liên kết may_id đã có ở bản mới nhất.
        $links = $dem = [];
        $cu = khTamBanMoiNhat($db, $nam, $donVi);
        if ($cu) {
            $stmt = $db->prepare('SELECT ten_thietbi, ky_hieu, so_may, may_id FROM kh_tam_hieuchuan WHERE file_id = ? ORDER BY dong_excel');
            $stmt->execute([$cu['id']]);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $key = khTamKhoaDong($dem, (string)$r['ten_thietbi'], (string)$r['ky_hieu'], (string)$r['so_may']);
                if ($r['may_id'] !== null) {
                    $links[$key] = $r['may_id'];
                }
            }
        }

        $db->prepare("DELETE FROM kh_tam_file WHERE loai = 'HCKD' AND nam = ? AND don_vi = ? AND trang_thai = 'nhap'")
            ->execute([$nam, $donVi]);
        $stmt = $db->prepare("SELECT COALESCE(MAX(phien_ban), 0) + 1 FROM kh_tam_file WHERE loai = 'HCKD' AND nam = ? AND don_vi = ?");
        $stmt->execute([$nam, $donVi]);
        $phienBan = (int)$stmt->fetchColumn();
        $db->prepare("INSERT INTO kh_tam_file (loai, nam, don_vi, phien_ban, ten_file, nguoi_nhap) VALUES ('HCKD', ?, ?, ?, ?, ?)")
            ->execute([$nam, $donVi, $phienBan, $tenFile !== '' ? mb_strcut($tenFile, 0, 255, 'UTF-8') : "Nhap tu anh $donVi", $nguoi]);
        $fileId = (int)$db->lastInsertId();

        $columns = array_merge(['file_id', 'dong_excel', 'nhom', 'stt', 'ten_thietbi', 'ky_hieu', 'so_may', 'hang_sx', 'noi_thuc_hien'],
            array_map(static fn(int $m): string => "t$m", range(1, 12)), ['chu_so_huu', 'may_id'], $them);
        $insert = $db->prepare('INSERT INTO kh_tam_hieuchuan (' . implode(', ', $columns) . ')
            VALUES (' . implode(',', array_fill(0, count($columns), '?')) . ')');
        $dem = [];
        foreach ($rows as $i => $r) {
            $key = khTamKhoaDong($dem, $r['ten'], $r['ky_hieu'], $r['so_may']);
            $thang = array_map(static fn(int $m): int => in_array($m, $r['months'], true) ? 1 : 0, range(1, 12));
            $insert->execute([$fileId, $i + 1, $r['nhom'], $r['stt'], $r['ten'], $r['ky_hieu'], $r['so_may'],
                $r['hang'], $r['noi'], ...$thang, $donVi, $links[$key] ?? null,
                ...array_map(static fn(string $c): string => $r[$c], $them)]);
        }
        $db->commit();
        return $phienBan;
    } catch (Throwable $e) {
        $db->rollBack();
        throw $e;
    }
}

function khTamTrinhKy(PDO $db, int $nam, string $donVi): bool
{
    $stmt = $db->prepare("UPDATE kh_tam_file SET trang_thai = 'da_trinh_ky'
        WHERE loai = 'HCKD' AND nam = ? AND don_vi = ? AND trang_thai = 'nhap'");
    $stmt->execute([$nam, $donVi]);
    return $stmt->rowCount() > 0;
}
