<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/permissions.php';
requireAuth();

if (!hasPermission('vattu.view')) {
    http_response_code(403);
    exit('Bạn không có quyền xem vật tư.');
}

require_once __DIR__ . '/config/database.php';
$compareHelperPath = __DIR__ . '/includes/vattu_temp_compare.php';
$helperError = null;
if (is_file($compareHelperPath)) {
    require_once $compareHelperPath;
} else {
    $helperError = 'Thiếu file includes/vattu_temp_compare.php. Hãy upload file này lên máy chủ.';
}

$error = $helperError;
$results = [];
$counts = [];
$dbCount = 0;
$tempCount = 0;
$managers = [];
$batchSnapshots = [];
$batchId = '';
$search = trim((string)($_GET['q'] ?? ''));
$statusFilter = (string)($_GET['status'] ?? 'all');
$managerFilter = isset($_GET['manager']) && is_string($_GET['manager']) ? $_GET['manager'] : '';
$canEdit = hasPermission('vattu.edit');
if ($canEdit && !isset($_SESSION['vattu_temp_compare_csrf'])) {
    $_SESSION['vattu_temp_compare_csrf'] = bin2hex(random_bytes(32));
}
$success = $_SESSION['vattu_temp_compare_success'] ?? null;
unset($_SESSION['vattu_temp_compare_success']);
$validStatuses = [
    'all', 'equal', 'different', 'not_found', 'ambiguous',
    'missing_stock', 'missing_db_stock', 'missing_code',
];
if (!in_array($statusFilter, $validStatuses, true)) {
    $statusFilter = 'all';
}

$statusLabels = [
    'equal' => 'Khớp',
    'different' => 'Lệch số lượng',
    'not_found' => 'Không có trong vattuthanhly',
    'ambiguous' => 'Trùng mã trong vattuthanhly',
    'missing_stock' => 'Thiếu số lượng Excel',
    'missing_db_stock' => 'Thiếu số lượng tồn hệ thống',
    'missing_code' => 'Thiếu mã vật tư',
];

