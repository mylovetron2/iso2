<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/kehoach_nam.php';

use PHPUnit\Framework\TestCase;

final class KeHoachNamYearTest extends TestCase
{
    public function testEquipmentSearchMatchesCodeAndExistingSearchFields(): void
    {
        if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
            $this->markTestSkipped('PDO SQLite is required.');
        }

        $db = new PDO('sqlite::memory:');
        $db->exec('CREATE TABLE equipment (mavattu TEXT, tenthietbi TEXT, somay TEXT, chusohuu TEXT, tenviettat TEXT)');
        $stmt = $db->prepare('INSERT INTO equipment VALUES (?, ?, ?, ?, ?)');
        $stmt->execute(['MATERIAL-42', 'Pressure gauge', 'SERIAL-88', 'OWNER-X', 'WT-M-01']);
        $stmt->execute(['OTHER', 'Other device', 'OTHER', 'OTHER', 'OTHER']);

        foreach (['WT-M-01', 'M-01', '0', 'MATERIAL-42', 'Pressure', 'SERIAL-88', 'OWNER-X'] as $term) {
            [$where, $params] = kehoachEquipmentSearch($term);
            $query = $db->prepare('SELECT t.tenviettat FROM equipment t WHERE ' . $where);
            $query->execute($params);
            $this->assertSame(['WT-M-01'], $query->fetchAll(PDO::FETCH_COLUMN), $term);
        }

        [$where, $params] = kehoachEquipmentSearch("' OR 1=1 --");
        $query = $db->prepare('SELECT t.tenviettat FROM equipment t WHERE ' . $where);
        $query->execute($params);
        $this->assertSame([], $query->fetchAll(PDO::FETCH_COLUMN));
    }

    public function testPrintBoPhanLabelExpandsTeamCodes(): void
    {
        $this->assertSame('Đội Thử vỉa', kehoachPrintBoPhanLabel('TV'));
        $this->assertSame('Đội Kiểm tra khai thác', kehoachPrintBoPhanLabel('KTKT'));
        $this->assertSame('Ban Vật tư-Hậu cần', kehoachPrintBoPhanLabel('PVT'));
        $this->assertSame('Đội Carota Khí', kehoachPrintBoPhanLabel(' khi '));
        $this->assertSame('Đội Địa vật lý Tổng hợp', kehoachPrintBoPhanLabel('ĐVLTH'));
        $this->assertSame('Đội Địa vật lý Tổng hợp', kehoachPrintBoPhanLabel('DVLTH'));
        $this->assertSame('Đội Địa vật lý Tổng hợp', kehoachPrintBoPhanLabel('__dvl_tonghop__'));
        $this->assertSame('Xưởng sữa chữa thiết bị Địa vật lý', kehoachPrintBoPhanLabel('__xdt_xck__'));
        $this->assertSame('CNM', kehoachPrintBoPhanLabel('CNM'));
        $this->assertSame('Kiểm Tra Khai Thác', kehoachPrintBoPhanLabel(''));
    }

    public function testPrintMonthsMarksOnlyPlannedMonthsFromBothRounds(): void
    {
        $this->assertSame([6 => true, 12 => true], kehoachPrintMonths(['6', '12', '6']));
        $this->assertSame([1 => true, 2 => true], kehoachPrintMonths(['1', '2', '', '0', '13']));
        $this->assertSame([], kehoachPrintMonths([]));
    }

    public function testThreeMonthPrintWindowsEndAtEachPlannedMonthWithinTheYear(): void
    {
        $this->assertSame([3 => true, 4 => true, 5 => true], kehoachPrintThreeMonthWindows(['5']));
        $this->assertSame([1 => true], kehoachPrintThreeMonthWindows(['1']));
        $this->assertSame([1 => true, 2 => true], kehoachPrintThreeMonthWindows(['2']));
        $this->assertSame([3 => true, 4 => true, 5 => true, 6 => true, 10 => true, 11 => true, 12 => true],
            kehoachPrintThreeMonthWindows(['5', '6', '12', '5', '0', '13', '']));
        $this->assertSame([], kehoachPrintThreeMonthWindows([]));
    }

    public function testPlannedDevicesKeepMonthsAndUnitAndInspectionFillsUnplannedDevices(): void
    {
        $plans = [
            ['stt' => 1, 'thang_thuchien' => 9, 'thang_dot2' => 3, 'donvi_thuchien' => ''],
            ['stt' => 1, 'thang_thuchien' => 3, 'thang_dot2' => null, 'donvi_thuchien' => 'Đội TH'],
            ['stt' => 2, 'thang_thuchien' => null, 'thang_dot2' => null, 'donvi_thuchien' => 'Đội A'],
            ['stt' => null, 'thang_thuchien' => 5, 'thang_dot2' => null, 'donvi_thuchien' => ''],
        ];
        $inspected = [1 => [11], 2 => [7, 2, 10], 3 => [12], 4 => []];

        $this->assertSame([
            1 => ['thang1' => 3, 'thang2' => 9, 'donvi' => 'Đội TH', 'source' => 'plan'],
            2 => ['thang1' => 2, 'thang2' => 7, 'donvi' => 'Đội A', 'source' => 'inspection'],
            3 => ['thang1' => 12, 'thang2' => null, 'donvi' => '', 'source' => 'inspection'],
        ], kehoachBuildNextYearPlans($plans, $inspected));
    }

    public function testTeamScopeGroupsMergedUnitsAndNormalizesCase(): void
    {
        $this->assertSame(['TH', 'CNC', 'DVLTH', 'ĐVLTH'], kehoachTeamScope(' cnc '));
        $this->assertSame(['TH', 'CNC', 'DVLTH', 'ĐVLTH'], kehoachTeamScope('DVLTH'));
        $this->assertSame(['TH', 'CNC', 'DVLTH', 'ĐVLTH'], kehoachTeamScope('ĐVLTH'));
        $this->assertSame(['XDT'], kehoachTeamScope('xdt'));
        $this->assertSame([], kehoachTeamScope('  '));
    }

    public function testBoPhanListMergesDvlthSpellingsAndFilterMatchesBoth(): void
    {
        $this->assertSame(['CNM', 'ĐVLTH', 'TV'], kehoachNormalizeBoPhanList(['CNM', 'DVLTH', ' ĐVLTH ', '', 'TV']));
        $this->assertSame(['ĐVLTH', 'DVLTH'], kehoachBoPhanMatchValues('ĐVLTH'));
        $this->assertSame(['TV'], kehoachBoPhanMatchValues('TV'));
    }

    public function testResolveYearUsesRequestedValidYearThenLatestPlanYearThenCurrentYear(): void
    {
        $this->assertSame(2027, kehoachResolveYear('2027', [2025, 2026]));
        $this->assertSame(2026, kehoachResolveYear('abc', [2025, 2026]));
        $this->assertSame(2026, kehoachResolveYear('1', [2025, 2026]));
        $this->assertSame((int)date('Y'), kehoachResolveYear(null, []));
    }
}
