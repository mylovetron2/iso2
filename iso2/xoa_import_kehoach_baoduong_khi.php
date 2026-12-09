<?php
declare(strict_types=1);

/**
 * Hoàn tác import_kehoach_baoduong_khi.php:
 *   1. Xóa các dòng ke_hoach_bao_duong_dinh_ky_iso có created_by = 'import_kehoach_baoduong_khi' (kèm chi tiết thực hiện nếu có).
 *   2. Xóa thiết bị thietbi_iso do import đó tạo, nếu thỏa TẤT CẢ:
 *        - có dòng kế hoạch bị xóa ở bước 1, madv = KHI;
 *        - ngayktsd = ngày đã chạy import (import ghi ngayktsd = ngày chạy; thiết bị dùng lại có ngày cũ hơn nên được giữ);
 *        - sau bước 1 không còn dòng kế hoạch nào khác (mọi năm) trỏ tới thiết bị.
 *      Thiết bị bị khóa ngoại chặn sẽ làm cả thao tác thất bại và hoàn tác (không xóa dở).
 *
 * Chạy trên hosting: đăng nhập admin rồi mở /iso2/xoa_import_kehoach_baoduong_khi.php
 *   - "Chạy thử": liệt kê các dòng sẽ xóa/giữ, không ghi DB.  - "Xóa khỏi DB": xóa trong một transaction.
 * Chạy bằng dòng lệnh: php xoa_import_kehoach_baoduong_khi.php [--date=YYYY-MM-DD] [--apply]
 *   (--date mặc định là hôm nay; để --date=none nếu chỉ muốn xóa dòng kế hoạch, giữ thiết bị)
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
const CREATED_BY = 'import_kehoach_baoduong_khi';

/**
 * @param ?string $importDate Y-m-d (ngày chạy import) hoặc null để chỉ xóa dòng kế hoạch
 * @return array{lines: string[], plans: array<int, array>, devices: array<int, array>}
 */