if ($error === null) {
    try {
        $db = getDBConnection();
        vattuTempCompareEnsureTables($db);

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!$canEdit) {
                http_response_code(403);
                throw new RuntimeException('Bạn không có quyền cập nhật vật tư.');
            }
            $token = $_POST['csrf_token'] ?? '';
            if (!is_string($token) || !hash_equals($_SESSION['vattu_temp_compare_csrf'], $token)) {
                http_response_code(400);
                throw new RuntimeException('Yêu cầu không hợp lệ. Hãy tải lại trang và thử lại.');
            }
            $updateAll = ($_POST['action'] ?? '') === 'update_all';
            if ($updateAll) {
                $requestedBatch = $_POST['batch_id'] ?? '';
                $batch = $_SESSION['vattu_temp_compare_batch'] ?? null;
                if (!is_string($requestedBatch) || !is_array($batch)
                    || !isset($batch['id'], $batch['snapshots'])
                    || !is_string($batch['id']) || !hash_equals($batch['id'], $requestedBatch)
                    || !is_array($batch['snapshots']) || $batch['snapshots'] === []) {
                    throw new RuntimeException('Danh sách xác nhận đã hết hạn. Hãy tải lại trang trước khi cập nhật.');
                }
            } else {
                $payload = $_POST['snapshot'] ?? '';
                $signature = $_POST['signature'] ?? '';
                if (!is_string($payload) || !is_string($signature)
                    || !hash_equals(hash_hmac('sha256', $payload, $_SESSION['vattu_temp_compare_csrf']), $signature)) {
                    http_response_code(400);
                    throw new RuntimeException('Yêu cầu không hợp lệ. Hãy tải lại trang và thử lại.');
                }
                $snapshot = json_decode($payload, true, 512, JSON_THROW_ON_ERROR);
                if (!is_array($snapshot)) {
                    throw new RuntimeException('Thông tin cập nhật không hợp lệ.');
                }
            }
            require_once __DIR__ . '/includes/ActivityLogger.php';
            if ($updateAll) {
                vattuTempCompareEnsureTransactionalTables($db);
            }
            $db->beginTransaction();
            try {
                $updatedRows = $updateAll
                    ? vattuTempCompareApplyAllStock($db, $batch['snapshots'])
                    : [vattuTempCompareApplyStock($db, $snapshot)];
                $logger = new ActivityLogger($db);
                foreach ($updatedRows as $updated) {
                    if (!$logger->log(
                        'vattu_thanh_ly_iso',
                        'UPDATE',
                        $updated['db_id'],
                        ['mavattu' => $updated['db_code'], 'soluong_conlai' => $updated['db_qty']],
                        ['mavattu' => $updated['db_code'], 'soluong_conlai' => $updated['temp_qty'], 'vattu_temp_id' => $updated['temp_id']]
                    )) {
                        throw new RuntimeException('Không ghi được lịch sử cập nhật; số lượng chưa được thay đổi.');
                    }
                }
                $db->commit();
            } catch (Throwable $e) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
                throw $e;
            }
            unset($_SESSION['vattu_temp_compare_batch']);
            $_SESSION['vattu_temp_compare_success'] = $updateAll
                ? 'Đã cập nhật số lượng hệ thống theo số lượng Excel cho ' . count($updatedRows) . ' vật tư.'
                : 'Đã cập nhật số lượng hệ thống theo số lượng Excel cho mã ' . $updated['db_code'] . '.';
            $query = http_build_query(['status' => $statusFilter, 'manager' => $managerFilter, 'q' => $search]);
            header('Location: so_sanh_vattu_ton.php?' . $query);
            exit;
        }

        $tempRows = $db->query(
            'SELECT id, stt_excel, ma_loai, ten_loai, mavattu, tenvattu, soluong, nguoi_quan_ly_sd
             FROM vattu_temp_iso
             ORDER BY id'
        )->fetchAll(PDO::FETCH_ASSOC);
        foreach ($tempRows as $tempRow) {
            $manager = trim((string)($tempRow['nguoi_quan_ly_sd'] ?? ''));
            if ($manager !== '') {
                $key = mb_strtolower($manager, 'UTF-8');
                if (!isset($managers[$key])) {
                    $managers[$key] = $manager;
                }
            }
        }
        asort($managers, SORT_NATURAL | SORT_FLAG_CASE);
        $existingRows = $db->query(
            'SELECT stt, mavattu, ten_tiengviet, soluong_conlai
             FROM vattu_thanh_ly_iso
             WHERE mavattu IS NOT NULL AND TRIM(mavattu) <> \'\''
        )->fetchAll(PDO::FETCH_ASSOC);

        $results = vattuTempCompareRows($tempRows, $existingRows);
        $tempCount = count($results);
        $dbCount = count($existingRows);
        foreach ($results as $result) {
            $counts[$result['status']] = ($counts[$result['status']] ?? 0) + 1;
        }
        if ($canEdit && !isset($_GET['export'])) {
            $batchSnapshots = vattuTempCompareEligibleSnapshots($results);
            $batchId = bin2hex(random_bytes(16));
            $_SESSION['vattu_temp_compare_batch'] = ['id' => $batchId, 'snapshots' => $batchSnapshots];
        }

        $results = array_values(array_filter(
            $results,
            static function (array $result) use ($statusFilter, $search, $managerFilter): bool {
                if ($statusFilter !== 'all' && $result['status'] !== $statusFilter) {
                    return false;
                }
                if (!vattuTempCompareManagerMatches($result['temp']['nguoi_quan_ly_sd'] ?? null, $managerFilter)) {
                    return false;
                }
                if ($search === '') {
                    return true;
                }

                $temp = $result['temp'];
                $haystack = implode(' ', [
                    (string)($temp['mavattu'] ?? ''),
                    (string)($temp['tenvattu'] ?? ''),
                    (string)($temp['ma_loai'] ?? ''),
                    (string)($temp['ten_loai'] ?? ''),
                ]);
                return mb_stripos($haystack, $search, 0, 'UTF-8') !== false;
            }
        ));
    } catch (Throwable $e) {
        error_log('Lỗi so sánh/cập nhật tồn vật tư: ' . $e->getMessage());
        $error = $e->getMessage();
    }
}

