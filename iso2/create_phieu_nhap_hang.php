<?php
declare(strict_types=1);

require_once __DIR__ . '/vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

require_once __DIR__ . '/includes/phieu_dat_hang_excel_import.php';

$isCli = PHP_SAPI === 'cli';
if (!$isCli) {
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }

    if (!isLoggedIn()) {
        $_SESSION['redirect_after_login'] = $_SERVER['REQUEST_URI'] ?? 'create_phieu_nhap_hang.php';
        header('Location: login.php');
        exit;
    }
    if (!hasPermission('phieudathang.create')) {
        http_response_code(403);
        exit('Bạn không có quyền tạo phiếu nhập hàng.');
    }
}

function phieuNhapHangTextCell($sheet, string $column, int $row): string
{
    $cell = $sheet->getCell($column . $row);
    if ($cell->getDataType() === DataType::TYPE_FORMULA) {
        throw new InvalidArgumentException("Dòng {$row}, cột {$column}: không nhận công thức.");
    }

    $value = $cell->getValue();
    if ($value === null || $value === '') {
        return '';
    }
    if (!is_scalar($value)) {
        throw new InvalidArgumentException("Dòng {$row}, cột {$column}: dữ liệu không hợp lệ.");
    }

    return trim((string)$value);
}

function phieuNhapHangNumberCell(
    $sheet,
    string $column,
    int $row,
    string $label,
    ?float $default = null
): float {
    $cell = $sheet->getCell($column . $row);
    if ($cell->getDataType() === DataType::TYPE_FORMULA) {
        throw new InvalidArgumentException("Dòng {$row}, {$label}: không nhận công thức.");
    }

    $value = $cell->getValue();
    if ($value === null || $value === '') {
        if ($default !== null) {
            return $default;
        }
        throw new InvalidArgumentException("Dòng {$row}: thiếu {$label}.");
    }
    if (is_int($value) || is_float($value)) {
        $number = (float)$value;
    } elseif (is_string($value)) {
        $normalized = preg_replace('/[\s\p{Z}]+/u', '', trim($value));
        if ($normalized === null || $normalized === '') {
            if ($default !== null) {
                return $default;
            }
            throw new InvalidArgumentException("Dòng {$row}: thiếu {$label}.");
        }

        $commaPosition = strrpos($normalized, ',');
        $dotPosition = strrpos($normalized, '.');
        if ($commaPosition !== false && $dotPosition !== false) {
            if ($commaPosition > $dotPosition) {
                $normalized = str_replace('.', '', $normalized);
                $normalized = str_replace(',', '.', $normalized);
            } else {
                $normalized = str_replace(',', '', $normalized);
            }
        } elseif ($commaPosition !== false) {
            $normalized = preg_match('/^-?\d{1,3}(,\d{3})+$/D', $normalized)
                ? str_replace(',', '', $normalized)
                : str_replace(',', '.', $normalized);
        } elseif ($dotPosition !== false
            && preg_match('/^-?\d{1,3}(\.\d{3})+$/D', $normalized)) {
            $normalized = str_replace('.', '', $normalized);
        }

        if (!is_numeric($normalized)) {
            throw new InvalidArgumentException("Dòng {$row}: {$label} không phải số hợp lệ.");
        }
        $number = (float)$normalized;
    } else {
        throw new InvalidArgumentException("Dòng {$row}: {$label} không phải số hợp lệ.");
    }

    if (!is_finite($number) || $number < 0) {
        throw new InvalidArgumentException("Dòng {$row}: {$label} phải là số không âm.");
    }

    return $number;
}

