<?php
declare(strict_types=1);

/**
 * Dữ liệu KTKT chép từ importKTKT_1.png đến importKTKT_9.png.
 *
 * @return array<int, array{group:string,no:string,name:string,symbol:string,serial:string,maker:string,place:string,months:int[]}>
 */
function ktkt2027Rows(): array
{
    $rows = [];
    $add = static function (string $group, string $no, string $name, string $symbol = '', string $serial = '', string $maker = '', string $place = '', array $months = []) use (&$rows): void {
        $rows[] = compact('group', 'no', 'name', 'symbol', 'serial', 'maker', 'place', 'months');
    };

    $temperature = [
        ['Máy Đo Nhiệt Độ', 'CFT003', '1743', 'CAD/HUNTER', 'L&TD', [4, 5, 6]],
        ['Máy Đo Nhiệt Độ', 'CFT003', '1744', 'CAD/HUNTER', 'L&TD', [4, 5, 6]],
        ['Máy Đo Nhiệt Độ', 'CFT101', '1171', 'CAD/HUNTER', 'L&TD', [7, 8, 9]],
        ['Máy Đo Nhiệt Độ', 'CFT101', '1175', 'CAD/HUNTER', 'L&TD', [7, 8, 9]],
        ['Máy Đo Nhiệt Độ', 'CFT104', '2087', 'CAD/HUNTER', 'L&TD', [6, 7, 8]],
        ['Máy Đo Nhiệt Độ', 'CFT104', '2088', 'CAD/HUNTER', 'L&TD', [6, 7, 8]],
        ['Máy Đo Nhiệt Độ', 'CFT003', '1869', 'CAD/HUNTER', 'L&TD', [3, 4, 5]],
        ['Máy Đo Nhiệt Độ', 'CFT003', '1918', 'CAD/HUNTER', 'L&TD', [3, 4, 5]],
        ['Máy Đo Nhiệt Độ', 'CTF004', '11710091', 'UK/SONDEX', 'L&TD', [9, 10, 11]],
        ['Máy Đo Nhiệt Độ', 'CTF201', '16321295', 'UK/SONDEX', 'L&TD', [10, 11, 12]],
        ['Máy Đo Nhiệt Độ', 'CTF201', '16322649', 'UK/SONDEX', 'L&TD', [10, 11, 12]],
    ];
    foreach ($temperature as $i => [$name, $symbol, $serial, $maker, $place, $months]) {
        $add('I', (string)($i + 1), $name, $symbol, $serial, $maker, $place, $months);
    }

    $gamma = [
        ['Máy Đo Gamma', 'PGR020', '10003682', 'UK/SONDEX', 'Xưởng SCTB', [1, 2, 3]],
        ['Máy Đo Gamma', 'PGR020', '10003683', 'UK/SONDEX', 'Xưởng SCTB', [1, 2, 3]],
        ['Máy Đo Gamma', 'PGR020', '9248', 'UK/SONDEX', 'Xưởng SCTB', [10, 11]],
        ['Máy Đo Gamma', 'PGR020', '9538', 'UK/SONDEX', 'Xưởng SCTB', [10, 11]],
        ['Máy Đo Gamma', 'GCL101', '1159', 'CAD/HUNTER', 'Xưởng SCTB', [4, 5]],
        ['Máy Đo Gamma', 'GCL101', '1164', 'CAD/HUNTER', 'Xưởng SCTB', [4, 5]],
        ['Máy Đo Gamma', 'GCL001', '1710', 'CAD/HUNTER', 'Xưởng SCTB', [7, 8]],
        ['Máy Đo Gamma', 'GCL001', '1682', 'CAD/HUNTER', 'Xưởng SCTB', [7, 8]],
        ['Máy Đo Gamma', 'GCL001', '1344', 'CAD/HUNTER', 'Xưởng SCTB', [3, 4, 5]],
        ['Máy Đo Gamma', 'GCL001', '1345', 'CAD/HUNTER', 'Xưởng SCTB', [3, 4, 5]],
        ['Máy Đo Gamma', 'GCL001', '1942', 'CAD/HUNTER', 'Xưởng SCTB', [6, 7, 8]],
        ['Máy Đo Gamma', 'GCL001', '2006', 'CAD/HUNTER', 'Xưởng SCTB', [7, 8, 9]],
        ['Máy Đo Gamma', 'GCL101', '1161', 'CAD/HUNTER', 'Xưởng SCTB', [2, 3, 4]],
        ['Máy Đo Gamma', 'GCL101', '1163', 'CAD/HUNTER', 'Xưởng SCTB', [2, 3, 4]],
    ];
    foreach ($gamma as $i => [$name, $symbol, $serial, $maker, $place, $months]) {
        $add('II', (string)($i + 1), $name, $symbol, $serial, $maker, $place, $months);
    }

    $pressure = [
        ['Test áp suất và kiểm định bộ PCE 2,5”ID', '', 'LUB 01', 'Eastern', 'KĐ', [2, 3]],
        ['Test áp suất và kiểm định bộ PCE 2,5”ID', '', 'LUB 02', 'Eastern', 'KĐ', [5, 6]],
        ['Test áp suất và kiểm định bộ PCE 3”ID', '', 'LUB 03', 'Eastern', 'KĐ', [7, 8]],
        ['Test áp suất và kiểm định bộ PCE 3”ID', '', 'LUB 04', 'Exwell', 'KĐ', [1, 2]],
        ['Test áp suất và kiểm định bộ PCE 4”ID', '', 'LUB 05', 'Asep', 'KĐ', [4, 5]],
        ['Test áp suất và kiểm định bộ PCE 4”ID', '', 'LUB 06', 'Hunting', 'KĐ', [9, 10]],
        ['Test áp suất và kiểm định bộ PCE 4”ID', '', 'LUB 07', 'Siva', 'KĐ', [1, 2]],
        ['Test áp suất và kiểm định ống chuẩn máy xi măng 4.5”ID', '', 'CH-CAL-PIPE 91', 'Eastern', 'KĐ', [7, 8]],
        ['Test áp suất và kiểm định ống chuẩn máy xi măng 7”ID', '', 'CH-CAL-PIPE 93', 'VN', 'KĐ', [7, 8]],
        ['Bình nén khí (máy nén khí motor điện)', '(CP-09/ATK-CP-09)', '', 'Việt Nam', 'L&TD', [1, 2]],
        ['Bình nén khí trên trạm tời WLU-15', '40 lít x 7 at', '', 'Canada', 'L&TD', [11, 12]],
        ['Bình tích năng trên trạm tời WLU-05', '10 lít x 175 at', '', 'NOV', 'L&TD', [5, 6]],
        ['Bình tích năng trên trạm tời WLU-24', '10 lít x 175 at', '', 'NOV', 'L&TD', [5, 6]],
    ];
    foreach ($pressure as $i => [$name, $symbol, $serial, $maker, $place, $months]) {
        $add('III', (string)($i + 1), $name, $symbol, $serial, $maker, $place, $months);
    }

    $lifting = [
        ['Container', 'CH-CON-01', 'VN', [3, 9]],
        ['Container', 'CH-CON-02', 'VN', [1, 6]],
        ['Container', 'CH-CON-03', 'VN', [4, 9]],
        ['Container', 'CH-CON-04', 'VN', [4, 9]],
        ['Container', 'CH-CON-05', 'VN', [3, 8]],
        ['Container', 'CH-CON-06', 'VN', [6, 12]],
        ['Container', 'CH-CON-07', 'VN', [6, 12]],
        ['Container', 'CH-CON-08', 'VN', [2, 7]],
        ['Container', 'CH-CON-09', 'VN', [4, 10]],
        ['Container', 'CH-CON-10', 'VN', [1, 6]],
        ['Container', 'CH-CON-11', 'VN', [1, 6]],
        ['Container', 'CH-CON-12', 'VN', [1, 6]],
        ['Container', 'CH-CON-13', 'VN', [2, 7]],
        ['Container', 'CH-CON-15', 'VN', [2, 7]],
        ['Container', 'CH-CON-16', 'VN', [4, 10]],
        ['Container', 'CH-CON-17', 'VN', [3, 9]],
        ['Container', 'CH-CON-22', 'VN', [1, 6]],
        ['Container', 'CH-CON-23', 'VN', [4, 10]],
        ['Container', 'CH-CON-24', 'VN', [4, 10]],
        ['Giá Tang Cáp', 'CH-DR-01', 'VN', [3, 9]],
        ['Giá Tang Cáp', 'CH-DR-02', 'VN', [4, 10]],
        ['Giá Tang Cáp', 'CH-DR-03', 'VN', [1, 6]],
        ['Giá Tang Cáp', 'CH-DR-05', 'VN', [4, 10]],
        ['Giá Tang Cáp', 'CH-DR-06', 'VN', [1, 6]],
        ['Giá Tang Cáp', 'CH-DR-07', 'VN', [3, 9]],
        ['Giá Tang Cáp', 'CH-DR-08', 'VN', [2, 8]],
        ['Bơm mỡ', 'CH-GIU-01', 'Eastern', [4, 10]],
        ['Bơm mỡ', 'CH-GIU-02', 'Eastern', [1, 7]],
        ['Bơm mỡ', 'CH-GIU-03', 'Eastern', [4, 10]],
        ['Bơm mỡ', 'CH-GIU-04', 'Hunting', [2, 8]],
        ['Bơm mỡ', 'CH-GIU-05', 'NOV', [3, 9]],
        ['Bơm mỡ', 'CH-GIU-06', 'Siva', [4, 10]],
        ['Trạm Đo', 'CH-LGU-01', 'VN', [2, 8]],
        ['Trạm Đo', 'CH-LGU-02', 'VN', [1, 7]],
        ['Trạm Đo', 'CH-LGU-03', 'VN', [4, 10]],
        ['Trạm Đo', 'CH-LGU-06', 'VN', [1, 6]],
        ['Trạm Đo', 'CH-LGU-07', 'VN', [1, 7]],
        ['Trạm Đo', 'CH-LGU-08', 'VN', [1, 7]],
        ['Trạm Đo', 'CH-LGU-09', 'VN', [1, 6]],
        ['Trạm Đo', 'CH-LGU-10', 'VN', [5, 11]],
        ['Trạm Đo', 'CH-LGU-11', 'VN', [4, 10]],
        ['Trạm Đo', 'CH-LGU-12', 'VN', [1, 6]],
        ['Container', 'CH-MAST-B2', 'VN', [5, 11]],
        ['Container', 'CH-MAST-C1', 'VN', [5, 11]],
        ['Container', 'CH-MAST-C2', 'VN', [5, 11]],
        ['Động cơ WL Mast', 'CH-MAST-P1', 'NOV/UK', [5, 11]],
        ['Wireline Mast', 'CH-WM-70', 'NOV/UK', [5, 11]],
        ['Động cơ WL Mast', 'CH-MAST-P2', 'NOV/UK', [5, 11]],
        ['Wireline Mast', 'CH-WM-80', 'NOV/UK', [5, 11]],
        ['Giá Lubricator', 'CH-PCE-01', 'VN', [4, 10]],
        ['Giá Lubricator', 'CH-PCE-02', 'VN', [5, 11]],
        ['Giá Lubricator', 'CH-PCE-03', 'VN', [5, 11]],
        ['Giá Lubricator', 'CH-PCE-04.1', 'VN', [3, 9]],
        ['Giá Lubricator', 'CH-PCE-04.2', 'VN', [3, 9]],
        ['Giá Lubricator', 'CH-PCE-05.1', 'VN', [4, 10]],
        ['Giá Lubricator', 'CH-PCE-05.2', 'VN', [4, 10]],
        ['Giá Lubricator', 'CH-PCE-06', 'VN', [1, 7]],
        ['Giá Lubricator', 'CH-PCE-07', 'VN', [1, 7]],
        ['Giá Lubricator', 'CH-PCE-08', 'VN', [1, 7]],
        ['Tời', 'WLU - 01', 'Computalog/USA', [4, 10]],
        ['Tời', 'WLU - 02', 'NOV/UK', [3, 9]],
        ['Tời', 'WLU - 03', 'NOV/UK', [2, 8]],
        ['Tời', 'WLU - 04', 'NOV/UK', [3, 9]],
        ['Tời', 'WLU - 05', 'NOV/UK', [2, 8]],
        ['Tời', 'WLU-15C', 'Dynawinch', [1, 7]],
        ['Động cơ Tời', 'WLU-15P', 'Dynawinch', [1, 7]],
        ['Cabin Tời', 'WLU-24C', 'NOV/UK', [6, 12]],
        ['Động cơ Tời', 'WLU-24P', 'NOV/UK', [6, 12]],
        ['Khối tang Tời', 'WLU-24D1', 'NOV/UK', [6, 12]],
        ['Khối tang Tời', 'WLU-24D2', 'NOV/UK', [6, 12]],
        ['Container thiết bị', 'CH-DH-01', 'VN', [5, 11]],
        ['Container thiết bị', 'CH-DH-02', 'VN', [6, 12]],
        ['Container thiết bị', 'CH-DH-03', 'VN', [1, 7]],
        ['Container vật liệu nổ', 'CH-EXP-21', 'VN', [5, 11]],
        ['Container vật liệu nổ', 'CH-EXP-22', 'VN', [5, 11]],
        ['Container vật liệu nổ', 'CH-EXP-23', 'VN', [5, 11]],
        ['Container chứa nguồn xạ', 'CH-RAD-01', 'VN', [3, 9]],
        ['Container chứa nguồn xạ', 'CH-RAD-01', 'VN', [3, 9]],
        ['Các thiết bị nâng hạ loại rời, di động', '', '', []],
        ['Khung Chuẩn Sức Căng Zone-2', '', 'NOV/UK', [1, 7]],
    ];
    foreach ($lifting as $i => [$name, $symbol, $maker, $months]) {
        $add('VI', (string)($i + 1), $name, $symbol, '', $maker, 'KĐ', $months);
    }

    return $rows;
}

