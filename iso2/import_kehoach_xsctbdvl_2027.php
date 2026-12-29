<?php
declare(strict_types=1);

/**
 * Nạp thiết bị trong importThanh1.png, importThanh2.png vào danh mục và kế hoạch kiểm định 2027 của XCK.
 * Đăng nhập admin, mở trang này, chạy thử trước rồi mới ghi. Xóa script khỏi hosting sau khi import.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/constants.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/permissions.php';
require_once __DIR__ . '/includes/import_kehoach_xsctbdvl_2027.php';
requireAuth();
if (!hasRole(ROLE_ADMIN)) {
    http_response_code(403);
    exit('Chỉ admin mới được chạy import này.');
}
header('Content-Type: text/html; charset=UTF-8');

$csrf = $_SESSION['import_xsctbdvl_2027_csrf'] ??= bin2hex(random_bytes(32));
$result = null;
$error = '';
$apply = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) {
            throw new RuntimeException('Phiên không hợp lệ, hãy tải lại trang.');
        }
        $mode = (string)($_POST['mode'] ?? '');
        if (!in_array($mode, ['preview', 'apply'], true)) {
            throw new RuntimeException('Chế độ không hợp lệ.');
        }
        $apply = $mode === 'apply';
        $result = xsctbdvl2027Import(getDBConnection(), $apply, __DIR__ . '/kehoach_2027_lock.flag');
    } catch (Throwable $e) {
        error_log('Import kế hoạch XSCTBĐVL 2027: ' . $e->getMessage());
        $error = $e->getMessage();
    }
}
$h = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="vi">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Import kế hoạch kiểm định XCK 2027</title>
  <style>
    body { font: 14px/1.5 "Segoe UI", Arial, sans-serif; background: #f1f5f9; color: #1e293b; margin: 20px; }
    main { background: white; padding: 20px; max-width: 1400px; margin: auto; }
    table { border-collapse: collapse; width: 100%; }
    th, td { border: 1px solid #cbd5e1; padding: 5px 8px; text-align: left; }
    th { background: #e2e8f0; position: sticky; top: 0; }
    button { padding: 8px 14px; cursor: pointer; }
    .error { color: #b91c1c; }
    .table { overflow-x: auto; }
  </style>
</head>
<body><main>
  <p><a href="kehoach_thietbi_doi.php?nam=2027&amp;bophansh=XCK">&larr; Kế hoạch kiểm định XCK 2027</a></p>
  <h1>Import kế hoạch kiểm định XCK 2027</h1>
  <p>27 thiết bị trong hai ảnh, bộ phận và chủ sở hữu là XCK. Thiết bị đã nạp trước đó hoặc đã có ở XCK / XSCTBĐVL (cùng số hiệu, hoặc cùng tên nếu không có số hiệu) được chuyển sang XCK, chỉ thêm kế hoạch khi chưa có.</p>
  <p>Chạy thử trước và sao lưu CSDL trước khi ghi. Năm 2027 đang khóa thì không thể import.</p>
  <form method="post">
    <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
    <button name="mode" value="preview">Chạy thử</button>
    <button name="mode" value="apply" onclick="return confirm('Ghi dữ liệu import vào CSDL?')">Ghi vào DB</button>
  </form>
  <?php if ($error !== ''): ?><p class="error"><?= $h($error) ?></p><?php endif; ?>
  <?php if ($result !== null): ?>
    <h2><?= $apply ? 'Đã ghi dữ liệu' : 'Chạy thử — chưa lưu gì' ?></h2>
    <p>Loại mới: <?= $h($result['summary']['groups_new']) ?>; thiết bị mới: <?= $h($result['summary']['devices_new']) ?>; thiết bị đã có: <?= $h($result['summary']['devices_existing']) ?>; chuyển sang XCK: <?= $h($result['summary']['devices_updated']) ?>; kế hoạch mới: <?= $h($result['summary']['plans_new']) ?>; giữ kế hoạch cũ: <?= $h($result['summary']['plans_existing']) ?>; bỏ qua: <?= $h($result['summary']['skipped']) ?>.</p>
    <div class="table"><table>
      <thead><tr><th>STT ảnh</th><th>Tên</th><th>Ký hiệu</th><th>Tháng</th><th>Kết quả</th></tr></thead>
      <tbody><?php foreach ($result['rows'] as $row): ?><tr><?php foreach ($row as $cell): ?><td><?= $h($cell) ?></td><?php endforeach; ?></tr><?php endforeach; ?></tbody>
    </table></div>
  <?php endif; ?>
</main></body>
</html>
