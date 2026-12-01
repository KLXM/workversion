<?php

rex_sql_table::get(rex::getTable('workversion'))
    ->ensurePrimaryIdColumn()
    ->ensureColumn(new rex_sql_column('article_id', 'int(10) unsigned'))
    ->ensureColumn(new rex_sql_column('clang_id', 'int(10) unsigned'))
    ->ensureColumn(new rex_sql_column('base_hash', 'char(32)'))
    ->ensureColumn(new rex_sql_column('hash', 'char(32)'))
    ->ensureColumn(new rex_sql_column('user', 'varchar(191)'))
    ->ensureColumn(new rex_sql_column('date', 'datetime'))
    ->ensureIndex(new rex_sql_index('article', ['article_id', 'clang_id'], rex_sql_index::UNIQUE))
    ->ensure();

// Zuordnung der Blöcke: die Ids bleiben beim Holen und Veröffentlichen gleich
rex_sql_table::get(rex::getTable('workversion_slice'))
    ->ensureColumn(new rex_sql_column('work_id', 'int(10) unsigned'))
    ->ensureColumn(new rex_sql_column('live_id', 'int(10) unsigned'))
    ->setPrimaryKey('work_id')
    ->ensureIndex(new rex_sql_index('live', ['live_id']))
    ->ensure();

rex_sql_table::get(rex::getTable('workversion_backup'))
    ->ensurePrimaryIdColumn()
    ->ensureColumn(new rex_sql_column('article_id', 'int(10) unsigned'))
    ->ensureColumn(new rex_sql_column('clang_id', 'int(10) unsigned'))
    ->ensureColumn(new rex_sql_column('reason', 'varchar(20)'))
    ->ensureColumn(new rex_sql_column('author', 'varchar(191)'))
    ->ensureColumn(new rex_sql_column('author_date', 'datetime', true))
    ->ensureColumn(new rex_sql_column('user', 'varchar(191)'))
    ->ensureColumn(new rex_sql_column('date', 'datetime'))
    ->ensureColumn(new rex_sql_column('data', 'longtext'))
    ->ensureIndex(new rex_sql_index('article', ['article_id', 'clang_id']))
    ->ensure();
