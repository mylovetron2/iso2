<?php
declare(strict_types=1);

require_once __DIR__ . '/vattu_import_quantity_price.php';

use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

function vattuThanhLyImportReadRows(Worksheet $sheet): array
{
    foreach (['B1' => 'Mã VT', 'C1' => 'Tên Vật tư', 'E1' => 'Số lượng', 'F1' => 'Mục đích', 'H1' => 'người nhận'] as $cell => $expected) {
        $header = vattuQuantityPriceTextCell($sheet, $cell);
        $actual = $header['value'] === null ? '' : preg_replace('/[\s\p{Z}\p{Cf}]+/u', '', $header['value']);
        $expectedText = preg_replace('/[\s\p{Z}\p{Cf}]+/u', '', $expected);
        if (!$header['valid'] || $actual === null || $actual === '' || $expectedText === null
            || mb_stripos($actual, $expectedText, 0, 'UTF-8') === false) {
            $readValue = $header['valid'] ? ($header['value'] ?? '(trống)') : '(công thức hoặc lỗi)';
            throw new InvalidArgumentException(
                "Không đúng mẫu Excel: ô {$cell} cần chứa '{$expected}'; đọc được '{$readValue}'. Kiểm tra sheet đang active."
            );
        }
    }

    $lastRow = $sheet->getHighestDataRow();
    if ($lastRow > 10001) {
        throw new InvalidArgumentException('File vượt quá 10.000 dòng dữ liệu.');
    }
    $rows = [];
    $date = null;
    for ($number = 2; $number <= $lastRow; $number++) {
        $first = vattuQuantityPriceTextCell($sheet, "A{$number}");
        if (!$first['valid']) {
            throw new InvalidArgumentException("Dòng {$number}: ô A chứa công thức hoặc lỗi.");
        }
        $firstValue = $first['value'] ?? '';
        if (preg_match('/^Ngày\b/iu', $firstValue)) {
            if (!preg_match('/^Ngày\s+(\d{1,2})\/(\d{1,2})\/(\d{4})\s*$/iu', $firstValue, $match)
                || !checkdate((int)$match[2], (int)$match[1], (int)$match[3])) {
                throw new InvalidArgumentException("Dòng {$number}: tiêu đề ngày không hợp lệ (cần Ngày dd/mm/yyyy).");
            }
            $date = sprintf('%04d-%02d-%02d', $match[3], $match[2], $match[1]);
            continue;
        }
        $code = vattuQuantityPriceTextCell($sheet, "B{$number}");
        $name = vattuQuantityPriceTextCell($sheet, "C{$number}");
        $quantity = vattuQuantityPriceNumberCell($sheet, "E{$number}");
        $purpose = vattuQuantityPriceTextCell($sheet, "F{$number}");
        $receiver = vattuQuantityPriceTextCell($sheet, "H{$number}");
        $cells = [$code, $name, $quantity, $purpose, $receiver];
        $valid = count(array_filter($cells, static fn(array $cell): bool => !$cell['valid'])) === 0;
        if ($firstValue === '' && $valid
            && count(array_filter($cells, static fn(array $cell): bool => $cell['value'] !== null)) === 0) {
            continue;
        }
        $rows[] = [
            'row' => $number,
            'date' => $date,
            'code' => $code['value'],
            'name' => $name['value'],
            'quantity' => $quantity['value'],
            'purpose' => $purpose['value'],
            'receiver' => $receiver['value'],
            'valid' => $valid,
        ];
    }
    if ($rows === []) {
        throw new InvalidArgumentException('Không tìm thấy dòng dữ liệu trong file.');
    }
    return $rows;
}

