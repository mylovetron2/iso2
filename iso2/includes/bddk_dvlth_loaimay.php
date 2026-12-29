<?php
declare(strict_types=1);

require_once __DIR__ . '/kh_tam_baoduong_nam_tiep.php';

/**
 * Lập danh sách thay đổi nhóm của bản ĐVLTH mới nhất. Chỉ ghép cặp tên và S/N
 * duy nhất ở cả hai phía; không dùng STT hoặc số dòng vì hai file có thể khác thứ tự.
 */
function bddkDvlthLoaiMayPreview(PDO $db, array $doc): array
{
    if (($doc['nam'] ?? null) !== 2027) {
        throw new RuntimeException('File Excel phải có tiêu đề năm 2027.');
    }
    $file = khTamBdBanMoiNhat($db, 2027, 'ĐVLTH');
    if ($file === false) {
        throw new RuntimeException('Chưa có bản BDDK 2027 của ĐVLTH trong bảng tạm.');
    }
    $stmt = $db->prepare('SELECT id, dong_excel, ten_thietbi, so_may, nhom FROM kh_tam_baoduong WHERE file_id = ? ORDER BY id');
    $stmt->execute([(int)$file['id']]);
    $targets = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if ($targets === []) {
        throw new RuntimeException('Bản BDDK ĐVLTH mới nhất không có thiết bị.');
    }
    $key = static function (string $name, string $serial): string {
        return json_encode([bddkTempNameKey($name), bddkTempSerialKey($serial)], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    };
    $sourcesByKey = $sourceGroups = [];
    foreach ($doc['rows'] as $row) {
        $group = khTamBdNhomLoai((string)$row['nhom']);
        $sourceGroups[$group] = ($sourceGroups[$group] ?? 0) + 1;
        if (trim((string)$row['so_may']) !== '') {
            $sourcesByKey[$key((string)$row['ten'], (string)$row['so_may'])][] = $row;
        }
    }
    $targetsByKey = [];
    foreach ($targets as $row) {
        if (trim((string)$row['so_may']) !== '') {
            $targetsByKey[$key((string)$row['ten_thietbi'], (string)$row['so_may'])][] = $row;
        }
    }
    $changes = $skipped = $missingSource = [];
    foreach ($doc['rows'] as $row) {
        $serial = trim((string)$row['so_may']);
        if ($serial === '' || !isset($targetsByKey[$key((string)$row['ten'], $serial)])) {
            $missingSource[] = ['dong_excel' => (int)$row['dong_excel'], 'ten' => $row['ten'],
                'so_may' => $serial, 'ly_do' => $serial === '' ? 'Thiếu S/N' : 'Không tìm thấy trong bảng tạm'];
        }
    }
    foreach ($targets as $row) {
        $serial = trim((string)$row['so_may']);
        $matches = $serial === '' ? [] : ($sourcesByKey[$key((string)$row['ten_thietbi'], $serial)] ?? []);
        $targetMatches = $serial === '' ? [] : ($targetsByKey[$key((string)$row['ten_thietbi'], $serial)] ?? []);
        $reason = $serial === '' ? 'Thiếu S/N' : (count($matches) === 0 ? 'Không tìm thấy trong Excel'
            : (count($matches) !== 1 || count($targetMatches) !== 1 ? 'Trùng tên và S/N' : ''));
        if ($reason === '' && khTamBdNhomLoai((string)$matches[0]['nhom']) === '') {
            $reason = 'Excel không có nhóm loại';
        }
        if ($reason !== '') {
            $skipped[] = ['id' => (int)$row['id'], 'ten' => $row['ten_thietbi'], 'so_may' => $serial, 'ly_do' => $reason];
            continue;
        }
        $newGroup = (string)$matches[0]['nhom'];
        if ((string)$row['nhom'] !== $newGroup) {
            $changes[] = ['id' => (int)$row['id'], 'ten' => $row['ten_thietbi'], 'so_may' => $serial,
                'nhom_cu' => (string)$row['nhom'], 'nhom_moi' => $newGroup];
        }
    }
    $result = ['file_id' => (int)$file['id'], 'phien_ban' => (int)$file['phien_ban'],
        'trang_thai' => (string)$file['trang_thai'], 'sheet' => $doc['sheet'],
        'so_dong_excel' => count($doc['rows']), 'tong_dong_bang_tam' => count($targets),
        'nhom_excel' => $sourceGroups, 'canh_bao' => $doc['canh_bao'],
        'cap_nhat' => $changes, 'bo_qua' => $skipped, 'excel_khong_ghep' => $missingSource];
    $result['token'] = hash('sha256', json_encode($result, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    return $result;
}

function bddkDvlthLoaiMayApply(PDO $db, array $doc, string $token): array
{
    $db->beginTransaction();
    try {
        if ($db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
            $db->query("SELECT id FROM kh_tam_file WHERE loai = 'BDDK' AND nam = 2027 AND don_vi = 'ĐVLTH' FOR UPDATE")->fetchAll();
            $db->query("SELECT b.id FROM kh_tam_baoduong b JOIN kh_tam_file f ON f.id = b.file_id
                WHERE f.loai = 'BDDK' AND f.nam = 2027 AND f.don_vi = 'ĐVLTH' FOR UPDATE")->fetchAll();
        }
        $result = bddkDvlthLoaiMayPreview($db, $doc);
        if (!hash_equals($result['token'], $token)) {
            throw new RuntimeException('Dữ liệu đã thay đổi từ lúc xem trước; hãy xem trước lại.');
        }
        $update = $db->prepare('UPDATE kh_tam_baoduong SET nhom = ? WHERE id = ? AND file_id = ?');
        foreach ($result['cap_nhat'] as $change) {
            $update->execute([$change['nhom_moi'], $change['id'], $result['file_id']]);
            if ($update->rowCount() !== 1) {
                throw new RuntimeException('Không cập nhật được dòng ID ' . $change['id'] . '; đã hoàn tác.');
            }
        }
        $db->commit();
        return $result;
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $e;
    }
}
