<?php
declare(strict_types=1);

// Start session manually
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Disable error display
error_reporting(0);
ini_set('display_errors', '0');

// Simple logged in check
if (!isset($_SESSION['user_id'])) {
    die("Not logged in");
}

// Load dependencies
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/permissions.php';

requireAuth();

if (!hasPermission('kehoach_kiemdinh.export')) {
    if (isset($_GET['tam']) && $_GET['tam'] === '1') http_response_code(403);
    die('Không có quyền xuất file');
}

// Database connection
require_once __DIR__ . '/config/database.php';
$db = getDBConnection();
require_once __DIR__ . '/includes/kehoach_nam.php';
require_once __DIR__ . '/includes/loai_thietbi.php';
require_once __DIR__ . '/config/constants.php';
$nam = kehoachResolveYear($_GET['nam'] ?? null, kehoachPlanYears($db));

function kehoachIsKhacGroupName(string $name): bool
{
    $name = trim((string)preg_replace('/\A\s*(?:[IVXLCDM]+|\d+)\s*[.)]\s*/iu', '', trim($name)));
    $normalized = mb_strtolower($name, 'UTF-8');
    return in_array($normalized, ['khác', 'khac', 'loại khác', 'loai khac'], true);
}

// Lấy filters
$search = $_GET['search'] ?? '';
$loaitb = $_GET['loaitb'] ?? '';
$bophansh = $_GET['bophansh'] ?? '';
$kehoachFilter = $_GET['kehoach'] ?? '';
$sortOrder = in_array($_GET['sort'] ?? '', ['default', 'doith', 'quarter', 'mavattu'], true)
    ? $_GET['sort']
    : 'default';
$teamMode = !empty($_GET['doi']);

