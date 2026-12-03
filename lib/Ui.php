<?php

namespace KLXM\WorkVersion;

use rex;
use rex_article;
use rex_article_revision;
use rex_csrf_token;
use rex_extension_point;
use rex_i18n;
use rex_response;
use rex_sql;
use rex_url;

/**
 * Oberfläche im Backend: Leiste und Rückfrage im Artikel, Kennzeichnung in der Struktur.
 */
final class Ui
{
    /** So lange fragt der Artikel nicht erneut, womit man beginnen möchte */
    private const ASK_AGAIN = 1800;

    /** STRUCTURE_CONTENT_HEADER: immer in der Arbeitsversion bearbeiten */
    public static function contentHeader(rex_extension_point $ep): void
    {
        if ('content/edit' !== $ep->getParam('page')) {
            return;
        }
        $articleId = (int) $ep->getParam('article_id');
        $clangId = (int) $ep->getParam('clang');
        if (0 === $articleId) {
            return;
        }
        if (WorkVersion::isExcluded($articleId)) {
            rex_article_revision::setSessionArticleRevision($articleId, rex_article_revision::LIVE);
            $ep->setParam('slice_revision', rex_article_revision::LIVE);
            return;
        }
        if (!self::mayEdit($articleId, $clangId)) {
            return;
        }

        $version = WorkVersion::get($articleId, $clangId);
        $version->prepare();
        rex_article_revision::setSessionArticleRevision($articleId, rex_article_revision::WORK);
        $ep->setParam('slice_revision', rex_article_revision::WORK);

        // Verweise auf einen Live-Block (z. B. „in Verwendung“) führen zum passenden Block der Arbeitsversion
        $sliceId = (int) $ep->getParam('slice_id');
        if ($sliceId > 0) {
            $row = rex_sql::factory()->getArray('SELECT revision FROM ' . rex::getTable('article_slice') . ' WHERE id = ? AND article_id = ?', [$sliceId, $articleId])[0] ?? null;
            if (null !== $row && rex_article_revision::LIVE === (int) $row['revision']) {
                $params = ['article_id' => $articleId, 'clang' => $clangId, 'ctype' => $ep->getParam('ctype')];
                $workId = $version->workSliceFor($sliceId);
                if (!rex_request('save', 'bool') && null !== $workId) {
                    $params += ['slice_id' => $workId, 'function' => $ep->getParam('function')];
                } elseif (rex_request('save', 'bool')) {
                    $params['warning'] = rex_i18n::rawMsg('workversion_live_slice');
                }
                rex_response::sendRedirect(rex_url::backendPage('content/edit', $params, false) . (null !== $workId ? '#slice' . $workId : ''));
            }
        }
    }

    /** STRUCTURE_CONTENT_BEFORE_SLICES: Leiste des Cores durch unsere ersetzen */
    public static function beforeSlices(rex_extension_point $ep): ?string
    {
        if ('content/edit' !== $ep->getParam('page')) {
            return null;
        }
        $subject = (string) preg_replace('#<nav class="navbar [^"]*rex-state-(?:inprogress|live)[^"]*">.*?</nav>#s', '', (string) $ep->getSubject());
        $articleId = (int) $ep->getParam('article_id');
        $clangId = (int) $ep->getParam('clang');
        if (WorkVersion::isExcluded($articleId) || !self::mayEdit($articleId, $clangId)) {
            return $subject;
        }

        $version = WorkVersion::get($articleId, $clangId);
        $version->touch();
        $open = $version->isOpen();
        $ask = $open && self::mustAsk($articleId, $clangId, $version);
        if (!$ask) {
            self::remember($articleId, $clangId);
        }

        if ([] === $version->slices(WorkVersion::WORK) && $version->hasLive()) {
            // gerade wurde der letzte Block gelöscht: leer heißt, Live wird geholt
            $version->prepare();
        }

        return $subject . self::bar($version, $open, (int) $ep->getParam('ctype')) . ($ask ? self::dialog($version, (int) $ep->getParam('ctype')) : '') . self::sliceData($version);
    }

