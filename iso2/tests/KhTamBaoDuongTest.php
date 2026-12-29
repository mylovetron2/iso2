<?php
declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../includes/kh_tam_baoduong.php';
require_once __DIR__ . '/../includes/kh_tam_baoduong_xsctbdvl.php';
require_once __DIR__ . '/../includes/bddk_dvlth_loaimay.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PHPUnit\Framework\TestCase;

final class KhTamBaoDuongTest extends TestCase
{
    private function workbook(): Spreadsheet
    {
        $workbook = new Spreadsheet();
        $sheet = $workbook->getActiveSheet()->setTitle('Bảo dưỡng');
        $sheet->fromArray(['STT', 'Tên thiết bị', 'Số S/N', 'Năm SX', 'Thực hiện', null, 'Năm 2027', null, null, null, 'Ghi chú'], null, 'A1');
        $sheet->fromArray(['Chính', 'Phụ trợ', 'Quí 1', 'Quý 2', 'Qui 3', 'Quí 4'], null, 'E2');
        $sheet->setCellValue('A3', 'I. MÁY GIẾNG');
        $sheet->setCellValue('A4', '1. MÁY HLS');
        $sheet->fromArray(['1', 'GTET', '006', '2011', 'Xưởng', 'ĐVLTH', 'TO', '', '', 'TP', 'Ghi chú chung'], null, 'A5');
        $sheet->fromArray(['2', 'Máy hai', '007', '2012', 'Xưởng', 'ĐVLTH'], null, 'A6');
        $sheet->mergeCells('K5:K6');
        $sheet->getStyle('G5')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('FFFF00');
        $sheet->getStyle('H5')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('00B050');
        $sheet->fromArray(['3', 'Dòng ẩn', '008'], null, 'A7');
        $sheet->getRowDimension(7)->setVisible(false);
        $sheet->setCellValue('B8', "Chu\u{0301} thi\u{0301}ch:");
        $sheet->fromArray(['9', 'Sau chú thích', '009'], null, 'A9');
        return $workbook;
    }

