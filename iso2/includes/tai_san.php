<?php
declare(strict_types=1);

/**
 * Quản lý tài sản: khai báo các trang (entity), quyền, menu và các quy tắc nghiệp vụ.
 * Mô tả bảng: html/quan_he_bang_tai_san_iso.html, migration: migrations/20261209_create_tai_san_iso.sql
 *
 * Kiểu field: code (ASCII, len = số byte), text (len = số ký tự), int, decimal, date, bool, select, lookup.
 * Nhân viên = users.stt, đơn vị/phòng ban = donvi_iso.stt.
 */

if (!function_exists('taiSanCan')) {
    /** Admin hoặc role có quyền; đọc quyền của user một lần mỗi request vì menu kiểm tra nhiều quyền. */
    function taiSanCan(string $permission): bool
    {
        static $granted = null;
        if (!isLoggedIn()) {
            return false;
        }
        if ($granted === null) {
            $granted = [];
            foreach ((new User())->getRoles((int)$_SESSION['user_id']) as $role) {
                if ($role['name'] === ROLE_ADMIN) {
                    $granted['*'] = true;
                }
                foreach (explode(',', (string)($role['permissions'] ?? '')) as $name) {
                    $granted[$name] = true;
                }
            }
        }
        return isset($granted['*']) || isset($granted[$permission]);
    }
}

if (!function_exists('taiSanUrl')) {
    function taiSanUrl(string $slug, array $params = []): string
    {
        return appUrl('taisan.php?' . http_build_query(['e' => $slug] + $params));
    }
}

if (!function_exists('taiSanLookupText')) {
    function taiSanLookupText(?string $code, ?string $label): string
    {
        return ($code !== null && $code !== '' ? $code . ' - ' : '') . (string)$label;
    }
}

if (!function_exists('taiSanFormatValue')) {
    /** Giá trị hiển thị trong danh sách (đã escape HTML); $codeOnly: field lookup chỉ hiện mã. */
    function taiSanFormatValue(string $name, array $field, array $row, bool $codeOnly = false): string
    {
        $value = $row[$name] ?? null;
        if ($value === null || $value === '') {
            return '';
        }
        switch ($field['type']) {
            case 'lookup':
                $code = $row[$name . '__code'] ?? null;
                if ($codeOnly && $code !== null && $code !== '') {
                    return htmlspecialchars((string)$code);
                }
                return htmlspecialchars(taiSanLookupText($code, $row[$name . '__label'] ?? null));
            case 'select':
                return htmlspecialchars((string)($field['options'][$value] ?? $value));
            case 'bool':
                return $value ? 'CÓ' : 'KHÔNG';
            case 'date':
                $time = strtotime((string)$value);
                return $time ? date('d/m/Y', $time) : htmlspecialchars((string)$value);
            case 'decimal':
                return number_format((float)$value, 2, ',', '.');
            default:
                return htmlspecialchars((string)$value);
        }
    }
}

if (!function_exists('taiSanListColumns')) {
    /** Cột danh sách: [field => ['label' => ..., 'codeOnly' => bool]] theo list_columns hoặc cờ 'list' của field. */
    function taiSanListColumns(array $entity): array
    {
        $columns = [];
        if (isset($entity['list_columns'])) {
            foreach ($entity['list_columns'] as $name => $column) {
                $columns[$name] = ['label' => $column[0], 'codeOnly' => !empty($column[1])];
            }
            return $columns;
        }
        foreach ($entity['fields'] as $name => $field) {
            if (!empty($field['list'])) {
                $columns[$name] = ['label' => $field['label'], 'codeOnly' => false];
            }
        }
        return $columns;
    }
}

if (!function_exists('taiSanRawValue')) {
    /** Giá trị thô của field để đưa vào input khi sửa trên dòng. */
    function taiSanRawValue(array $field, array $row, string $name): string
    {
        $value = $row[$name] ?? null;
        if ($field['type'] === 'bool') {
            return $value ? '1' : '';
        }
        if ($value === null) {
            return '';
        }
        return $field['type'] === 'date' ? substr((string)$value, 0, 10) : (string)$value;
    }
}

