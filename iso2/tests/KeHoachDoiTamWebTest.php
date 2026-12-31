<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class KeHoachDoiTamWebTest extends TestCase
{
    private string $cgi;
    private string $bootstrap;
    private string $dbFile;
    private string $sessionId;

    protected function setUp(): void
    {
        $this->cgi = dirname(PHP_BINARY) . DIRECTORY_SEPARATOR . (PHP_OS_FAMILY === 'Windows' ? 'php-cgi.exe' : 'php-cgi');
        if (!is_file($this->cgi) || !extension_loaded('pdo_sqlite')) {
            self::markTestSkipped('Cần php-cgi và PDO SQLite.');
        }
        $this->bootstrap = tempnam(sys_get_temp_dir(), 'ktkt_boot_');
        $this->dbFile = tempnam(sys_get_temp_dir(), 'ktkt_db_');
        $this->sessionId = 'ktkt' . bin2hex(random_bytes(12));
        file_put_contents($this->bootstrap, <<<'PHP'
<?php
ini_set('session.save_path', sys_get_temp_dir());
session_id(getenv('KTKT_TEST_SESSION'));
session_start();
$_SESSION['user_id'] = 1;
$_SESSION['kehoach_doi_delete_device_csrf'] = 'test-delete-token';
function requireAuth(): void {}
function isLoggedIn(): bool { return false; }
function hasPermission(string $permission): bool {
    return $permission === 'kehoach_kiemdinh_doi.view'
        || ($permission === 'kehoach_kiemdinh.export' && getenv('KTKT_TEST_EXPORT') === '1');
}
function hasAdminAccount(): bool { return getenv('KTKT_TEST_ADMIN') === '1'; }
function getDBConnection(bool $debug = false): PDO {
    return new PDO('sqlite:' . getenv('KTKT_TEST_DB'), null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
}
PHP);
        $db = new PDO('sqlite:' . $this->dbFile, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $months = implode(', ', array_map(static fn(int $m): string => "t$m INTEGER DEFAULT 0", range(1, 12)));
        $db->exec("CREATE TABLE users (stt INTEGER, madv TEXT);
            INSERT INTO users VALUES (1, 'KTKT');
            CREATE TABLE kehoach_kiemdinh_2026_iso (nam_kehoach INTEGER);
            INSERT INTO kehoach_kiemdinh_2026_iso VALUES (2026);
            CREATE TABLE kh_tam_file (id INTEGER PRIMARY KEY, loai TEXT, nam INTEGER, don_vi TEXT, phien_ban INTEGER, trang_thai TEXT);
            CREATE TABLE kh_tam_hieuchuan (id INTEGER PRIMARY KEY, file_id INTEGER, dong_excel INTEGER, stt TEXT, nhom TEXT,
                ten_thietbi TEXT, ky_hieu TEXT, so_may TEXT, hang_sx TEXT, noi_thuc_hien TEXT, $months, chu_so_huu TEXT, ghi_chu TEXT,
                ten_moi TEXT, nam_sx TEXT, ghi_chu_thang TEXT, may_id INTEGER);
            CREATE TABLE kh_tam_may (id INTEGER PRIMARY KEY, hckd_stt INTEGER);
            CREATE TABLE activity_logs (user_id INTEGER, username TEXT, table_name TEXT, action TEXT, record_id INTEGER,
                old_data TEXT, new_data TEXT, ip_address TEXT, user_agent TEXT);
            INSERT INTO kh_tam_file VALUES (1, 'HCKD', 2027, 'KTKT', 1, 'nhap');
            INSERT INTO kh_tam_hieuchuan (id, file_id, dong_excel, stt, nhom, ten_thietbi, so_may, t1, t6, t12, chu_so_huu)
                VALUES (1, 1, 1, '1', 'I. Nhóm', '<Thiết bị>', '006', 1, 1, 1, 'KTKT')");
    }

    protected function tearDown(): void
    {
        foreach ([$this->bootstrap ?? '', $this->dbFile ?? '', sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'sess_' . ($this->sessionId ?? '')] as $path) {
            if ($path !== '' && is_file($path)) {
                unlink($path);
            }
        }
    }

    private function request(string $method, string $query, array $data = [], bool $admin = false, string $page = 'kehoach_thietbi_doi.php', bool $canExport = true): string
    {
        $body = http_build_query($data);
        $script = realpath(__DIR__ . '/../' . $page);
        $env = getenv();
        $env['KTKT_TEST_SESSION'] = $this->sessionId;
        $env['KTKT_TEST_ADMIN'] = $admin ? '1' : '0';
        $env['KTKT_TEST_EXPORT'] = $canExport ? '1' : '0';
        $env['KTKT_TEST_DB'] = $this->dbFile;
        $env['REDIRECT_STATUS'] = '1';
        $env['GATEWAY_INTERFACE'] = 'CGI/1.1';
        $env['SERVER_PROTOCOL'] = 'HTTP/1.1';
        $env['SERVER_NAME'] = 'localhost';
        $env['SERVER_PORT'] = '80';
        $env['REQUEST_METHOD'] = $method;
        $env['QUERY_STRING'] = $query;
        $env['SCRIPT_FILENAME'] = $script;
        $env['SCRIPT_NAME'] = '/' . $page;
        $env['DOCUMENT_ROOT'] = dirname($script);
        $env['CONTENT_TYPE'] = 'application/x-www-form-urlencoded';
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

    private function field(string $html, string $name): string
    {
        $document = new DOMDocument();
        @$document->loadHTML('<?xml encoding="UTF-8">' . $html);
        $items = (new DOMXPath($document))->query('//form[@id="ktkt-row-1"]/input[@name="' . $name . '"]');
        self::assertSame(1, $items->length);
        return $items->item(0)->getAttribute('value');
    }

    public function testKtktShowsEditableStagedDataAndRejectsInvalidCsrf(): void
    {
        $html = $this->request('GET', 'nam=2027');
        self::assertStringNotContainsString('Phiên bản 1', $html);
        self::assertStringNotContainsString('Bản nháp', $html);
        self::assertStringNotContainsString('Dữ liệu bảng tạm; chưa liên kết hồ sơ hoặc kết quả thực hiện.', $html);
        self::assertStringContainsString('1 thiết bị', $html);
        self::assertStringContainsString('&lt;Thiết bị&gt;', $html);
        self::assertStringContainsString('006', $html);
        self::assertSame(3, substr_count($html, 'class="ktkt-month ktkt-month-on"'));
        self::assertStringContainsString('name="nam"', $html);
        self::assertStringContainsString('value="2026"', $html);
        self::assertStringContainsString('name="months[]"', $html);
        self::assertStringContainsString('<option value="quarter" selected>Quý tăng dần</option>', $this->request('GET', 'nam=2027&sort=quarter'));

        $post = $this->request('POST', '', ['nam' => 2027, 'action' => 'clear']);
        self::assertStringContainsString('Status: 403', $post);
        $db = new PDO('sqlite:' . $this->dbFile);
        self::assertSame(1, (int)$db->query('SELECT COUNT(*) FROM kh_tam_hieuchuan')->fetchColumn());
    }

    public function testAdminCanSelectKtktAndMissingVersionIsReported(): void
    {
        self::assertStringContainsString('1 thiết bị', $this->request('GET', 'nam=2027&bophansh=KTKT', [], true));
        $db = new PDO('sqlite:' . $this->dbFile);
        $db->exec('DELETE FROM kh_tam_file');
        self::assertStringContainsString('Chưa có kế hoạch tạm KTKT năm 2027', $this->request('GET', 'nam=2027'));
        $db->exec('DROP TABLE kh_tam_file');
        $response = $this->request('GET', 'nam=2027');
        self::assertStringContainsString('Status: 500', $response);
        self::assertStringContainsString('Không tải được kế hoạch tạm', $response);
    }

    public function testSaveSignedPlanEditAddClearAndPreventStaleOrForeignRows(): void
    {
        $db = new PDO('sqlite:' . $this->dbFile, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $db->exec("UPDATE kh_tam_file SET trang_thai = 'da_trinh_ky' WHERE id = 1;
            INSERT INTO kh_tam_file VALUES (2, 'HCKD', 2027, 'TV', 1, 'nhap');
            INSERT INTO kh_tam_hieuchuan (id, file_id, dong_excel, ten_thietbi, t1) VALUES (2, 2, 1, 'Đội khác', 1)");
        $html = $this->request('GET', 'nam=2027');
        self::assertStringContainsString('chỉnh sửa trực tiếp bản đã trình ký', $html);
        $base = ['nam' => 2027, 'csrf' => $this->field($html, 'csrf'), 'file_id' => 1, 'row_id' => 1, 'row_token' => $this->field($html, 'row_token')];
        $plan = ['action' => 'plan', 'noi_thuc_hien' => 'Xưởng mới', 'chu_so_huu' => 'Đơn vị', 'months' => ['2', '9']];
        // Dòng đang có 3 tháng (1, 6, 12): giữ nguyên thì lưu được, đổi sang bộ khác hơn 2 tháng thì không.
        $keep = ['months' => ['1', '6', '12'], 'noi_thuc_hien' => 'Xưởng cũ'] + $plan;
        self::assertStringContainsString('"success":true', $this->request('POST', 'nam=2027', $base + $keep));
        $base['row_token'] = $this->field($this->request('GET', 'nam=2027'), 'row_token');
        $rejected = $this->request('POST', 'nam=2027', $base + ['months' => ['2', '6', '12']] + $plan);
        self::assertStringContainsString('Status: 400', $rejected);
        self::assertStringContainsString('tối đa 2 tháng', $rejected);
        $result = $this->request('POST', 'nam=2027', $base + $plan);
        self::assertStringContainsString('"success":true', $result);
        $row = $db->query('SELECT * FROM kh_tam_hieuchuan WHERE id = 1')->fetch(PDO::FETCH_ASSOC);
        self::assertSame('Xưởng mới', $row['noi_thuc_hien']);
        self::assertSame([0, 1, 0, 1, 0], array_map('intval', [$row['t1'], $row['t2'], $row['t6'], $row['t9'], $row['t12']]));
        self::assertSame('da_trinh_ky', $db->query('SELECT trang_thai FROM kh_tam_file WHERE id = 1')->fetchColumn());
        self::assertSame(2, (int)$db->query('SELECT COUNT(*) FROM activity_logs')->fetchColumn());

        self::assertStringContainsString('Status: 409', $this->request('POST', 'nam=2027', $base + $plan));
        $base['row_token'] = $this->field($this->request('GET', 'nam=2027'), 'row_token');
        self::assertStringContainsString('Status: 400', $this->request('POST', '', $base + ['action' => 'plan', 'noi_thuc_hien' => '', 'chu_so_huu' => '', 'months' => ['13']]));
        $foreign = $base;
        $foreign['row_id'] = 2;
        self::assertStringContainsString('Status: 409', $this->request('POST', '', $foreign + ['action' => 'clear']));

        $device = ['stt' => '01', 'nhom' => 'Nhóm mới', 'ten_thietbi' => 'Tên đã sửa', 'ky_hieu' => 'K', 'so_may' => '006', 'hang_sx' => 'VN', 'ghi_chu' => 'Ghi chú'];
        self::assertStringContainsString('"success":true', $this->request('POST', '', $base + ['action' => 'edit'] + $device));
        self::assertSame('Tên đã sửa', $db->query('SELECT ten_thietbi FROM kh_tam_hieuchuan WHERE id = 1')->fetchColumn());
        self::assertSame('Đội khác', $db->query('SELECT ten_thietbi FROM kh_tam_hieuchuan WHERE id = 2')->fetchColumn());

        $base['row_token'] = $this->field($this->request('GET', 'nam=2027'), 'row_token');
        self::assertStringContainsString('"success":true', $this->request('POST', '', $base + ['action' => 'clear']));
        $row = $db->query('SELECT * FROM kh_tam_hieuchuan WHERE id = 1')->fetch(PDO::FETCH_ASSOC);
        self::assertSame([0, 0, 0, 0], array_map('intval', [$row['t2'], $row['t6'], $row['t9'], $row['t12']]));
        self::assertSame('Đơn vị', $row['chu_so_huu']);

        $new = ['nam' => 2027, 'csrf' => $base['csrf'], 'file_id' => 1, 'action' => 'add',
            'noi_thuc_hien' => '', 'chu_so_huu' => 'KTKT', 'so_may' => ''] + $device;
        self::assertStringContainsString('"success":true', $this->request('POST', '', $new));
        self::assertSame(2, (int)$db->query('SELECT COUNT(*) FROM kh_tam_hieuchuan WHERE file_id = 1')->fetchColumn());
        self::assertSame('', $db->query('SELECT so_may FROM kh_tam_hieuchuan WHERE file_id = 1 ORDER BY id DESC LIMIT 1')->fetchColumn());
        $db->exec("INSERT INTO kh_tam_file VALUES (3, 'HCKD', 2027, 'KTKT', 2, 'nhap')");
        self::assertStringContainsString('Status: 409', $this->request('POST', '', $new));
    }

    public function testDvlthKeepsMultilineValuesAndGroupLevels(): void
    {
        $db = new PDO('sqlite:' . $this->dbFile, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $db->exec("UPDATE users SET madv = 'TH';
            INSERT INTO kh_tam_file VALUES (5, 'HCKD', 2027, 'ĐVLTH', 1, 'nhap');
            INSERT INTO kh_tam_hieuchuan (id, file_id, dong_excel, stt, nhom, ten_thietbi, ten_moi, so_may, nam_sx, noi_thuc_hien, ghi_chu_thang, t3, chu_so_huu)
                VALUES (10, 5, 1, '1.1', 'I. Cấp một\nCấp hai', 'Máy ĐVLTH', 'Tên OH', 'S1\nS2', '2011', 'Xưởng\nBiển', 'Khi có yêu cầu', 1, 'ĐVLTH')");

        $html = $this->request('GET', 'nam=2027');
        foreach (['Đội ĐVLTH năm 2027', 'Đổi tên mới OH', 'Năm SX', 'data-level="1"', "S1<br>\nS2", 'Khi có yêu cầu',
            '<textarea name="noi_thuc_hien"'] as $expected) {
            self::assertStringContainsString($expected, $html);
        }
        self::assertStringContainsString('<select id="ktkt-sort" name="sort"', $html);
        self::assertStringContainsString('value="quarter"', $html);
        self::assertStringNotContainsString('&lt;Thiết bị&gt;', $html);

        $document = new DOMDocument();
        @$document->loadHTML('<?xml encoding="UTF-8">' . $html);
        $value = static fn(string $name): string => (new DOMXPath($document))
            ->query('//form[@id="ktkt-row-10"]/input[@name="' . $name . '"]')->item(0)->getAttribute('value');
        $edit = ['nam' => 2027, 'csrf' => $value('csrf'), 'file_id' => 5, 'row_id' => 10, 'row_token' => $value('row_token'),
            'action' => 'edit', 'stt' => '1.1', 'nhom' => "I. Cấp một\r\nCấp hai", 'ten_thietbi' => 'Máy đã sửa', 'ten_moi' => 'Tên OH',
            'so_may' => "S1\r\nS3", 'nam_sx' => '2012', 'hang_sx' => 'VN', 'ghi_chu' => '', 'ghi_chu_thang' => 'Trước khi đi biển'];
        self::assertStringContainsString('"success":true', $this->request('POST', '', $edit));

        $row = $db->query('SELECT * FROM kh_tam_hieuchuan WHERE id = 10')->fetch(PDO::FETCH_ASSOC);
        self::assertSame(["I. Cấp một\nCấp hai", "S1\nS3", "Xưởng\nBiển", 'Trước khi đi biển', '2012'],
            [$row['nhom'], $row['so_may'], $row['noi_thuc_hien'], $row['ghi_chu_thang'], $row['nam_sx']]);
        self::assertSame('<Thiết bị>', $db->query('SELECT ten_thietbi FROM kh_tam_hieuchuan WHERE id = 1')->fetchColumn());
    }

    public function testOtherYearAndOtherTeamKeepExistingPostRoute(): void
    {
        $otherYear = $this->request('POST', '', ['nam' => 2026, 'ajax_toggle_lock' => 1]);
        self::assertStringNotContainsString('Status: 405', $otherYear);
        self::assertStringContainsString('"success":false', $otherYear);

        $db = new PDO('sqlite:' . $this->dbFile);
        $db->exec("UPDATE users SET madv = 'TV'; INSERT INTO kehoach_kiemdinh_2026_iso VALUES (2027)");
        $otherTeam = $this->request('POST', 'bophansh=KTKT', ['nam' => 2027, 'ajax_toggle_lock' => 1]);
        self::assertStringNotContainsString('Status: 405', $otherTeam);
        self::assertStringContainsString('"success":false', $otherTeam);
    }

    public function testTeamPageEditAllowsEmptySerialNumber(): void
    {
        $db = new PDO('sqlite:' . $this->dbFile, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $db->exec("CREATE TABLE thietbihckd_iso (stt INTEGER PRIMARY KEY, mavattu TEXT, tenviettat TEXT, tenthietbi TEXT,
                somay TEXT, hangsx TEXT, bophansh TEXT, chusohuu TEXT, loaitb TEXT);
            INSERT INTO thietbihckd_iso VALUES (1, 'VT', 'K', 'Máy 1', '001', '', 'KTKT', 'KTKT', '1'),
                (2, 'VT', 'K', 'Máy 2', '', '', 'KTKT', 'KTKT', '1');
            ALTER TABLE kehoach_kiemdinh_2026_iso ADD stt INTEGER;
            ALTER TABLE kehoach_kiemdinh_2026_iso ADD ten_thietbi TEXT;
            ALTER TABLE kehoach_kiemdinh_2026_iso ADD ky_hieu TEXT;
            ALTER TABLE kehoach_kiemdinh_2026_iso ADD hang_sanxuat TEXT;
            ALTER TABLE kehoach_kiemdinh_2026_iso ADD so_may TEXT;
            UPDATE kehoach_kiemdinh_2026_iso SET stt = 1, so_may = '001'");

        $response = $this->request('POST', '', ['nam' => 2026, 'ajax_edit_device' => 1, 'stt' => 1, 'mavattu' => 'VT',
            'tenviettat' => 'K', 'tenthietbi' => 'Máy 1', 'somay' => '', 'bophansh' => 'KTKT']);

        self::assertStringContainsString('"success":true', $response);
        self::assertSame('', $db->query('SELECT somay FROM thietbihckd_iso WHERE stt = 1')->fetchColumn());
        self::assertSame('', $db->query('SELECT so_may FROM kehoach_kiemdinh_2026_iso WHERE stt = 1')->fetchColumn());
    }

    public function testTeamPageAddsDevicesWithoutSerialAndStillRejectsKnownDuplicates(): void
    {
        $db = new PDO('sqlite:' . $this->dbFile, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $db->exec("UPDATE users SET madv = 'TV';
            CREATE TABLE thietbihckd_iso (stt INTEGER PRIMARY KEY, mavattu TEXT, tenviettat TEXT, tenthietbi TEXT,
                somay TEXT, hangsx TEXT, bophansh TEXT, chusohuu TEXT, loaitb TEXT, thoihankd TEXT,
                ngayktnghiemthu TEXT, tlkt TEXT, danchuan INTEGER)");

        $device = ['nam' => 2026, 'ajax_add_device' => 1, 'tenthietbi' => 'Máy không số',
            'somay' => '', 'mavattu' => '', 'bophansh' => 'TV'];
        self::assertStringContainsString('"success":true', $this->request('POST', '', $device));
        self::assertStringContainsString('"success":true', $this->request('POST', '', $device));
        self::assertSame(2, (int)$db->query("SELECT COUNT(*) FROM thietbihckd_iso WHERE somay = ''")->fetchColumn());
        $serialDevice = ['somay' => '123'] + $device;
        self::assertStringContainsString('"success":true', $this->request('POST', '', $serialDevice));
        self::assertStringContainsString('"success":false', $this->request('POST', '', $serialDevice));
        self::assertSame(3, (int)$db->query('SELECT COUNT(*) FROM thietbihckd_iso')->fetchColumn());
    }

    public function testDeleteStagedDeviceDistinguishesUnlinkedAndLinkedRecords(): void
    {
        $db = new PDO('sqlite:' . $this->dbFile, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $db->exec("CREATE TABLE thietbihckd_iso (stt INTEGER PRIMARY KEY, mavattu TEXT, bophansh TEXT);
            CREATE TABLE hosohckd_iso (thietbi_stt INTEGER, tenmay TEXT);
            ALTER TABLE kehoach_kiemdinh_2026_iso ADD COLUMN stt INTEGER;
            INSERT INTO thietbihckd_iso VALUES (10, 'M10', 'KTKT'), (11, 'M11', 'KTKT');
            INSERT INTO kh_tam_may VALUES (1, 10), (2, 11);
            INSERT INTO kh_tam_hieuchuan (id, file_id, dong_excel, ten_thietbi, may_id)
                VALUES (2, 1, 2, 'Có liên kết', 1), (3, 1, 3, 'Có hồ sơ', 2);
            INSERT INTO kehoach_kiemdinh_2026_iso (stt, nam_kehoach) VALUES (10, 2026), (10, 2027), (11, 2027);
            INSERT INTO hosohckd_iso VALUES (11, 'M11')");
        $html = $this->request('GET', 'nam=2027');
        $doc = new DOMDocument();
        @$doc->loadHTML('<?xml encoding="UTF-8">' . $html);
        $xpath = new DOMXPath($doc);
        $value = static fn(int $id, string $name): string => $xpath
            ->query('//form[@id="ktkt-row-' . $id . '"]/input[@name="' . $name . '"]')->item(0)->getAttribute('value');
        $post = fn(int $id): string => $this->request('POST', 'nam=2027', [
            'nam' => 2027, 'csrf' => $value($id, 'csrf'), 'file_id' => 1,
            'row_id' => $id, 'row_token' => $value($id, 'row_token'), 'action' => 'delete',
        ]);
        self::assertStringContainsString('danh mục chung không bị thay đổi', $post(1));
        $db->exec('UPDATE kh_tam_hieuchuan SET may_id = 1 WHERE id = 3');
        self::assertStringContainsString('Status: 409', $post(3));
        $db->exec('UPDATE kh_tam_hieuchuan SET may_id = 2 WHERE id = 3');
        self::assertStringContainsString('Status: 409', $post(3));
        self::assertSame(1, (int)$db->query('SELECT COUNT(*) FROM thietbihckd_iso WHERE stt = 11')->fetchColumn());
        self::assertStringContainsString('Đã xóa thiết bị', $post(2));
        self::assertSame(0, (int)$db->query('SELECT COUNT(*) FROM thietbihckd_iso WHERE stt = 10')->fetchColumn());
        self::assertSame(0, (int)$db->query('SELECT COUNT(*) FROM kehoach_kiemdinh_2026_iso WHERE stt = 10')->fetchColumn());
        self::assertSame(1, (int)$db->query('SELECT COUNT(*) FROM kh_tam_hieuchuan WHERE id = 3')->fetchColumn());
    }

    public function testTeamPageDeletesOnlyEligibleDevicesInItsScope(): void
    {
        $db = new PDO('sqlite:' . $this->dbFile, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $db->exec("UPDATE users SET madv = 'TV';
            CREATE TABLE thietbihckd_iso (stt INTEGER PRIMARY KEY, mavattu TEXT, bophansh TEXT);
            CREATE TABLE hosohckd_iso (thietbi_stt INTEGER, tenmay TEXT);
            ALTER TABLE kehoach_kiemdinh_2026_iso ADD COLUMN stt INTEGER;
            INSERT INTO thietbihckd_iso VALUES (10, 'M10', 'TV'), (11, 'M11', 'KTKT'), (12, 'M12', 'TV');
            INSERT INTO kehoach_kiemdinh_2026_iso (stt, nam_kehoach) VALUES (10, 2026), (10, 2027), (12, 2026);
            INSERT INTO hosohckd_iso VALUES (NULL, 'M12')");
        $base = ['nam' => 2026, 'ajax_delete_device' => 1, 'csrf' => 'test-delete-token'];
        self::assertStringContainsString('Status: 403', $this->request('POST', '', ['stt' => 10, 'csrf' => 'wrong'] + $base));
        self::assertStringContainsString('Status: 403', $this->request('POST', '', ['stt' => 11] + $base));
        self::assertStringContainsString('Status: 409', $this->request('POST', '', ['stt' => 12] + $base));
        self::assertStringContainsString('"success":true', $this->request('POST', '', ['stt' => 10] + $base));
        self::assertSame(0, (int)$db->query('SELECT COUNT(*) FROM kehoach_kiemdinh_2026_iso WHERE stt = 10')->fetchColumn());
        self::assertSame([11, 12], array_map('intval', $db->query('SELECT stt FROM thietbihckd_iso ORDER BY stt')->fetchAll(PDO::FETCH_COLUMN)));
    }

    public function testWordExportUsesStagedUnitAndPrintsMonthWindowsAndNotes(): void
    {
        $page = 'export_kehoach_2026_word.php';
        $query = 'doi=1&tam=1&nam=2027&bophansh=KTKT';
        $db = new PDO('sqlite:' . $this->dbFile, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $db->exec("UPDATE kh_tam_hieuchuan SET ky_hieu = 'KTKT-01' WHERE id = 1;
            INSERT INTO kh_tam_hieuchuan (id, file_id, dong_excel, stt, nhom, ten_thietbi)
                VALUES (5, 1, 2, '9.9', '  I.   Nhóm  ', 'KTKT chưa có tháng'),
                       (8, 1, 3, '8.8', 'II. Nhóm', 'Thiết bị nhóm hai'),
                       (9, 1, 4, '9.1', 'VII. Thiết Bị An Toàn Nghiêm Ngặt ATVSLĐ', 'Thiết bị ATVSLĐ đầu'),
                       (10, 1, 5, '9.2', 'VI. Kiểm Định Thiết Bị Nâng Hạ', 'Thiết bị nâng hạ'),
                       (11, 1, 6, '9.3', 'VII. Thiết Bị An Toàn Nghiêm Ngặt ATVSLĐ', 'Thiết bị ATVSLĐ cuối'),
                       (12, 1, 7, '9.4', 'IX. Khác', 'Thiết bị khác')");
        $html = $this->request('GET', 'nam=2027');
        self::assertStringContainsString('Xuất Word', $html);
        self::assertMatchesRegularExpression('/<select[^>]*name="nhom"[^>]*>/', $html);
        self::assertStringContainsString('<option value="I. Nhóm">I. Nhóm</option>', $html);
        self::assertStringContainsString('<option value="VI. Kiểm Định Thiết Bị Nâng Hạ">VI. Kiểm Định Thiết Bị Nâng Hạ</option>', $html);
        self::assertStringContainsString('<option value="VII. Thiết Bị An Toàn Nghiêm Ngặt ATVSLĐ">VII. Thiết Bị An Toàn Nghiêm Ngặt ATVSLĐ</option>', $html);
        $word = $this->request('GET', $query, [], false, $page);
        self::assertStringContainsString('Content-Type: application/vnd.ms-word', $word);
        self::assertStringContainsString('BM.14.02', $word);
        self::assertStringContainsString('&lt;Thiết bị&gt;', $word);
        self::assertStringContainsString('I. Nhóm', $word);
        $document = new DOMDocument();
        @$document->loadHTML('<?xml encoding="UTF-8">' . $word);
        $xpath = new DOMXPath($document);
        self::assertSame('KTKT-01', trim($xpath->evaluate('string(//tr[td[contains(., "Thiết bị")]]/td[3])')));
        self::assertSame('1', trim($xpath->evaluate('string(//tr[td[contains(., "Thiết bị")]]/td[1])')));
        self::assertSame('2', trim($xpath->evaluate('string(//tr[td[contains(., "KTKT chưa có tháng")]]/td[1])')));
        self::assertSame('1', trim($xpath->evaluate('string(//tr[td[contains(., "Thiết bị nhóm hai")]]/td[1])')));
        self::assertSame(1, $xpath->query('//tr[td[@colspan="19" and normalize-space(.)="I. Nhóm"]]')->length);
        self::assertSame(1, $xpath->query('//tr[td[@colspan="19" and normalize-space(.)="VI. Kiểm Định Thiết Bị Nâng Hạ"]]')->length);
        self::assertSame(1, $xpath->query('//tr[td[@colspan="19" and normalize-space(.)="VII. Thiết Bị An Toàn Nghiêm Ngặt ATVSLĐ"]]')->length);
        self::assertSame(1, $xpath->query('//tr[td[@colspan="19" and normalize-space(.)="IX. Khác"]]')->length);
        $groupHeaders = $xpath->query('//tr/td[@colspan="19"]');
        self::assertSame('IX. Khác', trim($groupHeaders->item($groupHeaders->length - 1)->textContent));
        self::assertSame(12, $xpath->query('//tr[td[contains(., "KTKT chưa có tháng")]]/td[position() >= 7 and position() <= 18]')->length);
        self::assertSame(0, $xpath->query('//tr[td[contains(., "KTKT chưa có tháng")]]/td[@colspan]')->length);
        $visaTable = $xpath->query('//table[contains(concat(" ", normalize-space(@class), " "), " plain ")]/tr[td[contains(., "VISA:") and following-sibling::td[contains(., "Xưởng SCTB ĐVL") and contains(., "Ký, ghi rõ họ tên")]]]');
        self::assertSame(1, $visaTable->length);
        $visaCells = $xpath->query('./td', $visaTable->item(0));
        self::assertStringContainsString('width: 6%', $visaCells->item(0)->getAttribute('style'));
        self::assertStringContainsString('<u>VISA:</u>', $document->saveHTML($visaCells->item(0)));
        self::assertStringContainsString('width: 35%', $visaCells->item(1)->getAttribute('style'));
        self::assertStringContainsString('text-align: left', $visaCells->item(1)->getAttribute('style'));
        self::assertSame(1, $xpath->query('//table[@id="hrdftrtbl"]/preceding-sibling::table[1][contains(concat(" ", normalize-space(@class), " "), " plain ")]/tr/td[contains(., "VISA:")]')->length);
        $monthCells = (new DOMXPath($document))->query('//tr[td[2][normalize-space(.)="<Thiết bị>"]]/td[position() >= 7 and position() <= 18]');
        self::assertSame(12, $monthCells->length);
        $markedMonths = [];
        foreach ($monthCells as $index => $cell) {
            if ($cell->getAttribute('class') === 'plan') $markedMonths[] = $index + 1;
        }
        self::assertSame([1, 4, 5, 6, 10, 11, 12], $markedMonths);

        $db->exec("UPDATE users SET madv = 'TH';
            INSERT INTO kh_tam_file VALUES (2, 'HCKD', 2027, 'ĐVLTH', 1, 'nhap');
            INSERT INTO kh_tam_file VALUES (3, 'HCKD', 2027, 'ĐVLTH', 2, 'huy');
            INSERT INTO kh_tam_hieuchuan (id, file_id, dong_excel, stt, nhom, ten_thietbi, ten_moi, so_may, nam_sx, ghi_chu_thang, t1, t6, t12)
            VALUES (2, 2, 1, '1.1', 'I. Máy', 'Thiết bị ĐVLTH', 'OH-DR-02', '001', '2011', 'Khi cần', 1, 1, 1),
                   (3, 3, 1, '1', 'Hủy', 'Bản hủy', '', '', '', '', 1, 0, 0),
                   (4, 2, 2, '1.2', 'I. Máy', 'Không có OH', '', '002', '', 'Kiểm tra trước khi đo', 0, 0, 0),
                   (6, 2, 3, '1.3', 'I. Máy', 'Sau sửa chữa', '', '', '', 'Chuẩn sau khi sửa chữa xong', 0, 0, 0),
                   (7, 2, 4, '1.4', 'I. Máy', 'Không có ghi chú', '', '', '', '', 0, 0, 0)");
        $dvlQuery = 'doi=1&tam=1&nam=2027&bophansh=DVLTH';
        $word = $this->request('GET', $dvlQuery, [], false, $page);
        foreach (['Thiết bị ĐVLTH', 'OH-DR-02', 'Năm SX: 2011', 'Ghi chú tháng: Khi cần', '001'] as $value) {
            self::assertStringContainsString($value, $word);
        }
        self::assertStringNotContainsString('Tên mới OH:', $word);
        $document = new DOMDocument();
        @$document->loadHTML('<?xml encoding="UTF-8">' . $word);
        $xpath = new DOMXPath($document);
        self::assertSame('OH-DR-02', trim($xpath->evaluate('string(//tr[td[contains(., "Thiết bị ĐVLTH")]]/td[3])')));
        self::assertStringNotContainsString('OH-DR-02', $xpath->evaluate('string(//tr[td[contains(., "Thiết bị ĐVLTH")]]/td[2])'));
        self::assertSame('', trim($xpath->evaluate('string(//tr[td[contains(., "Không có OH")]]/td[3])')));
        $merged = $xpath->query('//tr[td[contains(., "Không có OH")]]/td[@colspan="12"]');
        self::assertSame(1, $merged->length);
        self::assertSame('Kiểm tra trước khi đo', trim($merged->item(0)->textContent));
        self::assertStringNotContainsString('Kiểm tra trước khi đo', $xpath->evaluate('string(//tr[td[contains(., "Không có OH")]]/td[2])'));
        self::assertSame('Chuẩn sau khi sửa chữa xong', trim($xpath->evaluate('string(//tr[td[contains(., "Sau sửa chữa")]]/td[@colspan="12"])')));
        self::assertSame('', trim($xpath->evaluate('string(//tr[td[contains(., "Không có ghi chú")]]/td[@colspan="12"])')));
        self::assertSame(8, $xpath->query('//tr[td[contains(., "Không có OH")]]/td')->length);
        self::assertSame(12, $xpath->query('//tr[td[contains(., "Thiết bị ĐVLTH")]]/td[position() >= 7 and position() <= 18]')->length);
        self::assertStringNotContainsString('Bản hủy', $word);
        self::assertStringNotContainsString('&lt;Thiết bị&gt;', $word);
        self::assertSame(7, substr_count($word, 'class="plan" bgcolor="#D3D3D3"'));
        self::assertStringContainsString('Status: 403', $this->request('GET', $query, [], false, $page));
        self::assertStringContainsString('Thiết bị ĐVLTH', $this->request('GET', $dvlQuery, [], true, $page));
        self::assertStringContainsString('Status: 403', $this->request('GET', 'doi=1&tam=1&nam=2026&bophansh=DVLTH', [], true, $page));
        $denied = $this->request('GET', $dvlQuery, [], false, $page, false);
        self::assertStringContainsString('Status: 403', $denied);
        self::assertStringContainsString('Không có quyền xuất file', $denied);
        $db->exec("DELETE FROM kh_tam_file WHERE don_vi = 'ĐVLTH'");
        self::assertStringContainsString('Status: 404', $this->request('GET', $dvlQuery, [], false, $page));
    }
}
