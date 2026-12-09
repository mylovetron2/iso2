<?php
declare(strict_types=1);
require_once __DIR__ . '/../layouts/header.php';

$baseUrl = appUrl('homay.php');
$formAction = $baseUrl . '?action=' . ($id > 0 ? 'edit&id=' . $id : 'create');
$currentDonvi = trim((string)($item['donvi'] ?? ''));
$lockUnit = $id > 0 && $deviceCount > 0;
?>

<div class="max-w-2xl mx-auto">
    <div class="bg-white rounded-lg shadow-md p-4 md:p-6">
        <h2 class="text-xl md:text-2xl font-bold mb-6">
            <i class="fas <?php echo $id > 0 ? 'fa-edit' : 'fa-plus-circle'; ?> mr-2"></i><?php echo htmlspecialchars($title); ?>
        </h2>

        <?php if ($errors): ?>
            <div class="mb-4 p-4 bg-red-50 border border-red-200 text-red-800 rounded">
                <i class="fas fa-exclamation-circle mr-2"></i><?php echo htmlspecialchars(implode(', ', $errors)); ?>
            </div>
        <?php endif; ?>

        <?php if ($lockUnit): ?>
            <div class="mb-4 p-3 bg-yellow-50 border border-yellow-200 text-yellow-800 rounded text-sm">
                <i class="fas fa-info-circle mr-2"></i>Đang có <?php echo (int)$deviceCount; ?> thiết bị dùng họ máy này;
                đổi tên sẽ cập nhật họ máy của các thiết bị đó, và không đổi được đơn vị.
            </div>
        <?php endif; ?>

        <form method="POST" action="<?php echo htmlspecialchars($formAction); ?>" class="space-y-4">
            <input type="hidden" name="csrf" value="<?php echo htmlspecialchars($csrf); ?>">
            <div>
                <label class="block text-sm font-medium mb-1">Tên họ máy <span class="text-red-500">*</span></label>
                <input type="text" name="ten_homay" required value="<?php echo htmlspecialchars((string)($item['ten_homay'] ?? '')); ?>"
                       class="w-full px-3 py-2 border rounded focus:outline-none focus:ring-2 focus:ring-blue-500"
                       placeholder="Nhập tên họ máy (VD: Trạm carota khí)">
            </div>
            <div>
                <label class="block text-sm font-medium mb-1">Đơn vị <span class="text-red-500">*</span></label>
                <?php if ($lockUnit): ?>
                    <input type="hidden" name="donvi" value="<?php echo htmlspecialchars($currentDonvi); ?>">
                <?php endif; ?>
                <select <?php echo $lockUnit ? 'disabled' : 'name="donvi" required'; ?> class="w-full px-3 py-2 border rounded focus:outline-none focus:ring-2 focus:ring-blue-500 disabled:bg-gray-100">
                    <option value="">-- Chọn đơn vị --</option>
                    <?php if ($currentDonvi !== '' && !isset($unitOptions[$currentDonvi])): ?>
                        <option value="<?php echo htmlspecialchars($currentDonvi); ?>" selected><?php echo htmlspecialchars($currentDonvi); ?></option>
                    <?php endif; ?>
                    <?php foreach ($unitOptions as $madv => $label): ?>
                        <option value="<?php echo htmlspecialchars($madv); ?>" <?php echo $currentDonvi === $madv ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($label); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="flex space-x-4 pt-4">
                <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white px-6 py-2 rounded">
                    <i class="fas fa-save mr-2"></i>Lưu
                </button>
                <a href="<?php echo $baseUrl; ?>" class="bg-gray-500 hover:bg-gray-600 text-white px-6 py-2 rounded inline-block">
                    <i class="fas fa-times mr-2"></i>Hủy
                </a>
            </div>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/../layouts/footer.php'; ?>
