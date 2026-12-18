<?php
declare(strict_types=1);

/**
 * Import kế hoạch bảo dưỡng định kỳ đơn vị XDT năm 2027 (bảng "Kế hoạch tháng", 29 thiết bị) vào:
 *   1. thietbi_iso                        (danh mục thiết bị, madv XDT)
 *   2. ke_hoach_bao_duong_dinh_ky_iso     (kế hoạch bảo dưỡng - trang kehoachbaoduong2027.php)
 *
 * Quy tắc (giống import_kehoach_baoduong_khi_2026.php):
 *   - Thiết bị: mavt = tên thiết bị, somay = Số, model để trống. Không dùng Số làm mavt vì nhiều thiết bị khác nhau
 *     cùng số "01"/"02", sẽ trùng khóa (mavt, somay, model). Thiết bị XDT đã có (cùng tên + số, không phân biệt hoa thường)
 *     thì dùng lại, giữ nguyên dữ liệu. Năm SX không có trong bảng nên ngayktsd = 1970-01-01 (như thêm tay trên trang).
 *   - Người/Đơn vị quản lý thiết bị -> thietbi_iso.nguoi_quanly; ghi chú -> thietbi_iso.ghi_chu = 'thiết bị BDĐK XĐT'.
 *     Thiết bị mới được ghi cả hai; thiết bị cũ chỉ được gán cột đang trống. Cần chạy trước
 *     migrations/20261210_add_ghi_chu_nguoi_quanly_thietbi_iso.sql (thêm hai cột này vào thietbi_iso).
 *   - Kế hoạch: đơn vị làm chính = XDT. Quí suy ra từ các tháng được tô màu (T1-3 -> qui_1, T4-6 -> qui_2,
 *     T7-9 -> qui_3, T10-12 -> qui_4); mỗi quí có ít nhất một tháng được tô là một dòng kế hoạch riêng (lưu 'TO'),
 *     nên thiết bị tô tháng 2-4 hoặc 5-7 sẽ có 2 dòng (2 quí). Quí đã có dòng kế hoạch (cùng năm + thiết bị) thì bỏ qua.
 *
 * Chạy trên hosting: đăng nhập admin rồi mở /iso2/import_kehoach_baoduong_xdt_2027.php
 *   - "Chạy thử": hiển thị kết quả, không ghi DB.  - "Ghi vào DB": import trong một transaction.
 * Chạy bằng dòng lệnh: php import_kehoach_baoduong_xdt_2027.php [--apply]
 *
 * Chạy lại an toàn. Xóa file này khỏi hosting sau khi import xong.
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

const MADV = 'XDT';
const NAM = 2027;
const MARK = 'TO';
const GHI_CHU = 'thiết bị BDĐK XĐT';
const NGAY_KTSD_MAC_DINH = '1970-01-01';
const CREATED_BY = 'import_kehoach_baoduong_xdt_2027';

/**
 * Mỗi dòng: STT, tên thiết bị, Số, Người/Đơn vị quản lý thiết bị, [các tháng được tô màu].
 *
 * @return array<int, array{stt:int, ten:string, sn:string, owner:string, months:int[], quarters:int[]}>
 */
