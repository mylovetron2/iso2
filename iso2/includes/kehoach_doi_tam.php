<?php
declare(strict_types=1);

require_once __DIR__ . '/kh_tam_hckd.php';
require_once __DIR__ . '/kehoach_nam.php';
require_once __DIR__ . '/kehoach_doi_xoa.php';

/** Đơn vị dùng bảng tạm cho phạm vi đang xem; null = giữ trang danh mục chính. */
function keHoachDoiTamDonVi(?array $teamScope, string $boPhanChon): ?string
{
    $dvlth = ['ĐVLTH', 'DVLTH'];
    if ($teamScope === null) {
        $chon = mb_strtoupper(trim($boPhanChon), 'UTF-8');
        if ($chon === 'KTKT') {
            return 'KTKT';
        }
        return in_array($chon, [...$dvlth, '__DVL_TONGHOP__'], true) ? 'ĐVLTH' : null;
    }
    $scope = array_map(static fn($v): string => mb_strtoupper(trim((string)$v), 'UTF-8'), $teamScope);
    if ($scope === ['KTKT']) {
        return 'KTKT';
    }
    return array_intersect($scope, $dvlth) ? 'ĐVLTH' : null;
}

/** Cột thông tin thiết bị của từng đơn vị: tên cột => [nhãn, số byte tối đa]. */
function keHoachDoiTamCot(string $donVi): array
{
    if ($donVi === 'KTKT') {
        return ['ten_thietbi' => ['Tên thiết bị', 500], 'nhom' => ['Nhóm', 255], 'stt' => ['STT nguồn', 20],
            'ky_hieu' => ['Ký/Mã hiệu', 255], 'so_may' => ['Số máy', 255], 'hang_sx' => ['Nước/Hãng SX', 255],
            'ghi_chu' => ['Ghi chú', 65535]];
    }
    return ['ten_thietbi' => ['Tên thiết bị', 500], 'nhom' => ['Nhóm (mỗi cấp một dòng)', 255], 'stt' => ['STT nguồn', 20],
        'ten_moi' => ['Đổi tên mới OH', 500], 'so_may' => ['Số S/N', 255], 'nam_sx' => ['Năm SX', 32],
        'hang_sx' => ['Nước/Hãng SX', 255], 'ghi_chu' => ['Ghi chú', 65535], 'ghi_chu_thang' => ['Ghi chú tháng', 255]];
}

function keHoachDoiTamCotDong(string $donVi): array
{
    return array_merge(
        ['id'],
        array_keys(keHoachDoiTamCot($donVi)),
        ['noi_thuc_hien'],
        array_map(static fn(int $m): string => 't' . $m, range(1, 12)),
        ['chu_so_huu', 'may_id']
    );
}

function keHoachDoiTamChuanHoaNhom(string $value): string
{
    $lines = preg_split('/\r\n|\r|\n/', $value) ?: [];
    $normalized = [];
    foreach ($lines as $line) {
        $line = trim((string)preg_replace('/\s+/u', ' ', trim($line)));
        if ($line !== '') {
            $normalized[] = $line;
        }
    }
    return implode("\n", $normalized);
}

/** Gom các dòng cùng nhóm thành một đoạn liên tục, kể cả nếu dữ liệu lưu bị xen nhóm. */
function keHoachDoiTamGomTheoNhom(array $rows): array
{
    $groups = [];
    $ungrouped = [];
    foreach ($rows as $row) {
        $group = keHoachDoiTamChuanHoaNhom((string)($row['nhom'] ?? ''));
        if ($group === '') {
            $ungrouped[] = $row;
            continue;
        }
        $groups[$group][] = $row;
    }
    $ordered = [];
    foreach ($groups as $groupRows) {
        array_push($ordered, ...$groupRows);
    }
    if ($ungrouped !== []) {
        array_push($ordered, ...$ungrouped);
    }
    return $ordered;
}

/** @return array{file:array|false,rows:array} */
function keHoachDoiTamTai(PDO $db, string $donVi): array
{
    $file = khTamBanMoiNhat($db, 2027, $donVi);
    if ($file === false) {
        return ['file' => false, 'rows' => []];
    }
    $stmt = $db->prepare('SELECT ' . implode(', ', keHoachDoiTamCotDong($donVi)) .
        ' FROM kh_tam_hieuchuan WHERE file_id = ? ORDER BY dong_excel, id');
    $stmt->execute([(int)$file['id']]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as &$row) {
        $row['nhom'] = keHoachDoiTamChuanHoaNhom((string)($row['nhom'] ?? ''));
    }
    unset($row);
    $rows = keHoachDoiTamGomTheoNhom($rows);
    return ['file' => $file, 'rows' => $rows];
}

function keHoachDoiTamSapXepQuy(array $rows): array
{
    $sortGroup = static function (array $groupRows): array {
        $indexedRows = [];
        foreach ($groupRows as $index => $row) {
            $firstMonth = 13;
            for ($month = 1; $month <= 12; $month++) {
                if ((int)($row['t' . $month] ?? 0) === 1) {
                    $firstMonth = $month;
                    break;
                }
            }
            $indexedRows[] = [
                'index' => $index,
                'quarter' => $firstMonth <= 12 ? intdiv($firstMonth - 1, 3) + 1 : 5,
                'row' => $row,
            ];
        }
        usort($indexedRows, static fn(array $a, array $b): int =>
            ($a['quarter'] <=> $b['quarter']) ?: ($a['index'] <=> $b['index'])
        );
        return array_column($indexedRows, 'row');
    };

    $sortedRows = [];
    $groupRows = [];
    $currentGroup = null;
    foreach ($rows as $row) {
        $group = (string)($row['nhom'] ?? '');
        if ($groupRows !== [] && $group !== $currentGroup) {
            array_push($sortedRows, ...$sortGroup($groupRows));
            $groupRows = [];
        }
        $currentGroup = $group;
        $groupRows[] = $row;
    }
    if ($groupRows !== []) {
        array_push($sortedRows, ...$sortGroup($groupRows));
    }
    return $sortedRows;
}

