<?php
declare(strict_types=1);
// Shadow only on this connection; never write test balances to persistent tables.
function economy_temp_fixture(PDO $db): void {
    foreach(explode(';',file_get_contents(__DIR__.'/../reader-economy-schema.sql')) as $sql){
        $sql=trim($sql);if($sql==='')continue;
        $sql=str_replace('CREATE TABLE IF NOT EXISTS','CREATE TEMPORARY TABLE',$sql);
        $sql=preg_replace('/,\s*FOREIGN KEY \([^)]+\) REFERENCES [a-z_]+\([^)]+\) ON DELETE (?:CASCADE|RESTRICT)/i','',$sql);
        $db->exec($sql);
    }
}
