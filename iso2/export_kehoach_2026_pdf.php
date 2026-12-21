<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

error_reporting(0);
ini_set('display_errors', '0');

require_once __DIR__ . '/config/constants.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/permissions.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/kehoach_nam.php';
require_once __DIR__ . '/includes/loai_thietbi.php';
require_once __DIR__ . '/libs/tcpdf/tcpdf.php';

requireAuth();

$teamMode = !empty($_GET['doi']);
if ($teamMode) {
    if (!hasPermission('kehoach_kiemdinh_doi.view') && !hasAdminAccount()) {
        die('Không có quyền xem kế hoạch của Đội');
    }
} elseif (!hasPermission('kehoach_kiemdinh.export')) {
    die('Không có quyền xuất file');
}

$db = getDBConnection();
$nam = kehoachResolveYear($_GET['nam'] ?? null, kehoachPlanYears($db));
$search = trim((string)($_GET['search'] ?? ''));
$loaitb = trim((string)($_GET['loaitb'] ?? ''));
$bophansh = trim((string)($_GET['bophansh'] ?? ''));
$kehoachFilter = trim((string)($_GET['kehoach'] ?? ''));
$sortOrder = in_array($_GET['sort'] ?? '', ['default', 'doith', 'quarter', 'mavattu'], true)
    ? $_GET['sort']
    : 'default';

$teamScope = null;
if ($teamMode && !hasAdminAccount()) {
    $stmtMadv = $db->prepare("SELECT madv FROM users WHERE stt = :stt LIMIT 1");
    $stmtMadv->execute([':stt' => $_SESSION['user_id'] ?? 0]);
    $teamScope = kehoachTeamScope((string)($stmtMadv->fetchColumn() ?: ''));
    if (!$teamScope) {
        die('Tài khoản chưa được gán bộ phận');
    }
}

$where = ['1=1'];
$params = [];

if ($search !== '') {
    $where[] = "(t.mavattu LIKE :search OR t.tenthietbi LIKE :search2 OR t.somay LIKE :search3)";
    $params[':search'] = "%$search%";
    $params[':search2'] = "%$search%";
    $params[':search3'] = "%$search%";
}
if ($loaitb === '1-5') {
    $where[] = "COALESCE(TRIM(t.loaitb), '') <> '6'";
} elseif ($loaitb !== '') {
    $where[] = "t.loaitb = :loaitb";
    $params[':loaitb'] = $loaitb;
}

if ($teamScope !== null) {
    foreach ($teamScope as $i => $value) {
        $placeholders[] = ':team_scope' . $i;
        $params[':team_scope' . $i] = $value;
    }
    $where[] = 'UPPER(TRIM(t.bophansh)) IN (' . implode(',', $placeholders) . ')';
} elseif ($bophansh === '__dvl_tonghop__') {
    $where[] = "UPPER(TRIM(t.bophansh)) IN ('TH','CNC','DVLTH','ĐVLTH')";
} elseif ($bophansh === '__xdt_xck__') {
    $where[] = "UPPER(TRIM(t.bophansh)) IN ('XDT','XCK')";
} elseif ($bophansh !== '') {
    $values = kehoachBoPhanMatchValues($bophansh);
    foreach ($values as $i => $value) {
        $placeholders[] = ':bophansh' . $i;
        $params[':bophansh' . $i] = $value;
    }
    $where[] = 'UPPER(TRIM(t.bophansh)) IN (' . implode(',', $placeholders) . ')';
}

$having = '';
if ($kehoachFilter === 'co_chua_th') {
    $having = 'HAVING inspection_count = 0';
} elseif ($kehoachFilter === 'chua') {
    $having = 'HAVING COUNT(k.stt) = 0';
}

