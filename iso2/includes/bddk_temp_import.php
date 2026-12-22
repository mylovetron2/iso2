<?php
declare(strict_types=1);

use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

function bddkTempTextCell(Worksheet $sheet, string $address): ?string
{
    $cell = $sheet->getCell($address);
    if (in_array($cell->getDataType(), [DataType::TYPE_FORMULA, DataType::TYPE_ERROR], true)) {
        throw new InvalidArgumentException("Ô {$address} chứa công thức hoặc lỗi Excel.");
    }

    $value = $cell->getFormattedValue();
    if ($value === null || !is_scalar($value)) {
        return null;
    }

    $text = preg_replace('/\A[\p{Z}\s]+|[\p{Z}\s]+\z/u', '', (string)$value);
    if ($text === null) {
        throw new InvalidArgumentException("Ô {$address} không có dữ liệu UTF-8 hợp lệ.");
    }
    return $text === '' ? null : $text;
}

function bddkTempIsHeader(Worksheet $sheet, int $rowNumber): bool
{
    $expected = [
        'A' => 'STT',
        'B' => 'Tên thiết bị',
        'C' => 'Số S/N',
        'D' => 'Năm SX',
        'E' => 'Chính',
        'F' => 'Phụ trợ',
        'K' => 'Ghi chú',
    ];

    foreach ($expected as $column => $label) {
        $actual = bddkTempTextCell($sheet, $column . $rowNumber);
        if ($actual === null || mb_strtolower($actual, 'UTF-8') !== mb_strtolower($label, 'UTF-8')) {
            return false;
        }
    }

    for ($quarter = 1; $quarter <= 4; $quarter++) {
        $actual = bddkTempTextCell($sheet, chr(ord('F') + $quarter) . $rowNumber);
        if ($actual === null || preg_match('/\Aqu[iíyý]\s*' . $quarter . '\z/iu', $actual) !== 1) {
            return false;
        }
    }

    return true;
}

function bddkTempReadRows(Worksheet $sheet): array
{
    $lastRow = $sheet->getHighestDataRow();
    $headerRow = null;
    for ($rowNumber = 1; $rowNumber <= min($lastRow, 50); $rowNumber++) {
        if (bddkTempIsHeader($sheet, $rowNumber)) {
            $headerRow = $rowNumber;
            break;
        }
    }
    if ($headerRow === null) {
        throw new InvalidArgumentException('Không tìm thấy đủ tiêu đề 11 cột theo mẫu Excel BDDK.');
    }
    if ($lastRow - $headerRow > 10000) {
        throw new InvalidArgumentException('File có quá 10.000 dòng; hãy tách nhỏ file trước khi import.');
    }

    $rows = [];
    for ($rowNumber = $headerRow + 1; $rowNumber <= $lastRow; $rowNumber++) {
        $cells = [];
        foreach (range('A', 'K') as $column) {
            $cells[$column] = bddkTempTextCell($sheet, $column . $rowNumber);
        }
        if (count(array_filter($cells, static fn($value): bool => $value !== null)) === 0) {
            continue;
        }
        if ($cells['B'] === null) {
            throw new InvalidArgumentException("Dòng {$rowNumber}: thiếu tên thiết bị.");
        }

        $stt = null;
        if ($cells['A'] !== null) {
            if (!is_numeric($cells['A']) || (float)$cells['A'] < 0 || floor((float)$cells['A']) !== (float)$cells['A']) {
                throw new InvalidArgumentException("Dòng {$rowNumber}: STT phải là số nguyên không âm.");
            }
            $stt = (int)$cells['A'];
        }

        $rows[] = [
            'stt' => $stt,
            'ten_thietbi' => $cells['B'],
            'so_serial' => $cells['C'],
            'nam_sx' => $cells['D'],
            'donvi_lam_chinh' => $cells['E'],
            'donvi_lam_phu' => $cells['F'],
            'qui_1' => $cells['G'],
            'qui_2' => $cells['H'],
            'qui_3' => $cells['I'],
            'qui_4' => $cells['J'],
            'ghi_chu' => $cells['K'],
        ];
    }

    if ($rows === []) {
        throw new InvalidArgumentException('File Excel không có dòng thiết bị để import.');
    }
    return $rows;
}

function bddkTempLoadRows(string $path): array
{
    $reader = IOFactory::createReaderForFile($path);
    $reader->setReadDataOnly(true);
    $spreadsheet = $reader->load($path);
    try {
        return bddkTempReadRows($spreadsheet->getActiveSheet());
    } finally {
        $spreadsheet->disconnectWorksheets();
    }
}

function bddkTempTableExists(PDO $db): bool
{
    $statement = $db->prepare(
        'SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?'
    );
    $statement->execute(['import_temp_bddk']);
    return (int)$statement->fetchColumn() > 0;
}

function bddkTempInsertRows(PDO $db, array $rows): int
{
    $statement = $db->prepare(
        'INSERT INTO import_temp_bddk (
            stt, ten_thietbi, so_serial, nam_sx, donvi_lam_chinh, donvi_lam_phu,
            qui_1, qui_2, qui_3, qui_4, ghi_chu
        ) VALUES (
            :stt, :ten_thietbi, :so_serial, :nam_sx, :donvi_lam_chinh, :donvi_lam_phu,
            :qui_1, :qui_2, :qui_3, :qui_4, :ghi_chu
        )'
    );
    foreach ($rows as $row) {
        $statement->execute($row);
    }
    return count($rows);
}
