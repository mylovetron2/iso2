<?php
declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../includes/phieu_dat_hang_excel_import.php';
require_once __DIR__ . '/../includes/phieu_dat_hang_catalog_import.php';
require_once __DIR__ . '/../includes/phieu_dat_hang_receive.php';

use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PHPUnit\Framework\TestCase;

final class PhieuDatHangCatalogImportTest extends TestCase
{
    private function sampleSheet(): Spreadsheet
    {
        $book = new Spreadsheet();
        $sheet = $book->getActiveSheet();
        foreach ([
            'A1' => 'Mã vật tư',
            'B1' => 'Số lượng tồn',
            'C1' => 'Đơn giá (VNĐ)',
            'D1' => 'Đơn giá (USD)',
            'E1' => 'Ngày nhận',
            'F1' => 'Số HĐ',
            'G1' => 'Ngày ký HĐ',
            'H1' => 'Người quản lý',
            'I1' => 'Phân loại',
            'A3' => '030.037.00013',
            'B3' => 24,
            'C3' => '400,000',
            'D3' => 15.33,
            'E3' => '27/12/2026',
            'F3' => '056/26/DVL-STE',
            'G3' => '24/07/2026',
            'H3' => 'Trương Ngọc Sang',
            'I3' => 'Vật tư',
        ] as $cell => $value) {
            $sheet->setCellValue($cell, $value);
        }
        foreach (range('A', 'I') as $column) {
            $sheet->mergeCells($column . '1:' . $column . '2');
        }
        return $book;
    }

    public function testReadsTheCatalogTemplateAndMapsOrderFields(): void
    {
        $book = $this->sampleSheet();
        try {
            $rows = phieuDatHangCatalogReadRows($book->getActiveSheet());
            self::assertCount(1, $rows);
            self::assertSame('030.037.00013', $rows[0]['material_code']);
            self::assertSame(24.0, $rows[0]['quantity']);
            self::assertSame(400000.0, $rows[0]['unit_price']);
            self::assertSame(15.33, $rows[0]['unit_price_usd']);
            self::assertSame('2026-12-27', $rows[0]['receive_date']);
            self::assertSame('2026-07-24', $rows[0]['contract_date']);
            self::assertSame('Trương Ngọc Sang', $rows[0]['manager']);
            self::assertSame('Vật tư', $rows[0]['classification']);
        } finally {
            $book->disconnectWorksheets();
        }
    }

    public function testInvalidQuantityIsExcludedFromImportableRows(): void
    {
        $book = $this->sampleSheet();
        try {
            $book->getActiveSheet()->setCellValue('B3', 1.5);
            $rows = phieuDatHangCatalogReadRows($book->getActiveSheet());
            self::assertCount(0, phieuDatHangCatalogImportableRows($rows));
            self::assertStringContainsString('số nguyên', $rows[0]['quantity_error']);
        } finally {
            $book->disconnectWorksheets();
        }
    }

