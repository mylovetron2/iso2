<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../includes/doi_execution.php';
require_once __DIR__ . '/../includes/bao_duong_activity.php';
require_once __DIR__ . '/../includes/bao_duong_report.php';

use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class KeHoachBaoDuongDinhKyController
{
    protected PDO $db;
    private string $userMadv;
    private ?bool $userIsAdmin = null;

    public function __construct()
    {
        $this->db = getDBConnection();
    }

    /**
     * Lấy mã đơn vị (madv) của user đang đăng nhập.
     */
    protected function getUserMadv(): string
    {
        if (isset($this->userMadv)) {
            return $this->userMadv;
        }
        $this->userMadv = '';
        $userId = $_SESSION['user_id'] ?? null;
        if ($userId !== null) {
            $stmt = $this->db->prepare("SELECT madv FROM users WHERE stt = :stt LIMIT 1");
            $stmt->execute([':stt' => $userId]);
            $this->userMadv = trim((string)($stmt->fetchColumn() ?: ''));
        }
        return $this->userMadv;
    }

    protected function isAdmin(): bool
    {
        if ($this->userIsAdmin === null) {
            $this->userIsAdmin = hasRole(ROLE_ADMIN);
        }
        return $this->userIsAdmin;
    }

    /**
     * Danh sách madv được xem là cùng đơn vị với user.
     * TH và CNC đã gộp thành DVLTH nên coi là một nhóm.
     */
    protected function getMadvScope(): array
    {
        $madv = $this->getUserMadv();
        if ($madv === '') {
            return [];
        }
        if (in_array(strtoupper($madv), ['TH', 'CNC', 'DVLTH'], true)) {
            return ['TH', 'CNC', 'DVLTH'];
        }
        return [$madv];
    }

    public function getCanhBaoPhamVi(): ?array
    {
        return $this->isAdmin() ? null : $this->getMadvScope();
    }

    /**
     * Thêm điều kiện lọc theo đơn vị của user (qua thietbi_iso.madv) vào câu SQL.
     */
    protected function applyDonViFilter(string &$sql, array &$params, string $planAlias = ''): void
    {
        if ($this->isAdmin()) {
            return;
        }
        $scope = $this->getMadvScope();
        if (empty($scope)) {
            $sql .= " AND 1 = 0";
            return;
        }
        $in = [];
        foreach ($scope as $i => $value) {
            $key = ':user_madv' . $i;
            $in[] = $key;
            $params[$key] = $value;
        }
        $planTable = $planAlias !== '' ? $planAlias : 'ke_hoach_bao_duong_dinh_ky_iso';
        $sql .= " AND EXISTS (
            SELECT 1
            FROM thietbi_iso t
            WHERE t.stt = {$planTable}.thietbi_id
              AND TRIM(t.madv) IN (" . implode(',', $in) . ")
        )";
    }

    /**
     * Lọc theo đơn vị làm chính (GET donvi_chinh). '__none__' = chưa chọn đơn vị.
     */
    private function applyDonViChinhFilter(string &$sql, array &$params): void
    {
        $dv = trim((string)($_GET['donvi_chinh'] ?? ''));
        if ($dv === '') {
            return;
        }
        if ($dv === '__none__') {
            $sql .= " AND (donvi_lam_chinh IS NULL OR TRIM(donvi_lam_chinh) = '')";
            return;
        }
        $values = [$dv];
        if ($dv === 'ĐVLTH') {
            $values = ['ĐVLTH', 'DVLTH'];
        } elseif ($dv === 'XSCTBĐVL') {
            $values = ['XSCTBĐVL', 'XSCTBDVL', 'CNM', 'RDNGA'];
        }
        $in = [];
        foreach ($values as $i => $value) {
            $in[] = ':donvi_chinh' . $i;
            $params[':donvi_chinh' . $i] = $value;
        }
        $sql .= " AND TRIM(donvi_lam_chinh) IN (" . implode(',', $in) . ")";
    }

    /**
     * Lọc theo đơn vị làm phụ (GET donvi_phu). '__none__' = chưa chọn đơn vị.
     */
    private function applyDonViPhuFilter(string &$sql, array &$params): void
    {
        $dv = trim((string)($_GET['donvi_phu'] ?? ''));
        if ($dv === '') {
            return;
        }
        if ($dv === '__none__') {
            $sql .= " AND (donvi_lam_phu IS NULL OR TRIM(donvi_lam_phu) = '')";
            return;
        }
        $values = [$dv];
        if ($dv === 'ĐVLTH') {
            $values = ['ĐVLTH', 'DVLTH'];
        } elseif ($dv === 'XSCTBĐVL') {
            $values = ['XSCTBĐVL', 'XSCTBDVL', 'CNM', 'RDNGA'];
        }
        $in = [];
        foreach ($values as $i => $value) {
            $in[] = ':donvi_phu' . $i;
            $params[':donvi_phu' . $i] = $value;
        }
        $sql .= " AND TRIM(donvi_lam_phu) IN (" . implode(',', $in) . ")";
    }

    private function getDonViChinhLabel(): string
    {
        $value = trim((string)($_GET['donvi_chinh'] ?? ''));
        if ($value === '__none__') {
            return 'Chưa chọn';
        }
        return in_array(mb_strtoupper($value, 'UTF-8'), ['CNM', 'RDNGA'], true) ? 'XSCTBĐVL' : $value;
    }

    private function getDonViPhuLabel(): string
    {
        $value = trim((string)($_GET['donvi_phu'] ?? ''));
        if ($value === '__none__') {
            return 'Chưa chọn';
        }
        return in_array(mb_strtoupper($value, 'UTF-8'), ['CNM', 'RDNGA'], true) ? 'XSCTBĐVL' : $value;
    }

    /**
     * Hiển thị danh sách kế hoạch
     */
    public function index(): void
    {
        try {
            if (!isset($_SESSION['kehoach_hoso_csrf'])) {
                $_SESSION['kehoach_hoso_csrf'] = bin2hex(random_bytes(32));
            }
            $nam = isset($_GET['nam']) ? (int)$_GET['nam'] : (int)date('Y');
            $search = trim($_GET['search'] ?? '');
            $qui = isset($_GET['qui']) ? (int)$_GET['qui'] : 0;
            $nhomsc = $_GET['nhomsc'] ?? ''; // 'RDNGA', 'CNC', 'KTKT', 'TV', 'CNC+RDNGA', ''
            $trangthai = $_GET['trangthai'] ?? ''; // 'hoantat', 'chuahoantat', ''
            $sapxep = trim((string)($_GET['sapxep'] ?? '')) ?: 'qui_tangdan'; // mặc định: quý tăng dần; 'id' = theo ID
            $thietbi_id = isset($_GET['thietbi_id']) ? (int)$_GET['thietbi_id'] : 0;
            $thietbi_id_filter = $_GET['thietbi_id_filter'] ?? ''; // '', 'null', 'notnull'
            
            // Phân trang
            $perpage = isset($_GET['perpage']) ? max(10, min(200, (int)$_GET['perpage'])) : 50;
            $totalRecords = $this->countAll($nam, $search, $qui, $nhomsc, $trangthai, $thietbi_id, $thietbi_id_filter);
            $totalPages = (int)ceil($totalRecords / $perpage);
            $page = isset($_GET['page']) ? max(1, min($totalPages ?: 1, (int)$_GET['page'])) : 1;
            $offset = ($page - 1) * $perpage;

            $items = $this->getAll($nam, $search, $qui, $nhomsc, $trangthai, $sapxep, $thietbi_id, $thietbi_id_filter, $perpage, $offset);
            $items = $this->loadHoSoExecutionInfo($items);
            $total = $totalRecords;

            // Đếm số thiết bị theo quý cho thống kê (toàn bộ kết quả lọc, không phân trang)
            $quiStats = $this->getQuiStats($nam, $search, $qui, $nhomsc, $trangthai, $thietbi_id, $thietbi_id_filter);

            // Lấy danh sách các năm có dữ liệu
            $years = $this->getAvailableYears();
            $donviChinhOptions = $this->getAvailableDonViChinh($nam);
            $donviPhuOptions = $this->getAvailableDonViChinh($nam, 'donvi_lam_phu');
            $canImportPvtBddk = hasPermission('kehoach_kiemdinh_doi.view')
                && ($this->isAdmin() || strtoupper($this->getUserMadv()) === 'PVT');
            require_once __DIR__ . '/../views/kehoachbaoduongdinhky/index.php';
        } catch (Exception $e) {
            error_log("Error in KeHoachBaoDuongDinhKyController::index: " . $e->getMessage());
            http_response_code(500);
            echo '<!doctype html><html lang="vi"><meta charset="utf-8"><title>Lỗi tải kế hoạch</title>'
                . '<body><h1>Không tải được kế hoạch bảo dưỡng</h1>'
                . '<p>Máy chủ gặp lỗi khi truy xuất dữ liệu. Vui lòng kiểm tra PHP error log và xác nhận các migration hồ sơ bảo dưỡng đã được áp dụng đúng thứ tự.</p>'
                . '<p>Sau khi cập nhật cơ sở dữ liệu, hãy tải lại trang.</p></body></html>';
            exit;
        }
    }

    protected function loadHoSoExecutionInfo(array $items): array
    {
        if ($items === []) {
            return [];
        }
        $ids = array_column($items, 'id');
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $queries = [
            "SELECT k.id, h.ngayth, h.ngaykt, h.ttktafter, h.ghichufinal, n.hoten AS nguoi_thuc_hien,
                    NULL AS nguoi_thuc_hien_nhap
             FROM ke_hoach_bao_duong_dinh_ky_iso k
             INNER JOIN hososcbd_iso h ON h.stt = k.hososcbd_id
             LEFT JOIN ngthuchien_iso n ON n.mahoso = h.hoso
             WHERE k.nguon_hoso = 'hososcbd_iso' AND k.id IN ($placeholders)
             ORDER BY k.id, n.stt",
            "SELECT k.id, h.ngayth, h.ngaykt, h.ghichufinal,
                    COALESCE(NULLIF(h.nguoi_thuc_hien_iso, ''), c.nguoi_thuc_hien) AS nguoi_thuc_hien,
                    h.nguoi_thuc_hien_iso AS nguoi_thuc_hien_nhap,
                   h.ttktafter,
                   pe.data_json AS pending_review_data
             FROM ke_hoach_bao_duong_dinh_ky_iso k
             INNER JOIN hososcbd_doi_iso h ON h.stt = k.hososcbd_doi_id
             LEFT JOIN baoduong_dinhky_chitiet_iso c ON c.kehoach_id = k.id
                 AND (h.nguoi_thuc_hien_iso IS NULL OR h.nguoi_thuc_hien_iso = '')
             LEFT JOIN hososcbd_pending_edits pe ON pe.id = (
                 SELECT MAX(pe_pending.id)
                 FROM hososcbd_pending_edits pe_pending
                 WHERE pe_pending.hososcbd_stt = h.stt
                   AND pe_pending.record_type = 'hososcbd_doi_iso'
                   AND pe_pending.status = 'pending'
             )
             WHERE k.nguon_hoso = 'hososcbd_doi_iso' AND k.id IN ($placeholders)
             ORDER BY k.id, c.id",
        ];
        $execution = [];
        foreach ($queries as $sql) {
            $stmt = $this->db->prepare($sql);
            $stmt->execute($ids);
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $id = $row['id'];
                if (!isset($execution[$id])) {
                    $pendingReviewData = null;
                    if (!empty($row['pending_review_data'] ?? null)) {
                        try {
                            $decodedPendingData = json_decode($row['pending_review_data'], true, 512, JSON_THROW_ON_ERROR);
                            if (is_array($decodedPendingData)) {
                                $pendingReviewData = $decodedPendingData;
                            }
                        } catch (JsonException $e) {
                            error_log('Invalid pending team dossier data for plan ' . $id . ': ' . $e->getMessage());
                        }
                    }
                    $execution[$id] = [
                        'ngay_thuc_hien' => $row['ngayth'],
                        'ngay_ket_thuc' => $row['ngaykt'],
                        'ttktafter' => $row['ttktafter'] ?? '',
                        'ghichufinal' => $row['ghichufinal'] ?? '',
                        'cac_nguoi_thuc_hien' => [],
                        'nguoi_thuc_hien_nhap' => $row['nguoi_thuc_hien_nhap'] ?? null,
                        'pending_review' => $pendingReviewData !== null,
                        'pending_review_ngayth' => $pendingReviewData['ngayth'] ?? null,
                        'pending_review_ngaykt' => $pendingReviewData['ngaykt'] ?? null,
                        'pending_review_person' => $pendingReviewData['nguoi_thuc_hien_iso'] ?? null,
                    ];
                }
                $name = trim((string)($row['nguoi_thuc_hien'] ?? ''));
                if ($name !== '' && !in_array($name, $execution[$id]['cac_nguoi_thuc_hien'], true)) {
                    $execution[$id]['cac_nguoi_thuc_hien'][] = $name;
                }
            }
        }
        foreach ($items as &$item) {
            $info = $execution[$item['id']] ?? [
                'ngay_thuc_hien' => null,
                'ngay_ket_thuc' => null,
                'ttktafter' => '',
                'ghichufinal' => '',
                'cac_nguoi_thuc_hien' => [],
                'nguoi_thuc_hien_nhap' => null,
                'pending_review' => false,
                'pending_review_ngayth' => null,
                'pending_review_ngaykt' => null,
                'pending_review_person' => null,
            ];
            $item = array_merge($item, $info);
        }
        unset($item);
        return $items;
    }

    /**
     * Hiển thị form import
     */
    public function import(): void
    {
        try {
            require_once __DIR__ . '/../views/kehoachbaoduongdinhky/import.php';
        } catch (Exception $e) {
            error_log("Error in KeHoachBaoDuongDinhKyController::import: " . $e->getMessage());
            $_SESSION['error'] = 'Có lỗi xảy ra';
            header('Location: /iso2/kehoachbaoduongdinhky.php');
            exit;
        }
    }

    /**
     * Xử lý import file Excel
     */
    public function processImport(): void
    {
        try {
            if (!isset($_FILES['excel_file']) || $_FILES['excel_file']['error'] !== UPLOAD_ERR_OK) {
                throw new Exception('Không có file được upload hoặc file lỗi');
            }

            $nam = isset($_POST['nam']) ? (int)$_POST['nam'] : (int)date('Y');
            $clearExisting = isset($_POST['clear_existing']) && $_POST['clear_existing'] === '1';

            $file = $_FILES['excel_file']['tmp_name'];
            $spreadsheet = IOFactory::load($file);
            $worksheet = $spreadsheet->getActiveSheet();
            $rows = $worksheet->toArray();

            // Bỏ qua dòng header
            array_shift($rows);

            $this->db->beginTransaction();

            // Xóa dữ liệu cũ nếu được chọn
            if ($clearExisting) {
                $sql = "DELETE FROM ke_hoach_bao_duong_dinh_ky_iso WHERE nam = :nam";
                $stmt = $this->db->prepare($sql);
                $stmt->execute([':nam' => $nam]);
                logBaoDuongActivity($this->db, 'DELETE', null, [
                    'operation' => 'import_clear', 'nam' => $nam, 'deleted_count' => $stmt->rowCount(),
                ], null);
            }

            // Insert dữ liệu mới
            $sql = "INSERT INTO ke_hoach_bao_duong_dinh_ky_iso 
                    (thietbi_id, nam, ten_thietbi, so_serial, nhomsc, qui_1, qui_2, qui_3, qui_4, donvi_lam_chinh, donvi_lam_phu, ghi_chu, created_by)
                    VALUES 
                    (:thietbi_id, :nam, :ten_thietbi, :so_serial, :nhomsc, :qui_1, :qui_2, :qui_3, :qui_4, :donvi_lam_chinh, :donvi_lam_phu, :ghi_chu, :created_by)";
            
            $stmt = $this->db->prepare($sql);
            $count = 0;

            foreach ($rows as $row) {
                // Bỏ qua dòng trống
                if (empty($row[1]) && empty($row[2])) continue;

                $stmt->execute([
                    ':thietbi_id' => !empty($row[0]) ? (int)$row[0] : null,
                    ':nam' => $nam,
                    ':ten_thietbi' => trim($row[1] ?? ''),
                    ':so_serial' => trim($row[2] ?? ''),
                    ':nhomsc' => trim($row[3] ?? ''),
                    ':qui_1' => trim($row[4] ?? ''),
                    ':qui_2' => trim($row[5] ?? ''),
                    ':qui_3' => trim($row[6] ?? ''),
                    ':qui_4' => trim($row[7] ?? ''),
                    ':donvi_lam_chinh' => trim($row[8] ?? ''),
                    ':donvi_lam_phu' => trim($row[9] ?? ''),
                    ':ghi_chu' => trim($row[10] ?? ''),
                    ':created_by' => $_SESSION['user']['username'] ?? 'system'
                ]);
                logBaoDuongActivity($this->db, 'INSERT', (int)$this->db->lastInsertId(), null, [
                    'operation' => 'import', 'nam' => $nam,
                    'thietbi_id' => !empty($row[0]) ? (int)$row[0] : null,
                    'ten_thietbi' => trim($row[1] ?? ''),
                    'so_serial' => trim($row[2] ?? ''),
                    'nhomsc' => trim($row[3] ?? ''),
                    'qui_1' => trim($row[4] ?? ''), 'qui_2' => trim($row[5] ?? ''),
                    'qui_3' => trim($row[6] ?? ''), 'qui_4' => trim($row[7] ?? ''),
                    'donvi_lam_chinh' => trim($row[8] ?? ''),
                    'donvi_lam_phu' => trim($row[9] ?? ''),
                    'ghi_chu' => trim($row[10] ?? ''),
                ]);
                $count++;
            }

            $this->db->commit();

            $_SESSION['success'] = "Đã import thành công $count thiết bị!";
            header('Location: /iso2/kehoachbaoduongdinhky.php?nam=' . $nam);
            exit;

        } catch (Exception $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            error_log("Error in processImport: " . $e->getMessage());
            $_SESSION['error'] = 'Lỗi import: ' . $e->getMessage();
            header('Location: /iso2/kehoachbaoduongdinhky.php?action=import');
            exit;
        }
    }

    /**
     * Xóa kế hoạch theo năm
     */
    public function delete(): void
    {
        try {
            $nam = isset($_GET['nam']) ? (int)$_GET['nam'] : 0;
            
            if ($nam > 0) {
                $sql = "DELETE FROM ke_hoach_bao_duong_dinh_ky_iso WHERE nam = :nam";
                $stmt = $this->db->prepare($sql);
                $stmt->execute([':nam' => $nam]);
                logBaoDuongActivity($this->db, 'DELETE', null, [
                    'operation' => 'delete_year', 'nam' => $nam, 'deleted_count' => $stmt->rowCount(),
                ], null);
                
                $_SESSION['success'] = "Đã xóa kế hoạch năm $nam thành công!";
            }
            
            header('Location: /iso2/kehoachbaoduongdinhky.php');
            exit;
            
        } catch (Exception $e) {
            error_log("Error in delete: " . $e->getMessage());
            $_SESSION['error'] = 'Có lỗi xảy ra khi xóa';
            header('Location: /iso2/kehoachbaoduongdinhky.php');
            exit;
        }
    }

    /**
     * Cập nhật trạng thái hoàn thành bảo dưỡng
     */
    public function updateHoanTat(): void
    {
        try {
            header('Content-Type: application/json; charset=UTF-8');
            
            $input = json_decode(file_get_contents('php://input'), true);
            $id = isset($input['id']) ? (int)$input['id'] : 0;
            $qui = isset($input['qui']) ? (int)$input['qui'] : 0;
            $hoantat = isset($input['hoantat']) ? (int)$input['hoantat'] : 0;
            
            if ($id <= 0 || $qui < 1 || $qui > 4) {
                echo json_encode(['success' => false, 'message' => 'Tham số không hợp lệ']);
                exit;
            }
            
            $column = "qui_{$qui}_hoantat";
            $sql = "UPDATE ke_hoach_bao_duong_dinh_ky_iso SET $column = :hoantat WHERE id = :id";
            $stmt = $this->db->prepare($sql);
            $stmt->execute([':hoantat' => $hoantat, ':id' => $id]);
            logBaoDuongActivity($this->db, 'UPDATE', $id, null, [
                'operation' => 'update_quarter', $column => $hoantat,
            ]);
            
            echo json_encode([
                'success' => true, 
                'message' => $hoantat ? 'Đã đánh dấu hoàn thành' : 'Đã bỏ đánh dấu'
            ]);
            
        } catch (Exception $e) {
            error_log("Error in updateHoanTat: " . $e->getMessage());
            echo json_encode(['success' => false, 'message' => 'Có lỗi xảy ra: ' . $e->getMessage()]);
        }
        exit;
    }

    /**
     * Cập nhật trạng thái hoàn thành nhiều quý cùng lúc
     */
    public function updateMultipleHoanTat(): void
    {
        try {
            header('Content-Type: application/json; charset=UTF-8');
            
            $input = json_decode(file_get_contents('php://input'), true);
            $id = isset($input['id']) ? (int)$input['id'] : 0;
            $quarters = isset($input['quarters']) ? $input['quarters'] : [];
            
            if ($id <= 0 || !is_array($quarters)) {
                echo json_encode(['success' => false, 'message' => 'Tham số không hợp lệ']);
                exit;
            }
            
            // Cập nhật tất cả 4 quý
            $sql = "UPDATE ke_hoach_bao_duong_dinh_ky_iso 
                    SET qui_1_hoantat = :q1, 
                        qui_2_hoantat = :q2, 
                        qui_3_hoantat = :q3, 
                        qui_4_hoantat = :q4 
                    WHERE id = :id";
            
            $stmt = $this->db->prepare($sql);
            $stmt->execute([
                ':q1' => isset($quarters['1']) ? (int)$quarters['1'] : 0,
                ':q2' => isset($quarters['2']) ? (int)$quarters['2'] : 0,
                ':q3' => isset($quarters['3']) ? (int)$quarters['3'] : 0,
                ':q4' => isset($quarters['4']) ? (int)$quarters['4'] : 0,
                ':id' => $id
            ]);
            logBaoDuongActivity($this->db, 'UPDATE', $id, null, [
                'operation' => 'update_quarters',
                'qui_1_hoantat' => (int)($quarters['1'] ?? 0),
                'qui_2_hoantat' => (int)($quarters['2'] ?? 0),
                'qui_3_hoantat' => (int)($quarters['3'] ?? 0),
                'qui_4_hoantat' => (int)($quarters['4'] ?? 0),
            ]);
            
            echo json_encode([
                'success' => true, 
                'message' => 'Đã cập nhật trạng thái hoàn thành'
            ]);
            
        } catch (Exception $e) {
            error_log("Error in updateMultipleHoanTat: " . $e->getMessage());
            echo json_encode(['success' => false, 'message' => 'Có lỗi xảy ra: ' . $e->getMessage()]);
        }
        exit;
    }

    /**
     * Cập nhật ID thiết bị
     */
    public function updateThietbiId(): void
    {
        try {
            header('Content-Type: application/json; charset=UTF-8');
            
            $input = json_decode(file_get_contents('php://input'), true);
            $kehoachId = isset($input['kehoach_id']) ? (int)$input['kehoach_id'] : 0;
            $thietbiId = isset($input['thietbi_id']) ? (int)$input['thietbi_id'] : 0;
            
            if ($kehoachId <= 0 || $thietbiId <= 0) {
                echo json_encode(['success' => false, 'message' => 'Tham số không hợp lệ']);
                exit;
            }
            
            // Kiểm tra thiết bị có tồn tại không
            $checkSql = "SELECT stt FROM thietbi_iso WHERE stt = :thietbi_id LIMIT 1";
            $checkStmt = $this->db->prepare($checkSql);
            $checkStmt->execute([':thietbi_id' => $thietbiId]);
            
            if (!$checkStmt->fetch()) {
                echo json_encode(['success' => false, 'message' => 'ID thiết bị không tồn tại trong hệ thống']);
                exit;
            }
            
            // Cập nhật thietbi_id
            $sql = "UPDATE ke_hoach_bao_duong_dinh_ky_iso 
                    SET thietbi_id = :thietbi_id 
                    WHERE id = :kehoach_id";
            
            $stmt = $this->db->prepare($sql);
            $stmt->execute([
                ':thietbi_id' => $thietbiId,
                ':kehoach_id' => $kehoachId
            ]);
            logBaoDuongActivity($this->db, 'UPDATE', $kehoachId, null, [
                'operation' => 'update_device', 'thietbi_id' => $thietbiId,
            ]);
            
            echo json_encode([
                'success' => true, 
                'message' => 'Đã cập nhật ID thiết bị'
            ]);
            
        } catch (Exception $e) {
            error_log("Error in updateThietbiId: " . $e->getMessage());
            echo json_encode(['success' => false, 'message' => 'Có lỗi xảy ra: ' . $e->getMessage()]);
        }
        exit;
    }

    public function updateHoSoId(): void
    {
        header('Content-Type: application/json; charset=UTF-8');
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            header('Allow: POST');
            http_response_code(405);
            echo json_encode(['success' => false, 'message' => 'Chỉ chấp nhận POST.']);
            return;
        }
        try {
            $input = json_decode(file_get_contents('php://input'), true, 512, JSON_THROW_ON_ERROR);
            $token = is_array($input) ? ($input['csrf'] ?? null) : null;
            if (!is_string($token) || empty($_SESSION['kehoach_hoso_csrf'])
                || !hash_equals($_SESSION['kehoach_hoso_csrf'], $token)) {
                http_response_code(403);
                echo json_encode(['success' => false, 'message' => 'Phiên xác nhận không hợp lệ. Hãy tải lại trang.']);
                return;
            }
            $planId = filter_var($input['kehoach_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $hosoId = filter_var($input['hososcbd_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($planId === false || $hosoId === false) {
                throw new InvalidArgumentException('ID kế hoạch và hososcbd_id phải là số nguyên dương.');
            }
            $this->linkHoSoId($planId, $hosoId);
            echo json_encode(['success' => true, 'message' => 'Đã liên kết hồ sơ.']);
        } catch (JsonException | InvalidArgumentException $e) {
            http_response_code(400);
            error_log('updateHoSoId rejected: ' . $e->getMessage());
            echo json_encode(['success' => false, 'message' => $e instanceof JsonException ? 'Dữ liệu JSON không hợp lệ.' : $e->getMessage()]);
        } catch (Throwable $e) {
            http_response_code(500);
            error_log('updateHoSoId failed: ' . $e->getMessage());
            echo json_encode(['success' => false, 'message' => 'Không lưu được liên kết. Hãy tải lại trang và kiểm tra hồ sơ có đang được sử dụng không.']);
        }
    }

    public function updateDoiExecution(): void
    {
        header('Content-Type: application/json; charset=UTF-8');
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            header('Allow: POST');
            http_response_code(405);
            echo json_encode(['success' => false, 'message' => 'Chỉ chấp nhận POST.']);
            return;
        }
        try {
            $input = json_decode(file_get_contents('php://input'), true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($input)) {
                throw new InvalidArgumentException('Dữ liệu gửi lên không hợp lệ.');
            }
            $token = $input['csrf'] ?? null;
            if (!is_string($token) || empty($_SESSION['kehoach_hoso_csrf'])
                || !hash_equals($_SESSION['kehoach_hoso_csrf'], $token)) {
                http_response_code(403);
                echo json_encode(['success' => false, 'message' => 'Phiên xác nhận không hợp lệ. Hãy tải lại trang.']);
                return;
            }
            $planId = filter_var($input['kehoach_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($planId === false) {
                throw new InvalidArgumentException('ID kế hoạch phải là số nguyên dương.');
            }
            $performedOn = $this->normalizeExecutionDate($input['ngay_thuc_hien'] ?? null, false);
            $endedOn = $this->normalizeExecutionDate($input['ngay_ket_thuc'] ?? null, true);
            if ($endedOn !== null && $endedOn < $performedOn) {
                throw new InvalidArgumentException('Ngày kết thúc không được trước ngày thực hiện.');
            }
            $personValue = $input['nguoi_thuc_hien'] ?? null;
            if (!is_string($personValue)) {
                throw new InvalidArgumentException('Người thực hiện không hợp lệ.');
            }
            $person = trim($personValue);
            if ($person === '' || mb_strlen($person, 'UTF-8') > 255) {
                throw new InvalidArgumentException('Người thực hiện là bắt buộc và không được vượt quá 255 ký tự.');
            }
            $conditionValue = $input['ttktafter'] ?? '';
            if (!is_string($conditionValue)) {
                throw new InvalidArgumentException('Tình trạng thiết bị sau bảo dưỡng không hợp lệ.');
            }
            $conditionAfter = trim($conditionValue);
            $allowedConditions = ['', 'Đạt', 'Hỏng', 'Chờ vật tư thay thế', 'Chưa kết luận', 'Đang sửa chữa', 'TTKTDB'];
            if (!in_array($conditionAfter, $allowedConditions, true)) {
                throw new InvalidArgumentException('Tình trạng thiết bị sau bảo dưỡng không hợp lệ.');
            }
            $noteValue = $input['ghichufinal'] ?? '';
            if (!is_string($noteValue)) {
                throw new InvalidArgumentException('Ghi chú không hợp lệ.');
            }
            $note = trim($noteValue);
            $pendingReview = $this->saveDoiExecution($planId, $performedOn, $endedOn, $person, $conditionAfter, $note);
            $message = $pendingReview
                ? 'Hồ sơ đã có ngày thực hiện. Yêu cầu sửa đổi đã được gửi đến admin để duyệt.'
                : 'Đã lưu thông tin bảo dưỡng hồ sơ đội.';
            echo json_encode([
                'success' => true,
                'pending_review' => $pendingReview,
                'message' => $message,
            ]);
        } catch (JsonException | InvalidArgumentException $e) {
            http_response_code(400);
            error_log('updateDoiExecution rejected: ' . $e->getMessage());
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        } catch (Throwable $e) {
            http_response_code(500);
            error_log('updateDoiExecution failed: ' . $e->getMessage());
            echo json_encode(['success' => false, 'message' => 'Không lưu được thông tin bảo dưỡng hồ sơ đội.']);
        }
    }

    private function normalizeExecutionDate(mixed $value, bool $nullable): ?string
    {
        if ($nullable && ($value === null || $value === '')) {
            return null;
        }
        if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            throw new InvalidArgumentException('Ngày thực hiện và ngày kết thúc phải đúng định dạng YYYY-MM-DD.');
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        $errors = DateTimeImmutable::getLastErrors();
        if ($date === false || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))
            || $date->format('Y-m-d') !== $value) {
            throw new InvalidArgumentException('Ngày thực hiện hoặc ngày kết thúc không hợp lệ.');
        }
        return $value;
    }

    private function saveDoiExecution(
        int $planId,
        string $performedOn,
        ?string $endedOn,
        string $person,
        string $conditionAfter = '',
        string $note = ''
    ): bool
    {
        $this->db->beginTransaction();
        try {
            $sql = "SELECT k.hososcbd_id, k.hososcbd_doi_id, k.nguon_hoso,
                           k.donvi_lam_chinh, k.nam, t.mavt, t.somay, t.model, t.madv,
                           h.ngayth AS dossier_ngayth, h.ngaykt AS dossier_ngaykt,
                           h.nguoi_thuc_hien_iso AS dossier_person,
                           h.ghichufinal AS dossier_note
                FROM ke_hoach_bao_duong_dinh_ky_iso k
                INNER JOIN thietbi_iso t ON t.stt = k.thietbi_id
                LEFT JOIN hososcbd_doi_iso h ON h.stt = k.hososcbd_doi_id
                WHERE k.id = :id
                  AND (k.nguon_hoso IS NULL OR k.nguon_hoso = 'hososcbd_doi_iso')";
            $params = [':id' => $planId];
            $this->applyDonViFilter($sql, $params, 'k');
            $stmt = $this->db->prepare($sql . ' FOR UPDATE');
            $stmt->execute($params);
            $plan = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$plan) {
                throw new InvalidArgumentException('Kế hoạch không tồn tại hoặc ngoài phạm vi đơn vị của bạn.');
            }

            if ($plan['hososcbd_id'] !== null) {
                throw new InvalidArgumentException('Chỉ tạo hồ sơ đội cho kế hoạch chưa liên kết hoặc đã chọn nguồn hososcbd_doi_iso.');
            }

            $dossierId = $plan['hososcbd_doi_id'];
            $endDate = $endedOn;
            if ($dossierId !== null) {
                $hasExistingDate = $this->hasExecutionDate($plan['dossier_ngayth'] ?? null)
                    || $this->hasExecutionDate($plan['dossier_ngaykt'] ?? null);
                if ($hasExistingDate && !$this->isAdmin()) {
                    $userId = (int)($_SESSION['user_id'] ?? 0);
                    $username = trim((string)($_SESSION['username'] ?? $_SESSION['user_name'] ?? ''));
                    if ($userId <= 0 || $username === '') {
                        throw new RuntimeException('Không xác định được người gửi yêu cầu duyệt.');
                    }
                    $this->db->prepare("DELETE FROM hososcbd_pending_edits
                        WHERE hososcbd_stt = :stt AND record_type = 'hososcbd_doi_iso'
                          AND user_id = :user_id AND status = 'pending'")
                        ->execute([':stt' => $dossierId, ':user_id' => $userId]);
                    $this->db->prepare("INSERT INTO hososcbd_pending_edits
                        (hososcbd_stt, record_type, user_id, username, data_json, status)
                        VALUES (:stt, 'hososcbd_doi_iso', :user_id, :username, :data, 'pending')")
                        ->execute([
                            ':stt' => $dossierId,
                            ':user_id' => $userId,
                            ':username' => $username,
                            ':data' => json_encode([
                                'ngayth' => $performedOn,
                                'ngaykt' => $endDate,
                                'nguoi_thuc_hien_iso' => $person,
                                'ttktafter' => $conditionAfter,
                                'ghichufinal' => $note,
                            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                        ]);
                    logBaoDuongActivity($this->db, 'UPDATE', $planId, [
                        'ngayth' => $plan['dossier_ngayth'], 'ngaykt' => $plan['dossier_ngaykt'],
                        'nguoi_thuc_hien_iso' => $plan['dossier_person'] ?? null,
                        'ghichufinal' => $plan['dossier_note'] ?? null,
                    ], [
                        'operation' => 'submit_review', 'status' => 'pending',
                        'pending_id' => (int)$this->db->lastInsertId(),
                        'hososcbd_doi_id' => $dossierId,
                        'ngayth' => $performedOn, 'ngaykt' => $endDate,
                        'nguoi_thuc_hien_iso' => $person, 'ttktafter' => $conditionAfter,
                        'ghichufinal' => $note,
                    ]);
                    $this->db->commit();
                    return true;
                }

                $stmt = $this->db->prepare('UPDATE hososcbd_doi_iso
                    SET ngayth = :ngayth, ngaykt = :ngaykt, nguoi_thuc_hien_iso = :nguoi_thuc_hien,
                        ttktafter = :ttktafter, ghichufinal = :ghichufinal
                    WHERE stt = :stt');
                $stmt->execute([
                    ':ngayth' => $performedOn,
                    ':ngaykt' => $endDate,
                    ':nguoi_thuc_hien' => $person,
                    ':ttktafter' => $conditionAfter,
                    ':ghichufinal' => $note,
                    ':stt' => $dossierId,
                ]);
            } else {
                if ($plan['nguon_hoso'] !== null && $plan['nguon_hoso'] !== 'hososcbd_doi_iso') {
                    throw new InvalidArgumentException('Kế hoạch đã chọn nguồn hồ sơ khác.');
                }
                if (trim((string)$plan['mavt']) === '' || trim((string)$plan['somay']) === ''
                    || trim((string)$plan['madv']) === '') {
                    throw new InvalidArgumentException('Thiết bị cần có mã vật tư, số máy và đơn vị để tạo hồ sơ đội.');
                }

                $year = (int)$plan['nam'];
                $phieu = sprintf('DOI-%04d-%08d', $year, $planId);
                $hoso = $phieu . '-1';
                $maql = $performedOn . '-' . trim((string)$plan['madv']) . '-' . $phieu;
                $stmt = $this->db->prepare('INSERT INTO hososcbd_doi_iso
                    (maql, phieu, hoso, ngayyc, madv, cv, mavt, somay, model,
                     ngayth, ngaykt, nguoi_thuc_hien_iso, ttktafter, ghichufinal)
                    VALUES
                    (:maql, :phieu, :hoso, :ngayyc, :madv, :cv, :mavt, :somay, :model,
                     :ngayth, :ngaykt, :nguoi_thuc_hien, :ttktafter, :ghichufinal)');
                $stmt->execute([
                    ':maql' => $maql,
                    ':phieu' => $phieu,
                    ':hoso' => $hoso,
                    ':ngayyc' => $performedOn,
                    ':madv' => trim((string)$plan['madv']),
                    ':cv' => 'BDDK',
                    ':mavt' => trim((string)$plan['mavt']),
                    ':somay' => trim((string)$plan['somay']),
                    ':model' => trim((string)($plan['model'] ?? '')),
                    ':ngayth' => $performedOn,
                    ':ngaykt' => $endDate,
                    ':nguoi_thuc_hien' => $person,
                    ':ttktafter' => $conditionAfter,
                    ':ghichufinal' => $note,
                ]);
                $dossierId = (int)$this->db->lastInsertId();
                if ($dossierId <= 0) {
                    throw new RuntimeException('Could not determine inserted team dossier ID');
                }

                $stmt = $this->db->prepare("UPDATE ke_hoach_bao_duong_dinh_ky_iso
                    SET hososcbd_doi_id = :dossier_id, nguon_hoso = 'hososcbd_doi_iso'
                    WHERE id = :plan_id
                      AND hososcbd_id IS NULL AND hososcbd_doi_id IS NULL
                      AND (nguon_hoso IS NULL OR nguon_hoso = 'hososcbd_doi_iso')");
                $stmt->execute([':dossier_id' => $dossierId, ':plan_id' => $planId]);
                if ($stmt->rowCount() !== 1) {
                    throw new RuntimeException('Plan source changed while creating team dossier');
                }
            }
            logBaoDuongActivity($this->db, 'UPDATE', $planId, [
                'hososcbd_doi_id' => $plan['hososcbd_doi_id'],
                'ngayth' => $plan['dossier_ngayth'] ?? null,
                'ngaykt' => $plan['dossier_ngaykt'] ?? null,
                'nguoi_thuc_hien_iso' => $plan['dossier_person'] ?? null,
                'ghichufinal' => $plan['dossier_note'] ?? null,
            ], [
                'operation' => 'save_execution', 'hososcbd_doi_id' => $dossierId,
                'nguon_hoso' => 'hososcbd_doi_iso',
                'ngayth' => $performedOn, 'ngaykt' => $endDate,
                'nguoi_thuc_hien_iso' => $person, 'ttktafter' => $conditionAfter,
                'ghichufinal' => $note,
            ]);
            markDoiExecutionQuarterComplete($this->db, (int)$dossierId, $performedOn);
            $this->db->commit();
            return false;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    private function hasExecutionDate(mixed $date): bool
    {
        return $date !== null && $date !== '' && $date !== '0000-00-00';
    }

    private function linkHoSoId(int $planId, int $hosoId): void
    {
        $this->db->beginTransaction();
        try {
            $sql = 'SELECT * FROM ke_hoach_bao_duong_dinh_ky_iso WHERE id = :id';
            $params = [':id' => $planId];
            $this->applyDonViFilter($sql, $params);
            $stmt = $this->db->prepare($sql . ' FOR UPDATE');
            $stmt->execute($params);
            $plan = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$plan) {
                throw new InvalidArgumentException('Kế hoạch không tồn tại hoặc ngoài phạm vi đơn vị của bạn.');
            }
            if ($plan['hososcbd_id'] !== null || $plan['hososcbd_doi_id'] !== null) {
                throw new InvalidArgumentException('Kế hoạch đã có liên kết hồ sơ, không được thay đổi.');
            }
            if ($plan['nguon_hoso'] !== null && $plan['nguon_hoso'] !== 'hososcbd_iso') {
                throw new InvalidArgumentException('Kế hoạch đã chọn nguồn hồ sơ khác hososcbd_iso.');
            }
            if (!in_array(strtoupper(trim((string)$plan['donvi_lam_chinh'])), ['CNM', 'RDNGA'], true)) {
                throw new InvalidArgumentException('Chỉ nhập hososcbd_id cho đơn vị làm chính CNM/RDNGA.');
            }
            $stmt = $this->db->prepare("SELECT h.stt FROM hososcbd_iso h
                WHERE h.stt = :hoso_id
                  AND EXISTS (SELECT 1 FROM thietbi_iso t WHERE t.stt = :thietbi_id
                    AND TRIM(t.mavt) <> '' AND TRIM(t.somay) <> ''
                    AND t.mavt = h.mavt AND t.somay = h.somay)
                FOR UPDATE");
            $stmt->execute([':hoso_id' => $hosoId, ':thietbi_id' => $plan['thietbi_id']]);
            if ($stmt->fetchColumn() === false) {
                throw new InvalidArgumentException('Hồ sơ không tồn tại hoặc không đúng mã vật tư/số máy của thiết bị.');
            }
            $stmt = $this->db->prepare('SELECT id FROM ke_hoach_bao_duong_dinh_ky_iso WHERE hososcbd_id = ?');
            $stmt->execute([$hosoId]);
            if ($stmt->fetchColumn() !== false) {
                throw new InvalidArgumentException('Hồ sơ đã được liên kết với kế hoạch khác.');
            }
            $stmt = $this->db->prepare('UPDATE ke_hoach_bao_duong_dinh_ky_iso             SET hososcbd_id = ?, nguon_hoso = \'hososcbd_iso\'
                            WHERE id = ? AND hososcbd_id IS NULL AND hososcbd_doi_id IS NULL
                              AND (nguon_hoso IS NULL OR nguon_hoso = \'hososcbd_iso\')');
            $stmt->execute([$hosoId, $planId]);
            if ($stmt->rowCount() !== 1) {
                throw new RuntimeException('Plan link changed during update');
            }
            logBaoDuongActivity($this->db, 'UPDATE', $planId, [
                'hososcbd_id' => $plan['hososcbd_id'], 'nguon_hoso' => $plan['nguon_hoso'],
            ], [
                'operation' => 'link_dossier', 'hososcbd_id' => $hosoId, 'nguon_hoso' => 'hososcbd_iso',
            ]);
            $this->db->commit();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Cập nhật đơn vị làm chính và đơn vị làm phụ
     */
    public function updateDonViFields(): void
    {
        try {
            header('Content-Type: application/json; charset=UTF-8');
            
            $input = json_decode(file_get_contents('php://input'), true);
            $kehoachId = isset($input['kehoach_id']) ? (int)$input['kehoach_id'] : 0;
            $donviLamChinh = isset($input['donvi_lam_chinh']) ? trim($input['donvi_lam_chinh']) : '';
            $donviLamPhu = isset($input['donvi_lam_phu']) ? trim($input['donvi_lam_phu']) : '';
            
            if ($kehoachId <= 0) {
                echo json_encode(['success' => false, 'message' => 'ID không hợp lệ']);
                exit;
            }
            
            // Cập nhật đơn vị
            $sql = "UPDATE ke_hoach_bao_duong_dinh_ky_iso 
                    SET donvi_lam_chinh = :donvi_lam_chinh,
                        donvi_lam_phu = :donvi_lam_phu
                    WHERE id = :kehoach_id";
            
            $stmt = $this->db->prepare($sql);
            $stmt->execute([
                ':donvi_lam_chinh' => $donviLamChinh,
                ':donvi_lam_phu' => $donviLamPhu,
                ':kehoach_id' => $kehoachId
            ]);
            logBaoDuongActivity($this->db, 'UPDATE', $kehoachId, null, [
                'operation' => 'update_units',
                'donvi_lam_chinh' => $donviLamChinh, 'donvi_lam_phu' => $donviLamPhu,
            ]);
            
            echo json_encode([
                'success' => true, 
                'message' => 'Đã cập nhật đơn vị'
            ]);
            
        } catch (Exception $e) {
            error_log("Error in updateDonViFields: " . $e->getMessage());
            echo json_encode(['success' => false, 'message' => 'Có lỗi xảy ra: ' . $e->getMessage()]);
        }
        exit;
    }

    /**
     * Xuất Excel
     */
    public function exportExcel(): void
    {
        try {
            $nam = isset($_GET['nam']) ? (int)$_GET['nam'] : (int)date('Y');
            $search = $_GET['search'] ?? '';
            $qui = isset($_GET['qui']) ? (int)$_GET['qui'] : 0;
            $nhomsc = $_GET['nhomsc'] ?? '';
            $trangthai = $_GET['trangthai'] ?? '';
            $sapxep = trim((string)($_GET['sapxep'] ?? '')) ?: 'qui_tangdan';
            $thietbi_id_filter = $_GET['thietbi_id_filter'] ?? '';
            $items = $this->getAll($nam, $search, $qui, $nhomsc, $trangthai, $sapxep, 0, $thietbi_id_filter);

            $spreadsheet = new Spreadsheet();
            $sheet = $spreadsheet->getActiveSheet();

            // Title
            $sheet->setCellValue('A1', 'KẾ HOẠCH BẢO DƯỠNG THIẾT BỊ ĐỊNH KỲ NĂM ' . $nam);
            $sheet->mergeCells('A1:K1');
            $titleStyle = [
                'font' => [
                    'name' => 'Times New Roman',
                    'bold' => true,
                    'size' => 14,
                    'color' => ['rgb' => '1F4E78']
                ],
                'alignment' => [
                    'horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER,
                    'vertical' => \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER
                ]
            ];
            $sheet->getStyle('A1:K1')->applyFromArray($titleStyle);
            $sheet->getRowDimension(1)->setRowHeight(25);

            // Note/Legend
            $sheet->setCellValue('A2', 'Ghi chú: Ô màu xanh nhạt = Theo kế hoạch;   ✓ = Đã thực hiện');
            $sheet->mergeCells('A2:K2');
            $noteStyle = [
                'font' => [
                    'italic' => true,
                    'size' => 10,
                    'color' => ['rgb' => '555555']
                ],
                'alignment' => [
                    'horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_LEFT,
                    'vertical' => \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER
                ]
            ];
            $sheet->getStyle('A2:K2')->applyFromArray($noteStyle);
            $sheet->getRowDimension(2)->setRowHeight(18);

            // Header
            $sheet->setCellValue('A3', 'STT');
            $sheet->setCellValue('B3', 'Tên thiết bị');
            $sheet->setCellValue('C3', 'Số S/N');
            $sheet->setCellValue('D3', 'Nhóm SC');
            $sheet->setCellValue('E3', 'Quí 1');
            $sheet->setCellValue('F3', 'Quí 2');
            $sheet->setCellValue('G3', 'Quí 3');
            $sheet->setCellValue('H3', 'Quí 4');
            $sheet->setCellValue('I3', 'Đơn vị làm chính');
            $sheet->setCellValue('J3', 'Đơn vị làm phụ');
            $sheet->setCellValue('K3', 'Ghi chú');

            // Style header
            $headerStyle = [
                'font' => ['bold' => true],
                'fill' => [
                    'fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,
                    'startColor' => ['rgb' => 'E0E0E0']
                ],
                'alignment' => [
                    'horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER,
                    'vertical' => \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER
                ]
            ];
            $sheet->getStyle('A3:K3')->applyFromArray($headerStyle);

            // Data
            $row = 4;
            foreach ($items as $index => $item) {
                $sheet->setCellValue('A' . $row, !empty($item['thietbi_id']) ? $item['thietbi_id'] : ($index + 1));
                $sheet->setCellValue('B' . $row, $item['ten_thietbi']);
                $sheet->setCellValue('C' . $row, $item['so_serial']);
                $sheet->setCellValue('D' . $row, $item['nhomsc'] ?? '');
                
                // Quý 1: nếu hoàn thành thì in ✓, nếu không và không phải TO thì in giá trị, nếu là TO thì để trống
                if (!empty($item['qui_1_hoantat'])) {
                    $sheet->setCellValue('E' . $row, '✓');
                } elseif (strtoupper(trim($item['qui_1'] ?? '')) !== 'TO') {
                    $sheet->setCellValue('E' . $row, $item['qui_1']);
                }
                
                // Quý 2
                if (!empty($item['qui_2_hoantat'])) {
                    $sheet->setCellValue('F' . $row, '✓');
                } elseif (strtoupper(trim($item['qui_2'] ?? '')) !== 'TO') {
                    $sheet->setCellValue('F' . $row, $item['qui_2']);
                }
                
                // Quý 3
                if (!empty($item['qui_3_hoantat'])) {
                    $sheet->setCellValue('G' . $row, '✓');
                } elseif (strtoupper(trim($item['qui_3'] ?? '')) !== 'TO') {
                    $sheet->setCellValue('G' . $row, $item['qui_3']);
                }
                
                // Quý 4
                if (!empty($item['qui_4_hoantat'])) {
                    $sheet->setCellValue('H' . $row, '✓');
                } elseif (strtoupper(trim($item['qui_4'] ?? '')) !== 'TO') {
                    $sheet->setCellValue('H' . $row, $item['qui_4']);
                }
                
                $sheet->setCellValue('I' . $row, $item['donvi_lam_chinh'] ?? '');
                $sheet->setCellValue('J' . $row, $item['donvi_lam_phu'] ?? '');
                $sheet->setCellValue('K' . $row, $item['ghi_chu']);
                
                // Tô màu xanh cho các ô có giá trị "TO" trong database
                $quiColumns = ['E' => 'qui_1', 'F' => 'qui_2', 'G' => 'qui_3', 'H' => 'qui_4'];
                foreach ($quiColumns as $col => $field) {
                    if (strtoupper(trim($item[$field] ?? '')) === 'TO') {
                        $sheet->getStyle($col . $row)->getFill()
                            ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
                            ->getStartColor()->setRGB('C6EFCE'); // Màu xanh lá nhạt
                    }
                }
                
                $row++;
            }

            // Add borders to table
            $lastRow = $row - 1;
            $borderStyle = [
                'borders' => [
                    'allBorders' => [
                        'borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN,
                        'color' => ['rgb' => '000000']
                    ]
                ]
            ];
            $sheet->getStyle('A3:K' . $lastRow)->applyFromArray($borderStyle);

            // Auto width
            foreach (range('A', 'K') as $col) {
                $sheet->getColumnDimension($col)->setAutoSize(true);
            }

            // Output
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment;filename="KeHoachBaoDuong_' . $nam . '.xlsx"');
            header('Cache-Control: max-age=0');

            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
            exit;

        } catch (Exception $e) {
            error_log("Error in exportExcel: " . $e->getMessage());
            $_SESSION['error'] = 'Có lỗi xảy ra khi xuất Excel';
            header('Location: /iso2/kehoachbaoduongdinhky.php');
            exit;
        }
    }

    /**
     * Lấy danh sách kế hoạch
     */
    private function getAll(int $nam, string $search = '', int $qui = 0, string $nhomsc = '', string $trangthai = '', string $sapxep = '', int $thietbi_id = 0, string $thietbi_id_filter = '', int $limit = 0, int $offset = 0): array
    {
        $sql = "SELECT * FROM ke_hoach_bao_duong_dinh_ky_iso WHERE nam = :nam";
        $params = [':nam' => $nam];
        $this->applyDonViFilter($sql, $params);
        $this->applyDonViChinhFilter($sql, $params);
        $this->applyDonViPhuFilter($sql, $params);

        // Lọc theo thiết bị ID cụ thể
        if ($thietbi_id > 0) {
            $sql .= " AND thietbi_id = :thietbi_id";
            $params[':thietbi_id'] = $thietbi_id;
        }
        
        // Lọc theo trạng thái thiết bị ID (null/not null)
        if ($thietbi_id_filter === 'null') {
            $sql .= " AND (thietbi_id IS NULL OR thietbi_id = 0)";
        } elseif ($thietbi_id_filter === 'notnull') {
            $sql .= " AND thietbi_id IS NOT NULL AND thietbi_id > 0";
        }

        if (!empty($search)) {
            $search = trim($search);
            if (ctype_digit($search)) {
                $sql .= " AND (ten_thietbi LIKE :search1 OR so_serial LIKE :search2 OR CAST(id AS CHAR) LIKE :search3 OR CAST(thietbi_id AS CHAR) LIKE :search4)";
                $params[':search1'] = '%' . $search . '%';
                $params[':search2'] = '%' . $search . '%';
                $params[':search3'] = '%' . $search . '%';
                $params[':search4'] = '%' . $search . '%';
            } else {
                $sql .= " AND (ten_thietbi LIKE :search1 OR so_serial LIKE :search2)";
                $params[':search1'] = '%' . $search . '%';
                $params[':search2'] = '%' . $search . '%';
            }
        }

        // Lọc theo quý
        if ($qui > 0 && $qui <= 4) {
            $quiColumn = 'qui_' . $qui;
            $sql .= " AND $quiColumn IS NOT NULL AND $quiColumn != ''";
        }

        // Lọc theo nhóm sửa chữa
        if (!empty($nhomsc)) {
            if ($nhomsc === 'CNC+RDNGA') {
                $sql .= " AND nhomsc IN ('CNC', 'RDNGA')";
            } elseif (in_array($nhomsc, ['RDNGA', 'CNC', 'KTKT', 'TV'])) {
                $sql .= " AND nhomsc = :nhomsc";
                $params[':nhomsc'] = $nhomsc;
            }
        }

        // Lọc theo trạng thái hoàn thành
        if (!empty($trangthai)) {
            if ($trangthai === 'hoantat') {
                // Đã hoàn thành: ít nhất 1 quý đã hoàn thành
                $sql .= " AND (qui_1_hoantat = 1 OR qui_2_hoantat = 1 OR qui_3_hoantat = 1 OR qui_4_hoantat = 1)";
            } elseif ($trangthai === 'chuahoantat') {
                // Chưa hoàn thành: tất cả quý chưa hoàn thành
                $sql .= " AND (qui_1_hoantat = 0 OR qui_1_hoantat IS NULL)";
                $sql .= " AND (qui_2_hoantat = 0 OR qui_2_hoantat IS NULL)";
                $sql .= " AND (qui_3_hoantat = 0 OR qui_3_hoantat IS NULL)";
                $sql .= " AND (qui_4_hoantat = 0 OR qui_4_hoantat IS NULL)";
            } elseif ($trangthai === 'qui_hoantat' && $qui > 0 && $qui <= 4) {
                // Quý cụ thể đã hoàn thành
                $sql .= " AND qui_{$qui}_hoantat = 1";
            }
        }

        // Sắp xếp theo quý tăng dần: ưu tiên thiết bị có quý sớm nhất, đã hoàn thành lên trên
        if (!empty($sapxep) && $sapxep === 'qui_tangdan') {
            // Tìm quý đầu tiên có dữ liệu và trạng thái hoàn thành của quý đó
            $sql .= " ORDER BY 
                CASE 
                    WHEN qui_1 IS NOT NULL AND qui_1 != '' THEN 1
                    WHEN qui_2 IS NOT NULL AND qui_2 != '' THEN 2
                    WHEN qui_3 IS NOT NULL AND qui_3 != '' THEN 3
                    WHEN qui_4 IS NOT NULL AND qui_4 != '' THEN 4
                    ELSE 5
                END ASC,
                CASE 
                    WHEN qui_1 IS NOT NULL AND qui_1 != '' THEN qui_1_hoantat
                    WHEN qui_2 IS NOT NULL AND qui_2 != '' THEN qui_2_hoantat
                    WHEN qui_3 IS NOT NULL AND qui_3 != '' THEN qui_3_hoantat
                    WHEN qui_4 IS NOT NULL AND qui_4 != '' THEN qui_4_hoantat
                    ELSE 0
                END DESC,
                id ASC";
        } else {
            $sql .= " ORDER BY id ASC";
        }

        if ($limit > 0) {
            $sql .= " LIMIT :limit OFFSET :offset";
            $params[':limit'] = $limit;
            $params[':offset'] = $offset;
        }

        $stmt = $this->db->prepare($sql);
        if ($limit > 0) {
            // Bind integer params explicitly để tránh PDO truyền string
            foreach ($params as $key => $value) {
                if ($key === ':limit' || $key === ':offset') {
                    $stmt->bindValue($key, $value, PDO::PARAM_INT);
                } else {
                    $stmt->bindValue($key, $value);
                }
            }
            $stmt->execute();
        } else {
            $stmt->execute($params);
        }

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Đếm tổng số bản ghi theo điều kiện lọc (dùng cho phân trang)
     */
    private function countAll(int $nam, string $search = '', int $qui = 0, string $nhomsc = '', string $trangthai = '', int $thietbi_id = 0, string $thietbi_id_filter = ''): int
    {
        $sql = "SELECT COUNT(*) FROM ke_hoach_bao_duong_dinh_ky_iso WHERE nam = :nam";
        $params = [':nam' => $nam];
        $this->applyDonViFilter($sql, $params);
        $this->applyDonViChinhFilter($sql, $params);
        $this->applyDonViPhuFilter($sql, $params);

        if ($thietbi_id > 0) {
            $sql .= " AND thietbi_id = :thietbi_id";
            $params[':thietbi_id'] = $thietbi_id;
        }
        if ($thietbi_id_filter === 'null') {
            $sql .= " AND (thietbi_id IS NULL OR thietbi_id = 0)";
        } elseif ($thietbi_id_filter === 'notnull') {
            $sql .= " AND thietbi_id IS NOT NULL AND thietbi_id > 0";
        }
        if (!empty($search)) {
            $search = trim($search);
            if (ctype_digit($search)) {
                $sql .= " AND (ten_thietbi LIKE :search1 OR so_serial LIKE :search2 OR CAST(id AS CHAR) LIKE :search3 OR CAST(thietbi_id AS CHAR) LIKE :search4)";
                $params[':search1'] = '%' . $search . '%';
                $params[':search2'] = '%' . $search . '%';
                $params[':search3'] = '%' . $search . '%';
                $params[':search4'] = '%' . $search . '%';
            } else {
                $sql .= " AND (ten_thietbi LIKE :search1 OR so_serial LIKE :search2)";
                $params[':search1'] = '%' . $search . '%';
                $params[':search2'] = '%' . $search . '%';
            }
        }
        if ($qui > 0 && $qui <= 4) {
            $quiColumn = 'qui_' . $qui;
            $sql .= " AND $quiColumn IS NOT NULL AND $quiColumn != ''";
        }
        if (!empty($nhomsc)) {
            if ($nhomsc === 'CNC+RDNGA') {
                $sql .= " AND nhomsc IN ('CNC', 'RDNGA')";
            } elseif (in_array($nhomsc, ['RDNGA', 'CNC', 'KTKT', 'TV'])) {
                $sql .= " AND nhomsc = :nhomsc";
                $params[':nhomsc'] = $nhomsc;
            }
        }
        if (!empty($trangthai)) {
            if ($trangthai === 'hoantat') {
                $sql .= " AND (qui_1_hoantat = 1 OR qui_2_hoantat = 1 OR qui_3_hoantat = 1 OR qui_4_hoantat = 1)";
            } elseif ($trangthai === 'chuahoantat') {
                $sql .= " AND (qui_1_hoantat = 0 OR qui_1_hoantat IS NULL)";
                $sql .= " AND (qui_2_hoantat = 0 OR qui_2_hoantat IS NULL)";
                $sql .= " AND (qui_3_hoantat = 0 OR qui_3_hoantat IS NULL)";
                $sql .= " AND (qui_4_hoantat = 0 OR qui_4_hoantat IS NULL)";
            }
        }

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return (int)$stmt->fetchColumn();
    }

    /**
     * Đếm số thiết bị theo từng quý cho thống kê tổng quan
     */
    private function getQuiStats(int $nam, string $search = '', int $qui = 0, string $nhomsc = '', string $trangthai = '', int $thietbi_id = 0, string $thietbi_id_filter = ''): array
    {
        // Dùng lại bộ lọc của countAll nhưng đếm theo từng quý
        $baseWhere = "WHERE nam = :nam";
        $params = [':nam' => $nam];
        $this->applyDonViFilter($baseWhere, $params);
        $this->applyDonViChinhFilter($baseWhere, $params);
        $this->applyDonViPhuFilter($baseWhere, $params);

        if ($thietbi_id > 0) {
            $baseWhere .=  " AND thietbi_id = :thietbi_id";
            $params[':thietbi_id'] = $thietbi_id;
        }
        if ($thietbi_id_filter === 'null') {
            $baseWhere .= " AND (thietbi_id IS NULL OR thietbi_id = 0)";
        } elseif ($thietbi_id_filter === 'notnull') {
            $baseWhere .= " AND thietbi_id IS NOT NULL AND thietbi_id > 0";
        }
        if (!empty($search)) {
            $search = trim($search);
            if (ctype_digit($search)) {
                $baseWhere .= " AND (ten_thietbi LIKE :search1 OR so_serial LIKE :search2 OR CAST(id AS CHAR) LIKE :search3 OR CAST(thietbi_id AS CHAR) LIKE :search4)";
                $params[':search1'] = '%' . $search . '%';
                $params[':search2'] = '%' . $search . '%';
                $params[':search3'] = '%' . $search . '%';
                $params[':search4'] = '%' . $search . '%';
            } else {
                $baseWhere .= " AND (ten_thietbi LIKE :search1 OR so_serial LIKE :search2)";
                $params[':search1'] = '%' . $search . '%';
                $params[':search2'] = '%' . $search . '%';
            }
        }
        if ($qui > 0 && $qui <= 4) {
            $quiColumn = 'qui_' . $qui;
            $baseWhere .= " AND $quiColumn IS NOT NULL AND $quiColumn != ''";
        }
        if (!empty($nhomsc)) {
            if ($nhomsc === 'CNC+RDNGA') {
                $baseWhere .= " AND nhomsc IN ('CNC', 'RDNGA')";
            } elseif (in_array($nhomsc, ['RDNGA', 'CNC', 'KTKT', 'TV'])) {
                $baseWhere .= " AND nhomsc = :nhomsc";
                $params[':nhomsc'] = $nhomsc;
            }
        }
        if (!empty($trangthai)) {
            if ($trangthai === 'hoantat') {
                $baseWhere .= " AND (qui_1_hoantat = 1 OR qui_2_hoantat = 1 OR qui_3_hoantat = 1 OR qui_4_hoantat = 1)";
            } elseif ($trangthai === 'chuahoantat') {
                $baseWhere .= " AND (qui_1_hoantat = 0 OR qui_1_hoantat IS NULL)";
                $baseWhere .= " AND (qui_2_hoantat = 0 OR qui_2_hoantat IS NULL)";
                $baseWhere .= " AND (qui_3_hoantat = 0 OR qui_3_hoantat IS NULL)";
                $baseWhere .= " AND (qui_4_hoantat = 0 OR qui_4_hoantat IS NULL)";
            }
        }

        $sql = "SELECT 
            SUM(CASE WHEN qui_1 IS NOT NULL AND qui_1 != '' THEN 1 ELSE 0 END) AS qui_1,
            SUM(CASE WHEN qui_2 IS NOT NULL AND qui_2 != '' THEN 1 ELSE 0 END) AS qui_2,
            SUM(CASE WHEN qui_3 IS NOT NULL AND qui_3 != '' THEN 1 ELSE 0 END) AS qui_3,
            SUM(CASE WHEN qui_4 IS NOT NULL AND qui_4 != '' THEN 1 ELSE 0 END) AS qui_4
            FROM ke_hoach_bao_duong_dinh_ky_iso $baseWhere";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return [
            'qui_1' => (int)($row['qui_1'] ?? 0),
            'qui_2' => (int)($row['qui_2'] ?? 0),
            'qui_3' => (int)($row['qui_3'] ?? 0),
            'qui_4' => (int)($row['qui_4'] ?? 0),
        ];
    }

    /**
     * API: Lấy danh sách thiết bị từ thietbi_iso để thêm vào kế hoạch
     */
    public function getThietbiIsoList(): void
    {
        try {
            header('Content-Type: application/json; charset=UTF-8');

            $nam = isset($_GET['nam']) ? (int)$_GET['nam'] : (int)date('Y');
            $search = trim($_GET['search'] ?? '');

            // Lấy danh sách stt đã có trong kế hoạch
            $existingSql = "SELECT thietbi_id FROM ke_hoach_bao_duong_dinh_ky_iso WHERE nam = :nam AND thietbi_id IS NOT NULL AND thietbi_id > 0";
            $existingStmt = $this->db->prepare($existingSql);
            $existingStmt->execute([':nam' => $nam]);
            $existingIds = $existingStmt->fetchAll(PDO::FETCH_COLUMN);

            $sql = "SELECT t.stt, t.mavt, t.tenvt, t.somay, t.model, t.madv FROM thietbi_iso t WHERE 1=1";
            $params = [];

            if (!$this->isAdmin()) {
                $scope = $this->getMadvScope();
                if (empty($scope)) {
                    $sql .= " AND 1 = 0";
                } else {
                    $in = [];
                    foreach ($scope as $i => $value) {
                        $in[] = ':user_madv' . $i;
                        $params[':user_madv' . $i] = $value;
                    }
                    $sql .= " AND TRIM(t.madv) IN (" . implode(',', $in) . ")";
                }
            }

            if (!empty($search)) {
                $sql .= " AND (t.tenvt LIKE :s1 OR t.mavt LIKE :s2 OR t.somay LIKE :s3 OR t.model LIKE :s4)";
                $params[':s1'] = '%' . $search . '%';
                $params[':s2'] = '%' . $search . '%';
                $params[':s3'] = '%' . $search . '%';
                $params[':s4'] = '%' . $search . '%';
            }

            $sql .= " ORDER BY t.tenvt ASC";

            $stmt = $this->db->prepare($sql);
            $stmt->execute($params);
            $devices = $stmt->fetchAll(PDO::FETCH_ASSOC);

            // Đánh dấu thiết bị đã có trong kế hoạch
            foreach ($devices as &$device) {
                $device['in_kehoach'] = in_array((int)$device['stt'], array_map('intval', $existingIds));
            }

            echo json_encode(['success' => true, 'data' => $devices]);
        } catch (Exception $e) {
            error_log("Error in getThietbiIsoList: " . $e->getMessage());
            echo json_encode(['success' => false, 'message' => 'Có lỗi xảy ra: ' . $e->getMessage()]);
        }
        exit;
    }

    /**
     * Thêm thiết bị từ thietbi_iso vào kế hoạch bảo dưỡng
     */
    public function addThietbiToKeHoach(): void
    {
        try {
            header('Content-Type: application/json; charset=UTF-8');

            $input = json_decode(file_get_contents('php://input'), true);
            $nam = isset($input['nam']) ? (int)$input['nam'] : 0;
            $thietbiIds = isset($input['thietbi_ids']) && is_array($input['thietbi_ids']) ? $input['thietbi_ids'] : [];
            $nhomsc = trim($input['nhomsc'] ?? '');

            if ($nam <= 0 || empty($thietbiIds)) {
                echo json_encode(['success' => false, 'message' => 'Tham số không hợp lệ']);
                exit;
            }

            // Lấy thông tin thiết bị từ thietbi_iso
            $placeholders = implode(',', array_fill(0, count($thietbiIds), '?'));
            $sql = "SELECT stt, tenvt, somay FROM thietbi_iso WHERE stt IN ($placeholders)";
            $sqlParams = array_map('intval', $thietbiIds);
            if (!$this->isAdmin()) {
                $scope = $this->getMadvScope();
                if (empty($scope)) {
                    $sql .= " AND 1 = 0";
                } else {
                    $sql .= " AND TRIM(madv) IN (" . implode(',', array_fill(0, count($scope), '?')) . ")";
                    array_push($sqlParams, ...$scope);
                }
            }
            $stmt = $this->db->prepare($sql);
            $stmt->execute($sqlParams);
            $devices = $stmt->fetchAll(PDO::FETCH_ASSOC);

            if (empty($devices)) {
                echo json_encode(['success' => false, 'message' => 'Không tìm thấy thiết bị']);
                exit;
            }

            // Kiểm tra thiết bị nào đã có trong kế hoạch năm này
            $existingSql = "SELECT thietbi_id FROM ke_hoach_bao_duong_dinh_ky_iso WHERE nam = ? AND thietbi_id IN ($placeholders)";
            $existingStmt = $this->db->prepare($existingSql);
            $existingStmt->execute(array_merge([$nam], array_map('intval', $thietbiIds)));
            $alreadyInPlan = array_map('intval', $existingStmt->fetchAll(PDO::FETCH_COLUMN));

            $insertSql = "INSERT INTO ke_hoach_bao_duong_dinh_ky_iso 
                          (thietbi_id, nam, ten_thietbi, so_serial, nhomsc, qui_1, qui_2, qui_3, qui_4, donvi_lam_chinh, donvi_lam_phu, ghi_chu, created_by)
                          VALUES (:thietbi_id, :nam, :ten_thietbi, :so_serial, :nhomsc, '', '', '', '', '', '', '', :created_by)";
            $insertStmt = $this->db->prepare($insertSql);

            $added = 0;
            $skipped = 0;

            $this->db->beginTransaction();
            foreach ($devices as $device) {
                $stt = (int)$device['stt'];
                if (in_array($stt, $alreadyInPlan)) {
                    $skipped++;
                    continue;
                }
                $insertStmt->execute([
                    ':thietbi_id' => $stt,
                    ':nam' => $nam,
                    ':ten_thietbi' => $device['tenvt'],
                    ':so_serial' => $device['somay'] ?? '',
                    ':nhomsc' => $nhomsc,
                    ':created_by' => $_SESSION['user']['username'] ?? 'system'
                ]);
                logBaoDuongActivity($this->db, 'INSERT', (int)$this->db->lastInsertId(), null, [
                    'operation' => 'add_device', 'thietbi_id' => $stt, 'nam' => $nam,
                    'ten_thietbi' => $device['tenvt'], 'so_serial' => $device['somay'] ?? '',
                    'nhomsc' => $nhomsc,
                ]);
                $added++;
            }
            $this->db->commit();

            $message = "Đã thêm $added thiết bị vào kế hoạch năm $nam.";
            if ($skipped > 0) {
                $message .= " Bỏ qua $skipped thiết bị đã có trong kế hoạch.";
            }

            echo json_encode(['success' => true, 'message' => $message, 'added' => $added, 'skipped' => $skipped]);
        } catch (Exception $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            error_log("Error in addThietbiToKeHoach: " . $e->getMessage());
            echo json_encode(['success' => false, 'message' => 'Có lỗi xảy ra: ' . $e->getMessage()]);
        }
        exit;
    }

    /**
     * Lấy danh sách các năm có dữ liệu
     */
    private function getAvailableYears(): array
    {
        $sql = "SELECT DISTINCT nam FROM ke_hoach_bao_duong_dinh_ky_iso ORDER BY nam DESC";
        $stmt = $this->db->query($sql);
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    /**
     * Các giá trị ĐV chính đang có trong dữ liệu của năm (DVLTH gộp vào ĐVLTH; CNM, RDNGA gộp vào XSCTBĐVL)
     */
    private function getAvailableDonViChinh(int $nam, string $column = 'donvi_lam_chinh'): array
    {
        if (!in_array($column, ['donvi_lam_chinh', 'donvi_lam_phu'], true)) {
            $column = 'donvi_lam_chinh';
        }
        $sql = "SELECT DISTINCT TRIM($column) FROM ke_hoach_bao_duong_dinh_ky_iso
                WHERE nam = :nam AND $column IS NOT NULL AND TRIM($column) <> ''";
        $params = [':nam' => $nam];
        $this->applyDonViFilter($sql, $params);
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $values = [];
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $value) {
            if ($value === 'DVLTH') {
                $value = 'ĐVLTH';
            } elseif (in_array(mb_strtoupper($value, 'UTF-8'), ['CNM', 'RDNGA', 'XSCTBDVL'], true)) {
                $value = 'XSCTBĐVL';
            }
            $values[] = $value;
        }
        $values = array_values(array_unique($values));
        sort($values, SORT_NATURAL | SORT_FLAG_CASE);
        return $values;
    }

    private function getStatisticsQuarter(): string
    {
        $currentQuarter = (string)(int)ceil((int)date('n') / 3);
        $quarter = $_GET['qui'] ?? $currentQuarter;
        return in_array($quarter, ['1', '2', '3', '4'], true) ? $quarter : $currentQuarter;
    }

    /**
     * Thống kê bảo dưỡng định kỳ
     */
    public function thongke(): void
    {
        try {
            $nam = isset($_GET['nam']) ? (int)$_GET['nam'] : (int)date('Y');
            $search = $_GET['search'] ?? '';
            $nhomsc = $_GET['nhomsc'] ?? '';
            $qui = $this->getStatisticsQuarter();
            $_GET['qui'] = $qui;
            
            $availableYears = $this->getAvailableYears();
            
            if (empty($availableYears)) {
                $availableYears = [(int)date('Y')];
            }
            $donviChinhOptions = $this->getAvailableDonViChinh($nam);
            $donviPhuOptions = $this->getAvailableDonViChinh($nam, 'donvi_lam_phu');
            $statistics = $this->getStatistics($nam, $search, $nhomsc, $qui);
            
            require_once __DIR__ . '/../views/kehoachbaoduongdinhky/thongke.php';
        } catch (Exception $e) {
            error_log("Error in KeHoachBaoDuongDinhKyController::thongke: " . $e->getMessage());
            $_SESSION['error'] = 'Có lỗi xảy ra khi tải thống kê';
            header('Location: /iso2/kehoachbaoduongdinhky.php');
            exit;
        }
    }

    public function inThongKe(): void
    {
        try {
            $nam = isset($_GET['nam']) ? (int)$_GET['nam'] : (int)date('Y');
            $search = $_GET['search'] ?? '';
            $nhomsc = $_GET['nhomsc'] ?? '';
            $qui = $this->getStatisticsQuarter();
            $statistics = $this->getStatistics($nam, $search, $nhomsc, $qui);

            $plans = [];
            foreach ($statistics['details'] as $group) {
                foreach ($group as $plan) {
                    $plans[] = $plan;
                }
            }
            usort($plans, static function (array $a, array $b): int {
                return (int)$a['id'] <=> (int)$b['id'];
            });

            $plansWithExecution = [];
            foreach (array_chunk($plans, 500) as $chunk) {
                foreach ($this->loadHoSoExecutionInfo($chunk) as $plan) {
                    $plansWithExecution[] = $plan;
                }
            }
            $report = buildBaoDuongReport($plansWithExecution, (int)$qui);

            $donviChinh = $this->getDonViChinhLabel();
            $donviPhu = $this->getDonViPhuLabel();
            if ($this->isAdmin()) {
                $reportUnit = $donviChinh !== '' ? $donviChinh : 'Tất cả bộ phận';
                if ($donviPhu !== '') {
                    $reportUnit .= ' - Bộ phận thực hiện phụ: ' . $donviPhu;
                }
            } else {
                $scope = $this->getMadvScope();
                $reportUnit = $scope === [] ? 'Chưa xác định' : implode(', ', $scope);
                if ($donviChinh !== '') {
                    $reportUnit .= ' - Bộ phận thực hiện chính: ' . $donviChinh;
                }
                if ($donviPhu !== '') {
                    $reportUnit .= ' - Bộ phận thực hiện phụ: ' . $donviPhu;
                }
            }

            require __DIR__ . '/../views/kehoachbaoduongdinhky/print_thongke.php';
        } catch (Exception $e) {
            error_log('Error in KeHoachBaoDuongDinhKyController::inThongKe: ' . $e->getMessage());
            http_response_code(500);
            echo '<!doctype html><html lang="vi"><meta charset="utf-8"><title>Lỗi in báo cáo</title>'
                . '<body><h1>Không tải được báo cáo bảo dưỡng</h1>'
                . '<p>Vui lòng kiểm tra nhật ký lỗi máy chủ và thử lại.</p></body></html>';
        }
    }

    /**
     * Lấy thống kê bảo dưỡng theo năm
     */
    private function getStatistics(int $nam, string $search = '', string $nhomsc = '', string $qui = ''): array
    {
        // Lấy tất cả kế hoạch theo năm với bộ lọc
        $plans = $this->getAll($nam, $search, 0, $nhomsc, '', '', 0, '');
        
        // Logic khác nhau khi có chọn quý cụ thể
        if (!empty($qui) && in_array($qui, ['1', '2', '3', '4'])) {
            // LOGIC CỘNG DỒN: Q2 = 6 tháng đầu (Q1+Q2), Q3 = 9 tháng đầu (Q1+Q2+Q3), Q4 = cả năm
            $quiInt = (int)$qui;
            // Danh sách các quý trong phạm vi thống kê (cộng dồn từ Q1 đến quý được chọn)
            $quiRange = range(1, $quiInt);

            // Lọc các thiết bị có kế hoạch trong bất kỳ quý nào thuộc phạm vi
            $plans = array_filter($plans, function($plan) use ($quiRange) {
                foreach ($quiRange as $q) {
                    if (!empty($plan['qui_' . $q]) && trim($plan['qui_' . $q]) !== '') {
                        return true;
                    }
                }
                return false;
            });

            $statistics = [
                'da_hoan_thanh' => [],      // Hoàn thành trong phạm vi quý
                'truoc_han' => [],          // (không dùng trong logic cộng dồn)
                'sau_han' => [],            // Hoàn thành sau phạm vi quý
                'chua_hoan_thanh' => []     // Chưa hoàn thành trong phạm vi
            ];

            $completedCount = 0;

            // Đếm riêng cho tính % (chỉ CNM và RDNGA)
            $totalForPercent = 0;
            $completedForPercent = 0;

            foreach ($plans as $plan) {
                // Hoàn thành nếu có bất kỳ quý nào trong phạm vi đã được đánh dấu hoantat
                $isCompletedInRange = false;
                foreach ($quiRange as $q) {
                    if (!empty($plan['qui_' . $q . '_hoantat'])) {
                        $isCompletedInRange = true;
                        break;
                    }
                }

                // Kiểm tra hoàn thành sau phạm vi (quý > quý được chọn)
                $hasCompletedAfter = false;
                if (!$isCompletedInRange) {
                    for ($q = $quiInt + 1; $q <= 4; $q++) {
                        if (!empty($plan['qui_' . $q . '_hoantat'])) {
                            $hasCompletedAfter = true;
                            break;
                        }
                    }
                }

                // Kiểm tra đơn vị làm chính cho tính %
                $donviLamChinh = $plan['donvi_lam_chinh'] ?? '';
                $isValidForPercent = in_array($donviLamChinh, ['CNM', 'RDNGA']);

                // Phân loại
                $isCompleted = false;
                if ($isCompletedInRange) {
                    $statistics['da_hoan_thanh'][] = $plan;
                    $completedCount++;
                    $isCompleted = true;
                } elseif ($hasCompletedAfter) {
                    $statistics['sau_han'][] = $plan;
                    $completedCount++;
                    $isCompleted = true;
                } else {
                    $statistics['chua_hoan_thanh'][] = $plan;
                }

                // Đếm cho tính % (chỉ CNM và RDNGA)
                if ($isValidForPercent) {
                    $totalForPercent++;
                    if ($isCompleted) {
                        $completedForPercent++;
                    }
                }
            }
            
            $total = count($plans);
            $summary = [
                'total_plans' => $total,
                'da_hoan_thanh' => count($statistics['da_hoan_thanh']),
                'truoc_han' => count($statistics['truoc_han']),
                'sau_han' => count($statistics['sau_han']),
                'chua_hoan_thanh' => count($statistics['chua_hoan_thanh']),
                'tyle_hoan_thanh' => $total > 0
                    ? round(($completedCount / $total) * 100, 2)
                    : 0,
                'selected_qui' => $qui
            ];
            
        } else {
            // LÔGIC TỔNG QUÁT: Thống kê tất cả quý
            $statistics = [
                'da_hoan_thanh' => [],
                'chua_hoan_thanh' => []
            ];
            
            $totalQuarters = 0;
            $completedQuarters = 0;
            
            // Đếm riêng cho tính % (chỉ CNM và RDNGA)
            $totalQuartersForPercent = 0;
            $completedQuartersForPercent = 0;
            
            foreach ($plans as $plan) {
                $quarters = ['qui_1', 'qui_2', 'qui_3', 'qui_4'];
                $completedCount = 0;
                $plannedCount = 0;
                
                // Kiểm tra đơn vị làm chính cho tính %
                $donviLamChinh = $plan['donvi_lam_chinh'] ?? '';
                $isValidForPercent = in_array($donviLamChinh, ['CNM', 'RDNGA']);
                
                foreach ($quarters as $quarter) {
                    // Đếm các quý có kế hoạch (khác rỗng và khác null)
                    if (!empty($plan[$quarter]) && trim($plan[$quarter]) !== '') {
                        $plannedCount++;
                        $totalQuarters++;
                        
                        // Đếm cho tính % (chỉ CNM và RDNGA)
                        if ($isValidForPercent) {
                            $totalQuartersForPercent++;
                        }
                        
                        // Kiểm tra đã hoàn thành chưa
                        $completedField = $quarter . '_hoantat';
                        if (!empty($plan[$completedField])) {
                            $completedCount++;
                            $completedQuarters++;
                            
                            // Đếm cho tính % (chỉ CNM và RDNGA)
                            if ($isValidForPercent) {
                                $completedQuartersForPercent++;
                            }
                        }
                    }
                }
                
                // Phân loại
                if ($plannedCount === 0) {
                    // Không có kế hoạch nào -> bỏ qua
                    continue;
                } elseif ($completedCount > 0) {
                    // Đã hoàn thành ít nhất 1 quý -> coi như đã hoàn thành
                    $statistics['da_hoan_thanh'][] = $plan;
                } else {
                    // Chưa hoàn thành quý nào
                    $statistics['chua_hoan_thanh'][] = $plan;
                }
            }
            
            $summary = [
                'total_plans' => count($plans),
                'da_hoan_thanh' => count($statistics['da_hoan_thanh']),
                'chua_hoan_thanh' => count($statistics['chua_hoan_thanh']),
                'total_quarters' => $totalQuarters,
                'completed_quarters' => $completedQuarters,
                'tyle_hoan_thanh' => $totalQuartersForPercent > 0 
                    ? round(($completedQuartersForPercent / $totalQuartersForPercent) * 100, 2)
                    : 0,
                'selected_qui' => ''
            ];
        }
        
        return [
            'summary' => $summary,
            'details' => $statistics,
            'nam' => $nam
        ];
    }

    /**
     * Export statistics to PDF document
     */
    public function exportPdf(): void
    {
        $nam = isset($_GET['nam']) ? (int)$_GET['nam'] : (int)date('Y');
        $search = $_GET['search'] ?? '';
        $nhomsc = $_GET['nhomsc'] ?? '';
        $qui = $_GET['qui'] ?? '';
        $donviChinh = $this->getDonViChinhLabel();
        
        $statistics = $this->getStatistics($nam, $search, $nhomsc, $qui);
        
        // Use TCPDF library
        require_once __DIR__ . '/../libs/tcpdf/tcpdf.php';
        
        $pdf = new TCPDF('P', 'mm', 'A4', true, 'UTF-8', false);
        
        // Set document information
        $pdf->SetCreator('ISO System');
        $pdf->SetAuthor('ISO System');
        $pdf->SetTitle('Báo cáo Thống kê Bảo dưỡng Định kỳ ' . $nam);
        
        // Remove default header/footer
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        
        // Set margins
        $pdf->SetMargins(15, 15, 15);
        $pdf->SetAutoPageBreak(true, 15);
        
        // Add a page
        $pdf->AddPage();
        
        // Set font
        $pdf->SetFont('dejavusans', '', 10);
        
        // Xác định tên đội dựa theo nhóm máy
        $doiName = '';
        if (!empty($nhomsc)) {
            $nhomscUpper = strtoupper(trim($nhomsc));
            if ($nhomscUpper === 'KTKT') {
                $doiName = 'ĐỘI KTKT';
            } elseif (in_array($nhomscUpper, ['CNM', 'CNC', 'RDNGA', 'CNC+RDNGA'])) {
                $doiName = 'ĐỘI ĐỊA VẬT LÝ TỔNG HỢP';
            }
        }

        // Output header and summary HTML
        ob_start();
        ?>
        <div style="text-align: center; margin-bottom: 20px;">
            <h2 style="font-size: 16pt; font-weight: bold; color: #1e40af; margin: 0;">BÁO CÁO THỐNG KÊ BẢO DƯỠNG ĐỊNH KỲ<?php if (!empty($doiName)): ?><br/><?php echo strtoupper($doiName); ?><?php endif; ?></h2>
            <p style="font-size: 12pt; font-style: italic; margin: 10px 0;">Năm <?php echo $nam; ?></p>
            <?php if (!empty($qui)): ?>
                <p style="font-size: 11pt; font-weight: bold; color: #2563eb;">Từ đầu năm tới Quý <?php echo $qui; ?></p>
            <?php endif; ?>
            <?php if ($donviChinh !== ''): ?>
                <p style="font-size: 11pt;">Bộ phận thực hiện chính: <?php echo htmlspecialchars($donviChinh, ENT_QUOTES, 'UTF-8'); ?></p>
            <?php endif; ?>
        </div>

        <div style="border: 2px solid #2563eb; padding: 10px; margin: 15px 0; background-color: #eff6ff;">
            <h3 style="margin-top: 0; color: #1e40af; font-size: 13pt;">TỔNG QUAN</h3>
            <div style="padding: 5px 0; border-bottom: 1px solid #ddd;">
                <span style="font-weight: bold;">Tổng số kế hoạch:</span>
                <span style="font-weight: bold; color: #1e40af;"><?php echo $statistics['summary']['total_plans']; ?> thiết bị</span>
            </div>
            
            <?php if (!empty($statistics['summary']['selected_qui'])): ?>
                <!-- Khi chọn quý -->
                <div style="padding: 5px 0; border-bottom: 1px solid #ddd;">
                    <span style="font-weight: bold;">Hoàn thành:</span>
                    <span style="font-weight: bold; color: #16a34a;"><?php echo $statistics['summary']['da_hoan_thanh']; ?> thiết bị</span>
                </div>
                <div style="padding: 5px 0; border-bottom: 1px solid #ddd;">
                    <span style="font-weight: bold;">Chưa hoàn thành:</span>
                    <span style="font-weight: bold; color: #dc2626;"><?php echo $statistics['summary']['chua_hoan_thanh']; ?> thiết bị</span>
                </div>
            <?php else: ?>
                <!-- Khi không chọn quý -->
                <div style="padding: 5px 0; border-bottom: 1px solid #ddd;">
                    <span style="font-weight: bold;">Đã hoàn thành:</span>
                    <span style="font-weight: bold; color: #16a34a;"><?php echo $statistics['summary']['da_hoan_thanh']; ?> thiết bị</span>
                </div>
                <div style="padding: 5px 0; border-bottom: 1px solid #ddd;">
                    <span style="font-weight: bold;">Chưa hoàn thành:</span>
                    <span style="font-weight: bold; color: #dc2626;"><?php echo $statistics['summary']['chua_hoan_thanh']; ?> thiết bị</span>
                </div>
            <?php endif; ?>
            
            <div style="border-bottom: none; margin-top: 10px; background-color: white; padding: 8px;">
                <span style="font-weight: bold; font-size: 13pt;">TỶ LỆ HOÀN THÀNH:</span>
                <span style="font-size: 16pt; font-weight: bold; color: #16a34a;"><?php echo $statistics['summary']['tyle_hoan_thanh']; ?>%</span>
            </div>
        </div>
        <?php
        $html_summary = ob_get_clean();
        $pdf->writeHTML($html_summary, true, false, true, false, '');
        
        // Draw Pie Chart
        $total = $statistics['summary']['total_plans'];
        if ($total > 0) {
            $pdf->Ln(5);
            
            // Title
            $pdf->SetFont('dejavusans', 'B', 14);
            $pdf->SetTextColor(30, 64, 175);
            $pdf->Cell(0, 8, 'BIỂU ĐỒ PHÂN BỔ TRẠNG THÁI', 0, 1, 'C');
            $pdf->Ln(5);
            
            // Calculate data based on selected quarter or not
            if (!empty($qui)) {
                // Khi chọn quý: 4 trạng thái
                $data = [
                    $statistics['summary']['da_hoan_thanh'],
                    $statistics['summary']['truoc_han'],
                    $statistics['summary']['sau_han'],
                    $statistics['summary']['chua_hoan_thanh']
                ];
                $colors = [
                    [22, 163, 74],    // Green - Đúng hạn
                    [13, 148, 136],   // Teal - Trước hạn
                    [8, 145, 178],    // Cyan - Sau hạn
                    [220, 38, 38]     // Red - Chưa hoàn thành
                ];
                $labels = [
                    'Đúng hạn: ' . $data[0] . ' (' . round(($data[0]/$total)*100, 1) . '%)',
                    'Trước hạn: ' . $data[1] . ' (' . round(($data[1]/$total)*100, 1) . '%)',
                    'Sau hạn: ' . $data[2] . ' (' . round(($data[2]/$total)*100, 1) . '%)',
                    'Chưa hoàn thành: ' . $data[3] . ' (' . round(($data[3]/$total)*100, 1) . '%)'
                ];
            } else {
                // Khi không chọn quý: 2 trạng thái
                $data = [
                    $statistics['summary']['da_hoan_thanh'],
                    $statistics['summary']['chua_hoan_thanh']
                ];
                $colors = [
                    [22, 163, 74],    // Green - Đã hoàn thành
                    [220, 38, 38]     // Red - Chưa hoàn thành
                ];
                $labels = [
                    'Đã hoàn thành: ' . $data[0] . ' (' . round(($data[0]/$total)*100, 1) . '%)',
                    'Chưa hoàn thành: ' . $data[1] . ' (' . round(($data[1]/$total)*100, 1) . '%)'
                ];
            }
            
            // Draw pie chart
            $xc = 105;  // Center X
            $yc = $pdf->GetY() + 40;   // Center Y
            $r = 30;    // Radius
            
            $startAngle = 0;
            $labelPositions = [];
            
            for ($i = 0; $i < count($data); $i++) {
                if ($data[$i] <= 0) continue;
                
                $angle = ($data[$i] / $total) * 360;
                $endAngle = $startAngle + $angle;
                $percentage = round(($data[$i] / $total) * 100, 1);
                
                // Draw sector
                $pdf->SetFillColor($colors[$i][0], $colors[$i][1], $colors[$i][2]);
                $pdf->PieSector($xc, $yc, $r, $startAngle, $endAngle, 'F', false, 0, 2);
                
                // Store label info
                if ($percentage >= 5) {
                    $labelPositions[] = [
                        'start' => $startAngle,
                        'end' => $endAngle,
                        'percentage' => $percentage
                    ];
                }
                
                $startAngle = $endAngle;
            }
            
            // Draw labels
            $pdf->SetFont('dejavusans', 'B', 9);
            $pdf->SetTextColor(255, 255, 255);
            
            foreach ($labelPositions as $pos) {
                $midAngle = ($pos['start'] + $pos['end']) / 2;
                $angleRad = deg2rad(-$midAngle);
                
                $labelRadius = $r * 0.7;
                $labelX = $xc + $labelRadius * cos($angleRad);
                $labelY = $yc + $labelRadius * sin($angleRad);
                
                $text = $pos['percentage'] . '%';
                $textWidth = $pdf->GetStringWidth($text);
                $pdf->Text($labelX - ($textWidth / 2), $labelY + 1.5, $text);
            }
            
            // Draw legend
            $pdf->SetFont('dejavusans', '', 10);
            $legendY = $yc + $r + 10;
            
            foreach ($labels as $i => $label) {
                if ($data[$i] <= 0) continue;
                // Color box
                $pdf->SetFillColor($colors[$i][0], $colors[$i][1], $colors[$i][2]);
                $pdf->Rect(30, $legendY, 6, 6, 'F');
                
                // Label
                $pdf->SetTextColor(0, 0, 0);
                $pdf->SetXY(38, $legendY - 1);
                $pdf->Cell(0, 8, $label, 0, 1, 'L');
                $legendY += 10;
            }
        }
        
        // Add new page for device lists
        $pdf->AddPage();
        
        // Generate device lists HTML content
        ob_start();
        require __DIR__ . '/../views/kehoachbaoduongdinhky/export_pdf.php';
        $html = ob_get_clean();
        
        $pdf->writeHTML($html, true, false, true, false, '');
        
        // Close and output PDF document
        $pdf->Output('Bao_cao_bao_duong_dinh_ky_' . $nam . '.pdf', 'D');
        exit;
    }

    /**
     * Xuất PDF: Danh sách thiết bị có kế hoạch trong quý được chọn,
     * phân loại: Trước hạn / Đúng hạn / Sau hạn / Chưa thực hiện.
     */
    public function exportPdfDanhSachQuy(): void
    {
        $nam = isset($_GET['nam']) ? (int)$_GET['nam'] : (int)date('Y');
        $search = $_GET['search'] ?? '';
        $nhomsc = $_GET['nhomsc'] ?? '';
        $qui = isset($_GET['qui']) ? (int)$_GET['qui'] : 0;
        $donviChinh = $this->getDonViChinhLabel();

        if ($qui < 1 || $qui > 4) {
            $_SESSION['error'] = 'Vui lòng chọn quý (1-4) trước khi xuất danh sách.';
            header('Location: /iso2/kehoachbaoduongdinhky.php?action=thongke&nam=' . $nam);
            exit;
        }

        $plans = $this->getAll($nam, $search, 0, $nhomsc, '', '', 0, '');

        // Chỉ giữ thiết bị có kế hoạch trong quý được chọn.
        $plans = array_values(array_filter($plans, function ($p) use ($qui) {
            return trim((string)($p['qui_' . $qui] ?? '')) !== '';
        }));

        $details = [
            'truoc_han' => [],
            'dung_han' => [],
            'sau_han' => [],
            'chua_thuc_hien' => [],
        ];
        foreach ($plans as $p) {
            $doneBefore = false;
            $doneAfter  = false;
            for ($q = 1; $q <= 4; $q++) {
                if (!empty($p['qui_' . $q . '_hoantat'])) {
                    if ($q < $qui) { $doneBefore = true; }
                    elseif ($q > $qui) { $doneAfter = true; }
                }
            }
            if ($doneBefore) {
                $details['truoc_han'][] = $p;
            } elseif (!empty($p['qui_' . $qui . '_hoantat'])) {
                $details['dung_han'][] = $p;
            } elseif ($doneAfter) {
                $details['sau_han'][] = $p;
            } else {
                $details['chua_thuc_hien'][] = $p;
            }
        }

        $totalPlans = count($plans);
        $completed  = count($details['truoc_han']) + count($details['dung_han']) + count($details['sau_han']);
        $summary = [
            'total_plans'    => $totalPlans,
            'truoc_han'      => count($details['truoc_han']),
            'dung_han'       => count($details['dung_han']),
            'sau_han'        => count($details['sau_han']),
            'chua_thuc_hien' => count($details['chua_thuc_hien']),
            'tyle_hoan_thanh' => $totalPlans > 0 ? round(($completed / $totalPlans) * 100, 2) : 0,
            'qui' => $qui,
        ];
        $statistics = ['summary' => $summary, 'details' => $details, 'nam' => $nam, 'qui' => $qui];

        require_once __DIR__ . '/../libs/tcpdf/tcpdf.php';
        $pdf = new TCPDF('P', 'mm', 'A4', true, 'UTF-8', false);
        $pdf->SetCreator('ISO System');
        $pdf->SetAuthor('ISO System');
        $pdf->SetTitle('Danh sách bảo dưỡng - Quý ' . $qui . ' năm ' . $nam);
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(15, 15, 15);
        $pdf->SetAutoPageBreak(true, 15);
        $pdf->AddPage();
        $pdf->SetFont('dejavusans', '', 10);

        // Tên đội theo nhóm máy (đồng nhất với exportPdf).
        $doiName = '';
        if (!empty($nhomsc)) {
            $nhomscUpper = strtoupper(trim($nhomsc));
            if ($nhomscUpper === 'KTKT') {
                $doiName = 'ĐỘI KTKT';
            } elseif (in_array($nhomscUpper, ['CNM', 'CNC', 'RDNGA', 'CNC+RDNGA'])) {
                $doiName = 'ĐỘI ĐỊA VẬT LÝ TỔNG HỢP';
            }
        }

        ob_start();
        ?>
        <div style="text-align: center; margin-bottom: 20px;">
            <h2 style="font-size: 16pt; font-weight: bold; color: #1e40af; margin: 0;">DANH SÁCH BẢO DƯỠNG ĐỊNH KỲ<?php if (!empty($doiName)): ?><br/><?php echo strtoupper($doiName); ?><?php endif; ?></h2>
            <p style="font-size: 12pt; font-style: italic; margin: 10px 0;">Năm <?php echo $nam; ?></p>
            <p style="font-size: 11pt; font-weight: bold; color: #2563eb;">Quý <?php echo $qui; ?></p>
            <?php if ($donviChinh !== ''): ?>
                <p style="font-size: 11pt;">Bộ phận thực hiện chính: <?php echo htmlspecialchars($donviChinh, ENT_QUOTES, 'UTF-8'); ?></p>
            <?php endif; ?>
        </div>

        <div style="border: 2px solid #2563eb; padding: 10px; margin: 15px 0; background-color: #eff6ff;">
            <h3 style="margin-top: 0; color: #1e40af; font-size: 13pt;">TỔNG QUAN</h3>
            <div style="padding: 5px 0; border-bottom: 1px solid #ddd;">
                <span style="font-weight: bold;">Tổng số thiết bị có kế hoạch Quý <?php echo $qui; ?>:</span>
                <span style="font-weight: bold; color: #1e40af;"><?php echo $summary['total_plans']; ?> thiết bị</span>
            </div>
            <div style="padding: 5px 0; border-bottom: 1px solid #ddd;">
                <span style="font-weight: bold;">Hoàn thành trước hạn:</span>
                <span style="font-weight: bold; color: #0d9488;"><?php echo $summary['truoc_han']; ?> thiết bị</span>
            </div>
            <div style="padding: 5px 0; border-bottom: 1px solid #ddd;">
                <span style="font-weight: bold;">Hoàn thành đúng hạn:</span>
                <span style="font-weight: bold; color: #16a34a;"><?php echo $summary['dung_han']; ?> thiết bị</span>
            </div>
            <div style="padding: 5px 0; border-bottom: 1px solid #ddd;">
                <span style="font-weight: bold;">Hoàn thành sau hạn:</span>
                <span style="font-weight: bold; color: #0891b2;"><?php echo $summary['sau_han']; ?> thiết bị</span>
            </div>
            <div style="padding: 5px 0; border-bottom: 1px solid #ddd;">
                <span style="font-weight: bold;">Chưa thực hiện:</span>
                <span style="font-weight: bold; color: #dc2626;"><?php echo $summary['chua_thuc_hien']; ?> thiết bị</span>
            </div>
            <div style="border-bottom: none; margin-top: 10px; background-color: white; padding: 8px;">
                <span style="font-weight: bold; font-size: 13pt;">TỶ LỆ HOÀN THÀNH:</span>
                <span style="font-size: 16pt; font-weight: bold; color: #16a34a;"><?php echo $summary['tyle_hoan_thanh']; ?>%</span>
            </div>
        </div>
        <?php
        $html_summary = ob_get_clean();
        $pdf->writeHTML($html_summary, true, false, true, false, '');

        // Biểu đồ tròn.
        $total = $summary['total_plans'];
        if ($total > 0) {
            $pdf->Ln(5);
            $pdf->SetFont('dejavusans', 'B', 14);
            $pdf->SetTextColor(30, 64, 175);
            $pdf->Cell(0, 8, 'BIỂU ĐỒ PHÂN BỔ TRẠNG THÁI', 0, 1, 'C');
            $pdf->Ln(5);

            $data = [
                $summary['truoc_han'],
                $summary['dung_han'],
                $summary['sau_han'],
                $summary['chua_thuc_hien'],
            ];
            $colors = [
                [13, 148, 136],   // Teal - Trước hạn
                [22, 163, 74],    // Green - Đúng hạn
                [8, 145, 178],    // Cyan - Sau hạn
                [220, 38, 38],    // Red - Chưa thực hiện
            ];
            $labels = [
                'Trước hạn: ' . $data[0] . ' (' . round(($data[0]/$total)*100, 1) . '%)',
                'Đúng hạn: '  . $data[1] . ' (' . round(($data[1]/$total)*100, 1) . '%)',
                'Sau hạn: '   . $data[2] . ' (' . round(($data[2]/$total)*100, 1) . '%)',
                'Chưa thực hiện: ' . $data[3] . ' (' . round(($data[3]/$total)*100, 1) . '%)',
            ];

            $xc = 105;
            $yc = $pdf->GetY() + 40;
            $r  = 30;
            $startAngle = 0;
            $labelPositions = [];
            for ($i = 0; $i < count($data); $i++) {
                if ($data[$i] <= 0) continue;
                $angle = ($data[$i] / $total) * 360;
                $endAngle = $startAngle + $angle;
                $percentage = round(($data[$i] / $total) * 100, 1);
                $pdf->SetFillColor($colors[$i][0], $colors[$i][1], $colors[$i][2]);
                $pdf->PieSector($xc, $yc, $r, $startAngle, $endAngle, 'F', false, 0, 2);
                if ($percentage >= 5) {
                    $labelPositions[] = ['start' => $startAngle, 'end' => $endAngle, 'percentage' => $percentage];
                }
                $startAngle = $endAngle;
            }
            $pdf->SetFont('dejavusans', 'B', 9);
            $pdf->SetTextColor(255, 255, 255);
            foreach ($labelPositions as $pos) {
                $midAngle = ($pos['start'] + $pos['end']) / 2;
                $angleRad = deg2rad(-$midAngle);
                $labelRadius = $r * 0.7;
                $labelX = $xc + $labelRadius * cos($angleRad);
                $labelY = $yc + $labelRadius * sin($angleRad);
                $text = $pos['percentage'] . '%';
                $textWidth = $pdf->GetStringWidth($text);
                $pdf->Text($labelX - ($textWidth / 2), $labelY + 1.5, $text);
            }
            $pdf->SetFont('dejavusans', '', 10);
            $legendY = $yc + $r + 10;
            foreach ($labels as $i => $label) {
                if ($data[$i] <= 0) continue;
                $pdf->SetFillColor($colors[$i][0], $colors[$i][1], $colors[$i][2]);
                $pdf->Rect(30, $legendY, 6, 6, 'F');
                $pdf->SetTextColor(0, 0, 0);
                $pdf->SetXY(38, $legendY - 1);
                $pdf->Cell(0, 8, $label, 0, 1, 'L');
                $legendY += 10;
            }
        }

        // Bảng chi tiết.
        $pdf->AddPage();
        ob_start();
        require __DIR__ . '/../views/kehoachbaoduongdinhky/export_pdf_danhsach_quy.php';
        $html = ob_get_clean();
        $pdf->writeHTML($html, true, false, true, false, '');

        $pdf->Output('DanhSach_BaoDuong_Q' . $qui . '_' . $nam . '.pdf', 'D');
        exit;
    }
}
