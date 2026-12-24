<?php
declare(strict_types=1);

/** Phần dùng chung của các trang in kế hoạch từ bảng tạm. */

function khTamInCss(): string
{
    return <<<'CSS'
  body { font: 11pt "Times New Roman", serif; margin: 16px; }
  button, input { padding: 5px 10px; }
  .dau { display: flex; gap: 16px; text-align: center; }
  .dau > div:first-child { width: 20%; }
  .dau > div:nth-child(2) { width: 55%; font-weight: bold; font-size: 14pt; }
  .dau > div:last-child { width: 25%; font-weight: bold; }
  .main { border-collapse: collapse; width: 100%; }
  .main th, .main td { border: 1px solid #000; padding: 3px; text-align: center; }
  .main td.m { width: 3%; }
  .main td.g { background: #d3d3d3; font-weight: bold; }
  .ky { display: flex; margin-top: 20px; text-align: center; page-break-inside: avoid; }
  .ky > div { width: 35%; }
  .ky > div:first-child { width: 30%; text-align: left; }
  .o { display: inline-block; width: 24px; height: 12px; border: 1px solid #000; }
  .err { color: #b91c1c; } .ok { color: #166534; }
  @page {
    size: A4 landscape;
    margin: 10mm 10mm 15mm;
    @bottom-left { content: "BM.14.02  01/09/2026"; font: 10pt "Times New Roman", serif; }
  }
  @media print {
    .no-print { display: none; }
    body { margin: 0; }
    * { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    tr { page-break-inside: avoid; }
  }
CSS;
}

function khTamInDau(int $nam, string $boPhan): void
{
    $h = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    ?>
<div class="dau">
  <div><img src="<?= $h(BASE_URL . '/logo.jpg') ?>" alt="Logo" width="150"></div>
  <div>KẾ HOẠCH HIỆU CHUẨN/ KIỂM ĐỊNH THIẾT BỊ;<br>KIỂM TRA MẪU CHUẨN/ VẬT CHUẨN, THIẾT BỊ ĐO LƯỜNG CHUYÊN DỤNG<br><br>NĂM <?= $nam ?></div>
  <div>Phê duyệt<br>Giám đốc XN Địa Vật Lý GK<br><br><br><br>Phạm Hồng Khanh</div>
</div>
<p><b>Bộ phận: <?= $h($boPhan) ?></b></p>
    <?php
}

function khTamInKy(string $lanhDao, string $mauKeHoach, string $visa = ''): void
{
    $h = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    ?>
<div class="ky">
  <div>Ghi chú:<br><span class="o" style="background:<?= $h($mauKeHoach) ?>"></span> Kế hoạch</div>
  <div><b><i>Người lập kế hoạch</i></b><br>(Ký, ghi rõ họ tên)</div>
  <div><i>Ngày&nbsp;&nbsp;&nbsp;&nbsp; tháng&nbsp;&nbsp;&nbsp;&nbsp; năm</i><br><b><?= $h($lanhDao) ?></b><br>(Ký, ghi rõ họ tên)</div>
</div>
<?php if ($visa !== ''): ?>
<p style="margin-top:70px;page-break-inside:avoid"><b>VISA: <?= $h($visa) ?></b><br>(Ký, ghi rõ họ tên)</p>
<?php endif; ?>
    <?php
}
