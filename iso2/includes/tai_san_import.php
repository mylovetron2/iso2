<?php
declare(strict_types=1);

/**
 * Import tài sản / công cụ dụng cụ từ Excel (xem import_tai_san.php; định dạng cột ở taiSanImportRows).
 * Các giá trị còn lại do người chạy chọn và dùng chung cho mọi dòng.
 */

use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

const TAI_SAN_IMPORT_MAX_CODE_BYTES = 50;
const TAI_SAN_IMPORT_MAX_NAME_BYTES = 765;
const TAI_SAN_IMPORT_MAX_MANAGER_CHARS = 150;
const TAI_SAN_IMPORT_MAX_UNIT_CHARS = 30;
const TAI_SAN_IMPORT_MAX_NOTE_CHARS = 500;

/** Ngày từ ô Excel (số serial hoặc chữ d/m/Y, Y-m-d) -> Y-m-d, null nếu không đọc được. */
function taiSanImportDate(mixed $value): ?string
{
    if ($value instanceof RichText) {
        $value = $value->getPlainText();
    }
    if (is_int($value) || is_float($value) || (is_string($value) && is_numeric($value))) {
        $serial = (float)$value;
        return $serial > 0 ? ExcelDate::excelToDateTimeObject($serial)->format('Y-m-d') : null;
    }
    $text = trim((string)$value);
    foreach (['d/m/Y', 'd-m-Y', 'Y-m-d'] as $format) {
        $date = DateTime::createFromFormat('!' . $format, $text);
        if ($date && $date->format($format) === $text) {
            return $date->format('Y-m-d');
        }
    }
    return null;
}

/** Số lượng thực dương từ ô Excel (vd. "5.00" -> 5.0, "2,5" không hỗ trợ), làm tròn 2 số lẻ; null nếu không hợp lệ. */
function taiSanImportQuantity(mixed $value): ?float
{
    if ($value instanceof RichText) {
        $value = $value->getPlainText();
    }
    $text = trim(str_replace(',', '', (string)$value));
    if (!is_numeric($text)) {
        return null;
    }
    $number = round((float)$text, 2);
    return $number > 0 && $number < 1e15 ? $number : null;
}

/**
 * Đọc sheet đầu tiên, bỏ dòng trống. Dòng 1 là tiêu đề.
 *   Mẫu 'tscd': A = STT, B = Mã tài sản, C = Tên tài sản, D = Ngày mua; số lượng 1.
 *   Mẫu 'ccdc': A = STT, B = Mã vật tư, C = Tên vật tư, D = ĐVT, E = Số lượng, F = Giá trị (bỏ qua);
 *               không có ngày mua nên dùng $defaultDate (Y-m-d) cho mọi dòng.
 *
 * @return array<int, array{row:int, ma:string, ten:string, ngay:?string, dvt:?string, so_luong:?float}>
 */
function taiSanImportRows(string $path, string $format = 'tscd', ?string $defaultDate = null): array
{
    $reader = IOFactory::createReaderForFile($path);
    $reader->setReadDataOnly(true);
    $sheet = $reader->load($path)->getSheet(0);

    $text = static function (mixed $value): string {
        return trim($value instanceof RichText ? $value->getPlainText() : (string)$value);
    };

    $rows = [];
    for ($row = 2, $last = $sheet->getHighestDataRow(); $row <= $last; $row++) {
        $ma = $text($sheet->getCell('B' . $row)->getValue());
        $ten = $text($sheet->getCell('C' . $row)->getValue());

        if ($format === 'ccdc') {
            if ($ma === '' && $ten === '') {
                continue;
            }
            $dvt = $text($sheet->getCell('D' . $row)->getValue());
            $rows[] = [
                'row' => $row, 'ma' => $ma, 'ten' => $ten, 'ngay' => $defaultDate, 'dvt' => $dvt === '' ? null : $dvt,
                'so_luong' => taiSanImportQuantity($sheet->getCell('E' . $row)->getValue()),
            ];
            continue;
        }

        $rawDate = $sheet->getCell('D' . $row)->getValue();
        if ($ma === '' && $ten === '' && ($rawDate === null || $rawDate === '')) {
            continue;
        }
        $rows[] = ['row' => $row, 'ma' => $ma, 'ten' => $ten, 'ngay' => taiSanImportDate($rawDate), 'dvt' => null, 'so_luong' => 1.0];
    }
    return $rows;
}

/**
 * Kiểm tra và (nếu $apply) ghi các dòng vào tai_san_iso trong một transaction.
 *
 * $options: loai_id, don_vi (madv), nguoi (text), vi_tri (ma_vi_tri), phong_ban (madv), bien_ban_dau (số bắt đầu),
 *           la_tscd (1/0, mặc định 1), ghi_chu (tùy chọn, dùng chung cho mọi dòng).
 *
 * @return array{fatal:string[], inserted:int, skipped:string[], errors:string[], last_bien_ban:?string}
 */