function validatePhieuNhapHangHeaders($sheet): void
{
    $headers = [
        'A' => ['stt', 'п/п'],
        'B' => ['tiếng nga', 'русс'],
        'C' => ['tiếng việt', 'вьетнам'],
        'D' => ['đơn vị', 'ед.изм'],
        'E' => ['sl cần', 'số lượng', 'кол-во'],
        'F' => ['đơn giá', 'цена'],
        'G' => ['hệ số', 'коэ'],
        'H' => ['tổng giá trị', 'стоимость'],
        'I' => ['ghi chú', 'примечание'],
        'J' => ['mã vật tư'],
        'K' => ['vật tư/công cụ'],
        'L' => ['người sử dụng'],
    ];
    foreach ($headers as $column => $expected) {
        $header = '';
        foreach ([1, 2] as $row) {
            $cell = $sheet->getCell($column . $row);
            $value = $cell->getValue();
            if ($cell->getDataType() === DataType::TYPE_FORMULA || ($value !== null && !is_scalar($value))) {
                throw new InvalidArgumentException("Không đúng mẫu Excel: tiêu đề cột {$column} không hợp lệ.");
            }
            $header .= ' ' . (string)($value ?? '');
        }
        $header = preg_replace('/[\s\p{Z}\p{Cf}]+/u', '', mb_strtolower($header, 'UTF-8'));
        $valid = false;
        foreach ($expected as $label) {
            $needle = preg_replace('/[\s\p{Z}\p{Cf}]+/u', '', $label);
            if ($header !== null && $needle !== null && mb_strpos($header, $needle, 0, 'UTF-8') !== false) {
                $valid = true;
                break;
            }
        }
        if (!$valid) {
            throw new InvalidArgumentException(
                "Không đúng mẫu Excel: tiêu đề cột {$column} cần chứa '{$expected[0]}'."
            );
        }
    }
}

function readPhieuNhapHangRows($sourceSheet, bool $skipInvalidQuantities = false): array
{
    validatePhieuNhapHangHeaders($sourceSheet);
    if ($sourceSheet->getHighestDataRow() > 10003) {
        throw new InvalidArgumentException('File vượt quá 10.000 dòng dữ liệu.');
    }

    $rows = [];
    for ($sourceRow = 4, $lastRow = $sourceSheet->getHighestDataRow(); $sourceRow <= $lastRow; $sourceRow++) {
        $hasData = false;
        foreach (['B', 'C', 'D', 'E', 'F', 'G', 'I', 'J', 'K', 'L'] as $column) {
            $value = $sourceSheet->getCell($column . $sourceRow)->getValue();
            if ($value !== null && $value !== '') {
                $hasData = true;
                break;
            }
        }
        if (!$hasData) {
            continue;
        }
        try {
            $quantity = phieuNhapHangNumberCell($sourceSheet, 'E', $sourceRow, 'số lượng');
            if ($skipInvalidQuantities && ($quantity <= 0 || floor($quantity) !== $quantity)) {
                throw new InvalidArgumentException("Dòng {$sourceRow}: số lượng đặt phải là số nguyên lớn hơn 0.");
            }
        } catch (InvalidArgumentException $e) {
            if (!$skipInvalidQuantities) {
                throw $e;
            }
            $rawQuantity = $sourceSheet->getCell('E' . $sourceRow)->getValue();
            $rawCode = $sourceSheet->getCell('J' . $sourceRow)->getValue();
            $rawName = $sourceSheet->getCell('C' . $sourceRow)->getValue();
            $rows[] = [
                'source_row' => $sourceRow,
                'material_code' => is_scalar($rawCode) ? (string)$rawCode : '',
                'vietnamese_name' => is_scalar($rawName) ? (string)$rawName : '',
                'quantity' => null,
                'quantity_raw' => is_scalar($rawQuantity) ? (string)$rawQuantity : '',
                'quantity_error' => $e->getMessage(),
                'unit_price' => null,
            ];
            continue;
        }
        $texts = [];
        foreach (['B', 'C', 'D', 'I', 'J', 'K', 'L'] as $column) {
            $texts[$column] = phieuNhapHangTextCell($sourceSheet, $column, $sourceRow);
        }
        if ($texts['B'] === '' && $texts['C'] === '' && $texts['J'] === '') {
            throw new InvalidArgumentException("Dòng {$sourceRow}: cần có tên vật tư hoặc mã vật tư.");
        }
        $rows[] = [
            'source_row' => $sourceRow,
            'russian_name' => $texts['B'],
            'vietnamese_name' => $texts['C'],
            'unit' => $texts['D'],
            'quantity' => $quantity,
            'unit_price' => phieuNhapHangNumberCell($sourceSheet, 'F', $sourceRow, 'đơn giá', 0),
            'coefficient' => phieuNhapHangNumberCell($sourceSheet, 'G', $sourceRow, 'hệ số', 1),
            'note' => $texts['I'],
            'material_code' => $texts['J'],
            'material_type' => $texts['K'],
            'user' => $texts['L'],
        ];
    }
    if ($rows === []) {
        throw new InvalidArgumentException('File Excel không có dòng vật tư để tạo phiếu.');
    }
    return $rows;
}

