<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/../admin/lib.php';
$db=db();$db->beginTransaction();
try {
    $prefix='test-kind-'.bin2hex(random_bytes(6));
    $q=$db->prepare("INSERT INTO articles (title,`lead`,content,slug,status,`date`,kind) VALUES ('','','',?,?,?,?)");
    foreach([['article','published','2000-01-01 00:00:00'],['news','published','2000-01-01 00:00:00'],['news','draft',null],['news','published','2099-01-01 00:00:00']] as $i=>$v)
        $q->execute([$prefix.'-'.$i,$v[1],$v[2],$v[0]]);
    $q=$db->prepare("SELECT kind,COUNT(*) n FROM articles WHERE slug LIKE ? AND status='published' AND date<=UTC_TIMESTAMP() GROUP BY kind ORDER BY kind");
    $q->execute([$prefix.'-%']);
    $rows=$q->fetchAll();
    if(count($rows)!==2||$rows[0]['kind']!=='article'||$rows[1]['kind']!=='news'||(int)$rows[0]['n']!==1||(int)$rows[1]['n']!==1)throw new RuntimeException('Wrong feed separation');
    $db->rollBack();echo "FEED_TEST_OK\n";
}catch(Throwable $e){if($db->inTransaction())$db->rollBack();fwrite(STDERR,"FEED_TEST_FAILED\n");exit(1);}
