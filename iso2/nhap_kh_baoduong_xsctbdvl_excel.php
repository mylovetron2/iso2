<?php
declare(strict_types=1);

session_start();
header('Content-Type: text/html; charset=UTF-8');
mb_internal_encoding('UTF-8');

require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/config/constants.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/permissions.php';
require_once __DIR__ . '/includes/kh_tam_baoduong_xsctbdvl.php';

use PhpOffice\PhpSpreadsheet\IOFactory;

requireAuth();
$db = getDBConnection();
if (!hasAdminAccount()) {
    $stmt = $db->prepare('SELECT madv FROM users WHERE stt = ? LIMIT 1');
    $stmt->execute([$_SESSION['user_id'] ?? 0]);
    if (!hasPermission('kehoachbaoduong.create') || khTamBdDoi((string)$stmt->fetchColumn()) !== 'XSCTBĐVL') {
        http_response_code(403);
        exit('Bạn không có quyền nạp kế hoạch XSCTBĐVL.');
    }
}

$csrf = $_SESSION['xsctbdvl_excel_csrf'] ??= bin2hex(random_bytes(32));
$previewKey = 'xsctbdvl_excel_preview';
$preview = null;
$existing = [];
$error = $success = '';

try {
    $action = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!is_string($_POST['csrf_token'] ?? null) || !hash_equals($csrf, $_POST['csrf_token'])) {
            http_response_code(400);
            throw new RuntimeException('Phiên làm việc hết hạn hoặc file quá lớn. Tải lại trang rồi thử lại.');
        }
        $action = (string)($_POST['action'] ?? '');
    }

    if ($action === 'preview') {
        unset($_SESSION[$previewKey]);
        $file = $_FILES['excel'] ?? null;
        if (!is_array($file) || ($file['error'] ?? null) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
            throw new RuntimeException('Chưa chọn file hoặc upload thất bại.');
        }
        if (strtolower(pathinfo((string)$file['name'], PATHINFO_EXTENSION)) !== 'xlsx' || $file['size'] > 10485760) {
            throw new RuntimeException('Chỉ nhận file .xlsx, tối đa 10 MB.');
        }
        $reader = IOFactory::createReader('Xlsx');
        if (!$reader->canRead($file['tmp_name'])) throw new RuntimeException('File không đúng định dạng Excel.');
        $preview = khTamBdXsctbdvlDocExcel($reader->load($file['tmp_name']))
            + ['token' => bin2hex(random_bytes(16))];
        $_SESSION[$previewKey] = $preview;
        $existing = khTamBdXsctbdvlDaCo($db, 2027);
    } elseif ($action === 'save') {
        $saved = $_SESSION[$previewKey] ?? null;
        if (!is_array($saved) || !is_string($_POST['token'] ?? null) || !hash_equals($saved['token'], $_POST['token'])) {
            throw new RuntimeException('Bản xem trước đã hết hạn, hãy tải file lên lại.');
        }
        $added = khTamBdXsctbdvlGop($db, 2027, $saved['rows'], (string)($_SESSION['username'] ?? ''));
        unset($_SESSION[$previewKey]);
        $success = "Đã thêm $added thiết bị; bỏ qua " . (count($saved['rows']) - $added) . ' thiết bị đã có.';
    } else {
        unset($_SESSION[$previewKey]);
    }
} catch (PDOException $e) {
    error_log('XSCTBĐVL Excel BDDK import failed: ' . $e->getMessage());
    $error = 'Lỗi CSDL. Kiểm tra đã chạy migration bảng tạm và 20261225_alter_kh_tam_baoduong_months.sql; xem PHP error log.';
} catch (RuntimeException | \PhpOffice\PhpSpreadsheet\Exception $e) {
    $error = $e->getMessage();
}

