<?php
declare(strict_types=1);

session_start();
header('Content-Type: text/html; charset=UTF-8');
require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/config/constants.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/permissions.php';
require_once __DIR__ . '/includes/bddk_dvlth_loaimay.php';

requireAuth();
$db = getDBConnection();
$admin = hasRole(ROLE_ADMIN);
if (!$admin) {
    $stmt = $db->prepare('SELECT madv FROM users WHERE stt = ? LIMIT 1');
    $stmt->execute([$_SESSION['user_id'] ?? 0]);
    if (!hasPermission('kehoachbaoduong.edit') || khTamBdDoi((string)$stmt->fetchColumn()) !== 'ĐVLTH') {
        http_response_code(403);
        exit('Chỉ admin hoặc tài khoản ĐVLTH có quyền sửa kế hoạch được cập nhật loại máy.');
    }
}

$csrf = $_SESSION['bddk_dvlth_loaimay_csrf'] ??= bin2hex(random_bytes(32));
$preview = null;
$error = $success = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if ($_POST === [] && $_FILES === []) {
            throw new RuntimeException('File quá lớn so với giới hạn upload của máy chủ.');
        }
        $postedCsrf = $_POST['csrf'] ?? null;
        if (!is_string($postedCsrf) || !hash_equals($csrf, $postedCsrf)) {
            http_response_code(403);
            throw new RuntimeException('Phiên không hợp lệ, hãy tải lại trang.');
        }
        $action = $_POST['action'] ?? '';
        if ($action === 'preview') {
            unset($_SESSION['bddk_dvlth_loaimay_preview']);
            $upload = $_FILES['excel'] ?? null;
            if (!is_array($upload) || ($upload['error'] ?? null) !== UPLOAD_ERR_OK
                || !is_string($upload['tmp_name'] ?? null) || !is_uploaded_file($upload['tmp_name'])) {
                throw new RuntimeException('Chưa chọn file hoặc upload thất bại.');
            }
            $extension = strtolower(pathinfo((string)$upload['name'], PATHINFO_EXTENSION));
            if (!in_array($extension, ['xlsx', 'xls'], true) || (int)$upload['size'] > 10485760) {
                throw new RuntimeException('Chỉ nhận file .xlsx hoặc .xls, tối đa 10 MB.');
            }
            $doc = khTamBdTaiExcel($upload['tmp_name'], $extension);
            $preview = bddkDvlthLoaiMayPreview($db, $doc);
            $_SESSION['bddk_dvlth_loaimay_preview'] = ['doc' => $doc, 'token' => $preview['token']];
        } elseif ($action === 'save') {
            $saved = $_SESSION['bddk_dvlth_loaimay_preview'] ?? null;
            $token = $_POST['token'] ?? null;
            if (!is_array($saved) || !is_string($token) || !hash_equals($saved['token'], $token)) {
                throw new RuntimeException('Bản xem trước đã hết hạn, hãy tải file lên lại.');
            }
            unset($_SESSION['bddk_dvlth_loaimay_preview']);
            $preview = bddkDvlthLoaiMayApply($db, $saved['doc'], $token);
            $success = 'Đã cập nhật loại máy cho ' . count($preview['cap_nhat']) . ' thiết bị.';
        } elseif ($action === 'cancel') {
            unset($_SESSION['bddk_dvlth_loaimay_preview']);
        } else {
            throw new RuntimeException('Thao tác không hợp lệ.');
        }
    } catch (PDOException $e) {
        error_log('Cập nhật loại máy ĐVLTH: ' . $e->getMessage());
        $error = 'Lỗi CSDL. Không có thay đổi nào được lưu; hãy kiểm tra PHP error log.';
    } catch (RuntimeException | \PhpOffice\PhpSpreadsheet\Exception $e) {
        $error = $e->getMessage();
    }
}

