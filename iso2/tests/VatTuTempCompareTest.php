<?php
declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../includes/vattu_temp_compare.php';

use PHPUnit\Framework\TestCase;

final class VatTuTempCompareTest extends TestCase
{
    private function stockDatabase(): PDO
    {
        $db = new PDO('sqlite::memory:');
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $db->exec('CREATE TABLE vattu_temp_iso (id INTEGER PRIMARY KEY, mavattu TEXT, soluong NUMERIC, ton NUMERIC)');
        $db->exec('CREATE TABLE vattu_thanh_ly_iso (stt INTEGER PRIMARY KEY, mavattu TEXT, soluong_conlai NUMERIC)');
        $db->exec("INSERT INTO vattu_temp_iso VALUES (1, '001.002', 0, 5)");
        $db->exec("INSERT INTO vattu_thanh_ly_iso VALUES (7, '001.002', 5)");
        return $db;
    }

    private function stockSnapshot(PDO $db): array
    {
        $tempRows = $db->query('SELECT id, mavattu, soluong FROM vattu_temp_iso')->fetchAll(PDO::FETCH_ASSOC);
        $existing = $db->query('SELECT stt, mavattu, soluong_conlai FROM vattu_thanh_ly_iso')->fetchAll(PDO::FETCH_ASSOC);
        return vattuTempCompareSnapshot(vattuTempCompareRows($tempRows, $existing)[0]);
    }

    private function batchSnapshots(PDO $db): array
    {
        $tempRows = $db->query('SELECT id, mavattu, soluong FROM vattu_temp_iso')->fetchAll(PDO::FETCH_ASSOC);
        $existing = $db->query('SELECT stt, mavattu, soluong_conlai FROM vattu_thanh_ly_iso')->fetchAll(PDO::FETCH_ASSOC);
        return vattuTempCompareEligibleSnapshots(vattuTempCompareRows($tempRows, $existing));
    }

    public function testBulkUpdatesOnlyUniqueMismatches(): void
    {
        $db = $this->stockDatabase();
        $db->exec("INSERT INTO vattu_temp_iso VALUES (2, 'B', 8, 2), (3, 'C', 9, 5), (4, 'C', 10, 5), (5, 'D', 3, 0)");
        $db->exec("INSERT INTO vattu_thanh_ly_iso VALUES (8, 'B', 2), (9, 'C', 5), (10, 'D', 3)");
        $snapshots = $this->batchSnapshots($db);
        self::assertCount(2, $snapshots);
        $db->beginTransaction();
        self::assertCount(2, vattuTempCompareApplyAllStock($db, $snapshots));
        $db->commit();
        $quantities = $db->query('SELECT soluong_conlai FROM vattu_thanh_ly_iso ORDER BY stt')->fetchAll(PDO::FETCH_COLUMN);
        self::assertEquals([0, 8, 5, 3], $quantities);
    }

    public function testBulkRejectsStalePreviewOrNewMismatch(): void
    {
        foreach (['changed', 'added'] as $case) {
            $db = $this->stockDatabase();
            $snapshots = $this->batchSnapshots($db);
            if ($case === 'changed') {
                $db->exec('UPDATE vattu_thanh_ly_iso SET soluong_conlai = 9');
            } else {
                $db->exec("INSERT INTO vattu_temp_iso VALUES (2, 'B', 8, 2)");
                $db->exec("INSERT INTO vattu_thanh_ly_iso VALUES (8, 'B', 2)");
            }
            $before = $db->query('SELECT soluong_conlai FROM vattu_thanh_ly_iso WHERE stt = 7')->fetchColumn();
            $db->beginTransaction();
            try {
                vattuTempCompareApplyAllStock($db, $snapshots);
                self::fail('Expected bulk preview change to be rejected: ' . $case);
            } catch (RuntimeException $e) {
                self::assertStringContainsString('Danh sách lệch đã thay đổi', $e->getMessage());
            } finally {
                $db->rollBack();
            }
            self::assertSame($before, $db->query('SELECT soluong_conlai FROM vattu_thanh_ly_iso WHERE stt = 7')->fetchColumn());
        }
    }

