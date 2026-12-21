<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/tai_san.php';
require_once __DIR__ . '/../models/TaiSanRecord.php';

/**
 * Controller dùng chung cho các trang quản lý tài sản (taisan.php?e=<slug>).
 * Cấu hình từng trang nằm trong includes/tai_san.php.
 */
class TaiSanController
{
    private const PAGE_SIZES = [20, 50, 100, 200];
    private const EXPORT_LIMIT = 50000;

    private string $slug;
    private array $entity;
    private TaiSanRecord $model;

    public function __construct(string $slug)
    {
        $entities = taiSanEntities();
        $this->slug = $slug;
        $this->entity = $entities[$slug];
        $this->model = new TaiSanRecord($this->entity);
    }

    public function index(): void
    {
        $entity = $this->entity;
        $slug = $this->slug;
        $search = trim((string)($_GET['search'] ?? ''));
        $page = max(1, (int)($_GET['page'] ?? 1));
        $filters = $this->activeFilters();
        $pageSizes = self::PAGE_SIZES;
        $perPage = $this->perPage();

        $items = $this->model->getList($search, $filters, ($page - 1) * $perPage, $perPage);
        $total = $this->model->countList($search, $filters);
        $totalPages = (int)ceil($total / $perPage);
        $stats = $this->model->stats($search, $filters);

        $filterOptions = [];
        foreach ($entity['fields'] as $name => $field) {
            if (!empty($field['filter']) && isset($field['lookup'])) {
                $filterOptions[$name] = $this->model->lookupOptions($name);
            }
        }

        $filterHeading = '';
        foreach ($filters as $name => $value) {
            foreach ($filterOptions[$name] ?? [] as $option) {
                if ((int)$option['v'] === (int)$value) {
                    $filterHeading = $entity['fields'][$name]['label'] . ': ' . taiSanLookupText($option['code'] ?? null, $option['label']);
                }
            }
        }

        $canCreate = $this->canPerform('create');
        $canEdit = $this->canPerform('edit');
        $canDelete = $this->canPerform('delete');
        $carried = $this->carriedFilters();
        $listColumns = taiSanListColumns($entity);

        // Tùy chọn cho các ô lookup khi sửa trực tiếp trên dòng
        $inlineOptions = [];
        if ($canEdit) {
            foreach ($listColumns as $name => $column) {
                if (isset($entity['fields'][$name]['lookup']) && ($entity['fields'][$name]['form'] ?? true) !== false) {
                    $inlineOptions[$name] = $filterOptions[$name] ?? $this->model->lookupOptions($name);
                }
            }
        }

        require __DIR__ . '/../views/taisan/index.php';
    }

