<?php
declare(strict_types=1);
require_once __DIR__.'/reader-economy.php';
require_once __DIR__.'/reader-trust.php';
function rk_score(PDO $db,string $id): int {
    $q=$db->prepare('SELECT COALESCE(SUM(sign),0) FROM portal_karma_signals WHERE subject_id=? AND revoked_at IS NULL');
    $q->execute([$id]);return max(0,(int)$q->fetchColumn());
}
function rk_existing(PDO $db,string $actor,string $subject): ?array {
    $q=$db->prepare('SELECT id,sign FROM portal_karma_signals WHERE actor_id=? AND subject_id=? AND revoked_at IS NULL');
    $q->execute([$actor,$subject]);return $q->fetch()?:null;
}
function rk_set(PDO $db,string $actor,string $public,int $sign): bool {
    if(!in_array($sign,[-1,1],true))throw new InvalidArgumentException('Недопустимая оценка.');
    return rt_transaction($db,function()use($db,$actor,$public,$sign){
        $subject=rt_target($db,$public,true);
        if($subject===null||$subject===$actor)throw new InvalidArgumentException('Нельзя оценить этот профиль.');
        $old=rk_existing($db,$actor,$subject);
        if($old&&(int)$old['sign']===$sign)return false;
        if($old){$q=$db->prepare('UPDATE portal_karma_signals SET revoked_at=UTC_TIMESTAMP() WHERE id=? AND actor_id=? AND revoked_at IS NULL');$q->execute([$old['id'],$actor]);}
        $q=$db->prepare('INSERT INTO portal_karma_signals(id,actor_id,subject_id,sign,created_at) VALUES (?,?,?,?,UTC_TIMESTAMP())');
        $q->execute([bin2hex(random_bytes(16)),$actor,$subject,$sign]);
        ra_event($db,$actor,'karma_set');return true;
    });
}
function rk_revoke(PDO $db,string $actor,string $id): bool {
    if(!preg_match('/^[a-f0-9]{32}$/D',$id))throw new InvalidArgumentException('Оценка не найдена.');
    return rt_transaction($db,function()use($db,$actor,$id){
        $q=$db->prepare('UPDATE portal_karma_signals SET revoked_at=UTC_TIMESTAMP() WHERE id=? AND actor_id=? AND revoked_at IS NULL');
        $q->execute([$id,$actor]);if($q->rowCount()!==1)return false;
        ra_event($db,$actor,'karma_revoke');return true;
    });
}
function rk_form(string $csrf,string $action,string $key,string $value,string $label): string {
    return '<form method="post" action="/auth/karma.php"><input type="hidden" name="csrf" value="'.h($csrf).'"><input type="hidden" name="action" value="'.h($action).'"><input type="hidden" name="'.h($key).'" value="'.h($value).'"><button type="submit" class="rp-secondary">'.h($label).'</button></form>';
}
function rk_other_ui(PDO $db,string $viewer,string $public,string $csrf): string {
    $id=rt_target($db,$public);if($id===null)return '';
    $out='<section class="rp-section"><h2>Карма</h2><p><strong>'.h(rk_score($db,$id)).'</strong></p>';
    if($viewer!==$id){
        $old=rk_existing($db,$viewer,$id);
        if($old)$out.='<p class="rp-muted">Ваша оценка: '.((int)$old['sign']===1?'Хороший опыт взаимодействия':'Есть проблема').'.</p>';
        $out.='<p class="rp-muted">Оценивайте только собственный опыт взаимодействия, а не взгляды или популярность человека.</p><div class="rs-actions">';
        if(!$old||(int)$old['sign']!==1)$out.=rk_form($csrf,'positive','person',$public,'Хороший опыт взаимодействия');
        if(!$old||(int)$old['sign']!==-1)$out.=rk_form($csrf,'negative','person',$public,'Есть проблема');
        if($old)$out.=rk_form($csrf,'revoke','rating',$old['id'],'Отозвать оценку');
        $out.='</div>';
    }
    return $out.'</section>';
}
function rk_self_ui(PDO $db,string $id,string $csrf): string {
    $out='<section class="rp-section"><h2>Карма</h2><p><strong>'.h(rk_score($db,$id)).'</strong></p><p class="rp-muted">Положительные оценки за опыт взаимодействия за вычетом отрицательных, не ниже нуля.</p>';
    $q=$db->prepare("SELECT k.id,k.sign,n.public_id,CASE WHEN n.listed=1 THEN COALESCE(p.display_name,r.display_name) ELSE NULL END AS name FROM portal_karma_signals k JOIN portal_readers r ON r.telegram_user_id=k.subject_id LEFT JOIN portal_reader_profiles p ON p.telegram_user_id=k.subject_id LEFT JOIN portal_reader_network n ON n.telegram_user_id=k.subject_id WHERE k.actor_id=? AND k.revoked_at IS NULL ORDER BY k.created_at DESC");
    $q->execute([$id]);$rows=$q->fetchAll();
    if($rows){
        $out.='<details><summary>Мои оценки</summary>';
        foreach($rows as $r){
            $out.='<div class="rs-actions"><span>'.($r['name']!==null?'<a href="/auth/network.php?person='.h($r['public_id']).'">'.h($r['name']).'</a>':'Скрытый профиль').' · '.((int)$r['sign']===1?'Хороший опыт':'Есть проблема').'</span>'.rk_form($csrf,'revoke','rating',$r['id'],'Отозвать').'</div>';
        }
        $out.='</details>';
    }
    return $out.'</section>';
}
// Existing bot scores are per message/group, not the former Core's bounded pair graph.
// Respect the hub's existing policy: only the account owner sees these totals.
function rc_self_scores(string $id): ?array {
    try{
        $root=dirname(PRIVATE_DIR,2).'/teni-rusi-hub-private';
        require_once $root.'/src/Bootstrap.php';
        $c=\TeniRusi\configuration();$db=\TeniRusi\database($c);
        $groups=['Тени Руси'=>$c['hub_id']];
        foreach($c['extra_groups']??[] as $g)if(($g['key']??null)==='dao')$groups['ДАО Русь']=$g['hub_id'];
        $out=[];$q=$db->prepare('SELECT COUNT(*) AS n,COALESCE(SUM(sign),0) AS score FROM trh_reactions WHERE hub_id=? AND author_id=?');
        foreach($groups as $title=>$hub){$q->execute([$hub,$id]);$r=$q->fetch();$out[$title]=(int)$r['n']>0?max(0,(int)$r['score']):null;}
        return $out;
    }catch(Throwable $e){error_log('Reader communication reputation: '.get_class($e));return null;}
}
function rc_self_ui(string $id): string {
    $out='<section class="rp-section"><h2>Репутация общения</h2>';
    $scores=rc_self_scores($id);
    if($scores===null)$out.='<p class="rp-muted">Данные Telegram временно недоступны.</p>';
    else foreach($scores as $title=>$score)$out.='<p>'.h($title).': <strong>'.($score===null?'Пока нет оценок':h($score)).'</strong></p>';
    return $out.'<p class="rp-muted">По действующим счётчикам реакций бота в группах Telegram. Отрицательные реакции уменьшают итог до нуля. Здесь видны только ваши итоги.</p></section>';
}
