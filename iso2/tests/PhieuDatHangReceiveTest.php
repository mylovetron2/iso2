<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/phieu_dat_hang_receive.php';

use PHPUnit\Framework\TestCase;

final class PhieuDatHangReceiveTest extends TestCase
{
    private function database(): PDO
    {
        $db = new PDO('sqlite::memory:');
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $db->exec('CREATE TABLE phieu_dat_hang (id INTEGER PRIMARY KEY, trang_thai TEXT, nha_cung_cap TEXT, so_hd_ncc TEXT, nguoi_nhan_hang INTEGER, ngay_nhan_hang TEXT, nguoi_nhap_kho INTEGER, ngay_nhap_kho TEXT)');
        $db->exec('CREATE TABLE phieu_dat_hang_chi_tiet (id INTEGER PRIMARY KEY, phieu_id INTEGER, vattu_stt INTEGER, so_luong_dat NUMERIC, so_luong_nhan NUMERIC, don_gia NUMERIC)');
        $db->exec('CREATE TABLE vattu_thanh_ly_iso (stt INTEGER PRIMARY KEY, soluong_conlai NUMERIC, dongia NUMERIC, sohd TEXT)');
        $db->exec('CREATE TABLE lich_su_nhap_kho (phieu_dat_hang_id INTEGER, phieu_chi_tiet_id INTEGER, vattu_stt INTEGER, so_luong NUMERIC, so_luong_truoc NUMERIC, so_luong_sau NUMERIC, nguoi_nhap INTEGER, vi_tri_kho TEXT, ghi_chu TEXT)');
        $db->exec("INSERT INTO phieu_dat_hang (id, trang_thai, so_hd_ncc) VALUES (29, 'ordered', NULL)");
        $db->exec("INSERT INTO vattu_thanh_ly_iso VALUES (1, 10, 50, 'HD-CU'), (2, 20, 75, 'HD-KHAC')");
        $db->exec('INSERT INTO phieu_dat_hang_chi_tiet VALUES (10, 29, 1, 1, 0, 100), (11, 29, 1, 2, 0, 125), (12, 29, 2, 3, 0, 200)');
        return $db;
    }

    private function stockedDatabase(): PDO
    {
        $db = $this->database();
        $db->exec('ALTER TABLE phieu_dat_hang ADD COLUMN ghi_chu TEXT');
        $db->exec('ALTER TABLE vattu_thanh_ly_iso ADD COLUMN mavattu TEXT');
        phieuDatHangReceive($db, 29, [10, 11, 12], [1, 2, 3], 7, '', '', null, null);
        return $db;
    }

    public function testCancellingStockedOrderReversesStockOnlyOnce(): void
    {
        $db = $this->stockedDatabase();

        phieuDatHangCancelStocked($db, 29, 'Nhập nhầm');

        self::assertEquals([10, 20], $db->query('SELECT soluong_conlai FROM vattu_thanh_ly_iso ORDER BY stt')->fetchAll(PDO::FETCH_COLUMN));
        $order = $db->query('SELECT trang_thai, ghi_chu FROM phieu_dat_hang WHERE id = 29')->fetch(PDO::FETCH_ASSOC);
        self::assertSame('cancelled', $order['trang_thai']);
        self::assertSame('[HỦY] Nhập nhầm', $order['ghi_chu']);

        $this->expectException(InvalidArgumentException::class);
        phieuDatHangCancelStocked($db, 29, 'Lần hai');
    }

    public function testCancellingIsBlockedWhenStockWasAlreadyUsed(): void
    {
        $db = $this->stockedDatabase();
        $db->exec('UPDATE vattu_thanh_ly_iso SET soluong_conlai = 2 WHERE stt = 2');

        try {
            phieuDatHangCancelStocked($db, 29, 'Nhập nhầm');
            self::fail('Expected insufficient stock to block cancellation');
        } catch (InvalidArgumentException $e) {
            self::assertStringContainsString('không đủ', $e->getMessage());
        }
        self::assertEquals([13, 2], $db->query('SELECT soluong_conlai FROM vattu_thanh_ly_iso ORDER BY stt')->fetchAll(PDO::FETCH_COLUMN));
        self::assertSame('stocked', $db->query('SELECT trang_thai FROM phieu_dat_hang WHERE id = 29')->fetchColumn());
    }

    public function testReceivedRowsUpdateStockPriceAndContractInDisplayOrder(): void
    {
        $db = $this->database();
        $result = phieuDatHangReceive($db, 29, [11, 10, 12], [2, 1, 0], 7, 'NCC', 'HD-MOI', null, null);

        $first = $db->query('SELECT * FROM vattu_thanh_ly_iso WHERE stt = 1')->fetch(PDO::FETCH_ASSOC);
        $second = $db->query('SELECT * FROM vattu_thanh_ly_iso WHERE stt = 2')->fetch(PDO::FETCH_ASSOC);
        self::assertEquals(13, $first['soluong_conlai']);
        self::assertEquals(125, $first['dongia']);
        self::assertSame('HD-MOI', $first['sohd']);
        self::assertEquals(20, $second['soluong_conlai']);
        self::assertEquals(75, $second['dongia']);
        self::assertSame('HD-KHAC', $second['sohd']);
        self::assertEquals(3, $result['received']);
        self::assertEquals(6, $result['ordered']);
        self::assertSame('partial_received', $db->query('SELECT trang_thai FROM phieu_dat_hang WHERE id = 29')->fetchColumn());
        self::assertSame(2, (int)$db->query('SELECT COUNT(*) FROM lich_su_nhap_kho')->fetchColumn());
    }