    public function testBulkFailureRollsBackEarlierUpdates(): void
    {
        $db = $this->stockDatabase();
        $db->exec("INSERT INTO vattu_temp_iso VALUES (2, 'B', 8, 2)");
        $db->exec("INSERT INTO vattu_thanh_ly_iso VALUES (8, 'B', 2)");
        $snapshots = $this->batchSnapshots($db);
        $db->exec("CREATE TRIGGER reject_second BEFORE UPDATE ON vattu_thanh_ly_iso WHEN NEW.stt = 8 BEGIN SELECT RAISE(ABORT, 'rejected'); END");
        $db->beginTransaction();
        try {
            vattuTempCompareApplyAllStock($db, $snapshots);
            self::fail('Expected second update to fail.');
        } catch (PDOException $e) {
            self::assertStringContainsString('rejected', $e->getMessage());
        } finally {
            $db->rollBack();
        }
        self::assertEquals([5, 2], $db->query('SELECT soluong_conlai FROM vattu_thanh_ly_iso ORDER BY stt')->fetchAll(PDO::FETCH_COLUMN));
    }

    public function testUpdatesOnlyMatchedStockIncludingZero(): void
    {
        $db = $this->stockDatabase();
        $snapshot = $this->stockSnapshot($db);
        $db->beginTransaction();
        self::assertSame($snapshot, vattuTempCompareApplyStock($db, $snapshot));
        $db->commit();
        self::assertSame(0, (int)$db->query('SELECT soluong_conlai FROM vattu_thanh_ly_iso')->fetchColumn());
    }

    public function testOldSnapshotCannotUpdateAfterQuantitySourceChanges(): void
    {
        $db = $this->stockDatabase();
        $snapshot = $this->stockSnapshot($db);
        unset($snapshot['temp_qty_field']);
        $db->beginTransaction();
        try {
            vattuTempCompareApplyStock($db, $snapshot);
            self::fail('An old preview without the quantity source must be rejected.');
        } catch (RuntimeException $e) {
            self::assertStringContainsString('Dữ liệu đã thay đổi', $e->getMessage());
        } finally {
            $db->rollBack();
        }
        self::assertSame(5, (int)$db->query('SELECT soluong_conlai FROM vattu_thanh_ly_iso')->fetchColumn());
    }

    public function testRejectsChangedStockAndDuplicateTempCode(): void
    {
        foreach (['changed_stock', 'changed_temp', 'duplicate_temp', 'duplicate_system'] as $case) {
            $db = $this->stockDatabase();
            $snapshot = $this->stockSnapshot($db);
            if ($case === 'changed_stock') {
                $db->exec('UPDATE vattu_thanh_ly_iso SET soluong_conlai = 9');
            } elseif ($case === 'changed_temp') {
                $db->exec('UPDATE vattu_temp_iso SET soluong = 2');
            } elseif ($case === 'duplicate_temp') {
                $db->exec("INSERT INTO vattu_temp_iso VALUES (2, ' 001.002 ', 1, 5)");
            } else {
                $db->exec("INSERT INTO vattu_thanh_ly_iso VALUES (8, '001.002', 1)");
            }
            $before = $db->query('SELECT soluong_conlai FROM vattu_thanh_ly_iso WHERE stt = 7')->fetchColumn();
            $db->beginTransaction();
            try {
                vattuTempCompareApplyStock($db, $snapshot);
                self::fail('Expected stale or duplicate data to be rejected: ' . $case);
            } catch (RuntimeException $e) {
                self::assertStringContainsString('thay đổi hoặc mã bị trùng', $e->getMessage());
            } finally {
                $db->rollBack();
            }
            self::assertSame($before, $db->query('SELECT soluong_conlai FROM vattu_thanh_ly_iso WHERE stt = 7')->fetchColumn());
        }
    }

    public function testRollsBackWhenDatabaseDoesNotStoreTheRequestedQuantity(): void
    {
        $db = $this->stockDatabase();
        $snapshot = $this->stockSnapshot($db);
        $db->exec('CREATE TRIGGER alter_stock AFTER UPDATE ON vattu_thanh_ly_iso BEGIN UPDATE vattu_thanh_ly_iso SET soluong_conlai = 1 WHERE stt = NEW.stt; END');
        $db->beginTransaction();
        try {
            vattuTempCompareApplyStock($db, $snapshot);
            self::fail('Expected an inaccurate stored quantity to be rejected.');
        } catch (RuntimeException $e) {
            self::assertStringContainsString('không được lưu chính xác', $e->getMessage());
        } finally {
            $db->rollBack();
        }
        self::assertSame(5, (int)$db->query('SELECT soluong_conlai FROM vattu_thanh_ly_iso')->fetchColumn());
    }

