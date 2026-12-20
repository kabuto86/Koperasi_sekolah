SET NAMES utf8mb4;
-- W8 (arahan pengguna 20 Dis 2026): owner memilih modul yang termasuk dalam setiap pelan. POS kaunter, Pembekal & PO dan
-- Promosi kini modul (jadual modules) — termasuk dalam pelan (plan_modules) ATAU dilanggan sebagai add-on per koperasi.
-- Pemasangan sedia ada: ketiga-tiga modul dimasukkan ke SEMUA pelan supaya tiada vendor hilang akses; owner ubah kemudian
-- di owner/plans.php. Pemasangan baharu: schema.sql + seed.sql sudah mengandungi semua ini (pembahagian bertingkat).
--   mysql --default-character-set=utf8mb4 -u koperasi_user -p koperasi_saas < database/migrations/013-plan-modules.sql

CREATE TABLE IF NOT EXISTS plan_modules (
    plan_id     INT UNSIGNED NOT NULL,
    module_id   INT UNSIGNED NOT NULL,
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (plan_id, module_id),
    KEY idx_plan_modules_module (module_id),
    CONSTRAINT fk_plan_modules_plan FOREIGN KEY (plan_id) REFERENCES plans (id) ON DELETE CASCADE,
    CONSTRAINT fk_plan_modules_module FOREIGN KEY (module_id) REFERENCES modules (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO modules (code, name_key, description_key, price_monthly, price_yearly, is_core, is_active, sort_order) VALUES
('pos',        'module.pos',        'module.pos.description',        2500, 25000, 0, 1, 9),
('suppliers',  'module.suppliers',  'module.suppliers.description',  1000, 10000, 0, 1, 10),
('promotions', 'module.promotions', 'module.promotions.description', 1000, 10000, 0, 1, 11);

INSERT IGNORE INTO plan_modules (plan_id, module_id)
SELECT p.id, m.id FROM plans p CROSS JOIN modules m WHERE m.code IN ('pos', 'suppliers', 'promotions');
