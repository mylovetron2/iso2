<?php
declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../includes/vattu_temp_import.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PHPUnit\Framework\TestCase;

final class VatTuTempImportTest extends TestCase
{
    private function worksheet(): \PhpOffice\PhpSpreadsheet\Worksheet\Worksheet
    {
        $sheet = (new Spreadsheet())->getActiveSheet();
        $sheet->setCellValue('B1', 'Mã vật tư');
        $sheet->setCellValue('C1', 'Tên vật tư');
        $sheet->setCellValue('N1', 'Số lượng');
        $sheet->setCellValue('O1', 'Giá trị');
        return $sheet;
    }

    public function testRowsInheritCategoryFromEachGroupHeaderAndKeepAllMappedValues(): void
    {
        $sheet = $this->worksheet();
        $sheet->setCellValue('B2', '152100-NL,VL - Nguyên vật liệu chính - Основное сырье');
        $sheet->setCellValue('A3', 1);
        $sheet->setCellValueExplicit('B3', '025.041.00003', \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        $sheet->setCellValue('C3', 'Bộ áo quần thợ hàn');
        $sheet->setCellValue('N3', 1);
        $sheet->setCellValue('O3', '1,045.30');
        $sheet->setCellValue('P3', '00.025.008.00145');
        $sheet->setCellValue('Q3', 1);
        $sheet->setCellValue('V3', 'Dùng tại xưởng');
        $sheet->setCellValue('W3', 2);
        $sheet->setCellValue('X3', 'Nguyễn Văn A');
        $sheet->setCellValue('Y3', 'Ghi chú');
        $sheet->setCellValue('B4', '152200-NL,VL');
        $sheet->setCellValue('C4', 'Vật liệu phụ - Вспомогательное сырье');
        $sheet->setCellValue('A5', 1);
        $sheet->setCellValue('B5', '011.004.00573');
        $sheet->setCellValue('C5', 'Tụ điện');
        $sheet->setCellValue('N5', 10);
        $sheet->setCellValue('O5', 18);
        $sheet->setCellValue('C6', '152300-NL,VL - Nhóm nằm ở cột C');
        $sheet->setCellValue('A7', 1);
        $sheet->setCellValue('B7', '003.004.00573');
        $sheet->setCellValue('C7', 'Vật tư thử');
        $sheet->setCellValue('B8', '152400-NLVL');
        $sheet->setCellValue('A9', 1);
        $sheet->setCellValue('B9', '004.005.00673');
        $sheet->setCellValue('C9', 'Vật tư nhóm mới');

        $rows = vattuTempReadRows($sheet);

        self::assertCount(4, $rows);
        self::assertSame('152100-NL,VL', $rows[0]['ma_loai']);
        self::assertSame('Nguyên vật liệu chính - Основное сырье', $rows[0]['ten_loai']);
        self::assertSame('025.041.00003', $rows[0]['mavattu']);
        self::assertSame(1045.3, $rows[0]['giatri']);
        self::assertSame('00.025.008.00145', $rows[0]['macu']);
        self::assertSame('Dùng tại xưởng', $rows[0]['muc_dich_sd']);
        self::assertSame(2.0, $rows[0]['ton']);
        self::assertSame('152200-NL,VL', $rows[1]['ma_loai']);
        self::assertSame('Vật liệu phụ - Вспомогательное сырье', $rows[1]['ten_loai']);
        self::assertSame('152300-NL,VL', $rows[2]['ma_loai']);
        self::assertSame('Nhóm nằm ở cột C', $rows[2]['ten_loai']);
        self::assertSame('152400-NLVL', $rows[3]['ma_loai']);
        self::assertNull($rows[3]['ten_loai']);

        $db = new PDO('sqlite::memory:');
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $db->exec(
            'CREATE TABLE vattu_temp_iso (
                id INTEGER PRIMARY KEY,
                stt_excel INTEGER, ma_loai TEXT, ten_loai TEXT, mavattu TEXT, tenvattu TEXT,
                soluong REAL, giatri REAL, macu TEXT, cnc REAL, nga REAL, ktkt REAL,
                thu_via REAL, xuong REAL, muc_dich_sd TEXT, ton REAL,
                nguoi_quan_ly_sd TEXT, ghi_chu TEXT
            )'
        );
        self::assertSame(4, vattuTempInsertRows($db, $rows));
        $stored = $db->query('SELECT ma_loai, mavattu, giatri FROM vattu_temp_iso ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
        self::assertSame('152400-NLVL', $stored[3]['ma_loai']);
        self::assertSame('004.005.00673', $stored[3]['mavattu']);
    }

    public function testRejectsAnItemBeforeItsCategoryHeader(): void
    {
        $sheet = $this->worksheet();
        $sheet->setCellValue('A2', 1);
        $sheet->setCellValue('B2', '001.002');
        $sheet->setCellValue('C2', 'Vật tư chưa có nhóm');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('chưa có dòng tiêu đề nhóm vật tư');
        vattuTempReadRows($sheet);
    }
}
