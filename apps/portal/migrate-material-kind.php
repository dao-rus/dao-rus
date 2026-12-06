<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/admin/lib.php';
$db=db();
if(!$db->query("SHOW COLUMNS FROM articles LIKE 'kind'")->fetch()) {
    $db->exec("ALTER TABLE articles ADD COLUMN kind ENUM('article','news') NOT NULL DEFAULT 'article', ADD INDEX idx_articles_kind_public (kind,status,date,id)");
}
echo "MATERIAL_KIND_OK\n";
