<?php
declare(strict_types=1);

/**
 * CLI: php sync_bddk_th_2027.php [--apply MA_XAC_NHAN]
 * Web: admin xem trước rồi xác nhận ghi. Sao lưu CSDL trước khi ghi.
 */
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/bddk_th_2027_sync.php';

if (PHP_SAPI === 'cli') {
    $args = array_slice($argv, 1);
    if ($args !== [] && (count($args) !== 2 || $args[0] !== '--apply' || !preg_match('/\A[a-f0-9]{64}\z/D', $args[1]))) {
        fwrite(STDERR, "Cách dùng: php sync_bddk_th_2027.php [--apply MA_XAC_NHAN]\n");
        exit(2);
    }

    try {
        $confirmation = $args[1] ?? null;
        $result = bddkTh2027Sync(getDBConnection(), $confirmation);
        echo $confirmation === null ? "XEM TRƯỚC: không ghi dữ liệu\n" : "ĐÃ GHI DỮ LIỆU\n";
        echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR), "\n";
        if ($confirmation === null) {
            echo "Sau khi kiểm tra kết quả và sao lưu, chạy: php sync_bddk_th_2027.php --apply ", $result['token'], "\n";
        }
    } catch (Throwable $e) {
        error_log('Đồng bộ BDDK TH 2027: ' . $e->getMessage());
        fwrite(STDERR, 'Lỗi: ' . $e->getMessage() . "\n");
        exit(1);
    }
    exit;
}

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/config/constants.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/permissions.php';
requireAuth();
if (!hasAdminAccount()) {
    http_response_code(403);
    exit('Chỉ admin mới được đồng bộ kế hoạch BDDK.');
}

