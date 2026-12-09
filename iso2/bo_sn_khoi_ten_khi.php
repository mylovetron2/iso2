<?php
declare(strict_types=1);

/**
 * Bỏ Số S/N gắn ở cuối tên thiết bị đội KHI, ví dụ "Trạm carota khí 1010778" -> "Trạm carota khí".
 * Áp dụng cho:
 *   - ke_hoach_bao_duong_dinh_ky_iso.ten_thietbi của kế hoạch năm 2026 và 2027 (thiết bị thuộc KHI hoặc dòng chưa liên kết)
 *   - thietbi_iso.tenvt của thiết bị KHI
 * Một tên bị cắt khi kết thúc bằng Số S/N của chính dòng đó (so_serial, hoặc somay/mavt của thiết bị),
 * phía trước S/N có khoảng trắng hoặc dấu phân cách (- # :), và phần còn lại không rỗng.
 * Chỉ đổi tên, không đổi dữ liệu khác.
 *
 * Chạy trên hosting: đăng nhập admin rồi mở /iso2/bo_sn_khoi_ten_khi.php
 *   - "Chạy thử": liệt kê các tên sẽ đổi, không ghi DB.  - "Cập nhật": ghi trong một transaction.
 * Chạy bằng dòng lệnh: php bo_sn_khoi_ten_khi.php [--apply]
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
    require_once __DIR__ . '/includes/ActivityLogger.php';
    requireAuth();
    if (!hasRole(ROLE_ADMIN)) {
        http_response_code(403);
        exit('Chỉ admin mới được chạy script này.');
    }
    header('Content-Type: text/html; charset=UTF-8');
}

mb_internal_encoding('UTF-8');

const MADV = 'KHI';
const YEARS = [2026, 2027];

/** Trả về tên đã bỏ S/N ở cuối, hoặc null nếu tên không kết thúc bằng S/N nào. */
function stripSerial(string $name, array $serials): ?string
{
    $name = trim($name);
    foreach ($serials as $serial) {
        $serial = trim((string)$serial);
        if ($serial === '' || mb_strlen($name) <= mb_strlen($serial)) {
            continue;
        }
        $tail = mb_substr($name, -mb_strlen($serial));
        if (mb_strtolower($tail) !== mb_strtolower($serial)) {
            continue;
        }
        $head = mb_substr($name, 0, mb_strlen($name) - mb_strlen($serial));
        if (!preg_match('/[\s\-#:]$/u', $head)) {
            continue;
        }
        $head = trim(preg_replace('/[\s\-#:]+$/u', '', $head));
        if ($head !== '') {
            return $head;
        }
    }
    return null;
}