function createPhieuNhapHangFromExcel(string $inputPath, string $outputPath): int
{
    $inputRealPath = realpath($inputPath);
    if ($inputRealPath === false || !is_file($inputRealPath) || !is_readable($inputRealPath)) {
        throw new InvalidArgumentException('Không tìm thấy hoặc không đọc được file Excel đầu vào.');
    }
    if (strtolower(pathinfo($outputPath, PATHINFO_EXTENSION)) !== 'xlsx') {
        throw new InvalidArgumentException('File đầu ra phải có phần mở rộng .xlsx.');
    }
    if (file_exists($outputPath)) {
        throw new InvalidArgumentException('File đầu ra đã tồn tại; hãy chọn tên file khác.');
    }
    $outputDirectory = realpath(dirname($outputPath));
    if ($outputDirectory === false || !is_dir($outputDirectory) || !is_writable($outputDirectory)) {
        throw new InvalidArgumentException('Thư mục đầu ra không tồn tại hoặc không ghi được.');
    }

    $sourceBook = IOFactory::load($inputRealPath);
    try {
        $sourceSheet = $sourceBook->getActiveSheet();
        $rows = readPhieuNhapHangRows($sourceSheet);

        $outputBook = new Spreadsheet();
        try {
            $sheet = $outputBook->getActiveSheet();
            $sheet->setTitle('Phiếu nhập hàng');

            $headers = [
                'A' => "п/п\n(Stt)",
                'B' => "На Русс. языке\n(Tiếng Nga)",
                'C' => "На Вьетнам. языке\n(Tiếng Việt)",
                'D' => "Ед.изм\n(Đơn vị tính)",
                'E' => "Кол-во закупки\n(SL cần)",
                'F' => "Цена\n(Đơn giá VND)",
                'G' => "Коэф-т повышения цен\n(Hệ số)",
                'H' => "Стоимость\nTổng giá trị (VND)\n8=5x6x7",
                'I' => "Примечание\n(Ghi chú)",
                'J' => 'Mã vật tư',
                'K' => 'Vật tư/Công cụ',
                'L' => 'Người sử dụng',
            ];
            foreach ($headers as $column => $header) {
                $sheet->mergeCells($column . '1:' . $column . '2');
                $sheet->setCellValue($column . '1', $header);
            }
            for ($columnIndex = 1; $columnIndex <= 7; $columnIndex++) {
                $sheet->setCellValue([$columnIndex, 3], $columnIndex);
            }
            $sheet->setCellValue('H3', '8=5x6x7');
            $sheet->setCellValue('I3', 9);

            $widths = [
                'A' => 8, 'B' => 40, 'C' => 40, 'D' => 12, 'E' => 14, 'F' => 16,
                'G' => 13, 'H' => 18, 'I' => 42, 'J' => 20, 'K' => 18, 'L' => 24,
            ];
            foreach ($widths as $column => $width) {
                $sheet->getColumnDimension($column)->setWidth($width);
            }

            $sheet->getRowDimension(1)->setRowHeight(34);
            $sheet->getRowDimension(2)->setRowHeight(30);
            $sheet->getRowDimension(3)->setRowHeight(20);
            $sheet->getStyle('A1:L3')->getFont()->setBold(true);
            $sheet->getStyle('A1:L3')->getAlignment()
                ->setHorizontal(Alignment::HORIZONTAL_CENTER)
                ->setVertical(Alignment::VERTICAL_CENTER)
                ->setWrapText(true);
            $sheet->getStyle('A1:L3')->getFill()
                ->setFillType(Fill::FILL_SOLID)
                ->getStartColor()->setARGB('FFD9D9D9');
            $sheet->getStyle('A1:L3')->getBorders()->getAllBorders()
                ->setBorderStyle(Border::BORDER_THIN);

            foreach ($rows as $index => $row) {
                $outputRow = $index + 4;
                $sheet->setCellValue("A{$outputRow}", $index + 1);
                foreach ([
                    'B' => 'russian_name',
                    'C' => 'vietnamese_name',
                    'D' => 'unit',
                    'I' => 'note',
                    'J' => 'material_code',
                    'K' => 'material_type',
                    'L' => 'user',
                ] as $column => $key) {
                    $sheet->setCellValueExplicit(
                        $column . $outputRow,
                        $row[$key],
                        DataType::TYPE_STRING
                    );
                }
                $sheet->setCellValue("E{$outputRow}", $row['quantity']);
                $sheet->setCellValue("F{$outputRow}", $row['unit_price']);
                $sheet->setCellValue("G{$outputRow}", $row['coefficient']);
                $sheet->setCellValue("H{$outputRow}", "=E{$outputRow}*F{$outputRow}*G{$outputRow}");
                $sheet->getStyle("A{$outputRow}:L{$outputRow}")->getBorders()->getAllBorders()
                    ->setBorderStyle(Border::BORDER_THIN);
                $sheet->getStyle("A{$outputRow}:L{$outputRow}")->getAlignment()
                    ->setVertical(Alignment::VERTICAL_CENTER);
                $sheet->getStyle("A{$outputRow}")->getAlignment()
                    ->setHorizontal(Alignment::HORIZONTAL_CENTER);
                $sheet->getStyle("D{$outputRow}:G{$outputRow}")->getAlignment()
                    ->setHorizontal(Alignment::HORIZONTAL_CENTER);
                $sheet->getStyle("H{$outputRow}")->getAlignment()
                    ->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                $sheet->getStyle("B{$outputRow}:C{$outputRow}")->getAlignment()->setWrapText(true);
                $sheet->getStyle("I{$outputRow}:L{$outputRow}")->getAlignment()->setWrapText(true);
                $sheet->getRowDimension($outputRow)->setRowHeight(30);
            }

            $lastOutputRow = count($rows) + 3;
            $sheet->getStyle("E4:E{$lastOutputRow}")
                ->getNumberFormat()->setFormatCode('#,##0.##');
            $sheet->getStyle("F4:F{$lastOutputRow}")
                ->getNumberFormat()->setFormatCode('#,##0.##');
            $sheet->getStyle("G4:G{$lastOutputRow}")
                ->getNumberFormat()->setFormatCode('0.00');
            $sheet->getStyle("H4:H{$lastOutputRow}")
                ->getNumberFormat()->setFormatCode('#,##0');

            $sheet->freezePane('A4');
            $sheet->getPageSetup()->setOrientation(PageSetup::ORIENTATION_LANDSCAPE);
            $sheet->getPageSetup()->setFitToWidth(1);
            $sheet->getPageSetup()->setFitToHeight(0);
            $sheet->getPageSetup()->setFitToPage(true);
            $sheet->getPageSetup()->setRowsToRepeatAtTopByStartAndEnd(1, 3);

            (new Xlsx($outputBook))->save($outputPath);
        } finally {
            $outputBook->disconnectWorksheets();
        }

        return count($rows);
    } finally {
        $sourceBook->disconnectWorksheets();
    }
}

