CREATE TABLE IF NOT EXISTS canh_bao_kehoach_caidat_iso (
    bo_phan VARCHAR(150) NOT NULL,
    so_ngay INT UNSIGNED NOT NULL DEFAULT 30,
    PRIMARY KEY (bo_phan)
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_general_ci;
