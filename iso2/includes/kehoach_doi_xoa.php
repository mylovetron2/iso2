<?php
declare(strict_types=1);

/**
 * Xóa thiết bị danh mục trong transaction hiện tại; không xóa hồ sơ hay tệp đính kèm.
 * Dòng bảng tạm đang thao tác (nếu có) được kiểm tra và xóa riêng bởi bên gọi.
 */
function keHoachDoiXoaThietBi(PDO $db, ActivityLogger $logger, int $id, ?array $scope, ?int $stagedRowId = null): void
{
    $lock = $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
    $stmt = $db->prepare('SELECT * FROM thietbihckd_iso WHERE stt = ?' . $lock);
    $stmt->execute([$id]);
    $device = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$device || ($scope !== null && !in_array(strtoupper(trim((string)$device['bophansh'])), $scope, true))) {
        throw new DomainException('Không tìm thấy thiết bị hoặc thiết bị không thuộc bộ phận của bạn.');
    }

    $stmt = $db->prepare("SELECT COUNT(*) FROM hosohckd_iso WHERE thietbi_stt = ?
        OR (thietbi_stt IS NULL AND TRIM(tenmay) <> '' AND TRIM(tenmay) = ?)");
    $stmt->execute([$id, trim((string)$device['mavattu'])]);
    if ((int)$stmt->fetchColumn() > 0) {
        throw new DomainException('Không thể xóa thiết bị đã có hồ sơ hiệu chuẩn/kiểm định.');
    }

    $stmt = $db->prepare('SELECT h.id FROM kh_tam_hieuchuan h JOIN kh_tam_may m ON m.id = h.may_id WHERE m.hckd_stt = ?');
    $stmt->execute([$id]);
    foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $rowId) {
        if ((int)$rowId !== $stagedRowId) {
            throw new DomainException('Không thể xóa thiết bị còn liên kết với dòng kế hoạch tạm khác.');
        }
    }
    $stmt = $db->prepare('SELECT nam_kehoach FROM kehoach_kiemdinh_2026_iso WHERE stt = ?');
    $stmt->execute([$id]);
    foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $year) {
        if (file_exists(dirname(__DIR__) . '/kehoach_' . (int)$year . '_lock.flag')) {
            throw new DomainException('Không thể xóa thiết bị có kế hoạch năm ' . (int)$year . ' đang bị khóa.');
        }
    }
    foreach (glob(dirname(__DIR__) . '/uploads/KDHC[0-9][0-9][0-9][0-9]/' . $id . '_*') ?: [] as $path) {
        if (is_file($path) && preg_match('/^' . $id . '_\d+_.+$/', basename($path))) {
            throw new DomainException('Không thể xóa thiết bị còn tệp đính kèm.');
        }
    }

    $stmt = $db->prepare('DELETE FROM kehoach_kiemdinh_2026_iso WHERE stt = ?');
    $stmt->execute([$id]);
    $stmt = $db->prepare('UPDATE kh_tam_may SET hckd_stt = NULL WHERE hckd_stt = ?');
    $stmt->execute([$id]);
    $stmt = $db->prepare('DELETE FROM thietbihckd_iso WHERE stt = ?');
    $stmt->execute([$id]);
    $logger->log('thietbihckd_iso', 'DELETE', $id, $device, null);
}
