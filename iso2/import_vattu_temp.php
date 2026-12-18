<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/permissions.php';
requireAuth();

if (!hasPermission('vattu.create')) {
    http_response_code(403);
    exit('Bạn không có quyền import vật tư.');
}

require_once __DIR__ . '/config/database.php';
if (is_file(__DIR__ . '/vendor/autoload.php')) {
    require_once __DIR__ . '/vendor/autoload.php';
}
require_once __DIR__ . '/includes/vattu_temp_import.php';

const VATTU_TEMP_MAX_UPLOAD_BYTES = 20971520;

function cleanupVattuTempUpload(): void
{
    $path = $_SESSION['vattu_temp_import_path'] ?? '';
    if (is_string($path) && $path !== '' && is_file($path) && !unlink($path)) {
        error_log('Không xóa được file tạm import vật tư: ' . $path);
    }
    unset($_SESSION['vattu_temp_import_path'], $_SESSION['vattu_temp_import_name']);
}

if (!isset($_SESSION['vattu_temp_import_csrf'])) {
    $_SESSION['vattu_temp_import_csrf'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['vattu_temp_import_csrf'];

$mode = null;
$previewRows = [];
$existingCount = null;
$success = null;
$error = null;
$uploadedName = $_SESSION['vattu_temp_import_name'] ?? '';
$confirmImport = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = $_POST['csrf_token'] ?? '';
    if (!is_string($submittedToken) || !hash_equals($csrfToken, $submittedToken)) {
        http_response_code(400);
        $error = 'Phiên làm việc không hợp lệ. Hãy tải lại trang và thử lại.';
    } elseif (isset($_POST['cancel_import'])) {
        cleanupVattuTempUpload();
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
            $error = 'Upload file thất bại (mã lỗi ' . (int)($upload['error'] ?? UPLOAD_ERR_NO_FILE) . ').';
        } elseif ($upload['size'] > VATTU_TEMP_MAX_UPLOAD_BYTES) {
            $error = 'File vượt quá giới hạn 20 MB.';
        } else {
            $extension = strtolower(pathinfo($upload['name'], PATHINFO_EXTENSION));
            if (!in_array($extension, ['xlsx', 'xls'], true)) {
                $error = 'Chỉ chấp nhận file Excel .xlsx hoặc .xls.';
            } elseif (!class_exists('PhpOffice\PhpSpreadsheet\IOFactory')) {
                $error = 'Không tìm thấy PhpSpreadsheet. Hãy cài dependencies của dự án.';
            } else {
                cleanupVattuTempUpload();
                $path = sys_get_temp_dir() . DIRECTORY_SEPARATOR
                    . 'vattu_temp_' . bin2hex(random_bytes(16)) . '.' . $extension;
                if (!move_uploaded_file($upload['tmp_name'], $path)) {
                    $error = 'Không lưu được file tạm để xem trước.';
                } else {
                    $_SESSION['vattu_temp_import_path'] = $path;
                    $_SESSION['vattu_temp_import_name'] = basename($upload['name']);
                    $uploadedName = $_SESSION['vattu_temp_import_name'];
                    $mode = 'preview';
                }
            }
        }
    } elseif (isset($_POST['confirm_import'])) {
        $path = $_SESSION['vattu_temp_import_path'] ?? '';
        if (!is_string($path) || $path === '' || !is_file($path)) {
            cleanupVattuTempUpload();
            $error = 'File xem trước đã hết hạn. Vui lòng upload lại.';
        } elseif (!class_exists('PhpOffice\PhpSpreadsheet\IOFactory')) {
            $error = 'Không tìm thấy PhpSpreadsheet. Hãy cài dependencies của dự án.';
        } else {
            $mode = 'preview';
            $confirmImport = true;
        }
    }
} elseif (is_string($_SESSION['vattu_temp_import_path'] ?? null)
    && $_SESSION['vattu_temp_import_path'] !== ''
    && is_file($_SESSION['vattu_temp_import_path'])) {
    $mode = 'preview';
}

