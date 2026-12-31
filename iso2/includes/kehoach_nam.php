<?php
declare(strict_types=1);

const KEHOACH_NAM_MIN = 2000;
const KEHOACH_NAM_MAX = 2100;
const KEHOACH_MAX_PLAN_MONTHS = 2;

function kehoachEquipmentSearch(string $search): array
{
    $conditions = [];
    $params = [];
    foreach (['mavattu', 'tenthietbi', 'somay', 'chusohuu', 'tenviettat'] as $index => $column) {
        $param = ':search' . ($index + 1);
        $conditions[] = 't.' . $column . ' LIKE ' . $param;
        $params[$param] = '%' . $search . '%';
    }
    return ['(' . implode(' OR ', $conditions) . ')', $params];
}

function kehoachPrintMonths(array $months): array
{
    $result = [];
    foreach ($months as $value) {
        $month = (int)trim((string)$value);
        if ($month >= 1 && $month <= 12) {
            $result[$month] = true;
        }
    }
    return $result;
}

function kehoachPrintThreeMonthWindows(array $months): array
{
    $result = [];
    foreach (kehoachPrintMonths($months) as $month => $_) {
        for ($m = max(1, $month - 2); $m <= $month; $m++) {
            $result[$m] = true;
        }
    }
    ksort($result);
    return $result;
}

// Danh sách bộ phận (thietbihckd_iso.bophansh, viết hoa) mà người dùng có madv này được lập kế hoạch.
// TH, CNC và DVLTH (viết có dấu: ĐVLTH) đã gộp nên coi là một nhóm.
function kehoachTeamScope(string $madv): array
{
    $madv = strtoupper(trim($madv));
    if ($madv === '') {
        return [];
    }
    return in_array($madv, ['TH', 'CNC', 'DVLTH', 'ĐVLTH'], true) ? ['TH', 'CNC', 'DVLTH', 'ĐVLTH'] : [$madv];
}

// Danh sách bộ phận để hiển thị: DVLTH (không dấu) chỉ còn ĐVLTH
function kehoachNormalizeBoPhanList(array $list): array
{
    $result = [];
    foreach ($list as $value) {
        $value = trim((string)$value);
        if ($value === '') {
            continue;
        }
        $result[strtoupper($value) === 'DVLTH' ? 'ĐVLTH' : $value] = true;
    }
    return array_map('strval', array_keys($result));
}

// Các giá trị thietbihckd_iso.bophansh cần khớp khi lọc theo một bộ phận (ĐVLTH gồm cả DVLTH cũ)
function kehoachBoPhanMatchValues(string $value): array
{
    return strtoupper(trim($value)) === 'ĐVLTH' || strtoupper(trim($value)) === 'DVLTH' ? ['ĐVLTH', 'DVLTH'] : [$value];
}

function kehoachPrintBoPhanLabel(string $value): string
{
    $value = trim($value);
    switch (mb_strtoupper($value, 'UTF-8')) {
        case 'TV': return 'Đội Thử vỉa';
        case 'KTKT': return 'Đội Kiểm tra khai thác';
        case 'KHI': return 'Đội Carota Khí';
        case 'PVT': return 'Ban Vật tư-Hậu cần';
        case 'ĐVLTH':
        case 'DVLTH':
        case '__DVL_TONGHOP__': return 'Đội Địa vật lý Tổng hợp';
        case '__XDT_XCK__': return 'Xưởng sữa chữa thiết bị Địa vật lý';
        case '': return 'Kiểm Tra Khai Thác';
        default: return $value;
    }
}

function kehoachNormalizeYear($value): ?int
{
    if (!is_scalar($value) || !preg_match('/^\d{4}$/', trim((string)$value))) {
        return null;
    }
    $year = (int)$value;
    return ($year >= KEHOACH_NAM_MIN && $year <= KEHOACH_NAM_MAX) ? $year : null;
}