/**
 * @return array{summary:array<string,int>,rows:array<int,array>}
 */
function ktkt2027Import(PDO $db, bool $apply, string $lockFile): array
{
    if (is_file($lockFile)) {
        throw new RuntimeException('Kế hoạch năm 2027 đang bị khóa.');
    }
    $groups = [
        'I' => 'Máy Đo Nhiệt Độ',
        'II' => 'Máy Đo Gamma',
        'III' => 'Thiết Bị Chịu Áp Lực',
        'VI' => 'Kiểm Định Thiết Bị Nâng Hạ',
    ];
    $result = ['summary' => ['groups_new' => 0, 'devices_new' => 0, 'devices_existing' => 0, 'plans_new' => 0, 'plans_existing' => 0, 'unplanned' => 0, 'triple_months_reduced' => 0], 'rows' => []];
    $limits = [];
    if ($db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
        $columns = $db->query("SELECT TABLE_NAME, COLUMN_NAME, CHARACTER_MAXIMUM_LENGTH, CHARACTER_SET_NAME
            FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
            AND TABLE_NAME IN ('loai_thietbi_iso', 'thietbihckd_iso', 'kehoach_kiemdinh_2026_iso')");
        foreach ($columns->fetchAll(PDO::FETCH_ASSOC) as $column) {
            if ($column['CHARACTER_MAXIMUM_LENGTH'] !== null) {
                $limits[$column['TABLE_NAME']][$column['COLUMN_NAME']] = [(int)$column['CHARACTER_MAXIMUM_LENGTH'], $column['CHARACTER_SET_NAME']];
            }
        }
    }
    $checkLengths = static function (string $table, array $values) use ($limits): void {
        foreach ($values as $column => $value) {
            if (!isset($limits[$table][$column])) {
                continue;
            }
            [$max, $charset] = $limits[$table][$column];
            $length = $charset === 'latin1' ? strlen((string)$value) : mb_strlen((string)$value, 'UTF-8');
            if ($length > $max) {
                throw new RuntimeException("$table.$column vượt quá $max ký tự/byte: $value");
            }
        }
    };

    $db->beginTransaction();
    try {
        $suffix = $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
        $lastId = (int)$db->query('SELECT id FROM loai_thietbi_iso ORDER BY id DESC LIMIT 1' . $suffix)->fetchColumn();
        $findGroup = $db->prepare('SELECT id FROM loai_thietbi_iso WHERE ten_loai = ?');
        $insertGroup = $db->prepare('INSERT INTO loai_thietbi_iso (id, ten_loai) VALUES (?, ?)');
        $groupIds = [];
        foreach ($groups as $key => $name) {
            $findGroup->execute([$name]);
            $ids = $findGroup->fetchAll(PDO::FETCH_COLUMN);
            if (count($ids) > 1) {
                throw new RuntimeException("Có nhiều loại thiết bị trùng tên: $name");
            }
            if ($ids) {
                $groupIds[$key] = (int)$ids[0];
                continue;
            }
            $groupIds[$key] = ++$lastId;
            $checkLengths('loai_thietbi_iso', ['ten_loai' => $name]);
            $insertGroup->execute([$lastId, $name]);
            $result['summary']['groups_new']++;
        }

        $findDevice = $db->prepare('SELECT stt, bophansh, loaitb FROM thietbihckd_iso WHERE mavattu = ?');
        $insertDevice = $db->prepare('INSERT INTO thietbihckd_iso (mavattu, tenviettat, tenthietbi, somay, hangsx, bophansh, chusohuu, loaitb, thoihankd, ngayktnghiemthu, tlkt, danchuan) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $findPlan = $db->prepare('SELECT COUNT(*) FROM kehoach_kiemdinh_2026_iso WHERE stt = ? AND nam_kehoach = 2027');
        $insertPlan = $db->prepare('INSERT INTO kehoach_kiemdinh_2026_iso (stt, ten_thietbi, ky_hieu, hang_sanxuat, so_may, thang_thuchien, thang_dot2, donvi_thuchien, ghichu, nam_kehoach) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 2027)');

        foreach (ktkt2027Rows() as $row) {
            $code = 'KTKT-HC27-' . $row['group'] . '-' . $row['no'];
            $months = $row['months'];
            if (count($months) > 2) {
                $months = [(int)end($months)];
                $result['summary']['triple_months_reduced']++;
            }
            $note = 'Mã import: ' . $code . ' - Chủ sở hữu: KTKT';
            $checkLengths('thietbihckd_iso', [
                'mavattu' => $code, 'tenviettat' => $row['symbol'], 'tenthietbi' => $row['name'],
                'somay' => $row['serial'], 'hangsx' => $row['maker'], 'bophansh' => 'KTKT',
                'chusohuu' => 'KTKT', 'loaitb' => (string)$groupIds[$row['group']],
            ]);
            if ($months) {
                $checkLengths('kehoach_kiemdinh_2026_iso', [
                    'ten_thietbi' => $row['name'], 'ky_hieu' => $row['symbol'], 'hang_sanxuat' => $row['maker'],
                    'so_may' => $row['serial'], 'donvi_thuchien' => $row['place'], 'ghichu' => $note,
                ]);
            }

            $findDevice->execute([$code]);
            $devices = $findDevice->fetchAll(PDO::FETCH_ASSOC);
            if (count($devices) > 1) {
                throw new RuntimeException("Mã $code trùng nhiều thiết bị; cần kiểm tra thủ công.");
            }
            if ($devices) {
                $device = $devices[0];
                if (strtoupper(trim((string)$device['bophansh'])) !== 'KTKT' || (int)$device['loaitb'] !== $groupIds[$row['group']]) {
                    throw new RuntimeException("Mã $code đã được dùng cho thiết bị thuộc bộ phận hoặc loại khác.");
                }
                $id = (int)$device['stt'];
                $result['summary']['devices_existing']++;
            } else {
                $insertDevice->execute([$code, $row['symbol'], $row['name'], $row['serial'], $row['maker'], 'KTKT', 'KTKT', (string)$groupIds[$row['group']], '12', '1970-01-01 00:00:00', '', 0]);
                $id = (int)$db->lastInsertId();
                if ($id <= 0) {
                    throw new RuntimeException("Không lấy được ID của thiết bị $code.");
                }
                $result['summary']['devices_new']++;
            }

            $findPlan->execute([$id]);
            if ((int)$findPlan->fetchColumn() > 0) {
                $status = 'Giữ kế hoạch hiện có';
                $result['summary']['plans_existing']++;
            } elseif (!$months) {
                $status = 'Chưa có tháng tô màu';
                $result['summary']['unplanned']++;
            } else {
                $insertPlan->execute([$id, $row['name'], $row['symbol'], $row['maker'], $row['serial'], $months[0], $months[1] ?? null, $row['place'], $note]);
                $status = 'Tháng ' . implode(', ', $months);
                $result['summary']['plans_new']++;
            }
            $result['rows'][] = [$row['group'] . '.' . $row['no'], $groups[$row['group']], $row['name'], $row['symbol'], $row['serial'], $code, $status];
        }
        if (is_file($lockFile)) {
            throw new RuntimeException('Kế hoạch năm 2027 đã bị khóa trong khi import.');
        }
        $apply ? $db->commit() : $db->rollBack();
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $e;
    }
    return $result;
}
