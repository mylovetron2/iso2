<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class KeHoachNamTiepDeviceActionViewTest extends TestCase
{
    public function testEditIsInActionColumnForAdminAndDeviceEditor(): void
    {
        $script = <<<'PHP'
function isLoggedIn(): bool { return false; }
function hasRole(string $role): bool { return $GLOBALS['case']['admin_role']; }
function hasPermission(string $permission): bool { $c = $GLOBALS['case']; return ($permission === 'thietbi.edit' && $c['editor']) || ($permission === 'kehoachbaoduong.edit' && ($c['plan_editor'] ?? false)); }
function getDBConnection(): PDO { throw new RuntimeException('Không có database trong kiểm thử'); }
ob_start();
session_start();
$GLOBALS['case'] = json_decode($argv[2], true);
$_SESSION = ['username' => $GLOBALS['case']['username'], 'role' => $GLOBALS['case']['session_role'] ?? 'user'];
$namKeHoach = 2027;
$namThamKhao = 2026;
$search = $trangthai = $csrfToken = '';
$pendingCount = 0;
$quarterTotals = [1 => 0, 2 => 0, 3 => 0, 4 => 0];
$plannedTotal = 1;
$total = 1;
$donViOptions = [];
$rows = [[
    'ref' => null,
    'plan' => ['id' => 7, 'thietbi_id' => $GLOBALS['case']['device'] ?? 10, 'ten_thietbi' => 'Thiết bị', 'so_serial' => ''],
    'pending' => false, 'quarters' => [1 => true, 2 => false, 3 => false, 4 => false], 'marks' => [1 => 'TP', 2 => '', 3 => '', 4 => ''],
]];
require $argv[1];
PHP;
        foreach ([
            ['admin_role' => true, 'editor' => false, 'username' => 'other', 'edit' => 1, 'delete' => 1],
            ['admin_role' => true, 'editor' => false, 'username' => 'other', 'device' => 0, 'edit' => 1, 'disabled' => 1, 'delete' => 1],
            ['admin_role' => false, 'editor' => false, 'username' => 'sinhpd', 'session_role' => 'Admin', 'edit' => 1, 'delete' => 1, 'actions' => 1],
            ['admin_role' => false, 'editor' => false, 'plan_editor' => true, 'username' => 'sinhpd', 'edit' => 1, 'delete' => 1, 'actions' => 1],
            ['admin_role' => false, 'editor' => true, 'username' => 'other', 'edit' => 1, 'delete' => 0],
            ['admin_role' => false, 'editor' => false, 'username' => 'admin', 'edit' => 0, 'delete' => 1],
            ['admin_role' => false, 'editor' => false, 'username' => 'other', 'edit' => 0, 'delete' => 0],
        ] as $case) {
            $process = proc_open(
                [PHP_BINARY, '-r', $script, realpath(__DIR__ . '/../views/kehoachbaoduongdinhky/ke_hoach_nam_tiep.php'), json_encode($case)],
                [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                $pipes
            );
            self::assertIsResource($process);
            fclose($pipes[0]);
            $html = stream_get_contents($pipes[1]);
            fclose($pipes[1]);
            $error = stream_get_contents($pipes[2]);
            fclose($pipes[2]);
            self::assertSame(0, proc_close($process), $error);
            $dom = new DOMDocument();
            @$dom->loadHTML('<?xml encoding="UTF-8">' . $html);
            $xpath = new DOMXPath($dom);
            $headers = $xpath->query('//table[@id="plan-table"]/thead/tr/th');
            if ($case['admin_role'] || $case['editor'] || $case['delete'] || ($case['actions'] ?? 0)) {
                self::assertSame('Thao tác', trim($headers->item(0)->textContent), json_encode($case));
                self::assertSame('Tên thiết bị', trim($headers->item(1)->textContent));
            } else {
                self::assertSame('Tên thiết bị', trim($headers->item(0)->textContent));
            }
            $labels = [];
            foreach ($xpath->query('//tr[contains(@class, "plan-row")]//button[contains(@class, "q-btn")]') as $button) {
                $labels[] = trim($button->textContent);
            }
            self::assertSame(['TP', 'Q2', 'Q3', 'Q4'], $labels);
            $actionColumn = '//table[@id="plan-table"]/tbody/tr[contains(concat(" ", normalize-space(@class), " "), " plan-row ")]/td[1]';
            self::assertSame($case['edit'], $xpath->query($actionColumn . '//button[contains(@class, "edit-device")]')->length, json_encode($case));
            self::assertSame($case['disabled'] ?? 0, $xpath->query($actionColumn . '//button[contains(@class, "edit-device") and @disabled]')->length);
            if ($case['edit']) {
                self::assertStringContainsString('Sửa', $xpath->query($actionColumn . '//button[contains(@class, "edit-device")]')->item(0)->textContent);
            }
            self::assertSame($case['delete'], $xpath->query($actionColumn . '//button[contains(@class, "delete-plan-row")]')->length);
            self::assertSame($case['admin_role'] || $case['editor'] || $case['delete'] || ($case['actions'] ?? 0) ? 13 : 12, $xpath->query('//table[@id="plan-table"]/thead/tr/th')->length);
            self::assertSame(0, $xpath->query('//table[@id="plan-table"]/thead/tr/th[contains(., "Họ máy")]')->length);
            self::assertSame('1', trim($xpath->query('//*[@id="total-planned-devices"]')->item(0)->textContent));
            $wordLink = $xpath->query('//*[@id="plan-actions"]/a[contains(@href, "action=exportWord&")]');
            self::assertSame(1, $wordLink->length);
            self::assertStringContainsString('search=', $wordLink->item(0)->getAttribute('href'));
            self::assertStringContainsString('nhomloai=', $wordLink->item(0)->getAttribute('href'));
            self::assertStringContainsString('bophan=', $wordLink->item(0)->getAttribute('href'));
            foreach (['In PDF', 'In PDF mẫu 2', 'In Word mẫu 2'] as $label) {
                self::assertSame(1, $xpath->query('//*[@id="plan-actions"]/button[@disabled and @aria-disabled="true" and normalize-space(.)="' . $label . '"]')->length);
            }
            self::assertSame(0, $xpath->query('//*[@id="plan-actions"]/a[contains(@href, "action=exportPdf") or contains(@href, "action=exportWordMauMoi")]')->length);
            self::assertSame(1, $xpath->query('//*[@id="plan-actions"]/following-sibling::div[@id="quarter-help"]')->length);
            $helpLines = $xpath->query('//*[@id="quarter-help"]/p');
            self::assertSame(3, $helpLines->length);
            self::assertStringContainsString('TO – Bảo dưỡng nhỏ', $helpLines->item(1)->textContent);
            self::assertStringContainsString('TP – Bảo dưỡng lớn', $helpLines->item(1)->textContent);
            self::assertStringContainsString('background:#eab308;color:#1f2937', $html);
            self::assertStringContainsString('background:#ea580c', $html);
            self::assertStringContainsString('lần 3 bỏ chọn', $html);
        }
    }

    public function testDeviceActionsPermitAdminRoleOnServer(): void
    {
        $entry = file_get_contents(__DIR__ . '/../kehoachbaoduong2027.php');
        self::assertStringContainsString("!hasPermission('kehoachbaoduong.edit') && !hasPermission('thietbi.edit') && !hasAdminAccount()", $entry);
        self::assertStringContainsString("case 'exportPdfMauMoi':", $entry);
        self::assertStringContainsString('$controller->exportKeHoachPdfMauMoi();', $entry);
        self::assertStringContainsString("case 'exportWordMauMoi':", $entry);
        self::assertStringContainsString('$controller->exportKeHoachWordMauMoi();', $entry);
    }
}