function kehoachPlanYears(PDO $db): array
{
    $years = $db->query(
        "SELECT DISTINCT nam_kehoach FROM kehoach_kiemdinh_2026_iso
         WHERE nam_kehoach IS NOT NULL ORDER BY nam_kehoach"
    )->fetchAll(PDO::FETCH_COLUMN);
    return array_values(array_filter(array_map('intval', $years), static fn(int $y): bool => kehoachNormalizeYear($y) !== null));
}

// Không chỉ định năm thì dùng năm gần nhất đã có kế hoạch; chưa có dữ liệu thì dùng năm hiện tại.
function kehoachResolveYear($requested, array $planYears): int
{
    $year = kehoachNormalizeYear($requested);
    if ($year !== null) {
        return $year;
    }
    return $planYears ? max($planYears) : (int)date('Y');
}

/**
 * Dựng kế hoạch năm mới từ kế hoạch năm trước và các tháng đã kiểm định năm trước.
 * Thiết bị có tháng kế hoạch năm trước: giữ tháng và nơi thực hiện.
 * Thiết bị không có tháng kế hoạch nhưng có kiểm định: lấy tháng đã kiểm định (tối đa 2 tháng đầu).
 *
 * @param array<int, array{stt:mixed,thang_thuchien:mixed,thang_dot2:mixed,donvi_thuchien:mixed}> $previousPlans
 * @param array<int|string, array<int|string>> $inspectedMonths stt => danh sách tháng
 * @return array<int, array{thang1:?int,thang2:?int,donvi:string,source:string}>
 */
function kehoachBuildNextYearPlans(array $previousPlans, array $inspectedMonths): array
{
    $normalizeMonths = static function (array $values): array {
        $months = [];
        foreach ($values as $value) {
            $month = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 12]]);
            if ($month !== false) {
                $months[$month] = $month;
            }
        }
        sort($months);
        return array_slice($months, 0, KEHOACH_MAX_PLAN_MONTHS);
    };

    $planned = [];
    foreach ($previousPlans as $row) {
        $stt = (int)$row['stt'];
        if ($stt <= 0) {
            continue;
        }
        $planned[$stt] ??= ['months' => [], 'donvi' => ''];
        $planned[$stt]['months'][] = $row['thang_thuchien'] ?? null;
        $planned[$stt]['months'][] = $row['thang_dot2'] ?? null;
        $donvi = trim((string)($row['donvi_thuchien'] ?? ''));
        if ($planned[$stt]['donvi'] === '' && $donvi !== '') {
            $planned[$stt]['donvi'] = $donvi;
        }
    }

    $result = [];
    foreach ($planned as $stt => $info) {
        $months = $normalizeMonths($info['months']);
        if ($months) {
            $result[$stt] = [
                'thang1' => $months[0],
                'thang2' => $months[1] ?? null,
                'donvi' => $info['donvi'],
                'source' => 'plan',
            ];
        }
    }

    foreach ($inspectedMonths as $stt => $values) {
        $stt = (int)$stt;
        if ($stt <= 0 || isset($result[$stt])) {
            continue;
        }
        $months = $normalizeMonths($values);
        if ($months) {
            $result[$stt] = [
                'thang1' => $months[0],
                'thang2' => $months[1] ?? null,
                'donvi' => $planned[$stt]['donvi'] ?? '',
                'source' => 'inspection',
            ];
        }
    }

    ksort($result);
    return $result;
}

/**
 * Tạo kế hoạch năm $toYear từ năm $fromYear. Thiết bị đã có kế hoạch ở năm đích được giữ nguyên.
 *
 * @return array{from_plan:int,from_inspection:int,skipped_existing:int,skipped_missing_device:int}
 */
