<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../controllers/KeHoachBaoDuongNamTiepController.php';
require_once __DIR__ . '/../libs/tcpdf/tcpdf.php';

final class MonthlyLegendTestPdf extends TCPDF
{
    public float $plannedLegendTextEnd = 0;
    public float $plannedLegendBoxX = 0;
    public array $formLinePositions = [];
    public array $formLinePages = [];
    public bool $recordTableCells = false;
    public array $tableCells = [];
    public array $legendCells = [];

    public function MultiCell($w, $h, $txt, $border = 0, $align = 'J', $fill = false, $ln = 1, $x = null, $y = null, $reseth = true, $stretch = 0, $ishtml = false, $autopadding = true, $maxh = 0, $valign = 'T', $fitcell = false)
    {
        if ($this->recordTableCells) {
            $page = $this->getPage();
            $color = $this->bgcolor;
            $this->tableCells[] = compact('w', 'h', 'txt', 'align', 'fill', 'x', 'y', 'maxh', 'valign', 'page', 'color');
        }
        return parent::MultiCell($w, $h, $txt, $border, $align, $fill, $ln, $x, $y, $reseth, $stretch, $ishtml, $autopadding, $maxh, $valign, $fitcell);
    }

    public function Cell($w, $h = 0, $txt = '', $border = 0, $ln = 0, $align = '', $fill = false, $link = '', $stretch = 0, $ignore_min_height = false, $calign = 'T', $valign = 'M')
    {
        if ($txt === 'Bảo dưỡng theo kế hoạch') {
            $this->plannedLegendTextEnd = $this->GetX() + $this->getCellPaddings()['L'] + $this->GetStringWidth($txt);
        }
        if (in_array($txt, ['BM.18.01', 'BM25.09', '01/09/2026', '(Ký, ghi rõ họ tên)'], true)) {
            $this->formLinePositions[$txt] = [$this->GetX(), $this->GetY()];
            $this->formLinePages[$txt] = $this->getPage();
        }
        if (in_array($txt, ['Bảo dưỡng nhỏ:', 'Bảo dưỡng lớn:', 'TO', 'TP'], true)) {
            $this->legendCells[$txt] = $this->bgcolor;
        }
        return parent::Cell($w, $h, $txt, $border, $ln, $align, $fill, $link, $stretch, $ignore_min_height, $calign, $valign);
    }

    public function Rect($x, $y, $w, $h, $style = '', $border_style = [], $fill_color = [])
    {
        if ($this->plannedLegendBoxX === 0.0 && $style === 'DF') {
            $this->plannedLegendBoxX = (float)$x;
        }
        return parent::Rect($x, $y, $w, $h, $style, $border_style, $fill_color);
    }
}

final class KeHoachNamTiepMonthlyPrintTest extends TestCase
{
    public function testOldPdfFormDetailsStayTogetherBelowSignature(): void
    {
        $controller = (new ReflectionClass(KeHoachBaoDuongNamTiepController::class))->newInstanceWithoutConstructor();
        $footer = new ReflectionMethod(KeHoachBaoDuongNamTiepController::class, 'drawPdfFooter');
        $footer->setAccessible(true);
        foreach ([20, 160] as $startY) {
            $pdf = new MonthlyLegendTestPdf('L', 'mm', 'A4', true, 'UTF-8', false);
            $pdf->setPrintHeader(false);
            $pdf->setPrintFooter(false);
            $pdf->SetMargins(12, 15, 12);
            $pdf->SetAutoPageBreak(true, 12);
            $pdf->AddPage();
            $pdf->SetY($startY);
            $footer->invoke($controller, $pdf);
            self::assertSame($startY === 20 ? 1 : 2, $pdf->getNumPages());
            self::assertSame($pdf->getNumPages(), $pdf->formLinePages['BM25.09']);
            self::assertSame($pdf->formLinePages['BM25.09'], $pdf->formLinePages['01/09/2026']);
            self::assertGreaterThan($pdf->formLinePositions['(Ký, ghi rõ họ tên)'][1] + 5, $pdf->formLinePositions['BM25.09'][1]);
            self::assertSame($pdf->formLinePositions['BM25.09'][0], $pdf->formLinePositions['01/09/2026'][0]);
            self::assertGreaterThan($pdf->formLinePositions['BM25.09'][1], $pdf->formLinePositions['01/09/2026'][1]);
            self::assertStringStartsWith('%PDF-', $pdf->Output('', 'S'));
        }
    }

