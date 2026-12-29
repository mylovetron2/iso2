<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/kehoach_doi_tam.php';

use PHPUnit\Framework\TestCase;

final class KeHoachDoiTamTest extends TestCase
{
    public function testTeamScopeSelectsStagedUnit(): void
    {
        self::assertSame('KTKT', keHoachDoiTamDonVi(['KTKT'], 'ĐVLTH'));
        self::assertSame('KTKT', keHoachDoiTamDonVi(null, ' ktkt '));
        self::assertSame('ĐVLTH', keHoachDoiTamDonVi(['TH', 'CNC', 'DVLTH', 'ĐVLTH'], 'KTKT'));
        foreach (['ĐVLTH', 'đvlth', 'DVLTH', '__dvl_tonghop__'] as $chon) {
            self::assertSame('ĐVLTH', keHoachDoiTamDonVi(null, $chon));
        }
        self::assertNull(keHoachDoiTamDonVi(['TV'], 'KTKT'));
        self::assertNull(keHoachDoiTamDonVi(null, ''));
    }

    public function testUsesLatestNonCancelledKtkt2027VersionAndAllMonths(): void
    {
        $db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $months = implode(', ', array_map(static fn(int $m): string => "t$m INTEGER DEFAULT 0", range(1, 12)));
        $db->exec("CREATE TABLE kh_tam_file (id INTEGER PRIMARY KEY, loai TEXT, nam INTEGER, don_vi TEXT, phien_ban INTEGER, trang_thai TEXT);
            CREATE TABLE kh_tam_hieuchuan (id INTEGER PRIMARY KEY, file_id INTEGER, dong_excel INTEGER, stt TEXT, nhom TEXT,
                ten_thietbi TEXT, ky_hieu TEXT, so_may TEXT, hang_sx TEXT, noi_thuc_hien TEXT, $months, chu_so_huu TEXT, ghi_chu TEXT, may_id INTEGER);
            INSERT INTO kh_tam_file VALUES
                (1, 'HCKD', 2027, 'KTKT', 1, 'da_trinh_ky'), (2, 'HCKD', 2027, 'KTKT', 2, 'nhap'),
                (3, 'HCKD', 2027, 'KTKT', 3, 'huy'), (4, 'HCKD', 2027, 'TV', 9, 'nhap'),
                (5, 'BDDK', 2027, 'KTKT', 9, 'nhap'), (6, 'HCKD', 2026, 'KTKT', 9, 'nhap');
            INSERT INTO kh_tam_hieuchuan (id, file_id, dong_excel, ten_thietbi, t1, t6, t12) VALUES
                (1, 1, 1, 'Bản cũ', 1, 0, 0), (2, 2, 2, 'Máy hai', 1, 1, 1),
                (3, 2, 1, 'Máy một', 0, 1, 0), (4, 3, 1, 'Đã hủy', 1, 0, 0)");
        $result = keHoachDoiTamTai($db, 'KTKT');
        self::assertSame(2, (int)$result['file']['phien_ban']);
        self::assertSame(['Máy một', 'Máy hai'], array_column($result['rows'], 'ten_thietbi'));
        self::assertSame(['t1' => 1, 't6' => 1, 't12' => 1], array_map('intval', array_intersect_key($result['rows'][1], array_flip(['t1', 't6', 't12']))));

        $db->exec("DELETE FROM kh_tam_file WHERE don_vi = 'KTKT' AND nam = 2027 AND loai = 'HCKD'");
        self::assertSame(['file' => false, 'rows' => []], keHoachDoiTamTai($db, 'KTKT'));
    }

    public function testSortsStagedRowsByEarliestPlannedQuarterAndKeepsStableOrder(): void
    {
        $rows = [
            ['stt' => '1', 't7' => 1],
            ['stt' => '2'],
            ['stt' => '3', 't4' => 1],
            ['stt' => '4', 't2' => 1],
            ['stt' => '5', 't3' => 1],
            ['stt' => '6', 't12' => 1],
        ];

        self::assertSame(['4', '5', '3', '1', '6', '2'], array_column(keHoachDoiTamSapXepQuy($rows), 'stt'));
    }

    public function testSortsQuartersWithinEachExistingGroupWithoutReorderingGroups(): void
    {
        $rows = [
            ['stt' => 'A-Q3', 'nhom' => 'A', 't7' => 1],
            ['stt' => 'A-none', 'nhom' => 'A'],
            ['stt' => 'B-Q2', 'nhom' => 'B', 't4' => 1],
            ['stt' => 'B-Q1', 'nhom' => 'B', 't2' => 1],
        ];

        self::assertSame(['A-Q3', 'A-none', 'B-Q1', 'B-Q2'], array_column(keHoachDoiTamSapXepQuy($rows), 'stt'));
    }
}
