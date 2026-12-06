<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
require __DIR__.'/../admin/lib.php';
ini_set('display_errors','0');
ini_set('log_errors','0');
function check(bool $ok,string $label): void {
    if (!$ok) throw new RuntimeException($label);
    echo 'PASS: '.$label.PHP_EOL;
}
$db=null;
try {
    $db=db();
    $db->beginTransaction();
    $suffix=bin2hex(random_bytes(6));
    $q=$db->prepare('INSERT INTO rubrics (title,slug) VALUES (?,?)');
    $q->execute(['Test rubric','test-r-'.$suffix]); $r=(int)$db->lastInsertId();
    $q->execute(['Test child','test-child-'.$suffix]); $child=(int)$db->lastInsertId();
    $db->prepare('UPDATE rubrics SET parent_id=? WHERE id=?')->execute([$r,$child]);
    check(parent_ok($db,$child,$r),'Valid rubric parent');
    check(!parent_ok($db,$r,$child),'Cycle rejected');
    $db->prepare('INSERT INTO authors (name,slug) VALUES (?,?)')->execute(['Test author','test-a-'.$suffix]);
    $a=(int)$db->lastInsertId();
    $db->prepare('INSERT INTO articles (title,`lead`,rub_id,author_id,content,slug) VALUES (?,?,?,?,?,?)')->execute(['Test article','Lead',$r,$a,'<p>Text</p>','test-p-'.$suffix]);
    $id=(int)$db->lastInsertId();
    $q=$db->prepare("SELECT COUNT(*) FROM articles WHERE id=? AND status='published' AND `date`<=UTC_TIMESTAMP()");
    $q->execute([$id]); check((int)$q->fetchColumn()===0,'Draft not public');
    $db->prepare("UPDATE articles SET status='published',`date`=UTC_TIMESTAMP() WHERE id=?")->execute([$id]);
    $q->execute([$id]); check((int)$q->fetchColumn()===1,'Published article visible');
    $q2=$db->prepare('SELECT COUNT(*) FROM articles WHERE author_id=? AND rub_id=?'); $q2->execute([$a,$r]);
    check((int)$q2->fetchColumn()===1,'Article linked to author and rubric');
    try { $db->prepare('DELETE FROM authors WHERE id=?')->execute([$a]); throw new RuntimeException('Foreign key not enforced'); }
    catch(PDOException $e){ check(($e->errorInfo[1]??0)===1451,'Referenced author protected'); }
    $db->prepare('DELETE FROM articles WHERE id=?')->execute([$id]);
    $db->prepare('DELETE FROM rubrics WHERE id=?')->execute([$child]);
    $db->prepare('DELETE FROM rubrics WHERE id=?')->execute([$r]);
    $db->prepare('DELETE FROM authors WHERE id=?')->execute([$a]);
    check(true,'Delete in dependency order');
    $db->rollBack(); echo "DB_TEST_OK; transaction rolled back\n";
} catch(Throwable $e) {
    if ($db && $db->inTransaction()) $db->rollBack();
    fwrite(STDERR,"DB_TEST_FAILED\n"); exit(1);
}
