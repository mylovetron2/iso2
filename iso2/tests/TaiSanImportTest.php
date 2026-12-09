<?php
declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../includes/tai_san_import.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PHPUnit\Framework\TestCase;

final class TaiSanImportTest extends TestCase
{
    private PDO $db;
    private string $file;
    private array $options = [
        'loai_id' => 1, 'don_vi' => 'SCTB', 'nguoi' => '13461', 'vi_tri' => 'X_CK', 'phong_ban' => 'SCTB', 'bien_ban_dau' => 1,
    ];

    protected function setUp(): void
    {
        $this->db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
        $this->db->exec('CREATE TABLE donvi_iso (stt INTEGER PRIMARY KEY, madv TEXT)');
        $this->db->exec('CREATE TABLE users (stt INTEGER PRIMARY KEY, username TEXT)');
        $this->db->exec('CREATE TABLE vi_tri_tai_san_iso (id INTEGER PRIMARY KEY, ma_vi_tri TEXT)');
        $this->db->exec('CREATE TABLE loai_tai_san_iso (id INTEGER PRIMARY KEY, cach_quan_ly TEXT)');
        $this->db->exec('CREATE TABLE tai_san_iso (id INTEGER PRIMARY KEY, ma_tai_san TEXT, ten_tai_san TEXT, don_vi_quan_ly_id INT, nguoi_quan_ly TEXT,
            loai_ts_id INT, vi_tri_id INT, ngay_mua TEXT, so_luong REAL, don_vi_tinh TEXT, la_tscd INT, dong_bo_amis INT, trang_thai TEXT, doi_tuong_su_dung TEXT,
            phong_ban_id INT, ngay_cap_phat TEXT, so_bien_ban TEXT, ghi_chu TEXT)');
        $this->db->exec("INSERT INTO donvi_iso VALUES (1, 'SCTB'), (2, ' PB2 ')");
        $this->db->exec("INSERT INTO users VALUES (7, '13461')");
        $this->db->exec("INSERT INTO vi_tri_tai_san_iso VALUES (3, 'X_CK')");
        $this->db->exec("INSERT INTO loai_tai_san_iso VALUES (1, 'THEO_SO_LUONG'), (2, 'THEO_MA')");

        $sheet = ($book = new Spreadsheet())->getActiveSheet();
        $sheet->fromArray([['STT', 'Mã Tài Sản', 'Tên Tài Sản', 'ngày mua', 'Giá Trị Còn Lại']], null, 'A1');
        $sheet->fromArray([
            [1, '09B010030000002', 'Kho chứa cáp - Одноэтаж', ExcelDate::PHPToExcel(new DateTime('1997-12-20')), 0],
            [2, '09B010030000007', 'Nhà xưởng', '04/12/2001', 19567.08],
            [null, null, null, null, null],
            [3, '09B010030000002', 'Trùng mã trong file', '01/02/2002', 0],
        ], null, 'A2');
        $this->file = tempnam(sys_get_temp_dir(), 'ts') . '.xlsx';
        (new Xlsx($book))->save($this->file);
    }

    protected function tearDown(): void
    {
        @unlink($this->file);
    }

    public function testReadsCodeNameAndBothDateFormatsSkippingBlankRows(): void
    {
        $rows = taiSanImportRows($this->file);

        self::assertCount(3, $rows);
        self::assertSame('09B010030000002', $rows[0]['ma']);
        self::assertSame('Kho chứa cáp - Одноэтаж', $rows[0]['ten']);
        self::assertSame('1997-12-20', $rows[0]['ngay']);
        self::assertSame('2001-12-04', $rows[1]['ngay']);
    }

    public function testImportAppliesFixedValuesAndIncrementingReceiptNumbers(): void
    {
        $result = taiSanImportRun($this->db, taiSanImportRows($this->file), $this->options, true);

        self::assertSame(2, $result['inserted']);
        self::assertCount(1, $result['skipped']);
        self::assertSame('PX.0002', $result['last_bien_ban']);

        $rows = $this->db->query('SELECT * FROM tai_san_iso ORDER BY id')->fetchAll();
        self::assertSame(['PX.0001', 'PX.0002'], array_column($rows, 'so_bien_ban'));
        self::assertSame(1, (int)$rows[0]['so_luong']);
        self::assertSame(1, (int)$rows[0]['la_tscd']);
        self::assertSame(0, (int)$rows[0]['dong_bo_amis']);
        self::assertSame('PHONG_BAN', $rows[0]['doi_tuong_su_dung']);
        self::assertSame('DANG_SU_DUNG', $rows[0]['trang_thai']);
        self::assertSame([1, 1, 3, 1], [
            (int)$rows[0]['don_vi_quan_ly_id'], (int)$rows[0]['loai_ts_id'],
            (int)$rows[0]['vi_tri_id'], (int)$rows[0]['phong_ban_id'],
        ]);
        self::assertSame('13461', $rows[0]['nguoi_quan_ly']);
        self::assertSame('1997-12-20', $rows[0]['ngay_cap_phat']);
    }

