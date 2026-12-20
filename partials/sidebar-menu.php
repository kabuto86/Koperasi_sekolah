<?php
// Senarai menu sidebar dari tatasusunan seksyen.
// Pemboleh ubah: $menuSections = [['title' => kunci, 'items' => [['key','icon','url', 'module'?], ...]], ...]
//   'module' (menu vendor, W8): pautan bermula berkunci → vendor-layout.js membuka bila koperasi semasa ada akses modul
//                $activeMenu = kunci item aktif
$activeMenu = $activeMenu ?? '';
?>
<nav class="app-sidebar-nav w-100" aria-label="<?= e(t('menu.section.main')) ?>">
    <?php foreach ($menuSections as $section): ?>
    <div class="app-sidebar-section"><?= e(t($section['title'])) ?></div>
    <ul class="nav flex-column">
        <?php foreach ($section['items'] as $item): ?>
        <?php $isActive = ($item['key'] === $activeMenu); ?>
        <li class="nav-item">
            <?php if (!empty($item['module'])): ?>
            <?php $lockedHref = View::url('vendor/addon-store.php?module=' . $item['module']); ?>
            <a class="nav-link is-locked<?= $isActive ? ' active' : '' ?>" href="<?= e($lockedHref) ?>"<?= $isActive ? ' aria-current="page"' : '' ?>
               data-module="<?= e($item['module']) ?>" data-open-href="<?= e(View::url($item['url'])) ?>"
               data-locked-href="<?= e($lockedHref) ?>" title="<?= e(t('module.locked')) ?>">
                <i class="bi <?= e($item['icon']) ?>" aria-hidden="true"></i>
                <span class="flex-grow-1"><?= e(t($item['key'])) ?></span>
                <span class="badge rounded-pill text-bg-warning js-addon-lock">
                    <i class="bi bi-lock-fill" aria-hidden="true"></i> <?= e(t('module.subscribe')) ?>
                </span>
            </a>
            <?php else: ?>
            <a class="nav-link<?= $isActive ? ' active' : '' ?>" href="<?= e(View::url($item['url'])) ?>"<?= $isActive ? ' aria-current="page"' : '' ?>>
                <i class="bi <?= e($item['icon']) ?>" aria-hidden="true"></i>
                <span><?= e(t($item['key'])) ?></span>
            </a>
            <?php endif; ?>
        </li>
        <?php endforeach; ?>
    </ul>
    <?php endforeach; ?>
</nav>