function planData(): array
{
    $diep = 'Vũ Xuân Diệu';
    $huy = 'Trần Quốc Huy';
    $duc = 'Vũ Anh Đức';
    $sang = 'Trương Ngọc Sang';
    $q1 = [1, 2, 3];

    $raw = [
        [1, 'Biến áp nguồn cấp cho máy RSCT Halliburton', '02', $diep, $q1],
        [2, 'Biến áp nguồn cấp cho máy Halliburton hệ DITS', '01', $diep, $q1],
        [3, 'D4MP-C', '02', $diep, $q1],
        [4, 'D4MP-C', '01', $diep, $q1],
        [5, 'Laptest-máy tính và phần mềm Insite Toshiba', '02', $diep, $q1],
        [6, 'Máy đo điện trở suất dung dịch Faan 930', '10099930', $huy, $q1],
        [7, 'Máy nạp từ cho CCL PMPA-0F018', '3.2559', $duc, $q1],
        [8, 'Phần mềm Warrior 7.03', '', $diep, $q1],
        [9, 'Bảng STIP - Nguồn 220VAC', '01', $diep, $q1],
        [10, 'Nguồn KIKUSUI PCR-500L', 'BM005854', $sang, $q1],
        [11, 'Nguồn KIKUSUI PCR-500L', 'AG002747', $sang, $q1],
        [12, 'Nguồn KIKUSUI PCR-500L', 'CJ001668', $sang, $q1],
        [13, 'Nguồn KIKUSUI PCR-500L', 'CJ001667', $sang, $q1],
        [14, 'Nguồn KIKUSUI PCR-500L', 'FE002653', $sang, $q1],
        [15, 'Nguồn GW INSTEK ASR-2050 R', 'GEY 200521', $diep, $q1],
        [16, 'Nguồn GW INSTEK ASR-2100 R', 'GEY170610', $diep, $q1],
        [17, 'Nguồn GW INSTEK GPR-30H10D', 'GEW871029', $diep, $q1],
        [18, 'INVERTER ARES 10kVA', '8080020', $diep, $q1],
        [19, 'INVERTER ARES 3kVA', '001', $diep, $q1],
        [20, 'Trạm đo KasKad, dùng để sửa chữa máy giếng KasKad', '03712', $duc, [2, 3, 4]],
        [21, 'Trạm đo Memory, dùng để sửa chữa máy giếng Memory', '03110', $duc, [2, 3, 4]],
        [22, 'Bộ chuẩn máy đo điện trở suất giếng khoan BK', '189.057', $duc, [5, 6, 7]],
        [23, 'Buồng chuẩn cho máy đo EMR', '', $sang, [5, 6, 7]],
        [24, 'Bộ đĩa cân chuẩn máy cho thủ vỉa - DHI', '', $sang, [5, 6, 7]],
        [25, 'Nguồn Kikusui PCR-SGOMA', 'FU 004609', $diep, $q1],
        [26, 'Lò nung nhiệt máy giếng', '158506', $diep, [4, 5, 6]],
        [27, 'Lò nung nhiệt máy giếng', '158507', $diep, [4, 5, 6]],
        [28, 'Lò nung nhiệt máy giếng', '158505', $sang, [4, 5, 6]],
        [29, 'Lò chuẩn áp suất nhiệt độ', '001', $diep, $q1],
    ];

    $rows = [];
    foreach ($raw as [$stt, $ten, $sn, $owner, $months]) {
        $quarters = array_values(array_unique(array_map(static fn(int $m): int => (int)ceil($m / 3), $months)));
        sort($quarters);
        $rows[] = ['stt' => $stt, 'ten' => $ten, 'sn' => $sn, 'owner' => $owner, 'months' => $months, 'quarters' => $quarters];
    }
    return $rows;
}