if ($mode === 'preview') {
    $path = $_SESSION['vattu_temp_import_path'] ?? '';
    try {
        if (!class_exists('PhpOffice\PhpSpreadsheet\IOFactory')) {
            throw new RuntimeException('Không tìm thấy PhpSpreadsheet. Hãy cài dependencies của dự án.');
        }
        if (!is_string($path) || $path === '' || !is_file($path)) {
            throw new RuntimeException('Không tìm thấy file Excel đang chờ import.');
        }

        $previewRows = vattuTempLoadRows($path);
        $db = getDBConnection();
        $existingCount = vattuTempTableRowCount($db);

        if ($confirmImport) {
            $replaceExisting = isset($_POST['replace_existing']) && $_POST['replace_existing'] === '1';
            $db->beginTransaction();
            try {
                if ($replaceExisting) {
                    $db->exec('DELETE FROM vattu_temp_iso');
                }
                $importedCount = vattuTempInsertRows($db, $previewRows);
                $db->commit();
            } catch (Throwable $e) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
                throw $e;
            }

            $success = 'Import thành công ' . $importedCount . ' dòng vật tư'
                . ($replaceExisting ? ', đã thay dữ liệu cũ.' : ', đã thêm vào dữ liệu hiện có.');
            cleanupVattuTempUpload();
            $uploadedName = '';
            $previewRows = [];
            $existingCount = vattuTempTableRowCount($db);
            $mode = null;
        }
    } catch (Throwable $e) {
        $error = 'Không thể xử lý file import: ' . $e->getMessage();
        $mode = null;
    }
}

$escape = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
$formatNumber = static function ($value): string {
    return $value === null ? '' : rtrim(rtrim(number_format((float)$value, 2, '.', ','), '0'), '.');
};

$title = 'Import vật tư vào bảng tạm';
require_once __DIR__ . '/views/layouts/header.php';
?>

