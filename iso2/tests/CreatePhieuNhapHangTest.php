<?php
declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../create_phieu_nhap_hang.php';

use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PHPUnit\Framework\TestCase;

final class CreatePhieuNhapHangTest extends TestCase
{
    private string $inputPath;
    private string $outputPath;

    protected function setUp(): void
    {
        $basePath = tempnam(sys_get_temp_dir(), 'phieu_nhap_hang_');
        self::assertNotFalse($basePath);
        unlink($basePath);

        $this->inputPath = $basePath . '.xlsx';
        $this->outputPath = $basePath . '_output.xlsx';
    }

    protected function tearDown(): void
    {
        foreach ([$this->inputPath, $this->outputPath] as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    private function saveSourceWorkbook(?float $quantity): void
    {
        $book = new Spreadsheet();
        $sheet = $book->getActiveSheet();
        foreach ([
            'A' => 'STT', 'B' => 'Tiếng Nga', 'C' => 'Tiếng Việt', 'D' => 'Đơn vị tính',
            'E' => 'SL cần', 'F' => 'Đơn giá', 'G' => 'Hệ số', 'H' => 'Tổng giá trị',
            'I' => 'Ghi chú', 'J' => 'Mã vật tư', 'K' => 'Vật tư/Công cụ', 'L' => 'Người sử dụng',
        ] as $column => $header) {
            $sheet->setCellValue($column . '1', $header);
        }
        $sheet->setCellValue('B4', 'Russian item');
        $sheet->setCellValue('C4', 'Vật tư mẫu');
        $sheet->setCellValue('D4', 'Cái');
        if ($quantity !== null) {
            $sheet->setCellValue('E4', $quantity);
        }
        $sheet->setCellValue('F4', '1,450,000');
        $sheet->setCellValue('G4', 1.5);
        $sheet->setCellValue('I4', 'Ghi chú mẫu');
        $sheet->setCellValue('J4', '001.002');
        $sheet->setCellValue('K4', 'Vật tư');
        $sheet->setCellValue('L4', 'Người dùng');

        (new Xlsx($book))->save($this->inputPath);
        $book->disconnectWorksheets();
    }

    public function testCreatesReceiptWorkbookAndCalculatesValueFromQuantityPriceAndCoefficient(): void
    {
        $this->saveSourceWorkbook(3);

        self::assertSame(
            1,
            createPhieuNhapHangFromExcel($this->inputPath, $this->outputPath)
        );

        $output = IOFactory::load($this->outputPath);
        try {
            $sheet = $output->getActiveSheet();
            self::assertSame('Phiếu nhập hàng', $sheet->getTitle());
            self::assertSame('8=5x6x7', $sheet->getCell('H3')->getValue());
            self::assertSame(9, $sheet->getCell('I3')->getValue());
            self::assertNull($sheet->getCell('J3')->getValue());
            self::assertSame('001.002', $sheet->getCell('J4')->getValue());
            self::assertSame('Ghi chú mẫu', $sheet->getCell('I4')->getValue());
            self::assertSame(1450000.0, $sheet->getCell('F4')->getValue());
            self::assertSame('=E4*F4*G4', $sheet->getCell('H4')->getValue());
            self::assertEquals(6525000, $sheet->getCell('H4')->getCalculatedValue());
        } finally {
            $output->disconnectWorksheets();
        }
    }

    public function testRejectsRowsWithoutQuantity(): void
    {
        $this->saveSourceWorkbook(null);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('thiếu số lượng');
        createPhieuNhapHangFromExcel($this->inputPath, $this->outputPath);
    }

    public function testRejectsWrongColumnHeaders(): void
    {
        $this->saveSourceWorkbook(3);
        $book = IOFactory::load($this->inputPath);
        try {
            $book->getActiveSheet()->setCellValue('F1', 'Tên nhà cung cấp');
            $this->expectException(InvalidArgumentException::class);
            $this->expectExceptionMessage('tiêu đề cột F');
            readPhieuNhapHangRows($book->getActiveSheet());
        } finally {
            $book->disconnectWorksheets();
        }
    }

    private function orderDatabase(): PDO
    {
        $db = new PDO('sqlite::memory:');
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $db->exec('CREATE TABLE vattu_thanh_ly_iso (stt INTEGER PRIMARY KEY, mavattu TEXT, ten_tienganh TEXT, ten_tiengnga TEXT, ten_tiengviet TEXT, dactinhkt_tiengviet TEXT, dvt_tiengviet TEXT, so_pn TEXT, so_serial TEXT, soluong_conlai NUMERIC)');
        $db->exec('CREATE TABLE phieu_dat_hang (id INTEGER PRIMARY KEY, ma_phieu TEXT UNIQUE, nguoi_lap INTEGER, trang_thai TEXT, ghi_chu TEXT, nha_cung_cap TEXT, so_hd_ncc TEXT, ngay_du_kien_nhan TEXT, nguoi_duyet INTEGER, ngay_duyet TEXT)');
        $db->exec('CREATE TABLE phieu_dat_hang_chi_tiet (phieu_id INTEGER, vattu_stt INTEGER, ten_tieng_anh TEXT, ten_tieng_nga TEXT, ten_tieng_viet TEXT, dac_tinh_ky_thuat TEXT, don_vi TEXT, so_luong_dat NUMERIC, so_luong_nhan NUMERIC, don_gia NUMERIC, thanh_tien NUMERIC, ghi_chu TEXT)');
        $db->exec("INSERT INTO vattu_thanh_ly_iso VALUES (1, '001.002', 'English', 'Russian', 'Vật tư cũ', 'Kỹ thuật', 'Cái', 'PN1', 'S1', 7), (2, '001.002', 'English 2', 'Russian 2', 'Vật tư 2', '', 'Cái', 'PN2', 'S2', 4)");
        return $db;
    }

    private function sourceRows(): array
    {
        $this->saveSourceWorkbook(3);
        $book = IOFactory::load($this->inputPath);
        try {
            return readPhieuNhapHangRows($book->getActiveSheet());
        } finally {
            $book->disconnectWorksheets();
        }
    }

    public function testCreatesOrderedDatabaseRecordUsingSelectedDuplicateAndDoesNotChangeStock(): void
    {
        $db = $this->orderDatabase();
        $rows = $this->sourceRows();
        self::assertCount(2, phieuDatHangExcelMatches($rows, phieuDatHangExcelInventory($db))[0]);

        $id = phieuDatHangExcelCreate($db, $rows, ['2'], 42, '', '');

        $order = $db->query('SELECT * FROM phieu_dat_hang')->fetch(PDO::FETCH_ASSOC);
        $detail = $db->query('SELECT * FROM phieu_dat_hang_chi_tiet')->fetch(PDO::FETCH_ASSOC);
        self::assertSame($id, (int)$order['id']);
        self::assertSame('ordered', $order['trang_thai']);
        self::assertNull($order['nha_cung_cap']);
        self::assertSame(2, (int)$detail['vattu_stt']);
        self::assertSame('Vật tư mẫu', $detail['ten_tieng_viet']);
        self::assertEquals(1450000, $detail['don_gia']);
        self::assertEquals(4350000, $detail['thanh_tien']);
        self::assertEquals(0, $detail['so_luong_nhan']);
        self::assertStringContainsString('Người sử dụng: Người dùng', $detail['ghi_chu']);
        self::assertEquals(4, $db->query('SELECT soluong_conlai FROM vattu_thanh_ly_iso WHERE stt = 2')->fetchColumn());
    }

    public function testMissingSelectedMaterialDoesNotCreateOrder(): void
    {
        $db = $this->orderDatabase();
        $rows = $this->sourceRows();
        try {
            phieuDatHangExcelCreate($db, $rows, ['999'], 42, '', '');
            self::fail('Expected missing material to be rejected');
        } catch (InvalidArgumentException $e) {
            self::assertStringContainsString('không còn tồn tại', $e->getMessage());
        }
        self::assertSame(0, (int)$db->query('SELECT COUNT(*) FROM phieu_dat_hang')->fetchColumn());
        self::assertFalse($db->inTransaction());
    }

    public function testUnmatchedCodeRequiresSelectionAndFractionalQuantityIsRejected(): void
    {
        $db = $this->orderDatabase();
        $rows = $this->sourceRows();
        $rows[0]['material_code'] = 'KHONG-TON-TAI';
        self::assertSame([], phieuDatHangExcelMatches($rows, phieuDatHangExcelInventory($db))[0]);

        try {
            phieuDatHangExcelCreate($db, $rows, [], 42, '', '');
            self::fail('Expected selection to be required');
        } catch (InvalidArgumentException $e) {
            self::assertStringContainsString('chọn vật tư', $e->getMessage());
        }

        $rows[0]['quantity'] = 1.5;
        try {
            phieuDatHangExcelCreate($db, $rows, ['1'], 42, '', '');
            self::fail('Expected fractional quantity to be rejected');
        } catch (InvalidArgumentException $e) {
            self::assertStringContainsString('số nguyên', $e->getMessage());
        }
        self::assertSame(0, (int)$db->query('SELECT COUNT(*) FROM phieu_dat_hang')->fetchColumn());
    }

    public function testSkipsInvalidQuantitiesAndImportsOnlyValidRows(): void
    {
        $this->saveSourceWorkbook(3);
        $book = IOFactory::load($this->inputPath);
        try {
            $sheet = $book->getActiveSheet();
            foreach ([5 => 0, 6 => -1, 7 => 1.5, 8 => null, 9 => 'không rõ', 10 => '=1+2', 11 => 2] as $number => $quantity) {
                $sheet->setCellValue("C{$number}", 'Vật tư dòng ' . $number);
                $sheet->setCellValue("J{$number}", '001.002');
                if ($quantity !== null) {
                    $sheet->setCellValue("E{$number}", $quantity);
                }
            }
            $sheet->setCellValue('F5', '=INVALID()');
            $rows = readPhieuNhapHangRows($sheet, true);
        } finally {
            $book->disconnectWorksheets();
        }

        $validRows = phieuDatHangExcelImportableRows($rows);
        self::assertSame([0, 7], array_keys($validRows));
        self::assertSame([5, 6, 7, 8, 9, 10], array_column(array_diff_key($rows, $validRows), 'source_row'));
        foreach (array_diff_key($rows, $validRows) as $row) {
            self::assertNotEmpty($row['quantity_error']);
        }
        self::assertSame('0', $rows[1]['quantity_raw']);
        self::assertSame('=1+2', $rows[6]['quantity_raw']);
        self::assertSame([], phieuDatHangExcelImportableRows(array_diff_key($rows, $validRows)));

        $db = $this->orderDatabase();
        phieuDatHangExcelCreate($db, $validRows, [0 => '1', 7 => '2'], 42, '', '');
        $details = $db->query('SELECT vattu_stt, so_luong_dat FROM phieu_dat_hang_chi_tiet ORDER BY vattu_stt')->fetchAll(PDO::FETCH_ASSOC);
        self::assertCount(2, $details);
        self::assertEquals([1, 2], array_column($details, 'vattu_stt'));
        self::assertEquals([3, 2], array_column($details, 'so_luong_dat'));
    }

    public function testFailedDetailInsertRollsBackOrder(): void
    {
        $db = $this->orderDatabase();
        $rows = $this->sourceRows();
        $db->exec('DROP TABLE phieu_dat_hang_chi_tiet');
        try {
            phieuDatHangExcelCreate($db, $rows, ['1'], 42, '', '');
            self::fail('Expected detail insert to fail');
        } catch (PDOException $e) {
            self::assertSame(0, (int)$db->query('SELECT COUNT(*) FROM phieu_dat_hang')->fetchColumn());
            self::assertFalse($db->inTransaction());
        }
    }
}
