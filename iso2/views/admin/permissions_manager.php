<?php
require_once __DIR__ . '/../../config/constants.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/permissions.php';

requireAuth();
requireRole(ROLE_ADMIN);


$roleModel = new BaseModel('roles');
$roles = $roleModel->all();

// Danh sách quyền hệ thống (có thể mở rộng)
$allPermissions = [
    'project.view' => 'Xem project',
    'project.create' => 'Tạo project',
    'project.edit' => 'Sửa project',
    'project.delete' => 'Xóa project',
    'project.manage' => 'Quản lý toàn bộ project',
    
    'tiendocongviec.view' => 'Xem tiến độ công việc',
    'tiendocongviec.create' => 'Tạo tiến độ công việc',
    'tiendocongviec.edit' => 'Sửa tiến độ công việc',
    'tiendocongviec.delete' => 'Xóa tiến độ công việc',
    'tiendocongviec.pause' => 'Tạm dừng công việc',
    
    'thietbi.view' => 'Xem thiết bị',
    'thietbi.create' => 'Tạo thiết bị',
    'thietbi.edit' => 'Sửa thiết bị',
    'thietbi.delete' => 'Xóa thiết bị',
    
    'vattu.view' => 'Xem vật tư thanh lý',
    'vattu.create' => 'Tạo vật tư thanh lý',
    'vattu.edit' => 'Sửa vật tư thanh lý',
    'vattu.delete' => 'Xóa vật tư thanh lý',
    
    'phanloai_vattu.view' => 'Xem phân loại vật tư thanh lý',
    'phanloai_vattu.create' => 'Tạo phân loại vật tư thanh lý',
    'phanloai_vattu.edit' => 'Sửa phân loại vật tư thanh lý',
    'phanloai_vattu.delete' => 'Xóa phân loại vật tư thanh lý',
    
    'phieukiemsoatvattu.view' => 'Xem phiếu kiểm soát vật tư',
    'phieukiemsoatvattu.create' => 'Tạo phiếu kiểm soát vật tư',
    'phieukiemsoatvattu.edit' => 'Sửa phiếu kiểm soát vật tư',
    'phieukiemsoatvattu.delete' => 'Xóa phiếu kiểm soát vật tư',
    
    'kehoachbaoduong.view' => 'Xem kế hoạch bảo dưỡng',
    'kehoachbaoduong.create' => 'Tạo/Import kế hoạch bảo dưỡng',
    'kehoachbaoduong.edit' => 'Sửa kế hoạch bảo dưỡng',
    'kehoachbaoduong.delete' => 'Xóa kế hoạch bảo dưỡng',

    'kpi_baoduong.view' => 'Xem định mức KPI bảo dưỡng thiết bị',
    'kpi_baoduong.import' => 'Import định mức KPI bảo dưỡng thiết bị',
    'kpi_baoduong.edit' => 'Sửa định mức KPI bảo dưỡng thiết bị',
    
    'giaonhanthietbi.view' => 'Xem giao nhận thiết bị',
    'giaonhanthietbi.create' => 'Tạo phiếu giao nhận',
    'giaonhanthietbi.edit' => 'Sửa phiếu giao nhận',
    'giaonhanthietbi.delete' => 'Xóa phiếu giao nhận',
    
    'thietbihotro.view' => 'Xem thiết bị hỗ trợ',
    'thietbihotro.create' => 'Tạo thiết bị hỗ trợ',
    'thietbihotro.edit' => 'Sửa thiết bị hỗ trợ',
    'thietbihotro.delete' => 'Xóa thiết bị hỗ trợ',
    
    'donvi.view' => 'Xem đơn vị khách hàng',
    'donvi.create' => 'Tạo đơn vị khách hàng',
    'donvi.edit' => 'Sửa đơn vị khách hàng',
    'donvi.delete' => 'Xóa đơn vị khách hàng',
    
    'hososcbd.view' => 'Xem hồ sơ SCBĐ',
    'hososcbd.create' => 'Tạo hồ sơ SCBĐ',
    'hososcbd.edit' => 'Sửa hồ sơ SCBĐ',
    'hososcbd.delete' => 'Xóa hồ sơ SCBĐ',
    'hososcbd.pause' => 'Tạm dừng/tiếp tục hồ sơ SCBĐ',
    'hososcbd_dinhmuc.view' => 'Xem định mức KPI hồ sơ SCBĐ',
    'hososcbd_dinhmuc.edit' => 'Gán/Sửa định mức KPI hồ sơ SCBĐ',

    'giaoviec_kpi.view' => 'Xem giao việc KPI',
    'giaoviec_kpi.create' => 'Tạo công việc KPI',
    'giaoviec_kpi.edit' => 'Sửa công việc KPI và gán người thực hiện',
    'giaoviec_kpi.delete' => 'Xóa công việc KPI',
    
    'congviec_suachua.view' => 'Xem công việc sửa chữa',
    'congviec_suachua.create' => 'Tạo công việc sửa chữa',
    'congviec_suachua.edit' => 'Sửa công việc sửa chữa',
    'congviec_suachua.delete' => 'Xóa công việc sửa chữa',
    
    'phieuyeucau.view' => 'Xem quản lý số phiếu YC',
    'phieuyeucau.create' => 'Tạo phiếu YC mới',
    'phieuyeucau.edit' => 'Sửa thông tin phiếu YC',
    'phieuyeucau.delete' => 'Xóa phiếu YC',
    
    'phieubangiao.view' => 'Xem phiếu bàn giao',
    'phieubangiao.create' => 'Tạo phiếu bàn giao',
    'phieubangiao.edit' => 'Sửa phiếu bàn giao',
    'phieubangiao.delete' => 'Xóa phiếu bàn giao',
    'phieubangiao.approve' => 'Duyệt phiếu bàn giao',
    
    'lo.view' => 'Xem lô',
    'lo.create' => 'Tạo lô',
    'lo.edit' => 'Sửa lô',
    'lo.delete' => 'Xóa lô',
    
    'mo.view' => 'Xem mỏ',
    'mo.create' => 'Tạo mỏ',
    'mo.edit' => 'Sửa mỏ',
    'mo.delete' => 'Xóa mỏ',
    
    'vitri.view' => 'Xem vị trí',
    'vitri.create' => 'Tạo vị trí',
    'vitri.edit' => 'Sửa vị trí',
    'vitri.delete' => 'Xóa vị trí',
    
    'hieuchuan.view' => 'Xem hiệu chuẩn/kiểm định',
    'hieuchuan.create' => 'Tạo hồ sơ hiệu chuẩn',
    'hieuchuan.edit' => 'Sửa hồ sơ hiệu chuẩn',
    'hieuchuan.delete' => 'Xóa hồ sơ hiệu chuẩn',
    'loai_thietbi_hckd.create' => 'Thêm loại thiết bị HC/KĐ',
    'loai_thietbi_hckd.edit' => 'Sửa loại thiết bị HC/KĐ',
    
    'kehoach_kiemdinh.view' => 'Xem kế hoạch kiểm định',
    'kehoach_kiemdinh.edit' => 'Sửa kế hoạch kiểm định',
    'kehoach_kiemdinh.export' => 'Xuất kế hoạch kiểm định',
    'kehoach_kiemdinh_doi.view' => 'Xem và lập kế hoạch kiểm định của Đội (thiết bị thuộc bộ phận của mình)',
    
    'giohang.view' => 'Xem giỏ hàng',
    'giohang.add' => 'Thêm vào giỏ hàng',
    'giohang.edit' => 'Sửa giỏ hàng',
    'giohang.delete' => 'Xóa khỏi giỏ hàng',
    
    'phieudathang.view' => 'Xem phiếu đặt hàng',
    'phieudathang.create' => 'Tạo phiếu đặt hàng',
    'phieudathang.edit' => 'Sửa phiếu đặt hàng',
    'phieudathang.delete' => 'Xóa phiếu đặt hàng',
    'phieudathang.approve' => 'Duyệt phiếu đặt hàng',
    'phieudathang.receive' => 'Nhận hàng',
    'phieudathang.stock' => 'Nhập kho',
    'phieudathang.cancel' => 'Hủy phiếu',
    'phieudathang.export' => 'Xuất Excel phiếu ĐH',
    
    'activitylogs.view' => 'Xem nhật ký hoạt động',
    'activitylogs.export' => 'Xuất nhật ký hoạt động',
    
    'backup.create' => 'Tạo backup database',
    'backup.download' => 'Tải xuống backup',
    'backup.view' => 'Xem danh sách backup',

    'bieumau.view' => 'Xem và tải biểu mẫu',
    'bieumau.manage' => 'Quản lý biểu mẫu và thư mục',

    'dashboard.view' => 'Truy cập Dashboard',
    'thongke.view' => 'Truy cập Thống kê',
    'congviec_cua_toi.view' => 'Truy cập Công việc của tôi',
    'filemanager.view' => 'Truy cập Quản lý file',
    'link_menu_iso.view' => 'Truy cập Các đường link khác',
    'huongdan.view' => 'Xem Hướng dẫn sử dụng ISO2',
    'quytrinh.view' => 'Xem quy trình ISO',
    'quytrinh.manage' => 'Quản lý quy trình ISO (tải lên tài liệu, duyệt góp ý)',
    'yeucaumuavattu.view' => 'Xem yêu cầu mua vật tư',
    'yeucaumuavattu.create' => 'Tạo yêu cầu mua vật tư',
    'yeucaumuavattu.manage' => 'Xử lý yêu cầu mua vật tư',
];

