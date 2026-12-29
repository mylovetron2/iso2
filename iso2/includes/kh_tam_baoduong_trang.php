<?php
declare(strict_types=1);

// Trang dùng chung, được gọi từ các wrapper nhap_kh_baoduong_<don_vi>.php (đặt sẵn $donVi).
// Cần chạy migration tạo bảng tạm và 20261224_alter_kh_tam_baoduong_dvlth.sql (dùng cho cả hai đội).
if (!isset($donVi) || !in_array($donVi, ['ĐVLTH', 'KTKT', 'PVT'], true)) {
    http_response_code(404);
    exit;
}
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/permissions.php';
require_once __DIR__ . '/kehoach_nam.php';
require_once __DIR__ . '/kh_tam_baoduong.php';
require_once __DIR__ . '/kh_tam_baoduong_dvlth_replace.php';
requireAuth();
header('Content-Type: text/html; charset=UTF-8');
$db = getDBConnection();
$isAdmin = hasRole(ROLE_ADMIN);
if (!$isAdmin) {
    $stmt = $db->prepare('SELECT madv FROM users WHERE stt = ? LIMIT 1');
    $stmt->execute([$_SESSION['user_id'] ?? 0]);
    $madv = mb_strtoupper(trim((string)$stmt->fetchColumn()), 'UTF-8');
    $allowedPvt = $donVi === 'PVT' && $madv === 'PVT'
        && hasPermission('kehoachbaoduong.view') && hasPermission('kehoach_kiemdinh_doi.view');
    $allowedDvlth = $donVi === 'ĐVLTH' && in_array($madv, ['TH', 'CNC', 'DVLTH', 'ĐVLTH'], true)
        && hasPermission('kehoachbaoduong.edit')
        && kehoachNormalizeYear($_POST['nam'] ?? $_GET['nam'] ?? 2027) === 2027;
    if (!$allowedPvt && !$allowedDvlth) {
        http_response_code(403);
        exit('Bạn không có quyền nhập kế hoạch BDDK của đơn vị này.');
    }
}

