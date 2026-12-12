<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/admin/lib.php';
$db=db();$db->exec(file_get_contents(__DIR__.'/reader-avatar-schema.sql'));
echo "READER_AVATAR_SCHEMA_OK\n";
