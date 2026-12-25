<?php 
header('Content-Type: text/html; charset=UTF-8');
mb_internal_encoding('UTF-8');
require_once __DIR__ . '/../../includes/permissions.php';
$title = 'Kế hoạch Bảo dưỡng thiết bị định kỳ';
require_once __DIR__ . '/../layouts/header.php'; 
?>

<div class="w-full px-4 py-6">
    <div class="flex justify-between items-center mb-6">
        <h1 class="text-2xl font-bold flex items-center">
            <i class="fas fa-tools mr-2 text-blue-600"></i> Kế hoạch Bảo dưỡng thiết bị định kỳ
        </h1>
        <div class="flex gap-2">
            <!-- Nút Khóa / Mở khóa chỉnh sửa -->
            <?php if (hasPermission('kehoachbaoduong.edit')): ?>
            <button type="button" id="editLockBtn" onclick="toggleEditLock()"
                    class="flex items-center gap-1 px-4 py-2 rounded text-sm font-semibold transition-colors duration-150"
                    title="Khóa/Mở khóa chỉnh sửa ID TB, ĐV Chính, ĐV Phụ">
                <i id="editLockIcon" class="fas fa-lock"></i>
                <span id="editLockLabel">Mở khóa sửa</span>
            </button>
            <?php endif; ?>
            <a href="kehoachbaoduong2027.php" class="bg-indigo-600 hover:bg-indigo-700 text-white px-4 py-2 rounded text-sm">
                <i class="fas fa-calendar-plus mr-1"></i> Lập kế hoạch 2027
            </a>
            <a href="kehoachbaoduongdinhky.php?action=thongke&nam=<?php echo $nam; ?>" 
               class="bg-purple-600 hover:bg-purple-700 text-white px-4 py-2 rounded text-sm">
                <i class="fas fa-chart-bar mr-1"></i> Thống kê
            </a>

            <?php if (hasPermission('kehoachbaoduong.create')): ?>
            <a href="import_temp_bddk.php" class="bg-green-600 hover:bg-green-700 text-white px-4 py-2 rounded text-sm">
                <i class="fas fa-file-import mr-1"></i> Import Excel bảng tạm
            </a>
            <?php endif; ?>

            <?php if (!empty($canImportPvtBddk)): ?>
            <a href="nhap_kh_baoduong_pvt.php?nam=2027" class="bg-teal-600 hover:bg-teal-700 text-white px-4 py-2 rounded text-sm">
                <i class="fas fa-file-excel mr-1"></i> Nhập Excel BDDK PVT
            </a>
            <?php endif; ?>
            
            <?php if (false && hasPermission('kehoachbaoduong.create')): ?>
            <a href="kehoachbaoduongdinhky.php?action=import" class="bg-green-600 hover:bg-green-700 text-white px-4 py-2 rounded text-sm">
                <i class="fas fa-file-import mr-1"></i> Import Excel
            </a>
            <?php endif; ?>
            
            <?php if (hasPermission('kehoachbaoduong.create')): ?>
            <button type="button" onclick="openAddThietbiModal()" class="bg-emerald-600 hover:bg-emerald-700 text-white px-4 py-2 rounded text-sm">
                <i class="fas fa-plus mr-1"></i> Thêm từ danh sách thiết bị
            </button>
            <?php endif; ?>
            
            <?php if (!empty($items)): ?>
            <?php 
            $exportUrl = "kehoachbaoduongdinhky.php?action=exportExcel&nam=" . $nam;
            if (!empty($search)) $exportUrl .= "&search=" . urlencode($search);
            if (isset($qui) && $qui > 0) $exportUrl .= "&qui=" . $qui;            if (!empty($nhomsc)) $exportUrl .= "&nhomsc=" . urlencode($nhomsc);            if (!empty($trangthai)) $exportUrl .= "&trangthai=" . urlencode($trangthai);
            if (isset($sapxep)) $exportUrl .= "&sapxep=" . urlencode($sapxep);
            if (!empty($thietbi_id_filter)) $exportUrl .= "&thietbi_id_filter=" . urlencode($thietbi_id_filter);
            if (!empty($_GET['donvi_chinh'])) $exportUrl .= "&donvi_chinh=" . urlencode($_GET['donvi_chinh']);
            if (!empty($_GET['donvi_phu'])) $exportUrl .= "&donvi_phu=" . urlencode($_GET['donvi_phu']);
            ?>
            <a href="<?php echo $exportUrl; ?>" class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded text-sm">
                <i class="fas fa-file-excel mr-1"></i> Xuất Excel
            </a>
            <?php endif; ?>
            
            <?php if (false): ?>
            <a href="download_template_bao_duong.php" class="bg-purple-600 hover:bg-purple-700 text-white px-4 py-2 rounded text-sm">
                <i class="fas fa-download mr-1"></i> Tải mẫu Excel
            </a>
            <?php endif; ?>
        </div>
    </div>

    <!-- Filter -->
    <form method="GET" class="bg-white rounded-lg shadow p-4 mb-6">
        <?php if (isset($_GET['thietbi_id']) && $_GET['thietbi_id'] > 0): ?>
            <input type="hidden" name="thietbi_id" value="<?php echo (int)$_GET['thietbi_id']; ?>">
            <div class="mb-4 p-3 bg-teal-50 border border-teal-300 rounded flex items-center justify-between">
                <div class="flex items-center">
                    <i class="fas fa-filter text-teal-600 mr-2"></i>
                    <span class="text-teal-800 font-semibold">Đang lọc theo thiết bị ID: <?php echo (int)$_GET['thietbi_id']; ?></span>
                </div>
                <a href="kehoachbaoduongdinhky.php?nam=<?php echo $nam; ?>" 
                   class="text-teal-600 hover:text-teal-800 font-semibold">
                    <i class="fas fa-times mr-1"></i>Xóa bộ lọc
                </a>
            </div>
        <?php endif; ?>
        <div class="grid grid-cols-1 md:grid-cols-10 gap-4">
            <div>
                <label class="block text-sm font-medium mb-1">Năm:</label>
                <select name="nam" class="w-full border rounded px-3 py-2" onchange="this.form.submit()">
                    <option value="2026" <?php echo $nam == 2026 ? 'selected' : ''; ?>>2026<?php echo in_array(2026, $years) ? ' (có dữ liệu)' : ''; ?></option>
                    <option value="2027" <?php echo $nam == 2027 ? 'selected' : ''; ?>>2027<?php echo in_array(2027, $years) ? ' (có dữ liệu)' : ''; ?></option>
                </select>
            </div>
            
            <div>
                <label class="block text-sm font-medium mb-1">Quý:</label>
                <select name="qui" class="w-full border rounded px-3 py-2" onchange="this.form.submit()">
                    <option value="0" <?php echo !isset($qui) || $qui == 0 ? 'selected' : ''; ?>>Tất cả</option>
                    <option value="1" <?php echo isset($qui) && $qui == 1 ? 'selected' : ''; ?>>Quý 1</option>
                    <option value="2" <?php echo isset($qui) && $qui == 2 ? 'selected' : ''; ?>>Quý 2</option>
                    <option value="3" <?php echo isset($qui) && $qui == 3 ? 'selected' : ''; ?>>Quý 3</option>
                    <option value="4" <?php echo isset($qui) && $qui == 4 ? 'selected' : ''; ?>>Quý 4</option>
                </select>
            </div>
            
            <?php if (hasRole(ROLE_ADMIN)): ?>
            <div>
                <label class="block text-sm font-medium mb-1">Nhóm máy:</label>
                <select name="nhomsc" class="w-full border rounded px-3 py-2" onchange="this.form.submit()">
                    <option value="" <?php echo !isset($nhomsc) || $nhomsc == '' ? 'selected' : ''; ?>>Tất cả</option>
                    <option value="RDNGA" <?php echo isset($nhomsc) && $nhomsc == 'RDNGA' ? 'selected' : ''; ?>>RDNGA</option>
                    <option value="CNC" <?php echo isset($nhomsc) && $nhomsc == 'CNC' ? 'selected' : ''; ?>>CNC</option>
                    <option value="KTKT" <?php echo isset($nhomsc) && $nhomsc == 'KTKT' ? 'selected' : ''; ?>>KTKT</option>
                    <option value="TV" <?php echo isset($nhomsc) && $nhomsc == 'TV' ? 'selected' : ''; ?>>TV</option>
                </select>
            </div>
            <?php endif; ?>
            
            <div>
                <label class="block text-sm font-medium mb-1">ĐV chính:</label>
                <?php $donviChinhFilter = $_GET['donvi_chinh'] ?? ''; ?>
                <select name="donvi_chinh" class="w-full border rounded px-3 py-2" onchange="this.form.submit()">
                    <option value="" <?php echo $donviChinhFilter === '' ? 'selected' : ''; ?>>Tất cả</option>
                    <?php foreach (($donviChinhOptions ?? []) as $dvOpt): ?>
                        <option value="<?php echo htmlspecialchars($dvOpt); ?>" <?php echo $donviChinhFilter === $dvOpt ? 'selected' : ''; ?>><?php echo htmlspecialchars($dvOpt); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div>
                <label class="block text-sm font-medium mb-1">ĐV phụ:</label>
                <?php $donviPhuFilter = $_GET['donvi_phu'] ?? ''; ?>
                <select name="donvi_phu" class="w-full border rounded px-3 py-2" onchange="this.form.submit()">
                    <option value="" <?php echo $donviPhuFilter === '' ? 'selected' : ''; ?>>Tất cả</option>
                    <option value="__none__" <?php echo $donviPhuFilter === '__none__' ? 'selected' : ''; ?>>Chưa chọn</option>
                    <?php foreach (($donviPhuOptions ?? []) as $dvOpt): ?>
                        <option value="<?php echo htmlspecialchars($dvOpt); ?>" <?php echo $donviPhuFilter === $dvOpt ? 'selected' : ''; ?>><?php echo htmlspecialchars($dvOpt); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div>
                <label class="block text-sm font-medium mb-1">Trạng thái:</label>
                <select name="trangthai" class="w-full border rounded px-3 py-2" onchange="this.form.submit()">
                    <option value="" <?php echo !isset($trangthai) || $trangthai == '' ? 'selected' : ''; ?>>Tất cả</option>
                    <option value="hoantat" <?php echo isset($trangthai) && $trangthai == 'hoantat' ? 'selected' : ''; ?>>Đã hoàn thành</option>
                    <option value="chuahoantat" <?php echo isset($trangthai) && $trangthai == 'chuahoantat' ? 'selected' : ''; ?>>Chưa TH</option>
                </select>
            </div>
            
            <?php if (hasRole(ROLE_ADMIN)): ?>
            <div>
                <label class="block text-sm font-medium mb-1">Thiết bị ID:</label>
                <select name="thietbi_id_filter" class="w-full border rounded px-3 py-2" onchange="this.form.submit()">
                    <option value="" <?php echo !isset($thietbi_id_filter) || $thietbi_id_filter == '' ? 'selected' : ''; ?>>Tất cả</option>
                    <option value="null" <?php echo isset($thietbi_id_filter) && $thietbi_id_filter == 'null' ? 'selected' : ''; ?>>Chưa có ID</option>
                    <option value="notnull" <?php echo isset($thietbi_id_filter) && $thietbi_id_filter == 'notnull' ? 'selected' : ''; ?>>Đã có ID</option>
                </select>
            </div>
            <?php endif; ?>
            
            <div>
                <label class="block text-sm font-medium mb-1">Sắp xếp theo:</label>
                <select name="sapxep" class="w-full border rounded px-3 py-2" onchange="this.form.submit()">
                    <option value="" <?php echo !isset($sapxep) || $sapxep == '' ? 'selected' : ''; ?>>Mặc định</option>
                    <option value="qui_tangdan" <?php echo isset($sapxep) && $sapxep == 'qui_tangdan' ? 'selected' : ''; ?>>Quý tăng dần</option>
                </select>
            </div>
            
        </div>

        <div class="mt-4 flex flex-col gap-4 md:flex-row md:items-end">
            <div class="flex-1 min-w-0">
                <label class="block text-sm font-medium mb-1">Tìm kiếm:</label>
                <input type="text" name="search" value="<?php echo htmlspecialchars($search); ?>" 
                       placeholder="Tên thiết bị hoặc số S/N..." class="w-full border rounded px-3 py-2">
            </div>
            
            <div class="flex items-end shrink-0">
                <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded mr-2">
                    <i class="fas fa-search mr-1"></i> Tìm
                </button>
                <a href="kehoachbaoduongdinhky.php?nam=<?php echo $nam; ?>" class="bg-gray-500 hover:bg-gray-600 text-white px-4 py-2 rounded">
                    <i class="fas fa-redo mr-1"></i> Reset
                </a>
            </div>
        </div>
    </form>

    <!-- Statistics -->
    <div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-6">
        <div class="bg-blue-50 border border-blue-200 rounded-lg p-4">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm text-blue-600 font-medium">Tổng thiết bị</p>
                    <p class="text-2xl font-bold text-blue-800"><?php echo number_format($total); ?></p>
                </div>
                <i class="fas fa-tools text-3xl text-blue-300"></i>
            </div>
        </div>
        
        <?php
        $qui1Count = $quiStats['qui_1'];
        $qui2Count = $quiStats['qui_2'];
        $qui3Count = $quiStats['qui_3'];
        $qui4Count = $quiStats['qui_4'];
        ?>
        
        <div class="bg-green-50 border border-green-200 rounded-lg p-4">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm text-green-600 font-medium">Quí 1</p>
                    <p class="text-2xl font-bold text-green-800"><?php echo $qui1Count; ?></p>
                </div>
                <i class="fas fa-calendar-check text-3xl text-green-300"></i>
            </div>
        </div>
        
        <div class="bg-yellow-50 border border-yellow-200 rounded-lg p-4">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm text-yellow-600 font-medium">Quí 2</p>
                    <p class="text-2xl font-bold text-yellow-800"><?php echo $qui2Count; ?></p>
                </div>
                <i class="fas fa-calendar-check text-3xl text-yellow-300"></i>
            </div>
        </div>
        
        <div class="bg-orange-50 border border-orange-200 rounded-lg p-4">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm text-orange-600 font-medium">Quí 3 & 4</p>
                    <p class="text-2xl font-bold text-orange-800"><?php echo ($qui3Count + $qui4Count); ?></p>
                </div>
                <i class="fas fa-calendar-check text-3xl text-orange-300"></i>
            </div>
        </div>
    </div>

    <!-- Table -->
    <div class="bg-white rounded-lg shadow overflow-hidden">
        <style>
            #kehoach-table td, #kehoach-table th {
                overflow: hidden;
                text-overflow: ellipsis;
                white-space: nowrap;
            }
            #kehoach-table thead th {
                text-align: center;
            }
            #kehoach-table td.qui-cell {
                overflow: visible;
                text-overflow: clip;
                white-space: normal;
            }
            #kehoach-table th.qui-column,
            #kehoach-table td.qui-cell {
                box-sizing: border-box;
                width: 78px !important;
                min-width: 78px;
                max-width: 78px;
                height: 26px;
                padding: 0 !important;
            }
            #kehoach-table th.qui-column {
                white-space: normal;
                text-align: center;
            }
            #kehoach-table .unit-main-column,
            #kehoach-table .unit-aux-column {
                box-sizing: border-box;
                width: 76px !important;
                min-width: 76px;
                max-width: 76px;
                white-space: nowrap;
                overflow: visible;
            }
            #kehoach-table .execution-date-column {
                box-sizing: border-box;
                width: 112px !important;
                min-width: 112px;
                max-width: 112px;
            }
            #kehoach-table .execution-action-column {
                width: 100px;
                min-width: 100px;
                white-space: nowrap;
            }
            #kehoach-table .donvi-chinh-view,
            #kehoach-table .donvi-phu-view {
                display: inline-flex;
                width: max-content;
                justify-content: flex-start;
            }
            .qui-cell-inner {
                box-sizing: border-box;
                display: inline-flex;
                width: 78px;
                height: 26px;
                align-items: center;
                justify-content: center;
                vertical-align: middle;
                overflow: hidden;
                border-radius: 4px;
            }
            .qui-cell-inner > span:not(.text-gray-300) {
                display: flex;
                width: 100%;
                height: 100%;
                align-items: center;
                justify-content: center;
                background-color: #e5e7eb;
                text-align: center;
                line-height: 1;
                overflow-wrap: anywhere;
            }
            #kehoach-table .device-name-column {
                box-sizing: border-box;
                width: 260px !important;
                min-width: 260px;
                max-width: 260px;
            }
            #kehoach-table td.device-name-column {
                white-space: normal;
                overflow-wrap: anywhere;
            }
            #kehoach-table td.execution-people {
                white-space: normal;
                overflow-wrap: anywhere;
            }
            #kehoach-table tbody .text-xs {
                font-size: 0.875rem;
                line-height: 1.25rem;
            }
            #kehoach-table thead .text-xs {
                font-size: 0.875rem;
                line-height: 1.25rem;
            }
        </style>
        <div class="overflow-x-auto">
            <table id="kehoach-table" class="w-full divide-y divide-gray-200" style="table-layout:fixed;width:max-content;">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-2 py-2 text-left text-xs font-medium text-gray-500 uppercase" style="width:3%;display:none">STT</th>
                        <th class="plan-id-column px-2 py-2 text-left text-xs font-medium text-gray-500 uppercase" style="width:3%;display:none">ID</th>
                        <th class="equipment-id-column px-2 py-2 text-left text-xs font-medium text-gray-500 uppercase" style="width:7%;display:none">ID TB</th>
                        <th class="device-name-column px-2 py-2 text-left text-xs font-medium text-gray-500 uppercase">Tên thiết bị</th>
                        <th class="px-2 py-2 text-left text-xs font-medium text-gray-500 uppercase" style="width:10%">Số S/N</th>
                        <th class="px-2 py-2 text-left text-xs font-medium text-gray-500 uppercase" style="display:none">Nhóm SC</th>
                        <th class="qui-column text-center text-xs font-medium text-gray-500 uppercase border-l border-r border-gray-300">Q1</th>
                        <th class="qui-column text-center text-xs font-medium text-gray-500 uppercase border-r border-gray-300">Q2</th>
                        <th class="qui-column text-center text-xs font-medium text-gray-500 uppercase border-r border-gray-300">Q3</th>
                        <th class="qui-column text-center text-xs font-medium text-gray-500 uppercase border-r border-gray-300">Q4</th>
                        <th class="unit-main-column px-2 py-2 text-left text-xs font-medium text-gray-500 uppercase border-l border-r border-gray-300">ĐV Chính</th>
                        <th class="unit-aux-column px-2 py-2 text-left text-xs font-medium text-gray-500 uppercase border-r border-gray-300">ĐV Phụ</th>
                        <th class="notes-column px-2 py-2 text-left text-xs font-medium text-gray-500 uppercase" style="display:none">Ghi chú</th>
                        <th class="px-2 py-2 text-left text-xs font-medium text-gray-500 uppercase" style="display:none">ID hồ sơ</th>
                        <th class="execution-date-column px-2 py-2 text-left text-xs font-medium text-gray-500 uppercase" style="width:112px">Ngày</th>
                        <th class="px-2 py-2 text-left text-xs font-medium text-gray-500 uppercase" style="width:14%">Người thực hiện</th>
                        <th class="execution-action-column px-2 py-2 text-center text-xs font-medium text-gray-500 uppercase">Nhập liệu</th>
                        <th class="px-2 py-2 text-center text-xs font-medium text-gray-500 uppercase bg-blue-50" style="display:none">Trạng thái</th>
                    </tr>
                </thead>
                <tbody class="bg-white divide-y divide-gray-200">
                    <?php if (!empty($items)): ?>
                        <?php foreach ($items as $index => $item): ?>
                        <tr class="hover:bg-gray-50">
                            <td class="px-2 py-1 text-xs" style="display:none"><?php echo $offset + $index + 1; ?></td>
                            <td class="plan-id-column px-2 py-1 text-xs" style="display:none">
                                <span class="inline-flex items-center px-2 py-1 rounded text-xs font-semibold bg-gray-100 text-gray-700">
                                    <?php echo htmlspecialchars($item['id']); ?>
                                </span>
                            </td>
                            <td class="equipment-id-column px-2 py-1 text-xs" style="display:none">
                                <?php if (!empty($item['thietbi_id'])): ?>
                                    <div class="flex items-center gap-1">
                                        <a href="/iso2/thietbi.php?action=view&id=<?php echo $item['thietbi_id']; ?>" 
                                           class="inline-flex items-center px-2 py-1 rounded text-xs font-semibold bg-blue-100 text-blue-800 hover:bg-blue-200 transition-colors duration-150"
                                           title="Xem chi tiết thiết bị">
                                            <?php echo htmlspecialchars($item['thietbi_id']); ?>
                                        </a>
                                        <?php if (hasPermission('kehoachbaoduong.edit')): ?>
                                            <button type="button" onclick="toggleEditThietbiId(this, <?php echo $item['id']; ?>, <?php echo $item['thietbi_id']; ?>)"
                                                    class="thietbi-id-edit-toggle text-gray-400 hover:text-blue-600" title="Sửa ID thiết bị" style="display:none">
                                                <i class="fas fa-pencil-alt text-xs"></i>
                                            </button>
                                        <?php endif; ?>
                                    </div>
                                    <?php if (hasPermission('kehoachbaoduong.edit')): ?>
                                        <div class="edit-thietbi-id-form mt-1" id="edit-form-<?php echo $item['id']; ?>" style="display:none; gap:4px; align-items:center;">
                                            <input type="number" 
                                                   class="thietbi-id-input w-20 border border-blue-400 rounded px-2 py-1 text-xs focus:border-blue-500 focus:ring-1 focus:ring-blue-500"
                                                   data-kehoach-id="<?php echo $item['id']; ?>"
                                                   value="<?php echo $item['thietbi_id']; ?>"
                                                   placeholder="Nhập ID">
                                            <button type="button" onclick="saveThietbiId(this.previousElementSibling)"
                                                    class="text-white bg-blue-500 hover:bg-blue-600 rounded px-2 py-1 text-xs" title="Lưu">
                                                <i class="fas fa-check"></i>
                                            </button>
                                            <button type="button" onclick="cancelEditThietbiId(<?php echo $item['id']; ?>)"
                                                    class="text-gray-400 hover:text-red-500 text-xs" title="Hủy">
                                                <i class="fas fa-times"></i>
                                            </button>
                                        </div>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <?php if (hasPermission('kehoachbaoduong.edit')): ?>
                                        <input type="number" 
                                               class="thietbi-id-input thietbi-id-empty-input w-20 border border-gray-300 rounded px-2 py-1 text-xs focus:border-blue-500 focus:ring-1 focus:ring-blue-500" 
                                               data-kehoach-id="<?php echo $item['id']; ?>"
                                               placeholder="Nhập ID"
                                               title="Nhập ID thiết bị"
                                               style="display:none">
                                    <?php else: ?>
                                        <span class="text-gray-400">-</span>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </td>
                            <td class="device-name-column px-2 py-1 text-xs" title="<?php echo htmlspecialchars($item['ten_thietbi']); ?>">
                                <?php if (!empty($item['thietbi_id'])): ?>
                                <a href="/iso2/thietbi.php?action=view&id=<?php echo (int)$item['thietbi_id']; ?>"
                                   class="font-medium text-blue-700 hover:text-blue-800 hover:underline"
                                   title="Xem chi tiết thiết bị">
                                    <?php echo htmlspecialchars($item['ten_thietbi']); ?>
                                </a>
                                <?php else: ?>
                                <span class="font-medium text-gray-900"><?php echo htmlspecialchars($item['ten_thietbi']); ?></span>
                                <?php endif; ?>
                                <?php if (!empty($item['nhomsc'])): ?>
                                    <div class="mt-1 text-xs text-gray-500">
                                        Nhóm SC: <?php echo htmlspecialchars($item['nhomsc'], ENT_QUOTES, 'UTF-8'); ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td class="px-4 py-3">
                                <span class="font-mono text-blue-700 text-sm">
                                    <?php echo htmlspecialchars($item['so_serial']); ?>
                                </span>
                            </td>
                            <td class="px-2 py-1 text-xs text-gray-600" style="display:none">
                                <?php echo htmlspecialchars($item['nhomsc'] ?? ''); ?>
                            </td>
                            <td class="qui-cell text-center border-l border-r border-gray-300 <?php echo strtoupper(trim($item['qui_1'] ?? '')) === 'TO' ? 'bg-green-100' : ''; ?>">
                                <div class="qui-cell-inner <?php echo !empty($item['qui_1_hoantat']) ? '' : (strtoupper(trim($item['qui_1'] ?? '')) === 'TO' ? 'bg-green-100' : ''); ?>">
                                    <?php if (!empty($item['qui_1_hoantat'])): ?>
                                        <i class="fas fa-check text-blue-600 text-lg"></i>
                                    <?php elseif (!empty($item['qui_1']) && strtoupper(trim($item['qui_1'])) !== 'TO'): ?>
                                        <span class="text-xs font-semibold text-gray-800" title="<?php echo htmlspecialchars($item['qui_1'], ENT_QUOTES, 'UTF-8'); ?>">
                                            <?php echo htmlspecialchars($item['qui_1']); ?>
                                        </span>
                                    <?php elseif (empty($item['qui_1'])): ?>
                                        <span class="text-gray-300">-</span>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td class="qui-cell text-center border-r border-gray-300 <?php echo strtoupper(trim($item['qui_2'] ?? '')) === 'TO' ? 'bg-green-100' : ''; ?>">
                                <div class="qui-cell-inner <?php echo !empty($item['qui_2_hoantat']) ? '' : (strtoupper(trim($item['qui_2'] ?? '')) === 'TO' ? 'bg-green-100' : ''); ?>">
                                    <?php if (!empty($item['qui_2_hoantat'])): ?>
                                        <i class="fas fa-check text-blue-600 text-lg"></i>
                                    <?php elseif (!empty($item['qui_2']) && strtoupper(trim($item['qui_2'])) !== 'TO'): ?>
                                        <span class="text-xs font-semibold text-gray-800" title="<?php echo htmlspecialchars($item['qui_2'], ENT_QUOTES, 'UTF-8'); ?>">
                                            <?php echo htmlspecialchars($item['qui_2']); ?>
                                        </span>
                                    <?php elseif (empty($item['qui_2'])): ?>
                                        <span class="text-gray-300">-</span>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td class="qui-cell text-center border-r border-gray-300 <?php echo strtoupper(trim($item['qui_3'] ?? '')) === 'TO' ? 'bg-green-100' : ''; ?>">
                                <div class="qui-cell-inner <?php echo !empty($item['qui_3_hoantat']) ? '' : (strtoupper(trim($item['qui_3'] ?? '')) === 'TO' ? 'bg-green-100' : ''); ?>">
                                    <?php if (!empty($item['qui_3_hoantat'])): ?>
                                        <i class="fas fa-check text-blue-600 text-lg"></i>
                                    <?php elseif (!empty($item['qui_3']) && strtoupper(trim($item['qui_3'])) !== 'TO'): ?>
                                        <span class="text-xs font-semibold text-gray-800" title="<?php echo htmlspecialchars($item['qui_3'], ENT_QUOTES, 'UTF-8'); ?>">
                                            <?php echo htmlspecialchars($item['qui_3']); ?>
                                        </span>
                                    <?php elseif (empty($item['qui_3'])): ?>
                                        <span class="text-gray-300">-</span>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td class="qui-cell text-center border-r border-gray-300 <?php echo strtoupper(trim($item['qui_4'] ?? '')) === 'TO' ? 'bg-green-100' : ''; ?>">
                                <div class="qui-cell-inner <?php echo !empty($item['qui_4_hoantat']) ? '' : (strtoupper(trim($item['qui_4'] ?? '')) === 'TO' ? 'bg-green-100' : ''); ?>">
                                    <?php if (!empty($item['qui_4_hoantat'])): ?>
                                        <i class="fas fa-check text-blue-600 text-lg"></i>
                                    <?php elseif (!empty($item['qui_4']) && strtoupper(trim($item['qui_4'])) !== 'TO'): ?>
                                        <span class="text-xs font-semibold text-gray-800" title="<?php echo htmlspecialchars($item['qui_4'], ENT_QUOTES, 'UTF-8'); ?>">
                                            <?php echo htmlspecialchars($item['qui_4']); ?>
                                        </span>
                                    <?php elseif (empty($item['qui_4'])): ?>
                                        <span class="text-gray-300">-</span>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td class="unit-main-column px-2 py-1 text-xs text-gray-600 border-l border-r border-gray-300">
                                <?php if (hasPermission('kehoachbaoduong.edit')): ?>
                                    <div class="donvi-chinh-container" data-kehoach-id="<?php echo $item['id']; ?>">
                                        <!-- Chế độ xem (mặc định) -->
                                        <div class="donvi-chinh-view flex items-center justify-between">
                                            <span class="donvi-chinh-text">
                                                <?php 
                                                $donviChinh = $item['donvi_lam_chinh'] ?? '';
                                                if (!empty($donviChinh)) {
                                                    $colorClass = '';
                                                    if ($donviChinh === 'KTKT') {
                                                        $colorClass = 'bg-blue-100 text-blue-800 px-2 py-1 rounded';
                                                    } elseif ($donviChinh === 'ĐVLTH') {
                                                        $colorClass = 'bg-green-100 text-green-800 px-2 py-1 rounded';
                                                    } elseif ($donviChinh === 'CNM') {
                                                        $colorClass = 'bg-orange-100 text-orange-800 px-2 py-1 rounded';
                                                    } elseif ($donviChinh === 'RDNGA') {
                                                        $colorClass = 'bg-purple-100 text-purple-800 px-2 py-1 rounded';
                                                    } elseif ($donviChinh === 'TV') {
                                                        $colorClass = 'bg-yellow-100 text-yellow-800 px-2 py-1 rounded';
                                                    }
                                                    echo '<span class="' . $colorClass . '">' . htmlspecialchars($donviChinh) . '</span>';
                                                } else {
                                                    echo '<span class="text-gray-400">--</span>';
                                                }
                                                ?>
                                            </span>
                                            <button type="button" class="donvi-chinh-edit-btn ml-2 text-blue-600 hover:text-blue-800" title="Sửa" style="display:none">
                                                <i class="fas fa-edit text-sm"></i>
                                            </button>
                                        </div>
                                        <!-- Chế độ sửa (ẩn) -->
                                        <div class="donvi-chinh-edit hidden">
                                            <select class="donvi-chinh-select w-full border border-gray-300 rounded px-2 py-1 text-sm focus:border-blue-500 focus:ring-1 focus:ring-blue-500">
                                                <option value="" <?php echo empty($item['donvi_lam_chinh']) ? 'selected' : ''; ?>>--</option>
                                                <option value="KTKT" class="bg-blue-50" <?php echo ($item['donvi_lam_chinh'] ?? '') === 'KTKT' ? 'selected' : ''; ?>>⬢ KTKT</option>
                                                <option value="ĐVLTH" class="bg-green-50" <?php echo ($item['donvi_lam_chinh'] ?? '') === 'ĐVLTH' ? 'selected' : ''; ?>>⬢ ĐVLTH</option>
                                                <option value="CNM" class="bg-orange-50" <?php echo ($item['donvi_lam_chinh'] ?? '') === 'CNM' ? 'selected' : ''; ?>>⬢ CNM</option>
                                                <option value="RDNGA" class="bg-purple-50" <?php echo ($item['donvi_lam_chinh'] ?? '') === 'RDNGA' ? 'selected' : ''; ?>>⬢ RDNGA</option>
                                                <option value="TV" class="bg-yellow-50" <?php echo ($item['donvi_lam_chinh'] ?? '') === 'TV' ? 'selected' : ''; ?>>⬢ TV</option>
                                            </select>
                                        </div>
                                    </div>
                                <?php else: ?>
                                    <?php 
                                    $donviChinh = $item['donvi_lam_chinh'] ?? '';
                                    if (!empty($donviChinh)) {
                                        $colorClass = '';
                                        if ($donviChinh === 'KTKT') {
                                            $colorClass = 'bg-blue-100 text-blue-800 px-2 py-1 rounded';
                                        } elseif ($donviChinh === 'ĐVLTH') {
                                            $colorClass = 'bg-green-100 text-green-800 px-2 py-1 rounded';
                                        } elseif ($donviChinh === 'CNM') {
                                            $colorClass = 'bg-orange-100 text-orange-800 px-2 py-1 rounded';
                                        } elseif ($donviChinh === 'RDNGA') {
                                            $colorClass = 'bg-purple-100 text-purple-800 px-2 py-1 rounded';
                                        } elseif ($donviChinh === 'TV') {
                                            $colorClass = 'bg-yellow-100 text-yellow-800 px-2 py-1 rounded';
                                        }
                                        echo '<span class="' . $colorClass . '">' . htmlspecialchars($donviChinh) . '</span>';
                                    }
                                    ?>
                                <?php endif; ?>
                            </td>
                            <td class="unit-aux-column px-2 py-1 text-xs text-gray-600 border-r border-gray-300">
                                <?php if (hasPermission('kehoachbaoduong.edit')): ?>
                                    <div class="donvi-phu-container" data-kehoach-id="<?php echo $item['id']; ?>">
                                        <!-- Chế độ xem (mặc định) -->
                                        <div class="donvi-phu-view flex items-center justify-between">
                                            <span class="donvi-phu-text">
                                                <?php 
                                                $donviPhu = $item['donvi_lam_phu'] ?? '';
                                                if (!empty($donviPhu)) {
                                                    $colorClass = '';
                                                    if ($donviPhu === 'KTKT') {
                                                        $colorClass = 'bg-blue-100 text-blue-800 px-2 py-1 rounded';
                                                    } elseif ($donviPhu === 'ĐVLTH') {
                                                        $colorClass = 'bg-green-100 text-green-800 px-2 py-1 rounded';
                                                    } elseif ($donviPhu === 'CNM') {
                                                        $colorClass = 'bg-orange-100 text-orange-800 px-2 py-1 rounded';
                                                    } elseif ($donviPhu === 'RDNGA') {
                                                        $colorClass = 'bg-purple-100 text-purple-800 px-2 py-1 rounded';
                                                    } elseif ($donviPhu === 'TV') {
                                                        $colorClass = 'bg-yellow-100 text-yellow-800 px-2 py-1 rounded';
                                                    }
                                                    echo '<span class="' . $colorClass . '">' . htmlspecialchars($donviPhu) . '</span>';
                                                } else {
                                                    echo '<span class="text-gray-400">--</span>';
                                                }
                                                ?>
                                            </span>
                                            <button type="button" class="donvi-phu-edit-btn ml-2 text-blue-600 hover:text-blue-800" title="Sửa" style="display:none">
                                                <i class="fas fa-edit text-sm"></i>
                                            </button>
                                        </div>
                                        <!-- Chế độ sửa (ẩn) -->
                                        <div class="donvi-phu-edit hidden">
                                            <select class="donvi-phu-select w-full border border-gray-300 rounded px-2 py-1 text-sm focus:border-blue-500 focus:ring-1 focus:ring-blue-500">
                                                <option value="" <?php echo empty($item['donvi_lam_phu']) ? 'selected' : ''; ?>>--</option>
                                                <option value="KTKT" class="bg-blue-50" <?php echo ($item['donvi_lam_phu'] ?? '') === 'KTKT' ? 'selected' : ''; ?>>⬢ KTKT</option>
                                                <option value="ĐVLTH" class="bg-green-50" <?php echo ($item['donvi_lam_phu'] ?? '') === 'ĐVLTH' ? 'selected' : ''; ?>>⬢ ĐVLTH</option>
                                                <option value="CNM" class="bg-orange-50" <?php echo ($item['donvi_lam_phu'] ?? '') === 'CNM' ? 'selected' : ''; ?>>⬢ CNM</option>
                                                <option value="RDNGA" class="bg-purple-50" <?php echo ($item['donvi_lam_phu'] ?? '') === 'RDNGA' ? 'selected' : ''; ?>>⬢ RDNGA</option>
                                                <option value="TV" class="bg-yellow-50" <?php echo ($item['donvi_lam_phu'] ?? '') === 'TV' ? 'selected' : ''; ?>>⬢ TV</option>
                                            </select>
                                        </div>
                                    </div>
                                <?php else: ?>
                                    <?php 
                                    $donviPhu = $item['donvi_lam_phu'] ?? '';
                                    if (!empty($donviPhu)) {
                                        $colorClass = '';
                                        if ($donviPhu === 'KTKT') {
                                            $colorClass = 'bg-blue-100 text-blue-800 px-2 py-1 rounded';
                                        } elseif ($donviPhu === 'ĐVLTH') {
                                            $colorClass = 'bg-green-100 text-green-800 px-2 py-1 rounded';
                                        } elseif ($donviPhu === 'CNM') {
                                            $colorClass = 'bg-orange-100 text-orange-800 px-2 py-1 rounded';
                                        } elseif ($donviPhu === 'RDNGA') {
                                            $colorClass = 'bg-purple-100 text-purple-800 px-2 py-1 rounded';
                                        } elseif ($donviPhu === 'TV') {
                                            $colorClass = 'bg-yellow-100 text-yellow-800 px-2 py-1 rounded';
                                        }
                                        echo '<span class="' . $colorClass . '">' . htmlspecialchars($donviPhu) . '</span>';
                                    }
                                    ?>
                                <?php endif; ?>
                            </td>
                            <td class="notes-column px-2 py-1 text-xs text-gray-600" style="display:none" title="<?php echo htmlspecialchars($item['ghi_chu']); ?>">
                                <?php echo htmlspecialchars($item['ghi_chu']); ?>
                            </td>
                            <td class="px-2 py-1 text-xs" style="display:none">
                                <?php if ($item['hososcbd_id'] !== null): ?>
                                    <?php echo htmlspecialchars((string)$item['hososcbd_id'], ENT_QUOTES, 'UTF-8'); ?>
                                <?php elseif ($item['hososcbd_doi_id'] !== null): ?>
                                    <?php echo htmlspecialchars((string)$item['hososcbd_doi_id'], ENT_QUOTES, 'UTF-8'); ?>
                                <?php elseif ($item['hososcbd_doi_id'] === null
                                    && in_array(strtoupper(trim((string)$item['donvi_lam_chinh'])), ['CNM', 'RDNGA'], true)
                                    && hasPermission('kehoachbaoduong.edit')): ?>
                                    <form class="hoso-id-form" data-id="<?php echo (int)$item['id']; ?>" style="display:none">
                                        <input name="hososcbd_id" type="number" min="1" step="1" required
                                               aria-label="hososcbd_id cho kế hoạch <?php echo (int)$item['id']; ?>"
                                               class="border rounded px-1 py-1 w-full">
                                        <button type="submit" class="text-blue-600 hover:underline">Lưu</button>
                                    </form>
                                <?php else: ?>
                                    —
                                <?php endif; ?>
                            </td>
                            <td class="execution-date-column px-2 py-1 text-xs text-gray-600">
                                <?php
                                $dateStart = $item['ngay_thuc_hien'] ?? null;
                                $dateEnd = $item['ngay_ket_thuc'] ?? null;
                                if ($dateStart && substr($dateStart, 0, 10) !== '0000-00-00') {
                                    echo '<div class="text-orange-500 font-semibold"><i class="fas fa-play text-xs"></i> '
                                        . htmlspecialchars(date('d/m/Y', strtotime($dateStart)), ENT_QUOTES, 'UTF-8')
                                        . '</div>';
                                }
                                if ($dateEnd && substr($dateEnd, 0, 10) !== '0000-00-00') {
                                    echo '<div class="text-green-600 font-semibold mt-1"><i class="fas fa-arrow-right text-xs"></i> '
                                        . htmlspecialchars(date('d/m/Y', strtotime($dateEnd)), ENT_QUOTES, 'UTF-8')
                                        . '</div>';
                                }
                                if ((!$dateStart || substr($dateStart, 0, 10) === '0000-00-00')
                                    && (!$dateEnd || substr($dateEnd, 0, 10) === '0000-00-00')) {
                                    echo '—';
                                }
                                if (!empty($item['pending_review'])):
                                    $pendingStart = $item['pending_review_ngayth'] ?? null;
                                    $pendingEnd = $item['pending_review_ngaykt'] ?? null;
                                    $pendingStart = $pendingStart && substr($pendingStart, 0, 10) !== '0000-00-00'
                                        ? date('d/m/Y', strtotime($pendingStart))
                                        : '—';
                                    $pendingEnd = $pendingEnd && substr($pendingEnd, 0, 10) !== '0000-00-00'
                                        ? date('d/m/Y', strtotime($pendingEnd))
                                        : '—';
                                ?>
                                    <div class="mt-1 rounded bg-amber-50 px-1 py-1 text-amber-800"
                                         title="Thông tin đang chờ admin duyệt">
                                        <i class="fas fa-clock mr-1" aria-hidden="true"></i><strong>Chờ duyệt</strong>
                                        <div>Từ: <?php echo htmlspecialchars($pendingStart, ENT_QUOTES, 'UTF-8'); ?></div>
                                        <div>Đến: <?php echo htmlspecialchars($pendingEnd, ENT_QUOTES, 'UTF-8'); ?></div>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td class="execution-people px-2 py-1 text-xs text-gray-600">
                                <?php if (!empty($item['cac_nguoi_thuc_hien'])): ?>
                                    <?php foreach ($item['cac_nguoi_thuc_hien'] as $personName): ?>
                                        <div class="whitespace-pre-line"><?php echo htmlspecialchars($personName, ENT_QUOTES, 'UTF-8'); ?></div>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    —
                                <?php endif; ?>
                                <?php if (!empty($item['pending_review'])): ?>
                                    <div class="mt-1 rounded bg-amber-50 px-1 py-1 text-amber-800"
                                         title="Người thực hiện đang chờ admin duyệt">
                                        <i class="fas fa-clock mr-1" aria-hidden="true"></i><strong>Chờ duyệt</strong>
                                        <div class="whitespace-pre-line"><?php echo htmlspecialchars((string)($item['pending_review_person'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></div>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td class="execution-action-column px-2 py-1 text-center text-xs">
                                <?php
                                $canEditDoiExecution = ($item['hososcbd_id'] ?? null) === null
                                    && (($item['nguon_hoso'] ?? null) === null
                                        || ($item['nguon_hoso'] ?? null) === 'hososcbd_doi_iso')
                                    && hasPermission('kehoachbaoduong.edit');
                                if ($canEditDoiExecution):
                                    $dateStart = $item['ngay_thuc_hien'] ?? '';
                                    $dateEnd = $item['ngay_ket_thuc'] ?? '';
                                    $dateStart = $dateStart && substr($dateStart, 0, 10) !== '0000-00-00' ? substr($dateStart, 0, 10) : '';
                                    $dateEnd = $dateEnd && substr($dateEnd, 0, 10) !== '0000-00-00' ? substr($dateEnd, 0, 10) : '';
                                ?>
                                    <button type="button"
                                            class="doi-execution-open mt-1 text-blue-600 hover:underline"
                                            data-id="<?php echo (int)$item['id']; ?>"
                                            data-date-start="<?php echo htmlspecialchars($dateStart, ENT_QUOTES, 'UTF-8'); ?>"
                                            data-date-end="<?php echo htmlspecialchars($dateEnd, ENT_QUOTES, 'UTF-8'); ?>"
                                            data-person="<?php echo htmlspecialchars((string)($item['nguoi_thuc_hien_nhap'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>"
                                            data-ttktafter="<?php echo htmlspecialchars((string)($item['ttktafter'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>"
                                            data-ghichufinal="<?php echo htmlspecialchars((string)($item['ghichufinal'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>"
                                            data-create="<?php echo ($item['hososcbd_doi_id'] ?? null) === null ? '1' : '0'; ?>">
                                        <i class="fas fa-pen mr-1"></i>Nhập liệu
                                    </button>
                                <?php endif; ?>
                            </td>
                            <td class="px-4 py-3 text-center bg-blue-50" style="display:none">
                                <?php if (hasPermission('kehoachbaoduong.edit')): ?>
                                    <?php
                                    // Xác định quý nào đã hoàn thành (chỉ 1 quý duy nhất)
                                    $selectedQui = '0';
                                    if (!empty($item['qui_1_hoantat']) && empty($item['qui_2_hoantat']) && empty($item['qui_3_hoantat']) && empty($item['qui_4_hoantat'])) {
                                        $selectedQui = '1';
                                    } elseif (empty($item['qui_1_hoantat']) && !empty($item['qui_2_hoantat']) && empty($item['qui_3_hoantat']) && empty($item['qui_4_hoantat'])) {
                                        $selectedQui = '2';
                                    } elseif (empty($item['qui_1_hoantat']) && empty($item['qui_2_hoantat']) && !empty($item['qui_3_hoantat']) && empty($item['qui_4_hoantat'])) {
                                        $selectedQui = '3';
                                    } elseif (empty($item['qui_1_hoantat']) && empty($item['qui_2_hoantat']) && empty($item['qui_3_hoantat']) && !empty($item['qui_4_hoantat'])) {
                                        $selectedQui = '4';
                                    }
                                    ?>
                                    <select class="hoantat-select border border-gray-300 rounded px-2 py-1 text-sm" 
                                            data-id="<?php echo $item['id']; ?>">
                                        <option value="0" <?php echo $selectedQui === '0' ? 'selected' : ''; ?>>Chưa TH</option>
                                        <option value="1" <?php echo $selectedQui === '1' ? 'selected' : ''; ?>>Quý 1</option>
                                        <option value="2" <?php echo $selectedQui === '2' ? 'selected' : ''; ?>>Quý 2</option>
                                        <option value="3" <?php echo $selectedQui === '3' ? 'selected' : ''; ?>>Quý 3</option>
                                        <option value="4" <?php echo $selectedQui === '4' ? 'selected' : ''; ?>>Quý 4</option>
                                    </select>
                                <?php else: ?>
                                    <?php
                                    // Hiển thị các quý đã hoàn thành
                                    $completed = [];
                                    if (!empty($item['qui_1_hoantat'])) $completed[] = 'Q1';
                                    if (!empty($item['qui_2_hoantat'])) $completed[] = 'Q2';
                                    if (!empty($item['qui_3_hoantat'])) $completed[] = 'Q3';
                                    if (!empty($item['qui_4_hoantat'])) $completed[] = 'Q4';
                                    ?>
                                    <?php if (!empty($completed)): ?>
                                        <span class="inline-flex items-center px-2 py-1 rounded-full text-xs font-semibold bg-green-600 text-white">
                                            <i class="fas fa-check mr-1"></i>
                                            <?php echo implode(', ', $completed); ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="text-gray-400 text-xs">Chưa TH</span>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="18" class="px-4 py-8 text-center text-gray-500">
                                <i class="fas fa-inbox text-4xl mb-2"></i>
                                <p>Chưa có kế hoạch bảo dưỡng cho năm <?php echo $nam; ?></p>
                                <?php if (hasPermission('kehoachbaoduong.create')): ?>
                                <p class="mt-2">
                                    <a href="kehoachbaoduongdinhky.php?action=import" class="text-blue-600 hover:underline">
                                        <i class="fas fa-plus mr-1"></i> Import dữ liệu từ Excel
                                    </a>
                                </p>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    <script>
    (() => {
        const table = document.getElementById('kehoach-table');
        const header = table?.querySelector('thead tr');
        if (!header) return;

        header.append(
            header.querySelector('.unit-main-column'),
            header.querySelector('.unit-aux-column')
        );
        table.querySelectorAll('tbody tr').forEach(row => {
            const mainUnit = row.querySelector('.unit-main-column');
            const auxUnit = row.querySelector('.unit-aux-column');
            if (mainUnit && auxUnit) row.append(mainUnit, auxUnit);
        });
    })();
    </script>

    <!-- Phân trang -->
    <?php if ($totalPages > 1 || $total > 0): ?>
    <div class="mt-4 flex flex-col sm:flex-row items-center justify-between gap-3">
        <!-- Thông tin trang -->
        <div class="text-sm text-gray-600">
            <?php
            $from = $total > 0 ? $offset + 1 : 0;
            $to   = min($offset + $perpage, $total);
            echo "Hiển thị $from–$to / $total bản ghi";
            ?>
        </div>

        <!-- Chọn số bản ghi mỗi trang -->
        <div class="flex items-center gap-2 text-sm">
            <label class="text-gray-600">Mỗi trang:</label>
            <?php
            $perpageUrl = http_build_query(array_merge($_GET, ['page' => 1, 'perpage' => '__PP__']));
            ?>
            <select onchange="window.location.href='?<?php echo addslashes($perpageUrl); ?>'.replace('__PP__', this.value)"
                    class="border rounded px-2 py-1 text-sm">
                <?php foreach ([25, 50, 100, 200] as $pp): ?>
                    <option value="<?php echo $pp; ?>" <?php echo $perpage == $pp ? 'selected' : ''; ?>><?php echo $pp; ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <!-- Nút trang -->
        <?php if ($totalPages > 1): ?>
        <nav class="flex items-center gap-1">
            <?php
            $baseParams = $_GET;
            unset($baseParams['page']);
            $baseQuery = http_build_query($baseParams);
            $makeUrl = function(int $p) use ($baseQuery): string {
                return '?' . $baseQuery . '&page=' . $p;
            };
            ?>
            <?php if ($page > 1): ?>
                <a href="<?php echo $makeUrl($page - 1); ?>" class="px-3 py-1 rounded border border-gray-300 bg-white text-gray-700 hover:bg-gray-100 text-sm">&laquo;</a>
            <?php else: ?>
                <span class="px-3 py-1 rounded border border-gray-200 bg-gray-50 text-gray-400 text-sm">&laquo;</span>
            <?php endif; ?>

            <?php
            $windowSize = 5;
            $half = (int)floor($windowSize / 2);
            $startPage = max(1, $page - $half);
            $endPage   = min($totalPages, $startPage + $windowSize - 1);
            if ($endPage - $startPage + 1 < $windowSize) {
                $startPage = max(1, $endPage - $windowSize + 1);
            }
            ?>

            <?php if ($startPage > 1): ?>
                <a href="<?php echo $makeUrl(1); ?>" class="px-3 py-1 rounded border border-gray-300 bg-white text-gray-700 hover:bg-gray-100 text-sm">1</a>
                <?php if ($startPage > 2): ?><span class="px-2 text-gray-400 text-sm">…</span><?php endif; ?>
            <?php endif; ?>

            <?php for ($p = $startPage; $p <= $endPage; $p++): ?>
                <?php if ($p === $page): ?>
                    <span class="px-3 py-1 rounded border border-blue-500 bg-blue-600 text-white text-sm font-semibold"><?php echo $p; ?></span>
                <?php else: ?>
                    <a href="<?php echo $makeUrl($p); ?>" class="px-3 py-1 rounded border border-gray-300 bg-white text-gray-700 hover:bg-gray-100 text-sm"><?php echo $p; ?></a>
                <?php endif; ?>
            <?php endfor; ?>

            <?php if ($endPage < $totalPages): ?>
                <?php if ($endPage < $totalPages - 1): ?><span class="px-2 text-gray-400 text-sm">…</span><?php endif; ?>
                <a href="<?php echo $makeUrl($totalPages); ?>" class="px-3 py-1 rounded border border-gray-300 bg-white text-gray-700 hover:bg-gray-100 text-sm"><?php echo $totalPages; ?></a>
            <?php endif; ?>

            <?php if ($page < $totalPages): ?>
                <a href="<?php echo $makeUrl($page + 1); ?>" class="px-3 py-1 rounded border border-gray-300 bg-white text-gray-700 hover:bg-gray-100 text-sm">&raquo;</a>
            <?php else: ?>
                <span class="px-3 py-1 rounded border border-gray-200 bg-gray-50 text-gray-400 text-sm">&raquo;</span>
            <?php endif; ?>
        </nav>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <!-- Delete button -->
    <?php if (!empty($items) && hasPermission('kehoachbaoduong.delete') && $nam != 2026): ?>
    <div class="mt-4 text-right">
        <button onclick="confirmDelete(<?php echo $nam; ?>)" class="bg-red-600 hover:bg-red-700 text-white px-4 py-2 rounded text-sm">
            <i class="fas fa-trash mr-1"></i> Xóa toàn bộ kế hoạch năm <?php echo $nam; ?>
        </button>
    </div>
    <?php endif; ?>
</div>

<script>
function confirmDelete(nam) {
    if (confirm('Bạn có chắc chắn muốn xóa toàn bộ kế hoạch bảo dưỡng năm ' + nam + '?\n\nHành động này không thể hoàn tác!')) {
        window.location.href = 'kehoachbaoduongdinhky.php?action=delete&nam=' + nam;
    }
}

function saveThietbiId(inputElement) {
    const kehoachId = inputElement.dataset.kehoachId;
    const thietbiId = inputElement.value.trim();

    if (!thietbiId) {
        return;
    }

    if (!/^\d+$/.test(thietbiId)) {
        alert('ID thiết bị phải là số nguyên');
        inputElement.value = '';
        return;
    }

    inputElement.disabled = true;
    const originalBg = inputElement.style.backgroundColor;
    inputElement.style.backgroundColor = '#fef3c7';

    fetch('kehoachbaoduongdinhky.php?action=updateThietbiId', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ kehoach_id: parseInt(kehoachId), thietbi_id: parseInt(thietbiId) })
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            location.reload();
        } else {
            alert('Lỗi: ' + data.message);
            inputElement.value = '';
        }
    })
    .catch(error => {
        console.error('Error:', error);
        alert('Có lỗi xảy ra khi cập nhật ID thiết bị');
        inputElement.value = '';
    })
    .finally(() => {
        inputElement.disabled = false;
        inputElement.style.backgroundColor = originalBg;
    });
}

