-- Chạy một lần sau 20261224_create_kh_tam.sql.
-- Giữ màu gốc của từng ô quý, kể cả khi ô không có chữ.
ALTER TABLE kh_tam_baoduong
    ADD COLUMN mau_qui_1 CHAR(6) NULL AFTER qui_4,
    ADD COLUMN mau_qui_2 CHAR(6) NULL AFTER mau_qui_1,
    ADD COLUMN mau_qui_3 CHAR(6) NULL AFTER mau_qui_2,
    ADD COLUMN mau_qui_4 CHAR(6) NULL AFTER mau_qui_3;
