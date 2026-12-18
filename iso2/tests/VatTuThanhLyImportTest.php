<?php
declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../includes/ActivityLogger.php';
require_once __DIR__ . '/../includes/vattu_thanhly_import.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PHPUnit\Framework\TestCase;

final class VatTuThanhLyImportTest extends TestCase
{
    private function database(): PDO
    {
        $db = new PDO('sqlite::memory:');
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $db->exec('CREATE TABLE vattu_thanh_ly_iso (stt INTEGER PRIMARY KEY, mavattu TEXT, soluong_conlai NUMERIC)');
        $db->exec('CREATE TABLE vattu_thanh_ly_sudung_iso (id INTEGER PRIMARY KEY AUTOINCREMENT, vattu_stt INTEGER, nguoisudung TEXT, ngaysd_nhan TEXT, soluong NUMERIC, bophan TEXT, mucdich_sudung TEXT, trangthai TEXT, ghichu TEXT)');
        $db->exec('CREATE TABLE activity_logs (user_id INTEGER, username TEXT, table_name TEXT, action TEXT, record_id INTEGER, old_data TEXT, new_data TEXT, ip_address TEXT, user_agent TEXT)');
        $db->exec("INSERT INTO vattu_thanh_ly_iso VALUES (1, '001.001', 10), (2, 'DUP', 10), (3, 'dup', 10)");
        return $db;
    }

    private function workbook(): Spreadsheet
    {
        $book = new Spreadsheet();
        $sheet = $book->getActiveSheet();
        $sheet->setCellValue('B1', "Mã VT\nКод МТР");
        $sheet->setCellValue('C1', "Tên Vật tư\nНаименование МТР");
        $sheet->setCellValue('E1', "Số lượng\nsử dụng");
        $sheet->setCellValue('F1', "Mục đích sử dụng\nЦель использования");
        $sheet->setCellValue('H1', "Họ tên\nngười nhận");
        $sheet->setCellValue('A2', 'Ngày 03/11/2026');
        $sheet->setCellValue('A3', 1);
        $sheet->setCellValue('B3', '001.001');
        $sheet->setCellValue('C3', 'Vật tư');
        $sheet->setCellValue('E3', 3.35);
        $sheet->setCellValue('F3', 'Sửa chữa');
        $sheet->setCellValue('G3', 'Người giao');
        $sheet->setCellValue('H3', 'Người nhận');
        $sheet->setCellValue('A4', 'Ngày 06/11/2026');
        $sheet->setCellValue('A5', 1);
        $sheet->setCellValue('B5', '001.001');
        $sheet->setCellValue('C5', 'Vật tư');
        $sheet->setCellValue('E5', 2);
        $sheet->setCellValue('F5', 'Bảo dưỡng');
        $sheet->setCellValue('H5', 'Người nhận');
        return $book;
    }

    public function testHeadersAllowLineBreaksAndUnicodeSpacesButRejectWrongColumn(): void
    {
        $book = $this->workbook();
        $sheet = $book->getActiveSheet();
        $sheet->setCellValue('B1', "Mã\nVT\nКод МТР");
        $sheet->setCellValue('C1', "Tên\u{00A0}Vật\ttư");
        $sheet->setCellValue('E1', "Số\nlượng\nsử dụng");
        $sheet->setCellValue('F1', "Mục\nđích sử dụng");
        $sheet->setCellValue('H1', "Họ tên\nngười\nnhận");
        self::assertCount(2, vattuThanhLyImportReadRows($sheet));

        $sheet->setCellValue('E1', 'Đơn giá');
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage("ô E1 cần chứa 'Số lượng'");
        vattuThanhLyImportReadRows($sheet);
    }

