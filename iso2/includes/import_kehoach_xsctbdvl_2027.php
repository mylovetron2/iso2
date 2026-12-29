<?php
declare(strict_types=1);

/**
 * Dữ liệu XSCTBĐVL chép từ importThanh1.png và importThanh2.png (ảnh không có STT 10).
 * Ký hiệu LT/VC là hai cột không có tiêu đề trong ảnh.
 *
 * @return array<int, array{group:string,no:string,name:string,symbol:string,maker:string,place:string,mark:string,months:int[]}>
 */
function xsctbdvl2027Rows(): array
{
    $source = [
        'Thiết Bị Áp Lực' => [
            [1, 'Bình khí nén 0810018BL', 'ATK-CP-02', 'BOGE', 'KĐ/ ĐVL', 'VC', [2, 3]],
            [2, 'Bình khí nén INGERSOLL RAND 85L (070038BL)', 'ATK-CP-06', 'Taiwan', 'KĐ/ ĐVL', 'LT', [11, 12]],
            [3, 'Bình khí nén INGERSOLL RAND 85L (070038BL)', 'ATK-CP-08', 'Taiwan', 'KĐ/ ĐVL', 'LT', [11, 12]],
            [4, 'Bình khí nén Porter 2961648501', 'ATK-CP-12', 'USA', 'KĐ/ ĐVL', 'LT', [10, 11]],
            [5, 'Bình khí nén Porter 2961763761', 'ATK-CP-11', 'USA', 'KĐ/ ĐVL', 'LT', [10, 11]],
            [6, 'Bình khí nén AIRCOM CPRD 12070 NS59SMT', 'ATK-CP-13', 'Taiwan', 'KĐ/ ĐVL', 'LT', [2, 3]],
            [7, 'Bình khí nén FUSHENG FVA – 30II (245L)', 'ATK-CP-10', 'Taiwan', 'KĐ/ ĐVL', 'VC', [10, 11]],
            [8, 'Bình khí nén Ingersoll S3B2S', 'ATK-CP-14', 'Taiwan', 'KĐ/ ĐVL', '', [5, 6]],
            [9, 'Bình khí nén FUSHENG 305L', 'ATK-CP-15', 'Vietnam', 'KĐ/ ĐVL', 'VC', [2, 3]],
        ],
        'Kiểm Định Thiết Bị Nâng Hạ' => [
            [11, 'Container VC', 'CK-CON-01', '', 'KĐ', 'VC', [3]],
            [12, 'Cáp xich', 'CK-CSL-01', '', 'KĐ', 'LT', [3]],
            [13, 'Cáp xich', 'CK-CSL-02', '', 'KĐ', 'LT', [3]],
            [14, 'Cáp vải 2M-3T( SL=2)', '', '', 'KĐ', 'LT', [3]],
            [15, 'Cáp vải 6M-10T( SL=2)', '', '', 'KĐ', 'LT', [3]],
            [16, 'Mani 9,5 ( SL=7)', '', '', 'KĐ', 'LT', [3]],
            [17, 'Ma ni 4.75T ( SL=4)', '', '', '', '', [3]],
            [18, 'Ma ni 6.5T ( SL=8)', '', '', 'KĐ', 'LT', [3]],
            [19, 'Mani 12T ( SL=4)', '', '', 'KĐ', 'LT', [3]],
            [20, 'Ma ni 30T( SL=2)', '', '', 'KĐ', 'LT', [3]],
            [21, 'Đai AT ( SL=2)', '', '', 'KĐ', 'LT', [3]],
            [22, 'Cầu trục khu vực thử nhiệt độ, áp suất cao', 'ĐVL-TD-01', '', 'DVN/KĐ', 'LT', [2]],
            [23, 'Cầu trục khu vực thử nhiệt độ, áp suất cao', 'ĐVL-TD-02', '', 'DVN/KĐ', 'LT', [3]],
            [24, 'Cầu trục khu vực SC&CC ĐT', 'ĐVL-TD-06', '', 'DVN/KĐ', 'LT', [12]],
            [25, 'Cầu trục khu vực CAM', 'ĐVL-TD-03', '', 'DVN/KĐ', 'LT', [2, 3]],
            [26, 'Pa lăng điện', 'ĐVL-TD-10', '', 'DVN/KĐ', 'LT', [12]],
            [27, 'Cầu trục giếng chuẩn đất đá', 'ĐVL-TD-12', '', 'DVN/KĐ', 'LT', [12]],
            [28, 'Cầu trục 2 dầm 10T', 'ĐVL-TD-14', '', 'DVN/KĐ', 'LT', [8]],
        ],
    ];

    $rows = [];
    foreach ($source as $group => $items) {
        foreach ($items as [$no, $name, $symbol, $maker, $place, $mark, $months]) {
            $no = (string)$no;
            $rows[] = compact('group', 'no', 'name', 'symbol', 'maker', 'place', 'mark', 'months');
        }
    }
    return $rows;
}