$orderBy = 'ORDER BY first_month ASC, t.loaitb ASC, t.tenthietbi ASC';
if ($sortOrder === 'quarter') {
    $orderBy = "ORDER BY CASE
        WHEN MIN(CAST(k.thang_thuchien AS UNSIGNED)) BETWEEN 1 AND 3 THEN 1
        WHEN MIN(CAST(k.thang_thuchien AS UNSIGNED)) BETWEEN 4 AND 6 THEN 2
        WHEN MIN(CAST(k.thang_thuchien AS UNSIGNED)) BETWEEN 7 AND 9 THEN 3
        WHEN MIN(CAST(k.thang_thuchien AS UNSIGNED)) BETWEEN 10 AND 12 THEN 4
        ELSE 5 END,
        MIN(CAST(k.thang_thuchien AS UNSIGNED)) ASC,
        t.loaitb ASC,
        t.tenthietbi ASC";
} elseif ($sortOrder === 'mavattu') {
    $orderBy = 'ORDER BY t.mavattu ASC, t.stt ASC';
} elseif ($sortOrder === 'doith') {
    $orderBy = 'ORDER BY t.stt ASC';
}

$sql = "SELECT t.*,
        GROUP_CONCAT(DISTINCT k.thang_thuchien ORDER BY k.thang_thuchien) AS thang_thuchien,
        GROUP_CONCAT(DISTINCT k.thang_dot2 ORDER BY k.thang_dot2) AS thang_dot2,
        MIN(CAST(k.thang_thuchien AS UNSIGNED)) AS first_month,
        MAX(k.donvi_thuchien) AS donvi_thuchien,
        GROUP_CONCAT(DISTINCT MONTH(h.ngayhc) ORDER BY MONTH(h.ngayhc)) AS inspected_months,
        COUNT(DISTINCT h.stt) AS inspection_count
        FROM thietbihckd_iso t
        INNER JOIN kehoach_kiemdinh_2026_iso k ON t.stt = k.stt AND k.nam_kehoach = " . (int)$nam . "
        LEFT JOIN hosohckd_iso h ON (h.thietbi_stt = t.stt
            OR (h.thietbi_stt IS NULL AND h.tenmay = t.mavattu))
            AND YEAR(h.ngayhc) = " . (int)$nam . "
        WHERE " . implode(' AND ', $where) . "
        GROUP BY t.stt
        " . $having . "
        " . $orderBy;

$stmt = $db->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

$loaiOptions = getLoaiThietBiOptions($db);
$groups = [];
foreach ($rows as $row) {
    $loai = trim((string)($row['loaitb'] ?? ''));
    $groups[$loai][] = $row;
}

$pdf = new TCPDF('L', 'mm', 'A4', true, 'UTF-8', false);
$pdf->SetCreator('ISO System');
$pdf->SetAuthor('ISO System');
$pdf->SetTitle('Kế hoạch hiệu chuẩn/kiểm định thiết bị năm ' . $nam);
$pdf->setPrintHeader(false);
$pdf->setPrintFooter(false);
$pdf->SetMargins(10, 8, 10);
$pdf->SetAutoPageBreak(true, 12);
$pdf->SetCellPadding(0);

$fontName = 'freeserif';
$pdf->AddPage();

$boPhanCode = $teamScope !== null
    ? (count($teamScope) > 1 ? '__dvl_tonghop__' : $teamScope[0])
    : $bophansh;
$boPhanLabel = kehoachPrintBoPhanLabel($boPhanCode);

$logo = __DIR__ . '/logo.jpg';
if (is_readable($logo)) {
    $pdf->Image($logo, 36, 12, 30, 0, '', '', '', false, 300);
}

$pdf->SetFont($fontName, 'B', 12);
$pdf->SetXY(75, 14);
$pdf->MultiCell(185, 6, "KẾ HOẠCH HIỆU CHUẨN/ KIỂM ĐỊNH THIẾT BỊ;\nKIỂM TRA MẪU CHUẨN/ VẬT CHUẨN, THIẾT BỊ ĐO LƯỜNG CHUYÊN DỤNG", 0, 'C');
$pdf->SetXY(75, 33);
$pdf->Cell(185, 6, 'NĂM ' . (int)$nam, 0, 1, 'C');

