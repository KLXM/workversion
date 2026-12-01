/** Arbeitsversion: Rückfrage als Dialog, Kennzeichnung in Struktur und Blöcken */
(function ($) {
    'use strict';

    function json(id) {
        var el = document.getElementById(id);
        if (!el) return null;
        try { return JSON.parse(el.textContent); } catch (e) { return null; }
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
        structure();
        slices();
    });
})(jQuery);