    public function testZeroOrMissingPriceAndEmptyContractPreserveMaterialValues(): void
    {
        $db = $this->database();
        $db->exec('UPDATE phieu_dat_hang_chi_tiet SET don_gia = 0 WHERE id = 10');
        $db->exec('UPDATE phieu_dat_hang_chi_tiet SET don_gia = NULL WHERE id = 12');

        phieuDatHangReceive($db, 29, [10, 12], [1, 3], 7, '', '', null, null);

        $materials = $db->query('SELECT dongia, sohd FROM vattu_thanh_ly_iso ORDER BY stt')->fetchAll(PDO::FETCH_ASSOC);
        self::assertEquals(50, $materials[0]['dongia']);
        self::assertSame('HD-CU', $materials[0]['sohd']);
        self::assertEquals(75, $materials[1]['dongia']);
        self::assertSame('HD-KHAC', $materials[1]['sohd']);
    }

    public function testExistingOrderContractAppliesWhenInputIsBlank(): void
    {
        $db = $this->database();
        $db->exec("UPDATE phieu_dat_hang SET so_hd_ncc = 'HD-PHIEU' WHERE id = 29");
        phieuDatHangReceive($db, 29, [10], [1], 7, '', '', null, null);
        self::assertSame('HD-PHIEU', $db->query('SELECT sohd FROM vattu_thanh_ly_iso WHERE stt = 1')->fetchColumn());
    }

    public function testZeroPriceOnLastReceivedRowDoesNotOverwritePriorPrice(): void
    {
        $db = $this->database();
        $db->exec('UPDATE phieu_dat_hang_chi_tiet SET don_gia = 0 WHERE id = 11');
        phieuDatHangReceive($db, 29, [10, 11], [1, 2], 7, '', '', null, null);
        self::assertEquals(100, $db->query('SELECT dongia FROM vattu_thanh_ly_iso WHERE stt = 1')->fetchColumn());
        self::assertSame('HD-CU', $db->query('SELECT sohd FROM vattu_thanh_ly_iso WHERE stt = 1')->fetchColumn());
    }

    public function testFullyReceivedOrderCannotBeAppliedAgain(): void
    {
        $db = $this->database();
        phieuDatHangReceive($db, 29, [10, 11, 12], [1, 2, 3], 7, '', 'HD-MOI', null, null);
        self::assertSame('stocked', $db->query('SELECT trang_thai FROM phieu_dat_hang WHERE id = 29')->fetchColumn());

        try {
            phieuDatHangReceive($db, 29, [10], [1], 7, '', 'KHAC', null, null);
            self::fail('Expected already received order to be rejected');
        } catch (InvalidArgumentException $e) {
            self::assertStringContainsString('không thể nhận hàng', $e->getMessage());
        }
        self::assertEquals(13, $db->query('SELECT soluong_conlai FROM vattu_thanh_ly_iso WHERE stt = 1')->fetchColumn());
        self::assertSame('HD-MOI', $db->query('SELECT sohd FROM vattu_thanh_ly_iso WHERE stt = 1')->fetchColumn());
    }

    public function testFailureRollsBackStockPriceContractAndReceipt(): void
    {
        $db = $this->database();
        $db->exec('UPDATE phieu_dat_hang_chi_tiet SET vattu_stt = 999 WHERE id = 12');
        try {
            phieuDatHangReceive($db, 29, [10, 12], [1, 1], 7, '', 'HD-MOI', null, null);
            self::fail('Expected missing material to be rejected');
        } catch (InvalidArgumentException $e) {
            self::assertStringContainsString('không còn tồn tại', $e->getMessage());
        }
        $material = $db->query('SELECT * FROM vattu_thanh_ly_iso WHERE stt = 1')->fetch(PDO::FETCH_ASSOC);
        self::assertEquals(10, $material['soluong_conlai']);
        self::assertEquals(50, $material['dongia']);
        self::assertSame('HD-CU', $material['sohd']);
        self::assertEquals(0, $db->query('SELECT so_luong_nhan FROM phieu_dat_hang_chi_tiet WHERE id = 10')->fetchColumn());
        self::assertSame(0, (int)$db->query('SELECT COUNT(*) FROM lich_su_nhap_kho')->fetchColumn());
        self::assertFalse($db->inTransaction());
    }

    public function testRejectsDetailsFromAnotherOrderAndOverReceipt(): void
    {
        $db = $this->database();
        $db->exec('INSERT INTO phieu_dat_hang_chi_tiet VALUES (20, 30, 2, 1, 0, 999)');
        foreach ([[[20], [1]], [[10], [2]]] as [$ids, $quantities]) {
            try {
                phieuDatHangReceive($db, 29, $ids, $quantities, 7, '', '', null, null);
                self::fail('Expected invalid receipt to be rejected');
            } catch (InvalidArgumentException $e) {
                self::assertNotEmpty($e->getMessage());
            }
        }
        self::assertEquals(10, $db->query('SELECT soluong_conlai FROM vattu_thanh_ly_iso WHERE stt = 1')->fetchColumn());
        self::assertSame(0, (int)$db->query('SELECT COUNT(*) FROM lich_su_nhap_kho')->fetchColumn());
    }
}
