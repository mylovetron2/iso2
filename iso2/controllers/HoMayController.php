<?php
declare(strict_types=1);

require_once __DIR__ . '/../models/HoMay.php';
require_once __DIR__ . '/../models/DonVi.php';

/**
 * Quản lý danh mục họ máy (homay_iso) - menu Bảo dưỡng định kỳ.
 * Admin quản lý mọi đơn vị; người dùng khác chỉ xem/sửa họ máy thuộc đơn vị (users.madv) của mình.
 */
class HoMayController
{
    private const PER_PAGE = 20;

    private HoMay $model;
    private ?array $scope = null;
    private bool $scopeLoaded = false;

    public function __construct()
    {
        $this->model = new HoMay();
    }

    /** null = không giới hạn (admin); mảng rỗng = người dùng chưa có đơn vị. */
    private function scope(): ?array
    {
        if ($this->scopeLoaded) {
            return $this->scope;
        }
        $this->scopeLoaded = true;
        if (hasRole(ROLE_ADMIN)) {
            return $this->scope = null;
        }
        $madv = '';
        if (isset($_SESSION['user_id'])) {
            $stmt = $this->model->getDb()->prepare('SELECT madv FROM users WHERE stt = :stt LIMIT 1');
            $stmt->execute([':stt' => $_SESSION['user_id']]);
            $madv = trim((string)($stmt->fetchColumn() ?: ''));
        }
        if ($madv === '') {
            return $this->scope = [];
        }
        return $this->scope = in_array(strtoupper($madv), ['TH', 'CNC', 'DVLTH'], true) ? ['TH', 'CNC', 'DVLTH'] : [$madv];
    }

    /** @return array<string, string> mã đơn vị => nhãn */
    private function unitOptions(): array
    {
        $scope = $this->scope();
        $options = [];
        foreach ((new DonVi())->getAllSimple() as $row) {
            $madv = trim((string)$row['madv']);
            if ($madv !== '' && ($scope === null || in_array($madv, $scope, true))) {
                $options[$madv] = $madv . ' - ' . trim((string)$row['tendv']);
            }
        }
        foreach ($scope === null ? $this->model->distinctUnits() : $scope as $madv) {
            $options[$madv] ??= $madv;
        }
        return $options;
    }

