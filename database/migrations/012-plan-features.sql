SET NAMES utf8mb4;
-- Teks ciri pelan lalai diperbetul: semua pelan mendapat semua modul teras (termasuk POS & laporan) — pelan hanya
-- berbeza harga & had. Teks lama "POS kaunter" / "Laporan penuh" pada Pro mengelirukan (arahan pengguna 20 Dis 2026).
-- Hanya mengubah teks yang masih sama seperti seed asal — ciri yang telah disunting owner tidak disentuh.
-- Pemasangan baharu: seed.sql sudah mengandungi nilai ini.
--   mysql --default-character-set=utf8mb4 -u koperasi_user -p koperasi_saas < database/migrations/012-plan-features.sql

UPDATE plans SET features_json = '["Semua modul teras termasuk","Sesuai untuk 1–2 sekolah"]'
 WHERE code = 'ASAS' AND features_json = '["Store ibu bapa","Kit sekolah","Serah barang"]';
UPDATE plans SET features_json = '["Semua dalam Asas","Had lebih tinggi untuk vendor yang berkembang"]'
 WHERE code = 'PRO' AND features_json = '["Semua dalam Asas","POS kaunter","Laporan penuh"]';
UPDATE plans SET features_json = '["Semua dalam Pro","Koperasi, produk & kakitangan tanpa had","Sokongan keutamaan"]'
 WHERE code = 'PREMIUM' AND features_json = '["Semua dalam Pro","Koperasi tanpa had","Sokongan keutamaan"]';