    private function database(): PDO
    {
        $db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $monthColumns = implode(', ', array_map(static fn(int $month): string => "thang_$month INTEGER NOT NULL DEFAULT 0", range(1, 12)));
        $db->exec("PRAGMA foreign_keys = ON;
            CREATE TABLE kh_tam_file (id INTEGER PRIMARY KEY AUTOINCREMENT, loai TEXT, nam INTEGER, don_vi TEXT,
                phien_ban INTEGER, trang_thai TEXT DEFAULT 'nhap', ten_file TEXT, nguoi_nhap TEXT,
                UNIQUE(loai, nam, don_vi, phien_ban));
            CREATE TABLE kh_tam_baoduong (id INTEGER PRIMARY KEY, file_id INTEGER REFERENCES kh_tam_file(id) ON DELETE CASCADE,
                dong_excel INTEGER, nhom TEXT, stt TEXT, ten_thietbi TEXT, so_may TEXT, nam_sx TEXT,
                donvi_chinh TEXT, donvi_phu TEXT, qui_1 TEXT, qui_2 TEXT, qui_3 TEXT, qui_4 TEXT,
                mau_qui_1 TEXT, mau_qui_2 TEXT, mau_qui_3 TEXT, mau_qui_4 TEXT, $monthColumns, ghi_chu TEXT, may_id INTEGER)");
        return $db;
    }

    public function testReadsQuarterTextColorsMergedNotesAndStopsAtFooter(): void
    {
        $doc = khTamBdDocExcel($this->workbook());
        self::assertSame(2027, $doc['nam']);
        self::assertCount(2, $doc['rows']);
        $first = $doc['rows'][0];
        self::assertSame(["I. MÁY GIẾNG\n1. MÁY HLS", '006', 'TO', 'FFFF00', '', '00B050', 'TP'],
            [$first['nhom'], $first['so_may'], $first['qui_1'], $first['mau_qui_1'], $first['qui_2'], $first['mau_qui_2'], $first['qui_4']]);
        self::assertSame('Ghi chú chung', $doc['rows'][1]['ghi_chu']);
        self::assertStringContainsString('Dòng 7', implode("\n", $doc['canh_bao']));
        self::assertStringContainsString('5:6', implode("\n", $doc['canh_bao']));
    }

    public function testSaveKeepsEarlierVersionsAndRollsBackOnFailure(): void
    {
        $db = $this->database();
        $rows = khTamBdDocExcel($this->workbook())['rows'];
        self::assertSame(1, khTamBdLuu($db, 2027, 'ĐVLTH', $rows, 'admin', 'mau.xlsx'));
        $db->exec("UPDATE kh_tam_baoduong SET may_id = 42 WHERE dong_excel = 5;
            INSERT INTO kh_tam_file (loai, nam, don_vi, phien_ban, ten_file) VALUES ('HCKD', 2027, 'ĐVLTH', 1, 'other')");
        self::assertSame(2, khTamBdLuu($db, 2027, 'ĐVLTH', $rows, 'admin', 'mau.xlsx'));
        self::assertSame(1, khTamBdLuu($db, 2027, 'KTKT', [$rows[0]], 'admin', 'ktkt.xlsx'));
        self::assertCount(1, khTamBdDocBanLuu($db, (int)khTamBdBanMoiNhat($db, 2027, 'KTKT')['id']));
        $latest = khTamBdBanMoiNhat($db, 2027, 'ĐVLTH');
        $saved = khTamBdDocBanLuu($db, (int)$latest['id']);
        self::assertSame($rows[0]['qui_2'], $saved[0]['qui_2']);
        self::assertSame($rows[0]['mau_qui_2'], $saved[0]['mau_qui_2']);
        self::assertSame('Ghi chú chung', $saved[1]['ghi_chu']);
        self::assertSame(42, (int)$db->query('SELECT may_id FROM kh_tam_baoduong WHERE file_id = 1 AND dong_excel = 5')->fetchColumn());
        self::assertSame(1, (int)$db->query("SELECT COUNT(*) FROM kh_tam_file WHERE loai = 'HCKD'")->fetchColumn());

        $db->exec('DROP TABLE kh_tam_baoduong');
        try {
            khTamBdLuu($db, 2027, 'ĐVLTH', $rows, 'admin', 'mau.xlsx');
            self::fail('Lỗi ghi phải hoàn tác phiên bản.');
        } catch (PDOException $e) {
            self::assertSame(3, (int)$db->query("SELECT COUNT(*) FROM kh_tam_file WHERE loai = 'BDDK'")->fetchColumn());
        }
    }

    public function testXsctbdvlImageRowsPreserveMonthsAndManagerNotes(): void
    {
        $rows = khTamBdXsctbdvlRows();
        self::assertCount(29, $rows);
        self::assertSame(['Biến áp nguồn cấp cho máy RSCT Halliburton', '02', 'Người/Đơn vị quản lý thiết bị: Vũ Xuân Diệu'],
            [$rows[0]['ten'], $rows[0]['so_may'], $rows[0]['ghi_chu']]);
        $expectedMonths = array_fill(0, 19, [1, 2, 3]);
        $expectedMonths = array_merge($expectedMonths, [[2, 3, 4], [2, 3, 4], [5, 6, 7], [5, 6, 7], [5, 6, 7],
            [1, 2, 3], [4, 5, 6], [4, 5, 6], [4, 5, 6], [1, 2, 3]]);
        $actualMonths = array_map(static function (array $row): array {
            return array_values(array_filter(range(1, 12), static fn(int $month): bool => $row['thang_' . $month] === 1));
        }, $rows);
        self::assertSame($expectedMonths, $actualMonths);
        self::assertSame('Người/Đơn vị quản lý thiết bị: Trương Ngọc Sang', $rows[9]['ghi_chu']);

        $db = $this->database();
        self::assertSame(1, khTamBdLuu($db, 2027, 'XSCTBĐVL', $rows, 'admin', '3 ảnh'));
        self::assertSame(29, (int)$db->query('SELECT COUNT(*) FROM kh_tam_baoduong')->fetchColumn());
        $saved = $db->query('SELECT * FROM kh_tam_baoduong WHERE dong_excel = 20')->fetch(PDO::FETCH_ASSOC);
        self::assertSame([0, 1, 1, 1, 'TO', 'TO'], [
            (int)$saved['thang_1'], (int)$saved['thang_2'], (int)$saved['thang_3'], (int)$saved['thang_4'],
            $saved['qui_1'], $saved['qui_2'],
        ]);
    }

    public function testRejectsMergedQuarterCells(): void
    {
        $workbook = $this->workbook();
        $workbook->getActiveSheet()->mergeCells('G6:H6');
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Ô quý gộp');
        khTamBdDocExcel($workbook);
    }

    public function testUpdateDvlthGroupsUsesUniqueNameAndSerialAndPreservesOtherData(): void
    {
        $workbook = $this->workbook();
        $sheet = $workbook->getActiveSheet();
        $sheet->setCellValue('A4', '1. MÁY HLS - INSITE');
        $sheet->setCellValue('A7', '2. MÁY HLS - DITS');
        $sheet->setCellValue('B7', '');
        $sheet->setCellValue('C7', '');
        $sheet->getRowDimension(7)->setVisible(true);
        $sheet->fromArray(['3', 'D4TG', '116', '2004', 'Xưởng', 'ĐVLTH', '', 'TO'], null, 'A8');
        $sheet->setCellValue('B9', 'Chú thích:');
        $doc = khTamBdDocExcel($workbook);
        self::assertSame(['MÁY HLS - INSITE', 'MÁY HLS - INSITE', 'MÁY HLS - DITS'],
            array_map(static fn(array $row): string => khTamBdNhomLoai($row['nhom']), $doc['rows']));
        $db = $this->database();
        khTamBdLuu($db, 2027, 'ĐVLTH', $doc['rows'], 'admin', 'source.xlsx');
        khTamBdLuu($db, 2027, 'ĐVLTH', $doc['rows'], 'admin', 'source.xlsx');
        khTamBdLuu($db, 2027, 'KTKT', [$doc['rows'][0]], 'admin', 'other.xlsx');
        $db->exec("UPDATE kh_tam_baoduong SET nhom = 'Nhóm cũ' WHERE file_id = 2;
            UPDATE kh_tam_baoduong SET so_may = 'KHONG-CO' WHERE file_id = 2 AND dong_excel = 6");
        $preview = bddkDvlthLoaiMayPreview($db, $doc);
        self::assertCount(2, $preview['cap_nhat']);
        self::assertCount(1, $preview['bo_qua']);
        self::assertCount(1, $preview['excel_khong_ghep']);
        self::assertSame(['MÁY HLS - INSITE' => 2, 'MÁY HLS - DITS' => 1], $preview['nhom_excel']);
        self::assertSame('Nhóm cũ', $db->query('SELECT nhom FROM kh_tam_baoduong WHERE file_id = 2 AND dong_excel = 5')->fetchColumn());
        bddkDvlthLoaiMayApply($db, $doc, $preview['token']);
        $saved = $db->query('SELECT nhom, qui_1, ghi_chu FROM kh_tam_baoduong WHERE file_id = 2 AND dong_excel = 5')->fetch(PDO::FETCH_ASSOC);
        self::assertSame(["I. MÁY GIẾNG\n1. MÁY HLS - INSITE", 'TO', 'Ghi chú chung'], array_values($saved));
        self::assertSame('Nhóm cũ', $db->query('SELECT nhom FROM kh_tam_baoduong WHERE file_id = 2 AND dong_excel = 6')->fetchColumn());
        self::assertSame($doc['rows'][0]['nhom'], $db->query('SELECT nhom FROM kh_tam_baoduong WHERE file_id = 3')->fetchColumn());
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('xem trước lại');
        bddkDvlthLoaiMayApply($db, $doc, $preview['token']);
    }

    public function testUpdateDvlthGroupsSkipsAmbiguousMatches(): void
    {
        $doc = khTamBdDocExcel($this->workbook());
        $db = $this->database();
        khTamBdLuu($db, 2027, 'ĐVLTH', $doc['rows'], 'admin', 'source.xlsx');
        $doc['rows'][] = $doc['rows'][0];
        $preview = bddkDvlthLoaiMayPreview($db, $doc);
        self::assertSame('Trùng tên và S/N', $preview['bo_qua'][0]['ly_do']);
        self::assertSame([], $preview['cap_nhat']);
    }

    public function testReadsKtktRomanGroupRowsAndMergedSignatureBlock(): void
    {
        $workbook = new Spreadsheet();
        $sheet = $workbook->getActiveSheet();
        $sheet->fromArray(['STT', 'Tên thiết bị', 'Số S/N', 'Năm SX', 'Thực hiện', null, 'Năm 2027', null, null, null, 'Ghi chú'], null, 'A1');
        $sheet->fromArray(['Chính', 'Phụ trợ', 'Quí 1', 'Quí 2', 'Quí 3', 'Quí 4'], null, 'E2');
        $sheet->fromArray(['I', 'MÁY GIẾNG - TRẠM ĐO'], null, 'A3');
        $sheet->mergeCells('B3:J3');
        $sheet->fromArray(['1', 'MPL 024', '10002832', '2011', 'XSCTBĐVL', 'KTKT', 'TO'], null, 'A4');
        $sheet->fromArray(['II', 'TRẠM TỜI'], null, 'A5');
        $sheet->mergeCells('B5:K5');
        $sheet->fromArray(['2', 'Tời', 'WLU-01', '2011', 'XSCTBĐVL', 'KTKT', null, 'TP'], null, 'A6');
        $sheet->setCellValue('B7', 'Chú thích:');
        $sheet->setCellValue('H9', 'Người ký');
        $sheet->mergeCells('H9:J9');

        $doc = khTamBdDocExcel($workbook);

        self::assertSame(['I. MÁY GIẾNG - TRẠM ĐO', 'II. TRẠM TỜI'], array_column($doc['rows'], 'nhom'));
        self::assertSame(['1', '2'], array_column($doc['rows'], 'stt'));
        self::assertSame(['TO', ''], array_column($doc['rows'], 'qui_1'));
        self::assertSame(['', 'TP'], array_column($doc['rows'], 'qui_2'));
        self::assertSame([], $doc['canh_bao']);
    }

    public function testReadsPvtSectionTitlesFromTheEquipmentNameColumn(): void
    {
        $workbook = new Spreadsheet();
        $sheet = $workbook->getActiveSheet();
        $sheet->fromArray(['STT', 'Tên thiết bị', 'Số S/N', 'Năm SX', 'Thực hiện', null, 'Năm 2027', null, null, null, 'Ghi chú'], null, 'A1');
        $sheet->fromArray(['Chính', 'Phụ trợ', 'Quí 1', 'Quí 2', 'Quí 3', 'Quí 4'], null, 'E2');
        $sheet->setCellValue('B3', 'I. KIỂM ĐỊNH CONTAINER VẬN CHUYỂN VẬT LIỆU NỔ');
        $sheet->mergeCells('B3:K3');
        $sheet->fromArray([1, 'Container v/c VLN-CN', 'EXP - 03', 2012, 'XSCTBĐVL', 'BAN VT-HC'], null, 'A4');
        $sheet->getStyle('J4')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('FFFF00');

        $doc = khTamBdDocExcel($workbook);

        self::assertCount(1, $doc['rows']);
        self::assertSame('I. KIỂM ĐỊNH CONTAINER VẬN CHUYỂN VẬT LIỆU NỔ', $doc['rows'][0]['nhom']);
        self::assertSame(['2012', 'XSCTBĐVL', 'BAN VT-HC', 'FFFF00'], [
            $doc['rows'][0]['nam_sx'], $doc['rows'][0]['donvi_chinh'], $doc['rows'][0]['donvi_phu'], $doc['rows'][0]['mau_qui_4'],
        ]);
        self::assertSame([], $doc['canh_bao']);
    }

    public function testRealKtktWorkbookWhenAvailable(): void
    {
        $path = __DIR__ . '/../fileImport/Ke hoach bao duong TB dinh ky Doi KTKT_2027.xlsx';
        if (!is_file($path)) self::markTestSkipped('Không có file Excel mẫu trong môi trường.');
        $doc = khTamBdTaiExcel($path, 'xlsx');
        self::assertSame(2027, $doc['nam']);
        self::assertSame([], $doc['canh_bao']);
        self::assertCount(90, $doc['rows']);
        $first = $doc['rows'][0];
        self::assertSame(['MPL 024', '10002832', '2011', 'XSCTBĐVL', 'TO'],
            [$first['ten'], $first['so_may'], $first['nam_sx'], $first['donvi_chinh'], $first['qui_1']]);
        self::assertCount(10, array_unique(array_column($doc['rows'], 'nhom')));
        self::assertSame(['KTKT'], array_values(array_unique(array_column($doc['rows'], 'donvi_phu'))));
        $values = [];
        foreach ($doc['rows'] as $row) {
            for ($q = 1; $q <= 4; $q++) {
                if ($row["qui_$q"] !== '') $values[] = $row["qui_$q"];
            }
        }
        self::assertSame(['TO' => 84, 'TP' => 6], array_count_values($values));
    }

    public function testRealWorkbookWhenAvailable(): void
    {
        $path = __DIR__ . '/../fileImport/importDVLTH.xlsx';
        if (!is_file($path)) self::markTestSkipped('Không có file Excel mẫu trong môi trường.');
        $doc = khTamBdTaiExcel($path, 'xlsx');
        self::assertSame('Bảo dưỡng_Nam', $doc['sheet']);
        self::assertSame(2027, $doc['nam']);
        self::assertCount(325, $doc['rows']);
        self::assertSame('XĐT bảo dưỡng', $doc['rows'][137]['ghi_chu']);
        self::assertSame('XĐT bảo dưỡng', $doc['rows'][151]['ghi_chu']);
        $blankColored = 0;
        foreach ($doc['rows'] as $row) {
            for ($q = 1; $q <= 4; $q++) {
                if ($row["qui_$q"] === '' && $row["mau_qui_$q"] !== '') $blankColored++;
            }
        }
        self::assertSame(5, $blankColored);
        $db = $this->database();
        khTamBdLuu($db, 2027, 'ĐVLTH', $doc['rows'], 'admin', 'importDVLTH.xlsx');
        $saved = khTamBdDocBanLuu($db, (int)khTamBdBanMoiNhat($db, 2027, 'ĐVLTH')['id']);
        self::assertEquals($doc['rows'], $saved);
    }
}
