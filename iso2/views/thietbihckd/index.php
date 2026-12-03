<?php 
header('Content-Type: text/html; charset=UTF-8');
mb_internal_encoding('UTF-8');
$title = 'Quản lý Thiết Bị HC/KĐ';
require_once __DIR__ . '/../layouts/header.php'; 
?>
<div class="bg-white rounded-lg shadow-md p-6 mb-6">
    <h1 class="text-2xl font-bold mb-4 flex items-center">
        <i class="fas fa-tools mr-2"></i> Quản lý Thiết Bị Hiệu Chuẩn/Kiểm Định
    </h1>

    <!-- Messages -->
    <?php if (isset($_GET['success'])): ?>
        <div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded mb-4">
            <?php
            switch ($_GET['success']) {
                case 'created':
                    echo 'Tạo thiết bị thành công!';
                    break;
                case 'updated':
                    echo 'Cập nhật thiết bị thành công!';
                    break;
                case 'deleted':
                    echo 'Xóa thiết bị thành công!';
                    break;
            }
            ?>
        </div>
    <?php endif; ?>
    
    <?php if (isset($_GET['error'])): ?>
        <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded mb-4">
            <?php echo htmlspecialchars($_GET['error']); ?>
        </div>
    <?php endif; ?>
    
    <?php if (isset($error)): ?>
        <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded mb-4">
            <?php echo htmlspecialchars($error); ?>
        </div>
    <?php endif; ?>

    <!-- Filter & Search -->
    <form method="get" class="mb-4">
        <div class="grid grid-cols-1 md:grid-cols-4 gap-2">
            <input type="text" name="search" value="<?php echo isset($_GET['search']) ? htmlspecialchars($_GET['search']) : ''; ?>" 
                   placeholder="Tìm kiếm mã VT, tên thiết bị, số máy..." 
                   class="border rounded px-3 py-2 text-sm md:text-base">
            
            <select name="bophansh" class="border rounded px-3 py-2 text-sm md:text-base">
                <option value="">Tất cả bộ phận</option>
                <?php foreach ($boPhanList as $bp): ?>
                    <option value="<?php echo htmlspecialchars($bp['madv']); ?>" 
                            <?php echo (isset($_GET['bophansh']) && $_GET['bophansh'] == $bp['madv']) ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($bp['tendv']); ?>
                    </option>
                <?php endforeach; ?>
            </select>
            
            <select name="loaitb" class="border rounded px-3 py-2 text-sm md:text-base">
                <option value="">Tất cả loại thiết bị</option>
                <?php
                require_once __DIR__ . '/../../includes/loai_thietbi.php';
                $loaiTBOptions = getLoaiThietBiOptions(getDBConnection());
                foreach ($loaiTBList as $lt): ?>
                    <option value="<?php echo htmlspecialchars($lt); ?>" 
                            <?php echo (isset($_GET['loaitb']) && $_GET['loaitb'] == $lt) ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars(loaiThietBiLabel($lt, $loaiTBOptions)); ?>
                    </option>
                <?php endforeach; ?>
            </select>
            
            <select name="filter" class="border rounded px-3 py-2 text-sm md:text-base">
                <option value="">Tất cả trạng thái</option>
                <option value="saphethan" <?php echo (isset($_GET['filter']) && $_GET['filter'] === 'saphethan') ? 'selected' : ''; ?>>
                    Sắp hết hạn (30 ngày)
                </option>
                <option value="dahethan" <?php echo (isset($_GET['filter']) && $_GET['filter'] === 'dahethan') ? 'selected' : ''; ?>>
                    Đã hết hạn
                </option>
            </select>
        </div>
        
        <div class="flex flex-wrap gap-2 mt-2">
            <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded text-sm md:text-base">
                <i class="fas fa-search mr-1"></i> Lọc
            </button>
            <a href="thietbihckd.php" class="bg-gray-500 hover:bg-gray-600 text-white px-4 py-2 rounded text-sm md:text-base">
                <i class="fas fa-redo mr-1"></i> Xóa lọc
            </a>
            
            <?php
            // Build export URL with current filters
            $exportParams = [];
            if (!empty($_GET['search'])) $exportParams['search'] = $_GET['search'];
            if (!empty($_GET['bophansh'])) $exportParams['bophansh'] = $_GET['bophansh'];
            if (!empty($_GET['loaitb'])) $exportParams['loaitb'] = $_GET['loaitb'];
            if (!empty($_GET['filter'])) $exportParams['filter'] = $_GET['filter'];
            $exportUrl = 'views/thietbihckd/export_pdf.php' . (!empty($exportParams) ? '?' . http_build_query($exportParams) : '');
            ?>
            <a href="<?php echo $exportUrl; ?>" target="_blank" class="bg-red-600 hover:bg-red-700 text-white px-4 py-2 rounded text-sm md:text-base">
                <i class="fas fa-file-pdf mr-1"></i> In PDF
            </a>
            
            <?php if (hasPermission('thietbi.create')): ?>
            <a href="thietbihckd.php?action=create" class="bg-green-600 hover:bg-green-700 text-white px-4 py-2 rounded text-sm md:text-base ml-auto">
                <i class="fas fa-plus mr-1"></i> Thêm thiết bị
            </a>
            <?php endif; ?>
        </div>
    </form>

    <!-- DEBUG INFO (Set to true to enable for troubleshooting) -->
    <?php if (false): // Set to true to enable debug ?>
    <div class="bg-yellow-50 border border-yellow-300 p-3 mb-4 text-sm">
        <strong>Debug Info:</strong><br>
        Filter: <?php echo htmlspecialchars($_GET['filter'] ?? 'none'); ?><br>
        Items count: <?php echo count($items); ?><br>
        Filtered count: <?php echo $total; ?><br>
        Total all: <?php echo $totalAll ?? 'N/A'; ?><br>
        Total pages: <?php echo $totalPages; ?><br>
        Current page: <?php echo $page; ?><br>
        Search: <?php echo htmlspecialchars($_GET['search'] ?? ''); ?><br>
        Bộ phận: <?php echo htmlspecialchars($_GET['bophansh'] ?? ''); ?><br>
        Loại TB: <?php echo htmlspecialchars($_GET['loaitb'] ?? ''); ?>
    </div>
    <?php endif; ?>

    <!-- Table -->
    <div class="overflow-x-auto">
        <table class="min-w-full bg-white border">
            <thead class="bg-gray-50">
                <tr>
                    <th class="px-2 md:px-4 py-2 border text-left text-xs md:text-sm">STT</th>
                    <th class="px-2 md:px-4 py-2 border text-left text-xs md:text-sm">Mã VT</th>
                    <th class="px-2 md:px-4 py-2 border text-left text-xs md:text-sm">Tên viết tắt</th>
                    <th class="px-2 md:px-4 py-2 border text-left text-xs md:text-sm hidden md:table-cell">Tên thiết bị</th>
                    <th class="px-2 md:px-4 py-2 border text-left text-xs md:text-sm">Số máy</th>
                    <th class="px-2 md:px-4 py-2 border text-left text-xs md:text-sm hidden lg:table-cell">Hãng SX</th>
                    <th class="px-2 md:px-4 py-2 border text-left text-xs md:text-sm hidden lg:table-cell">Bộ phận</th>
                    <th class="px-2 md:px-4 py-2 border text-left text-xs md:text-sm hidden xl:table-cell">Thời hạn</th>
                    <th class="px-2 md:px-4 py-2 border text-center text-xs md:text-sm hidden lg:table-cell">Ngày HC</th>
                    <th class="px-2 md:px-4 py-2 border text-center text-xs md:text-sm">Trạng thái</th>
                    <th class="px-2 md:px-4 py-2 border text-center text-xs md:text-sm">Nhập HS</th>
                    <th class="px-2 md:px-4 py-2 border text-center text-xs md:text-sm">Thao tác</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($items)): ?>
                <tr>
                    <td colspan="12" class="px-4 py-8 text-center text-gray-500">
                        <i class="fas fa-inbox text-4xl mb-2"></i>
                        <p>Không có thiết bị nào</p>
                    </td>
                </tr>
                <?php else: ?>
                <?php foreach ($items as $item): 
                    // Calculate expiry status based on latest HC date
                    $status = '';
                    $statusClass = '';
                    $ngayHCGanNhat = $item['ngayhc_latest'] ?? $item['ngayktnghiemthu'];
                    $ketQuaGanNhat = trim((string)($item['ttkt_latest'] ?? ''));
                    
                    if (mb_strtolower($ketQuaGanNhat, 'UTF-8') === 'hỏng') {
                        $status = 'Hỏng';
                        $statusClass = 'bg-red-200 text-red-900';
                    } elseif (!empty($ngayHCGanNhat) && !empty($item['thoihankd'])) {
                        $ngayHC = new DateTime($ngayHCGanNhat);
                        $ngayHetHan = clone $ngayHC;
                        $ngayHetHan->modify('+' . (int)$item['thoihankd'] . ' months');
                        $today = new DateTime();
                        $diff = $today->diff($ngayHetHan);
                        
                        if ($ngayHetHan < $today) {
                            $status = 'Hết hạn';
                            $statusClass = 'bg-red-100 text-red-800';
                        } elseif ($diff->days <= 30) {
                            $status = 'Sắp hết hạn';
                            $statusClass = 'bg-yellow-100 text-yellow-800';
                        } else {
                            $status = 'Còn hạn';
                            $statusClass = 'bg-green-100 text-green-800';
                        }
                    }
                ?>
                <tr class="hover:bg-gray-50">
                    <td class="px-2 md:px-4 py-2 border text-xs md:text-sm"><?php echo $item['stt']; ?></td>
                    <td class="px-2 md:px-4 py-2 border text-xs md:text-sm">
                        <code class="bg-gray-100 px-2 py-1 rounded text-sm md:text-base font-semibold">
                            <?php echo htmlspecialchars($item['mavattu']); ?>
                        </code>
                    </td>
                    <td class="px-2 md:px-4 py-2 border text-xs md:text-sm">
                        <strong><?php echo htmlspecialchars($item['tenviettat']); ?></strong>
                    </td>
                    <td class="px-2 md:px-4 py-2 border text-xs md:text-sm hidden md:table-cell" title="<?php echo htmlspecialchars($item['tenthietbi']); ?>">
                        <?php echo htmlspecialchars(mb_substr($item['tenthietbi'], 0, 50)) . (mb_strlen($item['tenthietbi']) > 50 ? '...' : ''); ?>
                    </td>
                    <td class="px-2 md:px-4 py-2 border text-xs md:text-sm"><?php echo htmlspecialchars($item['somay']); ?></td>
                    <td class="px-2 md:px-4 py-2 border text-xs md:text-sm hidden lg:table-cell"><?php echo htmlspecialchars($item['hangsx']); ?></td>
                    <td class="px-2 md:px-4 py-2 border text-xs md:text-sm hidden lg:table-cell"><?php echo htmlspecialchars($item['tendv_bophan'] ?? $item['bophansh']); ?></td>
                    <td class="px-2 md:px-4 py-2 border text-xs md:text-sm hidden xl:table-cell">
                        <?php echo $item['thoihankd'] ? $item['thoihankd'] . ' tháng' : '-'; ?>
                    </td>
                    <td class="px-2 md:px-4 py-2 border text-center text-xs md:text-sm hidden lg:table-cell">
                        <?php 
                        $ngayHC = $item['ngayhc_latest'] ?? null;
                        if ($ngayHC) {
                            echo '<span class="text-blue-700 font-medium">' . date('d/m/Y', strtotime($ngayHC)) . '</span>';
                        } else {
                            echo '<span class="text-gray-400">Chưa HC</span>';
                        }
                        ?>
                    </td>
                    <td class="px-2 md:px-4 py-2 border text-center">
                        <?php if ($status): ?>
                            <span class="px-2 py-1 rounded text-xs <?php echo $statusClass; ?>">
                                <?php echo $status; ?>
                            </span>
                        <?php else: ?>
                            <span class="text-gray-400 text-xs">-</span>
                        <?php endif; ?>
                    </td>
                    <td class="px-2 py-2 border text-center">
                        <?php if (hasPermission('hieuchuan.create') || hasPermission('hieuchuan.edit')): ?>
                        <a href="bangcanhbao.php?action=formhoso&mavattu=<?php echo urlencode($item['mavattu']); ?>&stt=<?php echo (int)$item['stt']; ?>" 
                           class="inline-block bg-blue-600 hover:bg-blue-700 text-white px-3 py-1 rounded text-xs" 
                           title="Nhập hồ sơ HC/KĐ cho thiết bị này">
                            <i class="fas fa-file-medical mr-1"></i> Nhập HS
                        </a>
                        <?php else: ?>
                            <span class="text-gray-400 text-xs">-</span>
                        <?php endif; ?>
                    </td>
                    <td class="px-2 py-2 border text-center">
                        <?php if (hasPermission('thietbi.edit')): ?>
                        <?php
                        // Build query string to preserve search filters
                        $editParams = ['action' => 'edit', 'id' => $item['stt']];
                        if (!empty($_GET['search'])) $editParams['search'] = $_GET['search'];
                        if (!empty($_GET['bophansh'])) $editParams['bophansh'] = $_GET['bophansh'];
                        if (!empty($_GET['loaitb'])) $editParams['loaitb'] = $_GET['loaitb'];
                        if (!empty($_GET['filter'])) $editParams['filter'] = $_GET['filter'];
                        if (!empty($_GET['page'])) $editParams['page'] = $_GET['page'];
                        $editUrl = 'thietbihckd.php?' . http_build_query($editParams);
                        ?>
                        <a href="<?php echo htmlspecialchars($editUrl); ?>" 
                           class="text-green-600 hover:text-green-800 mx-1" title="Sửa">
                            <i class="fas fa-edit"></i>
                        </a>
                        <?php endif; ?>
                        <?php if (hasPermission('thietbi.delete')): ?>
                        <form method="POST" action="thietbihckd.php?action=delete" 
                              onsubmit="return confirm('Bạn có chắc muốn xóa thiết bị này?');" 
                              class="inline">
                            <input type="hidden" name="id" value="<?php echo $item['stt']; ?>">
                            <button type="submit" class="text-red-600 hover:text-red-800 mx-1" title="Xóa">
                                <i class="fas fa-trash"></i>
                            </button>
                        </form>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <!-- Pagination -->
    <?php if ($totalPages > 1): ?>
    <div class="mt-6 flex justify-center">
        <nav class="flex space-x-2">
            <?php
            $queryParams = $_GET;
            
            // Previous button
            if ($page > 1):
                $queryParams['page'] = $page - 1;
                $url = 'thietbihckd.php?' . http_build_query($queryParams);
            ?>
                <a href="<?php echo $url; ?>" class="px-3 py-2 rounded bg-gray-200 hover:bg-gray-300">
                    <i class="fas fa-chevron-left"></i>
                </a>
            <?php endif; ?>
            
            <?php
            $start = max(1, $page - 2);
            $end = min($totalPages, $page + 2);
            
            if ($start > 1):
                $queryParams['page'] = 1;
                $url = 'thietbihckd.php?' . http_build_query($queryParams);
            ?>
                <a href="<?php echo $url; ?>" class="px-3 py-2 rounded bg-gray-200 hover:bg-gray-300">1</a>
                <?php if ($start > 2): ?>
                    <span class="px-3 py-2">...</span>
                <?php endif; ?>
            <?php endif; ?>
            
            <?php for ($i = $start; $i <= $end; $i++):
                $queryParams['page'] = $i;
                $url = 'thietbihckd.php?' . http_build_query($queryParams);
                $active = ($page === $i);
            ?>
                <a href="<?php echo $url; ?>" 
                   class="px-3 py-2 rounded <?php echo $active ? 'bg-blue-600 text-white' : 'bg-gray-200 hover:bg-gray-300'; ?>">
                    <?php echo $i; ?>
                </a>
            <?php endfor; ?>
            
            <?php
            if ($end < $totalPages):
                if ($end < $totalPages - 1):
            ?>
                    <span class="px-3 py-2">...</span>
                <?php endif; ?>
                <?php
                $queryParams['page'] = $totalPages;
                $url = 'thietbihckd.php?' . http_build_query($queryParams);
                ?>
                <a href="<?php echo $url; ?>" class="px-3 py-2 rounded bg-gray-200 hover:bg-gray-300"><?php echo $totalPages; ?></a>
            <?php endif; ?>
            
            <?php
            // Next button
            if ($page < $totalPages):
                $queryParams['page'] = $page + 1;
                $url = 'thietbihckd.php?' . http_build_query($queryParams);
            ?>
                <a href="<?php echo $url; ?>" class="px-3 py-2 rounded bg-gray-200 hover:bg-gray-300">
                    <i class="fas fa-chevron-right"></i>
                </a>
            <?php endif; ?>
        </nav>
    </div>
    <?php endif; ?>
    
    <div class="mt-4 text-sm text-gray-600 text-center">
        <?php if (isset($_GET['filter']) && $_GET['filter']): ?>
            Hiển thị <?php echo count($items); ?> / <?php echo $total; ?> thiết bị 
            <?php if ($_GET['filter'] === 'saphethan'): ?>
                <span class="text-orange-600 font-semibold">(sắp hết hạn)</span>
            <?php elseif ($_GET['filter'] === 'dahethan'): ?>
                <span class="text-red-600 font-semibold">(đã hết hạn)</span>
            <?php endif; ?>
            trong tổng số <?php echo $totalAll ?? $total; ?> thiết bị
        <?php else: ?>
            Hiển thị <?php echo count($items); ?> / <?php echo $total; ?> thiết bị
        <?php endif; ?>
    </div>
</div>

<?php require_once __DIR__ . '/../layouts/footer.php'; ?>
