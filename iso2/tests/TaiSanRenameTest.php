<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/tai_san_rename.php';

use PHPUnit\Framework\TestCase;

final class TaiSanRenameTest extends TestCase
{
    private PDO $db;

    protected function setUp(): void
    {
        $this->db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $this->db->exec('CREATE TABLE tai_san_iso (id INTEGER PRIMARY KEY, ma_tai_san TEXT, ten_tai_san TEXT, ghi_chu TEXT, ghichu2 TEXT)');
    }

    public function testSplitsLeadingCodeAndKeepsRestOfNameIntact(): void
    {
        $name = '09B0101400004 - Kho chứa cáp 1 tầng - Одноэтаж.склад для хранения геоф.кабеля(стен 10cm)';

        self::assertSame(
            ['code' => '09B0101400004', 'name' => 'Kho chứa cáp 1 tầng - Одноэтаж.склад для хранения геоф.кабеля(стен 10cm)'],
            taiSanSplitName($name)
        );
        self::assertSame('Khu giếng chuẩn АКС - - Стандартная скважина АКЦ', taiSanSplitName('09A0200100002 - Khu giếng chuẩn АКС - - Стандартная скважина АКЦ')['name']);
    }

    public function testNamesWithoutCodeAreNotSplit(): void
    {
        self::assertNull(taiSanSplitName('Kho - Xưởng cơ khí'));
        self::assertNull(taiSanSplitName('Búa đồng 1Kg'));
        self::assertNull(taiSanSplitName('09B0101400004 -'));
    }

    public function testPlanAndApplyOnlyTouchTaisanRowsWithoutNote2AndAreRepeatable(): void
    {
        $this->db->exec("INSERT INTO tai_san_iso (id, ma_tai_san, ten_tai_san, ghi_chu, ghichu2) VALUES
            (1, 'A', '09B01 - Kho cáp', 'TAISAN', NULL),
            (2, 'B', 'Búa đồng', 'TAISAN', NULL),
            (3, 'C', '09B02 - Đã xử lý', 'TAISAN', '09B02'),
            (4, 'D', '09B03 - Không phải TAISAN', 'CCDC_WAITING', NULL)");

        $plan = taiSanRenamePlan($this->db);
        self::assertSame(3, $plan['total']);
        self::assertCount(1, $plan['changes']);
        self::assertCount(2, $plan['skipped']);

        self::assertSame(1, taiSanRenameApply($this->db, $plan['changes']));
        $rows = $this->db->query('SELECT id, ten_tai_san, ghichu2 FROM tai_san_iso ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
        self::assertSame(['Kho cáp', '09B01'], [$rows[0]['ten_tai_san'], $rows[0]['ghichu2']]);
        self::assertSame('09B03 - Không phải TAISAN', $rows[3]['ten_tai_san']);

        self::assertSame([], taiSanRenamePlan($this->db)['changes']);
    }
}