    /** STRUCTURE_CONTENT_AFTER_SLICES: am Seitenende noch einmal ans Veröffentlichen erinnern */
    public static function afterSlices(rex_extension_point $ep): ?string
    {
        $articleId = (int) $ep->getParam('article_id');
        $clangId = (int) $ep->getParam('clang');
        if ('content/edit' !== $ep->getParam('page') || WorkVersion::isExcluded($articleId) || !self::mayEdit($articleId, $clangId)) {
            return null;
        }
        $version = WorkVersion::get($articleId, $clangId);
        if (!$version->isOpen()) {
            return null;
        }

        return $ep->getSubject() . '<section class="workversion-bar workversion-foot is-open" data-unsaved="' . rex_i18n::msg('workversion_unsaved') . '" aria-label="' . rex_i18n::msg('workversion_foot_label') . '"><strong class="workversion-badge">' . rex_i18n::msg('workversion_badge') . '</strong><span class="workversion-state">' . rex_i18n::msg('workversion_foot') . '</span><span class="workversion-actions">'
            . self::viewLink($version, 'btn btn-default', '', (int) $ep->getParam('ctype'), 'edit') . self::form($version, (int) $ep->getParam('ctype'), 'publish', rex_i18n::msg('workversion_publish'), 'btn btn-save') . '</span></section>';
    }

    /** PAGE_STRUCTURE_HEADER: offene Arbeitsversionen kennzeichnen */
    public static function structureHeader(rex_extension_point $ep): string
    {
        WorkVersion::cleanup();
        $open = WorkVersion::open(rex::requireUser());
        $clangId = (int) $ep->getParam('clang');
        $articles = [];
        $categories = [];
        foreach ($open as $item) {
            if ($item['clang_id'] !== $clangId) {
                continue;
            }
            $articles[$item['article_id']] = rex_i18n::rawMsg('workversion_last', WorkVersion::userName($item['user']), self::date($item['date']));
            foreach ($item['path'] as $categoryId) {
                $categories[$categoryId] = ($categories[$categoryId] ?? 0) + 1;
            }
        }
        $labels = [];
        foreach ($categories as $id => $count) {
            $labels[$id] = 1 === $count ? rex_i18n::rawMsg('workversion_in_category_one') : rex_i18n::rawMsg('workversion_in_category', (string) $count);
        }

        $html = '<script type="application/json" id="workversion-structure">' . json_encode(
            ['articles' => (object) $articles, 'categories' => (object) $labels, 'label' => rex_i18n::rawMsg('workversion_badge')],
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE,
        ) . '</script>';
        if ([] === $open) {
            return (string) $ep->getSubject() . $html;
        }

        $rows = '';
        foreach ($open as $item) {
            $article = rex_article::get($item['article_id'], $item['clang_id']);
            if (null === $article) {
                continue;
            }
            $parent = $article->getCategory();
            $rows .= '<li><a href="' . rex_url::backendPage('content/edit', ['article_id' => $item['article_id'], 'clang' => $item['clang_id'], 'category_id' => $item['category_id']]) . '">' . rex_escape($article->getName()) . '</a>'
                . (null !== $parent && !$article->isStartArticle() ? ' <span class="workversion-path">' . rex_escape($parent->getName()) . '</span>' : '')
                . ' <span class="workversion-who">' . rex_escape(rex_i18n::rawMsg('workversion_last', WorkVersion::userName($item['user']), self::date($item['date']))) . '</span></li>';
        }
        $html .= '<details class="workversion-open"><summary>' . rex_i18n::msg('workversion_open_list') . ' <span class="workversion-count">' . count($open) . '</span></summary><ul>' . $rows . '</ul></details>';

        return (string) $ep->getSubject() . $html;
    }