    public function testManagerFilterMatchesNamesAndExcludesOnlyCk(): void
    {
        self::assertTrue(vattuTempCompareManagerMatches(' CK ', ''));
        self::assertFalse(vattuTempCompareManagerMatches(' ck ', 'exclude_ck'));
        self::assertTrue(vattuTempCompareManagerMatches(null, 'exclude_ck'));
        self::assertTrue(vattuTempCompareManagerMatches('Sang', 'exclude_ck'));
        self::assertTrue(vattuTempCompareManagerMatches(' Sang ', 'name:sang'));
        self::assertFalse(vattuTempCompareManagerMatches('CK', 'name:Sang'));
    }

    public function testExcelExportPreservesCodesNumbersAndAmbiguousNotes(): void
    {
        $tempRows = [
            [
                'mavattu' => '001.002', 'tenvattu' => '=1+2', 'soluong' => 0, 'ton' => 3,
                'ma_loai' => '152100', 'ten_loai' => 'Vật liệu', 'nguoi_quan_ly_sd' => 'Sang',
            ],
            [
                'mavattu' => '003', 'tenvattu' => 'Vật tư', 'soluong' => null, 'ton' => 99,
                'ma_loai' => '152200', 'ten_loai' => 'Vật liệu phụ', 'nguoi_quan_ly_sd' => 'CK',
            ],
        ];
        $existing = [
            ['stt' => 1, 'mavattu' => '001.002', 'soluong_conlai' => 3],
            ['stt' => 2, 'mavattu' => '003', 'soluong_conlai' => null],
            ['stt' => 3, 'mavattu' => '003', 'soluong_conlai' => 4],
        ];
        $results = vattuTempCompareRows($tempRows, $existing);
        $book = vattuTempCompareSpreadsheet($results, ['different' => 'Lệch số lượng', 'ambiguous' => 'Trùng mã']);
        $path = tempnam(sys_get_temp_dir(), 'vattu_compare_');
        self::assertNotFalse($path);
        try {
            (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save($path);
            $loaded = \PhpOffice\PhpSpreadsheet\IOFactory::load($path);
            $sheet = $loaded->getActiveSheet();
            self::assertSame('001.002', $sheet->getCell('B2')->getValue());
            self::assertSame(\PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING, $sheet->getCell('C2')->getDataType());
            self::assertSame('=1+2', $sheet->getCell('C2')->getValue());
            self::assertEquals(0, $sheet->getCell('E2')->getValue());
            self::assertEquals(-3, $sheet->getCell('G2')->getValue());
            self::assertNull($sheet->getCell('E3')->getValue());
            self::assertSame("#2: —, #3: 4.00", $sheet->getCell('I3')->getValue());
            self::assertSame('Người quản lý/SD (Excel)', $sheet->getCell('D1')->getValue());
            self::assertSame('Số lượng Excel', $sheet->getCell('E1')->getValue());
            $loaded->disconnectWorksheets();
        } finally {
            $book->disconnectWorksheets();
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    public function testComparesStockByNormalizedCodeAndReportsMissingOrDuplicateMatches(): void
    {
        $tempRows = [
            ['mavattu' => ' A-1 ', 'soluong' => 5, 'ton' => 9],
            ['mavattu' => 'B-1', 'soluong' => 2, 'ton' => 3],
            ['mavattu' => 'C-1', 'soluong' => null, 'ton' => 5],
            ['mavattu' => '', 'soluong' => 4, 'ton' => 1],
            ['mavattu' => 'D-1', 'soluong' => 1, 'ton' => 1],
            ['mavattu' => 'a-1', 'soluong' => 6, 'ton' => 5],
        ];
        $existingRows = [
            ['stt' => 1, 'mavattu' => 'a-1', 'soluong_conlai' => 5],
            ['stt' => 2, 'mavattu' => 'B-1', 'soluong_conlai' => 3],
            ['stt' => 3, 'mavattu' => 'C-1', 'soluong_conlai' => null],
            ['stt' => 4, 'mavattu' => 'D-1', 'soluong_conlai' => 1],
            ['stt' => 5, 'mavattu' => 'd-1', 'soluong_conlai' => 2],
        ];

        $results = vattuTempCompareRows($tempRows, $existingRows);

        self::assertSame(
            ['equal', 'different', 'missing_stock', 'missing_code', 'ambiguous', 'different'],
            array_column($results, 'status')
        );
        self::assertSame(-1.0, $results[1]['difference']);
        self::assertTrue($results[0]['temp_duplicate']);
        self::assertTrue($results[5]['temp_duplicate']);
        self::assertCount(2, $results[4]['db_matches']);
    }
}