function normalize(string $s): string
{
    return mb_strtolower(trim((string)preg_replace('/\s+/u', ' ', $s)));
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

    $noteLen = columnLength($db, 'thietbi_iso', 'ghi_chu');
    $managerLen = columnLength($db, 'thietbi_iso', 'nguoi_quanly');
    if ($noteLen === 0 || $managerLen === 0) {
        throw new RuntimeException('thietbi_iso chưa có cột ghi_chu / nguoi_quanly. Hãy chạy migrations/20261210_add_ghi_chu_nguoi_quanly_thietbi_iso.sql trước.');
    }
    if (mb_strlen(GHI_CHU) > $noteLen) {
        throw new RuntimeException('Ghi chú dài hơn cột thietbi_iso.ghi_chu (' . $noteLen . ' ký tự).');
    }
    $warnings = [];
    $unit = $db->prepare('SELECT COUNT(*) FROM donvi_iso WHERE TRIM(madv) = ?');
    $unit->execute([MADV]);
    if ((int)$unit->fetchColumn() === 0) {
        $warnings[] = 'madv "' . MADV . '" chưa có trong donvi_iso';
    }

    $existingStmt = $db->prepare(
        'SELECT stt, mavt, tenvt, somay, ghi_chu, nguoi_quanly FROM thietbi_iso WHERE TRIM(madv) = ?'
    );
    $existingStmt->execute([MADV]);
    $existingDevices = $existingStmt->fetchAll(PDO::FETCH_ASSOC);

    $findKey = $db->prepare('SELECT stt FROM thietbi_iso WHERE mavt = ? AND somay = ? AND model = ? LIMIT 1');
    $insertDevice = $db->prepare(
        'INSERT INTO thietbi_iso (mavt, tenvt, somay, model, homay, dienap, thongtincb, loaidau, mucdau, madv, bdtime, ngayktsd,         tlkt, hosomay, mamay, ghi_chu, nguoi_quanly)
                 VALUES (:mavt, :tenvt, :somay, :model, :homay, :dienap, :thongtincb, :loaidau, :mucdau, :madv, :bdtime, :ngayktsd, :tlkt, :hosomay, :mamay, :ghi_chu, :nguoi_quanly)'
    );
            $updateNote = $db->prepare('UPDATE thietbi_iso SET ghi_chu = ? WHERE stt = ?');
            $updateManager = $db->prepare('UPDATE thietbi_iso SET nguoi_quanly = ? WHERE stt = ?');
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
    $usedKeys = [];

    $db->beginTransaction();
    try {
        foreach ($data as $r) {
            $tenvt = fitLength($r['ten'], $len['tenvt']);
            $somay = fitLength($r['sn'], $len['somay']);
            $owner = $r['owner'];

            $existing = null;
            foreach ($existingDevices as $d) {
                if (isset($used[(int)$d['stt']])) {
                    continue;
                }
                if (normalize((string)$d['tenvt']) === normalize($tenvt) && normalize((string)$d['somay']) === normalize($somay)) {
                    $existing = $d;
                    break;
                }
            }

            $deviceNote = '';
            if ($existing) {
                $stt = (int)$existing['stt'];
                $mavt = (string)$existing['mavt'];
                $stat['device_reuse']++;
                $deviceNote = "dùng lại #$stt";
                foreach ([
                    ['ghi_chu', GHI_CHU, $updateNote, 'ghi chú'],
                    ['nguoi_quanly', $owner, $updateManager, 'người quản lý'],
                ] as [$column, $value, $update, $label]) {
                    if (trim((string)($existing[$column] ?? '')) === '') {
                        if ($apply) {
                            $update->execute([$value, $stt]);
                        }
                        $deviceNote .= ($apply ? ' | đã gán ' : ' | sẽ gán ') . $label;
                    } else {
                        $deviceNote .= " | giữ $label cũ";
                    }
                }
            } else {
                $mavt = fitLength($r['ten'], $len['mavt']);
                $key = fn(string $m): string => normalize($m) . '|' . normalize($somay);
                $findKey->execute([$mavt, $somay, '']);
                if ($findKey->fetchColumn() !== false || isset($usedKeys[$key($mavt)])) {
                    // Trùng khóa (mavt, somay, model) với thiết bị khác -> thêm hậu tố STT
                    $suffix = '-' . $r['stt'];
                    $mavt = ($len['mavt'] > 0 ? mb_strcut($r['ten'], 0, $len['mavt'] - strlen($suffix)) : $r['ten']) . $suffix;
                    $warnings[] = "{$r['stt']}: trùng khóa thiết bị, dùng mavt = $mavt";
                }
                $usedKeys[$key($mavt)] = true;

                $deviceParams = [
                    'mavt' => $mavt, 'tenvt' => $tenvt, 'somay' => $somay, 'model' => '',
                    'homay' => '', 'dienap' => '', 'thongtincb' => '', 'loaidau' => '', 'mucdau' => '',
                    'madv' => MADV, 'bdtime' => 0, 'ngayktsd' => NGAY_KTSD_MAC_DINH,
                    'tlkt' => '', 'hosomay' => '',
                    'mamay' => fitLength(implode('-', array_filter([$mavt, $somay], fn($p) => $p !== '')), $len['mamay']),
                    'ghi_chu' => GHI_CHU, 'nguoi_quanly' => fitLength($owner, $managerLen),
                ];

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
            $devices[] = [$r['stt'], $mavt, $somay, $tenvt, $owner, $deviceNote];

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
            $monthLabel = 'T' . implode(',', $r['months']);
            foreach ($r['quarters'] as $q) {
                if (isset($covered[$q])) {
                    $stat['plan_skip']++;
                    $plans[] = [$r['stt'], $monthLabel, "Q$q", MARK, $tenvt, 'đã có trong kế hoạch, bỏ qua'];
                    continue;
                }
                $params = [
                    'thietbi_id' => $stt, 'nam' => NAM,
                    'ten_thietbi' => fitLength($tenvt, $planLen['ten_thietbi']),
                    'so_serial' => fitLength($somay, $planLen['so_serial']),
                    'nhomsc' => '', 'qui_1' => '', 'qui_2' => '', 'qui_3' => '', 'qui_4' => '',
                    'donvi_lam_chinh' => MADV, 'donvi_lam_phu' => '',
                    'ghi_chu' => '', 'created_by' => CREATED_BY,
                ];
                $params["qui_$q"] = MARK;
                if ($apply) {
                    $insertPlan->execute($bind($params));
                    if (!$isCli) {
                        logBaoDuongActivity($db, 'INSERT', (int)$db->lastInsertId(), null, $params + ['via' => CREATED_BY]);
                    }
                }
                $stat['plan_new']++;
                $plans[] = [$r['stt'], $monthLabel, "Q$q", MARK, $tenvt, $apply ? 'đã thêm' : 'sẽ thêm mới'];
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
    $lines[] = $apply ? 'ĐÃ GHI VÀO DB. Hãy xóa file import_kehoach_baoduong_xdt_2027.php khỏi hosting.' : 'Chưa ghi gì vào DB.';
    return ['lines' => $lines, 'devices' => $devices, 'plans' => $plans];
}

$tables = [
    'thietbi_iso' => ['STT', 'mavt', 'somay', 'tenvt', 'nguoi_quanly', 'Kết quả'],
    'ke_hoach_bao_duong_dinh_ky_iso' => ['STT', 'Tháng tô màu', 'Quí', 'Ký hiệu', 'Thiết bị', 'Kết quả'],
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
if (empty($_SESSION['import_bd_xdt_2027_csrf'])) {
    $_SESSION['import_bd_xdt_2027_csrf'] = bin2hex(random_bytes(16));
}

$result = null;
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!hash_equals($_SESSION['import_bd_xdt_2027_csrf'], (string)($_POST['csrf'] ?? ''))) {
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
  <title>Import kế hoạch bảo dưỡng <?= $h(MADV) ?> <?= NAM ?></title>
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
  <h1>Import kế hoạch bảo dưỡng định kỳ <?= $h(MADV) ?> năm <?= NAM ?></h1>
  <p class="note">Thiết bị &rarr; <b>thietbi_iso</b> (madv <?= $h(MADV) ?>, mavt = tên, somay = Số), kế hoạch &rarr; <b>ke_hoach_bao_duong_dinh_ky_iso</b>
     (đơn vị làm chính <?= $h(MADV) ?>, mỗi quí một dòng, <?= $h(MARK) ?>). Thiết bị có sẵn thì dùng lại; quí đã có dòng kế hoạch thì bỏ qua.
     Hãy đối chiếu bảng chạy thử với file gốc trước khi ghi.</p>
  <?php if ($error !== ''): ?><div class="err"><?= $h($error) ?></div><?php endif; ?>
  <form method="post">
    <input type="hidden" name="csrf" value="<?= $h($_SESSION['import_bd_xdt_2027_csrf']) ?>">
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