function toggleEditThietbiId(btn, kehoachId, currentId) {
    const form = document.getElementById('edit-form-' + kehoachId);
    if (form.style.display === 'none' || form.style.display === '') {
        form.style.display = 'flex';
        form.style.gap = '4px';
        form.style.alignItems = 'center';
        form.querySelector('input').focus();
    } else {
        form.style.display = 'none';
    }
}

function cancelEditThietbiId(kehoachId) {
    const form = document.getElementById('edit-form-' + kehoachId);
    form.style.display = 'none';
}

// Xử lý dropdown hoàn thành (chọn 1 quý hoặc không có quý nào)
document.addEventListener('DOMContentLoaded', function() {
    // Lấy trạng thái khóa từ server khi trang load
    fetchLockState();

    const selects = document.querySelectorAll('.hoantat-select');
    
    selects.forEach(select => {
        select.addEventListener('change', function() {
            const id = this.dataset.id;
            const selectedQui = this.value; // '0', '1', '2', '3', hoặc '4'
            
            // Disable select và hiển thị loading
            this.disabled = true;
            const originalBg = this.style.backgroundColor;
            this.style.backgroundColor = '#e5e7eb';
            
            // Chuẩn bị dữ liệu: chỉ quý được chọn = 1, các quý khác = 0
            const quarters = {
                1: selectedQui === '1' ? 1 : 0,
                2: selectedQui === '2' ? 1 : 0,
                3: selectedQui === '3' ? 1 : 0,
                4: selectedQui === '4' ? 1 : 0
            };
            
            // Gửi AJAX request để cập nhật tất cả quý
            fetch('kehoachbaoduongdinhky.php?action=updateMultipleHoanTat', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({
                    id: parseInt(id),
                    quarters: quarters
                })
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    // Reload trang để cập nhật màu sắc của ô quý
                    location.reload();
                } else {
                    alert('Lỗi: ' + data.message);
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('Có lỗi xảy ra khi cập nhật trạng thái');
            })
            .finally(() => {
                this.disabled = false;
                this.style.backgroundColor = originalBg;
            });
        });
    });
    
    // Xử lý nhập ID thiết bị
    const thietbiInputs = document.querySelectorAll('.thietbi-id-input');
    
    thietbiInputs.forEach(input => {
        const isInEditForm = input.closest('.edit-thietbi-id-form') !== null;

        if (!isInEditForm) {
            // Input trống (chưa có thietbi_id): lưu khi blur hoặc Enter
            input.addEventListener('blur', function() {
                saveThietbiId(this);
            });
        }
        
        input.addEventListener('keypress', function(e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                saveThietbiId(this);
            }
        });
    });
    

    
    // Xử lý nút sửa Đơn vị làm chính
    document.querySelectorAll('.donvi-chinh-edit-btn').forEach(btn => {
        btn.addEventListener('click', function() {
            const container = this.closest('.donvi-chinh-container');
            const viewDiv = container.querySelector('.donvi-chinh-view');
            const editDiv = container.querySelector('.donvi-chinh-edit');
            
            // Ẩn view, hiện edit
            viewDiv.classList.add('hidden');
            editDiv.classList.remove('hidden');
            
            // Focus vào dropdown
            const select = editDiv.querySelector('.donvi-chinh-select');
            select.focus();
        });
    });
    
    // Xử lý nút sửa Đơn vị làm phụ
    document.querySelectorAll('.donvi-phu-edit-btn').forEach(btn => {
        btn.addEventListener('click', function() {
            const container = this.closest('.donvi-phu-container');
            const viewDiv = container.querySelector('.donvi-phu-view');
            const editDiv = container.querySelector('.donvi-phu-edit');
            
            // Ẩn view, hiện edit
            viewDiv.classList.add('hidden');
            editDiv.classList.remove('hidden');
            
            // Focus vào dropdown
            const select = editDiv.querySelector('.donvi-phu-select');
            select.focus();
        });
    });
    
    // Xử lý dropdown đơn vị làm chính
    document.querySelectorAll('.donvi-chinh-select').forEach(select => {
        select.addEventListener('change', function() {
            const container = this.closest('.donvi-chinh-container');
            saveDonViFields(container);
        });
        
        // Ấn Escape để hủy
        select.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                const container = this.closest('.donvi-chinh-container');
                cancelDonViEdit(container, 'chinh');
            }
        });
        
        // Click ra ngoài (blur) để quay lại view mode
        select.addEventListener('blur', function() {
            setTimeout(() => {
                const container = this.closest('.donvi-chinh-container');
                if (container) {
                    const editDiv = container.querySelector('.donvi-chinh-edit');
                    if (!editDiv.classList.contains('hidden')) {
                        cancelDonViEdit(container, 'chinh');
                    }
                }
            }, 200); // Delay nhỏ để change event có thể fire trước
        });
    });
    
    // Xử lý dropdown đơn vị làm phụ
    document.querySelectorAll('.donvi-phu-select').forEach(select => {
        select.addEventListener('change', function() {
            const container = this.closest('.donvi-phu-container');
            saveDonViFields(container);
        });
        
        // Ấn Escape để hủy
        select.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                const container = this.closest('.donvi-phu-container');
                cancelDonViEdit(container, 'phu');
            }
        });
        
        // Click ra ngoài (blur) để quay lại view mode
        select.addEventListener('blur', function() {
            setTimeout(() => {
                const container = this.closest('.donvi-phu-container');
                if (container) {
                    const editDiv = container.querySelector('.donvi-phu-edit');
                    if (!editDiv.classList.contains('hidden')) {
                        cancelDonViEdit(container, 'phu');
                    }
                }
            }, 200); // Delay nhỏ để change event có thể fire trước
        });
    });
    
    function cancelDonViEdit(container, type) {
        const viewDiv = container.querySelector(`.donvi-${type}-view`);
        const editDiv = container.querySelector(`.donvi-${type}-edit`);
        
        // Hiển view, ẩn edit
        viewDiv.classList.remove('hidden');
        editDiv.classList.add('hidden');
    }
    
    function saveDonViFields(triggerContainer) {
        const row = triggerContainer.closest('tr');
        const donviChinhContainer = row.querySelector('.donvi-chinh-container');
        const donviPhuContainer = row.querySelector('.donvi-phu-container');
        
        const kehoachId = triggerContainer.dataset.kehoachId;
        const donviLamChinh = donviChinhContainer ? donviChinhContainer.querySelector('.donvi-chinh-select').value : '';
        const donviLamPhu = donviPhuContainer ? donviPhuContainer.querySelector('.donvi-phu-select').value : '';
        
        // Disable selects và hiển thị loading
        const allSelects = row.querySelectorAll('.donvi-chinh-select, .donvi-phu-select');
        const allEditDivs = row.querySelectorAll('.donvi-chinh-edit, .donvi-phu-edit');
        
        allSelects.forEach(sel => {
            sel.disabled = true;
            sel.style.backgroundColor = '#fef3c7';
        });
        
        // Thêm text "Đang lưu..."
        allEditDivs.forEach(div => {
            const existingMsg = div.querySelector('.saving-message');
            if (!existingMsg) {
                const savingMsg = document.createElement('div');
                savingMsg.className = 'saving-message text-xs text-blue-600 mt-1';
                savingMsg.innerHTML = '<i class="fas fa-spinner fa-spin mr-1"></i>Đang lưu...';
                div.appendChild(savingMsg);
            }
        });
        
        // Gửi AJAX request
        fetch('kehoachbaoduongdinhky.php?action=updateDonViFields', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
            },
            body: JSON.stringify({
                kehoach_id: parseInt(kehoachId),
                donvi_lam_chinh: donviLamChinh,
                donvi_lam_phu: donviLamPhu
            })
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                // Cập nhật text hiển thị
                if (donviChinhContainer) {
                    const textSpan = donviChinhContainer.querySelector('.donvi-chinh-text');
                    let htmlContent = '';
                    if (donviLamChinh) {
                        let colorClass = '';
                        if (donviLamChinh === 'KTKT') {
                            colorClass = 'bg-blue-100 text-blue-800 px-2 py-1 rounded';
                        } else if (donviLamChinh === 'ĐVLTH') {
                            colorClass = 'bg-green-100 text-green-800 px-2 py-1 rounded';
                        } else if (donviLamChinh === 'CNM') {
                            colorClass = 'bg-orange-100 text-orange-800 px-2 py-1 rounded';
                        } else if (donviLamChinh === 'RDNGA') {
                            colorClass = 'bg-purple-100 text-purple-800 px-2 py-1 rounded';
                        } else if (donviLamChinh === 'TV') {
                            colorClass = 'bg-yellow-100 text-yellow-800 px-2 py-1 rounded';
                        }
                        htmlContent = '<span class="' + colorClass + '">' + donviLamChinh + '</span>';
                    } else {
                        htmlContent = '<span class="text-gray-400">--</span>';
                    }
                    textSpan.innerHTML = htmlContent;
                    
                    // Chuyển về chế độ xem
                    donviChinhContainer.querySelector('.donvi-chinh-view').classList.remove('hidden');
                    donviChinhContainer.querySelector('.donvi-chinh-edit').classList.add('hidden');
                }
                
                if (donviPhuContainer) {
                    const textSpan = donviPhuContainer.querySelector('.donvi-phu-text');
                    let htmlContent = '';
                    if (donviLamPhu) {
                        let colorClass = '';
                        if (donviLamPhu === 'KTKT') {
                            colorClass = 'bg-blue-100 text-blue-800 px-2 py-1 rounded';
                        } else if (donviLamPhu === 'ĐVLTH') {
                            colorClass = 'bg-green-100 text-green-800 px-2 py-1 rounded';
                        } else if (donviLamPhu === 'CNM') {
                            colorClass = 'bg-orange-100 text-orange-800 px-2 py-1 rounded';
                        } else if (donviLamPhu === 'RDNGA') {
                            colorClass = 'bg-purple-100 text-purple-800 px-2 py-1 rounded';
                        } else if (donviLamPhu === 'TV') {
                            colorClass = 'bg-yellow-100 text-yellow-800 px-2 py-1 rounded';
                        }
                        htmlContent = '<span class="' + colorClass + '">' + donviLamPhu + '</span>';
                    } else {
                        htmlContent = '<span class="text-gray-400">--</span>';
                    }
                    textSpan.innerHTML = htmlContent;
                    
                    // Chuyển về chế độ xem
                    donviPhuContainer.querySelector('.donvi-phu-view').classList.remove('hidden');
                    donviPhuContainer.querySelector('.donvi-phu-edit').classList.add('hidden');
                }
                
                // Hiệu ứng xanh
                allSelects.forEach(sel => sel.style.backgroundColor = '#d1fae5');
                setTimeout(() => {
                    allSelects.forEach(sel => sel.style.backgroundColor = '');
                }, 500);
            } else {
                alert('Lỗi: ' + data.message);
            }
        })
        .catch(error => {
            console.error('Error:', error);
            alert('Có lỗi xảy ra khi cập nhật đơn vị');
        })
        .finally(() => {
            // Xóa message "Đang lưu..."
            allEditDivs.forEach(div => {
                const savingMsg = div.querySelector('.saving-message');
                if (savingMsg) {
                    savingMsg.remove();
                }
            });
            
            allSelects.forEach(sel => sel.disabled = false);
        });
    }
});
</script>

