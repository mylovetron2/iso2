<?php
declare(strict_types=1);

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../vendor/autoload.php';

final class KhTamBaoDuongWebTest extends TestCase
{
    private string $cgi;
    private string $bootstrap;
    private string $dbFile;
    private string $excelFile;
    private string $sessionId;

    protected function setUp(): void
    {
        $this->cgi = dirname(PHP_BINARY) . DIRECTORY_SEPARATOR . (PHP_OS_FAMILY === 'Windows' ? 'php-cgi.exe' : 'php-cgi');
        if (!is_file($this->cgi) || !extension_loaded('pdo_sqlite')) self::markTestSkipped('Cần php-cgi và PDO SQLite.');
        $this->bootstrap = tempnam(sys_get_temp_dir(), 'bd_boot_');
        $this->dbFile = tempnam(sys_get_temp_dir(), 'bd_db_');
        $this->excelFile = tempnam(sys_get_temp_dir(), 'bd_excel_');
        $this->sessionId = 'bd' . bin2hex(random_bytes(12));
        file_put_contents($this->bootstrap, <<<'PHP'
<?php
ini_set('session.save_path', sys_get_temp_dir());
session_id(getenv('BD_TEST_SESSION'));
session_start();
$_SESSION['user_id'] = 1;
$_SESSION['username'] = 'admin';
function requireAuth(): void {}
function hasRole(string $role): bool { return getenv('BD_TEST_ADMIN') === '1'; }
function hasPermission(string $permission): bool {
    return in_array($permission, ['kehoachbaoduong.view', 'kehoach_kiemdinh_doi.view'], true)
        || ($permission === 'kehoachbaoduong.edit' && getenv('BD_TEST_EDIT') === '1');
}
function getDBConnection(bool $debug = false): PDO {
    return new PDO('sqlite:' . getenv('BD_TEST_DB'), null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
}
PHP);
        $db = new PDO('sqlite:' . $this->dbFile, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $db->exec("CREATE TABLE kh_tam_file (id INTEGER PRIMARY KEY AUTOINCREMENT, loai TEXT, nam INTEGER, don_vi TEXT,
                phien_ban INTEGER, trang_thai TEXT DEFAULT 'nhap', ten_file TEXT, nguoi_nhap TEXT,
                UNIQUE(loai, nam, don_vi, phien_ban));
            CREATE TABLE users (stt INTEGER PRIMARY KEY, madv TEXT);
            INSERT INTO users VALUES (1, 'PVT');
            CREATE TABLE kh_tam_baoduong (id INTEGER PRIMARY KEY, file_id INTEGER, dong_excel INTEGER, nhom TEXT, stt TEXT,
                ten_thietbi TEXT, so_may TEXT, nam_sx TEXT, donvi_chinh TEXT, donvi_phu TEXT,
                qui_1 TEXT, qui_2 TEXT, qui_3 TEXT, qui_4 TEXT, mau_qui_1 TEXT, mau_qui_2 TEXT, mau_qui_3 TEXT,
                mau_qui_4 TEXT, ghi_chu TEXT, may_id INTEGER);
            CREATE TABLE kh_tam_hieuchuan (id INTEGER PRIMARY KEY, file_id INTEGER)");
        $w = new Spreadsheet();
        $s = $w->getActiveSheet();
        $s->fromArray(['STT', 'Tên thiết bị', 'Số S/N', 'Năm SX', 'Thực hiện', null, 'Năm 2027', null, null, null, 'Ghi chú'], null, 'A1');
        $s->fromArray(['Chính', 'Phụ trợ', 'Quí 1', 'Quí 2', 'Quí 3', 'Quí 4'], null, 'E2');
        $s->fromArray(['1', '<Máy>', '006', '2011', 'Xưởng', 'ĐVLTH', 'TO', null, null, null, 'Ghi chú'], null, 'A3');
        (new Xlsx($w))->save($this->excelFile);
        $w->disconnectWorksheets();
    }

    protected function tearDown(): void
    {
        foreach ([$this->bootstrap ?? '', $this->dbFile ?? '', $this->excelFile ?? '',
                sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'sess_' . ($this->sessionId ?? '')] as $path) {
            if ($path !== '' && is_file($path)) unlink($path);
        }
    }

    private function request(string $method, array $fields = [], bool $upload = false, bool $admin = true,
        string $page = 'nhap_kh_baoduong_dvlth.php', bool $canEdit = false): string
    {
        $boundary = 'test-boundary-' . bin2hex(random_bytes(8));
        if ($upload) {
            $body = '';
            foreach ($fields as $name => $value) {
                $body .= "--$boundary\r\nContent-Disposition: form-data; name=\"$name\"\r\n\r\n$value\r\n";
            }
            $body .= "--$boundary\r\nContent-Disposition: form-data; name=\"excel\"; filename=\"mau.xlsx\"\r\n"
                . "Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet\r\n\r\n"
                . file_get_contents($this->excelFile) . "\r\n--$boundary--\r\n";
            $type = "multipart/form-data; boundary=$boundary";
        } else {
            $body = http_build_query($fields);
            $type = 'application/x-www-form-urlencoded';
        }
        $script = realpath(__DIR__ . '/../' . $page);
        $env = getenv();
        $env['BD_TEST_SESSION'] = $this->sessionId;
        $env['BD_TEST_ADMIN'] = $admin ? '1' : '0';
        $env['BD_TEST_EDIT'] = $canEdit ? '1' : '0';
        $env['BD_TEST_DB'] = $this->dbFile;
        $env['REDIRECT_STATUS'] = '1';
        $env['GATEWAY_INTERFACE'] = 'CGI/1.1';
        $env['SERVER_PROTOCOL'] = 'HTTP/1.1';
        $env['SERVER_NAME'] = 'localhost';
        $env['SERVER_PORT'] = '80';
        $env['REQUEST_METHOD'] = $method;
        $env['QUERY_STRING'] = 'nam=2027';
        $env['SCRIPT_FILENAME'] = $script;
        $env['SCRIPT_NAME'] = '/' . $page;
        $env['CONTENT_TYPE'] = $type;
        $env['CONTENT_LENGTH'] = (string)strlen($body);
        $process = proc_open([$this->cgi, '-d', 'auto_prepend_file=' . $this->bootstrap],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $env);
        self::assertIsResource($process);
        fwrite($pipes[0], $body);
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $errors = stream_get_contents($pipes[2]);
        fclose($pipes[2]);
        self::assertSame(0, proc_close($process), $errors);
        return $output;
    }

    private function hidden(string $html, string $name): string
    {
        $document = new DOMDocument();
        @$document->loadHTML('<?xml encoding="UTF-8">' . $html);
        $nodes = (new DOMXPath($document))->query('//input[@name="' . $name . '"]');
        self::assertGreaterThan(0, $nodes->length);
        return $nodes->item(0)->getAttribute('value');
    }

    public function testUploadPreviewSavePermissionsAndYearValidation(): void
    {
        self::assertStringContainsString('Status: 403', $this->request('GET', [], false, false));
        $page = $this->request('GET');
        $csrf = $this->hidden($page, 'csrf');
        self::assertStringContainsString('Status: 403', $this->request('POST', ['nam' => 2027, 'csrf' => 'bad', 'action' => 'save']));
        $base = ['csrf' => $csrf, 'action' => 'preview'];
        self::assertStringContainsString('File là kế hoạch năm 2027', $this->request('POST', $base + ['nam' => 2026], true));
        $preview = $this->request('POST', $base + ['nam' => 2027], true);
        self::assertStringContainsString('BẢN CHƯA LƯU', $preview);
        self::assertStringContainsString('&lt;Máy&gt;', $preview);
        self::assertStringContainsString('006', $preview);
        $db = new PDO('sqlite:' . $this->dbFile);
        self::assertSame(0, (int)$db->query('SELECT COUNT(*) FROM kh_tam_file')->fetchColumn());
        $token = $this->hidden($preview, 'token');
        $saved = $this->request('POST', ['csrf' => $csrf, 'nam' => 2027, 'action' => 'save', 'token' => $token]);
        self::assertStringContainsString('Đã lưu 1 thiết bị', $saved);
        self::assertSame('TO', $db->query('SELECT qui_1 FROM kh_tam_baoduong')->fetchColumn());
        self::assertSame('006', $db->query('SELECT so_may FROM kh_tam_baoduong')->fetchColumn());
        self::assertStringContainsString('&lt;Máy&gt;', $this->request('GET'));
        self::assertStringContainsString('hết hạn', $this->request('POST', ['csrf' => $csrf, 'nam' => 2027, 'action' => 'save', 'token' => $token]));
        self::assertSame(1, (int)$db->query('SELECT COUNT(*) FROM kh_tam_file')->fetchColumn());
    }

    public function testDvlthGroupUpdatePreviewSaveAndStaleProtection(): void
    {
        $page = 'cap_nhat_loai_may_dvlth_web.php';
        $db = new PDO('sqlite:' . $this->dbFile, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $db->exec("INSERT INTO kh_tam_file (id, loai, nam, don_vi, phien_ban) VALUES
                (1, 'BDDK', 2027, 'ĐVLTH', 1), (2, 'BDDK', 2027, 'KTKT', 1);
            INSERT INTO kh_tam_baoduong (id, file_id, dong_excel, ten_thietbi, so_may, nhom, qui_1, ghi_chu) VALUES
                (1, 1, 3, '<Máy>', '006', 'Loại cũ', 'TP', 'Không đổi'),
                (2, 2, 3, '<Máy>', '006', 'KTKT', 'TO', 'Khác đội')");
        $workbook = new Spreadsheet();
        $sheet = $workbook->getActiveSheet();
        $sheet->fromArray(['STT', 'Tên thiết bị', 'Số S/N', 'Năm SX', 'Thực hiện', null, 'Năm 2027', null, null, null, 'Ghi chú'], null, 'A1');
        $sheet->fromArray(['Chính', 'Phụ trợ', 'Quí 1', 'Quí 2', 'Quí 3', 'Quí 4'], null, 'E2');
        $sheet->setCellValue('A3', '1. MÁY HLS - INSITE');
        $sheet->fromArray(['1', '<Máy>', '006', '2011', 'Xưởng', 'ĐVLTH'], null, 'A4');
        (new Xlsx($workbook))->save($this->excelFile);
        $workbook->disconnectWorksheets();

        self::assertStringContainsString('Status: 403', $this->request('GET', [], false, false, $page));
        $csrf = $this->hidden($this->request('GET', [], false, true, $page), 'csrf');
        self::assertStringContainsString('Status: 403', $this->request('POST', ['csrf' => 'bad', 'action' => 'preview'], true, true, $page));
        $preview = $this->request('POST', ['csrf' => $csrf, 'action' => 'preview'], true, true, $page);
        self::assertStringContainsString('Xem trước — chưa ghi dữ liệu', $preview);
        self::assertStringContainsString('MÁY HLS - INSITE', $preview);
        self::assertStringContainsString('&lt;Máy&gt;', $preview);
        self::assertSame('Loại cũ', $db->query('SELECT nhom FROM kh_tam_baoduong WHERE id = 1')->fetchColumn());
        $token = $this->hidden($preview, 'token');
        $db->exec("UPDATE kh_tam_baoduong SET nhom = 'Sửa sau xem trước' WHERE id = 1");
        $save = ['csrf' => $csrf, 'token' => $token, 'action' => 'save'];
        self::assertStringContainsString('hãy xem trước lại', $this->request('POST', $save, false, true, $page));
        self::assertSame('Sửa sau xem trước', $db->query('SELECT nhom FROM kh_tam_baoduong WHERE id = 1')->fetchColumn());

        $preview = $this->request('POST', ['csrf' => $csrf, 'action' => 'preview'], true, true, $page);
        $save['token'] = $this->hidden($preview, 'token');
        self::assertStringContainsString('Đã cập nhật loại máy cho 1 thiết bị', $this->request('POST', $save, false, true, $page));
        self::assertSame(['1. MÁY HLS - INSITE', 'TP', 'Không đổi'],
            $db->query('SELECT nhom, qui_1, ghi_chu FROM kh_tam_baoduong WHERE id = 1')->fetch(PDO::FETCH_NUM));
        self::assertSame('KTKT', $db->query('SELECT nhom FROM kh_tam_baoduong WHERE id = 2')->fetchColumn());
        self::assertStringContainsString('hết hạn', $this->request('POST', $save, false, true, $page));
    }

    public function testDvlthGroupUpdateRequiresAdminOrDvlthEditPermission(): void
    {
        $page = 'cap_nhat_loai_may_dvlth_web.php';
        $db = new PDO('sqlite:' . $this->dbFile);
        $db->exec("UPDATE users SET madv = 'TH'");
        self::assertStringContainsString('Status: 403', $this->request('GET', [], false, false, $page));
        self::assertStringContainsString('Tải lên và xem trước', $this->request('GET', [], false, false, $page, true));
        $db->exec("UPDATE users SET madv = 'KTKT'");
        self::assertStringContainsString('Status: 403', $this->request('GET', [], false, false, $page, true));
    }

    public function testDvlthEditorCanOpen2027ImportButNotOtherYears(): void
    {
        $db = new PDO('sqlite:' . $this->dbFile);
        $db->exec("UPDATE users SET madv = 'TH'");
        $page = 'nhap_kh_baoduong_dvlth.php';
        self::assertStringContainsString('Tải lên và xem trước', $this->request('GET', [], false, false, $page, true));
        self::assertStringContainsString('Status: 403',
            $this->request('POST', ['nam' => 2026], false, false, $page, true));
        $db->exec("UPDATE users SET madv = 'KTKT'");
        self::assertStringContainsString('Status: 403', $this->request('GET', [], false, false, $page, true));
    }

    public function testReplaceDvlthExcelDeletesOnlyOldDvlthVersionsAfterConfirmation(): void
    {
        $db = new PDO('sqlite:' . $this->dbFile, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $db->exec("INSERT INTO kh_tam_file (id, loai, nam, don_vi, phien_ban, trang_thai, ten_file) VALUES
            (1, 'BDDK', 2027, 'ĐVLTH', 1, 'nhap', 'old1'), (2, 'BDDK', 2027, 'ĐVLTH', 2, 'da_trinh_ky', 'old2'),
            (3, 'BDDK', 2027, 'KTKT', 1, 'nhap', 'ktkt'), (4, 'HCKD', 2027, 'ĐVLTH', 1, 'nhap', 'hc'),
            (5, 'BDDK', 2026, 'ĐVLTH', 1, 'nhap', '2026');
            INSERT INTO kh_tam_baoduong (id, file_id, dong_excel, ten_thietbi, so_may) VALUES
            (1, 1, 1, 'Cũ 1', 'A'), (2, 2, 2, 'Cũ 2', 'B'), (3, 3, 3, 'KTKT', 'C'), (4, 5, 4, 'Năm cũ', 'D');
            INSERT INTO kh_tam_hieuchuan VALUES (1, 4)");
        $page = 'nhap_kh_baoduong_dvlth.php';
        $csrf = $this->hidden($this->request('GET', [], false, true, $page), 'csrf');
        $base = ['csrf' => $csrf, 'action' => 'preview', 'nam' => 2027, 'replace_old' => '1'];
        $preview = $this->request('POST', $base, true, true, $page);
        self::assertStringContainsString('Thay thế vĩnh viễn', $preview);
        self::assertStringContainsString('2 phiên bản', $preview);
        self::assertSame(5, (int)$db->query('SELECT COUNT(*) FROM kh_tam_file')->fetchColumn());
        $save = ['csrf' => $csrf, 'nam' => 2027, 'action' => 'save', 'token' => $this->hidden($preview, 'token')];
        $result = $this->request('POST', $save, false, true, $page);
        self::assertStringContainsString('đã xóa vĩnh viễn', $result);
        self::assertSame([['BDDK', '2027', 'ĐVLTH', '3']], $db->query(
            "SELECT loai, nam, don_vi, phien_ban FROM kh_tam_file WHERE loai = 'BDDK' AND nam = 2027 AND don_vi = 'ĐVLTH'"
        )->fetchAll(PDO::FETCH_NUM));
        self::assertSame(4, (int)$db->query('SELECT COUNT(*) FROM kh_tam_file')->fetchColumn());
        self::assertSame(1, (int)$db->query('SELECT COUNT(*) FROM kh_tam_hieuchuan')->fetchColumn());
        self::assertSame(['KTKT', 'Năm cũ', '<Máy>'],
            $db->query('SELECT ten_thietbi FROM kh_tam_baoduong ORDER BY id')->fetchAll(PDO::FETCH_COLUMN));
    }

    public function testReplaceDvlthRejectsChangedSnapshotAndRollsBackOnDeleteFailure(): void
    {
        $db = new PDO('sqlite:' . $this->dbFile, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $db->exec("INSERT INTO kh_tam_file (id, loai, nam, don_vi, phien_ban, ten_file) VALUES
            (1, 'BDDK', 2027, 'ĐVLTH', 1, 'old');
            INSERT INTO kh_tam_baoduong (id, file_id, dong_excel, ten_thietbi, so_may) VALUES (1, 1, 1, 'Cũ', 'A')");
        $page = 'nhap_kh_baoduong_dvlth.php';
        $csrf = $this->hidden($this->request('GET', [], false, true, $page), 'csrf');
        $base = ['csrf' => $csrf, 'action' => 'preview', 'nam' => 2027, 'replace_old' => '1'];
        $preview = $this->request('POST', $base, true, true, $page);
        $save = ['csrf' => $csrf, 'nam' => 2027, 'action' => 'save', 'token' => $this->hidden($preview, 'token')];
        $db->exec("UPDATE kh_tam_baoduong SET ten_thietbi = 'Đã sửa' WHERE id = 1");
        self::assertStringContainsString('đã thay đổi sau khi xem trước', $this->request('POST', $save, false, true, $page));
        self::assertSame(1, (int)$db->query('SELECT COUNT(*) FROM kh_tam_file')->fetchColumn());

        $preview = $this->request('POST', $base, true, true, $page);
        $save['token'] = $this->hidden($preview, 'token');
        $db->exec("CREATE TRIGGER prevent_delete BEFORE DELETE ON kh_tam_baoduong BEGIN SELECT RAISE(ABORT, 'blocked'); END");
        self::assertStringContainsString('Lỗi CSDL', $this->request('POST', $save, false, true, $page));
        self::assertSame(1, (int)$db->query('SELECT COUNT(*) FROM kh_tam_file')->fetchColumn());
        self::assertSame('Đã sửa', $db->query('SELECT ten_thietbi FROM kh_tam_baoduong WHERE id = 1')->fetchColumn());
    }

    public function testReplaceDvlthRefusesUnexpectedCalibrationLink(): void
    {
        $db = new PDO('sqlite:' . $this->dbFile, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $db->exec("INSERT INTO kh_tam_file (id, loai, nam, don_vi, phien_ban, ten_file)
                VALUES (1, 'BDDK', 2027, 'ĐVLTH', 1, 'old');
            INSERT INTO kh_tam_hieuchuan VALUES (1, 1)");
        $page = 'nhap_kh_baoduong_dvlth.php';
        $csrf = $this->hidden($this->request('GET', [], false, true, $page), 'csrf');
        $preview = $this->request('POST', ['csrf' => $csrf, 'action' => 'preview', 'nam' => 2027, 'replace_old' => '1'],
            true, true, $page);
        self::assertStringContainsString('dữ liệu hiệu chuẩn liên kết bất thường', $preview);
        self::assertSame(1, (int)$db->query('SELECT COUNT(*) FROM kh_tam_file')->fetchColumn());
        self::assertSame(1, (int)$db->query('SELECT COUNT(*) FROM kh_tam_hieuchuan')->fetchColumn());
    }

    public function testKtktPageSavesUnderItsOwnUnitAndWarnsAboutOtherTeamFile(): void
    {
        $page = 'nhap_kh_baoduong_ktkt.php';
        self::assertStringContainsString('Status: 403', $this->request('GET', [], false, false, $page));
        $csrf = $this->hidden($this->request('GET', [], false, true, $page), 'csrf');
        $preview = $this->request('POST', ['csrf' => $csrf, 'nam' => 2027, 'action' => 'preview'], true, true, $page);
        self::assertStringContainsString('đúng file của Đội KTKT', $preview);
        $token = $this->hidden($preview, 'token');
        $save = ['csrf' => $csrf, 'nam' => 2027, 'action' => 'save', 'token' => $token];
        // Bản xem trước của KTKT không được lưu qua trang ĐVLTH.
        $dvlCsrf = $this->hidden($this->request('GET'), 'csrf');
        self::assertStringContainsString('hết hạn', $this->request('POST', ['csrf' => $dvlCsrf] + $save));
        self::assertStringContainsString('Đã lưu 1 thiết bị', $this->request('POST', $save, false, true, $page));
        $db = new PDO('sqlite:' . $this->dbFile);
        self::assertSame(['KTKT'], $db->query('SELECT don_vi FROM kh_tam_file')->fetchAll(PDO::FETCH_COLUMN));
        self::assertStringNotContainsString('&lt;Máy&gt;', $this->request('GET'));
        self::assertStringContainsString('&lt;Máy&gt;', $this->request('GET', [], false, true, $page));
    }

    public function testPvtUserCanImportOnlyIntoPvtStaging(): void
    {
        $workbook = new Spreadsheet();
        $sheet = $workbook->getActiveSheet();
        $sheet->fromArray(['STT', 'Tên thiết bị', 'Số S/N', 'Năm SX', 'Thực hiện', null, 'Năm 2027', null, null, null, 'Ghi chú'], null, 'A1');
        $sheet->fromArray(['Chính', 'Phụ trợ', 'Quí 1', 'Quí 2', 'Quí 3', 'Quí 4'], null, 'E2');
        $sheet->setCellValue('B3', 'I. KIỂM ĐỊNH CONTAINER VẬN CHUYỂN VẬT LIỆU NỔ');
        $sheet->mergeCells('B3:K3');
        $sheet->fromArray([1, 'Container v/c VLN-CN', 'EXP - 03', 2012, 'XSCTBĐVL', 'BAN VT-HC'], null, 'A4');
        $sheet->getStyle('J4')->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
            ->getStartColor()->setRGB('FFFF00');
        (new Xlsx($workbook))->save($this->excelFile);
        $workbook->disconnectWorksheets();

        $page = 'nhap_kh_baoduong_pvt.php';
        $csrf = $this->hidden($this->request('GET', [], false, false, $page), 'csrf');
        $preview = $this->request('POST', ['csrf' => $csrf, 'nam' => 2027, 'action' => 'preview'], true, false, $page);
        self::assertStringContainsString('BẢN CHƯA LƯU', $preview);
        self::assertStringContainsString('I. KIỂM ĐỊNH CONTAINER VẬN CHUYỂN VẬT LIỆU NỔ', $preview);
        self::assertStringNotContainsString('đúng file của đơn vị', $preview);

        $token = $this->hidden($preview, 'token');
        $saved = $this->request('POST', ['csrf' => $csrf, 'nam' => 2027, 'action' => 'save', 'token' => $token],
            false, false, $page);
        self::assertStringContainsString('Đã lưu 1 thiết bị', $saved);

        $db = new PDO('sqlite:' . $this->dbFile);
        self::assertSame('PVT', $db->query('SELECT don_vi FROM kh_tam_file')->fetchColumn());
        self::assertSame(
            ['I. KIỂM ĐỊNH CONTAINER VẬN CHUYỂN VẬT LIỆU NỔ', 'BAN VT-HC', 'FFFF00'],
            $db->query('SELECT nhom, donvi_phu, mau_qui_4 FROM kh_tam_baoduong')->fetch(PDO::FETCH_NUM)
        );
        $db->exec("UPDATE users SET madv = 'TV' WHERE stt = 1");
        self::assertStringContainsString('Status: 403', $this->request('GET', [], false, false, $page));
    }
}
