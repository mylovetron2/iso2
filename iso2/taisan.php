<?php
declare(strict_types=1);

session_start();

require_once __DIR__ . '/config/constants.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/tai_san.php';
require_once __DIR__ . '/controllers/TaiSanController.php';

requireAuth();

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$entities = taiSanEntities();
$slug = (string)($_GET['e'] ?? '');

if (!isset($entities[$slug])) {
    $first = array_key_first(taiSanMenuItems());
    header('Location: ' . ($first !== null ? taiSanUrl($first) : appUrl('index.php')));
    exit;
}

$entityCanView = taiSanCan($entities[$slug]['perm'] . '.view')
    || (isset($entities[$slug]['extra_view_permission']) && hasPermission($entities[$slug]['extra_view_permission']));

if (!$entityCanView) {
    http_response_code(403);
    die('Access Denied. You do not have permission to access this page.');
}

$controller = new TaiSanController($slug);
$action = (string)($_GET['action'] ?? 'index');

// Đệm output để khi lỗi (vd. chưa chạy migration tạo bảng) vẫn hiển thị được thông báo thay vì HTTP 500
ob_start();
try {
    switch ($action) {
        case 'create':
            $controller->create();
            break;

        case 'edit':
            $controller->edit();
            break;

        case 'delete':
            $controller->delete();
            break;

        case 'suggest_code':
            $controller->suggestCode();
            break;

        case 'inline_update':
            $controller->inlineUpdate();
            break;

        case 'export_excel':
            $controller->exportExcel();
            break;

        default:
            $controller->index();
            break;
    }
    ob_end_flush();
} catch (Throwable $e) {
    ob_end_clean();
    error_log('taisan.php ' . $slug . ': ' . $e->getMessage());
    http_response_code(500);
    $title = 'Lỗi';
    require_once __DIR__ . '/views/layouts/header.php';
    $missingTable = $e instanceof PDOException && str_contains($e->getMessage(), "doesn't exist");
    ?>
    <div class="max-w-3xl mx-auto bg-red-50 border border-red-300 text-red-700 rounded p-6">
        <h1 class="text-xl font-bold mb-2"><i class="fas fa-exclamation-triangle mr-2"></i>Không tải được trang</h1>
        <?php if ($missingTable): ?>
            <p>Chưa có bảng dữ liệu quản lý tài sản. Hãy chạy file <code>migrations/20261209_create_tai_san_iso.sql</code> trên database.</p>
        <?php else: ?>
            <p>Đã xảy ra lỗi, vui lòng thử lại hoặc liên hệ quản trị viên.</p>
        <?php endif; ?>
        <?php if (hasRole(ROLE_ADMIN)): ?>
            <p class="mt-2 text-sm font-mono break-all"><?php echo htmlspecialchars($e->getMessage()); ?></p>
        <?php endif; ?>
    </div>
    <?php
    require_once __DIR__ . '/views/layouts/footer.php';
}
