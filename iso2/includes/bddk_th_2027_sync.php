<?php
declare(strict_types=1);

require_once __DIR__ . '/bddk_temp_match.php';
require_once __DIR__ . '/../controllers/KeHoachBaoDuongNamTiepController.php';

function bddkThInScope(array $device): bool
{
    return in_array(strtoupper(trim((string)$device['madv'])), ['TH', 'CNC', 'DVLTH'], true);
}

function bddkThHasName(array $device, string $name): bool
{
    $name = mb_strtoupper($name, 'UTF-8');
    foreach (['tenvt', 'mavt'] as $field) {
        if (mb_strtoupper(trim((string)($device[$field] ?? '')), 'UTF-8') === $name) {
            return true;
        }
    }
    return false;
}

/**
 * Chuẩn bị hoặc thực hiện đồng bộ; mã xác nhận ràng buộc vào dữ liệu đã xem trước.
 */
function bddkTh2027Sync(PDO $db, ?string $confirmation = null): array
{
    $mysql = $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
    if ($mysql) {
        $stmt = $db->query(
            "SELECT TABLE_NAME, ENGINE FROM INFORMATION_SCHEMA.TABLES
             WHERE TABLE_SCHEMA = DATABASE()
             AND TABLE_NAME IN ('import_temp_bddk', 'thietbi_iso', 'ke_hoach_bao_duong_dinh_ky_iso', 'baoduong_dinhky_chitiet_iso')"
        );
        $engines = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $table) {
            $engines[$table['TABLE_NAME']] = strtoupper((string)$table['ENGINE']);
        }
        foreach (['import_temp_bddk', 'thietbi_iso', 'ke_hoach_bao_duong_dinh_ky_iso', 'baoduong_dinhky_chitiet_iso'] as $table) {
            if (($engines[$table] ?? '') !== 'INNODB') {
                throw new RuntimeException("Bảng {$table} không tồn tại hoặc không dùng InnoDB; không thể đảm bảo rollback.");
            }
        }
        $db->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');
    }

    $db->beginTransaction();
    try {
        $lock = $mysql ? ' FOR UPDATE' : '';
        // Cùng thứ tự với loadBddkTempRows() của danh sách.
        $source = $db->query('SELECT * FROM import_temp_bddk ORDER BY CASE WHEN stt IS NULL THEN 1 ELSE 0 END, stt, id' . $lock)->fetchAll(PDO::FETCH_ASSOC);
        $devices = $db->query('SELECT * FROM thietbi_iso ORDER BY stt' . $lock)->fetchAll(PDO::FETCH_ASSOC);
        // Cùng thứ tự với danh sách 2027 vì S/N trùng được nhận STT theo dòng đứng trước.
        $plans = $db->query('SELECT * FROM ke_hoach_bao_duong_dinh_ky_iso WHERE nam IN (2026, 2027) ORDER BY ten_thietbi, so_serial, id' . $lock)->fetchAll(PDO::FETCH_ASSOC);
        $details = $db->query('SELECT kehoach_id FROM baoduong_dinhky_chitiet_iso ORDER BY kehoach_id' . $lock)->fetchAll(PDO::FETCH_COLUMN);
        $token = hash('sha256', serialize([$source, $devices, $plans, $details]));
        if ($confirmation !== null && !hash_equals($token, $confirmation)) {
            throw new RuntimeException('Dữ liệu đã thay đổi sau khi xem trước hoặc mã xác nhận không hợp lệ. Hãy xem trước lại.');
        }
        if ($source === []) {
            throw new RuntimeException('Bảng tạm không có dữ liệu.');
        }

        $serialCounts = [];
        foreach ($source as $row) {
            $rawSerial = (string)$row['so_serial'];
            $serial = mb_check_encoding($rawSerial, 'UTF-8') ? mb_strtoupper(trim($rawSerial), 'UTF-8') : '';
            if ($serial !== '') {
                $serialCounts[$serial] = ($serialCounts[$serial] ?? 0) + 1;
            }
        }

        $devicesById = [];
        $devicesBySerial = [];
        foreach ($devices as $device) {
            $id = (int)$device['stt'];
            $devicesById[$id] = $device;
            if (!mb_check_encoding((string)$device['somay'], 'UTF-8')) {
                throw new RuntimeException("S/N của thiết bị ID {$id} không phải UTF-8 hợp lệ; cần kiểm tra trước khi đồng bộ.");
            }
            $serial = bddkTempSerialKey($device['somay']);
            if ($serial !== '') {
                $devicesBySerial[$serial][$id] = $device;
            }
        }
        $plansByDevice = [];
        $plansBySerial = [];
        foreach ($plans as $plan) {
            $id = (int)$plan['thietbi_id'];
            $plansByDevice[$id][] = $plan;
            if (!mb_check_encoding((string)$plan['so_serial'], 'UTF-8')) {
                throw new RuntimeException('S/N của kế hoạch ID ' . (int)$plan['id'] . ' không phải UTF-8 hợp lệ; cần kiểm tra trước khi đồng bộ.');
            }
            $serial = bddkTempSerialKey($plan['so_serial']);
            if ($serial !== '') {
                $plansBySerial[$serial][] = $plan;
            }
        }
        $protected = array_fill_keys(array_map('intval', $details), true);

        $listPlans = [2026 => [], 2027 => []];
        $listProtected = $protected;
        foreach ($plans as $plan) {
            $device = $devicesById[(int)$plan['thietbi_id']] ?? null;
            if ($device !== null && bddkThInScope($device)) {
                $listPlans[(int)$plan['nam']][] = $plan;
            }
            if (!empty($plan['hososcbd_id']) || !empty($plan['hososcbd_doi_id'])) {
                $listProtected[(int)$plan['id']] = true;
            }
        }
        $listRows = KeHoachBaoDuongNamTiepController::pairRows($listPlans[2026], $listPlans[2027], $listProtected);
        $listRowByTemp = [];
        $claimed = [];
        foreach (bddkTempAssign($listRows, $source) as $listIndex => $tempIndex) {
            $listRow = $listRows[$listIndex];
            $listRowByTemp[$tempIndex] = $listRow;
            $claimed[bddkTempRowSerialKey($listRow)][(int)($listRow['plan'] ?? $listRow['ref'])['thietbi_id']] = true;
        }
        $nameCounts = [];
        foreach ($source as $row) {
            $key = bddkTempSerialKey($row['so_serial']) . "\0" . bddkTempNameKey($row['ten_thietbi']);
            $nameCounts[$key] = ($nameCounts[$key] ?? 0) + 1;
        }
        $actions = [];
        $results = [];
        $summary = ['update' => 0, 'plan_new' => 0, 'device_new' => 0, 'skip' => 0];

        foreach ($source as $tempIndex => $row) {
            $invalidField = null;
            foreach (['ten_thietbi', 'so_serial', 'nam_sx', 'donvi_lam_chinh', 'donvi_lam_phu',
                'qui_1', 'qui_2', 'qui_3', 'qui_4', 'ghi_chu'] as $field) {
                if (!mb_check_encoding((string)$row[$field], 'UTF-8')) {
                    $invalidField = $field;
                    break;
                }
            }
            $rawSerial = (string)$row['so_serial'];
            $serial = mb_check_encoding($rawSerial, 'UTF-8') ? bddkTempSerialKey($rawSerial) : '';
            $duplicateKey = mb_check_encoding($rawSerial, 'UTF-8') ? mb_strtoupper(trim($rawSerial), 'UTF-8') : '';
            $name = trim((string)$row['ten_thietbi']);
            $stt = $row['stt'];
            $reason = '';
            $quarters = [];
            foreach (range(1, 4) as $quarter) {
                $value = trim((string)$row['qui_' . $quarter]);
                if (mb_check_encoding($value, 'UTF-8')) {
                    $value = mb_strtoupper($value, 'UTF-8');
                }
                if (!in_array($value, ['', 'TO', 'TP'], true)) {
                    $reason = "Ký hiệu quý {$quarter} không hợp lệ: {$value}";
                }
                $quarters['qui_' . $quarter] = $value;
            }
            $listRow = $listRowByTemp[$tempIndex] ?? null;
            $repeatedName = ($nameCounts[bddkTempSerialKey($rawSerial) . "\0" . bddkTempNameKey($name)] ?? 0) > 1;
            $year = trim((string)$row['nam_sx']);
            if ($stt === null || $name === '' || $serial === '') {
                $reason = 'Thiếu STT, tên thiết bị hoặc S/N.';
            } elseif ($listRow === null && $repeatedName) {
                $reason = 'Tên và S/N trùng trong bảng tạm, không có dòng tương ứng trong danh sách.';
            } elseif ($year !== '' && !preg_match('/\A[1-9][0-9]{3}\z/D', $year)) {
                $reason = 'Năm SX không hợp lệ.';
            }

            $device = null;
            $note = ($serialCounts[$duplicateKey] ?? 0) > 1 ? 'S/N trùng trong bảng tạm; hãy đối chiếu tên trước khi ghi.' : '';
            if ($listRow !== null) {
                // Đúng dòng đang mang STT này trên danh sách.
                $listPlan = $listRow['plan'] ?? $listRow['ref'];
                $device = $devicesById[(int)$listPlan['thietbi_id']];
                $matchedName = (string)$listPlan['ten_thietbi'];
            } else {
                $candidates = [];
                $outside = [];
                foreach ($devicesBySerial[$serial] ?? [] as $id => $candidate) {
                    if (bddkThInScope($candidate)) {
                        $candidates[$id] = $candidate;
                    } else {
                        $outside[$id] = $candidate;
                    }
                }
                foreach ($plansBySerial[$serial] ?? [] as $plan) {
                    $deviceId = (int)$plan['thietbi_id'];
                    if (!isset($devicesById[$deviceId])) {
                        $reason = 'Kế hoạch cùng S/N chưa liên kết thiết bị hợp lệ.';
                    } elseif (bddkThInScope($devicesById[$deviceId])) {
                        $candidates[$deviceId] = $devicesById[$deviceId];
                    }
                }
                // Thiết bị đã thuộc dòng bảng tạm khác cùng S/N thì không dùng lại.
                $candidates = array_diff_key($candidates, $claimed[$serial] ?? []);
                $sameName = static fn(array $candidate): bool => bddkThHasName($candidate, $name);
                if (count($candidates) > 1) {
                    $named = array_filter($candidates, $sameName);
                    if (count($named) === 1) {
                        $candidates = $named;
                    } else {
                        $reason = 'Nhiều thiết bị TH/CNC/DVLTH cùng S/N, không xác định được theo tên.';
                    }
                }
                $device = count($candidates) === 1 ? reset($candidates) : null;
                if ($candidates === [] && $outside !== []) {
                    if (array_filter($outside, $sameName) !== []) {
                        $reason = 'Thiết bị cùng tên và S/N đang thuộc đơn vị ngoài TH/CNC/DVLTH.';
                    } else {
                        $note = 'S/N này cũng có ở thiết bị khác tên thuộc đơn vị khác.';
                    }
                }
                $matchedName = (string)($device['tenvt'] ?? '');
                if ($device !== null && ($plansByDevice[(int)$device['stt']] ?? []) !== []) {
                    $reason = 'S/N bảng tạm không khớp dòng kế hoạch của thiết bị trong danh sách 2027.';
                }
            }

            $targetPlans = [];
            if ($device !== null) {
                foreach ($plansByDevice[(int)$device['stt']] ?? [] as $plan) {
                    if ((int)$plan['nam'] === 2027) {
                        $targetPlans[] = $plan;
                    }
                }
            }
            if (count($targetPlans) > 1) {
                $reason = 'Thiết bị có nhiều dòng kế hoạch 2027; cần kiểm tra thủ công.';
            }
            $plan = count($targetPlans) === 1 ? $targetPlans[0] : null;
            if ($listRow !== null && $listRow['plan'] === null && $targetPlans !== []) {
                $reason = 'Thiết bị đã có kế hoạch 2027 ở dòng khác trong danh sách.';
            }
            if ($plan !== null) {
                if (isset($protected[(int)$plan['id']]) || !empty($plan['hososcbd_id']) || !empty($plan['hososcbd_doi_id'])
                    || !empty($plan['qui_1_hoantat']) || !empty($plan['qui_2_hoantat'])
                    || !empty($plan['qui_3_hoantat']) || !empty($plan['qui_4_hoantat'])) {
                    $reason = 'Kế hoạch đã có thực hiện hoặc liên kết hồ sơ.';
                }
                foreach (range(1, 4) as $quarter) {
                    if (!mb_check_encoding((string)($plan['qui_' . $quarter] ?? ''), 'UTF-8')) {
                        $reason = "Kế hoạch có dữ liệu quý {$quarter} không phải UTF-8 hợp lệ.";
                    }
                }
            }
            if ($invalidField !== null) {
                $reason = "Bảng tạm có dữ liệu không phải UTF-8 hợp lệ (cột {$invalidField}).";
            }

            $type = $reason !== '' ? 'skip' : ($plan !== null ? 'update' : ($device !== null ? 'plan_new' : 'device_new'));
            $summary[$type]++;
            $oldQuarters = [];
            foreach (range(1, 4) as $quarter) {
                $oldQuarters[] = (string)($plan['qui_' . $quarter] ?? '');
            }
            $results[] = [
                'stt' => $stt, 'ten_thietbi' => $name, 'so_serial' => (string)$row['so_serial'],
                'device_id' => $device['stt'] ?? null, 'plan_id' => $plan['id'] ?? null,
                'old_quarters' => $oldQuarters, 'new_quarters' => array_values($quarters),
                'nam_sx' => $year,
                'donvi_lam_chinh' => (string)$row['donvi_lam_chinh'],
                'donvi_lam_phu' => (string)$row['donvi_lam_phu'],
                'ghi_chu' => (string)$row['ghi_chu'],
                'ten_ghep' => $matchedName,
                'action' => $type, 'reason' => $reason, 'note' => $note,
            ];
            if ($type !== 'skip') {
                $resultIndex = count($results) - 1;
                $actions[] = compact('type', 'row', 'device', 'plan', 'quarters', 'year', 'resultIndex');
            }
        }

        $deviceClaims = [];
        foreach ($actions as $action) {
            $deviceId = (int)($action['device']['stt'] ?? 0);
            if ($deviceId > 0) {
                $deviceClaims[$deviceId] = ($deviceClaims[$deviceId] ?? 0) + 1;
            }
        }
        foreach ($actions as $index => $action) {
            $deviceId = (int)($action['device']['stt'] ?? 0);
            if ($deviceId > 0 && $deviceClaims[$deviceId] > 1) {
                $summary[$action['type']]--;
                $summary['skip']++;
                $results[$action['resultIndex']]['action'] = 'skip';
                $results[$action['resultIndex']]['reason'] = 'Nhiều dòng bảng tạm cùng khớp một thiết bị.';
                unset($actions[$index]);
            }
        }

        if ($confirmation !== null) {
            foreach ($actions as $action) {
                bddkTh2027ApplyAction($db, $action);
            }
            $db->commit();
        } else {
            $db->rollBack();
        }
        return ['token' => $token, 'summary' => $summary, 'rows' => $results];
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $e;
    }
}

