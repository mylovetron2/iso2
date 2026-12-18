<?php
declare(strict_types=1);

/**
 * Tách mã đầu tên tài sản sang "ghichu2" cho các tài sản có ghi chú = TAISAN (xem update_tai_san_ten.php).
 * "09B0101400004 - Kho chứa cáp 1 tầng - Одноэтаж..." => mã "09B0101400004", tên "Kho chứa cáp 1 tầng - Одноэтаж...".
 */

const TAI_SAN_RENAME_NOTE = 'TAISAN';

/**
 * Tách "<mã> - <tên>". Mã là một cụm không có khoảng trắng và phải có ít nhất một chữ số,
 * để tên bình thường như "Kho - Xưởng" không bị cắt nhầm.
 *
 * @return array{code:string, name:string}|null
 */
function taiSanSplitName(string $name): ?array
{
    if (!preg_match('/^(?=\S*\d)(\S+)\s+-\s+(\S.*)$/su', trim($name), $m)) {
        return null;
    }
    return ['code' => $m[1], 'name' => trim($m[2])];
}

/**
 * Lập kế hoạch cập nhật cho mọi tài sản có ghi chú = TAISAN.
 * Bỏ qua dòng đã có ghichu2 (đã xử lý) và dòng tên không có dạng "<mã> - <tên>".
 *
 * @return array{changes:array<int, array{id:int, ma:string, old:string, name:string, code:string}>, skipped:array<int, array{ma:string, old:string, reason:string}>, total:int}
 */
function taiSanRenamePlan(PDO $db): array
{
    $stmt = $db->prepare('SELECT id, ma_tai_san, ten_tai_san, ghichu2 FROM tai_san_iso WHERE ghi_chu = ? ORDER BY id');
    $stmt->execute([TAI_SAN_RENAME_NOTE]);

    $plan = ['changes' => [], 'skipped' => [], 'total' => 0];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $plan['total']++;
        $ma = (string)$row['ma_tai_san'];
        $old = (string)$row['ten_tai_san'];

        if (trim((string)($row['ghichu2'] ?? '')) !== '') {
            $plan['skipped'][] = ['ma' => $ma, 'old' => $old, 'reason' => 'Đã có Ghi chú 2 (đã xử lý)'];
            continue;
        }
        $parts = taiSanSplitName($old);
        if ($parts === null) {
            $plan['skipped'][] = ['ma' => $ma, 'old' => $old, 'reason' => 'Tên không có dạng "<mã> - <tên>"'];
            continue;
        }
        $plan['changes'][] = ['id' => (int)$row['id'], 'ma' => $ma, 'old' => $old, 'name' => $parts['name'], 'code' => $parts['code']];
    }
    return $plan;
}

/** Ghi các thay đổi trong một transaction; trả về số dòng đã cập nhật. */
function taiSanRenameApply(PDO $db, array $changes): int
{
    $update = $db->prepare(
        "UPDATE tai_san_iso SET ten_tai_san = ?, ghichu2 = ?
         WHERE id = ? AND ghi_chu = ? AND (ghichu2 IS NULL OR ghichu2 = '')"
    );

    $db->beginTransaction();
    try {
        $updated = 0;
        foreach ($changes as $change) {
            $update->execute([$change['name'], $change['code'], $change['id'], TAI_SAN_RENAME_NOTE]);
            $updated += $update->rowCount();
        }
        $db->commit();
        return $updated;
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $e;
    }
}
