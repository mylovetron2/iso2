<?php
$title = $entity['title'];
require_once __DIR__ . '/../layouts/header.php';

$queryBase = ['search' => $search] + $filters + ['per_page' => $perPage];
$hasFilter = $search !== '' || $filters;
?>

<div class="w-full">
    <div class="flex items-center justify-between mb-6 flex-wrap gap-2">
        <div>
            <h1 class="text-3xl font-bold flex items-center">
                <i class="fas <?php echo htmlspecialchars($entity['icon']); ?> mr-3 text-blue-600"></i><?php echo htmlspecialchars($entity['title']); ?>
            </h1>
            <?php if ($filterHeading !== ''): ?>
                <p class="text-gray-600 mt-1"><?php echo htmlspecialchars($filterHeading); ?></p>
            <?php endif; ?>
        </div>
        <div class="flex gap-2">
            <?php if (!empty($entity['export_excel'])): ?>
            <a href="<?php echo htmlspecialchars(taiSanUrl($slug, ['action' => 'export_excel'] + $carried)); ?>" class="bg-emerald-600 hover:bg-emerald-700 text-white px-6 py-2 rounded flex items-center"
               title="Xuất toàn bộ kết quả theo bộ lọc hiện tại, 36 cột">
                <i class="fas fa-file-excel mr-2"></i>In Excel
            </a>
            <?php endif; ?>
            <?php if ($canCreate): ?>
            <a href="<?php echo htmlspecialchars(taiSanUrl($slug, ['action' => 'create'] + $carried)); ?>" class="bg-blue-600 hover:bg-blue-700 text-white px-6 py-2 rounded flex items-center">
                <i class="fas fa-plus mr-2"></i>Thêm mới
            </a>
            <?php endif; ?>
        </div>
    </div>

    <?php if (isset($_SESSION['success'])): ?>
        <div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded mb-4">
            <i class="fas fa-check-circle mr-2"></i><?php echo htmlspecialchars($_SESSION['success']); unset($_SESSION['success']); ?>
        </div>
    <?php endif; ?>

    <?php if (isset($_SESSION['error'])): ?>
        <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded mb-4">
            <i class="fas fa-exclamation-triangle mr-2"></i><?php echo htmlspecialchars($_SESSION['error']); unset($_SESSION['error']); ?>
        </div>
    <?php endif; ?>

    <?php if ($stats): ?>
    <div class="grid grid-cols-2 md:grid-cols-3 xl:grid-cols-6 gap-3 mb-4">
        <?php foreach ($stats as $stat): ?>
            <div class="bg-white rounded-lg shadow-md p-4 border-l-4 border-blue-500">
                <div class="text-sm text-gray-600"><?php echo htmlspecialchars($stat['label']); ?></div>
                <div class="text-2xl font-bold text-blue-700">
                    <?php echo $stat['format'] === 'decimal'
                        ? rtrim(rtrim(number_format((float)$stat['value'], 2, ',', '.'), '0'), ',')
                        : number_format((float)$stat['value'], 0, ',', '.'); ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
    <?php if ($hasFilter): ?>
        <p class="text-xs text-gray-500 -mt-2 mb-4">Số liệu thống kê theo bộ lọc/tìm kiếm hiện tại.</p>
    <?php endif; ?>
    <?php endif; ?>

    <div class="bg-white rounded-lg shadow-md p-4 mb-4">
        <form method="GET" action="<?php echo htmlspecialchars(appUrl('taisan.php')); ?>" class="flex flex-wrap gap-4">
            <input type="hidden" name="e" value="<?php echo htmlspecialchars($slug); ?>">
            <input type="hidden" name="per_page" value="<?php echo (int)$perPage; ?>">
            <input type="text" name="search" value="<?php echo htmlspecialchars($search); ?>"
                   placeholder="Tìm kiếm..." class="flex-1 min-w-[220px] px-4 py-2 border rounded">
            <?php foreach ($entity['fields'] as $name => $field): ?>
                <?php if (empty($field['filter'])) { continue; } ?>
                <select name="<?php echo htmlspecialchars($name); ?>" class="px-3 py-2 border rounded max-w-[220px]" onchange="this.form.submit()">
                    <option value=""><?php echo htmlspecialchars($field['label']); ?>: tất cả</option>
                    <?php if (isset($field['lookup'])): ?>
                        <?php foreach ($filterOptions[$name] as $option): ?>
                            <option value="<?php echo (int)$option['v']; ?>" <?php echo ((int)($filters[$name] ?? 0) === (int)$option['v']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars(taiSanLookupText($option['code'] ?? null, $option['label'])); ?>
                            </option>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <?php $selectOptions = isset($field['filter_options']) ? array_combine($field['filter_options'], $field['filter_options']) : $field['options']; ?>
                        <?php foreach ($selectOptions as $value => $text): ?>
                            <option value="<?php echo htmlspecialchars((string)$value); ?>" <?php echo (($filters[$name] ?? '') === (string)$value) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($text); ?>
                            </option>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </select>
            <?php endforeach; ?>
            <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white px-6 py-2 rounded">
                <i class="fas fa-search mr-2"></i>Tìm kiếm
            </button>
            <?php if ($hasFilter): ?>
            <a href="<?php echo htmlspecialchars(taiSanUrl($slug)); ?>" class="bg-gray-500 hover:bg-gray-600 text-white px-6 py-2 rounded">
                <i class="fas fa-times mr-2"></i>Xóa lọc
            </a>
            <?php endif; ?>
        </form>
    </div>

    <?php if ($canEdit): ?>
    <div class="flex justify-end gap-2 mb-2">
        <button type="button" id="btnEditAll" class="bg-green-600 hover:bg-green-700 text-white px-4 py-2 rounded <?php echo empty($items) ? 'hidden' : ''; ?>">
            <i class="fas fa-pen-to-square mr-2"></i>Sửa tất cả
        </button>
        <button type="button" id="btnSaveAll" class="hidden bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded disabled:opacity-50">
            <i class="fas fa-save mr-2"></i>Lưu tất cả
        </button>
        <button type="button" id="btnCancelAll" class="hidden bg-gray-500 hover:bg-gray-600 text-white px-4 py-2 rounded">
            <i class="fas fa-xmark mr-2"></i>Hủy tất cả
        </button>
    </div>
    <?php endif; ?>

    <div class="bg-white rounded-lg shadow-md overflow-x-auto">
        <table class="min-w-full border">
            <thead class="bg-gray-100">
                <tr>
                    <?php foreach ($listColumns as $column): ?>
                        <th class="px-4 py-3 border text-left font-semibold"><?php echo htmlspecialchars($column['label']); ?></th>
                    <?php endforeach; ?>
                    <th class="px-4 py-3 border text-center font-semibold">Thao tác</th>
                </tr>
            </thead>
            <tbody class="bg-white">
                <?php if (empty($items)): ?>
                <tr>
                    <td colspan="<?php echo count($listColumns) + 1; ?>" class="px-6 py-8 border text-center text-gray-500">
                        <i class="fas fa-inbox text-4xl mb-2 block"></i>
                        Không có dữ liệu
                    </td>
                </tr>
                <?php else: ?>
                <?php foreach ($items as $item): ?>
                <tr class="hover:bg-blue-50 transition-colors" data-id="<?php echo (int)$item['id']; ?>">
                    <?php foreach ($listColumns as $name => $column): ?>
                        <?php $cellField = $entity['fields'][$name]; ?>
                        <td class="px-4 py-3 border <?php echo !empty($cellField['unique']) ? 'font-semibold text-blue-600' : ''; ?>"
                            <?php if ($canEdit && ($cellField['form'] ?? true) !== false && !in_array($name, $entity['inline_readonly'] ?? [], true)): ?>data-field="<?php echo htmlspecialchars($name); ?>" data-raw="<?php echo htmlspecialchars(taiSanRawValue($cellField, $item, $name)); ?>"<?php endif; ?>>
                            <?php echo taiSanFormatValue($name, $cellField, $item, $column['codeOnly']); ?>
                        </td>
                    <?php endforeach; ?>
                    <td class="px-4 py-3 border text-center whitespace-nowrap row-actions">
                        <?php foreach ($entity['row_links'] ?? [] as $link): ?>
                            <?php $target = taiSanEntities()[$link['entity']]; ?>
                            <?php if (taiSanCan($target['perm'] . '.view')): ?>
                            <a href="<?php echo htmlspecialchars(taiSanUrl($link['entity'], [$link['param'] => (int)$item['id']])); ?>"
                               class="text-blue-600 hover:text-blue-800 mx-1" title="<?php echo htmlspecialchars($link['label']); ?>">
                                <i class="fas <?php echo htmlspecialchars($link['icon']); ?>"></i>
                            </a>
                            <?php endif; ?>
                        <?php endforeach; ?>
                        <?php if ($canEdit): ?>
                        <button type="button" class="inline-edit-btn text-green-600 hover:text-green-800 mx-1" title="Sửa nhanh trên dòng (hoặc nhấp đúp vào dòng)">
                            <i class="fas fa-pen-to-square"></i>
                        </button>
                        <a href="<?php echo htmlspecialchars(taiSanUrl($slug, ['action' => 'edit', 'id' => (int)$item['id']] + $carried)); ?>"
                           class="text-yellow-600 hover:text-yellow-800 mx-1" title="Sửa đầy đủ">
                            <i class="fas fa-edit"></i>
                        </a>
                        <?php endif; ?>
                        <?php if ($canDelete): ?>
                        <button type="button" data-id="<?php echo (int)$item['id']; ?>"
                                onclick="deleteRecord(this.dataset.id)"
                                class="text-red-600 hover:text-red-800 mx-1" title="Xóa">
                            <i class="fas fa-trash"></i>
                        </button>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <p class="text-sm text-gray-600 mt-2">Tổng: <?php echo (int)$total; ?> bản ghi</p>

    <div class="mt-4 flex items-center justify-between flex-wrap gap-3">
        <form method="GET" action="<?php echo htmlspecialchars(appUrl('taisan.php')); ?>" class="flex items-center gap-2 text-sm">
            <input type="hidden" name="e" value="<?php echo htmlspecialchars($slug); ?>">
            <input type="hidden" name="search" value="<?php echo htmlspecialchars($search); ?>">
            <?php foreach ($filters as $filterName => $filterValue): ?>
                <input type="hidden" name="<?php echo htmlspecialchars($filterName); ?>" value="<?php echo htmlspecialchars((string)$filterValue); ?>">
            <?php endforeach; ?>
            <label for="perPage">Số dòng mỗi trang</label>
            <select id="perPage" name="per_page" class="px-2 py-1 border rounded" onchange="this.form.submit()">
                <?php foreach ($pageSizes as $size): ?>
                    <option value="<?php echo (int)$size; ?>" <?php echo $size === $perPage ? 'selected' : ''; ?>><?php echo (int)$size; ?></option>
                <?php endforeach; ?>
            </select>
        </form>

        <?php if ($totalPages > 1): ?>
        <nav class="flex justify-center flex-wrap gap-2">
            <?php for ($i = 1; $i <= $totalPages; $i++):
                $url = taiSanUrl($slug, $queryBase + ['page' => $i]);
                $active = ($i === $page) ? 'bg-blue-600 text-white' : 'bg-white text-blue-600 hover:bg-blue-50';
            ?>
                <a href="<?php echo htmlspecialchars($url); ?>" class="<?php echo $active; ?> px-4 py-2 border rounded"><?php echo $i; ?></a>
            <?php endfor; ?>
        </nav>
        <?php endif; ?>
    </div>
</div>

<?php if ($canDelete): ?>
<form id="deleteForm" method="POST" action="<?php echo htmlspecialchars(taiSanUrl($slug, ['action' => 'delete'] + $carried)); ?>" class="hidden">
    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars((string)$_SESSION['csrf_token']); ?>">
    <input type="hidden" name="id" id="deleteId">
</form>
<script>
function deleteRecord(id) {
    if (!confirm('Bạn có chắc muốn xóa bản ghi này?')) {
        return;
    }
    document.getElementById('deleteId').value = id;
    document.getElementById('deleteForm').submit();
}
</script>
<?php endif; ?>

<?php if ($canEdit):
    $inlineConfig = ['url' => taiSanUrl($slug, ['action' => 'inline_update']), 'csrf' => (string)$_SESSION['csrf_token'], 'columns' => []];
    foreach ($listColumns as $name => $column) {
        $field = $entity['fields'][$name];
        if (($field['form'] ?? true) === false || in_array($name, $entity['inline_readonly'] ?? [], true)) {
            continue;
        }
        $config = ['type' => $field['type'], 'len' => $field['len'] ?? null, 'min' => $field['min'] ?? null, 'options' => []];
        if ($field['type'] === 'lookup') {
            foreach ($inlineOptions[$name] as $option) {
                $config['options'][] = [(string)$option['v'], taiSanLookupText($option['code'] ?? null, $option['label'])];
            }
        } elseif ($field['type'] === 'select') {
            foreach ($field['options'] as $value => $text) {
                $config['options'][] = [(string)$value, $text];
            }
        }
        $inlineConfig['columns'][$name] = $config;
    }
?>
<script>
(function () {
    var cfg = <?php echo json_encode($inlineConfig, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE); ?>;
    var inputClass = 'w-full min-w-[120px] px-2 py-1 border rounded text-sm';

    function buildInput(name, raw) {
        var col = cfg.columns[name], el;
        if (col.type === 'bool') {
            el = document.createElement('input');
            el.type = 'checkbox';
            el.className = 'h-5 w-5';
            el.checked = raw === '1';
        } else if (col.type === 'select' || col.type === 'lookup') {
            el = document.createElement('select');
            el.className = inputClass;
            el.appendChild(new Option('-- Chọn --', ''));
            col.options.forEach(function (o) { el.appendChild(new Option(o[1], o[0])); });
            el.value = raw;
        } else {
            el = document.createElement('input');
            el.type = {int: 'number', decimal: 'number', date: 'date'}[col.type] || 'text';
            if (col.type === 'decimal') { el.step = '0.01'; }
            if (col.type === 'int' && col.min !== null) { el.min = col.min; }
            if (col.len) { el.maxLength = col.len; }
            el.className = inputClass;
            el.value = raw;
        }
        el.name = name;
        return el;
    }

    function actionButton(icon, color, title, handler) {
        var b = document.createElement('button');
        b.type = 'button';
        b.className = color + ' mx-1';
        b.title = title;
        b.innerHTML = '<i class="fas ' + icon + '"></i>';
        b.addEventListener('click', handler);
        return b;
    }

    function startEdit(tr) {
        if (tr.dataset.editing) { return; }
        tr.dataset.editing = '1';
        var firstKey = tr.querySelector('td.font-semibold');
        tr.dataset.label = firstKey ? firstKey.textContent.trim() : '#' + tr.dataset.id;
        var originals = {}, actions = tr.querySelector('.row-actions'), actionsHtml = actions.innerHTML;

        tr.querySelectorAll('td[data-field]').forEach(function (td) {
            originals[td.dataset.field] = td.innerHTML;
            td.innerHTML = '';
            td.appendChild(buildInput(td.dataset.field, td.dataset.raw));
        });

        function finish() {
            delete tr.dataset.editing;
            delete tr._edit;
            actions.innerHTML = actionsHtml;
            bind(actions);
            refreshToolbar();
        }
        function cancel() {
            tr.querySelectorAll('td[data-field]').forEach(function (td) { td.innerHTML = originals[td.dataset.field]; });
            finish();
        }
        // Trả về Promise<mảng lỗi>; rỗng nghĩa là đã lưu
        function save() {
            var body = new FormData();
            body.append('csrf_token', cfg.csrf);
            tr.querySelectorAll('td[data-field] [name]').forEach(function (el) {
                body.append(el.name, el.type === 'checkbox' ? (el.checked ? '1' : '') : el.value);
            });
            return fetch(cfg.url + '&id=' + encodeURIComponent(tr.dataset.id), { method: 'POST', body: body })
                .then(function (r) { return r.json(); })
                .then(function (d) {
                    if (!d.ok) { return d.errors || ['Không lưu được']; }
                    tr.querySelectorAll('td[data-field]').forEach(function (td) {
                        var cell = d.cells[td.dataset.field];
                        td.innerHTML = cell.html;
                        td.dataset.raw = cell.raw;
                    });
                    finish();
                    return [];
                })
                .catch(function () { return ['Không lưu được, vui lòng thử lại']; });
        }
        function saveAndReport() {
            save().then(function (errors) { if (errors.length) { alert(errors.join('\n')); } });
        }

        tr._edit = { save: save, cancel: cancel };
        actions.innerHTML = '';
        actions.appendChild(actionButton('fa-check', 'text-green-600 hover:text-green-800', 'Lưu', saveAndReport));
        actions.appendChild(actionButton('fa-xmark', 'text-gray-600 hover:text-gray-800', 'Hủy', cancel));
        tr.addEventListener('keydown', function onKey(e) {
            if (!tr.dataset.editing) { tr.removeEventListener('keydown', onKey); return; }
            if (e.key === 'Enter' && e.target.tagName !== 'SELECT') { e.preventDefault(); saveAndReport(); }
            if (e.key === 'Escape') { cancel(); }
        });
        refreshToolbar();
    }

    function editingRows() {
        return Array.prototype.filter.call(document.querySelectorAll('tbody tr[data-id]'), function (tr) { return tr.dataset.editing; });
    }
    function refreshToolbar() {
        var editing = editingRows().length > 0;
        document.getElementById('btnEditAll').classList.toggle('hidden', editing);
        document.getElementById('btnSaveAll').classList.toggle('hidden', !editing);
        document.getElementById('btnCancelAll').classList.toggle('hidden', !editing);
    }

    document.getElementById('btnEditAll').addEventListener('click', function () {
        document.querySelectorAll('tbody tr[data-id]').forEach(startEdit);
        var first = document.querySelector('tbody td[data-field] [name]');
        if (first) { first.focus(); }
    });
    document.getElementById('btnCancelAll').addEventListener('click', function () {
        editingRows().forEach(function (tr) { tr._edit.cancel(); });
    });
    document.getElementById('btnSaveAll').addEventListener('click', function () {
        var btn = this, rows = editingRows(), problems = [], saved = 0;
        btn.disabled = true;
        // Lưu lần lượt từng dòng; dòng lỗi giữ nguyên chế độ sửa để chỉnh lại
        rows.reduce(function (chain, tr) {
            return chain.then(function () { return tr._edit.save(); }).then(function (errors) {
                if (errors.length) { problems.push(tr.dataset.label + ': ' + errors.join('; ')); } else { saved++; }
            });
        }, Promise.resolve()).then(function () {
            btn.disabled = false;
            refreshToolbar();
            alert('Đã lưu ' + saved + '/' + rows.length + ' dòng.' + (problems.length ? '\n\nCòn lỗi:\n' + problems.join('\n') : ''));
        });
    });

    function focusFirst(tr) {
        var first = tr.querySelector('td[data-field] [name]');
        if (first) { first.focus(); }
    }

    function bind(scope) {
        scope.querySelectorAll('.inline-edit-btn').forEach(function (btn) {
            btn.addEventListener('click', function () { var tr = btn.closest('tr'); startEdit(tr); focusFirst(tr); });
        });
    }

    bind(document);
    document.querySelectorAll('tbody tr[data-id]').forEach(function (tr) {
        tr.addEventListener('dblclick', function (e) {
            if (!e.target.closest('a, button, input, select')) { startEdit(tr); focusFirst(tr); }
        });
    });
})();
</script>
<?php endif; ?>

<?php require_once __DIR__ . '/../layouts/footer.php'; ?>