function bddkTh2027ApplyAction(PDO $db, array $action): void
{
    $row = $action['row'];
    $quarters = $action['quarters'];
    if ($action['type'] === 'update') {
        $stmt = $db->prepare(
            'UPDATE ke_hoach_bao_duong_dinh_ky_iso SET qui_1 = ?, qui_2 = ?, qui_3 = ?, qui_4 = ?
             WHERE id = ? AND nam = 2027'
        );
        $stmt->execute([...array_values($quarters), (int)$action['plan']['id']]);
        $stmt = $db->prepare('SELECT qui_1, qui_2, qui_3, qui_4 FROM ke_hoach_bao_duong_dinh_ky_iso WHERE id = ? AND nam = 2027');
        $stmt->execute([(int)$action['plan']['id']]);
        if ($stmt->fetch(PDO::FETCH_NUM) !== array_values($quarters)) {
            throw new RuntimeException('Không lưu đầy đủ các quý của kế hoạch ID ' . $action['plan']['id'] . '.');
        }
        return;
    }

    $deviceId = (int)($action['device']['stt'] ?? 0);
    if ($action['type'] === 'device_new') {
        $name = trim((string)$row['ten_thietbi']);
        $serial = trim((string)$row['so_serial']);
        $mavt = $name;
        $findCode = $db->prepare('SELECT COUNT(*) FROM thietbi_iso WHERE mavt = ? AND somay = ? AND model = ?');
        for ($number = 0; ; $number++) {
            if ($number > 100) {
                throw new RuntimeException("Không tạo được mã vật tư duy nhất cho S/N {$serial}.");
            }
            $mavt = $name . ($number === 0 ? '' : '-' . $number);
            $findCode->execute([$mavt, $serial, '']);
            if ((int)$findCode->fetchColumn() === 0) {
                break;
            }
        }
        $stmt = $db->prepare(
            'INSERT INTO thietbi_iso (mavt, tenvt, somay, model, homay, dienap, thongtincb, loaidau, mucdau, madv, bdtime, ngayktsd, tlkt, hosomay, mamay)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([$mavt, $name, $serial, '', '', '', '', '', '', 'TH', 0,
            $action['year'] === '' ? '1970-01-01' : $action['year'] . '-01-01', '', '', $mavt . '-' . $serial]);
        $deviceId = (int)$db->lastInsertId();
        if ($deviceId <= 0) {
            throw new RuntimeException("Không lấy được ID thiết bị mới S/N {$serial}.");
        }
        $stmt = $db->prepare('SELECT mavt, tenvt, somay, madv, mamay FROM thietbi_iso WHERE stt = ?');
        $stmt->execute([$deviceId]);
        $saved = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$saved || $saved['mavt'] !== $mavt || $saved['tenvt'] !== $name || $saved['somay'] !== $serial
            || $saved['madv'] !== 'TH' || $saved['mamay'] !== $mavt . '-' . $serial) {
            throw new RuntimeException("Không lưu đầy đủ thông tin thiết bị S/N {$serial}; kiểm tra độ dài cột.");
        }
    }

    $stmt = $db->prepare(
        'INSERT INTO ke_hoach_bao_duong_dinh_ky_iso
         (thietbi_id, nam, ten_thietbi, so_serial, nhomsc, qui_1, qui_2, qui_3, qui_4, donvi_lam_chinh, donvi_lam_phu, ghi_chu, created_by)
         VALUES (?, 2027, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $values = [$deviceId, trim((string)$row['ten_thietbi']), trim((string)$row['so_serial']), '',
        ...array_values($quarters), trim((string)$row['donvi_lam_chinh']), trim((string)$row['donvi_lam_phu']),
        trim((string)$row['ghi_chu']), 'bddk_th_2027_sync'];
    $stmt->execute($values);
    $id = (int)$db->lastInsertId();
    if ($id <= 0) {
        throw new RuntimeException('Không lấy được ID kế hoạch mới.');
    }
    $stmt = $db->prepare('SELECT thietbi_id, ten_thietbi, so_serial, qui_1, qui_2, qui_3, qui_4, donvi_lam_chinh, donvi_lam_phu, ghi_chu FROM ke_hoach_bao_duong_dinh_ky_iso WHERE id = ?');
    $stmt->execute([$id]);
    $saved = $stmt->fetch(PDO::FETCH_NUM);
    $expected = [$values[0], $values[1], $values[2], ...array_values($quarters), $values[8], $values[9], $values[10]];
    if (!$saved || array_map('strval', $saved) !== array_map('strval', $expected)) {
        throw new RuntimeException('Không lưu đầy đủ thông tin kế hoạch mới; kiểm tra độ dài cột.');
    }
}
