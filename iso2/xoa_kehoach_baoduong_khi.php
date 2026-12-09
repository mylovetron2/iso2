<?php
declare(strict_types=1);

/**
 * Xóa kế hoạch bảo dưỡng định kỳ năm 2026 và 2027 của đội KHI trong ke_hoach_bao_duong_dinh_ky_iso
 * (thiết bị thietbi_iso có madv = KHI), kèm chi tiết thực hiện baoduong_dinhky_chitiet_iso của các dòng đó
 * (khóa ngoại RESTRICT nên phải xóa chi tiết trước).
 * Không xóa thiết bị (thietbi_iso, thietbihckd_iso) và không xóa hồ sơ sửa chữa/bảo dưỡng (hososcbd_iso, hososcbd_doi_iso);
 * chỉ mất liên kết hososcbd_id / hososcbd_doi_id nằm trên dòng kế hoạch bị xóa.
 *
 * Chạy trên hosting: đăng nhập admin rồi mở /iso2/xoa_kehoach_baoduong_khi.php
 *   - "Chạy thử": liệt kê các dòng sẽ xóa, không ghi DB.
 *   - "Xóa khỏi DB": xóa trong một transaction, mỗi dòng ghi vào nhật ký hoạt động.
 * Chạy bằng dòng lệnh: php xoa_kehoach_baoduong_khi.php [--apply]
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
    requireAuth();
    if (!hasRole(ROLE_ADMIN)) {
        http_response_code(403);
        exit('Chỉ admin mới được chạy script này.');
    }
    header('Content-Type: text/html; charset=UTF-8');
    require_once __DIR__ . '/includes/bao_duong_activity.php';
}

mb_internal_encoding('UTF-8');

const TARGET_MADV = 'KHI';
const TARGET_YEARS = [2026, 2027];

/** @return array{lines: string[], rows: array<int, array>} */
function runDelete(bool $apply): array
{
    global $isCli;
    $db = getDBConnection();
    $lines = [$apply ? '=== XÓA DỮ LIỆU ===' : '=== CHẠY THỬ (không ghi DB) ==='];

    $yearIn = implode(',', array_map('intval', TARGET_YEARS));
    $db->beginTransaction();
    try {
        $stmt = $db->prepare(
            "SELECT k.* FROM ke_hoach_bao_duong_dinh_ky_iso k
             JOIN thietbi_iso t ON t.stt = k.thietbi_id
             WHERE TRIM(t.madv) = :madv AND k.nam IN ($yearIn)
             ORDER BY k.nam, k.ten_thietbi, k.id
             FOR UPDATE"
        );
        $stmt->execute([':madv' => TARGET_MADV]);
        $plans = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $detailCount = $db->prepare('SELECT COUNT(*) FROM baoduong_dinhky_chitiet_iso WHERE kehoach_id = :id');
        $deleteDetail = $db->prepare('DELETE FROM baoduong_dinhky_chitiet_iso WHERE kehoach_id = :id');
        $deletePlan = $db->prepare('DELETE FROM ke_hoach_bao_duong_dinh_ky_iso WHERE id = :id');

        $rows = [];
        $perYear = [];
        $totalDetails = 0;
        $linked = 0;
        foreach ($plans as $plan) {
            $id = (int)$plan['id'];
            $detailCount->execute([':id' => $id]);
            $details = (int)$detailCount->fetchColumn();
            $hasLink = !empty($plan['hososcbd_id']) || !empty($plan['hososcbd_doi_id']);

            $totalDetails += $details;
            $linked += $hasLink ? 1 : 0;
            $perYear[$plan['nam']] = ($perYear[$plan['nam']] ?? 0) + 1;
            $rows[] = [
                $id, $plan['nam'], $plan['ten_thietbi'], $plan['so_serial'],
                implode(',', array_filter([
                    $plan['qui_1'] !== '' && $plan['qui_1'] !== null ? 'Q1' : '',
                    $plan['qui_2'] !== '' && $plan['qui_2'] !== null ? 'Q2' : '',
                    $plan['qui_3'] !== '' && $plan['qui_3'] !== null ? 'Q3' : '',
                    $plan['qui_4'] !== '' && $plan['qui_4'] !== null ? 'Q4' : '',
                ])),
                $details, $hasLink ? 'có' : '',
            ];

            if ($apply) {
                if ($details > 0) {
                    $deleteDetail->execute([':id' => $id]);
                }
                $deletePlan->execute([':id' => $id]);
                if ($deletePlan->rowCount() !== 1) {
                    throw new RuntimeException("Không xóa được dòng kế hoạch #$id");
                }
                if (!$isCli) {
                    logBaoDuongActivity($db, 'DELETE', $id, $plan + ['deleted_details' => $details, 'via' => 'xoa_kehoach_baoduong_khi'], null);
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

    ksort($perYear);
    foreach ($perYear as $nam => $count) {
        $lines[] = "Năm $nam: $count dòng kế hoạch " . TARGET_MADV;
    }
    $lines[] = 'Tổng: ' . count($plans) . " dòng kế hoạch | chi tiết thực hiện đi kèm: $totalDetails | dòng có liên kết hồ sơ: $linked";
    $lines[] = $apply
        ? 'ĐÃ XÓA KHỎI DB. Hãy xóa file xoa_kehoach_baoduong_khi.php khỏi hosting.'
        : 'Chưa xóa gì trong DB.';
    return ['lines' => $lines, 'rows' => $rows];
}

$head = ['id', 'nam', 'ten_thietbi', 'so_serial', 'quí', 'chi tiết TH', 'liên kết hồ sơ'];

if ($isCli) {
    $apply = in_array('--apply', array_slice($argv, 1), true);
    try {
        $res = runDelete($apply);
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
if (empty($_SESSION['xoa_khi_csrf'])) {
    $_SESSION['xoa_khi_csrf'] = bin2hex(random_bytes(16));
}

$result = null;
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!hash_equals($_SESSION['xoa_khi_csrf'], (string)($_POST['csrf'] ?? ''))) {
            throw new RuntimeException('Phiên không hợp lệ, hãy tải lại trang.');
        }
        $result = runDelete(($_POST['mode'] ?? '') === 'apply');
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
  <title>Xóa kế hoạch bảo dưỡng đội KHI</title>
  <style>
    body { font-family: "Segoe UI", Arial, sans-serif; background: #f1f5f9; color: #1e293b; margin: 0; padding: 24px 16px; }
    main { max-width: 98vw; margin: 0 auto; background: #fff; padding: 20px 24px; border-radius: 10px; border: 1px solid #e2e8f0; }
    h1 { margin-top: 0; font-size: 1.3rem; color: #991b1b; }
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
  <h1>Xóa kế hoạch bảo dưỡng định kỳ đội <?= $h(TARGET_MADV) ?> (năm <?= $h(implode(', ', TARGET_YEARS)) ?>)</h1>
  <p class="note">Xóa các dòng <b>ke_hoach_bao_duong_dinh_ky_iso</b> của thiết bị thietbi_iso có madv <?= $h(TARGET_MADV) ?>, kèm chi tiết thực hiện đi kèm
     (<b>baoduong_dinhky_chitiet_iso</b>). Không xóa thiết bị và hồ sơ bảo dưỡng. Thao tác không hoàn tác được; hãy sao lưu DB và chạy thử trước.</p>
  <?php if ($error !== ''): ?><div class="err"><?= $h($error) ?></div><?php endif; ?>
  <form method="post">
    <input type="hidden" name="csrf" value="<?= $h($_SESSION['xoa_khi_csrf']) ?>">
    <button class="preview" type="submit" name="mode" value="preview">Chạy thử</button>
    <button class="apply" type="submit" name="mode" value="apply"
            onclick="return confirm('XÓA vĩnh viễn kế hoạch bảo dưỡng <?= $h(TARGET_MADV) ?> năm <?= $h(implode(', ', TARGET_YEARS)) ?>? Bạn đã xem kết quả chạy thử và sao lưu DB chưa?');">Xóa khỏi DB</button>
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
