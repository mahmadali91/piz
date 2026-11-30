(function () {
    'use strict';
    var form = document.querySelector('[data-shift-form]');
    if (!form) return;

    var editing = form.dataset.editing === '1';
    var token = form.dataset.token;
    var rows = Array.prototype.slice.call(form.querySelectorAll('[data-row]'));
    var money = function (kop) {
        return (kop / 100).toLocaleString('ru-RU', {minimumFractionDigits: 2, maximumFractionDigits: 2}) + ' ₽';
    };
    var $ = function (sel) { return form.querySelector(sel); };
    var num = function (value) { var s = String(value).trim(); return s === '' ? null : parseInt(s, 10); };

    var state = {filter: 'all', query: '', locked: form.dataset.initialLocked === '1', lostLock: false, submitting: false};

    // ── расчёт одной строки ──
    function calc(row) {
        var opening = parseInt(row.dataset.opening, 10) || 0;
        var income = num(row.querySelector('[data-f=income]').value) || 0;
        var expense = num(row.querySelector('[data-f=expense]').value) || 0;
        var closingInput = row.querySelector('[data-f=closing]');
        var raw = num(closingInput.value);
        var expected = opening + income - expense;
        var isSet = raw !== null;
        var closing = isSet ? raw : expected;
        var sold = opening + income - expense - closing;
        var sale = parseInt(row.dataset.sale, 10) || 0;
        var cost = parseInt(row.dataset.cost, 10) || 0;
        return {
            opening: opening, income: income, expense: expense, closing: closing, expected: expected,
            isSet: isSet, sold: sold, revenue: sold * sale, cost: sold * cost, expenseCost: expense * cost,
            comment: row.querySelector('[data-f=comment]').value.trim()
        };
    }

    function render() {
        var sum = {sold: 0, revenue: 0, cost: 0, expense: 0};
        var counted = 0, unset = 0, moved = 0, bad = 0;
        rows.forEach(function (row) {
            var c = calc(row);
            row._calc = c;
            var closingInput = row.querySelector('[data-f=closing]');
            closingInput.placeholder = String(c.expected);
            var commentInput = row.querySelector('[data-f=comment]');
            if (c.expense > 0) { commentInput.hidden = false; }
            else if (commentInput.value === '') { commentInput.hidden = true; }
            row.querySelector('[data-sold]').textContent = String(c.sold);
            row.querySelector('[data-money]').textContent = c.sold > 0 ? money(c.revenue) : '';
            var isBad = c.sold < 0;
            var isMoved = c.income > 0 || c.expense > 0 || c.sold !== 0;
            row.classList.toggle('is-bad', isBad);
            row.classList.toggle('is-unset', !c.isSet);
            row.classList.toggle('is-moved', isMoved);
            if (c.isSet) counted++; else unset++;
            if (isMoved) moved++;
            if (isBad) bad++;
            if (!isBad) { sum.sold += c.sold; sum.revenue += c.revenue; sum.cost += c.cost; sum.expense += c.expenseCost; }
        });
        $('[data-counted]').textContent = String(counted);
        $('[data-progress-bar]').style.width = (rows.length ? Math.round(counted / rows.length * 100) : 0) + '%';
        $('[data-count-unset]').textContent = String(unset);
        $('[data-count-moved]').textContent = String(moved);
        $('[data-count-bad]').textContent = String(bad);
        $('[data-sum-sold]').textContent = sum.sold + ' шт';
        $('[data-sum-revenue]').textContent = money(sum.revenue);
        $('[data-sum-cost]').textContent = money(sum.cost);
        $('[data-sum-expense]').textContent = money(sum.expense);
        $('[data-sum-profit]').textContent = money(sum.revenue - sum.cost - sum.expense);
        applyFilter();
        return {counted: counted, unset: unset, bad: bad};
    }

    function applyFilter() {
        rows.forEach(function (row) {
            var show = true;
            if (state.query && row.dataset.name.indexOf(state.query) === -1) show = false;
            if (state.filter === 'unset' && !row.classList.contains('is-unset')) show = false;
            if (state.filter === 'moved' && !row.classList.contains('is-moved')) show = false;
            if (state.filter === 'bad' && !row.classList.contains('is-bad')) show = false;
            row.hidden = !show;
        });
        form.querySelectorAll('[data-group]').forEach(function (g) {
            g.hidden = !g.querySelector('[data-row]:not([hidden])');
        });
    }

    // ── ввод: только цифры, выделение при фокусе, навигация стрелками/Enter ──
    form.addEventListener('input', function (e) {
        var t = e.target;
        if (t.matches('.v3-qty')) {
            var cleaned = t.value.replace(/\D+/g, '').slice(0, 9);
            if (cleaned !== t.value) t.value = cleaned;
        }
        render();
        scheduleDraft();
    });
    form.addEventListener('focusin', function (e) {
        if (e.target.matches('.v3-qty')) { setTimeout(function () { e.target.select(); }, 0); }
    });
    form.addEventListener('keydown', function (e) {
        var t = e.target;
        if (!t.matches('.v3-qty, .v3-comment')) return;
        var dir = 0;
        if (e.key === 'Enter' || e.key === 'ArrowDown') dir = 1;
        if (e.key === 'ArrowUp') dir = -1;
        if (!dir) return;
        e.preventDefault();
        var field = t.dataset.f;
        var visible = rows.filter(function (r) { return !r.hidden; });
        var idx = visible.indexOf(t.closest('[data-row]'));
        var next = visible[idx + dir];
        if (next) {
            var target = next.querySelector('[data-f=' + field + ']');
            if (target && !target.hidden) target.focus();
        }
    });

    // ── фильтры и поиск ──
    form.querySelectorAll('[data-filter]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            state.filter = btn.dataset.filter;
            form.querySelectorAll('[data-filter]').forEach(function (b) { b.classList.toggle('is-active', b === btn); });
            applyFilter();
        });
    });
    var search = $('[data-search]');
    search.addEventListener('input', function (e) { e.stopPropagation(); state.query = search.value.trim().toLowerCase(); applyFilter(); });

    var fillBtn = $('[data-fill-unset]');
    if (fillBtn) {
        fillBtn.addEventListener('click', function () {
            rows.forEach(function (row) {
                var input = row.querySelector('[data-f=closing]');
                if (input.value.trim() === '') input.value = String(calc(row).expected);
            });
            render();
            scheduleDraft();
        });
    }

    // ── черновик ──
    var draftTimer = null;
    var draftStatus = $('[data-draft-status]');
    function collect() {
        var out = {};
        rows.forEach(function (row) {
            var pid = row.querySelector('[data-f=income]').name.match(/item\[(\d+)\]/)[1];
            out[pid] = {
                income: row.querySelector('[data-f=income]').value,
                expense: row.querySelector('[data-f=expense]').value,
                closing: row.querySelector('[data-f=closing]').value,
                comment: row.querySelector('[data-f=comment]').value
            };
        });
        return out;
    }
    function scheduleDraft() {
        if (editing) return;
        clearTimeout(draftTimer);
        draftStatus.textContent = 'Сохранение…';
        draftTimer = setTimeout(function () {
            fetch(form.dataset.draftUrl, {
                method: 'POST', credentials: 'same-origin',
                headers: {'Content-Type': 'application/json', 'X-CSRF-Token': token, 'Accept': 'application/json'},
                body: JSON.stringify({item: collect()})
            }).then(function (r) { return r.json(); }).then(function (d) {
                draftStatus.textContent = d.ok ? 'Черновик сохранён ' + d.saved_at : 'Черновик не сохранён';
            }).catch(function () { draftStatus.textContent = 'Нет связи — черновик не сохранён'; });
        }, 700);
    }

    // ── блокировка ──
    var banner = $('[data-lock-banner]');
    var submitButtons = form.querySelectorAll('[data-open-confirm], [data-confirm-submit]');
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
            .then(function (d) { state.locked = !!d.locked; syncLock(); })
            .catch(function () {});
    }
    function heartbeat() {
        fetch(form.dataset.heartbeatUrl, {
            method: 'POST', credentials: 'same-origin',
            headers: {'X-CSRF-Token': token, 'Accept': 'application/json'}
        }).then(function (r) { return r.json(); }).then(function (d) {
            state.lostLock = !d.ok; syncLock();
        }).catch(function () {});
    }
    if (editing) {
        setInterval(heartbeat, 30000);
        window.addEventListener('pagehide', function () {
            if (state.submitting || !navigator.sendBeacon) return;
            var fd = new FormData();
            fd.append('_token', token);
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
        var stats = render();
        var html = '';
        var bad = rows.filter(function (r) { return r._calc.sold < 0; });
        var noReason = rows.filter(function (r) { return r._calc.expense > 0 && r._calc.comment === ''; });
        var unsetRows = rows.filter(function (r) { return !r._calc.isSet; });
        if (bad.length) {
            html += '<p class="v3-dlg-bad"><strong>Есть отрицательные продажи — исправьте:</strong></p><ul>' +
                bad.map(function (r) {
                    var c = r._calc;
                    return '<li><a href="#" data-jump="' + rows.indexOf(r) + '">' + esc(r.dataset.title) + '</a>: было ' + c.opening +
                        ' + приход ' + c.income + ' − расход ' + c.expense + ' − остаток ' + c.closing + ' = ' + c.sold + '</li>';
                }).join('') + '</ul>';
            dialog.querySelector('[data-confirm-submit]').hidden = true;
        } else {
            dialog.querySelector('[data-confirm-submit]').hidden = false;
            var sold = 0, revenue = 0;
            rows.forEach(function (r) { sold += r._calc.sold; revenue += r._calc.revenue; });
            html += '<p>Продано <strong>' + sold + ' шт</strong> на <strong>' + money(revenue) + '</strong>.</p>';
            if (editing) html += '<p>Все последующие смены будут пересчитаны от новых остатков.</p>';
            if (unsetRows.length && !editing) {
                html += '<p class="v3-dlg-warn">Остаток не введён у <strong>' + unsetRows.length + '</strong> товаров — они будут считаться без продаж (остаток = было + приход − расход).</p>';
            }
            if (noReason.length) {
                html += '<p class="v3-dlg-warn">Расход без комментария: ' + noReason.map(function (r) { return esc(r.dataset.title); }).join(', ') + '.</p>';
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
        var row = rows[parseInt(a.dataset.jump, 10)];
        row.scrollIntoView({block: 'center', behavior: 'smooth'});
        row.querySelector('[data-f=closing]').focus();
    });
    $('[data-confirm-cancel]').addEventListener('click', function () { dialog.close(); });
    form.addEventListener('submit', function () { state.submitting = true; });

    // Не отправляем форму случайным Enter в поле поиска.
    search.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });

    render();
    syncLock();
})();
