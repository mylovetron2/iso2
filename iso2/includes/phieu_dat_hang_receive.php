<?php
declare(strict_types=1);

class PhieuDatHangReceiveConfigurationException extends RuntimeException
{
}

function phieuDatHangRequireInnoDb(PDO $db, array $tables): void
{
    if ($db->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql') {
        return;
    }
    $statement = $db->prepare(
        'SELECT TABLE_NAME, ENGINE FROM INFORMATION_SCHEMA.TABLES
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('
        . implode(', ', array_fill(0, count($tables), '?')) . ')'
    );
    $statement->execute($tables);
    $engines = [];
    foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $table) {
        $engines[$table['TABLE_NAME']] = strtoupper((string)$table['ENGINE']);
    }
    foreach ($tables as $table) {
        if (($engines[$table] ?? '') !== 'INNODB') {
            throw new PhieuDatHangReceiveConfigurationException(
                "Bảng {$table} không dùng InnoDB; không thể đảm bảo rollback an toàn."
            );
        }
    }
}

/**
 * Hủy phiếu đã nhập kho và trừ lại đúng số lượng đã cộng theo lịch sử nhập kho.
 * Lịch sử nhập, đơn giá và số HĐ của vật tư được giữ nguyên.
 */
function phieuDatHangCancelStocked(PDO $db, int $orderId, string $reason): array
{
    if ($orderId <= 0) {
        throw new InvalidArgumentException('ID phiếu không hợp lệ.');
    }
    phieuDatHangRequireInnoDb($db, ['phieu_dat_hang', 'vattu_thanh_ly_iso', 'lich_su_nhap_kho']);

    $db->beginTransaction();
    try {
        $lock = $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
        $findOrder = $db->prepare('SELECT trang_thai, ghi_chu FROM phieu_dat_hang WHERE id = ?' . $lock);
        $findOrder->execute([$orderId]);
        $order = $findOrder->fetch(PDO::FETCH_ASSOC);
        if (!$order || $order['trang_thai'] !== 'stocked') {
            throw new InvalidArgumentException('Phiếu không tồn tại hoặc không ở trạng thái đã nhập kho.');
        }

        $findHistory = $db->prepare(
            'SELECT vattu_stt, SUM(so_luong) AS so_luong FROM lich_su_nhap_kho
             WHERE phieu_dat_hang_id = ? GROUP BY vattu_stt ORDER BY vattu_stt'
        );
        $findHistory->execute([$orderId]);
        $history = $findHistory->fetchAll(PDO::FETCH_ASSOC);
        if ($history === []) {
            throw new InvalidArgumentException('Không có lịch sử nhập kho của phiếu; không thể tự trừ tồn kho.');
        }

        $findMaterial = $db->prepare('SELECT mavattu, soluong_conlai FROM vattu_thanh_ly_iso WHERE stt = ?' . $lock);
        $changes = [];
        $shortages = [];
        foreach ($history as $entry) {
            $findMaterial->execute([$entry['vattu_stt']]);
            $material = $findMaterial->fetch(PDO::FETCH_ASSOC);
            if (!$material) {
                throw new InvalidArgumentException("Vật tư ID {$entry['vattu_stt']} không còn tồn tại.");
            }
            $stock = (float)$material['soluong_conlai'];
            $quantity = (float)$entry['so_luong'];
            if ($stock < $quantity) {
                $shortages[] = "{$material['mavattu']} (tồn {$stock}, cần trừ {$quantity})";
            }
            $changes[(int)$entry['vattu_stt']] = ['before' => $stock, 'after' => $stock - $quantity];
        }
        if ($shortages !== []) {
            throw new InvalidArgumentException('Không thể hủy vì tồn kho không đủ để trừ: ' . implode('; ', $shortages));
        }

        $updateMaterial = $db->prepare('UPDATE vattu_thanh_ly_iso SET soluong_conlai = ? WHERE stt = ?');
        foreach ($changes as $materialId => $change) {
            $updateMaterial->execute([$change['after'], $materialId]);
        }
        $db->prepare("UPDATE phieu_dat_hang SET trang_thai = 'cancelled', ghi_chu = ? WHERE id = ?")
            ->execute([ltrim($order['ghi_chu'] . "\n[HỦY] " . $reason), $orderId]);
        $db->commit();
        return $changes;
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $e;
    }
}

