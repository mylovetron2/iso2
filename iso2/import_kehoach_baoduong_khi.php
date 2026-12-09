<?php
declare(strict_types=1);

/**
 * Import kế hoạch bảo dưỡng định kỳ đội KHI (Đội Carota khí) năm 2026 và 2027 vào:
 *   1. thietbi_iso                        (danh mục thiết bị, madv KHI)
 *   2. ke_hoach_bao_duong_dinh_ky_iso     (kế hoạch bảo dưỡng - trang kehoachbaoduongdinhky.php)
 *
 * Quy tắc (giống import_kehoach_khi_2026.php):
 *   - Mỗi dòng bảng là một thiết bị. mavt = ký hiệu nếu có, không thì tên (+ quy cách);
 *     somay = số máy nếu có, không thì ký hiệu hoặc mã dòng KHI-<nhóm>-<stt>; model để trống.
 *   - Thiết bị KHI đã có trong thietbi_iso (khớp mavt/somay với ký hiệu hoặc số máy, hoặc đúng tên) thì dùng lại.
 *   - Kế hoạch: đơn vị làm chính = KHI, đơn vị làm phụ để trống, nhomsc để trống, ghi chú = nơi thực hiện.
 *     Quí suy ra từ tháng (T1-3 -> qui_1, T4-6 -> qui_2, T7-9 -> qui_3, T10-12 -> qui_4); mỗi quí một dòng, lưu 'TO'.
 *   - Chạy lại an toàn: quí đã có dòng kế hoạch (cùng năm + thiết bị) thì bỏ qua.
 *
 * Chạy trên hosting: đăng nhập admin rồi mở /iso2/import_kehoach_baoduong_khi.php
 *   - "Chạy thử": hiển thị kết quả, không ghi DB.  - "Ghi vào DB": import trong một transaction.
 * Chạy bằng dòng lệnh: php import_kehoach_baoduong_khi.php [--apply]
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
const YEARS = [2026, 2027];
const CREATED_BY = 'import_kehoach_baoduong_khi';

const PLACE_KV2 = 'Trung tâm KĐ KTAT Khu vực 2';
const PLACE_KV2_SHORT = 'TT KĐ KTAT KV2';
const PLACE_COMPRESSOR = 'TT KĐ KTAT KV2 / ĐVL / CĐ';
const PLACE_COSO = 'XN Cơ điện';

/**
 * Mỗi dòng: nhóm, stt, tên, ký hiệu, số máy, nơi thực hiện, các tháng, ghi chú thêm.
 *
 * @return array<int, array{group:string, stt:string, ten:string, kyhieu:string, somay:string, noi:string, months:int[], note:string}>
 */