// Quyền Quản lý tài sản: mỗi trang có view/create/edit/delete (khai báo trong includes/tai_san.php)
require_once __DIR__ . '/../../includes/tai_san.php';
$taiSanPermissions = [];
foreach (taiSanPermissionGroups() as $taiSanPerm => $taiSanTitle) {
    foreach (['view' => 'Xem', 'create' => 'Thêm', 'edit' => 'Sửa', 'delete' => 'Xóa'] as $taiSanAction => $taiSanVerb) {
        $allPermissions[$taiSanPerm . '.' . $taiSanAction] = $taiSanVerb . ' ' . mb_strtolower($taiSanTitle, 'UTF-8');
        $taiSanPermissions[] = $taiSanPerm . '.' . $taiSanAction;
    }
}

// Cập nhật quyền cho role
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['role_id'])) {
    $roleId = (int)$_POST['role_id'];
    $permissions = isset($_POST['permissions']) && is_array($_POST['permissions']) ? $_POST['permissions'] : [];
    $permissionsStr = implode(',', $permissions);
    $roleModel->update($roleId, ['permissions' => $permissionsStr]);
    header('Location: permissions_manager.php?success=1');
    exit;
}

$title = 'Quản lý quyền Role';
require_once __DIR__ . '/../layouts/header.php';

