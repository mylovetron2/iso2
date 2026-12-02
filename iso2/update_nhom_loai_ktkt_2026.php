<?php
declare(strict_types=1);

/**
 * Cập nhật nhóm loại (thietbi_iso.nhom_loai) cho thiết bị Đội Kiểm tra khai thác theo
 * html/kehoach_baotri_baoduong_2026_doi_ktkt.html (6 nhóm: Máy giếng - Trạm đo, Thiết bị khống chế áp suất,
 * Vỏ trạm, khung dầm, Vỏ trạm tời, Giá tang cáp, Container thiết bị).
 *
 * Yêu cầu: bảng thietbi_iso đã có cột nhom_loai:
 *   ALTER TABLE thietbi_iso ADD COLUMN nhom_loai VARCHAR(100) NULL;
 *
 * Ghép dòng html với thiết bị thuộc đơn vị KTKT (thietbi_iso.madv) theo Số S/N (bỏ khoảng trắng/ký tự đặc biệt,
 * không phân biệt hoa thường). Nếu S/N trùng ở nhiều thiết bị thì chọn thiết bị có tên/mã vật tư/model khớp tên trong html.
 * Dòng không ghép được / ghép mơ hồ sẽ bị bỏ qua và liệt kê trong kết quả.
 * Chỉ cập nhật cột nhom_loai; chạy lại an toàn (giá trị đã đúng thì bỏ qua).
 *
 * Chạy trên hosting: đăng nhập admin rồi mở /iso2/update_nhom_loai_ktkt_2026.php
 *   - "Chạy thử": hiển thị kết quả, không ghi DB.
 *   - "Ghi vào DB": thực hiện cập nhật (một transaction).
 * Chạy bằng dòng lệnh: php update_nhom_loai_ktkt_2026.php [--apply] [--html=<file>] [--madv=<madv>]
 *
 * Xóa file này khỏi hosting sau khi cập nhật xong.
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
        exit('Chỉ admin mới được chạy cập nhật này.');
    }
    header('Content-Type: text/html; charset=UTF-8');
}

mb_internal_encoding('UTF-8');

const DEFAULT_MADV = 'KTKT';
const DEFAULT_HTML = __DIR__ . '/html/kehoach_baotri_baoduong_2026_doi_ktkt.html';

// ---------------------------------------------------------------- parse html
/**
 * @return array<int, array{stt: string, ten: string, sn: string, group: string}>
 */
function parseHtml(string $html): array
{
    preg_match_all('/\{\s*no:\s*(\d+),\s*name:\s*\'([^\']+)\',\s*raw:\s*`(.*?)`\s*\}/s', $html, $blocks, PREG_SET_ORDER);
    if (!$blocks) {
        throw new RuntimeException('Không đọc được khối GROUPS trong file html');
    }

    $rows = [];
    foreach ($blocks as $b) {
        foreach (preg_split('/\R/', trim($b[3])) as $line) {
            $f = explode('|', $line);
            if (count($f) < 8) {
                throw new RuntimeException("Dòng dữ liệu không hợp lệ: $line");
            }
            $rows[] = ['stt' => trim($f[0]), 'ten' => trim($f[1]), 'sn' => trim($f[2]), 'group' => $b[2]];
        }
    }
    return $rows;
}

function normKey(string $s): string
{
    return preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower($s));
}

function fitLength(string $value, int $max): string
{
    return ($max > 0 && strlen($value) > $max) ? mb_strcut($value, 0, $max) : $value;
}

// ---------------------------------------------------------------- update
/**
 * @param array{apply: bool, madv: string, html: string} $opts
 * @return array{head: string[], summary: string[], rows: array<int, array>}
 */
