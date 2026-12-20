<?php
declare(strict_types=1);

function canhBaoBoPhan(string $value): string
{
    $value = mb_strtoupper(trim($value), 'UTF-8');
    return $value === 'ĐVLTH' ? 'DVLTH' : $value;
}

function canhBaoSoNgay(array $settings, string $unit): int
{
    return $settings[canhBaoBoPhan($unit)] ?? 30;
}

function canhBaoTrongKhoang(DateTimeImmutable $date, DateTimeImmutable $today, int $days): bool
{
    return $date <= $today->modify('+' . $days . ' days');
}

function canhBaoDocBoLoc(array $query): array
{
    $year = $query['nam'] ?? '2027';
    $status = $query['trangthai'] ?? '';
    if (!is_string($year) || ($year !== '' && (!preg_match('/^[0-9]{1,4}$/', $year) || (int)$year < 1))) {
        throw new InvalidArgumentException('Năm phải từ 1 đến 9999 hoặc để trống để xem tất cả.');
    }
    if (!is_string($status) || !in_array($status, ['', 'qua_han', 'sap_den'], true)) {
        throw new InvalidArgumentException('Trạng thái cảnh báo không hợp lệ.');
    }
    return ['nam' => $year === '' ? null : (int)$year, 'trangthai' => $status];
}

function canhBaoLocDanhSach(array $alerts, ?int $year, string $status, DateTimeImmutable $today): array
{
    return array_values(array_filter($alerts, static function (array $alert) use ($year, $status, $today): bool {
        $date = $alert['ngay'];
        if ($year !== null && (int)$date->format('Y') !== $year) {
            return false;
        }
        return $status === '' || ($status === 'qua_han' ? $date < $today : $date >= $today);
    }));
}

function canhBaoTaoDanhSach(array $rows, array $settings, string $type, DateTimeImmutable $today): array
{
    $alerts = [];
    $seen = [];
    foreach ($rows as $row) {
        $year = (int)$row['nam'];
        if ($year < 1 || $year > 9999) {
            continue;
        }
        $days = canhBaoSoNgay($settings, (string)($row['bo_phan'] ?? ''));
        if ($type === 'baoduong') {
            $periods = [];
            for ($q = 1; $q <= 4; $q++) {
                if (trim((string)($row["qui_$q"] ?? '')) !== '' && empty($row["qui_{$q}_hoantat"])) {
                    $periods[$q] = 1 + ($q - 1) * 3;
                }
            }
        } else {
            $periods = [];
            foreach ([$row['thang_thuchien'], $row['thang_dot2']] as $month) {
                $month = filter_var($month, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 12]]);
                if ($month !== false) {
                    $periods[$month] = $month;
                }
            }
        }
        foreach ($periods as $period => $month) {
            if ($type === 'kiemdinh' && in_array((string)$month, explode(',', (string)($row['thang_da_thuc_hien'] ?? '')), true)) {
                continue;
            }
            $key = $type === 'kiemdinh' ? $row['device_id'] . ':' . $year . ':' . $month : null;
            if ($key !== null && isset($seen[$key])) {
                continue;
            }
            $date = new DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month));
            if (!canhBaoTrongKhoang($date, $today, $days)) {
                continue;
            }
            if ($key !== null) {
                $seen[$key] = true;
            }
            $alerts[] = [
                'ten' => (string)$row['ten'],
                'serial' => (string)($row['serial'] ?? ''),
                'bo_phan' => (string)($row['bo_phan'] ?? ''),
                'ky' => ($type === 'baoduong' ? 'Quý ' : 'Tháng ') . $period . '/' . $year,
                'ngay' => $date,
                'so_ngay' => $days,
            ];
        }
    }
    usort($alerts, static fn(array $a, array $b): int => $a['ngay'] <=> $b['ngay']);
    return $alerts;
}

