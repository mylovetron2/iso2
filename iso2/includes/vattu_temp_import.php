<?php
declare(strict_types=1);

use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

function vattuTempTrim(string $value): string
{
    $trimmed = preg_replace('/\A[\p{Z}\s]+|[\p{Z}\s]+\z/u', '', $value);
    if ($trimmed === null) {
        throw new InvalidArgumentException('Dữ liệu Excel không phải UTF-8 hợp lệ.');
    }
    return $trimmed;
}

function vattuTempTextCell(Worksheet $sheet, string $address): ?string
{
    $cell = $sheet->getCell($address);
    if (in_array($cell->getDataType(), [DataType::TYPE_FORMULA, DataType::TYPE_ERROR], true)) {
        throw new InvalidArgumentException("Ô {$address} chứa công thức hoặc lỗi Excel.");
    }

    $value = $cell->getFormattedValue();
    if ($value === null) {
        return null;
    }
    if (!is_scalar($value)) {
        throw new InvalidArgumentException("Ô {$address} có kiểu dữ liệu không hỗ trợ.");
    }

    $text = vattuTempTrim((string)$value);
    return $text === '' ? null : $text;
}

function vattuTempNumberCell(Worksheet $sheet, string $address, int $rowNumber): ?float
{
    $cell = $sheet->getCell($address);
    if (in_array($cell->getDataType(), [DataType::TYPE_FORMULA, DataType::TYPE_ERROR], true)) {
        throw new InvalidArgumentException("Dòng {$rowNumber}: ô {$address} chứa công thức hoặc lỗi Excel.");
    }

    $value = $cell->getValue();
    if ($value === null || $value === '') {
        return null;
    }
    if (is_int($value) || is_float($value)) {
        if (!is_finite((float)$value)) {
            throw new InvalidArgumentException("Dòng {$rowNumber}: giá trị tại ô {$address} không hợp lệ.");
        }
        return (float)$value;
    }
    if (!is_string($value)) {
        throw new InvalidArgumentException("Dòng {$rowNumber}: giá trị tại ô {$address} không phải số.");
    }

    $number = vattuTempTrim($value);
    $number = preg_replace('/[\s\p{Z}]+/u', '', $number) ?? $number;
    $comma = strrpos($number, ',');
    $dot = strrpos($number, '.');
    if ($comma !== false && $dot !== false) {
        if ($comma > $dot) {
            $number = str_replace('.', '', $number);
            $number = str_replace(',', '.', $number);
        } else {
            $number = str_replace(',', '', $number);
        }
    } elseif ($comma !== false) {
        if (substr_count($number, ',') > 1 || preg_match('/,\d{3}$/', $number) === 1) {
            $number = str_replace(',', '', $number);
        } else {
            $number = str_replace(',', '.', $number);
        }
    }

    if (!is_numeric($number) || !is_finite((float)$number)) {
        throw new InvalidArgumentException("Dòng {$rowNumber}: giá trị tại ô {$address} không phải số hợp lệ.");
    }
    return (float)$number;
}

function vattuTempCategory(string $title): array
{
    $parts = preg_split('/\s+-\s+/u', $title, 2);
    if (is_array($parts) && count($parts) === 2) {
        return ['ma_loai' => trim($parts[0]), 'ten_loai' => trim($parts[1])];
    }
    return ['ma_loai' => $title, 'ten_loai' => null];
}

function vattuTempIsCategoryTitle(string $title): bool
{
    return preg_match('/\A[\p{L}\p{N}][\p{L}\p{N}.,_\/-]*\s+-\s+\S/u', $title) === 1;
}

