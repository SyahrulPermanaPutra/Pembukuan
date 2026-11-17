/* Website publik Degan Ndhul: navigasi, tab menu, pencari outlet, status buka. Tanpa dependensi. */
(function () {
    'use strict';

    document.documentElement.classList.add('js');

    /* ---------- Navigasi ---------- */
    var nav = document.getElementById('nav');
    var links = document.getElementById('navLinks');
    var toggle = document.getElementById('navToggle');
    function setMenu(open) {
        links.classList.toggle('open', open);
        toggle.setAttribute('aria-expanded', String(open));
        toggle.querySelector('use').setAttribute('href', open ? '#i-x' : '#i-menu');
    }
    toggle.addEventListener('click', function () { setMenu(!links.classList.contains('open')); });
    links.querySelectorAll('a').forEach(function (a) { a.addEventListener('click', function () { setMenu(false); }); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') { setMenu(false); } });
    function onScroll() { nav.classList.toggle('is-scrolled', window.scrollY > 48); }
    onScroll();
    window.addEventListener('scroll', onScroll, { passive: true });

    /* ---------- Muncul saat discroll ---------- */
    var revealables = document.querySelectorAll('.reveal');
    if ('IntersectionObserver' in window) {
        var io = new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                if (entry.isIntersecting) { entry.target.classList.add('in'); io.unobserve(entry.target); }
            });
        }, { threshold: 0.12, rootMargin: '0px 0px -40px 0px' });
        revealables.forEach(function (el) { io.observe(el); });
    } else {
        revealables.forEach(function (el) { el.classList.add('in'); });
    }

    /* ---------- Tab kategori menu (klik + panah kiri/kanan) ---------- */
    var tabs = Array.prototype.slice.call(document.querySelectorAll('.cat[role="tab"]'));
    function selectTab(tab, focus) {
        tabs.forEach(function (t) {
            var on = t === tab;
            t.setAttribute('aria-selected', String(on));
            t.tabIndex = on ? 0 : -1;
            document.getElementById(t.getAttribute('aria-controls')).hidden = !on;
        });
        if (focus) { tab.focus(); }
    }
    tabs.forEach(function (tab, i) {
        tab.addEventListener('click', function () { selectTab(tab); });
        tab.addEventListener('keydown', function (e) {
            var step = { ArrowRight: 1, ArrowDown: 1, ArrowLeft: -1, ArrowUp: -1 }[e.key];
            if (!step) { return; }
            e.preventDefault();
            selectTab(tabs[(i + step + tabs.length) % tabs.length], true);
        });
    });

    /* ---------- Status buka (WIB) ---------- */
    function minutesWib() {
        var parts = new Intl.DateTimeFormat('en-GB', { timeZone: 'Asia/Jakarta', hour: '2-digit', minute: '2-digit', hourCycle: 'h23' }).formatToParts(new Date());
        var get = function (type) { return parseInt(parts.find(function (p) { return p.type === type; }).value, 10); };
        return get('hour') * 60 + get('minute');
    }
    function toMinutes(hhmm) { var p = hhmm.split(':'); return parseInt(p[0], 10) * 60 + parseInt(p[1], 10); }
    function isOpen(open, close, now) {
        var o = toMinutes(open), c = toMinutes(close);
        return c > o ? now >= o && now < c : now >= o || now < c;
    }
    function refreshStatus() {
        var now = minutesWib();
        var anyOpen = false;
        document.querySelectorAll('[data-open][data-close]').forEach(function (chip) {
            var open = isOpen(chip.dataset.open, chip.dataset.close, now);
            anyOpen = anyOpen || open;
            chip.classList.toggle('chip-open', open);
            chip.classList.toggle('chip-closed', !open);
            chip.textContent = chip.classList.contains('chip-xs') ? (open ? 'Buka' : 'Tutup') : (open ? 'Sedang buka' : 'Sedang tutup');
        });
        var dot = document.querySelector('[data-live-dot]');
        var text = document.querySelector('[data-live-text]');
        if (dot && text) {
            dot.classList.toggle('off', !anyOpen);
            text.textContent = (anyOpen ? 'Sedang buka sekarang' : 'Sedang tutup') + ' · buka setiap hari';
        }
    }
    refreshStatus();
    setInterval(refreshStatus, 60000);

    /* ---------- Pencari outlet ---------- */
    var finder = document.querySelector('[data-finder]');
    if (!finder) { return; }

    var list = finder.querySelector('[data-finder-list]');
    var items = Array.prototype.slice.call(list.querySelectorAll('li[data-outlet]'));
    var search = finder.querySelector('[data-finder-search]');
    var nearBtn = finder.querySelector('[data-finder-near]');
    var status = finder.querySelector('[data-finder-status]');
    var empty = finder.querySelector('[data-finder-empty]');
    var mobile = window.matchMedia('(max-width: 1024px)');

    function select(item, opts) {
        opts = opts || {};
        items.forEach(function (li) {
            var on = li === item;
            li.setAttribute('aria-selected', String(on));
            li.tabIndex = on ? 0 : -1;
        });
        finder.querySelectorAll('[data-detail]').forEach(function (card) {
            card.hidden = card.dataset.detail !== item.dataset.outlet;
        });
        if (opts.focus) { item.focus({ preventScroll: true }); }
        item.scrollIntoView({ block: 'nearest', inline: 'nearest', behavior: 'smooth' });
        if (opts.reveal && mobile.matches) {
            finder.querySelector('[data-detail="' + item.dataset.outlet + '"]').scrollIntoView({ block: 'start', behavior: 'smooth' });
        }
    }
    function visibleItems() { return items.filter(function (li) { return !li.hidden; }); }

    items.forEach(function (li) {
        li.addEventListener('click', function () { select(li, { reveal: true }); });
        li.addEventListener('keydown', function (e) {
            var visible = visibleItems();
            var i = visible.indexOf(li);
            var step = { ArrowDown: 1, ArrowRight: 1, ArrowUp: -1, ArrowLeft: -1 }[e.key];
            if (step) {
                e.preventDefault();
                select(visible[(i + step + visible.length) % visible.length], { focus: true });
            } else if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                select(li, { reveal: true });
            }
        });
    });

    search.addEventListener('input', function () {
        var q = search.value.trim().toLowerCase();
        items.forEach(function (li) { li.hidden = q !== '' && li.dataset.search.indexOf(q) === -1; });
        var visible = visibleItems();
        empty.hidden = visible.length > 0;
        if (visible.length && visible.indexOf(list.querySelector('[aria-selected="true"]')) === -1) { select(visible[0]); }
    });

    function distanceKm(lat1, lng1, lat2, lng2) {
        var rad = Math.PI / 180;
        var dLat = (lat2 - lat1) * rad, dLng = (lng2 - lng1) * rad;
        var a = Math.sin(dLat / 2) * Math.sin(dLat / 2) + Math.cos(lat1 * rad) * Math.cos(lat2 * rad) * Math.sin(dLng / 2) * Math.sin(dLng / 2);
        return 6371 * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
    }

    if (!('geolocation' in navigator)) {
        nearBtn.hidden = true;
    }
    nearBtn.addEventListener('click', function () {
        nearBtn.setAttribute('aria-busy', 'true');
        status.textContent = 'Mencari lokasimu…';
        navigator.geolocation.getCurrentPosition(function (pos) {
            var lat = pos.coords.latitude, lng = pos.coords.longitude;
            items.forEach(function (li) {
                var has = li.dataset.lat !== '' && li.dataset.lng !== '';
                li._km = has ? distanceKm(lat, lng, parseFloat(li.dataset.lat), parseFloat(li.dataset.lng)) : Infinity;
                li.querySelector('[data-dist]').textContent = has ? li._km.toFixed(li._km < 10 ? 1 : 0).replace('.', ',') + ' km' : '';
            });
            items.sort(function (a, b) { return a._km - b._km; });
            items.forEach(function (li) { list.appendChild(li); });
            var nearest = visibleItems()[0] || items[0];
            select(nearest);
            list.scrollTo({ top: 0, left: 0, behavior: 'smooth' });
            status.textContent = isFinite(nearest._km) ? 'Diurutkan dari yang terdekat.' : 'Lokasi outlet belum lengkap, urutan tidak berubah.';
            nearBtn.removeAttribute('aria-busy');
        }, function () {
            status.textContent = 'Lokasi tidak bisa diakses. Pilih outlet dari daftar.';
            nearBtn.removeAttribute('aria-busy');
        }, { enableHighAccuracy: false, timeout: 10000, maximumAge: 300000 });
    });
})();