function canhBaoBoPhanCaiDat(PDO $db, bool $isAdmin, int $userId): array
{
    if ($isAdmin) {
        $values = $db->query("SELECT madv AS bo_phan FROM donvi_iso WHERE TRIM(madv) <> ''
                              UNION SELECT madv FROM thietbi_iso WHERE TRIM(madv) <> ''
                              UNION SELECT bophansh FROM thietbihckd_iso WHERE TRIM(bophansh) <> ''")
            ->fetchAll(PDO::FETCH_COLUMN);
    } else {
        $stmt = $db->prepare('SELECT madv FROM users WHERE stt = :stt LIMIT 1');
        $stmt->execute([':stt' => $userId]);
        $values = [$stmt->fetchColumn()];
    }

    $units = [];
    foreach ($values as $value) {
        $key = canhBaoBoPhan((string)$value);
        if ($key !== '') {
            $units[$key] = $key === 'DVLTH' ? 'ĐVLTH' : trim((string)$value);
        }
    }
    ksort($units);
    return $units;
}

function canhBaoTaiCaiDat(PDO $db, ?string $unit = null): array
{
    if ($unit === null) {
        $stmt = $db->query('SELECT bo_phan, so_ngay FROM canh_bao_kehoach_caidat_iso');
    } else {
        $stmt = $db->prepare('SELECT bo_phan, so_ngay FROM canh_bao_kehoach_caidat_iso WHERE bo_phan = :unit');
        $stmt->execute([':unit' => canhBaoBoPhan($unit)]);
    }
    $settings = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $settings[canhBaoBoPhan((string)$row['bo_phan'])] = (int)$row['so_ngay'];
    }
    return $settings;
}

function canhBaoTaiDanhSach(PDO $db, string $type, ?array $scope, ?DateTimeImmutable $today = null): array
{
    $settings = canhBaoTaiCaiDat($db);
    $today = $today ?? new DateTimeImmutable('today');
    $maxDays = max(array_merge([30], array_values($settings)));
    $lastYear = (int)$today->modify('+' . $maxDays . ' days')->format('Y');
    $params = [':last_year' => $lastYear];
    if ($type === 'baoduong') {
        $sql = "SELECT k.nam, k.ten_thietbi AS ten, k.so_serial AS serial, t.madv AS bo_phan,
                       k.qui_1, k.qui_2, k.qui_3, k.qui_4,
                       k.qui_1_hoantat, k.qui_2_hoantat, k.qui_3_hoantat, k.qui_4_hoantat
                FROM ke_hoach_bao_duong_dinh_ky_iso k
                LEFT JOIN thietbi_iso t ON t.stt = k.thietbi_id
                WHERE k.nam <= :last_year";
        $unitColumn = 't.madv';
    } elseif ($type === 'kiemdinh') {
        $sql = "SELECT t.stt AS device_id, k.nam_kehoach AS nam, t.tenthietbi AS ten, t.somay AS serial, t.bophansh AS bo_phan,
                       k.thang_thuchien, k.thang_dot2,
                       (SELECT GROUP_CONCAT(DISTINCT MONTH(h.ngayhc))
                        FROM hosohckd_iso h
                        WHERE (h.thietbi_stt = t.stt OR (h.thietbi_stt IS NULL AND h.tenmay = t.mavattu))
                          AND YEAR(h.ngayhc) = k.nam_kehoach) AS thang_da_thuc_hien
                FROM kehoach_kiemdinh_2026_iso k
                JOIN thietbihckd_iso t ON t.stt = k.stt
                WHERE k.nam_kehoach <= :last_year";
        $unitColumn = 't.bophansh';
    } else {
        throw new InvalidArgumentException('Loại cảnh báo không hợp lệ.');
    }
    if ($scope !== null) {
        if ($scope === []) {
            return [];
        }
        $placeholders = [];
        foreach ($scope as $i => $unit) {
            $key = ':scope' . $i;
            $placeholders[] = $key;
            $params[$key] = $unit;
        }
        $sql .= ' AND UPPER(TRIM(' . $unitColumn . ')) IN (' . implode(',', $placeholders) . ')';
    }
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    return canhBaoTaoDanhSach($stmt->fetchAll(PDO::FETCH_ASSOC), $settings, $type, $today);
}
