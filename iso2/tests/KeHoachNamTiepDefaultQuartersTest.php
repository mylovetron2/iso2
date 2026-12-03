<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../controllers/KeHoachBaoDuongNamTiepController.php';

final class KeHoachNamTiepDefaultQuartersTest extends TestCase
{
    public function testDefaultsUsePlannedQuartersInsteadOfCompletionFlags(): void
    {
        $controller = (new ReflectionClass(KeHoachBaoDuongNamTiepController::class))->newInstanceWithoutConstructor();
        $defaultQuarters = new ReflectionMethod(KeHoachBaoDuongNamTiepController::class, 'defaultQuarters');
        $defaultQuarters->setAccessible(true);

        self::assertSame(
            [1 => 'TO', 2 => '', 3 => 'TO', 4 => ''],
            $defaultQuarters->invoke($controller, [
                'qui_1' => 'TP',
                'qui_1_hoantat' => 0,
                'qui_2' => '',
                'qui_2_hoantat' => 1,
                'qui_3' => 'TO',
                'qui_3_hoantat' => 0,
            ])
        );
        self::assertSame([1 => '', 2 => '', 3 => '', 4 => ''], $defaultQuarters->invoke($controller, null));
    }
}
