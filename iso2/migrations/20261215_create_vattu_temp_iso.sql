-- Bảng tạm chứa vật tư import từ Excel; mã và tên loại được lấy từ các dòng tiêu đề nhóm.
-- Mỗi dòng vật tư lưu lại loại tương ứng, ví dụ 152100-NL,VL hoặc 152200-NL,VL.
-- Khai báo latin1 theo quy ước kết nối hiện tại của ứng dụng.

CREATE TABLE IF NOT EXISTS vattu_temp_iso (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    stt_excel INT NULL,
    ma_loai VARCHAR(150) NULL,
    ten_loai VARCHAR(765) NULL,
    mavattu VARCHAR(150) NULL,
    tenvattu VARCHAR(765) NULL,
    soluong DECIMAL(18,2) NULL,
    giatri DECIMAL(18,2) NULL,
    macu VARCHAR(150) NULL,
    cnc DECIMAL(18,2) NULL,
    nga DECIMAL(18,2) NULL,
    ktkt DECIMAL(18,2) NULL,
    thu_via DECIMAL(18,2) NULL,
    xuong DECIMAL(18,2) NULL,
    muc_dich_sd VARCHAR(1500) NULL,
    ton DECIMAL(18,2) NULL,
    nguoi_quan_ly_sd VARCHAR(450) NULL,
    ghi_chu VARCHAR(1500) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_vattu_temp_ma_loai (ma_loai),
    KEY idx_vattu_temp_mavattu (mavattu)
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_general_ci;