function planData(): array
{
    $r = static fn(string $group, string $stt, string $ten, string $kyhieu, string $somay, string $noi, array $months, string $note = ''): array
        => ['group' => $group, 'stt' => $stt, 'ten' => $ten, 'kyhieu' => $kyhieu, 'somay' => $somay, 'noi' => $noi, 'months' => $months, 'note' => $note];

    return [
        // I. Trạm carota khí
        $r('I', '1', 'Trạm carota khí', 'ML-MLU-04', '1010778', PLACE_KV2, [1]),
        $r('I', '2', 'Trạm carota khí', 'ML-MLU-05', '1010836', PLACE_KV2, [12]),
        $r('I', '3', 'Trạm carota khí', 'ML-MLU-06', '1010879', PLACE_KV2, [10]),
        $r('I', '4', 'Trạm carota khí', 'ML-MLU-08', '1010933', PLACE_KV2, [8]),
        $r('I', '5', 'Trạm carota khí', 'ML-MLU-09', '1010905', PLACE_KV2, [5]),
        $r('I', '6', 'Trạm carota khí', 'ML-MLU-10', '1010898', PLACE_KV2, [9]),
        $r('I', '7', 'Trạm carota khí', 'ML-MLU-11', 'PTPS-14215', PLACE_KV2, [8]),
        $r('I', '8', 'Trạm carota khí', 'ML-MLU-12', 'PTPS-15123', PLACE_KV2, [4]),
        // II. Container
        $r('II', '1', 'Container đựng vật tư', 'ML-CON-03', '', PLACE_KV2, [5, 11]),
        $r('II', '2', 'Container đựng vật tư', 'ML-CON-04', '', PLACE_KV2, [3, 9]),
        $r('II', '3', 'Container đựng vật tư', 'ML-CON-05', '', PLACE_KV2, [4, 10]),
        $r('II', '4', 'Container đựng vật tư', 'ML-CON-01', '', PLACE_KV2, [3, 9]),
        // III. Cáp cầu trạm
        $r('III', '1', 'Cáp cầu trạm', 'ML-MLU-08S', '', PLACE_KV2, [3]),
        $r('III', '2', 'Cáp cầu trạm', 'ML-MLU-09S', '', PLACE_KV2, [10]),
        $r('III', '3', 'Cáp cầu trạm', 'ML-MLU-10S', '', PLACE_KV2, [9]),
        $r('III', '4', 'Cáp cầu trạm', 'ML-MLU-11S', '', PLACE_KV2, [10]),
        $r('III', '5', 'Cáp cầu trạm', 'ML-MLU-12S', '', PLACE_KV2, [4]),
        // IV. Dây AT làm việc trên cao
        $r('IV', '1', 'Dây AT làm việc trên cao', '', '', PLACE_KV2_SHORT, [2, 8]),
        // V. Máy nén khí
        $r('V', '1', 'Máy nén khí', 'AEROTEC EXT/25L', '382655', PLACE_COMPRESSOR, [3]),
        $r('V', '1.1', 'Bình khí nén', '', '', PLACE_COMPRESSOR, [3]),
        $r('V', '1.2', 'Đồng hồ đi kèm', '', '', PLACE_COMPRESSOR, [3]),
        $r('V', '1.3', 'Van an toàn đi kèm', '', '', PLACE_COMPRESSOR, [3]),
        // VI. Đồng hồ đo áp suất (số lượng ghi ở ghi chú)
        $r('VI', '1', 'Đồng hồ đo áp suất 0-2.5 bar', '', '', PLACE_COSO, [6, 12], 'SL: 3 cái'),
        $r('VI', '2', 'Đồng hồ đo áp suất 0-6 bar', '', '', PLACE_COSO, [6, 12], 'SL: 6 cái'),
        $r('VI', '3', 'Đồng hồ đo áp suất 0-12 bar', '', '', PLACE_COSO, [6, 12], 'SL: 3 cái'),
    ];
}

