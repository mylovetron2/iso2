<?php
declare(strict_types=1);

/**
 * Cập nhật họ máy (thietbi_iso.homay) cho 142 thiết bị của Đội Thử vỉa theo
 * html/kehoach_baotri_baoduong_2026_doi_thuvia.html:
 *   - Mục 1 (1.1 - 1.112): homay = tên nhóm trong GROUPS1 (Trạm thử vỉa, Cây thông thử vỉa, Van an toàn, ...).
 *   - Mục 2 (2.1 - 2.30): không có nhóm trong html, dùng tên mục: "Vỏ trạm - Khung dầm - Container" (hằng GROUP_SECTION_2).
 *
 * Ghép dòng html với thiết bị trong DB giống compare_kehoach_thuvia_2026.php:
 *   1. khóa mavt (Mã tài sản -> S/N -> tên) + somay + model = ''
 *   2. mã tài sản = mavt (thiết bị chưa được khớp, ưu tiên cùng tên)
 *   3. dòng không có S/N: khớp 1-1 theo tên với thiết bị cùng đơn vị chưa khớp, cũng không có S/N
 * Dòng không ghép được / ghép mơ hồ / thiết bị thuộc đơn vị khác sẽ bị bỏ qua và liệt kê trong kết quả.
 * Chỉ cập nhật cột homay; chạy lại an toàn (giá trị đã đúng thì bỏ qua).
 *
 * Chạy trên hosting: đăng nhập admin rồi mở /iso2/update_homay_thuvia_2026.php
 *   - "Chạy thử": hiển thị kết quả, không ghi DB.
 *   - "Ghi vào DB": thực hiện cập nhật (một transaction).
 * Chạy bằng dòng lệnh: php update_homay_thuvia_2026.php [--apply] [--html=<file>] [--madv-tv=<madv>]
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

const UNIT_TV = 'Đội Thử vỉa';
const DEFAULT_HTML = __DIR__ . '/html/kehoach_baotri_baoduong_2026_doi_thuvia.html';
const GROUP_SECTION_2 = 'Vỏ trạm - Khung dầm - Container';

// ---------------------------------------------------------------- parse html
function parseHtml(string $html): array
{
    if (!preg_match('/const GROUPS1 = \[(.*?)\n\];/s', $html, $block)) {
        throw new RuntimeException('Không đọc được khối GROUPS1 trong file html');
    }
    preg_match_all("/\[\s*(\d+)\s*,\s*(\d+)\s*,\s*'([^']+)'\s*\]/", $block[1], $gs, PREG_SET_ORDER);
    if (!$gs) {
        throw new RuntimeException('GROUPS1 không có nhóm nào');
    }

    $rows = [];
    foreach (['RAW1', 'RAW2'] as $name) {
        if (!preg_match('/const ' . $name . ' = `(.*?)`;/s', $html, $m)) {
            throw new RuntimeException("Không đọc được $name trong file html");
        }
        foreach (preg_split('/\R/', trim($m[1])) as $line) {
            $f = explode('|', $line);
            if (count($f) < 7) {
                throw new RuntimeException("Dòng dữ liệu không hợp lệ: $line");
            }
            [$stt, $ten, $code, $sn] = array_map('trim', $f);
            [$sec, $n] = array_map('intval', explode('.', $stt));
            $group = GROUP_SECTION_2;
            if ($sec === 1) {
                $group = '';
                foreach ($gs as $g) {
                    if ($n >= (int)$g[1] && $n <= (int)$g[2]) {
                        $group = $g[3];
                        break;
                    }
                }
                if ($group === '') {
                    throw new RuntimeException("Dòng $stt không thuộc nhóm nào trong GROUPS1");
                }
            }
            $rows[] = [
                'stt' => $stt, 'ten' => $ten, 'code' => $code,
                'sn' => strtoupper($sn) === 'N/A' ? '' : $sn,
                'group' => $group,
            ];
        }
    }
    return $rows;
}

function normalize(string $s): string
{
    return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $s)));
}

function fitLength(string $value, int $max): string
{
    return ($max > 0 && strlen($value) > $max) ? mb_strcut($value, 0, $max) : $value;
}

// ---------------------------------------------------------------- db helpers
function findMadv(PDO $db, string $tendv, string $override): string
{
    if ($override !== '') {
        return $override;
    }
    $target = normalize($tendv);
    foreach ($db->query('SELECT madv, tendv FROM donvi_iso')->fetchAll() as $dv) {
        $name = (string)$dv['tendv'];
        if (normalize($name) === $target || normalize(mb_convert_encoding($name, 'UTF-8', 'ISO-8859-1')) === $target) {
            return (string)$dv['madv'];
        }
    }
    throw new RuntimeException("Không tìm thấy đơn vị \"$tendv\" trong donvi_iso.");
}

function columnLength(PDO $db, string $table, string $column): int
{
    $stmt = $db->prepare('SELECT CHARACTER_MAXIMUM_LENGTH FROM INFORMATION_SCHEMA.COLUMNS
                          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?');
    $stmt->execute([$table, $column]);
    return (int)($stmt->fetchColumn() ?: 0);
}

// ---------------------------------------------------------------- update
/**
 * @param array{apply: bool, madv-tv: string, html: string} $opts
 * @return array{head: string[], summary: string[], rows: array<int, array>}
 */
