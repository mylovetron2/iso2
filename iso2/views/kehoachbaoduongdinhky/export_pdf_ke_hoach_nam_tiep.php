<?php
/** @var int $nam */
/** @var array<string, array<int, array>> $groups */
/** @var string $doiName */
/** @var string $giamDoc */
$e = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
?>
<table cellpadding="0" cellspacing="0" style="width: 100%; font-size: 9pt;">
    <tr><td style="font-weight: bold;">LIÊN DOANH VIỆT- NGA VIETSOVPETRO</td></tr>
    <tr><td style="font-weight: bold;">&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;XN ĐỊA VẬT LÝ GK</td></tr>
</table>
<br/>
<div style="text-align: center; font-weight: bold; font-size: 10pt;">KẾ HOẠCH BẢO TRÌ BẢO DƯỠNG MÁY MÓC THIẾT BỊ NĂM <?php echo (int)$nam; ?></div>
<?php if ($doiName !== ''): ?>
<div style="text-align: center; font-weight: bold; font-size: 9pt;"><?php echo $e($doiName); ?></div>
<?php endif; ?>
<br/>
<table cellpadding="0" cellspacing="0" style="width: 100%; font-size: 9pt;">
    <tr>
        <td width="58%"></td>
        <td width="42%" style="text-align: center;">Phê duyệt<br/><b>Giám đốc XN Địa Vật Lý GK</b></td>
    </tr>
    <tr><td width="58%"></td><td width="42%"><br/><br/><br/><br/></td></tr>
    <tr>
        <td width="58%"></td>
        <td width="42%" style="text-align: center;"><b><?php echo $e($giamDoc); ?></b></td>
    </tr>
</table>
<div style="font-size: 16pt;">&nbsp;</div>
<table border="0.5" cellpadding="3" cellspacing="0" style="width: 100%; font-size: 8pt;">
    <thead>
        <tr style="font-weight: bold; text-align: center;">
            <th width="6%" rowspan="2">STT</th>
            <th width="18%" rowspan="2">Tên thiết bị</th>
            <th width="12%" rowspan="2">Số S/N</th>
            <th width="8%" rowspan="2">Năm SX</th>
            <th width="20%" colspan="2">Thực hiện</th>
            <th width="24%" colspan="4">Năm <?php echo (int)$nam; ?></th>
            <th width="12%" rowspan="2">Ghi chú</th>
        </tr>
        <tr style="font-weight: bold; text-align: center;">
            <th width="10%">Chính</th>
            <th width="10%">Phụ trợ</th>
            <th width="6%">Quí 1</th>
            <th width="6%">Quí 2</th>
            <th width="6%">Quí 3</th>
            <th width="6%">Quí 4</th>
        </tr>
    </thead>
    <?php if (empty($groups)): ?>
    <tr><td colspan="11" style="text-align: center;">Chưa có thiết bị nào được chọn quý.</td></tr>
    <?php endif; ?>
    <?php $groupNo = 0; foreach ($groups as $groupName => $items): $groupNo++; ?>
    <tr>
        <td width="6%" style="text-align: center; font-weight: bold;"><?php echo $groupNo; ?></td>
        <td width="94%" colspan="10" style="font-weight: bold;"><?php echo $e($groupName); ?></td>
    </tr>
        <?php foreach ($items as $i => $item): ?>
    <tr>
        <td width="6%" style="text-align: center;"><?php echo $groupNo . '.' . ($i + 1); ?></td>
        <td width="18%" style="text-align: center;"><?php echo $e($item['ten']); ?></td>
        <td width="12%" style="text-align: center;"><?php echo $e($item['serial']); ?></td>
        <td width="8%" style="text-align: center;"><?php echo $e($item['year']); ?></td>
        <td width="10%" style="text-align: center;"><?php echo $e($item['chinh']); ?></td>
        <td width="10%" style="text-align: center;"><?php echo $e($item['phu']); ?></td>
            <?php for ($q = 1; $q <= 4; $q++): $mark = (string)($item['marks'][$q] ?? ''); ?>
        <td width="6%" style="text-align: center;<?php echo $mark !== '' ? ' background-color: #ffff00;' : ''; ?>"><?php echo $e($mark); ?></td>
            <?php endfor; ?>
        <td width="12%"><?php echo $e($item['ghi_chu']); ?></td>
    </tr>
        <?php endforeach; ?>
    <?php endforeach; ?>
</table>