    public function testDryRunWritesNothingAndRerunSkipsExistingCodes(): void
    {
        $dry = taiSanImportRun($this->db, taiSanImportRows($this->file), $this->options, false);
        self::assertSame(2, $dry['inserted']);
        self::assertSame(0, (int)$this->db->query('SELECT COUNT(*) FROM tai_san_iso')->fetchColumn());

        taiSanImportRun($this->db, taiSanImportRows($this->file), $this->options, true);
        $again = taiSanImportRun($this->db, taiSanImportRows($this->file), ['bien_ban_dau' => 3] + $this->options, true);
        self::assertSame(0, $again['inserted']);
        self::assertCount(3, $again['skipped']);
    }

    public function testCcdcTemplateReadsUnitAndQuantityAndUsesSharedDate(): void
    {
        $book = new Spreadsheet();
        $book->getActiveSheet()->fromArray([['STT', 'Mã vật tư', 'Tên vật tư', 'ĐVT', 'Số lượng', 'Giá trị']], null, 'A1');
        $book->getActiveSheet()->fromArray([
            [1, '050.004.00133', 'Búa đồng 1Kg - Молоток', 'Pce', 2.0, 125.44],
            [2, '025.002.00268', 'Găng tay', 'Box', 10.5, 174.22],
            [3, '014.001.00010', 'Dao khắc', 'Pce', 'x', 15.29],
        ], null, 'A2');
        $ccdc = tempnam(sys_get_temp_dir(), 'cc') . '.xlsx';
        (new Xlsx($book))->save($ccdc);

        $rows = taiSanImportRows($ccdc, 'ccdc', '1970-01-01');
        @unlink($ccdc);
        self::assertSame(['Pce', 2.0, '1970-01-01'], [$rows[0]['dvt'], $rows[0]['so_luong'], $rows[0]['ngay']]);
        self::assertNull($rows[2]['so_luong']);

        $result = taiSanImportRun($this->db, $rows, ['la_tscd' => 0] + $this->options, true);
        self::assertSame(0, $result['inserted']);
        self::assertCount(1, $result['errors']);

        $result = taiSanImportRun($this->db, array_slice($rows, 0, 2), ['la_tscd' => 0, 'ghi_chu' => ' Nhập CCDC '] + $this->options, true);
        self::assertSame(2, $result['inserted']);
        $saved = $this->db->query('SELECT * FROM tai_san_iso ORDER BY id')->fetchAll();
        self::assertSame(['Nhập CCDC', 'Nhập CCDC'], array_column($saved, 'ghi_chu'));
        self::assertSame([2.0, 10.5], [(float)$saved[0]['so_luong'], (float)$saved[1]['so_luong']]);
        self::assertSame(['Pce', 'Box'], array_column($saved, 'don_vi_tinh'));
        self::assertSame(0, (int)$saved[0]['la_tscd']);
        self::assertSame('1970-01-01', $saved[0]['ngay_mua']);
    }

    public function testQuantityAboveOneIsRejectedForAssetTypeManagedByCode(): void
    {
        $rows = [['row' => 2, 'ma' => 'A', 'ten' => 'B', 'ngay' => '1970-01-01', 'dvt' => 'Pce', 'so_luong' => 5]];

        $result = taiSanImportRun($this->db, $rows, ['loai_id' => 2] + $this->options, true);

        self::assertSame(0, $result['inserted']);
        self::assertCount(1, $result['errors']);
    }

    public function testRowErrorsAbortWholeImportAndMissingLookupsAreFatal(): void
    {
        $rows = taiSanImportRows($this->file);
        $rows[1]['ngay'] = null;
        $result = taiSanImportRun($this->db, $rows, $this->options, true);
        self::assertSame(0, $result['inserted']);
        self::assertCount(1, $result['errors']);
        self::assertSame(0, (int)$this->db->query('SELECT COUNT(*) FROM tai_san_iso')->fetchColumn());

        $fatal = taiSanImportRun($this->db, $rows, ['vi_tri' => 'KHONG_CO'] + $this->options, true);
        self::assertNotSame([], $fatal['fatal']);
    }
}