function vattuThanhLyImportKey(int $id, string $date, float $quantity, ?string $receiver, ?string $purpose): string
{
    return hash('sha256', json_encode([
        $id, substr($date, 0, 10), number_format($quantity, 6, '.', ''),
        mb_strtolower(trim((string)$receiver), 'UTF-8'),
        mb_strtolower(trim((string)$purpose), 'UTF-8'),
    ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
}

function vattuThanhLyImportPreview(PDO $db, array $rows, bool $lock = false): array
{
    $suffix = $lock && $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
    $inventory = $db->query(
        'SELECT stt, mavattu, soluong_conlai FROM vattu_thanh_ly_iso ORDER BY stt' . $suffix
    )->fetchAll(PDO::FETCH_ASSOC);
    $byCode = [];
    foreach ($inventory as $item) {
        $key = mb_strtolower(trim((string)$item['mavattu']), 'UTF-8');
        if ($key !== '') {
            $byCode[$key][] = $item;
        }
    }
    $existing = $db->query(
        'SELECT vattu_stt, ngaysd_nhan, soluong, nguoisudung, mucdich_sudung FROM vattu_thanh_ly_sudung_iso' . $suffix
    )->fetchAll(PDO::FETCH_ASSOC);
    $seen = [];
    foreach ($existing as $detail) {
        if ($detail['ngaysd_nhan'] !== null && $detail['soluong'] !== null) {
            $seen[vattuThanhLyImportKey((int)$detail['vattu_stt'], (string)$detail['ngaysd_nhan'],
                (float)$detail['soluong'], $detail['nguoisudung'], $detail['mucdich_sudung'])] = true;
        }
    }

    $available = [];
    $preview = [];
    foreach ($rows as $row) {
        $entry = $row + ['status' => '', 'vattu_stt' => null, 'stock_before' => null, 'stock_after' => null];
        $key = mb_strtolower(trim((string)$row['code']), 'UTF-8');
        $matches = $key === '' ? [] : ($byCode[$key] ?? []);
        if (!$row['valid'] || $row['date'] === null || $key === '' || $row['quantity'] === null
            || $row['quantity'] <= 0 || $row['receiver'] === null) {
            $entry['status'] = 'invalid';
        } elseif (count($matches) === 0) {
            $entry['status'] = 'not_found';
        } elseif (count($matches) > 1) {
            $entry['status'] = 'duplicate_code';
        } else {
            $item = $matches[0];
            $id = (int)$item['stt'];
            $entry['vattu_stt'] = $id;
            $identity = vattuThanhLyImportKey($id, $row['date'], $row['quantity'], $row['receiver'], $row['purpose']);
            if (isset($seen[$identity])) {
                $entry['status'] = 'duplicate';
            } elseif ($item['soluong_conlai'] === null || !is_numeric($item['soluong_conlai'])) {
                $entry['status'] = 'missing_stock';
            } else {
                if (!array_key_exists($id, $available)) {
                    $available[$id] = (float)$item['soluong_conlai'];
                }
                $entry['stock_before'] = $available[$id];
                if ($row['quantity'] > $available[$id] + 0.000001) {
                    $entry['status'] = 'insufficient';
                } else {
                    $entry['status'] = 'import';
                    $available[$id] = round($available[$id] - $row['quantity'], 6);
                    $entry['stock_after'] = $available[$id];
                    $seen[$identity] = true;
                }
            }
        }
        $preview[] = $entry;
    }
    return $preview;
}

function vattuThanhLyImportFingerprint(array $preview): string
{
    return hash('sha256', json_encode($preview, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
}

function vattuThanhLyImportApply(PDO $db, array $preview, ActivityLogger $logger): int
{
    if (!$db->inTransaction()) {
        throw new LogicException('Import phải chạy trong transaction.');
    }
    $update = $db->prepare(
        'UPDATE vattu_thanh_ly_iso SET soluong_conlai = soluong_conlai - :qty
         WHERE stt = :id AND soluong_conlai = :old_qty AND soluong_conlai >= :min_qty'
    );
    $check = $db->prepare('SELECT soluong_conlai FROM vattu_thanh_ly_iso WHERE stt = ?');
    $insert = $db->prepare(
        'INSERT INTO vattu_thanh_ly_sudung_iso
         (vattu_stt, nguoisudung, ngaysd_nhan, soluong, bophan, mucdich_sudung, trangthai, ghichu)
         VALUES (:id, :receiver, :date, :qty, NULL, :purpose, :status, NULL)'
    );
    $verifyDetail = $db->prepare(
        'SELECT vattu_stt, nguoisudung, ngaysd_nhan, soluong, mucdich_sudung, trangthai
         FROM vattu_thanh_ly_sudung_iso WHERE id = ?'
    );
    $count = 0;
    foreach ($preview as $row) {
        if ($row['status'] !== 'import') {
            continue;
        }
        $update->execute([
            ':qty' => $row['quantity'], ':id' => $row['vattu_stt'],
            ':old_qty' => $row['stock_before'], ':min_qty' => $row['quantity'],
        ]);
        if ($update->rowCount() !== 1) {
            throw new RuntimeException("Dòng {$row['row']}: số lượng tồn đã thay đổi.");
        }
        $check->execute([$row['vattu_stt']]);
        $actual = $check->fetchColumn();
        if ($actual === false || $actual === null || abs((float)$actual - $row['stock_after']) > 0.000001) {
            throw new RuntimeException("Dòng {$row['row']}: số lượng tồn không được lưu chính xác.");
        }
        $insert->execute([
            ':id' => $row['vattu_stt'], ':receiver' => $row['receiver'], ':date' => $row['date'],
            ':qty' => $row['quantity'], ':purpose' => $row['purpose'], ':status' => 'dangdung',
        ]);
        $detailId = (int)$db->lastInsertId();
        $verifyDetail->execute([$detailId]);
        $detail = $verifyDetail->fetch(PDO::FETCH_ASSOC);
        if (!$detail || (int)$detail['vattu_stt'] !== $row['vattu_stt']
            || substr((string)$detail['ngaysd_nhan'], 0, 10) !== $row['date']
            || abs((float)$detail['soluong'] - $row['quantity']) > 0.000001
            || $detail['nguoisudung'] !== $row['receiver']
            || $detail['mucdich_sudung'] !== $row['purpose']
            || $detail['trangthai'] !== 'dangdung') {
            throw new RuntimeException("Dòng {$row['row']}: chi tiết không được lưu chính xác; đã hủy import.");
        }
        if (!$logger->log('vattu_thanh_ly_sudung_iso', 'INSERT', $detailId, null, [
            'vattu_stt' => $row['vattu_stt'], 'ngaysd_nhan' => $row['date'], 'soluong' => $row['quantity'],
            'nguoisudung' => $row['receiver'], 'mucdich_sudung' => $row['purpose'],
        ]) || !$logger->log('vattu_thanh_ly_iso', 'UPDATE', $row['vattu_stt'],
            ['soluong_conlai' => $row['stock_before']],
            ['soluong_conlai' => $row['stock_after'], 'chi_tiet_id' => $detailId])) {
            throw new RuntimeException("Dòng {$row['row']}: không ghi được lịch sử hoạt động.");
        }
        $count++;
    }
    return $count;
}

function vattuThanhLyImportCheckEngines(PDO $db): void
{
    $tables = ['vattu_thanh_ly_iso', 'vattu_thanh_ly_sudung_iso', 'activity_logs'];
    $statement = $db->prepare(
        'SELECT TABLE_NAME, ENGINE FROM INFORMATION_SCHEMA.TABLES
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN (?, ?, ?)'
    );
    $statement->execute($tables);
    $engines = [];
    foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $table) {
        $engines[$table['TABLE_NAME']] = strtoupper((string)$table['ENGINE']);
    }
    foreach ($tables as $table) {
        if (($engines[$table] ?? '') !== 'INNODB') {
            throw new RuntimeException("Bảng {$table} không tồn tại hoặc không dùng InnoDB; không thể đảm bảo rollback an toàn.");
        }
    }
}
