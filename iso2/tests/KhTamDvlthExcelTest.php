<?php
declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../includes/kh_tam_hckd.php';
require_once __DIR__ . '/../includes/kh_tam_dvlth_excel.php';

use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PHPUnit\Framework\TestCase;

final class KhTamDvlthExcelTest extends TestCase
{
    private function workbook(): Spreadsheet
    {
        $workbook = new Spreadsheet();
        $workbook->getActiveSheet()->setTitle('Bảo dưỡng')
            ->fromArray(['STT', 'Tên thiết bị', 'Số S/N', 'Quí 1'], null, 'A1');
        $sheet = $workbook->createSheet()->setTitle('Chuẩn chỉnh');
        $sheet->fromArray(['STT', 'Tên thiết bị', 'Đổi tên mới OH', 'Số S/N', 'Năm SX', 'Nước/Hãng', 'Thực hiện', 'Tháng / Năm 2027'], null, 'A17');
        $sheet->setCellValue('T17', 'Ghi chú');
        $sheet->fromArray(range(1, 12), null, 'H18');
        $yellow = static function (string $range) use ($sheet): void {
            $sheet->getStyle($range)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('FFFF00');
        };
        $text = static function (string $cell, string $value) use ($sheet): void {
            $sheet->setCellValueExplicit($cell, $value, DataType::TYPE_STRING);
        };

        $text('A19', 'I. MÁY GIẾNG');
        $text('A20', '1. Máy đo hệ INSITE');
        $yellow('Q20:S20');
        $text('A21', '1.1');
        $sheet->getStyle('A21')->getNumberFormat()->setFormatCode('d-mmm');
        $text('B21', 'DLLT-I');
        $text('D21', '006');
        $text('E21', '2011');
        $yellow('Q21:S21');
        $text('T21', 'Signum');
        $text('A22', '2');
        $text('B22', 'MSFL-I');
        $text('D22', '007');
        $text('H22', 'Chuẩn khi có kế hoạch đo');
        $sheet->mergeCells('H22:S22');
        $yellow('H22:S22');
        $text('B23', "Trạm tời HLS-02\n-Cabin");
        $text('D23', 'WLU-17');
        $yellow('M23');
        $text('A24', '3');
        $text('B24', 'Dòng ẩn');
        $sheet->getRowDimension(24)->setVisible(false);
        $text('F26', 'Chú thích:');
        $text('A27', '9');
        $text('B27', 'Sau chân trang');
        return $workbook;
    }

    public function testReadsColouredMonthsGroupsAndSpecialRows(): void
    {
        $doc = khTamDocExcelDvlth($this->workbook());

        $this->assertSame('Chuẩn chỉnh', $doc['sheet']);
        $this->assertSame(2027, $doc['nam']);
        $this->assertSame(['1.1', '2', ''], array_column($doc['rows'], 'stt'));
        $this->assertSame([[10, 11, 12], [], [6]], array_column($doc['rows'], 'months'));
        $first = $doc['rows'][0];
        $this->assertSame(['006', '2011', 'Signum', "I. MÁY GIẾNG\n1. Máy đo hệ INSITE"],
            [$first['so_may'], $first['nam_sx'], $first['ghi_chu'], $first['nhom']]);
        $this->assertSame('Chuẩn khi có kế hoạch đo', $doc['rows'][1]['ghi_chu_thang']);
        $this->assertSame("Trạm tời HLS-02\n-Cabin", $doc['rows'][2]['ten']);
        $warnings = implode("\n", $doc['canh_bao']);
        foreach (['Dòng 20 ', 'Dòng 23 ', 'Dòng 24 '] as $expected) {
            $this->assertStringContainsString($expected, $warnings);
        }
    }

    public function testImportedRowsSurviveSaveAndReload(): void
    {
        $db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $months = implode(', ', array_map(static fn(int $m): string => "t$m INTEGER", range(1, 12)));
        $db->exec("CREATE TABLE kh_tam_file (id INTEGER PRIMARY KEY AUTOINCREMENT, loai TEXT, nam INTEGER, don_vi TEXT,
                phien_ban INTEGER, trang_thai TEXT DEFAULT 'nhap', ten_file TEXT, nguoi_nhap TEXT);
            CREATE TABLE kh_tam_hieuchuan (id INTEGER PRIMARY KEY, file_id INTEGER, dong_excel INTEGER, nhom TEXT, stt TEXT,
                ten_thietbi TEXT, ten_moi TEXT, ky_hieu TEXT, so_may TEXT, nam_sx TEXT, hang_sx TEXT, noi_thuc_hien TEXT,
                $months, ghi_chu_thang TEXT, chu_so_huu TEXT, ghi_chu TEXT, may_id INTEGER)");
        $rows = khTamDocExcelDvlth($this->workbook())['rows'];

        khTamLuu($db, 2027, 'ĐVLTH', $rows, 'admin', 'mau.xlsx');
        $saved = khTamDocBanLuu($db, (int)khTamBanMoiNhat($db, 2027, 'ĐVLTH')['id']);

        $this->assertEquals($rows, $saved);
    }
}
