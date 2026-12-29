<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/import_kehoach_xsctbdvl_2027.php';

use PHPUnit\Framework\TestCase;

final class ImportKeHoachXSCTBDVL2027Test extends TestCase
{
    public function testImportsForXckAndMovesEarlierImportWithoutDuplicates(): void
    {
        $db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $db->exec("CREATE TABLE loai_thietbi_iso (id INTEGER PRIMARY KEY, ten_loai TEXT NOT NULL);
            INSERT INTO loai_thietbi_iso VALUES (10, 'Thiết Bị Áp Lực');
            CREATE TABLE thietbihckd_iso (stt INTEGER PRIMARY KEY, mavattu TEXT, tenviettat TEXT, tenthietbi TEXT, somay TEXT,
                hangsx TEXT, bophansh TEXT, chusohuu TEXT, loaitb TEXT, thoihankd TEXT, ngayktnghiemthu TEXT, tlkt TEXT, danchuan INTEGER);
            CREATE TABLE kehoach_kiemdinh_2026_iso (stt INTEGER, ten_thietbi TEXT, ky_hieu TEXT, hang_sanxuat TEXT, so_may TEXT,
                thang_thuchien INTEGER, thang_dot2 INTEGER, donvi_thuchien TEXT, ghichu TEXT, nam_kehoach INTEGER);
            INSERT INTO thietbihckd_iso (stt, mavattu, tenviettat, tenthietbi, somay, bophansh) VALUES
                (1, 'A', '', 'Máy nén cũ', 'CP-02/ ATK-CP-02', 'XSCTBĐVL'),
                (2, 'B', 'ĐVL-TĐ-01', 'Cầu trục cũ', '', 'XSCTBĐVL'),
                (3, 'C', 'ATK-CP-06', 'Của đội khác', '', 'KTKT'),
                (4, 'XSCT-HC27-3', 'ATK-CP-08', 'Đã nạp lần trước', '', 'XSCTBĐVL');
            INSERT INTO kehoach_kiemdinh_2026_iso (stt, thang_thuchien, ghichu, nam_kehoach) VALUES
                (2, 7, 'Mã vật tư: B - Chủ sở hữu: XSCTBĐVL', 2027),
                (4, 11, 'Mã import: XSCT-HC27-3 - Chủ sở hữu: XSCTBĐVL - LT', 2027)");
        $lock = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'missing_xsct_lock_' . bin2hex(random_bytes(8));
        $count = static fn(string $table): int => (int)$db->query("SELECT COUNT(*) FROM $table")->fetchColumn();
        $expected = ['groups_new' => 1, 'devices_new' => 24, 'devices_existing' => 3, 'devices_updated' => 3,
            'plans_new' => 25, 'plans_existing' => 2, 'skipped' => 0];

        self::assertSame($expected, xsctbdvl2027Import($db, false, $lock)['summary']);
        self::assertSame([4, 2], [$count('thietbihckd_iso'), $count('kehoach_kiemdinh_2026_iso')]);

        self::assertSame($expected, xsctbdvl2027Import($db, true, $lock)['summary']);
        self::assertSame([28, 27], [$count('thietbihckd_iso'), $count('kehoach_kiemdinh_2026_iso')]);
        self::assertEquals(['XCK', 'ATK-CP-06', '10', 11, 12, 'KĐ/ ĐVL'], $db->query(
            "SELECT t.bophansh, t.tenviettat, t.loaitb, k.thang_thuchien, k.thang_dot2, k.donvi_thuchien
             FROM thietbihckd_iso t JOIN kehoach_kiemdinh_2026_iso k ON k.stt = t.stt WHERE t.mavattu = 'XSCT-HC27-2'"
        )->fetch(PDO::FETCH_NUM));
        self::assertSame(['KTKT'], $db->query("SELECT bophansh FROM thietbihckd_iso WHERE bophansh <> 'XCK'")
            ->fetchAll(PDO::FETCH_COLUMN));
        self::assertSame(0, (int)$db->query("SELECT COUNT(*) FROM kehoach_kiemdinh_2026_iso WHERE ghichu LIKE '%XSCTBĐVL%'")
            ->fetchColumn());

        $again = xsctbdvl2027Import($db, true, $lock)['summary'];
        self::assertSame([0, 27, 0, 0, 27], [$again['devices_new'], $again['devices_existing'], $again['devices_updated'],
            $again['plans_new'], $again['plans_existing']]);
        self::assertSame([28, 27], [$count('thietbihckd_iso'), $count('kehoach_kiemdinh_2026_iso')]);
    }
}
