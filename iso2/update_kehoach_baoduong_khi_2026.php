<?php
declare(strict_types=1);

/**
 * Cập nhật kế hoạch bảo dưỡng định kỳ năm 2026 của đội KHI cho khớp bảng ("Máy giếng - trạm đo", "Vỏ trạm, khung dầm").
 * Dùng khi dữ liệu đã import (import_kehoach_baoduong_khi_2026.php) khác bảng: import chỉ thêm quí còn thiếu,
 * script này đồng bộ cả quí/ký hiệu và đơn vị.
 *
 * Với mỗi thiết bị KHI (khớp Số S/N với mavt hoặc somay trong thietbi_iso):
 *   - Quí có trong bảng: dòng kế hoạch giữ nguyên (cả cờ hoàn tất), ký hiệu TO/TP được sửa cho đúng; chưa có thì thêm dòng mới.
 *   - Quí không có trong bảng: bỏ quí đó khỏi dòng kế hoạch; quí đã đánh dấu hoàn tất thì được giữ và báo cảnh báo.
 *     Dòng không còn quí nào và chưa có chi tiết/liên kết hồ sơ thì bị xóa.
 *   - Tên thiết bị (thietbi_iso.tenvt và ke_hoach.ten_thietbi) đặt đúng như bảng ("Trạm carota khí", "Bộ cảnh giới GK", "Vỏ trạm đo").
 *   - Đơn vị làm chính/phụ của mọi dòng 2026 của thiết bị được đặt theo bảng ("Đội CRT Khí" -> KHI).
 *   - thietbi_iso: nhom_loai theo mục lớn của bảng; ngayktsd đặt 01/01/<Năm SX> nếu năm khác.
 * Thiết bị chưa có trong thietbi_iso thì bỏ qua và báo (hãy chạy import_kehoach_baoduong_khi_2026.php trước).
 *
 * Chạy trên hosting: đăng nhập admin rồi mở /iso2/update_kehoach_baoduong_khi_2026.php
 *   - "Chạy thử": hiển thị kết quả, không ghi DB.  - "Cập nhật": ghi trong một transaction.
 * Chạy bằng dòng lệnh: php update_kehoach_baoduong_khi_2026.php [--apply]
 *
 * Xóa file này khỏi hosting sau khi dùng xong.
 */

$isCli = PHP_SAPI === 'cli';

