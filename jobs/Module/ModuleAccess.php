<?php
// Akses modul per koperasi (PELAN 5.3, W8). Modul dibuka jika:
//   (a) TERMASUK dalam pelan langganan semasa vendor (plan_modules — owner tanda di owner/plans.php), ATAU
//   (b) dilanggan sebagai add-on untuk koperasi itu (cooperative_modules `active` yang belum tamat).
// Modul katalog yang dimatikan owner (modules.is_active = 0) tertutup untuk semua.
// Diletak dalam jobs/ (bukan core/) kerana ia membaca DB — sama seperti PlanLimit. Setiap endpoint modul memanggil require().
//
//   ModuleAccess::has($vendorId, $cooperativeId, 'news')       → bool
//   ModuleAccess::require($vendorId, $cooperativeId, 'news')   → 403 { module_locked: true } jika tiada akses
//   ModuleAccess::requireVendor($vendorId, 'suppliers')        → modul peringkat vendor (pembekal dikongsi semua koperasi)
class ModuleAccess
{
    // Kod modul aktif koperasi (ikut susunan katalog)
    public static function codes($vendorId, $cooperativeId)
    {
        $rows = Database::fetchAll(
            "SELECT m.code FROM modules m
              WHERE m.is_active = 1
                AND (m.id IN (SELECT cm.module_id FROM cooperative_modules cm
                               WHERE cm.vendor_id = ? AND cm.cooperative_id = ? AND cm.status = 'active'
                                 AND (cm.ends_at IS NULL OR cm.ends_at >= CURDATE()))
                     OR m.id IN (" . self::PLAN_MODULES_SQL . "))
              ORDER BY m.sort_order, m.id",
            [(int) $vendorId, (int) $cooperativeId, (int) $vendorId]
        );
        return array_column($rows, 'code');
    }

    public static function has($vendorId, $cooperativeId, $code)
    {
        return in_array((string) $code, self::codes($vendorId, $cooperativeId), true);
    }

    public static function require($vendorId, $cooperativeId, $code)
    {
        if (!self::has($vendorId, $cooperativeId, $code)) {
            self::locked();
        }
    }

    // Kod modul yang termasuk dalam pelan semasa vendor
    public static function planCodes($vendorId)
    {
        $rows = Database::fetchAll(
            "SELECT m.code FROM modules m WHERE m.is_active = 1 AND m.id IN (" . self::PLAN_MODULES_SQL . ") ORDER BY m.sort_order, m.id",
            [(int) $vendorId]
        );
        return array_column($rows, 'code');
    }

    // Modul peringkat vendor: termasuk dalam pelan, atau dilanggan oleh mana-mana koperasi vendor
    public static function vendorHas($vendorId, $code)
    {
        if (in_array((string) $code, self::planCodes($vendorId), true)) {
            return true;
        }
        return (bool) Database::fetchValue(
            "SELECT 1 FROM cooperative_modules cm JOIN modules m ON m.id = cm.module_id
              WHERE cm.vendor_id = ? AND m.code = ? AND m.is_active = 1 AND cm.status = 'active'
                AND (cm.ends_at IS NULL OR cm.ends_at >= CURDATE()) LIMIT 1",
            [(int) $vendorId, (string) $code]
        );
    }

    public static function requireVendor($vendorId, $code)
    {
        if (!self::vendorHas($vendorId, $code)) {
            self::locked();
        }
    }

    // ID modul yang termasuk dalam satu pelan (bil pembaharuan: add-on yang kini termasuk dalam pelan tidak dicaj)
    public static function planModuleIds($planId)
    {
        return array_map('intval', array_column(
            Database::fetchAll("SELECT module_id FROM plan_modules WHERE plan_id = ?", [(int) $planId]), 'module_id'));
    }

    // Modul pelan langganan semasa (status hidup terbaharu — sama seperti Subscriptions::LIVE_STATUSES) — satu parameter: vendor_id
    const PLAN_MODULES_SQL = "SELECT pm.module_id FROM plan_modules pm
                               WHERE pm.plan_id = (SELECT s.plan_id FROM subscriptions s
                                                    WHERE s.vendor_id = ? AND s.status IN ('trial', 'active', 'past_due', 'suspended')
                                                    ORDER BY s.id DESC LIMIT 1)";

    private static function locked()
    {
        throw new ValidationException(t('addon.module_locked'), [], 403, ['module_locked' => true]);
    }
}
