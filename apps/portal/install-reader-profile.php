<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/admin/lib.php';
$db=db();
foreach(explode(';',file_get_contents(__DIR__.'/reader-profile-schema.sql')) as $sql)if(trim($sql)!=='')$db->exec($sql);
$q=$db->query("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='portal_reader_profiles' AND column_name='birth_date'");
if(!(int)$q->fetchColumn())$db->exec('ALTER TABLE portal_reader_profiles ADD COLUMN birth_date DATE NULL AFTER age');
echo "READER_PROFILE_SCHEMA_OK\n";
