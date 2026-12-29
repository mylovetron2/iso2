<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/** Trang kehoachbaoduong2027.php dùng dữ liệu Excel đã import của KTKT / ĐVLTH / PVT. */
final class KeHoachNamTiepStagedTest extends TestCase
{
    private const ID = 1000000000;

    private string $cgi;
    private string $bootstrap;
    private string $dbFile;
    private string $sessionId;
    private PDO $db;

    protected function setUp(): void
    {
        $this->cgi = dirname(PHP_BINARY) . DIRECTORY_SEPARATOR . (PHP_OS_FAMILY === 'Windows' ? 'php-cgi.exe' : 'php-cgi');
        if (!is_file($this->cgi) || !extension_loaded('pdo_sqlite')) {
            self::markTestSkipped('Cần php-cgi và PDO SQLite.');
        }
        $this->bootstrap = tempnam(sys_get_temp_dir(), 'nt_boot_');
        $this->dbFile = tempnam(sys_get_temp_dir(), 'nt_db_');
        $this->sessionId = 'nt' . bin2hex(random_bytes(12));
        file_put_contents($this->bootstrap, <<<'PHP'
<?php
ini_set('session.save_path', sys_get_temp_dir());
session_id(getenv('NT_TEST_SESSION'));
session_start();
$_SESSION['user_id'] = 1;
function requireAuth(): void {}
function isLoggedIn(): bool { return false; }
function hasPermission(string $permission): bool { return str_starts_with($permission, 'kehoachbaoduong.'); }
function hasRole(string $role): bool { return getenv('NT_TEST_ADMIN') === '1'; }
function hasAdminAccount(): bool { return getenv('NT_TEST_ADMIN') === '1'; }
function getDBConnection(bool $debug = false): PDO {
    return new PDO('sqlite:' . getenv('NT_TEST_DB'), null, null,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
}
PHP);
        $this->db = new PDO('sqlite:' . $this->dbFile, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $this->db->exec("CREATE TABLE users (stt INTEGER, madv TEXT);
            INSERT INTO users VALUES (1, 'KTKT');
            CREATE TABLE donvi_iso (madv TEXT, tendv TEXT);
            CREATE TABLE homay_iso (ten_homay TEXT, donvi TEXT);
            CREATE TABLE thietbi_iso (stt INTEGER, mavt TEXT, tenvt TEXT, somay TEXT, model TEXT, madv TEXT, ngayktsd TEXT, mamay TEXT, nhom_loai TEXT);
            INSERT INTO thietbi_iso VALUES (1, 'A', 'Máy trong danh mục', '10002832', '', 'KTKT', '2011-01-01', 'MM-001', ''),
                (2, 'B', 'Chỉ có ở KH chính', 'S-CU', '', 'KTKT', '2011-01-01', 'MM-002', ''),
                (3, 'C', 'Máy của TH', 'S-TH', '', 'TH', '2011-01-01', 'MM-003', ''),
                (4, 'D', 'Máy của TV', 'S-TV', '', 'TV', '2011-01-01', 'MM-004', '');
            CREATE TABLE ke_hoach_bao_duong_dinh_ky_iso (id INTEGER PRIMARY KEY, thietbi_id INTEGER, nam INTEGER, ten_thietbi TEXT,
                so_serial TEXT, nhomsc TEXT, qui_1 TEXT, qui_2 TEXT, qui_3 TEXT, qui_4 TEXT, qui_1_hoantat INTEGER, qui_2_hoantat INTEGER,
                qui_3_hoantat INTEGER, qui_4_hoantat INTEGER, donvi_lam_chinh TEXT, donvi_lam_phu TEXT, ghi_chu TEXT, created_by TEXT,
                nguon_hoso TEXT, hososcbd_id INTEGER, hososcbd_doi_id INTEGER);
            INSERT INTO ke_hoach_bao_duong_dinh_ky_iso (id, thietbi_id, nam, ten_thietbi, so_serial, qui_1, qui_1_hoantat) VALUES
                (1, 1, 2026, 'Máy trong danh mục', '10002832', 'TO', 1),
                (2, 2, 2026, 'Chỉ có ở KH chính', 'S-CU', 'TO', 0),
                (3, 3, 2026, 'Máy của TH', 'S-TH', 'TO', 0),
                (4, 4, 2026, 'Máy của TV', 'S-TV', 'TO', 0);
            CREATE TABLE hososcbd_iso (stt INTEGER, hoso TEXT, ngayth TEXT, ngaykt TEXT, ttktafter TEXT, ghichufinal TEXT,
                mavt TEXT, somay TEXT, model TEXT);
            CREATE TABLE ngthuchien_iso (stt INTEGER, mahoso TEXT, hoten TEXT);
            CREATE TABLE hososcbd_doi_iso (stt INTEGER, ngayth TEXT, ngaykt TEXT, ghichufinal TEXT, nguoi_thuc_hien_iso TEXT, ttktafter TEXT,
                mavt TEXT, somay TEXT, model TEXT);
            CREATE TABLE baoduong_dinhky_chitiet_iso (id INTEGER, kehoach_id INTEGER, nguoi_thuc_hien TEXT);
            CREATE TABLE hososcbd_pending_edits (id INTEGER, hososcbd_stt INTEGER, record_type TEXT, status TEXT, data_json TEXT);
            CREATE TABLE kh_tam_file (id INTEGER PRIMARY KEY, loai TEXT, nam INTEGER, don_vi TEXT, phien_ban INTEGER,
                trang_thai TEXT DEFAULT 'nhap',
                ten_file TEXT, nguoi_nhap TEXT);
            CREATE TABLE kh_tam_baoduong (id INTEGER PRIMARY KEY, file_id INTEGER, dong_excel INTEGER, nhom TEXT, stt TEXT,
                ten_thietbi TEXT, so_may TEXT, ma_may TEXT, nam_sx TEXT, donvi_chinh TEXT, donvi_phu TEXT, qui_1 TEXT, qui_2 TEXT,
                qui_3 TEXT, qui_4 TEXT, mau_qui_1 TEXT, mau_qui_2 TEXT, mau_qui_3 TEXT, mau_qui_4 TEXT,
                thang_1 INTEGER DEFAULT 0, thang_2 INTEGER DEFAULT 0, thang_3 INTEGER DEFAULT 0, thang_4 INTEGER DEFAULT 0,
                thang_5 INTEGER DEFAULT 0, thang_6 INTEGER DEFAULT 0, thang_7 INTEGER DEFAULT 0, thang_8 INTEGER DEFAULT 0,
                thang_9 INTEGER DEFAULT 0, thang_10 INTEGER DEFAULT 0, thang_11 INTEGER DEFAULT 0, thang_12 INTEGER DEFAULT 0,
                ghi_chu TEXT, may_id INTEGER);
            CREATE TABLE activity_logs (user_id INTEGER, username TEXT, table_name TEXT, action TEXT, record_id INTEGER,
                old_data TEXT, new_data TEXT, ip_address TEXT, user_agent TEXT);
            INSERT INTO kh_tam_file (id, loai, nam, don_vi, phien_ban, trang_thai)
                VALUES (1, 'BDDK', 2027, 'KTKT', 1, 'nhap'), (2, 'BDDK', 2027, 'KTKT', 2, 'nhap'),
                (3, 'BDDK', 2027, 'ĐVLTH', 1, 'nhap');
            INSERT INTO kh_tam_baoduong (id, file_id, dong_excel, nhom, stt, ten_thietbi, so_may, nam_sx, donvi_chinh, donvi_phu,
                    qui_1, qui_2, qui_3, qui_4, mau_qui_1, mau_qui_2, ghi_chu) VALUES
                (1, 1, 4, '', '1', 'Bản import cũ', 'OLD', '2011', '', 'KTKT', 'TO', '', '', '', '', '', ''),
                (2, 2, 4, 'I. MÁY GIẾNG - TRẠM ĐO', '1', 'MPL 024', '10002832', '2011', 'XSCTBĐVL', 'KTKT', 'TO', 'TP', '', '', 'FFFF00', 'FFC000', ''),
                (3, 2, 5, 'II. TRẠM TỜI', '2', 'Tời WLU', 'WLU-01', '2015', 'XSCTBĐVL', 'KTKT', '', '', 'TO', '', '', '', 'Ghi Excel'),
                (4, 3, 20, 'I. MÁY GIẾNG\n1. MÁY HLS', '7', 'GTET', '11533904', '2011', 'XSCTBĐVL', 'ĐVLTH', 'TO', '', '', '', '', '', '')");
    }

    protected function tearDown(): void
    {
        unset($this->db);
        foreach ([$this->bootstrap ?? '', $this->dbFile ?? '', sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'sess_' . ($this->sessionId ?? '')] as $path) {
            if ($path !== '' && is_file($path)) {
                unlink($path);
            }
        }
    }

    private function request(
        string $query = '',
        ?array $json = null,
        string $token = '',
        bool $admin = false,
        string $entry = 'kehoachbaoduong2027.php',
        ?string $formBody = null,
        string $formType = 'application/x-www-form-urlencoded'
    ): string
    {
        $body = $formBody ?? ($json === null ? '' : json_encode($json));
        $script = realpath(__DIR__ . '/../' . $entry);
        $env = getenv();
        $env['NT_TEST_SESSION'] = $this->sessionId;
        $env['NT_TEST_ADMIN'] = $admin ? '1' : '0';
        $env['NT_TEST_DB'] = $this->dbFile;
        $env['REDIRECT_STATUS'] = '1';
        $env['GATEWAY_INTERFACE'] = 'CGI/1.1';
        $env['SERVER_PROTOCOL'] = 'HTTP/1.1';
        $env['SERVER_NAME'] = 'localhost';
        $env['SERVER_PORT'] = '80';
        $env['REQUEST_METHOD'] = $json === null && $formBody === null ? 'GET' : 'POST';
        $env['QUERY_STRING'] = $query;
        $env['SCRIPT_FILENAME'] = $script;
        $env['SCRIPT_NAME'] = '/' . $entry;
        $env['CONTENT_TYPE'] = $formBody === null ? 'application/json' : $formType;
        $env['CONTENT_LENGTH'] = (string)strlen($body);
        $env['HTTP_X_CSRF_TOKEN'] = $token;
        $process = proc_open([$this->cgi, '-d', 'display_errors=0', '-d', 'auto_prepend_file=' . $this->bootstrap],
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

    private function page(string $query = '', bool $admin = false): DOMXPath
    {
        $html = $this->request($query, null, '', $admin);
        self::assertStringContainsString('id="plan-table"', $html);
        $document = new DOMDocument();
        @$document->loadHTML('<?xml encoding="UTF-8">' . substr($html, strpos($html, "\r\n\r\n") + 4));
        return new DOMXPath($document);
    }

    /** @return string[] */
    private function names(DOMXPath $page): array
    {
        $names = [];
        foreach ($page->query('//tr[contains(@class, "plan-row")]/td[contains(@class, "name-cell")]') as $cell) {
            $names[] = trim($cell->childNodes->item(0)->textContent);
        }
        return $names;
    }

    private function token(): string
    {
        self::assertSame(1, preg_match('/const csrfToken = "([a-f0-9]+)"/', $this->request(), $match));
        return $match[1];
    }

    private function post(string $action, array $data, string $token, bool $admin = false): array
    {
        $response = $this->request("action=$action", $data, $token, $admin);
        $body = substr($response, strpos($response, "\r\n\r\n") + 4);
        $result = json_decode($body, true);
        self::assertIsArray($result, $response);
        return $result;
    }

    private function row(int $id): array|false
    {
        return $this->db->query("SELECT * FROM kh_tam_baoduong WHERE id = $id")->fetch(PDO::FETCH_ASSOC);
    }

    public function testTeamSeesLatestImportWithPreviousYearReference(): void
    {
        $page = $this->page();
        self::assertSame(['MPL 024', 'Tời WLU'], $this->names($page));
        $first = '//tr[@id="plan-row-' . (self::ID + 2) . '"]';
        self::assertSame('MM-001', trim($page->evaluate("string($first/td[contains(@class, 'device-mamay')])")));
        self::assertSame('MÁY GIẾNG - TRẠM ĐO', trim($page->evaluate("string($first/td[contains(@class, 'device-nhomloai')])")));
        self::assertSame('2011', trim($page->evaluate("string($first/td[contains(@class, 'device-year')])")));
        self::assertSame(1, $page->query("$first//i[contains(@class, 'fa-check')]")->length);
        self::assertSame(2, $page->query("$first//button[contains(@class, 'q-btn') and contains(@class, 'active')]")->length);
        self::assertSame(['Tời WLU'], $this->names($this->page('search=wlu')));
    }

    public function testEditsAreSavedToStagedRowsOnly(): void
    {
        $token = $this->token();
        $main = $this->db->query('SELECT * FROM ke_hoach_bao_duong_dinh_ky_iso ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
        $ids = ['plan_id' => self::ID + 2, 'ref_id' => 1];

        self::assertTrue($this->post('saveQuarter', $ids + ['quarters' => [1 => 'TO', 2 => '', 3 => 'TP', 4 => '']], $token)['success']);
        $row = $this->row(2);
        self::assertSame(['TO', '', 'TP'], [$row['qui_1'], $row['qui_2'], $row['qui_3']]);
        self::assertSame(['FFFF00', null], [$row['mau_qui_1'], $row['mau_qui_2']]);

        self::assertTrue($this->post('saveDonVi', $ids + ['donvi_lam_chinh' => 'KTKT', 'donvi_lam_phu' => 'TV'], $token)['success']);
        self::assertTrue($this->post('saveGhiChu', $ids + ['ghi_chu' => 'Đã sửa'], $token)['success']);
        self::assertSame(['KTKT', 'TV', 'Đã sửa'], [$this->row(2)['donvi_chinh'], $this->row(2)['donvi_phu'], $this->row(2)['ghi_chu']]);

        $device = $this->post('getDevice', ['device_id' => self::ID + 2], $token)['device'];
        self::assertSame(['MPL 024', '10002832', 'MM-001'], [$device['tenvt'], $device['somay'], $device['mamay']]);
        $form = ['device_id' => self::ID + 2, 'tenvt' => 'MPL 024 A', 'somay' => '10002832', 'mamay' => 'MM-001',
            'nhom_loai' => $device['nhom_loai'], 'nam_sx' => '2012'];
        $saved = $this->post('saveDevice', $form, $token);
        self::assertTrue($saved['staged']);
        $row = $this->row(2);
        self::assertSame(['MPL 024 A', '2012', 'I. MÁY GIẾNG - TRẠM ĐO', null], [$row['ten_thietbi'], $row['nam_sx'], $row['nhom'], $row['ma_may']]);
        self::assertTrue($this->post('saveDevice', ['mamay' => 'MM-MOI'] + $form, $token)['success']);
        self::assertSame('MM-MOI', $this->row(2)['ma_may']);

        self::assertSame($main, $this->db->query('SELECT * FROM ke_hoach_bao_duong_dinh_ky_iso ORDER BY id')->fetchAll(PDO::FETCH_ASSOC));
        self::assertSame('Máy trong danh mục', $this->db->query('SELECT tenvt FROM thietbi_iso WHERE stt = 1')->fetchColumn());
    }

    private function rowCountOf(string $table, string $where): int
    {
        return (int)$this->db->query("SELECT COUNT(*) FROM $table WHERE $where")->fetchColumn();
    }

    public function testDeletingRemovesDeviceAndBothYearsForGood(): void
    {
        $this->db->exec("INSERT INTO thietbi_iso (stt, mavt, tenvt, somay, model, madv) VALUES (5, 'E', 'Máy TV cũ', 'S-E', '', 'TV');
            INSERT INTO ke_hoach_bao_duong_dinh_ky_iso (id, thietbi_id, nam, ten_thietbi, so_serial, qui_2) VALUES
            (5, 5, 2026, 'Máy TV cũ', 'S-E', 'TO'),
            (10, 4, 2027, 'Máy của TV', 'S-TV', 'TO'), (11, 4, 2027, 'Máy của TV', 'S-TV', 'TP')");
        $token = $this->token();

        // Tài khoản đội KTKT không xóa được thiết bị đơn vị khác, nhưng xóa được của đơn vị mình.
        self::assertFalse($this->post('deleteRow', ['plan_id' => 10], $token)['success']);
        self::assertSame(1, $this->rowCountOf('thietbi_iso', 'stt = 4'));
        self::assertTrue($this->post('deleteRow', ['plan_id' => self::ID + 2], $token)['success']);

        self::assertTrue($this->post('deleteRow', ['plan_id' => 10], $token, true)['success']);
        self::assertTrue($this->post('deleteRow', ['plan_id' => 0, 'ref_id' => 5], $token, true)['success']);

        self::assertFalse($this->row(2));
        self::assertSame(0, $this->rowCountOf('thietbi_iso', 'stt IN (1, 4, 5)'));
        self::assertSame(0, $this->rowCountOf('ke_hoach_bao_duong_dinh_ky_iso', 'thietbi_id IN (1, 4, 5)'));
        $names = $this->names($this->page('', true));
        self::assertSame([], array_intersect(['MPL 024', 'Máy của TV', 'Máy TV cũ'], $names));
        self::assertContains('Tời WLU', $names);
    }

    public function testDeletingIsRefusedWhenDeviceHasRepairDossierOrOtherYearPlan(): void
    {
        $this->db->exec("INSERT INTO hososcbd_iso (stt, mavt, somay, model) VALUES (1, 'D', 'S-TV', '');
            INSERT INTO thietbi_iso (stt, mavt, tenvt, somay, model, madv) VALUES (5, 'E', 'Máy TV cũ', 'S-E', '', 'TV');
            INSERT INTO ke_hoach_bao_duong_dinh_ky_iso (id, thietbi_id, nam, ten_thietbi, so_serial) VALUES
            (5, 5, 2026, 'Máy TV cũ', 'S-E'), (20, 5, 2025, 'Máy TV cũ', 'S-E')");
        $token = $this->token();

        foreach ([4 => 'hồ sơ sửa chữa', 5 => 'năm 2025'] as $refId => $reason) {
            $result = $this->post('deleteRow', ['ref_id' => $refId], $token, true);
            self::assertFalse($result['success']);
            self::assertStringContainsString($reason, $result['message']);
        }
        self::assertSame(2, $this->rowCountOf('thietbi_iso', 'stt IN (4, 5)'));
        self::assertSame(3, $this->rowCountOf('ke_hoach_bao_duong_dinh_ky_iso', 'thietbi_id IN (4, 5)'));
    }

    public function testAddAndDeleteRowsAndRejectForeignOrOldVersionRows(): void
    {
        $token = $this->token();
        $new = ['ten_thietbi' => 'Máy mới', 'so_serial' => 'N-1', 'nhom_loai' => 'TRẠM TỜI', 'nam_sx' => '2020',
            'quarters' => [1 => '', 2 => 'TO', 3 => '', 4 => ''], 'donvi_lam_phu' => 'KTKT'];
        $added = $this->post('addRow', $new, $token);
        self::assertTrue($added['success']);
        $row = $this->row($added['plan_id'] - self::ID);
        self::assertSame([2, 'II. TRẠM TỜI', '3', 'TO'], [(int)$row['file_id'], $row['nhom'], $row['stt'], $row['qui_2']]);
        self::assertContains('Máy mới', $this->names($this->page()));
        self::assertFalse($this->post('addRow', $new, $token)['success']);

        self::assertTrue($this->post('deleteRow', ['plan_id' => $added['plan_id']], $token)['success']);
        self::assertFalse($this->row($added['plan_id'] - self::ID));

        foreach ([1, 4] as $id) {
            self::assertFalse($this->post('deleteRow', ['plan_id' => self::ID + $id], $token)['success']);
            self::assertFalse($this->post('saveGhiChu', ['plan_id' => self::ID + $id, 'ghi_chu' => 'x'], $token)['success']);
            self::assertNotFalse($this->row($id));
            self::assertSame('', $this->row($id)['ghi_chu']);
        }
    }

    public function testAdminSeesBothImportsAndOtherUnitsFromMainPlan(): void
    {
        $names = $this->names($this->page('', true));
        sort($names);
        $expected = ['GTET', 'MPL 024', 'Máy của TV', 'Tời WLU'];
        sort($expected);
        self::assertSame($expected, $names);
    }

    public function testDvlthKeepsExcelSttAndTeamWithoutImportKeepsMainPlan(): void
    {
        $this->db->exec("UPDATE users SET madv = 'TH'");
        $page = $this->page();
        self::assertSame(['GTET'], $this->names($page));
        self::assertSame('7', trim($page->evaluate('string(//tr[contains(@class, "plan-row")]/td[contains(@class, "stt-cell")])')));
        self::assertSame(2, $page->query('//button[@disabled and (contains(., "Nhập mới BDDK ĐVLTH")'
            . ' or contains(., "Cập nhật loại máy ĐVLTH"))]')->length);
        self::assertSame(0, $page->query('//a[starts-with(@href, "nhap_kh_baoduong_dvlth.php")'
            . ' or @href="cap_nhat_loai_may_dvlth_web.php"]')->length);

        $this->db->exec("DELETE FROM kh_tam_file WHERE don_vi = 'ĐVLTH'");
        self::assertSame(['Máy của TH'], $this->names($this->page()));
        $this->db->exec('DROP TABLE kh_tam_file');
        self::assertSame(['Máy của TH'], $this->names($this->page()));
    }

    public function testPvtUsesLatestStagedPlanInsteadOfMainPlanRows(): void
    {
        $this->db->exec("UPDATE users SET madv = 'PVT';
            INSERT INTO thietbi_iso VALUES (5, 'PVT-OLD', 'Máy PVT trong kế hoạch chính', 'SN-PVT', '', 'PVT', '2012-01-01', 'PVT-001', '');
            INSERT INTO ke_hoach_bao_duong_dinh_ky_iso (id, thietbi_id, nam, ten_thietbi, so_serial, qui_1)
                VALUES (5, 5, 2027, 'Máy PVT trong kế hoạch chính', 'SN-PVT', 'TO');
            INSERT INTO kh_tam_file (id, loai, nam, don_vi, phien_ban, trang_thai) VALUES (4, 'BDDK', 2027, 'PVT', 1, 'nhap');
            INSERT INTO kh_tam_baoduong (id, file_id, dong_excel, nhom, stt, ten_thietbi, so_may, ma_may, nam_sx,
                donvi_chinh, donvi_phu, qui_1, qui_2, qui_3, qui_4, mau_qui_1, mau_qui_4, ghi_chu)
                VALUES (5, 4, 4, 'I. CONTAINER VẬT LIỆU NỔ', '1', 'Container PVT', 'EXP-03',
                    'PVT-001', '2012', 'XSCTBĐVL', 'BAN VT-HC', '', '', '', '', 'FFFF00', 'FFC000', '')");

        $page = $this->page();
        self::assertSame(['Container PVT'], $this->names($page));
        $stagedRow = '//tr[@data-plan-id="' . (self::ID + 5) . '"]';
        self::assertSame('PVT-001', trim($page->evaluate("string($stagedRow/td[contains(@class, 'device-mamay')])")));
        self::assertSame(1, $page->query("$stagedRow//button[contains(@class, 'q1') and @data-mark='TO' and contains(@class, 'active')]")->length);
        self::assertSame(1, $page->query("$stagedRow//button[contains(@class, 'q4') and @data-mark='TP' and contains(@class, 'active')]")->length);
        self::assertSame(0, $page->query("//tr[@data-plan-id='5']")->length);

        $adminNames = $this->names($this->page('', true));
        self::assertContains('Container PVT', $adminNames);
        self::assertContains('MPL 024', $adminNames);
    }

    public function testXsctbdvlImagePlanShowsQuartersAndKeepsPrintedMonths(): void
    {
        $this->db->exec("UPDATE users SET madv = 'XSCTBĐVL';
            INSERT INTO kh_tam_file (id, loai, nam, don_vi, phien_ban, trang_thai) VALUES (4, 'BDDK', 2027, 'XSCTBĐVL', 1, 'nhap');
            INSERT INTO kh_tam_baoduong (id, file_id, dong_excel, nhom, stt, ten_thietbi, so_may, nam_sx,
                donvi_chinh, donvi_phu, qui_1, qui_2, thang_1, thang_2, thang_3, ghi_chu)
                VALUES (5, 4, 1, '', '1', 'Biến áp nguồn cấp cho máy RSCT Halliburton', '02', '',
                    '', '', 'TO', '', 1, 1, 1, 'Người/Đơn vị quản lý thiết bị: Vũ Xuân Diệu')");
        $this->db->exec("INSERT INTO donvi_iso VALUES ('XSCTBĐVL', 'Xưởng SCTBĐVL')");

        $page = $this->page();
        $row = '//tr[@id="plan-row-' . (self::ID + 5) . '"]';
        self::assertSame(4, $page->query('//th[contains(@class, "q-col")]')->length);
        self::assertSame(1, $page->query("$row//button[contains(@class, 'q-btn') and contains(@class, 'active')]")->length);
        self::assertSame(1, $page->query("$row//button[contains(@class, 'q1') and @data-mark='TO']")->length);
        self::assertSame('Người/Đơn vị quản lý thiết bị: Vũ Xuân Diệu',
            $page->evaluate("string($row/td[last()]/input[contains(@class, 'note-input')]/@value)"));

        $export = $this->request('action=exportWordMauMoi');
        $file = tempnam(sys_get_temp_dir(), 'nt_xsct_docx_');
        try {
            file_put_contents($file, substr($export, strpos($export, "\r\n\r\n") + 4));
            $zip = new ZipArchive();
            self::assertTrue($zip->open($file) === true);
            $xml = (string)$zip->getFromName('word/document.xml');
            $zip->close();
        } finally {
            unlink($file);
        }
        $devicePosition = strpos($xml, 'Biến áp nguồn');
        self::assertNotFalse($devicePosition);
        $rowStart = strrpos(substr($xml, 0, $devicePosition), '<w:tr');
        $rowEnd = strpos($xml, '</w:tr>', $devicePosition);
        self::assertNotFalse($rowStart);
        self::assertNotFalse($rowEnd);
        $deviceXml = substr($xml, $rowStart, $rowEnd + strlen('</w:tr>') - $rowStart);
        self::assertSame(3, substr_count($deviceXml, 'FFFF00'));

        $token = $this->token();
        $months = fn(int $id): string => implode('', array_map(
            fn(int $month): int => (int)$this->row($id)['thang_' . $month],
            range(1, 12)
        ));
        $save = fn(array $quarters): array => $this->post(
            'saveQuarter',
            ['plan_id' => self::ID + 5, 'quarters' => $quarters],
            $token
        );
        $this->db->exec('UPDATE kh_tam_baoduong SET thang_1 = 0 WHERE id = 5');

        // Đổi TO thành TP giữ nguyên tháng chép từ ảnh; quý mới chọn lấy cả ba tháng.
        self::assertTrue($save([1 => 'TP', 2 => 'TO', 3 => '', 4 => ''])['success']);
        self::assertSame('011111000000', $months(5));
        $page = $this->page();
        self::assertSame(1, $page->query("$row//button[contains(@class, 'q1') and @data-mark='TP' and contains(@class, 'active')]")->length);
        self::assertSame(1, $page->query("$row//button[contains(@class, 'q2') and @data-mark='TO' and contains(@class, 'active')]")->length);

        self::assertTrue($save([1 => '', 2 => 'TO', 3 => '', 4 => ''])['success']);
        self::assertSame('000111000000', $months(5));
        self::assertSame(1, $this->page()->query("$row//button[contains(@class, 'q-btn') and contains(@class, 'active')]")->length);

        $added = $this->post('addRow', [
            'ten_thietbi' => 'Thiết bị XSCT mới', 'so_serial' => 'XSCT-NEW',
            'quarters' => [1 => '', 2 => '', 3 => '', 4 => 'TP'],
            'donvi_lam_chinh' => '', 'donvi_lam_phu' => '', 'ghi_chu' => '',
        ], $token);
        self::assertTrue($added['success']);
        self::assertSame('000000000111', $months($added['plan_id'] - self::ID));
        self::assertSame('TP', $this->row($added['plan_id'] - self::ID)['qui_4']);
    }

    public function testXsctbdvlImportPageShowsTheImageTranscription(): void
    {
        $this->db->exec("UPDATE users SET madv = 'XSCTBĐVL'");
        $html = $this->request('', null, '', false, 'nhap_kh_baoduong_xsctbdvl.php');
        self::assertStringContainsString('Nạp kế hoạch BDDK XSCTBĐVL năm 2027 từ hình', $html);
        self::assertStringContainsString('Nạp 29 dòng vào bảng tạm', $html);
        self::assertSame(29, substr_count($html, 'Người/Đơn vị quản lý thiết bị:'));
        self::assertSame(1, preg_match('/name="csrf_token" value="([a-f0-9]+)"/', $html, $match));
        $response = $this->request(
            '',
            null,
            '',
            false,
            'nhap_kh_baoduong_xsctbdvl.php',
            http_build_query(['csrf_token' => $match[1], 'action' => 'save'])
        );
        self::assertStringContainsString('Location: nhap_kh_baoduong_xsctbdvl.php', $response);
        self::assertSame(29, (int)$this->db->query('SELECT COUNT(*) FROM kh_tam_baoduong WHERE file_id = 4')->fetchColumn());
        self::assertSame('XSCTBĐVL', $this->db->query('SELECT don_vi FROM kh_tam_file WHERE id = 4')->fetchColumn());
        $afterImport = $this->request('', null, '', false, 'nhap_kh_baoduong_xsctbdvl.php');
        self::assertStringContainsString('Đã nạp dữ liệu XSCTBĐVL; nút Nạp đã được gỡ.', $afterImport);
        self::assertStringNotContainsString('Nạp 29 dòng vào bảng tạm', $afterImport);
        self::assertStringNotContainsString('nhap_kh_baoduong_xsctbdvl.php', $this->request());
    }

    public function testXsctbdvlExcelImportMergesIntoCurrentListWithoutDuplicates(): void
    {
        $this->db->exec("UPDATE users SET madv = 'XSCTBĐVL';
            INSERT INTO kh_tam_file (id, loai, nam, don_vi, phien_ban) VALUES (4, 'BDDK', 2027, 'XSCTBĐVL', 1);
            INSERT INTO kh_tam_baoduong (id, file_id, dong_excel, nhom, stt, ten_thietbi, so_may, qui_1, qui_2, qui_3, qui_4,
                thang_2, ghi_chu) VALUES (5, 4, 1, '', '1', 'Thiết bị đã có', 'OLD-1', 'TO', '', '', '', 1, 'Giữ nguyên');
            INSERT INTO thietbi_iso VALUES (9, 'V', 'Vỏ trạm đo', 'ML-04', '', 'TV', '2011-01-01', 'MM-009', '');
            INSERT INTO ke_hoach_bao_duong_dinh_ky_iso (id, thietbi_id, nam, ten_thietbi, so_serial, qui_3, qui_3_hoantat,
                donvi_lam_chinh) VALUES (9, 9, 2026, 'Vỏ trạm đo', 'ML-04', 'TO', 1, 'XSCTBĐVL')");

        $book = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sheet = $book->getActiveSheet();
        $sheet->fromArray([
            ['STT', 'Họ máy', 'Tên thiết bị', 'Số S/N', 'Nhóm SC', 'Quí 1', 'Quí 2', 'Quí 3', 'Quí 4',
                'Đơn vị làm chính', 'Đơn vị làm phụ', 'Ghi chú'],
            [1, 'Container', 'Vỏ trạm đo', 'ML-04', '', '', '✓', '', '', 'XSCTBĐVL', 'TV', ''],
            [1, 'Container', 'Vỏ trạm đo', 'ML-04', '', '', '', '', 'TP', 'XSCTBĐVL', 'TV', ''],
            [2, '', 'Thiết bị  đã có', 'old-1', '', '', '', '', '', 'XSCTBĐVL', 'TV', ''],
            [3, '', 'Máy của đội khác', 'X', '', '', '', '', '', 'CNM', 'ĐVLTH', ''],
        ]);
        foreach (['G2', 'H4'] as $cell) {
            $sheet->getStyle($cell)->getFill()->setFillType('solid')->getStartColor()->setRGB('C6EFCE');
        }
        $file = tempnam(sys_get_temp_dir(), 'nt_xlsx_');
        try {
            (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save($file);
            $content = (string)file_get_contents($file);
        } finally {
            unlink($file);
        }

        $page = 'nhap_kh_baoduong_xsctbdvl_excel.php';
        self::assertSame(1, preg_match('/name="csrf_token" value="([a-f0-9]+)"/',
            $this->request('', null, '', false, $page), $csrf));
        $boundary = 'nt' . bin2hex(random_bytes(8));
        $body = '';
        foreach (['csrf_token' => $csrf[1], 'action' => 'preview'] as $name => $value) {
            $body .= "--$boundary\r\nContent-Disposition: form-data; name=\"$name\"\r\n\r\n$value\r\n";
        }
        $body .= "--$boundary\r\nContent-Disposition: form-data; name=\"excel\"; filename=\"kh.xlsx\"\r\n"
            . "Content-Type: application/octet-stream\r\n\r\n$content\r\n--$boundary--\r\n";
        $preview = $this->request('', null, '', false, $page, $body, "multipart/form-data; boundary=$boundary");
        self::assertStringContainsString('1 mới, 1 đã có sẽ bỏ qua', $preview);
        self::assertSame(1, preg_match('/name="token" value="([a-f0-9]+)"/', $preview, $token));

        $saved = $this->request('', null, '', false, $page,
            http_build_query(['csrf_token' => $csrf[1], 'action' => 'save', 'token' => $token[1]]));
        self::assertStringContainsString('Đã thêm 1 thiết bị; bỏ qua 1', $saved);
        $rows = $this->db->query('SELECT * FROM kh_tam_baoduong WHERE file_id = 4 ORDER BY dong_excel')->fetchAll(PDO::FETCH_ASSOC);
        self::assertSame(['Thiết bị đã có', 'Vỏ trạm đo'], array_column($rows, 'ten_thietbi'));
        self::assertSame(['Giữ nguyên', ''], array_column($rows, 'ghi_chu'));
        self::assertSame(['Container', 'TV', '', 'TO', '', 'TP'], [
            $rows[1]['nhom'], $rows[1]['donvi_phu'], $rows[1]['qui_1'], $rows[1]['qui_2'], $rows[1]['qui_3'], $rows[1]['qui_4'],
        ]);
        self::assertSame([0, 1, 0, 1], array_map(
            fn(int $month): int => (int)$rows[1]["thang_$month"],
            [3, 4, 7, 12]
        ));

        // Kế hoạch chính của thiết bị này (thuộc đơn vị TV) thành dòng tham khảo, không hiện thêm một dòng riêng.
        $admin = $this->page('', true);
        self::assertCount(1, array_keys($this->names($admin), 'Vỏ trạm đo', true));
        $row = '//tr[@id="plan-row-' . (self::ID + (int)$rows[1]['id']) . '"]';
        self::assertSame(1, $admin->query("$row//i[contains(@class, 'fa-check')]")->length);
        self::assertSame(1, $this->page()->query('//a[@href="nhap_kh_baoduong_xsctbdvl_excel.php"]')->length);
    }

    public function testWordExportUsesImportedRows(): void
    {
        $response = $this->request('action=exportWord');
        $file = tempnam(sys_get_temp_dir(), 'nt_docx_');
        try {
            file_put_contents($file, substr($response, strpos($response, "\r\n\r\n") + 4));
            $zip = new ZipArchive();
            self::assertTrue($zip->open($file) === true);
            $xml = (string)$zip->getFromName('word/document.xml');
            $zip->close();
        } finally {
            unlink($file);
        }
        self::assertStringContainsString('MPL 024', $xml);
        self::assertStringContainsString('TRẠM TỜI', $xml);
        self::assertStringNotContainsString('Chỉ có ở KH chính', $xml);
    }
}
