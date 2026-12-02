<?php

use KLXM\WorkVersion\Ui;
use KLXM\WorkVersion\WorkVersion;

rex_extension::register('ART_DELETED', static function (rex_extension_point $ep): void {
    WorkVersion::articleDeleted((int) $ep->getParam('id'));
});

// Vorschau der Arbeitsversion im Frontend (?rex_version=1): REDAXO prüft nur die Anmeldung im Backend.
// Hier zusätzlich die Rechte am Artikel (Kategorie, Sprache) – wer ihn nicht bearbeiten darf, sieht auch die Arbeitsversion nicht.
if (rex::isFrontend() && WorkVersion::WORK === rex_request('rex_version', 'int')) {
    rex_extension::register('ART_INIT', static function (rex_extension_point $ep): void {
        $articleId = rex_type::nullOrInt($ep->getParam('article_id'));
        if (!$ep->getParam('article') instanceof rex_article_content || null === $articleId || $articleId !== rex_article::getCurrentId()) {
            return;
        }
        $user = rex_backend_login::createUser();
        if (null === $user) {
            return; // ohne Anmeldung lehnt das Plugin structure/version selbst ab
        }
        $clangId = rex_clang::getCurrentId();
        $article = rex_article::get($articleId, $clangId);
        if (null !== $article && $user->getComplexPerm('structure')->hasCategoryPerm($article->getCategoryId()) && $user->getComplexPerm('clang')->hasPerm($clangId)) {
            return;
        }
        rex_response::setStatus(rex_response::HTTP_FORBIDDEN);
        rex_response::sendPage((new rex_fragment(['content' => '<p>' . rex_escape(rex_i18n::msg('workversion_no_permission')) . '</p>']))->parse('core/fe_ooops.php'));
        exit;
    }, rex_extension::EARLY);
}

if (!rex::isBackend() || null === rex::getUser() || !rex_plugin::get('structure', 'version')->isAvailable()) {
    return;
}

// LATE: nach dem Plugin structure/version
rex_extension::register('STRUCTURE_CONTENT_HEADER', static function (rex_extension_point $ep): void {
    Ui::contentHeader($ep);
}, rex_extension::LATE);
rex_extension::register('STRUCTURE_CONTENT_BEFORE_SLICES', [Ui::class, 'beforeSlices'], rex_extension::LATE);
rex_extension::register('STRUCTURE_CONTENT_AFTER_SLICES', [Ui::class, 'afterSlices'], rex_extension::LATE);
rex_extension::register('PAGE_STRUCTURE_HEADER', [Ui::class, 'structureHeader'], rex_extension::LATE);

// Wer zuletzt daran gearbeitet hat – auch bei Änderungen ohne Seitenaufruf (Verschieben per Ziehen usw.)
$touch = static function (rex_extension_point $ep): void {
    $articleId = (int) $ep->getParam('article_id', 0);
    $clangId = (int) ($ep->getParam('clang_id') ?? $ep->getParam('clang') ?? 0);
    if ($ep instanceof rex_extension_point_art_content_updated) {
        $articleId = $ep->getArticle()->getId();
        $clangId = $ep->getArticle()->getClangId();
    }
    if ($articleId > 0 && $clangId > 0) {
        register_shutdown_function(static function () use ($articleId, $clangId): void {
            WorkVersion::get($articleId, $clangId)->touch();
        });
    }
};
foreach (['SLICE_ADDED', 'SLICE_UPDATED', 'SLICE_DELETED', 'SLICE_MOVE', 'SLICE_STATUS', 'ART_CONTENT_UPDATED'] as $name) {
    rex_extension::register($name, $touch, rex_extension::LATE);
}

rex_view::addCssFile(rex_addon::get('workversion')->getAssetsUrl('workversion.css'));
rex_view::addJsFile(rex_addon::get('workversion')->getAssetsUrl('workversion.js'));
