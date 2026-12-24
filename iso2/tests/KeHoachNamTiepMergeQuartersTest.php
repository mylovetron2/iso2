<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../controllers/KeHoachBaoDuongNamTiepController.php';

final class KeHoachNamTiepMergeQuartersTest extends TestCase
{
    private PDO $db;
    private KeHoachBaoDuongNamTiepController $controller;

    protected function setUp(): void
    {
        $this->db = new PDO('sqlite::memory:');
        $this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->db->exec("CREATE TABLE ke_hoach_bao_duong_dinh_ky_iso (
                id INTEGER, thietbi_id INTEGER, nam INTEGER, ten_thietbi TEXT, so_serial TEXT,
                qui_1 TEXT, qui_2 TEXT, qui_3 TEXT, qui_4 TEXT,
                donvi_lam_chinh TEXT, donvi_lam_phu TEXT, ghi_chu TEXT, hososcbd_id INTEGER, hososcbd_doi_id INTEGER);
            CREATE TABLE baoduong_dinhky_chitiet_iso (kehoach_id INTEGER);
            INSERT INTO ke_hoach_bao_duong_dinh_ky_iso VALUES
                (10, 5, 2027, 'Trạm 1', 'S1', '', 'TO', '', '', 'KHI', '', '', NULL, NULL),
                (11, 5, 2027, 'Trạm 1', 'S1', '', '', '', 'TP', 'KHI', '', 'ghi chú', NULL, NULL),
                (12, 6, 2027, 'Trạm 2', 'S2', 'TO', '', '', '', 'KHI', '', '', NULL, NULL)");
        $this->controller = (new ReflectionClass(KeHoachBaoDuongNamTiepController::class))->newInstanceWithoutConstructor();
        $parent = new ReflectionClass(KeHoachBaoDuongDinhKyController::class);
        foreach (['db' => $this->db, 'userIsAdmin' => true] as $name => $value) {
            $property = $parent->getProperty($name);
            $property->setAccessible(true);
            $property->setValue($this->controller, $value);
        }
    }

    private function call(string $name, mixed ...$arguments): mixed
    {
        $method = new ReflectionMethod(KeHoachBaoDuongNamTiepController::class, $name);
        $method->setAccessible(true);
        return $method->invoke($this->controller, ...$arguments);
    }

    private function plans(): array
    {
        return $this->db->query('SELECT * FROM ke_hoach_bao_duong_dinh_ky_iso ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
    }

    public function testQuarterRowsOfOneDeviceAreShownOnOneRow(): void
    {
        $merged = $this->call('mergeByDevice', $this->plans(), false);

        self::assertCount(2, $merged);
        self::assertSame(10, (int)$merged[0]['id']);
        self::assertSame([10, 11], $merged[0]['merged_ids']);
        self::assertSame(['', 'TO', '', 'TP'], [$merged[0]['qui_1'], $merged[0]['qui_2'], $merged[0]['qui_3'], $merged[0]['qui_4']]);
        self::assertSame('ghi chú', $merged[0]['ghi_chu']);
    }

    public function testEditingMergesSiblingRowsIntoTheEditedPlan(): void
    {
        $plan = $this->call('consolidateSiblings', $this->plans()[0]);

        self::assertSame('TO', $plan['qui_2']);
        self::assertSame('TP', $plan['qui_4']);
        self::assertSame([10, 12], array_map('intval', array_column($this->plans(), 'id')));
    }

    public function testRowsWithExecutionDetailsAreNeverMerged(): void
    {
        $this->db->exec('INSERT INTO baoduong_dinhky_chitiet_iso VALUES (11)');
        $plans = $this->plans();

        $protected = $this->call('protectedPlanIds', $plans);
        self::assertSame([11 => true], $protected);
        self::assertCount(3, $this->call('mergeByDevice', $plans, false, $protected));

        $plan = $this->call('consolidateSiblings', $plans[0]);
        self::assertSame('', $plan['qui_4']);
        self::assertCount(3, $this->plans());
    }

    public function testRowsCanFollowTemporaryImportOrderBySerial(): void
    {
        $rows = [
            ['ref' => ['so_serial' => 'SN-2'], 'plan' => null],
            ['ref' => ['so_serial' => 'NOT-IN-TEMP'], 'plan' => null],
            ['ref' => ['so_serial' => 'SN-1'], 'plan' => null],
            ['ref' => ['so_serial' => 'SN-2'], 'plan' => null],
        ];

        $sorted = $this->call('sortRowsByTempOrder', $rows, [
            ['stt' => 12, 'so_serial' => 'SN-1'],
            ['stt' => 31, 'so_serial' => 'SN-2'],
            ['stt' => 27, 'so_serial' => 'SN-2'],
        ]);

        self::assertSame(['SN-1', 'SN-2', 'SN-2', 'NOT-IN-TEMP'], array_column(array_column($sorted, 'ref'), 'so_serial'));
        self::assertSame([12, 27, 31, null], array_column($sorted, 'temp_stt'));
    }

    public function testTemporarySttCanBeShownWithoutChangingCurrentRowOrder(): void
    {
        $rows = [
            ['ref' => ['so_serial' => 'SN-2'], 'plan' => null],
            ['ref' => ['so_serial' => 'SN-1'], 'plan' => null],
        ];

        $annotated = $this->call('sortRowsByTempOrder', $rows, [
            ['stt' => 12, 'so_serial' => 'SN-1'],
            ['stt' => 27, 'so_serial' => 'SN-2'],
        ], false);

        self::assertSame(['SN-2', 'SN-1'], array_column(array_column($annotated, 'ref'), 'so_serial'));
        self::assertSame([27, 12], array_column($annotated, 'temp_stt'));
    }

    public function testRepeatedSerialPrefersTheRowWithTheSameName(): void
    {
        $rows = [['ref' => null, 'plan' => ['so_serial' => '1002', 'ten_thietbi' => 'МТМ']]];
        $annotated = $this->call('sortRowsByTempOrder', $rows, [
            ['stt' => 10, 'so_serial' => '1002', 'ten_thietbi' => 'GR'],
            ['stt' => 309, 'so_serial' => '1002', 'ten_thietbi' => 'мтм'],
        ], false);

        self::assertSame([309], array_column($annotated, 'temp_stt'));
    }

    public function testTemporarySttUsesPlanSerialBeforeReferenceSerial(): void
    {
        $rows = [
            ['ref' => ['so_serial' => 'OLD'], 'plan' => ['so_serial' => ' new ']],
            ['ref' => ['so_serial' => 'REF'], 'plan' => ['so_serial' => ' ']],
        ];
        $annotated = $this->call('sortRowsByTempOrder', $rows, [
            ['stt' => 5, 'so_serial' => 'NEW'],
            ['stt' => 5, 'so_serial' => 'REF'],
            ['stt' => 7, 'so_serial' => 'OLD'],
        ], false);

        self::assertSame([5, 5], array_column($annotated, 'temp_stt'));
    }
}
