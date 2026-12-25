<?php
declare(strict_types=1);

/**
 * Dữ liệu PVT chép từ ba ảnh theo thứ tự 1.png, 2.png, 3.png.
 * @return array<int,array{section:string,stt:string,ten:string,ky_hieu:string,so_may:string,hang:string,noi:string,month:int,loaitb:string}>
 */
function keHoachPvtImageRows(): array
{
    $sectionTypeIds = ['I' => 19, 'II' => 20, 'III' => 21, 'IV' => 22];
    $sections = [
        'I. KIỂM ĐỊNH CONTAINER VẬN CHUYỂN VẬT LIỆU NỔ' => [
            ['Container v/c VLN-CN', 'EXP - 03', 12],
            ['Container v/c VLN-CN', 'EXP - 04', 6],
            ['Container v/c VLN-CN', 'EXP - 05', 10],
            ['Container v/c VLN-CN', 'EXP - 06', 10],
            ['Container v/c VLN-CN', 'EXP - 07', 4],
            ['Container v/c VLN-CN', 'EXP - 08', 8],
            ['Container v/c VLN-CN', 'EXP - 09', 10],
            ['Container v/c VLN-CN', 'EXP - 10', 5],
            ['Container v/c VLN-CN', 'EXP - 11', 9],
            ['Container v/c VLN-CN', 'EXP - 12', 4],
            ['Container v/c VLN-CN', 'EXP - 15', 3],
            ['Container v/c VLN-CN', 'EXP - 16', 3],
            ['Container v/c VLN-CN', 'EXP - 17', 1],
            ['Container v/c VLN-CN', 'EXP - 18', 8],
            ['Container v/c VLN-CN', 'EXP - 19', 9],
            ['Container v/c VLN-CN', 'EXP - 20', 9],
            ['Container v/c VLN-CN', 'EXP - 21', 7],
        ],
        'II. KIỂM ĐỊNH CONTAINER VẬN CHUYỂN SÚNG BẮN MÌN' => [
            ['Container v/c súng BM', 'TECH-CON-01', 4],
            ['Container v/c súng BM', 'TECH-CON-02', 7],
            ['Container v/c súng BM', 'TECH-CON-03', 10],
            ['Container v/c súng BM', 'TECH-CON-04', 9],
            ['Container v/c súng BM', 'TECH-CON-05', 6],
            ['Container v/c súng BM', 'TECH-CON-06', 8],
            ['Container v/c súng BM', 'TECH-CON-07', 11],
            ['Container v/c súng BM', 'TECH-CON-08', 8],
            ['Container v/c súng BM', 'TECH-CON-09', 8],
            ['Container v/c súng BM', 'TECH-CON-10', 6],
            ['Container v/c súng BM', 'TECH-CON-11', 7],
            ['Container v/c súng BM', 'TECH-CON-12', 11],
            ['Container v/c súng BM', 'TECH-CON-13', 8],
            ['Container v/c súng BM', 'TECH-CON-14', 8],
            ['Container v/c súng BM', 'TECH-CON-15', 12],
            ['Container v/c súng BM', 'TECH-CON-16', 5],
            ['Container v/c súng BM', 'TECH-CON-17', 9],
            ['Container v/c súng BM', 'TECH-CON-18', 11],
        ],
        'III. THIẾT BỊ NÂNG TRONG KHO VTTH & KHO VTBM' => [
            ['Cáp thép 1.5m x 10T (SL = 02 sợi)', 'VT –SLG-10.1/2', 5],
            ['Cáp thép đơn 3m x 2,7T (SL = 08 sợi)', 'VT -SLG', 6],
            ['Ma ní 4,75T (SL=04)', 'VT _SAC-4', 6],
            ['Ma ní 3,25T (SL = 06)', 'VT -SAC-3', 6],
            ['Vòng Slink 3T (SL=01)', 'VT-MLK-01', 6],
            ['Vòng Slink 5T (SL=02)', 'VT-MLK-02/03', 6],
        ],
        'IV. KIỂM ĐỊNH THIẾT BỊ NGHIÊM NGẶT ATVSLĐ' => [
            ['Cầu trục 3T', 'ĐVL-TĐ-17', 8],
            ['Cầu trục 5T', 'ĐVL-TĐ-18', 8],
            ['Pa lăng điện', 'ĐVL-TĐ-07', 8],
            ['Pa lăng điện', 'ĐVL-TĐ-08', 8],
        ],
    ];

    $rows = [];
    foreach ($sections as $section => $items) {
        preg_match('/\A([IVXLCDM]+)/u', $section, $match);
        $groupCode = $match[1] ?? '';
        if (!isset($sectionTypeIds[$groupCode])) {
            throw new RuntimeException("Không xác định được loại thiết bị cho nhóm $section.");
        }
        foreach ($items as $index => [$name, $symbol, $month]) {
            $rows[] = [
                'section' => $section,
                'stt' => (string)($index + 1),
                'ten' => $name,
                'ky_hieu' => $symbol,
                'so_may' => '',
                'hang' => 'VN',
                'noi' => 'KĐ',
                'month' => $month,
                'loaitb' => (string)$sectionTypeIds[$groupCode],
            ];
        }
    }
    return $rows;
}

