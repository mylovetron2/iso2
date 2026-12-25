<?php
header('Content-Type: text/html; charset=UTF-8');
mb_internal_encoding('UTF-8');
require_once __DIR__ . '/../../includes/permissions.php';
$title = 'Lập kế hoạch bảo dưỡng định kỳ năm ' . $namKeHoach;
require_once __DIR__ . '/../layouts/header.php';

$canEdit = hasPermission('kehoachbaoduong.edit');
$showNhomLoai = $showNhomLoai ?? false;
$nhomLoaiOptions = $nhomLoaiOptions ?? [];
$isXsctBdvlView = $isXsctBdvlView ?? false;
$canAdd = $canEdit || hasPermission('kehoachbaoduong.create');
$canEditDevice = $canEdit || hasPermission('thietbi.edit') || hasAdminAccount();
$canDelete = ($_SESSION['username'] ?? '') === 'admin' || $canEdit || $canAdd || hasAdminAccount();
$showAdd = $canAdd;
$showActions = $canEditDevice || $canDelete || $showAdd;
$quarterColors = [1 => '#16a34a', 2 => '#ca8a04', 3 => '#ea580c', 4 => '#dc2626'];
$formatDate = static function ($date): string {
    $date = trim((string)$date);
    if ($date === '' || strpos($date, '0000') === 0) {
        return '';
    }
    $time = strtotime($date);
    return $time ? date('d/m/Y', $time) : '';
};
$formatYear = static function ($date): string {
    $date = trim((string)$date);
    $time = $date === '' || strpos($date, '0000') === 0 ? false : strtotime($date);
    $year = $time ? (int)date('Y', $time) : 0;
    return $year > 1970 ? (string)$year : '';
};
$renderUnitSelect = static function (string $class, string $current, array $options): string {
    $current = trim($current);
    if ($current !== '' && !in_array($current, $options, true)) {
        $options[] = $current;
    }
    $html = '<select class="' . $class . ' w-full border border-gray-300 rounded px-1 py-1 text-sm"><option value="">--</option>';
    foreach ($options as $option) {
        $selected = $option === $current ? ' selected' : '';
        $label = strtoupper(trim($option)) === 'PVT' ? 'Ban Vật tư-Hậu cần' : $option;
        $html .= '<option value="' . htmlspecialchars($option, ENT_QUOTES, 'UTF-8') . '"' . $selected . '>'
            . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</option>';
    }
    return $html . '</select>';
};
?>