function keHoachDoiTamDauDong(string $donVi, array $row): string
{
    return hash('sha256', serialize(array_map(static fn(string $key): string => (string)($row[$key] ?? ''), keHoachDoiTamCotDong($donVi))));
}

function keHoachDoiTamVanBan(array $input, string $key, int $maxLength, bool $required = false): string
{
    if (!isset($input[$key]) || !is_string($input[$key])) {
        throw new InvalidArgumentException('Thiếu hoặc sai định dạng trường ' . $key . '.');
    }
    // Trình duyệt gửi xuống dòng trong textarea dạng CRLF, bảng tạm lưu LF.
    $value = trim(str_replace("\r\n", "\n", $input[$key]));
    if (($required && $value === '') || strlen($value) > $maxLength || !mb_check_encoding($value, 'UTF-8')) {
        throw new InvalidArgumentException('Giá trị không hợp lệ hoặc quá dài: ' . $key . '.');
    }
    return $value;
}

/**
 * Ghi trực tiếp bản đang hiển thị; không đụng tới danh mục hoặc phiên bản khác.
 * @return array{message:string,token?:string}
 */
function keHoachDoiTamGhi(PDO $db, ActivityLogger $logger, string $donVi, array $input): array
{
    $action = $input['action'] ?? null;
    if (!is_string($action) || !in_array($action, ['plan', 'clear', 'edit', 'add', 'delete'], true)) {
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
        foreach (keHoachDoiTamCot($donVi) as $key => [, $limit]) {
            $data[$key] = keHoachDoiTamVanBan($input, $key, $limit, $key === 'ten_thietbi');
        }
        $data['nhom'] = keHoachDoiTamChuanHoaNhom($data['nhom']);
    }
    if ($action === 'plan' || $action === 'add') {
        $data['noi_thuc_hien'] = keHoachDoiTamVanBan($input, 'noi_thuc_hien', 255);
        $data['chu_so_huu'] = keHoachDoiTamVanBan($input, 'chu_so_huu', 100);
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
            AND don_vi = ? AND trang_thai <> 'huy' ORDER BY phien_ban DESC LIMIT 1" . $lock);
        $stmt->execute([$donVi]);
        if ((int)$stmt->fetchColumn() !== $fileId) {
            throw new DomainException('Phiên bản kế hoạch đã thay đổi. Hãy tải lại trang.');
        }
        $old = null;
        if ($rowId !== null) {
            $stmt = $db->prepare('SELECT * FROM kh_tam_hieuchuan WHERE id = ? AND file_id = ?' . $lock);
            $stmt->execute([$rowId, $fileId]);
            $old = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$old || !hash_equals(keHoachDoiTamDauDong($donVi, $old), $input['row_token'])) {
                throw new DomainException('Dòng này đã thay đổi hoặc không còn tồn tại. Hãy tải lại trang.');
            }
        }
        if ($action === 'delete') {
            $deviceId = null;
            if (!empty($old['may_id'])) {
                $stmt = $db->prepare('SELECT hckd_stt FROM kh_tam_may WHERE id = ?');
                $stmt->execute([(int)$old['may_id']]);
                $linked = $stmt->fetch(PDO::FETCH_ASSOC);
                if (!$linked) {
                    throw new DomainException('Liên kết thiết bị không hợp lệ; không thể xóa.');
                }
                $deviceId = (int)($linked['hckd_stt'] ?? 0);
                if ($deviceId > 0) {
                    keHoachDoiXoaThietBi($db, $logger, $deviceId, kehoachTeamScope($donVi), $rowId);
                }
            }
            $stmt = $db->prepare('DELETE FROM kh_tam_hieuchuan WHERE id = ? AND file_id = ?');
            $stmt->execute([$rowId, $fileId]);
            $logger->log('kh_tam_hieuchuan', 'DELETE', $rowId, $old, null);
            $db->commit();
            return ['message' => $deviceId > 0
                ? 'Đã xóa thiết bị và các kế hoạch liên quan.'
                : 'Đã xóa dòng bảng tạm; danh mục chung không bị thay đổi.'];
        }
        // Dòng cũ có hơn 2 tháng vẫn lưu được nếu giữ nguyên tháng.
        if (($action === 'plan' || $action === 'add')
            && array_sum(array_map(static fn(int $m): int => $data['t' . $m], range(1, 12))) > KEHOACH_MAX_PLAN_MONTHS
            && (!$old || array_filter(range(1, 12), static fn(int $m): bool => (int)$old['t' . $m] !== $data['t' . $m]))) {
            throw new InvalidArgumentException('Chỉ được chọn tối đa ' . KEHOACH_MAX_PLAN_MONTHS . ' tháng (2 đợt).');
        }
        if ($rowId !== null) {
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
        return ['message' => $action === 'clear' ? 'Đã xóa kế hoạch của thiết bị.' : 'Đã lưu dữ liệu tạm.', 'token' => keHoachDoiTamDauDong($donVi, $saved)];
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $e;
    }
}
