<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/admin/lib.php';
$db=db();
foreach(explode(';',file_get_contents(__DIR__.'/reader-profile-schema.sql')) as $sql)if(trim($sql)!=='')$db->exec($sql);
echo "READER_PROFILE_SCHEMA_OK\n";