$h = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$newCount = $preview === null ? 0 : count(array_filter(
    $preview['rows'],
    static fn(array $r): bool => !isset($existing[khTamBdThietBiKey($r['ten'], $r['so_may'])])
));
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Nạp BDDK XSCTBĐVL 2027 từ Excel</title>
    <style>
        body { margin: 0; padding: 24px; font: 14px Arial, sans-serif; color: #1f2937; background: #f3f4f6; }
        main { max-width: 1400px; margin: auto; background: #fff; padding: 24px; border-radius: 8px; box-shadow: 0 1px 4px #0002; }
        h1 { margin-top: 0; font-size: 22px; }
        .notice { margin: 16px 0; padding: 12px; border-radius: 5px; }
        .success { background: #ecfdf5; color: #065f46; }
        .error { background: #fef2f2; color: #991b1b; }
        .table-wrap { overflow: auto; max-height: 65vh; margin-top: 12px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 5px 8px; border: 1px solid #d1d5db; text-align: left; }
        th { position: sticky; top: 0; background: #f9fafb; }
        td.quarter { text-align: center; width: 44px; }
        td.planned { background: #c6efce; }
        tr.skip { color: #9ca3af; }
        form { display: inline-block; margin-right: 10px; }
        button, input { padding: 8px 12px; }
        button { border: 0; border-radius: 4px; color: #fff; background: #6d28d9; cursor: pointer; }
    </style>
</head>
<body>
<main>
    <p><a href="kehoachbaoduong2027.php?bophan=XSCTB%C4%90VL">&larr; Kế hoạch bảo dưỡng 2027</a></p>
    <h1>Nạp kế hoạch BDDK XSCTBĐVL năm 2027 từ Excel</h1>
    <p>Cột cần có: Họ máy (không bắt buộc), Tên thiết bị, Số S/N, Quí 1–4, Đơn vị làm chính, Đơn vị làm phụ, Ghi chú.
       Ô quý tô xanh là TO. Thiết bị đã có (trùng tên + S/N) được giữ nguyên, chỉ thêm thiết bị mới.</p>
    <?php if ($success !== ''): ?><div class="notice success" role="status"><?= $h($success) ?></div><?php endif; ?>
    <?php if ($error !== ''): ?><div class="notice error" role="alert"><?= $h($error) ?></div><?php endif; ?>

    <form method="post" enctype="multipart/form-data">
        <input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>">
        <label>File Excel: <input type="file" name="excel" accept=".xlsx" required></label>
        <button type="submit" name="action" value="preview">Tải lên và xem trước</button>
    </form>

    <?php if ($preview !== null): ?>
    <p><strong>Chưa lưu.</strong> <?= count($preview['rows']) ?> thiết bị trong file:
       <?= $newCount ?> mới, <?= count($preview['rows']) - $newCount ?> đã có sẽ bỏ qua.</p>
    <?php if ($preview['canh_bao']): ?>
    <ul><?php foreach ($preview['canh_bao'] as $warning): ?><li><?= $h($warning) ?></li><?php endforeach; ?></ul>
    <?php endif; ?>
    <?php if ($newCount > 0): ?>
    <form method="post" onsubmit="return confirm('Thêm <?= $newCount ?> thiết bị vào kế hoạch XSCTBĐVL 2027?');">
        <input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>">
        <input type="hidden" name="token" value="<?= $h($preview['token']) ?>">
        <button type="submit" name="action" value="save">Thêm <?= $newCount ?> thiết bị</button>
    </form>
    <?php endif; ?>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Trạng thái</th><th>Họ máy</th><th>Tên thiết bị</th><th>Số S/N</th><th>Q1</th><th>Q2</th><th>Q3</th><th>Q4</th><th>ĐV phụ</th><th>Ghi chú</th></tr></thead>
            <tbody>
            <?php foreach ($preview['rows'] as $row): $skip = isset($existing[khTamBdThietBiKey($row['ten'], $row['so_may'])]); ?>
                <tr<?= $skip ? ' class="skip"' : '' ?>>
                    <td><?= $skip ? 'Đã có' : 'Mới' ?></td>
                    <td><?= $h($row['nhom']) ?></td>
                    <td><?= $h($row['ten']) ?></td>
                    <td><?= $h($row['so_may']) ?></td>
                    <?php for ($q = 1; $q <= 4; $q++): ?>
                    <td class="quarter<?= $row["qui_$q"] !== '' ? ' planned' : '' ?>"><?= $h($row["qui_$q"]) ?></td>
                    <?php endfor; ?>
                    <td><?= $h($row['donvi_phu']) ?></td>
                    <td><?= $h($row['ghi_chu']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</main>
</body>
</html>
