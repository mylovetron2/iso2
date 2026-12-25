-- Bảng tạm lưu kế hoạch bảo dưỡng và hiệu chuẩn/kiểm định của các bộ phận.
-- Giữ tên thiết bị như file gốc; liên kết với danh mục chính sau qua kh_tam_may.

CREATE TABLE IF NOT EXISTS kh_tam_file (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    loai        ENUM('BDDK','HCKD') NOT NULL,
    nam         SMALLINT UNSIGNED NOT NULL,
    don_vi      VARCHAR(50) NOT NULL,
    phien_ban   SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    trang_thai  ENUM('nhap','da_trinh_ky','huy') NOT NULL DEFAULT 'nhap',
    ten_file    VARCHAR(255) NOT NULL,
    nguoi_nhap  VARCHAR(100) NULL,
    ngay_nhap   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_kh_tam_file (loai, nam, don_vi, phien_ban)
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_general_ci;

CREATE TABLE IF NOT EXISTS kh_tam_may (
    id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    don_vi       VARCHAR(50) NOT NULL,
    ten_chuan    VARCHAR(500) NOT NULL,
    so_may       VARCHAR(255) NULL,
    thietbi_stt  INT UNSIGNED NULL,   -- thietbi_iso.stt
    hckd_stt     INT UNSIGNED NULL,   -- thietbihckd_iso.stt
    PRIMARY KEY (id),
    UNIQUE KEY uq_kh_tam_may_bd (thietbi_stt),
    UNIQUE KEY uq_kh_tam_may_hc (hckd_stt),
    KEY idx_kh_tam_may_so (so_may)
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_general_ci;

CREATE TABLE IF NOT EXISTS kh_tam_baoduong (
    id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    file_id      INT UNSIGNED NOT NULL,
    dong_excel   INT UNSIGNED NOT NULL,
    nhom         VARCHAR(255) NULL,
    stt          VARCHAR(20)  NULL,
    ten_thietbi  VARCHAR(500) NOT NULL,
    so_may       VARCHAR(255) NULL,
    nam_sx       VARCHAR(32)  NULL,
    donvi_chinh  VARCHAR(255) NULL,
    donvi_phu    VARCHAR(255) NULL,
    qui_1        VARCHAR(50)  NULL,
    qui_2        VARCHAR(50)  NULL,
    qui_3        VARCHAR(50)  NULL,
    qui_4        VARCHAR(50)  NULL,
    ghi_chu      TEXT NULL,
    may_id       INT UNSIGNED NULL,
    PRIMARY KEY (id),
    KEY idx_kh_bd_file (file_id, dong_excel),
    KEY idx_kh_bd_so (so_may),
    KEY idx_kh_bd_may (may_id),
    CONSTRAINT fk_kh_bd_file FOREIGN KEY (file_id) REFERENCES kh_tam_file (id) ON DELETE CASCADE,
    CONSTRAINT fk_kh_bd_may  FOREIGN KEY (may_id)  REFERENCES kh_tam_may (id)  ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_general_ci;

CREATE TABLE IF NOT EXISTS kh_tam_hieuchuan (
    id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
    file_id        INT UNSIGNED NOT NULL,
    dong_excel     INT UNSIGNED NOT NULL,
    nhom           VARCHAR(255) NULL,
    stt            VARCHAR(20)  NULL,
    ten_thietbi    VARCHAR(500) NOT NULL,
    ky_hieu        VARCHAR(255) NULL,
    so_may         VARCHAR(255) NULL,
    hang_sx        VARCHAR(255) NULL,
    noi_thuc_hien  VARCHAR(255) NULL,
    t1  TINYINT(1) NOT NULL DEFAULT 0, t2  TINYINT(1) NOT NULL DEFAULT 0,
    t3  TINYINT(1) NOT NULL DEFAULT 0, t4  TINYINT(1) NOT NULL DEFAULT 0,
    t5  TINYINT(1) NOT NULL DEFAULT 0, t6  TINYINT(1) NOT NULL DEFAULT 0,
    t7  TINYINT(1) NOT NULL DEFAULT 0, t8  TINYINT(1) NOT NULL DEFAULT 0,
    t9  TINYINT(1) NOT NULL DEFAULT 0, t10 TINYINT(1) NOT NULL DEFAULT 0,
    t11 TINYINT(1) NOT NULL DEFAULT 0, t12 TINYINT(1) NOT NULL DEFAULT 0,
    chu_so_huu     VARCHAR(100) NULL,
    ghi_chu        TEXT NULL,
    may_id         INT UNSIGNED NULL,
    PRIMARY KEY (id),
    KEY idx_kh_hc_file (file_id, dong_excel),
    KEY idx_kh_hc_so (so_may),
    KEY idx_kh_hc_may (may_id),
    CONSTRAINT fk_kh_hc_file FOREIGN KEY (file_id) REFERENCES kh_tam_file (id) ON DELETE CASCADE,
    CONSTRAINT fk_kh_hc_may  FOREIGN KEY (may_id)  REFERENCES kh_tam_may (id)  ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_general_ci;
