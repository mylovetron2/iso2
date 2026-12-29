<?php
declare(strict_types=1);

// Xem trước: php cap_nhat_loai_may_dvlth.php "C:\duong-dan\ke-hoach.xlsx"
// Sau khi sao lưu và kiểm tra, chạy lại với --apply MA_XAC_NHAN.
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Chỉ chạy được từ dòng lệnh.');
}

require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/bddk_dvlth_loaimay.php';

$args = array_slice($argv, 1);
if (count($args) !== 1 && (count($args) !== 3 || $args[1] !== '--apply' || !preg_match('/\A[a-f0-9]{64}\z/D', $args[2]))) {
    fwrite(STDERR, "Cách dùng: php cap_nhat_loai_may_dvlth.php \"duong-dan.xlsx\" [--apply MA_XAC_NHAN]\n");
    exit(2);
}
try {
    $path = $args[0];
    $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    if (!is_file($path) || !in_array($extension, ['xls', 'xlsx'], true)) {
        throw new RuntimeException('Không tìm thấy file Excel .xls hoặc .xlsx.');
    }
    $doc = khTamBdTaiExcel($path, $extension);
    $db = getDBConnection();
    $result = isset($args[2]) ? bddkDvlthLoaiMayApply($db, $doc, $args[2]) : bddkDvlthLoaiMayPreview($db, $doc);
    echo isset($args[2]) ? "ĐÃ CẬP NHẬT\n" : "XEM TRƯỚC: chưa ghi dữ liệu\n";
    echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), "\n";
    if (!isset($args[2])) {
        echo "Sau khi sao lưu và kiểm tra kết quả, chạy lại với --apply ", $result['token'], "\n";
    }
} catch (Throwable $e) {
    error_log('Cập nhật loại máy ĐVLTH: ' . $e->getMessage());
    fwrite(STDERR, 'Lỗi: ' . $e->getMessage() . "\n");
    exit(1);
}
