<?php
// Modul yang termasuk dalam pelan (W8, jadual plan_modules). Owner menanda modul di owner/plans.php;
// modul yang tidak ditanda dijual sebagai add-on per koperasi. Akses sebenar: ModuleAccess.
class PlanModules
{
    // Kod modul (susunan katalog) yang termasuk dalam satu pelan
    public static function codes($planId)
    {
        $rows = Database::fetchAll(
            "SELECT m.code FROM plan_modules pm JOIN modules m ON m.id = pm.module_id WHERE pm.plan_id = ? ORDER BY m.sort_order, m.id",
            [(int) $planId]
        );
        return array_column($rows, 'code');
    }

    // Ganti senarai modul pelan. Kod yang tiada dalam katalog modules → ralat medan module_codes.
    // Dipanggil dalam transaksi SavePlanJob.
    public static function replace($planId, array $codes)
    {
        $codes = array_values(array_unique(array_map('strval', $codes)));
        $ids = [];
        if (count($codes) > 0) {
            $rows = Database::fetchAll(
                "SELECT id, code FROM modules WHERE code IN (" . implode(',', array_fill(0, count($codes), '?')) . ")",
                $codes
            );
            if (count($rows) !== count($codes)) {
                throw new ValidationException(t('error.check_form'), ['module_codes' => t('error.invalid')]);
            }
            $ids = array_map('intval', array_column($rows, 'id'));
        }
        Database::execute("DELETE FROM plan_modules WHERE plan_id = ?", [(int) $planId]);
        foreach ($ids as $moduleId) {
            Database::execute("INSERT INTO plan_modules (plan_id, module_id) VALUES (?, ?)", [(int) $planId, $moduleId]);
        }
    }

    // Semua modul aktif katalog (jadual perbandingan): kod, nama 4 bahasa, harga add-on per koperasi
    public static function catalog()
    {
        $rows = Database::fetchAll(
            "SELECT code, name_key, price_monthly, price_yearly FROM modules WHERE is_active = 1 AND is_core = 0 ORDER BY sort_order, id"
        );
        $names = TranslationValues::many(array_column($rows, 'name_key'));
        return array_map(function ($row) use ($names) {
            return [
                'code'          => $row['code'],
                'names'         => $names[$row['name_key']],
                'price_monthly' => (int) $row['price_monthly'],
                'price_yearly'  => (int) $row['price_yearly'],
            ];
        }, $rows);
    }
}