    public function testCreatesOrderFromImportedRowsWithoutChangingInventory(): void
    {
        $book = $this->sampleSheet();
        try {
            $rows = phieuDatHangCatalogReadRows($book->getActiveSheet());
        } finally {
            $book->disconnectWorksheets();
        }

        $db = new PDO('sqlite::memory:');
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $db->exec('CREATE TABLE vattu_thanh_ly_iso (
            stt INTEGER PRIMARY KEY, ten_tienganh TEXT, ten_tiengnga TEXT, ten_tiengviet TEXT,
            dactinhkt_tiengviet TEXT, dvt_tiengviet TEXT, soluong_conlai NUMERIC
        )');
        $db->exec('CREATE TABLE phieu_dat_hang (
            id INTEGER PRIMARY KEY, ma_phieu TEXT UNIQUE, nguoi_lap INTEGER, trang_thai TEXT,
            ghi_chu TEXT, nha_cung_cap TEXT, so_hd_ncc TEXT, ngay_du_kien_nhan TEXT,
            nguoi_duyet INTEGER, ngay_duyet TEXT
        )');
        $db->exec('CREATE TABLE phieu_dat_hang_chi_tiet (
            phieu_id INTEGER, vattu_stt INTEGER, ten_tieng_anh TEXT, ten_tieng_nga TEXT,
            ten_tieng_viet TEXT, dac_tinh_ky_thuat TEXT, don_vi TEXT, so_luong_dat NUMERIC,
            so_luong_nhan NUMERIC, don_gia NUMERIC, thanh_tien NUMERIC, ghi_chu TEXT
        )');
        $db->exec("INSERT INTO vattu_thanh_ly_iso VALUES
            (1, 'Contact cleaner', 'Очиститель контактов', 'Dung dịch vệ sinh tiếp điểm',
             'Đặc tính mẫu', 'Bình', 8)");

        $orderId = phieuDatHangCatalogCreate($db, $rows, [0 => '1'], 42, 'Nhà cung cấp mẫu');

        $order = $db->query('SELECT * FROM phieu_dat_hang')->fetch(PDO::FETCH_ASSOC);
        $detail = $db->query('SELECT * FROM phieu_dat_hang_chi_tiet')->fetch(PDO::FETCH_ASSOC);
        self::assertSame($orderId, (int)$order['id']);
        self::assertSame('056/26/DVL-STE', $order['so_hd_ncc']);
        self::assertSame('2026-12-27', $order['ngay_du_kien_nhan']);
        self::assertSame('Contact cleaner', $detail['ten_tieng_anh']);
        self::assertSame('Dung dịch vệ sinh tiếp điểm', $detail['ten_tieng_viet']);
        self::assertSame('Đặc tính mẫu', $detail['dac_tinh_ky_thuat']);
        self::assertSame('Bình', $detail['don_vi']);
        self::assertEquals(24, $detail['so_luong_dat']);
        self::assertEquals(400000, $detail['don_gia']);
        self::assertStringContainsString('Đơn giá (USD): 15.33', $detail['ghi_chu']);
        self::assertStringContainsString('Người quản lý: Trương Ngọc Sang', $detail['ghi_chu']);
        self::assertStringContainsString('Phân loại: Vật tư', $detail['ghi_chu']);
        self::assertEquals(8, $db->query('SELECT soluong_conlai FROM vattu_thanh_ly_iso')->fetchColumn());
    }

    private function fullSheet(): Spreadsheet
    {
        $book = new Spreadsheet();
        $sheet = $book->getActiveSheet();
        foreach ([
            'A1' => 'STT', 'B1' => 'Mã vật tư', 'C1' => 'Tên, ký mã hiệu vật tư',
            'C2' => 'Tiếng Anh', 'D2' => 'Tiếng Nga', 'E2' => 'Tiếng Việt',
            'F1' => 'Đặc tính kỹ thuật', 'F2' => 'Tiếng Nga', 'G2' => 'Tiếng Việt',
            'H2' => 'P/N', 'I1' => 'ĐVT', 'I2' => 'Tiếng Nga', 'J2' => 'Tiếng Việt',
            'K1' => 'Số lượng tồn', 'L1' => 'Đơn giá (VNĐ)', 'M1' => 'Đơn giá (USD)',
            'N1' => 'Ngày nhận', 'O1' => 'Số HĐ', 'P1' => 'Ngày ký HĐ',
            'Q1' => 'Người quản lý', 'R1' => 'Phân loại',
            'A3' => 1, 'B3' => '011.005.00011', 'C3' => 'IC English',
            'D3' => 'Микросхема', 'E3' => 'IC mới', 'F3' => 'Характеристика',
            'G3' => 'Đặc tính mới', 'H3' => 'PN-01', 'I3' => 'Шт.', 'J3' => 'Cái',
            'K3' => 2, 'L3' => '36,000', 'M3' => 1.4, 'N3' => '16/12/2026',
            'O3' => '0056/26/DVL-STE', 'P3' => '24/07/2026', 'Q3' => 'A. Đức', 'R3' => 'Vật Tư',
            'A4' => 2, 'B4' => '011.005.00012', 'C4' => 'Existing in file',
            'E4' => 'Tên trong file', 'K4' => 3, 'L4' => 38000,
            'N4' => '16/12/2026', 'O4' => '0056/26/DVL-STE', 'R4' => 'Vật Tư',
        ] as $cell => $value) {
            $sheet->setCellValue($cell, $value);
        }
        foreach (['A1:A2', 'B1:B2', 'C1:E1', 'F1:H1', 'I1:J1', 'K1:K2',
                  'L1:L2', 'M1:M2', 'N1:N2', 'O1:O2', 'P1:P2', 'Q1:Q2', 'R1:R2'] as $range) {
            $sheet->mergeCells($range);
        }
        return $book;
    }

    private function fullDatabase(): PDO
    {
        $db = new PDO('sqlite::memory:');
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $db->exec('CREATE TABLE phanloai_vattu_thanh_ly_iso (id INTEGER PRIMARY KEY, ma_phanloai TEXT, ten_phanloai TEXT)');
        $db->exec("INSERT INTO phanloai_vattu_thanh_ly_iso VALUES (1, 'VT', 'Vật tư')");
        $db->exec('CREATE TABLE vattu_thanh_ly_iso (
            stt INTEGER PRIMARY KEY, mavattu TEXT, so_pn TEXT, phanloai_id INTEGER, vi_tri_sap_xep INTEGER,
            ten_tienganh TEXT, ten_tiengnga TEXT, ten_tiengviet TEXT, dactinhkt_tiengnga TEXT,
            dactinhkt_tiengviet TEXT, dvt_tiengnga TEXT, dvt_tiengviet TEXT, soluong_conlai NUMERIC,
            dongia NUMERIC, dongia_usd NUMERIC, ngaynhan TEXT, sohd TEXT, ngaykyhd TEXT, nguoiquanly TEXT
        )');
        $db->exec("INSERT INTO vattu_thanh_ly_iso
            (stt, mavattu, ten_tiengviet, dvt_tiengviet, soluong_conlai, dongia)
            VALUES (1, '011.005.00012', 'Vật tư đã có', 'Cái', 7, 100)");
        $db->exec('CREATE TABLE phieu_dat_hang (
            id INTEGER PRIMARY KEY, ma_phieu TEXT UNIQUE, nguoi_lap INTEGER, trang_thai TEXT,
            ghi_chu TEXT, nha_cung_cap TEXT, so_hd_ncc TEXT, ngay_du_kien_nhan TEXT,
            nguoi_duyet INTEGER, ngay_duyet TEXT, nguoi_nhan_hang INTEGER, ngay_nhan_hang TEXT,
            nguoi_nhap_kho INTEGER, ngay_nhap_kho TEXT
        )');
        $db->exec('CREATE TABLE phieu_dat_hang_chi_tiet (
            id INTEGER PRIMARY KEY, phieu_id INTEGER, vattu_stt INTEGER, ten_tieng_anh TEXT, ten_tieng_nga TEXT,
            ten_tieng_viet TEXT, dac_tinh_ky_thuat TEXT, don_vi TEXT, so_luong_dat NUMERIC,
            so_luong_nhan NUMERIC, don_gia NUMERIC, thanh_tien NUMERIC, ghi_chu TEXT
        )');
        $db->exec('CREATE TABLE lich_su_nhap_kho (
            phieu_dat_hang_id INTEGER, phieu_chi_tiet_id INTEGER, vattu_stt INTEGER, so_luong NUMERIC,
            so_luong_truoc NUMERIC, so_luong_sau NUMERIC, nguoi_nhap INTEGER, vi_tri_kho TEXT, ghi_chu TEXT
        )');
        return $db;
    }

    public function testFullTemplateCreatesMissingMaterialAndOrdersBothWithoutAddingStock(): void
    {
        $book = $this->fullSheet();
        $file = tempnam(sys_get_temp_dir(), 'pdh_');
        self::assertNotFalse($file);
        try {
            (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save($file);
            $loaded = IOFactory::createReader('Xlsx')->load($file);
            try {
                $rows = phieuDatHangCatalogReadRows($loaded->getActiveSheet(), 'full');
            } finally {
                $loaded->disconnectWorksheets();
            }
        } finally {
            $book->disconnectWorksheets();
            unlink($file);
        }
        $db = $this->fullDatabase();
        $orderId = phieuDatHangCatalogCreate($db, $rows, ['new', '1'], 42, '', true);
        $new = $db->query("SELECT * FROM vattu_thanh_ly_iso WHERE mavattu = '011.005.00011'")->fetch(PDO::FETCH_ASSOC);
        self::assertSame('IC mới', $new['ten_tiengviet']);
        self::assertSame('Микросхема', $new['ten_tiengnga']);
        self::assertSame('Đặc tính mới', $new['dactinhkt_tiengviet']);
        self::assertSame('PN-01', $new['so_pn']);
        self::assertSame('Cái', $new['dvt_tiengviet']);
        self::assertEquals(1, $new['phanloai_id']);
        self::assertEquals(0, $new['soluong_conlai']);
        self::assertEquals(7, $db->query('SELECT soluong_conlai FROM vattu_thanh_ly_iso WHERE stt = 1')->fetchColumn());
        self::assertEquals(100, $db->query('SELECT dongia FROM vattu_thanh_ly_iso WHERE stt = 1')->fetchColumn());
        $details = $db->query('SELECT * FROM phieu_dat_hang_chi_tiet ORDER BY vattu_stt')->fetchAll(PDO::FETCH_ASSOC);
        self::assertCount(2, $details);
        self::assertSame('Vật tư đã có', $details[0]['ten_tieng_viet']);
        self::assertEquals(3, $details[0]['so_luong_dat']);
        self::assertEquals(2, $details[1]['so_luong_dat']);
        self::assertEquals(0, $details[1]['so_luong_nhan']);
        self::assertEquals($orderId, $details[1]['phieu_id']);
        phieuDatHangReceive(
            $db, $orderId, [$details[0]['id'], $details[1]['id']], [3, 2], 42, '', '', null, null
        );
        self::assertEquals(2, $db->query("SELECT soluong_conlai FROM vattu_thanh_ly_iso WHERE mavattu = '011.005.00011'")->fetchColumn());
        self::assertEquals(10, $db->query('SELECT soluong_conlai FROM vattu_thanh_ly_iso WHERE stt = 1')->fetchColumn());
        self::assertEquals(2, $db->query('SELECT COUNT(*) FROM lich_su_nhap_kho')->fetchColumn());
    }

    public function testFullTemplateRejectsDuplicateCodesInFile(): void
    {
        $book = $this->fullSheet();
        try {
            $book->getActiveSheet()->setCellValue('B4', '011.005.00011');
            $this->expectException(InvalidArgumentException::class);
            $this->expectExceptionMessage('trùng với dòng 3');
            phieuDatHangCatalogReadRows($book->getActiveSheet(), 'full');
        } finally {
            $book->disconnectWorksheets();
        }
    }

    public function testFullTemplateReadsRichTextTechnicalSpecificationsFromExcel(): void
    {
        $book = $this->fullSheet();
        $richText = new RichText();
        $richText->createTextRun('Напряжение: ')->getFont()->setBold(true);
        $richText->createText("100 В\nТемпература: 175°C");
        $sheet = $book->getActiveSheet();
        $sheet->setCellValue('B38', '011.005.00038');
        $sheet->setCellValue('E38', 'Vật tư mới');
        $sheet->setCellValue('F38', $richText);
        $sheet->setCellValue('K38', 1);
        $sheet->setCellValue('R38', 'Vật tư');

        $file = tempnam(sys_get_temp_dir(), 'pdh_rich_');
        self::assertNotFalse($file);
        try {
            (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save($file);
            $loaded = IOFactory::createReader('Xlsx')->load($file);
            try {
                self::assertInstanceOf(RichText::class, $loaded->getActiveSheet()->getCell('F38')->getValue());
                $rows = phieuDatHangCatalogReadRows($loaded->getActiveSheet(), 'full');
                self::assertSame(38, $rows[2]['source_row']);
                self::assertSame("Напряжение: 100 В\nТемпература: 175°C", $rows[2]['technical_russian']);
            } finally {
                $loaded->disconnectWorksheets();
            }
        } finally {
            $book->disconnectWorksheets();
            unlink($file);
        }
    }

    public function testFailedFullImportRollsBackNewMaterials(): void
    {
        $book = $this->fullSheet();
        try {
            $rows = phieuDatHangCatalogReadRows($book->getActiveSheet(), 'full');
        } finally {
            $book->disconnectWorksheets();
        }
        $db = $this->fullDatabase();
        try {
            phieuDatHangCatalogCreate($db, $rows, ['new', '999'], 42, '', true);
            self::fail('Mismatched material should be rejected.');
        } catch (InvalidArgumentException $e) {
            self::assertStringContainsString('không khớp mã', $e->getMessage());
        }
        self::assertEquals(1, $db->query('SELECT COUNT(*) FROM vattu_thanh_ly_iso')->fetchColumn());
        self::assertEquals(0, $db->query('SELECT COUNT(*) FROM phieu_dat_hang')->fetchColumn());
    }

    public function testNewMaterialMustStillBeAbsentAndRequiresPermission(): void
    {
        $book = $this->fullSheet();
        try {
            $rows = phieuDatHangCatalogReadRows($book->getActiveSheet(), 'full');
        } finally {
            $book->disconnectWorksheets();
        }
        $db = $this->fullDatabase();
        foreach ([[['new', '1'], false], [['new', 'new'], true]] as [$selected, $allowed]) {
            try {
                phieuDatHangCatalogCreate($db, $rows, $selected, 42, '', $allowed);
                self::fail('New material must be authorized and absent.');
            } catch (InvalidArgumentException $e) {
                self::assertNotEmpty($e->getMessage());
            }
        }
        self::assertEquals(1, $db->query('SELECT COUNT(*) FROM vattu_thanh_ly_iso')->fetchColumn());
        self::assertEquals(0, $db->query('SELECT COUNT(*) FROM phieu_dat_hang')->fetchColumn());
    }

    public function testNewMaterialRequiresKnownCategory(): void
    {
        $book = $this->fullSheet();
        try {
            $book->getActiveSheet()->setCellValue('R3', 'Không có');
            $rows = phieuDatHangCatalogReadRows($book->getActiveSheet(), 'full');
        } finally {
            $book->disconnectWorksheets();
        }
        $db = $this->fullDatabase();
        try {
            phieuDatHangCatalogCreate($db, $rows, ['new', '1'], 42, '', true);
            self::fail('Unknown category should be rejected.');
        } catch (InvalidArgumentException $e) {
            self::assertStringContainsString('phân loại', $e->getMessage());
        }
        self::assertEquals(1, $db->query('SELECT COUNT(*) FROM vattu_thanh_ly_iso')->fetchColumn());
        self::assertEquals(0, $db->query('SELECT COUNT(*) FROM phieu_dat_hang')->fetchColumn());
    }
}