/** @return array{lines: string[], plans: array<int, array>, devices: array<int, array>} */
function runCleanup(bool $apply): array
{
    global $isCli;
    $db = getDBConnection();
    $logger = $isCli ? null : new ActivityLogger($db);
    $lines = [$apply ? '=== CẬP NHẬT ===' : '=== CHẠY THỬ (không ghi DB) ==='];

    $yearIn = implode(',', array_map('intval', YEARS));
    $planStmt = $db->prepare(
        "SELECT k.id, k.nam, k.thietbi_id, k.ten_thietbi, k.so_serial, t.mavt, t.somay
         FROM ke_hoach_bao_duong_dinh_ky_iso k
         LEFT JOIN thietbi_iso t ON t.stt = k.thietbi_id
         WHERE k.nam IN ($yearIn) AND (t.stt IS NULL OR TRIM(t.madv) = ?)
         ORDER BY k.nam, k.id" . ($apply ? ' FOR UPDATE' : '')
    );
    $planStmt->execute([MADV]);
    $plans = $planStmt->fetchAll(PDO::FETCH_ASSOC);

    $deviceStmt = $db->prepare('SELECT stt, mavt, somay, tenvt FROM thietbi_iso WHERE TRIM(madv) = ? ORDER BY stt' . ($apply ? ' FOR UPDATE' : ''));
    $deviceStmt->execute([MADV]);
    $devices = $deviceStmt->fetchAll(PDO::FETCH_ASSOC);

    $updatePlan = $db->prepare('UPDATE ke_hoach_bao_duong_dinh_ky_iso SET ten_thietbi = ? WHERE id = ?');
    $updateDevice = $db->prepare('UPDATE thietbi_iso SET tenvt = ? WHERE stt = ?');
    $planRows = [];
    $deviceRows = [];

    $db->beginTransaction();
    try {
        foreach ($plans as $p) {
            $new = stripSerial((string)$p['ten_thietbi'], [$p['so_serial'], $p['somay'], $p['mavt']]);
            if ($new === null) {
                continue;
            }
            if ($apply) {
                $updatePlan->execute([$new, $p['id']]);
                if (!$isCli) {
                    logBaoDuongActivity($db, 'UPDATE', (int)$p['id'], ['ten_thietbi' => $p['ten_thietbi']], ['ten_thietbi' => $new, 'via' => 'bo_sn_khoi_ten_khi']);
                }
            }
            $planRows[] = [$p['id'], $p['nam'], $p['so_serial'], $p['ten_thietbi'], $new, $apply ? 'đã đổi' : 'sẽ đổi'];
        }
        foreach ($devices as $d) {
            $new = stripSerial((string)$d['tenvt'], [$d['somay'], $d['mavt']]);
            if ($new === null) {
                continue;
            }
            if ($apply) {
                $updateDevice->execute([$new, $d['stt']]);
                $logger?->log('thietbi_iso', 'UPDATE', (int)$d['stt'], ['tenvt' => $d['tenvt']], ['tenvt' => $new, 'via' => 'bo_sn_khoi_ten_khi']);
            }
            $deviceRows[] = [$d['stt'], $d['somay'], $d['tenvt'], $new, $apply ? 'đã đổi' : 'sẽ đổi'];
        }
        $apply ? $db->commit() : $db->rollBack();
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $e;
    }

    $lines[] = 'Dòng kế hoạch (' . implode('/', YEARS) . ') ' . ($apply ? 'đã đổi' : 'sẽ đổi') . ': ' . count($planRows)
        . ' | thiết bị thietbi_iso ' . ($apply ? 'đã đổi' : 'sẽ đổi') . ': ' . count($deviceRows);
    $lines[] = $apply ? 'ĐÃ GHI VÀO DB. Hãy xóa file bo_sn_khoi_ten_khi.php khỏi hosting.' : 'Chưa ghi gì vào DB.';
    return ['lines' => $lines, 'plans' => $planRows, 'devices' => $deviceRows];
}

$tables = [
    'ke_hoach_bao_duong_dinh_ky_iso' => ['id', 'Năm', 'so_serial', 'Tên hiện tại', 'Tên mới', 'Kết quả'],
    'thietbi_iso' => ['stt', 'somay', 'Tên hiện tại', 'Tên mới', 'Kết quả'],
];

if ($isCli) {
    $apply = in_array('--apply', array_slice($argv, 1), true);
    try {
        $res = runCleanup($apply);
        echo implode("\n", $res['lines']), "\n";
        foreach (['ke_hoach_bao_duong_dinh_ky_iso' => 'plans', 'thietbi_iso' => 'devices'] as $name => $key) {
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
if (empty($_SESSION['bo_sn_khi_csrf'])) {
    $_SESSION['bo_sn_khi_csrf'] = bin2hex(random_bytes(16));
}

$result = null;
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!hash_equals($_SESSION['bo_sn_khi_csrf'], (string)($_POST['csrf'] ?? ''))) {
            throw new RuntimeException('Phiên không hợp lệ, hãy tải lại trang.');
        }
        $result = runCleanup(($_POST['mode'] ?? '') === 'apply');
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
  <title>Bỏ S/N khỏi tên thiết bị đội KHI</title>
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
  <h1>Bỏ Số S/N gắn cuối tên thiết bị đội <?= $h(MADV) ?></h1>
  <p class="note">Cắt S/N ở cuối <b>ten_thietbi</b> (kế hoạch <?= $h(implode(', ', YEARS)) ?>) và <b>tenvt</b> (thietbi_iso) khi tên kết thúc bằng chính S/N của dòng đó,
     ví dụ "Trạm carota khí 1010778" &rarr; "Trạm carota khí". Chỉ đổi tên.</p>
  <?php if ($error !== ''): ?><div class="err"><?= $h($error) ?></div><?php endif; ?>
  <form method="post">
    <input type="hidden" name="csrf" value="<?= $h($_SESSION['bo_sn_khi_csrf']) ?>">
    <button class="preview" type="submit" name="mode" value="preview">Chạy thử</button>
    <button class="apply" type="submit" name="mode" value="apply"
            onclick="return confirm('Cập nhật tên vào DB? Bạn đã xem kết quả chạy thử chưa?');">Cập nhật</button>
  </form>
  <?php if ($result !== null): ?>
    <pre><?= $h(implode("\n", $result['lines'])) ?></pre>
    <?php foreach (['ke_hoach_bao_duong_dinh_ky_iso' => 'plans', 'thietbi_iso' => 'devices'] as $name => $key): ?>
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
