<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/admin/lib.php';
require __DIR__.'/admin/analytics-lib.php';
$path=PRIVATE_DIR.'/analytics.sqlite';
if(!is_dir(PRIVATE_DIR))throw new RuntimeException('Private directory missing');
$a=analytics_open($path,true);
$a->exec(file_get_contents(__DIR__.'/analytics-schema.sql'));
chmod($path,0600);
echo "ANALYTICS_SCHEMA_OK\n";
