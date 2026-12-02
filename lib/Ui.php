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
            . self::previewLink($version) . self::form($version, (int) $ep->getParam('ctype'), 'publish', rex_i18n::msg('workversion_publish'), 'btn btn-save') . '</span></section>';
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
        $actions = self::previewLink($version);
        if ($open) {
            if ($version->hasLive()) {
                $actions .= self::form($version, $ctype, 'discard', rex_i18n::msg('workversion_discard'), 'btn btn-default', rex_i18n::msg('workversion_discard_confirm'));
            }
            $actions .= self::form($version, $ctype, 'publish', rex_i18n::msg('workversion_publish'), 'btn btn-save');
        }

        return '<section class="workversion-bar' . ($open ? ' is-open' : '') . '" data-unsaved="' . rex_i18n::msg('workversion_unsaved') . '" aria-label="' . rex_i18n::msg('workversion_badge') . '"><strong class="workversion-badge">' . rex_i18n::msg('workversion_badge') . '</strong><span class="workversion-state">' . $state . '</span><span class="workversion-actions">' . $actions . '</span></section>';
    }

    private static function previewLink(WorkVersion $version): string
    {
        return '<a class="btn btn-default" href="' . rex_escape(rex_getUrl($version->articleId, $version->clangId, ['rex_version' => WorkVersion::WORK])) . '" target="_blank" rel="noopener">' . rex_i18n::msg('workversion_preview') . '</a>';
    }

    private static function dialog(WorkVersion $version, int $ctype): string
    {
        $article = rex_article::get($version->articleId, $version->clangId);
        $work = $version->lastWork();
        $live = $version->lastLive();
        $line = static fn (string $key, array $last): string => '<span>' . rex_i18n::msg($key, WorkVersion::userName($last['user']), self::date($last['date'])) . '</span>';
        // Vorschau je Wahl (neuer Tab, der Dialog bleibt offen): erst ansehen, dann entscheiden
        $view = static fn (string $url, string $key): string => '<p class="workversion-choice-view"><a href="' . rex_escape($url) . '" target="_blank" rel="noopener">' . rex_i18n::msg($key) . ' <i class="rex-icon fa-external-link" aria-hidden="true"></i><span class="sr-only"> ' . rex_i18n::msg('workversion_new_tab') . '</span></a></p>';
        // Live wurde nach der Arbeitsversion geändert (z. B. alte Arbeitsversion aus dem Core-Plugin „version“):
        // dann ist „frisch aus Live“ die sichere Wahl, Weiterbearbeiten würde die neueren Live-Änderungen beim Veröffentlichen überschreiben
        $liveNewer = $version->hasLive() && (int) strtotime((string) $live['date']) > (int) strtotime((string) $work['date']);
        $choices = self::form($version, $ctype, 'continue', '<strong>' . rex_i18n::msg('workversion_continue') . '</strong>' . $line('workversion_last', $work)
                . ($liveNewer ? '<span class="workversion-warn">' . rex_i18n::msg('workversion_live_newer', self::date((string) $live['date'])) . '</span>' : ''),
            'workversion-choice' . ($liveNewer ? '' : ' is-primary'))
            . $view(rex_getUrl($version->articleId, $version->clangId, ['rex_version' => WorkVersion::WORK]), 'workversion_preview_work');
        if ($version->hasLive()) {
            $choices .= self::form($version, $ctype, 'fresh', '<strong>' . rex_i18n::msg('workversion_fresh') . '</strong>' . $line('workversion_last_live', $live) . '<span class="workversion-warn">' . rex_i18n::msg('workversion_fresh_notice', WorkVersion::userName($work['user'])) . '</span>', 'workversion-choice' . ($liveNewer ? ' is-primary' : ''));
            if ($article?->isOnline()) {
                $choices .= $view(rex_getUrl($version->articleId, $version->clangId), 'workversion_preview_live');
            }
        }
        $back = rex_url::backendPage('structure', ['category_id' => $article?->getCategoryId() ?? 0, 'article_id' => $version->articleId, 'clang' => $version->clangId]);

        return '<dialog class="workversion-dialog" data-workversion-dialog data-back="' . $back . '" aria-labelledby="workversion-title" open><h2 id="workversion-title">' . rex_i18n::msg('workversion_ask', (string) $article?->getName()) . '</h2>' . $choices . '<a class="btn btn-default" href="' . $back . '">' . rex_i18n::msg('workversion_cancel') . '</a></dialog>';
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
