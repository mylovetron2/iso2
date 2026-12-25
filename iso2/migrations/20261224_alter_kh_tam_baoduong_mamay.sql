-- Chạy một lần sau 20261224_create_kh_tam.sql.
-- Lưu Mã máy nhập/sửa trên trang kehoachbaoduong2027.php (file Excel không có cột này).
ALTER TABLE kh_tam_baoduong
    ADD COLUMN ma_may VARCHAR(255) NULL AFTER so_may;
