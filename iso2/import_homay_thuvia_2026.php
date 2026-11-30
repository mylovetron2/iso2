<?php
declare(strict_types=1);

/**
 * Import danh mục họ máy vào bảng homay_iso (id, ten_homay, donvi) cho Đội Thử vỉa.
 * Nguồn: html/kehoach_baotri_baoduong_2026_doi_thuvia.html
 *   - 17 nhóm trong GROUPS1 (Trạm thử vỉa, Cây thông thử vỉa, Van an toàn, ...)
 *   - 1 nhóm cho mục 2: "Vỏ trạm - Khung dầm - Container" (cùng giá trị update_homay_thuvia_2026.php ghi vào thietbi_iso.homay)
 * donvi = 'TV' (Đội Thử vỉa; có thể đổi bằng tham số donvi).
 * Chạy lại an toàn: họ máy đã có (cùng ten_homay + donvi) thì bỏ qua.
 *
 * Chạy trên hosting: đăng nhập admin rồi mở /iso2/import_homay_thuvia_2026.php
 *   - "Chạy thử": hiển thị kết quả, không ghi DB.
 *   - "Ghi vào DB": thực hiện import (một transaction).
 * Chạy bằng dòng lệnh: php import_homay_thuvia_2026.php [--apply] [--html=<file>] [--donvi=<tên đơn vị>]
 *
 * Xóa file này khỏi hosting sau khi import xong.
 */

$isCli = PHP_SAPI === 'cli';

if (!$isCli && session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/config/database.php';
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
}

mb_internal_encoding('UTF-8');

const UNIT_TV = 'TV';
const DEFAULT_HTML = __DIR__ . '/html/kehoach_baotri_baoduong_2026_doi_thuvia.html';
const GROUP_SECTION_2 = 'Vỏ trạm - Khung dầm - Container';

function parseGroups(string $html): array
{
    if (!preg_match('/const GROUPS1 = \[(.*?)\n\];/s', $html, $block)) {
        throw new RuntimeException('Không đọc được khối GROUPS1 trong file html');
    }
    preg_match_all("/\[\s*\d+\s*,\s*\d+\s*,\s*'([^']+)'\s*\]/", $block[1], $gs);
    if (!$gs[1]) {
        throw new RuntimeException('GROUPS1 không có nhóm nào');
    }
    return array_values(array_unique(array_merge($gs[1], [GROUP_SECTION_2])));
}

function fitLength(string $value, int $max): string
{
    return ($max > 0 && strlen($value) > $max) ? mb_strcut($value, 0, $max) : $value;
}

/**
 * @param array{apply: bool, donvi: string, html: string} $opts
 * @return array{head: string[], summary: string[], rows: array<int, array>}
 */
