<?php
declare(strict_types=1);

session_start();

require_once __DIR__ . '/config/constants.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/permissions.php';

requireAuth();

if (!hasPermission('kehoachbaoduong.view')) {
    http_response_code(403);
    exit('Bạn không có quyền xem danh mục họ máy.');
}

require_once __DIR__ . '/controllers/HoMayController.php';

$controller = new HoMayController();
$action = $_GET['action'] ?? 'index';

switch ($action) {
    case 'create':
    case 'edit':
    case 'delete':
        if (!hasPermission('kehoachbaoduong.edit')) {
            header('Location: ' . appUrl('homay.php') . '?error=permission_denied');
            exit;
        }
        $controller->{$action}();
        break;

    default:
        $controller->index();
        break;
}
