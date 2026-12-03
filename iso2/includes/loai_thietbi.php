<?php
declare(strict_types=1);

// Tên loại thiết bị mặc định, dùng khi bảng loai_thietbi_iso chưa được tạo hoặc đang trống
const LOAI_THIETBI_MACDINH = [
    1 => 'Áp kế',
    2 => 'Bảng bắn mìn/ Máy bắn mìn',
    3 => 'Đồng hồ đa năng',
    4 => 'Máy đo độ lệch',
    5 => 'Vật chuẩn xạ, Tank chuẩn máy',
    6 => 'Máy giếng',
    7 => 'Khác',
];

/**
 * Danh sách loại thiết bị (thietbihckd_iso.loaitb) dạng id => tên, lấy từ loai_thietbi_iso.
 *
 * @return array<int|string, string>
 */
function getLoaiThietBiOptions(PDO $db): array
{
    try {
        $rows = $db->query("SELECT id, ten_loai FROM loai_thietbi_iso ORDER BY id")->fetchAll(PDO::FETCH_KEY_PAIR);
    } catch (PDOException $e) {
        $rows = [];
    }
    return $rows ?: LOAI_THIETBI_MACDINH;
}

// Nhãn hiển thị "id - tên"; giá trị không có trong danh sách giữ nguyên
function loaiThietBiLabel($id, array $options): string
{
    $id = trim((string)$id);
    return isset($options[$id]) ? $id . ' - ' . $options[$id] : $id;
}
