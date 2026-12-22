<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/permissions.php';
require_once __DIR__ . '/includes/bddk_temp_import.php';

requireAuth();
requirePermission('kehoachbaoduong.create');

const BDDK_TEMP_MAX_UPLOAD_BYTES = 20971520;

function cleanupBddkTempUpload(): void
{
    $path = $_SESSION['bddk_temp_import_path'] ?? '';
    if (is_string($path) && $path !== '' && is_file($path) && !unlink($path)) {
        error_log('Không xóa được file tạm import BDDK: ' . $path);
    }
    unset($_SESSION['bddk_temp_import_path'], $_SESSION['bddk_temp_import_name']);
}

if (!isset($_SESSION['bddk_temp_import_csrf'])) {
    $_SESSION['bddk_temp_import_csrf'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['bddk_temp_import_csrf'];
$db = getDBConnection();
$previewRows = [];
$stagedRows = [];
$error = null;
$success = null;
$uploadedName = (string)($_SESSION['bddk_temp_import_name'] ?? '');
$mode = null;

if (!bddkTempTableExists($db)) {
    $error = 'Chưa có bảng import_temp_bddk. Hãy chạy migrations/20261222_create_import_temp_bddk.sql trước.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $error === null) {
    $submittedToken = $_POST['csrf_token'] ?? '';
    if (!is_string($submittedToken) || !hash_equals($csrfToken, $submittedToken)) {
        http_response_code(400);
        $error = 'Phiên làm việc không hợp lệ. Hãy tải lại trang và thử lại.';
    } elseif (isset($_POST['cancel_import'])) {
        cleanupBddkTempUpload();
        $uploadedName = '';
        $success = 'Đã hủy file đang chờ import.';
    } elseif (isset($_FILES['excel_file'])) {
        $upload = $_FILES['excel_file'];
        if (!is_array($upload)
            || !isset($upload['error'], $upload['name'], $upload['size'], $upload['tmp_name'])
            || !is_int($upload['error'])
            || !is_string($upload['name'])
            || !is_int($upload['size'])
            || !is_string($upload['tmp_name'])) {
            $error = 'Thông tin file upload không hợp lệ.';
        } elseif ($upload['error'] !== UPLOAD_ERR_OK) {
            $error = 'Upload file thất bại (mã lỗi ' . $upload['error'] . ').';
        } elseif ($upload['size'] > BDDK_TEMP_MAX_UPLOAD_BYTES) {
            $error = 'File vượt quá giới hạn 20 MB.';
        } elseif (!in_array(strtolower(pathinfo($upload['name'], PATHINFO_EXTENSION)), ['xlsx', 'xls'], true)) {
            $error = 'Chỉ chấp nhận file Excel .xlsx hoặc .xls.';
        } else {
            cleanupBddkTempUpload();
            $extension = strtolower(pathinfo($upload['name'], PATHINFO_EXTENSION));
            $path = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'bddk_temp_' . bin2hex(random_bytes(16)) . '.' . $extension;
            if (!move_uploaded_file($upload['tmp_name'], $path)) {
                $error = 'Không lưu được file tạm để xem trước.';
            } else {
                $_SESSION['bddk_temp_import_path'] = $path;
                $_SESSION['bddk_temp_import_name'] = basename($upload['name']);
                $uploadedName = $_SESSION['bddk_temp_import_name'];
                $mode = 'preview';
            }
        }
    } elseif (isset($_POST['confirm_import'])) {
        $path = $_SESSION['bddk_temp_import_path'] ?? '';
        if (!is_string($path) || $path === '' || !is_file($path)) {
            cleanupBddkTempUpload();
            $error = 'File xem trước đã hết hạn. Vui lòng tải lên lại.';
        } else {
            $mode = 'preview';
            $mode = 'confirm';
        }
    }
}

$path = $_SESSION['bddk_temp_import_path'] ?? '';
if ($mode === 'preview' || $mode === 'confirm'
    || ($_SERVER['REQUEST_METHOD'] !== 'POST' && is_string($path) && $path !== '' && is_file($path))) {
    try {
        if (!is_string($path) || $path === '' || !is_file($path)) {
            throw new RuntimeException('Không tìm thấy file Excel đang chờ import.');
        }
        $previewRows = bddkTempLoadRows($path);

        if ($mode === 'confirm') {
            $db->beginTransaction();
            try {
                $db->exec('DELETE FROM import_temp_bddk');
                $importedCount = bddkTempInsertRows($db, $previewRows);
                $db->commit();
            } catch (Throwable $e) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
                throw $e;
            }

            cleanupBddkTempUpload();
            $uploadedName = '';
            $previewRows = [];
            $success = 'Đã thay dữ liệu bảng tạm bằng ' . $importedCount . ' dòng từ file Excel.';
            $mode = null;
        }
    } catch (Throwable $e) {
        error_log('Lỗi import bảng tạm BDDK: ' . $e->getMessage());
        $error = 'Không thể xử lý file import: ' . $e->getMessage();
        cleanupBddkTempUpload();
        $uploadedName = '';
        $mode = null;
    }
}

if ($error === null && bddkTempTableExists($db)) {
    $stagedRows = $db->query(
        'SELECT stt, ten_thietbi, so_serial, nam_sx, donvi_lam_chinh, donvi_lam_phu,
                qui_1, qui_2, qui_3, qui_4, ghi_chu
         FROM import_temp_bddk ORDER BY id'
    )->fetchAll(PDO::FETCH_ASSOC);
}

$escape = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
$title = 'Import Excel BDDK vào bảng tạm';
require_once __DIR__ . '/views/layouts/header.php';
?>

<div class="w-full px-4 py-6">
    <div class="flex flex-wrap justify-between items-center gap-3 mb-6">
        <h1 class="text-2xl font-bold">
            <i class="fas fa-file-import mr-2 text-green-600"></i>Import Excel BDDK vào bảng tạm
        </h1>
        <a href="kehoachbaoduongdinhky.php" class="bg-gray-600 hover:bg-gray-700 text-white px-4 py-2 rounded text-sm">
            <i class="fas fa-arrow-left mr-1"></i>Quay lại kế hoạch BDDK
        </a>
    </div>

    <?php if ($success !== null): ?>
        <div class="bg-green-50 border border-green-300 text-green-800 px-4 py-3 rounded mb-5"><?= $escape($success) ?></div>
    <?php endif; ?>
    <?php if ($error !== null): ?>
        <div class="bg-red-50 border border-red-300 text-red-800 px-4 py-3 rounded mb-5"><?= $escape($error) ?></div>
    <?php endif; ?>

    <div class="bg-blue-50 border-l-4 border-blue-500 p-4 mb-5 text-sm text-blue-900">
        <p>Chọn file Excel theo mẫu trong ảnh, gồm các cột STT, Tên thiết bị, Số S/N, Năm SX, Chính, Phụ trợ, Quí 1–4 và Ghi chú.</p>
        <p class="mt-1">Trang sẽ xem trước dữ liệu trước khi xác nhận. Khi xác nhận, dữ liệu cũ trong bảng tạm sẽ được thay thế; kế hoạch BDDK chính không bị thay đổi.</p>
    </div>

    <div class="bg-white rounded-lg shadow p-5 mb-5">
        <form method="post" enctype="multipart/form-data" class="flex flex-wrap items-end gap-3">
            <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
            <div class="flex-1 min-w-64">
                <label for="excel_file" class="block text-sm font-medium mb-1">File Excel</label>
                <input id="excel_file" type="file" name="excel_file" accept=".xlsx,.xls" required
                       class="w-full border rounded px-3 py-2">
                <p class="text-xs text-gray-500 mt-1">Tối đa 20 MB; tiêu đề có thể bắt đầu ở các dòng đầu hoặc tại dòng 16 như ảnh.</p>
            </div>
            <button type="submit" class="bg-green-600 hover:bg-green-700 text-white px-5 py-2 rounded">
                <i class="fas fa-eye mr-1"></i>Tải lên và xem trước
            </button>
        </form>
    </div>

    <?php if ($mode === 'preview' && $error === null): ?>
        <div class="bg-white rounded-lg shadow p-5 mb-5">
            <h2 class="text-lg font-semibold">Xem trước dữ liệu</h2>
            <p class="text-sm text-gray-600 mb-4">
                File: <strong><?= $escape($uploadedName) ?></strong> — <?= count($previewRows) ?> dòng.
                Xác nhận sẽ thay <?= count($stagedRows) ?> dòng đang có trong bảng tạm.
            </p>
            <div class="overflow-auto border rounded mb-5" style="max-height: 480px;">
                <table class="min-w-full text-xs">
                    <thead class="bg-gray-100 sticky top-0">
                        <tr>
                            <?php foreach (['STT', 'Tên thiết bị', 'Số S/N', 'Năm SX', 'Chính', 'Phụ trợ', 'Quí 1', 'Quí 2', 'Quí 3', 'Quí 4', 'Ghi chú'] as $heading): ?>
                                <th class="border border-gray-500 px-2 py-2 text-center whitespace-nowrap"><?= $escape($heading) ?></th>
                            <?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach (array_slice($previewRows, 0, 100) as $row): ?>
                            <tr>
                                <?php foreach ($row as $key => $value): ?>
                                    <?php $quarterHasValue = in_array($key, ['qui_1', 'qui_2', 'qui_3', 'qui_4'], true) && $value !== null && $value !== ''; ?>
                                    <td class="border border-gray-500 px-2 py-1 <?= $quarterHasValue ? 'bg-yellow-200 text-center' : '' ?>"><?= $escape($value) ?></td>
                                <?php endforeach; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php if (count($previewRows) > 100): ?>
                <p class="text-xs text-gray-500 mb-4">Chỉ hiển thị 100 dòng đầu tiên trong bản xem trước.</p>
            <?php endif; ?>
            <div class="flex flex-wrap gap-3">
                <form method="post">
                    <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
                    <button type="submit" name="confirm_import" value="1"
                            class="bg-blue-600 hover:bg-blue-700 text-white px-5 py-2 rounded">
                        <i class="fas fa-check mr-1"></i>Xác nhận thay dữ liệu bảng tạm
                    </button>
                </form>
                <form method="post">
                    <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
                    <button type="submit" name="cancel_import" value="1"
                            class="bg-gray-500 hover:bg-gray-600 text-white px-5 py-2 rounded">Hủy file này</button>
                </form>
            </div>
        </div>
    <?php endif; ?>

    <div class="bg-white rounded-lg shadow p-5">
        <h2 class="text-lg font-semibold mb-4">Dữ liệu bảng tạm (<?= count($stagedRows) ?> dòng)</h2>
        <div class="overflow-auto border rounded" style="max-height: 560px;">
            <table class="min-w-full text-xs">
                <thead class="bg-gray-100 sticky top-0">
                    <tr>
                        <?php foreach (['STT', 'Tên thiết bị', 'Số S/N', 'Năm SX', 'Chính', 'Phụ trợ', 'Quí 1', 'Quí 2', 'Quí 3', 'Quí 4', 'Ghi chú'] as $heading): ?>
                            <th class="border border-gray-500 px-2 py-2 text-center whitespace-nowrap"><?= $escape($heading) ?></th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($stagedRows === []): ?>
                        <tr><td class="border px-3 py-6 text-center text-gray-500" colspan="11">Chưa có dữ liệu. Tải file Excel để bắt đầu.</td></tr>
                    <?php else: ?>
                        <?php foreach ($stagedRows as $row): ?>
                            <tr>
                                <?php foreach ($row as $key => $value): ?>
                                    <?php $quarterHasValue = in_array($key, ['qui_1', 'qui_2', 'qui_3', 'qui_4'], true) && $value !== null && $value !== ''; ?>
                                    <td class="border border-gray-500 px-2 py-1 <?= $quarterHasValue ? 'bg-yellow-200 text-center' : '' ?>"><?= $escape($value) ?></td>
                                <?php endforeach; ?>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/views/layouts/footer.php'; ?>
