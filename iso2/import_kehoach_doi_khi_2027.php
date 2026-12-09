<?php
declare(strict_types=1);

/**
 * Đưa thiết bị đơn vị KHI trong kế hoạch bảo dưỡng 2027 (kehoachbaoduong2027.php) sang danh mục
 * thietbihckd_iso để hiện ở kehoach_thietbi_doi.php (bộ phận sử dụng = KHI).
 *
 * Nguồn: thietbi_iso (madv = KHI) có dòng trong ke_hoach_bao_duong_dinh_ky_iso năm 2027 hoặc 2026
 *        (cùng tập thiết bị mà kehoachbaoduong2027.php hiển thị).
 * Đích:  thietbihckd_iso, khớp theo (mavattu = mavt, somay). Chưa có thì tạo mới với bophansh = KHI;
 *        đã có thì giữ nguyên (không sửa dữ liệu).
 * Không tạo dòng trong kehoach_kiemdinh_2026_iso: tháng kiểm định chưa được chọn, Đội KHI tự lập trên trang.
 *
 * Chạy trên hosting: đăng nhập admin rồi mở /iso2/import_kehoach_doi_khi_2027.php
 *   - "Chạy thử": chỉ hiển thị kết quả.  - "Ghi vào DB": import trong một transaction.
 * Chạy bằng dòng lệnh: php import_kehoach_doi_khi_2027.php [--apply]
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
    requireAuth();
    if (!hasRole(ROLE_ADMIN)) {
        http_response_code(403);
        exit('Chỉ admin mới được chạy import này.');
    }
    header('Content-Type: text/html; charset=UTF-8');
}

mb_internal_encoding('UTF-8');

const SOURCE_MADV = 'KHI';
const TARGET_BOPHAN = 'KHI';
const PLAN_YEAR = 2027;
const REFERENCE_YEAR = 2026;

/** @return array{lines: string[], rows: array<int, array>} */
function runImport(bool $apply): array
{
    $db = getDBConnection();
    $lines = [$apply ? '=== GHI DỮ LIỆU ===' : '=== CHẠY THỬ (không ghi DB) ==='];

    $stmt = $db->prepare(
        'SELECT t.stt, t.mavt, t.tenvt, t.somay, t.model
         FROM thietbi_iso t
         WHERE TRIM(t.madv) = :madv
           AND EXISTS (SELECT 1 FROM ke_hoach_bao_duong_dinh_ky_iso k
                       WHERE k.thietbi_id = t.stt AND k.nam IN (:nam1, :nam2))
         ORDER BY t.tenvt, t.somay, t.stt'
    );
    $stmt->execute([':madv' => SOURCE_MADV, ':nam1' => PLAN_YEAR, ':nam2' => REFERENCE_YEAR]);
    $sources = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $lines[] = 'Thiết bị nguồn (thietbi_iso, madv ' . SOURCE_MADV . ', có kế hoạch ' . PLAN_YEAR . '/' . REFERENCE_YEAR . '): ' . count($sources);
    $warnings = [];
    // kehoachbaoduongdinhky.php thống kê theo số dòng kế hoạch, mỗi thiết bị có thể có nhiều dòng (mỗi quí một dòng)
    $rowStmt = $db->prepare(
        'SELECT k.nam, COUNT(*) AS so_dong, COUNT(DISTINCT k.thietbi_id) AS so_thiet_bi
         FROM ke_hoach_bao_duong_dinh_ky_iso k
         JOIN thietbi_iso t ON t.stt = k.thietbi_id
         WHERE TRIM(t.madv) = :madv AND k.nam IN (:nam1, :nam2)
         GROUP BY k.nam ORDER BY k.nam'
    );
    $rowStmt->execute([':madv' => SOURCE_MADV, ':nam1' => PLAN_YEAR, ':nam2' => REFERENCE_YEAR]);
    foreach ($rowStmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $lines[] = "Năm {$r['nam']}: {$r['so_dong']} dòng kế hoạch, {$r['so_thiet_bi']} thiết bị";
    }
    $unlinked = $db->prepare(
        "SELECT COUNT(*) FROM ke_hoach_bao_duong_dinh_ky_iso
         WHERE nam IN (:nam1, :nam2) AND (thietbi_id IS NULL OR thietbi_id = 0)
           AND (TRIM(donvi_lam_chinh) = :madv1 OR TRIM(donvi_lam_phu) = :madv2)"
    );
    $unlinked->execute([':nam1' => PLAN_YEAR, ':nam2' => REFERENCE_YEAR, ':madv1' => SOURCE_MADV, ':madv2' => SOURCE_MADV]);
    $unlinkedCount = (int)$unlinked->fetchColumn();
    if ($unlinkedCount > 0) {
        $warnings[] = "Có $unlinkedCount dòng kế hoạch ghi " . SOURCE_MADV . ' nhưng chưa gắn thiết bị (thietbi_id trống), script bỏ qua';
    }

    $find = $db->prepare('SELECT stt, bophansh FROM thietbihckd_iso WHERE mavattu = :mavattu AND somay = :somay LIMIT 1');
    $insert = $db->prepare(
        'INSERT INTO thietbihckd_iso (mavattu, tenviettat, tenthietbi, somay, hangsx, bophansh, chusohuu, loaitb, thoihankd, ngayktnghiemthu, tlkt, danchuan)
         VALUES (:mavattu, :tenviettat, :tenthietbi, :somay, :hangsx, :bophansh, :chusohuu, :loaitb, :thoihankd, :ngayktnghiemthu, :tlkt, :danchuan)'
    );

    $stat = ['new' => 0, 'exists' => 0, 'other_unit' => 0, 'invalid' => 0];
    $rows = [];

    $db->beginTransaction();
    try {
        foreach ($sources as $src) {
            $mavattu = trim((string)$src['mavt']);
            $somay = trim((string)$src['somay']);
            $ten = trim((string)$src['tenvt']);
            if ($mavattu === '' || $somay === '' || $ten === '') {
                $stat['invalid']++;
                $rows[] = [$src['stt'], $mavattu, $somay, $ten, 'bỏ qua: thiếu mã vật tư/số máy/tên'];
                continue;
            }

            $find->execute([':mavattu' => $mavattu, ':somay' => $somay]);
            $existing = $find->fetch(PDO::FETCH_ASSOC);
            if ($existing) {
                if (strtoupper(trim((string)$existing['bophansh'])) === TARGET_BOPHAN) {
                    $stat['exists']++;
                    $rows[] = [$src['stt'], $mavattu, $somay, $ten, 'đã có #' . $existing['stt']];
                } else {
                    $stat['other_unit']++;
                    $rows[] = [$src['stt'], $mavattu, $somay, $ten, 'đã có #' . $existing['stt'] . ' thuộc bộ phận "' . $existing['bophansh'] . '", giữ nguyên'];
                }
                continue;
            }

            $params = [
                ':mavattu' => $mavattu,
                ':tenviettat' => $somay,
                ':tenthietbi' => $ten,
                ':somay' => $somay,
                ':hangsx' => '',
                ':bophansh' => TARGET_BOPHAN,
                ':chusohuu' => TARGET_BOPHAN,
                ':loaitb' => '1',
                ':thoihankd' => '12',
                ':ngayktnghiemthu' => '1970-01-01 00:00:00',
                ':tlkt' => '',
                ':danchuan' => 0,
            ];
            $newId = 'mới';
            if ($apply) {
                $insert->execute($params);
                $newId = 'mới #' . $db->lastInsertId();
            }
            $stat['new']++;
            $rows[] = [$src['stt'], $mavattu, $somay, $ten, $newId];
        }

        $yearStmt = $db->prepare('SELECT COUNT(*) FROM kehoach_kiemdinh_2026_iso WHERE nam_kehoach = :nam');
        $yearStmt->execute([':nam' => PLAN_YEAR]);
        if ((int)$yearStmt->fetchColumn() === 0) {
            $warnings[] = 'Năm ' . PLAN_YEAR . ' chưa có kế hoạch kiểm định nào; admin cần tạo năm ' . PLAN_YEAR
                . ' trên kehoach_thietbi_2026.php thì Đội mới chọn được năm này ở kehoach_thietbi_doi.php';
        }

        $apply ? $db->commit() : $db->rollBack();
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $e;
    }

    $lines[] = "Thiết bị mới: {$stat['new']} | đã có: {$stat['exists']} | đã có ở bộ phận khác: {$stat['other_unit']} | bỏ qua: {$stat['invalid']}";
    foreach ($warnings as $w) {
        $lines[] = 'Cảnh báo - ' . $w;
    }
    $lines[] = $apply ? 'ĐÃ GHI VÀO DB. Hãy xóa file import_kehoach_doi_khi_2027.php khỏi hosting.' : 'Chưa ghi gì vào DB.';
    return ['lines' => $lines, 'rows' => $rows];
}

