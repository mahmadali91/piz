(function () {
    'use strict';
    var form = document.querySelector('[data-shift-form]');
    if (!form) return;

    var editing = form.dataset.editing === '1';
    var token = form.dataset.token;
    var $ = function (sel) { return form.querySelector(sel); };
    var $$ = function (sel) { return Array.prototype.slice.call(form.querySelectorAll(sel)); };
    var money = function (kop) {
        return (kop / 100).toLocaleString('ru-RU', {minimumFractionDigits: 2, maximumFractionDigits: 2}) + ' ₽';
    };
    var num = function (value) { var s = String(value).trim(); return s === '' ? null : parseInt(s, 10); };

    // Модель: по одной записи на товар; поля лежат в разных вкладках.
    var products = {};
    $$('[data-panel="stock"] [data-row]').forEach(function (r) {
        var pid = r.dataset.pid;
        products[pid] = {
            pid: pid, title: r.dataset.title,
            opening: parseInt(r.dataset.opening, 10) || 0,
            sale: parseInt(r.dataset.sale, 10) || 0,
            cost: parseInt(r.dataset.cost, 10) || 0,
            income: form.querySelector('[name="item[' + pid + '][income]"]'),
            expense: form.querySelector('[name="item[' + pid + '][expense]"]'),
            comment: form.querySelector('[name="item[' + pid + '][comment]"]'),
            closing: form.querySelector('[name="item[' + pid + '][closing]"]'),
            rows: $$('[data-row][data-pid="' + pid + '"]'),
            stockRow: r
        };
    });
    var list = Object.keys(products).map(function (k) { return products[k]; });
    var state = {filter: 'all', query: '', locked: form.dataset.initialLocked === '1', lostLock: false, submitting: false};

    function calc(p) {
        var income = num(p.income.value) || 0;
        var expense = num(p.expense.value) || 0;
        var expected = p.opening + income - expense;
        var raw = num(p.closing.value);
        var isSet = raw !== null;
        var closing = isSet ? raw : expected;
        var sold = expected - closing;
        return {
            income: income, expense: expense, expected: expected, isSet: isSet, closing: closing, sold: sold,
            revenue: sold * p.sale, cost: sold * p.cost, expenseCost: expense * p.cost,
            comment: p.comment.value.trim()
        };
    }
    function show(row, name, text) {
        var el = row.querySelector('[data-show="' + name + '"]');
        if (el) el.textContent = text;
    }

    function render() {
        var sum = {sold: 0, revenue: 0, cost: 0, expense: 0};
        var tot = {income: 0, incomePos: 0, expense: 0, expensePos: 0, counted: 0, unset: 0, bad: 0};
        list.forEach(function (p) {
            var c = p.c = calc(p);
            tot.income += c.income; if (c.income > 0) tot.incomePos++;
            tot.expense += c.expense; if (c.expense > 0) tot.expensePos++;
            if (c.isSet) tot.counted++; else tot.unset++;
            var bad = c.sold < 0;
            if (bad) tot.bad++;
            p.closing.placeholder = String(c.expected);
            p.rows.forEach(function (row) {
                show(row, 'have', String(p.opening + c.income));
                show(row, 'expected', String(c.expected));
                show(row, 'breakdown', p.opening + ' + ' + c.income + ' − ' + c.expense);
                show(row, 'sold', String(c.sold));
                show(row, 'money', c.sold > 0 ? money(c.revenue) : '');
                row.classList.toggle('is-bad', bad);
                row.classList.toggle('is-unset', !c.isSet);
                row.classList.toggle('is-moved', c.income > 0 || c.expense > 0 || c.sold !== 0);
            });
            if (!bad) { sum.sold += c.sold; sum.revenue += c.revenue; sum.cost += c.cost; sum.expense += c.expenseCost; }
        });
        $('[data-total="income"]').textContent = tot.income;
        $('[data-total="income-pos"]').textContent = tot.incomePos;
        $('[data-total="expense"]').textContent = tot.expense;
        $('[data-total="expense-pos"]').textContent = tot.expensePos;
        $('[data-counted]').textContent = tot.counted;
        var ub = $('[data-count-unset]'); if (ub) ub.textContent = tot.unset;
        var bb = $('[data-count-bad]'); if (bb) bb.textContent = tot.bad;
        $('[data-badge="income"]').textContent = tot.incomePos ? tot.incomePos : '';
        $('[data-badge="expense"]').textContent = tot.expensePos ? tot.expensePos : '';
        $('[data-badge="stock"]').textContent = tot.counted + '/' + list.length;
        $('[data-sum-sold]').textContent = sum.sold + ' шт';
        $('[data-sum-revenue]').textContent = money(sum.revenue);
        $('[data-sum-cost]').textContent = money(sum.cost);
        $('[data-sum-expense]').textContent = money(sum.expense);
        $('[data-sum-profit]').textContent = money(sum.revenue - sum.cost - sum.expense);
        applyFilter();
    }

    function applyFilter() {
        $$('[data-row]').forEach(function (row) {
            var show = true;
            if (state.query && row.dataset.name.indexOf(state.query) === -1) show = false;
            if (show && row.closest('[data-panel="stock"]')) {
                if (state.filter === 'unset' && !row.classList.contains('is-unset')) show = false;
                if (state.filter === 'bad' && !row.classList.contains('is-bad')) show = false;
            }
            row.hidden = !show;
        });
        $$('[data-group]').forEach(function (g) { g.hidden = !g.querySelector('[data-row]:not([hidden])'); });
    }

    // ── вкладки ──
    var ORDER = ['income', 'expense', 'stock'];
    var LABEL = {income: 'Приход', expense: 'Расход', stock: 'Остатки'};
    var current = 'income';
    function goTab(key) {
        current = key;
        $$('[data-tab]').forEach(function (t) { t.classList.toggle('is-active', t.dataset.tab === key); });
        $$('[data-panel]').forEach(function (p) { p.hidden = p.dataset.panel !== key; });
        var i = ORDER.indexOf(key);
        var back = $('[data-nav="back"]'), next = $('[data-nav="next"]'), close = $('[data-open-confirm]'), rep = $('[data-reprice]');
        back.hidden = i === 0;
        next.hidden = i === ORDER.length - 1;
        close.hidden = i !== ORDER.length - 1;
        if (rep) rep.hidden = i !== ORDER.length - 1;
        if (i > 0) back.textContent = '← ' + LABEL[ORDER[i - 1]];
        if (i < ORDER.length - 1) next.textContent = 'Далее: ' + LABEL[ORDER[i + 1]] + ' →';
        window.scrollTo({top: Math.max(0, form.offsetTop - 70), behavior: 'smooth'});
    }
    $('[data-nav="back"]').addEventListener('click', function () { goTab(ORDER[ORDER.indexOf(current) - 1]); });
    $('[data-nav="next"]').addEventListener('click', function () { goTab(ORDER[ORDER.indexOf(current) + 1]); });
    $$('[data-tab]').forEach(function (t) { t.addEventListener('click', function () { goTab(t.dataset.tab); }); });
    $$('[data-go]').forEach(function (b) { b.addEventListener('click', function () { goTab(b.dataset.go); }); });

    // ── ввод ──
    form.addEventListener('input', function (e) {
        var t = e.target;
        if (t.matches('.v3-qty')) {
            var cleaned = t.value.replace(/\D+/g, '').slice(0, 9);
            if (cleaned !== t.value) t.value = cleaned;
        }
        if (t.matches('[data-search]')) return;
        render();
        scheduleDraft();
    });
    form.addEventListener('focusin', function (e) {
        if (e.target.matches('.v3-qty')) { setTimeout(function () { e.target.select(); }, 0); }
    });
    form.addEventListener('keydown', function (e) {
        var t = e.target;
        if (!t.matches('.v3-qty, .v3-comment')) return;
        var dir = (e.key === 'Enter' || e.key === 'ArrowDown') ? 1 : (e.key === 'ArrowUp' ? -1 : 0);
        if (!dir) return;
        e.preventDefault();
        var panel = t.closest('[data-panel]');
        var rows = Array.prototype.slice.call(panel.querySelectorAll('[data-row]')).filter(function (r) { return !r.hidden; });
        var next = rows[rows.indexOf(t.closest('[data-row]')) + dir];
        if (next) { var target = next.querySelector('[data-f="' + t.dataset.f + '"]'); if (target) target.focus(); }
    });

    var search = $('[data-search]');
    search.addEventListener('input', function () { state.query = search.value.trim().toLowerCase(); applyFilter(); });
    search.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });
    $$('[data-filter]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            state.filter = btn.dataset.filter;
            $$('[data-filter]').forEach(function (b) { b.classList.toggle('is-active', b === btn); });
            applyFilter();
        });
    });
    var fillBtn = $('[data-fill-unset]');
    if (fillBtn) {
        fillBtn.addEventListener('click', function () {
            list.forEach(function (p) { if (p.closing.value.trim() === '') p.closing.value = String(calc(p).expected); });
            render(); scheduleDraft();
        });
    }

    // ── черновик ──
    var draftTimer = null;
    var draftStatus = $('[data-draft-status]');
    function scheduleDraft() {
        if (editing) return;
        clearTimeout(draftTimer);
        draftStatus.textContent = 'Сохранение…';
        draftTimer = setTimeout(function () {
            var out = {};
            list.forEach(function (p) {
                out[p.pid] = {income: p.income.value, expense: p.expense.value, closing: p.closing.value, comment: p.comment.value};
            });
            fetch(form.dataset.draftUrl, {
                method: 'POST', credentials: 'same-origin',
                headers: {'Content-Type': 'application/json', 'X-CSRF-Token': token, 'Accept': 'application/json'},
                body: JSON.stringify({item: out})
            }).then(function (r) { return r.json(); }).then(function (d) {
                draftStatus.textContent = d.ok ? 'Черновик сохранён ' + d.saved_at : 'Черновик не сохранён';
            }).catch(function () { draftStatus.textContent = 'Нет связи — черновик не сохранён'; });
        }, 700);
    }

    // ── блокировка ──
    var banner = document.querySelector('[data-lock-banner]');
    var submitButtons = $$('[data-open-confirm], [data-confirm-submit]');
    function syncLock() {
        var blocked = (!editing && state.locked) || (editing && state.lostLock);
        banner.hidden = !blocked;
        if (editing && state.lostLock) {
            banner.querySelector('span').textContent = 'Блокировка потеряна (истекло время). Сохранение недоступно — откройте смену для правки заново.';
        }
        submitButtons.forEach(function (b) { b.disabled = blocked; });
    }
    function pollLock() {
        fetch(form.dataset.lockUrl, {credentials: 'same-origin', headers: {'Accept': 'application/json'}})
            .then(function (r) { return r.json(); })
            .then(function (d) { state.locked = !!d.locked; syncLock(); }).catch(function () {});
    }
    function heartbeat() {
        fetch(form.dataset.heartbeatUrl, {method: 'POST', credentials: 'same-origin', headers: {'X-CSRF-Token': token, 'Accept': 'application/json'}})
            .then(function (r) { return r.json(); }).then(function (d) { state.lostLock = !d.ok; syncLock(); }).catch(function () {});
    }
    if (editing) {
        setInterval(heartbeat, 30000);
        window.addEventListener('pagehide', function () {
            if (state.submitting || !navigator.sendBeacon) return;
            var fd = new FormData(); fd.append('_token', token);
            navigator.sendBeacon(form.dataset.cancelUrl, fd);
        });
    } else {
        setInterval(pollLock, 8000);
    }

    // ── подтверждение ──
    var dialog = $('[data-confirm]');
    var body = $('[data-confirm-body]');
    function esc(s) { var d = document.createElement('div'); d.textContent = s; return d.innerHTML; }
    $('[data-open-confirm]').addEventListener('click', function () {
        render();
        var html = '';
        var bad = list.filter(function (p) { return p.c.sold < 0; });
        var noReason = list.filter(function (p) { return p.c.expense > 0 && p.c.comment === ''; });
        var unset = list.filter(function (p) { return !p.c.isSet; });
        var submit = dialog.querySelector('[data-confirm-submit]');
        if (bad.length) {
            submit.hidden = true;
            html += '<p class="v3-dlg-bad"><strong>Продано получается меньше нуля — исправьте остаток, приход или расход:</strong></p><ul>' +
                bad.map(function (p) {
                    return '<li><a href="#" data-jump="' + p.pid + '">' + esc(p.title) + '</a>: должно быть ' + p.c.expected + ', а осталось ' + p.c.closing + ' → ' + p.c.sold + '</li>';
                }).join('') + '</ul>';
        } else {
            submit.hidden = false;
            var sold = 0, revenue = 0;
            list.forEach(function (p) { sold += p.c.sold; revenue += p.c.revenue; });
            html += '<p>Продано <strong>' + sold + ' шт</strong> на <strong>' + money(revenue) + '</strong>.</p>';
            if (editing) html += '<p>Все следующие смены будут пересчитаны от новых остатков.</p>';
            if (unset.length && !editing) {
                html += '<p class="v3-dlg-warn">Остаток не введён у <strong>' + unset.length + '</strong> товаров — считаю, что по ним ничего не продано.</p>';
            }
            if (noReason.length) {
                html += '<p class="v3-dlg-warn">Списание без причины: ' + noReason.map(function (p) { return esc(p.title); }).join(', ') + '.</p>';
            }
        }
        body.innerHTML = html;
        syncLock();
        if (dialog.showModal) dialog.showModal(); else dialog.setAttribute('open', '');
    });
    body.addEventListener('click', function (e) {
        var a = e.target.closest('[data-jump]');
        if (!a) return;
        e.preventDefault();
        dialog.close();
        goTab('stock');
        var p = products[a.dataset.jump];
        p.stockRow.scrollIntoView({block: 'center', behavior: 'smooth'});
        p.closing.focus();
    });
    $('[data-confirm-cancel]').addEventListener('click', function () { dialog.close(); });
    form.addEventListener('submit', function () { state.submitting = true; });

    goTab('income');
    window.scrollTo(0, 0);
    render();
    syncLock();
})();
