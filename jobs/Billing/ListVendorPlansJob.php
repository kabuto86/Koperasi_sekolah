<?php
// Pelan aktif untuk modal "Tukar pelan" (PELAN 18.10 vendor/subscription/plans).
class ListVendorPlansJob
{
    private $vendorId;

    public function __construct($vendorId)
    {
        $this->vendorId = (int) $vendorId;
    }

    public function run()
    {
        $subscription = Subscriptions::current($this->vendorId);
        $plans = Database::fetchAll("SELECT * FROM plans WHERE is_active = 1 ORDER BY sort_order, id");
        return [
            'current_plan_id' => $subscription ? (int) $subscription['plan_id'] : null,
            'billing_cycle'   => $subscription ? $subscription['billing_cycle'] : 'monthly',
            'plans'           => array_map([Subscriptions::class, 'planShape'], $plans),
            'addons'          => $this->addons(),
        ];
    }

    // Modul add-on aktif untuk jadual perbandingan — tidak termasuk dalam mana-mana pelan, harga per koperasi
    private function addons()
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