    public static function remember(int $articleId, int $clangId): void
    {
        $seen = (array) rex::getProperty('login')->getSessionVar('workversion', []);
        $seen[$articleId . '_' . $clangId] = time();
        rex::getProperty('login')->setSessionVar('workversion', $seen);
    }

    private static function mustAsk(int $articleId, int $clangId, WorkVersion $version): bool
    {
        $seen = (int) (((array) rex::getProperty('login')->getSessionVar('workversion', []))[$articleId . '_' . $clangId] ?? 0);
        if (0 === $seen || time() - $seen > self::ASK_AGAIN) {
            return true;
        }
        // inzwischen hat jemand anderes daran gearbeitet
        $last = $version->lastWork();

        return $last['user'] !== rex::requireUser()->getLogin() && (int) strtotime($last['date']) > $seen;
    }

    private static function bar(WorkVersion $version, bool $open, int $ctype): string
    {
        $last = $version->lastWork();
        $state = $open
            ? rex_i18n::msg('workversion_last', WorkVersion::userName($last['user']), self::date($last['date']))
            : rex_i18n::msg($version->hasLive() ? 'workversion_clean' : 'workversion_new');
        $actions = self::viewLink($version, 'btn btn-default', '', $ctype, 'edit');
        if ($open) {
            if ($version->hasLive()) {
                $actions .= self::form($version, $ctype, 'discard', rex_i18n::msg('workversion_discard'), 'btn btn-default', rex_i18n::msg('workversion_discard_confirm'));
            }
            $actions .= self::form($version, $ctype, 'publish', rex_i18n::msg('workversion_publish'), 'btn btn-save');
        }

        return '<section class="workversion-bar' . ($open ? ' is-open' : '') . '" data-unsaved="' . rex_i18n::msg('workversion_unsaved') . '" aria-label="' . rex_i18n::msg('workversion_badge') . '"><strong class="workversion-badge">' . rex_i18n::msg('workversion_badge') . '</strong><span class="workversion-state">' . $state . '</span><span class="workversion-actions">' . $actions . '</span></section>';
    }

    /**
     * Knopf „Ansicht“: öffnet im Backend ein Fenster im Stil von Linkmap/MediaPlace mit Arbeitsversion, Live oder beiden
     * nebeneinander. Ohne JavaScript (oder mit Strg/Mittelklick) die eigenständige Ansichtsseite im neuen Tab.
     */
    private static function viewLink(WorkVersion $version, string $class, string $view = '', int $ctype = 1, string $context = ''): string
    {
        $url = rex_url::backendController(['rex-api-call' => 'workversion_compare', 'article_id' => $version->articleId, 'clang' => $version->clangId] + ('' !== $view ? ['view' => $view] : []));
        $article = rex_article::get($version->articleId, $version->clangId);
        $src = static fn (array $extra): string => rex_url::frontendController(['article_id' => $version->articleId, 'clang' => $version->clangId] + $extra, false);
        $meta = static fn (array $last): string => rex_i18n::rawMsg('workversion_last', WorkVersion::userName($last['user']), self::date($last['date']));
        $hasLive = $version->hasLive();
        $data = [
            'title' => (string) $article?->getName(),
            'view' => $hasLive ? (in_array($view, ['work', 'live', 'split'], true) ? $view : ($version->isOpen() ? 'split' : 'work')) : 'work',
            'work' => ['src' => $src(['rex_version' => WorkVersion::WORK]), 'meta' => $meta($version->lastWork())],
            'live' => $hasLive ? ['src' => $src([]), 'meta' => $meta($version->lastLive()), 'offline' => !$article?->isOnline()] : null,
            'labels' => [
                'title' => rex_i18n::rawMsg('workversion_view'),
                'work' => rex_i18n::rawMsg('workversion_compare_work'),
                'live' => rex_i18n::rawMsg('workversion_compare_live'),
                'split' => rex_i18n::rawMsg('workversion_compare_split'),
                'view' => rex_i18n::rawMsg('workversion_compare_view'),
                'device' => rex_i18n::rawMsg('workversion_compare_device'),
                'desktop' => rex_i18n::rawMsg('workversion_compare_desktop'),
                'mobile' => rex_i18n::rawMsg('workversion_compare_mobile'),
                'sync' => rex_i18n::rawMsg('workversion_compare_sync'),
                'open' => rex_i18n::rawMsg('workversion_compare_open'),
                'offline' => rex_i18n::rawMsg('workversion_compare_offline'),
                'fullscreen' => rex_i18n::rawMsg('workversion_fullscreen'),
                'close' => rex_i18n::rawMsg('workversion_close'),
                'decide' => rex_i18n::rawMsg('ask' === $context ? 'workversion_decide_ask' : 'workversion_decide_edit'),
            ],
            'actions' => self::viewActions($version, $context),
            'post' => [
                'url' => rex_url::backendPage('content/edit', ['article_id' => $version->articleId, 'clang' => $version->clangId, 'ctype' => $ctype, 'rex-api-call' => 'workversion'], false),
                'token' => rex_csrf_token::factory(\rex_api_workversion::class)->getUrlParams(),
            ],
        ];

        return '<a' . ('' !== $class ? ' class="' . $class . '"' : '') . ' href="' . $url . '" target="_blank" rel="noopener" data-workversion-view="' . rex_escape(json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) . '"><i class="rex-icon fa-columns" aria-hidden="true"></i> ' . rex_i18n::msg('workversion_view') . '</a>';
    }

