<?php

use KLXM\WorkVersion\WorkVersion;

echo rex_view::title(rex_i18n::msg('workversion_title'));
$addon = rex_addon::get('workversion');
$token = rex_csrf_token::factory('workversion_settings');
WorkVersion::cleanup();

if (rex_post('save', 'bool')) {
    if (!$token->isValid()) {
        echo rex_view::error(rex_i18n::msg('csrf_token_invalid'));
    } else {
        $addon->setConfig('exclude', array_values(array_filter(rex_post('exclude', 'array[int]', []))));
        echo rex_view::success(rex_i18n::msg('workversion_saved'));
    }
}
echo rex_api_function::getMessage();

$select = new rex_category_select(false, false, false, false);
$select->setName('exclude[]');
$select->setId('workversion-exclude');
$select->setMultiple();
$select->setSize(12);
$select->setAttribute('class', 'form-control selectpicker');
$select->setAttribute('data-live-search', 'true');
$select->setSelected((array) $addon->getConfig('exclude', []));

$fragment = new rex_fragment();
$fragment->setVar('elements', [['label' => '<label for="workversion-exclude">' . rex_i18n::msg('workversion_exclude') . '</label>', 'field' => $select->get(), 'note' => rex_i18n::msg('workversion_exclude_notice')]], false);
$body = $fragment->parse('core/form/form.php');
$fragment = new rex_fragment();
$fragment->setVar('elements', [['field' => '<button class="btn btn-save rex-form-aligned" type="submit" name="save" value="1">' . rex_i18n::msg('workversion_save') . '</button>']], false);
$buttons = $fragment->parse('core/form/submit.php');

$fragment = new rex_fragment();
$fragment->setVar('class', 'edit', false);
$fragment->setVar('title', rex_i18n::msg('workversion_settings'));
$fragment->setVar('body', $body, false);
$fragment->setVar('buttons', $buttons, false);
echo '<form action="' . rex_url::currentBackendPage() . '" method="post">' . $token->getHiddenField() . $fragment->parse('core/page/section.php') . '</form>';

$rows = '';
foreach (rex_sql::factory()->getArray('SELECT id, article_id, clang_id, reason, author, author_date, user, date FROM ' . rex::getTable('workversion_backup') . ' ORDER BY id DESC LIMIT 200') as $row) {
    $article = rex_article::get((int) $row['article_id'], (int) $row['clang_id']);
    $rows .= '<tr><td>' . (null !== $article ? rex_escape($article->getName()) : '–') . ' <small>[' . (int) $row['article_id'] . ']</small></td>'
        . '<td>' . rex_escape(WorkVersion::userName((string) $row['author'])) . ', ' . rex_formatter::intlDateTime((string) $row['author_date'], IntlDateFormatter::SHORT) . '</td>'
        . '<td>' . rex_i18n::msg('workversion_reason_' . ('discarded' === $row['reason'] ? 'discarded' : 'replaced')) . ': ' . rex_escape(WorkVersion::userName((string) $row['user'])) . ', ' . rex_formatter::intlDateTime((string) $row['date'], IntlDateFormatter::SHORT) . '</td>'
        . '<td>' . (null !== $article ? '<form action="' . rex_url::currentBackendPage(['rex-api-call' => 'workversion']) . '" method="post"><input type="hidden" name="workversion_func" value="restore"><input type="hidden" name="backup_id" value="' . (int) $row['id'] . '">' . rex_csrf_token::factory(rex_api_workversion::class)->getHiddenField() . '<button type="submit" class="btn btn-default btn-xs">' . rex_i18n::msg('workversion_restore') . '</button></form>' : '') . '</td></tr>';
}
$table = '' === $rows ? '<p>' . rex_i18n::msg('workversion_backups_empty') . '</p>' : '<table class="table table-striped"><thead><tr><th>' . rex_i18n::msg('workversion_article') . '</th><th>' . rex_i18n::msg('workversion_author') . '</th><th>' . rex_i18n::msg('workversion_removed_by') . '</th><th></th></tr></thead><tbody>' . $rows . '</tbody></table>';
$fragment = new rex_fragment();
$fragment->setVar('title', rex_i18n::msg('workversion_backups'));
$fragment->setVar('body', '<p>' . rex_i18n::msg('workversion_backups_notice') . '</p>' . $table, false);
echo $fragment->parse('core/page/section.php');
