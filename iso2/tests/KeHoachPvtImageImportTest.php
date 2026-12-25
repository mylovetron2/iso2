<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/ActivityLogger.php';
require_once __DIR__ . '/../includes/kehoach_pvt_images.php';

use PHPUnit\Framework\TestCase;

final class KeHoachPvtImageImportTest extends TestCase
{
    private function database(): PDO
    {
        $db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $db->exec("CREATE TABLE loai_thietbi_iso (id INTEGER PRIMARY KEY, ten_loai TEXT NOT NULL);
            INSERT INTO loai_thietbi_iso VALUES
                (19, 'Container vận chuyển vật liệu nổ'),
                (20, 'Container vận chuyển súng bắn mìn'),
                (21, 'Thiết bị nâng trong kho'),
                (22, 'Thiết bị nghiêm ngặt ATVSLĐ');
            CREATE TABLE thietbihckd_iso (
                stt INTEGER PRIMARY KEY AUTOINCREMENT, mavattu TEXT, tenviettat TEXT, tenthietbi TEXT, somay TEXT,
                hangsx TEXT, bophansh TEXT, chusohuu TEXT, loaitb TEXT, thoihankd TEXT, ngayktnghiemthu TEXT,
                tlkt TEXT, danchuan INTEGER
            );
            CREATE TABLE kehoach_kiemdinh_2026_iso (
                stt INTEGER, ten_thietbi TEXT, ky_hieu TEXT, hang_sanxuat TEXT, so_may TEXT, thang_thuchien INTEGER,
                thang_dot2 INTEGER, donvi_thuchien TEXT, ghichu TEXT, nam_kehoach INTEGER
            );
            CREATE TABLE activity_logs (
                user_id INTEGER, username TEXT, table_name TEXT, action TEXT, record_id INTEGER,
                old_data TEXT, new_data TEXT, ip_address TEXT, user_agent TEXT
            )");
        return $db;
    }

    public function testContainsAllRowsInImageFilenameOrder(): void
    {
        $rows = keHoachPvtImageRows();
        self::assertCount(45, $rows);
        self::assertSame([17, 18, 6, 4], array_values(array_count_values(array_column($rows, 'section'))));
        self::assertSame(['I. KIỂM ĐỊNH CONTAINER VẬN CHUYỂN VẬT LIỆU NỔ', '1', 'EXP - 03', 12],
            [$rows[0]['section'], $rows[0]['stt'], $rows[0]['ky_hieu'], $rows[0]['month']]);
        self::assertSame(['II. KIỂM ĐỊNH CONTAINER VẬN CHUYỂN SÚNG BẮN MÌN', '18', 'TECH-CON-18', 11],
            [$rows[34]['section'], $rows[34]['stt'], $rows[34]['ky_hieu'], $rows[34]['month']]);
        self::assertSame(['IV. KIỂM ĐỊNH THIẾT BỊ NGHIÊM NGẶT ATVSLĐ', '4', 'ĐVL-TĐ-08', 8],
            [$rows[44]['section'], $rows[44]['stt'], $rows[44]['ky_hieu'], $rows[44]['month']]);
        self::assertSame(['19', '20', '21', '22'], [
            $rows[0]['loaitb'], $rows[17]['loaitb'], $rows[35]['loaitb'], $rows[41]['loaitb'],
        ]);
    }

    public function testImportCreatesAndThenUpdatesTheSamePvtDevices(): void
    {
        $_SESSION['user_id'] = 1;
        $db = $this->database();
        $logger = new ActivityLogger($db);
        $lockFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'missing_pvt_lock_' . bin2hex(random_bytes(8));

        $first = keHoachPvtImport2027($db, $logger, $lockFile);
        self::assertSame(['devices_new' => 45, 'devices_updated' => 0, 'plans_written' => 45], $first);
        self::assertSame(45, (int)$db->query('SELECT COUNT(*) FROM thietbihckd_iso')->fetchColumn());
        self::assertSame(45, (int)$db->query('SELECT COUNT(*) FROM kehoach_kiemdinh_2026_iso')->fetchColumn());
        self::assertSame(
            ['PVT', 'Ban VTHC', '19', 'VN', 'KĐ', '12', '2027'],
            $db->query("SELECT t.bophansh, t.chusohuu, t.loaitb, t.hangsx, k.donvi_thuchien, k.thang_thuchien, k.nam_kehoach
                FROM thietbihckd_iso t JOIN kehoach_kiemdinh_2026_iso k ON k.stt = t.stt
                WHERE t.mavattu = 'PVT-HC27-I-1'")->fetch(PDO::FETCH_NUM)
        );
        self::assertSame('20', $db->query("SELECT loaitb FROM thietbihckd_iso WHERE mavattu = 'PVT-HC27-II-1'")->fetchColumn());
        self::assertSame('21', $db->query("SELECT loaitb FROM thietbihckd_iso WHERE mavattu = 'PVT-HC27-III-1'")->fetchColumn());
        self::assertSame('22', $db->query("SELECT loaitb FROM thietbihckd_iso WHERE mavattu = 'PVT-HC27-IV-1'")->fetchColumn());

        $second = keHoachPvtImport2027($db, $logger, $lockFile);
        self::assertSame(['devices_new' => 0, 'devices_updated' => 45, 'plans_written' => 45], $second);
        self::assertSame(45, (int)$db->query('SELECT COUNT(*) FROM thietbihckd_iso')->fetchColumn());
        self::assertSame(45, (int)$db->query('SELECT COUNT(*) FROM kehoach_kiemdinh_2026_iso')->fetchColumn());
    }

    public function testRejectsMissingImageTypeAndLockedPlan(): void
    {
        $_SESSION['user_id'] = 1;
        $db = $this->database();
        $logger = new ActivityLogger($db);
        $db->exec('DELETE FROM loai_thietbi_iso WHERE id = 20');
        try {
            keHoachPvtImport2027($db, $logger, sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'missing_pvt_lock');
            self::fail('An image type absent from loai_thietbi_iso must be rejected.');
        } catch (RuntimeException $e) {
            self::assertStringContainsString('ID 20', $e->getMessage());
        }
        try {
            keHoachPvtImport2027($db, $logger, __FILE__);
            self::fail('A locked plan must be rejected.');
        } catch (RuntimeException $e) {
            self::assertStringContainsString('đang bị khóa', $e->getMessage());
        }
        self::assertSame(0, (int)$db->query('SELECT COUNT(*) FROM thietbihckd_iso')->fetchColumn());
    }

    public function testDatabaseFailureRollsBackTheFullImageImport(): void
    {
        $_SESSION['user_id'] = 1;
        $db = $this->database();
        $db->exec("CREATE TRIGGER fail_pvt_section_three BEFORE INSERT ON thietbihckd_iso
            WHEN NEW.mavattu = 'PVT-HC27-III-1'
            BEGIN SELECT RAISE(ABORT, 'test failure'); END");

        try {
            keHoachPvtImport2027(
                $db,
                new ActivityLogger($db),
                sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'missing_pvt_lock_' . bin2hex(random_bytes(8))
            );
            self::fail('A database failure must abort the full import.');
        } catch (PDOException $e) {
            self::assertStringContainsString('test failure', $e->getMessage());
        }
        self::assertSame(0, (int)$db->query('SELECT COUNT(*) FROM thietbihckd_iso')->fetchColumn());
        self::assertSame(0, (int)$db->query('SELECT COUNT(*) FROM kehoach_kiemdinh_2026_iso')->fetchColumn());
        self::assertSame(0, (int)$db->query('SELECT COUNT(*) FROM activity_logs')->fetchColumn());
    }
}