    /**
     * Entscheidungen im Ansichtsfenster: beim Öffnen (Dialog) weiterbearbeiten/frisch aus Live, beim Bearbeiten verwerfen/veröffentlichen.
     *
     * @return list<array{func: string, label: string, note: string, primary: bool, confirm: string}>
     */
    private static function viewActions(WorkVersion $version, string $context): array
    {
        if (!$version->isOpen()) {
            return [];
        }
        $work = $version->lastWork();
        $live = $version->lastLive();
        $hasLive = $version->hasLive();
        if ('ask' === $context) {
            $liveNewer = $hasLive && (int) strtotime((string) $live['date']) > (int) strtotime((string) $work['date']);
            $actions = [['func' => 'continue', 'label' => rex_i18n::rawMsg('workversion_continue'), 'note' => $liveNewer ? rex_i18n::rawMsg('workversion_live_newer', self::date((string) $live['date'])) : '', 'primary' => !$liveNewer, 'confirm' => '']];
            if ($hasLive) {
                $actions[] = ['func' => 'fresh', 'label' => rex_i18n::rawMsg('workversion_fresh'), 'note' => rex_i18n::rawMsg('workversion_fresh_notice', WorkVersion::userName($work['user'])), 'primary' => $liveNewer, 'confirm' => ''];
            }

            return $actions;
        }
        $actions = [];
        if ($hasLive) {
            $actions[] = ['func' => 'discard', 'label' => rex_i18n::rawMsg('workversion_discard'), 'note' => rex_i18n::rawMsg('workversion_discard_note'), 'primary' => false, 'confirm' => rex_i18n::rawMsg('workversion_discard_confirm')];
        }
        $actions[] = ['func' => 'publish', 'label' => rex_i18n::rawMsg('workversion_publish'), 'note' => rex_i18n::rawMsg('workversion_publish_note'), 'primary' => true, 'confirm' => ''];

        return $actions;
    }

