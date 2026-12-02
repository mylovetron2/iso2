<?php
declare(strict_types=1);

/**
 * Chẩn đoán vì sao một thiết bị admin thấy nhưng tài khoản đội (không phải admin) không thấy
 * trong trang kế hoạch bảo dưỡng. Chỉ đọc, không ghi DB.
 *
 * Chạy: đăng nhập admin rồi mở /iso2/diagnose_thietbi_visibility.php?sn=PO-K-42-175/120&madv=KTKT
 * Xóa file này khỏi hosting sau khi dùng xong.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/constants.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/permissions.php';
requireAuth();
if (!hasRole(ROLE_ADMIN)) {
    http_response_code(403);
    exit('Chỉ admin mới được chạy chẩn đoán này.');
}
header('Content-Type: text/html; charset=UTF-8');

$sn = trim((string)($_GET['sn'] ?? 'PO-K-42-175/120'));
$madv = trim((string)($_GET['madv'] ?? 'KTKT'));
$h = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');

$db = getDBConnection();
$db->exec('SET NAMES latin1');

function renderTable(string $title, array $rows, callable $h): void
{
    echo '<h3>' . $h($title) . ' (' . count($rows) . ')</h3>';
    if (!$rows) {
        echo '<p><i>Không có dòng nào.</i></p>';
        return;
    }
    echo '<table border="1" cellpadding="4" cellspacing="0"><tr>';
    foreach (array_keys($rows[0]) as $c) {
        echo '<th>' . $h($c) . '</th>';
    }
    echo '</tr>';
    foreach ($rows as $r) {
        echo '<tr>';
        foreach ($r as $v) {
            echo '<td>' . $h($v ?? 'NULL') . '</td>';
        }
        echo '</tr>';
    }
    echo '</table>';
}

function runQuery(PDO $db, string $sql, array $params, array &$errors, string $name): array
{
    try {
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    } catch (Throwable $e) {
        $errors[] = $name . ': ' . $e->getMessage();
        return [];
    }
}

$errors = [];
$like = '%' . $sn . '%';
$deviceRows = runQuery(
    $db,
    "SELECT stt, mavt, tenvt, somay, model, CONCAT('[', madv, ']') AS madv_raw, HEX(madv) AS madv_hex,
            (TRIM(madv) = :madv) AS dung_donvi
     FROM thietbi_iso
     WHERE somay LIKE :l1 OR mavt LIKE :l2 OR model LIKE :l3
     ORDER BY stt",
    [':madv' => $madv, ':l1' => $like, ':l2' => $like, ':l3' => $like],
    $errors,
    'thietbi_iso'
);

$planRows = runQuery(
    $db,
    "SELECT k.id, k.nam, k.thietbi_id, k.ten_thietbi, k.so_serial, k.donvi_lam_chinh, k.donvi_lam_phu,
            CONCAT('[', t.madv, ']') AS thietbi_madv, (TRIM(t.madv) = :madv) AS thietbi_dung_donvi
     FROM ke_hoach_bao_duong_dinh_ky_iso k
     LEFT JOIN thietbi_iso t ON t.stt = k.thietbi_id
     WHERE k.so_serial LIKE :l1 OR k.ten_thietbi LIKE :l2
     ORDER BY k.nam, k.id",
    [':madv' => $madv, ':l1' => $like, ':l2' => $like],
    $errors,
    'ke_hoach'
);

$userRows = runQuery(
    $db,
    "SELECT u.stt, u.username, CONCAT('[', u.madv, ']') AS madv_raw,
            (SELECT GROUP_CONCAT(r.name) FROM role_user ru JOIN roles r ON r.id = ru.role_id WHERE ru.user_id = u.stt) AS roles
     FROM users u
     WHERE TRIM(u.madv) LIKE :m OR u.username LIKE :m2
     ORDER BY u.stt",
    [':m' => '%' . $madv . '%', ':m2' => '%' . $madv . '%'],
    $errors,
    'users'
);

echo '<!doctype html><meta charset="utf-8"><body style="font-family:sans-serif">';
echo '<h2>Chẩn đoán hiển thị thiết bị S/N "' . $h($sn) . '" cho đơn vị "' . $h($madv) . '"</h2>';
foreach ($errors as $err) {
    echo '<p style="color:#b00"><b>Lỗi SQL:</b> ' . $h($err) . '</p>';
}
renderTable('thietbi_iso khớp S/N', $deviceRows, $h);
renderTable('ke_hoach_bao_duong_dinh_ky_iso khớp S/N', $planRows, $h);
renderTable('Tài khoản có madv/username chứa "' . $madv . '"', $userRows, $h);

echo '<h3>Kết luận</h3><ul>';
$found = false;
foreach ($planRows as $p) {
    $found = true;
    $label = 'Plan #' . $p['id'] . ' (năm ' . $p['nam'] . ')';
    if ((int)$p['thietbi_id'] <= 0) {
        echo '<li>' . $h($label) . ': <b>thietbi_id rỗng</b> &rarr; user đội bị ẩn dòng này (admin vẫn thấy).</li>';
    } elseif ($p['thietbi_madv'] === null || $p['thietbi_madv'] === '') {
        echo '<li>' . $h($label) . ': thietbi_id=' . $h($p['thietbi_id']) . ' <b>không tồn tại</b> trong thietbi_iso.</li>';
    } elseif (!(int)$p['thietbi_dung_donvi']) {
        echo '<li>' . $h($label) . ': thietbi_id=' . $h($p['thietbi_id']) . ' có madv ' . $h($p['thietbi_madv'])
            . ' <b>khác</b> [' . $h($madv) . '] &rarr; user đội bị ẩn.</li>';
    } else {
        echo '<li>' . $h($label) . ': liên kết thiết bị đúng đơn vị ' . $h($madv) . ' (không phải nguyên nhân).</li>';
    }
}
if (!$found) {
    echo '<li>Không có dòng kế hoạch nào khớp S/N này.</li>';
}
echo '</ul>';
