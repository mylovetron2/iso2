<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../controllers/KeHoachBaoDuongNamTiepController.php';

final class KeHoachNamTiepHoMayTest extends TestCase
{
    private PDO $db;
    private KeHoachBaoDuongNamTiepController $controller;
    private array $previousSession;

    protected function setUp(): void
    {
        $this->previousSession = $_SESSION ?? [];
        $_SESSION = ['user_id' => 1];
        $this->db = new PDO('sqlite::memory:');
        $this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->db->exec("CREATE TABLE users (stt INTEGER, madv TEXT);
            CREATE TABLE homay_iso (ten_homay TEXT, donvi TEXT);
            CREATE TABLE thietbi_iso (stt INTEGER, ngayktsd TEXT, homay TEXT, mamay TEXT);
            CREATE TABLE ke_hoach_bao_duong_dinh_ky_iso
                (id INTEGER, thietbi_id INTEGER, nam INTEGER, ten_thietbi TEXT, so_serial TEXT);
            INSERT INTO users VALUES (1, 'TV');
            INSERT INTO homay_iso VALUES ('Cây thông thử vỉa', 'TV'), ('Trạm thử vỉa', 'TV'),
                ('Trạm thử vỉa', 'TV'), ('Khác', 'KHI'), ('', 'TV');
            INSERT INTO thietbi_iso VALUES (10, '2020-01-01', 'Cây thông thử vỉa', 'MA-10');
            INSERT INTO ke_hoach_bao_duong_dinh_ky_iso VALUES
                (1, 10, 2027, 'Thiết bị A', ''), (2, NULL, 2027, 'Thiết bị B', '')");
        $this->controller = (new ReflectionClass(KeHoachBaoDuongNamTiepController::class))->newInstanceWithoutConstructor();
        $parent = new ReflectionClass(KeHoachBaoDuongDinhKyController::class);
        foreach (['db' => $this->db, 'userIsAdmin' => true] as $name => $value) {
            $property = $parent->getProperty($name);
            $property->setAccessible(true);
            $property->setValue($this->controller, $value);
        }
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->previousSession;
    }

    private function callController(string $name, mixed ...$arguments): mixed
    {
        $method = new ReflectionMethod(KeHoachBaoDuongNamTiepController::class, $name);
        $method->setAccessible(true);
        return $method->invoke($this->controller, ...$arguments);
    }

    public function testOptionsAreLimitedToTheLoggedInUnit(): void
    {
        self::assertSame(['Cây thông thử vỉa', 'Trạm thử vỉa'], $this->callController('loadHoMayOptions'));
    }

    public function testAccountWithoutUnitGetsNoOptions(): void
    {
        $this->db->exec("UPDATE users SET madv = '' WHERE stt = 1");
        self::assertSame([], $this->callController('loadHoMayOptions'));
    }

    public function testPlanRowsShowLinkedDeviceFamily(): void
    {
        $plans = $this->callController('fetchPlans', 2027, '');
        self::assertSame('Cây thông thử vỉa', $plans[0]['homay']);
        self::assertSame('MA-10', $plans[0]['mamay']);
        self::assertNull($plans[1]['homay']);
        self::assertNull($plans[1]['mamay']);
    }
}