<!-- Modal Khóa / Mở khóa chỉnh sửa -->
<div id="editLockModal" class="fixed inset-0 z-50 hidden" aria-modal="true" role="dialog">
    <div class="absolute inset-0 bg-black bg-opacity-50" onclick="closeEditLockModal()"></div>
    <div class="relative z-10 flex items-center justify-center min-h-screen p-4">
        <div class="bg-white rounded-lg shadow-xl w-full max-w-sm p-6">
            <div class="flex items-center justify-between mb-4">
                <h2 class="text-lg font-bold text-gray-900" id="lockModalTitle">
                    <i class="fas fa-lock mr-2 text-red-500"></i> Nhập mật khẩu để mở khóa
                </h2>
                <button type="button" onclick="closeEditLockModal()" class="text-gray-400 hover:text-gray-600">
                    <i class="fas fa-times text-xl"></i>
                </button>
            </div>
            <div class="mb-4">
                <label class="block text-sm font-medium text-gray-700 mb-2">Mật khẩu:</label>
                <input type="password" id="lockPasswordInput"
                       class="w-full border border-gray-300 rounded px-3 py-2 text-sm focus:border-blue-500 focus:ring-1 focus:ring-blue-500"
                       placeholder="Nhập mật khẩu..."
                       onkeydown="if(event.key==='Enter') confirmEditLockPassword()">
                <p id="lockPasswordError" class="text-red-500 text-xs mt-1 hidden">Mật khẩu không đúng!</p>
            </div>
            <div class="flex justify-end gap-2">
                <button type="button" onclick="closeEditLockModal()"
                        class="bg-gray-200 hover:bg-gray-300 text-gray-700 px-4 py-2 rounded text-sm">Hủy</button>
                <button type="button" onclick="confirmEditLockPassword()"
                        class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded text-sm">
                    <i class="fas fa-unlock mr-1"></i> Xác nhận
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Modal Thêm Thiết Bị từ thietbi_iso -->
<div id="addThietbiModal" class="fixed inset-0 z-50 hidden" aria-modal="true" role="dialog">
    <div class="absolute inset-0 bg-black bg-opacity-50" onclick="closeAddThietbiModal()"></div>
    <div class="relative z-10 flex items-center justify-center min-h-screen p-4">
        <div class="bg-white rounded-lg shadow-xl w-full max-w-4xl max-h-screen flex flex-col" style="max-height:90vh">
            <div class="flex items-center justify-between p-4 border-b">
                <h2 class="text-lg font-bold text-gray-900">
                    <i class="fas fa-plus-circle mr-2 text-emerald-600"></i>
                    Thêm thiết bị vào kế hoạch bảo dưỡng năm <span id="modalNam"><?php echo $nam; ?></span>
                </h2>
                <button type="button" onclick="closeAddThietbiModal()" class="text-gray-400 hover:text-gray-600">
                    <i class="fas fa-times text-xl"></i>
                </button>
            </div>

            <!-- Filter trong modal -->
            <div class="p-4 border-b bg-gray-50">
                <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                    <div class="md:col-span-2">
                        <input type="text" id="modalSearchInput" 
                               placeholder="Tìm theo tên, mã vật tư, số máy, model..."
                               class="w-full border rounded px-3 py-2 text-sm"
                               oninput="debounceSearchThietbi(this.value)">
                    </div>
                    <div>
                        <select id="modalNhomscSelect" class="w-full border rounded px-3 py-2 text-sm">
                            <option value="">-- Nhóm SC (để trống) --</option>
                            <option value="RDNGA">RDNGA</option>
                            <option value="CNC">CNC</option>
                            <option value="KTKT">KTKT</option>
                        </select>
                    </div>
                </div>
                <div class="mt-2 flex items-center gap-3">
                    <label class="flex items-center gap-2 text-sm text-gray-600 cursor-pointer">
                        <input type="checkbox" id="hideInPlan" onchange="filterModalList()" class="rounded">
                        Ẩn thiết bị đã có trong kế hoạch
                    </label>
                    <span id="modalSelectedCount" class="text-sm font-semibold text-emerald-700 hidden">
                        Đã chọn: <span id="selectedCountNum">0</span> thiết bị
                    </span>
                </div>
            </div>

            <!-- Table danh sách thiết bị -->
            <div class="flex-1 overflow-auto p-4">
                <div id="modalLoading" class="text-center py-8 text-gray-400">
                    <i class="fas fa-spinner fa-spin text-2xl mb-2"></i>
                    <p>Đang tải danh sách thiết bị...</p>
                </div>
                <table id="modalThietbiTable" class="min-w-full divide-y divide-gray-200 hidden">
                    <thead class="bg-gray-50 sticky top-0">
                        <tr>
                            <th class="px-3 py-2 text-left">
                                <input type="checkbox" id="selectAllCheckbox" onchange="toggleSelectAll(this)" class="rounded">
                            </th>
                            <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase">STT</th>
                            <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase">Mã VT</th>
                            <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase">Tên thiết bị</th>
                            <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase">Số máy / S/N</th>
                            <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase">Model</th>
                            <th class="px-3 py-2 text-center text-xs font-medium text-gray-500 uppercase">Trong KH</th>
                        </tr>
                    </thead>
                    <tbody id="modalThietbiBody" class="bg-white divide-y divide-gray-200">
                    </tbody>
                </table>
                <div id="modalEmpty" class="text-center py-8 text-gray-400 hidden">
                    <i class="fas fa-search text-2xl mb-2"></i>
                    <p>Không tìm thấy thiết bị nào</p>
                </div>
            </div>

            <!-- Footer -->
            <div class="p-4 border-t bg-gray-50 flex items-center justify-between">
                <div class="text-sm text-gray-500" id="modalTotalInfo"></div>
                <div class="flex gap-2">
                    <button type="button" onclick="closeAddThietbiModal()" class="bg-gray-200 hover:bg-gray-300 text-gray-700 px-4 py-2 rounded text-sm">
                        Hủy
                    </button>
                    <button type="button" onclick="addSelectedToKeHoach()" 
                            id="addSelectedBtn"
                            class="bg-emerald-600 hover:bg-emerald-700 text-white px-4 py-2 rounded text-sm disabled:opacity-50" disabled>
                        <i class="fas fa-plus mr-1"></i> Thêm thiết bị đã chọn
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<div id="doiExecutionModal" class="fixed inset-0 z-[80] hidden overflow-y-auto" aria-modal="true" role="dialog" aria-labelledby="doiExecutionModalTitle">
    <div class="fixed inset-0 bg-black bg-opacity-50" onclick="closeDoiExecutionModal()"></div>
    <div class="relative z-10 mx-auto my-6 w-full max-w-lg rounded-lg bg-white shadow-xl">
        <form id="doiExecutionForm" class="p-6">
            <div class="sticky top-0 z-20 -mx-6 -mt-6 mb-5 bg-white px-6 pt-6 pb-3">
                <div class="flex items-start justify-between gap-3">
                    <div>
                    <h2 id="doiExecutionModalTitle" class="text-lg font-bold text-gray-900">Thông tin bảo dưỡng hồ sơ đội</h2>
                    <p id="doiExecutionModalHint" class="mt-1 text-sm text-gray-600"></p>
                    </div>
                    <button type="button" onclick="closeDoiExecutionModal()" class="text-gray-400 hover:text-gray-600" aria-label="Đóng">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
                <div class="mt-3 flex justify-end gap-2">
                    <button type="button" onclick="closeDoiExecutionModal()" class="rounded bg-gray-200 px-4 py-2 text-sm text-gray-700 hover:bg-gray-300">Đóng</button>
                    <button type="submit" id="doiExecutionSubmit" class="rounded bg-blue-600 px-4 py-2 text-sm text-white hover:bg-blue-700 disabled:opacity-50">
                        <span id="doiExecutionSubmitLabel">Lưu</span>
                    </button>
                </div>
            </div>
            <input type="hidden" id="doiExecutionPlanId">
            <div class="space-y-4">
                <div>
                    <label for="doiExecutionStart" class="mb-1 block text-sm font-medium text-gray-700">Ngày thực hiện <span class="text-red-500">*</span></label>
                    <input type="date" id="doiExecutionStart" required class="w-full rounded border px-3 py-2">
                </div>
                <div>
                    <label for="doiExecutionEnd" class="mb-1 block text-sm font-medium text-gray-700">Ngày kết thúc</label>
                    <input type="date" id="doiExecutionEnd" class="w-full rounded border px-3 py-2">
                </div>
                <div>
                    <label for="doiExecutionPerson" class="mb-1 block text-sm font-medium text-gray-700">Người thực hiện <span class="text-red-500">*</span></label>
                    <textarea id="doiExecutionPerson" rows="4" maxlength="255" required class="w-full rounded border px-3 py-2" placeholder="Mỗi người một dòng"></textarea>
                </div>
                <div>
                    <label for="doiExecutionConditionAfter" class="mb-1 block text-sm font-medium text-gray-700">Tình trạng TB sau bảo dưỡng</label>
                    <select id="doiExecutionConditionAfter" class="w-full rounded border px-3 py-2">
                        <option value="">-- Chọn trạng thái --</option>
                        <option value="Đạt">Đạt</option>
                        <option value="Hỏng">Hỏng (Không khắc phục được)</option>
                        <option value="Chờ vật tư thay thế">Chờ vật tư thay thế</option>
                    </select>
                </div>
                <div>
                    <label for="doiExecutionFinalNote" class="mb-1 block text-sm font-medium text-gray-700">Ghi chú</label>
                    <textarea id="doiExecutionFinalNote" rows="3" class="w-full rounded border px-3 py-2"></textarea>
                </div>
            </div>
        </form>
    </div>
