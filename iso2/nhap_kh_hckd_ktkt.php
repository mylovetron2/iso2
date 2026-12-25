<?php
declare(strict_types=1);

/**
 * Nhập, xem và in kế hoạch hiệu chuẩn/kiểm định Đội KTKT từ bảng tạm.
 * Cần chạy migrations/20261224_create_kh_tam.sql trước khi lưu.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/constants.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/permissions.php';
require_once __DIR__ . '/includes/kehoach_nam.php';
require_once __DIR__ . '/includes/kh_tam_hckd.php';
require_once __DIR__ . '/includes/kh_tam_in.php';
requireAuth();
if (!hasRole(ROLE_ADMIN)) {
    http_response_code(403);
    exit('Chỉ admin được nhập dữ liệu.');
}
header('Content-Type: text/html; charset=UTF-8');

$donVi = 'KTKT';
$csrf = $_SESSION['kh_ktkt_csrf'] ??= bin2hex(random_bytes(32));
$nam = (int)($_POST['nam'] ?? $_GET['nam'] ?? 2027);
$text = KH_TAM_KTKT_DU_LIEU;
$rows = [];
$msg = $err = '';
$info = false;
$action = '';
try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) {
            throw new RuntimeException('Phiên không hợp lệ, hãy tải lại trang.');
        }
        $action = (string)($_POST['action'] ?? '');
        $text = (string)($_POST['du_lieu'] ?? '');
    }
    if ($nam < 2020 || $nam > 2100) {
        throw new RuntimeException('Năm không hợp lệ.');
    }
    // Hiển thị được dữ liệu cả khi chưa có bảng trong CSDL.
    $rows = khTamDocDuLieu($text);
    if ($action !== 'preview') {
        $db = getDBConnection();
        if ($action === 'save') {
            $v = khTamLuu($db, $nam, $donVi, $rows, (string)($_SESSION['username'] ?? ''));
            $msg = "Đã lưu bản nháp, phiên bản $v.";
        } elseif ($action === 'sign') {
            $msg = khTamTrinhKy($db, $nam, $donVi) ? 'Đã đánh dấu trình ký.' : 'Không có bản nháp để đánh dấu.';
        }
        $info = khTamBanMoiNhat($db, $nam, $donVi);
        if ($info) {
            $text = khTamVanBan($db, (int)$info['id']);
            $rows = khTamDocDuLieu($text);
        }
    }
} catch (PDOException $e) {
    error_log('Nhập KH HCKĐ KTKT: ' . $e->getMessage());
    $err = 'Lỗi CSDL, dữ liệu chưa được lưu. Kiểm tra đã chạy migrations/20261224_create_kh_tam.sql chưa và xem PHP error log.';
} catch (RuntimeException $e) {
    $err = $e->getMessage();
}

$trung = array_keys(array_filter(
    array_count_values(array_filter(array_column($rows, 'so_may'), 'strlen')),
    static fn(int $n): bool => $n > 1
));
$h = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="vi">
<head>
<meta charset="UTF-8">
<title>Kế hoạch HC/KĐ Đội <?= $h($donVi) ?> <?= $h($nam) ?></title>
<style>
<?= khTamInCss() ?>

  textarea { width: 100%; height: 260px; font: 12px Consolas, monospace; box-sizing: border-box; }
  .main td.on { background: #d3d3d3; }
</style>
</head>
<body>
<div class="no-print">
  <p><a href="kehoach_thietbi_2026.php">&larr; Kế hoạch hiệu chuẩn/kiểm định</a> | <a href="nhap_kh_hckd_dvlth.php">Đội ĐVLTH (import Excel)</a> | <a href="nhap_kh_baoduong_ktkt.php">Nhập bảo dưỡng KTKT</a></p>
  <form method="get">Năm: <input type="number" name="nam" value="<?= $h($nam) ?>"> <button>Mở</button></form>
  <?php if ($err !== ''): ?><p class="err" role="alert"><?= $h($err) ?></p><?php endif; ?>
  <?php if ($msg !== ''): ?><p class="ok" role="status"><?= $h($msg) ?></p><?php endif; ?>
  <p>Mỗi dòng: STT | Tên | Ký hiệu | Số máy | Nước/Hãng SX | Nơi thực hiện | Tháng (cách nhau dấu phẩy). Dòng bắt đầu bằng # là tên nhóm.</p>
  <form method="post">
    <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
    <input type="hidden" name="nam" value="<?= $h($nam) ?>">
    <textarea name="du_lieu"><?= $h($text) ?></textarea>
    <p>
      <button name="action" value="preview">Xem trước</button>
      <button name="action" value="save" onclick="return confirm('Lưu và thay bản nháp năm <?= $h($nam) ?>?')">Lưu vào CSDL</button>
      <?php if ($info): ?>
        <?php if ($info['trang_thai'] === 'nhap'): ?>
          <button name="action" value="sign" onclick="return confirm('Đánh dấu bản ĐÃ LƯU là đã trình ký?')">Đánh dấu đã trình ký</button>
        <?php endif; ?>
        <button type="button" onclick="window.print()">In</button>
      <?php endif; ?>
    </p>
  </form>
  <p>
    <?= count($rows) ?> dòng.
    <?php if ($info): ?>Phiên bản <?= (int)$info['phien_ban'] ?> — <?= $info['trang_thai'] === 'nhap' ? 'bản nháp' : 'đã trình ký' ?>.<?php endif; ?>
    <?php if ($trung): ?>Số máy xuất hiện nhiều lần (cần kiểm tra): <?= $h(implode(', ', $trung)) ?>.<?php endif; ?>
  </p>
  <hr>
</div>

<?php khTamInDau($nam, kehoachPrintBoPhanLabel($donVi)); ?>
<?php if (!$info): ?><p style="text-align:center;font-weight:bold">BẢN CHƯA LƯU</p><?php endif; ?>
<table class="main">
  <thead>
    <tr>
      <th rowspan="2">STT</th><th rowspan="2">Tên thiết bị, mẫu<br>chuẩn/vật chuẩn</th>
      <th rowspan="2">Ký<br>Mã hiệu</th><th rowspan="2">Số máy</th><th rowspan="2">Nước/<br>Hãng SX</th>
      <th rowspan="2">Nơi<br>thực hiện</th><th colspan="12">THÁNG</th><th rowspan="2">Chủ sở<br>hữu</th>
    </tr>
    <tr><?php for ($m = 1; $m <= 12; $m++): ?><th><?= $m ?></th><?php endfor; ?></tr>
  </thead>
  <tbody>
  <?php $nhom = null; foreach ($rows as $r): ?>
    <?php if ($r['nhom'] !== $nhom): $nhom = $r['nhom']; ?>
      <tr><td colspan="19" class="g"><?= $h($nhom) ?></td></tr>
    <?php endif; ?>
    <tr>
      <td><?= $h($r['stt']) ?></td><td><?= $h($r['ten']) ?></td><td><?= $h($r['ky_hieu']) ?></td>
      <td><?= $h($r['so_may']) ?></td><td><?= $h($r['hang']) ?></td><td><?= $h($r['noi']) ?></td>
      <?php for ($m = 1; $m <= 12; $m++): ?>
        <td class="m<?= in_array($m, $r['months'], true) ? ' on' : '' ?>"></td>
      <?php endfor; ?>
      <td><?= $h($donVi) ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php khTamInKy('Trưởng bộ phận sản xuất', '#d3d3d3'); ?>
</body>
</html>