const KH_BD_MAX_UPLOAD = 10485760;
$slug = match ($donVi) {
    'KTKT' => 'ktkt',
    'PVT' => 'pvt',
    default => 'dvlth',
};
$previewKey = "kh_bd_{$slug}_preview";
$csrf = $_SESSION["kh_bd_{$slug}_csrf"] ??= bin2hex(random_bytes(32));
$nam = kehoachNormalizeYear($_POST['nam'] ?? $_GET['nam'] ?? 2027);
$rows = $warnings = [];
$err = $msg = '';
$preview = null;
$info = false;
try {
    if ($nam === null || $nam < 2020) throw new RuntimeException('Năm không hợp lệ.');
    $action = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if ($_POST === [] && $_FILES === []) throw new RuntimeException('File quá lớn so với giới hạn upload của máy chủ.');
        if (!is_string($_POST['csrf'] ?? null) || !hash_equals($csrf, $_POST['csrf'])) {
            http_response_code(403);
            throw new RuntimeException('Phiên không hợp lệ, hãy tải lại trang.');
        }
        $action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
    }

    if ($action === 'preview') {
        unset($_SESSION[$previewKey]);
        $file = $_FILES['excel'] ?? null;
        if (!is_array($file) || ($file['error'] ?? null) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
            throw new RuntimeException('Chưa chọn file hoặc upload thất bại.');
        }
        $ext = strtolower(pathinfo((string)$file['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, ['xlsx', 'xls'], true) || $file['size'] > KH_BD_MAX_UPLOAD) {
            throw new RuntimeException('Chỉ nhận file .xlsx hoặc .xls, tối đa 10 MB.');
        }
        $doc = khTamBdTaiExcel($file['tmp_name'], $ext);
        if ($doc['nam'] !== null && $doc['nam'] !== $nam) {
            throw new RuntimeException("File là kế hoạch năm {$doc['nam']}, đang chọn năm $nam.");
        }
        $donViPhu = array_map(static fn(array $r): string => mb_strtoupper(trim($r['donvi_phu']), 'UTF-8'), $doc['rows']);
        $donViPhuHopLe = $donVi === 'PVT' ? ['PVT', 'BAN VT-HC', 'BAN VẬT TƯ-HẬU CẦN'] : [mb_strtoupper($donVi, 'UTF-8')];
        if (!array_intersect($donViPhuHopLe, $donViPhu)) {
            $tenDonVi = $donVi === 'PVT' ? 'Ban PVT' : "Đội $donVi";
            $doc['canh_bao'][] = "Không dòng nào có đơn vị phụ trợ là $donVi. Kiểm tra lại có đúng file của $tenDonVi không.";
        }
        $preview = $doc + ['nam_chon' => $nam, 'ten_file' => basename((string)$file['name']), 'token' => bin2hex(random_bytes(16))];
        if (isset($_POST['replace_old'])) {
            if ($donVi !== 'ĐVLTH' || $nam !== 2027 || $doc['nam'] !== 2027) {
                throw new RuntimeException('Chỉ được thay thế BDDK ĐVLTH năm 2027 bằng file có tiêu đề năm 2027.');
            }
            if (!array_intersect(['ĐVLTH', 'DVLTH', 'TH', 'CNC'], $donViPhu)) {
                throw new RuntimeException('File không có đơn vị phụ trợ ĐVLTH; không thể thay thế dữ liệu cũ.');
            }
            $preview['replace_snapshot'] = khTamBdDvlthReplacementSnapshot($db);
        }
        $_SESSION[$previewKey] = $preview;
        $rows = $preview['rows'];
        $warnings = $preview['canh_bao'];
    } else {
        if ($action === 'save') {
            $savedPreview = $_SESSION[$previewKey] ?? null;
            $token = $_POST['token'] ?? null;
            if (!is_array($savedPreview) || $savedPreview['nam_chon'] !== $nam || !is_string($token)
                || !hash_equals($savedPreview['token'], $token)) {
                throw new RuntimeException('Bản xem trước đã hết hạn, hãy tải file lên lại.');
            }
            if (isset($savedPreview['replace_snapshot'])) {
                if ($donVi !== 'ĐVLTH' || $nam !== 2027) throw new RuntimeException('Không được thay thế dữ liệu của đơn vị này.');
                $version = khTamBdDvlthReplace($db, $savedPreview['rows'], (string)($_SESSION['username'] ?? ''),
                    $savedPreview['ten_file'], $savedPreview['replace_snapshot']['token']);
                $msg = 'Đã nhập ' . count($savedPreview['rows']) . " thiết bị, phiên bản $version; đã xóa vĩnh viễn các phiên bản BDDK ĐVLTH 2027 cũ.";
            } else {
                $version = khTamBdLuu($db, $nam, $donVi, $savedPreview['rows'], (string)($_SESSION['username'] ?? ''), $savedPreview['ten_file']);
                $msg = 'Đã lưu ' . count($savedPreview['rows']) . " thiết bị, phiên bản $version. Các bản trước và liên kết của chúng vẫn được giữ; bản mới chưa liên kết.";
            }
            unset($_SESSION[$previewKey]);
        } elseif ($action === 'cancel') {
            unset($_SESSION[$previewKey]);
        } elseif ($action !== '') {
            throw new RuntimeException('Thao tác không hợp lệ.');
        }
        $info = khTamBdBanMoiNhat($db, $nam, $donVi);
        if ($info) $rows = khTamBdDocBanLuu($db, (int)$info['id']);
    }
} catch (PDOException $e) {
    error_log("Nhập KH BDDK $donVi: " . $e->getMessage());
    $err = 'Lỗi CSDL. Kiểm tra đã chạy migration bảng tạm và migration màu quý; xem PHP error log.';
} catch (RuntimeException | \PhpOffice\PhpSpreadsheet\Exception $e) {
    $err = $e->getMessage();
}

$h = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$br = static fn($v): string => nl2br($h($v), false);
?>
<!DOCTYPE html>
<html lang="vi">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Nhập kế hoạch bảo dưỡng <?= $h($donVi) ?></title>
<style>
body { margin: 24px; color: #172554; font: 14px Arial, sans-serif; background: #f1f5f9; }
.panel { background: white; border: 1px solid #cbd5e1; border-radius: 10px; padding: 18px; }
h1 { font-size: 22px; margin: 0 0 12px; }
form { display: inline-block; margin: 5px 12px 5px 0; }
button, input { padding: 7px; }
button { cursor: pointer; }
.err { color: #b91c1c; } .ok { color: #166534; }
.table-wrap { margin-top: 16px; overflow: auto; }
table { border-collapse: collapse; width: 100%; min-width: 1050px; color: #111827; }
th, td { border: 1px solid #94a3b8; padding: 5px; }
th { background: #dbeafe; text-align: center; }
td.center { text-align: center; }
td.group { background: #e2e8f0; font-weight: bold; }
td.subgroup { background: #f1f5f9; padding-left: 22px; font-weight: bold; }
@media print {
  body { margin: 0; background: white; font-family: "Times New Roman", serif; }
  .no-print { display: none; } .panel { border: 0; padding: 0; }
  .table-wrap { overflow: visible; } table { min-width: 0; font-size: 9pt; }
  th, td { border-color: black; } tr { break-inside: avoid; }
  * { print-color-adjust: exact; -webkit-print-color-adjust: exact; }
  @page { size: A4 landscape; margin: 10mm; }
}
</style>
</head>
<body>
<div class="panel">
  <div class="no-print">
    <p><a href="kehoachbaoduongdinhky.php">&larr; Kế hoạch bảo dưỡng</a><?php if ($donVi === 'PVT'): ?> | <a href="kehoach_thietbi_doi.php?nam=2027&amp;bophansh=PVT">Kế hoạch kiểm định PVT</a><?php elseif ($donVi === 'KTKT'): ?> | <a href="nhap_kh_baoduong_dvlth.php">Nhập bảo dưỡng ĐVLTH</a> | <a href="nhap_kh_hckd_ktkt.php">Nhập HC/KĐ KTKT</a><?php else: ?> | <a href="nhap_kh_baoduong_ktkt.php">Nhập bảo dưỡng KTKT</a> | <a href="nhap_kh_hckd_dvlth.php">Nhập HC/KĐ ĐVLTH</a><?php endif; ?></p>
    <h1>Nhập Excel kế hoạch bảo dưỡng <?= $donVi === 'PVT' ? 'Ban PVT (Ban Vật tư-Hậu cần)' : 'Đội ' . $h($donVi) ?></h1>
    <form method="get">Năm: <input type="number" name="nam" min="2020" max="2100" value="<?= $h($nam ?? '') ?>" required> <button>Mở</button></form>
    <?php if ($err !== ''): ?><p class="err" role="alert"><?= $h($err) ?></p><?php endif; ?>
    <?php if ($msg !== ''): ?><p class="ok" role="status"><?= $h($msg) ?></p><?php endif; ?>
    <?php if ($nam !== null): ?>
    <form method="post" enctype="multipart/form-data">
      <input type="hidden" name="csrf" value="<?= $h($csrf) ?>"><input type="hidden" name="nam" value="<?= $h($nam) ?>">
      <label>File Excel: <input type="file" name="excel" accept=".xlsx,.xls" required></label>
      <?php if ($donVi === 'ĐVLTH' && $nam === 2027): ?>
      <label><input type="checkbox" name="replace_old" value="1"> Xóa vĩnh viễn các bản BDDK ĐVLTH 2027 cũ sau khi nhập thành công</label>
      <?php endif; ?>
      <button name="action" value="preview">Tải lên và xem trước</button>
    </form>
    <?php if ($preview): ?>
    <?php if (isset($preview['replace_snapshot'])): ?>
    <p class="err"><strong>Thay thế vĩnh viễn:</strong> sẽ xóa <?= count($preview['replace_snapshot']['files']) ?> phiên bản
       với <?= (int)$preview['replace_snapshot']['row_count'] ?> dòng BDDK ĐVLTH 2027, gồm cả bản đã trình ký và các liên kết trên dòng.
       Chỉ xóa sau khi lưu bản mới thành công. Hãy sao lưu CSDL trước khi xác nhận.</p>
    <?php endif; ?>
    <form method="post">
      <input type="hidden" name="csrf" value="<?= $h($csrf) ?>"><input type="hidden" name="nam" value="<?= $h($nam) ?>">
      <input type="hidden" name="token" value="<?= $h($preview['token']) ?>">
      <button name="action" value="save" onclick="return confirm(<?= $h(json_encode(isset($preview['replace_snapshot'])
          ? 'Xóa vĩnh viễn tất cả bản BDDK ĐVLTH 2027 cũ sau khi nhập thành công? Hãy chắc chắn đã sao lưu CSDL.'
          : 'Lưu thành phiên bản mới? Trang kế hoạch sẽ dùng bản này; chỉnh sửa trên bản cũ không được chuyển sang.', JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT)) ?>)"><?= isset($preview['replace_snapshot']) ? 'Nhập mới và xóa bản cũ' : 'Lưu vào CSDL' ?></button>
      <button name="action" value="cancel">Hủy</button>
    </form>
    <?php elseif ($info): ?><button type="button" onclick="window.print()">In bản đã lưu</button><?php endif; ?>
    <?php endif; ?>
    <p><?= count($rows) ?> thiết bị.
      <?php if ($preview): ?>Đang xem trước file “<?= $h($preview['ten_file']) ?>”, sheet “<?= $h($preview['sheet']) ?>” — chưa lưu.
      <?php elseif ($info): ?>Bản lưu mới nhất, phiên bản <?= (int)$info['phien_ban'] ?>.<?php endif; ?>
    </p>
    <p>Màu nền và nội dung ô quý được giữ; định dạng chữ và màu ở các cột khác không được nhập.</p>
    <?php if ($warnings): ?><details open><summary>Cần kiểm tra</summary><ul>
      <?php foreach ($warnings as $warning): ?><li><?= $h($warning) ?></li><?php endforeach; ?>
    </ul></details><?php endif; ?>
  </div>
  <?php if ($rows): ?>
  <h2>KẾ HOẠCH BẢO DƯỠNG ĐỊNH KỲ ĐỘI <?= $h($donVi) ?> NĂM <?= $h($nam) ?></h2>
  <?php if ($preview): ?><p><strong>BẢN CHƯA LƯU</strong></p><?php endif; ?>
  <div class="table-wrap">
  <table>
    <thead><tr><th rowspan="2">STT</th><th rowspan="2">Tên thiết bị</th><th rowspan="2">Số S/N</th><th rowspan="2">Năm SX</th><th colspan="2">Thực hiện</th><th colspan="4">Năm <?= $h($nam) ?></th><th rowspan="2">Ghi chú</th></tr>
      <tr><th>Chính</th><th>Phụ trợ</th><?php for ($q = 1; $q <= 4; $q++): ?><th>Quý <?= $q ?></th><?php endfor; ?></tr></thead>
    <tbody>
    <?php $previous = []; foreach ($rows as $row): ?>
      <?php $groups = $row['nhom'] === '' ? [] : explode("\n", (string)$row['nhom']); ?>
      <?php foreach ($groups as $level => $group): if (($previous[$level] ?? null) === $group && array_slice($previous, 0, $level) === array_slice($groups, 0, $level)) continue; ?>
        <tr><td colspan="11" class="<?= $level === 0 ? 'group' : 'subgroup' ?>"><?= $br($group) ?></td></tr>
      <?php endforeach; $previous = $groups; ?>
      <tr><td class="center"><?= $br($row['stt']) ?></td><td><?= $br($row['ten']) ?></td><td><?= $br($row['so_may']) ?></td>
        <td class="center"><?= $br($row['nam_sx']) ?></td><td><?= $br($row['donvi_chinh']) ?></td><td><?= $br($row['donvi_phu']) ?></td>
        <?php for ($q = 1; $q <= 4; $q++): $color = (string)($row["mau_qui_$q"] ?? ''); ?>
          <td class="center"<?= preg_match('/\A[0-9A-F]{6}\z/', $color) ? ' style="background-color:#' . $h($color) . '"' : '' ?>><?= $br($row["qui_$q"]) ?></td>
        <?php endfor; ?><td><?= $br($row['ghi_chu']) ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
  <?php endif; ?>
</div>
</body>
</html>
