<?php
declare(strict_types=1);

function bddkTempSerialKey($serial): string
{
    return strtoupper(trim((string)$serial));
}

function bddkTempNameKey($name): string
{
    return mb_strtoupper(trim((string)$name), 'UTF-8');
}

/**
 * Ghép dòng danh sách với dòng bảng tạm cùng S/N: ưu tiên trùng tên, còn lại lần lượt theo thứ tự bảng tạm.
 *
 * @return array<int, int> chỉ số dòng danh sách => chỉ số dòng bảng tạm
 */
function bddkTempAssign(array $listRows, array $tempRows): array
{
    $pending = [];
    foreach ($tempRows as $index => $tempRow) {
        $key = bddkTempSerialKey($tempRow['so_serial'] ?? '');
        if ($key !== '') {
            $pending[$key][$index] = bddkTempNameKey($tempRow['ten_thietbi'] ?? '');
        }
    }

    $assigned = [];
    foreach ($listRows as $index => $row) {
        $key = bddkTempRowSerialKey($row);
        $name = bddkTempNameKey(($row['plan'] ?? $row['ref'])['ten_thietbi'] ?? '');
        $match = $name === '' ? false : array_search($name, $pending[$key] ?? [], true);
        if ($match !== false) {
            $assigned[$index] = $match;
            unset($pending[$key][$match]);
        }
    }
    foreach ($listRows as $index => $row) {
        $key = bddkTempRowSerialKey($row);
        if (!isset($assigned[$index]) && !empty($pending[$key])) {
            $assigned[$index] = array_key_first($pending[$key]);
            unset($pending[$key][$assigned[$index]]);
        }
    }
    return $assigned;
}

function bddkTempRowSerialKey(array $row): string
{
    $serial = trim((string)($row['plan']['so_serial'] ?? ''));
    if ($serial === '') {
        $serial = trim((string)($row['ref']['so_serial'] ?? ''));
    }
    return bddkTempSerialKey($serial);
}
