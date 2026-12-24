<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../includes/bddk_th_2027_sync.php';

final class BddkTh2027SyncTest extends TestCase
{
    private function database(): PDO
    {
        $db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $db->exec("CREATE TABLE import_temp_bddk (
            id INTEGER PRIMARY KEY, stt INTEGER, ten_thietbi TEXT, so_serial TEXT, nam_sx TEXT,
            donvi_lam_chinh TEXT, donvi_lam_phu TEXT, qui_1 TEXT, qui_2 TEXT, qui_3 TEXT, qui_4 TEXT, ghi_chu TEXT
        );
        CREATE TABLE thietbi_iso (
            stt INTEGER PRIMARY KEY, mavt TEXT, tenvt TEXT, somay TEXT, model TEXT, homay TEXT, dienap TEXT,
            thongtincb TEXT, loaidau TEXT, mucdau TEXT, madv TEXT, bdtime INTEGER, ngayktsd TEXT, tlkt TEXT, hosomay TEXT, mamay TEXT
        );
        CREATE TABLE ke_hoach_bao_duong_dinh_ky_iso (
            id INTEGER PRIMARY KEY, thietbi_id INTEGER, nam INTEGER, ten_thietbi TEXT, so_serial TEXT, nhomsc TEXT,
            qui_1 TEXT, qui_2 TEXT, qui_3 TEXT, qui_4 TEXT, donvi_lam_chinh TEXT, donvi_lam_phu TEXT, ghi_chu TEXT,
            created_by TEXT, qui_1_hoantat INTEGER, qui_2_hoantat INTEGER, qui_3_hoantat INTEGER, qui_4_hoantat INTEGER,
            hososcbd_id INTEGER, hososcbd_doi_id INTEGER
        );
        CREATE TABLE baoduong_dinhky_chitiet_iso (kehoach_id INTEGER);
        INSERT INTO thietbi_iso (stt, mavt, tenvt, somay, model, madv) VALUES
            (1, 'A', 'Thiết bị A', 'S1', '', 'TH'),
            (2, 'B', 'Thiết bị B', 'S2', '', 'CNC'),
            (3, 'C', 'Thiết bị C', 'S3', '', 'TH'),
            (4, 'D', 'Thiết bị D', 'S4', '', 'TV');
        INSERT INTO ke_hoach_bao_duong_dinh_ky_iso
            (id, thietbi_id, nam, ten_thietbi, so_serial, qui_1, qui_2, qui_3, qui_4)
            VALUES (1, 1, 2027, 'Thiết bị A', 'S1', 'TP', 'TO', '', ''),
                   (2, 2, 2026, 'Thiết bị B', 'S2', 'TO', '', '', ''),
                   (3, 3, 2027, 'Thiết bị C', 'S3', 'TO', '', '', '');
        INSERT INTO baoduong_dinhky_chitiet_iso VALUES (3);
        INSERT INTO import_temp_bddk VALUES
            (1, 1, 'Thiết bị A', 'S1', '2011', 'Xưởng', 'TH', '', '', 'TO', '', ''),
            (2, 2, 'Thiết bị B', 'S2', '2012', 'Xưởng', 'TH', 'TO', '', '', '', 'note'),
            (3, 3, 'Thiết bị mới', 'S5', '2013', 'Xưởng', 'TH', '', 'TP', '', '', ''),
            (4, 4, 'Thiết bị C', 'S3', '', '', '', 'TP', '', '', '', ''),
            (5, 5, 'Thiết bị D', 'S4', '', '', '', 'TO', '', '', '', ''),
            (6, 6, 'Trùng', 'S6', '', '', '', 'TO', '', '', '', ''),
            (7, 7, 'Trùng', 'S6', '', '', '', 'TO', '', '', '', '')");
        return $db;
    }

