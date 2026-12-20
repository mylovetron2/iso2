<?php
declare(strict_types=1);

require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/config/constants.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/kehoach_nam.php';
require_once __DIR__ . '/includes/canh_bao_kehoach.php';

requireAuth();
$canViewMaintenance = hasPermission('kehoachbaoduong.view');
$canViewInspection = hasPermission('kehoach_kiemdinh_doi.view');
if (!$canViewMaintenance && !$canViewInspection) {
    http_response_code(403);
    exit('Bạn không có quyền xem nhắc lịch bảo dưỡng/ hiệu chuẩn/ Kiểm định.');
}

try {
    $canhBaoBoLoc = canhBaoDocBoLoc($_GET);
} catch (InvalidArgumentException $e) {
    http_response_code(400);
    exit(htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8'));
}
$canhBaoHomNay = new DateTimeImmutable('today');
$db = getDBConnection();
try {
    if ($canViewMaintenance) {
        require_once __DIR__ . '/controllers/KeHoachBaoDuongDinhKyController.php';
        $controller = new KeHoachBaoDuongDinhKyController();
        $maintenanceScope = $controller->getCanhBaoPhamVi();
    }
    if ($canViewInspection) {
        $inspectionScope = null;
        if (!hasAdminAccount()) {
            $stmt = $db->prepare('SELECT madv FROM users WHERE stt = :stt LIMIT 1');
            $stmt->execute([':stt' => $_SESSION['user_id'] ?? 0]);
            $inspectionScope = kehoachTeamScope((string)($stmt->fetchColumn() ?: ''));
        }
    }
} catch (PDOException $e) {
    error_log('Không xác định được bộ phận cảnh báo kế hoạch: ' . $e->getMessage());
    http_response_code(500);
    exit('Không xác định được phạm vi cảnh báo. Vui lòng liên hệ quản trị viên.');
}

$title = 'Nhắc lịch bảo dưỡng/ hiệu chuẩn/ Kiểm định';
require __DIR__ . '/views/layouts/header.php';
?>
<div class="w-full px-4 py-6">
    <div class="flex flex-wrap justify-between items-center gap-3 mb-6">
        <h1 class="text-2xl font-bold"><i class="fas fa-bell mr-2 text-yellow-600"></i>Nhắc lịch bảo dưỡng/ hiệu chuẩn/ Kiểm định</h1>
        <a class="text-blue-700 underline" href="caidat_canhbao_kehoach.php">Cài đặt số ngày theo bộ phận</a>
    </div>
    <form method="get" class="bg-white rounded-lg shadow p-4 mb-6 flex flex-wrap items-end gap-4">
        <label class="flex flex-col gap-1">
            <span>Năm kế hoạch (để trống xem tất cả)</span>
            <input class="border rounded px-3 py-2" type="number" name="nam" min="1" max="9999" value="<?= $canhBaoBoLoc['nam'] === null ? '' : $canhBaoBoLoc['nam'] ?>">
        </label>
        <label class="flex flex-col gap-1">
            <span>Trạng thái</span>
            <select class="border rounded px-3 py-2" name="trangthai">
                <option value="" <?= $canhBaoBoLoc['trangthai'] === '' ? 'selected' : '' ?>>Tất cả</option>
                <option value="qua_han" <?= $canhBaoBoLoc['trangthai'] === 'qua_han' ? 'selected' : '' ?>>Quá hạn</option>
                <option value="sap_den" <?= $canhBaoBoLoc['trangthai'] === 'sap_den' ? 'selected' : '' ?>>Sắp đến (gồm hôm nay)</option>
            </select>
        </label>
        <button type="submit" class="bg-blue-600 text-white rounded px-4 py-2">Lọc</button>
    </form>
    <?php if (($canViewMaintenance && $maintenanceScope === []) || ($canViewInspection && $inspectionScope === [])): ?>
    <p role="alert" class="bg-yellow-50 border border-yellow-300 rounded p-4 mb-6">Tài khoản chưa được gán bộ phận. Vui lòng liên hệ quản trị viên.</p>
    <?php endif; ?>
    <?php if ($canViewMaintenance): ?>
        <?php $canhBaoLoai = 'baoduong'; $canhBaoPhamVi = $maintenanceScope; require __DIR__ . '/views/layouts/canh_bao_kehoach.php'; ?>
    <?php endif; ?>
    <?php if ($canViewInspection): ?>
        <?php $canhBaoLoai = 'kiemdinh'; $canhBaoPhamVi = $inspectionScope; require __DIR__ . '/views/layouts/canh_bao_kehoach.php'; ?>
    <?php endif; ?>
</div>
<?php require __DIR__ . '/views/layouts/footer.php'; ?>
