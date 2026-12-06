<?php
declare(strict_types=1);
// CLI: run from private staging with the same admin library as the portal.
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/admin/lib.php';
require __DIR__.'/admin/media-lib.php';
ini_set('display_errors','0');ini_set('log_errors','0');
try{
    $db=db();
    $db->exec("CREATE TABLE IF NOT EXISTS media (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,path VARCHAR(191) NOT NULL UNIQUE,title VARCHAR(255) NOT NULL,alt VARCHAR(255) NOT NULL DEFAULT '',`date` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci");
    if(!$db->query("SHOW COLUMNS FROM articles LIKE 'show_cover'")->fetch())$db->exec("ALTER TABLE articles ADD COLUMN show_cover TINYINT(1) NOT NULL DEFAULT 1");
    // Articles may be published without editorial fields, including author and rubric.
    $db->exec("ALTER TABLE articles MODIFY rub_id INT UNSIGNED NULL, MODIFY author_id INT UNSIGNED NULL");
    $dir=getenv('PORTAL_UPLOADS_DIR') ?: dirname(PRIVATE_DIR, 2).'/www/dao.h1n.ru/uploads';
    $q=$db->prepare('INSERT INTO media (path,title,alt) VALUES (?,?,?) ON DUPLICATE KEY UPDATE id=id');
    foreach(glob($dir.'/*.webp')?:[] as $file){
        $path='/uploads/'.basename($file);if(!media_path($path))continue;
        $im=media_decode($file);$thumb=$dir.'/'.basename(media_thumb($path));
        if(!is_file($thumb))media_write($im,$thumb,320);
        $q->execute([$path,basename($file),'']);
    }
    echo 'MEDIA_MIGRATION_OK; assets='.$db->query('SELECT COUNT(*) FROM media')->fetchColumn().PHP_EOL;
}catch(Throwable $e){fwrite(STDERR,"MEDIA_MIGRATION_FAILED\n");exit(1);}
