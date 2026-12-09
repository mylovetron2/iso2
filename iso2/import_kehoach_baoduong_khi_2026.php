<?php
declare(strict_types=1);

/**
 * Import kế hoạch bảo dưỡng định kỳ đội KHI năm 2026 (bảng "Máy giếng - trạm đo", "Vỏ trạm, khung dầm") vào:
 *   1. thietbi_iso                        (danh mục thiết bị, madv KHI)
 *   2. ke_hoach_bao_duong_dinh_ky_iso     (kế hoạch bảo dưỡng - trang kehoachbaoduongdinhky.php)
 *
 * Quy tắc (giống import_kehoach_khi_2026.php):
 *   - Thiết bị: mavt = somay = Số S/N, model để trống, tenvt = tên như bảng, ngayktsd = 01/01/<Năm SX> (chỉ thiết bị mới),
 *     nhom_loai = mục lớn của bảng ("MÁY GIẾNG - TRẠM ĐO", "VỎ TRẠM, KHUNG DẦM"); thiết bị có sẵn chỉ được gán khi nhom_loai đang trống.
 *     Thiết bị KHI đã có (mavt hoặc somay trùng S/N, không phân biệt hoa thường) thì dùng lại, giữ nguyên dữ liệu.
 *   - Kế hoạch: mỗi quí có ký hiệu là một dòng riêng (TO = bảo dưỡng nhỏ, TP = bảo dưỡng lớn).
 *     "Đội CRT Khí" -> KHI; "XSCTBĐVL" và "Dịch vụ" giữ nguyên. Quí đã có dòng kế hoạch (cùng năm + thiết bị) thì bỏ qua.
 *
 * Chạy trên hosting: đăng nhập admin rồi mở /iso2/import_kehoach_baoduong_khi_2026.php
 *   - "Chạy thử": hiển thị kết quả, không ghi DB.  - "Ghi vào DB": import trong một transaction.
 * Chạy bằng dòng lệnh: php import_kehoach_baoduong_khi_2026.php [--apply]
 *
 * Xóa file này khỏi hosting sau khi import xong.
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
        exit('Chỉ admin mới được chạy import này.');
    }
    header('Content-Type: text/html; charset=UTF-8');
}

mb_internal_encoding('UTF-8');

const MADV = 'KHI';
const NAM = 2026;
const CREATED_BY = 'import_kehoach_baoduong_khi_2026';

// Nhóm loại (thietbi_iso.nhom_loai) theo mục lớn của bảng: số đầu của STT
const NHOM_LOAI = [
    '1' => 'MÁY GIẾNG - TRẠM ĐO',
    '2' => 'VỎ TRẠM, KHUNG DẦM',
];

/** Đổi nội dung cột Thực hiện sang mã đơn vị; để trống -> ''. */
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
        // 1. MÁY GIẾNG - TRẠM ĐO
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
        // 2. VỎ TRẠM, KHUNG DẦM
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

function fitLength(string $value, int $max): string
{
    return ($max > 0 && strlen($value) > $max) ? mb_strcut($value, 0, $max) : $value;
}