if (!isset($_SESSION['bddk_th_sync_csrf'])) {
    $_SESSION['bddk_th_sync_csrf'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['bddk_th_sync_csrf'];
$result = null;
$error = null;
$applied = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf_token'] ?? null;
    $mode = $_POST['mode'] ?? null;
    if (!is_string($csrf) || !hash_equals($csrfToken, $csrf)) {
        http_response_code(400);
        $error = 'Phiên không hợp lệ. Hãy tải lại trang và thử lại.';
    } elseif (!is_string($mode) || !in_array($mode, ['preview', 'apply'], true)) {
        http_response_code(400);
        $error = 'Thao tác không hợp lệ.';
    } else {
        try {
            if ($mode === 'preview') {
                unset($_SESSION['bddk_th_sync_preview']);
                $result = bddkTh2027Sync(getDBConnection());
                $_SESSION['bddk_th_sync_preview'] = $result['token'];
            } else {
                $previewToken = $_SESSION['bddk_th_sync_preview'] ?? null;
                $submittedToken = $_POST['preview_token'] ?? null;
                if (!is_string($previewToken) || !is_string($submittedToken) || !hash_equals($previewToken, $submittedToken)) {
                    throw new RuntimeException('Không tìm thấy bản xem trước tương ứng. Hãy xem trước lại.');
                }
                unset($_SESSION['bddk_th_sync_preview']);
                $result = bddkTh2027Sync(getDBConnection(), $previewToken);
                $applied = true;
            }
        } catch (Throwable $e) {
            error_log('Đồng bộ BDDK TH 2027: ' . $e->getMessage());
            $error = $e instanceof PDOException
                ? 'Không thể xử lý CSDL. Không có thay đổi nào được lưu; hãy kiểm tra nhật ký lỗi.'
                : $e->getMessage();
        }
    }
}

$escape = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$actionLabels = [
    'update' => 'Cập nhật quý',
    'plan_new' => 'Tạo kế hoạch',
    'device_new' => 'Tạo thiết bị và kế hoạch',
    'skip' => 'Bỏ qua',
];
$title = 'Đồng bộ BDDK TH 2027';
require_once __DIR__ . '/views/layouts/header.php';
?>

<div class="w-full px-4 py-6">
    <div class="flex flex-wrap justify-between items-center gap-3 mb-6">
        <h1 class="text-2xl font-bold"><i class="fas fa-sync-alt mr-2 text-blue-600"></i>Đồng bộ BDDK TH 2027 từ bảng tạm</h1>
        <div class="flex flex-wrap gap-2">
            <a href="import_temp_bddk.php" class="bg-green-600 hover:bg-green-700 text-white px-4 py-2 rounded text-sm">Bảng tạm</a>
            <a href="kehoachbaoduong2027.php" class="bg-gray-600 hover:bg-gray-700 text-white px-4 py-2 rounded text-sm">Kế hoạch 2027</a>
        </div>
    </div>

    <div class="bg-yellow-50 border-l-4 border-yellow-500 p-4 mb-5 text-sm text-yellow-900">
        <p>Ghép S/N với dòng kế hoạch đang hiển thị STT trong danh sách 2027 (TH, CNC, DVLTH). S/N không có trong danh sách mới tra bảng thiết bị; thiết bị mới được tạo thuộc TH.</p>
        <p class="mt-1"><strong>Cập nhật thay cả bốn quý</strong>, kể cả xóa quý cũ khi ô trong bảng tạm trống. S/N trùng được ghép như danh sách (ưu tiên trùng tên, rồi theo thứ tự STT). Dòng không xác định hoặc đã có thực hiện/hồ sơ sẽ bị bỏ qua.</p>
        <p class="mt-1">Năm SX, đơn vị và ghi chú trong bảng dưới là dữ liệu nguồn; chúng chỉ được dùng khi tạo mới, không cập nhật vào kế hoạch hoặc thiết bị đã có.</p>
        <p class="mt-1">Hãy sao lưu CSDL và kiểm tra toàn bộ kết quả xem trước trước khi xác nhận ghi.</p>
    </div>

    <?php if ($error !== null): ?>
        <div role="alert" class="bg-red-50 border border-red-300 text-red-800 px-4 py-3 rounded mb-5"><?= $escape($error) ?></div>
    <?php endif; ?>
    <?php if ($applied): ?>
        <div role="status" class="bg-green-50 border border-green-300 text-green-800 px-4 py-3 rounded mb-5">Đã ghi các thay đổi. Các dòng bỏ qua không bị thay đổi.</div>
    <?php endif; ?>

    <div class="bg-white rounded-lg shadow p-5 mb-5">
        <form method="post">
            <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
            <button type="submit" name="mode" value="preview" class="bg-blue-600 hover:bg-blue-700 text-white px-5 py-2 rounded">
                <i class="fas fa-eye mr-1"></i>Xem trước đồng bộ
            </button>
        </form>
    </div>

    <?php if ($result !== null): ?>
        <div class="bg-white rounded-lg shadow p-5">
            <h2 class="text-lg font-semibold mb-2"><?= $applied ? 'Kết quả đồng bộ' : 'Xem trước — chưa ghi dữ liệu' ?></h2>
            <p class="text-sm text-gray-700 mb-4">
                Cập nhật: <strong><?= (int)$result['summary']['update'] ?></strong> |
                Tạo kế hoạch: <strong><?= (int)$result['summary']['plan_new'] ?></strong> |
                Tạo thiết bị và kế hoạch: <strong><?= (int)$result['summary']['device_new'] ?></strong> |
                Bỏ qua: <strong><?= (int)$result['summary']['skip'] ?></strong>
            </p>
            <div class="overflow-auto border rounded mb-5" style="max-height: 600px;">
                <table class="min-w-full text-xs">
                    <thead class="bg-gray-100 sticky top-0">
                        <tr>
                            <?php foreach (['STT', 'Tên thiết bị', 'S/N', 'Tên đang ghép', 'ID thiết bị', 'ID kế hoạch', 'Năm SX', 'Chính', 'Phụ trợ', 'Quý cũ Q1–Q4', 'Quý mới Q1–Q4', 'Ghi chú', 'Kết quả', 'Lý do / lưu ý'] as $heading): ?>
                                <th class="border px-2 py-2 whitespace-nowrap"><?= $escape($heading) ?></th>
                            <?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($result['rows'] as $row): ?>
                            <tr class="<?= $row['action'] === 'skip' ? 'bg-yellow-50' : '' ?>">
                                <td class="border px-2 py-1"><?= $escape($row['stt']) ?></td>
                                <td class="border px-2 py-1"><?= $escape($row['ten_thietbi']) ?></td>
                                <td class="border px-2 py-1"><?= $escape($row['so_serial']) ?></td>
                                <td class="border px-2 py-1"><?= $escape($row['ten_ghep']) ?></td>
                                <td class="border px-2 py-1"><?= $escape($row['device_id']) ?></td>
                                <td class="border px-2 py-1"><?= $escape($row['plan_id']) ?></td>
                                <td class="border px-2 py-1"><?= $escape($row['nam_sx']) ?></td>
                                <td class="border px-2 py-1"><?= $escape($row['donvi_lam_chinh']) ?></td>
                                <td class="border px-2 py-1"><?= $escape($row['donvi_lam_phu']) ?></td>
                                <td class="border px-2 py-1 whitespace-nowrap"><?= $escape(implode(' | ', array_map(static fn($v) => $v === '' ? '—' : $v, $row['old_quarters']))) ?></td>
                                <td class="border px-2 py-1 whitespace-nowrap"><?= $escape(implode(' | ', array_map(static fn($v) => $v === '' ? '—' : $v, $row['new_quarters']))) ?></td>
                                <td class="border px-2 py-1"><?= $escape($row['ghi_chu']) ?></td>
                                <td class="border px-2 py-1"><?= $escape($actionLabels[$row['action']]) ?></td>
                                <td class="border px-2 py-1"><?= $escape($row['reason'] !== '' ? $row['reason'] : $row['note']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php if (!$applied && ($result['summary']['update'] + $result['summary']['plan_new'] + $result['summary']['device_new']) > 0): ?>
                <form method="post" onsubmit="return confirm('Đã sao lưu và kiểm tra toàn bộ kết quả? Các quý cũ sẽ bị thay theo bảng tạm.')">
                    <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
                    <input type="hidden" name="preview_token" value="<?= $escape($result['token']) ?>">
                    <button type="submit" name="mode" value="apply" class="bg-red-600 hover:bg-red-700 text-white px-5 py-2 rounded">
                        <i class="fas fa-check mr-1"></i>Xác nhận ghi vào CSDL
                    </button>
                </form>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/views/layouts/footer.php'; ?>
