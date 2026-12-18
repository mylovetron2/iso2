<?php
declare(strict_types=1);

require_once __DIR__ . '/config/constants.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/permissions.php';
requireAuth();
if (!hasPermission('vattu.view') || !hasPermission('vattu.edit')) {
    http_response_code(403);
    exit('Bạn không có quyền cập nhật vật tư.');
}

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/ActivityLogger.php';
require_once __DIR__ . '/includes/vattu_thanhly_import.php';
if (is_file(__DIR__ . '/vendor/autoload.php')) {
    require_once __DIR__ . '/vendor/autoload.php';
}

if (!isset($_SESSION['vattu_thanhly_import_csrf'])) {
    $_SESSION['vattu_thanhly_import_csrf'] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION['vattu_thanhly_import_csrf'];
$preview = [];
$confirmation = null;
$error = null;
$success = $_SESSION['vattu_thanhly_import_success'] ?? null;
unset($_SESSION['vattu_thanhly_import_success']);
if (isset($_SESSION['vattu_thanhly_import_preview']['expires'])
    && $_SESSION['vattu_thanhly_import_preview']['expires'] < time()) {
    unset($_SESSION['vattu_thanhly_import_preview']);
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $action = $_POST['action'] ?? '';
    try {
        $token = $_POST['csrf'] ?? '';
        if (!is_string($token) || !hash_equals($csrf, $token)) {
            http_response_code(403);
            throw new InvalidArgumentException('Phiên làm việc không hợp lệ. Hãy tải lại trang.');
        }
        if ($action === 'cancel') {
            unset($_SESSION['vattu_thanhly_import_preview']);
            $success = 'Đã hủy phiên xem trước.';
        } elseif ($action === 'preview') {
            unset($_SESSION['vattu_thanhly_import_preview']);
            $upload = $_FILES['excel_file'] ?? null;
            if (!is_array($upload) || ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK
                || !is_string($upload['name'] ?? null) || !is_string($upload['tmp_name'] ?? null)
                || !is_int($upload['size'] ?? null) || !is_uploaded_file($upload['tmp_name'])) {
                throw new InvalidArgumentException('Vui lòng tải lên file Excel hợp lệ.');
            }
            if ($upload['size'] <= 0 || $upload['size'] > 10 * 1024 * 1024) {
                throw new InvalidArgumentException('File phải có dữ liệu và không vượt quá 10 MB.');
            }
            $extension = strtolower(pathinfo($upload['name'], PATHINFO_EXTENSION));
            if (!in_array($extension, ['xls', 'xlsx'], true)) {
                throw new InvalidArgumentException('Chỉ chấp nhận file .xls hoặc .xlsx.');
            }
            if (!class_exists(\PhpOffice\PhpSpreadsheet\IOFactory::class)) {
                throw new RuntimeException('Không tìm thấy thư viện PhpSpreadsheet.');
            }
            $type = \PhpOffice\PhpSpreadsheet\IOFactory::identify($upload['tmp_name'], ['Xlsx', 'Xls']);
            $book = \PhpOffice\PhpSpreadsheet\IOFactory::createReader($type)->load($upload['tmp_name']);
            try {
                $rows = vattuThanhLyImportReadRows($book->getActiveSheet());
            } finally {
                $book->disconnectWorksheets();
            }
            $db = getDBConnection();
            vattuThanhLyImportCheckEngines($db);
            $preview = vattuThanhLyImportPreview($db, $rows);
            $importCount = count(array_filter($preview, static fn(array $row): bool => $row['status'] === 'import'));
            if ($importCount > 0) {
                $confirmation = bin2hex(random_bytes(32));
                $_SESSION['vattu_thanhly_import_preview'] = [
                    'token' => $confirmation, 'expires' => time() + 600,
                    'rows' => $rows, 'fingerprint' => vattuThanhLyImportFingerprint($preview),
                ];
            }
        } elseif ($action === 'apply') {
            $state = $_SESSION['vattu_thanhly_import_preview'] ?? null;
            $token = $_POST['confirmation'] ?? null;
            if (!is_array($state) || !isset($state['expires'], $state['token'], $state['rows'], $state['fingerprint'])
                || $state['expires'] < time() || !is_string($token) || !hash_equals($state['token'], $token)
                || ($_POST['confirm_stock'] ?? '') !== '1') {
                throw new InvalidArgumentException('Phiên xem trước hết hạn hoặc chưa xác nhận trừ tồn. Hãy xem trước lại.');
            }
            unset($_SESSION['vattu_thanhly_import_preview']);
            $db = getDBConnection();
            vattuThanhLyImportCheckEngines($db);
            $db->beginTransaction();
            $current = vattuThanhLyImportPreview($db, $state['rows'], true);
            if (!hash_equals($state['fingerprint'], vattuThanhLyImportFingerprint($current))) {
                throw new InvalidArgumentException('Dữ liệu hệ thống đã thay đổi. Hãy tải file lên và xem trước lại.');
            }
            $imported = vattuThanhLyImportApply($db, $current, new ActivityLogger($db));
            $db->commit();
            $_SESSION['vattu_thanhly_import_success'] = "Đã import {$imported} dòng và trừ số lượng tồn tương ứng.";
            header('Location: import_thanhly_excel.php');
            exit;
        } else {
            throw new InvalidArgumentException('Thao tác không hợp lệ.');
        }
    } catch (Throwable $e) {
        if (isset($db) && $db->inTransaction()) {
            $db->rollBack();
        }
        if ($action === 'apply') {
            unset($_SESSION['vattu_thanhly_import_preview']);
        }
        error_log('Import chi tiet su dung vat tu: ' . $e->getMessage());
        $error = $e instanceof InvalidArgumentException
            ? $e->getMessage()
            : 'Không thể import; dữ liệu chưa được ghi. Chi tiết xem PHP error log: ' . $e->getMessage();
    }
}

$labels = [
    'import' => 'Sẽ import và trừ tồn',
    'invalid' => 'Thiếu ngày, mã, người nhận, số lượng không hợp lệ hoặc có công thức',
    'not_found' => 'Không tìm thấy mã vật tư',
    'duplicate_code' => 'Mã vật tư trùng trong hệ thống',
    'duplicate' => 'Nghi trùng lượt giao/nhận',
    'missing_stock' => 'Tồn hệ thống chưa có',
    'insufficient' => 'Số lượng vượt tồn còn lại',
];
$escape = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$title = 'Import chi tiết sử dụng vật tư';
require_once __DIR__ . '/views/layouts/header.php';
?>
<div class="container mx-auto px-4 py-6">
    <div class="max-w-7xl mx-auto">
        <h1 class="text-2xl font-bold mb-4">Import chi tiết sử dụng vật tư</h1>
        <div class="bg-yellow-50 border border-yellow-300 rounded p-4 mb-4 text-sm">
            <p><strong>Sao lưu cơ sở dữ liệu trước khi import.</strong> Mỗi dòng hợp lệ sẽ tạo chi tiết sử dụng và trừ tồn hệ thống.</p>
            <p>Đọc sheet đang chọn: A là dòng “Ngày dd/mm/yyyy”, B mã, C tên, E số lượng, F mục đích, H người nhận; cột người giao không được lưu.</p>
            <p>Mã không tồn tại/trùng, lượt nghi trùng và dòng vượt tồn sẽ bị bỏ qua. Lượt trùng xét cùng mã vật tư, ngày, số lượng, người nhận và mục đích.</p>
        </div>
        <?php if ($error !== null): ?><div role="alert" class="bg-red-50 text-red-800 border border-red-300 p-3 mb-4"><?= $escape($error) ?></div><?php endif; ?>
        <?php if ($success !== null): ?><div role="status" class="bg-green-50 text-green-800 border border-green-300 p-3 mb-4"><?= $escape($success) ?></div><?php endif; ?>
        <form method="post" enctype="multipart/form-data" class="bg-white shadow rounded p-4 mb-4 flex flex-wrap gap-3">
            <input type="hidden" name="csrf" value="<?= $escape($csrf) ?>">
            <input type="file" name="excel_file" accept=".xls,.xlsx" required>
            <button type="submit" name="action" value="preview" class="bg-blue-600 text-white px-4 py-2 rounded">Tải file và xem trước</button>
            <a href="vattuthanhly.php" class="bg-gray-600 text-white px-4 py-2 rounded">Vật tư thanh lý</a>
        </form>
        <?php if ($preview !== []): ?>
            <div class="bg-white shadow rounded p-4">
                <h2 class="font-bold mb-2">Xem trước: <?= count($preview) ?> dòng; <?= (int)$importCount ?> dòng sẽ import</h2>
                <div class="overflow-x-auto">
                    <table class="min-w-full text-sm">
                        <thead class="bg-gray-100"><tr>
                            <th class="border p-2">Dòng</th><th class="border p-2">Ngày</th>
                            <th class="border p-2">Mã</th><th class="border p-2">Tên vật tư</th>
                            <th class="border p-2">Số lượng</th><th class="border p-2">Mục đích</th>
                            <th class="border p-2">Người nhận</th><th class="border p-2">Tồn trước → sau</th>
                            <th class="border p-2">Kết quả</th>
                        </tr></thead>
                        <tbody>
                        <?php foreach ($preview as $row): ?>
                            <tr>
                                <td class="border p-2"><?= (int)$row['row'] ?></td>
                                <td class="border p-2"><?= $escape($row['date']) ?></td>
                                <td class="border p-2"><?= $escape($row['code']) ?></td>
                                <td class="border p-2"><?= $escape($row['name']) ?></td>
                                <td class="border p-2 text-right"><?= $escape($row['quantity']) ?></td>
                                <td class="border p-2"><?= $escape($row['purpose']) ?></td>
                                <td class="border p-2"><?= $escape($row['receiver']) ?></td>
                                <td class="border p-2 text-right"><?= $escape($row['stock_before'] ?? '—') ?> → <?= $escape($row['stock_after'] ?? '—') ?></td>
                                <td class="border p-2"><?= $escape($labels[$row['status']]) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php if ($confirmation !== null): ?>
                    <form method="post" class="mt-4 flex flex-wrap items-center gap-3" onsubmit="return confirm('Xác nhận import và trừ tồn hệ thống?');">
                        <input type="hidden" name="csrf" value="<?= $escape($csrf) ?>">
                        <input type="hidden" name="confirmation" value="<?= $escape($confirmation) ?>">
                        <label><input type="checkbox" name="confirm_stock" value="1" required> Tôi xác nhận các lượt này chưa được trừ tồn.</label>
                        <button type="submit" name="action" value="apply" class="bg-green-700 text-white px-4 py-2 rounded">Xác nhận import</button>
                    </form>
                    <form method="post" class="mt-2">
                        <input type="hidden" name="csrf" value="<?= $escape($csrf) ?>">
                        <button type="submit" name="action" value="cancel" class="bg-gray-500 text-white px-4 py-2 rounded">Hủy</button>
                    </form>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
</div>
<?php require_once __DIR__ . '/views/layouts/footer.php'; ?>
