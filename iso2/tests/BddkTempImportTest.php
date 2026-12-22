<?php
declare(strict_types=1);

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../includes/bddk_temp_import.php';

final class BddkTempImportTest extends TestCase
{
    public function testReadsImageColumnsWhenHeaderStartsAtRowSixteen(): void
    {
        $sheet = (new Spreadsheet())->getActiveSheet();
        $sheet->fromArray(
            ['STT', 'Tên thiết bị', 'Số S/N', 'Năm SX', 'Chính', 'Phụ trợ', 'Quí 1', 'Quí 2', 'Quí 3', 'Quí 4', 'Ghi chú'],
            null,
            'A16'
        );
        $sheet->fromArray([1, 'GTET', '0011533904', 2011, 'XSCTBDVL', 'ĐVLTH', 'TO', null, null, null, 'ghi chú'], null, 'A18');

        $rows = bddkTempReadRows($sheet);

        self::assertCount(1, $rows);
        self::assertSame([
            'stt' => 1,
            'ten_thietbi' => 'GTET',
            'so_serial' => '0011533904',
            'nam_sx' => '2011',
            'donvi_lam_chinh' => 'XSCTBDVL',
            'donvi_lam_phu' => 'ĐVLTH',
            'qui_1' => 'TO',
            'qui_2' => null,
            'qui_3' => null,
            'qui_4' => null,
            'ghi_chu' => 'ghi chú',
        ], $rows[0]);
    }

    public function testRejectsRowsWithoutEquipmentName(): void
    {
        $sheet = (new Spreadsheet())->getActiveSheet();
        $sheet->fromArray(
            ['STT', 'Tên thiết bị', 'Số S/N', 'Năm SX', 'Chính', 'Phụ trợ', 'Quí 1', 'Quí 2', 'Quí 3', 'Quí 4', 'Ghi chú'],
            null,
            'A1'
        );
        $sheet->setCellValue('A2', 1);
        $sheet->setCellValue('C2', 'SN-1');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Dòng 2: thiếu tên thiết bị.');
        bddkTempReadRows($sheet);
    }
}
