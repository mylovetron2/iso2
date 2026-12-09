<?php
declare(strict_types=1);

/**
 * Cập nhật thietbi_iso.nhom_loai cho các thiết bị đội KHI đã import bằng import_kehoach_baoduong_khi_2026.php.
 *   - "MÁY GIẾNG - TRẠM ĐO"  : trạm carota khí và bộ cảnh giới GK (mục 1)
 *   - "VỎ TRẠM, KHUNG DẦM"   : vỏ trạm đo (mục 2)
 * Chỉ cập nhật thiết bị có dòng kế hoạch do import đó tạo (created_by = import_kehoach_baoduong_khi_2026),
 * khớp theo Số S/N với mavt hoặc somay (không phân biệt hoa thường). Ghi đè nhom_loai hiện có.
 *
 * Chạy trên hosting: đăng nhập admin rồi mở /iso2/update_nhom_loai_khi_2026.php
 *   - "Chạy thử": hiển thị kết quả, không ghi DB.  - "Cập nhật": ghi trong một transaction.
 * Chạy bằng dòng lệnh: php update_nhom_loai_khi_2026.php [--apply]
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
    require_once __DIR__ . '/includes/ActivityLogger.php';
    requireAuth();
    if (!hasRole(ROLE_ADMIN)) {
        http_response_code(403);
        exit('Chỉ admin mới được chạy script này.');
    }
    header('Content-Type: text/html; charset=UTF-8');
}

mb_internal_encoding('UTF-8');

const CREATED_BY = 'import_kehoach_baoduong_khi_2026';
const NHOM_TRAM = 'MÁY GIẾNG - TRẠM ĐO';
const NHOM_VO = 'VỎ TRẠM, KHUNG DẦM';

/** Số S/N => nhóm loại (cùng dữ liệu với import_kehoach_baoduong_khi_2026.php). */
const NHOM_BY_SN = [
    '1010778' => NHOM_TRAM, '1010836' => NHOM_TRAM, '1010879' => NHOM_TRAM, '1010933' => NHOM_TRAM,
    '1010905' => NHOM_TRAM, '1010898' => NHOM_TRAM, 'PTPS-14215' => NHOM_TRAM, 'PTPS-15123' => NHOM_TRAM,
    'ASS 2014 # 06' => NHOM_TRAM, 'ASS 2020 # 07' => NHOM_TRAM,
    'ML-MLU-04' => NHOM_VO, 'ML-MLU-05' => NHOM_VO, 'ML-MLU-06' => NHOM_VO, 'ML-MLU-08' => NHOM_VO,
    'ML-MLU-09' => NHOM_VO, 'ML-MLU-10' => NHOM_VO, 'ML-MLU-11' => NHOM_VO, 'ML-MLU-12' => NHOM_VO,
];