<div class="container mx-auto px-4 py-6">
    <div class="max-w-7xl mx-auto">
        <div class="flex flex-wrap justify-between items-center gap-3 mb-6">
            <h1 class="text-2xl font-bold">
                <i class="fas fa-file-import mr-2 text-green-600"></i>Import vật tư vào bảng tạm
            </h1>
            <a href="dashboard.php" class="bg-gray-600 hover:bg-gray-700 text-white px-4 py-2 rounded">
                <i class="fas fa-arrow-left mr-1"></i>Quay lại
            </a>
        </div>

        <?php if ($success !== null): ?>
            <div class="bg-green-50 border border-green-300 text-green-800 px-4 py-3 rounded mb-5">
                <?= $escape($success) ?>
            </div>
        <?php endif; ?>

        <?php if ($error !== null): ?>
            <div class="bg-red-50 border border-red-300 text-red-800 px-4 py-3 rounded mb-5">
                <?= $escape($error) ?>
            </div>
        <?php endif; ?>

        <div class="bg-blue-50 border-l-4 border-blue-500 p-4 mb-5 text-sm text-blue-900">
            <p class="font-semibold mb-1">Cách import</p>
            <ul class="list-disc list-inside space-y-1">
                <li>Chọn file .xlsx hoặc .xls có tiêu đề tại dòng 1 và dữ liệu theo mẫu trong ảnh.</li>
                <li>Các dòng tiêu đề nhóm như 152100-NL,VL và 152200-NL,VL được dùng làm loại cho những vật tư bên dưới.</li>
                <li>File được xem trước trước khi ghi. Mặc định dữ liệu sẽ được thêm vào bảng hiện có.</li>
                <li>Bảng phải được tạo trước bằng migration <code>migrations/20261215_create_vattu_temp_iso.sql</code>.</li>
            </ul>
        </div>

        <div class="bg-white rounded-lg shadow p-5 mb-5">
            <form method="post" enctype="multipart/form-data" class="flex flex-wrap items-end gap-3">
                <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
                <div class="flex-1 min-w-64">
                    <label for="excel_file" class="block text-sm font-medium mb-1">File Excel</label>
                    <input id="excel_file" type="file" name="excel_file" accept=".xlsx,.xls" required
                           class="w-full border rounded px-3 py-2">
                    <p class="text-xs text-gray-500 mt-1">Dung lượng tối đa 20 MB. Đọc sheet đang active.</p>
                </div>
                <button type="submit" class="bg-green-600 hover:bg-green-700 text-white px-5 py-2 rounded">
                    <i class="fas fa-eye mr-1"></i>Tải lên và xem trước
                </button>
            </form>
        </div>

        <?php if ($mode === 'preview' && $error === null): ?>
            <div class="bg-white rounded-lg shadow p-5">
                <div class="mb-4">
                    <h2 class="text-lg font-semibold">Xem trước dữ liệu</h2>
                    <p class="text-sm text-gray-600">
                        File: <strong><?= $escape($uploadedName) ?></strong> —
                        <?= count($previewRows) ?> dòng vật tư —
                        bảng hiện có <?= (int)$existingCount ?> dòng.
                    </p>
                </div>

                <div class="overflow-auto border rounded mb-5" style="max-height: 480px;">
                    <table class="min-w-full text-xs">
                        <thead class="bg-gray-100 sticky top-0">
                            <tr>
                                <th class="border px-2 py-2">STT</th>
                                <th class="border px-2 py-2">Mã loại</th>
                                <th class="border px-2 py-2">Tên loại</th>
                                <th class="border px-2 py-2">Mã vật tư</th>
                                <th class="border px-2 py-2">Tên vật tư</th>
                                <th class="border px-2 py-2">Số lượng</th>
                                <th class="border px-2 py-2">Giá trị</th>
                                <th class="border px-2 py-2">Tồn</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach (array_slice($previewRows, 0, 100) as $row): ?>
                                <tr>
                                    <td class="border px-2 py-1"><?= $escape($row['stt_excel']) ?></td>
                                    <td class="border px-2 py-1"><?= $escape($row['ma_loai']) ?></td>
                                    <td class="border px-2 py-1"><?= $escape($row['ten_loai']) ?></td>
                                    <td class="border px-2 py-1"><?= $escape($row['mavattu']) ?></td>
                                    <td class="border px-2 py-1"><?= $escape($row['tenvattu']) ?></td>
                                    <td class="border px-2 py-1 text-right"><?= $escape($formatNumber($row['soluong'])) ?></td>
                                    <td class="border px-2 py-1 text-right"><?= $escape($formatNumber($row['giatri'])) ?></td>
                                    <td class="border px-2 py-1 text-right"><?= $escape($formatNumber($row['ton'])) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php if (count($previewRows) > 100): ?>
                    <p class="text-xs text-gray-500 mb-4">Chỉ hiển thị 100 dòng đầu tiên trong bản xem trước.</p>
                <?php endif; ?>

                <div class="flex flex-wrap items-end gap-4">
                    <form method="post" class="flex flex-wrap items-center gap-3">
                        <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
                        <input type="hidden" name="confirm_import" value="1">
                        <label class="inline-flex items-center gap-2 text-sm">
                            <input type="checkbox" name="replace_existing" value="1">
                            Xóa dữ liệu cũ trước khi import
                        </label>
                        <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white px-5 py-2 rounded">
                            <i class="fas fa-check mr-1"></i>Xác nhận import
                        </button>
                    </form>
                    <form method="post">
                        <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
                        <button type="submit" name="cancel_import" value="1"
                                class="bg-gray-500 hover:bg-gray-600 text-white px-5 py-2 rounded">
                            Hủy file này
                        </button>
                    </form>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php require_once __DIR__ . '/views/layouts/footer.php'; ?>