function runImport(array $opts): array
{
    $apply = (bool)$opts['apply'];
    $donvi = trim((string)$opts['donvi']) !== '' ? trim((string)$opts['donvi']) : UNIT_TV;
    $groups = parseGroups($opts['html']);

    $db = getDBConnection();
    $db->exec('SET NAMES latin1');

    $col = $db->prepare('SELECT COLUMN_NAME, CHARACTER_MAXIMUM_LENGTH, EXTRA FROM INFORMATION_SCHEMA.COLUMNS
                         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?');
    $col->execute(['homay_iso']);
    $meta = [];
    foreach ($col->fetchAll() as $c) {
        $meta[$c['COLUMN_NAME']] = $c;
    }
    foreach (['id', 'ten_homay', 'donvi'] as $need) {
        if (!isset($meta[$need])) {
            throw new RuntimeException("Bảng homay_iso không có cột $need.");
        }
    }
    $autoId = stripos((string)$meta['id']['EXTRA'], 'auto_increment') !== false;
    $lenTen = (int)$meta['ten_homay']['CHARACTER_MAXIMUM_LENGTH'];
    $lenDv = (int)$meta['donvi']['CHARACTER_MAXIMUM_LENGTH'];
    $donvi = fitLength($donvi, $lenDv);

    $find = $db->prepare('SELECT id FROM homay_iso WHERE ten_homay = ? AND donvi = ?');
    $insert = $autoId
        ? $db->prepare('INSERT INTO homay_iso (ten_homay, donvi) VALUES (?, ?)')
        : $db->prepare('INSERT INTO homay_iso (id, ten_homay, donvi) VALUES (?, ?, ?)');
    $nextId = $autoId ? 0 : (int)$db->query('SELECT COALESCE(MAX(id), 0) FROM homay_iso')->fetchColumn() + 1;

    $count = ['new' => 0, 'skip' => 0];
    $out = [];

    $db->beginTransaction();
    try {
        foreach ($groups as $n => $name) {
            $ten = fitLength($name, $lenTen);
            $find->execute([$ten, $donvi]);
            $existing = $find->fetchColumn();
            if ($existing !== false) {
                $count['skip']++;
                $out[] = [(string)($n + 1), $ten, $donvi, (string)$existing, 'đã có, bỏ qua'];
                continue;
            }
            $id = '';
            if ($apply) {
                if ($autoId) {
                    $insert->execute([$ten, $donvi]);
                    $id = (string)$db->lastInsertId();
                } else {
                    $insert->execute([$nextId, $ten, $donvi]);
                    $id = (string)$nextId++;
                }
            }
            $count['new']++;
            $out[] = [(string)($n + 1), $ten, $donvi, $id, $apply ? 'đã thêm' : 'sẽ thêm mới'];
        }
        $apply ? $db->commit() : $db->rollBack();
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $e;
    }

    return [
        'head' => ['#', 'ten_homay', 'donvi', 'id', 'Kết quả'],
        'summary' => [
            $apply ? '=== GHI DỮ LIỆU ===' : '=== CHẠY THỬ (không ghi DB) ===',
            "donvi: $donvi | Tổng họ máy: " . count($groups) . " | thêm mới: {$count['new']}, bỏ qua: {$count['skip']}",
            $apply ? 'ĐÃ GHI VÀO DB. Hãy xóa file import_homay_thuvia_2026.php khỏi hosting.' : 'Chưa ghi gì vào DB.',
        ],
        'rows' => $out,
    ];
}

// ---------------------------------------------------------------- CLI
if ($isCli) {
    $opts = ['apply' => false, 'html' => DEFAULT_HTML, 'donvi' => ''];
    foreach (array_slice($argv, 1) as $arg) {
        if ($arg === '--apply') {
            $opts['apply'] = true;
        } elseif (preg_match('/^--(html|donvi)=(.+)$/', $arg, $m)) {
            $opts[$m[1]] = $m[2];
        } else {
            fwrite(STDERR, "Tham số không hợp lệ: $arg\n");
            exit(2);
        }
    }
    try {
        $path = (string)$opts['html'];
        if (!is_file($path)) {
            throw new RuntimeException("Không tìm thấy file: $path");
        }
        $opts['html'] = (string)file_get_contents($path);
        $res = runImport($opts);
        echo implode("\n", $res['summary']), "\n\n", implode("\t", $res['head']), "\n";
        foreach ($res['rows'] as $row) {
            echo implode("\t", $row), "\n";
        }
    } catch (Throwable $e) {
        fwrite(STDERR, 'Lỗi: ' . $e->getMessage() . "\n");
        exit(1);
    }
    exit(0);
}

// ---------------------------------------------------------------- Web
$h = fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
if (empty($_SESSION['import_homay_csrf'])) {
    $_SESSION['import_homay_csrf'] = bin2hex(random_bytes(16));
}

$result = null;
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!hash_equals($_SESSION['import_homay_csrf'], (string)($_POST['csrf'] ?? ''))) {
            throw new RuntimeException('Phiên không hợp lệ, hãy tải lại trang.');
        }
        $html = '';
        if (isset($_FILES['html_file']) && $_FILES['html_file']['error'] === UPLOAD_ERR_OK) {
            $html = (string)file_get_contents($_FILES['html_file']['tmp_name']);
        } elseif (is_file(DEFAULT_HTML)) {
            $html = (string)file_get_contents(DEFAULT_HTML);
        } else {
            throw new RuntimeException('Không thấy html/kehoach_baotri_baoduong_2026_doi_thuvia.html trên hosting. Hãy chọn file để tải lên.');
        }
        $result = runImport([
            'apply' => ($_POST['mode'] ?? '') === 'apply',
            'donvi' => (string)($_POST['donvi'] ?? ''),
            'html' => $html,
        ]);
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Import họ máy (homay_iso) - Đội Thử vỉa</title>
  <style>
    body { font-family: "Segoe UI", Arial, sans-serif; background: #f1f5f9; color: #1e293b; margin: 0; padding: 24px 16px; }
    main { max-width: 900px; margin: 0 auto; background: #fff; padding: 20px 24px; border-radius: 10px; border: 1px solid #e2e8f0; }
    h1 { margin-top: 0; font-size: 1.3rem; color: #312e81; }
    label { display: block; margin: 12px 0 4px; font-weight: 600; }
    input[type=text] { padding: 6px 10px; border: 1px solid #cbd5e1; border-radius: 6px; width: 300px; }
    button { padding: 8px 18px; border: 0; border-radius: 6px; color: #fff; font-weight: 600; cursor: pointer; margin-right: 8px; }
    .preview { background: #4338ca; } .apply { background: #dc2626; }
    pre { background: #0f172a; color: #e2e8f0; padding: 14px; border-radius: 8px; overflow-x: auto; font-size: .85rem; line-height: 1.5; }
    .err { padding: 10px 14px; background: #fef2f2; border-left: 4px solid #dc2626; color: #991b1b; margin: 12px 0; }
    .note { color: #475569; font-size: .9rem; }
    table { border-collapse: collapse; font-size: .85rem; margin: 12px 0; }
    th, td { border: 1px solid #cbd5e1; padding: 4px 8px; text-align: left; }
    th { background: #e0e7ff; color: #312e81; }
  </style>
</head>
<body>
<main>
  <h1>Import họ máy vào homay_iso - Đội Thử vỉa</h1>
  <p class="note">Nguồn: các nhóm trong html/kehoach_baotri_baoduong_2026_doi_thuvia.html + "<?= $h(GROUP_SECTION_2) ?>". Họ máy đã có (cùng tên + đơn vị) sẽ được bỏ qua. Hãy bấm "Chạy thử" trước.</p>

  <?php if ($error !== ''): ?><div class="err"><?= $h($error) ?></div><?php endif; ?>

  <form method="post" enctype="multipart/form-data">
    <input type="hidden" name="csrf" value="<?= $h($_SESSION['import_homay_csrf']) ?>">
    <label for="html_file">File HTML (chỉ cần nếu hosting chưa có thư mục html/)</label>
    <input type="file" id="html_file" name="html_file" accept=".html,.htm">
    <label for="donvi">Giá trị cột donvi</label>
    <input type="text" id="donvi" name="donvi" value="<?= $h((string)($_POST['donvi'] ?? UNIT_TV)) ?>">
    <p>
      <button class="preview" type="submit" name="mode" value="preview">Chạy thử</button>
      <button class="apply" type="submit" name="mode" value="apply"
              onclick="return confirm('Ghi vào homay_iso? Bạn đã xem kết quả chạy thử chưa?');">Ghi vào DB</button>
    </p>
  </form>

  <?php if ($result !== null): ?>
    <pre><?= $h(implode("\n", $result['summary'])) ?></pre>
    <table>
      <thead><tr><?php foreach ($result['head'] as $c): ?><th><?= $h($c) ?></th><?php endforeach; ?></tr></thead>
      <tbody>
        <?php foreach ($result['rows'] as $row): ?>
          <tr><?php foreach ($row as $cell): ?><td><?= $h((string)$cell) ?></td><?php endforeach; ?></tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
</main>
</body>
</html>
