// Jadual perbandingan pelan (partials/plan-compare.php) — dipakai owner/plans.js & vendor/subscription.js.
// plans  : [{ id, name, code, price_monthly, price_yearly, max_cooperatives, max_products, max_staff, features[], module_codes[] }] (aktif sahaja)
// addons : [{ code, names{ms,en,zh,ta}, price_monthly, price_yearly }] — modul aktif katalog: ✔ jika dalam module_codes pelan,
//          jika tidak add-on dengan harga per koperasi (W8)
// currentPlanId : pelan vendor semasa (ditanda), atau null

function renderPlanCompare(plans, addons, currentPlanId) {
    var table = document.getElementById('plan-compare');
    var coreModules = JSON.parse(table.getAttribute('data-core-modules') || '[]');
    var columns = plans.length + 1;
    var thead = table.querySelector('thead') || table.createTHead();
    var tbody = table.querySelector('tbody');

    thead.replaceChildren();
    tbody.replaceChildren();

    if (!plans.length) {
        var emptyRow = tbody.insertRow();
        var emptyCell = createEl('td', 'text-center text-body-secondary py-3', T('plan_compare.empty'));
        emptyRow.appendChild(emptyCell);
        return;
    }

    // Kepala: Perkara | Asas | Pro | Premium
    var headRow = thead.insertRow();
    headRow.className = 'table-light';
    headRow.appendChild(planCompareTh('col', T('plan_compare.item')));
    plans.forEach(function (plan) {
        var th = planCompareTh('col', '');
        th.className = 'text-center';
        th.appendChild(createEl('span', 'd-block fw-semibold', plan.name));
        if (currentPlanId !== null && plan.id === currentPlanId) {
            th.appendChild(createEl('span', 'badge text-bg-brand', T('billing.current_tag')));
        }
        headRow.appendChild(th);
    });

    // Harga
    planCompareSection(tbody, T('plan_compare.section_price'), columns);
    planCompareRow(tbody, T('field.price_monthly'), plans, function (plan) {
        return formatRM(plan.price_monthly);
    });
    planCompareRow(tbody, T('field.price_yearly'), plans, function (plan) {
        var wrap = createEl('span', '', formatRM(plan.price_yearly));
        if (plan.price_monthly > 0 && plan.price_yearly > 0 && plan.price_yearly < plan.price_monthly * 12) {
            var saving = Math.round((1 - plan.price_yearly / (plan.price_monthly * 12)) * 100);
            wrap.appendChild(createEl('span', 'd-block small text-success', T('plan.yearly_saving', { percent: saving })));
        }
        return wrap;
    });

    // Had — satu-satunya beza antara pelan selain harga
    planCompareSection(tbody, T('plan_compare.section_limits'), columns);
    [['max_cooperatives', 'plan_compare.cooperatives'], ['max_products', 'plan_compare.products'], ['max_staff', 'plan_compare.staff']].forEach(function (limit) {
        planCompareRow(tbody, T(limit[1]), plans, function (plan) {
            var value = plan[limit[0]];
            return createEl('span', 'fw-semibold', value === null ? T('plan.unlimited') : String(value));
        });
    });

    // Modul asas — ✔ dalam setiap pelan
    planCompareSection(tbody, T('plan_compare.section_core', { n: coreModules.length }), columns);
    coreModules.forEach(function (key) {
        planCompareRow(tbody, T(key), plans, function () {
            return planCompareCheck(false);
        });
    });

    // Modul pilihan — ✔ Termasuk jika owner menandanya dalam pelan; jika tidak, add-on per koperasi
    planCompareSection(tbody, T('plan_compare.section_addons'), columns);
    addons.forEach(function (addon) {
        planCompareRow(tbody, addon.names[currentLang()] || addon.names.ms, plans, function (plan) {
            if ((plan.module_codes || []).indexOf(addon.code) !== -1) {
                return planCompareCheck(true);
            }
            return createEl('span', 'small text-body-secondary', T('plan_compare.addon_price', { monthly: formatRM(addon.price_monthly) }));
        });
    });
    planCompareSpanRow(tbody, T('plan_compare.template_premium'), plans.length, T('plan_compare.template_premium_note'));

    // Ciri tambahan yang ditulis owner (teks bebas)
    var hasFeatures = plans.some(function (plan) { return plan.features && plan.features.length; });
    if (hasFeatures) {
        planCompareSection(tbody, T('plan_compare.section_features'), columns);
        var row = tbody.insertRow();
        row.appendChild(planCompareTh('row', T('plan.features')));
        plans.forEach(function (plan) {
            var cell = createEl('td', 'small');
            var list = createEl('ul', 'list-unstyled mb-0');
            (plan.features || []).forEach(function (feature) {
                list.appendChild(createEl('li', '', feature));
            });
            cell.appendChild(list);
            row.appendChild(cell);
        });
    }
}

// ✔ (withText = papar perkataan "Termasuk" — modul pilihan; modul asas ikon sahaja)
function planCompareCheck(withText) {
    var wrap = createEl('span', 'text-success fw-semibold small');
    var icon = createEl('i', 'bi bi-check-circle-fill');
    icon.setAttribute('aria-hidden', 'true');
    wrap.appendChild(icon);
    wrap.appendChild(createEl('span', withText ? 'ms-1' : 'visually-hidden', T('billing.in_plan')));
    return wrap;
}

function planCompareTh(scope, text) {
    var th = createEl('th', 'fw-normal', text);
    th.setAttribute('scope', scope);
    return th;
}

function planCompareSection(tbody, title, columns) {
    var row = tbody.insertRow();
    var th = createEl('th', 'table-light small fw-semibold text-uppercase text-body-secondary pt-3', title);
    th.setAttribute('scope', 'colgroup');
    th.colSpan = columns;
    row.appendChild(th);
}

function planCompareRow(tbody, label, plans, render) {
    var row = tbody.insertRow();
    row.appendChild(planCompareTh('row', label));
    plans.forEach(function (plan) {
        var cell = createEl('td', 'text-center');
        var content = render(plan);
        if (typeof content === 'string') {
            cell.textContent = content;
        } else {
            cell.appendChild(content);
        }
        row.appendChild(cell);
    });
}

function planCompareSpanRow(tbody, label, span, text) {
    var row = tbody.insertRow();
    row.appendChild(planCompareTh('row', label));
    var cell = createEl('td', 'text-center small text-body-secondary', text);
    cell.colSpan = span;
    row.appendChild(cell);
}