if (isset($_GET['export']) && $_GET['export'] === 'excel' && $error === null) {
    try {
        $autoloadPath = __DIR__ . '/vendor/autoload.php';
        if (!is_file($autoloadPath)) {
            throw new RuntimeException('Không tìm thấy PhpSpreadsheet. Hãy cài dependencies của dự án.');
        }
        require_once $autoloadPath;
        if (!class_exists(\PhpOffice\PhpSpreadsheet\Spreadsheet::class)) {
            throw new RuntimeException('Không tìm thấy PhpSpreadsheet. Hãy cài dependencies của dự án.');
        }
        $book = vattuTempCompareSpreadsheet($results, $statusLabels);
        $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book);
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="so_sanh_ton_vat_tu_' . date('Ymd_His') . '.xlsx"');
        header('Cache-Control: no-store');
        $writer->save('php://output');
        $book->disconnectWorksheets();
        exit;
    } catch (Throwable $e) {
        error_log('Lỗi xuất Excel so sánh tồn vật tư: ' . $e->getMessage());
        if (headers_sent()) {
            throw $e;
        }
        http_response_code(500);
        $error = 'Không thể xuất Excel: ' . $e->getMessage();
    }
}

$escape = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
$formatNumber = static function ($value): string {
    return $value === null ? '—' : number_format((float)$value, 2, '.', ',');
};
$statusClass = [
    'equal' => 'bg-green-100 text-green-800',
    'different' => 'bg-red-100 text-red-800',
    'not_found' => 'bg-yellow-100 text-yellow-800',
    'ambiguous' => 'bg-purple-100 text-purple-800',
    'missing_stock' => 'bg-orange-100 text-orange-800',
    'missing_db_stock' => 'bg-orange-100 text-orange-800',
    'missing_code' => 'bg-gray-200 text-gray-800',
];

$title = 'So sánh tồn vật tư';
require_once __DIR__ . '/views/layouts/header.php';
?>

