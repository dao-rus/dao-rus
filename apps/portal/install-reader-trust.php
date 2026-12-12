<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/admin/lib.php';
$d=db();
foreach(explode(';',file_get_contents(__DIR__.'/reader-trust-schema.sql')) as $sql)if(trim($sql)!=='')$d->exec($sql);
echo "READER_TRUST_SCHEMA_OK\n";
