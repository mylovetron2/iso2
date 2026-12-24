<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class BddkTh2027SyncWebTest extends TestCase
{
    private string $cgi;
    private string $bootstrap;
    private string $dbFile;
    private string $sessionId;

    protected function setUp(): void
    {
        $this->cgi = dirname(PHP_BINARY) . DIRECTORY_SEPARATOR . (PHP_OS_FAMILY === 'Windows' ? 'php-cgi.exe' : 'php-cgi');
        if (!is_file($this->cgi) || !extension_loaded('pdo_sqlite')) {
            self::markTestSkipped('Cần php-cgi và PDO SQLite để kiểm tra giao diện.');
        }
        $this->bootstrap = tempnam(sys_get_temp_dir(), 'bddk_web_boot_');
        $this->dbFile = tempnam(sys_get_temp_dir(), 'bddk_web_db_');
        $this->sessionId = 'bddkweb' . bin2hex(random_bytes(12));
        file_put_contents($this->bootstrap, <<<'PHP'
<?php
ini_set('session.save_path', sys_get_temp_dir());
session_id(getenv('BDD_TEST_SESSION'));
session_start();
function requireAuth(): void {}
function isLoggedIn(): bool { return false; }
function hasAdminAccount(): bool { return getenv('BDD_TEST_ADMIN') === '1'; }
function getDBConnection(bool $debug = false): PDO {
    return new PDO('sqlite:' . getenv('BDD_TEST_DB'), null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
}
PHP);
        $db = new PDO('sqlite:' . $this->dbFile, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $db->exec("CREATE TABLE import_temp_bddk (id INTEGER PRIMARY KEY, stt INTEGER, ten_thietbi TEXT, so_serial TEXT,
            nam_sx TEXT, donvi_lam_chinh TEXT, donvi_lam_phu TEXT, qui_1 TEXT, qui_2 TEXT, qui_3 TEXT, qui_4 TEXT, ghi_chu TEXT);
            CREATE TABLE thietbi_iso (stt INTEGER PRIMARY KEY, tenvt TEXT, somay TEXT, madv TEXT);
            CREATE TABLE ke_hoach_bao_duong_dinh_ky_iso (id INTEGER PRIMARY KEY, thietbi_id INTEGER, nam INTEGER,
            ten_thietbi TEXT, so_serial TEXT, qui_1 TEXT, qui_2 TEXT, qui_3 TEXT, qui_4 TEXT);
            CREATE TABLE baoduong_dinhky_chitiet_iso (kehoach_id INTEGER);
            INSERT INTO import_temp_bddk VALUES (1, 5, '<Thiết bị>', 'S1', '2011', 'Xưởng', 'TH', '', 'TO', '', '', '');
            INSERT INTO thietbi_iso VALUES (1, 'Thiết bị', 'S1', 'TH');
            INSERT INTO ke_hoach_bao_duong_dinh_ky_iso VALUES (1, 1, 2027, 'Thiết bị', 'S1', 'TP', '', '', '')");
    }

    protected function tearDown(): void
    {
        foreach ([$this->bootstrap ?? '', $this->dbFile ?? '', sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'sess_' . ($this->sessionId ?? '')] as $path) {
            if ($path !== '' && is_file($path)) {
                unlink($path);
            }
        }
    }

    private function request(string $method, array $data = [], bool $admin = true): string
    {
        $body = http_build_query($data);
        $script = realpath(__DIR__ . '/../sync_bddk_th_2027.php');
        $env = getenv();
        $env['BDD_TEST_SESSION'] = $this->sessionId;
        $env['BDD_TEST_ADMIN'] = $admin ? '1' : '0';
        $env['BDD_TEST_DB'] = $this->dbFile;
        $env['REDIRECT_STATUS'] = '1';
        $env['GATEWAY_INTERFACE'] = 'CGI/1.1';
        $env['SERVER_PROTOCOL'] = 'HTTP/1.1';
        $env['SERVER_NAME'] = 'localhost';
        $env['SERVER_PORT'] = '80';
        $env['REQUEST_METHOD'] = $method;
        $env['SCRIPT_FILENAME'] = $script;
        $env['SCRIPT_NAME'] = '/sync_bddk_th_2027.php';
        $env['DOCUMENT_ROOT'] = dirname($script);
        $env['CONTENT_TYPE'] = 'application/x-www-form-urlencoded';
        $env['CONTENT_LENGTH'] = (string)strlen($body);
        $process = proc_open(
            [$this->cgi, '-d', 'auto_prepend_file=' . $this->bootstrap],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            null,
            $env
        );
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
        $fields = (new DOMXPath($document))->query('//input[@name="' . $name . '"]');
        self::assertGreaterThan(0, $fields->length);
        return $fields->item(0)->getAttribute('value');
    }

    public function testWebPreviewConfirmationAndStaleData(): void
    {
        self::assertStringContainsString('Status: 403', $this->request('GET', [], false));
        $page = $this->request('GET');
        self::assertStringContainsString('Xem trước đồng bộ', $page);
        $csrf = $this->field($page, 'csrf_token');
        $badCsrf = $this->request('POST', ['mode' => 'preview', 'csrf_token' => 'invalid']);
        self::assertStringContainsString('Status: 400', $badCsrf);
        $withoutPreview = $this->request('POST', ['mode' => 'apply', 'csrf_token' => $csrf, 'preview_token' => 'invalid']);
        self::assertStringContainsString('Hãy xem trước lại', $withoutPreview);

        $preview = $this->request('POST', ['mode' => 'preview', 'csrf_token' => $csrf]);
        self::assertStringContainsString('chưa ghi dữ liệu', $preview);
        self::assertStringContainsString('&lt;Thiết bị&gt;', $preview);
        self::assertStringNotContainsString('<Thiết bị>', $preview);
        $token = $this->field($preview, 'preview_token');
        $db = new PDO('sqlite:' . $this->dbFile);
        self::assertSame('TP', $db->query('SELECT qui_1 FROM ke_hoach_bao_duong_dinh_ky_iso')->fetchColumn());
        $db->exec("UPDATE import_temp_bddk SET qui_2 = 'TP'");
        $stale = $this->request('POST', ['mode' => 'apply', 'csrf_token' => $csrf, 'preview_token' => $token]);
        self::assertStringContainsString('Dữ liệu đã thay đổi', $stale);
        self::assertSame('TP', $db->query('SELECT qui_1 FROM ke_hoach_bao_duong_dinh_ky_iso')->fetchColumn());

        $preview = $this->request('POST', ['mode' => 'preview', 'csrf_token' => $csrf]);
        $token = $this->field($preview, 'preview_token');
        $applied = $this->request('POST', ['mode' => 'apply', 'csrf_token' => $csrf, 'preview_token' => $token]);
        self::assertStringContainsString('Đã ghi các thay đổi', $applied);
        self::assertSame(['', 'TP'], $db->query('SELECT qui_1, qui_2 FROM ke_hoach_bao_duong_dinh_ky_iso')->fetch(PDO::FETCH_NUM));
        $repeat = $this->request('POST', ['mode' => 'apply', 'csrf_token' => $csrf, 'preview_token' => $token]);
        self::assertStringContainsString('Hãy xem trước lại', $repeat);
    }

    public function testInvalidSourceBytesAreShownAsSkippedWithoutBreakingPreview(): void
    {
        $db = new PDO('sqlite:' . $this->dbFile);
        $db->exec("UPDATE import_temp_bddk SET ghi_chu = CAST(X'FF' AS TEXT)");
        $csrf = $this->field($this->request('GET'), 'csrf_token');
        $preview = $this->request('POST', ['mode' => 'preview', 'csrf_token' => $csrf]);
        self::assertStringContainsString('chưa ghi dữ liệu', $preview);
        self::assertStringContainsString('không phải UTF-8 hợp lệ (cột ghi_chu)', $preview);
        self::assertStringNotContainsString('name="preview_token"', $preview);
        self::assertTrue(mb_check_encoding($preview, 'UTF-8'));
        self::assertSame('TP', $db->query('SELECT qui_1 FROM ke_hoach_bao_duong_dinh_ky_iso')->fetchColumn());
    }

    public function testCliPreviewReportsInvalidSourceBytesWithoutJsonFailure(): void
    {
        $db = new PDO('sqlite:' . $this->dbFile);
        $db->exec("UPDATE import_temp_bddk SET ghi_chu = CAST(X'FF' AS TEXT)");
        $env = getenv();
        $env['BDD_TEST_SESSION'] = $this->sessionId;
        $env['BDD_TEST_ADMIN'] = '1';
        $env['BDD_TEST_DB'] = $this->dbFile;
        $process = proc_open(
            [PHP_BINARY, '-d', 'auto_prepend_file=' . $this->bootstrap, realpath(__DIR__ . '/../sync_bddk_th_2027.php')],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            null,
            $env
        );
        self::assertIsResource($process);
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $errors = stream_get_contents($pipes[2]);
        fclose($pipes[2]);
        self::assertSame(0, proc_close($process), $errors);
        self::assertStringContainsString('không phải UTF-8 hợp lệ (cột ghi_chu)', $output);
        self::assertTrue(mb_check_encoding($output, 'UTF-8'));
        self::assertSame('TP', $db->query('SELECT qui_1 FROM ke_hoach_bao_duong_dinh_ky_iso')->fetchColumn());
    }
}