function quartersFromMonths(array $months): array
{
    $quarters = [];
    foreach ($months as $m) {
        $quarters[(int)ceil($m / 3)] = true;
    }
    $quarters = array_keys($quarters);
    sort($quarters);
    return $quarters;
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
    foreach (['mavt', 'tenvt', 'somay', 'model', 'mamay'] as $c) {
        $len[$c] = columnLength($db, 'thietbi_iso', $c);
    }
    $planLen = [
        'ten_thietbi' => columnLength($db, 'ke_hoach_bao_duong_dinh_ky_iso', 'ten_thietbi'),
        'so_serial' => columnLength($db, 'ke_hoach_bao_duong_dinh_ky_iso', 'so_serial'),
        'ghi_chu' => columnLength($db, 'ke_hoach_bao_duong_dinh_ky_iso', 'ghi_chu'),
    ];

    $warnings = [];
    $unit = $db->prepare('SELECT COUNT(*) FROM donvi_iso WHERE TRIM(madv) = ?');
    $unit->execute([MADV]);
    if ((int)$unit->fetchColumn() === 0) {
        $warnings[] = 'madv "' . MADV . '" chưa có trong donvi_iso';
    }

    $khiDevices = $db->prepare('SELECT stt, mavt, tenvt, somay, model FROM thietbi_iso WHERE TRIM(madv) = ?');
    $khiDevices->execute([MADV]);
    $existingDevices = $khiDevices->fetchAll(PDO::FETCH_ASSOC);

    $insertDevice = $db->prepare(
        'INSERT INTO thietbi_iso (mavt, tenvt, somay, model, homay, dienap, thongtincb, loaidau, mucdau, madv, bdtime, ngayktsd, tlkt, hosomay, mamay)
         VALUES (:mavt, :tenvt, :somay, :model, :homay, :dienap, :thongtincb, :loaidau, :mucdau, :madv, :bdtime, :ngayktsd, :tlkt, :hosomay, :mamay)'
    );
    $findPlans = $db->prepare('SELECT qui_1, qui_2, qui_3, qui_4 FROM ke_hoach_bao_duong_dinh_ky_iso WHERE nam = ? AND thietbi_id = ?');
    $insertPlan = $db->prepare(
        'INSERT INTO ke_hoach_bao_duong_dinh_ky_iso
         (thietbi_id, nam, ten_thietbi, so_serial, nhomsc, qui_1, qui_2, qui_3, qui_4, donvi_lam_chinh, donvi_lam_phu, ghi_chu, created_by)
         VALUES (:thietbi_id, :nam, :ten_thietbi, :so_serial, :nhomsc, :qui_1, :qui_2, :qui_3, :qui_4, :donvi_lam_chinh, :donvi_lam_phu, :ghi_chu, :created_by)'
    );

    $stat = ['device_new' => 0, 'device_reuse' => 0, 'plan_new' => 0, 'plan_skip' => 0];
    $devices = [];
    $plans = [];
    $usedKeys = [];

    $db->beginTransaction();
    try {
        foreach ($data as $r) {
            $code = $r['group'] . '.' . $r['stt'];
            $mavt = $r['kyhieu'] !== '' ? $r['kyhieu'] : $r['ten'];
            $somay = $r['somay'] !== '' ? $r['somay'] : ($r['kyhieu'] !== '' ? $r['kyhieu'] : 'KHI-' . $r['group'] . '-' . $r['stt']);
            $tenvt = $r['kyhieu'] !== '' && mb_stripos($r['ten'], $r['kyhieu']) === false ? $r['ten'] . ' ' . $r['kyhieu'] : $r['ten'];
            if ($len['mavt'] > 0 && strlen($mavt) > $len['mavt']) {
                throw new RuntimeException("$code: mavt quá dài (>{$len['mavt']} ký tự): $mavt");
            }
            $tenvt = fitLength($tenvt, $len['tenvt']);
            $somay = fitLength($somay, $len['somay']);

            // Dùng lại thiết bị KHI sẵn có: khớp ký hiệu/số máy với mavt hoặc somay, hoặc trùng đúng tên
            $keys = array_values(array_filter([$r['kyhieu'], $r['somay']], fn($k) => $k !== ''));
            $existing = null;
            $matchedBy = '';
            foreach ($existingDevices as $d) {
                $dm = trim((string)$d['mavt']);
                $ds = trim((string)$d['somay']);
                if ($keys !== [] && (array_intersect($keys, [$dm, $ds]) !== [])) {
                    $existing = $d;
                    $matchedBy = 'ký hiệu/số máy';
                    break;
                }
                if ($keys === [] && trim((string)$d['tenvt']) === $r['ten']) {
                    $existing = $d;
                    $matchedBy = 'tên';
                    break;
                }
            }
            if ($existing && isset($usedKeys[$existing['stt']])) {
                $warnings[] = "$code: thiết bị #{$existing['stt']} đã được dòng {$usedKeys[$existing['stt']]} dùng, tạo thiết bị mới";
                $existing = null;
            }

            $mamay = fitLength(implode('-', array_filter([$mavt, $somay !== $mavt ? $somay : ''], fn($p) => $p !== '')), $len['mamay']);
            $deviceParams = [
                'mavt' => $mavt, 'tenvt' => $tenvt, 'somay' => $somay, 'model' => '',
                'homay' => '', 'dienap' => '', 'thongtincb' => '', 'loaidau' => '', 'mucdau' => '',
                'madv' => MADV, 'bdtime' => 0, 'ngayktsd' => date('Y-m-d'),
                'tlkt' => '', 'hosomay' => '', 'mamay' => $mamay,
            ];
            $bind = fn(array $params): array => array_combine(array_map(fn($k) => ":$k", array_keys($params)), $params);

            if ($existing) {
                $stt = (int)$existing['stt'];
                $usedKeys[$stt] = $code;
                $stat['device_reuse']++;
                $deviceNote = "dùng lại #$stt (khớp theo $matchedBy: {$existing['mavt']} / {$existing['somay']})";
            } else {
                $stt = 0;
                if ($apply) {
                    $insertDevice->execute($bind($deviceParams));
                    $stt = (int)$db->lastInsertId();
                    $usedKeys[$stt] = $code;
                }
                $stat['device_new']++;
                $deviceNote = $apply ? "thêm mới #$stt" : 'sẽ thêm mới';
            }
            $devices[] = [$code, $mavt, $tenvt, $somay, $deviceNote];

            $note = fitLength(trim('Nơi thực hiện: ' . $r['noi'] . ($r['note'] !== '' ? ' - ' . $r['note'] : '')), $planLen['ghi_chu']);
            foreach (YEARS as $nam) {
                $covered = [];
                if ($stt > 0) {
                    $findPlans->execute([$nam, $stt]);
                    foreach ($findPlans->fetchAll(PDO::FETCH_ASSOC) as $p) {
                        for ($q = 1; $q <= 4; $q++) {
                            if (trim((string)$p["qui_$q"]) !== '') {
                                $covered[$q] = true;
                            }
                        }
                    }
                }
                foreach (quartersFromMonths($r['months']) as $q) {
                    $params = [
                        'thietbi_id' => $stt, 'nam' => $nam,
                        'ten_thietbi' => fitLength($tenvt, $planLen['ten_thietbi']),
                        'so_serial' => fitLength($somay, $planLen['so_serial']),
                        'nhomsc' => '', 'qui_1' => '', 'qui_2' => '', 'qui_3' => '', 'qui_4' => '',
                        'donvi_lam_chinh' => MADV, 'donvi_lam_phu' => '', 'ghi_chu' => $note, 'created_by' => CREATED_BY,
                    ];
                    $params["qui_$q"] = 'TO';
                    $months = implode(',', array_filter($r['months'], fn($m) => (int)ceil($m / 3) === $q));

                    if (isset($covered[$q])) {
                        $stat['plan_skip']++;
                        $plans[] = [$code, $nam, "Q$q (T$months)", $tenvt, 'đã có trong kế hoạch, bỏ qua'];
                        continue;
                    }
                    if ($apply) {
                        $insertPlan->execute($bind($params));
                        if (!$isCli) {
                            logBaoDuongActivity($db, 'INSERT', (int)$db->lastInsertId(), null, $params + ['via' => CREATED_BY]);
                        }
                    }
                    $stat['plan_new']++;
                    $plans[] = [$code, $nam, "Q$q (T$months)", $tenvt, $apply ? 'đã thêm' : 'sẽ thêm mới'];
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

    $lines[] = 'Số dòng trong bảng: ' . count($data) . ' | năm: ' . implode(', ', YEARS) . ' | đơn vị chính: ' . MADV;
    $lines[] = "Thiết bị mới: {$stat['device_new']}, dùng lại: {$stat['device_reuse']} | kế hoạch mới: {$stat['plan_new']}, bỏ qua: {$stat['plan_skip']}";
    foreach ($warnings as $w) {
        $lines[] = "Cảnh báo - $w";
    }
    $lines[] = $apply ? 'ĐÃ GHI VÀO DB. Hãy xóa file import_kehoach_baoduong_khi.php khỏi hosting.' : 'Chưa ghi gì vào DB.';
    return ['lines' => $lines, 'devices' => $devices, 'plans' => $plans];
}

$tables = [
    'thietbi_iso' => ['Mục', 'mavt', 'tenvt', 'somay', 'Kết quả'],
    'ke_hoach_bao_duong_dinh_ky_iso' => ['Mục', 'Năm', 'Quí (tháng)', 'Thiết bị', 'Kết quả'],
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
if (empty($_SESSION['import_bd_khi_csrf'])) {
    $_SESSION['import_bd_khi_csrf'] = bin2hex(random_bytes(16));
}

$result = null;
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!hash_equals($_SESSION['import_bd_khi_csrf'], (string)($_POST['csrf'] ?? ''))) {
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
  <title>Import kế hoạch bảo dưỡng định kỳ đội KHI</title>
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
  <h1>Import kế hoạch bảo dưỡng định kỳ đội <?= $h(MADV) ?> (năm <?= $h(implode(', ', YEARS)) ?>)</h1>
  <p class="note">Thiết bị &rarr; <b>thietbi_iso</b> (madv <?= $h(MADV) ?>), kế hoạch &rarr; <b>ke_hoach_bao_duong_dinh_ky_iso</b> (ĐV chính <?= $h(MADV) ?>, TO theo quí suy ra từ tháng).
     Quí đã có dòng kế hoạch thì bỏ qua. Hãy đối chiếu bảng chạy thử với file gốc trước khi ghi.</p>
  <?php if ($error !== ''): ?><div class="err"><?= $h($error) ?></div><?php endif; ?>
  <form method="post">
    <input type="hidden" name="csrf" value="<?= $h($_SESSION['import_bd_khi_csrf']) ?>">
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