    public function testImportsGroupedDatesDeductsStockAndSkipsExistingOnRetry(): void
    {
        $db = $this->database();
        $book = $this->workbook();
        $path = tempnam(sys_get_temp_dir(), 'vattu_thanhly_');
        self::assertNotFalse($path);
        try {
            (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save($path);
            $loaded = \PhpOffice\PhpSpreadsheet\IOFactory::load($path);
            $rows = vattuThanhLyImportReadRows($loaded->getActiveSheet());
            $loaded->disconnectWorksheets();
        } finally {
            unlink($path);
        }
        self::assertSame(['2026-11-03', '2026-11-06'], array_column($rows, 'date'));
        $preview = vattuThanhLyImportPreview($db, $rows);
        self::assertSame(['import', 'import'], array_column($preview, 'status'));
        self::assertEquals(6.65, $preview[0]['stock_after']);
        self::assertEquals(4.65, $preview[1]['stock_after']);
        $_SESSION['user_id'] = 1;
        $db->beginTransaction();
        self::assertSame(2, vattuThanhLyImportApply($db, $preview, new ActivityLogger($db)));
        $db->commit();
        self::assertEquals(4.65, $db->query('SELECT soluong_conlai FROM vattu_thanh_ly_iso WHERE stt = 1')->fetchColumn());
        self::assertSame(['duplicate', 'duplicate'], array_column(vattuThanhLyImportPreview($db, $rows), 'status'));
        self::assertSame(4, (int)$db->query('SELECT COUNT(*) FROM activity_logs')->fetchColumn());
        $book->disconnectWorksheets();
    }

    public function testFormulasAndMissingDateAreNotImported(): void
    {
        $db = $this->database();
        $book = $this->workbook();
        $book->getActiveSheet()->setCellValue('E3', '=1+2');
        $rows = vattuThanhLyImportReadRows($book->getActiveSheet());
        $rows[1]['date'] = null;
        $preview = vattuThanhLyImportPreview($db, $rows);
        self::assertSame(['invalid', 'invalid'], array_column($preview, 'status'));
        $book->disconnectWorksheets();
    }

    public function testPreviewReportsMissingAmbiguousDuplicateAndInsufficientStock(): void
    {
        $db = $this->database();
        $book = $this->workbook();
        $rows = vattuThanhLyImportReadRows($book->getActiveSheet());
        $missing = $rows[0]; $missing['code'] = 'missing';
        $ambiguous = $rows[0]; $ambiguous['code'] = 'dup';
        $insufficient = $rows[0]; $insufficient['quantity'] = 11;
        $preview = vattuThanhLyImportPreview($db, [$rows[0], $rows[0], $missing, $ambiguous, $insufficient]);
        self::assertSame(['import', 'duplicate', 'not_found', 'duplicate_code', 'insufficient'], array_column($preview, 'status'));
        $book->disconnectWorksheets();
    }

    public function testInvalidDateHeaderIsRejectedInsteadOfUsingPreviousDay(): void
    {
        $book = $this->workbook();
        $book->getActiveSheet()->setCellValue('A4', 'Ngày 31/02/2026');
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Dòng 4');
        vattuThanhLyImportReadRows($book->getActiveSheet());
    }

    public function testFailureRollsBackStockAndDetail(): void
    {
        $db = $this->database();
        $book = $this->workbook();
        $preview = vattuThanhLyImportPreview($db, vattuThanhLyImportReadRows($book->getActiveSheet()));
        $db->exec("CREATE TRIGGER reject_second BEFORE INSERT ON vattu_thanh_ly_sudung_iso WHEN NEW.ngaysd_nhan = '2026-11-06' BEGIN SELECT RAISE(ABORT, 'rejected'); END");
        $_SESSION['user_id'] = 1;
        $db->beginTransaction();
        try {
            vattuThanhLyImportApply($db, $preview, new ActivityLogger($db));
            self::fail('Expected import failure.');
        } catch (PDOException $e) {
            self::assertStringContainsString('rejected', $e->getMessage());
        } finally {
            $db->rollBack();
        }
        self::assertEquals(10, $db->query('SELECT soluong_conlai FROM vattu_thanh_ly_iso WHERE stt = 1')->fetchColumn());
        self::assertSame(0, (int)$db->query('SELECT COUNT(*) FROM vattu_thanh_ly_sudung_iso')->fetchColumn());
        self::assertSame(0, (int)$db->query('SELECT COUNT(*) FROM activity_logs')->fetchColumn());
        $book->disconnectWorksheets();
    }
}
