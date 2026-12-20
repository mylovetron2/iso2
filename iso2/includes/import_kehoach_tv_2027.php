<?php
declare(strict_types=1);

/**
 * Dữ liệu chép từ HC_TV_1.png đến HC_TV_11.png.
 * Mỗi dòng là một mục riêng trong ảnh, kể cả khi cùng ký hiệu xuất hiện ở nhiều nhóm.
 *
 * @return array<int, array{group:string, no:string, name:string, symbol:string, serial:string, maker:string, place:string, months:int[], note:string}>
 */
function tv2027Rows(): array
{
    $rows = [];
    $add = static function (string $group, string $no, string $name, string $symbol = '', string $serial = '', string $maker = '', string $place = '', array $months = [], string $note = '') use (&$rows): void {
        $rows[] = compact('group', 'no', 'name', 'symbol', 'serial', 'maker', 'place', 'months', 'note');
    };

    $parents = [
        ['Separator', 'WT-SP-03', 'SEPL-2230', 'USA', [1, 2]],
        ['Separator', 'WT-SP-04', '', 'USA', [1, 2]],
        ['Steam Generator', 'WT-STG-01', '5108', 'UK/COCHRAN', []],
        ['Steam Generator', 'WT-STG-02', 'SEPL-28100', 'India', []],
        ['Steam Generator', 'WT-STG-03', '6052', 'UK/COCHRAN', [2, 3]],
        ['Steam Generator', 'WT-STG-04', '', 'ESP', [2, 3]],
        ['Steam Exchanger', 'WT-STE-02', 'SEPL-28800', 'India', [2, 3]],
        ['Steam Exchanger', 'WT-STE-03', '15670', 'CANADA', [2, 3]],
        ['Air Compressor', 'WT-CP-01', 'XRHS 396MD', 'Atlas', [2, 3]],
        ['Air Compressor', 'WT-CP-02', 'XRHS 396MD', 'Atlas', [3, 4]],
        ['Air Compressor', 'WT-CP-03', 'XRHS 396CD', 'Atlas', [1, 2]],
        ['Air Compressor', 'WT-CP-04', 'XAH 1066', 'Atlas', [1, 2]],
        ['Air Compressor', 'WT-CP-05', '7100E15-V', 'USA/Ingersoll Rand', [6, 7]],
        ['Cyclonic Sand Separater - 10K psi', 'WT-CYC-01', '', '', [9, 10]],
        ['Surge Tank', 'WT-STK-01', '', 'CANADA', [2, 3]],
        ['Surge Tank', 'WT-STK-03', 'SEPL-2750', 'INDIA/Sparklet', [2, 3]],
        ['Surge Tank', 'WT-STK-04', 'SEPL-2280', 'INDIA/Sparklet', [2, 3]],
    ];
    foreach ($parents as $index => [$name, $symbol, $serial, $maker, $months]) {
        $number = sprintf('%02d', $index + 1);
        $add('A', $number, $name, $symbol, $serial, $maker, '', [], in_array($number, ['03', '04'], true) ? 'Chờ kế hoạch sửa chữa' : '');
        foreach (['Pressure vessel', 'Van an toàn', 'Đồng hồ đi kèm'] as $i => $component) {
            $componentName = ($index >= 14 && $i === 0) ? 'Tank' : $component;
            $componentMonths = ($number === '02' && $i === 0) ? [] : $months;
            $add('A', $number . '.' . ($i + 1), $componentName . ' - ' . $symbol, '', '', '', $i === 0 ? 'XNĐVL/KĐ' : 'KĐ', $componentMonths);
        }
    }
    $add('A', '18', 'Cầu trục 5T', 'DVL-TD-15', '', '', 'XNĐVL/KĐ', [9, 10]);
    $add('A', '19', 'Cầu trục 10T', 'DVLT-TD-16', '', '', 'XNĐVL/KĐ', [9, 10]);
    $add('A', '20', 'Pa lăng xích 5T(2c)', '', '', '', 'KĐ', [1, 2]);
    $add('A', '21', 'Pa lăng xích 3T', '', '', '', 'KĐ', [1, 2]);

    $pressure = [
        ['Sand Filter', 'WT-SFE-01', '16180', 'HUNTING', [7, 8]],
        ['Coflexip hose', 'CF-01', '', 'France/TECHNIP', [2, 3]],
        ['Coflexip hose', 'CF-02', '', 'France/PLEXI', [2, 3]],
        ['Coflexip hose', 'CF-03', '076.60413', 'France/PLEXI', [2, 3]],
        ['Flow head', 'FH-02', 'ASG12904', 'ANSON', [1, 2]],
        ['Flow head', 'FH-03', '492000', 'NOV', [1, 2]],
        ['Surface Safety valve', 'SSV 01', 'A17298', 'ANSON', [4, 5]],
        ['Surface Safety valve', 'SSV 03', 'COV 1630039', 'NOV', [4, 5]],
        ['Choke manifold', 'WT-M-01 (10000 psi)', '', 'USA/NOV', [1, 2]],
        ['Choke manifold', 'WT-M-02 (15000 psi)', '', 'USA/NOV', [2, 3]],
        ['Choke manifold', 'WT-M-03', '', 'USA/NOV', [9, 10]],
        ['Choke manifold', 'WT-M-04', 'A74255', 'USA/NOV', [1, 2]],
        ['Liquid transfer pump', 'WT-LHP-01', '', '', [1, 2]],
        ['Data header (04 Ea)', '', '', 'ANSON & NOV', [1, 2]],
        ['1502 Pup joints (60 lenghts)', '', '', 'ANSON', [3, 4]],
        ['602 Pup joints (180 lenghts)', '', '', 'ANSON', [3, 4]],
        ['1502 Elbow & Chicksan (50 Ea)', '', '', 'ANSON', [3, 4]],
        ['602 Elbow (250)', '', '', 'ANSON', [3, 4]],
        ['Steam hose (15 lengths)', '', '', 'ITALY/DURA', [1, 2]],
        ['Flare Boom', 'WT-FB-01.1', '', 'VIETNAM', [1, 2]],
        ['Flare Boom', 'WT-FB-01.2', '', 'VIETNAM', [1, 2]],
        ['Flare Boom', 'WT-FB-02.1', '', 'INDIA', [4, 5]],
        ['Flare Boom', 'WT-FB-02.2', '', 'INDIA', [4, 5]],
        ['Flare Boom', 'WT-FB-05.1', '', 'INDIA', [1, 2]],
        ['Flare Boom', 'WT-FB-05.2', '', 'INDIA', [1, 2]],
    ];
    foreach ($pressure as $index => [$name, $symbol, $serial, $maker, $months]) {
        $add('B', sprintf('%02d', $index + 1), $name, $symbol, $serial, $maker, 'KĐ', $months);
    }

    $lifting = [
        ['Sand Filter', 'WT-SFE-01', 1], ['Well test station 01', 'WT-ST-01', 1],
        ['Well test station 02', 'WT-ST-02', 2], ['Well test station 03', 'WT-ST-03', 3],
        ['Choke manifold 01', 'WT-M-01', 1], ['Choke manifold 02', 'WT-M-02 (15000 psi)', 2],
        ['Choke manifold 03', 'WT-M-03', 4], ['Choke manifold 04', 'WT-M-04', 1],
        ['Steam Generator', 'WT-STG-01', 0], ['Steam Generator', 'WT-STG-02', 0],
        ['Steam Generator', 'WT-STG-03', 1], ['Steam Generator', 'WT-STG-04', 4],
        ['Separator 03', 'WT-SP-03', 4], ['Separator 04', 'WT-SP-04', 2],
        ['Air compressor 01', 'WT-CP-01', 1], ['Air compressor 02', 'WT-CP-02', 2],
        ['Air compressor 03', 'WT-CP-03', 2], ['Air compressor 04', 'WT-CP-04', 3],
        ['Steam Exchanger 02', 'WT-STE-02', 1], ['Steam Exchanger 03', 'WT-STE-03', 4],
        ['Surge Tank 01', 'WT-STK-01', 4], ['Surge Tank 03', 'WT-STK-03', 4],
        ['Surge Tank 04', 'WT-STK-04', 4], ['Oil Tank', 'WT-STK-06', 1],
        ['Liquid transfer pump', 'WT-LHP-01', 4], ['Cyclonic Sand Separater - 10K psi', 'WT-CYC-01', 2],
        ['Container Doghouse', 'WT-DH-01', 2], ['Container Doghouse', 'WT-DH-02', 1],
        ['Container Doghouse', 'WT-DH-04', 1], ['Container Doghouse', 'WT-DH-05', 1],
        ['Container Doghouse', 'WT-DH-06', 4], ['Container Doghouse', 'WT-DH-07', 4],
        ['Container Doghouse', 'WT-DH-09', 2], ['Container Doghouse', 'WT-DH-10', 1],
        ['Propane Rack', 'WT-CR-01', 3], ['Nitrogen Rack', 'WT-CR-02', 1],
        ['Propane Rack', 'WT-CR-03', 1], ['Propane Rack', 'WT-CR-04', 1],
        ['Propane Rack', 'WT-CR-05', 3], ['Nitrogen Rack', 'WT-CR-06', 1],
        ['Nitrogen Rack', 'WT-CR-07', 3], ['Propane Rack', 'WT-CR-08', 3],
        ['Container', 'WT-CON-06', 2], ['Container', 'WT-CON-07', 3],
        ['Container', 'WT-CON-08', 1], ['Container', 'WT-CON-09', 1],
        ['Container', 'WT-CON-16', 1], ['Container', 'WT-CON-22', 1],
        ['Container', 'WT-CON-23', 2], ['Container', 'WT-CON-24', 2],
        ['Container', 'WT-CON-25', 6], ['Container', 'WT-CON-26', 1],
        ['Container', 'WT-CON-27', 2], ['Container', 'WT-CON-32', 3],
        ['Container', 'WT-CON-33', 1], ['Container', 'WT-CON-36', 1],
        ['Container', 'WT-CON-37', 2], ['Container', 'WT-CON-38', 1],
        ['Container', 'WT-CON-39', 3], ['Container', 'WT-CON-40', 1],
        ['Container', 'WT-CON-41', 1], ['Container', 'WT-CON-42', 1],
        ['Container', 'WT-CON-43', 1], ['Flow-head Basket', 'WT-FH-02', 1],
        ['Flow-head Basket', 'WT-FH-03', 4], ['Sand Kid', 'WT-SFB-01', 6],
        ['Sand Kid', 'WT-SFB-02', 6], ['Flare Boom', 'WT-FB-01.1', 3],
        ['Flare Boom', 'WT-FB-01.2', 3], ['Flare Boom', 'WT-FB-02.1', 4],
        ['Flare Boom', 'WT-FB-02.1', 4], ['Flare Boom', 'WT-FB-05.1', 1],
        ['Flare Boom', 'WT-FB-05.2', 1], ['Cáp đơn treo Fakel dài 2-4m (06 sợi)', '', 1],
        ['Cáp đơn treo Fakel dài 13.5m (06 sợi)', '', 1], ['Cáp đơn treo Fakel dài 16m (08 sợi)', '', 1],
        ['Maní treo Fakel 09T (18 cái)', '', 1], ['Maní 12T treo Fakel (24 cái)', '', 1],
        ['Maní 17T treo Fakel (18 cái)', '', 1], ['Maní 25T treo Fakel (06 cái)', '', 1],
        ['Tam giác/Thanh treo Fakel (06 cái)', '', 1], ['Đế xoay Fakel (06 cái)', '', 1],
        ['Tăng đơ Fakel (08 cái)', '', 1],
    ];
    foreach ($lifting as $index => [$name, $symbol, $month]) {
        $add('C', sprintf('%02d', $index + 1), $name, $symbol, '', '', 'KĐ', $month ? [$month, $month + 6] : [], $month ? '' : 'Chờ kế hoạch sửa chữa');
    }
    return $rows;
}

