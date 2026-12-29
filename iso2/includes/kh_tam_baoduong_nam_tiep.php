<?php
declare(strict_types=1);

// Dữ liệu BDDK đã nhập (Excel hoặc ảnh, bảng tạm) dùng cho trang kế hoạch năm kế tiếp.
require_once __DIR__ . '/kh_tam_baoduong.php';
require_once __DIR__ . '/bddk_temp_match.php';

// Cộng vào id bảng tạm để không trùng id kế hoạch / thiết bị của bảng chính trên giao diện.
const KH_BD_TAM_ID = 1000000000;

/** Mã đơn vị tương ứng với bảng tạm kế hoạch BDDK, null nếu không thuộc phạm vi này. */
function khTamBdDoi(string $madv): ?string
{
    $madv = mb_strtoupper(trim($madv), 'UTF-8');
    if ($madv === 'KTKT') {
        return 'KTKT';
    }
    if ($madv === 'PVT') {
        return 'PVT';
    }
    if (in_array($madv, ['XSCTBĐVL', 'XSCTBDVL'], true)) {
        return 'XSCTBĐVL';
    }
    return in_array($madv, ['TH', 'CNC', 'DVLTH', 'ĐVLTH'], true) ? 'ĐVLTH' : null;
}

/** Khóa nhận biết cùng một thiết bị theo tên + S/N, không phân biệt hoa thường và khoảng trắng thừa. */
function khTamBdThietBiKey($ten, $serial): string
{
    $chuan = static fn($v): string => mb_strtoupper(trim((string)preg_replace('/\s+/u', ' ', (string)$v)), 'UTF-8');
    return $chuan($ten) . '|' . $chuan($serial);
}

/** @return array<string, array<int, array>> đội => dòng của bản import mới nhất; bỏ qua đội chưa import */
function khTamBdTheoDoi(PDO $db, int $nam, array $teams): array
{
    $result = [];
    try {
        foreach ($teams as $team) {
            $file = khTamBdBanMoiNhat($db, $nam, $team);
            if (!$file) {
                continue;
            }
            $stmt = $db->prepare('SELECT * FROM kh_tam_baoduong WHERE file_id = ? ORDER BY dong_excel, id');
            $stmt->execute([$file['id']]);
            $result[$team] = $stmt->fetchAll(PDO::FETCH_ASSOC);
        }
    } catch (PDOException $e) {
        // Chưa chạy migration bảng tạm: trang dùng kế hoạch chính như cũ.
        if ($e->getCode() === '42S02' || str_contains($e->getMessage(), 'no such table')) {
            return [];
        }
        throw $e;
    }
    return $result;
}

/** Tên nhóm cấp thấp nhất, bỏ số thứ tự "I." / "1." ở đầu. */
function khTamBdNhomLoai(string $nhom): string
{
    $parts = explode("\n", trim($nhom));
    return trim((string)preg_replace('/\A\s*(?:[IVXL]+|\d+)\s*[.)]\s*/u', '', (string)end($parts)));
}

/** Đổi một dòng bảng tạm sang cấu trúc dòng kế hoạch của trang. */
function khTamBdPlan(array $r, string $team): array
{
    $year = trim((string)$r['nam_sx']);
    $plan = [
        'id' => KH_BD_TAM_ID + (int)$r['id'],
        'thietbi_id' => KH_BD_TAM_ID + (int)$r['id'],
        'ten_thietbi' => (string)$r['ten_thietbi'],
        'device_tenvt' => (string)$r['ten_thietbi'],
        'so_serial' => (string)$r['so_may'],
        'mamay' => (string)($r['ma_may'] ?? ''),
        'mavt' => '',
        'device_madv' => in_array($team, ['KTKT', 'PVT', 'XSCTBĐVL'], true) ? $team : 'DVLTH',
        'ngayktsd' => preg_match('/\A\d{4}\z/', $year) ? "$year-01-01" : '',
        'nhom_loai' => khTamBdNhomLoai((string)$r['nhom']),
        'donvi_lam_chinh' => (string)$r['donvi_chinh'],
        'donvi_lam_phu' => (string)$r['donvi_phu'],
        'ghi_chu' => (string)$r['ghi_chu'],
    ];
    for ($q = 1; $q <= 4; $q++) {
        $mark = trim((string)$r["qui_$q"]);
        if ($team === 'PVT' && $mark === '') {
            $mark = match (strtoupper(trim((string)($r["mau_qui_$q"] ?? '')))) {
                'FFFF00' => 'TO',
                'FFC000' => 'TP',
                default => '',
            };
        }
        $plan["qui_$q"] = $mark;
    }
    if ($team === 'XSCTBĐVL') {
        // Tháng quyết định quý nào có kế hoạch, cột quý chỉ cho biết ký hiệu TO/TP.
        $plan['months'] = [];
        for ($q = 1; $q <= 4; $q++) {
            $mark = $plan["qui_$q"] !== '' ? $plan["qui_$q"] : 'TO';
            $planned = false;
            for ($month = ($q - 1) * 3 + 1; $month <= $q * 3; $month++) {
                $plan['months'][$month] = !empty($r['thang_' . $month]) ? $mark : '';
                $planned = $planned || $plan['months'][$month] !== '';
            }
            $plan["qui_$q"] = $planned ? $mark : '';
        }
    }
    return $plan;
}

/**
 * Ghép dòng tham khảo năm trước theo S/N. S/N dùng cho nhiều máy thì phải trùng cả tên để không gắn nhầm.
 *
 * @return array<int, array> chỉ số dòng kế hoạch => dòng tham khảo
 */
function khTamBdGhepThamKhao(array $plans, array $refs): array
{
    $bySerial = [];
    foreach ($refs as $i => $ref) {
        $key = bddkTempSerialKey($ref['so_serial'] ?? '');
        if ($key !== '') {
            $bySerial[$key][$i] = $ref;
        }
    }
    $uses = array_count_values(array_map(static fn(array $p): string => bddkTempSerialKey($p['so_serial']), $plans));

    $result = [];
    foreach ($plans as $i => $plan) {
        $key = bddkTempSerialKey($plan['so_serial']);
        $candidates = $bySerial[$key] ?? [];
        $unique = count($candidates) === 1 && $uses[$key] === 1;
        $name = bddkTempNameKey($plan['ten_thietbi']);
        foreach ($candidates as $j => $ref) {
            if ($unique || bddkTempNameKey($ref['device_tenvt'] ?? '') === $name || bddkTempNameKey($ref['ten_thietbi'] ?? '') === $name) {
                $result[$i] = $ref;
                unset($bySerial[$key][$j]);
                break;
            }
        }
    }
    return $result;
}
