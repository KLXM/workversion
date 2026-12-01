<?php

foreach (['workversion', 'workversion_slice', 'workversion_backup'] as $table) {
    rex_sql_table::get(rex::getTable($table))->drop();
}
