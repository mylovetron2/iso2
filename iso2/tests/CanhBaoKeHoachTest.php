<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/canh_bao_kehoach.php';
require_once __DIR__ . '/../controllers/KeHoachBaoDuongDinhKyController.php';

use PHPUnit\Framework\TestCase;

final class CanhBaoKeHoachTest extends TestCase
{
    public function testSettingsUnitsAndValuesAreLimitedToTheUsersDepartment(): void
    {
        $db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $db->exec("CREATE TABLE users (stt INTEGER, madv TEXT);
            CREATE TABLE donvi_iso (madv TEXT);
            CREATE TABLE thietbi_iso (madv TEXT);
            CREATE TABLE thietbihckd_iso (bophansh TEXT);
            CREATE TABLE canh_bao_kehoach_caidat_iso (bo_phan TEXT, so_ngay INTEGER);
            INSERT INTO users VALUES (1, ' TV '), (2, 'ĐVLTH'), (3, ''), (4, 'CNC');
            INSERT INTO donvi_iso VALUES ('TV'), ('KTKT'), ('DVLTH'), ('CNC'), ('TH');
            INSERT INTO canh_bao_kehoach_caidat_iso VALUES ('TV', 7), ('KTKT', 45), ('DVLTH', 12)");
        $this->assertSame(['TV' => 'TV'], canhBaoBoPhanCaiDat($db, false, 1));
        $this->assertSame(['DVLTH' => 'ĐVLTH'], canhBaoBoPhanCaiDat($db, false, 2));
        $this->assertSame([], canhBaoBoPhanCaiDat($db, false, 3));
        $this->assertSame([], canhBaoBoPhanCaiDat($db, false, 999));
        $this->assertSame(['CNC' => 'CNC'], canhBaoBoPhanCaiDat($db, false, 4));
        $this->assertSame(['CNC' => 'CNC', 'DVLTH' => 'ĐVLTH', 'KTKT' => 'KTKT', 'TH' => 'TH', 'TV' => 'TV'], canhBaoBoPhanCaiDat($db, true, 1));
        $this->assertSame(['TV' => 7], canhBaoTaiCaiDat($db, 'TV'));
        $this->assertSame(['DVLTH' => 12], canhBaoTaiCaiDat($db, 'ĐVLTH'));
    }

    public function testFiltersDefaultTo2027AndAllowAllYears(): void
    {
        $this->assertSame(['nam' => 2027, 'trangthai' => ''], canhBaoDocBoLoc([]));
        $this->assertSame(['nam' => null, 'trangthai' => 'qua_han'], canhBaoDocBoLoc(['nam' => '', 'trangthai' => 'qua_han']));
        $this->assertSame(['nam' => 2026, 'trangthai' => 'sap_den'], canhBaoDocBoLoc(['nam' => '2026', 'trangthai' => 'sap_den']));
    }

    /**
     * @dataProvider invalidFilters
     */
    public function testInvalidFiltersAreRejected(array $query): void
    {
        $this->expectException(InvalidArgumentException::class);
        canhBaoDocBoLoc($query);
    }

    public function invalidFilters(): array
    {
        return [
            [['nam' => '0']],
            [['nam' => '10000']],
            [['nam' => ['2027']]],
            [['trangthai' => 'unknown']],
        ];
    }

    public function testFiltersCombineYearAndStatusIncludingToday(): void
    {
        $today = new DateTimeImmutable('2027-01-01');
        $alerts = [
            ['ten' => 'previous', 'ngay' => new DateTimeImmutable('2026-12-01')],
            ['ten' => 'today', 'ngay' => new DateTimeImmutable('2027-01-01')],
            ['ten' => 'future', 'ngay' => new DateTimeImmutable('2027-02-01')],
        ];
        $this->assertSame(['today', 'future'], array_column(canhBaoLocDanhSach($alerts, 2027, '', $today), 'ten'));
        $this->assertSame(['previous'], array_column(canhBaoLocDanhSach($alerts, null, 'qua_han', $today), 'ten'));
        $this->assertSame(['today', 'future'], array_column(canhBaoLocDanhSach($alerts, 2027, 'sap_den', $today), 'ten'));
        $this->assertSame([], canhBaoLocDanhSach($alerts, 2027, 'qua_han', $today));
    }

    public function testMaintenanceReminderUsesSameDepartmentScopeAsMaintenancePage(): void
    {
        $class = new ReflectionClass(KeHoachBaoDuongDinhKyController::class);
        $controller = $class->newInstanceWithoutConstructor();
        $admin = $class->getProperty('userIsAdmin');
        $unit = $class->getProperty('userMadv');
        $admin->setAccessible(true);
        $unit->setAccessible(true);

        $admin->setValue($controller, false);
        $unit->setValue($controller, 'CNC');
        $this->assertSame(['TH', 'CNC', 'DVLTH'], $controller->getCanhBaoPhamVi());
        $unit->setValue($controller, 'KTKT');
        $this->assertSame(['KTKT'], $controller->getCanhBaoPhamVi());
        $unit->setValue($controller, '');
        $this->assertSame([], $controller->getCanhBaoPhamVi());
        $admin->setValue($controller, true);
        $this->assertNull($controller->getCanhBaoPhamVi());
    }

    public function testMaintenanceUsesUnitDaysQuarterStartAndCompletionAcrossYears(): void
    {
        $rows = [
            ['nam' => 2026, 'ten' => 'A', 'serial' => '1', 'bo_phan' => 'TV',
             'qui_1' => 'TO', 'qui_2' => 'TO', 'qui_3' => 'TO', 'qui_4' => '',
             'qui_1_hoantat' => 0, 'qui_2_hoantat' => 1, 'qui_3_hoantat' => 0, 'qui_4_hoantat' => 0],
            ['nam' => 2027, 'ten' => 'B', 'serial' => '2', 'bo_phan' => 'KTKT',
             'qui_1' => 'TO', 'qui_2' => '', 'qui_3' => '', 'qui_4' => '',
             'qui_1_hoantat' => 0],
        ];
        $settings = ['TV' => 30, 'KTKT' => 31];
        $alerts = canhBaoTaoDanhSach($rows, $settings, 'baoduong', new DateTimeImmutable('2026-06-01'));
        $this->assertSame(['Quý 1/2026', 'Quý 3/2026'], array_column($alerts, 'ky'));
        $this->assertSame('2026-07-01', $alerts[1]['ngay']->format('Y-m-d'));
        $alerts = canhBaoTaoDanhSach($rows, $settings, 'baoduong', new DateTimeImmutable('2026-12-01'));
        $this->assertContains('Quý 1/2027', array_column($alerts, 'ky'));
        $this->assertSame(30, canhBaoSoNgay([], 'unknown'));
        $this->assertSame(12, canhBaoSoNgay(['DVLTH' => 12], 'ĐVLTH'));
    }

    public function testInspectionMatchesEachMonthAndDeduplicatesPlans(): void
    {
        $row = ['device_id' => 7, 'nam' => 2026, 'ten' => 'A', 'serial' => '1', 'bo_phan' => 'TV',
            'thang_thuchien' => 3, 'thang_dot2' => 6, 'thang_da_thuc_hien' => '3,5'];
        $alerts = canhBaoTaoDanhSach([$row, $row], ['TV' => 0], 'kiemdinh', new DateTimeImmutable('2026-05-31'));
        $this->assertSame([], $alerts);
        $alerts = canhBaoTaoDanhSach([$row, $row], ['TV' => 1], 'kiemdinh', new DateTimeImmutable('2026-05-31'));
        $this->assertSame(['Tháng 6/2026'], array_column($alerts, 'ky'));
        $this->assertSame('2026-06-01', $alerts[0]['ngay']->format('Y-m-d'));
        $row['thang_da_thuc_hien'] = '3,6';
        $this->assertSame([], canhBaoTaoDanhSach([$row], [], 'kiemdinh', new DateTimeImmutable('2026-12-01')));
    }

    public function testDatabaseQueriesRespectScopeAndMatchInspectionToMonthAndYear(): void
    {
        $db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $db->sqliteCreateFunction('YEAR', static fn($date) => (int)substr($date, 0, 4));
        $db->sqliteCreateFunction('MONTH', static fn($date) => (int)substr($date, 5, 2));
        $db->exec('CREATE TABLE canh_bao_kehoach_caidat_iso (bo_phan TEXT, so_ngay INTEGER);
            CREATE TABLE thietbi_iso (stt INTEGER, madv TEXT);
            CREATE TABLE ke_hoach_bao_duong_dinh_ky_iso (nam INTEGER, ten_thietbi TEXT, so_serial TEXT, thietbi_id INTEGER,
                qui_1 TEXT, qui_2 TEXT, qui_3 TEXT, qui_4 TEXT, qui_1_hoantat INTEGER, qui_2_hoantat INTEGER, qui_3_hoantat INTEGER, qui_4_hoantat INTEGER);
            CREATE TABLE thietbihckd_iso (stt INTEGER, tenthietbi TEXT, somay TEXT, bophansh TEXT, mavattu TEXT);
            CREATE TABLE kehoach_kiemdinh_2026_iso (stt INTEGER, nam_kehoach INTEGER, thang_thuchien INTEGER, thang_dot2 INTEGER);
            CREATE TABLE hosohckd_iso (thietbi_stt INTEGER, tenmay TEXT, ngayhc TEXT);
            INSERT INTO thietbi_iso VALUES (1, "TV"), (2, "KTKT");
            INSERT INTO ke_hoach_bao_duong_dinh_ky_iso VALUES
                (2020, "A", "1", 1, "TO", "", "", "", 0, 0, 0, 0),
                (2020, "B", "2", 2, "TO", "", "", "", 0, 0, 0, 0);
            INSERT INTO thietbihckd_iso VALUES (1, "A", "1", "TV", "M1"), (2, "B", "2", "KTKT", "M2");
            INSERT INTO kehoach_kiemdinh_2026_iso VALUES (1, 2020, 1, 2), (2, 2020, 1, NULL);
            INSERT INTO hosohckd_iso VALUES (1, NULL, "2020-01-15"), (1, NULL, "2019-02-15")');
        $this->assertSame(['A'], array_column(canhBaoTaiDanhSach($db, 'baoduong', ['TV']), 'ten'));
        $this->assertCount(2, canhBaoTaiDanhSach($db, 'baoduong', null));
        $this->assertSame([], canhBaoTaiDanhSach($db, 'baoduong', []));
        $alerts = canhBaoTaiDanhSach($db, 'kiemdinh', ['TV']);
        $this->assertSame(['Tháng 2/2020'], array_column($alerts, 'ky'));
        $this->assertSame(['A'], array_column($alerts, 'ten'));

        $canhBaoLoai = 'kiemdinh';
        $canhBaoPhamVi = ['TV'];
        $canhBaoHomNay = new DateTimeImmutable('2020-01-02');
        $canhBaoBoLoc = ['nam' => 2020, 'trangthai' => 'sap_den'];
        ob_start();
        require __DIR__ . '/../views/layouts/canh_bao_kehoach.php';
        $html = ob_get_clean();
        $this->assertStringContainsString('Tháng 2/2020', $html);
        $this->assertStringNotContainsString('Tháng 1/2020', $html);

        $canhBaoBoLoc['nam'] = 2027;
        ob_start();
        require __DIR__ . '/../views/layouts/canh_bao_kehoach.php';
        $html = ob_get_clean();
        $this->assertStringNotContainsString('Tháng 2/2020', $html);
        $this->assertStringContainsString('Không có cảnh báo phù hợp', $html);
    }
}
