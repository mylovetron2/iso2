<?php
$title = 'Import Excel - Tạo Phiếu Đặt Hàng';
require_once __DIR__ . '/../layouts/header.php';
$escape = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$isFullTemplate = is_array($previewState) && ($previewState['format'] ?? 'short') === 'full';
$selectedTemplate = is_string($_POST['template'] ?? null) ? $_POST['template'] : ($isFullTemplate ? 'full' : 'short');
$materialLabel = static fn(array $item): string => sprintf(
    'ID %s | %s | %s | P/N: %s | Serial: %s | Tồn: %s',
    $item['stt'],
    $item['mavattu'] ?? '',
    $item['ten_tiengviet'] ?? '',
    $item['so_pn'] ?? '',
    $item['so_serial'] ?? '',
    $item['soluong_conlai'] ?? ''
);
?>

<div class="container mx-auto px-4 py-6">
    <div class="max-w-7xl mx-auto bg-white rounded-lg shadow-md p-6">
        <h1 class="text-2xl font-bold text-gray-800 mb-3">
            <i class="fas fa-file-import text-blue-600 mr-2"></i>Import Excel tạo phiếu đặt hàng
        </h1>
        <p class="text-gray-600 mb-5">
            Tải mẫu Excel lên để đối chiếu mã vật tư và xem trước trước khi tạo phiếu.
            Vật tư mới theo mẫu đầy đủ được thêm với tồn kho ban đầu bằng 0; cả vật tư mới và đã có
            đều được đưa vào phiếu. Tồn kho chỉ tăng khi nhận hàng.
        </p>

        <?php if ($uploadError !== null): ?>
            <div class="bg-red-100 border border-red-300 text-red-800 px-4 py-3 rounded mb-5" role="alert">
                <?= $escape($uploadError) ?>
            </div>
        <?php endif; ?>

        <form method="POST" enctype="multipart/form-data" class="space-y-5">
            <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
            <input type="hidden" name="import_action" value="preview">
            <label for="template" class="block text-sm font-semibold text-gray-700">
                Mẫu Excel
                <select id="template" name="template" class="block w-full border rounded px-3 py-2 mt-2">
                    <option value="short" <?= $selectedTemplate === 'short' ? 'selected' : '' ?>>Mẫu 9 cột A-I (vật tư đã có)</option>
                    <option value="full" <?= $selectedTemplate === 'full' ? 'selected' : '' ?>>Mẫu đầy đủ 18 cột A-R (thêm vật tư mới)</option>
                </select>
            </label>
            <div>
                <label for="excel_file" class="block text-sm font-semibold text-gray-700 mb-2">
                    File Excel nguồn (.xls, .xlsx)
                </label>
                <input id="excel_file" name="excel_file" type="file" accept=".xls,.xlsx" required
                       class="block w-full border border-gray-300 rounded px-3 py-2">
                <p class="text-sm text-gray-500 mt-2">
                    Tối đa 10 MB và 500 dòng; tiêu đề ở dòng 1-2, dữ liệu từ dòng 3.
                </p>
            </div>
            <div class="flex flex-wrap gap-3">
                <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white px-5 py-2 rounded font-semibold">
                    <i class="fas fa-upload mr-2"></i>Tải file và xem trước
                </button>
                <a href="phieudathang.php?action=create&step=1" class="bg-gray-500 hover:bg-gray-600 text-white px-5 py-2 rounded">
                    Quay lại tạo phiếu
                </a>
            </div>
        </form>

        <?php if (is_array($previewState)): ?>
            <form method="POST" class="mt-8">
                <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
                <input type="hidden" name="confirmation" value="<?= $escape($previewState['token']) ?>">
                <input type="hidden" name="import_action" value="create">
                <h2 class="text-lg font-bold mb-3">
                    Xem trước <?= count($previewState['rows']) ?> dòng:
                    <?= count($validRows) ?> dòng hợp lệ,
                    <?= count($previewState['rows']) - count($validRows) ?> dòng bỏ qua
                </h2>
                <p class="text-sm text-amber-700 mb-3">
                    Mã khớp duy nhất được chọn tự động; mã trùng cần chọn vật tư trong hệ thống.
                    <?php if ($isFullTemplate): ?>
                        Mã chưa có sẽ được thêm mới (cần quyền tạo vật tư); phân loại phải tồn tại trong hệ thống.
                    <?php else: ?>
                        Mã không tìm thấy cần chọn vật tư trong hệ thống.
                    <?php endif; ?>
                    Các dòng có số lượng không hợp lệ sẽ không được lưu.
                </p>
                <datalist id="catalog-inventory-list">
                    <?php foreach ($inventory as $item): ?>
                        <option value="<?= (int)$item['stt'] ?>" label="<?= $escape($materialLabel($item)) ?>"></option>
                    <?php endforeach; ?>
                </datalist>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm border">
                        <thead class="bg-gray-100">
                            <tr>
                                <th class="border p-2">Dòng</th>
                                <th class="border p-2">Mã vật tư</th>
                                <th class="border p-2">Số lượng (<?= $isFullTemplate ? 'K' : 'B' ?>)</th>
                                <th class="border p-2">Đơn giá VNĐ (<?= $isFullTemplate ? 'L' : 'C' ?>)</th>
                                <th class="border p-2">Vật tư trong hệ thống</th>
                                <th class="border p-2">Kết quả</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($previewState['rows'] as $index => $row): ?>
                            <?php $selectedValue = is_scalar($selected[$index] ?? null) ? (string)$selected[$index] : ''; ?>
                            <tr<?= isset($validRows[$index]) ? '' : ' class="bg-amber-50"' ?>>
                                <td class="border p-2"><?= (int)$row['source_row'] ?></td>
                                <td class="border p-2"><?= $escape($row['material_code']) ?></td>
                                <td class="border p-2 text-right"><?= $escape($row['quantity'] ?? '') ?></td>
                                <td class="border p-2 text-right"><?= $escape($row['unit_price']) ?></td>
                                <td class="border p-2">
                                    <?php if (!isset($validRows[$index])): ?>
                                        Không áp dụng
                                    <?php elseif (count($matches[$index] ?? []) === 1): ?>
                                        <input type="hidden" name="material[<?= (int)$index ?>]"
                                               value="<?= (int)$matches[$index][0]['stt'] ?>">
                                        <?= $escape($materialLabel($matches[$index][0])) ?>
                                    <?php elseif (count($matches[$index] ?? []) > 1): ?>
                                        <select name="material[<?= (int)$index ?>]" required class="border rounded p-2 w-full">
                                            <option value="">Mã bị trùng: chọn vật tư</option>
                                            <?php foreach ($matches[$index] as $item): ?>
                                                <option value="<?= (int)$item['stt'] ?>"
                                                    <?= $selectedValue === (string)$item['stt'] ? 'selected' : '' ?>>
                                                    <?= $escape($materialLabel($item)) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    <?php elseif ($isFullTemplate): ?>
                                        <input type="hidden" name="material[<?= (int)$index ?>]" value="new">
                                        <span class="text-green-700 font-semibold">Thêm vật tư mới</span>
                                        <div><?= $escape($row['vietnamese_name']) ?></div>
                                    <?php else: ?>
                                        <label class="block text-red-700 text-xs mb-1">
                                            Không tìm thấy mã; tìm và chọn ID vật tư
                                        </label>
                                        <input type="text" name="material[<?= (int)$index ?>]"
                                               list="catalog-inventory-list" required
                                               value="<?= $escape($selectedValue) ?>"
                                               class="border rounded p-2 w-full" placeholder="Nhập hoặc chọn ID vật tư">
                                    <?php endif; ?>
                                </td>
                                <td class="border p-2">
                                    <?php if (!isset($validRows[$index])): ?>
                                        <span class="text-amber-800 font-semibold">Bỏ qua:</span>
                                        <?= $escape($row['quantity_error'] ?? 'Số lượng phải là số nguyên lớn hơn 0.') ?>
                                    <?php else: ?>
                                        Hợp lệ
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php if ($validRows !== []): ?>
                    <label class="block max-w-xl my-4">
                        Nhà cung cấp (tùy chọn)
                        <input type="text" name="nha_cung_cap" value="<?= $escape($supplierInput) ?>"
                               class="block w-full border rounded p-2">
                    </label>
                    <button type="submit" class="bg-green-600 hover:bg-green-700 text-white px-5 py-2 rounded font-semibold">
                        Xác nhận tạo phiếu đặt hàng
                    </button>
                <?php else: ?>
                    <p role="alert" class="mt-4 text-red-700 font-semibold">
                        Không có dòng hợp lệ để tạo phiếu. Vui lòng sửa file và tải lên lại.
                    </p>
                <?php endif; ?>
            </form>
        <?php endif; ?>
    </div>
</div>

<?php require_once __DIR__ . '/../layouts/footer.php'; ?>
