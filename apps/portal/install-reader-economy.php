<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/admin/lib.php';
$d=db();
foreach(explode(';',file_get_contents(__DIR__.'/reader-economy-schema.sql')) as $sql)if(trim($sql)!=='')$d->exec($sql);
// MySQL 8.0.29+: immutable tariffs and journal, including zero-tariff claims.
foreach(['portal_darus_rules','portal_darus_ledger'] as $table)foreach(['UPDATE','DELETE'] as $op){
    $name=$table.'_no_'.strtolower($op);
    $d->exec("CREATE TRIGGER IF NOT EXISTS $name BEFORE $op ON $table FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='DARUS records are immutable'");
}
echo "READER_ECONOMY_SCHEMA_OK\n";
