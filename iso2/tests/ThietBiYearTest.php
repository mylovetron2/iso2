<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../controllers/ThietBiController.php';

class ThietBiYearTest extends TestCase
{
    public function testCreatedDeviceIsHighlightedAndScrolledIntoView(): void
    {
        $controller = file_get_contents(__DIR__ . '/../controllers/ThietBiController.php');
        $listView = file_get_contents(__DIR__ . '/../views/thietbi/index.php');

        self::assertStringContainsString('?success=created&highlight=', $controller);
        self::assertStringContainsString('id="device-<?php echo (int)$item[\'stt\']; ?>"', $listView);
        self::assertStringContainsString("row.scrollIntoView({ behavior: 'smooth', block: 'center' })", $listView);
    }
}
