<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/kh_tam_hckd.php';

use PHPUnit\Framework\TestCase;

final class KhTamHckdTest extends TestCase
{
    private function database(): PDO
    {
        $db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $months = implode(', ', array_map(static fn(int $m): string => "t$m INTEGER", range(1, 12)));
        $db->exec("PRAGMA foreign_keys = ON;
            CREATE TABLE kh_tam_file (id INTEGER PRIMARY KEY AUTOINCREMENT, loai TEXT, nam INTEGER, don_vi TEXT,
                phien_ban INTEGER, trang_thai TEXT DEFAULT 'nhap', ten_file TEXT, nguoi_nhap TEXT);
            CREATE TABLE kh_tam_hieuchuan (id INTEGER PRIMARY KEY, file_id INTEGER REFERENCES kh_tam_file (id) ON DELETE CASCADE,
                dong_excel INTEGER, nhom TEXT, stt TEXT, ten_thietbi TEXT, ky_hieu TEXT, so_may TEXT, hang_sx TEXT,
                noi_thuc_hien TEXT, $months, chu_so_huu TEXT, may_id INTEGER)");
        return $db;
    }

    public function testKtktDataSurvivesSaveAndReload(): void
    {
        $db = $this->database();
        $rows = khTamDocDuLieu(KH_TAM_KTKT_DU_LIEU);
        $this->assertSame([11, 14, 13, 23, 4, 80, 8], array_values(array_count_values(array_column($rows, 'nhom'))));

        khTamLuu($db, 2027, 'KTKT', $rows, 'admin');
        $this->assertSame($rows, khTamDocDuLieu(khTamVanBan($db, (int)khTamBanMoiNhat($db, 2027, 'KTKT')['id'])));
    }

    public function testResaveReplacesDraftKeepsSignedVersionAndLinks(): void
    {
        $db = $this->database();
        $rows = khTamDocDuLieu("1|Container||C1|VN|KĐ|1\n2|Container||C1|VN|KĐ|2");

        $this->assertSame(1, khTamLuu($db, 2027, 'KTKT', $rows, 'a'));
        $db->exec("UPDATE kh_tam_hieuchuan SET may_id = 7 WHERE stt = '2'");
        $this->assertSame(1, khTamLuu($db, 2027, 'KTKT', $rows, 'a'));
        $this->assertSame(2, (int)$db->query('SELECT COUNT(*) FROM kh_tam_hieuchuan')->fetchColumn());

        $this->assertTrue(khTamTrinhKy($db, 2027, 'KTKT'));
        $this->assertFalse(khTamTrinhKy($db, 2027, 'KTKT'));
        $this->assertSame(2, khTamLuu($db, 2027, 'KTKT', $rows, 'a'));
        $this->assertSame(4, (int)$db->query('SELECT COUNT(*) FROM kh_tam_hieuchuan')->fetchColumn());
        $links = $db->query('SELECT may_id FROM kh_tam_hieuchuan ORDER BY file_id, dong_excel')->fetchAll(PDO::FETCH_COLUMN);
        $this->assertEquals([null, 7, null, 7], $links);
    }

    public function testInvalidLinesAreRejected(): void
    {
        foreach (['1|Máy|||||13', '1|Máy|||||a', '1||||||1', '1|Máy|1'] as $line) {
            try {
                khTamDocDuLieu($line);
                $this->fail("Phải từ chối: $line");
            } catch (RuntimeException $e) {
                $this->assertStringStartsWith('Dòng 1', $e->getMessage());
            }
        }
    }
}