    public function testPreviewApplyAndRepeatAreSafe(): void
    {
        $db = $this->database();
        $preview = bddkTh2027Sync($db);
        self::assertSame(['update' => 1, 'plan_new' => 1, 'device_new' => 1, 'skip' => 4], $preview['summary']);
        self::assertSame(4, (int)$db->query('SELECT COUNT(*) FROM thietbi_iso')->fetchColumn());
        self::assertSame('TP', $db->query('SELECT qui_1 FROM ke_hoach_bao_duong_dinh_ky_iso WHERE id = 1')->fetchColumn());

        $applied = bddkTh2027Sync($db, $preview['token']);
        self::assertSame($preview['summary'], $applied['summary']);
        self::assertSame(['', '', 'TO', ''], $db->query('SELECT qui_1, qui_2, qui_3, qui_4 FROM ke_hoach_bao_duong_dinh_ky_iso WHERE id = 1')->fetch(PDO::FETCH_NUM));
        self::assertSame(1, (int)$db->query("SELECT COUNT(*) FROM ke_hoach_bao_duong_dinh_ky_iso WHERE thietbi_id = 2 AND nam = 2027")->fetchColumn());
        self::assertSame(1, (int)$db->query("SELECT COUNT(*) FROM thietbi_iso t JOIN ke_hoach_bao_duong_dinh_ky_iso k ON k.thietbi_id = t.stt WHERE t.somay = 'S5' AND t.madv = 'TH' AND k.nam = 2027 AND k.qui_2 = 'TP'")->fetchColumn());
        self::assertSame('TO', $db->query('SELECT qui_1 FROM ke_hoach_bao_duong_dinh_ky_iso WHERE id = 3')->fetchColumn());
        $again = bddkTh2027Sync($db);
        self::assertSame(['update' => 3, 'plan_new' => 0, 'device_new' => 0, 'skip' => 4], $again['summary']);
        bddkTh2027Sync($db, $again['token']);
        self::assertSame(5, (int)$db->query('SELECT COUNT(*) FROM thietbi_iso')->fetchColumn());
        self::assertSame(5, (int)$db->query('SELECT COUNT(*) FROM ke_hoach_bao_duong_dinh_ky_iso')->fetchColumn());
    }

    public function testChangedDataRejectsConfirmationWithoutWriting(): void
    {
        $db = $this->database();
        $preview = bddkTh2027Sync($db);
        $db->exec("UPDATE import_temp_bddk SET qui_1 = 'TP' WHERE id = 1");
        try {
            bddkTh2027Sync($db, $preview['token']);
            self::fail('Mã xem trước cũ phải bị từ chối.');
        } catch (RuntimeException $e) {
            self::assertStringContainsString('thay đổi', $e->getMessage());
        }
        self::assertSame(4, (int)$db->query('SELECT COUNT(*) FROM thietbi_iso')->fetchColumn());
        self::assertSame('TP', $db->query('SELECT qui_1 FROM ke_hoach_bao_duong_dinh_ky_iso WHERE id = 1')->fetchColumn());
    }

    public function testWriteFailureRollsBackEarlierUpdates(): void
    {
        $db = $this->database();
        $preview = bddkTh2027Sync($db);
        $db->exec("CREATE TRIGGER reject_device BEFORE INSERT ON thietbi_iso BEGIN SELECT RAISE(ABORT, 'rejected'); END");
        try {
            bddkTh2027Sync($db, $preview['token']);
            self::fail('Lỗi ghi phải làm rollback.');
        } catch (PDOException $e) {
            self::assertStringContainsString('rejected', $e->getMessage());
        }
        self::assertSame(['TP', 'TO', '', ''], $db->query('SELECT qui_1, qui_2, qui_3, qui_4 FROM ke_hoach_bao_duong_dinh_ky_iso WHERE id = 1')->fetch(PDO::FETCH_NUM));
        self::assertSame(0, (int)$db->query('SELECT COUNT(*) FROM ke_hoach_bao_duong_dinh_ky_iso WHERE thietbi_id = 2 AND nam = 2027')->fetchColumn());
    }

