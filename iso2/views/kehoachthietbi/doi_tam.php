<?php
declare(strict_types=1);

$escape = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$yearOptions = array_unique(array_merge($planYears, [$nam]));
rsort($yearOptions);
$file = $keHoachTam['file'];
$rows = $keHoachTam['rows'];
$cot = keHoachDoiTamCot($donViTam);
$cotBang = array_intersect_key($cot, array_flip(['ten_moi', 'ky_hieu', 'so_may', 'nam_sx', 'hang_sx']));
$soCot = count($cotBang) + ($isLocked ? 17 : 18);
$nhomOptions = [];
foreach ($rows as $row) {
    $nhomFull = trim((string)($row['nhom'] ?? ''));
    if ($nhomFull !== '' && !in_array($nhomFull, $nhomOptions, true)) {
        $nhomOptions[] = $nhomFull;
    }
}
$text = static fn($value): string => nl2br($escape($value), false);
// Ô có xuống dòng phải dùng textarea, nếu không trình duyệt sẽ bỏ mất dấu xuống dòng khi lưu.
$oNhap = static function (string $name, string $value, string $label, string $formId) use ($escape): string {
    $attr = 'name="' . $name . '" form="' . $formId . '" aria-label="' . $label . '"';
    return strpos($value, "\n") === false
        ? '<input type="text" ' . $attr . ' value="' . $escape($value) . '">'
        : '<textarea ' . $attr . ' rows="' . (substr_count($value, "\n") + 1) . '">' . $escape($value) . '</textarea>';
};
require __DIR__ . '/../layouts/header.php';
?>
<style>
    #mainContent { min-width: 0; }
    .ktkt-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; box-shadow: 0 1px 3px rgba(15, 23, 42, .08); padding: 18px; color: #0f172a; }
    .ktkt-title { font-size: 1.35rem; font-weight: 700; color: #1e3a8a; }
    .ktkt-badges { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 8px; }
    .ktkt-badge { border-radius: 999px; padding: 2px 10px; font-size: 12px; font-weight: 600; background: #f1f5f9; color: #475569; }
    .ktkt-badge-signed { background: #dcfce7; color: #166534; }
    .ktkt-badge-locked { background: #fee2e2; color: #991b1b; }
    .ktkt-banner { margin-top: 12px; padding: 10px 14px; border: 1px solid #fcd34d; border-radius: 8px; background: #fffbeb; color: #92400e; font-size: 14px; }
    .ktkt-banner a { color: #1d4ed8; text-decoration: underline; font-weight: 600; }
    .ktkt-toolbar { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; margin: 14px 0 10px; }
    .ktkt-toolbar form { display: flex; align-items: center; gap: 8px; }
    .ktkt-control { height: 36px; border: 1px solid #cbd5e1; border-radius: 8px; padding: 0 10px; background: #fff; font-size: 14px; }
    .ktkt-search { flex: 1 1 220px; max-width: 360px; }
    .ktkt-button { display: inline-flex; align-items: center; justify-content: center; gap: 6px; height: 36px; padding: 0 14px; border: 1px solid #cbd5e1; border-radius: 8px; background: #fff; color: #334155; font-size: 14px; font-weight: 600; }
    .ktkt-button:hover { background: #f1f5f9; }
    .ktkt-primary { background: #2563eb; border-color: #2563eb; color: #fff; }
    .ktkt-primary:hover { background: #1d4ed8; }
    .ktkt-success { background: #16a34a; border-color: #16a34a; color: #fff; }
    .ktkt-success:hover { background: #15803d; }
    .ktkt-spacer { margin-left: auto; }
    .ktkt-status:not(:empty) { margin-bottom: 8px; font-size: 14px; font-weight: 600; }
    .ktkt-empty { padding: 28px; text-align: center; color: #64748b; border: 1px dashed #cbd5e1; border-radius: 8px; }

    .ktkt-wrap { max-height: calc(100vh - 190px); min-height: 320px; overflow: auto; border: 1px solid #cbd5e1; border-radius: 8px; }
    .ktkt-table { border-collapse: separate; border-spacing: 0; width: 100%; min-width: 1160px; font-size: 13px; }
    .ktkt-table th, .ktkt-table td { border-right: 1px solid #e2e8f0; border-bottom: 1px solid #e2e8f0; padding: 4px 5px; }
    .ktkt-table tbody td { background: #fff; }
    .ktkt-table tbody tr[data-row-id]:nth-child(even) td { background: #f8fafc; }
    .ktkt-table tbody tr[data-row-id]:hover td { background: #eff6ff; }
    .ktkt-table tbody tr.ktkt-dirty td { background: #fefce8; }
    .ktkt-table thead th { position: sticky; top: 0; z-index: 3; height: 32px; background: #1e40af; color: #fff; border-color: #3b5bbd; text-align: center; font-weight: 600; }
    .ktkt-table thead tr + tr th { top: 32px; width: 26px; min-width: 26px; padding: 2px; }
    .ktkt-table .ktkt-col-stt { position: sticky; left: 0; z-index: 1; width: 44px; min-width: 44px; text-align: center; }
    .ktkt-table .ktkt-col-name { position: sticky; left: 44px; z-index: 1; min-width: 130px; max-width: 280px; font-weight: 600; box-shadow: 2px 0 4px rgba(15, 23, 42, .08); }
    .ktkt-table thead .ktkt-col-stt, .ktkt-table thead .ktkt-col-name { z-index: 4; }
    .ktkt-table tbody tr.ktkt-group td { background: #dbeafe; color: #1e3a8a; font-weight: 700; padding: 7px 10px; }
    .ktkt-table tbody tr.ktkt-subgroup td { background: #eff6ff; padding-left: 26px; font-weight: 600; }
    .ktkt-group span { position: sticky; left: 10px; }
    .ktkt-table input[type=text], .ktkt-table textarea { width: 100%; min-width: 58px; border: 1px solid #e2e8f0; border-radius: 6px; padding: 3px 6px; background: transparent; vertical-align: middle; }
    .ktkt-table input[type=text]:hover, .ktkt-table textarea:hover { border-color: #94a3b8; }
    .ktkt-table input[type=text]:focus, .ktkt-table textarea:focus { border-color: #2563eb; background: #fff; outline: 2px solid #bfdbfe; }
    .ktkt-month-note { min-width: 100px; font-size: 12px; line-height: 1.3; font-style: italic; color: #92400e; }

    .ktkt-month { text-align: center; padding: 2px !important; }
    .ktkt-toggle { position: relative; display: inline-block; }
    .ktkt-toggle input { position: absolute; inset: 0; width: 100%; height: 100%; margin: 0; opacity: 0; cursor: pointer; z-index: 1; }
    .ktkt-tick { display: inline-flex; align-items: center; justify-content: center; width: 22px; height: 22px; border: 1px solid #e2e8f0; border-radius: 6px; vertical-align: middle; color: #fff; font-size: 13px; font-weight: 700; }
    .ktkt-month-on .ktkt-tick { background: #2563eb; border-color: #2563eb; }
    .ktkt-month-on .ktkt-tick::after { content: "✓"; }
    .ktkt-toggle:hover .ktkt-tick { border-color: #2563eb; }
    .ktkt-toggle input:focus-visible + .ktkt-tick { outline: 2px solid #1e40af; outline-offset: 2px; }
    .ktkt-toggle input:disabled + .ktkt-tick { opacity: .5; }

    .ktkt-actions { white-space: nowrap; text-align: center; }
    .ktkt-table tbody td.ktkt-actions { position: sticky; right: 0; z-index: 1; box-shadow: -2px 0 4px rgba(15, 23, 42, .08); }
    .ktkt-table thead th.ktkt-col-actions { right: 0; z-index: 4; }
    .ktkt-icon { width: 26px; height: 28px; border-radius: 6px; color: #fff; }
    .ktkt-icon:hover { filter: brightness(.9); }

    .ktkt-dialog { max-width: 640px; width: 95%; padding: 22px; border: 0; border-radius: 12px; box-shadow: 0 20px 50px rgba(15, 23, 42, .3); }
    .ktkt-dialog::backdrop { background: rgba(15, 23, 42, .5); }
    .ktkt-fields { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 10px 14px; margin: 14px 0; }
    .ktkt-dialog label { display: block; font-size: 13px; font-weight: 600; color: #475569; }
    .ktkt-dialog input:not([type=hidden]), .ktkt-dialog textarea, .ktkt-dialog select { display: block; width: 100%; margin-top: 3px; border: 1px solid #cbd5e1; border-radius: 8px; padding: 7px 10px; font-weight: 400; color: #0f172a; background: #fff; }
    .ktkt-wide { grid-column: 1 / -1; }
    .ktkt-dialog-actions { display: flex; justify-content: flex-end; gap: 8px; }
    #ktkt-dialog-error { color: #b91c1c; font-size: 14px; margin-bottom: 8px; }

    @media (max-width: 640px) {
        .ktkt-table .ktkt-col-stt, .ktkt-table .ktkt-col-name { position: static; box-shadow: none; }
        .ktkt-table thead .ktkt-col-stt, .ktkt-table thead .ktkt-col-name { position: sticky; }
        .ktkt-table tbody td.ktkt-actions { position: static; box-shadow: none; }
        .ktkt-table thead th.ktkt-col-actions { right: auto; }
        .ktkt-spacer { margin-left: 0; }
    }
    @media print {
        @page { size: A4 landscape; margin: 8mm; }
        .no-print { display: none !important; }
        body { background: #fff !important; }
        .ktkt-card { border: 0; box-shadow: none; padding: 0; }
        .ktkt-title { color: #000; text-align: center; }
        .ktkt-badges { justify-content: center; }
        .ktkt-badge { background: none; color: #000; padding: 0 4px; }
        .ktkt-wrap { max-height: none; min-height: 0; overflow: visible; border: 0; margin-top: 8px; }
        .ktkt-table { min-width: 0; font-size: 8pt; border-top: 1px solid #000; border-left: 1px solid #000; }
        .ktkt-table th, .ktkt-table td { border-color: #000 !important; padding: 2px 3px; }
        .ktkt-table thead th, .ktkt-table .ktkt-col-stt, .ktkt-table .ktkt-col-name { position: static !important; box-shadow: none; }
        .ktkt-table thead th { background: #fff !important; color: #000; height: auto; }
        .ktkt-table thead tr + tr th { width: 16px; min-width: 16px; }
        .ktkt-table .ktkt-col-name { min-width: 0; }
        .ktkt-table tbody td { background: #fff !important; }
        .ktkt-table tbody tr.ktkt-group td { background: #eee !important; color: #000; }
        .ktkt-table tbody td.ktkt-month-on { background: #d3d3d3 !important; }
        .ktkt-table input[type=text], .ktkt-table textarea { border: 0; min-width: 0; padding: 0; resize: none; }
        .ktkt-month-note { min-width: 0; font-size: inherit; color: #000; }
        .ktkt-toggle, .ktkt-tick { display: none; }
        .ktkt-table td, .ktkt-table th { print-color-adjust: exact; -webkit-print-color-adjust: exact; }
        .ktkt-table tr { break-inside: avoid; }
        .ktkt-table tr.ktkt-hidden { display: table-row !important; }
    }
    .ktkt-hidden { display: none; }
</style>
<div class="ktkt-card">
    <h1 class="ktkt-title">Kế hoạch kiểm định của Đội <?= $escape($donViTam) ?> năm 2027</h1>
    <div class="ktkt-badges">
        <?php if ($file !== false): ?>
            <?php if ($file['trang_thai'] !== 'nhap'): ?>
                <span class="ktkt-badge ktkt-badge-signed"><?= $isLocked ? 'Đã trình ký' : 'Đã trình ký — chỉnh sửa trực tiếp bản đã trình ký' ?></span>
            <?php endif; ?>
            <span class="ktkt-badge"><?= count($rows) ?> thiết bị</span>
        <?php endif; ?>
        <?php if ($isLocked): ?><span class="ktkt-badge ktkt-badge-locked no-print"><i class="fas fa-lock" aria-hidden="true"></i> Đang khóa</span><?php endif; ?>
    </div>
    <?php if ($isLocked): ?>
        <div class="ktkt-banner no-print">
            <i class="fas fa-lock" aria-hidden="true"></i> Kế hoạch năm 2027 đang khóa, chỉ xem.
            <?php if ($teamScope === null): ?>
                <a href="kehoach_thietbi_2026.php?nam=2027">Mở khóa tại trang kế hoạch chung</a>
            <?php else: ?>
                Liên hệ quản trị viên để mở khóa.
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <div class="ktkt-toolbar no-print">
        <form method="get">
            <?php if ($teamScope === null): ?><input type="hidden" name="bophansh" value="<?= $escape($donViTam) ?>"><?php endif; ?>
            <label for="ktkt-nam" class="sr-only">Năm kế hoạch</label>
            <select id="ktkt-nam" name="nam" onchange="this.form.submit()" class="ktkt-control">
                <?php foreach ($yearOptions as $year): ?>
                    <option value="<?= (int)$year ?>" <?= (int)$year === $nam ? 'selected' : '' ?>>Năm <?= (int)$year ?></option>
                <?php endforeach; ?>
            </select>
        </form>
        <form method="get">
            <input type="hidden" name="nam" value="<?= (int)$nam ?>">
            <?php if ($teamScope === null): ?><input type="hidden" name="bophansh" value="<?= $escape($donViTam) ?>"><?php endif; ?>
            <label for="ktkt-sort" class="sr-only">Sắp xếp</label>
            <select id="ktkt-sort" name="sort" onchange="this.form.submit()" class="ktkt-control">
                <option value="default" <?= $sortOrder === 'default' ? 'selected' : '' ?>>Mặc định</option>
                <option value="quarter" <?= $sortOrder === 'quarter' ? 'selected' : '' ?>>Quý tăng dần</option>
            </select>
        </form>
        <?php if ($rows !== []): ?>
            <input type="search" id="ktkt-search" class="ktkt-control ktkt-search" placeholder="Tìm tên thiết bị, số máy, hãng..." aria-label="Tìm thiết bị">
            <span id="ktkt-found" class="ktkt-note" role="status"></span>
        <?php endif; ?>
        <?php if ($teamScope === null): ?><a href="kehoach_thietbi_doi.php?nam=2027" class="ktkt-button">Tất cả bộ phận</a><?php endif; ?>
        <span class="ktkt-spacer"></span>
        <?php if ($file !== false && !$isLocked): ?>
            <button type="button" id="ktkt-add" class="ktkt-button ktkt-primary"><i class="fas fa-plus" aria-hidden="true"></i> Thêm thiết bị</button>
            <button type="button" id="ktkt-save-all" class="ktkt-button ktkt-success"><i class="fas fa-save" aria-hidden="true"></i> Lưu các dòng đã sửa <span id="ktkt-dirty-count"></span></button>
        <?php endif; ?>
        <?php if ($file !== false): ?>
            <a id="ktkt-word" href="export_kehoach_2026_word.php?<?= $escape(http_build_query(['doi' => 1, 'tam' => 1, 'nam' => 2027, 'bophansh' => $donViTam])) ?>" class="ktkt-button" title="Xuất toàn bộ dữ liệu đã lưu"><i class="fas fa-file-word" aria-hidden="true"></i> Xuất Word</a>
        <?php endif; ?>
        <button type="button" onclick="window.print()" class="ktkt-button"><i class="fas fa-print" aria-hidden="true"></i> In</button>
    </div>

    <?php if ($file === false): ?>
        <p class="ktkt-empty" role="status">Chưa có kế hoạch tạm <?= $escape($donViTam) ?> năm 2027. Vui lòng liên hệ quản trị viên để nhập dữ liệu.</p>
    <?php else: ?>
        <?php if (!$isLocked): ?>
            <p class="no-print ktkt-status" id="ktkt-status" role="status" aria-live="polite"></p>
        <?php endif; ?>
        <?php if ($rows === []): ?>
            <p class="ktkt-empty" role="status">Phiên bản kế hoạch tạm này chưa có thiết bị.</p>
        <?php else: ?>
            <div class="ktkt-wrap">
                <table class="ktkt-table">
                    <thead>
                        <tr>
                            <th rowspan="2" class="ktkt-col-stt">STT</th><th rowspan="2" class="ktkt-col-name">Tên thiết bị, mẫu chuẩn/vật chuẩn</th>
                            <?php foreach ($cotBang as [$label]): ?><th rowspan="2"><?= $escape($label) ?></th><?php endforeach; ?>
                            <th rowspan="2">Nơi thực hiện</th><th colspan="12">Tháng</th><th rowspan="2">Chủ sở hữu</th>
                            <th rowspan="2">Ghi chú</th><?php if (!$isLocked): ?><th class="no-print ktkt-col-actions" rowspan="2">Thao tác</th><?php endif; ?>
                        </tr>
                        <tr><?php for ($month = 1; $month <= 12; $month++): ?><th><?= $month ?></th><?php endfor; ?></tr>
                    </thead>
                    <tbody>
                        <?php $truoc = null; foreach ($rows as $row): $rowId = (int)$row['id']; $formId = 'ktkt-row-' . $rowId; ?>
                            <?php
                            $nhom = (string)$row['nhom'] === '' ? [] : explode("\n", (string)$row['nhom']);
                            if ($nhom !== $truoc):
                                $chung = 0;
                                while (isset($nhom[$chung], $truoc[$chung]) && $nhom[$chung] === $truoc[$chung]) $chung++;
                                // Quay về nhóm cấp trên thì in lại tiêu đề của cấp đó.
                                if ($chung === count($nhom) && $chung > 0) $chung--;
                                if ($nhom === [] && $truoc !== null): ?>
                                    <tr class="ktkt-group" data-level="0"><td colspan="<?= $soCot ?>"><span>Chưa phân nhóm</span></td></tr>
                                <?php endif;
                                for ($cap = $chung; $cap < count($nhom); $cap++): ?>
                                    <tr class="ktkt-group<?= $cap > 0 ? ' ktkt-subgroup' : '' ?>" data-level="<?= $cap ?>"><td colspan="<?= $soCot ?>"><span><?= $escape($nhom[$cap]) ?></span></td></tr>
                                <?php endfor;
                                $truoc = $nhom;
                            endif; ?>
                            <tr data-row-id="<?= $rowId ?>">
                                <td class="ktkt-col-stt"><?= $escape($row['stt']) ?></td><td class="ktkt-col-name"><?= $text($row['ten_thietbi']) ?></td>
                                <?php foreach (array_keys($cotBang) as $key): ?><td><?= $text($row[$key]) ?></td><?php endforeach; ?>
                                <td>
                                    <?= $isLocked ? $text($row['noi_thuc_hien']) : $oNhap('noi_thuc_hien', (string)$row['noi_thuc_hien'], 'Nơi thực hiện', $formId) ?>
                                </td>
                                <?php for ($month = 1; $month <= 12; $month++): $planned = (int)$row['t' . $month] === 1; ?>
                                    <td class="ktkt-month<?= $planned ? ' ktkt-month-on' : '' ?>">
                                        <?php if ($isLocked): ?>
                                            <?php if ($planned): ?><span class="ktkt-tick" role="img" aria-label="Kế hoạch tháng <?= $month ?>"></span><?php endif; ?>
                                        <?php else: ?>
                                            <label class="ktkt-toggle" title="Tháng <?= $month ?>">
                                                <input type="checkbox" name="months[]" form="<?= $formId ?>" value="<?= $month ?>" aria-label="Tháng <?= $month ?>" <?= $planned ? 'checked' : '' ?>>
                                                <span class="ktkt-tick" aria-hidden="true"></span>
                                            </label>
                                        <?php endif; ?>
                                    </td>
                                <?php endfor; ?>
                                <td>
                                    <?= $isLocked ? $text($row['chu_so_huu']) : $oNhap('chu_so_huu', (string)$row['chu_so_huu'], 'Chủ sở hữu', $formId) ?>
                                </td>
                                <td>
                                    <?= $text($row['ghi_chu']) ?>
                                    <?php if (($row['ghi_chu_thang'] ?? '') !== ''): ?>
                                        <div class="ktkt-month-note" title="Nội dung ghi ở các cột tháng"><?= $text($row['ghi_chu_thang']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <?php if (!$isLocked): ?>
                                    <td class="no-print ktkt-actions">
                                        <form id="<?= $formId ?>" class="ktkt-row-form" method="post">
                                            <input type="hidden" name="csrf" value="<?= $escape($tamCsrf) ?>">
                                            <input type="hidden" name="nam" value="2027">
                                            <input type="hidden" name="file_id" value="<?= (int)$file['id'] ?>">
                                            <input type="hidden" name="row_id" value="<?= $rowId ?>">
                                            <input type="hidden" name="row_token" value="<?= $escape(keHoachDoiTamDauDong($donViTam, $row)) ?>">
                                            <input type="hidden" name="action" value="plan">
                                        </form>
                                        <button type="submit" form="<?= $formId ?>" class="ktkt-icon" style="background:#16a34a" title="Lưu" aria-label="Lưu"><i class="fas fa-save" aria-hidden="true"></i></button>
                                        <button type="button" class="ktkt-edit ktkt-icon" style="background:#0891b2" title="Sửa thiết bị" aria-label="Sửa thiết bị"
                                            <?php foreach (array_keys($cot) as $field): ?>
                                                data-<?= str_replace('_', '-', $field) ?>="<?= $escape($row[$field]) ?>"
                                            <?php endforeach; ?>><i class="fas fa-edit" aria-hidden="true"></i></button>
                                        <button type="button" class="ktkt-copy ktkt-icon" style="background:#64748b" title="Sao chép" aria-label="Sao chép"><i class="fas fa-copy" aria-hidden="true"></i></button>
                                        <button type="button" class="ktkt-clear ktkt-icon" style="background:#dc2626" title="Xóa kế hoạch" aria-label="Xóa kế hoạch"><i class="fas fa-eraser" aria-hidden="true"></i></button>
                                        <button type="button" class="ktkt-delete-device ktkt-icon" style="background:#991b1b" title="Xóa thiết bị" aria-label="Xóa thiết bị"><i class="fas fa-trash" aria-hidden="true"></i></button>
                                    </td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <script>
            (() => {
                const search = document.getElementById('ktkt-search');
                const found = document.getElementById('ktkt-found');
                const normalize = text => text.normalize('NFC').toLocaleLowerCase('vi').replace(/\s+/g, ' ');
                search.addEventListener('input', () => {
                    const keyword = normalize(search.value.trim());
                    let count = 0;
                    const groups = [];
                    document.querySelectorAll('.ktkt-table tbody tr').forEach(row => {
                        if (row.classList.contains('ktkt-group')) {
                            const level = Number(row.dataset.level);
                            groups.length = level;
                            groups[level] = row;
                            row.classList.add('ktkt-hidden');
                            return;
                        }
                        // Chỉ tìm trong các cột đứng trước cột tháng.
                        const text = [...row.cells].slice(0, row.querySelector('.ktkt-month').cellIndex)
                            .map(cell => cell.querySelector('input, textarea')?.value ?? cell.textContent.trim()).join(' ');
                        const match = normalize(text).includes(keyword);
                        row.classList.toggle('ktkt-hidden', !match);
                        if (match) {
                            count++;
                            groups.forEach(group => group?.classList.remove('ktkt-hidden'));
                        }
                    });
                    found.textContent = keyword ? 'Tìm thấy ' + count + ' thiết bị' : '';
                });
            })();
            </script>
        <?php endif; ?>
        <?php if (!$isLocked): ?>
            <dialog id="ktkt-dialog" class="ktkt-dialog no-print">
                <h2 id="ktkt-dialog-title" class="text-xl font-bold"></h2>
                <form id="ktkt-device-form" method="post">
                    <input type="hidden" name="csrf" value="<?= $escape($tamCsrf) ?>">
                    <input type="hidden" name="nam" value="2027">
                    <input type="hidden" name="file_id" value="<?= (int)$file['id'] ?>">
                    <input type="hidden" name="row_id">
                    <input type="hidden" name="row_token">
                    <input type="hidden" name="action">
                    <div class="ktkt-fields">
                        <?php foreach ($cot as $name => [$label, $max]): ?>
                            <label class="<?= in_array($name, ['ten_thietbi', 'ten_moi', 'nhom', 'ghi_chu', 'ghi_chu_thang'], true) ? 'ktkt-wide' : '' ?>"><?= $escape($label) ?>
                                <?php if ($name === 'nhom'): ?>
                                    <select name="nhom">
                                        <option value="">Chưa phân nhóm</option>
                                        <?php foreach ($nhomOptions as $nhomOption): ?>
                                            <option value="<?= $escape($nhomOption) ?>"><?= $escape($nhomOption) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                <?php else: ?>
                                    <textarea name="<?= $name ?>" maxlength="<?= $max ?>" rows="<?= in_array($name, ['ten_thietbi', 'so_may'], true) ? 2 : 1 ?>" <?= $name === 'ten_thietbi' ? 'required' : '' ?>></textarea>
                                <?php endif; ?>
                            </label>
                        <?php endforeach; ?>
                    </div>
                    <div id="ktkt-new-plan">
                        <div class="ktkt-fields">
                            <label>Nơi thực hiện<input name="noi_thuc_hien" maxlength="255"></label>
                            <label>Chủ sở hữu<input name="chu_so_huu" maxlength="100" value="<?= $escape($donViTam) ?>"></label>
                        </div>
                        <p class="ktkt-note">Thiết bị mới chưa có tháng kế hoạch; chọn tháng trong bảng sau khi thêm.</p>
                    </div>
                    <p id="ktkt-dialog-error" role="alert"></p>
                    <div class="ktkt-dialog-actions">
                        <button class="ktkt-button" type="button" id="ktkt-cancel">Hủy</button>
                        <button class="ktkt-button ktkt-primary" type="submit">Lưu</button>
                    </div>
                </form>
            </dialog>
            <script>
            (() => {
                const status = document.getElementById('ktkt-status');
                const forms = [...document.querySelectorAll('.ktkt-row-form')];
                const dirty = new Set();
                let saving = false;
                function message(text, error = false) { status.textContent = text; status.style.color = error ? '#b91c1c' : '#166534'; }
                function showDirty() { document.getElementById('ktkt-dirty-count').textContent = dirty.size ? '(' + dirty.size + ')' : ''; }
                document.getElementById('ktkt-word').addEventListener('click', event => {
                    if ((dirty.size || saving) && !confirm('Word chỉ gồm dữ liệu đã lưu. Tiếp tục xuất?')) event.preventDefault();
                });
                async function send(data) {
                    const response = await fetch(window.location.href, { method: 'POST', body: data, credentials: 'same-origin' });
                    const result = await response.json();
                    if (!response.ok || !result.success) throw new Error(result.message || 'Không thể lưu dữ liệu.');
                    return result;
                }
                async function saveRow(form, clear = false) {
                    const data = new FormData(form);
                    data.set('action', clear ? 'clear' : 'plan');
                    const inputs = [...form.closest('tr').querySelectorAll('input[form="' + form.id + '"], textarea[form="' + form.id + '"]')];
                    inputs.forEach(input => { input.disabled = true; });
                    let result;
                    try { result = await send(data); }
                    finally { inputs.forEach(input => { input.disabled = false; }); }
                    form.elements.row_token.value = result.token;
                    if (clear) {
                        form.elements.noi_thuc_hien.value = '';
                        document.querySelectorAll('[form="' + form.id + '"][name="months[]"]').forEach(input => {
                            input.checked = false;
                            input.closest('td').classList.remove('ktkt-month-on');
                        });
                    }
                    document.querySelectorAll('[form="' + form.id + '"][name="months[]"]').forEach(input => { input.defaultChecked = input.checked; });
                    dirty.delete(form);
                    form.closest('tr').classList.remove('ktkt-dirty');
                    showDirty();
                    return result.message;
                }
                forms.forEach(form => {
                    const row = form.closest('tr');
                    row.querySelectorAll('input[form="' + form.id + '"], textarea[form="' + form.id + '"]').forEach(input => {
                        input.addEventListener('input', () => {
                            if (input.type === 'checkbox' && input.checked) {
                                const checked = [...row.querySelectorAll('input[name="months[]"]:checked')];
                                // Dòng cũ hơn 2 tháng được giữ; chỉ chặn việc chọn thêm tháng mới.
                                if (checked.length > <?= KEHOACH_MAX_PLAN_MONTHS ?> && checked.some(box => !box.defaultChecked)) {
                                    input.checked = false;
                                    message('Chỉ được chọn tối đa <?= KEHOACH_MAX_PLAN_MONTHS ?> tháng (2 đợt). Hãy bỏ bớt tháng trước.', true);
                                    return;
                                }
                            }
                            dirty.add(form);
                            row.classList.add('ktkt-dirty');
                            showDirty();
                            if (input.type === 'checkbox') input.closest('td').classList.toggle('ktkt-month-on', input.checked);
                        });
                    });
                    form.addEventListener('submit', async event => {
                        event.preventDefault();
                        if (saving) return;
                        saving = true;
                        try { message(await saveRow(form)); } catch (error) { message(error.message, true); } finally { saving = false; }
                    });
                    row.querySelector('.ktkt-clear').addEventListener('click', async () => {
                        if (saving || !confirm('Xóa các tháng và nơi thực hiện của thiết bị này? Thiết bị vẫn được giữ lại.')) return;
                        saving = true;
                        try { message(await saveRow(form, true)); } catch (error) { message(error.message, true); } finally { saving = false; }
                    });
                    row.querySelector('.ktkt-delete-device').addEventListener('click', async () => {
                        if (saving) return;
                        if (dirty.size) { message('Hãy lưu các dòng đã sửa trước khi xóa thiết bị.', true); return; }
                        if (!confirm('Xóa thiết bị và các kế hoạch liên quan? Nếu dòng chưa liên kết danh mục, chỉ dòng bảng tạm bị xóa. Thao tác không thể hoàn tác.')) return;
                        saving = true;
                        const data = new FormData(form);
                        data.set('action', 'delete');
                        try {
                            const result = await send(data);
                            alert(result.message);
                            window.location.reload();
                        } catch (error) {
                            message(error.message, true);
                            saving = false;
                        }
                    });
                });
                document.getElementById('ktkt-save-all').addEventListener('click', async () => {
                    if (saving) return;
                    if (!dirty.size) { message('Không có dòng nào cần lưu.'); return; }
                    saving = true;
                    let count = 0;
                    try {
                        for (const form of [...dirty]) { await saveRow(form); count++; }
                        message('Đã lưu ' + count + ' dòng.');
                    } catch (error) {
                        message('Đã lưu ' + count + ' dòng; các dòng còn lại chưa lưu. ' + error.message, true);
                    } finally { saving = false; }
                });
                const dialog = document.getElementById('ktkt-dialog');
                const deviceForm = document.getElementById('ktkt-device-form');
                const fields = <?= json_encode(array_keys($cot)) ?>;
                function openDevice(button, action) {
                    if (saving) return;
                    if (dirty.size) { message('Hãy lưu các dòng đã sửa trước khi sửa hoặc thêm thiết bị.', true); return; }
                    deviceForm.reset();
                    deviceForm.elements.action.value = action;
                    document.getElementById('ktkt-new-plan').hidden = action === 'edit';
                    document.getElementById('ktkt-dialog-title').textContent = action === 'edit' ? 'Sửa thiết bị tạm' : 'Thêm thiết bị tạm';
                    document.getElementById('ktkt-dialog-error').textContent = '';
                    if (button) {
                        const edit = button.closest('tr').querySelector('.ktkt-edit');
                        fields.forEach(field => { deviceForm.elements[field].value = edit.getAttribute('data-' + field.replaceAll('_', '-')) || ''; });
                        const form = button.closest('tr').querySelector('.ktkt-row-form');
                        if (action === 'edit') {
                            deviceForm.elements.row_id.value = form.elements.row_id.value;
                            deviceForm.elements.row_token.value = form.elements.row_token.value;
                        } else {
                            deviceForm.elements.stt.value = '';
                            deviceForm.elements.so_may.value = '';
                        }
                    }
                    dialog.showModal();
                }
                document.getElementById('ktkt-add').addEventListener('click', () => openDevice(null, 'add'));
                document.querySelectorAll('.ktkt-edit').forEach(button => button.addEventListener('click', () => openDevice(button, 'edit')));
                document.querySelectorAll('.ktkt-copy').forEach(button => button.addEventListener('click', () => openDevice(button, 'add')));
                document.getElementById('ktkt-cancel').addEventListener('click', () => dialog.close());
                deviceForm.addEventListener('submit', async event => {
                    event.preventDefault();
                    if (saving) return;
                    saving = true;
                    try { await send(new FormData(deviceForm)); window.location.reload(); }
                    catch (error) { document.getElementById('ktkt-dialog-error').textContent = error.message; saving = false; }
                });
                window.addEventListener('beforeunload', event => { if (dirty.size) event.preventDefault(); });
            })();
            </script>
        <?php endif; ?>
    <?php endif; ?>
</div>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