    public function testOldWordFormDetailsAppearInFooterInOrder(): void
    {
        $word = new \PhpOffice\PhpWord\PhpWord();
        $section = $word->addSection();
        $controller = (new ReflectionClass(KeHoachBaoDuongNamTiepController::class))->newInstanceWithoutConstructor();
        $method = new ReflectionMethod(KeHoachBaoDuongNamTiepController::class, 'addOldWordFormDetails');
        $method->setAccessible(true);
        $method->invoke($controller, $section);
        $path = tempnam(sys_get_temp_dir(), 'old-word-');
        self::assertNotFalse($path);
        try {
            \PhpOffice\PhpWord\IOFactory::createWriter($word, 'Word2007')->save($path);
            $zip = new ZipArchive();
            self::assertTrue($zip->open($path));
            $documentXml = $zip->getFromName('word/document.xml');
            $footerXml = $zip->getFromName('word/footer1.xml');
            $zip->close();
            self::assertIsString($documentXml);
            self::assertIsString($footerXml);
            $dom = new DOMDocument();
            self::assertTrue($dom->loadXML($footerXml));
            $xpath = new DOMXPath($dom);
            $xpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
            self::assertSame(1, $xpath->query('//w:p[w:r/w:t="BM25.09"]/following-sibling::w:p[1][w:r/w:t="01/09/2026"]')->length);
            self::assertStringNotContainsString('BM25.09', $documentXml);
            self::assertStringNotContainsString('01/09/2026', $documentXml);
        } finally {
            unlink($path);
        }
    }