</div>

<script>
// ===== KHÓA / MỞ KHÓA CHỈNH SỬA (toàn server) =====
const LOCK_API_URL = <?php echo json_encode(appUrl('api/edit_lock.php'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;

let _currentLockState = true; // mặc định: đang khóa

document.querySelectorAll('.hoso-id-form').forEach(form => {
    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (_currentLockState || !form.reportValidity()) return;
        const input = form.querySelector('[name="hososcbd_id"]');
        const button = form.querySelector('button');
        if (!window.confirm(`Liên kết hồ sơ ID ${input.value}? Sau khi lưu không thể thay đổi tại đây.`)) return;
        button.disabled = true;
        input.disabled = true;
        try {
            const response = await fetch('kehoachbaoduongdinhky.php?action=updateHoSoId', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({
                    kehoach_id: form.dataset.id,
                    hososcbd_id: input.value,
                    csrf: <?php echo json_encode($_SESSION['kehoach_hoso_csrf'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>
                })
            });
            const data = await response.json();
            if (!response.ok || !data.success) throw new Error(data.message || 'Không lưu được hồ sơ.');
            window.location.reload();
        } catch (error) {
            alert(error.message || 'Lỗi kết nối. Hãy tải lại trang để kiểm tra trước khi thử lại.');
            button.disabled = false;
            input.disabled = false;
        }
    });
});

document.querySelectorAll('.doi-execution-open').forEach(button => {
    button.addEventListener('click', () => openDoiExecutionModal(button));
});

const doiExecutionForm = document.getElementById('doiExecutionForm');
doiExecutionForm.addEventListener('submit', async event => {
    event.preventDefault();
    if (!doiExecutionForm.reportValidity()) return;

    const performedOn = document.getElementById('doiExecutionStart');
    const endedOn = document.getElementById('doiExecutionEnd');
    const person = document.getElementById('doiExecutionPerson');
    const conditionAfter = document.getElementById('doiExecutionConditionAfter');
    const finalNote = document.getElementById('doiExecutionFinalNote');
    if (endedOn.value && endedOn.value < performedOn.value) {
        alert('Ngày kết thúc không được trước ngày thực hiện.');
        return;
    }

    const submit = document.getElementById('doiExecutionSubmit');
    const inputs = doiExecutionForm.querySelectorAll('input:not([type="hidden"]), textarea, select');
    submit.disabled = true;
    inputs.forEach(input => input.disabled = true);
    try {
        const response = await fetch('kehoachbaoduongdinhky.php?action=updateDoiExecution', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({
                kehoach_id: document.getElementById('doiExecutionPlanId').value,
                ngay_thuc_hien: performedOn.value,
                ngay_ket_thuc: endedOn.value,
                nguoi_thuc_hien: person.value,
                ttktafter: conditionAfter.value,
                ghichufinal: finalNote.value,
                csrf: <?php echo json_encode($_SESSION['kehoach_hoso_csrf'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>
            })
        });
        const data = await response.json();
        if (!response.ok || !data.success) throw new Error(data.message || 'Không lưu được thông tin bảo dưỡng.');
        if (data.pending_review) alert(data.message);
        window.location.reload();
    } catch (error) {
        alert(error.message || 'Lỗi kết nối. Hãy tải lại trang để kiểm tra trước khi thử lại.');
        inputs.forEach(input => input.disabled = false);
        submit.disabled = false;
    }
});

function openDoiExecutionModal(button) {
    const modal = document.getElementById('doiExecutionModal');
    document.getElementById('doiExecutionPlanId').value = button.dataset.id;
    document.getElementById('doiExecutionStart').value = button.dataset.dateStart || '';
    document.getElementById('doiExecutionEnd').value = button.dataset.dateEnd || '';
    document.getElementById('doiExecutionPerson').value = button.dataset.person || '';
    document.getElementById('doiExecutionConditionAfter').value = button.dataset.ttktafter || '';
    document.getElementById('doiExecutionFinalNote').value = button.dataset.ghichufinal || '';
    document.getElementById('doiExecutionModalHint').textContent = button.dataset.create === '1'
        ? `Kế hoạch #${button.dataset.id}: lưu sẽ tạo hồ sơ đội mới và liên kết vào kế hoạch.`
        : `Kế hoạch #${button.dataset.id}: cập nhật thông tin bảo dưỡng hồ sơ đội.`;
    document.getElementById('doiExecutionSubmitLabel').textContent = button.dataset.create === '1'
        ? 'Tạo hồ sơ đội và lưu'
        : 'Lưu';
    modal.classList.remove('hidden');
    document.getElementById('doiExecutionStart').focus();
}

function closeDoiExecutionModal() {
    document.getElementById('doiExecutionModal').classList.add('hidden');
}

function applyLockState(locked) {
    _currentLockState = locked;
    document.querySelectorAll('.plan-id-column, .equipment-id-column').forEach(column => {
        column.style.display = locked ? 'none' : '';
    });
    const btn = document.getElementById('editLockBtn');
    const icon = document.getElementById('editLockIcon');
    const label = document.getElementById('editLockLabel');
    if (!btn) return;

    if (!locked) {
        btn.className = 'flex items-center gap-1 px-4 py-2 rounded text-sm font-semibold transition-colors duration-150 bg-green-100 text-green-800 border border-green-300 hover:bg-green-200';
        icon.className = 'fas fa-lock-open';
        label.textContent = 'Đang mở khóa';
    } else {
        btn.className = 'flex items-center gap-1 px-4 py-2 rounded text-sm font-semibold transition-colors duration-150 bg-red-100 text-red-700 border border-red-300 hover:bg-red-200';
        icon.className = 'fas fa-lock';
        label.textContent = 'Mở khóa sửa';
    }

    const unlocked = !locked;
    document.querySelectorAll('.hoso-id-form').forEach(form => {
        form.style.display = unlocked ? '' : 'none';
    });

    // Ẩn/hiện nút sửa ID thiết bị
    document.querySelectorAll('.thietbi-id-edit-toggle').forEach(el => {
        el.style.display = unlocked ? '' : 'none';
    });
    if (!unlocked) {
        document.querySelectorAll('.edit-thietbi-id-form').forEach(el => {
            el.style.display = 'none';
        });
        document.querySelectorAll('.thietbi-id-empty-input').forEach(el => {
            el.style.display = 'none';
        });
    } else {
        document.querySelectorAll('.thietbi-id-empty-input').forEach(el => {
            el.style.display = '';
        });
    }
    // Ẩn/hiện nút sửa ĐV Chính và ĐV Phụ
    document.querySelectorAll('.donvi-chinh-edit-btn, .donvi-phu-edit-btn').forEach(el => {
        el.style.display = unlocked ? '' : 'none';
    });
    // Đóng các dropdown đang mở khi khóa
    if (!unlocked) {
        document.querySelectorAll('.donvi-chinh-edit:not(.hidden), .donvi-phu-edit:not(.hidden)').forEach(editDiv => {
            const container = editDiv.closest('.donvi-chinh-container, .donvi-phu-container');
            if (container) {
                const type = container.classList.contains('donvi-chinh-container') ? 'chinh' : 'phu';
                const viewDiv = container.querySelector(`.donvi-${type}-view`);
                if (viewDiv) viewDiv.classList.remove('hidden');
                editDiv.classList.add('hidden');
            }
        });
    }
}

async function requestEditLock(options = {}) {
    const response = await fetch(LOCK_API_URL, {cache: 'no-store', ...options});
    const text = await response.text();
    let data;
    try {
        data = JSON.parse(text);
    } catch (error) {
        throw new Error(`API khóa trả về dữ liệu không hợp lệ (HTTP ${response.status}). Kiểm tra đường dẫn ${LOCK_API_URL} và PHP error log.`);
    }
    if (!response.ok || !data.success || typeof data.locked !== 'boolean') {
        throw new Error(data.message || `Không đọc được trạng thái khóa (HTTP ${response.status}).`);
    }
    return data;
}

function fetchLockState() {
    requestEditLock()
        .then(data => applyLockState(data.locked))
        .catch(error => {
            applyLockState(true);
            alert(error.message);
        });
}

function toggleEditLock() {
    if (!_currentLockState) {
        // Đang mở → khóa lại không cần password
        requestEditLock({
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({action: 'lock'})
        })
        .then(data => applyLockState(data.locked))
        .catch(error => alert(error.message));
    } else {
        // Đang khóa → mở modal nhập password
        openEditLockModal();
    }
}

function openEditLockModal() {
    const modal = document.getElementById('editLockModal');
    const input = document.getElementById('lockPasswordInput');
    const error = document.getElementById('lockPasswordError');
    modal.classList.remove('hidden');
    input.value = '';
    error.classList.add('hidden');
    setTimeout(() => input.focus(), 100);
}

function closeEditLockModal() {
    document.getElementById('editLockModal').classList.add('hidden');
}

function confirmEditLockPassword() {
    const input = document.getElementById('lockPasswordInput');
    const error = document.getElementById('lockPasswordError');
    const password = input.value;
    if (!password) return;

    const confirmBtn = document.querySelector('#editLockModal button[onclick="confirmEditLockPassword()"]');
    if (confirmBtn) confirmBtn.disabled = true;

    requestEditLock({
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify({action: 'unlock', password: password})
    })
    .then(data => {
        if (data.success) {
            closeEditLockModal();
            applyLockState(data.locked);
        } else {
            error.textContent = data.message || 'Mật khẩu không đúng!';
            error.classList.remove('hidden');
            input.value = '';
            input.focus();
        }
    })
    .catch(failure => {
        error.textContent = failure.message || 'Có lỗi kết nối';
        error.classList.remove('hidden');
        input.focus();
    })
    .finally(() => { if (confirmBtn) confirmBtn.disabled = false; });
}

// ===== MODAL THÊM THIẾT BỊ =====
let allThietbiData = [];
let debounceTimer = null;
const CURRENT_NAM = <?php echo $nam; ?>;

function openAddThietbiModal() {
    document.getElementById('addThietbiModal').classList.remove('hidden');
    document.getElementById('modalSearchInput').value = '';
    document.getElementById('modalNhomscSelect').value = '';
    document.getElementById('hideInPlan').checked = false;
    loadThietbiList('');
}

function closeAddThietbiModal() {
    document.getElementById('addThietbiModal').classList.add('hidden');
    allThietbiData = [];
}

function debounceSearchThietbi(value) {
    clearTimeout(debounceTimer);
    debounceTimer = setTimeout(() => loadThietbiList(value), 350);
}

function loadThietbiList(search) {
    const table = document.getElementById('modalThietbiTable');
    const loading = document.getElementById('modalLoading');
    const empty = document.getElementById('modalEmpty');

    table.classList.add('hidden');
    empty.classList.add('hidden');
    loading.classList.remove('hidden');

    fetch(`kehoachbaoduongdinhky.php?action=getThietbiIsoList&nam=${CURRENT_NAM}&search=${encodeURIComponent(search)}`)
        .then(r => r.json())
        .then(data => {
            loading.classList.add('hidden');
            if (!data.success) {
                alert('Lỗi: ' + data.message);
                return;
            }
            allThietbiData = data.data;
            filterModalList();
        })
        .catch(err => {
            loading.classList.add('hidden');
            console.error(err);
            alert('Có lỗi khi tải danh sách thiết bị');
        });
}

function filterModalList() {
    const hideInPlan = document.getElementById('hideInPlan').checked;
    const filtered = hideInPlan ? allThietbiData.filter(d => !d.in_kehoach) : allThietbiData;
    renderModalTable(filtered);
}

function renderModalTable(devices) {
    const tbody = document.getElementById('modalThietbiBody');
    const table = document.getElementById('modalThietbiTable');
    const empty = document.getElementById('modalEmpty');
    const totalInfo = document.getElementById('modalTotalInfo');

    tbody.innerHTML = '';

    if (devices.length === 0) {
        table.classList.add('hidden');
        empty.classList.remove('hidden');
        totalInfo.textContent = '';
        updateSelectedCount();
        return;
    }

    table.classList.remove('hidden');
    empty.classList.add('hidden');
    totalInfo.textContent = `Hiển thị ${devices.length} thiết bị`;

    devices.forEach(device => {
        const tr = document.createElement('tr');
        tr.className = device.in_kehoach ? 'bg-green-50 opacity-75' : 'hover:bg-gray-50';
        tr.dataset.stt = device.stt;
        tr.dataset.inKehoach = device.in_kehoach ? '1' : '0';

        tr.innerHTML = `
            <td class="px-3 py-2">
                <input type="checkbox" class="thietbi-checkbox rounded" 
                       value="${device.stt}" 
                       onchange="updateSelectedCount()"
                       ${device.in_kehoach ? 'disabled title="Đã có trong kế hoạch"' : ''}>
            </td>
            <td class="px-3 py-2 text-sm font-mono text-gray-600">${device.stt}</td>
            <td class="px-3 py-2 text-sm text-gray-600">${escHtml(device.mavt || '')}</td>
            <td class="px-3 py-2 text-sm font-medium text-gray-900">${escHtml(device.tenvt || '')}</td>
            <td class="px-3 py-2 text-sm font-mono text-blue-700">${escHtml(device.somay || '')}</td>
            <td class="px-3 py-2 text-sm text-gray-600">${escHtml(device.model || '')}</td>
            <td class="px-3 py-2 text-center">
                ${device.in_kehoach
                    ? '<span class="inline-flex items-center px-2 py-1 rounded-full text-xs bg-green-100 text-green-800"><i class="fas fa-check mr-1"></i>Đã có</span>'
                    : '<span class="text-gray-300 text-xs">-</span>'}
            </td>
        `;
        tbody.appendChild(tr);
    });

    // Reset select all
    document.getElementById('selectAllCheckbox').checked = false;
    updateSelectedCount();
}

function toggleSelectAll(checkbox) {
    const checkboxes = document.querySelectorAll('.thietbi-checkbox:not(:disabled)');
    checkboxes.forEach(cb => cb.checked = checkbox.checked);
    updateSelectedCount();
}

function updateSelectedCount() {
    const selected = document.querySelectorAll('.thietbi-checkbox:checked');
    const countEl = document.getElementById('selectedCountNum');
    const countContainer = document.getElementById('modalSelectedCount');
    const addBtn = document.getElementById('addSelectedBtn');

    countEl.textContent = selected.length;
    if (selected.length > 0) {
        countContainer.classList.remove('hidden');
        addBtn.disabled = false;
    } else {
        countContainer.classList.add('hidden');
        addBtn.disabled = true;
    }
}

function addSelectedToKeHoach() {
    const selected = document.querySelectorAll('.thietbi-checkbox:checked');
    const ids = Array.from(selected).map(cb => parseInt(cb.value));

    if (ids.length === 0) {
        alert('Vui lòng chọn ít nhất một thiết bị');
        return;
    }

    const nhomsc = document.getElementById('modalNhomscSelect').value;

    const addBtn = document.getElementById('addSelectedBtn');
    addBtn.disabled = true;
    addBtn.innerHTML = '<i class="fas fa-spinner fa-spin mr-1"></i> Đang thêm...';

    fetch('kehoachbaoduongdinhky.php?action=addThietbiToKeHoach', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ nam: CURRENT_NAM, thietbi_ids: ids, nhomsc: nhomsc })
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            closeAddThietbiModal();
            alert(data.message);
            location.reload();
        } else {
            alert('Lỗi: ' + data.message);
        }
    })
    .catch(err => {
        console.error(err);
        alert('Có lỗi khi thêm thiết bị');
    })
    .finally(() => {
        addBtn.disabled = false;
        addBtn.innerHTML = '<i class="fas fa-plus mr-1"></i> Thêm thiết bị đã chọn';
    });
}

function escHtml(str) {
    const div = document.createElement('div');
    div.appendChild(document.createTextNode(str));
    return div.innerHTML;
}
</script>

<?php require_once __DIR__ . '/../layouts/footer.php'; ?>
