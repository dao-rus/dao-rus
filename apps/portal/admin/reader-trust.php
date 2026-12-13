<?php
declare(strict_types=1);
require_once __DIR__.'/reader-economy.php';
// Verification is derived from live attestations reachable from explicit roots.
// It never grants membership, editorial access, or voting rights.
function rt_derive(array $roots,array $edges): array {
    $adj=[];$active=[];
    foreach($edges as $e){
        if(($e['revoked_at']??null)!==null||$e['verifier_id']===$e['subject_id'])continue;
        $a=(string)$e['verifier_id'];$b=(string)$e['subject_id'];
        $adj[$a][$b]=true;$active[$a][$b]=true;
    }
    $verified=[];$rootSet=[];$queue=[];
    foreach($roots as $r){$r=(string)$r;if(!isset($verified[$r])){$rootSet[$r]=true;$verified[$r]=true;$queue[]=$r;}}
    for($i=0;$i<count($queue);$i++)foreach($adj[$queue[$i]]??[] as $b=>$unused){
        if(!isset($verified[$b])){$verified[$b]=true;$queue[]=(string)$b;}
    }
    $points=[];
    foreach($active as $a=>$targets)if(isset($verified[$a]))foreach($targets as $b=>$unused)$points[$b]=($points[$b]??0)+1;
    return ['verified'=>$verified,'roots'=>$rootSet,'points'=>$points];
}
function rt_graph(PDO $db): array {
    $roots=$db->query('SELECT telegram_user_id FROM portal_trust_roots')->fetchAll(PDO::FETCH_COLUMN);
    $edges=$db->query('SELECT verifier_id,subject_id FROM portal_trust_edges WHERE revoked_at IS NULL')->fetchAll();
    return rt_derive($roots,$edges);
}
function rt_transaction(PDO $db,callable $fn): mixed {
    $db->beginTransaction();
    try{
        if((int)$db->query('SELECT id FROM portal_trust_lock WHERE id=1 FOR UPDATE')->fetchColumn()!==1)throw new RuntimeException('Trust lock missing');
        $value=$fn();$db->commit();return $value;
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
function rt_target(PDO $db,string $public,bool $lock=false): ?string {
    if(!preg_match('/^[a-f0-9]{32}$/D',$public))return null;
    $q=$db->prepare('SELECT telegram_user_id FROM portal_reader_network WHERE public_id=? AND listed=1'.($lock?' FOR UPDATE':''));
    $q->execute([$public]);$id=$q->fetchColumn();return $id!==false?(string)$id:null;
}
function rt_existing(PDO $db,string $viewer,string $subject): ?string {
    $q=$db->prepare('SELECT id FROM portal_trust_edges WHERE verifier_id=? AND subject_id=? AND revoked_at IS NULL');
    $q->execute([$viewer,$subject]);$id=$q->fetchColumn();return is_string($id)?$id:null;
}
function rt_create(PDO $db,string $viewer,string $public): bool {
    return rt_transaction($db,function()use($db,$viewer,$public){
        $subject=rt_target($db,$public,true);
        if($subject===null||$subject===$viewer)throw new InvalidArgumentException('Нельзя подтвердить этот профиль.');
        $g=rt_graph($db);
        if(!isset($g['verified'][$viewer]))throw new InvalidArgumentException('Сначала необходимо подтвердить вашу личность.');
        if(rt_existing($db,$viewer,$subject)!==null)return false;
        $q=$db->prepare('INSERT INTO portal_trust_edges(id,verifier_id,subject_id,created_at) VALUES (?,?,?,UTC_TIMESTAMP())');
        $edge=bin2hex(random_bytes(16));$q->execute([$edge,$viewer,$subject]);
        rd_credit($db,$viewer,'verification_created',$subject,'live',$edge);
        ra_event($db,$viewer,'verification_create');return true;
    });
}
function rt_revoke(PDO $db,string $viewer,string $edge): bool {
    if(!preg_match('/^[a-f0-9]{32}$/D',$edge))throw new InvalidArgumentException('Подтверждение не найдено.');
    return rt_transaction($db,function()use($db,$viewer,$edge){
        $q=$db->prepare('UPDATE portal_trust_edges SET revoked_at=UTC_TIMESTAMP() WHERE id=? AND verifier_id=? AND revoked_at IS NULL');
        $q->execute([$edge,$viewer]);if($q->rowCount()!==1)return false;
        ra_event($db,$viewer,'verification_revoke');return true;
    });
}
function rt_add_root(PDO $db,string $public): bool {
    return rt_transaction($db,function()use($db,$public){
        $id=rt_target($db,$public,true);
        if($id===null)throw new InvalidArgumentException('Выберите открытый профиль.');
        $q=$db->prepare('INSERT INTO portal_trust_roots(telegram_user_id,created_at) VALUES (?,UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE telegram_user_id=telegram_user_id');
        $q->execute([$id]);if($q->rowCount()!==1)return false;
        ra_event($db,$id,'verification_root');return true;
    });
}
function rt_confirmation_label(int $n): string {
    $last=$n%10;$end=$n%100;
    return $n.' '.($end>=11&&$end<=14?'подтверждений':($last===1?'подтверждение':($last>=2&&$last<=4?'подтверждения':'подтверждений')));
}
function rt_summary(array $g,string $id): string {
    return '<p><strong>'.(isset($g['verified'][$id])?'Личность подтверждена':'Личность не подтверждена').'</strong> · '.h(rt_confirmation_label($g['points'][$id]??0)).'</p>'.(isset($g['roots'][$id])?'<p class="rp-muted">В начальном ядре доверия</p>':'');
}
function rt_form(string $csrf,string $action,string $key,string $value,string $label): string {
    return '<form method="post" action="/auth/verification.php"><input type="hidden" name="csrf" value="'.h($csrf).'"><input type="hidden" name="action" value="'.h($action).'"><input type="hidden" name="'.h($key).'" value="'.h($value).'"><button type="submit" class="rp-secondary">'.h($label).'</button></form>';
}
function rt_other_ui(PDO $db,string $viewer,string $public,string $csrf): string {
    $id=rt_target($db,$public);
    if($id===null)return '';
    $g=rt_graph($db);
    $out='<section class="rp-section"><h2>Верификация</h2>'.rt_summary($g,$id);
    if($viewer!==$id){
        $edge=rt_existing($db,$viewer,$id);
        if($edge!==null)$out.=rt_form($csrf,'revoke','edge',$edge,'Отозвать подтверждение');
        elseif(isset($g['verified'][$viewer]))$out.=rt_form($csrf,'create','person',$public,'Подтвердить, что знаю этого человека').'<p class="rp-muted">Только если можете лично узнать этого человека.</p>';
        else $out.='<p class="rp-muted">Подтверждать других можно после подтверждения вашей личности.</p>';
    }
    return $out.'</section>';
}
function rt_self_ui(PDO $db,string $owner,string $csrf): string {
    $g=rt_graph($db);
    $out='<section class="rp-section"><h2>Верификация</h2>'.rt_summary($g,$owner);
    $q=$db->prepare("SELECT e.id,e.created_at,n.public_id,CASE WHEN n.listed=1 THEN COALESCE(p.display_name,r.display_name) ELSE NULL END AS name FROM portal_trust_edges e JOIN portal_readers r ON r.telegram_user_id=e.subject_id LEFT JOIN portal_reader_profiles p ON p.telegram_user_id=e.subject_id LEFT JOIN portal_reader_network n ON n.telegram_user_id=e.subject_id WHERE e.verifier_id=? AND e.revoked_at IS NULL ORDER BY e.created_at DESC");
    $q->execute([$owner]);$rows=$q->fetchAll();
    if($rows){
        $out.='<h3>Мои подтверждения</h3>';
        foreach($rows as $r){
            $out.='<div class="rs-actions"><span>'.($r['name']!==null?'<a href="/auth/network.php?person='.h($r['public_id']).'">'.h($r['name']).'</a>':'Скрытый профиль').' · '.h(substr($r['created_at'],0,10)).'</span>'.rt_form($csrf,'revoke','edge',$r['id'],'Отозвать').'</div>';
        }
    }
    return $out.'</section>';
}