$stagedExport = isset($_GET['tam']) && $_GET['tam'] === '1';
if ($stagedExport) {
    if (!$teamMode || $nam !== 2027 || !hasPermission('kehoach_kiemdinh_doi.view')) {
        http_response_code(403);
        exit('Không có quyền xuất kế hoạch tạm này.');
    }
    require_once __DIR__ . '/includes/kehoach_doi_tam.php';
    $requestedUnit = keHoachDoiTamDonVi(null, is_string($bophansh) ? $bophansh : '');
    $scope = null;
    if (!hasAdminAccount()) {
        $stmt = $db->prepare('SELECT madv FROM users WHERE stt = ? LIMIT 1');
        $stmt->execute([$_SESSION['user_id']]);
        $scope = kehoachTeamScope((string)($stmt->fetchColumn() ?: ''));
    }
    $unit = keHoachDoiTamDonVi($scope, is_string($bophansh) ? $bophansh : '');
    if ($unit === null || $unit !== $requestedUnit) {
        http_response_code(403);
        exit('Không có quyền xuất kế hoạch tạm của bộ phận này.');
    }
    try {
        $stagedPlan = keHoachDoiTamTai($db, $unit);
    } catch (PDOException $e) {
        error_log('Không xuất được kế hoạch tạm ' . $unit . ': ' . $e->getMessage());
        http_response_code(500);
        exit('Không tải được kế hoạch tạm. Vui lòng kiểm tra nhật ký lỗi.');
    }
    if ($stagedPlan['file'] === false) {
        http_response_code(404);
        exit('Chưa có kế hoạch tạm của bộ phận này.');
    }
    $groups = [];
    $lastGroup = null;
    foreach ($stagedPlan['rows'] as $row) {
        $groupName = (string)($row['nhom'] ?? '');
        if ($lastGroup !== $groupName || !$groups) {
            $groups[] = ['name' => $groupName, 'items' => []];
            $lastGroup = $groupName;
        }
        $groups[count($groups) - 1]['items'][] = $row;
    }
    usort($groups, static function (array $a, array $b): int {
        $aKhac = kehoachIsKhacGroupName((string)$a['name']);
        $bKhac = kehoachIsKhacGroupName((string)$b['name']);
        return $aKhac === $bKhac ? 0 : ($aKhac ? 1 : -1);
    });
    $boPhanLabel = kehoachPrintBoPhanLabel($unit);
} else {
$where = ['1=1'];
$params = [];

if ($search !== '') {
    [$searchClause, $searchParams] = kehoachEquipmentSearch($search);
    $where[] = $searchClause;
    $params += $searchParams;
}

if ($loaitb === '1-5') {
    $where[] = "COALESCE(TRIM(t.loaitb), '') <> '6'";
} elseif ($loaitb) {
    $where[] = "t.loaitb = :loaitb";
    $params[':loaitb'] = $loaitb;
}

if ($bophansh === '__dvl_tonghop__') {
    $where[] = "t.bophansh IN ('CNC', 'TH', 'DVLTH', 'ĐVLTH')";
} elseif ($bophansh === '__xdt_xck__') {
    $where[] = "t.bophansh IN ('XDT', 'XCK')";
} elseif ($bophansh) {
    $bophanPlaceholders = [];
    foreach (kehoachBoPhanMatchValues($bophansh) as $i => $value) {
        $bophanPlaceholders[] = ':bophansh' . $i;
        $params[':bophansh' . $i] = $value;
    }
    $where[] = 't.bophansh IN (' . implode(',', $bophanPlaceholders) . ')';
}

$whereClause = implode(' AND ', $where);

if ($sortOrder === 'doith') {
    $orderByClause = 'ORDER BY t.stt';
} elseif ($sortOrder === 'quarter') {
    $firstMonthExpression = 'MIN(CAST(k.thang_thuchien AS UNSIGNED))';
    $orderByClause = "ORDER BY
        CASE
            WHEN $firstMonthExpression IS NULL THEN 5
            WHEN $firstMonthExpression BETWEEN 1 AND 3 THEN 1
            WHEN $firstMonthExpression BETWEEN 4 AND 6 THEN 2
            WHEN $firstMonthExpression BETWEEN 7 AND 9 THEN 3
            ELSE 4
        END ASC,
        $firstMonthExpression ASC,
        t.loaitb ASC,
        t.tenthietbi ASC";
} elseif ($sortOrder === 'mavattu') {
    $orderByClause = 'ORDER BY t.mavattu ASC, t.stt ASC';
} else {
    $orderByClause = 'ORDER BY first_month ASC, t.loaitb, t.tenthietbi';
}

// Filter theo tình trạng kế hoạch
$havingClause = '';
if ($kehoachFilter === 'co_chua_th') {
    $havingClause = 'HAVING inspection_count = 0';
}

// Lấy toàn bộ thiết bị với GROUP_CONCAT để gộp các tháng - chỉ lấy thiết bị có kế hoạch
$sql = "SELECT t.*, 
        GROUP_CONCAT(DISTINCT k.thang_thuchien ORDER BY k.thang_thuchien) as thang_thuchien,
        GROUP_CONCAT(DISTINCT k.thang_dot2 ORDER BY k.thang_dot2) as thang_dot2,
        MIN(CAST(k.thang_thuchien AS UNSIGNED)) as first_month,
        MAX(k.donvi_thuchien) as donvi_thuchien,
        GROUP_CONCAT(DISTINCT MONTH(h.ngayhc) ORDER BY h.ngayhc) as inspected_months,
        COUNT(DISTINCT h.stt) as inspection_count,
        (
            SELECT MAX(h_latest.ngayhc)
            FROM hosohckd_iso h_latest
            WHERE (h_latest.thietbi_stt = t.stt
                OR (h_latest.thietbi_stt IS NULL AND h_latest.tenmay = t.mavattu))
                AND h_latest.ngayhc IS NOT NULL
        ) as latest_inspection_date
        FROM thietbihckd_iso t
        INNER JOIN kehoach_kiemdinh_2026_iso k ON t.stt = k.stt AND k.nam_kehoach = $nam
        LEFT JOIN hosohckd_iso h ON (h.thietbi_stt = t.stt
            OR (h.thietbi_stt IS NULL AND h.tenmay = t.mavattu))
            AND YEAR(h.ngayhc) = $nam
        WHERE $whereClause
        GROUP BY t.stt
        $havingClause
        $orderByClause";

$stmt = $db->prepare($sql);
$stmt->execute($params);
$allData = $stmt->fetchAll(PDO::FETCH_ASSOC);

$loaiOptions = getLoaiThietBiOptions($db);
$groups = [];
foreach ($allData as $item) {
    $groups[trim((string)($item['loaitb'] ?? ''))][] = $item;
}

$normalGroups = [];
$khacGroups = [];
foreach ($groups as $loai => $items) {
    $name = isset($loaiOptions[$loai]) ? (string)$loaiOptions[$loai] : ('Loại ' . $loai);
    if (kehoachIsKhacGroupName($name)) {
        $khacGroups[$loai] = $items;
    } else {
        $normalGroups[$loai] = $items;
    }
}
$groups = $normalGroups + $khacGroups;

$boPhanLabel = kehoachPrintBoPhanLabel($bophansh);
}