/** Các số hiệu có trong một ô (vd "CP-02/ ATK-CP-02&ATK-CP-02.1"), bỏ khác biệt hoa thường, khoảng trắng, Đ/D. */
function xsctbdvl2027Codes(string ...$values): array
{
    $codes = [];
    foreach ($values as $value) {
        foreach (preg_split('~[/&(),;]+~u', $value) ?: [] as $part) {
            $code = str_replace('Đ', 'D', mb_strtoupper((string)preg_replace('/\s+/u', '', $part), 'UTF-8'));
            if ($code !== '') {
                $codes[$code] = true;
            }
        }
    }
    return array_keys($codes);
}

/**
 * Thêm thiết bị và kế hoạch 2027 trong ảnh cho đơn vị XCK. Thiết bị đã nạp trước đó hoặc đã có ở XCK / XSCTBĐVL
 * (cùng số hiệu, hoặc cùng tên nếu ảnh không ghi số hiệu) được chuyển sang XCK, chỉ thêm kế hoạch khi chưa có.
 *
 * @return array{summary:array<string,int>,rows:array<int,array>}
 */
function xsctbdvl2027Import(PDO $db, bool $apply, string $lockFile): array
{
    if (is_file($lockFile)) {
        throw new RuntimeException('Kế hoạch năm 2027 đang bị khóa.');
    }
    $unit = 'XCK';
    $result = ['summary' => ['groups_new' => 0, 'devices_new' => 0, 'devices_existing' => 0, 'devices_updated' => 0,
        'plans_new' => 0, 'plans_existing' => 0, 'skipped' => 0], 'rows' => []];

    $db->beginTransaction();
    try {
        $suffix = $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
        $lastId = (int)$db->query('SELECT id FROM loai_thietbi_iso ORDER BY id DESC LIMIT 1' . $suffix)->fetchColumn();
        $findGroup = $db->prepare('SELECT id FROM loai_thietbi_iso WHERE ten_loai = ?');
        $insertGroup = $db->prepare('INSERT INTO loai_thietbi_iso (id, ten_loai) VALUES (?, ?)');
        $groupIds = [];
        foreach (array_unique(array_column(xsctbdvl2027Rows(), 'group')) as $group) {
            $findGroup->execute([$group]);
            $id = $findGroup->fetchColumn();
            if ($id === false) {
                $id = ++$lastId;
                $insertGroup->execute([$id, $group]);
                $result['summary']['groups_new']++;
            }
            $groupIds[$group] = (int)$id;
        }

        $devices = $db->query('SELECT stt, mavattu, tenviettat, tenthietbi, somay, hangsx, bophansh, chusohuu FROM thietbihckd_iso')
            ->fetchAll(PDO::FETCH_ASSOC);
        // Thiết bị có sẵn trước lần nạp đầu chỉ nhận ra được qua mã import trong ghi chú kế hoạch.
        $imported = [];
        foreach ($db->query("SELECT stt, ghichu FROM kehoach_kiemdinh_2026_iso
                WHERE nam_kehoach = 2027 AND ghichu LIKE '%XSCT-HC27-%'")->fetchAll(PDO::FETCH_ASSOC) as $plan) {
            if (preg_match('/XSCT-HC27-\d+/', (string)$plan['ghichu'], $m)) {
                $imported[$m[0]][(int)$plan['stt']] = true;
            }
        }
        $updateDevice = $db->prepare('UPDATE thietbihckd_iso SET bophansh = ?, chusohuu = ? WHERE stt = ?');
        $updateNote = $db->prepare('UPDATE kehoach_kiemdinh_2026_iso SET ghichu = REPLACE(REPLACE(ghichu, ?, ?), ?, ?)
            WHERE stt = ? AND nam_kehoach = 2027');
        $insertDevice = $db->prepare('INSERT INTO thietbihckd_iso (mavattu, tenviettat, tenthietbi, somay, hangsx, bophansh, chusohuu, loaitb, thoihankd, ngayktnghiemthu, tlkt, danchuan) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $findPlan = $db->prepare('SELECT COUNT(*) FROM kehoach_kiemdinh_2026_iso WHERE stt = ? AND nam_kehoach = 2027');
        $insertPlan = $db->prepare('INSERT INTO kehoach_kiemdinh_2026_iso (stt, ten_thietbi, ky_hieu, hang_sanxuat, so_may, thang_thuchien, thang_dot2, donvi_thuchien, ghichu, nam_kehoach) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 2027)');
        $nameKey = static fn($v): string => mb_strtoupper((string)preg_replace('/\s+/u', '', (string)$v), 'UTF-8');

        foreach (xsctbdvl2027Rows() as $row) {
            $code = 'XSCT-HC27-' . $row['no'];
            $wanted = xsctbdvl2027Codes($row['symbol']);
            $marked = $matches = $elsewhere = [];
            foreach ($devices as $device) {
                if ($device['mavattu'] === $code || isset($imported[$code][(int)$device['stt']])) {
                    $marked[] = $device;
                    continue;
                }
                $team = mb_strtoupper(trim((string)$device['bophansh']), 'UTF-8');
                $sameTeam = in_array($team, [$unit, 'XSCTBĐVL', 'XSCTBDVL'], true);
                $sameCode = $wanted !== [] && array_intersect($wanted, xsctbdvl2027Codes(
                    (string)$device['tenviettat'], (string)$device['somay'], (string)$device['mavattu']
                )) !== [];
                if ($sameTeam && ($sameCode
                        || ($wanted === [] && $nameKey($device['tenthietbi']) === $nameKey($row['name'])))) {
                    $matches[] = $device;
                } elseif (!$sameTeam && $sameCode) {
                    $elsewhere[$team] = true;
                }
            }
            $matches = $marked ?: $matches;

            if (count($matches) > 1) {
                $result['summary']['skipped']++;
                $result['rows'][] = [$row['no'], $row['name'], $row['symbol'], implode(', ', $row['months']),
                    'Bỏ qua: trùng nhiều thiết bị (STT ' . implode(', ', array_column($matches, 'stt')) . '), cần kiểm tra'];
                continue;
            }
            if ($matches) {
                $device = $matches[0];
                $status = 'Đã có thiết bị STT ' . $device['stt'];
                $result['summary']['devices_existing']++;
                if (trim((string)$device['bophansh']) !== $unit || trim((string)$device['chusohuu']) !== $unit) {
                    $updateDevice->execute([$unit, $unit, $device['stt']]);
                    $status .= ', chuyển sang ' . $unit;
                    $result['summary']['devices_updated']++;
                }
                $updateNote->execute(['Chủ sở hữu: XSCTBĐVL', 'Chủ sở hữu: ' . $unit,
                    'Chủ sở hữu: XSCTBDVL', 'Chủ sở hữu: ' . $unit, $device['stt']]);
            } else {
                $device = ['tenthietbi' => $row['name'], 'tenviettat' => $row['symbol'], 'hangsx' => $row['maker'], 'somay' => ''];
                $insertDevice->execute([$code, $row['symbol'], $row['name'], '', $row['maker'], $unit, $unit,
                    (string)$groupIds[$row['group']], '12', '1970-01-01 00:00:00', '', 0]);
                $device['stt'] = (int)$db->lastInsertId();
                if ($device['stt'] <= 0) {
                    throw new RuntimeException("Không lấy được ID của thiết bị $code.");
                }
                $status = 'Thiết bị mới';
                if ($elsewhere) {
                    $status .= ' (cùng số hiệu đang có ở ' . implode(', ', array_keys($elsewhere)) . ')';
                }
                $result['summary']['devices_new']++;
            }

            $findPlan->execute([$device['stt']]);
            if ((int)$findPlan->fetchColumn() > 0) {
                $status .= '; giữ kế hoạch 2027 đang có';
                $result['summary']['plans_existing']++;
            } else {
                $note = 'Mã import: ' . $code . ' - Chủ sở hữu: ' . $unit . ($row['mark'] !== '' ? ' - ' . $row['mark'] : '');
                $insertPlan->execute([$device['stt'], $device['tenthietbi'], (string)$device['tenviettat'],
                    (string)$device['hangsx'], (string)$device['somay'], $row['months'][0], $row['months'][1] ?? null,
                    $row['place'], $note]);
                $status .= '; thêm kế hoạch';
                $result['summary']['plans_new']++;
            }
            $result['rows'][] = [$row['no'], $row['name'], $row['symbol'], implode(', ', $row['months']), $status];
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
