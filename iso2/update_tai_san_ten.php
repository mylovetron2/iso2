<?php
declare(strict_types=1);

/**
 * Tách mã khỏi tên tài sản có ghi chú = TAISAN: "<mã> - <tên>" => tên giữ lại phần "<tên>", mã ghi vào cột ghichu2.
 *
 * Cần có cột ghichu2 (ALTER TABLE tai_san_iso ADD COLUMN ghichu2 VARCHAR(1500) NULL AFTER ghi_chu;).
 * Dòng đã có ghichu2 hoặc tên không có dạng "<mã> - <tên>" thì bỏ qua, nên chạy lại an toàn.
 *
 * Chạy trên hosting: đăng nhập admin rồi mở /iso2/update_tai_san_ten.php
 *   - "Xem trước": liệt kê thay đổi, không ghi DB.  - "Cập nhật": ghi trong một transaction.
 * Xóa file này khỏi hosting sau khi xong.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/constants.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/permissions.php';
require_once __DIR__ . '/includes/tai_san_rename.php';

requireAuth();
if (!hasRole(ROLE_ADMIN)) {
    http_response_code(403);
    exit('Chỉ admin mới được chạy chức năng này.');
}
header('Content-Type: text/html; charset=UTF-8');
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$h = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES);
const PREVIEW_LIMIT = 300;

$db = getDBConnection();
$hasColumn = $db->query("SHOW COLUMNS FROM tai_san_iso LIKE 'ghichu2'")->fetch() !== false;
$message = '';
$plan = null;

if ($hasColumn) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!hash_equals((string)$_SESSION['csrf_token'], (string)($_POST['csrf_token'] ?? ''))) {
            exit('Phiên làm việc không hợp lệ.');
        }
        $plan = taiSanRenamePlan($db);
        if (($_POST['mode'] ?? '') === 'apply') {
            try {
                $updated = taiSanRenameApply($db, $plan['changes']);
                $message = "Đã cập nhật $updated tài sản.";
                $plan = taiSanRenamePlan($db);
            } catch (Throwable $e) {
                error_log('update_tai_san_ten: ' . $e->getMessage());
                $message = 'Lỗi, không cập nhật được: ' . $e->getMessage();
            }
        }
    } else {
        $plan = taiSanRenamePlan($db);
    }
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>Tách mã khỏi tên tài sản (ghi chú = TAISAN)</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 24px; }
        table { border-collapse: collapse; width: 100%; margin-top: 12px; font-size: 14px; }
        th, td { border: 1px solid #ccc; padding: 6px 8px; text-align: left; vertical-align: top; }
        th { background: #eef3f8; }
        .ok { color: #0a6b2d; font-weight: bold; }
        .err { color: #b00020; font-weight: bold; }
        button { padding: 8px 18px; margin-right: 8px; }
        code { background: #f1f3f5; padding: 1px 4px; }
    </style>
</head>
<body>
<h1>Tách mã khỏi tên tài sản (ghi chú = TAISAN)</h1>
<p>Tên dạng <code>&lt;mã&gt; - &lt;tên&gt;</code> được tách: mã ghi vào <b>Ghi chú 2</b> (cột <code>ghichu2</code>), tên chỉ giữ phần <code>&lt;tên&gt;</code>.</p>

<?php if (!$hasColumn): ?>
    <p class="err">Chưa có cột <code>ghichu2</code>. Chạy câu lệnh sau trên database rồi tải lại trang:</p>
    <pre>ALTER TABLE tai_san_iso ADD COLUMN ghichu2 VARCHAR(1500) NULL AFTER ghi_chu;</pre>
<?php else: ?>
    <?php if ($message !== ''): ?>
        <p class="<?php echo str_starts_with($message, 'Lỗi') ? 'err' : 'ok'; ?>"><?php echo $h($message); ?></p>
    <?php endif; ?>

    <p>Tài sản có ghi chú = TAISAN: <b><?php echo (int)$plan['total']; ?></b> |
       sẽ cập nhật: <b><?php echo count($plan['changes']); ?></b> |
       bỏ qua: <b><?php echo count($plan['skipped']); ?></b></p>

    <form method="POST">
        <input type="hidden" name="csrf_token" value="<?php echo $h((string)$_SESSION['csrf_token']); ?>">
        <button type="submit" name="mode" value="preview">Xem trước</button>
        <?php if ($plan['changes']): ?>
            <button type="submit" name="mode" value="apply"
                    onclick="return confirm('Cập nhật <?php echo count($plan['changes']); ?> tài sản?');">Cập nhật</button>
        <?php endif; ?>
    </form>

    <?php if ($plan['changes']): ?>
        <h2>Sẽ cập nhật<?php echo count($plan['changes']) > PREVIEW_LIMIT ? ' (hiện ' . PREVIEW_LIMIT . ' dòng đầu)' : ''; ?></h2>
        <table>
            <tr><th>Mã tài sản</th><th>Tên hiện tại</th><th>Tên mới</th><th>Ghi chú 2 (mã tách ra)</th></tr>
            <?php foreach (array_slice($plan['changes'], 0, PREVIEW_LIMIT) as $change): ?>
                <tr>
                    <td><?php echo $h($change['ma']); ?></td>
                    <td><?php echo $h($change['old']); ?></td>
                    <td><?php echo $h($change['name']); ?></td>
                    <td><b><?php echo $h($change['code']); ?></b></td>
                </tr>
            <?php endforeach; ?>
        </table>
    <?php endif; ?>

    <?php if ($plan['skipped']): ?>
        <h2>Bỏ qua<?php echo count($plan['skipped']) > PREVIEW_LIMIT ? ' (hiện ' . PREVIEW_LIMIT . ' dòng đầu)' : ''; ?></h2>
        <table>
            <tr><th>Mã tài sản</th><th>Tên</th><th>Lý do</th></tr>
            <?php foreach (array_slice($plan['skipped'], 0, PREVIEW_LIMIT) as $skipped): ?>
                <tr>
                    <td><?php echo $h($skipped['ma']); ?></td>
                    <td><?php echo $h($skipped['old']); ?></td>
                    <td><?php echo $h($skipped['reason']); ?></td>
                </tr>
            <?php endforeach; ?>
        </table>
    <?php endif; ?>
<?php endif; ?>
</body>
</html>
