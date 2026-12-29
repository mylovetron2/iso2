<?php
declare(strict_types=1);

require_once __DIR__ . '/KeHoachBaoDuongDinhKyController.php';
require_once __DIR__ . '/../includes/bddk_temp_match.php';
require_once __DIR__ . '/../includes/kh_tam_baoduong_nam_tiep.php';

/**
 * Lập kế hoạch bảo dưỡng định kỳ cho năm kế tiếp (2027),
 * lấy danh sách thiết bị và kết quả thực hiện năm 2026 làm tham khảo.
 * Các đội KTKT / ĐVLTH / XSCTBĐVL và Ban PVT có dữ liệu import thì kế hoạch được đọc và sửa trong bảng tạm.
 */
class KeHoachBaoDuongNamTiepController extends KeHoachBaoDuongDinhKyController
{
    public const NAM_KE_HOACH = 2027;
    public const NAM_THAM_KHAO = 2026;
    private const PLAN_MARK = 'TO';
    private const GHI_CHU_MAX = 255;
    private const GIAM_DOC = 'Phạm Hồng Khanh';
    private const NHOM_LOAI_MAX = 100;

    public function index(): void
    {
        if (!isset($_SESSION['kehoach_hoso_csrf'])) {
            $_SESSION['kehoach_hoso_csrf'] = bin2hex(random_bytes(32));
        }

        $namKeHoach = self::NAM_KE_HOACH;
        $namThamKhao = self::NAM_THAM_KHAO;
        $search = trim((string)($_GET['search'] ?? ''));
        $trangthai = (string)($_GET['trangthai'] ?? '');
        $isDvlthTeam = in_array(strtoupper($this->getUserMadv()), ['TH', 'CNC', 'DVLTH'], true);
        $sapxep = trim((string)($_GET['sapxep'] ?? ($isDvlthTeam ? 'import_temp' : '')));
        $allowedSorts = ['', 'qui_tangdan'];
        if ($isDvlthTeam) {
            $allowedSorts[] = 'import_temp';
        }
        if (!in_array($sapxep, $allowedSorts, true)) {
            $sapxep = '';
        }
        $csrfToken = $_SESSION['kehoach_hoso_csrf'];

        try {
            $rows = $this->buildRows($search);
            $nhomLoaiOptions = $this->loadNhomLoaiOptions();
            $showNhomLoai = $this->hasNhomLoai();
        } catch (Exception $e) {
            error_log('Error in KeHoachBaoDuongNamTiepController::index: ' . $e->getMessage());
            http_response_code(500);
            exit('Không tải được dữ liệu kế hoạch. Vui lòng kiểm tra PHP error log.');
        }

        $rows = $this->withQuarterMarks($rows);
        $stagedRows = array_filter($rows, fn(array $row): bool => $this->isStagedId($row['plan']['id'] ?? 0));
        $nhomLoaiOptions = array_values(array_unique(array_merge($nhomLoaiOptions, $this->collectNhomLoai($stagedRows))));
        $sortWarning = null;
        // Dòng từ bảng tạm ĐVLTH đã có STT và đúng thứ tự file Excel.
        if ($isDvlthTeam && !in_array('ĐVLTH', $this->stagedTeamNames, true)) {
            try {
                $tempRows = $this->loadBddkTempRows();
            } catch (PDOException $e) {
                error_log('Error loading import_temp_bddk sort order: ' . $e->getMessage());
                $sortWarning = 'Không đọc được dữ liệu STT từ bảng tạm.';
                $tempRows = null;
            }
            if ($sortWarning === null) {
                if ($tempRows === null) {
                    $sortWarning = 'Chưa có bảng import_temp_bddk. Hãy chạy migration tạo bảng tạm trước.';
                } elseif ($tempRows === []) {
                    $sortWarning = 'Bảng import_temp_bddk chưa có số S/N để đối chiếu STT.';
                } else {
                    $rows = $this->sortRowsByTempOrder($rows, $tempRows, $sapxep === 'import_temp');
                }
            }
        }

        $pendingCount = count(array_filter($rows, static fn(array $row): bool => $row['pending']));

        $isAdmin = $this->isAdmin();
        $canManageDvlthImport = $isAdmin || (hasPermission('kehoachbaoduong.edit')
            && khTamBdDoi($this->getUserMadv()) === 'ĐVLTH');
        $boPhanFilter = $isAdmin ? trim((string)($_GET['bophan'] ?? '')) : '';
        $boPhanOptions = $isAdmin ? $this->collectBoPhan($rows) : [];
        if ($boPhanFilter !== '') {
            $rows = $this->filterByBoPhan($rows, khTamBdDoi($boPhanFilter) ?? $boPhanFilter);
        }
        $isXsctBdvlView = in_array('XSCTBĐVL', $this->stagedTeamNames, true) && ($isAdmin
            ? khTamBdDoi($boPhanFilter) === 'XSCTBĐVL'
            : khTamBdDoi($this->getUserMadv()) === 'XSCTBĐVL');
        $canImportXsctExcel = $isAdmin || (hasPermission('kehoachbaoduong.create')
            && khTamBdDoi($this->getUserMadv()) === 'XSCTBĐVL');
        $canImportXsctBdvl = $canImportXsctExcel && !in_array('XSCTBĐVL', $this->stagedTeamNames, true);

        $nhomLoaiFilter = $showNhomLoai ? trim((string)($_GET['nhomloai'] ?? '')) : '';
        $nhomLoaiFilterOptions = $showNhomLoai ? $this->collectNhomLoai($rows) : [];
        if ($nhomLoaiFilter !== '') {
            $rows = $this->filterByNhomLoai($rows, $nhomLoaiFilter);
        }

        if ($trangthai === 'chualap' || $trangthai === 'dalap') {
            $rows = array_values(array_filter($rows, static function (array $row) use ($trangthai): bool {
                $hasPlan = in_array(true, $row['quarters'], true);
                return $trangthai === 'dalap' ? $hasPlan : !$hasPlan;
            }));
        }

        if ($sapxep === 'qui_tangdan') {
            $rows = $this->sortRowsByQuarter($rows);
        }

        $quarterTotals = [1 => 0, 2 => 0, 3 => 0, 4 => 0];
        $plannedTotal = 0;
        foreach ($rows as $row) {
            if (in_array(true, $row['quarters'], true)) {
                $plannedTotal++;
            }
            foreach ($quarterTotals as $q => $_) {
                if ($row['quarters'][$q]) {
                    $quarterTotals[$q]++;
                }
            }
        }
        $total = count($rows);
        $donViOptions = ['KTKT', 'ĐVLTH', 'CNM', 'RDNGA', 'XSCTBĐVL', 'TV', 'PVT'];

        require __DIR__ . '/../views/kehoachbaoduongdinhky/ke_hoach_nam_tiep.php';
    }

    /**
     * Bổ sung trạng thái pending, danh sách quý và ký hiệu (TO/TP) cho từng dòng.
     */
    private function withQuarterMarks(array $rows): array
    {
        foreach ($rows as &$row) {
            $row['pending'] = $row['plan'] === null && $row['ref'] !== null
                && implode('', $this->defaultQuarters($row['ref'])) !== '';
            $row['quarters'] = [];
            $row['marks'] = [];
            for ($q = 1; $q <= 4; $q++) {
                $row['marks'][$q] = $row['plan'] !== null
                    ? trim((string)($row['plan']['qui_' . $q] ?? ''))
                    : $this->defaultQuarters($row['ref'])[$q];
                $row['quarters'][$q] = $row['marks'][$q] !== '';
            }
        }
        unset($row);
        return $rows;
    }

    /**
     * Sắp xếp thiết bị theo quý kế hoạch đầu tiên tăng dần.
     * Dòng chưa chọn quý được xếp sau cùng, giữa các dòng cùng quý giữ thứ tự hiện tại.
     */
    private function sortRowsByQuarter(array $rows): array
    {
        $indexed = [];
        foreach ($rows as $index => $row) {
            $firstQuarter = 5;
            for ($q = 1; $q <= 4; $q++) {
                if (!empty($row['quarters'][$q])) {
                    $firstQuarter = $q;
                    break;
                }
            }
            $indexed[] = ['index' => $index, 'quarter' => $firstQuarter, 'row' => $row];
        }

        usort($indexed, static function (array $a, array $b): int {
            $quarterCompare = $a['quarter'] <=> $b['quarter'];
            return $quarterCompare !== 0 ? $quarterCompare : $a['index'] <=> $b['index'];
        });

        return array_map(static fn(array $item): array => $item['row'], $indexed);
    }

