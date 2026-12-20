<?php
// Semakan W8 — modul ikut pelan (owner pilih): jadual plan_modules, modul baharu pos / suppliers / promotions,
// ModuleAccess = pelan semasa ATAU add-on koperasi, kawalan endpoint POS / Promosi / PO / Pembekal, Promotions::active tanpa modul,
// kedai modul status `included` (anggaran & langgan ditolak), pembaharuan tidak mencaj add-on yang kini dalam pelan,
// owner/plans/save module_codes, menu vendor berkunci. CLI sahaja:
//   php tools/verify-w8.php
// Skrip memulakan pelayan aplikasi (php -S). Jadual yang diubah dipulihkan di hujung.
if (PHP_SAPI !== 'cli') {
    exit(1);
}

require dirname(__DIR__) . '/core/bootstrap.php';
require __DIR__ . '/test-helpers.php';

function ok($res)
{
    return is_array($res) && !empty($res['ok']);
}

function planCodes($code)
{
    return array_column(Database::fetchAll(
        "SELECT m.code FROM plan_modules pm JOIN plans p ON p.id = pm.plan_id JOIN modules m ON m.id = pm.module_id
          WHERE p.code = ? ORDER BY m.sort_order", [$code]), 'code');
}

function catalogStatus(Browser $browser, $cooperativeId)
{
    return array_column($browser->get('vendor/addons/catalog', ['cooperative_id' => $cooperativeId])['data']['modules'] ?? [], 'status', 'code');
}

$port = 8210;
$base = 'http://127.0.0.1:' . $port;
$log = sys_get_temp_dir() . '/kop-verify-w8.log';
$server = proc_open([PHP_BINARY, '-S', '127.0.0.1:' . $port, '-t', APP_ROOT], [1 => ['file', $log, 'w'], 2 => ['file', $log, 'a']], $pipes,
    null, ['PHP_CLI_SERVER_WORKERS' => '4'] + getenv());
usleep(900000);

$tables = ['plans', 'plan_modules', 'modules', 'subscriptions', 'subscription_items', 'cooperative_modules', 'invoices', 'invoice_lines',
    'platform_users', 'totp_recovery_codes', 'login_attempts', 'rate_limits', 'audit_logs', 'activity_logs', 'email_queue'];
$snapshot = [];
foreach ($tables as $table) {
    $snapshot[$table] = Database::fetchAll("SELECT * FROM $table");
}
clearTestLocks();
$periods = alignSeedPeriods();

try {
    echo "1. Skema & seed\n";
    check('Jadual plan_modules wujud; modul pos, suppliers, promotions dalam katalog',
        (bool) Database::fetchValue("SHOW TABLES LIKE 'plan_modules'")
        && (int) Database::fetchValue("SELECT COUNT(*) FROM modules WHERE code IN ('pos', 'suppliers', 'promotions') AND is_active = 1") === 3);
    check('Lalai bertingkat: Asas tiada; Pro POS + Promosi; Premium POS + Pembekal + Promosi', planCodes('ASAS') === []
        && planCodes('PRO') === ['pos', 'promotions'] && planCodes('PREMIUM') === ['pos', 'suppliers', 'promotions']);
    $migration = (string) file_get_contents(APP_ROOT . '/database/migrations/013-plan-modules.sql');
    check('Migrasi 013: CREATE TABLE IF NOT EXISTS + INSERT IGNORE modul + semua pelan (tiada vendor hilang akses)',
        strpos($migration, 'CREATE TABLE IF NOT EXISTS plan_modules') !== false && strpos($migration, 'INSERT IGNORE INTO modules') !== false
        && strpos($migration, 'CROSS JOIN modules') !== false);

    echo "2. ModuleAccess\n";
    check('V01 (Pro): POS & Promosi dari pelan, Pembekal add-on koperasi 1', ModuleAccess::planCodes(1) === ['pos', 'promotions']
        && ModuleAccess::has(1, 1, 'pos') && ModuleAccess::has(1, 1, 'promotions') && ModuleAccess::has(1, 1, 'suppliers'));
    check('V02 (Asas): POS add-on koperasi 2 & 3, Promosi koperasi 3 sahaja, tiada Pembekal', ModuleAccess::planCodes(2) === []
        && ModuleAccess::has(2, 2, 'pos') && ModuleAccess::has(2, 3, 'pos') && !ModuleAccess::has(2, 2, 'promotions')
        && ModuleAccess::has(2, 3, 'promotions') && !ModuleAccess::vendorHas(2, 'suppliers') && ModuleAccess::vendorHas(1, 'suppliers'));
    Database::execute("UPDATE modules SET is_active = 0 WHERE code = 'pos'");
    check('Modul dimatikan owner → tertutup walaupun termasuk dalam pelan', !ModuleAccess::has(1, 1, 'pos'));
    Database::execute("UPDATE modules SET is_active = 1 WHERE code = 'pos'");

    echo "3. Kawalan endpoint\n";
    $v1 = vendorLogin($base, 'ahmad@niagasekolah.my');
    $v2 = vendorLogin($base, 'meiling@bestari.my');
    $c2 = ['cooperative_id' => 2];
    $locked = $v2->get('vendor/promotions/list', $c2);
    check('V02 promosi koperasi 2 (tiada modul) → 403 module_locked', $v2->status('vendor/promotions/list', $c2) === 403 && !empty($locked['module_locked']));
    check('V02 promosi koperasi 3 (add-on) → 200', $v2->status('vendor/promotions/list', ['cooperative_id' => 3]) === 200);
    check('V02 POS koperasi 2 (add-on) → 200', $v2->status('vendor/pos/session', $c2) === 200);
    check('V02 PO & pembekal (tiada modul Pembekal) → 403', $v2->status('vendor/purchase-orders/list', $c2) === 403
        && $v2->status('vendor/suppliers/list') === 403 && $v2->postStatus('vendor/suppliers/save', ['name' => 'X', 'phone' => '1']) === 403);
    check('V01 pembekal & PO (add-on koperasi 1) → 200', $v1->status('vendor/suppliers/list') === 200
        && $v1->status('vendor/purchase-orders/list', ['cooperative_id' => 1]) === 200);
    $files = array_merge(glob(APP_ROOT . '/api/v1/vendor/pos/*.php'), glob(APP_ROOT . '/api/v1/vendor/promotions/*.php'),
        glob(APP_ROOT . '/api/v1/vendor/purchase-orders/*.php'), glob(APP_ROOT . '/api/v1/vendor/suppliers/*.php'));
    $unguarded = array_filter($files, function ($file) {
        $source = file_get_contents($file);
        return strpos($source, 'ModuleAccess::require(') === false && strpos($source, 'ModuleAccess::requireVendor(') === false;
    });
    check('Setiap endpoint pos/*, promotions/*, purchase-orders/*, suppliers/* memanggil ModuleAccess (' . count($files) . ' fail)',
        count($files) === 22 && count($unguarded) === 0);

    echo "4. Promosi tanpa modul\n";
    $coop3 = Database::fetchOne("SELECT * FROM cooperatives WHERE id = 3");
    $withModule = count(Promotions::active($coop3));
    Database::execute("UPDATE cooperative_modules SET status = 'expired' WHERE cooperative_id = 3
                        AND module_id = (SELECT id FROM modules WHERE code = 'promotions')");
    $choice = Promotions::choose($coop3, 'SI10', 100000);
    check('Promosi koperasi 3 aktif bila modul ada; tamat → tiada promosi, kupon SI10 tidak sah', $withModule === 1
        && count(Promotions::active($coop3)) === 0 && $choice['promotion'] === null && $choice['error'] === t('pos.coupon_invalid'));
    $checkout = (string) file_get_contents(APP_ROOT . '/templates/template1/pages/checkout.php');
    check('Medan kupon checkout disembunyikan tanpa modul promotions', strpos($checkout, "ModuleAccess::has(\$cooperative['vendor_id'], \$cooperative['id'], 'promotions')") !== false);
    Database::execute("UPDATE cooperative_modules SET status = 'active' WHERE cooperative_id = 3
                        AND module_id = (SELECT id FROM modules WHERE code = 'promotions')");

    echo "5. Kedai modul\n";
    $status = catalogStatus($v1, 1);
    check('V01 koperasi 1: POS & Promosi "included", Pembekal "active", Berita "active"', $status['pos'] === 'included'
        && $status['promotions'] === 'included' && $status['suppliers'] === 'active' && $status['news'] === 'active');
    $rowsBefore = (int) Database::fetchValue("SELECT COUNT(*) FROM cooperative_modules");
    $quote = $v1->get('vendor/addons/quote', ['cooperative_id' => 1, 'item_type' => 'module', 'code' => 'pos']);
    $subscribe = $v1->post('vendor/addons/subscribe', ['cooperative_id' => 1, 'item_type' => 'module', 'code' => 'pos']);
    check('Anggaran / langgan modul termasuk dalam pelan → addon.included_in_plan, tiada baris baharu',
        $quote['error'] === t('addon.included_in_plan') && $subscribe['error'] === t('addon.included_in_plan')
        && (int) Database::fetchValue("SELECT COUNT(*) FROM cooperative_modules") === $rowsBefore);
    check('Henti modul termasuk dalam pelan → 404', $v1->postStatus('vendor/addons/cancel', ['cooperative_id' => 1, 'code' => 'pos']) === 404);
    check('V02 koperasi 2: Promosi "available" (boleh dilanggan)', catalogStatus($v2, 2)['promotions'] === 'available');

    echo "6. Owner pilih modul pelan\n";
    [$owner] = ownerLogin($base, 'owner@koperasiku.my');
    $list = $owner->get('owner/plans/list')['data'] ?? [];
    $pro = array_values(array_filter($list, function ($plan) { return $plan['code'] === 'PRO'; }))[0] ?? null;
    check('owner/plans/list memulangkan module_codes', $pro !== null && $pro['module_codes'] === ['pos', 'promotions']);
    $renewalBefore = $v1->get('vendor/subscription/get')['data']['renewal']['subtotal'] ?? null;
    $proInput = ['id' => $pro['id'], 'code' => 'PRO', 'name' => 'Pro', 'price_monthly' => $pro['price_monthly'], 'price_yearly' => $pro['price_yearly'],
        'max_cooperatives' => $pro['max_cooperatives'], 'max_products' => $pro['max_products'], 'max_staff' => $pro['max_staff'],
        'features' => $pro['features'], 'is_active' => true, 'sort_order' => $pro['sort_order']];
    $res = $owner->post('owner/plans/save', $proInput + ['module_codes' => ['pos', 'promotions', 'suppliers']]);
    $renewal = $v1->get('vendor/subscription/get')['data']['renewal'] ?? [];
    $suppliersLine = array_values(array_filter($renewal['lines'] ?? [], function ($line) { return $line['label'] === 'suppliers'; }))[0] ?? null;
    check('Pro + Pembekal → add-on Pembekal V01 tidak dicaj pada pembaharuan (174000 → 164000), status kedai "included"', ok($res)
        && $res['data']['module_codes'] === ['pos', 'suppliers', 'promotions'] && $renewalBefore === 174000 && $renewal['subtotal'] === 164000
        && $suppliersLine !== null && $suppliersLine['cancelling'] === true && catalogStatus($v1, 1)['suppliers'] === 'included');
    $res = $owner->post('owner/plans/save', $proInput);
    check('Simpan tanpa module_codes → senarai modul tidak diubah', ok($res) && planCodes('PRO') === ['pos', 'suppliers', 'promotions']);
    $res = $owner->post('owner/plans/save', $proInput + ['module_codes' => ['pos', 'tiada_modul']]);
    check('Kod modul tidak wujud → errors.module_codes, tiada perubahan', !ok($res) && isset($res['errors']['module_codes'])
        && planCodes('PRO') === ['pos', 'suppliers', 'promotions']);
    $res = $owner->post('owner/plans/save', $proInput + ['module_codes' => ['promotions']]);
    check('Buang POS dari Pro → V01 POS koperasi 1 → 403 (tiada add-on)', ok($res) && planCodes('PRO') === ['promotions']
        && $v1->status('vendor/pos/session', ['cooperative_id' => 1]) === 403 && catalogStatus($v1, 1)['pos'] === 'available');
    $res = $owner->post('owner/plans/save', $proInput + ['module_codes' => ['news']]);
    check('Add-on sedia ada (Berita) boleh dimasukkan ke dalam pelan', ok($res) && planCodes('PRO') === ['news'] && catalogStatus($v1, 1)['news'] === 'included');
    check('Vendor bukan owner → owner/plans/save ditolak', $v1->postStatus('owner/plans/save', $proInput + ['module_codes' => []]) === 401);

    echo "7. Paparan\n";
    $owner->post('owner/plans/save', $proInput + ['module_codes' => ['pos', 'promotions']]);
    $plans = $v1->get('vendor/subscription/plans')['data'] ?? [];
    check('vendor/subscription/plans: module_codes setiap pelan + 10 modul aktif dalam addons', count($plans['plans']) === 3
        && $plans['plans'][1]['module_codes'] === ['pos', 'promotions'] && count($plans['addons']) === 10
        && in_array('pos', array_column($plans['addons'], 'code'), true));
    $page = $v1->page('vendor/index.php');
    check('Menu vendor: POS, Pembekal & Promosi berkunci dengan data-module (dibuka oleh vendor-layout.js)',
        strpos($page['body'], 'data-module="pos"') !== false && strpos($page['body'], 'data-module="suppliers"') !== false
        && strpos($page['body'], 'data-module="promotions"') !== false);
    $promoPage = $v1->page('vendor/promotions.php');
    check('Halaman Promosi: kad "Langgan modul ini" + #module-content', strpos($promoPage['body'], 'id="module-locked"') !== false
        && strpos($promoPage['body'], 'data-module-code="promotions"') !== false);
    $compare = (string) file_get_contents(APP_ROOT . '/partials/plan-compare.php');
    $core = 0;
    foreach (require APP_ROOT . '/vendor/_layout/menu.php' as $section) {
        foreach ($section['items'] as $item) {
            $core += empty($item['module']) ? 1 : 0;
        }
    }
    check('Jadual perbandingan: 15 modul asas (menu tanpa kunci module)', $core === 15 && strpos($compare, "empty(\$planCompareItem['module'])") !== false);
} finally {
    proc_terminate($server);
    Database::execute('SET FOREIGN_KEY_CHECKS = 0');
    foreach ($tables as $table) {
        Database::execute("DELETE FROM $table");
        foreach ($snapshot[$table] as $row) {
            $columns = array_keys($row);
            Database::execute(
                "INSERT INTO $table (" . implode(', ', $columns) . ') VALUES (' . implode(', ', array_fill(0, count($columns), '?')) . ')',
                array_values($row)
            );
        }
    }
    Database::execute('SET FOREIGN_KEY_CHECKS = 1');
    clearTestLocks();
}

echo "\nKeputusan: $passed lulus, $failed gagal\n";
exit($failed > 0 ? 1 : 0);
