<?php
declare(strict_types=1);
require_once __DIR__.'/reader-economy.php';
// Own, named network, and blind network records have different read scopes.
function rs_types(): array {
    return [
        'need'=>['?','Нужно','Потребности и поиск','То, чего вам сейчас не хватает.'],
        'search'=>['⌕','Ищу','Потребности и поиск','Человек, вещь, информация или контакт, которые вы ищете.'],
        'can'=>['!','Могу','Возможности и ресурсы','То, что вы сейчас готовы сделать или предложить другим.'],
        'have'=>['+','Есть','Возможности и ресурсы','Ресурсы, вещи, время или возможности, которыми располагаете.'],
        'know'=>['i','Знаю','Компетенции','Области знаний и опыта.'],
        'skill'=>['✓','Умею','Компетенции','Навыки и действия, которые вы умеете выполнять.'],
        'want'=>['♥','Хочу','Намерения и деятельность','То, к чему вы стремитесь.'],
        'doing'=>['▶','Делаю','Намерения и деятельность','Проекты и дела, которыми занимаетесь сейчас.'],
        'idea'=>['✦','Идея','Намерения и деятельность','Мысли и замыслы, которые хотите воплотить.'],
        'dating'=>['⚭','Ближе','Человеческие связи','Близкий друг, отношения, семья, человек, который поймёт.'],
    ];
}
function rs_visibility_labels(): array {
    return ['private'=>'Только мне','members'=>'Вошедшим на портал','network_blind'=>'Анонимно в обмене','match_only'=>'Только при совпадении (пока скрыто)','circle'=>'Моему кругу (пока скрыто)'];
}
function rs_visibility_options(string $type): array {
    if($type==='dating')return ['private','match_only'];
    return ['private','members','match_only','circle',...(in_array($type,['need','have'],true)?['network_blind']:[])];
}
function rs_kind(mixed $v): string {
    if(!is_string($v)||!isset(rs_types()[$v]))throw new InvalidArgumentException('Выберите категорию.');
    return $v;
}
function rs_id(mixed $v): bool {return is_string($v)&&preg_match('/^[a-f0-9]{32}$/D',$v)===1;}
function rs_draft(array $post): array {
    $type=rs_kind($post['kind']??null);$label=rp_text($post['label']??null,120);
    if($label==='')throw new InvalidArgumentException('Введите заголовок записи.');
    $description=rp_text($post['description']??'',10000,true);$vis=$post['visibility']??null;
    if(!is_string($vis)||!in_array($vis,rs_visibility_options($type),true))throw new InvalidArgumentException('Выберите допустимую видимость.');
    return ['kind'=>$type,'label'=>$label,'description'=>$description,'visibility'=>$vis];
}
function rs_own(PDO $db,string $owner): array {
    $q=$db->prepare('SELECT id,kind,label,description,visibility,status,updated_at FROM portal_reader_signals WHERE telegram_user_id=? ORDER BY updated_at DESC,id');
    $q->execute([$owner]);return $q->fetchAll();
}
function rs_own_item(PDO $db,string $owner,string $id): ?array {
    if(!rs_id($id))return null;
    $q=$db->prepare('SELECT id,kind,label,description,visibility,status FROM portal_reader_signals WHERE id=? AND telegram_user_id=?');
    $q->execute([$id,$owner]);return $q->fetch()?:null;
}
function rs_change(PDO $db,string $owner,array $post): void {
    $action=$post['action']??null;
    if(!in_array($action,['save','archive','restore'],true))throw new InvalidArgumentException('Неизвестное действие.');
    $id=$post['id']??'';
    if($id!==''&&!rs_id($id))throw new InvalidArgumentException('Запись не найдена.');
    $db->beginTransaction();
    try{
        $q=$db->prepare('SELECT telegram_user_id FROM portal_readers WHERE telegram_user_id=? FOR UPDATE');$q->execute([$owner]);
        if(!$q->fetchColumn())throw new InvalidArgumentException('Учётная запись не найдена.');
        $old=$id!==''?rs_own_item($db,$owner,$id):null;
        if($id!==''&&!$old)throw new InvalidArgumentException('Запись не найдена.');
        if($action==='save'){
            $d=rs_draft($post);
            if($old){
                if($old['status']!=='active')throw new InvalidArgumentException('Сначала восстановите запись из архива.');
                $q=$db->prepare('UPDATE portal_reader_signals SET kind=?,label=?,description=?,visibility=?,updated_at=UTC_TIMESTAMP() WHERE id=? AND telegram_user_id=?');
                $q->execute([$d['kind'],$d['label'],$d['description'],$d['visibility'],$id,$owner]);
            }else{
                $q=$db->prepare('SELECT COUNT(*) FROM portal_reader_signals WHERE telegram_user_id=?');$q->execute([$owner]);
                if((int)$q->fetchColumn()>=500)throw new InvalidArgumentException('Достигнут лимит в 500 записей.');
                $q=$db->prepare("INSERT INTO portal_reader_signals(id,telegram_user_id,kind,label,description,visibility,status,created_at,updated_at) VALUES (?,?,?,?,?,?,'active',UTC_TIMESTAMP(),UTC_TIMESTAMP())");
                $q->execute([bin2hex(random_bytes(16)),$owner,$d['kind'],$d['label'],$d['description'],$d['visibility']]);
                if(in_array($d['kind'],['need','have'],true))rd_credit($db,$owner,$d['kind'].'_first_created');
            }
        }else{
            if(!$old)throw new InvalidArgumentException('Запись не найдена.');
            $q=$db->prepare('UPDATE portal_reader_signals SET status=?,updated_at=UTC_TIMESTAMP() WHERE id=? AND telegram_user_id=?');
            $q->execute([$action==='archive'?'archived':'active',$id,$owner]);
        }
        ra_event($db,$owner,$action==='save'?($old?'signal_edit':'signal_create'):'signal_'.$action);
        $db->commit();
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
function rs_network(PDO $db,?string $kind,string $search='',int $page=1): array {
    // Never return owner IDs, record IDs, dates, city, or contact for blind entries.
    $sql="SELECT s.kind,s.label,s.description,s.visibility,
 CASE WHEN s.visibility='members' THEN n.public_id ELSE NULL END AS public_id,
 CASE WHEN s.visibility='members' THEN COALESCE(p.display_name,r.display_name) ELSE NULL END AS name
 FROM portal_reader_signals s JOIN portal_readers r ON r.telegram_user_id=s.telegram_user_id
 LEFT JOIN portal_reader_network n ON n.telegram_user_id=s.telegram_user_id
 LEFT JOIN portal_reader_profiles p ON p.telegram_user_id=s.telegram_user_id
 WHERE s.status='active' AND s.kind<>'dating'
 AND ((s.visibility='members' AND n.catalog_visible=1) OR (s.visibility='network_blind' AND s.kind IN ('need','have')))";
    $args=[];
    if($kind!==null){$sql.=' AND s.kind=?';$args[]=rs_kind($kind);}
    if($search!==''){$q='%'.strtr($search,['!'=>'!!','%'=>'!%','_'=>'!_']).'%';$sql.=" AND (s.label LIKE ? ESCAPE '!' OR s.description LIKE ? ESCAPE '!')";$args[]=$q;$args[]=$q;}
    $offset=(max(1,min(1000,$page))-1)*50;
    $q=$db->prepare($sql.' ORDER BY s.updated_at DESC,s.id LIMIT 51 OFFSET '.$offset);$q->execute($args);return $q->fetchAll();
}
function rs_person(PDO $db,string $public): array {
    if(!rn_public_id($public))return [];
    $q=$db->prepare("SELECT s.kind,s.label,s.description FROM portal_reader_signals s JOIN portal_reader_network n ON n.telegram_user_id=s.telegram_user_id WHERE n.public_id=? AND n.catalog_visible=1 AND s.status='active' AND s.visibility='members' AND s.kind<>'dating' ORDER BY s.updated_at DESC,s.id");
    $q->execute([$public]);return $q->fetchAll();
}
function rs_href(array $params=[]): string {return '/auth/exchange.php'.($params?'?'.http_build_query($params,'','&',PHP_QUERY_RFC3986):'');}
function rs_card(array $s,bool $named=false): string {
    $t=rs_types()[$s['kind']]??['•','Запись'];
    $out='<article class="rs-card"><small class="rp-muted">'.h($t[0].' '.$t[1]).'</small><h3>'.h($s['label']).'</h3>';
    if($s['description']!=='')$out.='<p class="rn-bio">'.h($s['description']).'</p>';
    if($named){
        if(($s['visibility']??null)==='network_blind')$out.='<p class="rp-muted">Анонимная запись</p>';
        elseif(!empty($s['public_id'])&&!empty($s['name']))$out.='<p><a href="'.h(rn_link(['person'=>$s['public_id']])).'">'.h($s['name']).'</a></p>';
    }
    return $out.'</article>';
}
function rs_matrix(array $entries): string {
    $groups=[];
    foreach(rs_types() as $key=>$t)$groups[$t[2]][$key]=$t;
    $out='<section class="rp-section"><h2>Мои записи</h2><p class="rp-muted">Потребности, возможности, компетенции и намерения.</p>';
    foreach($groups as $group=>$types){
        $out.='<h3>'.h($group).'</h3><div class="rs-matrix">';
        foreach($types as $key=>$t){
            $n=count(array_filter($entries,static fn($s)=>$s['kind']===$key&&$s['status']==='active'));
            $out.='<div class="rs-tile"><a href="'.h(rs_href(['view'=>'mine','kind'=>$key])).'"><strong>'.h($t[0].' '.$t[1]).'</strong> <span>'.h($n).'</span></a><a href="'.h(rs_href(['new'=>$key])).'" aria-label="'.h('Добавить: '.$t[1]).'">+</a></div>';
        }
        $out.='</div>';
    }
    return $out.'<p><a href="/auth/exchange.php?view=mine">Все мои записи →</a></p></section>';
}