function runUpdate(array $opts): array
{
    $rows = parseHtml($opts['html']);
    $apply = (bool)$opts['apply'];

    $db = getDBConnection();
    $db->exec('SET NAMES latin1');
    $madv = findMadv($db, UNIT_TV, (string)$opts['madv-tv']);

    $len = [];
    foreach (['mavt', 'tenvt', 'somay', 'homay'] as $c) {
        $len[$c] = columnLength($db, 'thietbi_iso', $c);
    }

    $cols = 'stt, mavt, tenvt, somay, homay, madv';
    $findDevice = $db->prepare("SELECT $cols FROM thietbi_iso WHERE mavt = ? AND somay = ? AND model = ?");
    $findByMavt = $db->prepare("SELECT $cols FROM thietbi_iso WHERE mavt = ? ORDER BY stt");
    $stmt = $db->prepare("SELECT $cols FROM thietbi_iso WHERE madv = ? ORDER BY stt");
    $stmt->execute([$madv]);
    $unitDevices = $stmt->fetchAll();

    $matched = [];
    $found = [];

    // Lượt 1: khóa mavt + somay + model như import
    foreach ($rows as $i => $r) {
        $tenvt = $r['ten'];
        if ($r['sn'] !== '' && mb_stripos($tenvt, $r['sn']) === false) {
            $tenvt .= ' ' . $r['sn'];
        }
        $tenvt = fitLength($tenvt, $len['tenvt']);
        $somay = fitLength($r['sn'], $len['somay']);

        $base = $r['code'] !== '' ? $r['code'] : ($r['sn'] !== '' ? $r['sn'] : $r['ten']);
        $suffix = '-' . $r['stt'];
        $mavtPlain = strlen($base) > $len['mavt'] && $len['mavt'] > 0
            ? mb_strcut($base, 0, $len['mavt'] - strlen($suffix)) . $suffix
            : $base;
        $mavtSuffixed = ($len['mavt'] > 0 ? mb_strcut($base, 0, $len['mavt'] - strlen($suffix)) : $base) . $suffix;

        $device = null;
        foreach (array_unique([$mavtPlain, $mavtSuffixed]) as $key) {
            $findDevice->execute([$key, $somay, '']);
            $cand = $findDevice->fetch();
            if ($cand && $cand['tenvt'] === $tenvt) {
                $device = $cand;
                break;
            }
            $device ??= $cand ?: null;
        }
        if ($device) {
            $matched[(int)$device['stt']] = true;
        }
        $found[$i] = ['tenvt' => $tenvt, 'device' => $device, 'how' => $device ? 'khóa mavt+S/N' : '', 'skip' => ''];
    }

    // Lượt 2: mã tài sản = mavt
    foreach ($rows as $i => $r) {
        if ($found[$i]['device'] || $r['code'] === '') {
            continue;
        }
        $findByMavt->execute([$r['code']]);
        $cands = array_values(array_filter($findByMavt->fetchAll(), fn($d) => !isset($matched[(int)$d['stt']])));
        $sameName = array_values(array_filter($cands, fn($d) => $d['tenvt'] === $found[$i]['tenvt']));
        $pick = count($sameName) === 1 ? $sameName[0] : (count($cands) === 1 ? $cands[0] : null);
        if ($pick) {
            $found[$i]['device'] = $pick;
            $found[$i]['how'] = 'mã tài sản = mavt';
            $matched[(int)$pick['stt']] = true;
        } elseif ($cands) {
            $found[$i]['skip'] = 'trùng mã: mavt trùng ở nhiều thiết bị (stt: ' . implode(',', array_column($cands, 'stt')) . ')';
        }
    }

    // Lượt 3: dòng không có S/N -> khớp 1-1 theo tên
    $groups = [];
    foreach ($rows as $i => $r) {
        if (!$found[$i]['device'] && $found[$i]['skip'] === '' && $r['sn'] === '') {
            $groups[normalize($r['ten'])][] = $i;
        }
    }
    foreach ($groups as $name => $idxs) {
        $cands = array_values(array_filter(
            $unitDevices,
            fn($d) => !isset($matched[(int)$d['stt']]) && trim((string)$d['somay']) === '' && normalize((string)$d['tenvt']) === $name
        ));
        if (!$cands) {
            continue;
        }
        if (count($idxs) === 1 && count($cands) === 1) {
            $found[$idxs[0]]['device'] = $cands[0];
            $found[$idxs[0]]['how'] = 'tên (không có S/N)';
            $matched[(int)$cands[0]['stt']] = true;
        } else {
            $msg = 'trùng tên: html ' . count($idxs) . ' dòng, DB ' . count($cands) . ' thiết bị (stt: ' . implode(',', array_column($cands, 'stt')) . ')';
            foreach ($idxs as $i) {
                $found[$i]['skip'] = $msg;
            }
        }
    }

    // Cập nhật
    $update = $db->prepare('UPDATE thietbi_iso SET homay = ? WHERE stt = ?');
    $count = ['updated' => 0, 'same' => 0, 'skipped' => 0];
    $out = [];

    $db->beginTransaction();
    try {
        foreach ($rows as $i => $r) {
            $device = $found[$i]['device'];
            $homay = fitLength($r['group'], $len['homay']);
            $result = '';
            $stt = '';
            $old = '';

            if (!$device) {
                $result = 'BỎ QUA: ' . ($found[$i]['skip'] !== '' ? $found[$i]['skip'] : 'không tìm thấy thiết bị');
            } elseif ((string)$device['madv'] !== $madv) {
                $stt = (string)$device['stt'];
                $old = (string)$device['homay'];
                $result = "BỎ QUA: thiết bị thuộc đơn vị khác (madv={$device['madv']})";
            } else {
                $stt = (string)$device['stt'];
                $old = (string)$device['homay'];
                if ($old === $homay) {
                    $count['same']++;
                    $result = 'đã đúng';
                } else {
                    if ($apply) {
                        $update->execute([$homay, (int)$device['stt']]);
                    }
                    $count['updated']++;
                    $result = ($apply ? 'đã cập nhật' : 'sẽ cập nhật') . ' (ghép theo ' . $found[$i]['how'] . ')';
                }
            }
            if (str_starts_with($result, 'BỎ QUA')) {
                $count['skipped']++;
            }
            $out[] = [$r['stt'], $r['ten'], $stt, $old, $homay, $result];
        }
        $apply ? $db->commit() : $db->rollBack();
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $e;
    }

    return [
        'head' => ['STT (html)', 'Tên', 'thietbi_iso.stt', 'homay cũ (DB)', 'homay mới', 'Kết quả'],
        'summary' => [
            ($apply ? '=== GHI DỮ LIỆU ===' : '=== CHẠY THỬ (không ghi DB) ==='),
            "madv Đội Thử vỉa: $madv | Tổng dòng html: " . count($rows)
                . " | cập nhật: {$count['updated']}, đã đúng: {$count['same']}, bỏ qua: {$count['skipped']}",
            $apply ? 'ĐÃ GHI VÀO DB. Hãy xóa file update_homay_thuvia_2026.php khỏi hosting.' : 'Chưa ghi gì vào DB.',
        ],
        'rows' => $out,
    ];
}