    public function testHiddenReferenceSerialAndInvalidRowsAreSkipped(): void
    {
        $db = $this->database();
        $db->exec("INSERT INTO ke_hoach_bao_duong_dinh_ky_iso
            (id, thietbi_id, nam, ten_thietbi, so_serial) VALUES (9, 2, 2026, 'Thiết bị B', 'S2-OLD');
            INSERT INTO import_temp_bddk VALUES
            (8, 8, 'Thiết bị B cũ', 'S2-OLD', '', '', '', 'TO', '', '', '', ''),
            (9, NULL, 'Thiếu STT', 'S7', '', '', '', 'TO', '', '', '', ''),
            (10, 10, 'Sai quý', 'S8', '', '', '', '??', '', '', '', '')");

        $preview = bddkTh2027Sync($db);
        $reasons = array_column($preview['rows'], 'reason', 'stt');
        self::assertSame('', $reasons[2]);
        self::assertStringContainsString('không khớp dòng kế hoạch', $reasons[8]);
        self::assertStringContainsString('Thiếu STT', $reasons['']);
        self::assertStringContainsString('Ký hiệu quý', $reasons[10]);
        bddkTh2027Sync($db, $preview['token']);
        self::assertSame(1, (int)$db->query('SELECT COUNT(*) FROM ke_hoach_bao_duong_dinh_ky_iso WHERE thietbi_id = 2 AND nam = 2027')->fetchColumn());
    }

    public function testRepeatedSttUpdatesAndCreatesDistinctSerials(): void
    {
        $db = $this->database();
        $db->exec('UPDATE import_temp_bddk SET stt = 1 WHERE id IN (2, 3)');

        $preview = bddkTh2027Sync($db);
        $rows = array_column($preview['rows'], null, 'so_serial');
        self::assertSame('update', $rows['S1']['action']);
        self::assertSame('plan_new', $rows['S2']['action']);
        self::assertSame('device_new', $rows['S5']['action']);
        self::assertSame('skip', $rows['S6']['action']);
        self::assertStringContainsString('S/N trùng', $rows['S6']['reason']);

        bddkTh2027Sync($db, $preview['token']);
        self::assertSame('TO', $db->query('SELECT qui_3 FROM ke_hoach_bao_duong_dinh_ky_iso WHERE id = 1')->fetchColumn());
        self::assertSame(1, (int)$db->query("SELECT COUNT(*) FROM ke_hoach_bao_duong_dinh_ky_iso WHERE thietbi_id = 2 AND nam = 2027")->fetchColumn());
        self::assertSame(1, (int)$db->query("SELECT COUNT(*) FROM thietbi_iso WHERE somay = 'S5'")->fetchColumn());
    }

    public function testPlanSerialTakesPrecedenceAndEmptyPlanSerialUsesReference(): void
    {
        $db = $this->database();
        $db->exec("INSERT INTO ke_hoach_bao_duong_dinh_ky_iso
            (id, thietbi_id, nam, ten_thietbi, so_serial) VALUES (9, 1, 2026, 'Thiết bị A', 'OLD-S1');
            INSERT INTO import_temp_bddk VALUES
            (8, 8, 'Thiết bị A cũ', 'OLD-S1', '', '', '', 'TO', '', '', '', '')");

        $preview = bddkTh2027Sync($db);
        $rows = array_column($preview['rows'], null, 'so_serial');
        self::assertSame('update', $rows['S1']['action']);
        self::assertSame('skip', $rows['OLD-S1']['action']);
        self::assertStringContainsString('không khớp dòng kế hoạch', $rows['OLD-S1']['reason']);

        $db->exec("UPDATE ke_hoach_bao_duong_dinh_ky_iso SET so_serial = '' WHERE id = 1");
        $preview = bddkTh2027Sync($db);
        $rows = array_column($preview['rows'], null, 'so_serial');
        self::assertSame('skip', $rows['S1']['action']);
        self::assertSame('update', $rows['OLD-S1']['action']);
        bddkTh2027Sync($db, $preview['token']);
        self::assertSame('TO', $db->query('SELECT qui_1 FROM ke_hoach_bao_duong_dinh_ky_iso WHERE id = 1')->fetchColumn());
    }

    public function testRepeatedSerialUpdatesListRowByNameAndAddsTheRest(): void
    {
        $db = $this->database();
        $db->exec("INSERT INTO import_temp_bddk VALUES (8, 0, 'Máy khác', 'S1', '', '', '', 'TP', '', '', '', '')");

        $preview = bddkTh2027Sync($db);
        $rows = array_column($preview['rows'], null, 'ten_thietbi');
        self::assertSame(1, (int)$rows['Thiết bị A']['plan_id']);
        self::assertSame('update', $rows['Thiết bị A']['action']);
        self::assertSame('device_new', $rows['Máy khác']['action']);
        self::assertStringContainsString('S/N trùng', $rows['Máy khác']['note']);
        bddkTh2027Sync($db, $preview['token']);

        $again = array_column(bddkTh2027Sync($db)['rows'], null, 'ten_thietbi');
        self::assertSame('update', $again['Máy khác']['action']);
        self::assertSame(1, (int)$again['Thiết bị A']['plan_id']);
    }

    public function testListRowWinsOverOtherDevicesSharingItsSerial(): void
    {
        $db = $this->database();
        $db->exec("INSERT INTO thietbi_iso (stt, mavt, tenvt, somay, model, madv) VALUES
                (5, 'GR', 'GR', 'S1', '', 'TH'), (6, 'CCL', 'CCL', 'S1', '', 'TV');
            INSERT INTO ke_hoach_bao_duong_dinh_ky_iso (id, thietbi_id, nam, ten_thietbi, so_serial)
                VALUES (9, 6, 2027, 'CCL', 'S1')");

        $preview = bddkTh2027Sync($db);
        $rows = array_column($preview['rows'], null, 'so_serial');
        self::assertSame('update', $rows['S1']['action']);
        self::assertSame(1, (int)$rows['S1']['plan_id']);
        self::assertSame('Thiết bị A', $rows['S1']['ten_ghep']);
    }

    public function testSharedSerialPicksTheSameRowAsTheList(): void
    {
        $db = $this->database();
        $db->exec("INSERT INTO thietbi_iso (stt, mavt, tenvt, somay, model, madv) VALUES (5, 'AA', 'AA', 'S1', '', 'TH');
            INSERT INTO ke_hoach_bao_duong_dinh_ky_iso (id, thietbi_id, nam, ten_thietbi, so_serial)
                VALUES (9, 5, 2027, 'AA', 'S1')");

        $rows = array_column(bddkTh2027Sync($db)['rows'], null, 'so_serial');
        self::assertSame(1, (int)$rows['S1']['plan_id']);

        // Không dòng nào trùng tên: 'AA' đứng trước trong danh sách nên nhận STT.
        $db->exec("UPDATE import_temp_bddk SET ten_thietbi = 'Tên khác' WHERE id = 1");
        $rows = array_column(bddkTh2027Sync($db)['rows'], null, 'so_serial');
        self::assertSame(9, (int)$rows['S1']['plan_id']);
    }

    public function testSerialMissingFromListIsAddedDespiteOtherEquipment(): void
    {
        $db = $this->database();
        $db->exec("INSERT INTO thietbi_iso (stt, mavt, tenvt, somay, model, madv) VALUES
                (5, 'GR', 'GR', 'S8', '', 'TV'),
                (6, 'GR', 'GR', 'S9', '', 'TH'), (7, 'MTM', 'МТМ (TP7V)', 'S9', '', 'TH');
            INSERT INTO import_temp_bddk VALUES
                (8, 8, 'МТМ (TP7V)', 'S8', '', '', '', 'TO', '', '', '', ''),
                (9, 9, 'мтм (tp7v)', 'S9', '', '', '', 'TO', '', '', '', '')");

        $rows = array_column(bddkTh2027Sync($db)['rows'], null, 'so_serial');

        self::assertSame('device_new', $rows['S8']['action']);
        self::assertStringContainsString('khác tên', $rows['S8']['note']);
        self::assertSame('plan_new', $rows['S9']['action']);
        self::assertSame(7, (int)$rows['S9']['device_id']);
    }

    public function testMatchesVisiblePlanSerialWhenDeviceSerialDiffers(): void
    {
        $db = $this->database();
        $db->exec("UPDATE ke_hoach_bao_duong_dinh_ky_iso SET so_serial = 'PLAN-S1' WHERE id = 1;
            UPDATE import_temp_bddk SET so_serial = 'PLAN-S1' WHERE id = 1;
            INSERT INTO import_temp_bddk VALUES
            (8, 8, 'Thiết bị A cũ', 'S1', '', '', '', 'TO', '', '', '', '')");

        $preview = bddkTh2027Sync($db);
        $rows = array_column($preview['rows'], null, 'so_serial');
        self::assertSame('update', $rows['PLAN-S1']['action']);
        self::assertSame('skip', $rows['S1']['action']);
        bddkTh2027Sync($db, $preview['token']);
        self::assertSame('TO', $db->query('SELECT qui_3 FROM ke_hoach_bao_duong_dinh_ky_iso WHERE id = 1')->fetchColumn());
    }

    public function testSnapshotPreservesInvalidBytesAndDetectsTheirChanges(): void
    {
        $db = $this->database();
        $db->exec("UPDATE thietbi_iso SET thongtincb = CAST(X'FF' AS TEXT) WHERE stt = 4");
        $preview = bddkTh2027Sync($db);
        self::assertSame(1, $preview['summary']['device_new']);
        $db->exec("UPDATE thietbi_iso SET thongtincb = CAST(X'FE' AS TEXT) WHERE stt = 4");
        try {
            bddkTh2027Sync($db, $preview['token']);
            self::fail('Thay đổi byte không hợp lệ phải làm mã xem trước hết hiệu lực.');
        } catch (RuntimeException $e) {
            self::assertStringContainsString('thay đổi', $e->getMessage());
        }
        self::assertSame('TP', $db->query('SELECT qui_1 FROM ke_hoach_bao_duong_dinh_ky_iso WHERE id = 1')->fetchColumn());
        $newPreview = bddkTh2027Sync($db);
        bddkTh2027Sync($db, $newPreview['token']);
        self::assertSame('TO', $db->query('SELECT qui_3 FROM ke_hoach_bao_duong_dinh_ky_iso WHERE id = 1')->fetchColumn());
    }

    public function testInvalidSourceAndExistingQuarterAreSkipped(): void
    {
        $db = $this->database();
        $db->exec("UPDATE import_temp_bddk SET ghi_chu = CAST(X'FF' AS TEXT) WHERE id = 1;
            UPDATE ke_hoach_bao_duong_dinh_ky_iso SET qui_2 = CAST(X'FE' AS TEXT) WHERE id = 3");
        $preview = bddkTh2027Sync($db);
        $rows = array_column($preview['rows'], null, 'stt');
        self::assertSame('skip', $rows[1]['action']);
        self::assertStringContainsString('ghi_chu', $rows[1]['reason']);
        self::assertSame('skip', $rows[4]['action']);
        self::assertStringContainsString('quý 2', $rows[4]['reason']);
        bddkTh2027Sync($db, $preview['token']);
        self::assertSame('TP', $db->query('SELECT qui_1 FROM ke_hoach_bao_duong_dinh_ky_iso WHERE id = 1')->fetchColumn());
    }

    public function testInvalidDeviceSerialBlocksAmbiguousMatching(): void
    {
        $db = $this->database();
        $db->exec("UPDATE thietbi_iso SET somay = CAST(X'FF' AS TEXT) WHERE stt = 4");
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('S/N của thiết bị ID 4 không phải UTF-8');
        bddkTh2027Sync($db);
    }

    public function testInvalidStagingSerialIsSkipped(): void
    {
        $db = $this->database();
        $db->exec("UPDATE import_temp_bddk SET so_serial = CAST(X'FF' AS TEXT) WHERE id = 1");
        $preview = bddkTh2027Sync($db);
        $rows = array_column($preview['rows'], null, 'stt');
        self::assertSame('skip', $rows[1]['action']);
        self::assertStringContainsString('cột so_serial', $rows[1]['reason']);
        bddkTh2027Sync($db, $preview['token']);
        self::assertSame('TP', $db->query('SELECT qui_1 FROM ke_hoach_bao_duong_dinh_ky_iso WHERE id = 1')->fetchColumn());
    }
}
