<?php
declare(strict_types=1);

/**
 * Import các dòng KTKT trong ảnh importKTKT_1.png..importKTKT_9.png vào danh mục kiểm định
 * và kế hoạch năm 2027.
 *
 * CLI: php import_kehoach_ktkt_2027.php [--apply]
 * Web: đăng nhập admin, mở trang này và chọn chạy thử hoặc ghi dữ liệu.
 *
 * Ba tháng tô liên tiếp được lưu thành một tháng cuối; hai tháng tô được lưu cả hai.
 * Các ô ký hiệu/số máy để trống trong ảnh tiếp tục để trống. Chạy thử trước khi ghi.
 * Ảnh nguồn không có đủ nội dung các nhóm IV và V; chỉ nhập nhóm I, II, III và VI nhìn thấy.
 * Xóa script khỏi hosting sau khi import.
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

$importFile = __DIR__ . '/includes/import_kehoach_ktkt_2027.php';
if (!is_file($importFile) || !is_readable($importFile)) {
    error_log('Import kế hoạch KTKT 2027: thiếu hoặc không đọc được includes/import_kehoach_ktkt_2027.php');
    $message = "Thiếu hoặc không đọc được includes/import_kehoach_ktkt_2027.php. Hãy tải tệp này lên hosting cùng với script import.\n";
    if ($isCli) {
        fwrite(STDERR, $message);
        exit(1);
    }
    http_response_code(500);
    exit($message);
}
require_once $importFile;

$lockFile = __DIR__ . '/kehoach_2027_lock.flag';
if ($isCli) {
    $args = array_slice($argv, 1);
    if ($args !== [] && $args !== ['--apply']) {
        fwrite(STDERR, "Cách dùng: php import_kehoach_ktkt_2027.php [--apply]\n");
        exit(2);
    }
    try {
        $apply = $args === ['--apply'];
        $result = ktkt2027Import(getDBConnection(), $apply, $lockFile);
        echo $apply ? "ĐÃ GHI DỮ LIỆU\n" : "CHẠY THỬ: đã rollback, không lưu dữ liệu\n";
        echo json_encode($result['summary'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), "\n";
        echo "Mục\tNhóm\tTên\tKý hiệu\tSố máy\tMã import\tKết quả\n";
        foreach ($result['rows'] as $row) {
            echo implode("\t", $row), "\n";
        }
    } catch (Throwable $e) {
        fwrite(STDERR, 'Lỗi: ' . $e->getMessage() . "\n");
        exit(1);
    }
    exit(0);
}

if (empty($_SESSION['import_ktkt_2027_csrf'])) {
    $_SESSION['import_ktkt_2027_csrf'] = bin2hex(random_bytes(32));
}
$result = null;
$error = '';
$apply = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!hash_equals($_SESSION['import_ktkt_2027_csrf'], (string)($_POST['csrf'] ?? ''))) {
            throw new RuntimeException('Phiên không hợp lệ, hãy tải lại trang.');
        }
        $mode = (string)($_POST['mode'] ?? '');
        if (!in_array($mode, ['preview', 'apply'], true)) {
            throw new RuntimeException('Chế độ không hợp lệ.');
        }
        set_time_limit(180);
        $apply = $mode === 'apply';
        $result = ktkt2027Import(getDBConnection(), $apply, $lockFile);
    } catch (Throwable $e) {
        error_log('Import kế hoạch KTKT 2027: ' . $e->getMessage());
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
  <title>Import kế hoạch kiểm định KTKT 2027</title>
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
  <h1>Import kế hoạch kiểm định Đội KTKT 2027</h1>
  <p>Mỗi dòng trong ảnh là một thiết bị riêng. Bộ phận/chủ sở hữu là KTKT; các nhóm I, II, III, VI được thêm vào <code>loai_thietbi_iso</code>. Mã import có dạng <code>KTKT-HC27-&lt;nhóm&gt;-&lt;số dòng&gt;</code>; ký hiệu và số máy được giữ nguyên, kể cả khi để trống. Kế hoạch 2027 đã có được giữ nguyên.</p>
  <p>Hai tháng tô được lưu cả hai; nếu tô ba tháng liên tiếp thì chỉ lưu tháng cuối. Ảnh gửi không có đủ nhóm IV và V nên script chỉ nhập các nhóm nhìn thấy I, II, III và VI.</p>
  <p>Chạy thử trước và sao lưu CSDL trước khi ghi. Năm 2027 đang khóa thì không thể import.</p>
  <form method="post">
    <input type="hidden" name="csrf" value="<?= $h($_SESSION['import_ktkt_2027_csrf']) ?>">
    <button name="mode" value="preview">Chạy thử</button>
    <button name="mode" value="apply" onclick="return confirm('Ghi dữ liệu import vào CSDL?')">Ghi vào DB</button>
  </form>
  <?php if ($error !== ''): ?><p class="error"><?= $h($error) ?></p><?php endif; ?>
  <?php if ($result !== null): ?>
    <h2><?= $apply ? 'Đã ghi dữ liệu' : 'Chạy thử — đã rollback' ?></h2>
    <p>Loại mới: <?= $h($result['summary']['groups_new']) ?>; thiết bị mới: <?= $h($result['summary']['devices_new']) ?>; thiết bị đã có: <?= $h($result['summary']['devices_existing']) ?>; kế hoạch mới: <?= $h($result['summary']['plans_new']) ?>; giữ kế hoạch cũ: <?= $h($result['summary']['plans_existing']) ?>; không tô tháng: <?= $h($result['summary']['unplanned']) ?>; dòng 3 tháng lưu tháng cuối: <?= $h($result['summary']['triple_months_reduced']) ?>.</p>
    <div class="table"><table>
      <thead><tr><th>Mục</th><th>Nhóm</th><th>Tên</th><th>Ký hiệu</th><th>Số máy</th><th>Mã import</th><th>Kết quả</th></tr></thead>
      <tbody><?php foreach ($result['rows'] as $row): ?><tr><?php foreach ($row as $cell): ?><td><?= $h($cell) ?></td><?php endforeach; ?></tr><?php endforeach; ?></tbody>
    </table></div>
  <?php endif; ?>
</main></body>
</html>
