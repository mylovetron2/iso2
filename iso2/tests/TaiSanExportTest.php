<?php
declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../includes/tai_san_export.php';

use PHPUnit\Framework\TestCase;

final class TaiSanExportTest extends TestCase
{
    public function testSheetHasThirtySixColumnsInTemplateOrder(): void
    {
        $headers = array_column(taiSanExportColumns(), 0);

        self::assertCount(36, $headers);
        self::assertStringStartsWith('Mã đơn vị quản lý', $headers[0]);
        self::assertStringStartsWith('Mã tài sản', $headers[3]);
        self::assertStringStartsWith('Mã vị trí tài sản', $headers[10]);
        self::assertStringStartsWith('Số biên bản', $headers[28]);
        self::assertSame('Giá trị còn lại', $headers[35]);
    }

    public function testRowMapsCodesYesNoDatesAndLatestDepreciation(): void
    {
        $asset = [
            'id' => 5, 'don_vi_quan_ly_id__code' => 'SCTB', 'nguoi_quan_ly' => '13461', 'loai_ts_id__code' => 'CCDC',
            'ma_tai_san' => '050.004.00133', 'ten_tai_san' => 'Búa đồng - Молоток', 'ngay_mua' => '1970-01-01', 'so_luong' => '2.50',
            'don_vi_tinh' => 'Pce', 'vi_tri_id__code' => 'X_CK', 'la_tscd' => 0, 'dong_bo_amis' => 0, 'ncc_id__code' => null,
            'dvt_thoi_gian_bao_hanh' => 'THANG', 'doi_tuong_su_dung' => 'PHONG_BAN', 'nhan_vien' => null, 'phong_ban_id__code' => 'SCTB',
            'ngay_cap_phat' => '1970-01-01', 'so_bien_ban' => 'PX.0001',
        ];
        $depreciation = [5 => ['gia_tri_tinh_khau_hao' => '100.00', 'dvt_thoi_gian_khau_hao' => 'NAM', 'gia_tri_con_lai' => '40.00']];

        $sheet = taiSanExportSpreadsheet([$asset, ['id' => 6] + $asset], $depreciation)->getActiveSheet();

        self::assertSame('SCTB', $sheet->getCell('A2')->getValue());
        self::assertSame('13461', $sheet->getCell('B2')->getValue());
        self::assertSame('050.004.00133', $sheet->getCell('D2')->getValue());
        self::assertSame('01/01/1970', $sheet->getCell('F2')->getFormattedValue());
        self::assertSame('01/01/1970', $sheet->getCell('AB2')->getFormattedValue());
        self::assertSame(2.5, $sheet->getCell('G2')->getValue());
        self::assertSame('X_CK', $sheet->getCell('K2')->getValue());
        self::assertSame('KHÔNG', $sheet->getCell('L2')->getValue());
        self::assertSame('Tháng', $sheet->getCell('U2')->getValue());
        self::assertSame('PHÒNG BAN', $sheet->getCell('X2')->getValue());
        self::assertSame('SCTB', $sheet->getCell('Z2')->getValue());
        self::assertSame('PX.0001', $sheet->getCell('AC2')->getValue());
        self::assertSame('Năm', $sheet->getCell('AF2')->getValue());
        self::assertSame(40.0, $sheet->getCell('AJ2')->getValue());
        self::assertNull($sheet->getCell('AJ3')->getValue());
        self::assertNull($sheet->getCell('Q2')->getValue());
    }
}
