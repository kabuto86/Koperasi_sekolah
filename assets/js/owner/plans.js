// Pelan langganan — CRUD

var planForm = document.getElementById('plan-form');
var planModules = []; // katalog modul (owner/modules/list) — kotak semak "Modul termasuk dalam pelan" (W8)

function loadPlans() {
    tableLoading('plans-body', 8);
    Promise.all([Api.get('owner/plans/list'), Api.get('owner/modules/list')]).then(function (results) {
        var res = results[0];
        if (!res.ok) {
            showToast(res.error, 'danger');
            return;
        }
        planModules = (results[1].ok ? results[1].data : []).filter(function (module) {
            return !module.is_core;
        });
        renderCompare(res.data, planModules);
        renderTable('plans-body', res.data, [
            { render: function (row) { return createStack(row.name, row.code); } },
            { className: 'text-end', render: function (row) { return formatRM(row.price_monthly); } },
            { className: 'text-end', render: function (row) { return formatRM(row.price_yearly); } },
            { render: function (row) { return planLimits(row); } },
            { render: function (row) { return planModuleList(row); } },
            { key: 'vendor_count', className: 'text-center' },
            { render: function (row) { return activeBadge(row.is_active); } },
            { className: 'text-end text-nowrap', render: function (row) { return planActions(row); } }
        ]);
    });
}

function moduleName(module) {
    return module.names[currentLang()] || module.names.ms;
}

// Perbandingan: pelan aktif sahaja; modul aktif = termasuk dalam pelan (module_codes) atau add-on per koperasi
function renderCompare(plans, modules) {
    var addons = modules.filter(function (module) {
        return module.is_active;
    }).map(function (module) {
        return { code: module.code, names: module.names, price_monthly: module.price_monthly, price_yearly: module.price_yearly };
    });
    renderPlanCompare(plans.filter(function (plan) { return plan.is_active; }), addons, null);
}

// Lajur "Modul termasuk": nama modul, atau "Tiada"
function planModuleList(plan) {
    var names = planModules.filter(function (module) {
        return plan.module_codes.indexOf(module.code) !== -1;
    }).map(moduleName);
    return createEl('span', names.length ? 'small' : 'small text-body-secondary', names.length ? names.join(', ') : T('plan.modules_none'));
}

// Kotak semak modul dalam borang pelan
function renderPlanModuleChecks(selected) {
    var wrap = document.getElementById('plan-modules');
    wrap.textContent = '';
    planModules.forEach(function (module) {
        var col = createEl('div', 'col-sm-6 col-lg-4');
        var check = createEl('div', 'form-check');
        var input = createEl('input', 'form-check-input js-plan-module');
        input.type = 'checkbox';
        input.id = 'plan-module-' + module.code;
        input.value = module.code;
        input.checked = selected.indexOf(module.code) !== -1;
        var label = createEl('label', 'form-check-label', moduleName(module));
        label.htmlFor = input.id;
        if (!module.is_active) {
            label.appendChild(createEl('span', 'text-body-secondary small ms-1', '(' + T('common.inactive') + ')'));
        }
        check.appendChild(input);
        check.appendChild(label);
        col.appendChild(check);
        wrap.appendChild(col);
    });
}

function limitText(value) {
    return value === null ? T('plan.unlimited') : String(value);
}

function planLimits(plan) {
    return createStack(
        T('plan.limit_cooperatives', { n: limitText(plan.max_cooperatives) }),
        T('plan.limit_products', { n: limitText(plan.max_products) }) + ' · ' + T('plan.limit_staff', { n: limitText(plan.max_staff) })
    );
}

function planActions(plan) {
    var wrap = createEl('div', 'd-inline-flex gap-1');
    wrap.appendChild(createButton('', 'btn-outline-secondary', 'bi-pencil', function () {
        openPlanForm(plan);
    }, T('btn.edit')));
    wrap.appendChild(createLink(T('menu.coop_pricing'), pageUrl('owner/coop-pricing.php?plan_id=' + plan.id), 'btn btn-sm btn-outline-secondary'));
    wrap.appendChild(createButton('', 'btn-outline-danger', 'bi-trash', function () {
        deletePlan(plan);
    }, T('btn.delete')));
    return wrap;
}

function openPlanForm(plan) {
    document.getElementById('plan-modal-title').textContent = plan ? T('plan.edit') : T('plan.add');
    fillForm(planForm, plan || { is_active: true, sort_order: 0, features: [] });
    renderPlanModuleChecks(plan ? plan.module_codes : []);
    updateYearlyHint();
    showModal('plan-modal');
}

// Petunjuk: harga tahunan berbanding 12 × bulanan
function updateYearlyHint() {
    var monthly = parseRM(document.getElementById('plan-monthly').value);
    var yearly = parseRM(document.getElementById('plan-yearly').value);
    var hint = '';
    if (monthly > 0 && yearly > 0) {
        var saving = Math.round((1 - yearly / (monthly * 12)) * 100);
        hint = T('plan.yearly_saving', { percent: saving });
    }
    document.getElementById('plan-yearly-hint').textContent = hint;
}

function deletePlan(plan) {
    confirmDialog(T('plan.delete_confirm', { name: plan.name }), { okText: T('btn.delete'), okClass: 'btn-danger' }).then(function (confirmed) {
        if (!confirmed) {
            return;
        }
        Api.post('owner/plans/delete', { id: plan.id }).then(function (res) {
            if (!res.ok) {
                showToast(res.error, 'danger');
                return;
            }
            showToast(T('common.deleted'), 'success');
            loadPlans();
        });
    });
}

document.getElementById('btn-add-plan').addEventListener('click', function () {
    openPlanForm(null);
});
document.getElementById('plan-monthly').addEventListener('input', updateYearlyHint);
document.getElementById('plan-yearly').addEventListener('input', updateYearlyHint);

bindForm(planForm, 'owner/plans/save', function () {
    hideModal('plan-modal');
    showToast(T('common.saved'), 'success');
    loadPlans();
}, function (payload) {
    payload.id = payload.id ? Number(payload.id) : null;
    payload.module_codes = Array.prototype.map.call(planForm.querySelectorAll('.js-plan-module:checked'), function (input) {
        return input.value;
    });
    return payload;
});

loadPlans();
