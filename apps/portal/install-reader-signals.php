<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/admin/lib.php';
db()->exec(file_get_contents(__DIR__.'/reader-signals-schema.sql'));
echo "READER_SIGNALS_SCHEMA_OK\n";
