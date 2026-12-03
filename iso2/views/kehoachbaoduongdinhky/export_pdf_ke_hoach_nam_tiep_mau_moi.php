<?php
$e = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
?>
<table cellpadding="0" cellspacing="0" style="width:100%;font-size:12pt;">
    <tr>
        <td width="35%" style="text-align:center;">
            LD VIỆT – NGA VIETSOVPETRO<br/><b>XN ĐỊA VẬT LÝ GK</b>
        </td>
        <td width="65%"></td>
    </tr>
    <tr>
        <td colspan="2" width="100%" style="text-align:center;font-weight:bold;font-size:14pt;">
            KẾ HOẠCH BẢO DƯỠNG ĐỊNH KỲ NĂM <?php echo (int)$nam; ?><br/>
            <span style="font-size:12pt;">TBCD: <?php echo $e($doiName); ?></span>
        </td>
    </tr>
    <tr>
        <td width="65%"></td>
        <td width="35%" style="text-align:center;font-weight:bold;font-size:10pt;">
            “PHÊ DUYỆT”<br/>LÃNH ĐẠO XN ĐỊA VẬT LÝ GK<br/><br/><br/><br/><br/><?php echo $e($giamDoc); ?>
        </td>
    </tr>
</table>
<br/><br/>
