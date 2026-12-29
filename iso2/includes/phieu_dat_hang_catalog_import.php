<?php
declare(strict_types=1);

use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

function phieuDatHangCatalogNormalizeHeader(string $value): string
{
    $normalized = mb_strtolower($value, 'UTF-8');
    return preg_replace('/[\s\p{Z}\p{Cf}]+/u', '', $normalized) ?? '';
}

function phieuDatHangCatalogTextCell($sheet, string $column, int $row): string
{
    $cell = $sheet->getCell($column . $row);
    if ($cell->getDataType() === DataType::TYPE_FORMULA) {
        throw new InvalidArgumentException("Dòng {$row}, cột {$column}: không nhận công thức.");
    }

    $value = $cell->getValue();
    if ($value instanceof RichText) {
        $value = $value->getPlainText();
    }
    if ($value === null || $value === '') {
        return '';
    }
    if (!is_scalar($value)) {
        throw new InvalidArgumentException("Dòng {$row}, cột {$column}: dữ liệu không hợp lệ.");
    }
    return trim((string)$value);
}

function phieuDatHangCatalogNumberCell(
    $sheet,
    string $column,
    int $row,
    string $label,
    bool $required = false
): ?float {
    $cell = $sheet->getCell($column . $row);
    if ($cell->getDataType() === DataType::TYPE_FORMULA) {
        throw new InvalidArgumentException("Dòng {$row}, {$label}: không nhận công thức.");
    }
    $value = $cell->getValue();
    if ($value === null || $value === '') {
        if ($required) {
            throw new InvalidArgumentException("Dòng {$row}: thiếu {$label}.");
        }
        return null;
    }

    if (is_int($value) || is_float($value)) {
        $number = (float)$value;
    } elseif (is_string($value)) {
        $normalized = preg_replace('/[\s\p{Z}]+/u', '', trim($value));
        if ($normalized === null || $normalized === '') {
            if ($required) {
                throw new InvalidArgumentException("Dòng {$row}: thiếu {$label}.");
            }
            return null;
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

function phieuDatHangCatalogDateCell($sheet, string $column, int $row, string $label): ?string
{
    $cell = $sheet->getCell($column . $row);
    if ($cell->getDataType() === DataType::TYPE_FORMULA) {
        throw new InvalidArgumentException("Dòng {$row}, {$label}: không nhận công thức.");
    }
    $value = $cell->getValue();
    if ($value === null || $value === '') {
        return null;
    }
    if ($value instanceof DateTimeInterface) {
        return $value->format('Y-m-d');
    }
    if (is_numeric($value) && ExcelDate::isDateTime($cell)) {
        return ExcelDate::excelToDateTimeObject((float)$value)->format('Y-m-d');
    }
    if (is_string($value)) {
        $value = trim($value);
        foreach (['!d/m/Y', '!d-m-Y', '!Y-m-d'] as $format) {
            $date = DateTimeImmutable::createFromFormat($format, $value);
            $errors = DateTimeImmutable::getLastErrors();
            if ($date !== false && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))) {
                return $date->format('Y-m-d');
            }
        }
    }
    throw new InvalidArgumentException("Dòng {$row}: {$label} không hợp lệ.");
}

function phieuDatHangCatalogReadRows($sheet, string $format = 'short'): array
{
    if (!in_array($format, ['short', 'full'], true)) {
        throw new InvalidArgumentException('Mẫu Excel không hợp lệ.');
    }
    $headers = $format === 'short' ? [
        'A' => ['mã vật tư', 'mã vt'],
        'B' => ['số lượng tồn', 'số lượng', 'quantity'],
        'C' => ['đơn giá (vnđ)', 'đơn giá (vnd)', 'đơn giá vnđ', 'đơn giá vnd'],
        'D' => ['đơn giá (usd)', 'đơn giá usd'],
        'E' => ['ngày nhận', 'receive date'],
        'F' => ['số hđ', 'số hợp đồng', 'contract'],
        'G' => ['ngày ký hđ', 'ngày ký hợp đồng', 'contract date'],
        'H' => ['người quản lý', 'manager'],
        'I' => ['phân loại', 'classification'],
    ] : [
        'A' => ['stt'],
        'B' => ['mã vật tư', 'mã vt'],
        'C' => ['tiếng anh'],
        'D' => ['tiếng nga'],
        'E' => ['tiếng việt'],
        'F' => ['tiếng nga'],
        'G' => ['tiếng việt'],
        'H' => ['p/n', 'pn'],
        'I' => ['tiếng nga'],
        'J' => ['tiếng việt'],
        'K' => ['số lượng tồn', 'số lượng'],
        'L' => ['đơn giá (vnđ)', 'đơn giá (vnd)', 'đơn giá vnđ', 'đơn giá vnd'],
        'M' => ['đơn giá (usd)', 'đơn giá usd'],
        'N' => ['ngày nhận'],
        'O' => ['số hđ', 'số hợp đồng'],
        'P' => ['ngày ký hđ', 'ngày ký hợp đồng'],
        'Q' => ['người quản lý'],
        'R' => ['phân loại'],
    ];
    $columns = $format === 'short'
        ? ['code' => 'A', 'quantity' => 'B', 'price' => 'C', 'usd' => 'D', 'date' => 'E', 'contract' => 'F', 'contract_date' => 'G', 'manager' => 'H', 'classification' => 'I']
        : ['code' => 'B', 'quantity' => 'K', 'price' => 'L', 'usd' => 'M', 'date' => 'N', 'contract' => 'O', 'contract_date' => 'P', 'manager' => 'Q', 'classification' => 'R'];
    foreach ($headers as $column => $expected) {
        $header = phieuDatHangCatalogNormalizeHeader(
            phieuDatHangCatalogTextCell($sheet, $column, 1) . ' ' .
            phieuDatHangCatalogTextCell($sheet, $column, 2)
        );
        $valid = false;
        foreach ($expected as $label) {
            if (strpos($header, phieuDatHangCatalogNormalizeHeader($label)) !== false) {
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

    if ($sheet->getHighestDataRow() > 10003) {
        throw new InvalidArgumentException('File vượt quá 10.000 dòng dữ liệu.');
    }

    $rows = [];
    $seen = [];
    $lastRow = $sheet->getHighestDataRow();
    for ($row = 3; $row <= $lastRow; $row++) {
        $hasData = false;
        foreach (range('A', $format === 'short' ? 'I' : 'R') as $column) {
            $value = $sheet->getCell($column . $row)->getValue();
            if ($value !== null && $value !== '') {
                $hasData = true;
                break;
            }
        }
        if (!$hasData) {
            continue;
        }

        $materialCode = phieuDatHangCatalogTextCell($sheet, $columns['code'], $row);
        if ($materialCode === '') {
            throw new InvalidArgumentException("Dòng {$row}: thiếu mã vật tư ở cột {$columns['code']}.");
        }
        if ($format === 'full') {
            $key = mb_strtolower($materialCode, 'UTF-8');
            if (isset($seen[$key])) {
                throw new InvalidArgumentException("Dòng {$row}: mã vật tư trùng với dòng {$seen[$key]} trong file.");
            }
            $seen[$key] = $row;
        }
        $contract = phieuDatHangCatalogTextCell($sheet, $columns['contract'], $row);
        $manager = phieuDatHangCatalogTextCell($sheet, $columns['manager'], $row);
        $classification = phieuDatHangCatalogTextCell($sheet, $columns['classification'], $row);

        $quantity = null;
        $quantityError = null;
        try {
            $quantity = phieuDatHangCatalogNumberCell($sheet, $columns['quantity'], $row, 'số lượng', true);
            if ($quantity <= 0 || floor($quantity) !== $quantity) {
                throw new InvalidArgumentException("Dòng {$row}: số lượng phải là số nguyên lớn hơn 0.");
            }
        } catch (InvalidArgumentException $e) {
            $quantityError = $e->getMessage();
        }

        $item = [
            'source_row' => $row,
            'material_code' => $materialCode,
            'quantity' => $quantity,
            'quantity_error' => $quantityError,
            'unit_price' => phieuDatHangCatalogNumberCell($sheet, $columns['price'], $row, 'đơn giá VNĐ') ?? 0,
            'unit_price_usd' => phieuDatHangCatalogNumberCell($sheet, $columns['usd'], $row, 'đơn giá USD'),
            'receive_date' => phieuDatHangCatalogDateCell($sheet, $columns['date'], $row, 'ngày nhận'),
            'contract' => $contract,
            'contract_date' => phieuDatHangCatalogDateCell($sheet, $columns['contract_date'], $row, 'ngày ký hợp đồng'),
            'manager' => $manager,
            'classification' => $classification,
        ];
        if ($format === 'full') {
            foreach ([
                'english_name' => 'C', 'russian_name' => 'D', 'vietnamese_name' => 'E',
                'technical_russian' => 'F', 'technical_vietnamese' => 'G', 'part_number' => 'H',
                'unit_russian' => 'I', 'unit' => 'J',
            ] as $key => $column) {
                $item[$key] = phieuDatHangCatalogTextCell($sheet, $column, $row);
            }
        }
        $rows[] = $item;
    }

    if ($rows === []) {
        throw new InvalidArgumentException('File Excel không có dòng vật tư để tạo phiếu.');
    }
    return $rows;
}

function phieuDatHangCatalogImportableRows(array $rows): array
{
    return array_filter($rows, static function (array $row): bool {
        return !isset($row['quantity_error']) && is_numeric($row['quantity'])
            && is_finite((float)$row['quantity']) && $row['quantity'] > 0;
    });
}

function phieuDatHangCatalogCreate(
    PDO $db,
    array $rows,
    array $selected,
    int $userId,
    string $supplier,
    bool $allowNewMaterials = false
): int {
    if ($rows === [] || $userId <= 0) {
        throw new InvalidArgumentException('Dữ liệu phiếu không hợp lệ.');
    }

    $contract = null;
    $receiveDate = null;
    foreach ($rows as $index => $row) {
        $id = $selected[$index] ?? '';
        $isNew = $id === 'new' && $allowNewMaterials && isset($row['english_name']);
        if (!$isNew && ((!is_string($id) && !is_int($id)) || !ctype_digit((string)$id) || (int)$id <= 0)) {
            throw new InvalidArgumentException("Dòng {$row['source_row']}: vui lòng chọn vật tư trong hệ thống.");
        }
        if ($row['quantity'] <= 0 || floor($row['quantity']) !== $row['quantity']) {
            throw new InvalidArgumentException("Dòng {$row['source_row']}: số lượng phải là số nguyên lớn hơn 0.");
        }
        if ($contract !== null && $row['contract'] !== '' && $contract !== $row['contract']) {
            throw new InvalidArgumentException('File có nhiều số hợp đồng; hãy tách thành các phiếu riêng.');
        }
        if ($row['contract'] !== '') {
            $contract = $row['contract'];
        }
        if ($receiveDate !== null && $row['receive_date'] !== null && $receiveDate !== $row['receive_date']) {
            throw new InvalidArgumentException('File có nhiều ngày nhận hàng; hãy tách thành các phiếu riêng.');
        }
        if ($row['receive_date'] !== null) {
            $receiveDate = $row['receive_date'];
        }
    }

    phieuDatHangExcelCheckEngines($db, $allowNewMaterials ? ['vattu_thanh_ly_iso'] : []);
    $db->beginTransaction();
    try {
        $lock = $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
        $find = $db->prepare(
            'SELECT stt, ten_tienganh, ten_tiengnga, ten_tiengviet, dactinhkt_tiengviet, dvt_tiengviet
             FROM vattu_thanh_ly_iso WHERE stt = ?' . $lock
        );
        $findCode = null;
        $insertMaterial = null;
        $categories = null;
        $materials = [];
        foreach ($rows as $index => $row) {
            if (isset($row['english_name']) && $findCode === null) {
                $findCode = $db->prepare('SELECT stt FROM vattu_thanh_ly_iso WHERE TRIM(mavattu) = ?' . $lock);
            }
            if (($selected[$index] ?? '') === 'new') {
                $findCode->execute([$row['material_code']]);
                if ($findCode->fetch(PDO::FETCH_ASSOC)) {
                    throw new InvalidArgumentException("Dòng {$row['source_row']}: mã vật tư đã tồn tại; vui lòng tải lại file để đối chiếu.");
                }
                if ($row['vietnamese_name'] === '' && $row['english_name'] === '' && $row['russian_name'] === '') {
                    throw new InvalidArgumentException("Dòng {$row['source_row']}: vật tư mới cần có tên.");
                }
                if ($categories === null) {
                    $categories = $db->query(
                        'SELECT id, ma_phanloai, ten_phanloai FROM phanloai_vattu_thanh_ly_iso'
                    )->fetchAll(PDO::FETCH_ASSOC);
                }
                $categoryIds = [];
                $categoryName = mb_strtolower(trim($row['classification']), 'UTF-8');
                foreach ($categories as $category) {
                    if ($categoryName !== '' && (
                        mb_strtolower(trim((string)$category['ma_phanloai']), 'UTF-8') === $categoryName
                        || mb_strtolower(trim((string)$category['ten_phanloai']), 'UTF-8') === $categoryName
                    )) {
                        $categoryIds[(int)$category['id']] = true;
                    }
                }
                if (count($categoryIds) !== 1) {
                    throw new InvalidArgumentException("Dòng {$row['source_row']}: phân loại không tồn tại hoặc không duy nhất; vui lòng kiểm tra cột R.");
                }
                if ($insertMaterial === null) {
                    $insertMaterial = $db->prepare(
                        'INSERT INTO vattu_thanh_ly_iso
                            (mavattu, so_pn, phanloai_id, vi_tri_sap_xep, ten_tienganh, ten_tiengnga, ten_tiengviet,
                             dactinhkt_tiengnga, dactinhkt_tiengviet, dvt_tiengnga, dvt_tiengviet,
                             soluong_conlai, dongia, dongia_usd, ngaynhan, sohd, ngaykyhd, nguoiquanly)
                         VALUES (?, ?, ?, 999, ?, ?, ?, ?, ?, ?, ?, 0, ?, ?, ?, ?, ?, ?)'
                    );
                }
                $insertMaterial->execute([
                    $row['material_code'], $row['part_number'] !== '' ? $row['part_number'] : null,
                    array_key_first($categoryIds),
                    $row['english_name'], $row['russian_name'], $row['vietnamese_name'],
                    $row['technical_russian'], $row['technical_vietnamese'], $row['unit_russian'], $row['unit'],
                    $row['unit_price'], $row['unit_price_usd'], $row['receive_date'],
                    $row['contract'] !== '' ? $row['contract'] : null, $row['contract_date'],
                    $row['manager'] !== '' ? $row['manager'] : null,
                ]);
                $selected[$index] = (int)$db->lastInsertId();
            } elseif (isset($row['english_name'])) {
                $findCode->execute([$row['material_code']]);
                $matchingIds = array_column($findCode->fetchAll(PDO::FETCH_ASSOC), 'stt');
                if (!in_array((string)$selected[$index], array_map('strval', $matchingIds), true)) {
                    throw new InvalidArgumentException("Dòng {$row['source_row']}: vật tư đã chọn không khớp mã Excel; vui lòng tải lại file.");
                }
            }
            $id = (int)$selected[$index];
            if (!isset($materials[$id])) {
                $find->execute([$id]);
                $material = $find->fetch(PDO::FETCH_ASSOC);
                if (!$material) {
                    throw new InvalidArgumentException("Dòng {$row['source_row']}: vật tư đã chọn không còn tồn tại.");
                }
                $materials[$id] = $material;
            }
        }

        $code = 'PDH-' . date('Ymd') . '-I' . strtoupper(bin2hex(random_bytes(4)));
        $insertOrder = $db->prepare(
            "INSERT INTO phieu_dat_hang
                (ma_phieu, nguoi_lap, trang_thai, ghi_chu, nha_cung_cap, so_hd_ncc,
                 ngay_du_kien_nhan, nguoi_duyet, ngay_duyet)
             VALUES (?, ?, 'ordered', NULL, ?, ?, ?, ?, CURRENT_TIMESTAMP)"
        );
        $insertOrder->execute([
            $code,
            $userId,
            $supplier !== '' ? $supplier : null,
            $contract,
            $receiveDate ?? date('Y-m-d', strtotime('+7 days')),
            $userId,
        ]);
        $orderId = (int)$db->lastInsertId();
        $insertDetail = $db->prepare(
            'INSERT INTO phieu_dat_hang_chi_tiet
                (phieu_id, vattu_stt, ten_tieng_anh, ten_tieng_nga, ten_tieng_viet,
                 dac_tinh_ky_thuat, don_vi, so_luong_dat, so_luong_nhan, don_gia, thanh_tien, ghi_chu)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0, ?, ?, ?)'
        );
        foreach ($rows as $index => $row) {
            $material = $materials[(int)$selected[$index]];
            $notes = [];
            foreach ([
                'unit_price_usd' => 'Đơn giá (USD)',
                'contract_date' => 'Ngày ký HĐ',
                'manager' => 'Người quản lý',
                'classification' => 'Phân loại',
            ] as $key => $label) {
                if ($row[$key] !== null && $row[$key] !== '') {
                    $notes[] = $label . ': ' . (string)$row[$key];
                }
            }
            $insertDetail->execute([
                $orderId,
                $material['stt'],
                $material['ten_tienganh'],
                $material['ten_tiengnga'],
                $material['ten_tiengviet'],
                $material['dactinhkt_tiengviet'],
                $material['dvt_tiengviet'],
                $row['quantity'],
                $row['unit_price'],
                $row['quantity'] * $row['unit_price'],
                implode("\n", $notes) ?: null,
            ]);
        }
        $db->commit();
        return $orderId;
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $e;
    }
}
