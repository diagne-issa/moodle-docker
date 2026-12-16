/**
 * URDFS - sélecteurs d'heure et de date aux couleurs de la charte.
 *
 * Chrome dessine lui-même la fenêtre de <input type="time|date"> et ignore les
 * couleurs du site. On garde le champ du navigateur (saisie au clavier, format,
 * valeur envoyée inchangés) et on remplace seulement la fenêtre :
 *   - heure : deux colonnes, heures et minutes ;
 *   - date : grille du mois, « Effacer » et « Aujourd'hui ».
 */
(function () {
    'use strict';
    var lang = (document.documentElement.lang || 'fr').slice(0, 2);
    var fr = lang === 'fr';
    var pad = function (n) { return (n < 10 ? '0' : '') + n; };
    var openPop = null;

    function fire(inp) {
        inp.dispatchEvent(new Event('input', {bubbles: true}));
        inp.dispatchEvent(new Event('change', {bubbles: true}));
    }
    function close() {
        if (openPop) { openPop.remove(); openPop = null; }
    }
    function place(pop, inp) {
        // Position fixe (la page défile dans #page, pas dans la fenêtre).
        var r = inp.getBoundingClientRect();
        pop.style.top = (r.bottom + 4) + 'px';
        pop.style.left = r.left + 'px';
        document.body.appendChild(pop);
        var pr = pop.getBoundingClientRect();
        if (pr.right > window.innerWidth - 8) {
            pop.style.left = (window.innerWidth - pr.width - 8) + 'px';
        }
        if (pr.bottom > window.innerHeight - 8 && r.top > pr.height + 8) {
            pop.style.top = (r.top - pr.height - 4) + 'px';
        }
        openPop = pop;
    }

    // --- Heure ----------------------------------------------------------
    function timePop(inp) {
        var pop = document.createElement('div');
        pop.className = 'urdfs-pick urdfs-pick--time';
        var cur = /^(\d{2}):(\d{2})/.exec(inp.value) || [null, null, null];
        var cols = [['h', 24], ['m', 60]].map(function (spec) {
            var col = document.createElement('div');
            col.className = 'urdfs-pick-col';
            for (var i = 0; i < spec[1]; i++) {
                var b = document.createElement('button');
                b.type = 'button';
                b.textContent = pad(i);
                b.dataset.k = spec[0];
                if ((spec[0] === 'h' ? cur[1] : cur[2]) === pad(i)) { b.className = 'is-on'; }
                col.appendChild(b);
            }
            pop.appendChild(col);
            return col;
        });
        pop.addEventListener('mousedown', function (e) { e.preventDefault(); });
        pop.addEventListener('click', function (e) {
            var b = e.target.closest('button');
            if (!b) { return; }
            var m = /^(\d{2}):(\d{2})/.exec(inp.value);
            var h = m ? m[1] : '08', mi = m ? m[2] : '00';
            if (b.dataset.k === 'h') { h = b.textContent; } else { mi = b.textContent; }
            inp.value = h + ':' + mi;
            fire(inp);
            b.parentNode.querySelectorAll('.is-on').forEach(function (x) { x.classList.remove('is-on'); });
            b.classList.add('is-on');
            if (b.dataset.k === 'm') { close(); }
        });
        place(pop, inp);
        cols.forEach(function (col) {
            var on = col.querySelector('.is-on');
            if (on) { col.scrollTop = on.offsetTop - col.offsetTop; }
            else if (col === cols[0]) { col.scrollTop = 8 * (col.firstChild.offsetHeight || 36); }
        });
    }

    // --- Date -----------------------------------------------------------
    var days = fr ? ['lun.', 'mar.', 'mer.', 'jeu.', 'ven.', 'sam.', 'dim.']
        : ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
    var iso = function (d) { return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()); };

    function datePop(inp) {
        var pop = document.createElement('div');
        pop.className = 'urdfs-pick urdfs-pick--date';
        var sel = /^\d{4}-\d{2}-\d{2}$/.test(inp.value) ? inp.value : '';
        var view = sel ? new Date(sel + 'T12:00:00') : new Date();
        view.setDate(1);
        var todayIso = iso(new Date());

        function render() {
            var title = new Intl.DateTimeFormat(lang, {month: 'long', year: 'numeric'}).format(view);
            var h = '<div class="urdfs-pick-head"><span>' + title + '</span>'
                + '<button type="button" data-nav="-1" aria-label="' + (fr ? 'Mois précédent' : 'Previous month') + '">&#8249;</button>'
                + '<button type="button" data-nav="1" aria-label="' + (fr ? 'Mois suivant' : 'Next month') + '">&#8250;</button></div>'
                + '<div class="urdfs-pick-grid">';
            days.forEach(function (d) { h += '<span class="urdfs-pick-dow">' + d + '</span>'; });
            var start = new Date(view);
            start.setDate(1 - ((view.getDay() + 6) % 7));
            for (var i = 0; i < 42; i++) {
                var d = new Date(start);
                d.setDate(start.getDate() + i);
                var v = iso(d), cls = [];
                if (d.getMonth() !== view.getMonth()) { cls.push('is-out'); }
                if (v === todayIso) { cls.push('is-today'); }
                if (v === sel) { cls.push('is-on'); }
                h += '<button type="button" data-d="' + v + '" class="' + cls.join(' ') + '">' + d.getDate() + '</button>';
            }
            h += '</div><div class="urdfs-pick-foot">'
                + '<button type="button" data-act="clear">' + (fr ? 'Effacer' : 'Clear') + '</button>'
                + '<button type="button" data-act="today">' + (fr ? 'Aujourd’hui' : 'Today') + '</button></div>';
            pop.innerHTML = h;
        }
        pop.addEventListener('mousedown', function (e) { e.preventDefault(); });
        pop.addEventListener('click', function (e) {
            var b = e.target.closest('button');
            if (!b) { return; }
            if (b.dataset.nav) { view.setMonth(view.getMonth() + parseInt(b.dataset.nav, 10)); render(); return; }
            if (b.dataset.act === 'clear') { inp.value = ''; fire(inp); close(); return; }
            inp.value = b.dataset.act === 'today' ? todayIso : b.dataset.d;
            fire(inp);
            close();
        });
        render();
        place(pop, inp);
    }

    // --- Branchement ----------------------------------------------------
    function enhance(inp) {
        if (inp.dataset.urdfsPick) { return; }
        inp.dataset.urdfsPick = '1';
        inp.classList.add('urdfs-pick-input');
        var btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'urdfs-pick-btn';
        btn.tabIndex = -1;
        btn.setAttribute('aria-label', inp.type === 'time' ? (fr ? 'Choisir l’heure' : 'Choose time')
            : (fr ? 'Choisir la date' : 'Choose date'));
        btn.innerHTML = inp.type === 'time' ? '<i class="fa-regular fa-clock" aria-hidden="true"></i>'
            : '<i class="fa-regular fa-calendar" aria-hidden="true"></i>';
        var wrap = document.createElement('span');
        wrap.className = 'urdfs-pick-wrap';
        inp.parentNode.insertBefore(wrap, inp);
        wrap.appendChild(inp);
        wrap.appendChild(btn);
        // Firefox affiche toujours son icône : notre bouton la recouvre, sur le fond du champ.
        if (inp.type === 'date' && /Firefox\//.test(navigator.userAgent)) {
            wrap.classList.add('urdfs-pick-ff');
        }
        btn.style.setProperty('--urdfs-pick-bg', getComputedStyle(inp).backgroundColor);
        var toggle = function (e) {
            e.preventDefault();
            var mine = openPop && openPop.urdfsFor === inp;
            close();
            if (mine || inp.disabled || inp.readOnly) { return; }
            (inp.type === 'time' ? timePop : datePop)(inp);
            openPop.urdfsFor = inp;
        };
        btn.addEventListener('click', toggle);
        inp.addEventListener('click', function (e) { if (!openPop || openPop.urdfsFor !== inp) { toggle(e); } });
        // Alt+Bas ou F4 ouvrait la fenêtre du navigateur : on ouvre la nôtre.
        inp.addEventListener('keydown', function (e) {
            if ((e.altKey && e.key === 'ArrowDown') || e.key === 'F4') { toggle(e); }
            if (e.key === 'Escape' || e.key === 'Tab') { close(); }
        });
    }

    function scan(root) {
        (root || document).querySelectorAll('input[type=time], input[type=date]').forEach(enhance);
    }
    document.addEventListener('mousedown', function (e) {
        if (openPop && !openPop.contains(e.target) && !(openPop.urdfsFor && openPop.urdfsFor.parentNode.contains(e.target))) {
            close();
        }
    });
    window.addEventListener('resize', close);
    // La page défile : la fenêtre se fermerait décalée, on la ferme.
    document.addEventListener('scroll', function (e) {
        if (openPop && !openPop.contains(e.target)) { close(); }
    }, true);
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () { scan(); });
    } else {
        scan();
    }
    // Formulaires ajoutés après coup (fenêtres modales, édition en ligne).
    new MutationObserver(function (list) {
        list.forEach(function (m) {
            m.addedNodes.forEach(function (n) { if (n.nodeType === 1) { scan(n); } });
        });
    }).observe(document.body, {childList: true, subtree: true});
})();