    /**
     * Ansichtsseite: Arbeitsversion, Live oder nebeneinander; Desktop oder Handy; Scrollen gekoppelt.
     * Beide Fassungen laden über den Host des Backends (Rahmen trotz „X-Frame-Options: SAMEORIGIN“).
     */
    public static function comparePage(WorkVersion $version, string $view = ''): string
    {
        $article = rex_article::get($version->articleId, $version->clangId);
        $hasLive = $version->hasLive();
        $view = in_array($view, ['work', 'live', 'split'], true) ? $view : ($hasLive && $version->isOpen() ? 'split' : 'work');
        if (!$hasLive) {
            $view = 'work';
        }
        $src = static fn (array $extra): string => rex_url::frontendController(['article_id' => $version->articleId, 'clang' => $version->clangId] + $extra, false);
        $pane = static fn (string $key, string $label, array $last, string $url, string $note = ''): string => '<section class="wvc-pane" data-pane="' . $key . '"><header><strong>' . $label . '</strong> <span>'
            . rex_escape(rex_i18n::rawMsg('workversion_last', WorkVersion::userName($last['user']), self::date($last['date']))) . $note . '</span>'
            . ' <a href="' . rex_escape($url) . '" target="_blank" rel="noopener">' . rex_i18n::msg('workversion_compare_open') . '</a></header>'
            . '<div class="wvc-frame"><iframe src="' . rex_escape($url) . '" title="' . rex_escape($label) . '"></iframe></div></section>';
        $title = rex_i18n::msg('workversion_view_title', (string) $article?->getName());
        $button = static fn (string $attr, string $value, string $label, bool $on): string => '<button type="button" ' . $attr . '="' . $value . '" aria-pressed="' . ($on ? 'true' : 'false') . '">' . $label . '</button>';

        $views = $hasLive
            ? '<div class="wvc-tools" role="group" aria-label="' . rex_i18n::msg('workversion_compare_view') . '">'
                . $button('data-view', 'work', rex_i18n::msg('workversion_compare_work'), 'work' === $view)
                . $button('data-view', 'live', rex_i18n::msg('workversion_compare_live'), 'live' === $view)
                . $button('data-view', 'split', rex_i18n::msg('workversion_compare_split'), 'split' === $view) . '</div>'
            : '';
        $panes = $pane('work', rex_i18n::msg('workversion_compare_work'), $version->lastWork(), $src(['rex_version' => WorkVersion::WORK]))
            . ($hasLive ? $pane('live', rex_i18n::msg('workversion_compare_live'), $version->lastLive(), $src([]), $article?->isOnline() ? '' : ' · ' . rex_i18n::msg('workversion_compare_offline')) : '');

        return '<!doctype html><html lang="' . rex_escape(rex_i18n::getLanguage()) . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>' . $title . '</title>'
            . '<style>' . self::COMPARE_CSS . '</style></head><body>'
            . '<div class="wvc-bar"><h1>' . $title . '</h1>' . $views
            . '<div class="wvc-tools" role="group" aria-label="' . rex_i18n::msg('workversion_compare_device') . '">'
            . $button('data-width', '1280', rex_i18n::msg('workversion_compare_desktop'), true)
            . $button('data-width', '390', rex_i18n::msg('workversion_compare_mobile'), false) . '</div>'
            . ($hasLive ? '<label class="wvc-sync"><input type="checkbox" data-sync checked> ' . rex_i18n::msg('workversion_compare_sync') . '</label>' : '')
            . '<button type="button" class="wvc-close" data-close aria-label="' . rex_i18n::msg('workversion_close') . '" title="' . rex_i18n::msg('workversion_close') . '">&times;</button>'
            . '</div><main class="wvc" data-view="' . $view . '">' . $panes . '</main>'
            . '<script>' . self::COMPARE_JS . '</script></body></html>';
    }