    /**
     * Lấy thứ tự S/N từ bảng import tạm, theo STT Excel và thứ tự nhập khi STT trùng.
     */
    private function loadBddkTempRows(): ?array
    {
        $tableCheck = $this->db->prepare(
            'SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?'
        );
        $tableCheck->execute(['import_temp_bddk']);
        if ((int)$tableCheck->fetchColumn() === 0) {
            return null;
        }

        $statement = $this->db->query(
            "SELECT stt, so_serial, ten_thietbi FROM import_temp_bddk
             WHERE so_serial IS NOT NULL AND TRIM(so_serial) <> ''
             ORDER BY CASE WHEN stt IS NULL THEN 1 ELSE 0 END, stt ASC, id ASC"
        );
        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Ghép theo S/N, giữ STT nguồn cho các dòng trùng và xếp thiết bị không khớp ở cuối.
     */
    private function sortRowsByTempOrder(array $rows, array $tempRows, bool $sortByTempOrder = true): array
    {
        $assignment = bddkTempAssign($rows, $tempRows);
        $indexed = [];
        foreach ($rows as $index => $row) {
            $row['temp_stt'] = isset($assignment[$index]) ? ($tempRows[$assignment[$index]]['stt'] ?? null) : null;
            $indexed[] = [
                'index' => $index,
                'row' => $row,
            ];
        }

        if ($sortByTempOrder) {
            usort($indexed, static function (array $a, array $b): int {
                $sttA = $a['row']['temp_stt'];
                $sttB = $b['row']['temp_stt'];
                if ($sttA === null && $sttB !== null) {
                    return 1;
                }
                if ($sttA !== null && $sttB === null) {
                    return -1;
                }
                $sttCompare = (int)$sttA <=> (int)$sttB;
                return $sttCompare !== 0 ? $sttCompare : $a['index'] <=> $b['index'];
            });
        }

        return array_map(static fn(array $item): array => $item['row'], $indexed);
    }

    /**
     * Dữ liệu in kế hoạch: thiết bị đã chọn ít nhất một quý,      nhóm theo nhóm loại.
     *
     * @return array<string, array<int, array>>
     */
    private function sortPrintGroupItems(array $items): array
    {
        $firstSelectedQuarter = static function (array $item): int {
            foreach ($item['marks'] as $quarter => $mark) {
                if ($mark !== '') {
                    return (int)$quarter;
                }
            }
            return PHP_INT_MAX;
        };
        usort($items, static fn(array $a, array $b): int => $firstSelectedQuarter($a) <=> $firstSelectedQuarter($b));
        return $items;
    }

    private function expandQuarterMarksToMonths(array $quarterMarks): array
    {
        $months = [];
        for ($quarter = 1; $quarter <= 4; $quarter++) {
            $mark = trim((string)($quarterMarks[$quarter] ?? ''));
            for ($month = ($quarter - 1) * 3 + 1; $month <= $quarter * 3; $month++) {
                $months[$month] = $mark;
            }
        }
        return $months;
    }

    private const NHOM_LOAI_NONE = '__none__';

    private function rowNhomLoai(array $row): string
    {
        return trim((string)($row['plan']['nhom_loai'] ?? $row['ref']['nhom_loai'] ?? ''));
    }

    /** Danh sách nhóm loại đang có trong các dòng (để chọn ở bộ lọc), sắp xếp theo tên. */
    private function collectNhomLoai(array $rows): array
    {
        $values = [];
        foreach ($rows as $row) {
            $value = $this->rowNhomLoai($row);
            if ($value !== '') {
                $values[mb_strtoupper($value, 'UTF-8')] ??= $value;
            }
        }
        ksort($values);
        return array_values($values);
    }

    /** Lọc theo nhóm loại; '__none__' = dòng chưa có nhóm loại. */
    private function filterByNhomLoai(array $rows, string $filter): array
    {
        $wanted = $filter === self::NHOM_LOAI_NONE ? '' : mb_strtoupper($filter, 'UTF-8');
        return array_values(array_filter($rows, fn(array $row): bool => mb_strtoupper($this->rowNhomLoai($row), 'UTF-8') === $wanted));
    }

    private function rowBoPhan(array $row): string
    {
        return trim((string)($row['plan']['device_madv'] ?? $row['ref']['device_madv'] ?? ''));
    }

    /**
     * Danh sách bộ phận (madv thiết bị) đang có trong các dòng, kèm tên đơn vị.
     *
     * @return array<string, string> madv => nhãn hiển thị
     */
    private function collectBoPhan(array $rows): array
    {
        $codes = [];
        foreach ($rows as $row) {
            $code = $this->rowBoPhan($row);
            if ($code !== '') {
                $codes[$code] = true;
            }
        }
        if ($codes === []) {
            return [];
        }
        $names = [];
        try {
            foreach ($this->db->query('SELECT TRIM(madv) AS madv, TRIM(tendv) AS tendv FROM donvi_iso') as $unit) {
                $names[(string)$unit['madv']] = (string)$unit['tendv'];
            }
        } catch (PDOException $e) {
            error_log('Error loading donvi_iso: ' . $e->getMessage());
        }
        $options = [];
        foreach (array_keys($codes) as $code) {
            $name = $names[$code] ?? '';
            if (strtoupper(trim($code)) === 'PVT') {
                $options[$code] = 'Ban Vật tư-Hậu cần';
            } else {
                $options[$code] = $name !== '' && $name !== $code ? $code . ' - ' . $name : $code;
            }
        }
        ksort($options);
        return $options;
    }

    private function filterByBoPhan(array $rows, string $madv): array
    {
        return array_values(array_filter($rows, fn(array $row): bool => $this->rowBoPhan($row) === $madv));
    }

    protected function buildPrintGroups(string $search, string $format): array
    {
        try {
            $rows = $this->withQuarterMarks($this->buildRows($search));
            $boPhanFilter = $this->isAdmin() ? trim((string)($_GET['bophan'] ?? '')) : '';
            if ($boPhanFilter !== '') {
                $rows = $this->filterByBoPhan($rows, khTamBdDoi($boPhanFilter) ?? $boPhanFilter);
            }
            $nhomLoaiFilter = trim((string)($_GET['nhomloai'] ?? ''));
            if ($nhomLoaiFilter !== '' && $this->hasNhomLoai()) {
                $rows = $this->filterByNhomLoai($rows, $nhomLoaiFilter);
            }
        } catch (Exception $e) {
            error_log('Error in KeHoachBaoDuongNamTiepController::export' . $format . ': ' . $e->getMessage());
            http_response_code(500);
            exit('Không xuất được ' . $format . '. Vui lòng kiểm tra PHP error log.');
        }

        $groups = [];
        $showDeviceCode = strtoupper(trim($this->getUserMadv())) === 'TV';
        foreach ($rows as $row) {
            if (!in_array(true, $row['quarters'], true)) {
                continue;
            }
            $source = $row['plan'] ?? $row['ref'];
            $nhomLoai = trim((string)($source['nhom_loai'] ?? ''));
            $key = $nhomLoai !== '' ? mb_strtoupper($nhomLoai, 'UTF-8') : 'KHÁC';
            $time = strtotime((string)($source['ngayktsd'] ?? ''));
            $year = $time ? (int)date('Y', $time) : 0;
            $groups[$key][] = [
                'ten' => (string)($source['device_tenvt'] ?? $source['ten_thietbi'] ?? ''),
                'mavt' => $showDeviceCode ? trim((string)($source['mavt'] ?? '')) : '',
                'mamay' => trim((string)($source['mamay'] ?? '')),
                'madv' => trim((string)($source['device_madv'] ?? '')),
                'serial' => (string)($source['so_serial'] ?? ''),
                'year' => $year > 1970 ? (string)$year : '',
                'chinh' => $this->unitLabel((string)($row['plan']['donvi_lam_chinh'] ?? $row['ref']['donvi_lam_chinh'] ?? '')),
                'phu' => $this->unitLabel((string)($row['plan']['donvi_lam_phu'] ?? $row['ref']['donvi_lam_phu'] ?? '')),
                'marks' => $row['marks'],
                'months' => isset($row['plan']['months']) && is_array($row['plan']['months'])
                    ? $row['plan']['months'] : $this->expandQuarterMarksToMonths($row['marks']),
                'ghi_chu' => (string)($row['plan']['ghi_chu'] ?? $row['ref']['ghi_chu'] ?? ''),
            ];
        }
        foreach ($groups as &$items) {
            $items = $this->sortPrintGroupItems($items);
        }
        unset($items);
        uksort($groups, static function (string $a, string $b): int {
            return ($a === 'KHÁC') <=> ($b === 'KHÁC') ?: strcmp($a, $b);
        });
        return $groups;
    }

    /**
     * Xuất PDF kế hoạch bảo trì bảo dưỡng máy móc thiết bị năm kế hoạch,
     * nhóm theo nhóm loại, chỉ gồm các thiết bị đã chọn ít nhất một quý.
     */
    public function exportKeHoachPdf(): void
    {
        $nam = self::NAM_KE_HOACH;
        $groups = $this->buildPrintGroups(trim((string)($_GET['search'] ?? '')), 'PDF');
        $doiName = $this->teamName();
        $giamDoc = self::GIAM_DOC;
        require_once __DIR__ . '/../libs/tcpdf/tcpdf.php';
        $pdf = new TCPDF('L', 'mm', 'A4', true, 'UTF-8', false);
        $pdf->SetCreator('ISO System');
        $pdf->SetAuthor('ISO System');
        $pdf->SetTitle('Kế hoạch bảo trì bảo dưỡng máy móc thiết bị năm ' . $nam);
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(12, 15, 12);
        $pdf->SetAutoPageBreak(true, 12);
        $pdf->AddPage();
        $pdf->SetFont('dejavuserif', '', 8);
        $this->drawPdfHeader($pdf);

        ob_start();
        require __DIR__ . '/../views/kehoachbaoduongdinhky/export_pdf_ke_hoach_nam_tiep.php';
        $html = ob_get_clean();
        $pdf->writeHTML($html, true, false, true, false, '');
        $this->drawPdfFooter($pdf);

        $pdf->Output('Ke_hoach_bao_duong_' . $nam . '.pdf', 'I');
        exit;
    }

    public function exportKeHoachPdfMauMoi(): void
    {
        $nam = self::NAM_KE_HOACH;
        $giamDoc = self::GIAM_DOC;
        [$rows, $doiName] = $this->monthlyPrintData('PDF');

        require_once __DIR__ . '/../libs/tcpdf/tcpdf.php';
        $pdf = new TCPDF('L', 'mm', 'A4', true, 'UTF-8', false);
        $pdf->SetCreator('ISO System');
        $pdf->SetAuthor('ISO System');
        $pdf->SetTitle('Kế hoạch bảo dưỡng định kỳ năm ' . $nam);
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(10, 8, 10);
        $pdf->SetAutoPageBreak(true, 10);
        $pdf->AddPage();
        $pdf->SetFont('dejavuserif', '', 12);

        ob_start();
        require __DIR__ . '/../views/kehoachbaoduongdinhky/export_pdf_ke_hoach_nam_tiep_mau_moi.php';
        $html = ob_get_clean();
        $pdf->writeHTML($html, true, false, true, false, '');
        $this->drawMonthlyPdfTable($pdf, $rows);
        $this->drawMonthlyPdfLegendAndSignatures($pdf);
        $pdf->Output('Ke_hoach_bao_duong_mau_moi_' . $nam . '.pdf', 'I');
        exit;
    }

    private function drawMonthlyPdfTable(TCPDF $pdf, array $rows): void
    {
        $margins = $pdf->getMargins();
        $left = $margins['left'];
        $width = $pdf->getPageWidth() - $left - $margins['right'];
        $widths = [
            $width * 0.04, $width * 0.16, $width * 0.08, $width * 0.08,
            $width * 0.12, $width * 0.08,
        ];
        for ($month = 1; $month <= 12; $month++) {
            $widths[] = $width * 0.44 / 12;
        }
        $previousPadding = $pdf->getCellPaddings();
        $pdf->setCellPaddings(0.53, 0.53, 0.53, 0.53);
        $pdf->SetLineWidth(0.15);
        $pdf->SetDrawColor(0, 0, 0);
        $pdf->SetTextColor(0, 0, 0);
        $pdf->SetFillColor(255, 255, 0);
        $pdf->SetFont('dejavuserif', 'B', 12);

        $headerRow1 = max(6, $pdf->getStringHeight($widths[2] + $widths[3], 'Thực hiện', true, true, null, 1));
        $headerRow2 = max(
            6,
            $pdf->getStringHeight($widths[2], 'Chính', true, true, null, 1),
            $pdf->getStringHeight($widths[3], 'Phụ trợ', true, true, null, 1)
        );
        foreach ([0 => 'TT', 1 => 'Tên TBCD', 4 => 'Ký mã hiệu', 5 => 'Bộ phận quản lý'] as $i => $label) {
            $headerRow2 = max($headerRow2, $pdf->getStringHeight($widths[$i], $label, true, true, null, 1) - $headerRow1);
        }
        $headerHeight = $headerRow1 + $headerRow2;
        $bottom = $pdf->getPageHeight() - $margins['bottom'];
        $drawHeader = function () use ($pdf, $left, $widths, $headerRow1, $headerRow2, $headerHeight, $bottom): void {
            if ($pdf->GetY() + $headerHeight > $bottom) {
                $pdf->AddPage();
            }
            $pdf->SetFont('dejavuserif', 'B', 12);
            $y = $pdf->GetY();
            $x = $left;
            foreach ([0 => 'TT', 1 => 'Tên TBCD'] as $i => $label) {
                $pdf->MultiCell($widths[$i], $headerHeight, $label, 1, 'C', false, 0, $x, $y, true, 0, false, true, $headerHeight, 'M');
                $x += $widths[$i];
            }
            $pdf->MultiCell($widths[2] + $widths[3], $headerRow1, 'Thực hiện', 1, 'C', false, 0, $x, $y, true, 0, false, true, $headerRow1, 'M');
            $pdf->MultiCell($widths[2], $headerRow2, 'Chính', 1, 'C', false, 0, $x, $y + $headerRow1, true, 0, false, true, $headerRow2, 'M');
            $x += $widths[2];
            $pdf->MultiCell($widths[3], $headerRow2, 'Phụ trợ', 1, 'C', false, 0, $x, $y + $headerRow1, true, 0, false, true, $headerRow2, 'M');
            $x += $widths[3];
            foreach ([4 => 'Ký mã hiệu', 5 => 'Bộ phận quản lý'] as $i => $label) {
                $pdf->MultiCell($widths[$i], $headerHeight, $label, 1, 'C', false, 0, $x, $y, true, 0, false, true, $headerHeight, 'M');
                $x += $widths[$i];
            }
            $pdf->MultiCell(array_sum(array_slice($widths, 6)), $headerRow1, 'Tháng', 1, 'C', false, 0, $x, $y, true, 0, false, true, $headerRow1, 'M');
            for ($month = 1; $month <= 12; $month++) {
                $pdf->MultiCell($widths[$month + 5], $headerRow2, (string)$month, 1, 'C', false, 0, $x, $y + $headerRow1, true, 0, false, true, $headerRow2, 'M');
                $x += $widths[$month + 5];
            }
            $pdf->SetXY($left, $y + $headerHeight);
        };
        $drawHeader();
        $maxRowHeight = $bottom - $margins['top'] - $headerHeight;
        $rowValues = static function (array $row): array {
            $item = $row['item'];
            $values = [
                $row['number'] !== null ? (string)$row['number'] : '',
                (string)($item['ten'] ?? ''),
                (string)($item['chinh'] ?? ''),
                (string)($item['phu'] ?? ''),
                (string)($item['mamay'] ?? ''),
                (string)($item['madv'] ?? ''),
            ];
            for ($month = 1; $month <= 12; $month++) {
                $values[] = (string)($item['months'][$month] ?? '');
            }
            return $values;
        };
        foreach ($rows as $index => $row) {
            if ($row['type'] === 'group') {
                $nameWidth = $width - $widths[0];
                $pdf->SetFont('dejavuserif', 'B', 12);
                $groupHeight = max(6.5, $pdf->getStringHeight($nameWidth, $row['name'], true, true, null, 1));
                $nextHeight = 6.5;
                foreach ($rowValues($rows[$index + 1]) as $i => $text) {
                    $pdf->SetFont('dejavuserif', '', $i >= 6 ? 11 : 12);
                    $nextHeight = max($nextHeight, $pdf->getStringHeight($widths[$i], $text, true, true, null, 1));
                }
                if ($pdf->GetY() + $groupHeight + min($nextHeight, $maxRowHeight - $groupHeight) > $bottom) {
                    $pdf->AddPage();
                    $drawHeader();
                }
                $pdf->SetFont('dejavuserif', 'B', 12);
                $y = $pdf->GetY();
                $pdf->MultiCell($widths[0], $groupHeight, (string)($row['number'] ?? ''), 1, 'C', false, 0, $left, $y, true, 0, false, true, $groupHeight, 'M');
                $pdf->MultiCell($nameWidth, $groupHeight, $row['name'], 1, 'L', false, 0, $left + $widths[0], $y, true, 0, false, true, $groupHeight, 'M');
                $pdf->SetXY($left, $y + $groupHeight);
                continue;
            }
            $values = $rowValues($row);
            $remaining = $values;
            $firstPart = true;
            do {
                $parts = [];
                $height = 6.5;
                $limit = $maxRowHeight;
                if ($firstPart && $index > 0 && $rows[$index - 1]['type'] === 'group') {
                    $limit = min($limit, $bottom - $pdf->GetY());
                }
                foreach ($remaining as $i => $text) {
                    $pdf->SetFont('dejavuserif', '', $i >= 6 ? 11 : 12);
                    $part = $this->monthlyPdfCellPart($pdf, $widths[$i], $text, $limit);
                    $parts[] = $part;
                    $remaining[$i] = mb_substr($text, mb_strlen($part, 'UTF-8'), null, 'UTF-8');
                    $height = max($height, $pdf->getStringHeight($widths[$i], $part, true, true, null, 1));
                }
                if ($pdf->GetY() + $height > $bottom) {
                    $pdf->AddPage();
                    $drawHeader();
                }
                $x = $left;
                $y = $pdf->GetY();
                foreach ($parts as $i => $text) {
                    $pdf->SetFont('dejavuserif', '', $i >= 6 ? 11 : 12);
                    if ($i >= 6 && $values[$i] !== '') {
                        $pdf->SetFillColor(255, strtoupper(trim($values[$i])) === 'TP' ? 192 : 255, 0);
                    }
                    $pdf->MultiCell($widths[$i], $height, $text, 1, $i === 1 ? 'L' : 'C', $i >= 6 && $values[$i] !== '', 0, $x, $y, true, 0, false, true, $height, 'M');
                    $x += $widths[$i];
                }
                $pdf->SetXY($left, $y + $height);
                $firstPart = false;
            } while (implode('', $remaining) !== '');
        }
        $pdf->setCellPaddings($previousPadding['L'], $previousPadding['T'], $previousPadding['R'], $previousPadding['B']);
    }

    private function monthlyPdfCellPart(TCPDF $pdf, float $width, string $text, float $maxHeight): string
    {
        if ($text === '' || $pdf->getStringHeight($width, $text, true, true, null, 1) <= $maxHeight) {
            return $text;
        }
        $low = 1;
        $high = mb_strlen($text, 'UTF-8');
        while ($low < $high) {
            $middle = intdiv($low + $high + 1, 2);
            $part = mb_substr($text, 0, $middle, 'UTF-8');
            if ($pdf->getStringHeight($width, $part, true, true, null, 1) <= $maxHeight) {
                $low = $middle;
            } else {
                $high = $middle - 1;
            }
        }
        return mb_substr($text, 0, $low, 'UTF-8');
    }

    private function monthlyPrintData(string $format): array
    {
        $groups = $this->buildPrintGroups(trim((string)($_GET['search'] ?? '')), $format . ' mẫu 2');
        try {
            $doiName = $this->monthlyPrintTeamName();
        } catch (Exception $e) {
            error_log('Error in KeHoachBaoDuongNamTiepController::monthlyPrintData: ' . $e->getMessage());
            http_response_code(500);
            exit('Không tải được tên đơn vị để xuất ' . $format . '. Vui lòng kiểm tra PHP error log.');
        }
        return [$this->monthlyPrintRows($groups), $doiName];
    }

    private function monthlyPrintRows(array $groups): array
    {
        $rows = [];
        $groupNumber = 0;
        foreach ($groups as $name => $items) {
            if ($items === []) {
                continue;
            }
            $groupNumber++;
            $rows[] = ['type' => 'group', 'number' => (string)$groupNumber, 'name' => (string)$name];
            foreach (array_values($items) as $index => $item) {
                $rows[] = ['type' => 'device', 'number' => $groupNumber . '.' . ($index + 1), 'item' => $item];
            }
        }
        while (count($rows) < 9) {
            $rows[] = ['type' => 'device', 'number' => null, 'item' => null];
        }
        return $rows;
    }

    public function exportKeHoachWordMauMoi(): void
    {
        $nam = self::NAM_KE_HOACH;
        $giamDoc = self::GIAM_DOC;
        [$rows, $doiName] = $this->monthlyPrintData('Word');
        \PhpOffice\PhpWord\Settings::setOutputEscapingEnabled(true);
        try {
            $word = require __DIR__ . '/../views/kehoachbaoduongdinhky/export_word_ke_hoach_nam_tiep_mau_moi.php';
        } catch (Exception $e) {
            error_log('Error in KeHoachBaoDuongNamTiepController::exportKeHoachWordMauMoi: ' . $e->getMessage());
            http_response_code(500);
            exit('Không tạo được Word mẫu 2. Vui lòng kiểm tra PHP error log.');
        }

        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document');
        header('Content-Disposition: attachment; filename="Ke_hoach_bao_duong_mau_moi_' . $nam . '.docx"');
        header('Cache-Control: max-age=0');
        \PhpOffice\PhpWord\IOFactory::createWriter($word, 'Word2007')->save('php://output');
        exit;
    }

    private function drawMonthlyPdfLegendAndSignatures(TCPDF $pdf): void
    {
        $blockHeight = 57;
        if ($pdf->GetY() + $blockHeight > $pdf->getPageHeight() - 10) {
            $pdf->AddPage();
        }

        $legendY = $pdf->GetY() + 6;
        $boxWidth = 15;
        $boxHeight = 5;
        $leftBoxX = 170;
        $rightBoxX = 255;
        $secondRowY = $legendY + 9;
        $thirdRowY = $secondRowY + 9;

        $pdf->SetLineWidth(0.25);
        $pdf->SetDrawColor(0, 0, 0);
        $pdf->SetTextColor(0, 0, 0);
        $pdf->SetFont('dejavuserif', 'I', 12);
        $pdf->SetXY(78, $legendY);
        $pdf->Cell(25, 6, 'Chú thích:', 0, 0, 'L');
        $pdf->Line(78, $legendY + 5.2, 78 + $pdf->GetStringWidth('Chú thích:'), $legendY + 5.2);

        $legendLabels = [
            [$legendY, 105, 'Thời gian bảo dưỡng'],
            [$secondRowY, 105, 'Bảo dưỡng theo kế hoạch'],
            [$legendY, 196, 'Tạm dừng bảo dưỡng'],
            [$secondRowY, 196, 'Bảo dưỡng đột xuất'],
            [$thirdRowY, 105, 'Bảo dưỡng nhỏ:'],
            [$thirdRowY, 196, 'Bảo dưỡng lớn:'],
        ];
        foreach ($legendLabels as [$y, $x, $label]) {
            $pdf->SetFont('dejavusans', '', 12);
            $pdf->SetXY($x, $y);
            $pdf->Cell(5, 6, '➢', 0, 0, 'L');
            $pdf->SetFont('dejavuserif', '', 12);
            $pdf->SetXY($x + 5, $y);
            $pdf->Cell(54, 6, $label, 0, 0, 'L');
        }

        $pdf->SetFillColor(255, 255, 0);
        $pdf->Rect($leftBoxX, $legendY, $boxWidth, $boxHeight, 'DF');
        $pdf->Rect($leftBoxX, $secondRowY, $boxWidth, $boxHeight, 'DF');
        $pdf->Line($leftBoxX, $secondRowY, $leftBoxX + $boxWidth, $secondRowY + $boxHeight);
        $pdf->Line($leftBoxX, $secondRowY + $boxHeight, $leftBoxX + $boxWidth, $secondRowY);

        $pdf->Rect($rightBoxX, $legendY, $boxWidth, $boxHeight, 'DF');
        $pdf->Line($rightBoxX, $legendY + $boxHeight, $rightBoxX + $boxWidth, $legendY);
        $pdf->SetFillColor(255, 255, 255);
        $pdf->Rect($rightBoxX, $secondRowY, $boxWidth, $boxHeight, 'DF');
        $pdf->SetDrawColor(100, 100, 100);
        $pdf->Line($rightBoxX, $secondRowY, $rightBoxX + $boxWidth, $secondRowY + $boxHeight);
        $pdf->Line($rightBoxX, $secondRowY + $boxHeight, $rightBoxX + $boxWidth, $secondRowY);

        $pdf->SetDrawColor(0, 0, 0);
        foreach ([[$leftBoxX, 'TO', 255], [$rightBoxX, 'TP', 192]] as [$x, $mark, $green]) {
            $pdf->SetFillColor(255, $green, 0);
            $pdf->Rect($x, $thirdRowY, $boxWidth, $boxHeight, 'DF');
            $pdf->SetXY($x, $thirdRowY);
            $pdf->Cell($boxWidth, $boxHeight, $mark, 0, 0, 'C');
        }

        $signY = $thirdRowY + 13;
        $pdf->SetFont('dejavuserif', 'B', 12);
        $pdf->SetXY(191, $signY);
        $pdf->Cell(90, 6, 'LÃNH ĐẠO BỘ PHẬN QUẢN LÝ TBCD', 0, 2, 'C');
        $pdf->SetFont('dejavuserif', 'I', 12);
        $pdf->Cell(90, 6, '(Ký, ghi rõ họ tên)', 0, 0, 'C');

        $pdf->SetFont('dejavuserif', 'U', 12);
        $pdf->SetXY(28, $signY + 10);
        $pdf->Cell(15, 6, 'VISA:', 0, 0, 'L');
        $pdf->SetFont('dejavuserif', 'B', 12);
        $pdf->SetXY(47, $signY + 10);
        $pdf->Cell(55, 6, 'Xưởng SCTB ĐVL', 0, 2, 'L');
        $pdf->SetFont('dejavuserif', 'I', 12);
        $pdf->Cell(55, 6, '(Ký, ghi rõ họ tên)', 0, 0, 'L');

        $pdf->SetFont('dejavuserif', '', 10);
        $pdf->SetXY(15, $pdf->getPageHeight() - 20);
        $pdf->Cell(30, 5, 'BM.18.01', 0, 2, 'L');
        $pdf->Cell(30, 5, '01/09/2026', 0, 0, 'L');
    }

    /**
     * Hai dòng đầu trang, dòng thứ hai căn giữa theo dòng thứ nhất.
     */
    private function drawPdfHeader(TCPDF $pdf): void
    {
        $pdf->setCellPaddings(0, 0, 0, 0);
        $pdf->SetFont('dejavuserif', 'B', 9);
        $line1 = 'LIÊN DOANH VIỆT- NGA VIETSOVPETRO';
        $width = $pdf->GetStringWidth($line1) + 2;
        $pdf->Cell($width, 5, $line1, 0, 1, 'C');
        $pdf->Cell($width, 5, 'XN ĐỊA VẬT LÝ GK', 0, 1, 'C');
        $pdf->SetFont('dejavuserif', '', 8);
    }

    /**
     * Vẽ phần chú thích ký hiệu và khối ký duyệt ở cuối PDF.
     */
    private function drawPdfFooter(TCPDF $pdf): void
    {
        $blockHeight = 55;
        if ($pdf->GetY() + $blockHeight > $pdf->getPageHeight() - 23) {
            $pdf->AddPage();
        }
        $pdf->SetLineWidth(0.3);
        $pdf->SetDrawColor(0, 0, 0);
        $pdf->SetTextColor(0, 0, 0);
        $top = $pdf->GetY() + 4;
        $boxX = 165;
        $boxW = 22;
        $boxH = 5;

        $pdf->SetFont('dejavuserif', 'I', 8);
        $pdf->SetXY(30, $top);
        $pdf->Cell(25, $boxH, 'Chú thích:', 0, 0, 'L');
        $pdf->Line(30, $top + $boxH - 0.8, 30 + $pdf->GetStringWidth('Chú thích:'), $top + $boxH - 0.8);

        $legend = [
            ['Bảo dưỡng nhỏ:', [255, 255, 0], 'TO', false],
            ['Bảo dưỡng lớn:', [255, 192, 0], 'TP', false],
            ['Đã thực hiện:', [255, 255, 0], '', true],
            ['Không thực hiện:', [255, 255, 0], '', true],
        ];
        foreach ($legend as $i => [$label, $color, $mark, $crossed]) {
            $y = $top + $i * $boxH;
            $pdf->SetFont('dejavusans', '', 8);
            $pdf->Text(100, $y + 1, '➢');
            $pdf->SetFont('dejavuserif', '', 8);
            $pdf->Text(105, $y + 1, $label);
            $pdf->SetFillColor($color[0], $color[1], $color[2]);
            $pdf->Rect($boxX, $y, $boxW, $boxH, 'DF');
            if ($mark !== '') {
                $pdf->SetXY($boxX, $y);
                $pdf->Cell($boxW, $boxH, $mark, 0, 0, 'C');
            }
            if ($crossed) {
                $pdf->Line($boxX, $y, $boxX + $boxW, $y + $boxH);
                if ($i === 3) {
                    $pdf->Line($boxX, $y + $boxH, $boxX + $boxW, $y);
                }
            }
        }

        $signY = $top + 4 * $boxH + 6;
        $pdf->SetFont('dejavuserif', 'B', 12);
        $pdf->SetXY(190, $signY);
        $pdf->Cell(60, 5, 'Lãnh đạo bộ phận', 0, 2, 'C');
        $pdf->SetFont('dejavuserif', '', 12);
        $pdf->Cell(60, 5, '(Ký, ghi rõ họ tên)', 0, 0, 'C');

        $visaY = $signY + 14;
        $pdf->SetXY(15, $visaY);
        $pdf->Cell(15, 4, 'VISA:', 0, 0, 'L');
        $pdf->Line(15, $visaY + 3.4, 15 + $pdf->GetStringWidth('VISA:'), $visaY + 3.4);
        $pdf->SetFont('dejavuserif', 'B', 12);
        $pdf->SetXY(45, $visaY);
        $pdf->Cell(50, 5, 'Xưởng SCTB ĐVL', 0, 2, 'C');
        $pdf->SetFont('dejavuserif', '', 12);
        $pdf->Cell(50, 5, '(Ký, ghi rõ họ tên)', 0, 0, 'C');

        $pdf->SetFont('dejavuserif', '', 10);
        $pdf->SetXY(15, $pdf->getPageHeight() - 23);
        $pdf->Cell(30, 5, 'BM25.09', 0, 2, 'L');
        $pdf->Cell(30, 5, '01/09/2026', 0, 0, 'L');
    }

    private function addOldWordFormDetails(\PhpOffice\PhpWord\Element\Section $section): void
    {
        $left = ['alignment' => 'left', 'spaceAfter' => 0, 'spaceBefore' => 0];
        $footer = $section->addFooter();
        $footer->addText('BM25.09', ['size' => 10], $left);
        $footer->addText('01/09/2026', ['size' => 10], $left);
    }

    /**
     * Xuất Word (.docx) cùng nội dung và bố cục khổ A4 ngang như bản PDF.
     */
    public function exportKeHoachWord(): void
    {
        $nam = self::NAM_KE_HOACH;
        $groups = $this->buildPrintGroups(trim((string)($_GET['search'] ?? '')), 'Word');
        $doiName = $this->teamName();

        $center = ['alignment' => 'center', 'spaceAfter' => 0];
        $left = ['alignment' => 'left', 'spaceAfter' => 0];
        $bold = ['bold' => true];
        $border = ['borderSize' => 4, 'borderColor' => '000000', 'valign' => 'center'];
        $yellow = ['bgColor' => 'FFFF00'];

        \PhpOffice\PhpWord\Settings::setOutputEscapingEnabled(true);
        $word = new \PhpOffice\PhpWord\PhpWord();
        $word->setDefaultFontName('Times New Roman');
        $word->setDefaultFontSize(12);
        $word->getSettings()->setThemeFontLang(new \PhpOffice\PhpWord\Style\Language('vi-VN'));
        $section = $word->addSection([
            'orientation' => 'landscape', 'pageSizeW' => 16838, 'pageSizeH' => 11906,
            'marginLeft' => 680, 'marginRight' => 680, 'marginTop' => 850, 'marginBottom' => 680,
        ]);

        $head = $section->addTable();
        foreach (['LIÊN DOANH VIỆT- NGA VIETSOVPETRO', 'XN ĐỊA VẬT LÝ GK'] as $line) {
            $head->addRow();
            $head->addCell(5200)->addText($line, $bold, $center);
        }
        $section->addTextBreak(1);
        $section->addText('KẾ HOẠCH BẢO TRÌ BẢO DƯỠNG MÁY MÓC THIẾT BỊ NĂM ' . $nam, ['bold' => true, 'size' => 14], $center);
        if ($doiName !== '') {
            $section->addText($doiName, $bold, $center);
        }
        $section->addTextBreak(1);

        $approve = $section->addTable();
        $approve->addRow();
        $approve->addCell(8900);
        $cell = $approve->addCell(6578);
        $cell->addText('Phê duyệt', [], $center);
        $cell->addText('Giám đốc XN Địa Vật Lý GK', $bold, $center);
        $cell->addTextBreak(2);
        $cell->addText(self::GIAM_DOC, $bold, $center);
        $section->addTextBreak(1);

        $widths = ['stt' => 900, 'ten' => 2800, 'sn' => 1850, 'nam' => 1250, 'chinh' => 1550, 'phu' => 1550, 'q' => 930, 'note' => 1868];
        $table = $section->addTable(['borderSize' => 4, 'borderColor' => '000000', 'cellMargin' => 50]);
        $table->addRow(null, ['tblHeader' => true, 'cantSplit' => true]);
        foreach (['stt' => 'STT', 'ten' => 'Tên thiết bị', 'sn' => 'Số S/N', 'nam' => 'Năm SX'] as $key => $label) {
            $table->addCell($widths[$key], $border + ['vMerge' => 'restart'])->addText($label, $bold, $center);
        }
        $table->addCell($widths['chinh'] + $widths['phu'], $border + ['gridSpan' => 2])->addText('Thực hiện', $bold, $center);
        $table->addCell($widths['q'] * 4, $border + ['gridSpan' => 4])->addText('Năm ' . $nam, $bold, $center);
        $table->addCell($widths['note'], $border + ['vMerge' => 'restart'])->addText('Ghi chú', $bold, $center);

        $table->addRow(null, ['tblHeader' => true, 'cantSplit' => true]);
        foreach (['stt', 'ten', 'sn', 'nam'] as $key) {
            $table->addCell($widths[$key], $border + ['vMerge' => 'continue']);
        }
        $table->addCell($widths['chinh'], $border)->addText('Chính', $bold, $center);
        $table->addCell($widths['phu'], $border)->addText('Phụ trợ', $bold, $center);
        for ($q = 1; $q <= 4; $q++) {
            $table->addCell($widths['q'], $border)->addText('Quí ' . $q, $bold, $center);
        }
        $table->addCell($widths['note'], $border + ['vMerge' => 'continue']);

        if (empty($groups)) {
            $table->addRow();
            $table->addCell(array_sum($widths) + $widths['q'] * 3, $border + ['gridSpan' => 11])
                ->addText('Chưa có thiết bị nào được chọn quý.', [], $center);
        }
        $groupNo = 0;
        foreach ($groups as $groupName => $items) {
            $groupNo++;
            $table->addRow(null, ['cantSplit' => true]);
            $table->addCell($widths['stt'], $border)->addText((string)$groupNo, $bold, $center);
            $table->addCell(array_sum($widths) + $widths['q'] * 3 - $widths['stt'], $border + ['gridSpan' => 10])
                ->addText($groupName, $bold, $left);
            foreach ($items as $i => $item) {
                $table->addRow(null, ['cantSplit' => true]);
                $table->addCell($widths['stt'], $border)->addText($groupNo . '.' . ($i + 1), [], $center);
                $nameCell = $table->addCell($widths['ten'], $border);
                $nameCell->addText($item['ten'], [], $left);
                if ($item['mavt'] !== '') {
                    $nameCell->addText($item['mavt'], [], $left);
                }
                $table->addCell($widths['sn'], $border)->addText($item['serial'], [], $center);
                $table->addCell($widths['nam'], $border)->addText($item['year'], [], $center);
                $table->addCell($widths['chinh'], $border)->addText($item['chinh'], [], $center);
                $table->addCell($widths['phu'], $border)->addText($item['phu'], [], $center);
                for ($q = 1; $q <= 4; $q++) {
                    $mark = (string)($item['marks'][$q] ?? '');
                    $table->addCell($widths['q'], $border + ($mark !== '' ? $yellow : []))->addText($mark, [], $center);
                }
                $table->addCell($widths['note'], $border)->addText($item['ghi_chu'], [], $left);
            }
        }

        $section->addTextBreak(1);
        $legend = $section->addTable();
        $items = [
            ['Bảo dưỡng nhỏ:', 'TO', 'FFFF00'],
            ['Bảo dưỡng lớn:', 'TP', 'FFC000'],
            ['Đã thực hiện:', '/', 'FFFF00'],
            ['Không thực hiện:', 'X', 'FFFF00'],
        ];
        foreach ($items as $i => [$label, $mark, $fill]) {
            $legend->addRow();
            $legend->addCell(2400)->addText($i === 0 ? 'Chú thích:' : '', ['italic' => true, 'underline' => 'single'], $left);
            $legend->addCell(1500);
            $legend->addCell(3400)->addText('➢ ' . $label, [], $left);
            $legend->addCell(1500, $border + ['bgColor' => $fill])->addText($mark, [], $center);
        }
        $section->addTextBreak(1);

        $sign = $section->addTable();
        $sign->addRow();
        $sign->addCell(9000);
        $leader = $sign->addCell(4500);
        $leader->addText('Lãnh đạo bộ phận', $bold + ['size' => 12], $center);
        $leader->addText('(Ký, ghi rõ họ tên)', ['size' => 12], $center);
        $section->addTextBreak(2);
        $visa = $section->addTable();
        $visa->addRow();
        $visa->addCell(1400)->addText('VISA:', ['underline' => 'single'], $left);
        $unit = $visa->addCell(3200);
        $unit->addText('Xưởng SCTB ĐVL', $bold + ['size' => 12], $center);
        $unit->addText('(Ký, ghi rõ họ tên)', ['size' => 12], $center);
        $this->addOldWordFormDetails($section);

        $filename = 'Ke_hoach_bao_duong_' . $nam . '.docx';
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Cache-Control: max-age=0');
        \PhpOffice\PhpWord\IOFactory::createWriter($word, 'Word2007')->save('php://output');
        exit;
    }

    private function unitLabel(string $value): string
    {
        $value = trim($value);
        $upper = mb_strtoupper($value, 'UTF-8');
        if (in_array($upper, ['CNM', 'RDNGA', 'XSCTBDVL'], true)) {
            return 'XSCTBĐVL';
        }
        if ($upper === 'PVT') {
            return 'Ban Vật tư-Hậu cần';
        }
        return $upper === 'DVLTH' ? 'ĐVLTH' : $value;
    }

    private function teamName(): string
    {
        $boPhanFilter = strtoupper(trim((string)($_GET['bophan'] ?? '')));
        $madv = $boPhanFilter !== '' ? $boPhanFilter : strtoupper($this->getUserMadv());
        if ($madv === 'KTKT') {
            return 'Đội Kiểm tra khai thác';
        }
        if ($madv === 'PVT') {
            return 'Ban Vật tư-Hậu cần';
        }
        if (khTamBdDoi($madv) === 'XSCTBĐVL') {
            $stmt = $this->db->prepare('SELECT tendv FROM donvi_iso WHERE TRIM(madv) IN (?, ?) LIMIT 1');
            $stmt->execute(['XSCTBĐVL', 'XSCTBDVL']);
            return trim((string)$stmt->fetchColumn()) ?: 'XSCTBĐVL';
        }
        return in_array($madv, ['TH', 'CNC', 'DVLTH'], true) ? 'Đội Địa vật lý tổng hợp' : '';
    }

    private function monthlyPrintTeamName(): string
    {
        $madv = trim((string)($_GET['bophan'] ?? '')) ?: $this->getUserMadv();
        $name = $this->teamName();
        if ($name !== '') {
            return $name;
        }
        if ($madv === '') {
            return '';
        }
        $team = khTamBdDoi($madv);
        $codes = $team === 'XSCTBĐVL' ? ['XSCTBĐVL', 'XSCTBDVL'] : [$madv];
        $stmt = $this->db->prepare('SELECT tendv FROM donvi_iso WHERE TRIM(madv) IN (' .
            implode(', ', array_fill(0, count($codes), '?')) . ') LIMIT 1');
        $stmt->execute($codes);
        $name = trim((string)$stmt->fetchColumn());
        if ($name === '') {
            throw new RuntimeException('Không tìm thấy tên đơn vị cho mã ' . $madv);
        }
        return $name;
    }

    /**
     * Lưu chọn / bỏ chọn một quý cho kế hoạch năm kế tiếp.
     */
    public function saveQuarter(): void
    {
        $input = $this->readJsonInput();
        $quarters = $this->parseQuarters($input['quarters'] ?? null);
        if ($quarters === null) {
            $this->jsonResponse(['success' => false, 'message' => 'Quý không hợp lệ'], 422);
        }

        try {
            if ($this->isStagedId($input['plan_id'] ?? 0)) {
                $this->saveStaged((int)$input['plan_id'], [
                    'qui_1' => $quarters[1], 'qui_2' => $quarters[2], 'qui_3' => $quarters[3], 'qui_4' => $quarters[4],
                ]);
            }
            $plan = $this->resolvePlan((int)($input['plan_id'] ?? 0), (int)($input['ref_id'] ?? 0), $quarters);
            if ($plan === null) {
                $this->jsonResponse(['success' => false, 'message' => 'Không tìm thấy thiết bị hoặc bạn không có quyền'], 404);
            }

            $stmt = $this->db->prepare(
                "UPDATE ke_hoach_bao_duong_dinh_ky_iso
                 SET qui_1 = :q1, qui_2 = :q2, qui_3 = :q3, qui_4 = :q4
                 WHERE id = :id AND nam = :nam"
            );
            $stmt->execute([
                ':q1' => $quarters[1], ':q2' => $quarters[2], ':q3' => $quarters[3], ':q4' => $quarters[4],
                ':id' => $plan['id'], ':nam' => self::NAM_KE_HOACH,
            ]);
            logBaoDuongActivity($this->db, 'UPDATE', (int)$plan['id'], null, [
                'operation' => 'plan_next_year_quarter', 'nam' => self::NAM_KE_HOACH,
                'qui_1' => $quarters[1], 'qui_2' => $quarters[2], 'qui_3' => $quarters[3], 'qui_4' => $quarters[4],
            ]);

            $this->jsonResponse(['success' => true, 'plan_id' => (int)$plan['id']]);
        } catch (Exception $e) {
            error_log('Error in saveQuarter: ' . $e->getMessage());
            $this->jsonResponse(['success' => false, 'message' => 'Có lỗi xảy ra khi lưu kế hoạch'], 500);
        }
    }

    /**
     * Lưu hàng loạt các quý đã hoàn thành năm 2026 làm kế hoạch 2027
     * cho những thiết bị chưa có dòng kế hoạch 2027.
     */
    public function applyDefaults(): void
    {
        $input = $this->readJsonInput();
        try {
            $created = 0;
            foreach ($this->buildRows(trim((string)($input['search'] ?? ''))) as $row) {
                if ($row['plan'] !== null || $row['ref'] === null) {
                    continue;
                }
                $quarters = $this->defaultQuarters($row['ref']);
                if (implode('', $quarters) === '') {
                    continue;
                }
                if ($this->resolvePlan(0, (int)$row['ref']['id'], $quarters) !== null) {
                    $created++;
                }
            }
            $this->jsonResponse(['success' => true, 'created' => $created]);
        } catch (Exception $e) {
            error_log('Error in applyDefaults: ' . $e->getMessage());
            $this->jsonResponse(['success' => false, 'message' => 'Có lỗi xảy ra khi lưu kế hoạch'], 500);
        }
    }

    /**
     * Lưu đơn vị làm chính / phụ cho kế hoạch năm kế tiếp.
     */
    public function saveDonVi(): void
    {
        $input = $this->readJsonInput();
        $chinh = trim((string)($input['donvi_lam_chinh'] ?? ''));
        $phu = trim((string)($input['donvi_lam_phu'] ?? ''));
        if (mb_strlen($chinh) > 50 || mb_strlen($phu) > 50) {
            $this->jsonResponse(['success' => false, 'message' => 'Tên đơn vị quá dài'], 422);
        }

        try {
            if ($this->isStagedId($input['plan_id'] ?? 0)) {
                $this->saveStaged((int)$input['plan_id'], ['donvi_chinh' => $chinh, 'donvi_phu' => $phu]);
            }
            $plan = $this->resolvePlan(
                (int)($input['plan_id'] ?? 0),
                (int)($input['ref_id'] ?? 0),
                $this->parseQuarters($input['quarters'] ?? null)
            );
            if ($plan === null) {
                $this->jsonResponse(['success' => false, 'message' => 'Không tìm thấy thiết bị hoặc bạn không có quyền'], 404);
            }

            $stmt = $this->db->prepare(
                "UPDATE ke_hoach_bao_duong_dinh_ky_iso
                 SET donvi_lam_chinh = :chinh, donvi_lam_phu = :phu
                 WHERE id = :id AND nam = :nam"
            );
            $stmt->execute([':chinh' => $chinh, ':phu' => $phu, ':id' => $plan['id'], ':nam' => self::NAM_KE_HOACH]);
            logBaoDuongActivity($this->db, 'UPDATE', (int)$plan['id'], null, [
                'operation' => 'plan_next_year_units', 'nam' => self::NAM_KE_HOACH,
                'donvi_lam_chinh' => $chinh, 'donvi_lam_phu' => $phu,
            ]);

            $this->jsonResponse(['success' => true, 'plan_id' => (int)$plan['id']]);
        } catch (Exception $e) {
            error_log('Error in saveDonVi: ' . $e->getMessage());
            $this->jsonResponse(['success' => false, 'message' => 'Có lỗi xảy ra khi lưu đơn vị'], 500);
        }
    }

    /**
     * Lưu ghi chú cho kế hoạch năm kế tiếp.
     */
    public function saveGhiChu(): void
    {
        $input = $this->readJsonInput();
        $ghiChu = trim((string)($input['ghi_chu'] ?? ''));
        if (mb_strlen($ghiChu) > self::GHI_CHU_MAX) {
            $this->jsonResponse(['success' => false, 'message' => 'Ghi chú tối đa ' . self::GHI_CHU_MAX . ' ký tự'], 422);
        }

        try {
            if ($this->isStagedId($input['plan_id'] ?? 0)) {
                $this->saveStaged((int)$input['plan_id'], ['ghi_chu' => $ghiChu]);
            }
            $plan = $this->resolvePlan(
                (int)($input['plan_id'] ?? 0),
                (int)($input['ref_id'] ?? 0),
                $this->parseQuarters($input['quarters'] ?? null)
            );
            if ($plan === null) {
                $this->jsonResponse(['success' => false, 'message' => 'Không tìm thấy thiết bị hoặc bạn không có quyền'], 404);
            }

            $stmt = $this->db->prepare('UPDATE ke_hoach_bao_duong_dinh_ky_iso SET ghi_chu = :ghi_chu WHERE id = :id AND nam = :nam');
            $stmt->execute([':ghi_chu' => $ghiChu, ':id' => $plan['id'], ':nam' => self::NAM_KE_HOACH]);
            logBaoDuongActivity($this->db, 'UPDATE', (int)$plan['id'], null, [
                'operation' => 'plan_next_year_note', 'nam' => self::NAM_KE_HOACH, 'ghi_chu' => $ghiChu,
            ]);

            $this->jsonResponse(['success' => true, 'plan_id' => (int)$plan['id']]);
        } catch (Exception $e) {
            error_log('Error in saveGhiChu: ' . $e->getMessage());
            $this->jsonResponse(['success' => false, 'message' => 'Có lỗi xảy ra khi lưu ghi chú'], 500);
        }
    }

    /**
     * Gộp các dòng kế hoạch của cùng một thiết bị (mỗi quí một dòng) thành một dòng có đủ các quí.
     * Dòng đại diện là dòng có id nhỏ nhất; merged_ids liệt kê mọi dòng đã gộp.
     */
    private static function mergeByDevice(array $plans, bool $isReference, array $protectedIds = []): array
    {
        $groups = [];
        foreach ($plans as $plan) {
            $key = isset($protectedIds[(int)$plan['id']]) ? 'plan:' . (int)$plan['id'] : self::planKeys($plan)[0];
            $groups[$key][] = $plan;
        }

        $merged = [];
        foreach ($groups as $group) {
            usort($group, static fn(array $a, array $b): int => (int)$a['id'] <=> (int)$b['id']);
            $first = $group[0];
            $first['merged_ids'] = array_map(static fn(array $p): int => (int)$p['id'], $group);

            $pickFirst = static function (string $field) use ($group): string {
                foreach ($group as $p) {
                    $value = trim((string)($p[$field] ?? ''));
                    if ($value !== '') {
                        return (string)$p[$field];
                    }
                }
                return '';
            };
            foreach (['donvi_lam_chinh', 'donvi_lam_phu', 'ghi_chu'] as $field) {
                if (array_key_exists($field, $first)) {
                    $first[$field] = $pickFirst($field);
                }
            }
            for ($q = 1; $q <= 4; $q++) {
                $first['qui_' . $q] = $pickFirst('qui_' . $q);
                $done = array_filter($group, static fn(array $p): bool => !empty($p['qui_' . $q . '_hoantat']));
                if ($done || array_key_exists('qui_' . $q . '_hoantat', $first)) {
                    $first['qui_' . $q . '_hoantat'] = $done ? 1 : 0;
                }
            }
            if ($isReference) {
                $dates = [];
                $people = [];
                foreach ($group as $p) {
                    if (trim((string)($p['ngay_thuc_hien'] ?? '')) !== '') {
                        $dates[] = $p['ngay_thuc_hien'];
                    }
                    foreach ($p['cac_nguoi_thuc_hien'] ?? [] as $name) {
                        $people[$name] = $name;
                    }
                }
                $first['ngay_thuc_hien_list'] = $dates;
                if ($people) {
                    $first['cac_nguoi_thuc_hien'] = array_values($people);
                }
            }
            $merged[] = $first;
        }
        return $merged;
    }

    /**
     * Ghép từng thiết bị của kế hoạch 2026 với dòng kế hoạch 2027 tương ứng (nếu đã có).
     * Thiết bị có nhiều dòng (mỗi quí một dòng) được gộp thành một dòng.
     * Dòng 2027 không có dòng 2026 tương ứng được đặt cuối danh sách.
     *
     * @return array<int, array{ref: ?array, plan: ?array}>
     */
    private function buildRows(string $search): array
    {
        $refFetched = $this->loadHoSoExecutionInfo($this->fetchPlans(self::NAM_THAM_KHAO, $search));
        $targetFetched = $this->fetchPlans(self::NAM_KE_HOACH, $search);
        $rows = self::pairRows($refFetched, $targetFetched, $this->protectedPlanIds($targetFetched));

        $staged = $this->loadStagedTeams();
        $this->stagedTeamNames = array_keys($staged);
        if ($staged === []) {
            return $rows;
        }
        // Ghép tham khảo trên toàn bộ danh sách vì tên trong Excel có thể khác tên trong danh mục.
        $allRefs = $search === '' ? $refFetched
            : $this->loadHoSoExecutionInfo($this->fetchPlans(self::NAM_THAM_KHAO, ''));
        return $this->replaceWithStagedRows($rows, $staged, $allRefs, $search);
    }

    private array $stagedTeamNames = [];

    private function loadStagedTeams(): array
    {
        if ($this->isAdmin()) {
            $teams = ['ĐVLTH', 'KTKT', 'PVT', 'XSCTBĐVL'];
        } else {
            $team = khTamBdDoi($this->getUserMadv());
            $teams = $team === null ? [] : [$team];
        }
        return $teams === [] ? [] : khTamBdTheoDoi($this->db, self::NAM_KE_HOACH, $teams);
    }

    /** Thay toàn bộ dòng của các đội đã import bằng dòng trong bảng tạm, theo thứ tự file Excel. */
    private function replaceWithStagedRows(array $rows, array $staged, array $refPlans, string $search): array
    {
        // Thiết bị XSCTBĐVL làm cho đơn vị khác nằm trong danh sách XSCTBĐVL, không hiện lặp ở kế hoạch chính.
        $xsctKeys = array_fill_keys(array_map(
            static fn(array $item): string => khTamBdThietBiKey($item['ten_thietbi'], $item['so_may']),
            $staged['XSCTBĐVL'] ?? []
        ), true);
        $teamOf = static function (array $plan) use ($xsctKeys): string {
            if (khTamBdDoi((string)($plan['donvi_lam_chinh'] ?? '')) === 'XSCTBĐVL'
                && (isset($xsctKeys[khTamBdThietBiKey($plan['ten_thietbi'] ?? '', $plan['so_serial'] ?? '')])
                    || isset($xsctKeys[khTamBdThietBiKey($plan['device_tenvt'] ?? '', $plan['so_serial'] ?? '')]))) {
                return 'XSCTBĐVL';
            }
            $madv = trim((string)($plan['device_madv'] ?? ''));
            return (string)khTamBdDoi($madv !== '' ? $madv : (string)($plan['donvi_lam_phu'] ?? ''));
        };
        $rows = array_values(array_filter($rows, static fn(array $row): bool => !isset($staged[$teamOf($row['plan'] ?? $row['ref'])])));

        $refs = [];
        foreach (self::mergeByDevice($refPlans, true) as $ref) {
            $refs[$teamOf($ref)][] = $ref;
        }
        foreach ($staged as $team => $items) {
            $plans = array_map(static fn(array $item): array => khTamBdPlan($item, $team), $items);
            $matched = khTamBdGhepThamKhao($plans, $refs[$team] ?? []);
            foreach ($plans as $i => $plan) {
                if ($search !== '' && mb_stripos($plan['ten_thietbi'], $search, 0, 'UTF-8') === false
                    && mb_stripos($plan['so_serial'], $search, 0, 'UTF-8') === false) {
                    continue;
                }
                $ref = $matched[$i] ?? null;
                if ($plan['mamay'] === '') {
                    $plan['mamay'] = (string)($ref['mamay'] ?? '');
                }
                $rows[] = ['ref' => $ref, 'plan' => $plan, 'temp_stt' => $team === 'ĐVLTH' ? $items[$i]['stt'] : null];
            }
        }
        return $rows;
    }

    private function isStagedId(mixed $id): bool
    {
        return is_numeric($id) && (int)$id > KH_BD_TAM_ID;
    }

    /** Dòng bảng tạm thuộc bản import mới nhất của đội mà người dùng được xem. */
    private function findStagedRow(int $id): ?array
    {
        foreach ($this->loadStagedTeams() as $team => $items) {
            foreach ($items as $item) {
                if (KH_BD_TAM_ID + (int)$item['id'] === $id) {
                    return $item + ['team' => $team];
                }
            }
        }
        return null;
    }

    private function requireStagedRow(int $id): array
    {
        $row = $this->findStagedRow($id);
        if ($row === null) {
            $this->jsonResponse(['success' => false, 'message' => 'Không tìm thấy dòng kế hoạch hoặc đã có bản import mới. Hãy tải lại trang.'], 404);
        }
        return $row;
    }

    private function updateStagedRow(array $row, array $values): void
    {
        // Màu gốc trong Excel không còn đúng khi người dùng đổi ký hiệu quý.
        for ($q = 1; $q <= 4; $q++) {
            if (isset($values["qui_$q"]) && trim((string)$row["qui_$q"]) !== $values["qui_$q"]) {
                $values["mau_qui_$q"] = null;
            }
        }
        if (($row['team'] ?? '') === 'XSCTBĐVL') {
            $values += $this->quarterMonthChanges($row, $values);
        }
        $set = [];
        $params = [':id' => (int)$row['id']];
        foreach ($values as $column => $value) {
            $set[] = "$column = :$column";
            $params[":$column"] = $value;
        }
        $this->db->prepare('UPDATE kh_tam_baoduong SET ' . implode(', ', $set) . ' WHERE id = :id')->execute($params);
        $this->logStaged('UPDATE', (int)$row['id'], array_intersect_key($row, $values), $values);
    }

    /**
     * Giữ tháng (dùng khi in) khớp với quý: bỏ quý thì bỏ tháng, chọn quý chưa có tháng thì lấy cả quý.
     *
     * @return array<string, int>
     */
    private function quarterMonthChanges(array $row, array $values): array
    {
        $changes = [];
        for ($q = 1; $q <= 4; $q++) {
            if (!isset($values["qui_$q"])) {
                continue;
            }
            $columns = array_map(static fn(int $month): string => 'thang_' . $month, range($q * 3 - 2, $q * 3));
            $hasMonth = array_filter($columns, static fn(string $column): bool => !empty($row[$column])) !== [];
            $planned = $values["qui_$q"] !== '';
            if ($planned !== $hasMonth) {
                $changes += array_fill_keys($columns, (int)$planned);
            }
        }
        return $changes;
    }

    private function saveStaged(int $id, array $values): void
    {
        $this->updateStagedRow($this->requireStagedRow($id), $values);
        $this->jsonResponse(['success' => true, 'plan_id' => $id]);
    }

    private function logStaged(string $action, int $rowId, ?array $old, ?array $new): void
    {
        require_once __DIR__ . '/../includes/ActivityLogger.php';
        (new ActivityLogger($this->db))->log('kh_tam_baoduong', $action, $rowId, $old, $new);
    }

    private function saveStagedDevice(int $id, array $input): void
    {
        foreach (['tenvt', 'somay', 'mamay', 'nam_sx'] as $field) {
            if (!isset($input[$field]) || !is_string($input[$field])) {
                throw new InvalidArgumentException('Dữ liệu thiết bị không hợp lệ');
            }
        }
        $row = $this->requireStagedRow($id);
        $ten = trim($input['tenvt']);
        $serial = trim($input['somay']);
        $maMay = trim($input['mamay']);
        $nhomLoai = isset($input['nhom_loai']) && is_string($input['nhom_loai']) && $this->hasNhomLoai()
            ? trim($input['nhom_loai']) : null;
        // Cột latin1 lưu UTF-8 nên giới hạn tính theo byte.
        if ($ten === '' || strlen($ten) > 500 || strlen($serial) > 255 || strlen($maMay) > 255 || strlen((string)$nhomLoai) > 255) {
            throw new InvalidArgumentException('Tên thiết bị không được trống hoặc dữ liệu quá dài');
        }
        $values = ['ten_thietbi' => $ten, 'so_may' => $serial];
        $ngay = $this->parseManufacturingYear($input['nam_sx']);
        $values['nam_sx'] = $ngay === null ? '' : substr($ngay, 0, 4);
        if ($nhomLoai !== null && $nhomLoai !== khTamBdNhomLoai((string)$row['nhom'])) {
            $values['nhom'] = $nhomLoai;
        }
        // Mã máy đang hiển thị có thể lấy từ tham khảo năm trước; chỉ lưu khi người dùng sửa.
        if ($maMay !== $this->displayedStagedPlan($id)['mamay']) {
            $values['ma_may'] = $maMay;
        }
        $this->updateStagedRow($row, $values);

        $plan = $this->displayedStagedPlan($id);
        $this->jsonResponse(['success' => true, 'staged' => true, 'device' => $this->stagedDevice($plan)]);
    }

    private function displayedStagedPlan(int $id): array
    {
        foreach ($this->buildRows('') as $row) {
            if ((int)($row['plan']['id'] ?? 0) === $id) {
                return $row['plan'];
            }
        }
        $this->jsonResponse(['success' => false, 'message' => 'Không tìm thấy dòng kế hoạch. Hãy tải lại trang.'], 404);
    }

    private function stagedDevice(array $plan): array
    {
        return [
            'stt' => $plan['id'], 'tenvt' => $plan['ten_thietbi'], 'somay' => $plan['so_serial'], 'mamay' => $plan['mamay'],
            'nhom_loai' => $plan['nhom_loai'], 'ngayktsd' => $plan['ngayktsd'], 'madv' => $plan['device_madv'],
        ];
    }

    private function addStagedRow(string $team, array $items, array $data, array $quarters): void
    {
        foreach (['ten' => 500, 'serial' => 255, 'mamay' => 255, 'nhom_loai' => 255] as $field => $max) {
            if (strlen($data[$field]) > $max) {
                $this->jsonResponse(['success' => false, 'message' => 'Dữ liệu nhập quá dài'], 422);
            }
        }
        $key = $this->planKeys(['ten_thietbi' => $data['ten'], 'so_serial' => $data['serial']]);
        $line = $stt = 0;
        $nhom = $data['nhom_loai'];
        foreach ($items as $item) {
            if ($this->planKeys(['ten_thietbi' => $item['ten_thietbi'], 'so_serial' => $item['so_may']]) === $key) {
                $this->jsonResponse(['success' => false, 'message' => 'Thiết bị này đã có trong danh sách'], 409);
            }
            $line = max($line, (int)$item['dong_excel']);
            $stt = max($stt, (int)$item['stt']);
            if ($data['nhom_loai'] !== '' && khTamBdNhomLoai((string)$item['nhom']) === $data['nhom_loai']) {
                $nhom = (string)$item['nhom'];
            }
        }
        $file = khTamBdBanMoiNhat($this->db, self::NAM_KE_HOACH, $team);
        $values = [
            'file_id' => (int)$file['id'], 'dong_excel' => $line + 1, 'stt' => (string)($stt + 1), 'nhom' => $nhom,
            'ten_thietbi' => $data['ten'], 'so_may' => $data['serial'], 'nam_sx' => $data['nam_sx'],
            'donvi_chinh' => $data['chinh'], 'donvi_phu' => $data['phu'], 'ghi_chu' => $data['ghi_chu'],
            'qui_1' => $quarters[1], 'qui_2' => $quarters[2], 'qui_3' => $quarters[3], 'qui_4' => $quarters[4],
        ];
        if ($team === 'XSCTBĐVL') {
            $values += $this->quarterMonthChanges([], $values);
        }
        if ($data['mamay'] !== '') {
            $values['ma_may'] = $data['mamay'];
        }
        $this->db->prepare('INSERT INTO kh_tam_baoduong (' . implode(', ', array_keys($values)) . ') VALUES ('
            . implode(', ', array_fill(0, count($values), '?')) . ')')->execute(array_values($values));
        $rowId = (int)$this->db->lastInsertId();
        $this->logStaged('INSERT', $rowId, null, $values);
        $this->jsonResponse(['success' => true, 'plan_id' => KH_BD_TAM_ID + $rowId, 'device_created' => false]);
    }

    /**
     * Gộp và ghép các dòng kế hoạch hai năm đúng như danh sách; đồng bộ bảng tạm dùng chung hàm này.
     *
     * @return array<int, array{ref: ?array, plan: ?array}>
     */
    public static function pairRows(array $refFetched, array $targetFetched, array $protectedIds): array
    {
        $refPlans = self::mergeByDevice($refFetched, true);
        $targetPlans = self::mergeByDevice($targetFetched, false, $protectedIds);

        $targetById = [];
        $idsByKey = [];
        foreach ($targetPlans as $target) {
            $targetById[(int)$target['id']] = $target;
            foreach (self::planKeys($target) as $key) {
                $idsByKey[$key][] = (int)$target['id'];
            }
        }

        $used = [];
        $rows = [];
        foreach ($refPlans as $ref) {
            $matchedId = null;
            foreach (self::planKeys($ref) as $key) {
                foreach ($idsByKey[$key] ?? [] as $candidateId) {
                    if (!isset($used[$candidateId])) {
                        $matchedId = $candidateId;
                        break 2;
                    }
                }
            }
            if ($matchedId !== null) {
                $used[$matchedId] = true;
            }
            $rows[] = ['ref' => $ref, 'plan' => $matchedId !== null ? $targetById[$matchedId] : null];
        }
        foreach ($targetById as $id => $target) {
            if (!isset($used[$id])) {
                $rows[] = ['ref' => null, 'plan' => $target];
            }
        }
        return $rows;
    }

    private ?bool $nhomLoaiColumn = null;

    /**
     * Cột thietbi_iso.nhom_loai có thể chưa được thêm trên DB; khi đó bỏ qua nhóm loại thay vì làm hỏng trang.
     */
    private function hasNhomLoai(): bool
    {
        if ($this->nhomLoaiColumn === null) {
            try {
                $this->db->query('SELECT nhom_loai FROM thietbi_iso WHERE 1 = 0')->closeCursor();
                $this->nhomLoaiColumn = true;
            } catch (PDOException $e) {
                $this->nhomLoaiColumn = false;
            }
        }
        return $this->nhomLoaiColumn;
    }

    private function loadNhomLoaiOptions(?string $unit = null): array
    {
        $madv = $unit ?? $this->getUserMadv();
        if ($madv === '' || !$this->hasNhomLoai()) {
            return [];
        }
        $stmt = $this->db->prepare(
            "SELECT TRIM(ten_homay) AS nhom_loai FROM homay_iso
             WHERE TRIM(donvi) = :donvi AND ten_homay IS NOT NULL AND TRIM(ten_homay) <> ''
             UNION
             SELECT TRIM(nhom_loai) FROM thietbi_iso
             WHERE TRIM(madv) = :madv AND nhom_loai IS NOT NULL AND TRIM(nhom_loai) <> ''
             ORDER BY 1"
        );
        $stmt->execute([':donvi' => $madv, ':madv' => $madv]);
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    private function fetchPlans(int $nam, string $search): array
    {
        $nhomLoai = $this->hasNhomLoai()
            ? ', (SELECT t.nhom_loai FROM thietbi_iso t WHERE t.stt = k.thietbi_id LIMIT 1) AS nhom_loai'
            : '';
        $sql = 'SELECT k.*, (SELECT t.tenvt FROM thietbi_iso t WHERE t.stt = k.thietbi_id LIMIT 1) AS device_tenvt,
                       (SELECT t.ngayktsd FROM thietbi_iso t WHERE t.stt = k.thietbi_id LIMIT 1) AS ngayktsd,
                       (SELECT t.mamay FROM thietbi_iso t WHERE t.stt = k.thietbi_id LIMIT 1) AS mamay,
                       (SELECT t.mavt FROM thietbi_iso t WHERE t.stt = k.thietbi_id LIMIT 1) AS mavt,
                       (SELECT t.madv FROM thietbi_iso t WHERE t.stt = k.thietbi_id LIMIT 1) AS device_madv'
                . $nhomLoai . '
                FROM ke_hoach_bao_duong_dinh_ky_iso k WHERE k.nam = :nam';
        $params = [':nam' => $nam];
        $this->applyDonViFilter($sql, $params, 'k');
        if ($search !== '') {
            $sql .= ' AND (k.ten_thietbi LIKE :search1 OR k.so_serial LIKE :search2
                          OR EXISTS (SELECT 1 FROM thietbi_iso t WHERE t.stt = k.thietbi_id AND t.tenvt LIKE :search3))';
            $params[':search1'] = '%' . $search . '%';
            $params[':search2'] = '%' . $search . '%';
            $params[':search3'] = '%' . $search . '%';
        }
        $sql .= ' ORDER BY k.ten_thietbi ASC, k.so_serial ASC, k.id ASC';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    private function findEditableDevice(int $id, bool $lock = false): ?array
    {
        $columns = 'stt, mavt, tenvt, somay, model, madv, ngayktsd, mamay' . ($this->hasNhomLoai() ? ', nhom_loai' : '');
        $sql = 'SELECT ' . $columns . ' FROM thietbi_iso WHERE stt = :id';
        $params = [':id' => $id];
        if (!$this->isAdmin()) {
            $scope = $this->getMadvScope();
            if ($scope === []) {
                return null;
            }
            $placeholders = [];
            foreach ($scope as $i => $unit) {
                $key = ':unit' . $i;
                $placeholders[] = $key;
                $params[$key] = $unit;
            }
            $sql .= ' AND TRIM(madv) IN (' . implode(',', $placeholders) . ')';
        }
        $stmt = $this->db->prepare($sql . ($lock ? ' FOR UPDATE' : ''));
        $stmt->execute($params);
        $device = $stmt->fetch(PDO::FETCH_ASSOC);
        return $device ?: null;
    }

    public function getDevice(): void
    {
        $input = $this->readJsonInput();
        $id = filter_var($input['device_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) {
            $this->jsonResponse(['success' => false, 'message' => 'Thiết bị không hợp lệ'], 422);
        }
        try {
            if ($this->isStagedId($id)) {
                $plan = $this->displayedStagedPlan($id);
                $sameTeam = array_filter($this->buildRows(''), fn(array $row): bool => $this->isStagedId($row['plan']['id'] ?? 0)
                    && $row['plan']['device_madv'] === $plan['device_madv']);
                $this->jsonResponse([
                    'success' => true, 'device' => $this->stagedDevice($plan),
                    'nhom_loai_options' => $this->collectNhomLoai($sameTeam),
                    'has_nhom_loai' => $this->hasNhomLoai(),
                ]);
            }
            $device = $this->findEditableDevice($id);
            if ($device === null) {
                $this->jsonResponse(['success' => false, 'message' => 'Không tìm thấy thiết bị hoặc bạn không có quyền'], 404);
            }
            $this->jsonResponse([
                'success' => true, 'device' => $device,
                'nhom_loai_options' => $this->loadNhomLoaiOptions(trim((string)$device['madv'])),
                'has_nhom_loai' => $this->hasNhomLoai(),
            ]);
        } catch (Exception $e) {
            error_log('Error in getDevice: ' . $e->getMessage());
            $this->jsonResponse(['success' => false, 'message' => 'Không tải được thông tin thiết bị'], 500);
        }
    }

    public function saveDevice(): void
    {
        $input = $this->readJsonInput();
        $id = filter_var($input['device_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) {
            $this->jsonResponse(['success' => false, 'message' => 'Thiết bị không hợp lệ'], 422);
        }
        try {
            if ($this->isStagedId($id)) {
                $this->saveStagedDevice($id, $input);
            }
            $this->db->beginTransaction();
            $device = $this->findEditableDevice($id, true);
            if ($device === null) {
                $this->db->rollBack();
                $this->jsonResponse(['success' => false, 'message' => 'Không tìm thấy thiết bị hoặc bạn không có quyền'], 404);
            }
            $updated = $this->updateDeviceDetails($device, $input);
            require_once __DIR__ . '/../includes/ActivityLogger.php';
            (new ActivityLogger($this->db))->log('thietbi_iso', 'UPDATE', $id, $device, $updated);
            $this->db->commit();
            $this->jsonResponse(['success' => true, 'device' => $updated]);
        } catch (InvalidArgumentException $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422);
        } catch (Exception $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            error_log('Error in saveDevice: ' . $e->getMessage());
            $this->jsonResponse(['success' => false, 'message' => 'Không lưu được thiết bị'], 500);
        }
    }

    private function updateDeviceDetails(array $device, array $input): array
    {
        foreach (['tenvt', 'somay', 'mamay', 'nam_sx'] as $field) {
            if (!isset($input[$field]) || !is_string($input[$field])) {
                throw new InvalidArgumentException('Dữ liệu thiết bị không hợp lệ');
            }
        }
        $ten = trim($input['tenvt']);
        $serial = trim($input['somay']);
        $maMay = trim($input['mamay']);
        $hasNhomLoai = $this->hasNhomLoai() && isset($input['nhom_loai']) && is_string($input['nhom_loai']);
        $nhomLoai = $hasNhomLoai ? trim($input['nhom_loai']) : '';
        if ($maMay === '') {
            $maMay = implode('-', array_filter([trim((string)$device['mavt']), trim((string)$device['model']), $serial], static fn($p) => $p !== ''));
        }
        if ($ten === '' || mb_strlen($ten) > 255 || mb_strlen($serial) > 100 || mb_strlen($maMay) > 255
            || mb_strlen($nhomLoai) > self::NHOM_LOAI_MAX) {
            throw new InvalidArgumentException('Tên thiết bị không được trống hoặc dữ liệu quá dài');
        }
        $ngay = $this->parseManufacturingYear($input['nam_sx']);
        $currentDate = $device['ngayktsd'];
        $ngay = $ngay === null ? '1970-01-01' : $ngay;
        if (substr((string)$currentDate, 0, 4) === substr($ngay, 0, 4)) {
            $ngay = $currentDate;
        }
        if ($serial !== (string)$device['somay']) {
            $stmt = $this->db->prepare(
                'SELECT stt FROM thietbi_iso WHERE mavt = :mavt AND model = :model AND somay = :somay AND stt <> :id'
            );
            $stmt->execute([':mavt' => $device['mavt'], ':model' => $device['model'], ':somay' => $serial, ':id' => $device['stt']]);
            if ($stmt->fetchColumn() !== false) {
                throw new InvalidArgumentException('Mã vật tư, model và S/N đã thuộc thiết bị khác');
            }
        }
        $sql = 'UPDATE thietbi_iso SET tenvt = :ten, somay = :serial, mamay = :mamay';
        $params = [':ten' => $ten, ':serial' => $serial, ':mamay' => $maMay, ':id' => $device['stt']];
        if ($hasNhomLoai) {
            $sql .= ', nhom_loai = :nhom_loai';
            $params[':nhom_loai'] = $nhomLoai;
        }
        if ($ngay !== $currentDate) {
            $sql .= ', ngayktsd = :ngay';
            $params[':ngay'] = $ngay;
        }
        $stmt = $this->db->prepare($sql . ' WHERE stt = :id');
        $stmt->execute($params);
        $updated = $this->findEditableDevice((int)$device['stt']);
        if ($updated === null || $updated['tenvt'] !== $ten || $updated['somay'] !== $serial
            || $updated['mamay'] !== $maMay || $updated['ngayktsd'] !== $ngay
            || ($hasNhomLoai && (string)$updated['nhom_loai'] !== $nhomLoai)) {
            throw new InvalidArgumentException('Dữ liệu thiết bị không lưu được đầy đủ; vui lòng kiểm tra độ dài và năm');
        }
        return $updated;
    }

    /**
     * Khóa ghép dòng giữa hai năm: ID thiết bị (nếu có) rồi đến tên + số S/N.
     *
     * @return string[]
     */
    private static function planKeys(array $plan): array
    {
        $keys = [];
        if ((int)($plan['thietbi_id'] ?? 0) > 0) {
            $keys[] = 'id:' . (int)$plan['thietbi_id'];
        }
        $keys[] = 'sn:' . mb_strtolower(trim((string)($plan['ten_thietbi'] ?? '')), 'UTF-8')
            . '|' . mb_strtolower(trim((string)($plan['so_serial'] ?? '')), 'UTF-8');
        return $keys;
    }

    /**
     * Thêm một thiết bị mới (nhập tay) vào kế hoạch năm kế tiếp.
     * Nếu tên + S/N chưa có trong thietbi_iso thì tự tạo thiết bị mới (thuộc đơn vị của người dùng)
     * rồi gắn vào kế hoạch; nếu đã có trong danh sách kế hoạch thì từ chối.
     */
    public function addRow(): void
    {
        $input = $this->readJsonInput();
        $ten = trim((string)($input['ten_thietbi'] ?? ''));
        $serial = trim((string)($input['so_serial'] ?? ''));
        $maMay = trim((string)($input['mamay'] ?? ''));
        $nhomLoai = $this->hasNhomLoai() ? trim((string)($input['nhom_loai'] ?? '')) : '';
        try {
            $ngayKtsd = $this->parseManufacturingYear($input['nam_sx'] ?? null);
        } catch (InvalidArgumentException $e) {
            $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422);
        }
        $chinh = trim((string)($input['donvi_lam_chinh'] ?? ''));
        $phu = trim((string)($input['donvi_lam_phu'] ?? ''));
        $ghiChu = trim((string)($input['ghi_chu'] ?? ''));
        $quarters = $this->parseQuarters($input['quarters'] ?? null) ?? [1 => '', 2 => '', 3 => '', 4 => ''];

        if ($ten === '') {
            $this->jsonResponse(['success' => false, 'message' => 'Vui lòng nhập tên thiết bị'], 422);
        }
        if (mb_strlen($ten) > 255 || mb_strlen($serial) > 100 || mb_strlen($maMay) > 255
            || mb_strlen($chinh) > 50 || mb_strlen($phu) > 50 || mb_strlen($nhomLoai) > self::NHOM_LOAI_MAX
            || mb_strlen($ghiChu) > self::GHI_CHU_MAX) {
            $this->jsonResponse(['success' => false, 'message' => 'Dữ liệu nhập quá dài'], 422);
        }

        try {
            // Admin thêm dòng cho đội nào thì theo ĐV Phụ, không chọn thì theo đơn vị của tài khoản.
            $team = ($this->isAdmin() ? khTamBdDoi($phu) : null) ?? khTamBdDoi($this->getUserMadv());
            $staged = $team === null ? [] : $this->loadStagedTeams();
            if (isset($staged[$team])) {
                $this->addStagedRow($team, $staged[$team], [
                    'ten' => $ten, 'serial' => $serial, 'mamay' => $maMay, 'nhom_loai' => $nhomLoai,
                    'nam_sx' => $ngayKtsd === null ? '' : substr($ngayKtsd, 0, 4),
                    'chinh' => $chinh, 'phu' => $phu, 'ghi_chu' => $ghiChu,
                ], $quarters);
            }
            $thietbiId = $this->findThietbiId($ten, $serial);
            $deviceExistsElsewhere = $thietbiId === null && !$this->isAdmin()
                && $this->findThietbiId($ten, $serial, false) !== null;
            if ($deviceExistsElsewhere) {
                $this->jsonResponse(['success' => false, 'message' => 'Thiết bị trùng tên + S/N đã thuộc đơn vị khác'], 409);
            }
            if ($thietbiId !== null && ($maMay !== '' || $nhomLoai !== '')) {
                $stmt = $this->db->prepare('SELECT madv FROM thietbi_iso WHERE stt = :stt');
                $stmt->execute([':stt' => $thietbiId]);
                if (trim((string)$stmt->fetchColumn()) !== $this->getUserMadv()) {
                    $this->jsonResponse(['success' => false, 'message' => 'Không thể sửa thông tin thiết bị thuộc đơn vị khác'], 422);
                }
            }

            $candidateKeys = $this->planKeys(['thietbi_id' => $thietbiId, 'ten_thietbi' => $ten, 'so_serial' => $serial]);
            foreach ($this->buildRows('') as $row) {
                foreach (array_filter([$row['ref'], $row['plan']]) as $existing) {
                    if (array_intersect($candidateKeys, $this->planKeys($existing)) !== []) {
                        $this->jsonResponse(['success' => false, 'message' => 'Thiết bị này đã có trong danh sách'], 409);
                    }
                }
            }

            $madv = $this->getUserMadv();
            if ($thietbiId === null && $madv === '' && !$this->isAdmin()) {
                $this->jsonResponse(['success' => false, 'message' => 'Tài khoản chưa có đơn vị nên không thể thêm thiết bị mới'], 422);
            }
            if ($thietbiId === null && $madv === '' && $ngayKtsd !== null) {
                $this->jsonResponse([
                    'success' => false,
                    'message' => 'Không thể lưu Năm SX vì thiết bị chưa có trong danh mục thiết bị',
                ], 422);
            }
            $deviceCreated = false;
            $this->db->beginTransaction();
            if ($thietbiId === null && $madv !== '') {
                $thietbiId = $this->createDevice($ten, $serial, $madv, $ngayKtsd ?? '1970-01-01', $maMay);
                $deviceCreated = true;
            } elseif ($thietbiId !== null && $ngayKtsd !== null) {
                $stmt = $this->db->prepare('UPDATE thietbi_iso SET ngayktsd = :ngayktsd WHERE stt = :stt');
                $stmt->execute([':ngayktsd' => $ngayKtsd, ':stt' => $thietbiId]);
            }
            if ($thietbiId !== null && $nhomLoai !== '') {
                $stmt = $this->db->prepare('UPDATE thietbi_iso SET nhom_loai = :nhom_loai WHERE stt = :stt');
                $stmt->execute([':nhom_loai' => $nhomLoai, ':stt' => $thietbiId]);
            }
            if (!$deviceCreated && $thietbiId !== null && $maMay !== '') {
                $this->updateMachineCode($thietbiId, $maMay);
            }
            $newId = $this->insertPlan([
                'thietbi_id' => $thietbiId, 'ten_thietbi' => $ten, 'so_serial' => $serial, 'nhomsc' => '',
                'donvi_lam_chinh' => $chinh, 'donvi_lam_phu' => $phu, 'ghi_chu' => $ghiChu,
            ], $quarters);
            $this->db->commit();

            logBaoDuongActivity($this->db, 'INSERT', $newId, null, [
                'operation' => 'plan_next_year_add_row', 'nam' => self::NAM_KE_HOACH,
                'ten_thietbi' => $ten, 'so_serial' => $serial, 'thietbi_id' => $thietbiId,
                'device_created' => $deviceCreated, 'ngayktsd' => $ngayKtsd, 'mamay' => $maMay,
            ]);
            $this->jsonResponse(['success' => true, 'plan_id' => $newId, 'device_created' => $deviceCreated]);
        } catch (InvalidArgumentException $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422);
        } catch (Exception $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            error_log('Error in addRow: ' . $e->getMessage());
            $this->jsonResponse(['success' => false, 'message' => 'Có lỗi xảy ra khi thêm dòng'], 500);
        }
    }

    /**
     * Xóa vĩnh viễn thiết bị của một dòng: kế hoạch 2026 và 2027 (kể cả dòng bảng tạm) và thiết bị trong danh mục.
     * Từ chối khi thiết bị còn hồ sơ sửa chữa hoặc kế hoạch của năm khác.
     */
    public function deleteRow(): void
    {
        $input = $this->readJsonInput();
        $options = ['options' => ['min_range' => 1]];
        $planId = (int)filter_var($input['plan_id'] ?? null, FILTER_VALIDATE_INT, $options);
        $refId = (int)filter_var($input['ref_id'] ?? null, FILTER_VALIDATE_INT, $options);
        if ($planId === 0 && $refId === 0) {
            $this->jsonResponse(['success' => false, 'message' => 'Dòng kế hoạch không hợp lệ'], 422);
        }

        try {
            $staged = $this->isStagedId($planId) ? $this->requireStagedRow($planId) : null;
            $row = $this->findDisplayedRow($planId, $refId);
            if ($row === null) {
                $this->jsonResponse(['success' => false, 'message' => 'Không tìm thấy dòng kế hoạch hoặc bạn không có quyền xóa'], 404);
            }
            $ref = $row['ref'];
            $plan = $staged === null ? $row['plan'] : null;
            // Dòng bảng tạm dùng id giả, thiết bị thật nằm ở dòng tham khảo đã ghép.
            $deviceId = (int)(($plan ?? $ref)['thietbi_id'] ?? 0);

            $this->db->beginTransaction();
            $plans = $this->loadPlansToDelete($deviceId, array_merge($ref['merged_ids'] ?? [], $plan['merged_ids'] ?? []));
            $device = $deviceId > 0 ? $this->findEditableDevice($deviceId) : null;
            $blocker = $this->deletionBlocker($device, $plans);
            if ($blocker !== null) {
                $this->db->rollBack();
                $this->jsonResponse(['success' => false, 'message' => $blocker], 409);
            }

            if ($plans !== []) {
                $ids = array_column($plans, 'id');
                $in = implode(',', array_fill(0, count($ids), '?'));
                $this->db->prepare("DELETE FROM baoduong_dinhky_chitiet_iso WHERE kehoach_id IN ($in)")->execute($ids);
                $this->db->prepare("DELETE FROM ke_hoach_bao_duong_dinh_ky_iso WHERE id IN ($in)")->execute($ids);
                foreach ($plans as $deleted) {
                    logBaoDuongActivity($this->db, 'DELETE', (int)$deleted['id'], $deleted, null);
                }
            }
            if ($staged !== null) {
                $this->db->prepare('DELETE FROM kh_tam_baoduong WHERE id = ? AND file_id = ?')
                    ->execute([(int)$staged['id'], (int)$staged['file_id']]);
                $this->logStaged('DELETE', (int)$staged['id'], $staged, null);
            }
            if ($device !== null) {
                $this->db->prepare('DELETE FROM thietbi_iso WHERE stt = ?')->execute([$deviceId]);
                (new ActivityLogger($this->db))->log('thietbi_iso', 'DELETE', $deviceId, $device, null);
            }
            $this->db->commit();
            $this->jsonResponse(['success' => true, 'plan_id' => $planId]);
        } catch (Exception $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            error_log('Error in KeHoachBaoDuongNamTiepController::deleteRow: ' . $e->getMessage());
            $this->jsonResponse(['success' => false, 'message' => 'Có lỗi xảy ra khi xóa thiết bị'], 500);
        }
    }

    /** Dòng đang hiển thị trên danh sách, đã lọc theo đơn vị của người dùng. */
    private function findDisplayedRow(int $planId, int $refId): ?array
    {
        foreach ($this->buildRows('') as $row) {
            $plan = $row['plan'];
            $found = $planId > 0
                ? $plan !== null && in_array($planId, $plan['merged_ids'] ?? [(int)$plan['id']], true)
                : $plan === null && (int)($row['ref']['id'] ?? 0) === $refId;
            if ($found) {
                return $row;
            }
        }
        return null;
    }

    private function loadPlansToDelete(int $deviceId, array $planIds): array
    {
        $where = [];
        $params = [];
        if ($deviceId > 0) {
            $where[] = 'thietbi_id = ?';
            $params[] = $deviceId;
        }
        if ($planIds !== []) {
            $where[] = 'id IN (' . implode(',', array_fill(0, count($planIds), '?')) . ')';
            array_push($params, ...$planIds);
        }
        if ($where === []) {
            return [];
        }
        $stmt = $this->db->prepare('SELECT * FROM ke_hoach_bao_duong_dinh_ky_iso WHERE ' . implode(' OR ', $where));
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    private function deletionBlocker(?array $device, array $plans): ?string
    {
        foreach ($plans as $plan) {
            if (!in_array((int)$plan['nam'], [self::NAM_THAM_KHAO, self::NAM_KE_HOACH], true)) {
                return 'Không thể xóa: thiết bị còn kế hoạch bảo dưỡng năm ' . (int)$plan['nam'];
            }
            if (!empty($plan['hososcbd_id']) || !empty($plan['hososcbd_doi_id'])) {
                return 'Không thể xóa: kế hoạch đã liên kết hồ sơ bảo dưỡng/sửa chữa';
            }
        }
        if ($device === null || trim((string)$device['mavt']) === '') {
            return null;
        }
        $key = [trim((string)$device['mavt']), trim((string)$device['somay']), trim((string)$device['model'])];
        foreach (['hososcbd_iso', 'hososcbd_doi_iso'] as $table) {
            $stmt = $this->db->prepare(
                "SELECT COUNT(*) FROM $table
                 WHERE TRIM(mavt) = ? AND TRIM(COALESCE(somay, '')) = ? AND TRIM(COALESCE(model, '')) = ?"
            );
            $stmt->execute($key);
            if ((int)$stmt->fetchColumn() > 0) {
                return 'Không thể xóa: thiết bị đã có hồ sơ sửa chữa/bảo dưỡng';
            }
        }
        return null;
    }

    /**
     * Tạo thiết bị mới trong thietbi_iso (cùng cách các script import kế hoạch): mavt lấy theo tên,
     * thêm hậu tố nếu trùng khóa (mavt, somay, model).
     */
    private function createDevice(string $ten, string $serial, string $madv, string $ngayKtsd, string $maMay = ''): int
    {
        $lengths = [];
        foreach (['mavt', 'tenvt', 'somay', 'mamay'] as $column) {
            $stmt = $this->db->prepare(
                'SELECT CHARACTER_MAXIMUM_LENGTH FROM INFORMATION_SCHEMA.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?'
            );
            $stmt->execute(['thietbi_iso', $column]);
            $lengths[$column] = (int)($stmt->fetchColumn() ?: 0);
        }
        $fit = static fn(string $value, int $max): string => $max > 0 && mb_strlen($value) > $max ? mb_substr($value, 0, $max) : $value;

        $tenvt = $fit($ten, $lengths['tenvt']);
        $somay = $fit($serial, $lengths['somay']);
        $exists = $this->db->prepare('SELECT 1 FROM thietbi_iso WHERE mavt = ? AND somay = ? AND model = ? LIMIT 1');
        $mavt = $fit($ten, $lengths['mavt']);
        for ($n = 1; $n <= 20; $n++) {
            $exists->execute([$mavt, $somay, '']);
            if (!$exists->fetchColumn()) {
                break;
            }
            $suffix = '-' . $n;
            $mavt = $fit($ten, max(1, ($lengths['mavt'] ?: 255) - strlen($suffix))) . $suffix;
        }

        if ($maMay !== '' && $lengths['mamay'] > 0 && mb_strlen($maMay) > $lengths['mamay']) {
            throw new InvalidArgumentException('Mã máy tối đa ' . $lengths['mamay'] . ' ký tự');
        }

        $stmt = $this->db->prepare(
            'INSERT INTO thietbi_iso (mavt, tenvt, somay, model, homay, dienap, thongtincb, loaidau, mucdau, madv, bdtime, ngayktsd, tlkt, hosomay, mamay)
             VALUES (:mavt, :tenvt, :somay, :model, :homay, :dienap, :thongtincb, :loaidau, :mucdau, :madv, :bdtime, :ngayktsd, :tlkt, :hosomay, :mamay)'
        );
        $stmt->execute([
            ':mavt' => $mavt, ':tenvt' => $tenvt, ':somay' => $somay, ':model' => '',
            ':homay' => '', ':dienap' => '', ':thongtincb' => '', ':loaidau' => '', ':mucdau' => '',
            ':madv' => $madv, ':bdtime' => 0, ':ngayktsd' => $ngayKtsd, ':tlkt' => '', ':hosomay' => '',
            ':mamay' => $maMay !== '' ? $maMay
                : $fit(implode('-', array_filter([$mavt, $somay], static fn($p) => $p !== '')), $lengths['mamay']),
        ]);
        return (int)$this->db->lastInsertId();
    }

    private function updateMachineCode(int $deviceId, string $maMay): void
    {
        $stmt = $this->db->prepare('UPDATE thietbi_iso SET mamay = :mamay WHERE stt = :stt');
        $stmt->execute([':mamay' => $maMay, ':stt' => $deviceId]);
        $stmt = $this->db->prepare('SELECT mamay FROM thietbi_iso WHERE stt = :stt');
        $stmt->execute([':stt' => $deviceId]);
        if ((string)$stmt->fetchColumn() !== $maMay) {
            throw new InvalidArgumentException('Mã máy quá dài hoặc không lưu được đầy đủ');
        }
    }

    private function parseManufacturingYear(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_string($value) && !is_int($value)) {
            throw new InvalidArgumentException('Năm SX phải là năm hợp lệ gồm 4 chữ số');
        }

        $year = trim((string)$value);
        if ($year === '') {
            return null;
        }
        if (!preg_match('/^\d{4}$/D', $year) || (int)$year < 1000 || (int)$year > 9999) {
            throw new InvalidArgumentException('Năm SX phải là năm hợp lệ gồm 4 chữ số');
        }

        return $year . '-01-01';
    }

    private function findThietbiId(string $ten, string $serial, bool $scoped = true): ?int
    {
        $sql = 'SELECT stt FROM thietbi_iso WHERE TRIM(tenvt) = :ten AND TRIM(somay) = :serial';
        $params = [':ten' => $ten, ':serial' => $serial];
        if ($scoped && !$this->isAdmin()) {
            $scope = $this->getMadvScope();
            if ($scope === []) {
                return null;
            }
            $in = [];
            foreach ($scope as $i => $value) {
                $in[] = ':madv' . $i;
                $params[':madv' . $i] = $value;
            }
            $sql .= ' AND TRIM(madv) IN (' . implode(',', $in) . ')';
        }
        $stmt = $this->db->prepare($sql . ' ORDER BY stt ASC LIMIT 1');
        $stmt->execute($params);
        $id = $stmt->fetchColumn();
        return $id === false ? null : (int)$id;
    }

    private function insertPlan(array $data, array $quarters): int
    {
        $stmt = $this->db->prepare(
            "INSERT INTO ke_hoach_bao_duong_dinh_ky_iso
             (thietbi_id, nam, ten_thietbi, so_serial, nhomsc, qui_1, qui_2, qui_3, qui_4, donvi_lam_chinh, donvi_lam_phu, ghi_chu, created_by)
             VALUES (:thietbi_id, :nam, :ten_thietbi, :so_serial, :nhomsc, :q1, :q2, :q3, :q4, :chinh, :phu, :ghi_chu, :created_by)"
        );
        $stmt->execute([
            ':q1' => $quarters[1], ':q2' => $quarters[2], ':q3' => $quarters[3], ':q4' => $quarters[4],
            ':thietbi_id' => (int)($data['thietbi_id'] ?? 0) > 0 ? (int)$data['thietbi_id'] : null,
            ':nam' => self::NAM_KE_HOACH,
            ':ten_thietbi' => $data['ten_thietbi'],
            ':so_serial' => $data['so_serial'] ?? '',
            ':nhomsc' => $data['nhomsc'] ?? '',
            ':chinh' => $data['donvi_lam_chinh'] ?? '',
            ':phu' => $data['donvi_lam_phu'] ?? '',
            ':ghi_chu' => $data['ghi_chu'] ?? '',
            ':created_by' => $_SESSION['user']['username'] ?? 'system',
        ]);
        return (int)$this->db->lastInsertId();
    }

    /**
     * Dòng kế hoạch đã có chi tiết thực hiện hoặc liên kết hồ sơ: không gộp với dòng khác để không mất dữ liệu.
     *
     * @return array<int, true>
     */
    private function protectedPlanIds(array $plans): array
    {
        $protected = [];
        foreach ($plans as $plan) {
            if (!empty($plan['hososcbd_id']) || !empty($plan['hososcbd_doi_id'])) {
                $protected[(int)$plan['id']] = true;
            }
        }
        $ids = array_map(static fn(array $p): int => (int)$p['id'], $plans);
        if ($ids !== []) {
            try {
                $stmt = $this->db->prepare(
                    'SELECT DISTINCT kehoach_id FROM baoduong_dinhky_chitiet_iso WHERE kehoach_id IN ('
                    . implode(',', array_fill(0, count($ids), '?')) . ')'
                );
                $stmt->execute($ids);
                foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $id) {
                    $protected[(int)$id] = true;
                }
            } catch (PDOException $e) {
                // Bảng chi tiết chưa có: không có dòng nào cần bảo vệ theo chi tiết
            }
        }
        return $protected;
    }

