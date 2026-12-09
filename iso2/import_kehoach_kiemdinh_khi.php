<?php
declare(strict_types=1);

/**
 * Import kế hoạch kiểm định đội KHI (Đội Carota khí) năm 2026 và 2027 vào:
 *   1. thietbihckd_iso            (danh mục thiết bị, bộ phận KHI - hiện ở kehoach_thietbi_doi.php)
 *   2. kehoach_kiemdinh_2026_iso  (kế hoạch theo tháng: thang_thuchien = đợt 1, thang_dot2 = đợt 2)
 *
 * Quy tắc:
 *   - Mỗi dòng bảng là một thiết bị. Mã vật tư = ký hiệu nếu có, không thì tên + quy cách;
 *     số máy = số máy nếu có, không thì ký hiệu hoặc mã dòng KHI-<nhóm>-<stt>. Khớp theo (mavattu, somay).
 *   - Thiết bị đã có thì giữ nguyên dữ liệu danh mục; đã có nhưng thuộc bộ phận khác thì bỏ qua và báo.
 *   - Kế hoạch của thiết bị trong từng năm bị ghi đè bằng dữ liệu trong file này.
 *   - Năm đang khoá (kehoach_<năm>_lock.flag) bị bỏ qua.
 *
 * Chạy trên hosting: đăng nhập admin rồi mở /iso2/import_kehoach_kiemdinh_khi.php
 *   - "Chạy thử": hiển thị kết quả, không ghi DB.  - "Ghi vào DB": import trong một transaction.
 * Chạy bằng dòng lệnh: php import_kehoach_kiemdinh_khi.php [--apply]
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
    require_once __DIR__ . '/includes/ActivityLogger.php';
    requireAuth();
    if (!hasRole(ROLE_ADMIN)) {
        http_response_code(403);
        exit('Chỉ admin mới được chạy import này.');
    }
    header('Content-Type: text/html; charset=UTF-8');
}

mb_internal_encoding('UTF-8');

const BOPHAN = 'KHI';
const YEARS = [2026, 2027];

const PLACE_KV2 = 'Trung tâm KĐ KTAT Khu vực 2';
const PLACE_KV2_SHORT = 'TT KĐ KTAT KV2';
const PLACE_COMPRESSOR = 'TT KĐ KTAT KV2 / ĐVL / CĐ';
const PLACE_COSO = 'XN Cơ điện';

/**
 * Mỗi dòng: nhóm, stt, tên, ký hiệu, số máy, hãng SX, nơi thực hiện, các tháng (1-2 tháng), ghi chú thêm.
 *
 * @return array<int, array{group:string, stt:string, ten:string, kyhieu:string, somay:string, hang:string, noi:string, months:int[], note:string}>
 */
