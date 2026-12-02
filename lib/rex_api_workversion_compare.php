<?php

use KLXM\WorkVersion\Ui;
use KLXM\WorkVersion\WorkVersion;

/**
 * Ansicht einer Arbeitsversion: Arbeitsversion, Live oder beide nebeneinander, Desktop oder Handy (nur lesen, eigener Tab).
 * Beide Fassungen laden über den Host des Backends, damit „X-Frame-Options: SAMEORIGIN“ den Rahmen erlaubt.
 */
class rex_api_workversion_compare extends rex_api_function
{
    protected $published = false;

    public function execute()
    {
        $user = rex::requireUser();
        $articleId = rex_request::get('article_id', 'int');
        $clangId = rex_request::get('clang', 'int', rex_clang::getStartId());
        $article = rex_article::get($articleId, $clangId);
        if (
            null === $article
            || !$user->getComplexPerm('structure')->hasCategoryPerm($article->getCategoryId())
            || !$user->getComplexPerm('clang')->hasPerm($clangId)
            || WorkVersion::isExcluded($articleId)
        ) {
            throw new rex_api_exception(rex_i18n::msg('workversion_no_permission'));
        }

        $view = rex_request::get('view', 'string', '');
        rex_response::cleanOutputBuffers();
        // sendContent statt sendPage: ohne OUTPUT_FILTER, sonst hängen Backend-AddOns ihre Elemente an
        rex_response::sendContent(Ui::comparePage(WorkVersion::get($articleId, $clangId), $view), 'text/html');
        exit;
    }

    protected function requiresCsrfProtection()
    {
        return false;
    }
}