$head = ['thietbi_iso.stt', 'mavattu', 'somay', 'tenthietbi', 'kết quả'];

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
if (empty($_SESSION['import_doi_khi_csrf'])) {
    $_SESSION['import_doi_khi_csrf'] = bin2hex(random_bytes(16));
}

$result = null;
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!hash_equals($_SESSION['import_doi_khi_csrf'], (string)($_POST['csrf'] ?? ''))) {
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
  <title>Import thiết bị KHI sang kế hoạch kiểm định Đội</title>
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
  <h1>Import thiết bị KHI (kế hoạch bảo dưỡng 2027) sang kế hoạch kiểm định Đội</h1>
  <p class="note">Thiết bị <b>thietbi_iso</b> (madv <?= $h(SOURCE_MADV) ?>) có trong kehoachbaoduong2027.php &rarr; <b>thietbihckd_iso</b> (bộ phận <?= $h(TARGET_BOPHAN) ?>),
     khớp theo (mavattu = mavt, somay); đã có thì giữ nguyên. Chưa tạo dòng kế hoạch kiểm định vì chưa chọn tháng.</p>
  <?php if ($error !== ''): ?><div class="err"><?= $h($error) ?></div><?php endif; ?>
  <form method="post">
    <input type="hidden" name="csrf" value="<?= $h($_SESSION['import_doi_khi_csrf']) ?>">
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
