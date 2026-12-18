<?php
declare(strict_types=1);

function vattuTempCompareNormalizeCode(?string $code): string
{
    return mb_strtoupper(trim((string)$code), 'UTF-8');
}

function vattuTempCompareManagerMatches(?string $manager, string $filter): bool
{
    $name = mb_strtolower(trim((string)$manager), 'UTF-8');
    if ($filter === '') {
        return true;
    }
    if ($filter === 'exclude_ck') {
        return $name !== 'ck';
    }
    return strncmp($filter, 'name:', 5) === 0
        && $name === mb_strtolower(trim(substr($filter, 5)), 'UTF-8');
}

function vattuTempCompareNote(array $result): string
{
    $notes = [];
    if ($result['temp_duplicate']) {
        $notes[] = 'Mã lặp trong bảng tạm';
    }
    if ($result['status'] === 'ambiguous') {
        $notes[] = implode(', ', array_map(
            static fn(array $match): string => '#' . (int)$match['stt'] . ': '
                . ($match['soluong_conlai'] === null
                    ? '—'
                    : number_format((float)$match['soluong_conlai'], 2, '.', ',')),
            $result['db_matches']
        ));
    }
    return implode("\n", $notes);
}

function vattuTempCompareSpreadsheet(array $results, array $statusLabels): \PhpOffice\PhpSpreadsheet\Spreadsheet
{
    $book = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
    $sheet = $book->getActiveSheet();
    $sheet->setTitle('So sanh ton vat tu');
    $headers = [
        'Loại', 'Mã vật tư', 'Tên vật tư (Excel)', 'Người quản lý/SD (Excel)',
        'Số lượng Excel', 'Tồn hệ thống', 'Chênh lệch (Excel - hệ thống)', 'Kết quả', 'Ghi chú mã',
    ];
    foreach ($headers as $index => $header) {
        $sheet->setCellValueExplicit([$index + 1, 1], $header, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
    }

    foreach (array_values($results) as $index => $result) {
        $temp = $result['temp'];
        $type = (string)($temp['ma_loai'] ?? '');
        if (!empty($temp['ten_loai'])) {
            $type .= ($type !== '' ? "\n" : '') . $temp['ten_loai'];
        }
        $values = [
            $type, $temp['mavattu'] ?? '', $temp['tenvattu'] ?? '',
            $temp['nguoi_quan_ly_sd'] ?? '', $temp['soluong'], $result['db_qty'],
            $result['difference'], $statusLabels[$result['status']], vattuTempCompareNote($result),
        ];
        foreach ($values as $column => $value) {
            if ($value === null || $value === '') {
                continue;
            }
            $numeric = $column >= 4 && $column <= 6;
            $sheet->setCellValueExplicit(
                [$column + 1, $index + 2],
                $numeric ? (float)$value : (string)$value,
                $numeric ? \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_NUMERIC : \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING
            );
        }
    }

    $sheet->getStyle('A1:I1')->getFont()->setBold(true);
    $sheet->getStyle('A1:I1')->getAlignment()->setWrapText(true);
    $sheet->getStyle('A:I')->getAlignment()->setVertical(\PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_TOP);
    $sheet->getStyle('A:A')->getAlignment()->setWrapText(true);
    $sheet->getStyle('I:I')->getAlignment()->setWrapText(true);
    $sheet->getStyle('E:G')->getNumberFormat()->setFormatCode('#,##0.00');
    foreach ([30, 20, 45, 24, 15, 15, 22, 28, 35] as $index => $width) {
        $sheet->getColumnDimensionByColumn($index + 1)->setWidth($width);
    }
    $sheet->freezePane('A2');
    $sheet->getPageSetup()->setOrientation(\PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::ORIENTATION_LANDSCAPE);
    $sheet->getPageSetup()->setFitToWidth(1);
    $sheet->getPageSetup()->setFitToHeight(0);
    $sheet->getPageSetup()->setRowsToRepeatAtTopByStartAndEnd(1, 1);
    return $book;
}

function vattuTempCompareRows(array $tempRows, array $existingRows): array
{
    $existingByCode = [];
    foreach ($existingRows as $row) {
        $key = vattuTempCompareNormalizeCode(isset($row['mavattu']) ? (string)$row['mavattu'] : null);
        if ($key !== '') {
            $existingByCode[$key][] = $row;
        }
    }

    $tempCodeCounts = [];
    foreach ($tempRows as $row) {
        $key = vattuTempCompareNormalizeCode(isset($row['mavattu']) ? (string)$row['mavattu'] : null);
        if ($key !== '') {
            $tempCodeCounts[$key] = ($tempCodeCounts[$key] ?? 0) + 1;
        }
    }

    $results = [];
    foreach ($tempRows as $row) {
        $code = isset($row['mavattu']) ? (string)$row['mavattu'] : '';
        $key = vattuTempCompareNormalizeCode($code);
        $matches = $key === '' ? [] : ($existingByCode[$key] ?? []);
        $tempQty = $row['soluong'] === null || $row['soluong'] === '' ? null : (float)$row['soluong'];

        $result = [
            'temp' => $row,
            'status' => '',
            'db_matches' => $matches,
            'db_qty' => null,
            'difference' => null,
            'temp_duplicate' => $key !== '' && ($tempCodeCounts[$key] ?? 0) > 1,
        ];

        if ($key === '') {
            $result['status'] = 'missing_code';
        } elseif (count($matches) === 0) {
            $result['status'] = 'not_found';
        } elseif (count($matches) > 1) {
            $result['status'] = 'ambiguous';
        } elseif ($tempQty === null) {
            $result['status'] = 'missing_stock';
            $result['db_qty'] = $matches[0]['soluong_conlai'] === null
                ? null
                : (float)$matches[0]['soluong_conlai'];
        } else {
            $dbQty = $matches[0]['soluong_conlai'] === null
                ? null
                : (float)$matches[0]['soluong_conlai'];
            $result['db_qty'] = $dbQty;
            if ($dbQty === null) {
                $result['status'] = 'missing_db_stock';
            } else {
                $result['difference'] = round($tempQty - $dbQty, 6);
                $result['status'] = abs($result['difference']) < 0.00001 ? 'equal' : 'different';
            }
        }
        $results[] = $result;
    }

    return $results;
}

function vattuTempCompareSnapshot(array $result): array
{
    $match = $result['db_matches'][0];
    return [
        'temp_id' => (int)$result['temp']['id'],
        'temp_code' => (string)$result['temp']['mavattu'],
        'temp_qty' => (string)$result['temp']['soluong'],
        'temp_qty_field' => 'soluong',
        'db_id' => (int)$match['stt'],
        'db_code' => (string)$match['mavattu'],
        'db_qty' => (string)$match['soluong_conlai'],
    ];
}

function vattuTempCompareEligibleSnapshots(array $results): array
{
    $snapshots = [];
    foreach ($results as $result) {
        if ($result['status'] === 'different' && !$result['temp_duplicate']) {
            $snapshot = vattuTempCompareSnapshot($result);
            $snapshots[$snapshot['temp_id']] = $snapshot;
        }
    }
    ksort($snapshots);
    return $snapshots;
}

function vattuTempCompareLockedRows(PDO $db): array
{
    if (!$db->inTransaction()) {
        throw new LogicException('Cập nhật số lượng phải thực hiện trong transaction.');
    }

    $lock = $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
    $tempRows = $db->query('SELECT id, mavattu, soluong FROM vattu_temp_iso' . $lock)->fetchAll(PDO::FETCH_ASSOC);
    $existingRows = $db->query('SELECT stt, mavattu, soluong_conlai FROM vattu_thanh_ly_iso' . $lock)
        ->fetchAll(PDO::FETCH_ASSOC);
    return vattuTempCompareRows($tempRows, $existingRows);
}

function vattuTempCompareApplyStock(PDO $db, array $snapshot): array
{
    $selected = null;
    foreach (vattuTempCompareLockedRows($db) as $result) {
        if ((int)$result['temp']['id'] === $snapshot['temp_id']) {
            $selected = $result;
            break;
        }
    }
    if ($selected === null || $selected['status'] !== 'different' || $selected['temp_duplicate']
        || vattuTempCompareSnapshot($selected) !== $snapshot) {
        throw new RuntimeException('Dữ liệu đã thay đổi hoặc mã bị trùng. Hãy tải lại trang và kiểm tra trước khi cập nhật.');
    }

    vattuTempCompareWriteStock($db, $snapshot);
    return $snapshot;
}

function vattuTempCompareApplyAllStock(PDO $db, array $snapshots): array
{
    if ($snapshots === [] || vattuTempCompareEligibleSnapshots(vattuTempCompareLockedRows($db)) !== $snapshots) {
        throw new RuntimeException('Danh sách lệch đã thay đổi hoặc có mã trùng. Hãy tải lại trang và kiểm tra trước khi cập nhật.');
    }

    foreach ($snapshots as $snapshot) {
        vattuTempCompareWriteStock($db, $snapshot);
    }
    foreach ($snapshots as $snapshot) {
        vattuTempCompareVerifyStock($db, $snapshot);
    }
    return $snapshots;
}

function vattuTempCompareWriteStock(PDO $db, array $snapshot): void
{
    if (!$db->inTransaction()) {
        throw new LogicException('Cập nhật số lượng phải thực hiện trong transaction.');
    }
    $statement = $db->prepare(
        'UPDATE vattu_thanh_ly_iso SET soluong_conlai = :new_qty
         WHERE stt = :id AND mavattu = :code AND soluong_conlai = :old_qty'
    );
    $statement->execute([
        ':new_qty' => $snapshot['temp_qty'],
        ':id' => $snapshot['db_id'],
        ':code' => $snapshot['db_code'],
        ':old_qty' => $snapshot['db_qty'],
    ]);
    if ($statement->rowCount() !== 1) {
        throw new RuntimeException('Số lượng hệ thống đã thay đổi. Hãy tải lại trang trước khi cập nhật.');
    }
    vattuTempCompareVerifyStock($db, $snapshot);
}

function vattuTempCompareVerifyStock(PDO $db, array $snapshot): void
{
    $verify = $db->prepare('SELECT soluong_conlai FROM vattu_thanh_ly_iso WHERE stt = ?');
    $verify->execute([$snapshot['db_id']]);
    $storedQty = $verify->fetchColumn();
    if ($storedQty === false || $storedQty === null
        || abs((float)$storedQty - (float)$snapshot['temp_qty']) > 0.000001) {
        throw new RuntimeException('Số lượng không được lưu chính xác; cập nhật đã được hủy.');
    }
}

function vattuTempCompareEnsureTables(PDO $db): void
{
    $statement = $db->prepare(
        'SELECT TABLE_NAME FROM INFORMATION_SCHEMA.TABLES
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN (?, ?)'
    );
    $statement->execute(['vattu_temp_iso', 'vattu_thanh_ly_iso']);
    $found = array_fill_keys($statement->fetchAll(PDO::FETCH_COLUMN), true);

    foreach (['vattu_temp_iso', 'vattu_thanh_ly_iso'] as $table) {
        if (!isset($found[$table])) {
            $migration = $table === 'vattu_temp_iso'
                ? ' Hãy chạy migrations/20261215_create_vattu_temp_iso.sql trước.'
                : '';
            throw new RuntimeException("Không tìm thấy bảng {$table}.{$migration}");
        }
    }

    function vattuTempCompareEnsureTransactionalTables(PDO $db): void
    {
        $statement = $db->prepare(
            'SELECT TABLE_NAME, ENGINE FROM INFORMATION_SCHEMA.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN (?, ?, ?)'
        );
        $tables = ['vattu_temp_iso', 'vattu_thanh_ly_iso', 'activity_logs'];
        $statement->execute($tables);
        $engines = [];
        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $engines[$row['TABLE_NAME']] = strtoupper((string)$row['ENGINE']);
        }
        foreach ($tables as $table) {
            if (($engines[$table] ?? '') !== 'INNODB') {
                throw new RuntimeException("Không thể cập nhật hàng loạt: bảng {$table} không tồn tại hoặc không dùng InnoDB để đảm bảo transaction.");
            }
        }
    }
}
