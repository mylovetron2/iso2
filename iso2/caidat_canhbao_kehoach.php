<?php
declare(strict_types=1);

require_once __DIR__ . '/config/constants.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/canh_bao_kehoach.php';

requireAuth();
$isAdmin = hasAdminAccount();
if (!$isAdmin && !hasPermission('kehoachbaoduong.view') && !hasPermission('kehoach_kiemdinh_doi.view')) {
    http_response_code(403);
    exit('Bạn không có quyền cài đặt nhắc lịch.');
}

$db = getDBConnection();
$error = '';
$units = [];
$settings = [];
try {
    $units = canhBaoBoPhanCaiDat($db, $isAdmin, (int)($_SESSION['user_id'] ?? 0));
    if (!$isAdmin && !$units) {
        http_response_code(403);
        exit('Tài khoản chưa được gán bộ phận. Vui lòng liên hệ quản trị viên.');
    }
    $ownUnit = $isAdmin ? null : (string)array_key_first($units);
    $settings = canhBaoTaiCaiDat($db, $ownUnit);

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $token = $_POST['csrf'] ?? '';
        $unit = canhBaoBoPhan(is_string($_POST['bo_phan'] ?? null) ? $_POST['bo_phan'] : '');
        $days = filter_var($_POST['so_ngay'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 65535]]);
        if (!is_string($token) || !isset($_SESSION['canh_bao_csrf']) || !hash_equals($_SESSION['canh_bao_csrf'], $token)) {
            http_response_code(403);
            $error = 'Phiên làm việc không hợp lệ. Vui lòng tải lại trang.';
        } elseif (!isset($units[$unit])) {
            http_response_code(403);
            $error = 'Bạn không có quyền cài đặt bộ phận này.';
        } elseif ($days === false) {
            http_response_code(400);
            $error = 'Nhập số ngày từ 0 đến 65535.';
        } else {
            $stmt = $db->prepare('INSERT INTO canh_bao_kehoach_caidat_iso (bo_phan, so_ngay)
                                  VALUES (:unit, :days) ON DUPLICATE KEY UPDATE so_ngay = VALUES(so_ngay)');
            $stmt->execute([':unit' => $unit, ':days' => $days]);
            $_SESSION['canh_bao_saved'] = true;
            header('Location: caidat_canhbao_kehoach.php');
            exit;
        }
    }
} catch (PDOException $e) {
    error_log('Lỗi cài đặt cảnh báo kế hoạch: ' . $e->getMessage());
    http_response_code(500);
    $error = 'Không thể tải hoặc lưu cài đặt. Vui lòng kiểm tra cơ sở dữ liệu và migration cảnh báo.';
}

if (!isset($_SESSION['canh_bao_csrf'])) {
    $_SESSION['canh_bao_csrf'] = bin2hex(random_bytes(32));
}
$saved = !empty($_SESSION['canh_bao_saved']);
unset($_SESSION['canh_bao_saved']);
$title = 'Cài đặt nhắc lịch bảo dưỡng/ hiệu chuẩn/ Kiểm định';
require __DIR__ . '/views/layouts/header.php';
?>
<div class="bg-white rounded-lg shadow p-6">
    <h1 class="text-xl font-bold mb-4">Cài đặt nhắc lịch bảo dưỡng/ hiệu chuẩn/ Kiểm định</h1>
    <p class="mb-4">Số ngày dùng chung cho bảo dưỡng và hiệu chuẩn/kiểm định theo bộ phận quản lý thiết bị. Bộ phận chưa cài đặt dùng 30 ngày; ĐVLTH và DVLTH dùng chung một cài đặt.</p>
    <?php if ($error !== ''): ?><p role="alert" class="text-red-700 mb-4"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></p><?php endif; ?>
    <?php if ($saved): ?><p class="text-green-700 mb-4">Đã lưu cài đặt.</p><?php endif; ?>
    <?php if ($error === ''): ?>
    <form method="post" class="flex flex-wrap gap-3 items-end">
        <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['canh_bao_csrf'], ENT_QUOTES, 'UTF-8') ?>">
        <label>Bộ phận
            <select name="bo_phan" class="border rounded p-2" required onchange="document.getElementById('so-ngay-canh-bao').value = this.options[this.selectedIndex].dataset.days || '30'">
                <?php if ($isAdmin): ?><option value="">-- Chọn bộ phận --</option><?php endif; ?>
                <?php foreach ($units as $key => $label): ?>
                <option value="<?= htmlspecialchars((string)$key, ENT_QUOTES, 'UTF-8') ?>" data-days="<?= canhBaoSoNgay($settings, (string)$key) ?>"><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?> (<?= canhBaoSoNgay($settings, (string)$key) ?> ngày)</option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>Số ngày nhắc trước <input id="so-ngay-canh-bao" name="so_ngay" type="number" min="0" max="65535" value="<?= $isAdmin ? 30 : canhBaoSoNgay($settings, $ownUnit) ?>" required class="border rounded p-2"></label>
        <button type="submit" class="bg-blue-600 text-white rounded px-4 py-2">Lưu</button>
    </form>
    <?php endif; ?>
    <p class="mt-4"><a class="text-blue-700 underline" href="canhbao_kehoach.php">Quay lại Nhắc lịch bảo dưỡng/ hiệu chuẩn/ Kiểm định</a></p>
</div>
<?php require __DIR__ . '/views/layouts/footer.php'; ?>
