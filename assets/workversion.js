/** Arbeitsversion: Rückfrage als Dialog, Kennzeichnung in Struktur und Blöcken */
(function ($) {
    'use strict';

    function json(id) {
        var el = document.getElementById(id);
        if (!el) return null;
        try { return JSON.parse(el.textContent); } catch (e) { return null; }
    }

    // „Ansicht“: Fenster im Stil von Linkmap/MediaPlace – Arbeitsversion, Live oder nebeneinander, Desktop/Handy,
    // gekoppeltes Scrollen, unten die Entscheidung. Strg-/Mittelklick öffnet wie gewohnt die Ansichtsseite im Tab.
    function esc(t) { var d = document.createElement('div'); d.textContent = null == t ? '' : String(t); return d.innerHTML; }

    function viewOverlay() {
        if (document.documentElement.hasAttribute('data-workversion-view-ready')) return;
        document.documentElement.setAttribute('data-workversion-view-ready', '');
        document.addEventListener('click', function (e) {
            var a = e.target.closest ? e.target.closest('a[data-workversion-view]') : null;
            if (!a || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey || 0 !== e.button) return;
            var data;
            try { data = JSON.parse(a.getAttribute('data-workversion-view')); } catch (err) { return; }
            e.preventDefault();
            openView(data, a);
        });
    }

    function openView(data, opener) {
        var L = data.labels, width = 1280, lock = false;
        var panes = [['work', data.work]];
        if (data.live) panes.unshift(['live', data.live]);
        var seg = function (attr, items) {
            return items.map(function (it) {
                return '<button type="button" ' + attr + '="' + it[0] + '" title="' + esc(it[2] || it[1]) + '" aria-pressed="false">' + it[1] + '</button>';
            }).join('');
        };
        var html = '<div class="wv-modal" role="dialog" aria-modal="true" aria-label="' + esc(L.title + ': ' + data.title) + '">'
            + '<div class="wv-header">'
            + '<span class="wv-title"><i class="fa-solid fa-code-compare" aria-hidden="true"></i> <span class="wv-title-text">' + esc(L.title) + '</span> <span class="wv-title-name">' + esc(data.title) + '</span></span>'
            + '<div class="wv-header-tools">'
            + (data.live ? '<div class="wv-seg" role="group" aria-label="' + esc(L.view) + '">' + seg('data-view', [['work', esc(L.work)], ['live', esc(L.live)], ['split', '<i class="fa-solid fa-table-columns" aria-hidden="true"></i> ' + esc(L.split), L.split]]) + '</div>' : '')
            + '<div class="wv-seg" role="group" aria-label="' + esc(L.device) + '">' + seg('data-width', [['1280', '<i class="fa-solid fa-desktop" aria-hidden="true"></i><span class="sr-only">' + esc(L.desktop) + '</span>', L.desktop], ['390', '<i class="fa-solid fa-mobile-screen" aria-hidden="true"></i><span class="sr-only">' + esc(L.mobile) + '</span>', L.mobile]]) + '</div>'
            + (data.live ? '<label class="wv-sync"><input type="checkbox" checked> ' + esc(L.sync) + '</label>' : '')
            + '</div>'
            + '<div class="wv-header-actions">'
            + '<button type="button" class="wv-fullscreen" title="' + esc(L.fullscreen) + '"><i class="fa-solid fa-expand" aria-hidden="true"></i><span class="sr-only">' + esc(L.fullscreen) + '</span></button>'
            + '<button type="button" class="wv-close" title="' + esc(L.close) + '"><i class="fa-solid fa-xmark" aria-hidden="true"></i><span class="sr-only">' + esc(L.close) + '</span></button>'
            + '</div></div>'
            + '<div class="wv-body" data-view="' + esc(data.view) + '">'
            + panes.map(function (p) {
                return '<section class="wv-pane" data-pane="' + p[0] + '"><div class="wv-pane-head">'
                    + '<span class="wv-badge wv-badge-' + p[0] + '">' + esc(L[p[0]]) + '</span> <span class="wv-meta">' + esc(p[1].meta) + (p[1].offline ? ' · ' + esc(L.offline) : '') + '</span>'
                    + '<a href="' + esc(p[1].src) + '" target="_blank" rel="noopener">' + esc(L.open) + ' <i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i></a>'
                    + '</div><div class="wv-frame"><iframe src="' + esc(p[1].src) + '" title="' + esc(L[p[0]]) + '"></iframe></div></section>';
            }).join('')
            + '</div>'
            + (data.actions && data.actions.length ? '<div class="wv-footer"><span class="wv-decide">' + esc(L.decide) + '</span><div class="wv-footer-actions">'
                + data.actions.map(function (act) {
                    var token = Object.keys(data.post.token).map(function (k) { return '<input type="hidden" name="' + esc(k) + '" value="' + esc(data.post.token[k]) + '">'; }).join('');
                    return '<form method="post" action="' + esc(data.post.url) + '" data-pjax="false"><input type="hidden" name="workversion_func" value="' + esc(act.func) + '">' + token
                        + '<button type="submit" class="wv-btn' + (act.primary ? ' wv-btn-primary' : '') + '"' + (act.confirm ? ' data-confirm-text="' + esc(act.confirm) + '"' : '') + (act.note ? ' title="' + esc(act.note) + '"' : '') + '>' + esc(act.label) + '</button>'
                        + (act.note ? '<span class="wv-note">' + esc(act.note) + '</span>' : '') + '</form>';
                }).join('') + '</div></div>' : '')
            + '</div>';

        // als modaler <dialog>: liegt in der obersten Ebene, auch über dem Dialog „womit beginnen?“
        var ov = document.createElement('dialog');
        ov.id = 'wv-overlay';
        ov.innerHTML = html;
        document.body.appendChild(ov);
        document.documentElement.classList.add('wv-scroll-lock');
        var modal = ov.querySelector('.wv-modal'), body = ov.querySelector('.wv-body');
        var frames = [].slice.call(ov.querySelectorAll('iframe'));

        function pressed(attr, value) { ov.querySelectorAll('button[' + attr + ']').forEach(function (b) { b.setAttribute('aria-pressed', b.getAttribute(attr) === value ? 'true' : 'false'); }); }
        function layout() {
            frames.forEach(function (f) {
                var box = f.parentNode.getBoundingClientRect();
                if (!box.width) return;
                var scale = Math.min(1, box.width / width);
                f.style.width = width + 'px';
                f.style.height = (box.height / scale) + 'px';
                f.style.transform = 'translateX(-50%) scale(' + scale + ')';
            });
        }
        function sync(from) {
            var box = ov.querySelector('.wv-sync input');
            if (lock || !box || !box.checked || 'split' !== body.getAttribute('data-view')) return;
            var w = from.contentWindow, d = w.document.documentElement, ratio = w.scrollY / Math.max(1, d.scrollHeight - w.innerHeight);
            lock = true;
            frames.forEach(function (f) { if (f !== from) { try { var t = f.contentWindow; t.scrollTo(0, ratio * (t.document.documentElement.scrollHeight - t.innerHeight)); } catch (err) {} } });
            window.requestAnimationFrame(function () { lock = false; });
        }
        function close() {
            document.removeEventListener('keydown', onKey, true);
            window.removeEventListener('resize', layout);
            if (ov.open) ov.close();
            ov.remove();
            document.documentElement.classList.remove('wv-scroll-lock');
            if (opener && opener.focus) opener.focus();
        }
        function onKey(e) { if ('Escape' === e.key) { e.preventDefault(); e.stopPropagation(); close(); } }

        frames.forEach(function (f) {
            f.addEventListener('load', function () {
                try {
                    f.contentWindow.addEventListener('scroll', function () { sync(f); }, {passive: true});
                    f.contentWindow.document.addEventListener('keydown', onKey);
                } catch (err) {}
            });
        });
        ov.querySelectorAll('button[data-view]').forEach(function (b) {
            b.addEventListener('click', function () { body.setAttribute('data-view', b.getAttribute('data-view')); pressed('data-view', b.getAttribute('data-view')); layout(); });
        });
        ov.querySelectorAll('button[data-width]').forEach(function (b) {
            b.addEventListener('click', function () { width = parseInt(b.getAttribute('data-width'), 10); pressed('data-width', String(width)); layout(); });
        });
        ov.querySelector('.wv-fullscreen').addEventListener('click', function () {
            modal.classList.toggle('wv-full');
            this.querySelector('i').className = modal.classList.contains('wv-full') ? 'fa-solid fa-compress' : 'fa-solid fa-expand';
            layout();
        });
        ov.querySelector('.wv-close').addEventListener('click', close);
        ov.addEventListener('mousedown', function (e) { if (e.target === ov) close(); });
        ov.querySelectorAll('[data-confirm-text]').forEach(function (b) {
            b.addEventListener('click', function (e) { if (!window.confirm(b.getAttribute('data-confirm-text'))) e.preventDefault(); });
        });
        ov.addEventListener('cancel', function (e) { e.preventDefault(); close(); });
        document.addEventListener('keydown', onKey, true);
        window.addEventListener('resize', layout);
        ov.showModal();
        pressed('data-view', data.view);
        pressed('data-width', '1280');
        layout();
        ov.querySelector('.wv-close').focus();
    }

    function dialog() {
        document.querySelectorAll('[data-workversion-dialog]:not([data-ready])').forEach(function (el) {
            el.setAttribute('data-ready', '');
            if (typeof el.showModal !== 'function') return;
            el.removeAttribute('open');
            el.showModal();
            el.addEventListener('cancel', function (e) {
                e.preventDefault();
                window.location.href = el.getAttribute('data-back');
            });
        });
    }

    function badge(text, title) {
        var span = document.createElement('span');
        span.className = 'workversion-mark';
        var b = document.createElement('span');
        b.className = 'workversion-badge';
        b.textContent = text;
        span.appendChild(b);
        if (title) {
            var who = document.createElement('span');
            who.className = 'workversion-who';
            who.textContent = title;
            span.appendChild(who);
        }
        return span;
    }

    function param(link, name) {
        try { return new URL(link.href, window.location.href).searchParams.get(name); } catch (e) { return null; }
    }

    function structure() {
        var data = json('workversion-structure');
        if (!data) return;
        document.querySelectorAll('td a[href]').forEach(function (a) {
            var row = a.closest('tr');
            var page = param(a, 'page') || '';
            var cell = a.closest('td');
            if (!row || !cell || a.textContent.trim() === '') return;
            if (page.indexOf('content') === 0 && !row.hasAttribute('data-workversion')) {
                var text = data.articles[param(a, 'article_id')];
                if (text && cell.classList.contains('rex-table-article-name')) {
                    row.setAttribute('data-workversion', '');
                    cell.appendChild(badge(data.label, text));
                }
            } else if (page === 'structure' && cell.classList.contains('rex-table-category') && !row.hasAttribute('data-workversion') && !param(a, 'function')) {
                var count = data.categories[param(a, 'category_id')];
                if (count) {
                    row.setAttribute('data-workversion', '');
                    cell.appendChild(badge(count, ''));
                }
            }
        });
    }

    function slices() {
        var data = json('workversion-slices');
        if (!data) return;
        Object.keys(data).forEach(function (id) {
            var title = document.querySelector('#slice' + id + ' .rex-panel-title, #slice' + id + ' .panel-title');
            if (!title || title.querySelector('.workversion-who')) return;
            var span = document.createElement('span');
            span.className = 'workversion-who';
            span.textContent = data[id];
            title.appendChild(span);
        });
    }

    /** Erinnerung unten nur zeigen, wenn die Leiste oben nicht zu sehen ist */
    var observer = null;
    function foot() {
        if (observer) observer.disconnect();
        observer = null;
        document.documentElement.classList.remove('workversion-has-foot');
        var el = document.querySelector('.workversion-foot');
        var bar = document.querySelector('.workversion-bar:not(.workversion-foot)');
        if (!el || !bar || typeof IntersectionObserver !== 'function') return;
        observer = new IntersectionObserver(function (entries) {
            var hidden = entries[entries.length - 1].isIntersecting;
            // nicht ausblenden, solange darin gearbeitet wird
            if (hidden && el.contains(document.activeElement)) return;
            el.classList.toggle('is-hidden', hidden);
            document.documentElement.classList.toggle('workversion-has-foot', !hidden && el.offsetParent !== null);
        });
        observer.observe(bar);
    }

    /** offener Block: vor dem Verlassen nachfragen */
    $(document).on('submit', '.workversion-actions form', function (e) {
        if (this.querySelector('[data-confirm]') || !document.querySelector('.rex-slice-edit form, .rex-slice-add form')) return;
        if (!window.confirm($(this).closest('[data-unsaved]').attr('data-unsaved'))) e.preventDefault();
    });

    /** Ergebnis der Aktion aus der Adresse nehmen: Neuladen oder Lesezeichen zeigt die Meldung nicht noch einmal */
    function cleanUrl() {
        var url = new URL(window.location.href);
        if (url.searchParams.get('rex-api-call') !== 'workversion') return;
        url.searchParams.delete('rex-api-call');
        url.searchParams.delete('rex-api-result');
        window.history.replaceState(window.history.state, '', url);
    }

    $(document).on('rex:ready', function () {
        cleanUrl();
        foot();
        dialog();
        viewOverlay();
        structure();
        slices();
    });
})(jQuery);