if (!function_exists('taiSanSuggestCode')) {
    /** Mã tài sản gợi ý: mã vị trí . mã nhóm tài sản . mã loại tài sản . số thứ tự (5 chữ số). */
    function taiSanSuggestCode(PDO $db, int $viTriId, int $loaiId): string
    {
        $stmt = $db->prepare('SELECT ma_vi_tri FROM vi_tri_tai_san_iso WHERE id = ?');
        $stmt->execute([$viTriId]);
        $viTri = $stmt->fetchColumn();

        $stmt = $db->prepare(
            'SELECT l.ma_loai_ts, n.ma_nhom_ts FROM loai_tai_san_iso l
             INNER JOIN nhom_tai_san_iso n ON n.id = l.nhom_ts_id WHERE l.id = ?'
        );
        $stmt->execute([$loaiId]);
        $loai = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($viTri === false || !$loai) {
            return '';
        }

        $prefix = $viTri . '.' . $loai['ma_nhom_ts'] . '.' . $loai['ma_loai_ts'] . '.';
        $stmt = $db->prepare('SELECT ma_tai_san FROM tai_san_iso WHERE SUBSTR(ma_tai_san, 1, ?) = ?');
        $stmt->execute([strlen($prefix), $prefix]);

        $max = 0;
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $code) {
            $suffix = substr((string)$code, strlen($prefix));
            if (ctype_digit($suffix)) {
                $max = max($max, (int)$suffix);
            }
        }
        return $prefix . str_pad((string)($max + 1), 5, '0', STR_PAD_LEFT);
    }
}

