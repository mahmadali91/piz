(function () {
    'use strict';
    // Предложение установить приложение: Android/Chrome/Edge и ПК — системное окно,
    // iPhone/iPad — подсказка «Поделиться → На экран Домой».
    var KEY = 'v3_install_dismissed';
    var WEEK = 7 * 24 * 3600 * 1000;
    var standalone = (window.matchMedia && matchMedia('(display-mode: standalone)').matches) || navigator.standalone === true;
    if (standalone) return;
    if (document.body.classList.contains('v3-focus')) return; // не мешаем форме закрытия смены

    var ua = navigator.userAgent || '';
    var isIOS = /iphone|ipad|ipod/i.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    var isIOSSafari = isIOS && /safari/i.test(ua) && !/crios|fxios|edgios|opios/i.test(ua);
    var deferred = null;
    var box = null;

    function dismissedRecently() {
        try { return Date.now() - (parseInt(localStorage.getItem(KEY), 10) || 0) < WEEK; } catch (e) { return false; }
    }
    function remember() { try { localStorage.setItem(KEY, String(Date.now())); } catch (e) {} }

    function hide() { if (box) { box.remove(); box = null; } }

    function build(kind) {
        hide();
        box = document.createElement('div');
        box.className = 'v3-install';
        box.setAttribute('role', 'dialog');
        box.setAttribute('aria-label', 'Установка приложения');
        var body;
        if (kind === 'ios') {
            body = '<p class="v3-install__text">Нажмите <b>Поделиться</b> внизу экрана, затем <b>На экран «Домой»</b>.</p>';
        } else if (kind === 'ios-other') {
            body = '<p class="v3-install__text">Откройте эту страницу в Safari: Поделиться, затем <b>На экран «Домой»</b>.</p>';
        } else {
            body = '<p class="v3-install__text">Откроется как обычное приложение, без адресной строки и с быстрым запуском.</p>';
        }
        box.innerHTML =
            '<div class="v3-install__mark">Д</div>' +
            '<div class="v3-install__body"><strong>Установить КИОСК ДОНЕР</strong>' + body + '</div>' +
            '<div class="v3-install__actions">' +
            (kind === 'native' ? '<button type="button" class="btn btn--primary" data-install-go>Установить</button>' : '') +
            '<button type="button" class="btn btn--ghost" data-install-later>' + (kind === 'native' ? 'Не сейчас' : 'Понятно') + '</button>' +
            '</div>';
        document.body.appendChild(box);
        box.querySelector('[data-install-later]').addEventListener('click', function () { remember(); hide(); });
        var go = box.querySelector('[data-install-go]');
        if (go) {
            go.addEventListener('click', function () {
                if (!deferred) return;
                deferred.prompt();
                deferred.userChoice.then(function (choice) {
                    deferred = null;
                    if (choice && choice.outcome !== 'accepted') remember();
                    hide();
                    syncTrigger();
                });
            });
        }
    }

    var triggers = Array.prototype.slice.call(document.querySelectorAll('[data-install-trigger]'));
    function syncTrigger() {
        var available = !!deferred || isIOS;
        triggers.forEach(function (t) { t.hidden = !available; });
    }
    function show() {
        if (deferred) build('native');
        else if (isIOSSafari) build('ios');
        else if (isIOS) build('ios-other');
    }

    triggers.forEach(function (t) { t.addEventListener('click', function () { show(); }); });

    window.addEventListener('beforeinstallprompt', function (e) {
        e.preventDefault();
        deferred = e;
        syncTrigger();
        if (!dismissedRecently()) show();
    });
    window.addEventListener('appinstalled', function () { deferred = null; hide(); syncTrigger(); try { localStorage.removeItem(KEY); } catch (e) {} });

    if (isIOS) {
        syncTrigger();
        if (!dismissedRecently()) setTimeout(show, 1500);
    }
})();
