<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../controllers/KeHoachBaoDuongNamTiepController.php';

final class KeHoachNamTiepPrintSortTest extends TestCase
{
    public function testPrintGroupItemsSortByEarliestSelectedQuarter(): void
    {
        $controller = (new ReflectionClass(KeHoachBaoDuongNamTiepController::class))->newInstanceWithoutConstructor();
        $sort = new ReflectionMethod(KeHoachBaoDuongNamTiepController::class, 'sortPrintGroupItems');
        $sort->setAccessible(true);

        $items = [
            ['name' => 'Q2', 'marks' => [1 => '', 2 => 'TO', 3 => '', 4 => '']],
            ['name' => 'Q1', 'marks' => [1 => 'TP', 2 => '', 3 => '', 4 => '']],
            ['name' => 'Q1 and Q4', 'marks' => [1 => 'TO', 2 => '', 3 => '', 4 => 'TP']],
            ['name' => 'Q4', 'marks' => [1 => '', 2 => '', 3 => '', 4 => 'TO']],
        ];

        $sorted = $sort->invoke($controller, $items);

        self::assertSame(['Q1', 'Q1 and Q4', 'Q2', 'Q4'], array_column($sorted, 'name'));
    }
}
