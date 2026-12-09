<?php
declare(strict_types=1);

/**
 * Đổi tên thiết bị (ke_hoach_bao_duong_dinh_ky_iso.ten_thietbi) của các dòng kế hoạch năm 2027 đội KHI
 * cho đúng tên trong bảng: "Trạm carota khí", "Bộ cảnh giới GK", "Vỏ trạm đo".
 * Chỉ đổi tên; không đổi quí, đơn vị hay thietbi_iso.
 *
 * Dòng được chọn: nam = 2027 và (thiết bị liên kết thuộc đơn vị KHI, hoặc dòng chưa liên kết thiết bị),
 * khớp Số S/N (so_serial của dòng, hoặc mavt/somay của thiết bị) với bảng, không phân biệt hoa thường.
 *
 * Chạy trên hosting: đăng nhập admin rồi mở /iso2/update_ten_baoduong_khi_2027.php
 *   - "Chạy thử": hiển thị kết quả, không ghi DB.  - "Cập nhật": ghi trong một transaction.
 * Chạy bằng dòng lệnh: php update_ten_baoduong_khi_2027.php [--apply]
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
const NAM = 2027;

/** [Số S/N, tên thiết bị] - dùng danh sách cặp vì S/N toàn chữ số sẽ bị PHP đổi thành khóa số nguyên. */
const NAMES = [
    ['1010778', 'Trạm carota khí'], ['1010836', 'Trạm carota khí'], ['1010879', 'Trạm carota khí'],
    ['1010933', 'Trạm carota khí'], ['1010905', 'Trạm carota khí'], ['1010898', 'Trạm carota khí'],
    ['PTPS-14215', 'Trạm carota khí'], ['PTPS-15123', 'Trạm carota khí'],
    ['ASS 2014 # 06', 'Bộ cảnh giới GK'], ['ASS 2020 # 07', 'Bộ cảnh giới GK'],
    ['ML-MLU-04', 'Vỏ trạm đo'], ['ML-MLU-05', 'Vỏ trạm đo'], ['ML-MLU-06', 'Vỏ trạm đo'],
    ['ML-MLU-08', 'Vỏ trạm đo'], ['ML-MLU-09', 'Vỏ trạm đo'], ['ML-MLU-10', 'Vỏ trạm đo'],
    ['ML-MLU-11', 'Vỏ trạm đo'], ['ML-MLU-12', 'Vỏ trạm đo'],
];