if (!$isCli && session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/config/database.php';
if (!$isCli) {
    require_once __DIR__ . '/config/constants.php';
    require_once __DIR__ . '/includes/auth.php';
    require_once __DIR__ . '/includes/permissions.php';
    require_once __DIR__ . '/includes/bao_duong_activity.php';
    requireAuth();
    if (!hasRole(ROLE_ADMIN)) {
        http_response_code(403);
        exit('Chỉ admin mới được chạy script này.');
    }
    header('Content-Type: text/html; charset=UTF-8');
}

mb_internal_encoding('UTF-8');

const MADV = 'KHI';
const NAM = 2026;
const CREATED_BY = 'update_kehoach_baoduong_khi_2026';
const NHOM_LOAI = [
    '1' => 'MÁY GIẾNG - TRẠM ĐO',
    '2' => 'VỎ TRẠM, KHUNG DẦM',
];

/** Đổi nội dung cột Thực hiện sang giá trị lưu trong kế hoạch; để trống -> ''. */
function unitCode(string $label): string
{
    $key = mb_strtolower(trim(preg_replace('/\s+/u', ' ', $label)));
    return match ($key) {
        '' => '',
        'đội crt khí' => 'KHI',
        'xsctbđvl' => 'XSCTBĐVL',
        'dịch vụ' => 'Dịch vụ',
        default => throw new RuntimeException("Không có quy tắc đổi đơn vị \"$label\"."),
    };
}

/**
 * Mỗi dòng: STT, tên thiết bị, Số S/N, Năm SX, Thực hiện chính, Thực hiện phụ trợ, [quí => ký hiệu TO/TP].
 *
 * @return array<int, array{stt:string, ten:string, sn:string, namsx:int, nhom:string, main:string, aux:string, marks:array<int,string>}>
 */
function planData(): array
{
    $raw = [
        ['1.1', 'Trạm carota khí', '1010778', 2007, 'Đội CRT Khí', '', [2 => 'TO', 4 => 'TO']],
        ['1.2', 'Trạm carota khí', '1010836', 2008, 'Đội CRT Khí', '', [2 => 'TO', 4 => 'TO']],
        ['1.3', 'Trạm carota khí', '1010879', 2010, 'Đội CRT Khí', '', [2 => 'TO', 4 => 'TO']],
        ['1.4', 'Trạm carota khí', '1010933', 2012, 'Đội CRT Khí', '', [2 => 'TO', 4 => 'TO']],
        ['1.5', 'Trạm carota khí', '1010905', 2011, 'Đội CRT Khí', '', [2 => 'TO', 4 => 'TO']],
        ['1.6', 'Trạm carota khí', '1010898', 2011, 'Đội CRT Khí', '', [2 => 'TO', 4 => 'TO']],
        ['1.7', 'Trạm carota khí', 'PTPS-14215', 2015, 'Đội CRT Khí', '', [2 => 'TO', 4 => 'TO']],
        ['1.8', 'Trạm carota khí', 'PTPS-15123', 2023, 'Đội CRT Khí', '', [2 => 'TO', 4 => 'TO']],
        ['1.9', 'Bộ cảnh giới GK', 'ASS 2014 # 06', 2014, 'Đội CRT Khí', 'XSCTBĐVL', [1 => 'TO', 3 => 'TO']],
        ['1.10', 'Bộ cảnh giới GK', 'ASS 2020 # 07', 2020, 'Đội CRT Khí', 'XSCTBĐVL', [2 => 'TO', 4 => 'TO']],
        ['2.1', 'Vỏ trạm đo', 'ML-MLU-04', 2007, 'XSCTBĐVL', 'Đội CRT Khí', [2 => 'TO', 4 => 'TP']],
        ['2.2', 'Vỏ trạm đo', 'ML-MLU-05', 2008, 'Đội CRT Khí', '', [2 => 'TO', 4 => 'TO']],
        ['2.3', 'Vỏ trạm đo', 'ML-MLU-06', 2010, 'Đội CRT Khí', '', [2 => 'TO', 4 => 'TO']],
        ['2.4', 'Vỏ trạm đo', 'ML-MLU-08', 2012, 'Đội CRT Khí', '', [2 => 'TO', 4 => 'TO']],
        ['2.5', 'Vỏ trạm đo', 'ML-MLU-09', 2011, 'Đội CRT Khí', '', [2 => 'TO', 4 => 'TO']],
        ['2.6', 'Vỏ trạm đo', 'ML-MLU-10', 2011, 'Đội CRT Khí', '', [2 => 'TO']],
        ['2.7', 'Vỏ trạm đo', 'ML-MLU-11', 2015, 'XSCTBĐVL', 'Đội CRT Khí', [1 => 'TP', 4 => 'TO']],
        ['2.8', 'Vỏ trạm đo', 'ML-MLU-12', 2023, 'Dịch vụ', '', [2 => 'TO', 3 => 'TP', 4 => 'TO']],
    ];

    $rows = [];
    foreach ($raw as [$stt, $ten, $sn, $namsx, $main, $aux, $marks]) {
        $rows[] = [
            'stt' => $stt, 'ten' => $ten, 'sn' => $sn, 'namsx' => $namsx,
            'nhom' => NHOM_LOAI[explode('.', $stt)[0]],
            'main' => unitCode($main), 'aux' => unitCode($aux), 'marks' => $marks,
        ];
    }
    return $rows;
}

function columnLength(PDO $db, string $table, string $column): int
{
    $stmt = $db->prepare('SELECT CHARACTER_MAXIMUM_LENGTH FROM INFORMATION_SCHEMA.COLUMNS
                          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?');
    $stmt->execute([$table, $column]);
    return (int)($stmt->fetchColumn() ?: 0);
}

/** @return array{lines: string[], devices: array<int, array>, plans: array<int, array>} */
function runUpdate(bool $apply): array
{
    global $isCli;
    $db = getDBConnection();
    $lines = [$apply ? '=== CẬP NHẬT ===' : '=== CHẠY THỬ (không ghi DB) ==='];
    $data = planData();
    $warnings = [];

    $hasNhom = columnLength($db, 'thietbi_iso', 'nhom_loai') > 0;
    if (!$hasNhom) {
        $warnings[] = 'thietbi_iso chưa có cột nhom_loai, bỏ qua nhóm loại';
    }
    $planLen = [
        'ten_thietbi' => columnLength($db, 'ke_hoach_bao_duong_dinh_ky_iso', 'ten_thietbi'),
        'so_serial' => columnLength($db, 'ke_hoach_bao_duong_dinh_ky_iso', 'so_serial'),
    ];
    $lenTenvt = columnLength($db, 'thietbi_iso', 'tenvt');
    foreach ($data as $r) {
        if (($lenTenvt > 0 && mb_strlen($r['ten']) > $lenTenvt) || ($planLen['ten_thietbi'] > 0 && mb_strlen($r['ten']) > $planLen['ten_thietbi'])) {
            throw new RuntimeException("{$r['stt']}: tên thiết bị dài hơn cột cho phép: {$r['ten']}");
        }
    }

    $khi = $db->prepare('SELECT stt, mavt, tenvt, somay, ngayktsd' . ($hasNhom ? ', nhom_loai' : '') . ' FROM thietbi_iso WHERE TRIM(madv) = ? ORDER BY stt');
    $khi->execute([MADV]);
    $khiDevices = $khi->fetchAll(PDO::FETCH_ASSOC);

    $findPlans = $db->prepare('SELECT * FROM ke_hoach_bao_duong_dinh_ky_iso WHERE nam = ? AND thietbi_id = ? ORDER BY id' . ($apply ? ' FOR UPDATE' : ''));
    $detailCount = $db->prepare('SELECT COUNT(*) FROM baoduong_dinhky_chitiet_iso WHERE kehoach_id = ?');
    $deletePlan = $db->prepare('DELETE FROM ke_hoach_bao_duong_dinh_ky_iso WHERE id = ?');
    $insertPlan = $db->prepare(
        'INSERT INTO ke_hoach_bao_duong_dinh_ky_iso
         (thietbi_id, nam, ten_thietbi, so_serial, nhomsc, qui_1, qui_2, qui_3, qui_4, donvi_lam_chinh, donvi_lam_phu, ghi_chu, created_by)
         VALUES (:thietbi_id, :nam, :ten_thietbi, :so_serial, :nhomsc, :qui_1, :qui_2, :qui_3, :qui_4, :donvi_lam_chinh, :donvi_lam_phu, :ghi_chu, :created_by)'
    );

    $stat = ['device_missing' => 0, 'device_update' => 0, 'plan_insert' => 0, 'plan_update' => 0, 'plan_delete' => 0];
    $devices = [];
    $plans = [];
    $usedDevices = [];
    $logPlan = function (string $action, int $id, ?array $old, ?array $new) use ($db, $isCli, $apply): void {
        if ($apply && !$isCli) {
            logBaoDuongActivity($db, $action, $id, $old, ($new ?? []) + ['via' => CREATED_BY]);
        }
    };

    $db->beginTransaction();
    try {
        foreach ($data as $r) {
            $needle = mb_strtolower($r['sn']);
            $device = null;
            foreach ($khiDevices as $d) {
                if (!isset($usedDevices[$d['stt']])
                    && (mb_strtolower(trim((string)$d['mavt'])) === $needle || mb_strtolower(trim((string)$d['somay'])) === $needle)) {
                    $device = $d;
                    break;
                }
            }
            if ($device === null) {
                $stat['device_missing']++;
                $devices[] = [$r['stt'], $r['sn'], '', 'bỏ qua: chưa có thiết bị KHI (chạy import trước)'];
                continue;
            }
            $stt = (int)$device['stt'];
            $usedDevices[$stt] = true;

            // thietbi_iso: tên thiết bị, nhóm loại, năm sản xuất
            $deviceChanges = [];
            $notes = [];
            if (trim((string)$device['tenvt']) !== $r['ten']) {
                $deviceChanges['tenvt'] = $r['ten'];
                $notes[] = 'tên "' . trim((string)$device['tenvt']) . '" -> "' . $r['ten'] . '"';
            }
            if ($hasNhom && trim((string)$device['nhom_loai']) !== $r['nhom']) {
                $deviceChanges['nhom_loai'] = $r['nhom'];
                $notes[] = 'nhóm loại "' . trim((string)$device['nhom_loai']) . '" -> "' . $r['nhom'] . '"';
            }
            $oldYear = (int)substr(trim((string)$device['ngayktsd']), 0, 4);
            if ($oldYear !== $r['namsx']) {
                $deviceChanges['ngayktsd'] = sprintf('%04d-01-01', $r['namsx']);
                $notes[] = "năm SX $oldYear -> {$r['namsx']}";
            }
            if ($deviceChanges) {
                $stat['device_update']++;
                if ($apply) {
                    $set = implode(', ', array_map(fn($c) => "$c = ?", array_keys($deviceChanges)));
                    $db->prepare("UPDATE thietbi_iso SET $set WHERE stt = ?")->execute([...array_values($deviceChanges), $stt]);
                }
            }
            $devices[] = [$r['stt'], $r['sn'], "#$stt " . $r['ten'], $notes ? ($apply ? 'đã cập nhật: ' : 'sẽ cập nhật: ') . implode('; ', $notes) : 'không đổi'];

            // ke_hoach_bao_duong_dinh_ky_iso
            $findPlans->execute([NAM, $stt]);
            $existing = $findPlans->fetchAll(PDO::FETCH_ASSOC);
            $covered = [];
            foreach ($existing as $row) {
                $id = (int)$row['id'];
                $detailCount->execute([$id]);
                $protected = !empty($row['hososcbd_id']) || !empty($row['hososcbd_doi_id']) || (int)$detailCount->fetchColumn() > 0;
                $changes = [];
                $actions = [];
                $removed = false;
                for ($q = 1; $q <= 4; $q++) {
                    $current = trim((string)$row["qui_$q"]);
                    if ($current === '') {
                        continue;
                    }
                    if (isset($r['marks'][$q]) && !isset($covered[$q])) {
                        $covered[$q] = true;
                        if ($current !== $r['marks'][$q]) {
                            $changes["qui_$q"] = $r['marks'][$q];
                            $actions[] = "Q$q $current -> {$r['marks'][$q]}";
                        }
                    } elseif (!empty($row["qui_{$q}_hoantat"])) {
                        $warnings[] = "{$r['stt']}: giữ Q$q của dòng #$id vì đã hoàn tất, dù bảng không có quí này";
                    } else {
                        $changes["qui_$q"] = '';
                        $actions[] = "bỏ Q$q ($current)";
                        $removed = true;
                    }
                }
                foreach (['ten_thietbi' => $r['ten'], 'donvi_lam_chinh' => $r['main'], 'donvi_lam_phu' => $r['aux']] as $column => $value) {
                    if (trim((string)$row[$column]) !== $value) {
                        $changes[$column] = $value;
                        $actions[] = "$column \"" . trim((string)$row[$column]) . "\" -> \"$value\"";
                    }
                }
                if (!$changes) {
                    continue;
                }

                $remaining = false;
                for ($q = 1; $q <= 4; $q++) {
                    $value = array_key_exists("qui_$q", $changes) ? $changes["qui_$q"] : trim((string)$row["qui_$q"]);
                    $remaining = $remaining || $value !== '';
                }
                if ($removed && !$remaining && !$protected) {
                    $stat['plan_delete']++;
                    $plans[] = [$r['stt'], "#$id", implode('; ', $actions), $apply ? 'đã xóa dòng (không còn quí)' : 'sẽ xóa dòng (không còn quí)'];
                    if ($apply) {
                        $deletePlan->execute([$id]);
                        $logPlan('DELETE', $id, $row, ['operation' => 'sync_khi_2026']);
                    }
                    continue;
                }
                $stat['plan_update']++;
                $plans[] = [$r['stt'], "#$id", implode('; ', $actions), $apply ? 'đã cập nhật' : 'sẽ cập nhật'];
                if ($apply) {
                    $set = implode(', ', array_map(fn($c) => "$c = ?", array_keys($changes)));
                    $db->prepare("UPDATE ke_hoach_bao_duong_dinh_ky_iso SET $set WHERE id = ?")->execute([...array_values($changes), $id]);
                    $logPlan('UPDATE', $id, null, ['operation' => 'sync_khi_2026'] + $changes);
                }
            }

            foreach ($r['marks'] as $q => $mark) {
                if (isset($covered[$q])) {
                    continue;
                }
                $serial = trim((string)$device['somay']);
                $params = [
                    'thietbi_id' => $stt, 'nam' => NAM,
                    'ten_thietbi' => $r['ten'],
                    'so_serial' => $planLen['so_serial'] > 0 ? mb_strcut($serial, 0, $planLen['so_serial']) : $serial,
                    'nhomsc' => '', 'qui_1' => '', 'qui_2' => '', 'qui_3' => '', 'qui_4' => '',
                    'donvi_lam_chinh' => $r['main'], 'donvi_lam_phu' => $r['aux'], 'ghi_chu' => '', 'created_by' => CREATED_BY,
                ];
                $params["qui_$q"] = $mark;
                $stat['plan_insert']++;
                $plans[] = [$r['stt'], 'mới', "thêm Q$q $mark", $apply ? 'đã thêm dòng' : 'sẽ thêm dòng'];
                if ($apply) {
                    $insertPlan->execute(array_combine(array_map(fn($k) => ":$k", array_keys($params)), $params));
                    $logPlan('INSERT', (int)$db->lastInsertId(), null, $params);
                }
            }
        }
        $apply ? $db->commit() : $db->rollBack();
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $e;
    }

    $lines[] = 'Số dòng trong bảng: ' . count($data) . ' | năm: ' . NAM . ' | thiết bị chưa có: ' . $stat['device_missing'];
    $lines[] = "Thiết bị cập nhật: {$stat['device_update']} | kế hoạch: sửa {$stat['plan_update']}, thêm {$stat['plan_insert']}, xóa {$stat['plan_delete']}";
    foreach (array_unique($warnings) as $w) {
        $lines[] = "Cảnh báo - $w";
    }
    $lines[] = $apply ? 'ĐÃ GHI VÀO DB. Hãy xóa file update_kehoach_baoduong_khi_2026.php khỏi hosting.' : 'Chưa ghi gì vào DB.';
    return ['lines' => $lines, 'devices' => $devices, 'plans' => $plans];
}

$tables = [
    'thietbi_iso' => ['STT', 'Số S/N', 'Thiết bị', 'Kết quả'],
    'ke_hoach_bao_duong_dinh_ky_iso' => ['STT', 'Dòng', 'Thay đổi', 'Kết quả'],
];

if ($isCli) {
    $apply = in_array('--apply', array_slice($argv, 1), true);
    try {
        $res = runUpdate($apply);
        echo implode("\n", $res['lines']), "\n";
        foreach (['thietbi_iso' => 'devices', 'ke_hoach_bao_duong_dinh_ky_iso' => 'plans'] as $name => $key) {
            echo "\n--- $name ---\n", implode("\t", $tables[$name]), "\n";
            foreach ($res[$key] as $row) {
                echo implode("\t", $row), "\n";
            }
        }
    } catch (Throwable $e) {
        fwrite(STDERR, 'Lỗi: ' . $e->getMessage() . "\n");
        exit(1);
    }
    exit(0);
}

$h = fn($s): string => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
if (empty($_SESSION['update_bd_khi_csrf'])) {
    $_SESSION['update_bd_khi_csrf'] = bin2hex(random_bytes(16));
}

$result = null;
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!hash_equals($_SESSION['update_bd_khi_csrf'], (string)($_POST['csrf'] ?? ''))) {
            throw new RuntimeException('Phiên không hợp lệ, hãy tải lại trang.');
        }
        $result = runUpdate(($_POST['mode'] ?? '') === 'apply');
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Cập nhật kế hoạch bảo dưỡng đội KHI <?= NAM ?></title>
  <style>
    body { font-family: "Segoe UI", Arial, sans-serif; background: #f1f5f9; color: #1e293b; margin: 0; padding: 24px 16px; }
    main { max-width: 98vw; margin: 0 auto; background: #fff; padding: 20px 24px; border-radius: 10px; border: 1px solid #e2e8f0; }
    h1 { margin-top: 0; font-size: 1.3rem; color: #312e81; }
    h2 { font-size: 1.05rem; color: #4338ca; margin: 20px 0 4px; }
    button { padding: 8px 18px; border: 0; border-radius: 6px; color: #fff; font-weight: 600; cursor: pointer; margin-right: 8px; }
    .preview { background: #4338ca; } .apply { background: #dc2626; }
    pre { background: #0f172a; color: #e2e8f0; padding: 14px; border-radius: 8px; overflow-x: auto; font-size: .8rem; }
    .err { padding: 10px 14px; background: #fef2f2; border-left: 4px solid #dc2626; color: #991b1b; margin: 12px 0; }
    .note { color: #475569; font-size: .9rem; }
    table { border-collapse: collapse; font-size: .8rem; }
    th, td { border: 1px solid #cbd5e1; padding: 4px 8px; text-align: left; }
    th { background: #e0e7ff; color: #312e81; }
  </style>
</head>
<body>
<main>
  <h1>Cập nhật kế hoạch bảo dưỡng định kỳ đội <?= $h(MADV) ?> năm <?= NAM ?> theo bảng</h1>
  <p class="note">Đồng bộ tên thiết bị, quí/ký hiệu TO-TP, đơn vị làm chính/phụ, nhóm loại và năm SX của 18 thiết bị theo bảng. Quí đã hoàn tất và dòng có chi tiết/hồ sơ được giữ.
     Hãy xem kết quả chạy thử và sao lưu DB trước khi cập nhật.</p>
  <?php if ($error !== ''): ?><div class="err"><?= $h($error) ?></div><?php endif; ?>
  <form method="post">
    <input type="hidden" name="csrf" value="<?= $h($_SESSION['update_bd_khi_csrf']) ?>">
    <button class="preview" type="submit" name="mode" value="preview">Chạy thử</button>
    <button class="apply" type="submit" name="mode" value="apply"
            onclick="return confirm('Cập nhật vào DB? Bạn đã xem kết quả chạy thử và sao lưu DB chưa?');">Cập nhật</button>
  </form>
  <?php if ($result !== null): ?>
    <pre><?= $h(implode("\n", $result['lines'])) ?></pre>
    <?php foreach (['thietbi_iso' => 'devices', 'ke_hoach_bao_duong_dinh_ky_iso' => 'plans'] as $name => $key): ?>
      <h2><?= $h($name) ?> (<?= count($result[$key]) ?> dòng)</h2>
      <table>
        <thead><tr><?php foreach ($tables[$name] as $col): ?><th><?= $h($col) ?></th><?php endforeach; ?></tr></thead>
        <tbody>
          <?php foreach ($result[$key] as $row): ?>
            <tr><?php foreach ($row as $cell): ?><td><?= $h($cell) ?></td><?php endforeach; ?></tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php endforeach; ?>
  <?php endif; ?>
</main>
</body>
</html>