    /**
     * Trước khi sửa một dòng kế hoạch 2027: gộp các dòng cùng thiết bị (mỗi quí một dòng) vào dòng này
     * (quí còn trống được lấy từ dòng gộp) rồi xóa các dòng đã gộp. Dòng có chi tiết/liên kết hồ sơ được giữ nguyên.
     */
    private function consolidateSiblings(array $plan): array
    {
        $params = [':nam' => self::NAM_KE_HOACH, ':id' => (int)$plan['id']];
        $sql = 'SELECT * FROM ke_hoach_bao_duong_dinh_ky_iso WHERE nam = :nam AND id <> :id';
        $this->applyDonViFilter($sql, $params);
        $stmt = $this->db->prepare($sql . ' ORDER BY id');
        $stmt->execute($params);
        $key = $this->planKeys($plan)[0];
        $siblings = array_values(array_filter(
            $stmt->fetchAll(PDO::FETCH_ASSOC),
            fn(array $row): bool => $this->planKeys($row)[0] === $key
        ));
        if ($siblings === []) {
            return $plan;
        }
        $protected = $this->protectedPlanIds(array_merge([$plan], $siblings));
        if (isset($protected[(int)$plan['id']])) {
            return $plan;
        }
        $siblings = array_values(array_filter($siblings, static fn(array $row): bool => !isset($protected[(int)$row['id']])));
        if ($siblings === []) {
            return $plan;
        }

        $own = ['qui_1' => '', 'qui_2' => '', 'qui_3' => '', 'qui_4' => ''];
        $done = [];
        foreach ($own as $column => $_) {
            $own[$column] = trim((string)($plan[$column] ?? ''));
            $done[$column] = !empty($plan[$column . '_hoantat']);
        }
        foreach ($siblings as $sibling) {
            foreach ($own as $column => $value) {
                if ($value === '' && trim((string)($sibling[$column] ?? '')) !== '') {
                    $own[$column] = trim((string)$sibling[$column]);
                    $done[$column] = !empty($sibling[$column . '_hoantat']);
                }
            }
        }

        $ownTransaction = !$this->db->inTransaction();
        if ($ownTransaction) {
            $this->db->beginTransaction();
        }
        try {
            $set = [];
            $update = [':id' => (int)$plan['id']];
            foreach ($own as $column => $value) {
                $set[] = "$column = :$column";
                $update[":$column"] = $value;
                if (array_key_exists($column . '_hoantat', $plan)) {
                    $set[] = "{$column}_hoantat = :{$column}_hoantat";
                    $update[":{$column}_hoantat"] = $done[$column] ? 1 : 0;
                }
            }
            $this->db->prepare('UPDATE ke_hoach_bao_duong_dinh_ky_iso SET ' . implode(', ', $set) . ' WHERE id = :id')->execute($update);
            $delete = $this->db->prepare('DELETE FROM ke_hoach_bao_duong_dinh_ky_iso WHERE id = :id AND nam = :nam');
            foreach ($siblings as $sibling) {
                $delete->execute([':id' => (int)$sibling['id'], ':nam' => self::NAM_KE_HOACH]);
                logBaoDuongActivity($this->db, 'DELETE', (int)$sibling['id'], $sibling, [
                    'operation' => 'plan_next_year_merge', 'merged_into' => (int)$plan['id'],
                ]);
            }
            if ($ownTransaction) {
                $this->db->commit();
            }
        } catch (Throwable $e) {
            if ($ownTransaction && $this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
        return $this->findScopedPlan((int)$plan['id'], self::NAM_KE_HOACH) ?? $plan;
    }

    /**
     * Lấy dòng kế hoạch năm kế tiếp theo ID; nếu chưa có thì tạo từ dòng 2026 tương ứng.
     * Cả hai đều bị giới hạn theo đơn vị của người dùng.
     */
    private function resolvePlan(int $planId, int $refId, ?array $quarters = null): ?array
    {
        if ($planId > 0) {
            $plan = $this->findScopedPlan($planId, self::NAM_KE_HOACH);
            return $plan === null ? null : $this->consolidateSiblings($plan);
        }
        if ($refId <= 0) {
            return null;
        }
        $ref = $this->findScopedPlan($refId, self::NAM_THAM_KHAO);
        if ($ref === null) {
            return null;
        }

        $newId = $this->insertPlan($ref, $quarters ?? [1 => '', 2 => '', 3 => '', 4 => '']);
        logBaoDuongActivity($this->db, 'INSERT', $newId, null, [
            'operation' => 'plan_next_year_create', 'nam' => self::NAM_KE_HOACH,
            'from_plan_id' => $refId, 'ten_thietbi' => $ref['ten_thietbi'], 'so_serial' => $ref['so_serial'] ?? '',
        ]);
        return $this->findScopedPlan($newId, self::NAM_KE_HOACH);
    }

    private function findScopedPlan(int $id, int $nam): ?array
    {
        $sql = 'SELECT * FROM ke_hoach_bao_duong_dinh_ky_iso WHERE id = :id AND nam = :nam';
        $params = [':id' => $id, ':nam' => $nam];
        $this->applyDonViFilter($sql, $params);
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * Chuyển trạng thái 4 quý từ client thành [1..4 => ký hiệu|''].
     * Giá trị chuỗi (TO, TP...) được giữ nguyên; true được hiểu là 'TO'.
     */
    private function parseQuarters(mixed $raw): ?array
    {
        if (!is_array($raw)) {
            return null;
        }
        $quarters = [];
        for ($q = 1; $q <= 4; $q++) {
            $value = $raw[$q] ?? $raw[(string)$q] ?? false;
            if (is_string($value) && trim($value) !== '') {
                $value = trim($value);
                if (!preg_match('/^[\p{L}\p{N}._+\/-]{1,10}$/u', $value)) {
                    return null;
                }
                $quarters[$q] = $value;
            } else {
                $quarters[$q] = $value === true || $value === 1 || $value === '1' ? self::PLAN_MARK : '';
            }
        }
        return $quarters;
    }

    /** Chuyển danh sách số tháng từ client thành mảng số nguyên duy nhất 1–12. */
    /**
     * Mặc định: quý nào có kế hoạch năm 2026 thì chọn TO cho năm 2027.
     */
    private function defaultQuarters(?array $ref): array
    {
        $quarters = [];
        for ($q = 1; $q <= 4; $q++) {
            $planned = trim((string)($ref['qui_' . $q] ?? ''));
            $quarters[$q] = $planned !== '' ? self::PLAN_MARK : '';
        }
        return $quarters;
    }

    private function isQuarterSelected(array $plan, int $quarter): bool
    {
        return trim((string)($plan['qui_' . $quarter] ?? '')) !== '';
    }

    private function readJsonInput(): array
    {
        $token = (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
        $expected = (string)($_SESSION['kehoach_hoso_csrf'] ?? '');
        if ($expected === '' || !hash_equals($expected, $token)) {
            $this->jsonResponse(['success' => false, 'message' => 'Phiên làm việc không hợp lệ, vui lòng tải lại trang'], 403);
        }
        $input = json_decode((string)file_get_contents('php://input'), true);
        return is_array($input) ? $input : [];
    }

    private function jsonResponse(array $payload, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE);
        exit;
    }
}
