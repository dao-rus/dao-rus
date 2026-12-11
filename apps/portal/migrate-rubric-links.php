<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/admin/lib.php';
$db=db();
$columns=$db->query('SHOW COLUMNS FROM rubrics')->fetchAll(PDO::FETCH_COLUMN);
$adds=[];
if(!in_array('link_block_title',$columns,true))$adds[]='ADD COLUMN link_block_title VARCHAR(255) NULL';
if(!in_array('link_block',$columns,true))$adds[]='ADD COLUMN link_block TEXT NULL';
if($adds)$db->exec('ALTER TABLE rubrics '.implode(', ',$adds));
echo "RUBRIC_LINKS_OK\n";
