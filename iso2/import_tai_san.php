<?php
declare(strict_types=1);

/**
 * Import tài sản / công cụ dụng cụ từ file Excel vào tai_san_iso (đã gộp thông tin cấp phát).
 *
 * File Excel: sheet đầu tiên, dòng 1 là tiêu đề, từ dòng 2. Hai mẫu:
 *   TSCĐ (--mau=tscd): A = STT, B = Mã tài sản, C = Tên tài sản, D = Ngày mua; số lượng 1, là TSCĐ = CÓ.
 *   CCDC (--mau=ccdc): A = STT, B = Mã vật tư, C = Tên vật tư, D = ĐVT, E = Số lượng, F = Giá trị;
 *                      không có ngày mua nên dùng một ngày chung (mặc định 01/01/1970); là TSCĐ = KHÔNG.
 *   Cột "Giá trị còn lại" / "Giá trị" không được import.
 *
 * Giá trị dùng chung cho mọi dòng: mã đơn vị quản lý (mặc định SCTB), người quản lý (text, 13461),
 * loại tài sản (chọn trong combobox), mã vị trí (X_CK), phòng ban sử dụng (combobox, mặc định SCTB),
 * đồng bộ Amis = KHÔNG, đối tượng sử dụng = Phòng ban, ngày cấp phát = ngày mua,
 * số biên bản PX.0001 tăng dần theo thứ tự dòng.
 *
 * Quy tắc: mã tài sản đã có trong hệ thống thì bỏ qua; có dòng lỗi thì không ghi dòng nào.
 *
 * Chạy trên hosting: đăng nhập admin rồi mở /iso2/import_tai_san.php
 *   - "Chạy thử": kiểm tra, không ghi DB.  - "Ghi vào DB": import trong một transaction.
 * Chạy dòng lệnh:
 *   php import_tai_san.php <file.xlsx> --loai=<id loại> [--mau=tscd|ccdc] [--ngay-mua=1970-01-01] [--don-vi=SCTB]
 *       [--nguoi=13461] [--vi-tri=X_CK] [--phong-ban=SCTB] [--bat-dau=1] [--ghi-chu="..."] [--apply]
 *
 * Xóa file này khỏi hosting sau khi import xong.
 */

$isCli = PHP_SAPI === 'cli';

if (!$isCli && session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/tai_san_import.php';

if (!$isCli) {
    require_once __DIR__ . '/config/constants.php';
    require_once __DIR__ . '/includes/auth.php';
    require_once __DIR__ . '/includes/permissions.php';
    requireAuth();
    if (!hasRole(ROLE_ADMIN)) {
        http_response_code(403);
        exit('Chỉ admin mới được chạy import này.');
    }
    header('Content-Type: text/html; charset=UTF-8');
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
}

mb_internal_encoding('UTF-8');
$db = getDBConnection();

function printResult(array $result, bool $apply, bool $isCli): void
{
    $lines = [];
    foreach ($result['fatal'] as $message) {
        $lines[] = 'LỖI: ' . $message;
    }
    if (!$result['fatal']) {
        $lines[] = ($apply ? 'Đã ghi: ' : 'Chạy thử - sẽ ghi: ') . $result['inserted'] . ' tài sản'
            . ($result['last_bien_ban'] ? ' (số biên bản cuối ' . $result['last_bien_ban'] . ')' : '');
        $lines[] = 'Bỏ qua: ' . count($result['skipped']) . ' | Lỗi: ' . count($result['errors']);
        if ($apply && $result['errors']) {
            $lines[] = 'Có dòng lỗi nên KHÔNG ghi dòng nào. Sửa file rồi chạy lại.';
        }
        foreach (array_merge($result['errors'], $result['skipped']) as $message) {
            $lines[] = '- ' . $message;
        }
    }
    if ($isCli) {
        echo implode(PHP_EOL, $lines), PHP_EOL;
        return;
    }
    echo '<pre style="white-space:pre-wrap">' . htmlspecialchars(implode("\n", $lines)) . '</pre>';
}

/** Đọc file theo mẫu (tscd|ccdc) và gắn la_tscd tương ứng vào các giá trị dùng chung. @return array{0:array,1:array} [dòng, options] */
function importRowsAndOptions(string $file, string $mau, string $ngayMua, array $shared): array
{
    $ccdc = $mau === 'ccdc';
    $date = DateTime::createFromFormat('!Y-m-d', $ngayMua);
    $defaultDate = $date && $date->format('Y-m-d') === $ngayMua ? $ngayMua : null;

    return [taiSanImportRows($file, $ccdc ? 'ccdc' : 'tscd', $defaultDate), $shared + ['la_tscd' => $ccdc ? 0 : 1]];
}

if ($isCli) {
    $args = $argv;
    array_shift($args);
    $file = null;
    $opts = ['loai' => '', 'mau' => 'tscd', 'ngay-mua' => '1970-01-01', 'don-vi' => 'SCTB', 'nguoi' => '13461', 'vi-tri' => 'X_CK',
        'phong-ban' => 'SCTB', 'bat-dau' => '1', 'ghi-chu' => ''];
    $apply = false;
    foreach ($args as $arg) {
        if ($arg === '--apply') {
            $apply = true;
        } elseif (preg_match('/^--([a-z-]+)=(.*)$/', $arg, $m) && array_key_exists($m[1], $opts)) {
            $opts[$m[1]] = $m[2];
        } elseif ($file === null && !str_starts_with($arg, '--')) {
            $file = $arg;
        }
    }
    if ($file === null || !is_file($file) || $opts['loai'] === '' || !in_array($opts['mau'], ['tscd', 'ccdc'], true)) {
        fwrite(STDERR, "Cách dùng: php import_tai_san.php <file.xlsx> --loai=<id loại tài sản> [--mau=tscd|ccdc] [--ngay-mua=1970-01-01] [--don-vi=SCTB] [--nguoi=13461] [--vi-tri=X_CK] [--phong-ban=SCTB] [--bat-dau=1] [--ghi-chu=\"...\"] [--apply]\n");
        exit(1);
    }
    [$rows, $options] = importRowsAndOptions($file, $opts['mau'], $opts['ngay-mua'], [
        'loai_id' => (int)$opts['loai'], 'don_vi' => $opts['don-vi'], 'nguoi' => $opts['nguoi'], 'vi_tri' => $opts['vi-tri'],
        'phong_ban' => $opts['phong-ban'], 'bien_ban_dau' => (int)$opts['bat-dau'], 'ghi_chu' => $opts['ghi-chu'],
    ]);
    printResult(taiSanImportRun($db, $rows, $options, $apply), $apply, true);
    exit(0);
}

$h = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES);
$post = static fn(string $key, string $default = ''): string => trim((string)($_POST[$key] ?? $default));

