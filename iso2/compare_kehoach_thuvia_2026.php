<?php
declare(strict_types=1);

/**
 * So sánh dữ liệu html/kehoach_baotri_baoduong_2026_doi_thuvia.html với database (CHỈ ĐỌC, không ghi gì):
 *   1. thietbi_iso                        (thiết bị của đơn vị "Đội Thử vỉa")
 *   2. ke_hoach_bao_duong_dinh_ky_iso     (kế hoạch bảo dưỡng của năm chọn)
 *
 * Quy tắc đối chiếu giống import_kehoach_thuvia_2026.php (mavt = Mã tài sản -> S/N -> tên, somay = S/N, model = '',
 * TP lưu thành TO, Đội TV -> TV).
 *
 * Trạng thái mỗi dòng html:
 *   OK            : thiết bị + kế hoạch đều có và khớp
 *   THIẾU TB      : không thấy thiết bị trong thietbi_iso
 *   THIẾU KH      : có thiết bị nhưng chưa có dòng kế hoạch của năm đó
 *   Dòng có mã tài sản nhưng không khớp khóa sẽ được khớp theo mã tài sản = thietbi_iso.mavt (không xét S/N, model, đơn vị;
 *   ưu tiên thiết bị cùng tên). Khớp được thì báo "khớp theo mã tài sản = mavt" (trạng thái KHÁC) kèm các cột lệch (somay, madv...).
 *   TRÙNG MÃ      : mã tài sản trùng mavt ở nhiều thiết bị DB chưa khớp, không chọn được theo tên -> đối chiếu thủ công
 *   TRÙNG TÊN     : dòng không có S/N, không khớp khóa/mã, nhưng DB có thiết bị cùng tên (cũng không có S/N) mà số dòng html
 *                   và số thiết bị DB chưa khớp không phải 1-1 -> không tự ghép, cần đối chiếu thủ công
 *   Dòng không có S/N khớp 1-1 theo tên (dù mavt khác) được ghép và báo "khớp theo tên" ở cột chi tiết (trạng thái KHÁC).
 *   KHÁC          : có đủ nhưng khác dữ liệu (liệt kê chi tiết cột nào)
 * Ngoài ra liệt kê các thiết bị / kế hoạch của Đội Thử vỉa có trong DB nhưng không có trong html.
 *
 * Chạy trên hosting: đăng nhập admin rồi mở /iso2/compare_kehoach_thuvia_2026.php
 * Chạy bằng dòng lệnh: php compare_kehoach_thuvia_2026.php [--nam=2026] [--html=<file>] [--madv-tv=<madv>] [--all]
 *   (--all: in cả dòng OK; mặc định chỉ in dòng có chênh lệch)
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
        exit('Chỉ admin mới được chạy so sánh này.');
    }
    header('Content-Type: text/html; charset=UTF-8');
}

mb_internal_encoding('UTF-8');

const UNIT_TV = 'Đội Thử vỉa';
const DEFAULT_HTML = __DIR__ . '/html/kehoach_baotri_baoduong_2026_doi_thuvia.html';
const EXEC_LABELS = ['a' => ['Đội TV', 'XSCTBĐVL'], 'b' => ['XSCTBĐVL', 'Đội TV'], 'd' => ['Dịch vụ', '']];

// ---------------------------------------------------------------- parse html
function parseHtml(string $html): array
{
    $quarterOf = [];
    if (!preg_match('/const QUARTERS = \{(.*?)\n\};/s', $html, $block)) {
        throw new RuntimeException('Không đọc được khối QUARTERS trong file html');
    }
    preg_match_all('/(\d):\s*\[(.*?)\]/s', $block[1], $qs, PREG_SET_ORDER);
    foreach ($qs as $q) {
        preg_match_all("/'([^']+)'/", $q[2], $items);
        foreach ($items[1] as $item) {
            [$from, $to] = array_pad(explode('-', $item), 2, null);
            [$sec, $a] = explode('.', $from);
            $b = $to !== null ? explode('.', $to)[1] : $a;
            for ($i = (int)$a; $i <= (int)$b; $i++) {
                $quarterOf["$sec.$i"] = (int)$q[1];
            }
        }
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
            [$stt, $ten, $code, $sn, $year, $ex, $type] = array_map('trim', $f);
            [$main, $aux] = EXEC_LABELS[$ex] ?? ['', ''];
            $rows[] = [
                'stt' => $stt, 'ten' => $ten, 'code' => $code,
                'sn' => strtoupper($sn) === 'N/A' ? '' : $sn,
                'year' => $year, 'main' => $main, 'aux' => $aux,
                'quarter' => $type !== '' ? ($quarterOf[$stt] ?? 0) : 0,
            ];
        }
    }
    return $rows;
}

function parseNgayKtsd(string $s): string
{
    if (preg_match('#^(\d{2})/(\d{2})/(\d{4})$#', $s, $m)) {
        return "$m[3]-$m[2]-$m[1]";
    }
    if (preg_match('/^(\d{4})/', $s, $m)) {
        return "$m[1]-01-01";
    }
    throw new RuntimeException("Không đọc được năm sản xuất: $s");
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

// ---------------------------------------------------------------- compare
/**
 * @param array{nam: int, madv-tv: string, html: string} $opts
 * @return array{head: string[], summary: string[], rows: array<int, array>, extra: array<int, array>}
 */