function kehoachCopyYear(PDO $db, int $fromYear, int $toYear, ?ActivityLogger $logger = null): array
{
    if (kehoachNormalizeYear($fromYear) === null || kehoachNormalizeYear($toYear) === null || $fromYear === $toYear) {
        throw new InvalidArgumentException('Năm nguồn hoặc năm đích không hợp lệ.');
    }

    $db->beginTransaction();
    try {
        $stmt = $db->prepare("SELECT DISTINCT stt FROM kehoach_kiemdinh_2026_iso WHERE nam_kehoach = :nam AND stt IS NOT NULL");
        $stmt->execute([':nam' => $toYear]);
        $existing = array_flip(array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN)));

        $stmt = $db->prepare("SELECT stt, thang_thuchien, thang_dot2, donvi_thuchien
            FROM kehoach_kiemdinh_2026_iso WHERE nam_kehoach = :nam AND stt IS NOT NULL ORDER BY id");
        $stmt->execute([':nam' => $fromYear]);
        $previousPlans = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $stmt = $db->prepare("SELECT t.stt, MONTH(h.ngayhc) AS thang
            FROM thietbihckd_iso t
            JOIN hosohckd_iso h ON (h.thietbi_stt = t.stt OR (h.thietbi_stt IS NULL AND h.tenmay = t.mavattu))
            WHERE h.ngayhc >= :start AND h.ngayhc < :end
            GROUP BY t.stt, MONTH(h.ngayhc)
            ORDER BY t.stt, thang");
        $stmt->execute([':start' => sprintf('%04d-01-01', $fromYear), ':end' => sprintf('%04d-01-01', $fromYear + 1)]);
        $inspected = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $inspected[(int)$row['stt']][] = (int)$row['thang'];
        }

        $plans = kehoachBuildNextYearPlans($previousPlans, $inspected);
        $result = ['from_plan' => 0, 'from_inspection' => 0, 'skipped_existing' => 0, 'skipped_missing_device' => 0];

        $candidates = [];
        foreach ($plans as $stt => $plan) {
            if (isset($existing[$stt])) {
                $result['skipped_existing']++;
            } else {
                $candidates[$stt] = $plan;
            }
        }

        $devices = [];
        if ($candidates) {
            $ids = implode(',', array_map('intval', array_keys($candidates)));
            $stmt = $db->query("SELECT stt, tenthietbi, tenviettat, hangsx, somay, mavattu, chusohuu FROM thietbihckd_iso WHERE stt IN ($ids)");
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $device) {
                $devices[(int)$device['stt']] = $device;
            }
        }

        $insert = $db->prepare("INSERT INTO kehoach_kiemdinh_2026_iso
            (stt, ten_thietbi, ky_hieu, hang_sanxuat, so_may, thang_thuchien, thang_dot2, donvi_thuchien, ghichu, nam_kehoach)
            VALUES (:stt, :ten_thietbi, :ky_hieu, :hang_sanxuat, :so_may, :thang_thuchien, :thang_dot2, :donvi_thuchien, :ghichu, :nam)");
        foreach ($candidates as $stt => $plan) {
            $device = $devices[$stt] ?? null;
            if ($device === null) {
                $result['skipped_missing_device']++;
                continue;
            }
            $insert->execute([
                ':stt' => $stt,
                ':ten_thietbi' => $device['tenthietbi'],
                ':ky_hieu' => $device['tenviettat'] ?? '',
                ':hang_sanxuat' => $device['hangsx'] ?? '',
                ':so_may' => $device['somay'] ?? '',
                ':thang_thuchien' => $plan['thang1'],
                ':thang_dot2' => $plan['thang2'],
                ':donvi_thuchien' => $plan['donvi'],
                ':ghichu' => 'Mã vật tư: ' . ($device['mavattu'] ?? '') . ' - Chủ sở hữu: ' . ($device['chusohuu'] ?? ''),
                ':nam' => $toYear,
            ]);
            $result[$plan['source'] === 'plan' ? 'from_plan' : 'from_inspection']++;
        }

        if ($logger !== null) {
            $logger->log('kehoach_kiemdinh_2026_iso', 'INSERT', null, null,
                ['operation' => 'create_year', 'from_year' => $fromYear, 'nam_kehoach' => $toYear] + $result);
        }

        $db->commit();
        return $result;
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $e;
    }
}