<style>
    #plan-table td, #plan-table th { white-space: nowrap; }
    #plan-table th.stt-col, #plan-table td.stt-cell { min-width: 48px; text-align: center; }
    #plan-table td.name-cell { white-space: normal; overflow-wrap: anywhere; min-width: 160px; max-width: 200px; }
    #plan-table th.mamay-col, #plan-table td.device-mamay { white-space: normal; overflow-wrap: anywhere; min-width: 80px; max-width: 140px; }
    #plan-table th.sn-col, #plan-table td.sn-cell { white-space: normal; overflow-wrap: anywhere; width: 70px; min-width: 70px; max-width: 70px; }
    #plan-table th.q-col, #plan-table td.q-cell { width: 110px; min-width: 110px; text-align: center; padding: 4px; }
    .q-wrap { display: flex; align-items: center; gap: 4px; justify-content: center; }
    .ref-mark { width: 22px; text-align: center; flex: none; font-size: 0.9rem; }
    .q-btn {
        flex: 1; height: 28px; border-radius: 4px; font-size: 0.8rem; font-weight: 600;
        border: 1px dashed #d1d5db; background: #fff; color: #9ca3af; cursor: pointer;
    }
    .q-btn:disabled { cursor: default; opacity: 0.6; }
    .q-btn:not(:disabled):hover { border-color: #6b7280; color: #374151; }
    .q-btn.active { border-style: solid; color: #fff; background: #6b7280; border-color: #6b7280; }
    .q-btn.active[data-mark="TO"] { background: #eab308; border-color: #eab308; color: #1f2937; }
    .q-btn.active[data-mark="TP"] { background: #ea580c; border-color: #ea580c; color: #fff; }
    #plan-table th.month-col, #plan-table td.month-cell { min-width: 52px; width: 52px; text-align: center; padding: 4px; }
    .month-btn { width: 42px; height: 28px; border-radius: 4px; border: 1px solid #d1d5db; background: #fff; color: #6b7280; }
    .month-btn:not(:disabled) { cursor: pointer; }
    .month-btn:disabled { cursor: default; opacity: .65; }
    .month-btn.active { background: #365f91; border-color: #365f91; color: #fff; font-weight: 700; }
    #plan-table tr.saving { opacity: 0.6; }
    #plan-table tr.pending .q-btn.active { border-style: dashed; opacity: 0.75; }
    #plan-table tr.just-added { background-color: #d1fae5; }
</style>

<div class="w-full px-4 py-6">
    <div class="flex justify-between items-center mb-6">
        <h1 class="text-2xl font-bold flex items-center">
            <i class="fas fa-calendar-plus mr-2 text-blue-600"></i>
            Lập kế hoạch bảo dưỡng định kỳ năm <?php echo (int)$namKeHoach; ?>
        </h1>
        <a href="kehoachbaoduongdinhky.php?nam=<?php echo (int)$namThamKhao; ?>" class="bg-gray-500 hover:bg-gray-600 text-white px-4 py-2 rounded text-sm">
            <i class="fas fa-arrow-left mr-1"></i> Kế hoạch <?php echo (int)$namThamKhao; ?>
        </a>
    </div>

    <form method="GET" class="bg-white rounded-lg shadow p-4 mb-4">
        <div class="flex flex-col gap-4 md:flex-row md:items-end">
            <div class="flex-1 min-w-0">
                <label class="block text-sm font-medium mb-1">Tìm kiếm:</label>
                <input type="text" name="search" value="<?php echo htmlspecialchars($search); ?>"
                       placeholder="Tên thiết bị hoặc số S/N..." class="w-full border rounded px-3 py-2">
            </div>
            <div>
                <label class="block text-sm font-medium mb-1">Kế hoạch <?php echo (int)$namKeHoach; ?>:</label>
                <select name="trangthai" class="border rounded px-3 py-2" onchange="this.form.submit()">
                    <option value="" <?php echo $trangthai === '' ? 'selected' : ''; ?>>Tất cả</option>
                    <option value="chualap" <?php echo $trangthai === 'chualap' ? 'selected' : ''; ?>>Chưa chọn quý</option>
                    <option value="dalap" <?php echo $trangthai === 'dalap' ? 'selected' : ''; ?>>Đã chọn quý</option>
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium mb-1">Sắp xếp theo:</label>
                <select name="sapxep" class="border rounded px-3 py-2" onchange="this.form.submit()">
                    <option value="" <?php echo $sapxep === '' ? 'selected' : ''; ?>>Mặc định</option>
                    <option value="qui_tangdan" <?php echo $sapxep === 'qui_tangdan' ? 'selected' : ''; ?>>Quý tăng dần</option>
                    <?php if ($isDvlthTeam): ?>
                    <option value="import_temp" <?php echo $sapxep === 'import_temp' ? 'selected' : ''; ?>>Theo STT bảng tạm (S/N)</option>
                    <?php endif; ?>
                </select>
            </div>
            <?php if ($isAdmin): ?>
            <div>
                <label class="block text-sm font-medium mb-1">Bộ phận:</label>
                <select name="bophan" class="border rounded px-3 py-2" onchange="this.form.submit()">
                    <option value="" <?php echo $boPhanFilter === '' ? 'selected' : ''; ?>>Tất cả</option>
                    <?php foreach ($boPhanOptions as $code => $label): ?>
                        <option value="<?php echo htmlspecialchars((string)$code, ENT_QUOTES, 'UTF-8'); ?>" <?php echo $boPhanFilter === (string)$code ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($label, ENT_QUOTES, 'UTF-8'); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php endif; ?>
            <?php if ($showNhomLoai): ?>
            <div>
                <label class="block text-sm font-medium mb-1">Nhóm loại:</label>
                <select name="nhomloai" class="border rounded px-3 py-2" onchange="this.form.submit()">
                    <option value="" <?php echo $nhomLoaiFilter === '' ? 'selected' : ''; ?>>Tất cả</option>
                    <option value="__none__" <?php echo $nhomLoaiFilter === '__none__' ? 'selected' : ''; ?>>Chưa có nhóm loại</option>
                    <?php foreach ($nhomLoaiFilterOptions as $option): ?>
                        <option value="<?php echo htmlspecialchars($option, ENT_QUOTES, 'UTF-8'); ?>" <?php echo mb_strtoupper($nhomLoaiFilter, 'UTF-8') === mb_strtoupper($option, 'UTF-8') ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($option, ENT_QUOTES, 'UTF-8'); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php endif; ?>
            <div class="flex shrink-0">
                <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded mr-2">
                    <i class="fas fa-search mr-1"></i> Tìm
                </button>
                <a href="kehoachbaoduong2027.php" class="bg-gray-500 hover:bg-gray-600 text-white px-4 py-2 rounded">
                    <i class="fas fa-redo mr-1"></i> Reset
                </a>
            </div>
        </div>
    </form>
    <?php if ($sortWarning !== null): ?>
    <div class="bg-yellow-50 border border-yellow-300 text-yellow-800 px-4 py-3 rounded mb-4" role="status">
        <?php echo htmlspecialchars($sortWarning, ENT_QUOTES, 'UTF-8'); ?>
    </div>
    <?php endif; ?>

    <div class="grid grid-cols-2 md:grid-cols-6 gap-4 mb-4">
        <div class="bg-blue-50 border border-blue-200 rounded-lg p-3">
            <p class="text-sm text-blue-600 font-medium">Tổng thiết bị</p>
            <p id="total-devices" class="text-2xl font-bold text-blue-800"><?php echo number_format($total); ?></p>
        </div>
        <div class="bg-emerald-50 border border-emerald-200 rounded-lg p-3">
            <p class="text-sm text-emerald-600 font-medium">Tổng thiết bị đã kế hoạch</p>
            <p id="total-planned-devices" class="text-2xl font-bold text-emerald-800"><?php echo number_format($plannedTotal); ?></p>
        </div>
        <?php foreach ($quarterColors as $q => $color): ?>
        <div class="rounded-lg p-3 border" style="border-color:<?php echo $color; ?>;background:<?php echo $color; ?>15">
            <p class="text-sm font-medium" style="color:<?php echo $color; ?>">Quý <?php echo $q; ?>/<?php echo (int)$namKeHoach; ?></p>
            <p class="text-2xl font-bold" style="color:<?php echo $color; ?>" id="total-q<?php echo $q; ?>"><?php echo (int)$quarterTotals[$q]; ?></p>
        </div>
        <?php endforeach; ?>
    </div>

    <div class="mb-4">
        <div id="plan-actions" class="flex flex-wrap items-center gap-4 mb-2">
        <?php if ($canEdit && $pendingCount > 0): ?>
            <button type="button" id="apply-defaults" class="bg-emerald-600 hover:bg-emerald-700 text-white px-3 py-1 rounded text-sm">
                <i class="fas fa-save mr-1"></i> Lưu mặc định cho <span id="pending-count"><?php echo (int)$pendingCount; ?></span> thiết bị
            </button>
        <?php endif; ?>
        <?php if ($showAdd): ?>
            <button type="button" id="add-row" class="bg-indigo-600 hover:bg-indigo-700 text-white px-3 py-1 rounded text-sm">
                <i class="fas fa-plus mr-1"></i> Thêm dòng
            </button>
        <?php endif; ?>
        <?php if ($canImportXsctBdvl): ?>
        <a href="nhap_kh_baoduong_xsctbdvl.php" class="bg-purple-700 hover:bg-purple-800 text-white px-3 py-1 rounded text-sm">
            <i class="fas fa-images mr-1"></i> Nạp dữ liệu XSCTBĐVL từ hình
        </a>
        <?php endif; ?>
        <?php if (hasAdminAccount()): ?>
        <button type="button" disabled aria-disabled="true" title="Tạm thời đã vô hiệu hóa"
                class="bg-gray-400 text-white px-3 py-1 rounded text-sm cursor-not-allowed opacity-60">
            <i class="fas fa-sync-alt mr-1"></i> Đồng bộ TH từ bảng tạm
        </button>
        <?php endif; ?>
        <a href="kehoachbaoduong2027.php?action=exportPdf&search=<?php echo urlencode($search); ?>&nhomloai=<?php echo urlencode($nhomLoaiFilter); ?>&bophan=<?php echo urlencode($boPhanFilter); ?>" target="_blank" rel="noopener"
           class="bg-red-600 hover:bg-red-700 text-white px-3 py-1 rounded text-sm">
            <i class="fas fa-file-pdf mr-1"></i> In PDF
        </a>
        <a href="kehoachbaoduong2027.php?action=exportPdfMauMoi&search=<?php echo urlencode($search); ?>&nhomloai=<?php echo urlencode($nhomLoaiFilter); ?>&bophan=<?php echo urlencode($boPhanFilter); ?>" target="_blank" rel="noopener"
           class="bg-red-700 hover:bg-red-800 text-white px-3 py-1 rounded text-sm">
            <i class="fas fa-file-pdf mr-1"></i> In PDF mẫu 2
        </a>
        <a href="kehoachbaoduong2027.php?action=exportWord&search=<?php echo urlencode($search); ?>&nhomloai=<?php echo urlencode($nhomLoaiFilter); ?>&bophan=<?php echo urlencode($boPhanFilter); ?>"
           class="bg-blue-700 hover:bg-blue-800 text-white px-3 py-1 rounded text-sm">
            <i class="fas fa-file-word mr-1"></i> In Word
        </a>
        <a href="kehoachbaoduong2027.php?action=exportWordMauMoi&search=<?php echo urlencode($search); ?>&nhomloai=<?php echo urlencode($nhomLoaiFilter); ?>&bophan=<?php echo urlencode($boPhanFilter); ?>"
           class="bg-blue-700 hover:bg-blue-800 text-white px-3 py-1 rounded text-sm">
            <i class="fas fa-file-word mr-1"></i> In Word mẫu 2
        </a>
        <?php if (!$canEdit): ?>
            <span class="text-red-600 font-semibold">Bạn chỉ có quyền xem.</span>
        <?php endif; ?>
        </div>
        <div id="quarter-help" class="text-sm text-gray-600 space-y-1">
            <p><i class="fas fa-check text-blue-600"></i> Đã hoàn thành năm <?php echo (int)$namThamKhao; ?></p>
            <?php if ($isXsctBdvlView): ?>
            <p>Tháng tô xanh được chép đúng theo ảnh; <?php echo $canEdit ? 'bấm ô tháng để cập nhật kế hoạch' : 'chỉ tài khoản có quyền chỉnh sửa mới cập nhật được tháng'; ?>. Người quản lý thiết bị đã được ghi trong Ghi chú.</p>
            <?php else: ?>
            <p>
                Bấm ô Q1–Q4 để chọn quý kế hoạch <?php echo (int)$namKeHoach; ?>:
                lần 1 <strong class="rounded px-1" style="background:#eab308;color:#1f2937">TO – Bảo dưỡng nhỏ</strong>,
                lần 2 <strong class="rounded px-1 text-white" style="background:#ea580c">TP – Bảo dưỡng lớn</strong>,
                lần 3 bỏ chọn.
            </p>
            <p>Quý có kế hoạch năm <?php echo (int)$namThamKhao; ?> được chọn sẵn cho năm <?php echo (int)$namKeHoach; ?> (viền nét đứt = chưa lưu).</p>
            <?php endif; ?>
        </div>
    </div>
    <p id="add-row-status" role="status" class="mb-2 text-sm text-gray-700"></p>

    <div class="bg-white rounded-lg shadow overflow-hidden">
        <div class="overflow-x-auto">
            <table id="plan-table" class="w-full divide-y divide-gray-200" style="width:max-content;">
                <thead class="bg-gray-50">
                    <tr class="text-xs font-medium text-gray-500 uppercase">
                        <?php if ($isDvlthTeam): ?>
                        <th class="stt-col px-2 py-2">STT bảng tạm</th>
                        <?php endif; ?>
                        <?php if ($showActions): ?>
                            <th class="px-2 py-2 text-center border-r border-gray-300">Thao tác</th>
                        <?php endif; ?>
                        <th class="px-2 py-2 text-left">Tên thiết bị</th>
                        <th class="mamay-col px-2 py-2 text-left border-l border-gray-300">Mã máy</th>
                        <th class="sn-col px-2 py-2 text-left border-l border-gray-300">Số S/N</th>
                        <?php if ($showNhomLoai): ?>
                            <th class="nhomloai-col px-2 py-2 text-left border-l border-gray-300">Nhóm loại</th>
                        <?php endif; ?>
                        <th class="px-2 py-2 text-left border-l border-gray-300">Năm SX</th>
                        <?php if ($isXsctBdvlView): ?>
                            <?php for ($month = 1; $month <= 12; $month++): ?>
                                <th class="month-col border-l border-gray-300"><?php echo $month; ?></th>
                            <?php endfor; ?>
                        <?php else: ?>
                            <?php foreach ($quarterColors as $q => $color): ?>
                                <th class="q-col border-l border-gray-300">Q<?php echo $q; ?></th>
                            <?php endforeach; ?>
                        <?php endif; ?>
                        <th class="px-2 py-2 text-left border-l border-gray-300" title="Ngày thực hiện năm <?php echo (int)$namThamKhao; ?>">Ngày <?php echo (int)$namThamKhao; ?></th>
                        <th class="px-2 py-2 text-left border-l border-gray-300" style="min-width:110px">ĐV Chính</th>
                        <th class="px-2 py-2 text-left border-l border-gray-300" style="min-width:110px">ĐV Phụ</th>
                        <th class="px-2 py-2 text-left border-l border-gray-300" style="min-width:200px">Ghi chú</th>
                    </tr>
                </thead>
                <tbody class="bg-white divide-y divide-gray-200">
                <?php if ($showAdd): ?>
                    <tr id="new-row" class="bg-emerald-50" style="display:none">
                        <?php if ($isDvlthTeam): ?>
                        <td class="stt-cell px-2 py-1 text-center"></td>
                        <?php endif; ?>
                        <?php if ($showActions): ?>
                            <td class="border-r border-gray-300"></td>
                        <?php endif; ?>
                        <td class="px-2 py-1">
                            <input type="text" id="new-name" maxlength="255" placeholder="Tên thiết bị *" class="w-full border border-gray-300 rounded px-2 py-1 text-sm" style="min-width:160px">
                        </td>
                        <td class="px-2 py-1 border-l border-gray-300">
                            <input type="text" id="new-mamay" maxlength="255" placeholder="Mã máy (tự tạo nếu để trống)" title="Để trống để tạo tự động từ mã vật tư và S/N" class="w-full border border-gray-300 rounded px-2 py-1 text-sm" style="min-width:110px">
                        </td>
                        <td class="px-2 py-1 border-l border-gray-300">
                            <input type="text" id="new-serial" maxlength="100" placeholder="Số S/N" class="w-full border border-gray-300 rounded px-2 py-1 text-sm" style="min-width:70px">
                        </td>
                        <?php if ($showNhomLoai): ?>
                        <td class="px-2 py-1 border-l border-gray-300">
                            <select id="new-nhomloai" aria-label="Nhóm loại" class="w-full border border-gray-300 rounded px-2 py-1 text-sm">
                                <option value="">-- Chọn nhóm loại --</option>
                                <?php foreach ($nhomLoaiOptions as $option): ?>
                                    <option value="<?php echo htmlspecialchars($option, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($option, ENT_QUOTES, 'UTF-8'); ?></option>
                                <?php endforeach; ?>
                                <?php if (!in_array('Khác', $nhomLoaiOptions, true)): ?>
                                    <option value="Khác">Khác</option>
                                <?php endif; ?>
                            </select>
                        </td>
                        <?php endif; ?>
                        <td class="px-2 py-1 border-l border-gray-300">
                            <input type="number" id="new-year" min="1000" max="9999" step="1"
                                   placeholder="Năm SX" aria-label="Năm sản xuất"
                                   class="w-full border border-gray-300 rounded px-2 py-1 text-sm text-center">
                        </td>
                        <?php if ($isXsctBdvlView): ?>
                            <?php for ($month = 1; $month <= 12; $month++): ?>
                                <td class="month-cell border-l border-gray-300">
                                    <button type="button" class="month-btn" data-month="<?php echo $month; ?>" aria-pressed="false"><?php echo $month; ?></button>
                                </td>
                            <?php endfor; ?>
                        <?php else: ?>
                            <?php foreach ($quarterColors as $q => $color): ?>
                                <td class="q-cell border-l border-gray-300">
                                    <div class="q-wrap">
                                        <span class="ref-mark"></span>
                                        <button type="button" class="q-btn q<?php echo $q; ?>" data-q="<?php echo $q; ?>" aria-pressed="false">Q<?php echo $q; ?></button>
                                    </div>
                                </td>
                            <?php endforeach; ?>
                        <?php endif; ?>
                        <td class="px-2 py-1 border-l border-gray-300">
                            <button type="button" id="new-save" class="bg-emerald-600 hover:bg-emerald-700 text-white px-2 py-1 rounded text-sm" title="Lưu dòng mới"><i class="fas fa-check"></i> Lưu</button>
                            <button type="button" id="new-cancel" class="bg-gray-400 hover:bg-gray-500 text-white px-2 py-1 rounded text-sm" title="Hủy"><i class="fas fa-times"></i></button>
                        </td>
                        <td class="px-2 py-1 border-l border-gray-300"><?php echo $renderUnitSelect('new-chinh w-full', '', $donViOptions); ?></td>
                        <td class="px-2 py-1 border-l border-gray-300"><?php echo $renderUnitSelect('new-phu w-full', $isXsctBdvlView ? 'XSCTBĐVL' : '', $donViOptions); ?></td>
                        <td class="px-2 py-1 border-l border-gray-300">
                            <input type="text" id="new-note" maxlength="255" placeholder="Ghi chú" class="w-full border border-gray-300 rounded px-2 py-1 text-sm">
                        </td>
                    </tr>
                <?php endif; ?>
                <?php if (empty($rows)): ?>
                    <tr id="empty-plan-row"><td colspan="<?php echo ($showActions ? 13 : 12) + ($showNhomLoai ? 1 : 0) + ($isDvlthTeam ? 1 : 0) + ($isXsctBdvlView ? 8 : 0); ?>" class="px-4 py-8 text-center text-gray-500">Không có thiết bị nào.</td></tr>
                <?php endif; ?>
                <?php foreach ($rows as $row):
                    $ref = $row['ref'];
                    $plan = $row['plan'];
                    $source = $plan ?? $ref;
                    $displayName = trim((string)($source['device_tenvt'] ?? ''));
                    if ($displayName === '') {
                        $displayName = (string)$source['ten_thietbi'];
                    }
                    $deviceId = (int)($source['thietbi_id'] ?? 0);
                    $donViChinh = (string)($plan['donvi_lam_chinh'] ?? $ref['donvi_lam_chinh'] ?? '');
                    $donViPhu = (string)($plan['donvi_lam_phu'] ?? $ref['donvi_lam_phu'] ?? '');
                    $ghiChu = (string)($plan['ghi_chu'] ?? $ref['ghi_chu'] ?? '');
                    ?>
                    <tr<?php if ((int)($plan['id'] ?? 0) > 0): ?> id="plan-row-<?php echo (int)$plan['id']; ?>"<?php endif; ?>
                        class="plan-row hover:bg-gray-50<?php echo $row['pending'] ? ' pending' : ''; ?>"
                        data-device-id="<?php echo $deviceId; ?>"
                        data-ref-id="<?php echo (int)($ref['id'] ?? 0); ?>"
                        data-plan-id="<?php echo (int)($plan['id'] ?? 0); ?>">
                        <?php if ($isDvlthTeam): ?>
                        <td class="stt-cell px-2 py-1 text-center text-sm text-gray-600"><?php echo htmlspecialchars((string)($row['temp_stt'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
                        <?php endif; ?>
                        <?php if ($showActions): ?>
                            <td class="px-2 py-1 text-center border-r border-gray-300" style="white-space:nowrap">
                                <?php if ($canEditDevice): ?>
                                    <button type="button" class="edit-device text-indigo-600 hover:text-indigo-800 mr-2 disabled:text-gray-400 disabled:cursor-not-allowed"
                                            title="<?php echo $deviceId > 0 ? 'Sửa thiết bị' : 'Dòng kế hoạch chưa liên kết với thiết bị'; ?>"
                                            aria-label="<?php echo $deviceId > 0 ? 'Sửa thiết bị' : 'Không thể sửa: dòng kế hoạch chưa liên kết với thiết bị'; ?>"
                                            <?php echo $deviceId > 0 ? '' : 'disabled'; ?>>
                                        <i class="fas fa-edit" aria-hidden="true"></i> Sửa
                                    </button>
                                <?php endif; ?>
                                <?php if ($showAdd): ?>
                                    <button type="button" class="copy-plan-row text-blue-600 hover:text-blue-800 mr-2"
                                            title="Copy dòng sang dòng mới"
                                            aria-label="Copy dòng sang dòng mới">
                                        <i class="fas fa-copy" aria-hidden="true"></i> Copy
                                    </button>
                                <?php endif; ?>
                                <?php if ($canDelete && (int)($plan['id'] ?? 0) > 0): ?>
                                    <button type="button" class="delete-plan-row text-red-600 hover:text-red-800"
                                            data-plan-id="<?php echo (int)$plan['id']; ?>"
                                            title="Xóa kế hoạch năm <?php echo (int)$namKeHoach; ?>"
                                            aria-label="Xóa kế hoạch năm <?php echo (int)$namKeHoach; ?>">
                                        <i class="fas fa-trash" aria-hidden="true"></i>
                                    </button>
                                <?php endif; ?>
                            </td>
                        <?php endif; ?>
                        <td class="name-cell px-2 py-1 text-sm font-medium text-gray-900">
                            <?php echo htmlspecialchars($displayName, ENT_QUOTES, 'UTF-8'); ?>
                            <?php if ($ref === null): ?>
                                <span class="ml-1 text-xs text-gray-500">(không có trong KH <?php echo (int)$namThamKhao; ?>)</span>
                            <?php endif; ?>
                        </td>
                        <td class="device-mamay px-2 py-1 text-sm font-mono text-gray-700 border-l border-gray-300"><?php echo htmlspecialchars((string)($source['mamay'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
                        <td class="sn-cell px-2 py-1 text-sm font-mono text-blue-700 border-l border-gray-300"><?php echo htmlspecialchars((string)($source['so_serial'] ?? '')); ?></td>
                        <?php if ($showNhomLoai): ?>
                            <td class="device-nhomloai px-2 py-1 text-sm text-gray-700 border-l border-gray-300"><?php echo htmlspecialchars((string)($plan['nhom_loai'] ?? $ref['nhom_loai'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
                        <?php endif; ?>
                        <td class="device-year px-2 py-1 text-sm text-gray-700 text-center border-l border-gray-300"><?php echo $formatYear($source['ngayktsd'] ?? ''); ?></td>
                        <?php if ($isXsctBdvlView): ?>
                            <?php for ($month = 1; $month <= 12; $month++):
                                $mark = (string)($row['month_marks'][$month] ?? '');
                                $editableMonth = $canEdit && isset($plan['months']);
                                ?>
                                <td class="month-cell border-l border-gray-300">
                                    <button type="button" class="month-btn<?php echo $mark !== '' ? ' active' : ''; ?>"
                                            data-month="<?php echo $month; ?>" data-editable="<?php echo $editableMonth ? '1' : '0'; ?>"
                                            aria-pressed="<?php echo $mark !== '' ? 'true' : 'false'; ?>"
                                            <?php echo $editableMonth ? '' : 'disabled'; ?>><?php echo $mark !== '' ? 'TO' : $month; ?></button>
                                </td>
                            <?php endfor; ?>
                        <?php else: ?>
                            <?php foreach ($quarterColors as $q => $color):
                                $refDone = $ref !== null && !empty($ref['qui_' . $q . '_hoantat']);
                                $active = $row['quarters'][$q];
                                $mark = (string)($row['marks'][$q] ?? ($active ? 'TO' : ''));
                                ?>
                                <td class="q-cell border-l border-gray-300">
                                    <div class="q-wrap">
                                        <span class="ref-mark" title="Năm <?php echo (int)$namThamKhao; ?>: đã hoàn thành">
                                            <?php if ($refDone): ?>
                                                <i class="fas fa-check text-blue-600"></i>
                                            <?php endif; ?>
                                        </span>
                                        <button type="button" class="q-btn q<?php echo $q; ?><?php echo $active ? ' active' : ''; ?>"
                                                data-q="<?php echo $q; ?>" data-mark="<?php echo htmlspecialchars($mark, ENT_QUOTES, 'UTF-8'); ?>"
                                                aria-pressed="<?php echo $active ? 'true' : 'false'; ?>"
                                                <?php echo $canEdit ? '' : 'disabled'; ?>><?php echo htmlspecialchars($mark !== '' ? $mark : 'Q' . $q, ENT_QUOTES, 'UTF-8'); ?></button>
                                    </div>
                                </td>
                            <?php endforeach; ?>
                        <?php endif; ?>
                        <td class="px-2 py-1 text-sm text-gray-600 border-l border-gray-300">
                            <?php echo htmlspecialchars(implode(', ', array_filter(array_map(
                                $formatDate,
                                $ref['ngay_thuc_hien_list'] ?? [$ref['ngay_thuc_hien'] ?? '']
                            )))); ?>
                        </td>
                        <td class="px-2 py-1 border-l border-gray-300">
                            <?php echo $renderUnitSelect('unit-select unit-chinh', $donViChinh, $donViOptions); ?>
                        </td>
                        <td class="px-2 py-1 border-l border-gray-300">
                            <?php echo $renderUnitSelect('unit-select unit-phu', $donViPhu, $donViOptions); ?>
                        </td>
                        <td class="px-2 py-1 border-l border-gray-300">
                            <input type="text" maxlength="255" value="<?php echo htmlspecialchars($ghiChu, ENT_QUOTES, 'UTF-8'); ?>"
                                   class="note-input w-full border border-gray-300 rounded px-2 py-1 text-sm" style="min-width:200px"
                                   <?php echo $canEdit ? '' : 'disabled'; ?>>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php if ($canEditDevice): ?>
<dialog id="edit-device-dialog" class="rounded-lg shadow-lg p-6 max-w-lg w-full">
    <form id="edit-device-form" class="space-y-3">
        <h2 class="text-lg font-semibold">Sửa thông tin thiết bị</h2>
        <p class="text-sm text-gray-600">Tên thiết bị cập nhật theo danh mục thiết bị; tên và S/N đã lưu trong kế hoạch được giữ nguyên. Thay đổi S/N có thể ảnh hưởng liên kết hồ sơ thiết bị.</p>
        <label class="block">Tên thiết bị
            <input id="edit-device-name" required maxlength="255" class="w-full border rounded px-2 py-1">
        </label>
        <label class="block">Số S/N
            <input id="edit-device-serial" maxlength="100" class="w-full border rounded px-2 py-1">
        </label>
        <label class="block">Mã máy (để trống để tự tạo từ mã vật tư, model và S/N)
            <input id="edit-device-mamay" maxlength="255" class="w-full border rounded px-2 py-1">
        </label>
        <label class="block" id="edit-device-nhomloai-label" style="display:none">Nhóm loại
            <select id="edit-device-nhomloai" class="w-full border rounded px-2 py-1"></select>
        </label>
        <label class="block">Năm SX (lưu vào ngày sử dụng)
            <input id="edit-device-year" type="number" min="1000" max="9999" step="1" class="w-full border rounded px-2 py-1">
        </label>
        <p class="text-sm text-gray-600">Để trống năm để xóa Năm SX; nhập năm sẽ đặt ngày 01/01 của năm đó.</p>
        <p id="edit-device-error" role="alert" class="text-sm text-red-700"></p>
        <div class="flex gap-2">
            <button type="submit" class="bg-indigo-600 text-white px-3 py-1 rounded">Lưu</button>
            <button type="button" id="edit-device-cancel" class="bg-gray-400 text-white px-3 py-1 rounded">Hủy</button>
        </div>
    </form>
</dialog>
<?php endif; ?>

<script>
(function () {
    const csrfToken = <?php echo json_encode($csrfToken); ?>;
    const endpoint = 'kehoachbaoduong2027.php?action=';
    const canEdit = <?php echo $canEdit ? 'true' : 'false'; ?>;
    const monthView = <?php echo $isXsctBdvlView ? 'true' : 'false'; ?>;
    function updateTotals() {
        if (monthView) {
            const rows = Array.from(document.querySelectorAll('.plan-row'));
            document.getElementById('total-planned-devices').textContent =
                rows.filter(row => row.querySelector('.month-btn.active')).length.toLocaleString('en-US');
            for (let q = 1; q <= 4; q++) {
                const first = (q - 1) * 3 + 1;
                const selectors = [first, first + 1, first + 2].map(month =>
                    '.month-btn[data-month="' + month + '"].active').join(',');
                document.getElementById('total-q' + q).textContent =
                    rows.filter(row => row.querySelector(selectors)).length;
            }
        } else {
            document.getElementById('total-planned-devices').textContent =
                Array.from(document.querySelectorAll('.plan-row')).filter(row => row.querySelector('.q-btn.active')).length.toLocaleString('en-US');
            for (let q = 1; q <= 4; q++) {
                document.getElementById('total-q' + q).textContent =
                    document.querySelectorAll('.plan-row .q-btn.q' + q + '.active').length;
            }
        }
    }

    function setRowBusy(row, busy) {
        row.classList.toggle('saving', busy);
        row.querySelectorAll('.q-btn, .unit-select, .note-input').forEach(el => { el.disabled = busy || !canEdit; });
        row.querySelectorAll('.month-btn').forEach(el => { el.disabled = busy || el.dataset.editable !== '1'; });
    }

    async function post(action, payload) {
        const response = await fetch(endpoint + action, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrfToken },
            body: JSON.stringify(payload)
        });
        const data = await response.json().catch(() => ({}));
        if (!response.ok || !data.success) {
            throw new Error(data.message || 'Không thể lưu, vui lòng thử lại');
        }
        return data;
    }

    function rowIds(row) {
        return { ref_id: parseInt(row.dataset.refId, 10) || 0, plan_id: parseInt(row.dataset.planId, 10) || 0 };
    }

    function setQuarterButton(button, mark) {
        button.dataset.mark = mark;
        button.textContent = mark || 'Q' + button.dataset.q;
        button.classList.toggle('active', mark !== '');
        button.setAttribute('aria-pressed', mark !== '' ? 'true' : 'false');
    }

    function setMonthButton(button, planned) {
        button.classList.toggle('active', planned);
        button.textContent = planned ? 'TO' : button.dataset.month;
        button.setAttribute('aria-pressed', planned ? 'true' : 'false');
    }

    const QUARTER_CYCLE = { '': 'TO', 'TO': 'TP', 'TP': '' };

    function nextQuarterMark(button) {
        const current = button.classList.contains('active') ? (button.dataset.mark || 'TO') : '';
        return QUARTER_CYCLE[current] ?? '';
    }

    function rowQuarters(row, override) {
        const quarters = {};
        row.querySelectorAll('.q-btn').forEach(btn => {
            const q = parseInt(btn.dataset.q, 10);
            if (override && override.q === q) {
                quarters[q] = override.mark;
            } else {
                quarters[q] = btn.classList.contains('active') ? (btn.dataset.mark || 'TO') : '';
            }
        });
        return quarters;
    }

    function markSaved(row, data) {
        row.dataset.planId = data.plan_id;
        if (row.classList.contains('pending')) {
            row.classList.remove('pending');
            updatePendingCount();
        }
    }

    function updatePendingCount() {
        const count = document.querySelectorAll('.plan-row.pending').length;
        const counter = document.getElementById('pending-count');
        if (counter) { counter.textContent = count; }
        const button = document.getElementById('apply-defaults');
        if (button && count === 0) { button.remove(); }
    }

    function bindPlanRow(row) {
    row.querySelectorAll('.edit-device').forEach(button => {
        button.addEventListener('click', async () => {
            button.disabled = true;
            try {
                const data = await post('getDevice', { device_id: Number(row.dataset.deviceId) });
                const device = data.device;
                editDeviceForm.dataset.deviceId = device.stt;
                document.getElementById('edit-device-name').value = device.tenvt || '';
                document.getElementById('edit-device-serial').value = device.somay || '';
                document.getElementById('edit-device-mamay').value = device.mamay || '';
                const nhomLoaiLabel = document.getElementById('edit-device-nhomloai-label');
                nhomLoaiLabel.style.display = data.has_nhom_loai ? '' : 'none';
                const nhomLoaiSelect = document.getElementById('edit-device-nhomloai');
                const nhomLoaiOptions = (data.nhom_loai_options || []).slice();
                if (device.nhom_loai && !nhomLoaiOptions.includes(device.nhom_loai)) { nhomLoaiOptions.push(device.nhom_loai); }
                nhomLoaiSelect.replaceChildren(new Option('-- Chọn nhóm loại --', ''));
                nhomLoaiOptions.forEach(value => nhomLoaiSelect.add(new Option(value, value)));
                if (!nhomLoaiOptions.includes('Khác')) { nhomLoaiSelect.add(new Option('Khác', 'Khác')); }
                nhomLoaiSelect.value = device.nhom_loai || '';
                const year = Number(String(device.ngayktsd || '').slice(0, 4));
                document.getElementById('edit-device-year').value = year > 1970 ? String(year) : '';
                document.getElementById('edit-device-error').textContent = '';
                editDeviceDialog.showModal();
            } catch (error) {
                alert(error.message);
            } finally {
                button.disabled = false;
            }
        });
    });
    row.querySelectorAll('.delete-plan-row').forEach(button => {
        button.addEventListener('click', async () => {
            if (!confirm('Xóa dòng kế hoạch năm <?php echo (int)$namKeHoach; ?> này? Dữ liệu tham khảo năm <?php echo (int)$namThamKhao; ?> sẽ được giữ lại.')) {
                return;
            }
            button.disabled = true;
            try {
                await post('deleteRow', { plan_id: parseInt(button.dataset.planId, 10) });
                window.location.reload();
            } catch (error) {
                button.disabled = false;
                alert(error.message);
            }
        });
    });
    row.querySelectorAll('.copy-plan-row').forEach(button => {
        button.addEventListener('click', () => {
            const newRow = document.getElementById('new-row');
            if (!newRow) {
                alert('Tài khoản không có quyền thêm dòng kế hoạch');
                return;
            }
            document.getElementById('new-name').value = row.querySelector('.name-cell')?.childNodes[0]?.textContent.trim() || '';
            document.getElementById('new-mamay').value = row.querySelector('.device-mamay')?.textContent.trim() || '';
            document.getElementById('new-serial').value = row.querySelector('.sn-cell')?.textContent.trim() || '';
            const nhomLoai = document.getElementById('new-nhomloai');
            if (nhomLoai) {
                const value = row.querySelector('.device-nhomloai')?.textContent.trim() || '';
                if (value && !Array.from(nhomLoai.options).some(option => option.value === value)) {
                    nhomLoai.add(new Option(value, value));
                }
                nhomLoai.value = value;
            }
            document.getElementById('new-year').value = row.querySelector('.device-year')?.textContent.trim() || '';
            if (monthView) {
                newRow.querySelectorAll('.month-btn').forEach(monthButton => {
                    const source = row.querySelector('.month-btn[data-month="' + monthButton.dataset.month + '"]');
                    setMonthButton(monthButton, source?.classList.contains('active') || false);
                });
            } else {
                newRow.querySelectorAll('.q-btn').forEach(qButton => {
                    const source = row.querySelector('.q-btn[data-q="' + qButton.dataset.q + '"]');
                    setQuarterButton(qButton, source?.classList.contains('active') ? (source.dataset.mark || 'TO') : '');
                });
            }
            newRow.querySelector('.new-chinh').value = row.querySelector('.unit-chinh')?.value || '';
            newRow.querySelector('.new-phu').value = row.querySelector('.unit-phu')?.value || (monthView ? 'XSCTBĐVL' : '');
            document.getElementById('new-note').value = row.querySelector('.note-input')?.value || '';
            newRow.style.display = '';
            document.getElementById('new-name').focus();
            document.getElementById('add-row-status').textContent = 'Đã copy dữ liệu dòng. Chỉnh sửa tên/SN nếu cần rồi bấm Lưu.';
        });
    });

    row.querySelectorAll('.q-btn').forEach(button => {
        button.addEventListener('click', async () => {
            const row = button.closest('.plan-row');
            const mark = nextQuarterMark(button);
            setRowBusy(row, true);
            try {
                const data = await post('saveQuarter', Object.assign(rowIds(row), {
                    quarters: rowQuarters(row, { q: parseInt(button.dataset.q, 10), mark })
                }));
                markSaved(row, data);
                setQuarterButton(button, mark);
                updateTotals();
            } catch (error) {
                alert(error.message);
            } finally {
                setRowBusy(row, false);
            }
        });
    });

    row.querySelectorAll('.month-btn').forEach(button => {
        button.addEventListener('click', async () => {
            if (button.disabled) { return; }
            const planRow = button.closest('.plan-row');
            const planned = !button.classList.contains('active');
            setRowBusy(planRow, true);
            try {
                await post('saveMonth', {
                    plan_id: parseInt(planRow.dataset.planId, 10) || 0,
                    month: parseInt(button.dataset.month, 10),
                    planned
                });
                setMonthButton(button, planned);
                updateTotals();
            } catch (error) {
                alert(error.message);
            } finally {
                setRowBusy(planRow, false);
            }
        });
    });

    row.querySelectorAll('.unit-select').forEach(select => {
        let previous = select.value;
        select.addEventListener('change', async () => {
            const row = select.closest('.plan-row');
            setRowBusy(row, true);
            try {
                const data = await post('saveDonVi', Object.assign(rowIds(row), {
                    quarters: rowQuarters(row),
                    donvi_lam_chinh: row.querySelector('.unit-chinh').value,
                    donvi_lam_phu: row.querySelector('.unit-phu').value
                }));
                markSaved(row, data);
                previous = select.value;
            } catch (error) {
                select.value = previous;
                alert(error.message);
            } finally {
                setRowBusy(row, false);
            }
        });
    });

    row.querySelectorAll('.note-input').forEach(input => {
        let saved = input.value;
        input.addEventListener('change', async () => {
            const row = input.closest('.plan-row');
            const value = input.value;
            setRowBusy(row, true);
            try {
                const data = await post('saveGhiChu', Object.assign(rowIds(row), {
                    quarters: rowQuarters(row),
                    ghi_chu: value
                }));
                markSaved(row, data);
                saved = value;
            } catch (error) {
                input.value = saved;
                alert(error.message);
            } finally {
                setRowBusy(row, false);
            }
        });
    });
    }

    const editDeviceDialog = document.getElementById('edit-device-dialog');
    const editDeviceForm = document.getElementById('edit-device-form');
    if (editDeviceForm) {
        editDeviceDialog.addEventListener('cancel', event => {
            if (editDeviceForm.querySelector('button[type="submit"]').disabled) { event.preventDefault(); }
        });
        document.getElementById('edit-device-cancel').addEventListener('click', () => editDeviceDialog.close());
        editDeviceForm.addEventListener('submit', async event => {
            event.preventDefault();
            const errorMessage = document.getElementById('edit-device-error');
            editDeviceForm.querySelectorAll('input, select, button').forEach(el => { el.disabled = true; });
            errorMessage.textContent = '';
            try {
                const data = await post('saveDevice', {
                    device_id: Number(editDeviceForm.dataset.deviceId),
                    tenvt: document.getElementById('edit-device-name').value.trim(),
                    somay: document.getElementById('edit-device-serial').value.trim(),
                    mamay: document.getElementById('edit-device-mamay').value.trim(),
                    nhom_loai: document.getElementById('edit-device-nhomloai').value.trim(),
                    nam_sx: document.getElementById('edit-device-year').value.trim()
                });
                const device = data.device;
                document.querySelectorAll('.plan-row').forEach(row => {
                    if (Number(row.dataset.deviceId) !== Number(device.stt)) { return; }
                    row.querySelector('.name-cell').textContent = device.tenvt || '';
                    const nhomLoaiCell = row.querySelector('.device-nhomloai');
                    if (nhomLoaiCell) { nhomLoaiCell.textContent = device.nhom_loai || ''; }
                    row.querySelector('.device-mamay').textContent = device.mamay || '';
                    const year = Number(String(device.ngayktsd || '').slice(0, 4));
                    row.querySelector('.device-year').textContent = year > 1970 ? String(year) : '';
                    // Dòng từ bảng tạm: sửa thiết bị cũng là sửa S/N của chính dòng kế hoạch.
                    if (data.staged) { row.querySelector('.sn-cell').textContent = device.somay || ''; }
                });
                editDeviceDialog.close();
                document.getElementById('add-row-status').textContent = data.staged
                    ? 'Đã cập nhật dòng kế hoạch.'
                    : 'Đã cập nhật tên thiết bị; tên và S/N lưu trong kế hoạch được giữ nguyên.';
            } catch (error) {
                errorMessage.textContent = error.message;
            } finally {
                editDeviceForm.querySelectorAll('input, select, button').forEach(el => { el.disabled = false; });
            }
        });
    }

    document.querySelectorAll('.plan-row').forEach(bindPlanRow);

    const newRow = document.getElementById('new-row');
    if (newRow) {
        const nameInput = document.getElementById('new-name');
        const serialInput = document.getElementById('new-serial');
        const yearInput = document.getElementById('new-year');
        const saveButton = document.getElementById('new-save');
        const status = document.getElementById('add-row-status');

        newRow.querySelectorAll('.q-btn').forEach(button => {
            button.addEventListener('click', () => {
                setQuarterButton(button, nextQuarterMark(button));
            });
        });
        newRow.querySelectorAll('.month-btn').forEach(button => {
            button.addEventListener('click', () => {
                setMonthButton(button, !button.classList.contains('active'));
            });
        });

        document.getElementById('add-row').addEventListener('click', () => {
            newRow.style.display = '';
            nameInput.focus();
        });
        document.getElementById('new-cancel').addEventListener('click', () => {
            newRow.style.display = 'none';
        });
        newRow.addEventListener('keydown', event => {
            if (event.key === 'Enter') { event.preventDefault(); saveButton.click(); }
            if (event.key === 'Escape') { document.getElementById('new-cancel').click(); }
        });

        saveButton.addEventListener('click', async () => {
            const name = nameInput.value.trim();
            if (!name) {
                alert('Vui lòng nhập tên thiết bị');
                nameInput.focus();
                return;
            }
            newRow.querySelectorAll('input, select, button').forEach(el => { el.disabled = true; });
            status.textContent = '';
            try {
                const data = await post('addRow', {
                    ten_thietbi: name,
                    so_serial: serialInput.value.trim(),
                    mamay: document.getElementById('new-mamay').value.trim(),
                    nhom_loai: document.getElementById('new-nhomloai') ? document.getElementById('new-nhomloai').value.trim() : '',
                    nam_sx: yearInput.value.trim(),
                    quarters: rowQuarters(newRow),
                    months: monthView
                        ? Array.from(newRow.querySelectorAll('.month-btn.active')).map(button => parseInt(button.dataset.month, 10))
                        : null,
                    donvi_lam_chinh: newRow.querySelector('.new-chinh').value,
                    donvi_lam_phu: newRow.querySelector('.new-phu').value,
                    ghi_chu: document.getElementById('new-note').value.trim()
                });
                newRow.style.display = 'none';
                newRow.querySelectorAll('input').forEach(input => { input.value = ''; });
                newRow.querySelectorAll('select').forEach(select => { select.value = ''; });
                newRow.querySelectorAll('.q-btn').forEach(button => setQuarterButton(button, ''));
                newRow.querySelectorAll('.month-btn').forEach(button => setMonthButton(button, false));
                status.textContent = 'Đã thêm dòng kế hoạch.';
                try {
                    const url = new URL(window.location.href);
                    url.searchParams.delete('action');
                    url.hash = '';
                    const response = await fetch(url.toString(), { headers: { 'Accept': 'text/html' } });
                    if (!response.ok) { throw new Error('Không tải được dữ liệu mới'); }
                    const page = new DOMParser().parseFromString(await response.text(), 'text/html');
                    if (!page.getElementById('plan-table')) { throw new Error('Không tải được bảng kế hoạch'); }
                    const addedRow = page.getElementById('plan-row-' + data.plan_id);
                    if (addedRow) {
                        const emptyRow = document.getElementById('empty-plan-row');
                        if (emptyRow) { emptyRow.remove(); }
                        newRow.after(addedRow);
                        bindPlanRow(addedRow);
                        addedRow.classList.add('just-added');
                        window.setTimeout(() => addedRow.classList.remove('just-added'), 4000);
                        document.getElementById('total-devices').textContent =
                            document.querySelectorAll('.plan-row').length.toLocaleString('en-US');
                        updateTotals();
                    } else if (url.searchParams.get('search') || url.searchParams.get('trangthai') || url.searchParams.get('nhomloai') || url.searchParams.get('bophan')) {
                        status.textContent = 'Đã thêm dòng; dòng mới không thuộc kết quả lọc hiện tại.';
                    } else {
                        throw new Error('Không tìm thấy dòng vừa thêm');
                    }
                } catch (error) {
                    status.textContent = 'Đã lưu, nhưng không cập nhật được bảng: ' + error.message + '. Vui lòng tải lại trang.';
                }
            } catch (error) {
                alert(error.message);
            } finally {
                newRow.querySelectorAll('input, select, button').forEach(el => { el.disabled = false; });
            }
        });
    }

    const applyButton = document.getElementById('apply-defaults');
    if (applyButton) {
        applyButton.addEventListener('click', async () => {
            applyButton.disabled = true;
            try {
                await post('applyDefaults', { search: <?php echo json_encode($search); ?> });
                window.location.reload();
            } catch (error) {
                applyButton.disabled = false;
                alert(error.message);
            }
        });
    }
})();
</script>

<?php require_once __DIR__ . '/../layouts/footer.php'; ?>
