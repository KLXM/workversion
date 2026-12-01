<?php

use KLXM\WorkVersion\Ui;
use KLXM\WorkVersion\WorkVersion;

/**
 * Aktionen der Leiste: weiterbearbeiten, frisch beginnen, verwerfen, veröffentlichen, Sicherung zurückholen.
 */
class rex_api_workversion extends rex_api_function
{
    public function execute()
    {
        $user = rex::requireUser();
        $func = rex_request::post('workversion_func', 'string');

        if ('restore' === $func) {
            if (!$user->isAdmin()) {
                throw new rex_api_exception(rex_i18n::msg('workversion_no_permission'));
            }
            $version = WorkVersion::restore(rex_request::post('backup_id', 'int'));
            if (null === $version) {
                throw new rex_api_exception(rex_i18n::msg('workversion_restore_failed'));
            }
            return new rex_api_result(true, rex_i18n::msg('workversion_restored'));
        }

        $articleId = rex_request::request('article_id', 'int');
        $clangId = rex_request::request('clang', 'int', rex_clang::getStartId());
        $article = rex_article::get($articleId, $clangId);
        if (
            null === $article
            || !$user->getComplexPerm('structure')->hasCategoryPerm($article->getCategoryId())
            || !$user->getComplexPerm('clang')->hasPerm($clangId)
            || WorkVersion::isExcluded($articleId)
        ) {
            throw new rex_api_exception(rex_i18n::msg('workversion_no_permission'));
        }

        $version = WorkVersion::get($articleId, $clangId);
        $message = null;
        switch ($func) {
            case 'continue':
                Ui::remember($articleId, $clangId);
                break;
            case 'fresh':
                $version->fresh('replaced');
                Ui::remember($articleId, $clangId);
                $message = rex_i18n::msg('workversion_fresh_done');
                break;
            case 'discard':
                $version->fresh('discarded');
                Ui::remember($articleId, $clangId);
                $message = rex_i18n::msg('workversion_discard_done');
                break;
            case 'publish':
                if (!$version->publish()) {
                    throw new rex_api_exception(rex_i18n::msg('workversion_nothing_to_publish'));
                }
                Ui::remember($articleId, $clangId);
                $message = rex_i18n::msg('workversion_published');
                break;
            default:
                throw new rex_api_exception('Unknown function');
        }

        $result = new rex_api_result(true, $message);
        // nach dem Absenden auf die Seite umleiten, damit Neuladen nichts wiederholt
        $result->setRequiresReboot(true);

        return $result;
    }

    protected function requiresCsrfProtection()
    {
        return true;
    }
}