function phieuDatHangReceive(
    PDO $db,
    int $orderId,
    array $detailIds,
    array $quantities,
    int $userId,
    string $supplier,
    string $contract,
    ?string $location,
    ?string $note
): array {
    if ($orderId <= 0 || $userId <= 0 || count($detailIds) !== count($quantities)) {
        throw new InvalidArgumentException('Dữ liệu nhận hàng không hợp lệ.');
    }

    $receipt = [];
    foreach ($detailIds as $index => $detailId) {
        $quantity = $quantities[$index] ?? null;
        if ((!is_string($detailId) && !is_int($detailId)) || !ctype_digit((string)$detailId) || (int)$detailId <= 0
            || (!is_string($quantity) && !is_int($quantity) && !is_float($quantity))
            || ($quantity !== '' && (!is_numeric($quantity) || !is_finite((float)$quantity)
                || (float)$quantity < 0 || floor((float)$quantity) !== (float)$quantity))) {
            throw new InvalidArgumentException('Chi tiết hoặc số lượng nhận không hợp lệ.');
        }
        $id = (int)$detailId;
        if (array_key_exists($id, $receipt)) {
            throw new InvalidArgumentException('Chi tiết nhận hàng bị trùng.');
        }
        $receipt[$id] = $quantity === '' ? 0 : (float)$quantity;
    }
    if ($receipt === [] || !array_filter($receipt, static fn(float $quantity): bool => $quantity > 0)) {
        throw new InvalidArgumentException('Vui lòng nhập số lượng nhận lớn hơn 0 cho ít nhất một vật tư.');
    }
    ksort($receipt, SORT_NUMERIC);

    phieuDatHangRequireInnoDb(
        $db,
        ['phieu_dat_hang', 'phieu_dat_hang_chi_tiet', 'vattu_thanh_ly_iso', 'lich_su_nhap_kho']
    );

    $db->beginTransaction();
    try {
        $lock = $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
        $findOrder = $db->prepare('SELECT trang_thai, so_hd_ncc FROM phieu_dat_hang WHERE id = ?' . $lock);
        $findOrder->execute([$orderId]);
        $order = $findOrder->fetch(PDO::FETCH_ASSOC);
        if (!$order || !in_array($order['trang_thai'], ['ordered', 'partial_received'], true)) {
            throw new InvalidArgumentException('Phiếu không tồn tại hoặc không thể nhận hàng.');
        }
        $effectiveContract = $contract !== '' ? $contract : trim((string)($order['so_hd_ncc'] ?? ''));

        $findDetail = $db->prepare(
            'SELECT so_luong_dat, so_luong_nhan, vattu_stt, don_gia
             FROM phieu_dat_hang_chi_tiet WHERE id = ? AND phieu_id = ?' . $lock
        );
        $updateDetail = $db->prepare('UPDATE phieu_dat_hang_chi_tiet SET so_luong_nhan = ? WHERE id = ? AND phieu_id = ?');
        $findMaterial = $db->prepare('SELECT soluong_conlai FROM vattu_thanh_ly_iso WHERE stt = ?' . $lock);
        $updateMaterial = $db->prepare(
            'UPDATE vattu_thanh_ly_iso
             SET soluong_conlai = ?, dongia = COALESCE(?, dongia), sohd = COALESCE(?, sohd)
             WHERE stt = ?'
        );
        $insertHistory = $db->prepare(
            'INSERT INTO lich_su_nhap_kho
                (phieu_dat_hang_id, phieu_chi_tiet_id, vattu_stt, so_luong,
                 so_luong_truoc, so_luong_sau, nguoi_nhap, vi_tri_kho, ghi_chu)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );

        foreach ($receipt as $detailId => $quantity) {
            $findDetail->execute([$detailId, $orderId]);
            $detail = $findDetail->fetch(PDO::FETCH_ASSOC);
            if (!$detail) {
                throw new InvalidArgumentException("Chi tiết {$detailId} không thuộc phiếu đặt hàng.");
            }
            if ($quantity <= 0) {
                continue;
            }
            $newReceived = (float)$detail['so_luong_nhan'] + $quantity;
            if ($newReceived > (float)$detail['so_luong_dat']) {
                throw new InvalidArgumentException("Chi tiết {$detailId}: số lượng nhận vượt quá số lượng đã đặt.");
            }
            $price = $detail['don_gia'];
            if ($price !== null && $price !== ''
                && (!is_numeric($price) || !is_finite((float)$price) || (float)$price < 0)) {
                throw new InvalidArgumentException("Chi tiết {$detailId}: đơn giá không hợp lệ.");
            }

            $findMaterial->execute([$detail['vattu_stt']]);
            $material = $findMaterial->fetch(PDO::FETCH_ASSOC);
            if (!$material) {
                throw new InvalidArgumentException("Chi tiết {$detailId}: vật tư không còn tồn tại.");
            }
            $oldStock = (float)($material['soluong_conlai'] ?? 0);
            $newStock = $oldStock + $quantity;
            $updateDetail->execute([$newReceived, $detailId, $orderId]);
            $updateMaterial->execute([
                $newStock,
                $price !== null && $price !== '' && (float)$price > 0 ? $price : null,
                $effectiveContract !== '' ? $effectiveContract : null,
                $detail['vattu_stt'],
            ]);
            $insertHistory->execute([
                $orderId, $detailId, $detail['vattu_stt'], $quantity, $oldStock, $newStock,
                $userId, $location, $note,
            ]);
        }

        $totals = $db->prepare(
            'SELECT COALESCE(SUM(so_luong_nhan), 0) AS received, COALESCE(SUM(so_luong_dat), 0) AS ordered
             FROM phieu_dat_hang_chi_tiet WHERE phieu_id = ?'
        );
        $totals->execute([$orderId]);
        $result = $totals->fetch(PDO::FETCH_ASSOC);
        $status = (float)$result['received'] >= (float)$result['ordered'] ? 'stocked' : 'partial_received';
        $updateOrder = $db->prepare(
            "UPDATE phieu_dat_hang SET trang_thai = ?,
             nha_cung_cap = COALESCE(NULLIF(?, ''), nha_cung_cap),
             so_hd_ncc = COALESCE(NULLIF(?, ''), so_hd_ncc),
             nguoi_nhan_hang = ?, ngay_nhan_hang = CURRENT_TIMESTAMP,
             nguoi_nhap_kho = ?, ngay_nhap_kho = CURRENT_TIMESTAMP WHERE id = ?"
        );
        $updateOrder->execute([$status, $supplier, $contract, $userId, $userId, $orderId]);
        $db->commit();
        return ['received' => $result['received'], 'ordered' => $result['ordered']];
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $e;
    }
}
