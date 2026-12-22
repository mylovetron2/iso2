<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../models/VatTuThanhLy.php';
require_once __DIR__ . '/../includes/ActivityLogger.php';
require_once __DIR__ . '/../includes/vattu_thanh_ly_bophan.php';

use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class VatTuThanhLyController
{
    private VatTuThanhLy $model;
    private ActivityLogger $logger;

    public function __construct()
    {
        $this->model = new VatTuThanhLy();
        $db = getDBConnection();
        $this->logger = new ActivityLogger($db);
    }

    public function index(): void
    {
        try {
            $search = $_GET['search'] ?? '';
            $phanloai_id = !empty($_GET['phanloai_id']) ? (int)$_GET['phanloai_id'] : null;
            $nguoiquanly = trim((string)($_GET['nguoiquanly'] ?? ''));
            $page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
            $limit = 20;
            $offset = ($page - 1) * $limit;

            $conditions = [];
            $params = [];

            if ($search) {
                // Tạo 2 biến thể: lowercase và capitalized (chữ đầu viết hoa)
                $searchLower = mb_strtolower($search, 'UTF-8');
                $searchCap = mb_strtoupper(mb_substr($search, 0, 1, 'UTF-8'), 'UTF-8') . mb_substr($searchLower, 1);
                
                $conditions[] = "(
                    v.mavattu LIKE :search1a OR v.mavattu LIKE :search1b OR
                    v.so_pn LIKE :search6a OR v.so_pn LIKE :search6b OR
                    v.ten_tienganh LIKE :search2a OR v.ten_tienganh LIKE :search2b OR
                    v.ten_tiengnga LIKE :search3a OR v.ten_tiengnga LIKE :search3b OR
                    v.ten_tiengviet LIKE :search4a OR v.ten_tiengviet LIKE :search4b OR
                    v.nguoiquanly LIKE :search5a OR v.nguoiquanly LIKE :search5b
                )";
                
                $params[':search1a'] = "%$searchLower%";
                $params[':search1b'] = "%$searchCap%";
                $params[':search2a'] = "%$searchLower%";
                $params[':search2b'] = "%$searchCap%";
                $params[':search3a'] = "%$searchLower%";
                $params[':search3b'] = "%$searchCap%";
                $params[':search4a'] = "%$searchLower%";
                $params[':search4b'] = "%$searchCap%";
                $params[':search5a'] = "%$searchLower%";
                $params[':search5b'] = "%$searchCap%";
                $params[':search6a'] = "%$searchLower%";
                $params[':search6b'] = "%$searchCap%";
            }
            
            if ($phanloai_id) {
                $conditions[] = "v.phanloai_id = :phanloai_id";
                $params[':phanloai_id'] = $phanloai_id;
            }

            if ($nguoiquanly !== '') {
                $conditions[] = "v.nguoiquanly LIKE :nguoiquanly";
                $params[':nguoiquanly'] = "%$nguoiquanly%";
            }

            $where = $conditions ? 'WHERE ' . implode(' AND ', $conditions) : '';
            
            $total = $this->model->count($where, $params);
            $totalPages = (int)ceil($total / $limit);

            // Sau khi xóa, trang hiện tại có thể không còn dữ liệu -> lùi về trang cuối
            if ($totalPages > 0 && $page > $totalPages) {
                $page = $totalPages;
                $offset = ($page - 1) * $limit;
            }

            $items = $this->model->getAllWithStats($where, $params, $limit, $offset, true);
            
            // Load danh sách đơn vị
            $db = getDBConnection();
            $stmtDonVi = $db->query("SELECT madv, tendv FROM donvi_iso ORDER BY tendv ASC");
            $donViList = filterHiddenVatTuThanhLyDepartments(
                appendDvlTongHopGroups($stmtDonVi->fetchAll(PDO::FETCH_ASSOC))
            );
            
            // Load danh sách phân loại
            $stmtPhanLoai = $db->query("SELECT id, ma_phanloai, ten_phanloai, mau_sac FROM phanloai_vattu_thanh_ly_iso ORDER BY thu_tu ASC");
            $phanLoaiList = $stmtPhanLoai->fetchAll(PDO::FETCH_ASSOC);

            // Load danh sách người quản lý
            $nguoiQuanLyList = $db->query(
                "SELECT DISTINCT nguoiquanly FROM vattu_thanh_ly_iso
                 WHERE nguoiquanly IS NOT NULL AND nguoiquanly <> '' ORDER BY nguoiquanly ASC"
            )->fetchAll(PDO::FETCH_COLUMN);

            require_once __DIR__ . '/../views/vattuthanhly/index.php';
        } catch (Exception $e) {
            error_log("Error in VatTuThanhLyController::index: " . $e->getMessage());
            
            $items = [];
            $total = 0;
            $page = 1;
            $totalPages = 0;
            $donViList = [];
            $phanLoaiList = [];
            $error = 'Có lỗi xảy ra: ' . $e->getMessage();
            
            require_once __DIR__ . '/../views/vattuthanhly/index.php';
        }
    }

    public function exportExcel(): void
    {
        try {
            $search = trim((string)($_GET['search'] ?? ''));
            $phanloai_id = !empty($_GET['phanloai_id']) ? (int)$_GET['phanloai_id'] : null;
            $nguoiquanly = trim((string)($_GET['nguoiquanly'] ?? ''));
            $conditions = [];
            $params = [];

            if ($search !== '') {
                $searchLower = mb_strtolower($search, 'UTF-8');
                $searchCap = mb_strtoupper(mb_substr($search, 0, 1, 'UTF-8'), 'UTF-8')
                    . mb_substr($searchLower, 1);
                $searchFields = [
                    'mavattu' => 'search1',
                    'so_pn' => 'search6',
                    'ten_tienganh' => 'search2',
                    'ten_tiengnga' => 'search3',
                    'ten_tiengviet' => 'search4',
                    'nguoiquanly' => 'search5',
                ];
                $searchConditions = [];

                foreach ($searchFields as $field => $parameter) {
                    $searchConditions[] = "v.{$field} LIKE :{$parameter}a";
                    $searchConditions[] = "v.{$field} LIKE :{$parameter}b";
                    $params[":{$parameter}a"] = "%{$searchLower}%";
                    $params[":{$parameter}b"] = "%{$searchCap}%";
                }

                $conditions[] = '(' . implode(' OR ', $searchConditions) . ')';
            }

            if ($phanloai_id) {
                $conditions[] = 'v.phanloai_id = :phanloai_id';
                $params[':phanloai_id'] = $phanloai_id;
            }

            if ($nguoiquanly !== '') {
                $conditions[] = 'v.nguoiquanly LIKE :nguoiquanly';
                $params[':nguoiquanly'] = "%{$nguoiquanly}%";
            }

            $where = $conditions ? 'WHERE ' . implode(' AND ', $conditions) : '';
            $items = $this->model->getAllWithStats($where, $params, 0, 0, true);

            $db = getDBConnection();
            $columns = $db->query('SHOW COLUMNS FROM vattu_thanh_ly_iso')->fetchAll(PDO::FETCH_COLUMN);
            $headers = [
                'stt' => 'STT',
                'mavattu' => 'Mã vật tư',
                'so_serial' => 'Số serial',
                'so_pn' => 'Số P/N',
                'phanloai_id' => 'ID phân loại',
                'vi_tri_sap_xep' => 'Vị trí sắp xếp',
                'ten_tienganh' => 'Tên tiếng Anh',
                'ten_tiengnga' => 'Tên tiếng Nga',
                'ten_tiengviet' => 'Tên tiếng Việt',
                'dactinhkt_tiengnga' => 'Đặc tính kỹ thuật tiếng Nga',
                'dactinhkt_tiengviet' => 'Đặc tính kỹ thuật tiếng Việt',
                'dvt_tiengnga' => 'ĐVT tiếng Nga',
                'dvt_tiengviet' => 'ĐVT tiếng Việt',
                'soluong_conlai' => 'Số lượng còn lại',
                'dongia' => 'Đơn giá (VNĐ)',
                'dongia_usd' => 'Đơn giá (USD)',
                'ngaynhan' => 'Ngày nhận',
                'sohd' => 'Số hợp đồng',
                'ngaykyhd' => 'Ngày ký hợp đồng',
                'nguoiquanly' => 'Người quản lý',
                'vitribaoquan' => 'Vị trí bảo quản',
                'ghichu' => 'Ghi chú',
                'ten_phanloai' => 'Phân loại',
                'so_lan_sudung' => 'Số lần sử dụng/thanh lý',
                'soluong_dangdung' => 'Số lượng đang sử dụng',
                'tong_tien' => 'Tổng tiền (VNĐ)',
            ];
            $hiddenColumns = [
                'stt', 'phanloai_id', 'vi_tri_sap_xep', 'tenkyhieuvt', 'dvt', 'ghichu',
                'created_at', 'updated_at', 'update_at',
            ];
            $exportColumns = array_values(array_diff($columns, $hiddenColumns));
            $exportColumns[] = 'ten_phanloai';
            array_unshift($exportColumns, 'so_thu_tu');
            $exportColumns[] = 'ghichu';
            $headers['so_thu_tu'] = 'STT';

            require_once __DIR__ . '/../vendor/autoload.php';

            $spreadsheet = new Spreadsheet();
            $sheet = $spreadsheet->getActiveSheet();
            $sheet->setTitle('Danh sách vật tư');
            $numericColumns = [
                'stt', 'phanloai_id', 'vi_tri_sap_xep', 'soluong_conlai',
                'dongia', 'dongia_usd', 'so_lan_sudung', 'soluong_dangdung', 'tong_tien',
            ];

            foreach ($exportColumns as $index => $column) {
                $letter = $sheet->getCell([$index + 1, 1])->getColumn();
                $sheet->setCellValue($letter . '1', $headers[$column] ?? $column);
                $sheet->getColumnDimension($letter)->setWidth(
                    in_array($column, ['dvt_tiengnga', 'dvt_tiengviet', 'soluong_conlai'], true)
                        ? 5
                        : (in_array($column, ['ten_tienganh', 'ten_tiengnga', 'ten_tiengviet', 'dactinhkt_tiengnga', 'dactinhkt_tiengviet', 'ghichu'], true)
                            ? 35
                            : 20)
                );
            }

            $lastColumn = $sheet->getCell([count($exportColumns), 1])->getColumn();
            $sheet->getStyle("A1:{$lastColumn}1")->applyFromArray([
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => '2196F3'],
                ],
                'alignment' => [
                    'horizontal' => Alignment::HORIZONTAL_CENTER,
                    'vertical' => Alignment::VERTICAL_CENTER,
                    'wrapText' => true,
                ],
                'borders' => [
                    'allBorders' => ['borderStyle' => Border::BORDER_THIN],
                ],
            ]);
            $sheet->getRowDimension(1)->setRowHeight(30);
            $sheet->freezePane('A2');

            foreach ($items as $rowIndex => $item) {
                $row = $rowIndex + 2;
                foreach ($exportColumns as $columnIndex => $column) {
                    $letter = $sheet->getCell([$columnIndex + 1, 1])->getColumn();
                    $value = $column === 'so_thu_tu' ? $rowIndex + 1 : ($item[$column] ?? null);
                    $cell = $letter . $row;

                    if ($value === null || $value === '') {
                        $sheet->setCellValue($cell, null);
                    } elseif (in_array($column, $numericColumns, true) && is_numeric($value)) {
                        $sheet->setCellValue($cell, $value + 0);
                    } else {
                        $sheet->setCellValueExplicit($cell, (string)$value, DataType::TYPE_STRING);
                    }
                }
            }

            $lastRow = count($items) + 1;
            if ($lastRow > 1) {
                $sheet->getStyle("A1:{$lastColumn}{$lastRow}")
                    ->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
                $sheet->getStyle("A2:{$lastColumn}{$lastRow}")
                    ->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)
                    ->setVertical(Alignment::VERTICAL_CENTER)->setWrapText(true);
            }

            if (ob_get_level()) {
                ob_end_clean();
            }
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment;filename="Danh_Sach_Vat_Tu_Thanh_Ly_' . date('Ymd_His') . '.xlsx"');
            header('Cache-Control: max-age=0');

            (new Xlsx($spreadsheet))->save('php://output');
            exit;
        } catch (Exception $e) {
            error_log('Error in VatTuThanhLyController::exportExcel: ' . $e->getMessage());
            http_response_code(500);
            echo 'Lỗi khi xuất danh sách vật tư ra Excel.';
        }
    }
    
    /**
     * Xuất "Sổ theo dõi sử dụng vật tư hàng ngày" (Biểu mẫu 1) theo khoảng ngày sử dụng/nhận.
     */
    public static function exportSoTheoDoiHangNgay(): void
    {
        try {
            $tuNgay = trim((string)($_GET['tu_ngay'] ?? $_GET['tungay'] ?? ''));
            $denNgay = trim((string)($_GET['den_ngay'] ?? $_GET['denngay'] ?? ''));
            $search = trim((string)($_GET['search'] ?? ''));
            $phanloaiId = filter_var($_GET['phanloai_id'] ?? null, FILTER_VALIDATE_INT);
            $bophan = trim((string)($_GET['bophan'] ?? ''));
            $isDate = static fn(string $v): bool => (bool)preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && strtotime($v) !== false;

            $conditions = ['s.ngaysd_nhan IS NOT NULL'];
            $params = [];
            if ($isDate($tuNgay)) {
                $conditions[] = 'DATE(s.ngaysd_nhan) >= :tu_ngay';
                $params[':tu_ngay'] = $tuNgay;
            }
            if ($isDate($denNgay)) {
                $conditions[] = 'DATE(s.ngaysd_nhan) <= :den_ngay';
                $params[':den_ngay'] = $denNgay;
            }
            if ($phanloaiId !== false && $phanloaiId !== null && $phanloaiId > 0) {
                $conditions[] = 'v.phanloai_id = :phanloai_id';
                $params[':phanloai_id'] = $phanloaiId;
            }
            if ($bophan === 'DVLTH') {
                $conditions[] = "s.bophan IN ('TH', 'CNC', 'CNM', 'RDNGA')";
            } elseif ($bophan !== '') {
                $conditions[] = 's.bophan = :bophan';
                $params[':bophan'] = $bophan;
            }
            if ($search !== '') {
                $searchFields = [
                    'v.mavattu',
                    'v.ten_tiengviet',
                    'v.ten_tienganh',
                    'v.ten_tiengnga',
                    's.ghichu',
                    's.bophan',
                    's.nguoisudung',
                ];
                $searchConditions = [];
                foreach ($searchFields as $index => $field) {
                    $placeholder = ':search_' . $index;
                    $searchConditions[] = $field . ' LIKE ' . $placeholder;
                    $params[$placeholder] = '%' . $search . '%';
                }
                $conditions[] = '(' . implode(' OR ', $searchConditions) . ')';
            }

            $db = getDBConnection();
            $stmt = $db->prepare(
                "SELECT s.id, s.ngaysd_nhan, s.nguoisudung, s.soluong, s.mucdich_sudung,
                        v.mavattu, v.ten_tiengviet, v.ten_tienganh, v.dvt_tiengviet
                 FROM vattu_thanh_ly_sudung_iso s
                 INNER JOIN vattu_thanh_ly_iso v ON v.stt = s.vattu_stt
                 WHERE " . implode(' AND ', $conditions) . "
                 ORDER BY DATE(s.ngaysd_nhan) ASC, s.id ASC"
            );
            $stmt->execute($params);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            require_once __DIR__ . '/../vendor/autoload.php';

            $spreadsheet = new Spreadsheet();
            $sheet = $spreadsheet->getActiveSheet();
            $sheet->setTitle('Biểu mẫu 1');
            $sheet->getPageSetup()
                ->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)
                ->setFitToWidth(1)
                ->setFitToHeight(0);
            $sheet->getPageSetup()->setFitToPage(true);
            $spreadsheet->getDefaultStyle()->getFont()->setName('Times New Roman')->setSize(12);

            foreach (['A' => 4.29, 'B' => 12.88, 'C' => 42, 'D' => 6.43, 'E' => 6.14, 'F' => 32.86, 'G' => 13.14, 'H' => 20] as $col => $width) {
                $sheet->getColumnDimension($col)->setWidth($width);
            }

            $sheet->setCellValue('C1', "XN ĐỊA VẬT LÝ GK\nКИГ");
            $sheet->getStyle('C1')->getFont()->setBold(true);
            $sheet->getStyle('C1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)
                ->setVertical(Alignment::VERTICAL_CENTER)->setWrapText(true);
            $sheet->getRowDimension(1)->setRowHeight(36);

            $sheet->mergeCells('G1:H1');
            $sheet->setCellValue('G1', "Biểu mẫu 1 -\nФорма 1");
            $sheet->getStyle('G1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)
                ->setVertical(Alignment::VERTICAL_CENTER)->setWrapText(true);

            $sheet->mergeCells('A2:H2');
            $sheet->setCellValue('A2', 'SỔ THEO DÕI SỬ DỤNG VẬT TƯ HÀNG NGÀY');
            $sheet->mergeCells('A3:H3');
            $sheet->setCellValue('A3', 'Bộ phận/ Служба: Xưởng SCTBĐVL / ЦРГО');
            $sheet->getStyle('A2:A3')->getFont()->setBold(true);
            $sheet->getStyle('A2:A3')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle('A2')->getFont()->setSize(14);

            $headers = [
                'A' => "STT\n/\n№",
                'B' => "Mã VT\nКод МТР",
                'C' => "Tên Vật tư\nНаименование МТР",
                'D' => "Đơn vị\nЕдзм",
                'E' => "Số lượng sử dụng/\nКо-во",
                'F' => "Mục đích sử dụng/\nЦель использования",
                'G' => "Họ tên\nngười giao/\nВыдал",
                'H' => "Họ tên\nngười nhận/\nПолучил",
            ];
            foreach ($headers as $col => $text) {
                $sheet->setCellValue($col . '5', $text);
            }
            foreach (['A' => 1, 'B' => 2, 'C' => 3, 'D' => 5, 'E' => 6, 'F' => 7, 'G' => 8, 'H' => 9] as $col => $no) {
                $sheet->setCellValue($col . '6', $no);
            }
            $sheet->getRowDimension(5)->setRowHeight(75);
            $sheet->getStyle('A5:H6')->applyFromArray([
                'alignment' => [
                    'horizontal' => Alignment::HORIZONTAL_CENTER,
                    'vertical' => Alignment::VERTICAL_CENTER,
                    'wrapText' => true,
                ],
                'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
            ]);
            $sheet->getStyle('A5:H5')->getFont()->setBold(true);

            $row = 7;
            $stt = 0;
            $currentDay = null;
            foreach ($rows as $item) {
                $day = date('Y-m-d', strtotime((string)$item['ngaysd_nhan']));
                if ($day !== $currentDay) {
                    $currentDay = $day;
                    $stt = 0;
                    $sheet->mergeCells("A{$row}:H{$row}");
                    $sheet->setCellValue("A{$row}", 'Ngày ' . date('d/m/Y', strtotime($day)));
                    $sheet->getStyle("A{$row}:H{$row}")->getFont()->setBold(true);
                    $sheet->getStyle("A{$row}:H{$row}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
                    $row++;
                }

                $stt++;
                $ten = trim((string)($item['ten_tiengviet'] ?? '')) !== ''
                    ? $item['ten_tiengviet']
                    : ($item['ten_tienganh'] ?? '');
                $sheet->setCellValue("A{$row}", $stt);
                $sheet->setCellValueExplicit("B{$row}", (string)($item['mavattu'] ?? ''), DataType::TYPE_STRING);
                $sheet->setCellValueExplicit("C{$row}", (string)$ten, DataType::TYPE_STRING);
                $sheet->setCellValueExplicit("D{$row}", (string)($item['dvt_tiengviet'] ?? ''), DataType::TYPE_STRING);
                $sheet->setCellValue("E{$row}", (float)$item['soluong'] + 0);
                $sheet->setCellValueExplicit("F{$row}", (string)($item['mucdich_sudung'] ?? ''), DataType::TYPE_STRING);
                $sheet->setCellValueExplicit("G{$row}", 'Trần Đình Hiếu', DataType::TYPE_STRING);
                $sheet->setCellValueExplicit("H{$row}", (string)($item['nguoisudung'] ?? ''), DataType::TYPE_STRING);

                $sheet->getStyle("A{$row}:H{$row}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
                $sheet->getStyle("A{$row}:H{$row}")->getAlignment()->setVertical(Alignment::VERTICAL_CENTER)->setWrapText(true);
                $sheet->getStyle("A{$row}:B{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                $sheet->getStyle("D{$row}:E{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                $sheet->getStyle("G{$row}:H{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                $sheet->getRowDimension($row)->setRowHeight(30);
                $row++;
            }

            $row++;
            $sheet->mergeCells("A{$row}:E{$row}");
            $sheet->setCellValue("A{$row}", 'Ответственное Лицо : __________________________');
            $sheet->mergeCells("F{$row}:H{$row}");
            $sheet->setCellValue("F{$row}", 'Дан Ван Туэ');
            $sheet->getStyle("A{$row}:E{$row}")->getFont()->setBold(true);
            $sheet->getStyle("F{$row}:H{$row}")->getFont()->setBold(true);
            $sheet->getStyle("F{$row}:H{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

            $row += 2;
            $sheet->mergeCells("A{$row}:H{$row}");
            $sheet->setCellValue(
                "A{$row}",
                'Ghi chú: Trong trường hợp vật tư không sử dụng hết cần trả lại thì Người phụ trách vật tư cũng phải cập nhật, ký vào cột "Người nhận" và ghi chú "Vật tư trả lại".'
            );
            $sheet->getStyle("A{$row}:H{$row}")->getFont()->setItalic(true);
            $sheet->getStyle("A{$row}:H{$row}")->getAlignment()
                ->setHorizontal(Alignment::HORIZONTAL_LEFT)
                ->setVertical(Alignment::VERTICAL_CENTER)
                ->setWrapText(false);
            $sheet->getRowDimension($row)->setRowHeight(22);

            $row++;
            $russianNotes = [
                'Примечание: В случае неиспользованных материалов которые необходимо вернуть ответственное лицо за материалы должно обновить и подписать в колонке "Получил" и отметить "Возвращенные материалы"',
                'Этот журнал обновляется ответственным лицом за материалы по специальности на объектах предприятия печать и создают журнал на 1 год',
                'Необходимо ввести поля (од МТР наименование МТР тип размер)',
            ];
            $lastRussianRow = $row + count($russianNotes) - 1;
            $sheet->mergeCells("A{$row}:H{$lastRussianRow}");
            $sheet->setCellValue("A{$row}", implode("\n", $russianNotes));
            $sheet->getStyle("A{$row}:H{$lastRussianRow}")->getFont()->setItalic(true);
            $sheet->getStyle("A{$row}:H{$lastRussianRow}")->getAlignment()
                ->setHorizontal(Alignment::HORIZONTAL_LEFT)
                ->setVertical(Alignment::VERTICAL_CENTER)
                ->setWrapText(true);
            for ($noteRow = $row; $noteRow <= $lastRussianRow; $noteRow++) {
                $sheet->getRowDimension($noteRow)->setRowHeight(22);
            }

            if (ob_get_level()) {
                ob_end_clean();
            }
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment;filename="Bieu_Mau_1_' . date('Ymd_His') . '.xlsx"');
            header('Cache-Control: max-age=0');

            (new Xlsx($spreadsheet))->save('php://output');
            exit;
        } catch (Throwable $e) {
            error_log('Error in VatTuThanhLyController::exportSoTheoDoiHangNgay: ' . $e->getMessage());
            http_response_code(500);
            echo 'Lỗi khi xuất sổ theo dõi sử dụng vật tư ra Excel.';
        }
    }

    public function create(): void
    {
        $copyId = isset($_GET['copy_from']) ? (int)$_GET['copy_from'] : 0;
        $copySourceData = [];

        if ($copyId > 0) {
            $source = $this->model->findById($copyId);
            if (!$source) {
                header('Location: /iso2/vattuthanhly.php?error=not_found');
                exit;
            }

            $copyFields = [
                'mavattu', 'so_serial', 'so_pn', 'phanloai_id', 'vi_tri_sap_xep',
                'ten_tienganh', 'ten_tiengnga', 'ten_tiengviet',
                'dactinhkt_tiengnga', 'dactinhkt_tiengviet',
                'dvt_tiengnga', 'dvt_tiengviet', 'soluong_conlai',
                'dongia', 'dongia_usd', 'ngaynhan', 'sohd', 'ngaykyhd',
                'nguoiquanly', 'vitribaoquan', 'ghichu',
            ];
            $copySourceData = array_intersect_key($source, array_flip($copyFields));
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            // Xử lý dữ liệu, convert empty string thành NULL cho các trường số
            $data = [
                'mavattu' => $_POST['mavattu'] ?? null,
                'so_serial' => $_POST['so_serial'] ?? null,
                'so_pn' => trim($_POST['so_pn'] ?? '') ?: null,
                'phanloai_id' => !empty($_POST['phanloai_id']) ? (int)$_POST['phanloai_id'] : 1,
                'vi_tri_sap_xep' => !empty($_POST['vi_tri_sap_xep']) ? (int)$_POST['vi_tri_sap_xep'] : 999,
                'ten_tienganh' => $_POST['ten_tienganh'] ?? null,
                'ten_tiengnga' => $_POST['ten_tiengnga'] ?? null,
                'ten_tiengviet' => $_POST['ten_tiengviet'] ?? null,
                'dactinhkt_tiengnga' => $_POST['dactinhkt_tiengnga'] ?? null,
                'dactinhkt_tiengviet' => $_POST['dactinhkt_tiengviet'] ?? null,
                'dvt_tiengnga' => $_POST['dvt_tiengnga'] ?? null,
                'dvt_tiengviet' => $_POST['dvt_tiengviet'] ?? null,
                'soluong_conlai' => !empty($_POST['soluong_conlai']) ? $_POST['soluong_conlai'] : null,
                'dongia' => !empty($_POST['dongia']) ? $_POST['dongia'] : null,
                'dongia_usd' => !empty($_POST['dongia_usd']) ? $_POST['dongia_usd'] : null,
                'ngaynhan' => !empty($_POST['ngaynhan']) ? $_POST['ngaynhan'] : null,
                'sohd' => $_POST['sohd'] ?? null,
                'ngaykyhd' => !empty($_POST['ngaykyhd']) ? $_POST['ngaykyhd'] : null,
                'nguoiquanly' => $_POST['nguoiquanly'] ?? null,
                'vitribaoquan' => $_POST['vitribaoquan'] ?? null,
                'ghichu' => $_POST['ghichu'] ?? null,
            ];
            
            if ($this->model->create($data)) {
                $db = getDBConnection();
                $insertId = (int)$db->lastInsertId();
                
                // Log vật tư creation
                $this->logger->log(
                    'vattu_thanh_ly_iso',
                    'INSERT',
                    $insertId,
                    null,
                    [
                        'mavattu' => $data['mavattu'],
                        'ten_tiengviet' => $data['ten_tiengviet'],
                        'soluong_conlai' => $data['soluong_conlai'],
                        'phanloai_id' => $data['phanloai_id']
                    ]
                );
                
                header('Location: ' . $this->listUrl(['success' => 'created']));
                exit;
            } else {
                header('Location: ' . $this->listUrl(['error' => 'create_failed']));
                exit;
            }
        }
        
        // Load danh sách phân loại
        $db = getDBConnection();
        $stmtPhanLoai = $db->query("SELECT id, ma_phanloai, ten_phanloai FROM phanloai_vattu_thanh_ly_iso ORDER BY thu_tu ASC");
        $phanLoaiList = $stmtPhanLoai->fetchAll(PDO::FETCH_ASSOC);
        
        require_once __DIR__ . '/../views/vattuthanhly/create.php';
    }
    
    public function edit(): void
    {
        try {
            $id = $_GET['id'] ?? null;
            
            if (!$id) {
                header('Location: /iso2/vattuthanhly.php?error=missing_id');
                exit;
            }
            
            if ($_SERVER['REQUEST_METHOD'] === 'POST') {
                // Lấy dữ liệu cũ trước khi update
                $oldData = $this->model->findById((int)$id);
                
                // Xử lý dữ liệu, convert empty string thành NULL cho các trường số
                $data = [
                    'mavattu' => $_POST['mavattu'] ?? null,
                    'so_serial' => $_POST['so_serial'] ?? null,
                    'so_pn' => trim($_POST['so_pn'] ?? '') ?: null,
                    'phanloai_id' => !empty($_POST['phanloai_id']) ? (int)$_POST['phanloai_id'] : 1,
                    'vi_tri_sap_xep' => !empty($_POST['vi_tri_sap_xep']) ? (int)$_POST['vi_tri_sap_xep'] : 999,
                    'ten_tienganh' => $_POST['ten_tienganh'] ?? null,
                    'ten_tiengnga' => $_POST['ten_tiengnga'] ?? null,
                    'ten_tiengviet' => $_POST['ten_tiengviet'] ?? null,
                    'dactinhkt_tiengnga' => $_POST['dactinhkt_tiengnga'] ?? null,
                    'dactinhkt_tiengviet' => $_POST['dactinhkt_tiengviet'] ?? null,
                    'dvt_tiengnga' => $_POST['dvt_tiengnga'] ?? null,
                    'dvt_tiengviet' => $_POST['dvt_tiengviet'] ?? null,
                    'soluong_conlai' => !empty($_POST['soluong_conlai']) ? $_POST['soluong_conlai'] : null,
                    'dongia' => !empty($_POST['dongia']) ? $_POST['dongia'] : null,
                    'dongia_usd' => !empty($_POST['dongia_usd']) ? $_POST['dongia_usd'] : null,
                    'ngaynhan' => !empty($_POST['ngaynhan']) ? $_POST['ngaynhan'] : null,
                    'sohd' => $_POST['sohd'] ?? null,
                    'ngaykyhd' => !empty($_POST['ngaykyhd']) ? $_POST['ngaykyhd'] : null,
                    'nguoiquanly' => $_POST['nguoiquanly'] ?? null,
                    'vitribaoquan' => $_POST['vitribaoquan'] ?? null,
                    'ghichu' => $_POST['ghichu'] ?? null,
                ];
                
                if ($this->model->update((int)$id, $data)) {
                    // Log vật tư update
                    $this->logger->log(
                        'vattu_thanh_ly_iso',
                        'UPDATE',
                        (int)$id,
                        [
                            'mavattu' => $oldData['mavattu'] ?? null,
                            'ten_tiengviet' => $oldData['ten_tiengviet'] ?? null,
                            'soluong_conlai' => $oldData['soluong_conlai'] ?? null
                        ],
                        [
                            'mavattu' => $data['mavattu'],
                            'ten_tiengviet' => $data['ten_tiengviet'],
                            'soluong_conlai' => $data['soluong_conlai']
                        ]
                    );
                    
                    header('Location: ' . $this->listUrl(['success' => 'updated']));
                    exit;
                } else {
                    header('Location: ' . $this->listUrl(['error' => 'update_failed']));
                    exit;
                }
            }
            
            $item = $this->model->findById((int)$id);
            if (!$item) {
                header('Location: /iso2/vattuthanhly.php?error=not_found');
                exit;
            }
            
            // Load danh sách phân loại
            $db = getDBConnection();
            $stmtPhanLoai = $db->query("SELECT id, ma_phanloai, ten_phanloai FROM phanloai_vattu_thanh_ly_iso ORDER BY thu_tu ASC");
            $phanLoaiList = $stmtPhanLoai->fetchAll(PDO::FETCH_ASSOC);
            
            require_once __DIR__ . '/../views/vattuthanhly/edit.php';
        } catch (Exception $e) {
            error_log("Error in VatTuThanhLyController::edit: " . $e->getMessage());
            error_log("Stack trace: " . $e->getTraceAsString());
            
            $error = 'Có lỗi xảy ra: ' . $e->getMessage();
            $item = [];
            
            require_once __DIR__ . '/../views/vattuthanhly/edit.php';
        }
    }
    
    public function delete(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: /iso2/vattuthanhly.php');
            exit;
        }
        
        $id = $_POST['id'] ?? null;
        
        if (!$id) {
            header('Location: /iso2/vattuthanhly.php?error=missing_id');
            exit;
        }
        
        // Lấy dữ liệu cũ trước khi xóa
        $oldData = $this->model->findById((int)$id);
        
        if ($this->model->delete((int)$id)) {
            // Log vật tư deletion
            if ($oldData) {
                $this->logger->log(
                    'vattu_thanh_ly_iso',
                    'DELETE',
                    (int)$id,
                    [
                        'mavattu' => $oldData['mavattu'] ?? null,
                        'ten_tiengviet' => $oldData['ten_tiengviet'] ?? null,
                        'soluong_conlai' => $oldData['soluong_conlai'] ?? null
                    ],
                    null
                );
            }
            
            header('Location: ' . $this->listUrl(['success' => 'deleted']));
        } else {
            header('Location: ' . $this->listUrl(['error' => 'delete_failed']));
        }
        exit;
    }

    /**
     * URL danh sách giữ lại bộ lọc và trang hiện tại (truyền qua query string của form xóa)
     */
    private function listUrl(array $extra = []): string
    {
        $params = [];
        foreach (['search', 'phanloai_id', 'nguoiquanly', 'page'] as $key) {
            if (isset($_GET[$key]) && $_GET[$key] !== '') {
                $params[$key] = $_GET[$key];
            }
        }
        return '/iso2/vattuthanhly.php?' . http_build_query($params + $extra);
    }
    
    public function deleteMultiple(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: /iso2/vattuthanhly.php');
            exit;
        }

        $ids = array_values(array_unique(array_filter(
            array_map('intval', (array)($_POST['ids'] ?? [])),
            fn(int $id): bool => $id > 0
        )));

        if (!$ids) {
            header('Location: /iso2/vattuthanhly.php?error=missing_id');
            exit;
        }

        $deleted = 0;
        foreach ($ids as $id) {
            try {
                $oldData = $this->model->findById($id);
                if ($oldData && $this->model->delete($id)) {
                    $deleted++;
                    $this->logger->log(
                        'vattu_thanh_ly_iso',
                        'DELETE',
                        $id,
                        [
                            'mavattu' => $oldData['mavattu'] ?? null,
                            'ten_tiengviet' => $oldData['ten_tiengviet'] ?? null,
                            'soluong_conlai' => $oldData['soluong_conlai'] ?? null
                        ],
                        null
                    );
                }
            } catch (Exception $e) {
                error_log("Error deleting vattu {$id}: " . $e->getMessage());
            }
        }

        if ($deleted === 0) {
            header('Location: ' . $this->listUrl(['error' => 'delete_failed']));
        } else {
            header('Location: ' . $this->listUrl(['success' => 'deleted_multi', 'count' => $deleted, 'total' => count($ids)]));
        }
        exit;
    }

    /**
     * API: Lấy chi tiết sử dụng của vật tư
     */
    public function getChiTiet(): void
    {
        header('Content-Type: application/json');
        
        $vattuStt = $_GET['vattu_stt'] ?? null;
        
        if (!$vattuStt) {
            echo json_encode(['error' => 'Missing vattu_stt']);
            exit;
        }
        
        $chiTiet = $this->model->getChiTietSuDung((int)$vattuStt);
        $vattu = $this->model->findById((int)$vattuStt);
        echo json_encode([
            'success' => true,
            'data' => $chiTiet,
            'soluong_conlai' => $vattu ? floatval($vattu['soluong_conlai'] ?? 0) : null
        ]);
        exit;
    }
    
    /**
     * API: Thêm chi tiết sử dụng
     */
    public function addChiTiet(): void
    {
        header('Content-Type: application/json');
        
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            echo json_encode(['error' => 'Invalid request method']);
            exit;
        }
        
        // Đọc dữ liệu JSON từ request body
        $input = file_get_contents('php://input');
        $jsonData = json_decode($input, true);
        
        // Fallback sang $_POST nếu không phải JSON
        $data_source = $jsonData ?? $_POST;
        
        $vattu_stt = $data_source['vattu_stt'] ?? null;
        $soluong_thanhly = floatval($data_source['soluong'] ?? 0);
        
        // Kiểm tra số lượng thanh lý có hợp lệ không
        if ($soluong_thanhly <= 0) {
            echo json_encode([
                'error' => 'Số lượng thanh lý phải lớn hơn 0',
                'debug_info' => [
                    'soluong_received' => $data_source['soluong'] ?? 'null',
                    'soluong_parsed' => $soluong_thanhly,
                    'data_source_type' => $jsonData ? 'JSON' : 'POST'
                ]
            ]);
            exit;
        }
        
        // Lấy thông tin vật tư master
        $vattu = $this->model->findById((int)$vattu_stt);
        if (!$vattu) {
            echo json_encode(['error' => 'Không tìm thấy vật tư']);
            exit;
        }
        
        $soluong_conlai = floatval($vattu['soluong_conlai'] ?? 0);
        
        // Kiểm tra số lượng thanh lý không được lớn hơn số lượng còn lại
        if ($soluong_thanhly > $soluong_conlai) {
            echo json_encode([
                'error' => 'Số lượng thanh lý (' . number_format($soluong_thanhly, 2) . 
                          ') không được lớn hơn số lượng còn lại (' . number_format($soluong_conlai, 2) . ')'
            ]);
            exit;
        }
        
        $data = [
            'vattu_stt' => $vattu_stt,
            'nguoisudung' => $data_source['nguoisudung'] ?? null,
            'ngaysd_nhan' => $data_source['ngaysd_nhan'] ?? null,
            'soluong' => $soluong_thanhly,
            'bophan' => $data_source['bophan'] ?? null,
            'mucdich_sudung' => $data_source['mucdich_sudung'] ?? null,
            'trangthai' => $data_source['trangthai'] ?? 'dangdung',
            'ghichu' => $data_source['ghichu'] ?? null,
        ];
        
        if ($this->model->addChiTietSuDung($data)) {
            // Lấy ID của bản ghi vừa insert
            $db = getDBConnection();
            $insertId = (int)$db->lastInsertId();
            
            // Log chi tiết sử dụng creation
            $this->logger->log(
                'vattu_thanh_ly_sudung_iso',
                'INSERT',
                $insertId,
                null,
                [
                    'vattu_stt' => $vattu_stt,
                    'soluong' => $soluong_thanhly,
                    'nguoisudung' => $data['nguoisudung'],
                    'bophan' => $data['bophan'],
                    'mucdich_sudung' => $data['mucdich_sudung']
                ]
            );
            
            // Lấy số lượng còn lại mới sau khi cập nhật
            $vattu_updated = $this->model->findById((int)$vattu_stt);
            
            // Đếm số lần thanh lý
            $chiTietList = $this->model->getChiTietSuDung((int)$vattu_stt);
            $so_lan_sudung = count($chiTietList);
            
            echo json_encode([
                'success' => true,
                'soluong_conlai_moi' => floatval($vattu_updated['soluong_conlai'] ?? 0),
                'so_lan_sudung' => $so_lan_sudung
            ]);
        } else {
            echo json_encode(['error' => 'Failed to add chi tiet']);
        }
        exit;
    }
    
    /**
     * API: Xóa chi tiết sử dụng
     */
    public function deleteChiTiet(): void
    {
        header('Content-Type: application/json');
        
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            echo json_encode(['error' => 'Invalid request method']);
            exit;
        }
        
        $id = $_POST['id'] ?? null;
        
        if (!$id) {
            echo json_encode(['error' => 'Missing id']);
            exit;
        }
        
        // Lấy thông tin chi tiết trước khi xóa để lấy vattu_stt
        $detail = $this->model->getChiTietById((int)$id);
        
        if ($this->model->deleteChiTietSuDung((int)$id)) {
            // Log chi tiết sử dụng deletion
            if ($detail) {
                $this->logger->log(
                    'vattu_thanh_ly_sudung_iso',
                    'DELETE',
                    (int)$id,
                    [
                        'vattu_stt' => $detail['vattu_stt'] ?? null,
                        'soluong' => $detail['soluong'] ?? null,
                        'nguoisudung' => $detail['nguoisudung'] ?? null,
                        'bophan' => $detail['bophan'] ?? null
                    ],
                    null
                );
            }
            
            // Lấy số lượng còn lại mới sau khi xóa (đã được cộng lại)
            if ($detail) {
                $vattu_updated = $this->model->findById((int)$detail['vattu_stt']);
                
                // Đếm số lần thanh lý
                $chiTietList = $this->model->getChiTietSuDung((int)$detail['vattu_stt']);
                $so_lan_sudung = count($chiTietList);
                
                echo json_encode([
                    'success' => true,
                    'soluong_conlai_moi' => floatval($vattu_updated['soluong_conlai'] ?? 0),
                    'so_lan_sudung' => $so_lan_sudung
                ]);
            } else {
                echo json_encode(['success' => true]);
            }
        } else {
            echo json_encode(['error' => 'Failed to delete chi tiet']);
        }
        exit;
    }
    
    /**
     * API: Sửa chi tiết sử dụng
     */
    public function editChiTiet(): void
    {
        header('Content-Type: application/json');
        
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            echo json_encode(['error' => 'Invalid request method']);
            exit;
        }
        
        $id = $_POST['id'] ?? null;
        
        if (!$id) {
            echo json_encode(['error' => 'Missing id']);
            exit;
        }
        
        // Lấy dữ liệu cũ trước khi update
        $oldDetail = $this->model->getChiTietById((int)$id);
        if (!$oldDetail) {
            echo json_encode(['error' => 'Không tìm thấy chi tiết sử dụng']);
            exit;
        }
        
        // Ghi chú không được sửa; số lượng được sửa và đồng bộ lại số lượng còn lại
        $data = [
            'nguoisudung' => $_POST['nguoisudung'] ?? null,
            'ngaysd_nhan' => $_POST['ngaysd_nhan'] ?? null,
            'bophan' => $_POST['bophan'] ?? null,
            'mucdich_sudung' => $_POST['mucdich_sudung'] ?? null,
        ];
        $newSoluong = isset($_POST['soluong']) && is_numeric($_POST['soluong'])
            ? floatval($_POST['soluong'])
            : floatval($oldDetail['soluong'] ?? 0);
        
        try {
            $result = $this->model->updateChiTietSuDung((int)$id, $data, $newSoluong);
        } catch (InvalidArgumentException $e) {
            echo json_encode(['error' => $e->getMessage()]);
            exit;
        } catch (Throwable $e) {
            echo json_encode(['error' => 'Failed to update chi tiet']);
            exit;
        }
        
        $this->logger->log(
            'vattu_thanh_ly_sudung_iso',
            'UPDATE',
            (int)$id,
            [
                'nguoisudung' => $oldDetail['nguoisudung'] ?? null,
                'bophan' => $oldDetail['bophan'] ?? null,
                'mucdich_sudung' => $oldDetail['mucdich_sudung'] ?? null,
                'soluong' => $result['old_soluong'],
                'soluong_conlai_vattu' => $result['soluong_conlai_old']
            ],
            [
                'nguoisudung' => $data['nguoisudung'],
                'bophan' => $data['bophan'],
                'mucdich_sudung' => $data['mucdich_sudung'],
                'soluong' => $result['new_soluong'],
                'soluong_conlai_vattu' => $result['soluong_conlai_new']
            ]
        );
        
        $vattuStt = (int)$oldDetail['vattu_stt'];
        echo json_encode([
            'success' => true,
            'soluong_conlai_moi' => $result['soluong_conlai_new'],
            'so_lan_sudung' => count($this->model->getChiTietSuDung($vattuStt))
        ]);
        exit;
    }
    
    /**
     * Xem chi tiết một vật tư
     */
    public function view(): void
    {
        try {
            $id = $_GET['id'] ?? null;
            
            if (!$id) {
                header('Location: /iso2/vattuthanhly.php?error=missing_id');
                exit;
            }
            
            // Lấy thông tin vật tư với stats
            $where = "WHERE v.stt = :stt";
            $params = [':stt' => (int)$id];
            $items = $this->model->getAllWithStats($where, $params);
            
            if (empty($items)) {
                header('Location: /iso2/vattuthanhly.php?error=not_found');
                exit;
            }
            
            $vattu = $items[0];
            
            // Lấy chi tiết sử dụng
            $chiTietList = $this->model->getChiTietSuDung((int)$id);
            
            // Lấy lịch sử thay đổi số lượng
            $lichSuList = $this->model->getLichSuThayDoi((int)$id);
            
            // Load danh sách đơn vị cho dropdown (nếu cần thêm chi tiết)
            $db = getDBConnection();
            $stmtDonVi = $db->query("SELECT madv, tendv FROM donvi_iso ORDER BY tendv ASC");
            $donViList = filterHiddenVatTuThanhLyDepartments(
                appendDvlTongHopGroups($stmtDonVi->fetchAll(PDO::FETCH_ASSOC))
            );
            
            require_once __DIR__ . '/../views/vattuthanhly/view.php';
        } catch (Exception $e) {
            error_log("Error in VatTuThanhLyController::view: " . $e->getMessage());
            header('Location: /iso2/vattuthanhly.php?error=view_failed');
            exit;
        }
    }
    
    /**
     * Tạo phiếu đặt hàng (order form)
     */
    public function taophieudathang(): void
    {
        try {
            // Lấy danh sách vật tư đã chọn
            $selectedIds = $_GET['ids'] ?? '';
            $ids = $selectedIds ? array_map('intval', explode(',', $selectedIds)) : [];
            
            // Nếu không có IDs, hiển thị trang chọn
            if (empty($ids)) {
                // Lấy tất cả vật tư để chọn
                $items = $this->model->getAllWithStats('', [], 1000, 0);
                
                // Load danh sách phân loại
                $db = getDBConnection();
                $stmtPhanLoai = $db->query("SELECT id, ma_phanloai, ten_phanloai, mau_sac FROM phanloai_vattu_thanh_ly_iso ORDER BY thu_tu ASC");
                $phanLoaiList = $stmtPhanLoai->fetchAll(PDO::FETCH_ASSOC);
                
                require_once __DIR__ . '/../views/vattuthanhly/chon_dathang.php';
                return;
            }
            
            // Lấy thông tin vật tư đã chọn
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $db = getDBConnection();
            $stmt = $db->prepare("
                SELECT 
                    stt,
                    mavattu,
                    ten_tienganh,
                    ten_tiengnga,
                    ten_tiengviet,
                    dactinhkt_tiengnga,
                    dactinhkt_tiengviet,
                    dvt_tiengnga,
                    dvt_tiengviet,
                    soluong_conlai,
                    dongia
                FROM vattu_thanh_ly_iso
                WHERE stt IN ($placeholders)
                ORDER BY FIELD(stt, " . implode(',', $ids) . ")
            ");
            $stmt->execute($ids);
            $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            require_once __DIR__ . '/../views/vattuthanhly/phieu_dathang.php';
        } catch (Exception $e) {
            error_log("Error in VatTuThanhLyController::taophieudathang: " . $e->getMessage());
            header('Location: /iso2/vattuthanhly.php?error=order_failed');
            exit;
        }
    }
    
    /**
     * Xuất phiếu đặt hàng ra Excel
     */
    public function xuatphieudathang(): void
    {
        try {
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                header('Location: /iso2/vattuthanhly.php');
                exit;
            }
            
            // Lấy dữ liệu từ form
            $items = $_POST['items'] ?? [];
            
            if (empty($items)) {
                header('Location: /iso2/vattuthanhly.php?error=no_items');
                exit;
            }

            if (function_exists('hasPermission') && hasPermission('vattu.edit')) {
                $db = getDBConnection();
                $db->beginTransaction();
                try {
                    $stmtUpdatePrice = $db->prepare(
                        'UPDATE vattu_thanh_ly_iso SET dongia = :dongia WHERE stt = :stt'
                    );

                    foreach ($items as $stt => $item) {
                        if (!is_array($item) || !ctype_digit((string)$stt) || (int)$stt < 1) {
                            throw new InvalidArgumentException('Dữ liệu vật tư không hợp lệ.');
                        }

                        $price = $item['dongia'] ?? '';
                        if ($price === '') {
                            continue;
                        }
                        if (!is_numeric($price) || !is_finite((float)$price) || (float)$price < 0) {
                            throw new InvalidArgumentException('Đơn giá không hợp lệ.');
                        }

                        $stmtUpdatePrice->execute([
                            ':dongia' => $price,
                            ':stt' => (int)$stt,
                        ]);
                    }

                    $db->commit();
                } catch (Throwable $e) {
                    if ($db->inTransaction()) {
                        $db->rollBack();
                    }
                    throw $e;
                }
            }
            
            // Tạo file Excel
            header('Content-Type: application/vnd.ms-excel; charset=utf-8');
            header('Content-Disposition: attachment; filename="Phieu_Dat_Hang_' . date('Y-m-d_His') . '.xls"');
            header('Pragma: no-cache');
            header('Expires: 0');
            
            echo "\xEF\xBB\xBF"; // UTF-8 BOM
            
            ?>
<html xmlns:o="urn:schemas-microsoft-com:office:office" 
      xmlns:x="urn:schemas-microsoft-com:office:excel"
      xmlns="http://www.w3.org/TR/REC-html40">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8">
    <style>
        table { border-collapse: collapse; width: 100%; }
        th, td { border: 1px solid black; padding: 5px; text-align: left; }
        th { background-color: #f2f2f2; font-weight: bold; }
        .center { text-align: center; }
        .header-row th { background-color: #4472C4; color: white; font-weight: bold; }
    </style>
</head>
<body>
    <h2 style="text-align: center;">PHIẾU ĐẶT HÀNG / ORDER FORM / ЗАКАЗ</h2>
    <p style="text-align: center;">Ngày / Date / Дата: <?= date('d/m/Y') ?></p>
    
    <table>
        <thead>
            <tr class="header-row">
                <th rowspan="2" class="center">П/п<br>(Stt)</th>
                <th colspan="3" class="center">Наименование (Tên hàng hóa)</th>
                <th rowspan="2">Тех. Характеристики<br>(Đặc tính kỹ thuật)</th>
                <th rowspan="2" class="center">Ед.изм<br>Đơn vị tính</th>
                <th rowspan="2" class="center">Объем<br>(Số lượng)</th>
                <th rowspan="2" class="center">Цена за единицу<br>(Đơn giá VNĐ)</th>
                <th rowspan="2">Примечание<br>(Ghi chú)</th>
            </tr>
            <tr class="header-row">
                <th>На Англ. Языке<br>(Tiếng Anh)</th>
                <th>На Русс. языке<br>(Tiếng Nga)</th>
                <th>На Вьетнам. Языке<br>(Tiếng Việt)</th>
            </tr>
            <tr>
                <th class="center">1</th>
                <th class="center">2</th>
                <th class="center">3</th>
                <th class="center">4</th>
                <th class="center">5</th>
                <th class="center">6</th>
                <th class="center">7</th>
                <th class="center">8</th>
                <th class="center">9</th>
            </tr>
        </thead>
        <tbody>
            <?php 
            $stt = 1;
            foreach ($items as $item): 
                $dactinhkt = !empty($item['dactinhkt_tiengnga']) || !empty($item['dactinhkt_tiengviet']) 
                    ? 'Xem YCKT/ Просмотр TT' 
                    : '';
            ?>
            <tr>
                <td class="center"><?= $stt++ ?></td>
                <td><?= htmlspecialchars($item['ten_tienganh'] ?? '') ?></td>
                <td><?= htmlspecialchars($item['ten_tiengnga'] ?? '') ?></td>
                <td><?= htmlspecialchars($item['ten_tiengviet'] ?? '') ?></td>
                <td><?= htmlspecialchars($dactinhkt) ?></td>
                <td class="center"><?= htmlspecialchars($item['dvt_tiengviet'] ?? $item['dvt_tiengnga'] ?? '') ?></td>
                <td class="center"><?= htmlspecialchars($item['soluong'] ?? '') ?></td>
                <td class="center"><?= htmlspecialchars($item['dongia'] ?? '') ?></td>
                <td><?= htmlspecialchars($item['ghichu'] ?? '') ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    
    <br><br>
    <table style="border: none;">
        <tr style="border: none;">
            <td style="border: none; width: 50%;">
                <strong>Người lập phiếu / Prepared by / Подготовлено:</strong><br><br>
                _______________________________
            </td>
            <td style="border: none; width: 50%;">
                <strong>Phê duyệt / Approved by / Утверждено:</strong><br><br>
                _______________________________
            </td>
        </tr>
    </table>
</body>
</html>
            <?php
            exit;
        } catch (Exception $e) {
            error_log("Error in VatTuThanhLyController::xuatphieudathang: " . $e->getMessage());
            header('Location: /iso2/vattuthanhly.php?error=export_failed');
            exit;
        }
    }
}
