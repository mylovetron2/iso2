<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/import_kehoach_tv_2027.php';

use PHPUnit\Framework\TestCase;

final class ImportKeHoachThuVia2027Test extends TestCase
{
    private function database(): PDO
    {
        $db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $db->exec('CREATE TABLE loai_thietbi_iso (id INTEGER PRIMARY KEY, ten_loai TEXT NOT NULL);
            CREATE TABLE thietbihckd_iso (stt INTEGER PRIMARY KEY, mavattu TEXT, tenviettat TEXT, tenthietbi TEXT, somay TEXT, hangsx TEXT, bophansh TEXT, chusohuu TEXT, loaitb TEXT, thoihankd TEXT, ngayktnghiemthu TEXT, tlkt TEXT, danchuan INTEGER);
            CREATE TABLE kehoach_kiemdinh_2026_iso (stt INTEGER, ten_thietbi TEXT, ky_hieu TEXT, hang_sanxuat TEXT, so_may TEXT, thang_thuchien INTEGER, thang_dot2 INTEGER, donvi_thuchien TEXT, ghichu TEXT, nam_kehoach INTEGER)');
        return $db;
    }

    public function testPreviewAndRepeatImportPreserveExistingPlan(): void
    {
        $db = $this->database();
        $lock = __DIR__ . DIRECTORY_SEPARATOR . 'nonexistent_tv_2027_lock.flag';
        $db->exec("INSERT INTO loai_thietbi_iso VALUES (10, 'Thiết Bị Áp Lực')");
        $preview = tv2027Import($db, false, $lock);
        $this->assertSame(180, count($preview['rows']));
        $this->assertSame(2, $preview['summary']['groups_new']);
        $this->assertSame(0, (int)$db->query('SELECT COUNT(*) FROM thietbihckd_iso')->fetchColumn());
        $this->assertSame(1, (int)$db->query('SELECT COUNT(*) FROM loai_thietbi_iso')->fetchColumn());

        $first = tv2027Import($db, true, $lock);
        $this->assertSame($preview['summary'], $first['summary']);
        $this->assertSame(180, $first['summary']['devices_new']);
        $this->assertSame(0, (int)$db->query("SELECT COUNT(*) FROM kehoach_kiemdinh_2026_iso k JOIN thietbihckd_iso t ON t.stt = k.stt WHERE t.mavattu = 'TV-HC27-C-09'")->fetchColumn());
        $this->assertSame(2, (int)$db->query("SELECT COUNT(*) FROM thietbihckd_iso WHERE mavattu IN ('TV-HC27-C-70', 'TV-HC27-C-71') AND tenviettat = 'WT-FB-02.1'")->fetchColumn());
        $this->assertSame(2, (int)$db->query("SELECT COUNT(*) FROM thietbihckd_iso WHERE tenviettat = 'WT-SFE-01'")->fetchColumn());
        $this->assertSame(1, (int)$db->query("SELECT COUNT(*) FROM kehoach_kiemdinh_2026_iso k JOIN thietbihckd_iso t ON t.stt = k.stt WHERE t.mavattu = 'TV-HC27-B-01' AND k.thang_thuchien = 7 AND k.thang_dot2 = 8 AND k.nam_kehoach = 2027")->fetchColumn());
        $this->assertSame(1, (int)$db->query("SELECT COUNT(*) FROM kehoach_kiemdinh_2026_iso k JOIN thietbihckd_iso t ON t.stt = k.stt WHERE t.mavattu = 'TV-HC27-C-01' AND k.thang_thuchien = 1 AND k.thang_dot2 = 7")->fetchColumn());
        $this->assertSame(0, (int)$db->query("SELECT COUNT(*) FROM kehoach_kiemdinh_2026_iso k JOIN thietbihckd_iso t ON t.stt = k.stt WHERE t.mavattu = 'TV-HC27-A-02.1'")->fetchColumn());
        $db->exec("UPDATE kehoach_kiemdinh_2026_iso SET thang_thuchien = 12 WHERE stt = (SELECT stt FROM thietbihckd_iso WHERE mavattu = 'TV-HC27-C-01')");

        $second = tv2027Import($db, true, $lock);
        $this->assertSame(0, $second['summary']['devices_new']);
        $this->assertSame(0, $second['summary']['plans_new']);
        $this->assertSame(12, (int)$db->query("SELECT thang_thuchien FROM kehoach_kiemdinh_2026_iso WHERE stt = (SELECT stt FROM thietbihckd_iso WHERE mavattu = 'TV-HC27-C-01')")->fetchColumn());
    }

    public function testLockedYearAndConflictingMarkerDoNotWrite(): void
    {
        $db = $this->database();
        try {
            tv2027Import($db, true, __FILE__);
            $this->fail('A locked year must fail.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('khóa', $e->getMessage());
        }
        $db->exec("INSERT INTO thietbihckd_iso (mavattu, bophansh, loaitb) VALUES ('TV-HC27-A-01', 'OTHER', '1')");
        try {
            tv2027Import($db, true, __DIR__ . DIRECTORY_SEPARATOR . 'nonexistent_tv_2027_lock.flag');
            $this->fail('A conflicting marker must fail.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('bộ phận hoặc loại khác', $e->getMessage());
        }
        $this->assertSame(0, (int)$db->query('SELECT COUNT(*) FROM loai_thietbi_iso')->fetchColumn());
        $this->assertSame(1, (int)$db->query('SELECT COUNT(*) FROM thietbihckd_iso')->fetchColumn());
    }

    public function testEmptyFieldsAndExistingGeneratedValues(): void
    {
        $db = $this->database();
        $lock = __DIR__ . DIRECTORY_SEPARATOR . 'nonexistent_tv_2027_lock.flag';
        tv2027Import($db, true, $lock);
        $device = "SELECT stt FROM thietbihckd_iso WHERE mavattu = 'TV-HC27-B-14'";
        $this->assertSame(['', ''], $db->query("SELECT tenviettat, somay FROM thietbihckd_iso WHERE stt = ($device)")->fetch(PDO::FETCH_NUM));
        $this->assertSame(['', ''], $db->query("SELECT ky_hieu, so_may FROM kehoach_kiemdinh_2026_iso WHERE stt = ($device) AND nam_kehoach = 2027")->fetch(PDO::FETCH_NUM));

        $db->exec("UPDATE thietbihckd_iso SET tenviettat = 'TV-HC27-B-14', somay = 'SỬA THỦ CÔNG' WHERE stt = ($device);
            UPDATE kehoach_kiemdinh_2026_iso SET ky_hieu = 'TV-HC27-B-14', so_may = 'TV-HC27-B-14', thang_thuchien = 12 WHERE stt = ($device) AND nam_kehoach = 2027;
            INSERT INTO kehoach_kiemdinh_2026_iso (stt, ky_hieu, so_may, nam_kehoach) VALUES (($device), 'TV-HC27-B-14', 'TV-HC27-B-14', 2028);
            UPDATE thietbihckd_iso SET tenviettat = 'TV-HC27-A-01' WHERE mavattu = 'TV-HC27-A-01'");
        $preview = tv2027Import($db, false, $lock);
        $this->assertSame(1, $preview['summary']['device_fields_cleared']);
        $this->assertSame(2, $preview['summary']['plan_fields_cleared']);
        $this->assertSame('TV-HC27-B-14', $db->query("SELECT tenviettat FROM thietbihckd_iso WHERE stt = ($device)")->fetchColumn());

        $result = tv2027Import($db, true, $lock);
        $this->assertSame($preview['summary'], $result['summary']);
        $this->assertSame(['', 'SỬA THỦ CÔNG'], $db->query("SELECT tenviettat, somay FROM thietbihckd_iso WHERE stt = ($device)")->fetch(PDO::FETCH_NUM));
        $plan = $db->query("SELECT ky_hieu, so_may, thang_thuchien FROM kehoach_kiemdinh_2026_iso WHERE stt = ($device) AND nam_kehoach = 2027")->fetch(PDO::FETCH_NUM);
        $this->assertSame(['', ''], array_slice($plan, 0, 2));
        $this->assertSame(12, (int)$plan[2]);
        $this->assertSame(['TV-HC27-B-14', 'TV-HC27-B-14'], $db->query("SELECT ky_hieu, so_may FROM kehoach_kiemdinh_2026_iso WHERE stt = ($device) AND nam_kehoach = 2028")->fetch(PDO::FETCH_NUM));
        $this->assertSame('TV-HC27-A-01', $db->query("SELECT tenviettat FROM thietbihckd_iso WHERE mavattu = 'TV-HC27-A-01'")->fetchColumn());
        $again = tv2027Import($db, true, $lock);
        $this->assertSame(0, $again['summary']['device_fields_cleared']);
        $this->assertSame(0, $again['summary']['plan_fields_cleared']);
    }

    public function testMissingImportDependencyReportsDeploymentError(): void
    {
        $directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'tv-import-test-' . bin2hex(random_bytes(8));
        mkdir($directory);
        mkdir($directory . DIRECTORY_SEPARATOR . 'config');
        $script = $directory . DIRECTORY_SEPARATOR . 'import.php';
        $config = $directory . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'database.php';
        try {
            copy(__DIR__ . '/../import_kehoach_thuvia_2027.php', $script);
            file_put_contents($config, "<?php\n");
            $output = [];
            $status = 0;
            exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($script) . ' 2>&1', $output, $status);
            $this->assertSame(1, $status);
            $this->assertStringContainsString('includes/import_kehoach_tv_2027.php', implode("\n", $output));
        } finally {
            if (is_file($script)) {
                unlink($script);
            }
            if (is_file($config)) {
                unlink($config);
            }
            rmdir($directory . DIRECTORY_SEPARATOR . 'config');
            rmdir($directory);
        }
    }
}