<div class="container mx-auto px-4 py-6">
    <div class="max-w-7xl mx-auto">
        <div class="flex flex-wrap justify-between items-center gap-3 mb-6">
            <h1 class="text-2xl font-bold">
                <i class="fas fa-scale-balanced mr-2 text-blue-600"></i>So sánh số lượng tồn vật tư
            </h1>
            <div class="flex gap-2">
                <a href="import_vattu_temp.php" class="bg-green-600 hover:bg-green-700 text-white px-4 py-2 rounded">
                    <i class="fas fa-file-import mr-1"></i>Import lại
                </a>
                <a href="vattuthanhly.php" class="bg-gray-600 hover:bg-gray-700 text-white px-4 py-2 rounded">
                    <i class="fas fa-arrow-left mr-1"></i>Vật tư thanh lý
                </a>
            </div>
        </div>

        <?php if ($error !== null): ?>
            <div class="bg-red-50 border border-red-300 text-red-800 px-4 py-3 rounded mb-5">
                <?= $escape($error) ?>
            </div>
        <?php endif; ?>
        <?php if ($success !== null): ?>
            <div class="bg-green-50 border border-green-300 text-green-800 px-4 py-3 rounded mb-5">
                <?= $escape($success) ?>
            </div>
        <?php endif; ?>
        <?php if ($helperError === null && isset($tempRows)): ?>
            <div class="bg-blue-50 border-l-4 border-blue-500 p-4 mb-5 text-sm text-blue-900">
                So sánh <code>vattu_temp_iso.soluong</code> với
                <code>vattu_thanh_ly_iso.soluong_conlai</code> theo mã vật tư.
                Mã được so sau khi bỏ khoảng trắng đầu/cuối và không phân biệt hoa thường.
                Người có quyền sửa có thể cập nhật số lượng hệ thống theo số lượng Excel.
            </div>

            <div class="grid grid-cols-2 md:grid-cols-4 gap-3 mb-5">
                <div class="bg-white shadow rounded p-4">
                    <div class="text-sm text-gray-500">Dòng bảng tạm</div>
                    <div class="text-2xl font-bold"><?= (int)$tempCount ?></div>
                </div>
                <div class="bg-white shadow rounded p-4">
                    <div class="text-sm text-gray-500">Dòng trong vattuthanhly</div>
                    <div class="text-2xl font-bold"><?= (int)$dbCount ?></div>
                </div>
                <div class="bg-green-50 shadow rounded p-4">
                    <div class="text-sm text-green-700">Khớp tồn</div>
                    <div class="text-2xl font-bold text-green-800"><?= (int)($counts['equal'] ?? 0) ?></div>
                </div>
                <div class="bg-red-50 shadow rounded p-4">
                    <div class="text-sm text-red-700">Lệch tồn</div>
                    <div class="text-2xl font-bold text-red-800"><?= (int)($counts['different'] ?? 0) ?></div>
                </div>
            </div>

            <?php if ($canEdit): ?>
                <div class="bg-yellow-50 border border-yellow-300 rounded p-4 mb-5 text-sm">
                    <p class="mb-2">
                        Cập nhật tất cả <?= count($batchSnapshots) ?> dòng lệch đủ điều kiện trong toàn bộ bảng tạm,
                        <strong>không phụ thuộc bộ lọc</strong>. Mã trùng và dòng không đối chiếu được sẽ không được cập nhật.
                    </p>
                    <form method="post" onsubmit="return confirm('Cập nhật TẤT CẢ <?= count($batchSnapshots) ?> dòng lệch đủ điều kiện trong toàn bộ bảng tạm, kể cả dòng không hiện theo bộ lọc?');">
                        <input type="hidden" name="csrf_token" value="<?= $escape($_SESSION['vattu_temp_compare_csrf']) ?>">
                        <input type="hidden" name="action" value="update_all">
                        <input type="hidden" name="batch_id" value="<?= $escape($batchId) ?>">
                        <button type="submit" class="bg-orange-600 hover:bg-orange-700 disabled:opacity-50 text-white px-4 py-2 rounded"
                                <?= $batchSnapshots === [] ? 'disabled' : '' ?>>
                            Cập nhật tất cả dòng lệch (<?= count($batchSnapshots) ?>)
                        </button>
                    </form>
                </div>
            <?php endif; ?>

            <div class="bg-white shadow rounded p-4 mb-5">
                <form method="get" class="flex flex-wrap items-end gap-3">
                    <div>
                        <label for="status" class="block text-sm font-medium mb-1">Trạng thái</label>
                        <select id="status" name="status" class="border rounded px-3 py-2">
                            <option value="all" <?= $statusFilter === 'all' ? 'selected' : '' ?>>Tất cả</option>
                            <?php foreach ($statusLabels as $key => $label): ?>
                                <option value="<?= $escape($key) ?>" <?= $statusFilter === $key ? 'selected' : '' ?>>
                                    <?= $escape($label) ?> (<?= (int)($counts[$key] ?? 0) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label for="manager" class="block text-sm font-medium mb-1">Người quản lý/SD (Excel)</label>
                        <select id="manager" name="manager" class="border rounded px-3 py-2">
                            <option value="">Tất cả</option>
                            <option value="exclude_ck" <?= $managerFilter === 'exclude_ck' ? 'selected' : '' ?>>Loại trừ CK</option>
                            <?php foreach ($managers as $manager): ?>
                                <?php $managerValue = 'name:' . $manager; ?>
                                <option value="<?= $escape($managerValue) ?>" <?= $managerFilter === $managerValue ? 'selected' : '' ?>>
                                    <?= $escape($manager) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="flex-1 min-w-56">
                        <label for="q" class="block text-sm font-medium mb-1">Tìm mã, tên vật tư hoặc loại</label>
                        <input id="q" name="q" value="<?= $escape($search) ?>" class="w-full border rounded px-3 py-2">
                    </div>
                    <button class="bg-blue-600 hover:bg-blue-700 text-white px-5 py-2 rounded" type="submit">
                        Lọc
                    </button>
                    <button class="bg-green-600 hover:bg-green-700 text-white px-5 py-2 rounded" type="submit" name="export" value="excel">
                        <i class="fas fa-file-excel mr-1"></i>Xuất Excel
                    </button>
                </form>
            </div>

            <div class="bg-white shadow rounded overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="min-w-full text-sm">
                        <thead class="bg-gray-100">
                            <tr>
                                <th class="border px-2 py-2">Loại</th>
                                <th class="border px-2 py-2">Mã vật tư</th>
                                <th class="border px-2 py-2">Tên vật tư (Excel)</th>
                                <th class="border px-2 py-2">Người quản lý/SD (Excel)</th>
                                <th class="border px-2 py-2 text-right">Số lượng Excel</th>
                                <th class="border px-2 py-2 text-right">Tồn hệ thống</th>
                                <th class="border px-2 py-2 text-right">Chênh lệch<br>(Excel - hệ thống)</th>
                                <th class="border px-2 py-2">Kết quả</th>
                                <th class="border px-2 py-2">Ghi chú mã</th>
                                <?php if ($canEdit): ?><th class="border px-2 py-2">Thao tác</th><?php endif; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($results === []): ?>
                                <tr><td class="border px-3 py-4 text-center text-gray-500" colspan="<?= $canEdit ? 10 : 9 ?>">Không có dữ liệu phù hợp.</td></tr>
                            <?php endif; ?>
                            <?php foreach ($results as $result): ?>
                                <?php
                                $temp = $result['temp'];
                                $status = $result['status'];
                                $note = vattuTempCompareNote($result);
                                ?>
                                <tr class="<?= $status === 'different' ? 'bg-red-50' : '' ?>">
                                    <td class="border px-2 py-1">
                                        <?= $escape($temp['ma_loai'] ?? '') ?>
                                        <?php if (!empty($temp['ten_loai'])): ?>
                                            <div class="text-xs text-gray-500"><?= $escape($temp['ten_loai']) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="border px-2 py-1 font-mono"><?= $escape($temp['mavattu'] ?? '') ?></td>
                                    <td class="border px-2 py-1"><?= $escape($temp['tenvattu'] ?? '') ?></td>
                                    <td class="border px-2 py-1"><?= $escape($temp['nguoi_quan_ly_sd'] ?? '') ?></td>
                                    <td class="border px-2 py-1 text-right"><?= $formatNumber($temp['soluong']) ?></td>
                                    <td class="border px-2 py-1 text-right"><?= $formatNumber($result['db_qty']) ?></td>
                                    <td class="border px-2 py-1 text-right"><?= $formatNumber($result['difference']) ?></td>
                                    <td class="border px-2 py-1">
                                        <span class="inline-block px-2 py-1 rounded text-xs font-semibold <?= $statusClass[$status] ?>">
                                            <?= $escape($statusLabels[$status]) ?>
                                        </span>
                                    </td>
                                    <td class="border px-2 py-1 text-xs whitespace-pre-line">
                                        <?= $escape($note) ?>
                                    </td>
                                    <?php if ($canEdit): ?>
                                        <td class="border px-2 py-1 text-center">
                                            <?php if ($status === 'different' && !$result['temp_duplicate']): ?>
                                                <?php
                                                $snapshotJson = json_encode(vattuTempCompareSnapshot($result), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
                                                $snapshotSignature = hash_hmac('sha256', $snapshotJson, $_SESSION['vattu_temp_compare_csrf']);
                                                ?>
                                                <form method="post" onsubmit="return confirm('Cập nhật tồn hệ thống bằng số lượng Excel của dòng này?');">
                                                    <input type="hidden" name="csrf_token" value="<?= $escape($_SESSION['vattu_temp_compare_csrf']) ?>">
                                                    <input type="hidden" name="snapshot" value="<?= $escape($snapshotJson) ?>">
                                                    <input type="hidden" name="signature" value="<?= $escape($snapshotSignature) ?>">
                                                    <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white rounded px-2 py-1 text-xs">
                                                        Cập nhật
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                        </td>
                                    <?php endif; ?>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <div class="border-t px-3 py-2 text-xs text-gray-500">
                    Hiển thị <?= count($results) ?> dòng theo bộ lọc.
                    Chênh lệch dương nghĩa là số lượng Excel cao hơn tồn trong hệ thống.
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php require_once __DIR__ . '/views/layouts/footer.php'; ?>