    private const COMPARE_CSS = <<<'CSS'
        :root{--bg:#e9edf2;--modal:#fff;--head:#324050;--bar:#f3f6fb;--border:#dfe3e9;--text:#324050;--muted:#566270;--link:#1f6fb2;--live:var(--rex-color-success-text,#1e7a4a);--work:color-mix(in srgb,var(--rex-color-warning,#f0b400) 45%,var(--text));--work-bg:var(--rex-color-warning-subtle,rgb(240 180 0 / .14))}
        @media (prefers-color-scheme:dark){:root{--bg:#151a23;--modal:#1a202c;--head:#2d3748;--bar:#212836;--border:#3a4557;--text:#d5dbe3;--muted:#a3adba;--link:#7abaec;--live:var(--rex-color-success-text,#4cc787);--work-bg:var(--rex-color-warning-subtle,rgb(240 180 0 / .16))}}
        *{box-sizing:border-box}html,body{height:100%;margin:0}
        body{display:flex;flex-direction:column;font:13px/1.4 system-ui,-apple-system,"Segoe UI",sans-serif;color:var(--text);background:var(--modal)}
        .wvc-bar{display:flex;flex-wrap:wrap;align-items:center;gap:8px 14px;min-height:48px;padding:8px 10px 8px 14px;background:var(--head);color:#fff}
        .wvc-bar h1{flex:1 1 auto;margin:0;font-size:15px;font-weight:600}
        .wvc-tools{display:inline-flex;border:1px solid rgba(255,255,255,.25);border-radius:3px;overflow:hidden}
        .wvc-tools button{height:30px;padding:0 12px;border:0;border-left:1px solid rgba(255,255,255,.25);background:rgba(255,255,255,.08);color:#fff;font:inherit;cursor:pointer}
        .wvc-tools button:first-child{border-left:0}
        .wvc-tools button:hover{background:rgba(255,255,255,.2)}
        .wvc-tools button[aria-pressed=true]{background:#fff;color:#324050;font-weight:600}
        .wvc-sync{display:inline-flex;align-items:center;gap:6px;white-space:nowrap}
        .wvc-close{width:32px;height:32px;padding:0;border:0;border-radius:3px;background:transparent;color:#fff;font:24px/1 system-ui,sans-serif;opacity:.85;cursor:pointer}
        .wvc-close:hover{background:rgba(255,255,255,.12);opacity:1}
        button:focus-visible,a:focus-visible,input:focus-visible{outline:2px solid #8cc4f0;outline-offset:2px}
        .wvc{display:flex;flex:1;min-height:0;gap:1px;background:var(--border)}
        .wvc[data-view=work] [data-pane=live],.wvc[data-view=live] [data-pane=work]{display:none}
        .wvc [data-pane=live]{order:-1}
        .wvc-pane{display:flex;flex-direction:column;flex:1 1 50%;min-width:0;background:var(--modal)}
        .wvc-pane header{display:flex;align-items:center;gap:8px;padding:6px 12px;border-bottom:1px solid var(--border);background:var(--bar)}
        .wvc-pane[data-pane=work] header{background:var(--work-bg)}
        .wvc-pane header strong{display:inline-flex;align-items:center;gap:6px;color:var(--live)}
        .wvc-pane[data-pane=work] header strong{color:var(--work)}
        .wvc-pane header strong::before{content:"";width:8px;height:8px;border-radius:50%;background:currentColor}
        .wvc-pane header span{flex:1;min-width:0;color:var(--muted);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
        .wvc-pane header a{color:var(--link);white-space:nowrap}
        .wvc-frame{position:relative;flex:1;min-height:0;overflow:hidden;background:var(--bg)}
        .wvc-frame iframe{position:absolute;top:0;left:50%;border:0;background:#fff;transform-origin:top center}
        @media (max-width:760px){.wvc{flex-direction:column}}
        CSS;

    private const COMPARE_JS = <<<'JS'
        (function () {
            var frames = [].slice.call(document.querySelectorAll('.wvc-frame iframe'));
            var width = 1280, lock = false;
            function layout() {
                frames.forEach(function (f) {
                    var box = f.parentNode.getBoundingClientRect();
                    if (!box.width) return;
                    var scale = Math.min(1, box.width / width);
                    f.style.width = width + 'px';
                    f.style.height = (box.height / scale) + 'px';
                    f.style.transform = 'translateX(-50%) scale(' + scale + ')';
                    f.style.transformOrigin = 'top center';
                });
            }
            function sync(from) {
                var box = document.querySelector('[data-sync]');
                if (lock || !box || !box.checked) return;
                var w = from.contentWindow, d = w.document.documentElement;
                var ratio = w.scrollY / Math.max(1, d.scrollHeight - w.innerHeight);
                lock = true;
                frames.forEach(function (f) {
                    if (f === from) return;
                    try { var t = f.contentWindow, td = t.document.documentElement; t.scrollTo(0, ratio * (td.scrollHeight - t.innerHeight)); } catch (e) {}
                });
                window.requestAnimationFrame(function () { lock = false; });
            }
            frames.forEach(function (f) {
                f.addEventListener('load', function () {
                    try { f.contentWindow.addEventListener('scroll', function () { sync(f); }, {passive: true}); } catch (e) {}
                });
            });
            var main = document.querySelector('.wvc');
            document.querySelectorAll('[data-view]').forEach(function (b) {
                if (b === main) return;
                b.addEventListener('click', function () {
                    main.setAttribute('data-view', b.getAttribute('data-view'));
                    document.querySelectorAll('button[data-view]').forEach(function (x) { x.setAttribute('aria-pressed', x === b ? 'true' : 'false'); });
                    try { var u = new URL(window.location.href); u.searchParams.set('view', b.getAttribute('data-view')); history.replaceState(null, '', u); } catch (e) {}
                    layout();
                });
            });
            document.querySelectorAll('[data-width]').forEach(function (b) {
                b.addEventListener('click', function () {
                    width = parseInt(b.getAttribute('data-width'), 10);
                    document.querySelectorAll('[data-width]').forEach(function (x) { x.setAttribute('aria-pressed', x === b ? 'true' : 'false'); });
                    layout();
                });
            });
            // Schließen: im Overlay das Backend benachrichtigen, im eigenen Tab den Tab schließen
            function close() {
                if (window.parent !== window) { window.parent.postMessage({workversion: 'close'}, window.location.origin); return; }
                window.close();
                if (!window.closed && history.length > 1) history.back();
            }
            document.querySelector('[data-close]').addEventListener('click', close);
            function onKey(e) { if ('Escape' === e.key) close(); }
            document.addEventListener('keydown', onKey);
            frames.forEach(function (f) { f.addEventListener('load', function () { try { f.contentWindow.document.addEventListener('keydown', onKey); } catch (e) {} }); });
            window.addEventListener('resize', layout);
            layout();
        })();
        JS;

    private static function dialog(WorkVersion $version, int $ctype): string
    {
        $article = rex_article::get($version->articleId, $version->clangId);
        $work = $version->lastWork();
        $live = $version->lastLive();
        $line = static fn (string $key, array $last): string => '<span>' . rex_i18n::msg($key, WorkVersion::userName($last['user']), self::date($last['date'])) . '</span>';
        // Live wurde nach der Arbeitsversion geändert (z. B. alte Arbeitsversion aus dem Core-Plugin „version“):
        // dann ist „frisch aus Live“ die sichere Wahl, Weiterbearbeiten würde die neueren Live-Änderungen beim Veröffentlichen überschreiben
        $liveNewer = $version->hasLive() && (int) strtotime((string) $live['date']) > (int) strtotime((string) $work['date']);
        $choices = self::form($version, $ctype, 'continue', '<strong>' . rex_i18n::msg('workversion_continue') . '</strong>' . $line('workversion_last', $work)
                . ($liveNewer ? '<span class="workversion-warn">' . rex_i18n::msg('workversion_live_newer', self::date((string) $live['date'])) . '</span>' : ''),
            'workversion-choice' . ($liveNewer ? '' : ' is-primary'));
        if ($version->hasLive()) {
            $choices .= self::form($version, $ctype, 'fresh', '<strong>' . rex_i18n::msg('workversion_fresh') . '</strong>' . $line('workversion_last_live', $live) . '<span class="workversion-warn">' . rex_i18n::msg('workversion_fresh_notice', WorkVersion::userName($work['user'])) . '</span>', 'workversion-choice' . ($liveNewer ? ' is-primary' : ''));
        }
        $back = rex_url::backendPage('structure', ['category_id' => $article?->getCategoryId() ?? 0, 'article_id' => $version->articleId, 'clang' => $version->clangId]);

        return '<dialog class="workversion-dialog" data-workversion-dialog data-back="' . $back . '" aria-labelledby="workversion-title" open><h2 id="workversion-title">' . rex_i18n::msg('workversion_ask', (string) $article?->getName()) . '</h2>' . $choices
            . '<p class="workversion-dialog-foot"><a class="btn btn-default" href="' . $back . '">' . rex_i18n::msg('workversion_cancel') . '</a>' . self::viewLink($version, 'btn btn-default', $version->hasLive() ? 'split' : 'work', $ctype, 'ask') . '</p></dialog>';
    }

    private static function form(WorkVersion $version, int $ctype, string $func, string $label, string $class, string $confirm = ''): string
    {
        return '<form action="' . rex_url::backendPage('content/edit', ['article_id' => $version->articleId, 'clang' => $version->clangId, 'ctype' => $ctype, 'rex-api-call' => 'workversion']) . '" method="post" data-pjax="false">'
            . '<input type="hidden" name="workversion_func" value="' . $func . '">'
            . rex_csrf_token::factory(\rex_api_workversion::class)->getHiddenField()
            // im Dialog: Fokus auf die empfohlene Wahl (sonst fokussiert der Browser die erste und sie wirkt hervorgehoben)
            . '<button type="submit" class="' . $class . '"' . (str_contains($class, 'workversion-choice is-primary') ? ' autofocus' : '') . ('' !== $confirm ? ' data-confirm="' . $confirm . '"' : '') . '>' . $label . '</button></form>';
    }

    /** Name und Datum je Block, vom JavaScript in die Kopfzeilen gesetzt */
    private static function sliceData(WorkVersion $version): string
    {
        $data = [];
        foreach ($version->slices(WorkVersion::WORK) as $slice) {
            $data[(int) $slice['id']] = WorkVersion::userName((string) $slice['updateuser']) . ', ' . self::date((string) $slice['updatedate']);
        }

        return '<script type="application/json" id="workversion-slices">' . json_encode((object) $data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) . '</script>';
    }

    private static function mayEdit(int $articleId, int $clangId): bool
    {
        $user = rex::requireUser();
        $article = rex_article::get($articleId, $clangId);

        return null !== $article && $user->getComplexPerm('clang')->hasPerm($clangId) && $user->getComplexPerm('structure')->hasCategoryPerm($article->getCategoryId());
    }

    private static function date(string $date): string
    {
        $time = strtotime($date);
        if (false === $time) {
            return '–';
        }
        // kürzlich: Alter statt Uhrzeit („vor 5 Min.“)
        $age = time() - $time;
        if ($age >= 0 && $age < 60) {
            return rex_i18n::rawMsg('workversion_just_now');
        }
        if ($age >= 0 && $age < 3600) {
            return rex_i18n::rawMsg('workversion_minutes_ago', (string) intdiv($age, 60));
        }
        if (date('Y-m-d', $time) === date('Y-m-d')) {
            return rex_i18n::rawMsg('workversion_today', date('H:i', $time));
        }

        return \rex_formatter::intlDate($time, date('Y', $time) === date('Y') ? 'd. MMMM' : 'd. MMMM y') . ', ' . date('H:i', $time);
    }
}
