<?php
declare(strict_types=1);

/**
 * Import Excel kế hoạch hiệu chuẩn/kiểm định Đội ĐVLTH vào bảng tạm, xem trước, lưu và in.
 * Cần chạy migrations/20261224_create_kh_tam.sql rồi 20261224_alter_kh_tam_hieuchuan_dvlth.sql.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/constants.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/permissions.php';
require_once __DIR__ . '/includes/kehoach_nam.php';
require_once __DIR__ . '/includes/kh_tam_hckd.php';
require_once __DIR__ . '/includes/kh_tam_dvlth_excel.php';
require_once __DIR__ . '/includes/kh_tam_in.php';
requireAuth();
if (!hasRole(ROLE_ADMIN)) {
    http_response_code(403);
    exit('Chỉ admin được nhập dữ liệu.');
}
header('Content-Type: text/html; charset=UTF-8');

const KH_DVLTH_MAX_UPLOAD = 10485760;
$donVi = 'ĐVLTH';
$csrf = $_SESSION['kh_dvlth_csrf'] ??= bin2hex(random_bytes(32));
$nam = (int)($_POST['nam'] ?? $_GET['nam'] ?? 2027);
$rows = $canhBao = [];
$msg = $err = '';
$info = false;
$xem = null;
try {
    if ($nam < 2020 || $nam > 2100) {
        throw new RuntimeException('Năm không hợp lệ.');
    }
    $action = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if ($_POST === [] && $_FILES === []) {
            throw new RuntimeException('File quá lớn so với giới hạn upload của máy chủ.');
        }
        if (!hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) {
            throw new RuntimeException('Phiên không hợp lệ, hãy tải lại trang.');
        }
        $action = (string)($_POST['action'] ?? '');
    }

    if ($action === 'preview') {
        unset($_SESSION['kh_dvlth_xem']);
        $file = $_FILES['excel'] ?? null;
        if (!is_array($file) || ($file['error'] ?? null) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
            throw new RuntimeException('Chưa chọn file hoặc upload thất bại.');
        }
        $ext = strtolower(pathinfo((string)$file['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, ['xlsx', 'xls'], true) || $file['size'] > KH_DVLTH_MAX_UPLOAD) {
            throw new RuntimeException('Chỉ nhận file .xlsx hoặc .xls, tối đa 10 MB.');
        }
        $doc = khTamTaiExcelDvlth($file['tmp_name'], $ext);
        if ($doc['nam'] !== null && $doc['nam'] !== $nam) {
            throw new RuntimeException("File là kế hoạch năm {$doc['nam']}, đang chọn năm $nam.");
        }
        $xem = $doc + ['nam_chon' => $nam, 'ten_file' => basename((string)$file['name']), 'token' => bin2hex(random_bytes(16))];
        $_SESSION['kh_dvlth_xem'] = $xem;
        $rows = $xem['rows'];
        $canhBao = $xem['canh_bao'];
    } else {
        $db = getDBConnection();
        if ($action === 'save') {
            $cho = $_SESSION['kh_dvlth_xem'] ?? null;
            if (!$cho || $cho['nam_chon'] !== $nam || !hash_equals($cho['token'], (string)($_POST['token'] ?? ''))) {
                // Không ném lỗi để vẫn hiển thị bản đã lưu bên dưới.
                $err = 'Bản xem trước đã hết hạn, hãy tải file lên lại.';
            } else {
                $v = khTamLuu($db, $nam, $donVi, $cho['rows'], (string)($_SESSION['username'] ?? ''), $cho['ten_file']);
                unset($_SESSION['kh_dvlth_xem']);
                $msg = 'Đã lưu ' . count($cho['rows']) . " dòng, phiên bản $v.";
            }
        } elseif ($action === 'sign') {
            $msg = khTamTrinhKy($db, $nam, $donVi) ? 'Đã đánh dấu trình ký.' : 'Không có bản nháp để đánh dấu.';
        } elseif ($action === 'cancel') {
            unset($_SESSION['kh_dvlth_xem']);
        }
        $info = khTamBanMoiNhat($db, $nam, $donVi);
        if ($info) {
            $rows = khTamDocBanLuu($db, (int)$info['id']);
        }
    }
} catch (PDOException $e) {
    error_log('Nhập KH HCKĐ ĐVLTH: ' . $e->getMessage());
    $err = 'Lỗi CSDL, dữ liệu chưa được lưu. Kiểm tra đã chạy đủ 2 file migration kh_tam chưa và xem PHP error log.';
} catch (RuntimeException | \PhpOffice\PhpSpreadsheet\Exception $e) {
    $err = $e->getMessage();
}

$dem = array_count_values(array_map(static fn(array $r): string => str_replace("\n", ' ', $r['ten'] . ' / ' . $r['so_may']),
    array_filter($rows, static fn(array $r): bool => $r['so_may'] !== '')));
$trung = array_keys(array_filter($dem, static fn(int $n): bool => $n > 1));
$h = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$br = static fn(string $v): string => nl2br($h($v), false);
?>
<!DOCTYPE html>
<html lang="vi">
<head>
<meta charset="UTF-8">
<title>Kế hoạch HC/KĐ Đội <?= $h($donVi) ?> <?= $h($nam) ?></title>
<style>
<?= khTamInCss() ?>

  .main td.on { background: #ff0; }
  .main td.g2 { font-weight: bold; text-align: left; }
  .main td.g { text-align: left; }
</style>
</head>
<body>
<div class="no-print">
  <p><a href="kehoach_thietbi_2026.php">&larr; Kế hoạch hiệu chuẩn/kiểm định</a> | <a href="nhap_kh_hckd_ktkt.php">Đội KTKT</a> | <a href="nhap_kh_baoduong_dvlth.php">Nhập bảo dưỡng ĐVLTH</a></p>
  <form method="get">Năm: <input type="number" name="nam" value="<?= $h($nam) ?>"> <button>Mở</button></form>
  <?php if ($err !== ''): ?><p class="err" role="alert"><?= $h($err) ?></p><?php endif; ?>
  <?php if ($msg !== ''): ?><p class="ok" role="status"><?= $h($msg) ?></p><?php endif; ?>
  <form method="post" enctype="multipart/form-data">
    <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
    <input type="hidden" name="nam" value="<?= $h($nam) ?>">
    File Excel Đội ĐVLTH: <input type="file" name="excel" accept=".xlsx,.xls" required>
    <button name="action" value="preview">Tải lên và xem trước</button>
  </form>
  <form method="post">
    <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
    <input type="hidden" name="nam" value="<?= $h($nam) ?>">
    <p>
    <?php if ($xem): ?>
      <input type="hidden" name="token" value="<?= $h($xem['token']) ?>">
      <button name="action" value="save" onclick="return confirm('Lưu và thay bản nháp năm <?= $h($nam) ?> của ĐVLTH?')">Lưu vào CSDL</button>
      <button name="action" value="cancel">Hủy</button>
    <?php elseif ($info): ?>
      <?php if ($info['trang_thai'] === 'nhap'): ?>
        <button name="action" value="sign" onclick="return confirm('Đánh dấu bản ĐÃ LƯU là đã trình ký?')">Đánh dấu đã trình ký</button>
      <?php endif; ?>
      <button type="button" onclick="window.print()">In</button>
    <?php endif; ?>
    </p>
  </form>
  <p>
    <?= count($rows) ?> dòng.
    <?php if ($xem): ?>Xem trước file "<?= $h($xem['ten_file']) ?>", sheet "<?= $h($xem['sheet']) ?>" — chưa lưu.<?php endif; ?>
    <?php if ($info): ?>Phiên bản <?= (int)$info['phien_ban'] ?> — <?= $info['trang_thai'] === 'nhap' ? 'bản nháp' : 'đã trình ký' ?>.<?php endif; ?>
  </p>
  <?php if ($canhBao || $trung): ?>
    <details open><summary>Cần kiểm tra</summary><ul>
      <?php foreach ($canhBao as $c): ?><li><?= $h($c) ?></li><?php endforeach; ?>
      <?php if ($trung): ?><li>Tên + S/N xuất hiện nhiều lần: <?= $h(implode('; ', $trung)) ?></li><?php endif; ?>
    </ul></details>
  <?php endif; ?>
  <hr>
</div>

<?php if ($rows): ?>
<?php khTamInDau($nam, kehoachPrintBoPhanLabel($donVi)); ?>
<?php if ($xem): ?><p style="text-align:center;font-weight:bold">BẢN CHƯA LƯU</p><?php endif; ?>
<table class="main">
  <thead>
    <tr>
      <th rowspan="2">STT</th><th rowspan="2" style="width:22%">Tên thiết bị</th><th rowspan="2">Đổi tên mới OH</th>
      <th rowspan="2" style="width:14%">Số S/N</th><th colspan="12">Tháng / Năm <?= $h($nam) ?></th><th rowspan="2" style="width:12%">Ghi chú</th>
    </tr>
    <tr><?php for ($m = 1; $m <= 12; $m++): ?><th><?= $m ?></th><?php endfor; ?></tr>
  </thead>
  <tbody>
  <?php $truoc = []; foreach ($rows as $r): ?>
    <?php $nhom = $r['nhom'] === '' ? [] : explode("\n", $r['nhom']); ?>
    <?php foreach ($nhom as $cap => $ten): if (($truoc[$cap] ?? null) === $ten && array_slice($truoc, 0, $cap) === array_slice($nhom, 0, $cap)) { continue; } ?>
      <tr><td colspan="17" class="<?= preg_match('/\A[IVX]+\s*\./', $ten) ? 'g' : 'g2' ?>"><?= $h($ten) ?></td></tr>
    <?php endforeach; $truoc = $nhom; ?>
    <tr>
      <td><?= $h($r['stt']) ?></td><td><?= $br($r['ten']) ?></td><td><?= $br($r['ten_moi']) ?></td><td><?= $br($r['so_may']) ?></td>
      <?php if ($r['ghi_chu_thang'] !== '' && !$r['months']): ?>
        <td colspan="12"><?= $br($r['ghi_chu_thang']) ?></td>
      <?php else: ?>
        <?php for ($m = 1; $m <= 12; $m++): ?>
          <td class="m<?= in_array($m, $r['months'], true) ? ' on' : '' ?>"></td>
        <?php endfor; ?>
      <?php endif; ?>
      <td><?= $br(trim($r['ghi_chu'] . ($r['ghi_chu_thang'] !== '' && $r['months'] ? "\n" . $r['ghi_chu_thang'] : ''))) ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php khTamInKy('Lãnh đạo bộ phận', '#ff0', 'Xưởng SCTB ĐVL'); ?>
<?php endif; ?>
</body>
</html>