$pdf->SetFont($fontName, 'B', 10);
$pdf->SetXY(190, 39);
$pdf->Cell(70, 5, 'Phê duyệt', 0, 1, 'C');
$pdf->SetXY(190, 44);
$pdf->Cell(70, 5, 'Giám đốc XN Địa Vật Lý GK', 0, 1, 'C');
$pdf->SetXY(190, 66);
$pdf->Cell(70, 5, 'Phạm Hồng Khanh', 0, 1, 'C');

$pdf->SetFont($fontName, 'B', 10);
$pdf->SetXY(26, 55);
$pdf->Cell(120, 6, 'Bộ phận: ' . $boPhanLabel, 0, 1, 'L');

$colWidths = ['stt' => 5, 'ten' => 14.6, 'ky' => 9.3, 'somay' => 10.9, 'hang' => 9.1, 'noi' => 6.8, 'thang' => 3.03, 'chu' => 7.9];
$bodyCell = static function (string $col, string $html, string $bg = '') use ($colWidths): string {
    return '<td width="' . $colWidths[$col] . '%" align="center" valign="middle" style="font-size:9pt;"'
        . ($bg !== '' ? ' bgcolor="' . $bg . '"' : '') . '>' . $html . '</td>';
};
$thStyle = 'font-size:10pt;font-weight:bold;text-align:center;';

$tableHtml = '<table border="1" cellpadding="4" cellspacing="0" width="100%"><thead>'
    . '<tr>'
    . '<th rowspan="2" width="' . $colWidths['stt'] . '%" align="center" valign="middle" style="' . $thStyle . '"><br><br>STT</th>'
    . '<th rowspan="2" width="' . $colWidths['ten'] . '%" align="center" valign="middle" style="' . $thStyle . '"><br>Tên thiết bị, mẫu<br>chuẩn/vật chuẩn</th>'
    . '<th rowspan="2" width="' . $colWidths['ky'] . '%" align="center" valign="middle" style="' . $thStyle . '"><br>Ký<br>Mã hiệu</th>'
    . '<th rowspan="2" width="' . $colWidths['somay'] . '%" align="center" valign="middle" style="' . $thStyle . '"><br><br>Số máy</th>'
    . '<th rowspan="2" width="' . $colWidths['hang'] . '%" align="center" valign="middle" style="' . $thStyle . '"><br>Nước/<br>Hãng SX</th>'
    . '<th rowspan="2" width="' . $colWidths['noi'] . '%" align="center" valign="middle" style="' . $thStyle . '">Nơi<br>thực<br>hiện</th>'
    . '<th colspan="12" width="' . (12 * $colWidths['thang']) . '%" align="center" style="' . $thStyle . '">THÁNG</th>'
    . '<th rowspan="2" width="' . $colWidths['chu'] . '%" align="center" valign="middle" style="' . $thStyle . '"><br>Chủ sở<br>hữu</th>'
    . '</tr><tr>';
for ($month = 1; $month <= 12; $month++) {
    $tableHtml .= '<th width="' . $colWidths['thang'] . '%" align="center" style="' . $thStyle . 'font-size:9pt;">' . $month . '</th>';
}
$tableHtml .= '</tr></thead><tbody>';