    public function testOldWordExportEscapesEquipmentData(): void
    {
        $controllerPath = var_export(realpath(__DIR__ . '/../controllers/KeHoachBaoDuongNamTiepController.php'), true);
        $script = <<<'PHP'
require CONTROLLER_PATH;
class TestOldWordController extends KeHoachBaoDuongNamTiepController {
    protected function buildPrintGroups(string $search, string $format): array {
        return ['BƠM & MÁY' => [[
            'ten' => 'Bơm A & B <C>', 'mavt' => '', 'serial' => 'S&1', 'year' => '2020',
            'chinh' => 'KTKT', 'phu' => '', 'marks' => [1 => 'TO'], 'ghi_chu' => 'A < B',
        ]]];
    }
}
$controller = (new ReflectionClass(TestOldWordController::class))->newInstanceWithoutConstructor();
$unit = (new ReflectionClass(KeHoachBaoDuongDinhKyController::class))->getProperty('userMadv');
$unit->setAccessible(true);
$unit->setValue($controller, 'KTKT');
\PhpOffice\PhpWord\Settings::setOutputEscapingEnabled(false);
$controller->exportKeHoachWord();
PHP;
        $script = str_replace('CONTROLLER_PATH', $controllerPath, $script);
        $process = proc_open([PHP_BINARY, '-r', $script], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        self::assertIsResource($process);
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $errors = stream_get_contents($pipes[2]);
        fclose($pipes[2]);
        self::assertSame(0, proc_close($process), $errors);
        $path = tempnam(sys_get_temp_dir(), 'old-word-export-');
        self::assertNotFalse($path);
        try {
            file_put_contents($path, $output);
            $zip = new ZipArchive();
            self::assertTrue($zip->open($path));
            $xml = $zip->getFromName('word/document.xml');
            $footerXml = $zip->getFromName('word/footer1.xml');
            $zip->close();
            self::assertIsString($xml);
            self::assertIsString($footerXml);
            $dom = new DOMDocument();
            self::assertTrue($dom->loadXML($xml));
            self::assertStringContainsString('Bơm A & B <C>', $dom->textContent);
            self::assertStringContainsString('BƠM & MÁY', $dom->textContent);
            self::assertStringContainsString('A < B', $dom->textContent);
            $footerDom = new DOMDocument();
            self::assertTrue($footerDom->loadXML($footerXml));
            self::assertStringContainsString('BM25.09', $footerDom->textContent);
            self::assertStringContainsString('01/09/2026', $footerDom->textContent);
        } finally {
            unlink($path);
        }
    }

    private function monthlyRows(array $groups): array
    {
        $controller = (new ReflectionClass(KeHoachBaoDuongNamTiepController::class))->newInstanceWithoutConstructor();
        $method = new ReflectionMethod(KeHoachBaoDuongNamTiepController::class, 'monthlyPrintRows');
        $method->setAccessible(true);
        return $method->invoke($controller, $groups);
    }

    public function testMonthlyRowsPreserveGroupOrderAndDeviceNumbers(): void
    {
        $rows = $this->monthlyRows([
            'BƠM' => [['ten' => 'Q1'], ['ten' => 'Q3']],
            'KHÁC' => [['ten' => 'Q2']],
        ]);
        self::assertSame(['group', 'device', 'device', 'group', 'device'], array_column(array_slice($rows, 0, 5), 'type'));
        self::assertSame('BƠM', $rows[0]['name']);
        self::assertSame('KHÁC', $rows[3]['name']);
        self::assertSame(['1', '1.1', '1.2', '2', '2.1'], [$rows[0]['number'], $rows[1]['number'], $rows[2]['number'], $rows[3]['number'], $rows[4]['number']]);
        self::assertCount(9, $rows);
        self::assertNull($rows[5]['item']);
    }

    public function testMonthlyPrintDataUsesDeviceGroupsAndQuarterOrder(): void
    {
        $db = new PDO('sqlite::memory:');
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $db->exec("CREATE TABLE thietbi_iso (stt INTEGER, tenvt TEXT, ngayktsd TEXT, mamay TEXT, mavt TEXT, madv TEXT, nhom_loai TEXT);
            CREATE TABLE ke_hoach_bao_duong_dinh_ky_iso (id INTEGER, thietbi_id INTEGER, nam INTEGER, ten_thietbi TEXT, so_serial TEXT, qui_1 TEXT, qui_2 TEXT, qui_3 TEXT, qui_4 TEXT);
            INSERT INTO thietbi_iso VALUES
                (1, 'A hiện tại', '', 'A', '', 'KTKT', 'Bơm'), (2, 'B hiện tại', '', 'B', '', 'KTKT', 'Bơm'),
                (3, 'C hiện tại', '', 'C', '', 'KTKT', ''), (4, 'D hiện tại', '', 'D', '', 'KTKT', 'Bơm');
            INSERT INTO ke_hoach_bao_duong_dinh_ky_iso VALUES
                (1, 1, 2027, 'A quý 3', '', '', '', 'TP', ''),
                (2, 2, 2027, 'B quý 1', '', 'TO', '', '', ''),
                (3, 3, 2027, 'C khác', '', '', 'TO', '', ''),
                (4, 4, 2027, 'D chưa chọn', '', '', '', '', '')");
        $controller = (new ReflectionClass(KeHoachBaoDuongNamTiepController::class))->newInstanceWithoutConstructor();
        $parent = new ReflectionClass(KeHoachBaoDuongDinhKyController::class);
        foreach (['db' => $db, 'userMadv' => 'KTKT', 'userIsAdmin' => true] as $property => $value) {
            $field = $parent->getProperty($property);
            $field->setAccessible(true);
            $field->setValue($controller, $value);
        }
        $data = new ReflectionMethod(KeHoachBaoDuongNamTiepController::class, 'monthlyPrintData');
        $data->setAccessible(true);
        $previousGet = $_GET;
        try {
            $_GET = [];
            [$pdfRows, $pdfTeam] = $data->invoke($controller, 'PDF');
            [$wordRows, $wordTeam] = $data->invoke($controller, 'Word');
        } finally {
            $_GET = $previousGet;
        }
        self::assertSame($pdfRows, $wordRows);
        self::assertSame($pdfTeam, $wordTeam);
        self::assertSame('BƠM', $pdfRows[0]['name']);
        self::assertSame('B hiện tại', $pdfRows[1]['item']['ten']);
        self::assertSame('A hiện tại', $pdfRows[2]['item']['ten']);
        self::assertSame('KHÁC', $pdfRows[3]['name']);
        self::assertSame('C hiện tại', $pdfRows[4]['item']['ten']);
        self::assertSame('TO', $pdfRows[1]['item']['months'][1]);
        self::assertSame('TP', $pdfRows[2]['item']['months'][7]);
        self::assertNull($pdfRows[5]['item']);
    }

    public function testPrintGroupsCanBeFilteredByNhomLoai(): void
    {
        $db = new PDO('sqlite::memory:');
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $db->exec("CREATE TABLE thietbi_iso (stt INTEGER, tenvt TEXT, ngayktsd TEXT, mamay TEXT, mavt TEXT, madv TEXT, nhom_loai TEXT);
            CREATE TABLE ke_hoach_bao_duong_dinh_ky_iso (id INTEGER, thietbi_id INTEGER, nam INTEGER, ten_thietbi TEXT, so_serial TEXT, qui_1 TEXT, qui_2 TEXT, qui_3 TEXT, qui_4 TEXT);
            INSERT INTO thietbi_iso VALUES (1, 'Bơm hiện tại', '', 'A', '', 'KTKT', 'Bơm'), (2, 'Hàn hiện tại', '', 'B', '', 'KTKT', 'Máy hàn'), (3, 'Chưa nhóm hiện tại', '', 'C', '', 'KTKT', '');
            INSERT INTO ke_hoach_bao_duong_dinh_ky_iso VALUES
                (1, 1, 2027, 'Bơm 1', '', 'TO', '', '', ''),
                (2, 2, 2027, 'Hàn 1', '', 'TO', '', '', ''),
                (3, 3, 2027, 'Chưa nhóm', '', 'TO', '', '', '')");
        $controller = (new ReflectionClass(KeHoachBaoDuongNamTiepController::class))->newInstanceWithoutConstructor();
        $parent = new ReflectionClass(KeHoachBaoDuongDinhKyController::class);
        foreach (['db' => $db, 'userMadv' => 'KTKT', 'userIsAdmin' => true] as $property => $value) {
            $field = $parent->getProperty($property);
            $field->setAccessible(true);
            $field->setValue($controller, $value);
        }
        $groups = new ReflectionMethod(KeHoachBaoDuongNamTiepController::class, 'buildPrintGroups');
        $groups->setAccessible(true);
        $previousGet = $_GET;
        try {
            $_GET = [];
            $allGroups = $groups->invoke($controller, '', 'PDF');
            self::assertSame(['BƠM', 'MÁY HÀN', 'KHÁC'], array_keys($allGroups));
            self::assertSame('Bơm hiện tại', $allGroups['BƠM'][0]['ten']);
            $_GET = ['nhomloai' => 'bơm'];
            self::assertSame(['BƠM'], array_keys($groups->invoke($controller, '', 'PDF')));
            $_GET = ['nhomloai' => '__none__'];
            self::assertSame(['KHÁC'], array_keys($groups->invoke($controller, '', 'PDF')));
        } finally {
            $_GET = $previousGet;
        }
    }

    public function testMonthlyTeamNameUsesUserUnitAndMergedTeam(): void
    {
        $db = new PDO('sqlite::memory:');
        $db->exec("CREATE TABLE donvi_iso (madv TEXT, tendv TEXT);
            INSERT INTO donvi_iso VALUES ('TV', 'Đội Thử vỉa')");
        $parent = new ReflectionClass(KeHoachBaoDuongDinhKyController::class);
        $controller = (new ReflectionClass(KeHoachBaoDuongNamTiepController::class))->newInstanceWithoutConstructor();
        $dbProperty = $parent->getProperty('db');
        $dbProperty->setAccessible(true);
        $dbProperty->setValue($controller, $db);
        $unitProperty = $parent->getProperty('userMadv');
        $unitProperty->setAccessible(true);
        $name = new ReflectionMethod(KeHoachBaoDuongNamTiepController::class, 'monthlyPrintTeamName');
        $name->setAccessible(true);

        $unitProperty->setValue($controller, 'TV');
        self::assertSame('Đội Thử vỉa', $name->invoke($controller));
        $unitProperty->setValue($controller, 'TH');
        self::assertSame('Đội Địa vật lý tổng hợp', $name->invoke($controller));
        $unitProperty->setValue($controller, 'PVT');
        self::assertSame('Ban Vật tư-Hậu cần', $name->invoke($controller));
        $previousGet = $_GET;
        $_GET['bophan'] = 'PVT';
        $unitProperty->setValue($controller, 'TH');
        self::assertSame('Ban Vật tư-Hậu cần', $name->invoke($controller));
        $_GET = $previousGet;
        $unitLabel = new ReflectionMethod(KeHoachBaoDuongNamTiepController::class, 'unitLabel');
        $unitLabel->setAccessible(true);
        self::assertSame('Ban Vật tư-Hậu cần', $unitLabel->invoke($controller, 'PVT'));
        $unitProperty->setValue($controller, '');
        self::assertSame('', $name->invoke($controller));
        $unitProperty->setValue($controller, 'UNKNOWN');
        $this->expectException(RuntimeException::class);
        $name->invoke($controller);
    }

    public function testQuarterMarksExpandAcrossTheirThreeMonths(): void
    {
        $controller = (new ReflectionClass(KeHoachBaoDuongNamTiepController::class))->newInstanceWithoutConstructor();
        $expand = new ReflectionMethod(KeHoachBaoDuongNamTiepController::class, 'expandQuarterMarksToMonths');
        $expand->setAccessible(true);

        self::assertSame([
            1 => 'TO', 2 => 'TO', 3 => 'TO',
            4 => '', 5 => '', 6 => '',
            7 => 'TP', 8 => 'TP', 9 => 'TP',
            10 => '', 11 => '', 12 => '',
        ], $expand->invoke($controller, [1 => 'TO', 2 => '', 3 => 'TP', 4 => '']));
    }

    public function testMonthlyWordContainsDeviceMonthsAndMatchingLegend(): void
    {
        $nam = 2027;
        $doiName = 'Đội Thử vỉa & khai thác';
        $giamDoc = 'Phạm Hồng Khanh';
        $items = [[
            'ten' => 'Máy & thiết bị', 'chinh' => 'KTKT', 'phu' => 'TV',
            'mamay' => 'MM-01', 'madv' => 'KTKT',
            'months' => [1 => 'TO', 2 => 'TO', 3 => 'TO', 4 => 'TP', 5 => 'TP', 6 => 'TP'],
        ]];
        $rows = $this->monthlyRows([
            'BƠM & NÉN' => $items,
            'KHÁC' => [['ten' => 'Thiết bị khác', 'months' => [7 => 'TO']]],
        ]);
        $oldEscaping = \PhpOffice\PhpWord\Settings::isOutputEscapingEnabled();
        \PhpOffice\PhpWord\Settings::setOutputEscapingEnabled(true);
        $path = tempnam(sys_get_temp_dir(), 'monthly-word-');
        self::assertNotFalse($path);
        try {
            $word = require __DIR__ . '/../views/kehoachbaoduongdinhky/export_word_ke_hoach_nam_tiep_mau_moi.php';
            \PhpOffice\PhpWord\IOFactory::createWriter($word, 'Word2007')->save($path);
            $zip = new ZipArchive();
            self::assertTrue($zip->open($path));
            $xml = $zip->getFromName('word/document.xml');
            self::assertIsString($xml);
            $icons = [];
            for ($i = 1; $i <= 4; $i++) {
                $data = $zip->getFromName('word/media/section_image' . $i . '.png');
                self::assertIsString($data);
                $icons[] = imagecreatefromstring($data);
            }
            $zip->close();
            self::assertSame(0xFFFF00, imagecolorat($icons[0], 30, 10));
            self::assertSame(0xFFFF00, imagecolorat($icons[1], 30, 10));
            self::assertSame(0x000000, imagecolorat($icons[1], 30, 39));
            self::assertSame(0x000000, imagecolorat($icons[2], 30, 10));
            self::assertSame(0x000000, imagecolorat($icons[2], 30, 39));
            self::assertSame(0xFFFFFF, imagecolorat($icons[3], 75, 5));
            self::assertSame(0x000000, imagecolorat($icons[3], 30, 10));
            self::assertSame(0x000000, imagecolorat($icons[3], 30, 39));
            foreach ($icons as $icon) {
                imagedestroy($icon);
            }
            $dom = new DOMDocument();
            self::assertTrue($dom->loadXML($xml));
            $xpath = new DOMXPath($dom);
            $xpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
            $xpath->registerNamespace('v', 'urn:schemas-microsoft-com:vml');
            self::assertSame(1, $xpath->query('//w:sectPr/w:pgSz[@w:orient="landscape"]')->length);
            self::assertStringContainsString('TBCD: Đội Thử vỉa & khai thác', $dom->textContent);
            self::assertStringContainsString('Phạm Hồng Khanh', $dom->textContent);
            self::assertStringContainsString('Máy & thiết bị', $dom->textContent);
            self::assertStringContainsString('MM-01', $dom->textContent);
            foreach (['Thời gian bảo dưỡng', 'Bảo dưỡng theo kế hoạch', 'Tạm dừng bảo dưỡng', 'Bảo dưỡng đột xuất', 'Bảo dưỡng nhỏ:', 'Bảo dưỡng lớn:', 'BM.18.01', '01/09/2026'] as $label) {
                self::assertStringContainsString($label, $dom->textContent);
            }
            $legend = '//w:tbl[w:tr/w:tc//w:t="➢ Bảo dưỡng nhỏ:"]';
            self::assertSame(1, $xpath->query($legend . '/w:tr/w:tc[w:tcPr/w:shd[@w:fill="FFFF00"] and .//w:t="TO"]')->length);
            self::assertSame(1, $xpath->query($legend . '/w:tr/w:tc[w:tcPr/w:shd[@w:fill="FFC000"] and .//w:t="TP"]')->length);
            $table = '//w:tbl[w:tr[1]/w:tc[1]//w:t="TT"]';
            self::assertSame(11, $xpath->query($table . '/w:tr')->length);
            self::assertSame(1, $xpath->query($table . '/w:tr[3]/w:tc[w:tcPr/w:gridSpan[@w:val="17"] and .//w:t="BƠM & NÉN"]')->length);
            self::assertSame(1, $xpath->query($table . '/w:tr[3]/w:tc[1][not(w:tcPr/w:gridSpan) and .//w:t="1"]')->length);
            self::assertSame(2, $xpath->query($table . '/w:tr[3]/w:tc/w:p/w:pPr/w:keepNext')->length);
            self::assertSame(1, $xpath->query($table . '/w:tr[5]/w:tc[w:tcPr/w:gridSpan[@w:val="17"] and .//w:t="KHÁC"]')->length);
            self::assertSame(1, $xpath->query($table . '/w:tr[5]/w:tc[1][.//w:t="2"]')->length);
            self::assertSame('1.1', $xpath->query($table . '/w:tr[4]/w:tc[1]//w:t')->item(0)->textContent);
            self::assertSame('2.1', $xpath->query($table . '/w:tr[6]/w:tc[1]//w:t')->item(0)->textContent);
            self::assertSame(18, $xpath->query($table . '/w:tr[4]/w:tc')->length);
            self::assertSame('2512', $xpath->query($table . '/w:tr[1]/w:tc[2]/w:tcPr/w:tcW')->item(0)->getAttributeNS('http://schemas.openxmlformats.org/wordprocessingml/2006/main', 'w'));
            self::assertSame('1256', $xpath->query($table . '/w:tr[1]/w:tc[5]/w:tcPr/w:tcW')->item(0)->getAttributeNS('http://schemas.openxmlformats.org/wordprocessingml/2006/main', 'w'));
            self::assertSame('2512', $xpath->query($table . '/w:tr[4]/w:tc[2]/w:tcPr/w:tcW')->item(0)->getAttributeNS('http://schemas.openxmlformats.org/wordprocessingml/2006/main', 'w'));
            self::assertSame('1256', $xpath->query($table . '/w:tr[4]/w:tc[6]/w:tcPr/w:tcW')->item(0)->getAttributeNS('http://schemas.openxmlformats.org/wordprocessingml/2006/main', 'w'));
            self::assertSame(12, $xpath->query($table . '/w:tr[2]/w:tc[position() > 6]')->length);
            self::assertSame(3, $xpath->query($table . '/w:tr[4]/w:tc[w:tcPr/w:shd[@w:fill="FFFF00"] and .//w:t="TO" and .//w:sz[@w:val="22"]]')->length);
            self::assertSame(3, $xpath->query($table . '/w:tr[4]/w:tc[w:tcPr/w:shd[@w:fill="FFC000"] and .//w:t="TP" and .//w:sz[@w:val="22"]]')->length);
            self::assertSame('Thiết bị khác', $xpath->query($table . '/w:tr[6]/w:tc[2]//w:t')->item(0)->textContent);
            self::assertSame(4, $xpath->query('//v:imagedata')->length);
        } finally {
            \PhpOffice\PhpWord\Settings::setOutputEscapingEnabled($oldEscaping);
            unlink($path);
        }
    }

    public function testNewTemplateRendersMonthlyCellsAndConfiguredDeviceFields(): void
    {
        $nam = 2027;
        $doiName = 'Đội Thử vỉa & khai thác';
        $giamDoc = 'Phạm Hồng Khanh';
        $items = [[
            'ten' => 'Máy kiểm thử',
            'chinh' => 'KTKT',
            'phu' => 'TV',
            'mamay' => 'MM-01',
            'madv' => 'KTKT',
            'months' => [1 => 'TO', 2 => 'TO', 3 => 'TO', 4 => 'TP', 5 => 'TP', 6 => 'TP'],
        ]];

        ob_start();
        require __DIR__ . '/../views/kehoachbaoduongdinhky/export_pdf_ke_hoach_nam_tiep_mau_moi.php';
        $html = ob_get_clean();

        $dom = new DOMDocument();
        @$dom->loadHTML('<?xml encoding="UTF-8">' . $html);
        $xpath = new DOMXPath($dom);
        $headerRows = $xpath->query('//table[1]/tr');
        self::assertSame(3, $headerRows->length);
        self::assertStringContainsString('LD VIỆT – NGA VIETSOVPETRO', $headerRows->item(0)->textContent);
        self::assertStringContainsString('KẾ HOẠCH BẢO DƯỠNG ĐỊNH KỲ NĂM 2027', $headerRows->item(1)->textContent);
        self::assertStringContainsString('TBCD: Đội Thử vỉa & khai thác', $headerRows->item(1)->textContent);
        self::assertStringContainsString('Đội Thử vỉa &amp; khai thác', $html);
        self::assertStringContainsString('PHÊ DUYỆT', $headerRows->item(2)->textContent);
        self::assertStringContainsString('Phạm Hồng Khanh', $headerRows->item(2)->textContent);
        self::assertSame(6, $xpath->query('//table[1]/tr[3]/td[2]/br')->length);
        self::assertSame(2, $xpath->query('//table[1]/following-sibling::br')->length);

        $pdf = new MonthlyLegendTestPdf('L', 'mm', 'A4', true, 'UTF-8', false);
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(10, 8, 10);
        $pdf->SetAutoPageBreak(true, 10);
        $pdf->AddPage();
        $pdf->SetFont('dejavuserif', '', 12);
        $pdf->writeHTML($html, true, false, true, false, '');
        $controller = (new ReflectionClass(KeHoachBaoDuongNamTiepController::class))->newInstanceWithoutConstructor();
        $table = new ReflectionMethod(KeHoachBaoDuongNamTiepController::class, 'drawMonthlyPdfTable');
        $table->setAccessible(true);
        $pdf->recordTableCells = true;
        $table->invoke($controller, $pdf, $this->monthlyRows(['BƠM' => $items]));
        $pdf->recordTableCells = false;
        $to = array_filter($pdf->tableCells, static fn(array $cell): bool => $cell['txt'] === 'TO' && $cell['fill']);
        $tp = array_filter($pdf->tableCells, static fn(array $cell): bool => $cell['txt'] === 'TP' && $cell['fill']);
        self::assertCount(3, $to);
        self::assertCount(3, $tp);
        foreach ($to as $cell) {
            self::assertSame(['R' => 255, 'G' => 255, 'B' => 0], $cell['color']);
        }
        foreach ($tp as $cell) {
            self::assertSame(['R' => 255, 'G' => 192, 'B' => 0], $cell['color']);
        }
        self::assertCount(1, array_filter($pdf->tableCells, static fn(array $cell): bool => $cell['txt'] === 'MM-01'));
        self::assertCount(1, array_filter($pdf->tableCells, static fn(array $cell): bool => $cell['txt'] === 'Máy kiểm thử' && $cell['align'] === 'L'));
        $groupIndex = array_search('BƠM', array_column($pdf->tableCells, 'txt'), true);
        $deviceIndex = array_search('Máy kiểm thử', array_column($pdf->tableCells, 'txt'), true);
        self::assertIsInt($groupIndex);
        self::assertIsInt($deviceIndex);
        self::assertLessThan($deviceIndex, $groupIndex);
        self::assertEqualsWithDelta(277 * 0.96, $pdf->tableCells[$groupIndex]['w'], 0.01);
        self::assertCount(1, array_filter($pdf->tableCells, static fn(array $cell): bool => $cell['txt'] === '1' && abs($cell['w'] - 277 * 0.04) < 0.01));
        self::assertCount(1, array_filter($pdf->tableCells, static fn(array $cell): bool => $cell['txt'] === '1.1'));
        $nameHeader = array_values(array_filter($pdf->tableCells, static fn(array $cell): bool => $cell['txt'] === 'Tên TBCD'))[0];
        $unitHeader = array_values(array_filter($pdf->tableCells, static fn(array $cell): bool => $cell['txt'] === 'Bộ phận quản lý'))[0];
        self::assertEqualsWithDelta(277 * 0.16, $nameHeader['w'], 0.01);
        self::assertEqualsWithDelta(277 * 0.08, $unitHeader['w'], 0.01);
        $footer = new ReflectionMethod(KeHoachBaoDuongNamTiepController::class, 'drawMonthlyPdfLegendAndSignatures');
        $footer->setAccessible(true);
        $footer->invoke($controller, $pdf);
        self::assertArrayHasKey('Bảo dưỡng nhỏ:', $pdf->legendCells);
        self::assertArrayHasKey('Bảo dưỡng lớn:', $pdf->legendCells);
        self::assertSame(['R' => 255, 'G' => 255, 'B' => 0], $pdf->legendCells['TO']);
        self::assertSame(['R' => 255, 'G' => 192, 'B' => 0], $pdf->legendCells['TP']);
        self::assertGreaterThan($pdf->plannedLegendTextEnd + 1, $pdf->plannedLegendBoxX);
        self::assertArrayHasKey('BM.18.01', $pdf->formLinePositions);
        self::assertArrayHasKey('01/09/2026', $pdf->formLinePositions);
        self::assertEquals($pdf->formLinePositions['BM.18.01'][0], $pdf->formLinePositions['01/09/2026'][0]);
        self::assertGreaterThan($pdf->formLinePositions['BM.18.01'][1], $pdf->formLinePositions['01/09/2026'][1]);
        self::assertSame(1, $pdf->getNumPages());
        self::assertStringStartsWith('%PDF-', $pdf->Output('', 'S'));
    }

    public function testMonthlyPdfCentersDataInTallRows(): void
    {
        $pdf = new MonthlyLegendTestPdf('L', 'mm', 'A4', true, 'UTF-8', false);
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(10, 8, 10);
        $pdf->SetAutoPageBreak(true, 10);
        $pdf->AddPage();
        $pdf->recordTableCells = true;
        $controller = (new ReflectionClass(KeHoachBaoDuongNamTiepController::class))->newInstanceWithoutConstructor();
        $table = new ReflectionMethod(KeHoachBaoDuongNamTiepController::class, 'drawMonthlyPdfTable');
        $table->setAccessible(true);
        $table->invoke($controller, $pdf, $this->monthlyRows(['BƠM' => [[
            'ten' => 'Thiết bị có tên rất dài và xuống nhiều dòng',
            'chinh' => 'KTKT', 'phu' => 'TV', 'mamay' => 'MM-01', 'madv' => 'KTKT',
            'months' => [1 => 'TO', 2 => 'TP'],
        ]]]));
        $name = array_values(array_filter($pdf->tableCells, static fn(array $cell): bool => $cell['txt'] === 'Thiết bị có tên rất dài và xuống nhiều dòng'))[0];
        foreach (['MM-01', 'TO', 'TP'] as $value) {
            $cell = array_values(array_filter($pdf->tableCells, static fn(array $cell): bool => $cell['txt'] === $value))[0];
            self::assertSame('M', $cell['valign']);
            self::assertEquals($name['y'], $cell['y']);
            self::assertEquals($name['h'], $cell['h']);
            self::assertEquals($cell['h'], $cell['maxh']);
        }
        self::assertGreaterThan(6.5, $name['h']);
    }

    public function testMonthlyPdfKeepsGroupHeadingWithFirstDevice(): void
    {
        $pdf = new MonthlyLegendTestPdf('L', 'mm', 'A4', true, 'UTF-8', false);
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(10, 8, 10);
        $pdf->SetAutoPageBreak(true, 10);
        $pdf->AddPage();
        $pdf->SetY(170);
        $pdf->recordTableCells = true;
        $controller = (new ReflectionClass(KeHoachBaoDuongNamTiepController::class))->newInstanceWithoutConstructor();
        $table = new ReflectionMethod(KeHoachBaoDuongNamTiepController::class, 'drawMonthlyPdfTable');
        $table->setAccessible(true);
        $name = 'Thiết bị có tên rất dài và xuống nhiều dòng';
        $table->invoke($controller, $pdf, $this->monthlyRows(['BƠM' => [['ten' => $name]]]));
        $group = array_values(array_filter($pdf->tableCells, static fn(array $cell): bool => $cell['txt'] === 'BƠM'))[0];
        $device = array_values(array_filter($pdf->tableCells, static fn(array $cell): bool => $cell['txt'] === $name))[0];
        self::assertSame(2, $group['page']);
        self::assertSame($group['page'], $device['page']);
        self::assertGreaterThan($group['y'], $device['y']);
    }

    public function testMonthlyPdfSplitsOversizedRowsWithoutLosingText(): void
    {
        $pdf = new MonthlyLegendTestPdf('L', 'mm', 'A4', true, 'UTF-8', false);
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(10, 8, 10);
        $pdf->SetAutoPageBreak(true, 10);
        $pdf->AddPage();
        $pdf->recordTableCells = true;
        $controller = (new ReflectionClass(KeHoachBaoDuongNamTiepController::class))->newInstanceWithoutConstructor();
        $table = new ReflectionMethod(KeHoachBaoDuongNamTiepController::class, 'drawMonthlyPdfTable');
        $table->setAccessible(true);
        $name = str_repeat('LongDevice ', 200);
        $table->invoke($controller, $pdf, $this->monthlyRows(['BƠM' => [['ten' => $name, 'months' => [1 => 'TO']]]]));

        $parts = array_values(array_filter($pdf->tableCells, static fn(array $cell): bool => strpos($cell['txt'], 'LongDevice') !== false));
        self::assertGreaterThan(1, count($parts));
        self::assertSame($name, implode('', array_column($parts, 'txt')));
        self::assertGreaterThan(1, $pdf->getNumPages());
        $group = array_values(array_filter($pdf->tableCells, static fn(array $cell): bool => $cell['txt'] === 'BƠM'))[0];
        self::assertSame($group['page'], $parts[0]['page']);
        self::assertSame($pdf->getNumPages(), count(array_filter($pdf->tableCells, static fn(array $cell): bool => $cell['txt'] === 'Tháng')));
        foreach ($parts as $part) {
            self::assertLessThanOrEqual(200.01, $part['y'] + $part['h']);
            self::assertSame('M', $part['valign']);
        }
    }
}