function vattuTempReadRows(Worksheet $sheet): array
{
    $headers = [
        'B1' => 'Mã vật tư',
        'C1' => 'Tên vật tư',
        'N1' => 'Số lượng',
        'O1' => 'Giá trị',
    ];
    foreach ($headers as $address => $expected) {
        $actual = vattuTempTextCell($sheet, $address);
        if ($actual === null || mb_stripos($actual, $expected, 0, 'UTF-8') === false) {
            throw new InvalidArgumentException("Không đúng mẫu Excel: kiểm tra tiêu đề ô {$address}.");
        }
    }

    $lastRow = $sheet->getHighestDataRow();
    if ($lastRow > 10001) {
        throw new InvalidArgumentException('File có quá 10.000 dòng; hãy tách nhỏ file trước khi import.');
    }

    $rows = [];
    $category = null;
    $numberColumns = [
        'soluong' => 'N',
        'giatri' => 'O',
        'cnc' => 'Q',
        'nga' => 'R',
        'ktkt' => 'S',
        'thu_via' => 'T',
        'xuong' => 'U',
        'ton' => 'W',
    ];

    for ($rowNumber = 2; $rowNumber <= $lastRow; $rowNumber++) {
        $sttText = vattuTempTextCell($sheet, "A{$rowNumber}");
        $code = vattuTempTextCell($sheet, "B{$rowNumber}");
        $name = vattuTempTextCell($sheet, "C{$rowNumber}");

        if ($code !== null && $name !== null) {
            $separator = preg_match('/\s+-\s+/u', $code) === 1 ? ' ' : ' - ';
            $categoryTitle = $code . $separator . $name;
        } else {
            $categoryTitle = $code ?? $name ?? '';
        }
        $standaloneCategoryTitle = ($code !== null && $name === null && vattuTempIsCategoryTitle($code))
            || ($code === null && $name !== null && vattuTempIsCategoryTitle($name));
        if ($categoryTitle !== '' && ($sttText === null || $standaloneCategoryTitle)) {
            $category = vattuTempCategory($categoryTitle);
            continue;
        }
        if ($sttText === null && $code === null && $name === null) {
            continue;
        }
        if ($code === null || $name === null) {
            throw new InvalidArgumentException("Dòng {$rowNumber}: thiếu mã hoặc tên vật tư.");
        }
        if ($category === null) {
            throw new InvalidArgumentException("Dòng {$rowNumber}: chưa có dòng tiêu đề nhóm vật tư.");
        }

        $stt = null;
        if ($sttText !== null) {
            if (!is_numeric($sttText) || (float)$sttText < 0 || floor((float)$sttText) !== (float)$sttText) {
                throw new InvalidArgumentException("Dòng {$rowNumber}: STT phải là số nguyên không âm.");
            }
            $stt = (int)$sttText;
        }

        $record = [
            'stt_excel' => $stt,
            'ma_loai' => $category['ma_loai'],
            'ten_loai' => $category['ten_loai'],
            'mavattu' => $code,
            'tenvattu' => $name,
            'macu' => vattuTempTextCell($sheet, "P{$rowNumber}"),
            'muc_dich_sd' => vattuTempTextCell($sheet, "V{$rowNumber}"),
            'nguoi_quan_ly_sd' => vattuTempTextCell($sheet, "X{$rowNumber}"),
            'ghi_chu' => vattuTempTextCell($sheet, "Y{$rowNumber}"),
        ];
        foreach ($numberColumns as $field => $column) {
            $record[$field] = vattuTempNumberCell($sheet, $column . $rowNumber, $rowNumber);
        }
        $rows[] = $record;
    }

    if ($rows === []) {
        throw new InvalidArgumentException('Không tìm thấy dòng vật tư hợp lệ trong file.');
    }
    return $rows;
}

function vattuTempLoadRows(string $path): array
{
    $reader = IOFactory::createReaderForFile($path);
    $reader->setReadDataOnly(true);
    $spreadsheet = $reader->load($path);
    try {
        return vattuTempReadRows($spreadsheet->getActiveSheet());
    } finally {
        $spreadsheet->disconnectWorksheets();
    }
}

function vattuTempTableRowCount(PDO $db): int
{
    $check = $db->prepare(
        'SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?'
    );
    $check->execute(['vattu_temp_iso']);
    if ((int)$check->fetchColumn() === 0) {
        throw new RuntimeException('Chưa có bảng vattu_temp_iso. Hãy chạy migrations/20261215_create_vattu_temp_iso.sql trước.');
    }

    return (int)$db->query('SELECT COUNT(*) FROM vattu_temp_iso')->fetchColumn();
}

function vattuTempInsertRows(PDO $db, array $rows): int
{
    $statement = $db->prepare(
        'INSERT INTO vattu_temp_iso (
            stt_excel, ma_loai, ten_loai, mavattu, tenvattu, soluong, giatri, macu,
            cnc, nga, ktkt, thu_via, xuong, muc_dich_sd, ton, nguoi_quan_ly_sd, ghi_chu
        ) VALUES (
            :stt_excel, :ma_loai, :ten_loai, :mavattu, :tenvattu, :soluong, :giatri, :macu,
            :cnc, :nga, :ktkt, :thu_via, :xuong, :muc_dich_sd, :ton, :nguoi_quan_ly_sd, :ghi_chu
        )'
    );
    foreach ($rows as $row) {
        $statement->execute($row);
    }
    return count($rows);
}
