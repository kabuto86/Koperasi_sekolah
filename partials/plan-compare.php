<?php
// Jadual perbandingan pelan (owner: Pelan langganan · vendor: Langganan & bil).
// Modul asas = menu vendor TANPA kunci 'module' (PELAN 5.2) — semua pelan mendapat semuanya.
// Modul pilihan (POS, Pembekal, Promosi, add-on lain) ikut pelan (plan_modules — W8) atau add-on per koperasi.
// Lajur pelan, modul pilihan & ciri diisi oleh assets/js/plan-compare.js (renderPlanCompare).
$planCompareCore = [];
foreach (require APP_ROOT . '/vendor/_layout/menu.php' as $planCompareSection) {
    foreach ($planCompareSection['items'] as $planCompareItem) {
        if (empty($planCompareItem['module'])) {
            $planCompareCore[] = $planCompareItem['key'];
        }
    }
}
?>
<section class="card border-0 shadow-sm mt-3" aria-labelledby="plan-compare-title">
    <div class="card-header bg-body">
        <h2 class="fs-6 fw-semibold mb-1" id="plan-compare-title"><?= e(t('plan_compare.title')) ?></h2>
        <p class="small text-body-secondary mb-0"><i class="bi bi-info-circle" aria-hidden="true"></i> <?= e(t('plan_compare.help')) ?></p>
    </div>
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0" id="plan-compare"
               data-core-modules="<?= e(json_encode($planCompareCore)) ?>">
            <tbody>
                <tr><td class="text-center text-body-secondary py-3"><?= e(t('common.loading')) ?></td></tr>
            </tbody>
        </table>
    </div>
    <div class="card-footer bg-body small text-body-secondary"><?= e(t('plan_compare.extra_coop')) ?></div>
</section>