/**
 * @return array{summary:array<string,int>,rows:array<int,array>}
 */
function tv2027Import(PDO $db, bool $apply, string $lockFile): array
{
    if (is_file($lockFile)) {
        throw new RuntimeException('Kế hoạch năm 2027 đang bị khóa.');
    }
    $groups = ['A' => 'Thiết Bị Nghiêm Ngặt ATVSLĐ', 'B' => 'Thiết Bị Áp Lực', 'C' => 'Kiểm Định Thiết Bị Nâng Hạ'];
    $result = ['summary' => ['groups_new' => 0, 'devices_new' => 0, 'devices_existing' => 0, 'plans_new' => 0, 'plans_existing' => 0, 'unplanned' => 0, 'device_fields_cleared' => 0, 'plan_fields_cleared' => 0], 'rows' => []];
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
            } else {
                $groupIds[$key] = ++$lastId;
                $checkLengths('loai_thietbi_iso', ['ten_loai' => $name]);
                $insertGroup->execute([$lastId, $name]);
                $result['summary']['groups_new']++;
            }
        }

        $findDevice = $db->prepare('SELECT stt, bophansh, loaitb FROM thietbihckd_iso WHERE mavattu = ?');
        $insertDevice = $db->prepare('INSERT INTO thietbihckd_iso (mavattu, tenviettat, tenthietbi, somay, hangsx, bophansh, chusohuu, loaitb, thoihankd, ngayktnghiemthu, tlkt, danchuan) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $findPlan = $db->prepare('SELECT COUNT(*) FROM kehoach_kiemdinh_2026_iso WHERE stt = ? AND nam_kehoach = ?');
        $insertPlan = $db->prepare('INSERT INTO kehoach_kiemdinh_2026_iso (stt, ten_thietbi, ky_hieu, hang_sanxuat, so_may, thang_thuchien, thang_dot2, donvi_thuchien, ghichu, nam_kehoach) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $binary = $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? 'BINARY ' : '';
        $clearDeviceSymbol = $db->prepare("UPDATE thietbihckd_iso SET tenviettat = '' WHERE stt = ? AND {$binary}tenviettat = {$binary}?");
        $clearDeviceSerial = $db->prepare("UPDATE thietbihckd_iso SET somay = '' WHERE stt = ? AND {$binary}somay = {$binary}?");
        $clearPlanSymbol = $db->prepare("UPDATE kehoach_kiemdinh_2026_iso SET ky_hieu = '' WHERE stt = ? AND nam_kehoach = 2027 AND {$binary}ky_hieu = {$binary}?");
        $clearPlanSerial = $db->prepare("UPDATE kehoach_kiemdinh_2026_iso SET so_may = '' WHERE stt = ? AND nam_kehoach = 2027 AND {$binary}so_may = {$binary}?");
        foreach (tv2027Rows() as $row) {
            $code = 'TV-HC27-' . $row['group'] . '-' . $row['no'];
            $symbol = $row['symbol'];
            $serial = $row['serial'];
            $note = 'Mã vật tư: ' . $code . ' - Chủ sở hữu: TV';
            $checkLengths('thietbihckd_iso', [
                'mavattu' => $code, 'tenviettat' => $symbol, 'tenthietbi' => $row['name'],
                'somay' => $serial, 'hangsx' => $row['maker'], 'bophansh' => 'TV',
                'chusohuu' => 'TV', 'loaitb' => (string)$groupIds[$row['group']],
            ]);
            if ($row['months']) {
                $checkLengths('kehoach_kiemdinh_2026_iso', [
                    'ten_thietbi' => $row['name'], 'ky_hieu' => $symbol, 'hang_sanxuat' => $row['maker'],
                    'so_may' => $serial, 'donvi_thuchien' => $row['place'], 'ghichu' => $note,
                ]);
            }
            $findDevice->execute([$code]);
            $devices = $findDevice->fetchAll(PDO::FETCH_ASSOC);
            if (count($devices) > 1) {
                throw new RuntimeException("Mã $code trùng nhiều thiết bị; cần kiểm tra thủ công.");
            }
            if ($devices) {
                $device = $devices[0];
                if (strtoupper(trim((string)$device['bophansh'])) !== 'TV' || (int)$device['loaitb'] !== $groupIds[$row['group']]) {
                    throw new RuntimeException("Mã $code đã được dùng cho thiết bị thuộc bộ phận hoặc loại khác.");
                }
                $id = (int)$device['stt'];
                $result['summary']['devices_existing']++;
            } else {
                $insertDevice->execute([$code, $symbol, $row['name'], $serial, $row['maker'], 'TV', 'TV', (string)$groupIds[$row['group']], '12', '1970-01-01 00:00:00', '', 0]);
                $id = (int)$db->lastInsertId();
                if ($id <= 0) {
                    throw new RuntimeException("Không lấy được ID của thiết bị $code.");
                }
                $result['summary']['devices_new']++;
            }
            $cleared = 0;
            if ($devices) {
                foreach ([[$symbol, $clearDeviceSymbol, $clearPlanSymbol], [$serial, $clearDeviceSerial, $clearPlanSerial]] as [$value, $deviceUpdate, $planUpdate]) {
                    if ($value !== '') {
                        continue;
                    }
                    $deviceUpdate->execute([$id, $code]);
                    $deviceCount = $deviceUpdate->rowCount();
                    $planUpdate->execute([$id, $code]);
                    $planCount = $planUpdate->rowCount();
                    $result['summary']['device_fields_cleared'] += $deviceCount;
                    $result['summary']['plan_fields_cleared'] += $planCount;
                    $cleared += $deviceCount + $planCount;
                }
            }
            $findPlan->execute([$id, 2027]);
            if ((int)$findPlan->fetchColumn() > 0) {
                $status = 'Giữ kế hoạch hiện có';
                $result['summary']['plans_existing']++;
            } elseif (!$row['months']) {
                $status = 'Chưa có tháng' . ($row['note'] !== '' ? ': ' . $row['note'] : '');
                $result['summary']['unplanned']++;
            } else {
                $insertPlan->execute([$id, $row['name'], $symbol, $row['maker'], $serial, $row['months'][0], $row['months'][1] ?? null, $row['place'], $note, 2027]);
                $status = 'Tháng ' . implode(', ', $row['months']);
                $result['summary']['plans_new']++;
            }
            if ($cleared > 0) {
                $status .= " | Xóa $cleared mã tự sinh ở ô trống";
            }
            $result['rows'][] = [$row['group'] . '.' . $row['no'], $groups[$row['group']], $row['name'], $row['symbol'], $code, $status];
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