/**
 * Nạp các thiết bị trong ảnh vào kế hoạch chính 2027; lần nhập lại cập nhật đúng 45 thiết bị này.
 * @return array{devices_new:int,devices_updated:int,plans_written:int}
 */
function keHoachPvtImport2027(PDO $db, ActivityLogger $logger, string $lockFile): array
{
    if (is_file($lockFile)) {
        throw new RuntimeException('Kế hoạch năm 2027 đang bị khóa.');
    }
    $limits = [];
    if ($db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
        $stmt = $db->query("SELECT TABLE_NAME, COLUMN_NAME, CHARACTER_MAXIMUM_LENGTH, CHARACTER_SET_NAME
            FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
            AND TABLE_NAME IN ('thietbihckd_iso', 'kehoach_kiemdinh_2026_iso')");
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $column) {
            if ($column['CHARACTER_MAXIMUM_LENGTH'] !== null) {
                $limits[$column['TABLE_NAME']][$column['COLUMN_NAME']] = [
                    (int)$column['CHARACTER_MAXIMUM_LENGTH'],
                    $column['CHARACTER_SET_NAME'],
                ];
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
                throw new RuntimeException("$table.$column vượt quá $max ký tự/byte.");
            }
        }
    };

    $db->beginTransaction();
    try {
        $requiredTypeIds = [19, 20, 21, 22];
        $placeholders = implode(', ', array_fill(0, count($requiredTypeIds), '?'));
        $type = $db->prepare("SELECT id FROM loai_thietbi_iso WHERE id IN ($placeholders)");
        $type->execute($requiredTypeIds);
        $availableTypeIds = array_map('intval', $type->fetchAll(PDO::FETCH_COLUMN));
        $missingTypeIds = array_diff($requiredTypeIds, $availableTypeIds);
        if ($missingTypeIds) {
            throw new RuntimeException('Thiếu loại thiết bị trong danh mục: ID ' . implode(', ', $missingTypeIds) . '.');
        }

        $find = $db->prepare('SELECT * FROM thietbihckd_iso WHERE mavattu = ?');
        $insert = $db->prepare("INSERT INTO thietbihckd_iso
            (mavattu, tenviettat, tenthietbi, somay, hangsx, bophansh, chusohuu, loaitb, thoihankd, ngayktnghiemthu, tlkt, danchuan)
            VALUES (?, ?, ?, ?, ?, 'PVT', 'Ban VTHC', ?, '12', '1970-01-01 00:00:00', '', 0)");
        $update = $db->prepare("UPDATE thietbihckd_iso
            SET tenviettat = ?, tenthietbi = ?, somay = ?, hangsx = ?, bophansh = 'PVT', chusohuu = 'Ban VTHC', loaitb = ?
            WHERE stt = ?");
        $deletePlan = $db->prepare('DELETE FROM kehoach_kiemdinh_2026_iso WHERE stt = ? AND nam_kehoach = 2027');
        $insertPlan = $db->prepare("INSERT INTO kehoach_kiemdinh_2026_iso
            (stt, ten_thietbi, ky_hieu, hang_sanxuat, so_may, thang_thuchien, thang_dot2, donvi_thuchien, ghichu, nam_kehoach)
            VALUES (?, ?, ?, ?, ?, ?, NULL, ?, ?, 2027)");
        $summary = ['devices_new' => 0, 'devices_updated' => 0, 'plans_written' => 0];

        foreach (keHoachPvtImageRows() as $row) {
            preg_match('/\A([IVXLCDM]+)/u', $row['section'], $match);
            $groupCode = $match[1] ?? 'PVT';
            $code = 'PVT-HC27-' . $groupCode . '-' . $row['stt'];
            $device = [
                'mavattu' => $code,
                'tenviettat' => $row['ky_hieu'],
                'tenthietbi' => $row['ten'],
                'somay' => $row['so_may'],
                'hangsx' => $row['hang'],
                'bophansh' => 'PVT',
                'chusohuu' => 'Ban VTHC',
                'loaitb' => $row['loaitb'],
            ];
            $plan = [
                'ten_thietbi' => $row['ten'],
                'ky_hieu' => $row['ky_hieu'],
                'hang_sanxuat' => $row['hang'],
                'so_may' => $row['so_may'],
                'donvi_thuchien' => $row['noi'],
                'ghichu' => 'Mã vật tư: ' . $code . ' - Chủ sở hữu: Ban VTHC',
            ];
            $checkLengths('thietbihckd_iso', $device);
            $checkLengths('kehoach_kiemdinh_2026_iso', $plan);

            $find->execute([$code]);
            $existing = $find->fetchAll(PDO::FETCH_ASSOC);
            if (count($existing) > 1) {
                throw new RuntimeException("Mã import $code bị trùng trong danh mục thiết bị.");
            }
            if ($existing) {
                if (strtoupper(trim((string)$existing[0]['bophansh'])) !== 'PVT') {
                    throw new RuntimeException("Mã import $code đã được dùng cho bộ phận khác.");
                }
                $stt = (int)$existing[0]['stt'];
                $update->execute([$device['tenviettat'], $device['tenthietbi'], $device['somay'], $device['hangsx'], $device['loaitb'], $stt]);
                $summary['devices_updated']++;
            } else {
                $insert->execute([$code, $device['tenviettat'], $device['tenthietbi'], $device['somay'], $device['hangsx'], $device['loaitb']]);
                $stt = (int)$db->lastInsertId();
                if ($stt <= 0) {
                    throw new RuntimeException("Không lấy được mã thiết bị $code.");
                }
                $summary['devices_new']++;
            }
            $logger->log('thietbihckd_iso', $existing ? 'UPDATE' : 'INSERT', $stt, $existing[0] ?? null, $device);

            $deletePlan->execute([$stt]);
            $insertPlan->execute([
                $stt, $row['ten'], $row['ky_hieu'], $row['hang'], $row['so_may'], $row['month'],
                $row['noi'], $plan['ghichu'],
            ]);
            $summary['plans_written']++;
        }
        if (is_file($lockFile)) {
            throw new RuntimeException('Kế hoạch năm 2027 đã bị khóa trong khi nạp dữ liệu.');
        }
        $logger->log('kehoach_kiemdinh_2026_iso', 'IMPORT', null, null, ['nam_kehoach' => 2027] + $summary);
        $db->commit();
        return $summary;
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $e;
    }
}
