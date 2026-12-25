<?php
declare(strict_types=1);

session_start();
header('Content-Type: text/html; charset=UTF-8');
mb_internal_encoding('UTF-8');

require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/config/constants.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/permissions.php';
require_once __DIR__ . '/includes/kh_tam_baoduong_nam_tiep.php';
require_once __DIR__ . '/includes/kh_tam_baoduong_xsctbdvl.php';

requireAuth();
$db = getDBConnection();
$isAdmin = hasAdminAccount();
$userMadv = '';
if (isset($_SESSION['user_id'])) {
    $stmt = $db->prepare('SELECT madv FROM users WHERE stt = ? LIMIT 1');
    $stmt->execute([$_SESSION['user_id']]);
    $userMadv = trim((string)$stmt->fetchColumn());
}
if (!$isAdmin && (!hasPermission('kehoachbaoduong.create') || khTamBdDoi($userMadv) !== 'XSCTBĐVL')) {
    http_response_code(403);
    exit('Bạn không có quyền nạp kế hoạch XSCTBĐVL.');
}

if (!isset($_SESSION['xsctbdvl_import_csrf'])) {
    $_SESSION['xsctbdvl_import_csrf'] = bin2hex(random_bytes(32));
}
$csrf = (string)$_SESSION['xsctbdvl_import_csrf'];
$rows = khTamBdXsctbdvlRows();
$error = '';
$success = (string)($_SESSION['xsctbdvl_import_success'] ?? '');
unset($_SESSION['xsctbdvl_import_success']);
$alreadyImported = false;
try {
    $alreadyImported = khTamBdBanMoiNhat($db, 2027, 'XSCTBĐVL') !== false;
} catch (PDOException $e) {
    if ($e->getCode() !== '42S02' && !str_contains($e->getMessage(), 'no such table')) {
        throw $e;
    }
    error_log('XSCTBĐVL import status unavailable: ' . $e->getMessage());
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedCsrf = $_POST['csrf_token'] ?? null;
    if (!is_string($postedCsrf) || !hash_equals($csrf, $postedCsrf)) {
        http_response_code(400);
        $error = 'Phiên làm việc hết hạn. Tải lại trang rồi thử lại.';
    } elseif ($alreadyImported) {
        http_response_code(409);
        $error = 'Dữ liệu XSCTBĐVL đã được nạp; không thể nạp lặp lại từ trang này.';
    } elseif (($_POST['action'] ?? '') !== 'save') {
        http_response_code(400);
        $error = 'Yêu cầu không hợp lệ.';
    } else {
        try {
            $version = khTamBdLuu(
                $db,
                2027,
                'XSCTBĐVL',
                $rows,
                (string)($_SESSION['username'] ?? ''),
                'XSCTBĐVL_BDDK_2027_3_anh.png'
            );
            $_SESSION['xsctbdvl_import_success'] = 'Đã nạp 29 thiết bị thành phiên bản ' . $version . ' của kế hoạch XSCTBĐVL năm 2027.';
            header('Location: nhap_kh_baoduong_xsctbdvl.php');
            exit;
        } catch (PDOException $e) {
            error_log('XSCTBĐVL image BDDK import failed: ' . $e->getMessage());
            $error = 'Không lưu được. Hãy kiểm tra bảng tạm và chạy migration 20261225_alter_kh_tam_baoduong_months.sql trước khi nạp.';
        } catch (Throwable $e) {
            error_log('XSCTBĐVL image BDDK import failed: ' . $e->getMessage());
            $error = 'Không nạp được dữ liệu: ' . $e->getMessage();
        }
    }
}

$planUrl = 'kehoachbaoduong2027.php?bophan=XSCTBĐVL';
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Nạp BDDK XSCTBĐVL 2027 từ hình</title>
    <style>
        body { margin: 0; padding: 24px; font: 14px Arial, sans-serif; color: #1f2937; background: #f3f4f6; }
        main { max-width: 1400px; margin: auto; background: #fff; padding: 24px; border-radius: 8px; box-shadow: 0 1px 4px #0002; }
        h1 { margin-top: 0; font-size: 22px; }
        .notice { margin: 16px 0; padding: 12px; border-radius: 5px; }
        .success { background: #ecfdf5; color: #065f46; }
        .error { background: #fef2f2; color: #991b1b; }
        .table-wrap { overflow: auto; max-height: 68vh; }
        table { width: 100%; border-collapse: collapse; white-space: nowrap; }
        th, td { padding: 6px 8px; border: 1px solid #d1d5db; text-align: left; }
        th { position: sticky; top: 0; background: #f9fafb; z-index: 1; }
        td.month { min-width: 30px; text-align: center; }
        td.planned { background: #365f91; }
        .buttons { display: flex; gap: 10px; margin-top: 16px; }
        a, button { display: inline-block; border: 0; border-radius: 4px; padding: 9px 13px; color: #fff; background: #4b5563; text-decoration: none; cursor: pointer; }
        button { background: #6d28d9; }
    </style>
</head>
<body>
<main>
    <h1>Nạp kế hoạch BDDK XSCTBĐVL năm 2027 từ hình</h1>
    <p>Kiểm tra 29 dòng được chép từ ba ảnh. Tháng tô xanh được giữ chính xác; tên người quản lý được đưa vào Ghi chú.</p>
    <p>Nạp sẽ tạo phiên bản mới trong bảng tạm; phiên bản mới nhất được dùng trên trang kế hoạch.</p>
    <?php if ($success !== ''): ?><div class="notice success" role="status"><?php echo htmlspecialchars($success, ENT_QUOTES, 'UTF-8'); ?></div><?php endif; ?>
    <?php if ($error !== ''): ?><div class="notice error" role="alert"><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></div><?php endif; ?>
    <?php if ($alreadyImported): ?>
        <div class="notice success" role="status">Đã nạp dữ liệu XSCTBĐVL; nút Nạp đã được gỡ.</div>
    <?php endif; ?>
    <div class="table-wrap">
        <table>
            <thead><tr><th>STT</th><th>Tên thiết bị</th><th>Số</th><?php for ($month = 1; $month <= 12; $month++): ?><th><?php echo $month; ?></th><?php endfor; ?><th>Ghi chú (quản lý)</th></tr></thead>
            <tbody>
            <?php foreach ($rows as $row): ?>
                <tr>
                    <td><?php echo htmlspecialchars($row['stt'], ENT_QUOTES, 'UTF-8'); ?></td>
                    <td><?php echo htmlspecialchars($row['ten'], ENT_QUOTES, 'UTF-8'); ?></td>
                    <td><?php echo htmlspecialchars($row['so_may'], ENT_QUOTES, 'UTF-8'); ?></td>
                    <?php for ($month = 1; $month <= 12; $month++): ?>
                        <td class="month<?php echo $row['thang_' . $month] ? ' planned' : ''; ?>"></td>
                    <?php endfor; ?>
                    <td><?php echo htmlspecialchars($row['ghi_chu'], ENT_QUOTES, 'UTF-8'); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <div class="buttons">
        <?php if (!$alreadyImported): ?>
        <form method="post" onsubmit="return confirm('Nạp 29 dòng và tạo phiên bản kế hoạch XSCTBĐVL 2027 mới?');">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8'); ?>">
            <input type="hidden" name="action" value="save">
            <button type="submit">Nạp 29 dòng vào bảng tạm</button>
        </form>
        <?php endif; ?>
        <a href="<?php echo htmlspecialchars($planUrl, ENT_QUOTES, 'UTF-8'); ?>">Quay lại kế hoạch 2027</a>
    </div>
</main>
</body>
</html>