$h = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$group = static fn(string $value): string => khTamBdNhomLoai($value);
?>
<!DOCTYPE html>
<html lang="vi">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Cập nhật loại máy ĐVLTH</title>
<style>
body { margin: 24px; color: #172554; font: 14px Arial, sans-serif; background: #f1f5f9; }
main { background: white; border: 1px solid #cbd5e1; border-radius: 10px; padding: 18px; }
h1 { font-size: 22px; }
form { margin: 12px 0; } button, input { padding: 7px; } button { cursor: pointer; }
.error { color: #b91c1c; } .success { color: #166534; } .warning { color: #92400e; }
.table-wrap { overflow: auto; max-height: 500px; }
table { border-collapse: collapse; width: 100%; color: #111827; }
th, td { border: 1px solid #94a3b8; padding: 5px; text-align: left; }
th { background: #dbeafe; position: sticky; top: 0; } details { margin: 12px 0; }
</style>
</head>
<body>
<main>
<p><a href="kehoachbaoduong2027.php">&larr; Kế hoạch bảo dưỡng 2027</a></p>
<h1>Cập nhật loại máy ĐVLTH từ Excel</h1>
<p>Chỉ cập nhật nhóm loại trong bản BDDK 2027 ĐVLTH mới nhất. Ghép duy nhất theo tên thiết bị và S/N; dòng thiếu hoặc trùng sẽ bỏ qua. Các quý, ghi chú và dữ liệu đội khác được giữ nguyên.</p>
<p>Để nhập mới toàn bộ thay vì chỉ cập nhật loại máy: <a href="nhap_kh_baoduong_dvlth.php?nam=2027">Nhập mới BDDK ĐVLTH từ Excel</a>.</p>
<p class="warning">Hãy sao lưu CSDL và kiểm tra nhóm đọc được cùng các dòng thay đổi trước khi xác nhận.</p>
<?php if ($error !== ''): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif; ?>
<?php if ($success !== ''): ?><p class="success" role="status"><?= $h($success) ?></p><?php endif; ?>
<form method="post" enctype="multipart/form-data">
    <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
    <input type="hidden" name="action" value="preview">
    <label>File Excel: <input type="file" name="excel" accept=".xlsx,.xls" required></label>
    <button type="submit">Tải lên và xem trước</button>
</form>
<?php if ($preview !== null): ?>
    <h2><?= $success === '' ? 'Xem trước — chưa ghi dữ liệu' : 'Kết quả cập nhật' ?></h2>
    <p>Sheet: <?= $h($preview['sheet']) ?>; bản ĐVLTH: <?= (int)$preview['phien_ban'] ?> (<?= $h($preview['trang_thai']) ?>).
       Excel: <?= (int)$preview['so_dong_excel'] ?> dòng; bảng tạm: <?= (int)$preview['tong_dong_bang_tam'] ?> dòng.</p>
    <?php if ($preview['trang_thai'] === 'da_trinh_ky'): ?>
    <p class="warning">Bản kế hoạch này đã trình ký; xác nhận sẽ sửa trực tiếp bản đã trình ký.</p>
    <?php endif; ?>
    <p>Cập nhật: <strong><?= count($preview['cap_nhat']) ?></strong> |
       Bỏ qua trong bảng tạm: <strong><?= count($preview['bo_qua']) ?></strong> |
       Dòng Excel không ghép: <strong><?= count($preview['excel_khong_ghep']) ?></strong></p>
    <details open><summary>Nhóm loại đọc được từ Excel</summary><ul>
        <?php foreach ($preview['nhom_excel'] as $name => $count): ?>
        <li><?= $h($name !== '' ? $name : '(không có nhóm)') ?>: <?= (int)$count ?></li>
        <?php endforeach; ?>
    </ul></details>
    <?php if ($preview['canh_bao'] !== []): ?>
    <details open><summary>Cảnh báo đọc Excel</summary><ul>
        <?php foreach ($preview['canh_bao'] as $warning): ?><li><?= $h($warning) ?></li><?php endforeach; ?>
    </ul></details>
    <?php endif; ?>
    <?php if ($success === '' && $preview['cap_nhat'] !== []): ?>
    <form method="post" onsubmit="return confirm('Cập nhật loại máy cho bản ĐVLTH mới nhất?');">
        <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
        <input type="hidden" name="token" value="<?= $h($preview['token']) ?>">
        <button type="submit" name="action" value="save">Xác nhận cập nhật</button>
        <button type="submit" name="action" value="cancel" formnovalidate>Hủy</button>
    </form>
    <?php endif; ?>
    <details open><summary>Thiết bị thay đổi (<?= count($preview['cap_nhat']) ?>)</summary>
    <div class="table-wrap"><table><thead><tr><th>ID</th><th>Tên thiết bị</th><th>S/N</th><th>Loại cũ</th><th>Loại mới</th></tr></thead><tbody>
    <?php foreach ($preview['cap_nhat'] as $row): ?>
    <tr><td><?= (int)$row['id'] ?></td><td><?= $h($row['ten']) ?></td><td><?= $h($row['so_may']) ?></td>
        <td><?= $h($group($row['nhom_cu'])) ?></td><td><?= $h($group($row['nhom_moi'])) ?></td></tr>
    <?php endforeach; ?>
    </tbody></table></div></details>
    <?php foreach (['bo_qua' => 'Dòng bảng tạm bị bỏ qua', 'excel_khong_ghep' => 'Dòng Excel không ghép'] as $key => $label): ?>
    <details><summary><?= $h($label) ?> (<?= count($preview[$key]) ?>)</summary>
    <div class="table-wrap"><table><thead><tr><th>ID / dòng Excel</th><th>Tên thiết bị</th><th>S/N</th><th>Lý do</th></tr></thead><tbody>
    <?php foreach ($preview[$key] as $row): ?>
    <tr><td><?= (int)($row['id'] ?? $row['dong_excel']) ?></td><td><?= $h($row['ten']) ?></td>
        <td><?= $h($row['so_may']) ?></td><td><?= $h($row['ly_do']) ?></td></tr>
    <?php endforeach; ?>
    </tbody></table></div></details>
    <?php endforeach; ?>
<?php endif; ?>
</main>
</body>
</html>