/** @return array{lines: string[], rows: array<int, array>} */
function runUpdate(bool $apply): array
{
    global $isCli;
    $db = getDBConnection();
    $lines = [$apply ? '=== CẬP NHẬT ===' : '=== CHẠY THỬ (không ghi DB) ==='];

    $nameBySn = [];
    foreach (NAMES as [$sn, $name]) {
        $nameBySn[mb_strtolower($sn)] = $name;
    }

    $stmt = $db->prepare('SELECT CHARACTER_MAXIMUM_LENGTH FROM INFORMATION_SCHEMA.COLUMNS
                          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?');
    $stmt->execute(['ke_hoach_bao_duong_dinh_ky_iso', 'ten_thietbi']);
    $max = (int)($stmt->fetchColumn() ?: 0);
    foreach (array_unique(array_column(NAMES, 1)) as $name) {
        if ($max > 0 && mb_strlen($name) > $max) {
            throw new RuntimeException("Tên \"$name\" dài hơn cột ten_thietbi ($max ký tự).");
        }
    }

    $find = $db->prepare(
        'SELECT k.id, k.thietbi_id, k.ten_thietbi, k.so_serial, t.mavt, t.somay, t.madv
         FROM ke_hoach_bao_duong_dinh_ky_iso k
         LEFT JOIN thietbi_iso t ON t.stt = k.thietbi_id
         WHERE k.nam = ? AND (t.stt IS NULL OR TRIM(t.madv) = ?)
         ORDER BY k.id' . ($apply ? ' FOR UPDATE' : '')
    );
    $find->execute([NAM, MADV]);
    $plans = $find->fetchAll(PDO::FETCH_ASSOC);

    $update = $db->prepare('UPDATE ke_hoach_bao_duong_dinh_ky_iso SET ten_thietbi = ? WHERE id = ? AND nam = ?');
    $rows = [];
    $stat = ['update' => 0, 'same' => 0];

    $db->beginTransaction();
    try {
        foreach ($plans as $p) {
            $name = null;
            foreach ([$p['so_serial'], $p['mavt'], $p['somay']] as $candidate) {
                $key = mb_strtolower(trim((string)$candidate));
                if ($key !== '' && isset($nameBySn[$key])) {
                    $name = $nameBySn[$key];
                    break;
                }
            }
            if ($name === null) {
                continue;
            }
            $old = trim((string)$p['ten_thietbi']);
            $linked = (int)$p['thietbi_id'] > 0 ? 'liên kết' : 'chưa liên kết';
            if ($old === $name) {
                $stat['same']++;
                $rows[] = [$p['id'], $p['so_serial'], $linked, $old, $name, 'đã đúng'];
                continue;
            }
            if ($apply) {
                $update->execute([$name, $p['id'], NAM]);
                if (!$isCli) {
                    logBaoDuongActivity($db, 'UPDATE', (int)$p['id'], ['ten_thietbi' => $old], ['ten_thietbi' => $name, 'via' => 'update_ten_baoduong_khi_2027']);
                }
            }
            $stat['update']++;
            $rows[] = [$p['id'], $p['so_serial'], $linked, $old, $name, $apply ? 'đã đổi' : 'sẽ đổi'];
        }
        $apply ? $db->commit() : $db->rollBack();
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $e;
    }

    $lines[] = 'Năm ' . NAM . ' - dòng khớp bảng: ' . ($stat['update'] + $stat['same']) . ' | ' . ($apply ? 'đã đổi' : 'sẽ đổi') . ": {$stat['update']}, đã đúng: {$stat['same']}";
    if ($stat['update'] + $stat['same'] === 0) {
        $lines[] = 'Cảnh báo - không có dòng kế hoạch ' . NAM . ' nào của ' . MADV . ' khớp Số S/N trong bảng';
    }
    $lines[] = $apply ? 'ĐÃ GHI VÀO DB. Hãy xóa file update_ten_baoduong_khi_2027.php khỏi hosting.' : 'Chưa ghi gì vào DB.';
    return ['lines' => $lines, 'rows' => $rows];
}

$head = ['id', 'so_serial', 'Thiết bị', 'Tên hiện tại', 'Tên mới', 'Kết quả'];

if ($isCli) {
    $apply = in_array('--apply', array_slice($argv, 1), true);
    try {
        $res = runUpdate($apply);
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
if (empty($_SESSION['update_ten_khi_csrf'])) {
    $_SESSION['update_ten_khi_csrf'] = bin2hex(random_bytes(16));
}

$result = null;
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!hash_equals($_SESSION['update_ten_khi_csrf'], (string)($_POST['csrf'] ?? ''))) {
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
  <title>Đổi tên thiết bị kế hoạch bảo dưỡng đội KHI <?= NAM ?></title>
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
  <h1>Đổi tên thiết bị trong kế hoạch bảo dưỡng đội <?= $h(MADV) ?> năm <?= NAM ?></h1>
  <p class="note">Đặt <b>ten_thietbi</b> của các dòng kế hoạch <?= NAM ?> thành "Trạm carota khí", "Bộ cảnh giới GK", "Vỏ trạm đo" (khớp theo Số S/N).
     Không đổi quí, đơn vị hay danh mục thiết bị.</p>
  <?php if ($error !== ''): ?><div class="err"><?= $h($error) ?></div><?php endif; ?>
  <form method="post">
    <input type="hidden" name="csrf" value="<?= $h($_SESSION['update_ten_khi_csrf']) ?>">
    <button class="preview" type="submit" name="mode" value="preview">Chạy thử</button>
    <button class="apply" type="submit" name="mode" value="apply"
            onclick="return confirm('Cập nhật tên vào DB? Bạn đã xem kết quả chạy thử chưa?');">Cập nhật</button>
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