    /** Sửa nhanh các cột đang hiển thị trên danh sách; các field còn lại giữ nguyên giá trị hiện có. */
    public function inlineUpdate(): void
    {
        header('Content-Type: application/json; charset=UTF-8');

        $id = (int)($_GET['id'] ?? 0);
        $item = $id ? $this->model->findById($id) : false;
        $token = (string)($_POST['csrf_token'] ?? '');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$this->canPerform('edit')
            || $token === '' || !hash_equals((string)($_SESSION['csrf_token'] ?? ''), $token)) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'errors' => ['Bạn không có quyền thực hiện thao tác này']]);
            return;
        }
        if (!$item) {
            http_response_code(404);
            echo json_encode(['ok' => false, 'errors' => ['Không tìm thấy bản ghi']]);
            return;
        }

        $post = [];
        foreach ($this->entity['fields'] as $name => $field) {
            if (($field['form'] ?? true) !== false) {
                $post[$name] = taiSanRawValue($field, $item, $name);
            }
        }
        $columns = taiSanListColumns($this->entity);
        foreach ($columns as $name => $column) {
            if (in_array($name, $this->entity['inline_readonly'] ?? [], true)) {
                continue;
            }
            if (array_key_exists($name, $post) && isset($_POST[$name]) && is_string($_POST[$name])) {
                $post[$name] = $_POST[$name];
            }
        }

        [$data, $errors] = $this->collect($post, $item);
        if (!$errors) {
            $errors = $this->save(function () use ($id, $data): void {
                $this->model->update($id, $data);
            });
        }
        if ($errors) {
            echo json_encode(['ok' => false, 'errors' => $errors]);
            return;
        }

        $row = $this->model->getList('', ['id' => $id], 0, 1)[0];
        $cells = [];
        foreach ($columns as $name => $column) {
            $cells[$name] = [
                'html' => taiSanFormatValue($name, $this->entity['fields'][$name], $row, $column['codeOnly']),
                'raw' => taiSanRawValue($this->entity['fields'][$name], $row, $name),
            ];
        }
        echo json_encode(['ok' => true, 'cells' => $cells]);
    }

    public function create(): void
    {
        $this->requirePermission('create');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $values = [];
            foreach ($this->entity['fields'] as $name => $field) {
                $values[$name] = $field['default'] ?? null;
                if (!empty($field['filter']) && isset($field['lookup']) && isset($_GET[$name]) && ctype_digit((string)$_GET[$name])) {
                    $values[$name] = (int)$_GET[$name];
                }
            }
            $this->renderForm('create', $values, []);
            return;
        }

        $this->verifyCsrf();
        [$data, $errors] = $this->collect($_POST, null);
        if (!$errors) {
            $data += $this->entity['defaults'] ?? [];
            $errors = $this->save(function () use ($data): void {
                $this->model->create($data);
            });
        }
        if ($errors) {
            $this->renderForm('create', $_POST + $data, $errors);
            return;
        }

        $_SESSION['success'] = 'Đã thêm ' . mb_strtolower($this->entity['title'], 'UTF-8');
        $this->redirectToList();
    }

    public function edit(): void
    {
        $this->requirePermission('edit');

        $id = (int)($_GET['id'] ?? 0);
        $item = $id ? $this->model->findById($id) : false;
        if (!$item) {
            $_SESSION['error'] = 'Không tìm thấy bản ghi';
            $this->redirectToList();
        }

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->renderForm('edit', $item, [], $item);
            return;
        }

        $this->verifyCsrf();
        [$data, $errors] = $this->collect($_POST, $item);
        if (!$errors) {
            $errors = $this->save(function () use ($id, $data): void {
                $this->model->update($id, $data);
            });
        }
        if ($errors) {
            $this->renderForm('edit', $data + $item, $errors, $item);
            return;
        }

        $_SESSION['success'] = 'Đã cập nhật ' . mb_strtolower($this->entity['title'], 'UTF-8');
        $this->redirectToList();
    }

    public function delete(): void
    {
        $this->requirePermission('delete');

        $id = (int)($_POST['id'] ?? 0);
        $item = $id ? $this->model->findById($id) : false;
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$item) {
            $this->redirectToList();
        }
        $this->verifyCsrf();

        $references = $this->model->references($id);
        if ($references) {
            $parts = [];
            foreach ($references as $label => $count) {
                $parts[] = $count . ' ' . $label;
            }
            $_SESSION['error'] = 'Không thể xóa vì đang được sử dụng bởi: ' . implode(', ', $parts);
            $this->redirectToList();
        }

        $errors = $this->save(function () use ($id): void {
            $this->model->delete($id);
        });
        if ($errors) {
            $_SESSION['error'] = implode(', ', $errors);
        } else {
            $_SESSION['success'] = 'Đã xóa ' . mb_strtolower($this->entity['title'], 'UTF-8');
        }
        $this->redirectToList();
    }

    /** Xuất Excel 36 cột toàn bộ kết quả khớp bộ lọc/tìm kiếm hiện tại (không phân trang). */
    public function exportExcel(): void
    {
        if (empty($this->entity['export_excel'])) {
            http_response_code(404);
            exit;
        }
        require_once __DIR__ . '/../vendor/autoload.php';
        require_once __DIR__ . '/../includes/tai_san_export.php';

        $assets = $this->model->getList(trim((string)($_GET['search'] ?? '')), $this->activeFilters(), 0, self::EXPORT_LIMIT);
        $depreciation = $this->model->latestDepreciation(array_column($assets, 'id'));
        $book = taiSanExportSpreadsheet($assets, $depreciation);

        // Bỏ nội dung đã đệm để file tải về không lẫn HTML
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="tai_san_' . date('Ymd_His') . '.xlsx"');
        header('Cache-Control: max-age=0');
        (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save('php://output');
        exit;
    }

    /** Trả về mã tài sản gợi ý (JSON) cho form tạo/sửa. */
    public function suggestCode(): void
    {
        header('Content-Type: application/json; charset=UTF-8');
        if (!isset($this->entity['suggest_code']) || !(taiSanCan($this->entity['perm'] . '.create') || taiSanCan($this->entity['perm'] . '.edit'))) {
            http_response_code(403);
            echo json_encode(['code' => '']);
            return;
        }
        echo json_encode(['code' => ($this->entity['suggest_code'])($this->model->getDb(), $_GET)]);
    }

    private function save(callable $operation): array
    {
        $db = $this->model->getDb();
        $db->beginTransaction();
        try {
            $operation();
            $db->commit();
            return [];
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log('TaiSan ' . $this->slug . ': ' . $e->getMessage());
            return ['Có lỗi khi lưu dữ liệu, vui lòng kiểm tra lại'];
        }
    }

    /** Đọc và kiểm tra dữ liệu form; trả về [dữ liệu, danh sách lỗi]. */
    private function collect(array $post, ?array $existing): array
    {
        $data = [];
        $errors = [];

        foreach ($this->entity['fields'] as $name => $field) {
            if (($field['form'] ?? true) === false) {
                continue;
            }
            $label = $field['label'];
            $type = $field['type'];
            $errorsBefore = count($errors);

            if ($type === 'bool') {
                $data[$name] = ($post[$name] ?? '') === '1' ? 1 : 0;
                continue;
            }

            $raw = isset($post[$name]) && is_string($post[$name]) ? trim($post[$name]) : '';
            if ($raw === '') {
                if (array_key_exists('default', $field) && $field['default'] !== null) {
                    $data[$name] = $field['default'];
                } else {
                    $data[$name] = null;
                    if (!empty($field['required'])) {
                        $errors[] = $label . ' không được để trống';
                    }
                }
                continue;
            }

            $data[$name] = $raw;
            switch ($type) {
                case 'code':
                    if (strlen($raw) > $field['len']) {
                        $errors[] = $label . ' tối đa ' . $field['len'] . ' ký tự';
                    } elseif (($field['format'] ?? '') === 'email' && !filter_var($raw, FILTER_VALIDATE_EMAIL)) {
                        $errors[] = $label . ' không đúng định dạng email';
                    }
                    break;
                case 'text':
                    if (mb_strlen($raw, 'UTF-8') > $field['len']) {
                        $errors[] = $label . ' tối đa ' . $field['len'] . ' ký tự';
                    }
                    break;
                case 'int':
                    if (!preg_match('/^-?\d{1,9}$/', $raw)) {
                        $errors[] = $label . ' phải là số nguyên';
                    } elseif ((int)$raw < ($field['min'] ?? PHP_INT_MIN)) {
                        $errors[] = $label . ' phải từ ' . $field['min'] . ' trở lên';
                    } else {
                        $data[$name] = (int)$raw;
                    }
                    break;
                case 'decimal':
                    if (!is_numeric($raw) || abs((float)$raw) >= 1e15) {
                        $errors[] = $label . ' phải là số';
                    } else {
                        $data[$name] = number_format((float)$raw, 2, '.', '');
                    }
                    break;
                case 'date':
                    $date = DateTime::createFromFormat('Y-m-d', $raw);
                    if (!$date || $date->format('Y-m-d') !== $raw) {
                        $errors[] = $label . ' không đúng định dạng ngày';
                    }
                    break;
                case 'select':
                    if (!array_key_exists($raw, $field['options'])) {
                        $errors[] = $label . ' không hợp lệ';
                    }
                    break;
                case 'lookup':
                    if (!ctype_digit($raw) || !$this->model->lookupExists($name, (int)$raw)) {
                        $errors[] = $label . ' không hợp lệ';
                    } else {
                        $data[$name] = (int)$raw;
                        if (!empty($field['tree']) && $existing) {
                            $selfId = (int)$existing['id'];
                            if ((int)$raw === $selfId || in_array((int)$raw, $this->model->descendantIds($selfId, $name), true)) {
                                $errors[] = $label . ' không được là chính nó hoặc nhánh con của nó';
                            }
                        }
                    }
                    break;
            }

            if (!empty($field['unique']) && count($errors) === $errorsBefore && $this->model->isValueTaken($name, $raw, $existing ? (int)$existing['id'] : null)) {
                $errors[] = $label . ' đã tồn tại';
            }
        }

        if (!$errors && isset($this->entity['validate'])) {
            $errors = ($this->entity['validate'])($data, $existing, $this->model->getDb());
        }
        return [$data, $errors];
    }

    private function renderForm(string $mode, array $values, array $errors, ?array $item = null): void
    {
        $entity = $this->entity;
        $slug = $this->slug;
        $carried = $this->carriedFilters();

        $lookups = [];
        foreach ($entity['fields'] as $name => $field) {
            if (isset($field['lookup']) && ($field['form'] ?? true) !== false) {
                $lookups[$name] = $this->model->lookupOptions($name, $item ? (int)$item['id'] : null);
            }
        }

        require __DIR__ . '/../views/taisan/form.php';
    }

    private function activeFilters(): array
    {
        $filters = [];
        foreach ($this->entity['fields'] as $name => $field) {
            $value = trim((string)($_GET[$name] ?? ''));
            if (empty($field['filter']) || $value === '') {
                continue;
            }
            if (isset($field['lookup']) && ctype_digit($value)) {
                $filters[$name] = (int)$value;
            } elseif ($field['type'] === 'select' && array_key_exists($value, $field['options'])) {
                $filters[$name] = $value;
            } elseif (isset($field['filter_options']) && in_array($value, $field['filter_options'], true)) {
                $filters[$name] = $value;
            }
        }
        return $filters;
    }

    private function perPage(): int
    {
        $size = (int)($_GET['per_page'] ?? 0);
        return in_array($size, self::PAGE_SIZES, true) ? $size : self::PAGE_SIZES[0];
    }

    /** Bộ lọc đang áp dụng, giữ lại trên các liên kết thêm/sửa/xóa để quay về đúng danh sách. */
    private function carriedFilters(): array
    {
        $carried = $this->activeFilters();
        $search = trim((string)($_GET['search'] ?? ''));
        if ($search !== '') {
            $carried['search'] = $search;
        }
        if ($this->perPage() !== self::PAGE_SIZES[0]) {
            $carried['per_page'] = $this->perPage();
        }
        return $carried;
    }

    private function redirectToList(): void
    {
        header('Location: ' . taiSanUrl($this->slug, $this->carriedFilters()));
        exit;
    }

    private function requirePermission(string $action): void
    {
        if (!$this->canPerform($action)) {
            $_SESSION['error'] = 'Bạn không có quyền thực hiện thao tác này';
            $this->redirectToList();
        }
    }

    private function canPerform(string $action): bool
    {
        $defaultPermission = $this->entity['perm'] . '.' . $action;
        $overridePermission = $this->entity['permission_overrides'][$action] ?? null;

        return taiSanCan($defaultPermission)
            || ($overridePermission !== null && taiSanCan($overridePermission));
    }

    private function verifyCsrf(): void
    {
        $token = (string)($_POST['csrf_token'] ?? '');
        if ($token === '' || !hash_equals((string)($_SESSION['csrf_token'] ?? ''), $token)) {
            http_response_code(403);
            die('Phiên làm việc không hợp lệ, vui lòng tải lại trang.');
        }
    }
}
