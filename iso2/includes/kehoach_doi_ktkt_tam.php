<?php
declare(strict_types=1);

require_once __DIR__ . '/kh_tam_hckd.php';

function keHoachDoiKtktTamApDung(?array $teamScope, string $boPhanChon): bool
{
    return $teamScope === null
        ? strtoupper(trim($boPhanChon)) === 'KTKT'
        : count($teamScope) === 1 && strtoupper(trim((string)$teamScope[0])) === 'KTKT';
}

/** @return array{file:array|false,rows:array} */
function keHoachDoiKtktTamTai(PDO $db): array
{
    $file = khTamBanMoiNhat($db, 2027, 'KTKT');
    if ($file === false) {
        return ['file' => false, 'rows' => []];
    }
    $stmt = $db->prepare(
        'SELECT id, stt, nhom, ten_thietbi, ky_hieu, so_may, hang_sx, noi_thuc_hien,
                t1, t2, t3, t4, t5, t6, t7, t8, t9, t10, t11, t12, chu_so_huu, ghi_chu
         FROM kh_tam_hieuchuan WHERE file_id = ? ORDER BY dong_excel, id'
    );
    $stmt->execute([(int)$file['id']]);
    return ['file' => $file, 'rows' => $stmt->fetchAll(PDO::FETCH_ASSOC)];
}

function keHoachDoiKtktTamDauDong(array $row): string
{
    $keys = array_merge(
        ['id', 'stt', 'nhom', 'ten_thietbi', 'ky_hieu', 'so_may', 'hang_sx', 'noi_thuc_hien'],
        array_map(static fn(int $m): string => 't' . $m, range(1, 12)),
        ['chu_so_huu', 'ghi_chu']
    );
    return hash('sha256', serialize(array_map(static fn(string $key): string => (string)($row[$key] ?? ''), $keys)));
}

function keHoachDoiKtktTamVanBan(array $input, string $key, int $maxLength, bool $required = false): string
{
    if (!isset($input[$key]) || !is_string($input[$key])) {
        throw new InvalidArgumentException('Thiếu hoặc sai định dạng trường ' . $key . '.');
    }
    $value = trim($input[$key]);
    if (($required && $value === '') || strlen($value) > $maxLength || !mb_check_encoding($value, 'UTF-8')) {
        throw new InvalidArgumentException('Giá trị không hợp lệ hoặc quá dài: ' . $key . '.');
    }
    return $value;
}

/**
 * Ghi trực tiếp bản đang hiển thị; không đụng tới danh mục hoặc phiên bản khác.
 * @return array{message:string,token?:string}
 */
function keHoachDoiKtktTamGhi(PDO $db, ActivityLogger $logger, array $input): array
{
    $action = $input['action'] ?? null;
    if (!is_string($action) || !in_array($action, ['plan', 'clear', 'edit', 'add'], true)) {
        throw new InvalidArgumentException('Thao tác không hợp lệ.');
    }
    $fileId = filter_var($input['file_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($fileId === false) {
        throw new InvalidArgumentException('Thiếu phiên bản kế hoạch.');
    }
    $rowId = null;
    if ($action !== 'add') {
        $rowId = filter_var($input['row_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($rowId === false || !is_string($input['row_token'] ?? null)) {
            throw new InvalidArgumentException('Thiếu thông tin dòng kế hoạch.');
        }
    }
    $data = [];
    if ($action === 'edit' || $action === 'add') {
        foreach (['stt' => 20, 'nhom' => 255, 'ten_thietbi' => 500, 'ky_hieu' => 255, 'so_may' => 255, 'hang_sx' => 255, 'ghi_chu' => 65535] as $key => $limit) {
            $data[$key] = keHoachDoiKtktTamVanBan($input, $key, $limit, $key === 'ten_thietbi');
        }
    }
    if ($action === 'plan' || $action === 'add') {
        $data['noi_thuc_hien'] = keHoachDoiKtktTamVanBan($input, 'noi_thuc_hien', 255);
        $data['chu_so_huu'] = keHoachDoiKtktTamVanBan($input, 'chu_so_huu', 100);
        $months = $input['months'] ?? [];
        if (!is_array($months)) {
            throw new InvalidArgumentException('Danh sách tháng không hợp lệ.');
        }
        foreach ($months as $month) {
            if (!is_string($month) || !preg_match('/^(?:[1-9]|1[0-2])$/D', $month)) {
                throw new InvalidArgumentException('Tháng kế hoạch không hợp lệ.');
            }
        }
        foreach (range(1, 12) as $month) {
            $data['t' . $month] = in_array((string)$month, $months, true) ? 1 : 0;
        }
    } elseif ($action === 'clear') {
        $data['noi_thuc_hien'] = '';
        foreach (range(1, 12) as $month) {
            $data['t' . $month] = 0;
        }
    }

    $db->beginTransaction();
    try {
        $lock = $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
        $stmt = $db->prepare("SELECT id FROM kh_tam_file WHERE loai = 'HCKD' AND nam = 2027
            AND don_vi = 'KTKT' AND trang_thai <> 'huy' ORDER BY phien_ban DESC LIMIT 1" . $lock);
        $stmt->execute();
        if ((int)$stmt->fetchColumn() !== $fileId) {
            throw new DomainException('Phiên bản kế hoạch đã thay đổi. Hãy tải lại trang.');
        }
        $old = null;
        if ($rowId !== null) {
            $stmt = $db->prepare('SELECT * FROM kh_tam_hieuchuan WHERE id = ? AND file_id = ?' . $lock);
            $stmt->execute([$rowId, $fileId]);
            $old = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$old || !hash_equals(keHoachDoiKtktTamDauDong($old), $input['row_token'])) {
                throw new DomainException('Dòng này đã thay đổi hoặc không còn tồn tại. Hãy tải lại trang.');
            }
            $assignments = array_map(static fn(string $key): string => $key . ' = ?', array_keys($data));
            $stmt = $db->prepare('UPDATE kh_tam_hieuchuan SET ' . implode(', ', $assignments) . ' WHERE id = ? AND file_id = ?');
            $stmt->execute([...array_values($data), $rowId, $fileId]);
        } else {
            $stmt = $db->prepare('SELECT COALESCE(MAX(dong_excel), 0) + 1 FROM kh_tam_hieuchuan WHERE file_id = ?');
            $stmt->execute([$fileId]);
            $data = ['file_id' => $fileId, 'dong_excel' => (int)$stmt->fetchColumn()] + $data;
            $stmt = $db->prepare('INSERT INTO kh_tam_hieuchuan (' . implode(', ', array_keys($data)) . ') VALUES (' .
                implode(', ', array_fill(0, count($data), '?')) . ')');
            $stmt->execute(array_values($data));
            $rowId = (int)$db->lastInsertId();
        }
        $stmt = $db->prepare('SELECT * FROM kh_tam_hieuchuan WHERE id = ? AND file_id = ?');
        $stmt->execute([$rowId, $fileId]);
        $saved = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$saved) {
            throw new RuntimeException('Không đọc lại được dòng vừa lưu.');
        }
        $logger->log('kh_tam_hieuchuan', $old ? 'UPDATE' : 'INSERT', $rowId, $old ?: null, $saved);
        $db->commit();
        return ['message' => $action === 'clear' ? 'Đã xóa kế hoạch của thiết bị.' : 'Đã lưu dữ liệu tạm.', 'token' => keHoachDoiKtktTamDauDong($saved)];
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $e;
    }
}