    private function csrf(): string
    {
        if (empty($_SESSION['homay_csrf'])) {
            $_SESSION['homay_csrf'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['homay_csrf'];
    }

    private function checkCsrf(): void
    {
        if (!hash_equals($this->csrf(), (string)($_POST['csrf'] ?? ''))) {
            http_response_code(403);
            exit('Phiên không hợp lệ, hãy tải lại trang.');
        }
    }

    private function redirect(string $query = ''): void
    {
        header('Location: ' . appUrl('homay.php') . $query);
        exit;
    }

    private function inScope(string $donvi): bool
    {
        $scope = $this->scope();
        return $scope === null || in_array(trim($donvi), $scope, true);
    }

    public function index(): void
    {
        $search = trim((string)($_GET['search'] ?? ''));
        $donvi = trim((string)($_GET['donvi'] ?? ''));
        $page = max(1, (int)($_GET['page'] ?? 1));
        $scope = $this->scope();

        $total = $this->model->countSearch($scope, $search, $donvi);
        $totalPages = max(1, (int)ceil($total / self::PER_PAGE));
        $page = min($page, $totalPages);
        $items = $this->model->search($scope, $search, $donvi, self::PER_PAGE, ($page - 1) * self::PER_PAGE);
        $unitOptions = $this->unitOptions();
        $canEdit = hasPermission('kehoachbaoduong.edit');
        $csrf = $this->csrf();

        require __DIR__ . '/../views/homay/index.php';
    }

    /** Dữ liệu form: [ten, donvi, lỗi]. */
    private function readForm(?array $current): array
    {
        $ten = trim((string)($_POST['ten_homay'] ?? ''));
        $donvi = trim((string)($_POST['donvi'] ?? ''));
        $errors = [];
        $maxTen = $this->model->maxLength('ten_homay');
        $maxDonvi = $this->model->maxLength('donvi');

        if ($ten === '') {
            $errors[] = 'Tên họ máy không được để trống';
        } elseif ($maxTen > 0 && mb_strlen($ten) > $maxTen) {
            $errors[] = "Tên họ máy tối đa $maxTen ký tự";
        }
        if ($donvi === '') {
            $errors[] = 'Đơn vị không được để trống';
        } elseif ($maxDonvi > 0 && mb_strlen($donvi) > $maxDonvi) {
            $errors[] = "Đơn vị tối đa $maxDonvi ký tự";
        } elseif (!isset($this->unitOptions()[$donvi]) && !($current && trim((string)$current['donvi']) === $donvi && $this->inScope($donvi))) {
            $errors[] = 'Đơn vị không hợp lệ';
        }
        return [$ten, $donvi, $errors];
    }

    public function create(): void
    {
        $item = ['ten_homay' => '', 'donvi' => (string)($_GET['donvi'] ?? '')];
        $errors = [];
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $this->checkCsrf();
            [$ten, $donvi, $errors] = $this->readForm(null);
            $item = ['ten_homay' => $ten, 'donvi' => $donvi];
            if (!$errors && $this->model->exists($ten, $donvi)) {
                $errors[] = 'Họ máy này đã có trong đơn vị ' . $donvi;
            }
            if (!$errors) {
                try {
                    $this->model->add($ten, $donvi);
                    $this->redirect('?success=created');
                } catch (Throwable $e) {
                    error_log('HoMay create: ' . $e->getMessage());
                    $errors[] = 'Có lỗi xảy ra khi thêm họ máy';
                }
            }
        }
        $this->renderForm('Thêm họ máy', $item, $errors, 0);
    }

    public function edit(): void
    {
        $id = (int)($_GET['id'] ?? 0);
        $current = $id > 0 ? $this->model->findById($id) : false;
        if (!$current) {
            $this->redirect('?error=notfound');
        }
        if (!$this->inScope((string)$current['donvi'])) {
            $this->redirect('?error=permission_denied');
        }

        $item = $current;
        $errors = [];
        $deviceCount = $this->model->deviceCount((string)$current['ten_homay'], (string)$current['donvi']);
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $this->checkCsrf();
            [$ten, $donvi, $errors] = $this->readForm($current);
            $item = ['id' => $id, 'ten_homay' => $ten, 'donvi' => $donvi];
            if (!$errors && $this->model->exists($ten, $donvi, $id)) {
                $errors[] = 'Họ máy này đã có trong đơn vị ' . $donvi;
            }
            if (!$errors && $deviceCount > 0 && trim((string)$current['donvi']) !== $donvi) {
                $errors[] = "Không đổi đơn vị được vì còn $deviceCount thiết bị đang dùng họ máy này";
            }
            if (!$errors) {
                $db = $this->model->getDb();
                try {
                    $db->beginTransaction();
                    $this->model->update($id, ['ten_homay' => $ten, 'donvi' => $donvi]);
                    if ($ten !== (string)$current['ten_homay']) {
                        $this->model->renameOnDevices((string)$current['ten_homay'], $ten, (string)$current['donvi']);
                    }
                    $db->commit();
                    $this->redirect('?success=updated');
                } catch (Throwable $e) {
                    if ($db->inTransaction()) {
                        $db->rollBack();
                    }
                    error_log('HoMay edit: ' . $e->getMessage());
                    $errors[] = 'Có lỗi xảy ra khi cập nhật họ máy';
                }
            }
        }
        $this->renderForm('Sửa họ máy', $item, $errors, $id, $deviceCount);
    }

    public function delete(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect();
        }
        $this->checkCsrf();
        $id = (int)($_POST['id'] ?? 0);
        $current = $id > 0 ? $this->model->findById($id) : false;
        if (!$current) {
            $this->redirect('?error=notfound');
        }
        if (!$this->inScope((string)$current['donvi'])) {
            $this->redirect('?error=permission_denied');
        }
        if ($this->model->deviceCount((string)$current['ten_homay'], (string)$current['donvi']) > 0) {
            $this->redirect('?error=in_use');
        }
        try {
            $this->model->delete($id);
        } catch (Throwable $e) {
            error_log('HoMay delete: ' . $e->getMessage());
            $this->redirect('?error=delete_failed');
        }
        $this->redirect('?success=deleted');
    }

    private function renderForm(string $title, array $item, array $errors, int $id, int $deviceCount = 0): void
    {
        $unitOptions = $this->unitOptions();
        $csrf = $this->csrf();
        require __DIR__ . '/../views/homay/form.php';
    }
}