$loaiList = $db->query('SELECT id, ma_loai_ts, ten_loai_ts FROM loai_tai_san_iso ORDER BY ma_loai_ts')->fetchAll(PDO::FETCH_ASSOC);
$donViList = $db->query("SELECT DISTINCT TRIM(madv) AS madv, tendv FROM donvi_iso WHERE TRIM(madv) <> '' ORDER BY madv")->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>Import tài sản từ Excel</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 24px; max-width: 760px; }
        label { display: block; margin-top: 12px; font-weight: bold; }
        input, select { width: 100%; padding: 6px; margin-top: 4px; box-sizing: border-box; }
        button { margin: 16px 8px 0 0; padding: 8px 18px; }
    </style>
</head>
<body>
<h1>Import tài sản từ Excel</h1>
<p>Sheet đầu tiên, dòng 1 là tiêu đề. Mẫu TSCĐ: B = Mã tài sản, C = Tên, D = Ngày mua.
   Mẫu CCDC: B = Mã vật tư, C = Tên vật tư, D = ĐVT, E = Số lượng (cột Giá trị không import).</p>

<?php
// File đã upload được giữ trong thư mục tạm của server để chạy thử xong bấm "Ghi vào DB" không phải chọn lại file
$keptFile = $_SESSION['import_tai_san_file'] ?? null;
if ($keptFile && !is_file($keptFile['path'])) {
    $keptFile = null;
    unset($_SESSION['import_tai_san_file']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals((string)$_SESSION['csrf_token'], (string)($_POST['csrf_token'] ?? ''))) {
        exit('Phiên làm việc không hợp lệ.');
    }
    $apply = ($_POST['mode'] ?? '') === 'apply';
    $upload = $_FILES['file'] ?? null;
    if ($upload && $upload['error'] === UPLOAD_ERR_OK) {
        if ($keptFile) {
            @unlink($keptFile['path']);
        }
        $keptPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'import_tai_san_' . bin2hex(random_bytes(8)) . '.xlsx';
        if (move_uploaded_file($upload['tmp_name'], $keptPath)) {
            $keptFile = ['path' => $keptPath, 'name' => (string)$upload['name']];
            $_SESSION['import_tai_san_file'] = $keptFile;
        }
    }

    if (!$keptFile) {
        echo '<p style="color:red">Chưa chọn file Excel hoặc upload lỗi.</p>';
    } else {
        try {
            $mau = $post('mau') === 'ccdc' ? 'ccdc' : 'tscd';
            [$rows, $options] = importRowsAndOptions($keptFile['path'], $mau, $post('ngay_mua', '1970-01-01'), [
                'loai_id' => (int)$post('loai'), 'don_vi' => $post('don_vi'), 'nguoi' => $post('nguoi'), 'vi_tri' => $post('vi_tri'),
                'phong_ban' => $post('phong_ban'), 'bien_ban_dau' => (int)$post('bien_ban_dau', '1'), 'ghi_chu' => $post('ghi_chu'),
            ]);
            echo '<h2>' . ($apply ? 'Kết quả ghi DB' : 'Kết quả chạy thử') . ' - mẫu ' . ($mau === 'ccdc' ? 'CCDC' : 'TSCĐ')
                . ' (' . count($rows) . ' dòng dữ liệu)</h2>';
            $result = taiSanImportRun($db, $rows, $options, $apply);
            printResult($result, $apply, false);

            // Ghi thành công thì bỏ file để tránh chạy lặp
            if ($apply && !$result['fatal'] && !$result['errors']) {
                @unlink($keptFile['path']);
                unset($_SESSION['import_tai_san_file']);
                $keptFile = null;
            }
        } catch (Throwable $e) {
            error_log('import_tai_san: ' . $e->getMessage());
            echo '<p style="color:red">Không import được: ' . $h($e->getMessage()) . '</p>';
        }
    }
}
?>
<form method="POST" enctype="multipart/form-data">
    <input type="hidden" name="csrf_token" value="<?php echo $h((string)$_SESSION['csrf_token']); ?>">

    <label>File Excel (.xlsx)</label>
    <?php if ($keptFile): ?>
        <p>Đang dùng file: <b><?php echo $h($keptFile['name']); ?></b> (không cần chọn lại; chọn file khác nếu muốn thay)</p>
    <?php endif; ?>
    <input type="file" name="file" accept=".xlsx,.xls" <?php echo $keptFile ? '' : 'required'; ?>>

    <label>Mẫu file</label>
    <select name="mau">
        <option value="tscd" <?php echo $post('mau') !== 'ccdc' ? 'selected' : ''; ?>>TSCĐ (Mã tài sản, Tên, Ngày mua) - là TSCĐ = CÓ</option>
        <option value="ccdc" <?php echo $post('mau') === 'ccdc' ? 'selected' : ''; ?>>CCDC (Mã vật tư, Tên, ĐVT, Số lượng) - là TSCĐ = KHÔNG</option>
    </select>

    <label>Ngày mua (chỉ dùng cho mẫu CCDC vì file không có cột ngày mua)</label>
    <input type="date" name="ngay_mua" value="<?php echo $h($post('ngay_mua', '1970-01-01')); ?>" required>

    <label>Loại tài sản</label>
    <select name="loai" required>
        <option value="">-- Chọn loại tài sản --</option>
        <?php foreach ($loaiList as $loai): ?>
            <option value="<?php echo (int)$loai['id']; ?>" <?php echo $post('loai') === (string)$loai['id'] ? 'selected' : ''; ?>>
                <?php echo $h($loai['ma_loai_ts'] . ' - ' . $loai['ten_loai_ts']); ?>
            </option>
        <?php endforeach; ?>
    </select>

    <label>Mã đơn vị quản lý</label>
    <input type="text" name="don_vi" value="<?php echo $h($post('don_vi', 'SCTB')); ?>" required>

    <label>Mã người quản lý (nhập text)</label>
    <input type="text" name="nguoi" value="<?php echo $h($post('nguoi', '13461')); ?>" required>

    <label>Mã vị trí tài sản</label>
    <input type="text" name="vi_tri" value="<?php echo $h($post('vi_tri', 'X_CK')); ?>" required>

    <label>Phòng ban sử dụng</label>
    <select name="phong_ban" required>
        <?php foreach ($donViList as $donVi): ?>
            <option value="<?php echo $h($donVi['madv']); ?>" <?php echo $post('phong_ban', 'SCTB') === $donVi['madv'] ? 'selected' : ''; ?>>
                <?php echo $h($donVi['madv'] . ' - ' . $donVi['tendv']); ?>
            </option>
        <?php endforeach; ?>
    </select>

    <label>Số biên bản bắt đầu từ (PX.xxxx)</label>
    <input type="number" name="bien_ban_dau" min="1" value="<?php echo $h($post('bien_ban_dau', '1')); ?>" required>

    <label>Ghi chú (không bắt buộc, dùng chung cho mọi dòng)</label>
    <input type="text" name="ghi_chu" maxlength="500" value="<?php echo $h($post('ghi_chu')); ?>">

    <button type="submit" name="mode" value="dry">Chạy thử</button>
    <button type="submit" name="mode" value="apply" onclick="return confirm('Ghi dữ liệu vào DB?');">Ghi vào DB</button>
</form>
</body>
</html>