function columnLength(PDO $db, string $table, string $column): int
{
    $stmt = $db->prepare('SELECT CHARACTER_MAXIMUM_LENGTH FROM INFORMATION_SCHEMA.COLUMNS
                          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?');
    $stmt->execute([$table, $column]);
    return (int)($stmt->fetchColumn() ?: 0);
}

/** @return array{lines: string[], devices: array<int, array>, plans: array<int, array>} */
function runImport(bool $apply): array
{
    global $isCli;
    $db = getDBConnection();
    $lines = [$apply ? '=== GHI DỮ LIỆU ===' : '=== CHẠY THỬ (không ghi DB) ==='];
    $data = planData();

    $len = [];
    foreach (['mavt', 'tenvt', 'somay', 'mamay'] as $c) {
        $len[$c] = columnLength($db, 'thietbi_iso', $c);
    }
    $planLen = [
        'ten_thietbi' => columnLength($db, 'ke_hoach_bao_duong_dinh_ky_iso', 'ten_thietbi'),
        'so_serial' => columnLength($db, 'ke_hoach_bao_duong_dinh_ky_iso', 'so_serial'),
    ];

    $warnings = [];
    // thietbi_iso.nhom_loai có thể chưa được thêm trên DB
    $hasNhom = columnLength($db, 'thietbi_iso', 'nhom_loai') > 0;
    if (!$hasNhom) {
        $warnings[] = 'thietbi_iso chưa có cột nhom_loai (hoặc không phải kiểu chuỗi), bỏ qua nhóm loại';
    } else {
        $nhomMax = columnLength($db, 'thietbi_iso', 'nhom_loai');
        foreach (NHOM_LOAI as $nhom) {
            if (mb_strlen($nhom) > $nhomMax) {
                throw new RuntimeException("Nhóm loại \"$nhom\" dài hơn cột nhom_loai ($nhomMax ký tự).");
            }
        }
    }
    $unit = $db->prepare('SELECT COUNT(*) FROM donvi_iso WHERE TRIM(madv) = ?');
    $unit->execute([MADV]);
    if ((int)$unit->fetchColumn() === 0) {
        $warnings[] = 'madv "' . MADV . '" chưa có trong donvi_iso';
    }

    $khiDevices = $db->prepare('SELECT stt, mavt, tenvt, somay' . ($hasNhom ? ', nhom_loai' : '') . ' FROM thietbi_iso WHERE TRIM(madv) = ?');
    $khiDevices->execute([MADV]);
    $existingDevices = $khiDevices->fetchAll(PDO::FETCH_ASSOC);

    $insertDevice = $db->prepare(
        'INSERT INTO thietbi_iso (mavt, tenvt, somay, model, homay, dienap, thongtincb, loaidau, mucdau, madv, bdtime, ngayktsd, tlkt, hosomay, mamay'
        . ($hasNhom ? ', nhom_loai' : '') . ')
         VALUES (:mavt, :tenvt, :somay, :model, :homay, :dienap, :thongtincb, :loaidau, :mucdau, :madv, :bdtime, :ngayktsd, :tlkt, :hosomay, :mamay'
        . ($hasNhom ? ', :nhom_loai' : '') . ')'
    );
    $updateNhom = $db->prepare('UPDATE thietbi_iso SET nhom_loai = ? WHERE stt = ?');
    $findPlans = $db->prepare('SELECT qui_1, qui_2, qui_3, qui_4 FROM ke_hoach_bao_duong_dinh_ky_iso WHERE nam = ? AND thietbi_id = ?');
    $insertPlan = $db->prepare(
        'INSERT INTO ke_hoach_bao_duong_dinh_ky_iso
         (thietbi_id, nam, ten_thietbi, so_serial, nhomsc, qui_1, qui_2, qui_3, qui_4, donvi_lam_chinh, donvi_lam_phu, ghi_chu, created_by)
         VALUES (:thietbi_id, :nam, :ten_thietbi, :so_serial, :nhomsc, :qui_1, :qui_2, :qui_3, :qui_4, :donvi_lam_chinh, :donvi_lam_phu, :ghi_chu, :created_by)'
    );
    $bind = fn(array $params): array => array_combine(array_map(fn($k) => ":$k", array_keys($params)), $params);

    $stat = ['device_new' => 0, 'device_reuse' => 0, 'plan_new' => 0, 'plan_skip' => 0];
    $devices = [];
    $plans = [];
    $used = [];

    $db->beginTransaction();
    try {
        foreach ($data as $r) {
            $mavt = $r['sn'];
            if ($len['mavt'] > 0 && strlen($mavt) > $len['mavt']) {
                throw new RuntimeException("{$r['stt']}: mavt quá dài (>{$len['mavt']} ký tự): $mavt");
            }
            $tenvt = fitLength($r['ten'], $len['tenvt']);
            $somay = fitLength($r['sn'], $len['somay']);

            $existing = null;
            foreach ($existingDevices as $d) {
                if (mb_strtolower(trim((string)$d['mavt'])) === mb_strtolower($mavt)
                    || mb_strtolower(trim((string)$d['somay'])) === mb_strtolower($mavt)) {
                    $existing = $d;
                    break;
                }
            }
            if ($existing && isset($used[$existing['stt']])) {
                $warnings[] = "{$r['stt']}: thiết bị #{$existing['stt']} đã được dòng {$used[$existing['stt']]} dùng, tạo thiết bị mới";
                $existing = null;
            }

            $deviceParams = [
                'mavt' => $mavt, 'tenvt' => $tenvt, 'somay' => $somay, 'model' => '',
                'homay' => '', 'dienap' => '', 'thongtincb' => '', 'loaidau' => '', 'mucdau' => '',
                'madv' => MADV, 'bdtime' => 0, 'ngayktsd' => sprintf('%04d-01-01', $r['namsx']),
                'tlkt' => '', 'hosomay' => '', 'mamay' => fitLength($mavt, $len['mamay']),
            ] + ($hasNhom ? ['nhom_loai' => $r['nhom']] : []);

            $nhomNote = '';
            if ($existing) {
                $stt = (int)$existing['stt'];
                $stat['device_reuse']++;
                $deviceNote = "dùng lại #$stt ({$existing['tenvt']})";
                if ($hasNhom) {
                    $oldNhom = trim((string)($existing['nhom_loai'] ?? ''));
                    if ($oldNhom === '') {
                        if ($apply) {
                            $updateNhom->execute([$r['nhom'], $stt]);
                        }
                        $nhomNote = $apply ? ' | đã gán nhóm loại' : ' | sẽ gán nhóm loại';
                    } elseif ($oldNhom !== $r['nhom']) {
                        $nhomNote = " | giữ nhóm loại cũ \"$oldNhom\"";
                    }
                    $deviceNote .= $nhomNote;
                }
            } else {
                $stt = 0;
                if ($apply) {
                    $insertDevice->execute($bind($deviceParams));
                    $stt = (int)$db->lastInsertId();
                }
                $stat['device_new']++;
                $deviceNote = $apply ? "thêm mới #$stt" : 'sẽ thêm mới';
            }
            if ($stt > 0) {
                $used[$stt] = $r['stt'];
            }
            $devices[] = [$r['stt'], $mavt, $tenvt, $r['namsx'], $hasNhom ? $r['nhom'] : '-', $r['main'] . ($r['aux'] !== '' ? ' / ' . $r['aux'] : ''), $deviceNote];

            $covered = [];
            if ($stt > 0) {
                $findPlans->execute([NAM, $stt]);
                foreach ($findPlans->fetchAll(PDO::FETCH_ASSOC) as $p) {
                    for ($q = 1; $q <= 4; $q++) {
                        if (trim((string)$p["qui_$q"]) !== '') {
                            $covered[$q] = true;
                        }
                    }
                }
            }
            foreach ($r['marks'] as $q => $mark) {
                if (isset($covered[$q])) {
                    $stat['plan_skip']++;
                    $plans[] = [$r['stt'], "Q$q", $mark, $tenvt, 'đã có trong kế hoạch, bỏ qua'];
                    continue;
                }
                $params = [
                    'thietbi_id' => $stt, 'nam' => NAM,
                    'ten_thietbi' => fitLength($tenvt, $planLen['ten_thietbi']),
                    'so_serial' => fitLength($somay, $planLen['so_serial']),
                    'nhomsc' => '', 'qui_1' => '', 'qui_2' => '', 'qui_3' => '', 'qui_4' => '',
                    'donvi_lam_chinh' => $r['main'], 'donvi_lam_phu' => $r['aux'], 'ghi_chu' => '', 'created_by' => CREATED_BY,
                ];
                $params["qui_$q"] = $mark;
                if ($apply) {
                    $insertPlan->execute($bind($params));
                    if (!$isCli) {
                        logBaoDuongActivity($db, 'INSERT', (int)$db->lastInsertId(), null, $params + ['via' => CREATED_BY]);
                    }
                }
                $stat['plan_new']++;
                $plans[] = [$r['stt'], "Q$q", $mark, $tenvt, $apply ? 'đã thêm' : 'sẽ thêm mới'];
            }
        }
        $apply ? $db->commit() : $db->rollBack();
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $e;
    }

    $lines[] = 'Số dòng trong bảng: ' . count($data) . ' | năm: ' . NAM . ' | madv thiết bị: ' . MADV;
    $lines[] = "Thiết bị mới: {$stat['device_new']}, dùng lại: {$stat['device_reuse']} | kế hoạch mới: {$stat['plan_new']}, bỏ qua: {$stat['plan_skip']}";
    foreach ($warnings as $w) {
        $lines[] = "Cảnh báo - $w";
    }
    $lines[] = $apply ? 'ĐÃ GHI VÀO DB. Hãy xóa file import_kehoach_baoduong_khi_2026.php khỏi hosting.' : 'Chưa ghi gì vào DB.';
    return ['lines' => $lines, 'devices' => $devices, 'plans' => $plans];
}

$tables = [
    'thietbi_iso' => ['STT', 'mavt = somay', 'tenvt', 'Năm SX', 'Nhóm loại', 'ĐV chính / phụ', 'Kết quả'],
    'ke_hoach_bao_duong_dinh_ky_iso' => ['STT', 'Quí', 'Ký hiệu', 'Thiết bị', 'Kết quả'],
];

if ($isCli) {
    $apply = in_array('--apply', array_slice($argv, 1), true);
    try {
        $res = runImport($apply);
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
if (empty($_SESSION['import_bd_khi_2026_csrf'])) {
    $_SESSION['import_bd_khi_2026_csrf'] = bin2hex(random_bytes(16));
}

$result = null;
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!hash_equals($_SESSION['import_bd_khi_2026_csrf'], (string)($_POST['csrf'] ?? ''))) {
            throw new RuntimeException('Phiên không hợp lệ, hãy tải lại trang.');
        }
        $result = runImport(($_POST['mode'] ?? '') === 'apply');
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
  <title>Import kế hoạch bảo dưỡng định kỳ đội KHI <?= NAM ?></title>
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
  <h1>Import kế hoạch bảo dưỡng định kỳ đội <?= $h(MADV) ?> năm <?= NAM ?></h1>
  <p class="note">Thiết bị &rarr; <b>thietbi_iso</b> (madv <?= $h(MADV) ?>, mavt = somay = Số S/N), kế hoạch &rarr; <b>ke_hoach_bao_duong_dinh_ky_iso</b>
     (mỗi quí một dòng, TO/TP). Thiết bị KHI có sẵn thì dùng lại; quí đã có dòng kế hoạch thì bỏ qua. Hãy đối chiếu bảng chạy thử với file gốc trước khi ghi.</p>
  <?php if ($error !== ''): ?><div class="err"><?= $h($error) ?></div><?php endif; ?>
  <form method="post">
    <input type="hidden" name="csrf" value="<?= $h($_SESSION['import_bd_khi_2026_csrf']) ?>">
    <button class="preview" type="submit" name="mode" value="preview">Chạy thử</button>
    <button class="apply" type="submit" name="mode" value="apply"
            onclick="return confirm('Ghi vào DB? Bạn đã xem kết quả chạy thử chưa?');">Ghi vào DB</button>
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