// Nhóm permissions theo module
$permissionGroups = [
    'Project' => ['project.view', 'project.create', 'project.edit', 'project.delete', 'project.manage'],
    'Tiến độ công việc' => ['tiendocongviec.view', 'tiendocongviec.create', 'tiendocongviec.edit', 'tiendocongviec.delete', 'tiendocongviec.pause'],
    'Thiết bị' => ['thietbi.view', 'thietbi.create', 'thietbi.edit', 'thietbi.delete'],
    'Vật tư thanh lý' => ['vattu.view', 'vattu.create', 'vattu.edit', 'vattu.delete'],
    'Phân loại vật tư' => ['phanloai_vattu.view', 'phanloai_vattu.create', 'phanloai_vattu.edit', 'phanloai_vattu.delete'],
    'Phiếu kiểm soát vật tư' => ['phieukiemsoatvattu.view', 'phieukiemsoatvattu.create', 'phieukiemsoatvattu.edit', 'phieukiemsoatvattu.delete'],
    'Đơn vị khách hàng' => ['donvi.view', 'donvi.create', 'donvi.edit', 'donvi.delete'],
    'Thiết bị hỗ trợ' => ['thietbihotro.view', 'thietbihotro.create', 'thietbihotro.edit', 'thietbihotro.delete'],
    'Hồ sơ SCBĐ' => ['hososcbd.view', 'hososcbd.create', 'hososcbd.edit', 'hososcbd.delete', 'hososcbd.pause', 'hososcbd_dinhmuc.view', 'hososcbd_dinhmuc.edit'],
    'Giao việc KPI' => ['giaoviec_kpi.view', 'giaoviec_kpi.create', 'giaoviec_kpi.edit', 'giaoviec_kpi.delete'],
    'Công việc sửa chữa' => ['congviec_suachua.view', 'congviec_suachua.create', 'congviec_suachua.edit', 'congviec_suachua.delete'],
    'Quản lý số phiếu YC' => ['phieuyeucau.view', 'phieuyeucau.create', 'phieuyeucau.edit', 'phieuyeucau.delete'],
    'Phiếu bàn giao' => ['phieubangiao.view', 'phieubangiao.create', 'phieubangiao.edit', 'phieubangiao.delete', 'phieubangiao.approve'],
    'Quản lý Lô' => ['lo.view', 'lo.create', 'lo.edit', 'lo.delete'],
    'Quản lý Mỏ' => ['mo.view', 'mo.create', 'mo.edit', 'mo.delete'],
    'Quản lý Vị trí' => ['vitri.view', 'vitri.create', 'vitri.edit', 'vitri.delete'],
    'Hiệu Chuẩn/Kiểm Định' => ['hieuchuan.view', 'hieuchuan.create', 'hieuchuan.edit', 'hieuchuan.delete', 'loai_thietbi_hckd.create', 'loai_thietbi_hckd.edit'],
    'Kế hoạch Kiểm Định' => ['kehoach_kiemdinh.view', 'kehoach_kiemdinh.edit', 'kehoach_kiemdinh.export', 'kehoach_kiemdinh_doi.view'],
    'Bảo dưỡng định kỳ' => ['kehoachbaoduong.view', 'kehoachbaoduong.create', 'kehoachbaoduong.edit', 'kehoachbaoduong.delete'],
    'KPI bảo dưỡng thiết bị' => ['kpi_baoduong.view', 'kpi_baoduong.import', 'kpi_baoduong.edit'],
    'Giao nhận thiết bị' => ['giaonhanthietbi.view', 'giaonhanthietbi.create', 'giaonhanthietbi.edit', 'giaonhanthietbi.delete'],
    'Giỏ hàng' => ['giohang.view', 'giohang.add', 'giohang.edit', 'giohang.delete'],
    'Phiếu đặt hàng' => ['phieudathang.view', 'phieudathang.create', 'phieudathang.edit', 'phieudathang.delete', 'phieudathang.approve', 'phieudathang.receive', 'phieudathang.stock', 'phieudathang.cancel', 'phieudathang.export'],
    'Nhật ký hoạt động' => ['activitylogs.view', 'activitylogs.export'],
    'Backup Database' => ['backup.create', 'backup.download', 'backup.view'],
    'Biểu mẫu' => ['bieumau.view', 'bieumau.manage'],
    'Dashboard' => ['dashboard.view'],
    'Thống kê' => ['thongke.view'],
    'Điều hướng' => ['congviec_cua_toi.view', 'filemanager.view', 'link_menu_iso.view', 'huongdan.view'],
    'Quy trình ISO' => ['quytrinh.view', 'quytrinh.manage'],
    'Yêu cầu mua vật tư' => ['yeucaumuavattu.view', 'yeucaumuavattu.create', 'yeucaumuavattu.manage'],
    'Quản lý tài sản' => $taiSanPermissions,
];
?>
<div class="max-w-6xl mx-auto bg-white rounded-lg shadow-md p-4 md:p-8 mt-4 md:mt-8">
    <!-- Admin Navigation -->
    <div class="mb-6 pb-4 border-b">
        <div class="flex flex-wrap gap-2 items-center">
            <h2 class="text-xl md:text-2xl font-bold flex items-center mr-4">
                <i class="fas fa-shield-alt mr-2"></i> Quản lý quyền Role
            </h2>
            <div class="flex flex-wrap gap-2 ml-auto">
                <a href="/iso2/admin_user_permissions.php" class="bg-blue-500 hover:bg-blue-600 text-white px-3 py-2 rounded text-sm">
                    <i class="fas fa-users-cog mr-1"></i> Phân quyền User
                </a>
                <a href="/iso2/views/admin/activity_logs.php" class="bg-purple-500 hover:bg-purple-600 text-white px-3 py-2 rounded text-sm">
                    <i class="fas fa-history mr-1"></i> Nhật ký
                </a>
                <a href="/iso2/admin_database_switch.php" class="bg-indigo-500 hover:bg-indigo-600 text-white px-3 py-2 rounded text-sm">
                    <i class="fas fa-database mr-1"></i> Chuyển DB
                </a>
                <a href="/iso2/admin_backup.php" class="bg-green-500 hover:bg-green-600 text-white px-3 py-2 rounded text-sm">
                    <i class="fas fa-download mr-1"></i> Backup
                </a>
                <a href="/iso2/hososcbd.php" class="bg-gray-500 hover:bg-gray-600 text-white px-3 py-2 rounded text-sm">
                    <i class="fas fa-arrow-left mr-1"></i> Trang chủ
                </a>
            </div>
        </div>
    </div>
    
    <?php if (isset($_GET['success'])): ?>
        <div class="mb-4 text-green-600 text-center bg-green-50 p-3 rounded"><i class="fas fa-check-circle mr-2"></i>Cập nhật quyền thành công!</div>
    <?php endif; ?>
    
    <?php foreach ($roles as $role): ?>
        <div class="border rounded-lg p-4 mb-4">
            <form method="POST">
                <input type="hidden" name="role_id" value="<?php echo $role['id']; ?>">
                <div class="flex flex-col md:flex-row md:items-center md:justify-between mb-4">
                    <h3 class="text-lg font-bold mb-2 md:mb-0"><i class="fas fa-user-tag mr-2"></i><?php echo htmlspecialchars($role['name']); ?></h3>
                    <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded text-sm md:text-base w-full md:w-auto"><i class="fas fa-save mr-2"></i>Lưu quyền</button>
                </div>
                
                <?php 
                $rolePerms = array_map('trim', explode(',', $role['permissions']));
                ?>
                
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                    <?php foreach ($permissionGroups as $groupName => $groupPerms): ?>
                        <div class="border rounded p-3 bg-gray-50">
                            <h4 class="font-semibold text-sm mb-2 text-blue-700"><i class="fas fa-folder-open mr-2"></i><?php echo $groupName; ?></h4>
                            <div class="space-y-2">
                                <?php foreach ($groupPerms as $permKey): ?>
                                    <?php if (isset($allPermissions[$permKey])): ?>
                                        <label class="flex items-center text-sm cursor-pointer hover:bg-white p-1 rounded">
                                            <input type="checkbox" name="permissions[]" value="<?php echo $permKey; ?>" <?php if (in_array($permKey, $rolePerms)) echo 'checked'; ?> class="mr-2">
                                            <span><?php echo $allPermissions[$permKey]; ?></span>
                                        </label>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </form>
        </div>
    <?php endforeach; ?>
</div>
<?php require_once __DIR__ . '/../layouts/footer.php'; ?>
