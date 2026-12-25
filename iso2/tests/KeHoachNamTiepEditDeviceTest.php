<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../controllers/KeHoachBaoDuongNamTiepController.php';

final class KeHoachNamTiepEditDeviceTest extends TestCase
{
    private PDO $db;
    private KeHoachBaoDuongNamTiepController $controller;
    private array $session;

    protected function setUp(): void
    {
        $this->session = $_SESSION ?? [];
        $_SESSION = ['user_id' => 1];
        $this->db = new PDO('sqlite::memory:');
        $this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->db->exec("CREATE TABLE users (stt INTEGER, madv TEXT);
            CREATE TABLE homay_iso (ten_homay TEXT, donvi TEXT);
            CREATE TABLE thietbi_iso (stt INTEGER, mavt TEXT, tenvt TEXT, somay TEXT, model TEXT, homay TEXT, madv TEXT, ngayktsd TEXT, mamay TEXT);
            CREATE TABLE ke_hoach_bao_duong_dinh_ky_iso (id INTEGER, thietbi_id INTEGER, nam INTEGER, ten_thietbi TEXT, so_serial TEXT);
            INSERT INTO users VALUES (1, 'TV');
            INSERT INTO homay_iso VALUES ('Trạm thử vỉa', 'TV'), ('Khác', 'KHI');
            INSERT INTO thietbi_iso VALUES (10, 'A', 'Tên cũ', 'S1', '', 'Cũ', 'TV', '2020-07-12', 'A-S1'),
                (11, 'A', 'Khác', 'S2', '', '', 'TV', '2020-01-01', 'A-S2'),
                (12, 'B', 'Ngoài đơn vị', 'S3', '', '', 'KHI', '2020-01-01', 'B-S3');
            INSERT INTO ke_hoach_bao_duong_dinh_ky_iso VALUES (5, 10, 2027, 'Tên kế hoạch', 'S1')");
        $this->controller = (new ReflectionClass(KeHoachBaoDuongNamTiepController::class))->newInstanceWithoutConstructor();
        $parent = new ReflectionClass(KeHoachBaoDuongDinhKyController::class);
        foreach (['db' => $this->db, 'userIsAdmin' => false] as $name => $value) {
            $property = $parent->getProperty($name);
            $property->setAccessible(true);
            $property->setValue($this->controller, $value);
        }
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->session;
    }

    private function callController(string $name, mixed ...$arguments): mixed
    {
        $method = new ReflectionMethod(KeHoachBaoDuongNamTiepController::class, $name);
        $method->setAccessible(true);
        return $method->invoke($this->controller, ...$arguments);
    }

    public function testUpdateChangesDeviceOnlyAndPreservesDayWhenYearIsUnchanged(): void
    {
        $device = $this->callController('findEditableDevice', 10);
        $result = $this->callController('updateDeviceDetails', $device, [
            'tenvt' => 'Tên mới', 'somay' => 'S4', 'mamay' => 'MM-10', 'nam_sx' => '2020',
        ]);
        self::assertSame('Tên mới', $result['tenvt']);
        self::assertSame('S4', $result['somay']);
        self::assertSame('MM-10', $result['mamay']);
        self::assertSame('Cũ', $this->db->query('SELECT homay FROM thietbi_iso WHERE stt = 10')->fetchColumn());
        self::assertSame('2020-07-12', $result['ngayktsd']);
        self::assertSame(['Tên kế hoạch', 'S1'], $this->db->query('SELECT ten_thietbi, so_serial FROM ke_hoach_bao_duong_dinh_ky_iso')->fetch(PDO::FETCH_NUM));

        $result = $this->callController('updateDeviceDetails', $result, [
            'tenvt' => 'Tên mới', 'somay' => 'S4', 'mamay' => 'MM-10', 'nam_sx' => '2021',
        ]);
        self::assertSame('2021-01-01', $result['ngayktsd']);
    }

    public function testPlanRowsUseCurrentDeviceNameWithoutChangingSavedPlanName(): void
    {
        $plans = $this->callController('fetchPlans', 2027, '');
        self::assertSame('Tên kế hoạch', $plans[0]['ten_thietbi']);
        self::assertSame('Tên cũ', $plans[0]['device_tenvt']);

        $device = $this->callController('findEditableDevice', 10);
        $this->callController('updateDeviceDetails', $device, [
            'tenvt' => 'Tên mới', 'somay' => 'S1', 'mamay' => 'A-S1', 'nam_sx' => '',
        ]);

        $plans = $this->callController('fetchPlans', 2027, 'Tên mới');
        self::assertCount(1, $plans);
        self::assertSame('Tên kế hoạch', $plans[0]['ten_thietbi']);
        self::assertSame('Tên mới', $plans[0]['device_tenvt']);
    }

    public function testBlankMachineCodeIsGeneratedFromMaterialCodeAndSerial(): void
    {
        $device = $this->callController('findEditableDevice', 10);
        $result = $this->callController('updateDeviceDetails', $device, [
            'tenvt' => 'Tên cũ', 'somay' => 'S9', 'mamay' => '  ', 'nam_sx' => '',
        ]);
        self::assertSame('A-S9', $result['mamay']);
    }

    public function testNewRowSendsMachineCodeAndStoresItOnExistingDevice(): void
    {
        $view = file_get_contents(__DIR__ . '/../views/kehoachbaoduongdinhky/ke_hoach_nam_tiep.php');
        self::assertStringContainsString('id="new-mamay"', $view);
        self::assertStringContainsString("mamay: document.getElementById('new-mamay').value.trim()", $view);

        $this->callController('updateMachineCode', 10, 'MM-NEW');
        self::assertSame('MM-NEW', $this->db->query('SELECT mamay FROM thietbi_iso WHERE stt = 10')->fetchColumn());
    }

    public function testOtherUnitIsNotEditable(): void
    {
        self::assertNull($this->callController('findEditableDevice', 12));
    }

    public function testNhomLoaiIsSavedWhenColumnExistsAndIgnoredWhenMissing(): void
    {
        $base = ['tenvt' => 'Tên cũ', 'somay' => 'S1', 'mamay' => 'A-S1', 'nam_sx' => '', 'nhom_loai' => 'Vỏ trạm tời'];
        $device = $this->callController('findEditableDevice', 10);
        self::assertArrayNotHasKey('nhom_loai', $device);
        $result = $this->callController('updateDeviceDetails', $device, $base);
        self::assertArrayNotHasKey('nhom_loai', $result);

        $this->db->exec('ALTER TABLE thietbi_iso ADD COLUMN nhom_loai TEXT');
        $this->setNhomLoaiColumnCache(null);
        $device = $this->callController('findEditableDevice', 10);
        $result = $this->callController('updateDeviceDetails', $device, $base);
        self::assertSame('Vỏ trạm tời', $result['nhom_loai']);
        self::assertSame(['Trạm thử vỉa', 'Vỏ trạm tời'], $this->callController('loadNhomLoaiOptions'));

        $result = $this->callController('updateDeviceDetails', $result, ['nhom_loai' => '  '] + $base);
        self::assertSame('', (string)$result['nhom_loai']);
    }

    public function testNhomLoaiOptionsIncludeUnitCatalogAndExistingGroupsWithoutDuplicates(): void
    {
        $this->db->exec("ALTER TABLE thietbi_iso ADD COLUMN nhom_loai TEXT;
            INSERT INTO homay_iso VALUES ('Đường ống, đầu nối', 'TV'), ('Riêng đơn vị khác', 'KHI');
            UPDATE thietbi_iso SET nhom_loai = 'Đường ống, đầu nối' WHERE stt = 10;
            UPDATE thietbi_iso SET nhom_loai = 'Nhóm cũ' WHERE stt = 11");
        $options = $this->callController('loadNhomLoaiOptions', 'TV');
        self::assertEqualsCanonicalizing(['Trạm thử vỉa', 'Đường ống, đầu nối', 'Nhóm cũ'], $options);
        self::assertSame(['Khác', 'Riêng đơn vị khác'], $this->callController('loadNhomLoaiOptions', 'KHI'));
    }

    private function setNhomLoaiColumnCache(?bool $value): void
    {
        $property = new ReflectionProperty(KeHoachBaoDuongNamTiepController::class, 'nhomLoaiColumn');
        $property->setAccessible(true);
        $property->setValue($this->controller, $value);
    }

    public function testBlankYearClearsExistingDateAndInvalidYearIsRejected(): void
    {
        $device = $this->callController('findEditableDevice', 10);
        $input = ['tenvt' => 'Tên cũ', 'somay' => 'S1', 'mamay' => 'A-S1', 'nam_sx' => ''];
        $result = $this->callController('updateDeviceDetails', $device, $input);
        self::assertSame('1970-01-01', $result['ngayktsd']);
        $input['nam_sx'] = '20x0';
        $this->expectException(InvalidArgumentException::class);
        $this->callController('updateDeviceDetails', $result, $input);
    }

    public function testDuplicateSerialIsRejected(): void
    {
        $device = $this->callController('findEditableDevice', 10);
        $this->expectException(InvalidArgumentException::class);
        $this->callController('updateDeviceDetails', $device, [
            'tenvt' => 'Tên cũ', 'somay' => 'S2', 'mamay' => 'A-S1', 'nam_sx' => '',
        ]);
    }

    public function testFamilyFieldIsNotRequiredForDeviceEdits(): void
    {
        $device = $this->callController('findEditableDevice', 10);
        self::assertArrayNotHasKey('homay', $device);
        $result = $this->callController('updateDeviceDetails', $device, [
            'tenvt' => 'Tên cũ', 'somay' => 'S1', 'mamay' => 'A-S1', 'nam_sx' => '',
        ]);
        self::assertSame('Cũ', $this->db->query('SELECT homay FROM thietbi_iso WHERE stt = 10')->fetchColumn());
        self::assertArrayNotHasKey('homay', $result);
    }
}