function taiSanImportRun(PDO $db, array $rows, array $options, bool $apply): array
{
    $result = ['fatal' => [], 'inserted' => 0, 'skipped' => [], 'errors' => [], 'last_bien_ban' => null];

    $find = static function (string $sql, string|int $value) use ($db) {
        $stmt = $db->prepare($sql);
        $stmt->execute([$value]);
        $id = $stmt->fetchColumn();
        return $id === false ? null : (int)$id;
    };

    $donViId = $find('SELECT stt FROM donvi_iso WHERE TRIM(madv) = ? LIMIT 1', $options['don_vi']);
    $phongBanId = $find('SELECT stt FROM donvi_iso WHERE TRIM(madv) = ? LIMIT 1', $options['phong_ban']);
    $viTriId = $find('SELECT id FROM vi_tri_tai_san_iso WHERE ma_vi_tri = ? LIMIT 1', $options['vi_tri']);
    $loaiId = $find('SELECT id FROM loai_tai_san_iso WHERE id = ? LIMIT 1', (int)$options['loai_id']);
    $loaiStmt = $db->prepare('SELECT cach_quan_ly FROM loai_tai_san_iso WHERE id = ?');
    $loaiStmt->execute([(int)$options['loai_id']]);
    $loaiTheoMa = $loaiStmt->fetchColumn() === 'THEO_MA';
    $laTscd = (int)($options['la_tscd'] ?? 1) === 1 ? 1 : 0;

    foreach ([
        [$donViId, 'Không tìm thấy mã đơn vị quản lý "' . $options['don_vi'] . '"'],
        [$phongBanId, 'Không tìm thấy mã phòng ban "' . $options['phong_ban'] . '"'],
        [$viTriId, 'Không tìm thấy mã vị trí tài sản "' . $options['vi_tri'] . '" (tạo ở trang Vị trí tài sản trước)'],
        [$loaiId, 'Chưa chọn loại tài sản hợp lệ'],
    ] as [$id, $message]) {
        if ($id === null) {
            $result['fatal'][] = $message;
        }
    }
    $nguoi = trim((string)$options['nguoi']);
    if ($nguoi === '' || mb_strlen($nguoi, 'UTF-8') > TAI_SAN_IMPORT_MAX_MANAGER_CHARS) {
        $result['fatal'][] = 'Người quản lý không được để trống và tối đa ' . TAI_SAN_IMPORT_MAX_MANAGER_CHARS . ' ký tự';
    }
    $ghiChu = trim((string)($options['ghi_chu'] ?? ''));
    if (mb_strlen($ghiChu, 'UTF-8') > TAI_SAN_IMPORT_MAX_NOTE_CHARS) {
        $result['fatal'][] = 'Ghi chú tối đa ' . TAI_SAN_IMPORT_MAX_NOTE_CHARS . ' ký tự';
    }
    $ghiChu = $ghiChu === '' ? null : $ghiChu;
    if ($result['fatal']) {
        return $result;
    }

    $exists = $db->prepare('SELECT COUNT(*) FROM tai_san_iso WHERE ma_tai_san = ?');
    $insert = $db->prepare(
        "INSERT INTO tai_san_iso (ma_tai_san, ten_tai_san, don_vi_quan_ly_id, nguoi_quan_ly, loai_ts_id, vi_tri_id,
            ngay_mua, so_luong, don_vi_tinh, la_tscd, dong_bo_amis, trang_thai, doi_tuong_su_dung, phong_ban_id, ngay_cap_phat, so_bien_ban, ghi_chu)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, 'DANG_SU_DUNG', 'PHONG_BAN', ?, ?, ?, ?)"
    );

    $seen = [];
    $number = max(1, (int)$options['bien_ban_dau']);

    if ($apply) {
        $db->beginTransaction();
    }
    try {
        foreach ($rows as $item) {
            $label = 'Dòng ' . $item['row'];
            if ($item['ma'] === '' || $item['ten'] === '') {
                $result['errors'][] = "$label: thiếu mã hoặc tên tài sản";
            } elseif ($item['ngay'] === null) {
                $result['errors'][] = "$label ({$item['ma']}): ngày mua không hợp lệ";
            } elseif ($item['so_luong'] === null) {
                $result['errors'][] = "$label ({$item['ma']}): số lượng không hợp lệ";
            } elseif ($loaiTheoMa && abs($item['so_luong'] - 1.0) > 0.00001) {
                $result['errors'][] = "$label ({$item['ma']}): loại tài sản quản lý theo mã nên số lượng phải là 1";
            } elseif (strlen($item['ma']) > TAI_SAN_IMPORT_MAX_CODE_BYTES || strlen($item['ten']) > TAI_SAN_IMPORT_MAX_NAME_BYTES
                || mb_strlen((string)$item['dvt'], 'UTF-8') > TAI_SAN_IMPORT_MAX_UNIT_CHARS) {
                $result['errors'][] = "$label ({$item['ma']}): mã, tên hoặc đơn vị tính quá dài";
            } elseif (isset($seen[$item['ma']])) {
                $result['skipped'][] = "$label ({$item['ma']}): trùng mã trong file";
            } else {
                $seen[$item['ma']] = true;
                $exists->execute([$item['ma']]);
                if ((int)$exists->fetchColumn() > 0) {
                    $result['skipped'][] = "$label ({$item['ma']}): đã có trong hệ thống";
                    continue;
                }
                $billNumber = 'PX.' . str_pad((string)$number, 4, '0', STR_PAD_LEFT);
                if ($apply) {
                    $insert->execute([
                        $item['ma'], $item['ten'], $donViId, $nguoi, $loaiId, $viTriId,
                        $item['ngay'], $item['so_luong'], $item['dvt'], $laTscd, $phongBanId, $item['ngay'], $billNumber, $ghiChu,
                    ]);
                }
                $result['inserted']++;
                $result['last_bien_ban'] = $billNumber;
                $number++;
            }
        }
        // Có dòng lỗi thì không ghi gì, để sửa file rồi chạy lại cả file
        if ($apply) {
            if ($result['errors']) {
                $db->rollBack();
                $result['inserted'] = 0;
                $result['last_bien_ban'] = null;
            } else {
                $db->commit();
            }
        }
    } catch (Throwable $e) {
        if ($apply && $db->inTransaction()) {
            $db->rollBack();
        }
        throw $e;
    }
    return $result;
}
