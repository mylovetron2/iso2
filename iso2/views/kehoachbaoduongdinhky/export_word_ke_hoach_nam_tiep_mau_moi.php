<?php
declare(strict_types=1);

$word = new \PhpOffice\PhpWord\PhpWord();
$word->setDefaultFontName('Times New Roman');
$word->setDefaultFontSize(12);
$word->getSettings()->setThemeFontLang(new \PhpOffice\PhpWord\Style\Language('vi-VN'));
$section = $word->addSection([
    'orientation' => 'landscape', 'pageSizeW' => 16838, 'pageSizeH' => 11906,
    'marginLeft' => 567, 'marginRight' => 567, 'marginTop' => 454, 'marginBottom' => 567,
]);

$center = ['alignment' => 'center', 'spaceAfter' => 0, 'spaceBefore' => 0];
$left = ['alignment' => 'left', 'spaceAfter' => 0, 'spaceBefore' => 0];
$bold = ['bold' => true];
$tableStyle = ['layout' => 'fixed', 'cellMargin' => 0];

$header = $section->addTable($tableStyle);
$header->addRow();
$unit = $header->addCell(5500);
$unit->addText('LD VIỆT – NGA VIETSOVPETRO', [], $center);
$unit->addText('XN ĐỊA VẬT LÝ GK', $bold, $center);
$header->addCell(10204);
$section->addText('KẾ HOẠCH BẢO DƯỠNG ĐỊNH KỲ NĂM ' . $nam, ['bold' => true, 'size' => 14], $center);
$section->addText('TBCD: ' . $doiName, $bold, $center);

$approval = $section->addTable($tableStyle);
$approval->addRow();
$approval->addCell(10204);
$approvalCell = $approval->addCell(5500);
$approvalCell->addText('“PHÊ DUYỆT”', ['bold' => true, 'size' => 10], $center);
$approvalCell->addText('LÃNH ĐẠO XN ĐỊA VẬT LÝ GK', ['bold' => true, 'size' => 10], $center);
$approvalCell->addTextBreak(4, ['size' => 10], $center);
$approvalCell->addText($giamDoc, ['bold' => true, 'size' => 10], $center);
$section->addTextBreak(2, ['size' => 12], $left);

$widths = [628, 2512, 1256, 1256, 1884, 1256, 576];
$border = ['borderSize' => 4, 'borderColor' => '000000', 'valign' => 'center'];
$table = $section->addTable([
    'layout' => 'fixed', 'borderSize' => 4, 'borderColor' => '000000', 'cellMargin' => 0,
]);
$table->addRow(null, ['tblHeader' => true, 'cantSplit' => true]);
foreach ([0 => 'TT', 1 => 'Tên TBCD'] as $i => $label) {
    $table->addCell($widths[$i], $border + ['vMerge' => 'restart'])->addText($label, $bold, $center);
}
$table->addCell($widths[2] + $widths[3], $border + ['gridSpan' => 2])->addText('Thực hiện', $bold, $center);
foreach ([4 => 'Ký mã hiệu', 5 => 'Bộ phận quản lý'] as $i => $label) {
    $table->addCell($widths[$i], $border + ['vMerge' => 'restart'])->addText($label, $bold, $center);
}
$table->addCell($widths[6] * 12, $border + ['gridSpan' => 12])->addText('Tháng', $bold, $center);

$table->addRow(null, ['tblHeader' => true, 'cantSplit' => true]);
foreach ([0, 1] as $i) {
    $table->addCell($widths[$i], $border + ['vMerge' => 'continue']);
}
$table->addCell($widths[2], $border)->addText('Chính', $bold, $center);
$table->addCell($widths[3], $border)->addText('Phụ trợ', $bold, $center);
foreach ([4, 5] as $i) {
    $table->addCell($widths[$i], $border + ['vMerge' => 'continue']);
}
for ($month = 1; $month <= 12; $month++) {
    $table->addCell($widths[6], $border)->addText((string)$month, $bold, $center);
}