function runUpdate(array $opts): array
{
    $rows = parseHtml($opts['html']);
    $apply = (bool)$opts['apply'];
    $madv = trim((string)$opts['madv']) !== '' ? trim((string)$opts['madv']) : DEFAULT_MADV;

    $db = getDBConnection();
    $db->exec('SET NAMES latin1');

    $col = $db->prepare('SELECT CHARACTER_MAXIMUM_LENGTH FROM INFORMATION_SCHEMA.COLUMNS
                         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?');
    $col->execute(['thietbi_iso', 'nhom_loai']);
    $len = $col->fetchColumn();
    if ($len === false) {
        throw new RuntimeException('thietbi_iso chưa có cột nhom_loai. Chạy: ALTER TABLE thietbi_iso ADD COLUMN nhom_loai VARCHAR(100) NULL;');
    }
    $len = (int)$len;

    $stmt = $db->prepare('SELECT stt, mavt, tenvt, somay, model, nhom_loai FROM thietbi_iso WHERE madv = ? ORDER BY stt');
    $stmt->execute([$madv]);
    $devices = $stmt->fetchAll();
    if (!$devices) {
        throw new RuntimeException("Không có thiết bị nào thuộc đơn vị madv=$madv trong thietbi_iso.");
    }

    $bySn = [];
    foreach ($devices as $d) {
        $k = normKey((string)$d['somay']);
        if ($k !== '') {
            $bySn[$k][] = $d;
        }
    }

    $update = $db->prepare('UPDATE thietbi_iso SET nhom_loai = ? WHERE stt = ?');
    $count = ['updated' => 0, 'same' => 0, 'skipped' => 0];
    $used = [];
    $out = [];

    $db->beginTransaction();
    try {
        foreach ($rows as $r) {
            $nhom = fitLength($r['group'], $len);
            $snKey = normKey($r['sn']);
            $nameKey = normKey($r['ten']);
            $device = null;
            $result = '';

            $cands = $snKey !== '' ? ($bySn[$snKey] ?? []) : [];
            $cands = array_values(array_filter($cands, fn($d) => !isset($used[(int)$d['stt']])));
            $snMatches = count($cands);
            if (count($cands) > 1) {
                $cands = array_values(array_filter($cands, function ($d) use ($nameKey) {
                    foreach (['tenvt', 'mavt', 'model'] as $c) {
                        $k = normKey((string)$d[$c]);
                        if ($k !== '' && ($k === $nameKey || str_contains($k, $nameKey))) {
                            return true;
                        }
                    }
                    return false;
                }));
            }
            if ($snKey === '') {
                $result = 'BỎ QUA: dòng html không có S/N';
            } elseif (count($cands) === 1) {
                $device = $cands[0];
            } elseif (!$cands) {
                $result = $snMatches > 1
                    ? "BỎ QUA: S/N trùng ở $snMatches thiết bị nhưng không có thiết bị nào khớp tên"
                    : 'BỎ QUA: không tìm thấy thiết bị có S/N này';
            } else {
                $result = 'BỎ QUA: S/N trùng ở nhiều thiết bị (stt: ' . implode(',', array_column($cands, 'stt')) . ')';
            }

            $stt = $old = $dbName = '';
            if ($device) {
                $used[(int)$device['stt']] = true;
                $stt = (string)$device['stt'];
                $old = (string)$device['nhom_loai'];
                $dbName = (string)$device['tenvt'];
                if ($old === $nhom) {
                    $count['same']++;
                    $result = 'đã đúng';
                } else {
                    if ($apply) {
                        $update->execute([$nhom, (int)$device['stt']]);
                    }
                    $count['updated']++;
                    $result = $apply ? 'đã cập nhật' : 'sẽ cập nhật';
                }
            } else {
                $count['skipped']++;
            }
            $out[] = [$r['stt'], $r['ten'], $r['sn'], $stt, $dbName, $old, $nhom, $result];
        }
        $apply ? $db->commit() : $db->rollBack();
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $e;
    }

    return [
        'head' => ['STT (html)', 'Tên (html)', 'S/N', 'thietbi_iso.stt', 'tenvt (DB)', 'nhom_loai cũ', 'nhom_loai mới', 'Kết quả'],
        'summary' => [
            $apply ? '=== GHI DỮ LIỆU ===' : '=== CHẠY THỬ (không ghi DB) ===',
            "madv: $madv | Tổng dòng html: " . count($rows)
                . " | cập nhật: {$count['updated']}, đã đúng: {$count['same']}, bỏ qua: {$count['skipped']}",
            $apply ? 'ĐÃ GHI VÀO DB. Hãy xóa file update_nhom_loai_ktkt_2026.php khỏi hosting.' : 'Chưa ghi gì vào DB.',
        ],
        'rows' => $out,
    ];
}

// ---------------------------------------------------------------- CLI
if ($isCli) {
    $opts = ['apply' => false, 'html' => DEFAULT_HTML, 'madv' => ''];
    foreach (array_slice($argv, 1) as $arg) {
        if ($arg === '--apply') {
            $opts['apply'] = true;
        } elseif (preg_match('/^--(html|madv)=(.+)$/', $arg, $m)) {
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
        $res = runUpdate($opts);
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
if (empty($_SESSION['update_nhom_loai_csrf'])) {
    $_SESSION['update_nhom_loai_csrf'] = bin2hex(random_bytes(16));
}

$result = null;
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!hash_equals($_SESSION['update_nhom_loai_csrf'], (string)($_POST['csrf'] ?? ''))) {
            throw new RuntimeException('Phiên không hợp lệ, hãy tải lại trang.');
        }
        set_time_limit(180);

        $html = '';
        if (isset($_FILES['html_file']) && $_FILES['html_file']['error'] === UPLOAD_ERR_OK) {
            $html = (string)file_get_contents($_FILES['html_file']['tmp_name']);
        } elseif (is_file(DEFAULT_HTML)) {
            $html = (string)file_get_contents(DEFAULT_HTML);
        } else {
            throw new RuntimeException('Không thấy html/kehoach_baotri_baoduong_2026_doi_ktkt.html trên hosting. Hãy chọn file để tải lên.');
        }
        $result = runUpdate([
            'apply' => ($_POST['mode'] ?? '') === 'apply',
            'madv' => trim((string)($_POST['madv'] ?? '')),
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
  <title>Cập nhật nhom_loai - Đội Kiểm tra khai thác</title>
  <style>
    body { font-family: "Segoe UI", Arial, sans-serif; background: #f1f5f9; color: #1e293b; margin: 0; padding: 24px 16px; }
    main { max-width: 98vw; margin: 0 auto; background: #fff; padding: 20px 24px; border-radius: 10px; border: 1px solid #e2e8f0; }
    h1 { margin-top: 0; font-size: 1.3rem; color: #312e81; }
    label { display: block; margin: 12px 0 4px; font-weight: 600; }
    input[type=text] { padding: 6px 10px; border: 1px solid #cbd5e1; border-radius: 6px; }
    button { padding: 8px 18px; border: 0; border-radius: 6px; color: #fff; font-weight: 600; cursor: pointer; margin-right: 8px; }
    .preview { background: #4338ca; } .apply { background: #dc2626; }
    pre { background: #0f172a; color: #e2e8f0; padding: 14px; border-radius: 8px; overflow-x: auto; font-size: .85rem; line-height: 1.5; }
    .err { padding: 10px 14px; background: #fef2f2; border-left: 4px solid #dc2626; color: #991b1b; margin: 12px 0; }
    .note { color: #475569; font-size: .9rem; }
    .tbl { overflow-x: auto; margin: 12px 0; }
    table { border-collapse: collapse; font-size: .8rem; }
    th, td { border: 1px solid #cbd5e1; padding: 4px 8px; text-align: left; vertical-align: top; }
    th { background: #e0e7ff; color: #312e81; position: sticky; top: 0; }
    td.skip { background: #fee2e2; } td.chg { background: #fef9c3; } td.ok { background: #dcfce7; }
  </style>
</head>
<body>
<main>
  <h1>Cập nhật nhóm loại (nhom_loai) thiết bị - Đội Kiểm tra khai thác</h1>
  <p class="note">Nguồn: 6 nhóm trong html/kehoach_baotri_baoduong_2026_doi_ktkt.html, ghép theo Số S/N với thiết bị thuộc đơn vị KTKT. Chỉ cập nhật cột nhom_loai của thietbi_iso.
     Hãy bấm "Chạy thử" trước để xem kết quả.</p>

  <?php if ($error !== ''): ?><div class="err"><?= $h($error) ?></div><?php endif; ?>

  <form method="post" enctype="multipart/form-data">
    <input type="hidden" name="csrf" value="<?= $h($_SESSION['update_nhom_loai_csrf']) ?>">
    <label for="html_file">File HTML (chỉ cần nếu hosting chưa có thư mục html/)</label>
    <input type="file" id="html_file" name="html_file" accept=".html,.htm">
    <label for="madv">Mã đơn vị (để trống = <?= $h(DEFAULT_MADV) ?>)</label>
    <input type="text" id="madv" name="madv" value="<?= $h((string)($_POST['madv'] ?? '')) ?>">
    <p>
      <button class="preview" type="submit" name="mode" value="preview">Chạy thử</button>
      <button class="apply" type="submit" name="mode" value="apply"
              onclick="return confirm('Ghi nhom_loai vào DB? Bạn đã xem kết quả chạy thử chưa?');">Ghi vào DB</button>
    </p>
  </form>

  <?php if ($result !== null): ?>
    <pre><?= $h(implode("\n", $result['summary'])) ?></pre>
    <div class="tbl"><table>
      <thead><tr><?php foreach ($result['head'] as $col): ?><th><?= $h($col) ?></th><?php endforeach; ?></tr></thead>
      <tbody>
        <?php foreach ($result['rows'] as $row): ?>
          <?php $cls = str_starts_with($row[7], 'BỎ QUA') ? 'skip' : ($row[7] === 'đã đúng' ? 'ok' : 'chg'); ?>
          <tr><?php foreach ($row as $i => $cell): ?><td<?= $i === 7 ? ' class="' . $cls . '"' : '' ?>><?= $h((string)$cell) ?></td><?php endforeach; ?></tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
  <?php endif; ?>
</main>
</body>
</html>