function runDelete(bool $apply, ?string $importDate): array
{
    global $isCli;
    $db = getDBConnection();
    $lines = [$apply ? '=== XÓA DỮ LIỆU ===' : '=== CHẠY THỬ (không ghi DB) ==='];

    $plans = [];
    $devices = [];
    $db->beginTransaction();
    try {
        $stmt = $db->prepare('SELECT * FROM ke_hoach_bao_duong_dinh_ky_iso WHERE created_by = ? ORDER BY nam, thietbi_id, id FOR UPDATE');
        $stmt->execute([CREATED_BY]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $detailCount = $db->prepare('SELECT COUNT(*) FROM baoduong_dinhky_chitiet_iso WHERE kehoach_id = ?');
        $deleteDetail = $db->prepare('DELETE FROM baoduong_dinhky_chitiet_iso WHERE kehoach_id = ?');
        $deletePlan = $db->prepare('DELETE FROM ke_hoach_bao_duong_dinh_ky_iso WHERE id = ?');

        $deviceIds = [];
        $details = 0;
        foreach ($rows as $p) {
            $id = (int)$p['id'];
            $detailCount->execute([$id]);
            $n = (int)$detailCount->fetchColumn();
            $details += $n;
            $quarters = [];
            for ($q = 1; $q <= 4; $q++) {
                if (trim((string)$p["qui_$q"]) !== '') {
                    $quarters[] = "Q$q";
                }
            }
            $plans[] = [$id, $p['nam'], $p['ten_thietbi'], $p['so_serial'], implode(',', $quarters), $n];
            if ((int)$p['thietbi_id'] > 0) {
                $deviceIds[(int)$p['thietbi_id']] = true;
            }
            if ($apply) {
                if ($n > 0) {
                    $deleteDetail->execute([$id]);
                }
                $deletePlan->execute([$id]);
                if ($deletePlan->rowCount() !== 1) {
                    throw new RuntimeException("Không xóa được dòng kế hoạch #$id");
                }
                if (!$isCli) {
                    logBaoDuongActivity($db, 'DELETE', $id, $p + ['deleted_details' => $n, 'via' => 'xoa_import_kehoach_baoduong_khi'], null);
                }
            }
        }

        $deviceDeleted = 0;
        if ($importDate !== null && $deviceIds) {
            $getDevice = $db->prepare('SELECT stt, mavt, tenvt, somay, madv, ngayktsd FROM thietbi_iso WHERE stt = ?');
            $otherPlans = $db->prepare('SELECT COUNT(*) FROM ke_hoach_bao_duong_dinh_ky_iso WHERE thietbi_id = ?');
            $deleteDevice = $db->prepare('DELETE FROM thietbi_iso WHERE stt = ? AND TRIM(madv) = ? AND DATE(ngayktsd) = ?');
            foreach (array_keys($deviceIds) as $deviceId) {
                $getDevice->execute([$deviceId]);
                $d = $getDevice->fetch(PDO::FETCH_ASSOC);
                if (!$d) {
                    continue;
                }
                $otherPlans->execute([$deviceId]);
                // Khi chạy thử các dòng kế hoạch chưa bị xóa nên trừ đi số dòng import của thiết bị này
                $remaining = (int)$otherPlans->fetchColumn();
                if (!$apply) {
                    $remaining -= count(array_filter($rows, fn($p) => (int)$p['thietbi_id'] === $deviceId));
                }

                $reason = '';
                if (strtoupper(trim((string)$d['madv'])) !== MADV) {
                    $reason = 'madv không phải ' . MADV;
                } elseif (substr((string)$d['ngayktsd'], 0, 10) !== $importDate) {
                    $reason = 'ngayktsd ' . substr((string)$d['ngayktsd'], 0, 10) . ' khác ngày import, coi là thiết bị có sẵn';
                } elseif ($remaining > 0) {
                    $reason = "còn $remaining dòng kế hoạch khác";
                }

                if ($reason !== '') {
                    $devices[] = [$deviceId, $d['mavt'], $d['tenvt'], $d['somay'], 'giữ: ' . $reason];
                    continue;
                }
                if ($apply) {
                    $deleteDevice->execute([$deviceId, MADV, $importDate]);
                    if ($deleteDevice->rowCount() !== 1) {
                        throw new RuntimeException("Không xóa được thiết bị #$deviceId");
                    }
                }
                $deviceDeleted++;
                $devices[] = [$deviceId, $d['mavt'], $d['tenvt'], $d['somay'], $apply ? 'đã xóa' : 'sẽ xóa'];
            }
        }
        $apply ? $db->commit() : $db->rollBack();
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $e;
    }

    $lines[] = 'Dòng kế hoạch do import tạo (created_by = ' . CREATED_BY . '): ' . count($plans) . " | chi tiết thực hiện đi kèm: $details";
    $lines[] = $importDate === null
        ? 'Chỉ xóa dòng kế hoạch, giữ nguyên thiết bị.'
        : "Thiết bị (ngayktsd = $importDate): " . ($apply ? 'đã xóa' : 'sẽ xóa') . " $deviceDeleted / " . count($deviceIds ?? []) . ' thiết bị có kế hoạch import';
    $lines[] = $apply ? 'ĐÃ XÓA KHỎI DB. Hãy xóa file xoa_import_kehoach_baoduong_khi.php khỏi hosting.' : 'Chưa xóa gì trong DB.';
    return ['lines' => $lines, 'plans' => $plans, 'devices' => $devices];
}

$tables = [
    'ke_hoach_bao_duong_dinh_ky_iso' => ['id', 'nam', 'ten_thietbi', 'so_serial', 'Quí', 'Chi tiết TH'],
    'thietbi_iso' => ['stt', 'mavt', 'tenvt', 'somay', 'Kết quả'],
];

function parseDate(string $value): ?string
{
    $value = trim($value);
    if ($value === '' || strtolower($value) === 'none') {
        return null;
    }
    $d = DateTime::createFromFormat('Y-m-d', $value);
    if (!$d || $d->format('Y-m-d') !== $value) {
        throw new RuntimeException('Ngày import không hợp lệ (cần YYYY-MM-DD).');
    }
    return $value;
}

if ($isCli) {
    $apply = false;
    $date = date('Y-m-d');
    try {
        foreach (array_slice($argv, 1) as $arg) {
            if ($arg === '--apply') {
                $apply = true;
            } elseif (preg_match('/^--date=(.*)$/', $arg, $m)) {
                $date = parseDate($m[1]);
            } else {
                throw new RuntimeException("Tham số không hợp lệ: $arg");
            }
        }
        $res = runDelete($apply, $date);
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
if (empty($_SESSION['xoa_import_bd_khi_csrf'])) {
    $_SESSION['xoa_import_bd_khi_csrf'] = bin2hex(random_bytes(16));
}

$result = null;
$error = '';
$dateValue = (string)($_POST['date'] ?? date('Y-m-d'));
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!hash_equals($_SESSION['xoa_import_bd_khi_csrf'], (string)($_POST['csrf'] ?? ''))) {
            throw new RuntimeException('Phiên không hợp lệ, hãy tải lại trang.');
        }
        $date = isset($_POST['delete_devices']) ? parseDate($dateValue) : null;
        if (isset($_POST['delete_devices']) && $date === null) {
            throw new RuntimeException('Hãy nhập ngày đã chạy import.');
        }
        $result = runDelete(($_POST['mode'] ?? '') === 'apply', $date);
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
  <title>Hoàn tác import bảo dưỡng đội KHI</title>
  <style>
    body { font-family: "Segoe UI", Arial, sans-serif; background: #f1f5f9; color: #1e293b; margin: 0; padding: 24px 16px; }
    main { max-width: 98vw; margin: 0 auto; background: #fff; padding: 20px 24px; border-radius: 10px; border: 1px solid #e2e8f0; }
    h1 { margin-top: 0; font-size: 1.3rem; color: #991b1b; }
    h2 { font-size: 1.05rem; color: #991b1b; margin: 20px 0 4px; }
    label { display: block; margin: 10px 0; }
    input[type=date] { padding: 4px 8px; border: 1px solid #cbd5e1; border-radius: 6px; }
    button { padding: 8px 18px; border: 0; border-radius: 6px; color: #fff; font-weight: 600; cursor: pointer; margin-right: 8px; }
    .preview { background: #4338ca; } .apply { background: #dc2626; }
    pre { background: #0f172a; color: #e2e8f0; padding: 14px; border-radius: 8px; overflow-x: auto; font-size: .8rem; }
    .err { padding: 10px 14px; background: #fef2f2; border-left: 4px solid #dc2626; color: #991b1b; margin: 12px 0; }
    .note { color: #475569; font-size: .9rem; }
    table { border-collapse: collapse; font-size: .8rem; }
    th, td { border: 1px solid #cbd5e1; padding: 4px 8px; text-align: left; }
    th { background: #fee2e2; color: #991b1b; }
  </style>
</head>
<body>
<main>
  <h1>Hoàn tác import kế hoạch bảo dưỡng đội <?= $h(MADV) ?></h1>
  <p class="note">Xóa các dòng <b>ke_hoach_bao_duong_dinh_ky_iso</b> do import_kehoach_baoduong_khi.php tạo (created_by = <?= $h(CREATED_BY) ?>).
     Có thể xóa luôn thiết bị <b>thietbi_iso</b> do import đó tạo: chỉ xóa thiết bị madv <?= $h(MADV) ?> có ngayktsd đúng ngày import và không còn dòng kế hoạch nào khác; thiết bị có sẵn được giữ.
     Thao tác không hoàn tác được; hãy sao lưu DB và chạy thử trước.</p>
  <?php if ($error !== ''): ?><div class="err"><?= $h($error) ?></div><?php endif; ?>
  <form method="post">
    <input type="hidden" name="csrf" value="<?= $h($_SESSION['xoa_import_bd_khi_csrf']) ?>">
    <label><input type="checkbox" name="delete_devices" value="1" <?= !isset($_POST['csrf']) || isset($_POST['delete_devices']) ? 'checked' : '' ?>>
      Xóa cả thiết bị do import tạo, ngày đã chạy import:
      <input type="date" name="date" value="<?= $h($dateValue) ?>"></label>
    <button class="preview" type="submit" name="mode" value="preview">Chạy thử</button>
    <button class="apply" type="submit" name="mode" value="apply"
            onclick="return confirm('XÓA vĩnh viễn dữ liệu do import tạo? Bạn đã xem kết quả chạy thử và sao lưu DB chưa?');">Xóa khỏi DB</button>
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
