CREATE TABLE IF NOT EXISTS import_temp_bddk (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    stt INT UNSIGNED NULL,
    ten_thietbi VARCHAR(500) NOT NULL,
    so_serial VARCHAR(255) NULL,
    nam_sx VARCHAR(32) NULL,
    donvi_lam_chinh VARCHAR(255) NULL,
    donvi_lam_phu VARCHAR(255) NULL,
    qui_1 VARCHAR(50) NULL,
    qui_2 VARCHAR(50) NULL,
    qui_3 VARCHAR(50) NULL,
    qui_4 VARCHAR(50) NULL,
    ghi_chu TEXT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_import_temp_bddk_serial (so_serial)
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_general_ci;