if ($isCli && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    if ($argc < 2 || $argc > 3) {
        fwrite(
            STDERR,
            "Cách dùng: php create_phieu_nhap_hang.php <file_nguon.xlsx|xls> [file_dau_ra.xlsx]\n"
            . "File nguồn theo mẫu: tiêu đề ở dòng 1-2, dữ liệu từ dòng 4, cột A-L như ảnh.\n"
        );
        exit(2);
    }

    $inputPath = $argv[1];
    $outputPath = $argv[2] ?? (
        dirname($inputPath) . DIRECTORY_SEPARATOR
        . pathinfo($inputPath, PATHINFO_FILENAME)
        . '_phieu_nhap_hang_' . date('Ymd_His') . '.xlsx'
    );

    try {
        $rowCount = createPhieuNhapHangFromExcel($inputPath, $outputPath);
        fwrite(STDOUT, "Đã tạo phiếu nhập hàng: {$outputPath} ({$rowCount} dòng vật tư).\n");
    } catch (Throwable $e) {
        fwrite(STDERR, "Không thể tạo phiếu nhập hàng: " . $e->getMessage() . "\n");
        exit(1);
    }
} elseif (!$isCli) {
    $uploadError = null;
    $previewState = $_SESSION['phieu_dathang_excel_preview'] ?? null;
    if (is_array($previewState) && ($previewState['expires'] ?? 0) < time()) {
        unset($_SESSION['phieu_dathang_excel_preview']);
        $previewState = null;
    }
    if (!isset($_SESSION['csrf_phieu_nhap_hang'])) {
        $_SESSION['csrf_phieu_nhap_hang'] = bin2hex(random_bytes(32));
    }
    $csrfToken = $_SESSION['csrf_phieu_nhap_hang'];
    $selected = [];
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        try {
            $postedToken = $_POST['csrf_token'] ?? '';
            if (!is_string($postedToken) || !hash_equals($csrfToken, $postedToken)) {
                throw new InvalidArgumentException('Phiên biểu mẫu không hợp lệ. Vui lòng tải lại trang và thử lại.');
            }
            $action = $_POST['action'] ?? '';
            if ($action === 'preview') {
                unset($_SESSION['phieu_dathang_excel_preview']);
                $previewState = null;
                $upload = $_FILES['source_file'] ?? null;
                if (!is_array($upload) || ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK
                    || !is_string($upload['name'] ?? null) || !is_string($upload['tmp_name'] ?? null)
                    || !is_int($upload['size'] ?? null) || !is_uploaded_file($upload['tmp_name'])) {
                    throw new InvalidArgumentException('Vui lòng tải lên file Excel hợp lệ.');
                }
                if ($upload['size'] <= 0 || $upload['size'] > 10 * 1024 * 1024) {
                    throw new InvalidArgumentException('File phải có dữ liệu và không vượt quá 10 MB.');
                }
                if (!in_array(strtolower(pathinfo($upload['name'], PATHINFO_EXTENSION)), ['xls', 'xlsx'], true)) {
                    throw new InvalidArgumentException('Chỉ chấp nhận file Excel .xls hoặc .xlsx.');
                }
                $type = IOFactory::identify($upload['tmp_name'], ['Xlsx', 'Xls']);
                $book = IOFactory::createReader($type)->load($upload['tmp_name']);
                try {
                    $rows = readPhieuNhapHangRows($book->getActiveSheet(), true);
                } finally {
                    $book->disconnectWorksheets();
                }
                if (count($rows) > 500) {
                    throw new InvalidArgumentException('Mỗi phiếu tối đa 500 dòng; hãy chia file thành nhiều phiếu.');
                }
                $previewState = [
                    'rows' => $rows,
                    'token' => bin2hex(random_bytes(32)),
                    'expires' => time() + 1800,
                ];
                $_SESSION['phieu_dathang_excel_preview'] = $previewState;
            } elseif ($action === 'create') {
                $confirm = $_POST['confirmation'] ?? '';
                if (!is_array($previewState) || !is_string($confirm)
                    || !hash_equals($previewState['token'], $confirm)) {
                    throw new InvalidArgumentException('Phiên xem trước đã hết hạn. Vui lòng tải file lên lại.');
                }
                $selected = $_POST['material'] ?? [];
                $supplier = $_POST['nha_cung_cap'] ?? '';
                $contract = $_POST['so_hd_ncc'] ?? '';
                if (!is_array($selected) || !is_string($supplier) || !is_string($contract)) {
                    throw new InvalidArgumentException('Dữ liệu xác nhận không hợp lệ.');
                }
                $validRows = phieuDatHangExcelImportableRows($previewState['rows']);
                if ($validRows === []) {
                    throw new InvalidArgumentException('Không có dòng nào có số lượng hợp lệ để tạo phiếu.');
                }
                $db = getDBConnection();
                $orderId = phieuDatHangExcelCreate(
                    $db, $validRows, $selected, (int)$_SESSION['user_id'], trim($supplier), trim($contract)
                );
                unset($_SESSION['phieu_dathang_excel_preview']);
                require_once __DIR__ . '/includes/ActivityLogger.php';
                (new ActivityLogger($db))->log(
                    'phieu_dat_hang', 'INSERT', $orderId, null,
                    ['status' => 'ordered', 'item_count' => count($validRows), 'description' => 'Tạo phiếu đặt hàng từ Excel']
                );
                $skippedRows = array_diff_key($previewState['rows'], $validRows);
                $_SESSION['phieu_dathang_excel_result'] = [
                    'order_id' => $orderId,
                    'imported' => count($validRows),
                    'skipped' => array_column($skippedRows, 'source_row'),
                ];
                $_SESSION['success'] = 'Đã tạo phiếu đặt hàng từ Excel. Tồn kho chưa thay đổi.';
                header('Location: phieudathang.php?action=view&id=' . $orderId);
                exit;
            } else {
                throw new InvalidArgumentException('Thao tác không hợp lệ.');
            }
        } catch (InvalidArgumentException $e) {
            $uploadError = $e->getMessage();
        } catch (Throwable $e) {
            error_log('Error importing order from Excel: ' . $e->getMessage());
            $uploadError = 'Không thể import phiếu; dữ liệu chưa được lưu. Vui lòng kiểm tra file và nhật ký lỗi.';
        }
    }

    $inventory = [];
    $matches = [];
    $validRows = [];
    if (is_array($previewState)) {
        $validRows = phieuDatHangExcelImportableRows($previewState['rows']);
        if ($validRows !== []) {
            $inventory = phieuDatHangExcelInventory(getDBConnection());
            $matches = phieuDatHangExcelMatches($validRows, $inventory);
        }
    }
    $escape = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $supplierInput = is_string($_POST['nha_cung_cap'] ?? null) ? $_POST['nha_cung_cap'] : '';
    $contractInput = is_string($_POST['so_hd_ncc'] ?? null) ? $_POST['so_hd_ncc'] : '';
    $materialLabel = static fn(array $item): string => sprintf(
        'ID %s | %s | %s | P/N: %s | Serial: %s | Tồn: %s',
        $item['stt'], $item['mavattu'] ?? '', $item['ten_tiengviet'] ?? '',
        $item['so_pn'] ?? '', $item['so_serial'] ?? '', $item['soluong_conlai'] ?? ''
    );
    $title = 'Import Excel - Tạo phiếu đặt hàng';
    require_once __DIR__ . '/views/layouts/header.php';
    ?>
    <div class="container mx-auto px-4 py-6">
        <div class="max-w-7xl mx-auto bg-white rounded-lg shadow-md p-6">
            <h1 class="text-2xl font-bold text-gray-800 mb-3">
                <i class="fas fa-file-import text-blue-600 mr-2"></i>Import Excel tạo phiếu đặt hàng
            </h1>
            <p class="text-gray-600 mb-5">
                Phiếu được tạo ở trạng thái đã đặt, chưa tăng tồn kho. Đơn giá lấy từ cột F, không nhân hệ số cột G.
                Cột vật tư/công cụ và người sử dụng được lưu vào ghi chú từng dòng.
            </p>

            <?php if ($uploadError !== null): ?>
                <div class="bg-red-100 border border-red-300 text-red-800 px-4 py-3 rounded mb-5" role="alert">
                    <?= $escape($uploadError) ?>
                </div>
            <?php endif; ?>

            <form method="POST" enctype="multipart/form-data" class="space-y-5">
                <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
                <input type="hidden" name="action" value="preview">
                <input type="hidden" name="MAX_FILE_SIZE" value="10485760">
                <div>
                    <label for="source_file" class="block text-sm font-semibold text-gray-700 mb-2">
                        File Excel nguồn (.xls, .xlsx)
                    </label>
                    <input id="source_file" name="source_file" type="file" accept=".xls,.xlsx"
                           required class="block w-full border border-gray-300 rounded px-3 py-2">
                    <p class="text-sm text-gray-500 mt-2">
                        Tối đa 10 MB và 500 dòng. Tiêu đề ở dòng 1–2, dữ liệu từ dòng 4; các cột A–L theo mẫu.
                    </p>
                </div>
                <div class="flex flex-wrap gap-3">
                    <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white px-5 py-2 rounded font-semibold">
                        <i class="fas fa-upload mr-2"></i>Tải file và xem trước
                    </button>
                    <a href="phieudathang.php" class="bg-gray-500 hover:bg-gray-600 text-white px-5 py-2 rounded">
                        Quay lại phiếu đặt hàng
                    </a>
                </div>
            </form>

            <?php if (is_array($previewState)): ?>
                <form method="POST" class="mt-8">
                    <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
                    <input type="hidden" name="confirmation" value="<?= $escape($previewState['token']) ?>">
                    <input type="hidden" name="action" value="create">
                    <h2 class="text-lg font-bold mb-3">
                        Xem trước <?= count($previewState['rows']) ?> dòng:
                        <?= count($validRows) ?> dòng hợp lệ,
                        <?= count($previewState['rows']) - count($validRows) ?> dòng bỏ qua
                    </h2>
                    <p class="text-sm text-amber-700 mb-3">Dòng có số lượng sai được hiển thị bên dưới và sẽ không được lưu vào phiếu.</p>
                    <p class="text-sm mb-3">Mã khớp duy nhất được chọn tự động; mã không tìm thấy hoặc trùng cần chọn vật tư theo ID trong danh sách.</p>
                    <datalist id="inventory-list">
                        <?php foreach ($inventory as $item): ?>
                            <option value="<?= (int)$item['stt'] ?>" label="<?= $escape($materialLabel($item)) ?>"></option>
                        <?php endforeach; ?>
                    </datalist>
                    <div class="overflow-x-auto">
                        <table class="w-full text-sm border">
                            <thead class="bg-gray-100"><tr>
                                <th class="border p-2">Dòng</th><th class="border p-2">Mã Excel / tên</th>
                                <th class="border p-2">Số lượng</th><th class="border p-2">Đơn giá</th>
                                <th class="border p-2">Vật tư trong hệ thống</th><th class="border p-2">Kết quả</th>
                            </tr></thead>
                            <tbody>
                            <?php foreach ($previewState['rows'] as $index => $row): ?>
                                <?php $selectedValue = is_scalar($selected[$index] ?? null) ? (string)$selected[$index] : ''; ?>
                                <tr<?= isset($validRows[$index]) ? '' : ' class="bg-amber-50"' ?>>
                                    <td class="border p-2"><?= (int)$row['source_row'] ?></td>
                                    <td class="border p-2"><?= $escape($row['material_code']) ?><br><?= $escape($row['vietnamese_name']) ?></td>
                                    <td class="border p-2 text-right"><?= $escape($row['quantity'] ?? ($row['quantity_raw'] ?? '')) ?></td>
                                    <td class="border p-2 text-right"><?= $escape($row['unit_price'] ?? '') ?></td>
                                    <td class="border p-2">
                                        <?php if (!isset($validRows[$index])): ?>
                                            Không áp dụng
                                        <?php elseif (count($matches[$index]) === 1): ?>
                                            <input type="hidden" name="material[<?= $index ?>]" value="<?= (int)$matches[$index][0]['stt'] ?>">
                                            <?= $escape($materialLabel($matches[$index][0])) ?>
                                        <?php elseif (count($matches[$index]) > 1): ?>
                                            <select name="material[<?= $index ?>]" required class="border rounded p-2 w-full">
                                                <option value="">Mã bị trùng: chọn vật tư</option>
                                                <?php foreach ($matches[$index] as $item): ?>
                                                    <option value="<?= (int)$item['stt'] ?>" <?= $selectedValue === (string)$item['stt'] ? 'selected' : '' ?>><?= $escape($materialLabel($item)) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        <?php else: ?>
                                            <label class="block text-red-700 text-xs mb-1">Không tìm thấy mã; tìm và chọn ID vật tư</label>
                                            <input type="text" name="material[<?= $index ?>]" list="inventory-list" required
                                                   value="<?= $escape($selectedValue) ?>" class="border rounded p-2 w-full"
                                                   placeholder="Nhập hoặc chọn ID vật tư">
                                        <?php endif; ?>
                                    </td>
                                    <td class="border p-2">
                                        <?php if (!isset($validRows[$index])): ?>
                                            <span class="text-amber-800 font-semibold">Bỏ qua:</span>
                                            <?= $escape($row['quantity_error'] ?? 'Số lượng đặt phải là số nguyên lớn hơn 0.') ?>
                                        <?php else: ?>
                                            Số lượng hợp lệ
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php if ($validRows !== []): ?>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 my-4">
                        <label>Nhà cung cấp (tùy chọn)<input type="text" name="nha_cung_cap" value="<?= $escape($supplierInput) ?>" class="block w-full border rounded p-2"></label>
                        <label>Số hợp đồng NCC (tùy chọn)<input type="text" name="so_hd_ncc" value="<?= $escape($contractInput) ?>" class="block w-full border rounded p-2"></label>
                    </div>
                    <button type="submit" class="bg-green-600 hover:bg-green-700 text-white px-5 py-2 rounded font-semibold">
                        Xác nhận tạo phiếu đặt hàng
                    </button>
                    <?php else: ?>
                        <p role="alert" class="mt-4 text-red-700 font-semibold">Không có dòng nào hợp lệ để tạo phiếu. Vui lòng chỉnh sửa file và tải lại.</p>
                    <?php endif; ?>
                </form>
            <?php endif; ?>
        </div>
    </div>
    <?php
    require_once __DIR__ . '/views/layouts/footer.php';
}