/** @return array{lines: string[], rows: array<int, array>} */
function runUpdate(bool $apply): array
{
    global $isCli;
    $db = getDBConnection();
    $logger = $isCli ? null : new ActivityLogger($db);
    $lines = [$apply ? '=== CẬP NHẬT ===' : '=== CHẠY THỬ (không ghi DB) ==='];

    $stmt = $db->prepare('SELECT CHARACTER_MAXIMUM_LENGTH FROM INFORMATION_SCHEMA.COLUMNS
                          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?');
    $stmt->execute(['thietbi_iso', 'nhom_loai']);
    $max = (int)($stmt->fetchColumn() ?: 0);
    if ($max === 0) {
        throw new RuntimeException('thietbi_iso chưa có cột nhom_loai.');
    }
    foreach (array_unique(NHOM_BY_SN) as $nhom) {
        if (mb_strlen($nhom) > $max) {
            throw new RuntimeException("Nhóm loại \"$nhom\" dài hơn cột nhom_loai ($max ký tự).");
        }
    }

    $nhomBySn = [];
    foreach (NHOM_BY_SN as $sn => $nhom) {
        $nhomBySn[mb_strtolower((string)$sn)] = $nhom;
    }

    $find = $db->prepare(
        'SELECT DISTINCT t.stt, t.mavt, t.tenvt, t.somay, t.nhom_loai
         FROM thietbi_iso t
         JOIN ke_hoach_bao_duong_dinh_ky_iso k ON k.thietbi_id = t.stt
         WHERE k.created_by = ?
         ORDER BY t.stt'
    );
    $find->execute([CREATED_BY]);
    $devices = $find->fetchAll(PDO::FETCH_ASSOC);

    $update = $db->prepare('UPDATE thietbi_iso SET nhom_loai = ? WHERE stt = ?');
    $rows = [];
    $stat = ['update' => 0, 'same' => 0, 'unknown' => 0];

    $db->beginTransaction();
    try {
        foreach ($devices as $d) {
            $nhom = $nhomBySn[mb_strtolower(trim((string)$d['mavt']))] ?? $nhomBySn[mb_strtolower(trim((string)$d['somay']))] ?? null;
            $old = trim((string)$d['nhom_loai']);
            if ($nhom === null) {
                $stat['unknown']++;
                $rows[] = [$d['stt'], $d['mavt'], $d['tenvt'], $old, '', 'bỏ qua: S/N không có trong bảng'];
                continue;
            }
            if ($old === $nhom) {
                $stat['same']++;
                $rows[] = [$d['stt'], $d['mavt'], $d['tenvt'], $old, $nhom, 'đã đúng'];
                continue;
            }
            if ($apply) {
                $update->execute([$nhom, $d['stt']]);
                $logger?->log('thietbi_iso', 'UPDATE', (int)$d['stt'], ['nhom_loai' => $old], ['nhom_loai' => $nhom, 'via' => 'update_nhom_loai_khi_2026']);
            }
            $stat['update']++;
            $rows[] = [$d['stt'], $d['mavt'], $d['tenvt'], $old, $nhom, $apply ? 'đã cập nhật' : 'sẽ cập nhật'];
        }
        $apply ? $db->commit() : $db->rollBack();
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $e;
    }

    $lines[] = 'Thiết bị có kế hoạch do import tạo: ' . count($devices) . ' | ' . ($apply ? 'đã cập nhật' : 'sẽ cập nhật') . ": {$stat['update']}, đã đúng: {$stat['same']}, bỏ qua: {$stat['unknown']}";
    if (count($devices) === 0) {
        $lines[] = 'Cảnh báo - chưa có dòng kế hoạch nào với created_by = ' . CREATED_BY . ' (chưa import hoặc đã xóa)';
    }
    $lines[] = $apply ? 'ĐÃ GHI VÀO DB. Hãy xóa file update_nhom_loai_khi_2026.php khỏi hosting.' : 'Chưa ghi gì vào DB.';
    return ['lines' => $lines, 'rows' => $rows];
}

$head = ['stt', 'mavt', 'tenvt', 'nhom_loai hiện tại', 'nhom_loai mới', 'Kết quả'];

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
if (empty($_SESSION['update_nhom_khi_csrf'])) {
    $_SESSION['update_nhom_khi_csrf'] = bin2hex(random_bytes(16));
}

$result = null;
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!hash_equals($_SESSION['update_nhom_khi_csrf'], (string)($_POST['csrf'] ?? ''))) {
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
  <title>Cập nhật nhóm loại đội KHI</title>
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
  <h1>Cập nhật nhóm loại (thietbi_iso.nhom_loai) đội KHI</h1>
  <p class="note">Gán <b><?= $h(NHOM_TRAM) ?></b> / <b><?= $h(NHOM_VO) ?></b> cho các thiết bị đã import bằng import_kehoach_baoduong_khi_2026.php
     (khớp theo Số S/N, ghi đè giá trị cũ). Hãy xem kết quả chạy thử trước khi cập nhật.</p>
  <?php if ($error !== ''): ?><div class="err"><?= $h($error) ?></div><?php endif; ?>
  <form method="post">
    <input type="hidden" name="csrf" value="<?= $h($_SESSION['update_nhom_khi_csrf']) ?>">
    <button class="preview" type="submit" name="mode" value="preview">Chạy thử</button>
    <button class="apply" type="submit" name="mode" value="apply"
            onclick="return confirm('Cập nhật nhóm loại vào DB? Bạn đã xem kết quả chạy thử chưa?');">Cập nhật</button>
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
