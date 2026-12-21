<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/import_kehoach_ktkt_2027.php';

use PHPUnit\Framework\TestCase;

final class ImportKeHoachKTKT2027Test extends TestCase
{
    private function database(): PDO
    {
        $db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $db->exec('CREATE TABLE loai_thietbi_iso (id INTEGER PRIMARY KEY, ten_loai TEXT NOT NULL);
            CREATE TABLE thietbihckd_iso (stt INTEGER PRIMARY KEY, mavattu TEXT, tenviettat TEXT, tenthietbi TEXT, somay TEXT, hangsx TEXT, bophansh TEXT, chusohuu TEXT, loaitb TEXT, thoihankd TEXT, ngayktnghiemthu TEXT, tlkt TEXT, danchuan INTEGER);
            CREATE TABLE kehoach_kiemdinh_2026_iso (stt INTEGER, ten_thietbi TEXT, ky_hieu TEXT, hang_sanxuat TEXT, so_may TEXT, thang_thuchien INTEGER, thang_dot2 INTEGER, donvi_thuchien TEXT, ghichu TEXT, nam_kehoach INTEGER)');
        return $db;
    }

    public function testPreviewAndImportPreserveBlankFieldsAndImageOrder(): void
    {
        $db = $this->database();
        $lock = __DIR__ . DIRECTORY_SEPARATOR . 'nonexistent_ktkt_2027_lock.flag';
        $preview = ktkt2027Import($db, false, $lock);
        $this->assertCount(118, $preview['rows']);
        $this->assertSame(4, $preview['summary']['groups_new']);
        $this->assertSame(19, $preview['summary']['triple_months_reduced']);
        $this->assertSame(0, (int)$db->query('SELECT COUNT(*) FROM thietbihckd_iso')->fetchColumn());

        $result = ktkt2027Import($db, true, $lock);
        $this->assertSame($preview['summary'], $result['summary']);
        $this->assertSame(118, $result['summary']['devices_new']);
        $this->assertSame(['', 'LUB 01'], $db->query("SELECT tenviettat, somay FROM thietbihckd_iso WHERE mavattu = 'KTKT-HC27-III-1'")->fetch(PDO::FETCH_NUM));
        $this->assertSame(6, (int)$db->query("SELECT k.thang_thuchien FROM kehoach_kiemdinh_2026_iso k JOIN thietbihckd_iso t ON t.stt = k.stt WHERE t.mavattu = 'KTKT-HC27-I-1' AND k.nam_kehoach = 2027")->fetchColumn());
        $this->assertSame(0, (int)$db->query("SELECT COUNT(*) FROM kehoach_kiemdinh_2026_iso k JOIN thietbihckd_iso t ON t.stt = k.stt WHERE t.mavattu = 'KTKT-HC27-VI-79'")->fetchColumn());
        $this->assertSame(1, (int)$db->query("SELECT COUNT(*) FROM thietbihckd_iso WHERE mavattu = 'KTKT-HC27-VI-78' AND tenviettat = 'CH-RAD-01' AND bophansh = 'KTKT'")->fetchColumn());
        $second = ktkt2027Import($db, true, $lock);
        $this->assertSame(0, $second['summary']['devices_new']);
        $this->assertSame(0, $second['summary']['plans_new']);
        $this->assertSame(118, $second['summary']['devices_existing']);
    }

    public function testRejectLockedPlanAndConflictingImportCode(): void
    {
        $db = $this->database();
        try {
            ktkt2027Import($db, true, __FILE__);
            $this->fail('A locked plan must fail.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('khóa', $e->getMessage());
        }
        $db->exec("INSERT INTO thietbihckd_iso (mavattu, bophansh, loaitb) VALUES ('KTKT-HC27-I-1', 'TV', '1')");
        try {
            ktkt2027Import($db, true, __DIR__ . DIRECTORY_SEPARATOR . 'nonexistent_ktkt_2027_lock.flag');
            $this->fail('A conflicting import code must fail.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('bộ phận hoặc loại khác', $e->getMessage());
        }
        $this->assertSame(0, (int)$db->query('SELECT COUNT(*) FROM loai_thietbi_iso')->fetchColumn());
    }
}