$roman = ['I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII', 'XIII', 'XIV', 'XV'];
$groupIndex = 0;
foreach ($groups as $loai => $items) {
    $name = isset($loaiOptions[$loai]) ? (string)$loaiOptions[$loai] : ('Loại ' . $loai);
    $prefix = ($roman[$groupIndex] ?? (string)($groupIndex + 1)) . '. ';
    $tableHtml .= '<tr><td colspan="19" bgcolor="#d3d3d3" align="center" style="font-size:10pt;font-weight:bold;">' . htmlspecialchars($prefix . $name) . '</td></tr>';

    $stt = 1;
    foreach ($items as $row) {
        $plannedMonths = kehoachPrintMonths(array_merge(
            $row['thang_thuchien'] ? explode(',', $row['thang_thuchien']) : [],
            $row['thang_dot2'] ? explode(',', $row['thang_dot2']) : []
        ));

        $tableHtml .= '<tr nobr="true">'
            . $bodyCell('stt', (string)$stt++)
            . $bodyCell('ten', htmlspecialchars((string)($row['tenthietbi'] ?? '')))
            . $bodyCell('ky', htmlspecialchars((string)($row['tenviettat'] ?? '')))
            . $bodyCell('somay', htmlspecialchars((string)($row['somay'] ?? '')))
            . $bodyCell('hang', htmlspecialchars((string)($row['hangsx'] ?? '')))
            . $bodyCell('noi', htmlspecialchars((string)($row['donvi_thuchien'] ?? '')));
        for ($month = 1; $month <= 12; $month++) {
            $tableHtml .= $bodyCell('thang', '&nbsp;', isset($plannedMonths[$month]) ? '#d3d3d3' : '');
        }
        $tableHtml .= $bodyCell('chu', htmlspecialchars((string)($row['chusohuu'] ?? ''))) . '</tr>';
    }
    $groupIndex++;
}

if (!$groups) {
    $tableHtml .= '<tr><td colspan="19" align="center" style="font-size:10pt;">Không có thiết bị có kế hoạch phù hợp bộ lọc.</td></tr>';
}
$tableHtml .= '</tbody></table>';

$pdf->SetFont($fontName, '', 9);
$pdf->SetY(78);
$pdf->writeHTML($tableHtml, true, false, true, false, '');

$spacing = 2 * $pdf->getCellHeight($pdf->getFontSize());
if ($pdf->GetY() + $spacing + 38 > $pdf->getPageHeight() - 12) {
    $pdf->AddPage();
}
$pdf->Ln($spacing);
$footerY = $pdf->GetY();
$pdf->SetFont($fontName, '', 9);
$pdf->SetXY(10, $footerY);
$pdf->Cell(30, 5, 'Ghi chú:', 0, 0, 'L');
$pdf->SetFillColor(211, 211, 211);
$pdf->Rect(30, $footerY + 1, 6, 5, 'DF');
$pdf->SetXY(40, $footerY);
$pdf->Cell(45, 7, 'Kế hoạch', 0, 0, 'L');
$pdf->Rect(30, $footerY + 9, 6, 5, 'DF');
$pdf->SetXY(30, $footerY + 9);
$pdf->Cell(6, 5, 'X', 0, 0, 'C');
$pdf->SetXY(40, $footerY + 8);
$pdf->Cell(45, 7, 'Đã được thực hiện', 0, 0, 'L');

$pdf->SetFont($fontName, 'BI', 10);
$pdf->SetXY(90, $footerY);
$pdf->Cell(75, 5, 'Người lập kế hoạch', 0, 0, 'C');
$pdf->SetFont($fontName, '', 10);
$pdf->SetXY(90, $footerY + 5);
$pdf->Cell(75, 5, '(Ký, ghi rõ họ tên)', 0, 0, 'C');
$pdf->SetFont($fontName, 'I', 10);
$pdf->SetXY(190, $footerY);
$pdf->Cell(80, 5, 'Ngày     tháng     năm', 0, 0, 'C');
$pdf->SetFont($fontName, 'B', 10);
$pdf->SetXY(190, $footerY + 5);
$pdf->Cell(80, 5, 'Trưởng bộ phận sản xuất', 0, 0, 'C');
$pdf->SetFont($fontName, '', 10);
$pdf->SetXY(190, $footerY + 10);
$pdf->Cell(80, 5, '(Ký, ghi rõ họ tên)', 0, 0, 'C');

$pdf->SetFont($fontName, '', 9);
$pdf->SetXY(14, $footerY + 25);
$pdf->Cell(60, 5, 'BM.14.02', 0, 1, 'L');
$pdf->SetX(14);
$pdf->Cell(60, 5, '01/09/2026', 0, 1, 'L');

$pdf->Output('kehoach_kiem_dinh_' . $nam . '.pdf', 'I');