foreach ($rows as $row) {
    if ($row['type'] === 'group') {
        $table->addRow(270, ['cantSplit' => true]);
        $table->addCell($widths[0], $border)->addText((string)($row['number'] ?? ''), $bold, $center + ['keepNext' => true]);
        $table->addCell(array_sum($widths) + 11 * $widths[6] - $widths[0], $border + ['gridSpan' => 17])
            ->addText($row['name'], $bold, $left + ['keepNext' => true]);
        continue;
    }
    $item = $row['item'];
    $table->addRow(270, ['cantSplit' => true]);
    $table->addCell($widths[0], $border)->addText($row['number'] !== null ? (string)$row['number'] : '', [], $center);
    $table->addCell($widths[1], $border)->addText((string)($item['ten'] ?? ''), [], $left);
    foreach ([2 => 'chinh', 3 => 'phu', 4 => 'mamay', 5 => 'madv'] as $i => $key) {
        $table->addCell($widths[$i], $border)->addText((string)($item[$key] ?? ''), [], $center);
    }
    for ($month = 1; $month <= 12; $month++) {
        $mark = (string)($item['months'][$month] ?? '');
        $color = strtoupper(trim($mark)) === 'TP' ? 'FFC000' : 'FFFF00';
        $table->addCell($widths[6], $border + ($mark !== '' ? ['bgColor' => $color] : []))
            ->addText($mark, ['size' => 11], $center);
    }
}

$legendBox = static function (bool $yellow, bool $down, bool $up): string {
    if (!function_exists('imagecreatetruecolor')) {
        throw new RuntimeException('Không thể tạo chú thích Word: thiếu PHP GD.');
    }
    $image = imagecreatetruecolor(150, 50);
    $background = imagecolorallocate($image, 255, 255, $yellow ? 0 : 255);
    $black = imagecolorallocate($image, 0, 0, 0);
    imagefill($image, 0, 0, $background);
    imagesetthickness($image, 2);
    imagerectangle($image, 0, 0, 149, 49, $black);
    if ($down) {
        imageline($image, 0, 0, 149, 49, $black);
    }
    if ($up) {
        imageline($image, 0, 49, 149, 0, $black);
    }
    ob_start();
    $success = imagepng($image);
    $png = ob_get_clean();
    imagedestroy($image);
    if (!$success || $png === false) {
        throw new RuntimeException('Không thể tạo hình chú thích Word.');
    }
    return $png;
};

$section->addTextBreak(1, ['size' => 6], $left);
$legend = $section->addTable($tableStyle);
foreach ([
    ['Thời gian bảo dưỡng', true, false, false, 'Tạm dừng bảo dưỡng', true, false, true],
    ['Bảo dưỡng theo kế hoạch', true, true, true, 'Bảo dưỡng đột xuất', false, true, true],
] as $i => [$labelLeft, $yellowLeft, $downLeft, $upLeft, $labelRight, $yellowRight, $downRight, $upRight]) {
    $legend->addRow(null, ['cantSplit' => true]);
    $legend->addCell(3855);
    $legend->addCell(1530)->addText($i === 0 ? 'Chú thích:' : '', ['italic' => true, 'underline' => 'single'], $left);
    $legend->addCell(3685)->addText('➢ ' . $labelLeft, [], $left);
    $legend->addCell(850)->addImage($legendBox($yellowLeft, $downLeft, $upLeft), ['width' => 42.5, 'height' => 14.2]);
    $legend->addCell(620);
    $legend->addCell(3345)->addText('➢ ' . $labelRight, [], $left);
    $legend->addCell(850)->addImage($legendBox($yellowRight, $downRight, $upRight), ['width' => 42.5, 'height' => 14.2]);
}
$legend->addRow(null, ['cantSplit' => true]);
$legend->addCell(3855);
$legend->addCell(1530);
$legend->addCell(3685)->addText('➢ Bảo dưỡng nhỏ:', [], $left);
$legend->addCell(850, $border + ['bgColor' => 'FFFF00'])->addText('TO', [], $center);
$legend->addCell(620);
$legend->addCell(3345)->addText('➢ Bảo dưỡng lớn:', [], $left);
$legend->addCell(850, $border + ['bgColor' => 'FFC000'])->addText('TP', [], $center);

$section->addTextBreak(1, ['size' => 6], $left);
$signature = $section->addTable($tableStyle);
$signature->addRow(null, ['cantSplit' => true]);
$signature->addCell(10000);
$leader = $signature->addCell(5704);
$leader->addText('LÃNH ĐẠO BỘ PHẬN QUẢN LÝ TBCD', $bold, $center);
$leader->addText('(Ký, ghi rõ họ tên)', ['italic' => true], $center);
$signature->addRow(null, ['cantSplit' => true]);
$visa = $signature->addCell(10000);
$line = $visa->addTextRun($left);
$line->addText('VISA:', ['underline' => 'single']);
$line->addText('     Xưởng SCTB ĐVL', $bold);
$visa->addText('          (Ký, ghi rõ họ tên)', ['italic' => true], $left);
$signature->addCell(5704);
$section->addText('BM.18.01', ['size' => 10], $left);
$section->addText('01/09/2026', ['size' => 10], $left);

return $word;