function planData(): array
{
    $r = static fn(string $group, string $stt, string $ten, string $kyhieu, string $somay, string $hang, string $noi, array $months, string $note = ''): array
        => ['group' => $group, 'stt' => $stt, 'ten' => $ten, 'kyhieu' => $kyhieu, 'somay' => $somay, 'hang' => $hang, 'noi' => $noi, 'months' => $months, 'note' => $note];

    return [
        // I. Trạm carota khí
        $r('I', '1', 'Trạm carota khí', 'ML-MLU-04', '1010778', 'Schlumberger', PLACE_KV2, [1]),
        $r('I', '2', 'Trạm carota khí', 'ML-MLU-05', '1010836', 'Schlumberger', PLACE_KV2, [12]),
        $r('I', '3', 'Trạm carota khí', 'ML-MLU-06', '1010879', 'Schlumberger', PLACE_KV2, [10]),
        $r('I', '4', 'Trạm carota khí', 'ML-MLU-08', '1010933', 'Schlumberger', PLACE_KV2, [8]),
        $r('I', '5', 'Trạm carota khí', 'ML-MLU-09', '1010905', 'Schlumberger', PLACE_KV2, [5]),
        $r('I', '6', 'Trạm carota khí', 'ML-MLU-10', '1010898', 'Schlumberger', PLACE_KV2, [9]),
        $r('I', '7', 'Trạm carota khí', 'ML-MLU-11', 'PTPS-14215', 'Petroservices', PLACE_KV2, [8]),
        $r('I', '8', 'Trạm carota khí', 'ML-MLU-12', 'PTPS-15123', 'Petroservices', PLACE_KV2, [4]),
        // II. Container
        $r('II', '1', 'Container đựng vật tư', 'ML-CON-03', '', 'Việt Nam', PLACE_KV2, [5, 11]),
        $r('II', '2', 'Container đựng vật tư', 'ML-CON-04', '', 'Việt Nam', PLACE_KV2, [3, 9]),
        $r('II', '3', 'Container đựng vật tư', 'ML-CON-05', '', 'Việt Nam', PLACE_KV2, [4, 10]),
        $r('II', '4', 'Container đựng vật tư', 'ML-CON-01', '', 'Việt Nam', PLACE_KV2, [3, 9]),
        // III. Cáp cầu trạm
        $r('III', '1', 'Cáp cầu trạm', 'ML-MLU-08S', '', 'Việt Nam', PLACE_KV2, [3]),
        $r('III', '2', 'Cáp cầu trạm', 'ML-MLU-09S', '', 'Schlumberger', PLACE_KV2, [10]),
        $r('III', '3', 'Cáp cầu trạm', 'ML-MLU-10S', '', 'Schlumberger', PLACE_KV2, [9]),
        $r('III', '4', 'Cáp cầu trạm', 'ML-MLU-11S', '', 'Petroservices', PLACE_KV2, [10]),
        $r('III', '5', 'Cáp cầu trạm', 'ML-MLU-12S', '', 'Petroservices', PLACE_KV2, [4]),
        // IV. Dây AT làm việc trên cao
        $r('IV', '1', 'Dây AT làm việc trên cao', '', '', '', PLACE_KV2_SHORT, [2, 8]),
        // V. Máy nén khí
        $r('V', '1', 'Máy nén khí', 'AEROTEC EXT/25L', '382655', 'Italy', PLACE_COMPRESSOR, [3]),
        $r('V', '1.1', 'Bình khí nén', '', '', '', PLACE_COMPRESSOR, [3]),
        $r('V', '1.2', 'Đồng hồ đi kèm', '', '', '', PLACE_COMPRESSOR, [3]),
        $r('V', '1.3', 'Van an toàn đi kèm', '', '', '', PLACE_COMPRESSOR, [3]),
        // VI. Đồng hồ đo áp suất (cột Ký hiệu là dải đo, cột Số máy là số lượng)
        $r('VI', '1', 'Đồng hồ đo áp suất 0-2.5 bar', '', '', '', PLACE_COSO, [6, 12], 'SL: 3 cái'),
        $r('VI', '2', 'Đồng hồ đo áp suất 0-6 bar', '', '', '', PLACE_COSO, [6, 12], 'SL: 6 cái'),
        $r('VI', '3', 'Đồng hồ đo áp suất 0-12 bar', '', '', '', PLACE_COSO, [6, 12], 'SL: 3 cái'),
    ];
}

