<?php
declare(strict_types=1);
$title = 'Quản lý họ máy';
require_once __DIR__ . '/../layouts/header.php';

$messages = [
    'created' => 'Thêm họ máy thành công!',
    'updated' => 'Cập nhật họ máy thành công!',
    'deleted' => 'Xóa họ máy thành công!',
];
$errorMessages = [
    'permission_denied' => 'Bạn không có quyền thực hiện thao tác này!',
    'notfound' => 'Không tìm thấy họ máy!',
    'in_use' => 'Không thể xóa vì còn thiết bị đang dùng họ máy này!',
    'delete_failed' => 'Xóa họ máy thất bại!',
];
$baseUrl = appUrl('homay.php');
?>

<div class="max-w-5xl mx-auto">
    <div class="bg-white rounded-lg shadow-md p-4 md:p-6">
        <div class="flex flex-col md:flex-row md:items-center md:justify-between mb-6">
            <h2 class="text-xl md:text-2xl font-bold mb-4 md:mb-0">
                <i class="fas fa-layer-group mr-2"></i>Quản lý họ máy
            </h2>
            <?php if ($canEdit): ?>
                <a href="<?php echo $baseUrl . '?action=create' . ($donvi !== '' ? '&donvi=' . urlencode($donvi) : ''); ?>"
                   class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded inline-flex items-center justify-center">
                    <i class="fas fa-plus mr-2"></i>Thêm họ máy
                </a>
            <?php endif; ?>
        </div>

        <?php if (isset($messages[$_GET['success'] ?? ''])): ?>
            <div class="mb-4 p-4 bg-green-50 border border-green-200 text-green-800 rounded">
                <i class="fas fa-check-circle mr-2"></i><?php echo htmlspecialchars($messages[$_GET['success']]); ?>
            </div>
        <?php endif; ?>
        <?php if (isset($_GET['error'])): ?>
            <div class="mb-4 p-4 bg-red-50 border border-red-200 text-red-800 rounded">
                <i class="fas fa-exclamation-circle mr-2"></i><?php echo htmlspecialchars($errorMessages[$_GET['error']] ?? 'Có lỗi xảy ra!'); ?>
            </div>
        <?php endif; ?>

        <form method="GET" class="mb-6">
            <div class="flex flex-col md:flex-row gap-4">
                <input type="text" name="search" value="<?php echo htmlspecialchars($search); ?>"
                       placeholder="Tìm theo tên họ máy..."
                       class="flex-1 px-3 py-2 border rounded focus:outline-none focus:ring-2 focus:ring-blue-500">
                <select name="donvi" class="px-3 py-2 border rounded focus:outline-none focus:ring-2 focus:ring-blue-500">
                    <option value="">Tất cả đơn vị</option>
                    <?php foreach ($unitOptions as $madv => $label): ?>
                        <option value="<?php echo htmlspecialchars($madv); ?>" <?php echo $donvi === $madv ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($label); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded">
                    <i class="fas fa-search mr-2"></i>Tìm kiếm
                </button>
                <a href="<?php echo $baseUrl; ?>" class="bg-gray-500 hover:bg-gray-600 text-white px-4 py-2 rounded inline-flex items-center justify-center">
                    <i class="fas fa-redo mr-2"></i>Làm mới
                </a>
            </div>
        </form>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">ID</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Tên họ máy</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Đơn vị</th>
                        <th class="px-4 py-3 text-center text-xs font-medium text-gray-500 uppercase">Số thiết bị</th>
                        <?php if ($canEdit): ?>
                            <th class="px-4 py-3 text-center text-xs font-medium text-gray-500 uppercase">Thao tác</th>
                        <?php endif; ?>
                    </tr>
                </thead>
                <tbody class="bg-white divide-y divide-gray-200">
                    <?php if (empty($items)): ?>
                        <tr>
                            <td colspan="<?php echo $canEdit ? 5 : 4; ?>" class="px-4 py-8 text-center text-gray-500">
                                <i class="fas fa-inbox text-4xl mb-2"></i>
                                <p>Không có dữ liệu</p>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($items as $item): ?>
                            <tr class="hover:bg-gray-50">
                                <td class="px-4 py-3 text-sm"><?php echo (int)$item['id']; ?></td>
                                <td class="px-4 py-3 text-sm font-medium"><?php echo htmlspecialchars((string)$item['ten_homay']); ?></td>
                                <td class="px-4 py-3 text-sm"><?php echo htmlspecialchars(trim((string)$item['donvi'])); ?></td>
                                <td class="px-4 py-3 text-sm text-center"><?php echo (int)$item['so_thietbi']; ?></td>
                                <?php if ($canEdit): ?>
                                    <td class="px-4 py-3 text-sm text-center">
                                        <div class="flex justify-center space-x-3">
                                            <a href="<?php echo $baseUrl . '?action=edit&id=' . (int)$item['id']; ?>"
                                               class="text-blue-600 hover:text-blue-800" title="Sửa">
                                                <i class="fas fa-edit"></i>
                                            </a>
                                            <?php if ((int)$item['so_thietbi'] === 0): ?>
                                                <form method="POST" action="<?php echo $baseUrl . '?action=delete'; ?>"
                                                      onsubmit="return confirm('Bạn có chắc muốn xóa họ máy này?');" class="inline">
                                                    <input type="hidden" name="csrf" value="<?php echo htmlspecialchars($csrf); ?>">
                                                    <input type="hidden" name="id" value="<?php echo (int)$item['id']; ?>">
                                                    <button type="submit" class="text-red-600 hover:text-red-800" title="Xóa">
                                                        <i class="fas fa-trash"></i>
                                                    </button>
                                                </form>
                                            <?php else: ?>
                                                <span class="text-gray-300" title="Đang có thiết bị dùng họ máy này"><i class="fas fa-trash"></i></span>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <?php if ($totalPages > 1): ?>
            <div class="mt-6 flex justify-center">
                <nav class="flex flex-wrap gap-2">
                    <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                        <?php if ($i === 1 || $i === $totalPages || abs($i - $page) <= 2): ?>
                            <a href="<?php echo $baseUrl . '?' . htmlspecialchars(http_build_query(array_merge(array_diff_key($_GET, ['success' => 1, 'error' => 1]), ['page' => $i]))); ?>"
                               class="px-3 py-2 rounded <?php echo $i === $page ? 'bg-blue-600 text-white' : 'bg-gray-200 hover:bg-gray-300'; ?>">
                                <?php echo $i; ?>
                            </a>
                        <?php elseif (abs($i - $page) === 3): ?>
                            <span class="px-3 py-2">...</span>
                        <?php endif; ?>
                    <?php endfor; ?>
                </nav>
            </div>
        <?php endif; ?>

        <div class="mt-4 text-sm text-gray-600 text-center">
            Tổng số: <strong><?php echo $total; ?></strong> họ máy
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../layouts/footer.php'; ?>