if (!function_exists('taiSanEntities')) {
    function taiSanEntities(): array
    {
        static $entities = null;
        if ($entities !== null) {
            return $entities;
        }

        $donVi = ['table' => 'donvi_iso', 'value' => 'stt', 'code' => 'madv', 'label' => 'tendv', 'where' => "{a}.tendv <> ''"];
        $dvtThoiGian = ['NGAY' => 'Ngày', 'THANG' => 'Tháng', 'NAM' => 'Năm'];

        $entities = [
            'loai_thietbi_hckd' => [
                'title' => 'Loại thiết bị HC/KĐ', 'icon' => 'fa-tags', 'perm' => 'hieuchuan',
                'extra_view_permission' => 'kehoach_kiemdinh_doi.view',
                'permission_overrides' => [
                    'create' => 'loai_thietbi_hckd.create',
                    'edit' => 'loai_thietbi_hckd.edit',
                ],
                'permission_group' => false, 'menu' => false,
                'table' => 'loai_thietbi_iso', 'order' => 't.id ASC',
                'search' => ['ten_loai', 'bophan.madv', 'bophan.tendv'],
                'children' => [['thietbihckd_iso', 'loaitb', 'thiết bị HC/KĐ']],
                'fields' => [
                    'ten_loai' => ['label' => 'Tên loại thiết bị', 'type' => 'text', 'len' => 255, 'required' => true, 'list' => true],
                    'bophan' => ['label' => 'Bộ phận', 'type' => 'lookup', 'list' => true,
                        'lookup' => $donVi],
                ],
            ],

            'tai_san' => [
                'title' => 'Danh sách tài sản', 'icon' => 'fa-boxes-stacked', 'perm' => 'taisan',
                'table' => 'tai_san_iso', 'order' => 't.ma_tai_san ASC',
                'search' => ['ma_tai_san', 'ten_tai_san', 'so_serial', 'nguoi_quan_ly'],
                // Cột chỉ xem khi sửa nhanh trên dòng (vẫn sửa được ở form sửa đầy đủ)
                'inline_readonly' => ['ma_tai_san', 'ten_tai_san', 'so_luong', 'so_bien_ban'],
                'export_excel' => true,
                // Thống kê theo bộ lọc/tìm kiếm hiện tại: [nhãn, biểu thức tổng hợp, kiểu hiển thị int|decimal]
                'stats' => [
                    ['Số dòng', 'COUNT(*)'],
                    ['Đang sử dụng', "COALESCE(SUM(t.trang_thai = 'DANG_SU_DUNG'), 0)"],
                    ['Chưa sử dụng', "COALESCE(SUM(t.trang_thai = 'CHUA_SU_DUNG'), 0)"],
                    ['Tài sản cố định', 'COALESCE(SUM(t.la_tscd = 1), 0)'],
                    ['Không phải TSCĐ', 'COALESCE(SUM(t.la_tscd = 0), 0)'],
                ],
                // Cột danh sách theo mẫu nhập liệu: field => [tiêu đề, true = chỉ hiện mã]
                'list_columns' => [
                    'loai_ts_id' => ['Mã loại tài sản', true],
                    'ma_tai_san' => ['Mã tài sản'],
                    'ten_tai_san' => ['Tên tài sản'],
                    'ngay_mua' => ['Ngày mua'],
                    'so_luong' => ['Số lượng'],
                    'vi_tri_id' => ['Mã vị trí tài sản', true],
                    'la_tscd' => ['Là tài sản cố định'],
                    'dong_bo_amis' => ['Có đồng bộ sang Amis kế toán'],
                    'doi_tuong_su_dung' => ['Đối tượng sử dụng'],
                    'nhan_vien' => ['Mã nhân viên'],
                    'so_bien_ban' => ['Số biên bản'],
                    'ghi_chu' => ['Ghi chú'],
                ],
                'defaults' => ['trang_thai' => 'CHUA_SU_DUNG'],
                'children' => [
                    ['khau_hao_tai_san_iso', 'tai_san_id', 'khấu hao'],
                ],
                'row_links' => [
                    ['entity' => 'khau_hao', 'param' => 'tai_san_id', 'label' => 'Khấu hao', 'icon' => 'fa-chart-line'],
                ],
                'fields' => [
                    'ma_tai_san' => ['label' => 'Mã tài sản', 'type' => 'code', 'len' => 50, 'required' => true, 'unique' => true,
                        'placeholder' => 'VD: HTA.CCDC.BAN.00001', 'help' => 'Quy tắc: mã vị trí . mã nhóm . mã loại . số thứ tự'],
                    'ten_tai_san' => ['label' => 'Tên tài sản', 'type' => 'text', 'len' => 255, 'required' => true],
                    'don_vi_quan_ly_id' => ['label' => 'Đơn vị quản lý', 'type' => 'lookup', 'required' => true, 'filter' => true, 'lookup' => $donVi],
                    'nguoi_quan_ly' => ['label' => 'Người quản lý', 'type' => 'text', 'len' => 150, 'required' => true],
                    'loai_ts_id' => ['label' => 'Loại tài sản', 'type' => 'lookup', 'required' => true, 'filter' => true,
                        'lookup' => ['table' => 'loai_tai_san_iso', 'value' => 'id', 'code' => 'ma_loai_ts', 'label' => 'ten_loai_ts', 'extra' => ['cach_quan_ly']]],
                    'vi_tri_id' => ['label' => 'Vị trí tài sản', 'type' => 'lookup', 'required' => true, 'filter' => true,
                        'lookup' => ['table' => 'vi_tri_tai_san_iso', 'value' => 'id', 'code' => 'ma_vi_tri', 'label' => 'ten_vi_tri']],
                    'ncc_id' => ['label' => 'Nhà cung cấp', 'type' => 'lookup', 'filter' => true,
                        'lookup' => ['table' => 'nha_cung_cap_iso', 'value' => 'id', 'code' => 'ma_ncc', 'label' => 'ten_ncc']],
                    'ngay_mua' => ['label' => 'Ngày mua', 'type' => 'date', 'required' => true],
                    'so_luong' => ['label' => 'Số lượng', 'type' => 'decimal', 'default' => 1,
                        'help' => 'Loại tài sản quản lý theo mã: số lượng luôn bằng 1'],
                    'don_vi_tinh' => ['label' => 'Đơn vị tính', 'type' => 'text', 'len' => 30],
                    'don_gia' => ['label' => 'Đơn giá', 'type' => 'decimal'],
                    'thanh_tien' => ['label' => 'Thành tiền', 'type' => 'decimal', 'help' => 'Tự tính = số lượng × đơn giá khi có đơn giá'],
                    'la_tscd' => ['label' => 'Là tài sản cố định', 'type' => 'bool'],
                    'dong_bo_amis' => ['label' => 'Đồng bộ sang Amis kế toán', 'type' => 'bool'],
                    'so_serial' => ['label' => 'Số serial', 'type' => 'code', 'len' => 100],
                    'quy_cach' => ['label' => 'Quy cách tài sản', 'type' => 'text', 'len' => 500],
                    'nguon_goc' => ['label' => 'Nguồn gốc', 'type' => 'text', 'len' => 255],
                    'so_hop_dong' => ['label' => 'Số hợp đồng', 'type' => 'code', 'len' => 50],
                    'thoi_gian_bao_hanh' => ['label' => 'Thời gian bảo hành', 'type' => 'int', 'min' => 0],
                    'dvt_thoi_gian_bao_hanh' => ['label' => 'Đơn vị tính thời gian bảo hành', 'type' => 'select', 'options' => $dvtThoiGian],
                    'han_bao_hanh' => ['label' => 'Hạn bảo hành', 'type' => 'date'],
                    'dieu_kien_bao_hanh' => ['label' => 'Điều kiện bảo hành', 'type' => 'text', 'len' => 500],
                    'ghi_chu' => ['label' => 'Ghi chú', 'type' => 'text', 'len' => 500, 'filter' => true,
                        'filter_options' => ['TAISAN', 'CCDC_WAITING', '091']],
                    'doi_tuong_su_dung' => ['label' => 'Đối tượng sử dụng', 'type' => 'select', 'filter' => true,
                        'options' => ['PHONG_BAN' => 'Phòng ban', 'NHAN_VIEN' => 'Nhân viên'],
                        'help' => 'Để trống nếu tài sản chưa cấp phát'],
                    'nhan_vien' => ['label' => 'Nhân viên sử dụng', 'type' => 'text', 'len' => 150,
                        'help' => 'Bắt buộc khi đối tượng là Nhân viên'],
                    'phong_ban_id' => ['label' => 'Phòng ban sử dụng', 'type' => 'lookup', 'lookup' => $donVi,
                        'help' => 'Bắt buộc khi đối tượng là Phòng ban'],
                    'nguoi_dai_dien' => ['label' => 'Người đại diện', 'type' => 'text', 'len' => 150],
                    'ngay_cap_phat' => ['label' => 'Ngày cấp phát', 'type' => 'date'],
                    'so_bien_ban' => ['label' => 'Số biên bản', 'type' => 'code', 'len' => 50],
                    // Hệ thống tự đặt: có đối tượng sử dụng = đang sử dụng
                    'trang_thai' => ['label' => 'Trạng thái', 'type' => 'select', 'form' => false, 'filter' => true,
                        'options' => ['CHUA_SU_DUNG' => 'Chưa sử dụng', 'DANG_SU_DUNG' => 'Đang sử dụng']],
                ],
                'validate' => function (array &$data, ?array $existing, PDO $db): array {
                    $errors = [];
                    $stmt = $db->prepare('SELECT cach_quan_ly FROM loai_tai_san_iso WHERE id = ?');
                    $stmt->execute([$data['loai_ts_id'] ?? 0]);
                    $cachQuanLy = $stmt->fetchColumn();

                    if ($cachQuanLy === 'THEO_MA') {
                        $data['so_luong'] = 1;
                    } elseif ((float)($data['so_luong'] ?? 0) <= 0) {
                        $errors[] = 'Số lượng phải lớn hơn 0';
                    }
                    if ($data['don_gia'] !== null && (float)($data['so_luong'] ?? 0) > 0) {
                        $data['thanh_tien'] = round((float)$data['so_luong'] * (float)$data['don_gia'], 2);
                    }
                    if (($data['thoi_gian_bao_hanh'] ?? null) !== null && empty($data['dvt_thoi_gian_bao_hanh'])) {
                        $errors[] = 'Chọn đơn vị tính thời gian bảo hành';
                    }

                    $doiTuong = $data['doi_tuong_su_dung'] ?? null;
                    if ($doiTuong === 'NHAN_VIEN') {
                        $data['phong_ban_id'] = null;
                        if (empty($data['nhan_vien'])) {
                            $errors[] = 'Chọn nhân viên sử dụng';
                        }
                    } elseif ($doiTuong === 'PHONG_BAN') {
                        $data['nhan_vien'] = null;
                        if (empty($data['phong_ban_id'])) {
                            $errors[] = 'Chọn phòng ban sử dụng';
                        }
                    }
                    if ($doiTuong !== null) {
                        if (empty($data['ngay_cap_phat'])) {
                            $errors[] = 'Ngày cấp phát không được để trống';
                        }
                        if (empty($data['so_bien_ban'])) {
                            $errors[] = 'Số biên bản không được để trống';
                        }
                    } else {
                        foreach (['nhan_vien', 'phong_ban_id', 'nguoi_dai_dien', 'ngay_cap_phat', 'so_bien_ban'] as $column) {
                            if (!empty($data[$column])) {
                                $errors[] = 'Chọn đối tượng sử dụng hoặc xóa thông tin cấp phát';
                                break;
                            }
                        }
                    }
                    $data['trang_thai'] = $doiTuong !== null ? 'DANG_SU_DUNG' : 'CHUA_SU_DUNG';
                    return $errors;
                },
                'suggest_code' => function (PDO $db, array $query): string {
                    return taiSanSuggestCode($db, (int)($query['vi_tri_id'] ?? 0), (int)($query['loai_ts_id'] ?? 0));
                },
                'js' => <<<'JS'
(function () {
    var loai = document.getElementById('f_loai_ts_id'), soLuong = document.getElementById('f_so_luong');
    var donGia = document.getElementById('f_don_gia'), thanhTien = document.getElementById('f_thanh_tien');
    function syncSoLuong() {
        var opt = loai && loai.options[loai.selectedIndex];
        var theoMa = opt && opt.dataset.cach_quan_ly === 'THEO_MA';
        if (theoMa) { soLuong.value = 1; }
        soLuong.readOnly = !!theoMa;
    }
    function syncThanhTien() {
        if (donGia.value !== '' && soLuong.value !== '') {
            thanhTien.value = (Math.round(parseFloat(soLuong.value) * parseFloat(donGia.value) * 100) / 100).toString();
        }
    }
    if (loai && soLuong) { loai.addEventListener('change', function () { syncSoLuong(); syncThanhTien(); }); syncSoLuong(); }
    if (donGia && soLuong && thanhTien) {
        donGia.addEventListener('input', syncThanhTien);
        soLuong.addEventListener('input', syncThanhTien);
    }
    var doiTuong = document.getElementById('f_doi_tuong_su_dung');
    var nhanVien = document.getElementById('row_nhan_vien'), phongBan = document.getElementById('row_phong_ban_id');
    function syncDoiTuong() {
        nhanVien.classList.toggle('hidden', doiTuong.value === 'PHONG_BAN');
        phongBan.classList.toggle('hidden', doiTuong.value === 'NHAN_VIEN');
    }
    if (doiTuong && nhanVien && phongBan) { doiTuong.addEventListener('change', syncDoiTuong); syncDoiTuong(); }
    var btn = document.getElementById('btnSuggestCode'), code = document.getElementById('f_ma_tai_san');
    if (btn && code) {
        btn.addEventListener('click', function () {
            var viTri = document.getElementById('f_vi_tri_id').value, loaiId = loai.value;
            if (!viTri || !loaiId) { alert('Chọn vị trí và loại tài sản trước'); return; }
            fetch(btn.dataset.url + '&vi_tri_id=' + encodeURIComponent(viTri) + '&loai_ts_id=' + encodeURIComponent(loaiId))
                .then(function (r) { return r.json(); })
                .then(function (d) { if (d.code) { code.value = d.code; } else { alert('Không tạo được mã gợi ý'); } });
        });
    }
})();
JS,
            ],

            'khau_hao' => [
                'title' => 'Khấu hao / phân bổ tài sản', 'icon' => 'fa-chart-line', 'perm' => 'taisan_khau_hao',
                'table' => 'khau_hao_tai_san_iso', 'order' => 't.id DESC',
                'search' => ['tai_san_id.ma_tai_san', 'tai_san_id.ten_tai_san'],
                'fields' => [
                    'tai_san_id' => ['label' => 'Tài sản', 'type' => 'lookup', 'required' => true, 'list' => true, 'filter' => true,
                        'lookup' => ['table' => 'tai_san_iso', 'value' => 'id', 'code' => 'ma_tai_san', 'label' => 'ten_tai_san']],
                    'gia_tri_tinh_khau_hao' => ['label' => 'Giá trị tính khấu hao/phân bổ', 'type' => 'decimal', 'list' => true],
                    'thoi_gian_khau_hao' => ['label' => 'Thời gian khấu hao/phân bổ', 'type' => 'int', 'min' => 0, 'list' => true],
                    'dvt_thoi_gian_khau_hao' => ['label' => 'Đơn vị tính thời gian', 'type' => 'select', 'options' => $dvtThoiGian, 'list' => true],
                    'ngay_bat_dau_khau_hao' => ['label' => 'Ngày bắt đầu khấu hao/phân bổ', 'type' => 'date', 'list' => true],
                    'thoi_gian_con_lai' => ['label' => 'Thời gian còn lại', 'type' => 'int', 'min' => 0],
                    'khau_hao_luy_ke' => ['label' => 'Khấu hao/phân bổ lũy kế', 'type' => 'decimal'],
                    'gia_tri_con_lai' => ['label' => 'Giá trị còn lại', 'type' => 'decimal', 'list' => true,
                        'help' => 'Để trống sẽ tự tính = giá trị tính khấu hao − lũy kế'],
                ],
                'validate' => function (array &$data, ?array $existing, PDO $db): array {
                    if ($data['gia_tri_con_lai'] === null && $data['gia_tri_tinh_khau_hao'] !== null) {
                        $data['gia_tri_con_lai'] = round((float)$data['gia_tri_tinh_khau_hao'] - (float)($data['khau_hao_luy_ke'] ?? 0), 2);
                    }
                    return [];
                },
            ],

            'loai_ts' => [
                'title' => 'Loại tài sản', 'icon' => 'fa-tags', 'perm' => 'taisan_loai_ts',
                'table' => 'loai_tai_san_iso', 'order' => 't.ma_loai_ts ASC',
                'search' => ['ma_loai_ts', 'ten_loai_ts'],
                'children' => [['tai_san_iso', 'loai_ts_id', 'tài sản']],
                'fields' => [
                    'ma_loai_ts' => ['label' => 'Mã loại tài sản', 'type' => 'code', 'len' => 50, 'required' => true, 'unique' => true, 'list' => true, 'placeholder' => 'VD: XT'],
                    'ten_loai_ts' => ['label' => 'Tên loại tài sản', 'type' => 'text', 'len' => 255, 'required' => true, 'list' => true, 'placeholder' => 'VD: Xe tải'],
                    'nhom_ts_id' => ['label' => 'Thuộc nhóm tài sản', 'type' => 'lookup', 'required' => true, 'list' => true, 'filter' => true,
                        'lookup' => ['table' => 'nhom_tai_san_iso', 'value' => 'id', 'code' => 'ma_nhom_ts', 'label' => 'ten_nhom_ts']],
                    'cach_quan_ly' => ['label' => 'Cách quản lý', 'type' => 'select', 'required' => true, 'list' => true,
                        'options' => ['THEO_MA' => 'Theo mã', 'THEO_SO_LUONG' => 'Theo số lượng']],
                    'bao_hanh' => ['label' => 'Bảo hành', 'type' => 'select', 'list' => true,
                        'options' => ['CO_BAO_HANH' => 'Có bảo hành', 'KHONG_BAO_HANH' => 'Không bảo hành'],
                        'help' => 'Chỉ điền khi quản lý theo số lượng'],
                    'ghi_chu' => ['label' => 'Ghi chú', 'type' => 'text', 'len' => 500],
                ],
                'validate' => function (array &$data, ?array $existing, PDO $db): array {
                    if (($data['cach_quan_ly'] ?? '') === 'THEO_MA') {
                        $data['bao_hanh'] = null;
                    } elseif (($data['cach_quan_ly'] ?? '') === 'THEO_SO_LUONG' && empty($data['bao_hanh'])) {
                        return ['Loại tài sản quản lý theo số lượng phải chọn Bảo hành'];
                    }
                    return [];
                },
                'js' => <<<'JS'
(function () {
    var cach = document.getElementById('f_cach_quan_ly'), row = document.getElementById('row_bao_hanh');
    var select = document.getElementById('f_bao_hanh');
    function sync() {
        var theoMa = cach.value === 'THEO_MA';
        row.classList.toggle('hidden', theoMa);
        if (theoMa) { select.value = ''; }
    }
    if (cach && row && select) { cach.addEventListener('change', sync); sync(); }
})();
JS,
            ],

            'nhom_ts' => [
                'title' => 'Nhóm tài sản', 'icon' => 'fa-layer-group', 'perm' => 'taisan_nhom_ts',
                'table' => 'nhom_tai_san_iso', 'order' => 't.ma_nhom_ts ASC',
                'search' => ['ma_nhom_ts', 'ten_nhom_ts'],
                'children' => [['nhom_tai_san_iso', 'nhom_cha_id', 'nhóm con'], ['loai_tai_san_iso', 'nhom_ts_id', 'loại tài sản']],
                'fields' => [
                    'ma_nhom_ts' => ['label' => 'Mã nhóm tài sản', 'type' => 'code', 'len' => 50, 'required' => true, 'unique' => true, 'list' => true],
                    'ten_nhom_ts' => ['label' => 'Tên nhóm tài sản', 'type' => 'text', 'len' => 255, 'required' => true, 'list' => true],
                    'nhom_cha_id' => ['label' => 'Thuộc nhóm tài sản (cha)', 'type' => 'lookup', 'tree' => true, 'list' => true,
                        'lookup' => ['table' => 'nhom_tai_san_iso', 'value' => 'id', 'code' => 'ma_nhom_ts', 'label' => 'ten_nhom_ts']],
                ],
            ],

            'vi_tri' => [
                'title' => 'Vị trí tài sản', 'icon' => 'fa-map-marker-alt', 'perm' => 'taisan_vi_tri',
                'table' => 'vi_tri_tai_san_iso', 'order' => 't.ma_vi_tri ASC',
                'search' => ['ma_vi_tri', 'ten_vi_tri'],
                'children' => [['vi_tri_tai_san_iso', 'vi_tri_cha_id', 'vị trí con'], ['tai_san_iso', 'vi_tri_id', 'tài sản']],
                'fields' => [
                    'ma_vi_tri' => ['label' => 'Mã vị trí', 'type' => 'code', 'len' => 50, 'required' => true, 'unique' => true, 'list' => true],
                    'ten_vi_tri' => ['label' => 'Tên vị trí', 'type' => 'text', 'len' => 255, 'required' => true, 'list' => true],
                    'quan_ly' => ['label' => 'Quản lý', 'type' => 'select', 'required' => true, 'list' => true,
                        'options' => ['TAT_CA' => 'Tất cả', 'VAT_TU' => 'Vật tư', 'TAI_SAN' => 'Tài sản']],
                    'vi_tri_cha_id' => ['label' => 'Thuộc vị trí (cha)', 'type' => 'lookup', 'tree' => true, 'list' => true,
                        'lookup' => ['table' => 'vi_tri_tai_san_iso', 'value' => 'id', 'code' => 'ma_vi_tri', 'label' => 'ten_vi_tri']],
                    'don_vi_quan_ly_id' => ['label' => 'Đơn vị / phòng ban quản lý', 'type' => 'lookup', 'required' => true, 'list' => true, 'filter' => true, 'lookup' => $donVi],
                    'ghi_chu' => ['label' => 'Ghi chú', 'type' => 'text', 'len' => 500],
                ],
            ],

            'ncc' => [
                'title' => 'Nhà cung cấp', 'icon' => 'fa-truck', 'perm' => 'taisan_ncc',
                'table' => 'nha_cung_cap_iso', 'order' => 't.ma_ncc ASC',
                'search' => ['ma_ncc', 'ten_ncc', 'ma_so_thue', 'dien_thoai', 'email'],
                'children' => [['tai_san_iso', 'ncc_id', 'tài sản']],
                'row_links' => [['entity' => 'lien_he_ncc', 'param' => 'ncc_id', 'label' => 'Người liên hệ', 'icon' => 'fa-address-book']],
                'fields' => [
                    'ma_ncc' => ['label' => 'Mã NCC', 'type' => 'code', 'len' => 50, 'required' => true, 'unique' => true, 'list' => true],
                    'ten_ncc' => ['label' => 'Tên NCC', 'type' => 'text', 'len' => 255, 'required' => true, 'list' => true],
                    'nhom_ncc_id' => ['label' => 'Nhóm NCC', 'type' => 'lookup', 'list' => true, 'filter' => true,
                        'lookup' => ['table' => 'nhom_ncc_iso', 'value' => 'id', 'code' => 'ma_nhom_ncc', 'label' => 'ten_nhom_ncc']],
                    'dia_chi' => ['label' => 'Địa chỉ', 'type' => 'text', 'len' => 500],
                    'ma_so_thue' => ['label' => 'Mã số thuế', 'type' => 'code', 'len' => 20, 'list' => true],
                    'dien_thoai' => ['label' => 'Điện thoại', 'type' => 'code', 'len' => 30, 'list' => true],
                    'fax' => ['label' => 'Fax', 'type' => 'code', 'len' => 30],
                    'email' => ['label' => 'Email', 'type' => 'code', 'len' => 150, 'format' => 'email', 'list' => true],
                    'website' => ['label' => 'Website', 'type' => 'code', 'len' => 200],
                    'tk_ngan_hang' => ['label' => 'Tài khoản ngân hàng', 'type' => 'code', 'len' => 50],
                    'mo_tai' => ['label' => 'Mở tại (ngân hàng)', 'type' => 'text', 'len' => 255],
                    'ghi_chu' => ['label' => 'Ghi chú', 'type' => 'text', 'len' => 500],
                ],
            ],

            'lien_he_ncc' => [
                'title' => 'Người liên hệ của NCC', 'icon' => 'fa-address-book', 'perm' => 'taisan_ncc', 'menu' => false,
                'table' => 'lien_he_ncc_iso', 'order' => 't.id ASC',
                'search' => ['ho_ten', 'dt_di_dong', 'email'],
                'fields' => [
                    'ncc_id' => ['label' => 'Thuộc NCC', 'type' => 'lookup', 'required' => true, 'list' => true, 'filter' => true,
                        'lookup' => ['table' => 'nha_cung_cap_iso', 'value' => 'id', 'code' => 'ma_ncc', 'label' => 'ten_ncc']],
                    'ho_ten' => ['label' => 'Họ và tên', 'type' => 'text', 'len' => 150, 'list' => true],
                    'xung_ho' => ['label' => 'Xưng hô', 'type' => 'text', 'len' => 20],
                    'chuc_danh' => ['label' => 'Chức danh', 'type' => 'text', 'len' => 100, 'list' => true],
                    'dt_nha_rieng' => ['label' => 'ĐT nhà riêng', 'type' => 'code', 'len' => 30],
                    'dt_di_dong' => ['label' => 'ĐT di động', 'type' => 'code', 'len' => 30, 'list' => true],
                    'dt_co_quan' => ['label' => 'ĐT cơ quan', 'type' => 'code', 'len' => 30],
                    'email' => ['label' => 'Email', 'type' => 'code', 'len' => 150, 'format' => 'email', 'list' => true],
                    'dia_chi' => ['label' => 'Địa chỉ', 'type' => 'text', 'len' => 500],
                    'so_cmnd_tcc' => ['label' => 'Số CMND/TCC', 'type' => 'code', 'len' => 30],
                    'ngay_cap' => ['label' => 'Ngày cấp', 'type' => 'date'],
                    'noi_cap' => ['label' => 'Nơi cấp', 'type' => 'text', 'len' => 150],
                ],
            ],

            'nhom_ncc' => [
                'title' => 'Nhóm nhà cung cấp', 'icon' => 'fa-people-group', 'perm' => 'taisan_nhom_ncc',
                'table' => 'nhom_ncc_iso', 'order' => 't.ma_nhom_ncc ASC',
                'search' => ['ma_nhom_ncc', 'ten_nhom_ncc'],
                'children' => [['nha_cung_cap_iso', 'nhom_ncc_id', 'nhà cung cấp']],
                'fields' => [
                    'ma_nhom_ncc' => ['label' => 'Mã nhóm NCC', 'type' => 'code', 'len' => 50, 'required' => true, 'unique' => true, 'list' => true],
                    'ten_nhom_ncc' => ['label' => 'Tên nhóm NCC', 'type' => 'text', 'len' => 255, 'required' => true, 'list' => true],
                ],
            ],
        ];

        return $entities;
    }
}

if (!function_exists('taiSanPermissionGroups')) {
    /** Quyền theo từng trang: <perm>.view/create/edit/delete (perm => tên trang) */
    function taiSanPermissionGroups(): array
    {
        $groups = [];
        foreach (taiSanEntities() as $entity) {
            if (($entity['permission_group'] ?? true) === false) {
                continue;
            }
            if (isset($groups[$entity['perm']])) {
                continue;
            }
            $groups[$entity['perm']] = $entity['title'];
        }
        return $groups;
    }
}

if (!function_exists('taiSanMenuItems')) {
    /** Các trang được xem ở menu "Quản lý tài sản". */
    function taiSanMenuItems(): array
    {
        $items = [];
        foreach (taiSanEntities() as $slug => $entity) {
            if (($entity['menu'] ?? true) && taiSanCan($entity['perm'] . '.view')) {
                $items[$slug] = $entity;
            }
        }
        return $items;
    }
}