// Độ rộng cột (%): STT, Tên, Ký hiệu, Số máy, Hãng SX, Nơi thực hiện, mỗi tháng, Chủ sở hữu
$colWidths = ['stt' => 5, 'ten' => 14.6, 'ky' => 9.3, 'somay' => 10.9, 'hang' => 9.1, 'noi' => 6.8, 'thang' => 3.03, 'chu' => 7.9];

// Set headers for Word document download
header('Content-Type: application/vnd.ms-word');
header('Content-Disposition: attachment; filename="Ke_Hoach_Kiem_Dinh_' . $nam . '_' . date('YmdHis') . '.doc"');
header('Cache-Control: max-age=0');

// Output HTML formatted for Word
?>
<html xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:w="urn:schemas-microsoft-com:office:word" xmlns="http://www.w3.org/TR/REC-html40">
<head>
    <meta charset="utf-8">
    <xml>
        <w:WordDocument>
            <w:View>Print</w:View>
            <w:Zoom>100</w:Zoom>
        </w:WordDocument>
    </xml>
    <style>
        @page Section1 {
            size: 297mm 210mm;
            margin: 1cm 1cm 1.5cm 1cm;
            mso-page-orientation: landscape;
            mso-footer-margin: 0.3cm;
            mso-footer: f1;
        }
        div.Section1 { page: Section1; }
        table#hrdftrtbl { margin: 0 0 0 15in; }
        body {
            font-family: 'Times New Roman', Times, serif;
            font-size: 12pt;
        }
        p { margin: 0; }
        table.plain { border-collapse: collapse; width: 100%; table-layout: fixed; }
        table.plain td { border: none; text-align: center; font-size: 12pt; }
        table.main { border-collapse: collapse; width: 100%; table-layout: fixed; }
        table.main th, table.main td {
            border: 1px solid black;
            padding: 4px 3px;
            text-align: center;
            vertical-align: middle;
            font-size: 11pt;
        }
        table.main th { font-weight: bold; font-size: 12pt; }
        table.main td.group { background-color: #D3D3D3; font-weight: bold; font-size: 12pt; }
        table.main td.plan { background-color: #D3D3D3; }
    </style>
</head>
<body>
<div class="Section1">
    <table class="plain">
        <tr>
            <td style="width: 20%; text-align: center; vertical-align: top;">
                <img src="<?= htmlspecialchars(BASE_URL . '/logo.jpg') ?>" alt="Logo" width="150">
            </td>
            <td style="width: 55%; vertical-align: top;">
                <p style="font-size: 14pt; font-weight: bold;">KẾ HOẠCH HIỆU CHUẨN/ KIỂM ĐỊNH THIẾT BỊ;<br>
                KIỂM TRA MẪU CHUẨN/ VẬT CHUẨN, THIẾT BỊ ĐO LƯỜNG CHUYÊN DỤNG</p>
                <p style="font-size: 13pt; font-weight: bold;"><br>NĂM <?= (int)$nam ?></p>
            </td>
            <td style="width: 25%; vertical-align: top;">
                <p style="font-weight: bold;"><br>Phê duyệt<br>Giám đốc XN Địa Vật Lý GK</p>
                <p style="font-weight: bold;"><br><br><br>Phạm Hồng Khanh</p>
            </td>
        </tr>
    </table>
    <p style="font-weight: bold; margin: 10px 0 12px 60px;">Bộ phận: <?= htmlspecialchars($boPhanLabel) ?></p>

    <table class="main">
        <colgroup>
            <col width="<?= $colWidths['stt'] ?>%">
            <col width="<?= $colWidths['ten'] ?>%">
            <col width="<?= $colWidths['ky'] ?>%">
            <col width="<?= $colWidths['somay'] ?>%">
            <col width="<?= $colWidths['hang'] ?>%">
            <col width="<?= $colWidths['noi'] ?>%">
            <?php for ($i = 1; $i <= 12; $i++): ?>
                <col width="<?= $colWidths['thang'] ?>%">
            <?php endfor; ?>
            <col width="<?= $colWidths['chu'] ?>%">
        </colgroup>
        <thead>
            <tr>
                <th rowspan="2" width="<?= $colWidths['stt'] ?>%">STT</th>
                <th rowspan="2" width="<?= $colWidths['ten'] ?>%">Tên thiết bị, mẫu<br>chuẩn/vật chuẩn</th>
                <th rowspan="2" width="<?= $colWidths['ky'] ?>%">Ký<br>Mã hiệu</th>
                <th rowspan="2" width="<?= $colWidths['somay'] ?>%">Số máy</th>
                <th rowspan="2" width="<?= $colWidths['hang'] ?>%">Nước/<br>Hãng SX</th>
                <th rowspan="2" width="<?= $colWidths['noi'] ?>%">Nơi<br>thực hiện</th>
                <th colspan="12" width="<?= 12 * $colWidths['thang'] ?>%">THÁNG</th>
                <th rowspan="2" width="<?= $colWidths['chu'] ?>%">Chủ sở<br>hữu</th>
            </tr>
            <tr>
                <?php for ($i = 1; $i <= 12; $i++): ?>
                    <th width="<?= $colWidths['thang'] ?>%"><?= $i ?></th>
                <?php endfor; ?>
            </tr>
        </thead>
        <tbody>
            <?php
            $groupIndex = 0;
            $roman = ['I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII', 'XIII', 'XIV', 'XV'];
            foreach ($groups as $loai => $items):
                if ($stagedExport) {
                    $name = $items['name'];
                    $items = $items['items'];
                    $prefix = '';
                } else {
                    $name = isset($loaiOptions[$loai]) ? (string)$loaiOptions[$loai] : ('Loại ' . $loai);
                    $prefix = ($roman[$groupIndex++] ?? (string)$groupIndex) . '. ';
                }
            ?>
            <?php if ($name !== '' || !$stagedExport): ?>
            <tr>
                <td colspan="19" class="group" bgcolor="#D3D3D3"><?= nl2br(htmlspecialchars($prefix . $name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), false) ?></td>
            </tr>
            <?php endif; ?>
            <?php
                $displaySTT = 1;
                foreach ($items as $item):
                    if ($stagedExport) {
                        $plannedMonths = [];
                        for ($m = 1; $m <= 12; $m++) {
                            if ((int)$item['t' . $m] === 1) $plannedMonths[$m] = true;
                        }
                        $plannedMonths = kehoachPrintThreeMonthWindows(array_keys($plannedMonths));
                        $ten = (string)$item['ten_thietbi'];
                        $kyHieu = $unit === 'ĐVLTH' ? (string)($item['ten_moi'] ?? '') : (string)($item['ky_hieu'] ?? '');
                        $tenFields = ['ghi_chu' => 'Ghi chú', 'ghi_chu_thang' => 'Ghi chú tháng'];
                        if ($unit !== 'ĐVLTH') $tenFields = ['ten_moi' => 'Tên mới OH'] + $tenFields;
                        if ($unit === 'ĐVLTH' && $plannedMonths === []) unset($tenFields['ghi_chu_thang']);
                        foreach ($tenFields as $key => $label) {
                            if (trim((string)($item[$key] ?? '')) !== '') $ten .= "\n" . $label . ': ' . $item[$key];
                        }
                        $hang = (string)($item['hang_sx'] ?? '');
                        if (trim((string)($item['nam_sx'] ?? '')) !== '') $hang .= "\nNăm SX: " . $item['nam_sx'];
                    } else {
                        $plannedMonths = kehoachPrintMonths(array_merge(
                            !empty($item['thang_thuchien']) ? explode(',', $item['thang_thuchien']) : [],
                            !empty($item['thang_dot2']) ? explode(',', $item['thang_dot2']) : []
                        ));
                        if ($teamMode) {
                            $plannedMonths = kehoachPrintThreeMonthWindows(array_keys($plannedMonths));
                        }
                    }
            ?>
            <tr>
                <?php if ($stagedExport): ?>
                <td><?= $displaySTT++ ?></td>
                <td><?= nl2br(htmlspecialchars($ten, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), false) ?></td>
                <td><?= nl2br(htmlspecialchars($kyHieu, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), false) ?></td>
                <td><?= nl2br(htmlspecialchars((string)($item['so_may'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), false) ?></td>
                <td><?= nl2br(htmlspecialchars($hang, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), false) ?></td>
                <td><?= nl2br(htmlspecialchars((string)($item['noi_thuc_hien'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), false) ?></td>
                <?php else: ?>
                <td><?= $displaySTT++ ?></td>
                <td><?= htmlspecialchars((string)($item['tenthietbi'] ?? '')) ?></td>
                <td><?= htmlspecialchars((string)($item['tenviettat'] ?? '')) ?></td>
                <td><?= htmlspecialchars((string)($item['somay'] ?? '')) ?></td>
                <td><?= htmlspecialchars((string)($item['hangsx'] ?? '')) ?></td>
                <td><?= htmlspecialchars((string)($item['donvi_thuchien'] ?? '')) ?></td>
                <?php endif; ?>
                <?php if ($stagedExport && $unit === 'ĐVLTH' && $plannedMonths === []): ?>
                    <td colspan="12" width="<?= 12 * $colWidths['thang'] ?>%"><?= nl2br(htmlspecialchars((string)($item['ghi_chu_thang'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), false) ?></td>
                <?php else: ?>
                    <?php for ($month = 1; $month <= 12; $month++): ?>
                        <?php if (isset($plannedMonths[$month])): ?>
                            <td class="plan" bgcolor="#D3D3D3" width="<?= $colWidths['thang'] ?>%">&nbsp;</td>
                        <?php else: ?>
                            <td width="<?= $colWidths['thang'] ?>%">&nbsp;</td>
                        <?php endif; ?>
                    <?php endfor; ?>
                <?php endif; ?>
                <td><?= nl2br(htmlspecialchars((string)($item[$stagedExport ? 'chu_so_huu' : 'chusohuu'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), false) ?></td>
            </tr>
            <?php endforeach; ?>
            <?php endforeach; ?>
            <?php if (!$groups): ?>
            <tr>
                <td colspan="19">Không có thiết bị có kế hoạch phù hợp bộ lọc.</td>
            </tr>
            <?php endif; ?>
        </tbody>
    </table>
    <p style="font-size: 12pt; line-height: 12pt;">&nbsp;<br>&nbsp;</p>
    <table class="plain">
        <tr style="page-break-inside: avoid;">
            <td style="width: 30%; text-align: left; vertical-align: top;">
                <p>Ghi chú:</p>
                <table style="border-collapse: collapse;">
                    <tr>
                        <td width="24" bgcolor="#D3D3D3" style="border: 1px solid black; text-align: center;">&nbsp;</td>
                        <td style="border: none; text-align: left;">&nbsp;&nbsp; Kế hoạch</td>
                    </tr>
                    <tr>
                        <td width="24" bgcolor="#D3D3D3" style="border: 1px solid black; text-align: center;">X</td>
                        <td style="border: none; text-align: left;">&nbsp;&nbsp; Đã được thực hiện</td>
                    </tr>
                </table>
            </td>
            <td style="width: 35%; text-align: center; vertical-align: top;">
                <p><b><i>Người lập kế hoạch</i></b><br>(Ký, ghi rõ họ tên)</p>
            </td>
            <td style="width: 35%; text-align: center; vertical-align: top;">
                <p><i>Ngày&nbsp;&nbsp;&nbsp;&nbsp; tháng&nbsp;&nbsp;&nbsp;&nbsp; năm</i><br>
                <b>Trưởng bộ phận sản xuất</b><br>(Ký, ghi rõ họ tên)</p>
            </td>
        </tr>
    </table>
    <?php if ($teamMode): ?>
    <p style="font-size: 12pt; line-height: 72pt;">&nbsp;</p>
    <table class="plain" style="page-break-inside: avoid;">
        <tr>
            <td style="width: 6%; text-align: left; vertical-align: top;"><u>VISA:</u></td>
            <td style="width: 35%; text-align: left; vertical-align: top;">
                <b>Xưởng SCTB ĐVL</b><br>(Ký, ghi rõ họ tên)
            </td>
        </tr>
    </table>
    <?php endif; ?>
    <table id="hrdftrtbl" border="0" cellspacing="0" cellpadding="0">
        <tr><td>
            <div style="mso-element:footer" id="f1">
                <p style="font-size: 10pt;">BM.14.02<br>01/09/2026</p>
            </div>
        </td></tr>
    </table>
</div>
</body>
</html>
