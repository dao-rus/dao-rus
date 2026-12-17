<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/admin/lib.php';
db()->exec(file_get_contents(__DIR__.'/reader-dao-join-schema.sql'));
echo "READER_DAO_JOIN_SCHEMA_OK\n";
