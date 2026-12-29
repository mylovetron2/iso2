<?php
declare(strict_types=1);

function phieuDatHangExcelInventory(PDO $db): array
{
    return $db->query(
        'SELECT stt, mavattu, ten_tiengviet, so_pn, so_serial, soluong_conlai
         FROM vattu_thanh_ly_iso ORDER BY mavattu, stt'
    )->fetchAll(PDO::FETCH_ASSOC);
}

function phieuDatHangExcelMatches(array $rows, array $inventory): array
{
    $byCode = [];
    foreach ($inventory as $item) {
        $code = mb_strtolower(trim((string)($item['mavattu'] ?? '')), 'UTF-8');
        if ($code !== '') {
            $byCode[$code][] = $item;
        }
    }

    $matches = [];
    foreach ($rows as $index => $row) {
        $code = mb_strtolower(trim((string)$row['material_code']), 'UTF-8');
        $matches[$index] = $code === '' ? [] : ($byCode[$code] ?? []);
    }
    return $matches;
}

function phieuDatHangExcelImportableRows(array $rows): array
{
    return array_filter($rows, static function (array $row): bool {
        $quantity = $row['quantity'] ?? null;
        return !isset($row['quantity_error']) && is_numeric($quantity)
            && is_finite((float)$quantity) && $quantity > 0 && floor((float)$quantity) === (float)$quantity;
    });
}

function phieuDatHangExcelCheckEngines(PDO $db, array $extraTables = []): void
{
    if ($db->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql') {
        return;
    }
    $tables = array_merge(['phieu_dat_hang', 'phieu_dat_hang_chi_tiet'], $extraTables);
    $statement = $db->prepare(
        'SELECT TABLE_NAME, ENGINE FROM INFORMATION_SCHEMA.TABLES
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN (' . implode(', ', array_fill(0, count($tables), '?')) . ')'
    );
    $statement->execute($tables);
    $engines = [];
    foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $table) {
        $engines[$table['TABLE_NAME']] = strtoupper((string)$table['ENGINE']);
    }
    foreach ($tables as $table) {
        if (($engines[$table] ?? '') !== 'INNODB') {
            throw new RuntimeException("Bảng {$table} không dùng InnoDB; không thể đảm bảo rollback an toàn.");
        }
    }
}

function phieuDatHangExcelCreate(
    PDO $db,
    array $rows,
    array $selected,
    int $userId,
    string $supplier,
    string $contract
): int {
    if ($rows === [] || $userId <= 0) {
        throw new InvalidArgumentException('Dữ liệu phiếu không hợp lệ.');
    }
    foreach ($rows as $index => $row) {
        $id = $selected[$index] ?? '';
        if ((!is_string($id) && !is_int($id)) || !ctype_digit((string)$id) || (int)$id <= 0) {
            throw new InvalidArgumentException("Dòng {$row['source_row']}: vui lòng chọn vật tư trong hệ thống.");
        }
        if ($row['quantity'] <= 0 || floor($row['quantity']) !== $row['quantity']) {
            throw new InvalidArgumentException("Dòng {$row['source_row']}: số lượng đặt phải là số nguyên lớn hơn 0.");
        }
    }

    phieuDatHangExcelCheckEngines($db);
    $db->beginTransaction();
    try {
        $lock = $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
        $find = $db->prepare(
            'SELECT stt, ten_tienganh, ten_tiengnga, ten_tiengviet, dactinhkt_tiengviet, dvt_tiengviet
             FROM vattu_thanh_ly_iso WHERE stt = ?' . $lock
        );
        $materials = [];
        foreach ($rows as $index => $row) {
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
        $statement = $db->prepare(
            "INSERT INTO phieu_dat_hang
                (ma_phieu, nguoi_lap, trang_thai, ghi_chu, nha_cung_cap, so_hd_ncc,
                 ngay_du_kien_nhan, nguoi_duyet, ngay_duyet)
             VALUES (?, ?, 'ordered', NULL, ?, ?, ?, ?, CURRENT_TIMESTAMP)"
        );
        $statement->execute([
            $code, $userId, $supplier !== '' ? $supplier : null, $contract !== '' ? $contract : null,
            date('Y-m-d', strtotime('+7 days')), $userId,
        ]);
        $orderId = (int)$db->lastInsertId();
        $insert = $db->prepare(
            'INSERT INTO phieu_dat_hang_chi_tiet
                (phieu_id, vattu_stt, ten_tieng_anh, ten_tieng_nga, ten_tieng_viet,
                 dac_tinh_ky_thuat, don_vi, so_luong_dat, so_luong_nhan, don_gia, thanh_tien, ghi_chu)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0, ?, ?, ?)'
        );
        foreach ($rows as $index => $row) {
            $material = $materials[(int)$selected[$index]];
            $note = $row['note'];
            foreach (['material_type' => 'Vật tư/Công cụ', 'user' => 'Người sử dụng'] as $key => $label) {
                if ($row[$key] !== '') {
                    $note .= ($note === '' ? '' : "\n") . $label . ': ' . $row[$key];
                }
            }
            $insert->execute([
                $orderId,
                $material['stt'],
                $material['ten_tienganh'],
                $row['russian_name'] !== '' ? $row['russian_name'] : $material['ten_tiengnga'],
                $row['vietnamese_name'] !== '' ? $row['vietnamese_name'] : $material['ten_tiengviet'],
                $material['dactinhkt_tiengviet'],
                $row['unit'] !== '' ? $row['unit'] : $material['dvt_tiengviet'],
                $row['quantity'],
                $row['unit_price'],
                $row['quantity'] * $row['unit_price'],
                $note,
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
