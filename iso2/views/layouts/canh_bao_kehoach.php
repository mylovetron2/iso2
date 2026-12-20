<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/canh_bao_kehoach.php';
$canhBaoLoi = '';
$canhBaoDanhSach = [];
try {
    $canhBaoDanhSach = canhBaoLocDanhSach(
        canhBaoTaiDanhSach($db, $canhBaoLoai, $canhBaoPhamVi, $canhBaoHomNay),
        $canhBaoBoLoc['nam'],
        $canhBaoBoLoc['trangthai'],
        $canhBaoHomNay
    );
} catch (PDOException $e) {
    error_log('Không tải được cảnh báo kế hoạch: ' . $e->getMessage());
    $canhBaoLoi = 'Không tải được cảnh báo. Vui lòng liên hệ quản trị viên kiểm tra cơ sở dữ liệu và migration cảnh báo.';
}
?>
<section class="bg-yellow-50 border border-yellow-300 rounded p-4 mb-6">
    <div class="flex justify-between items-center">
        <h2 class="font-bold text-lg">Cảnh báo <?= $canhBaoLoai === 'baoduong' ? 'bảo dưỡng' : 'hiệu chuẩn / kiểm định' ?><?= $canhBaoLoi === '' ? ' (' . count($canhBaoDanhSach) . ')' : '' ?></h2>
    </div>
    <?php if ($canhBaoLoi !== ''): ?>
        <p role="alert" class="text-red-700"><?= htmlspecialchars($canhBaoLoi, ENT_QUOTES, 'UTF-8') ?></p>
    <?php elseif (!$canhBaoDanhSach): ?>
        <p>Không có cảnh báo phù hợp với bộ lọc và thời gian nhắc đã cài đặt.</p>
    <?php else: ?>
        <p class="text-sm">Mốc kế hoạch là ngày đầu quý/tháng; cảnh báo bao gồm các kế hoạch quá hạn chưa hoàn thành.</p>
        <div style="overflow-x:auto;max-height:350px;overflow-y:auto">
            <table class="w-full border-collapse text-sm text-left">
                <thead class="bg-yellow-100"><tr><th class="border p-2">Thiết bị</th><th class="border p-2">Số máy / S/N</th><th class="border p-2">Bộ phận</th><th class="border p-2">Kỳ kế hoạch</th><th class="border p-2">Mốc kế hoạch</th><th class="border p-2">Trạng thái</th></tr></thead>
                <tbody class="bg-white">
                <?php foreach ($canhBaoDanhSach as $canhBao): ?>
                    <tr>
                        <td class="border p-2"><?= htmlspecialchars($canhBao['ten'], ENT_QUOTES, 'UTF-8') ?></td>
                        <td class="border p-2"><?= htmlspecialchars($canhBao['serial'], ENT_QUOTES, 'UTF-8') ?></td>
                        <td class="border p-2"><?= htmlspecialchars($canhBao['bo_phan'], ENT_QUOTES, 'UTF-8') ?></td>
                        <td class="border p-2"><?= htmlspecialchars($canhBao['ky'], ENT_QUOTES, 'UTF-8') ?></td>
                        <td class="border p-2"><?= $canhBao['ngay']->format('d/m/Y') ?> (trước <?= $canhBao['so_ngay'] ?> ngày)</td>
                        <td class="border p-2"><?= $canhBao['ngay'] < $canhBaoHomNay ? 'Quá hạn' : ($canhBao['ngay'] == $canhBaoHomNay ? 'Hôm nay' : 'Sắp đến') ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