function runCompare(array $opts): array
{
    $rows = parseHtml($opts['html']);
    $nam = (int)$opts['nam'];

    $db = getDBConnection();
    $db->exec('SET NAMES latin1');
    $madv = findMadv($db, UNIT_TV, (string)$opts['madv-tv']);

    $len = [];
    foreach (['mavt', 'tenvt', 'somay', 'mamay'] as $c) {
        $len[$c] = columnLength($db, 'thietbi_iso', $c);
    }
    $planLen = [
        'ten_thietbi' => columnLength($db, 'ke_hoach_bao_duong_dinh_ky_iso', 'ten_thietbi'),
        'so_serial' => columnLength($db, 'ke_hoach_bao_duong_dinh_ky_iso', 'so_serial'),
    ];

    $findDevice = $db->prepare('SELECT stt, mavt, tenvt, somay, homay, madv, ngayktsd FROM thietbi_iso WHERE mavt = ? AND somay = ? AND model = ?');
    $findPlan = $db->prepare('SELECT * FROM ke_hoach_bao_duong_dinh_ky_iso WHERE nam = ? AND thietbi_id = ?');

    $stmt = $db->prepare('SELECT stt, mavt, tenvt, somay, homay, madv, ngayktsd FROM thietbi_iso WHERE madv = ? ORDER BY stt');
    $stmt->execute([$madv]);
    $unitDevices = $stmt->fetchAll();

    $matchedDevices = [];
    $matchedPlans = [];
    $out = [];
    $count = ['OK' => 0, 'THIẾU TB' => 0, 'THIẾU KH' => 0, 'KHÁC' => 0, 'TRÙNG TÊN' => 0, 'TRÙNG MÃ' => 0];

    // Lượt 1: khớp theo khóa (mavt + somay + model) như import
    $found = [];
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

        // Import thêm hậu tố STT khi trùng khóa với thiết bị khác -> thử cả hai khóa, ưu tiên khóa trùng tên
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
            $matchedDevices[(int)$device['stt']] = true;
        }
        $found[$i] = ['tenvt' => $tenvt, 'somay' => $somay, 'device' => $device, 'notes' => [], 'dup' => []];
    }

    // Lượt 1b: dòng có mã tài sản nhưng không khớp khóa -> khớp theo mã tài sản = mavt (bỏ qua S/N, model, đơn vị)
    $findByMavt = $db->prepare('SELECT stt, mavt, tenvt, somay, homay, madv, ngayktsd FROM thietbi_iso WHERE mavt = ? ORDER BY stt');
    foreach ($rows as $i => $r) {
        if ($found[$i]['device'] || $r['code'] === '') {
            continue;
        }
        $findByMavt->execute([$r['code']]);
        $cands = array_values(array_filter($findByMavt->fetchAll(), fn($d) => !isset($matchedDevices[(int)$d['stt']])));
        $sameName = array_values(array_filter($cands, fn($d) => $d['tenvt'] === $found[$i]['tenvt']));
        $pick = count($sameName) === 1 ? $sameName[0] : (count($cands) === 1 ? $cands[0] : null);
        if ($pick) {
            $found[$i]['device'] = $pick;
            $found[$i]['notes'][] = 'khớp theo mã tài sản = mavt';
            $matchedDevices[(int)$pick['stt']] = true;
        } elseif ($cands) {
            $found[$i]['dup'] = ['TRÙNG MÃ', 'mã tài sản = mavt trùng ở ' . count($cands) . ' thiết bị DB chưa khớp (thietbi_iso.stt: '
                . implode(',', array_column($cands, 'stt')) . ') - cần đối chiếu thủ công'];
        }
    }

    // Lượt 2: dòng không có S/N và không khớp khóa -> thử khớp theo tên với thiết bị chưa được khớp (cũng không có S/N)
    $groups = [];
    foreach ($rows as $i => $r) {
        if (!$found[$i]['device'] && !$found[$i]['dup'] && $r['sn'] === '') {
            $groups[normalize($r['ten'])][] = $i;
        }
    }
    foreach ($groups as $name => $idxs) {
        $cands = array_values(array_filter(
            $unitDevices,
            fn($d) => !isset($matchedDevices[(int)$d['stt']]) && trim((string)$d['somay']) === '' && normalize((string)$d['tenvt']) === $name
        ));
        if (!$cands) {
            continue;
        }
        if (count($idxs) === 1 && count($cands) === 1) {
            $found[$idxs[0]]['device'] = $cands[0];
            $found[$idxs[0]]['notes'][] = 'khớp theo tên (không có S/N)';
            if (normalize((string)$cands[0]['mavt']) !== normalize($rows[$idxs[0]]['code'])) {
                $found[$idxs[0]]['notes'][] = "thietbi_iso.mavt: html=\"{$rows[$idxs[0]]['code']}\" | db=\"{$cands[0]['mavt']}\"";
            }
            $matchedDevices[(int)$cands[0]['stt']] = true;
        } else {
            $msg = 'trùng tên, không có S/N: html có ' . count($idxs) . ' dòng, DB có ' . count($cands)
                . ' thiết bị chưa khớp (thietbi_iso.stt: ' . implode(',', array_column($cands, 'stt')) . ') - cần đối chiếu thủ công';
            foreach ($idxs as $i) {
                $found[$i]['dup'] = ['TRÙNG TÊN', $msg];
            }
        }
    }

    foreach ($rows as $i => $r) {
        $tenvt = $found[$i]['tenvt'];
        $somay = $found[$i]['somay'];
        $device = $found[$i]['device'];
        $diffs = $found[$i]['notes'];
        $status = 'OK';
        $planRow = null;

        if ($found[$i]['dup']) {
            [$status, $msg] = $found[$i]['dup'];
            $diffs[] = $msg;
        } elseif (!$device) {
            $status = 'THIẾU TB';
        } else {
            if ((string)$device['madv'] !== $madv) {
                $diffs[] = "thietbi_iso.madv: html={$madv} | db={$device['madv']}";
            }
            if ((string)$device['somay'] !== $somay) {
                $diffs[] = "thietbi_iso.somay: html=\"{$somay}\" | db=\"{$device['somay']}\"";
            }
            if ($device['tenvt'] !== $tenvt) {
                $diffs[] = "thietbi_iso.tenvt: html=\"{$tenvt}\" | db=\"{$device['tenvt']}\"";
            }
            $ngay = parseNgayKtsd($r['year']);
            if (substr((string)$device['ngayktsd'], 0, 10) !== $ngay) {
                $diffs[] = "thietbi_iso.ngayktsd: html={$ngay} | db={$device['ngayktsd']}";
            }

            $findPlan->execute([$nam, (int)$device['stt']]);
            $planRow = $findPlan->fetch();
            if (!$planRow) {
                $status = 'THIẾU KH';
            } else {
                $matchedPlans[(int)$planRow['id']] = true;
                $qui = ['', '', '', ''];
                if ($r['quarter'] >= 1 && $r['quarter'] <= 4) {
                    $qui[$r['quarter'] - 1] = 'TO';
                }
                $label = fn(string $v): string => $v === 'Đội TV' ? 'TV' : $v;
                $expect = [
                    'ten_thietbi' => fitLength($tenvt, $planLen['ten_thietbi']),
                    'so_serial' => fitLength($somay, $planLen['so_serial']),
                    'qui_1' => $qui[0], 'qui_2' => $qui[1], 'qui_3' => $qui[2], 'qui_4' => $qui[3],
                    'donvi_lam_chinh' => $label($r['main']), 'donvi_lam_phu' => $label($r['aux']),
                ];
                foreach ($expect as $col => $val) {
                    $dbVal = (string)($planRow[$col] ?? '');
                    if ($dbVal !== $val) {
                        $diffs[] = "ke_hoach.$col: html=\"$val\" | db=\"$dbVal\"";
                    }
                }
            }
        }

        if ($status === 'OK' && $diffs) {
            $status = 'KHÁC';
        }
        $count[$status]++;
        $out[] = [
            $r['stt'], $r['ten'], $r['sn'], $status,
            $device ? (string)$device['stt'] : '', $planRow ? (string)$planRow['id'] : '',
            $device ? (string)$device['homay'] : '',
            implode('; ', $diffs),
        ];
    }

    // Có trong DB (Đội Thử vỉa) nhưng không có trong html
    $extra = [];
    foreach ($unitDevices as $d) {
        if (!isset($matchedDevices[(int)$d['stt']])) {
            $extra[] = ['Thiết bị', (string)$d['stt'], (string)$d['mavt'], (string)$d['tenvt'], (string)$d['somay'], (string)$d['homay']];
        }
    }
    $stmt = $db->prepare('SELECT p.id, p.thietbi_id, p.ten_thietbi, p.so_serial, t.homay
                          FROM ke_hoach_bao_duong_dinh_ky_iso p
                          JOIN thietbi_iso t ON t.stt = p.thietbi_id
                          WHERE p.nam = ? AND t.madv = ? ORDER BY p.id');
    $stmt->execute([$nam, $madv]);
    foreach ($stmt->fetchAll() as $p) {
        if (!isset($matchedPlans[(int)$p['id']])) {
            $extra[] = ['Kế hoạch', (string)$p['id'], 'thietbi_id=' . $p['thietbi_id'], (string)$p['ten_thietbi'], (string)$p['so_serial'], (string)$p['homay']];
        }
    }

    $summary = [
        "Năm kế hoạch: $nam | madv Đội Thử vỉa: $madv",
        'Tổng dòng html: ' . count($rows) . " | OK: {$count['OK']}, KHÁC: {$count['KHÁC']}, TRÙNG TÊN: {$count['TRÙNG TÊN']}, TRÙNG MÃ: {$count['TRÙNG MÃ']}, THIẾU TB: {$count['THIẾU TB']}, THIẾU KH: {$count['THIẾU KH']}",
        'Có trong DB nhưng không có trong html: ' . count($extra) . ' (thiết bị/kế hoạch)',
    ];
    return [
        'head' => ['STT (html)', 'Tên', 'S/N', 'Trạng thái', 'thietbi_iso.stt', 'kế hoạch.id', 'homay (DB)', 'Chi tiết khác biệt'],
        'extra_head' => ['Loại', 'id/stt', 'mavt / liên kết', 'Tên', 'S/N', 'homay (DB)'],
        'summary' => $summary,
        'rows' => $out,
        'extra' => $extra,
    ];
}

