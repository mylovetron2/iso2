<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/tai_san.php';

use PHPUnit\Framework\TestCase;

final class TaiSanRulesTest extends TestCase
{
    private PDO $db;

    protected function setUp(): void
    {
        $this->db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $this->db->exec("CREATE TABLE nhom_tai_san_iso (id INTEGER PRIMARY KEY, ma_nhom_ts TEXT)");
        $this->db->exec("CREATE TABLE loai_tai_san_iso (id INTEGER PRIMARY KEY, ma_loai_ts TEXT, nhom_ts_id INTEGER, cach_quan_ly TEXT)");
        $this->db->exec("CREATE TABLE vi_tri_tai_san_iso (id INTEGER PRIMARY KEY, ma_vi_tri TEXT)");
        $this->db->exec("CREATE TABLE tai_san_iso (id INTEGER PRIMARY KEY, ma_tai_san TEXT)");

        $this->db->exec("INSERT INTO nhom_tai_san_iso VALUES (1, 'CCDC')");
        $this->db->exec("INSERT INTO loai_tai_san_iso VALUES (1, 'BAN', 1, 'THEO_MA'), (2, 'GHE', 1, 'THEO_SO_LUONG')");
        $this->db->exec("INSERT INTO vi_tri_tai_san_iso VALUES (1, 'HTA')");
    }

    public function testSuggestedCodeContinuesFromHighestSequenceOfSamePrefix(): void
    {
        self::assertSame('HTA.CCDC.BAN.00001', taiSanSuggestCode($this->db, 1, 1));

        $this->db->exec("INSERT INTO tai_san_iso (ma_tai_san) VALUES ('HTA.CCDC.BAN.00007'), ('HTA.CCDC.BAN.00002'), ('HTA.CCDC.GHE.00099')");

        self::assertSame('HTA.CCDC.BAN.00008', taiSanSuggestCode($this->db, 1, 1));
        self::assertSame('', taiSanSuggestCode($this->db, 99, 1));
    }

    public function testInspectionEquipmentTypesUseExistingInspectionPermissions(): void
    {
        $entity = taiSanEntities()['loai_thietbi_hckd'];

        self::assertSame('hieuchuan', $entity['perm']);
        self::assertSame('kehoach_kiemdinh_doi.view', $entity['extra_view_permission']);
        self::assertSame('loai_thietbi_hckd.create', $entity['permission_overrides']['create']);
        self::assertSame('loai_thietbi_hckd.edit', $entity['permission_overrides']['edit']);
        self::assertFalse($entity['menu']);
        self::assertSame('loai_thietbi_iso', $entity['table']);
        self::assertSame('lookup', $entity['fields']['bophan']['type']);
        self::assertSame('donvi_iso', $entity['fields']['bophan']['lookup']['table']);
        self::assertNotContains('hieuchuan', array_keys(taiSanPermissionGroups()));
    }

    public function testAssetQuantityRulesDependOnManagementMode(): void
    {
        $validate = taiSanEntities()['tai_san']['validate'];
        $noAllocation = ['doi_tuong_su_dung' => null, 'nhan_vien' => null, 'phong_ban_id' => null,
            'nguoi_dai_dien' => null, 'ngay_cap_phat' => null, 'so_bien_ban' => null];

        $byCode = ['loai_ts_id' => 1, 'so_luong' => 5, 'don_gia' => '100.00', 'thoi_gian_bao_hanh' => null] + $noAllocation;
        self::assertSame([], $validate($byCode, null, $this->db));
        self::assertSame(1, $byCode['so_luong']);
        self::assertSame(100.0, $byCode['thanh_tien']);

        $byQuantity = ['loai_ts_id' => 2, 'so_luong' => '3.50', 'don_gia' => '10.50', 'thoi_gian_bao_hanh' => null] + $noAllocation;
        self::assertSame([], $validate($byQuantity, null, $this->db));
        self::assertSame('3.50', $byQuantity['so_luong']);
        self::assertSame(36.75, $byQuantity['thanh_tien']);

        $invalid = ['loai_ts_id' => 2, 'so_luong' => 0, 'don_gia' => null, 'thoi_gian_bao_hanh' => null] + $noAllocation;
        self::assertNotSame([], $validate($invalid, null, $this->db));
    }

    public function testAssetAllocationRequiresTargetMatchingUsageObjectAndDrivesStatus(): void
    {
        $validate = taiSanEntities()['tai_san']['validate'];
        $base = ['loai_ts_id' => 2, 'so_luong' => 1, 'don_gia' => null, 'thoi_gian_bao_hanh' => null,
            'nhan_vien' => null, 'phong_ban_id' => null, 'nguoi_dai_dien' => null, 'ngay_cap_phat' => null, 'so_bien_ban' => null];

        $employee = ['doi_tuong_su_dung' => 'NHAN_VIEN', 'nhan_vien' => '13461', 'phong_ban_id' => 9,
            'ngay_cap_phat' => '2026-12-01', 'so_bien_ban' => 'BB01'] + $base;
        self::assertSame([], $validate($employee, null, $this->db));
        self::assertNull($employee['phong_ban_id']);
        self::assertSame('DANG_SU_DUNG', $employee['trang_thai']);

        $department = ['doi_tuong_su_dung' => 'PHONG_BAN', 'nhan_vien' => '13461', 'phong_ban_id' => null,
            'ngay_cap_phat' => '2026-12-01', 'so_bien_ban' => 'BB01'] + $base;
        self::assertNotSame([], $validate($department, null, $this->db));

        $missingRecord = ['doi_tuong_su_dung' => 'NHAN_VIEN', 'nhan_vien' => '13461'] + $base;
        self::assertNotSame([], $validate($missingRecord, null, $this->db));

        $orphanDetails = ['doi_tuong_su_dung' => null, 'so_bien_ban' => 'BB01'] + $base;
        self::assertNotSame([], $validate($orphanDetails, null, $this->db));

        $unallocated = ['doi_tuong_su_dung' => null] + $base;
        self::assertSame([], $validate($unallocated, null, $this->db));
        self::assertSame('CHUA_SU_DUNG', $unallocated['trang_thai']);
    }

    public function testAssetTypeByCodeDropsWarrantyAndByQuantityRequiresIt(): void
    {
        $validate = taiSanEntities()['loai_ts']['validate'];

        $byCode = ['cach_quan_ly' => 'THEO_MA', 'bao_hanh' => 'CO_BAO_HANH'];
        self::assertSame([], $validate($byCode, null, $this->db));
        self::assertNull($byCode['bao_hanh']);

        $byQuantity = ['cach_quan_ly' => 'THEO_SO_LUONG', 'bao_hanh' => null];
        self::assertNotSame([], $validate($byQuantity, null, $this->db));
    }
}