// ---------------------------------------------------------------- CLI
if ($isCli) {
    $opts = ['apply' => false, 'html' => DEFAULT_HTML, 'madv-tv' => ''];
    foreach (array_slice($argv, 1) as $arg) {
        if ($arg === '--apply') {
            $opts['apply'] = true;
        } elseif (preg_match('/^--(html|madv-tv)=(.+)$/', $arg, $m)) {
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
if (empty($_SESSION['update_homay_csrf'])) {
    $_SESSION['update_homay_csrf'] = bin2hex(random_bytes(16));
}

$result = null;
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!hash_equals($_SESSION['update_homay_csrf'], (string)($_POST['csrf'] ?? ''))) {
            throw new RuntimeException('Phiên không hợp lệ, hãy tải lại trang.');
        }
        set_time_limit(180);

        $html = '';
        if (isset($_FILES['html_file']) && $_FILES['html_file']['error'] === UPLOAD_ERR_OK) {
            $html = (string)file_get_contents($_FILES['html_file']['tmp_name']);
        } elseif (is_file(DEFAULT_HTML)) {
            $html = (string)file_get_contents(DEFAULT_HTML);
        } else {
            throw new RuntimeException('Không thấy html/kehoach_baotri_baoduong_2026_doi_thuvia.html trên hosting. Hãy chọn file để tải lên.');
        }
        $result = runUpdate([
            'apply' => ($_POST['mode'] ?? '') === 'apply',
            'madv-tv' => trim((string)($_POST['madv_tv'] ?? '')),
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
  <title>Cập nhật họ máy (homay) - Đội Thử vỉa</title>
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
  <h1>Cập nhật họ máy (homay) thiết bị - Đội Thử vỉa</h1>
  <p class="note">Nguồn: tên nhóm trong html/kehoach_baotri_baoduong_2026_doi_thuvia.html (mục 1) và "<?= $h(GROUP_SECTION_2) ?>" (mục 2). Chỉ cập nhật cột homay của thietbi_iso.
     Hãy bấm "Chạy thử" trước để xem kết quả.</p>

  <?php if ($error !== ''): ?><div class="err"><?= $h($error) ?></div><?php endif; ?>

  <form method="post" enctype="multipart/form-data">
    <input type="hidden" name="csrf" value="<?= $h($_SESSION['update_homay_csrf']) ?>">
    <label for="html_file">File HTML (chỉ cần nếu hosting chưa có thư mục html/)</label>
    <input type="file" id="html_file" name="html_file" accept=".html,.htm">
    <label for="madv_tv">Mã đơn vị Đội Thử vỉa (để trống = tự tra theo tên trong donvi_iso)</label>
    <input type="text" id="madv_tv" name="madv_tv" value="<?= $h((string)($_POST['madv_tv'] ?? '')) ?>">
    <p>
      <button class="preview" type="submit" name="mode" value="preview">Chạy thử</button>
      <button class="apply" type="submit" name="mode" value="apply"
              onclick="return confirm('Ghi homay vào DB? Bạn đã xem kết quả chạy thử chưa?');">Ghi vào DB</button>
    </p>
  </form>

  <?php if ($result !== null): ?>
    <pre><?= $h(implode("\n", $result['summary'])) ?></pre>
    <div class="tbl"><table>
      <thead><tr><?php foreach ($result['head'] as $col): ?><th><?= $h($col) ?></th><?php endforeach; ?></tr></thead>
      <tbody>
        <?php foreach ($result['rows'] as $row): ?>
          <?php $cls = str_starts_with($row[5], 'BỎ QUA') ? 'skip' : ($row[5] === 'đã đúng' ? 'ok' : 'chg'); ?>
          <tr><?php foreach ($row as $i => $cell): ?><td<?= $i === 5 ? ' class="' . $cls . '"' : '' ?>><?= $h((string)$cell) ?></td><?php endforeach; ?></tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
  <?php endif; ?>
</main>
</body>
</html>