// ---------------------------------------------------------------- CLI
if ($isCli) {
    $opts = ['html' => DEFAULT_HTML, 'nam' => 2026, 'madv-tv' => ''];
    $showAll = false;
    foreach (array_slice($argv, 1) as $arg) {
        if ($arg === '--all') {
            $showAll = true;
        } elseif (preg_match('/^--(html|nam|madv-tv)=(.+)$/', $arg, $m)) {
            $opts[$m[1]] = $m[1] === 'nam' ? (int)$m[2] : $m[2];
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
        $res = runCompare($opts);
        echo implode("\n", $res['summary']), "\n\n", implode("\t", $res['head']), "\n";
        foreach ($res['rows'] as $row) {
            if ($showAll || $row[3] !== 'OK') {
                echo implode("\t", $row), "\n";
            }
        }
        if ($res['extra']) {
            echo "\n--- Có trong DB, không có trong html ---\n", implode("\t", $res['extra_head']), "\n";
            foreach ($res['extra'] as $row) {
                echo implode("\t", $row), "\n";
            }
        }
    } catch (Throwable $e) {
        fwrite(STDERR, 'Lỗi: ' . $e->getMessage() . "\n");
        exit(1);
    }
    exit(0);
}

// ---------------------------------------------------------------- Web
$h = fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
if (empty($_SESSION['compare_thuvia_csrf'])) {
    $_SESSION['compare_thuvia_csrf'] = bin2hex(random_bytes(16));
}

$result = null;
$error = '';
$showAll = isset($_POST['show_all']);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!hash_equals($_SESSION['compare_thuvia_csrf'], (string)($_POST['csrf'] ?? ''))) {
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

        $nam = (int)($_POST['nam'] ?? 2026);
        if ($nam < 2000 || $nam > 2100) {
            throw new RuntimeException('Năm không hợp lệ.');
        }
        $result = runCompare([
            'nam' => $nam,
            'madv-tv' => trim((string)($_POST['madv_tv'] ?? '')),
            'html' => $html,
        ]);
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}
$statusClass = ['OK' => 'ok', 'KHÁC' => 'diff', 'TRÙNG TÊN' => 'diff', 'TRÙNG MÃ' => 'diff', 'THIẾU TB' => 'miss', 'THIẾU KH' => 'miss'];
?>
<!DOCTYPE html>
<html lang="vi">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>So sánh kế hoạch bảo dưỡng 2026 - Đội Thử vỉa</title>
  <style>
    body { font-family: "Segoe UI", Arial, sans-serif; background: #f1f5f9; color: #1e293b; margin: 0; padding: 24px 16px; }
    main { max-width: 98vw; margin: 0 auto; background: #fff; padding: 20px 24px; border-radius: 10px; border: 1px solid #e2e8f0; }
    h1 { margin-top: 0; font-size: 1.3rem; color: #312e81; }
    h2 { font-size: 1.05rem; color: #4338ca; margin: 20px 0 4px; }
    label { display: block; margin: 12px 0 4px; font-weight: 600; }
    input[type=number], input[type=text] { padding: 6px 10px; border: 1px solid #cbd5e1; border-radius: 6px; }
    button { padding: 8px 18px; border: 0; border-radius: 6px; color: #fff; background: #4338ca; font-weight: 600; cursor: pointer; }
    pre { background: #0f172a; color: #e2e8f0; padding: 14px; border-radius: 8px; overflow-x: auto; font-size: .85rem; line-height: 1.5; }
    .err { padding: 10px 14px; background: #fef2f2; border-left: 4px solid #dc2626; color: #991b1b; margin: 12px 0; }
    .note { color: #475569; font-size: .9rem; }
    .tbl { overflow-x: auto; margin: 12px 0; }
    table { border-collapse: collapse; font-size: .8rem; }
    th, td { border: 1px solid #cbd5e1; padding: 4px 8px; text-align: left; vertical-align: top; }
    th { background: #e0e7ff; color: #312e81; position: sticky; top: 0; }
    td.ok { background: #dcfce7; } td.diff { background: #fef9c3; } td.miss { background: #fee2e2; }
  </style>
</head>
<body>
<main>
  <h1>So sánh html &harr; database - Đội Thử vỉa</h1>
  <p class="note">Chỉ đọc, không ghi DB. Đối chiếu html/kehoach_baotri_baoduong_2026_doi_thuvia.html với thietbi_iso và ke_hoach_bao_duong_dinh_ky_iso.</p>

  <?php if ($error !== ''): ?><div class="err"><?= $h($error) ?></div><?php endif; ?>

  <form method="post" enctype="multipart/form-data">
    <input type="hidden" name="csrf" value="<?= $h($_SESSION['compare_thuvia_csrf']) ?>">
    <label for="nam">Năm kế hoạch</label>
    <input type="number" id="nam" name="nam" value="<?= $h((string)($_POST['nam'] ?? 2026)) ?>">
    <label for="html_file">File HTML (chỉ cần nếu hosting chưa có thư mục html/)</label>
    <input type="file" id="html_file" name="html_file" accept=".html,.htm">
    <label for="madv_tv">Mã đơn vị Đội Thử vỉa (để trống = tự tra theo tên trong donvi_iso)</label>
    <input type="text" id="madv_tv" name="madv_tv" value="<?= $h((string)($_POST['madv_tv'] ?? '')) ?>">
    <label><input type="checkbox" name="show_all" value="1"<?= $showAll ? ' checked' : '' ?>> Hiện cả dòng khớp (OK)</label>
    <p><button type="submit">So sánh</button></p>
  </form>

  <?php if ($result !== null): ?>
    <pre><?= $h(implode("\n", $result['summary'])) ?></pre>
    <h2>Dòng html đối chiếu với DB</h2>
    <div class="tbl"><table>
      <thead><tr><?php foreach ($result['head'] as $col): ?><th><?= $h($col) ?></th><?php endforeach; ?></tr></thead>
      <tbody>
        <?php foreach ($result['rows'] as $row): ?>
          <?php if (!$showAll && $row[3] === 'OK') { continue; } ?>
          <tr><?php foreach ($row as $i => $cell): ?><td<?= $i === 3 ? ' class="' . $statusClass[$row[3]] . '"' : '' ?>><?= $h((string)$cell) ?></td><?php endforeach; ?></tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php if ($result['extra']): ?>
      <h2>Có trong DB (Đội Thử vỉa) nhưng không có trong html</h2>
      <div class="tbl"><table>
        <thead><tr><?php foreach ($result['extra_head'] as $col): ?><th><?= $h($col) ?></th><?php endforeach; ?></tr></thead>
        <tbody>
          <?php foreach ($result['extra'] as $row): ?>
            <tr><?php foreach ($row as $cell): ?><td><?= $h((string)$cell) ?></td><?php endforeach; ?></tr>
          <?php endforeach; ?>
        </tbody>
      </table></div>
    <?php endif; ?>
  <?php endif; ?>
</main>
</body>
</html>
