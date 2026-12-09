<?php
$isEdit = $mode === 'edit';
$title = ($isEdit ? 'Sửa ' : 'Thêm mới ') . mb_strtolower($entity['title'], 'UTF-8');
require_once __DIR__ . '/../layouts/header.php';

$actionParams = ['action' => $mode] + ($isEdit ? ['id' => (int)$item['id']] : []) + $carried;
$suggestField = isset($entity['suggest_code']) ? array_key_first($entity['fields']) : null;
?>

<div class="max-w-5xl mx-auto">
    <div class="bg-white rounded-lg shadow-md p-6">
        <h1 class="text-2xl font-bold mb-6 flex items-center">
            <i class="fas <?php echo $isEdit ? 'fa-edit text-yellow-600' : 'fa-plus-circle text-blue-600'; ?> mr-2"></i>
            <?php echo htmlspecialchars($title); ?>
        </h1>

        <?php if ($errors): ?>
            <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded mb-4">
                <ul class="list-disc pl-5">
                    <?php foreach ($errors as $error): ?>
                        <li><?php echo htmlspecialchars($error); ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form method="POST" action="<?php echo htmlspecialchars(taiSanUrl($slug, $actionParams)); ?>">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars((string)$_SESSION['csrf_token']); ?>">

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <?php foreach ($entity['fields'] as $name => $field): ?>
                    <?php
                    if (($field['form'] ?? true) === false) {
                        if ($isEdit && isset($item[$name]) && $item[$name] !== '') {
                            ?>
                            <div>
                                <span class="block text-gray-700 font-bold mb-2"><?php echo htmlspecialchars($field['label']); ?></span>
                                <div class="px-4 py-2 bg-gray-100 border rounded"><?php echo taiSanFormatValue($name, $field, $item); ?></div>
                            </div>
                            <?php
                        }
                        continue;
                    }
                    $type = $field['type'];
                    $value = $values[$name] ?? null;
                    $id = 'f_' . $name;
                    $wide = $type === 'text' && $field['len'] >= 300;
                    $inputClass = 'w-full px-4 py-2 border rounded focus:outline-none focus:ring-2 focus:ring-blue-500';
                    ?>
                    <div id="row_<?php echo htmlspecialchars($name); ?>" class="<?php echo $wide ? 'md:col-span-2' : ''; ?>">
                        <label for="<?php echo $id; ?>" class="block text-gray-700 font-bold mb-2">
                            <?php echo htmlspecialchars($field['label']); ?>
                            <?php if (!empty($field['required'])): ?><span class="text-red-500">*</span><?php endif; ?>
                        </label>

                        <?php if ($type === 'bool'): ?>
                            <label class="inline-flex items-center">
                                <input type="checkbox" id="<?php echo $id; ?>" name="<?php echo htmlspecialchars($name); ?>" value="1"
                                       class="mr-2 h-5 w-5" <?php echo !empty($value) ? 'checked' : ''; ?>>
                                Có
                            </label>

                        <?php elseif ($type === 'select'): ?>
                            <select id="<?php echo $id; ?>" name="<?php echo htmlspecialchars($name); ?>" class="<?php echo $inputClass; ?>">
                                <option value="">-- Chọn --</option>
                                <?php foreach ($field['options'] as $optValue => $optLabel): ?>
                                    <option value="<?php echo htmlspecialchars((string)$optValue); ?>" <?php echo ((string)$value === (string)$optValue) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($optLabel); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>

                        <?php elseif ($type === 'lookup'): ?>
                            <?php $extra = $field['lookup']['extra'] ?? []; ?>
                            <select id="<?php echo $id; ?>" name="<?php echo htmlspecialchars($name); ?>" class="<?php echo $inputClass; ?>"
                                    <?php echo $extra ? '' : 'data-choices'; ?>>
                                <option value="">-- Chọn --</option>
                                <?php foreach ($lookups[$name] as $option): ?>
                                    <option value="<?php echo (int)$option['v']; ?>"
                                        <?php foreach ($extra as $col): ?>data-<?php echo htmlspecialchars($col); ?>="<?php echo htmlspecialchars((string)$option['x_' . $col]); ?>" <?php endforeach; ?>
                                        <?php echo ((string)$value === (string)$option['v']) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars(taiSanLookupText($option['code'] ?? null, $option['label'])); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>

                        <?php elseif ($wide): ?>
                            <textarea id="<?php echo $id; ?>" name="<?php echo htmlspecialchars($name); ?>" rows="2"
                                      maxlength="<?php echo (int)$field['len']; ?>" class="<?php echo $inputClass; ?>"><?php echo htmlspecialchars((string)$value); ?></textarea>

                        <?php else: ?>
                            <?php
                            $inputType = ['int' => 'number', 'decimal' => 'number', 'date' => 'date'][$type] ?? 'text';
                            ?>
                            <div class="flex gap-2">
                                <input type="<?php echo $inputType; ?>" id="<?php echo $id; ?>" name="<?php echo htmlspecialchars($name); ?>"
                                       value="<?php echo htmlspecialchars((string)$value); ?>"
                                       <?php if ($type === 'decimal'): ?>step="0.01"<?php endif; ?>
                                       <?php if ($type === 'int'): ?>step="1" <?php if (isset($field['min'])): ?>min="<?php echo (int)$field['min']; ?>"<?php endif; ?><?php endif; ?>
                                       <?php if (isset($field['len'])): ?>maxlength="<?php echo (int)$field['len']; ?>"<?php endif; ?>
                                       <?php if (isset($field['placeholder'])): ?>placeholder="<?php echo htmlspecialchars($field['placeholder']); ?>"<?php endif; ?>
                                       class="<?php echo $inputClass; ?>">
                                <?php if ($name === $suggestField): ?>
                                    <button type="button" id="btnSuggestCode" data-url="<?php echo htmlspecialchars(taiSanUrl($slug, ['action' => 'suggest_code'])); ?>"
                                            class="bg-gray-600 hover:bg-gray-700 text-white px-4 rounded whitespace-nowrap" title="Gợi ý mã từ vị trí, nhóm và loại tài sản">
                                        <i class="fas fa-wand-magic-sparkles mr-1"></i>Gợi ý
                                    </button>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>

                        <?php if (!empty($field['help'])): ?>
                            <p class="text-sm text-gray-500 mt-1"><?php echo htmlspecialchars($field['help']); ?></p>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>

            <div class="flex gap-4 mt-6">
                <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white px-6 py-2 rounded">
                    <i class="fas fa-save mr-2"></i><?php echo $isEdit ? 'Cập nhật' : 'Lưu'; ?>
                </button>
                <a href="<?php echo htmlspecialchars(taiSanUrl($slug, $carried)); ?>" class="bg-gray-500 hover:bg-gray-600 text-white px-6 py-2 rounded">
                    <i class="fas fa-times mr-2"></i>Hủy
                </a>
            </div>
        </form>
    </div>
</div>

<script>
document.querySelectorAll('select[data-choices]').forEach(function (el) {
    new Choices(el, { searchPlaceholderValue: 'Tìm...', itemSelectText: '', shouldSort: false, noResultsText: 'Không có kết quả' });
});
</script>
<?php if (!empty($entity['js'])): ?>
<script>
<?php echo $entity['js']; ?>
</script>
<?php endif; ?>

<?php require_once __DIR__ . '/../layouts/footer.php'; ?>