function columnLength(PDO $db, string $table, string $column): int
{
    $stmt = $db->prepare('SELECT CHARACTER_MAXIMUM_LENGTH FROM INFORMATION_SCHEMA.COLUMNS
                          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?');
    $stmt->execute([$table, $column]);
    return (int)$stmt->fetchColumn();
}

/** @return array{lines: string[], rows: array<int, array>} */
function runImport(bool $apply): array
{
    global $isCli;
    $db = getDBConnection();
    $logger = $isCli ? null : new ActivityLogger($db);
    $lines = [$apply ? '=== GHI DỮ LIỆU ===' : '=== CHẠY THỬ (không ghi DB) ==='];
    $data = planData();

    $limits = [];
    foreach (['mavattu', 'tenviettat', 'tenthietbi', 'somay', 'hangsx'] as $c) {
        $limits[$c] = columnLength($db, 'thietbihckd_iso', $c);
    }
    $planYears = [];
    foreach (YEARS as $nam) {
        if (file_exists(__DIR__ . '/kehoach_' . $nam . '_lock.flag')) {
            $lines[] = "Cảnh báo - năm $nam đang bị khoá, bỏ qua năm này";
        } else {
            $planYears[] = $nam;
        }
    }

    $find = $db->prepare('SELECT * FROM thietbihckd_iso WHERE mavattu = :mavattu AND somay = :somay LIMIT 1');
    $insertDevice = $db->prepare(
        'INSERT INTO thietbihckd_iso (mavattu, tenviettat, tenthietbi, somay, hangsx, bophansh, chusohuu, loaitb, thoihankd, ngayktnghiemthu, tlkt, danchuan)
         VALUES (:mavattu, :tenviettat, :tenthietbi, :somay, :hangsx, :bophansh, :chusohuu, :loaitb, :thoihankd, :ngayktnghiemthu, :tlkt, :danchuan)'
    );
    $deletePlan = $db->prepare('DELETE FROM kehoach_kiemdinh_2026_iso WHERE stt = :stt AND nam_kehoach = :nam');
    $insertPlan = $db->prepare(
        'INSERT INTO kehoach_kiemdinh_2026_iso
         (stt, ten_thietbi, ky_hieu, hang_sanxuat, so_may, thang_thuchien, thang_dot2, donvi_thuchien, ghichu, nam_kehoach)
         VALUES (:stt, :ten_thietbi, :ky_hieu, :hang_sanxuat, :so_may, :thang_thuchien, :thang_dot2, :donvi_thuchien, :ghichu, :nam)'
    );

    $stat = ['device_new' => 0, 'device_reuse' => 0, 'device_skip' => 0, 'plan' => 0, 'plan_replaced' => 0];
    $rows = [];

    $db->beginTransaction();
    try {
        foreach ($data as $r) {
            $mavattu = $r['kyhieu'] !== '' ? $r['kyhieu'] : $r['ten'];
            $somay = $r['somay'] !== '' ? $r['somay'] : ($r['kyhieu'] !== '' ? $r['kyhieu'] : 'KHI-' . $r['group'] . '-' . $r['stt']);
            $kyhieu = $r['kyhieu'] !== '' ? $r['kyhieu'] : $somay;

            $values = ['mavattu' => $mavattu, 'tenviettat' => $kyhieu, 'tenthietbi' => $r['ten'], 'somay' => $somay, 'hangsx' => $r['hang']];
            foreach ($values as $col => $value) {
                if ($limits[$col] > 0 && mb_strlen($value) > $limits[$col]) {
                    throw new RuntimeException("Giá trị $col quá dài (>{$limits[$col]} ký tự): $value");
                }
            }

            $find->execute([':mavattu' => $mavattu, ':somay' => $somay]);
            $device = $find->fetch(PDO::FETCH_ASSOC);
            $deviceId = '';
            if ($device) {
                $deviceId = (int)$device['stt'];
                if (strtoupper(trim((string)$device['bophansh'])) !== BOPHAN) {
                    $stat['device_skip']++;
                    $rows[] = [$r['group'] . '.' . $r['stt'], $r['ten'], $mavattu, $somay, '', "bỏ qua: thiết bị #$deviceId thuộc bộ phận \"{$device['bophansh']}\""];
                    continue;
                }
                $stat['device_reuse']++;
                $state = "dùng lại #$deviceId";
            } else {
                $stat['device_new']++;
                $state = 'thiết bị mới';
                if ($apply) {
                    $insertDevice->execute($values + [
                        'bophansh' => BOPHAN, 'chusohuu' => BOPHAN, 'loaitb' => '1', 'thoihankd' => '12',
                        'ngayktnghiemthu' => '1970-01-01 00:00:00', 'tlkt' => '', 'danchuan' => 0,
                    ]);
                    $deviceId = (int)$db->lastInsertId();
                    $state .= " #$deviceId";
                    $logger?->log('thietbihckd_iso', 'INSERT', $deviceId, null, $values + ['bophansh' => BOPHAN, 'via' => 'import_kehoach_kiemdinh_khi']);
                }
            }

            $months = $r['months'];
            sort($months);
            $planInfo = [];
            foreach ($planYears as $nam) {
                if ($apply) {
                    $deletePlan->execute([':stt' => $deviceId, ':nam' => $nam]);
                    $stat['plan_replaced'] += $deletePlan->rowCount();
                    $insertPlan->execute([
                        ':stt' => $deviceId,
                        ':ten_thietbi' => $r['ten'],
                        ':ky_hieu' => $kyhieu,
                        ':hang_sanxuat' => $r['hang'],
                        ':so_may' => $somay,
                        ':thang_thuchien' => $months[0],
                        ':thang_dot2' => $months[1] ?? null,
                        ':donvi_thuchien' => $r['noi'],
                        ':ghichu' => 'Mã vật tư: ' . $mavattu . ' - Chủ sở hữu: ' . ($device['chusohuu'] ?? BOPHAN)
                            . ($r['note'] !== '' ? ' - ' . $r['note'] : ''),
                        ':nam' => $nam,
                    ]);
                    $logger?->log('kehoach_kiemdinh_2026_iso', 'INSERT', null, null, [
                        'stt' => $deviceId, 'ten_thietbi' => $r['ten'], 'thang_thuchien' => $months[0],
                        'thang_dot2' => $months[1] ?? null, 'nam_kehoach' => $nam, 'via' => 'import_kehoach_kiemdinh_khi',
                    ]);
                }
                $stat['plan']++;
                $planInfo[] = $nam;
            }

            $rows[] = [
                $r['group'] . '.' . $r['stt'], $r['ten'], $mavattu, $somay,
                'T' . implode(', T', $months) . ' | ' . $r['noi'] . ' | năm ' . implode('/', $planInfo),
                $state,
            ];
        }
        $apply ? $db->commit() : $db->rollBack();
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $e;
    }

    $lines[] = 'Số dòng trong bảng: ' . count($data) . ' | năm: ' . implode(', ', $planYears);
    $lines[] = "Thiết bị mới: {$stat['device_new']}, dùng lại: {$stat['device_reuse']}, bỏ qua: {$stat['device_skip']}"
        . " | dòng kế hoạch " . ($apply ? 'đã ghi' : 'sẽ ghi') . ": {$stat['plan']}"
        . ($apply ? ", đã thay thế kế hoạch cũ: {$stat['plan_replaced']}" : '');
    $lines[] = $apply ? 'ĐÃ GHI VÀO DB. Hãy xóa file import_kehoach_kiemdinh_khi.php khỏi hosting.' : 'Chưa ghi gì vào DB.';
    return ['lines' => $lines, 'rows' => $rows];
}

$head = ['Mục', 'Tên thiết bị', 'mavattu', 'somay', 'Tháng | nơi thực hiện | năm', 'Thiết bị'];

if ($isCli) {
    $apply = in_array('--apply', array_slice($argv, 1), true);
    try {
        $res = runImport($apply);
        echo implode("\n", $res['lines']), "\n\n", implode("\t", $head), "\n";
        foreach ($res['rows'] as $row) {
            echo implode("\t", $row), "\n";
        }
    } catch (Throwable $e) {
        fwrite(STDERR, 'Lỗi: ' . $e->getMessage() . "\n");
        exit(1);
    }
    exit(0);
}

$h = fn($s): string => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
if (empty($_SESSION['import_kd_khi_csrf'])) {
    $_SESSION['import_kd_khi_csrf'] = bin2hex(random_bytes(16));
}

$result = null;
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!hash_equals($_SESSION['import_kd_khi_csrf'], (string)($_POST['csrf'] ?? ''))) {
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
  <title>Import kế hoạch kiểm định đội KHI</title>
  <style>
    body { font-family: "Segoe UI", Arial, sans-serif; background: #f1f5f9; color: #1e293b; margin: 0; padding: 24px 16px; }
    main { max-width: 98vw; margin: 0 auto; background: #fff; padding: 20px 24px; border-radius: 10px; border: 1px solid #e2e8f0; }
    h1 { margin-top: 0; font-size: 1.3rem; color: #312e81; }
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
  <h1>Import kế hoạch kiểm định đội <?= $h(BOPHAN) ?> (năm <?= $h(implode(', ', YEARS)) ?>)</h1>
  <p class="note">Thiết bị &rarr; <b>thietbihckd_iso</b> (bộ phận <?= $h(BOPHAN) ?>), kế hoạch tháng &rarr; <b>kehoach_kiemdinh_2026_iso</b> cho từng năm.
     Thiết bị đã có thì giữ nguyên danh mục, kế hoạch cùng năm của thiết bị đó bị ghi đè. Hãy đối chiếu bảng chạy thử với file gốc trước khi ghi.</p>
  <?php if ($error !== ''): ?><div class="err"><?= $h($error) ?></div><?php endif; ?>
  <form method="post">
    <input type="hidden" name="csrf" value="<?= $h($_SESSION['import_kd_khi_csrf']) ?>">
    <button class="preview" type="submit" name="mode" value="preview">Chạy thử</button>
    <button class="apply" type="submit" name="mode" value="apply"
            onclick="return confirm('Ghi vào DB? Bạn đã xem kết quả chạy thử chưa?');">Ghi vào DB</button>
  </form>
  <?php if ($result !== null): ?>
    <pre><?= $h(implode("\n", $result['lines'])) ?></pre>
    <table>
      <thead><tr><?php foreach ($head as $col): ?><th><?= $h($col) ?></th><?php endforeach; ?></tr></thead>
      <tbody>
        <?php foreach ($result['rows'] as $row): ?>
          <tr><?php foreach ($row as $cell): ?><td><?= $h($cell) ?></td><?php endforeach; ?></tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
</main>
</body>
</html>
