<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/../admin/lib.php';
$db=db();$db->beginTransaction();
try {
    $slug='test-optional-'.bin2hex(random_bytes(6));
    $q=$db->prepare("INSERT INTO articles (title,`lead`,rub_id,author_id,content,slug,status,`date`,show_cover) VALUES ('','',NULL,NULL,'',?,'published',UTC_TIMESTAMP(),0)");
    $q->execute([$slug]);$id=(int)$db->lastInsertId();
    $q=$db->prepare("SELECT a.id,r.slug rubric_slug,u.slug author_slug FROM articles a LEFT JOIN rubrics r ON r.id=a.rub_id LEFT JOIN authors u ON u.id=a.author_id WHERE a.status='published' AND a.`date`<=UTC_TIMESTAMP() AND a.id=?");
    $q->execute([$id]);$r=$q->fetch();
    if(!$r||$r['rubric_slug']!==null||$r['author_slug']!==null)throw new RuntimeException('Optional article not visible');
    echo "PASS: published article with all editorial fields empty\n";
    $db->rollBack();echo "OPTIONAL_ARTICLE_OK\n";
}catch(Throwable $e){if($db->inTransaction())$db->rollBack();fwrite(STDERR,"OPTIONAL_ARTICLE_FAILED\n");exit(1);}
