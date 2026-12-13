<?php
declare(strict_types=1);
require_once __DIR__.'/reader-profile.php';
require_once __DIR__.'/reader-economy.php';
function cd_canon(): array {
    return ['dao-code-1'=>'Не нападай первым.','dao-code-2'=>'Стой за свою свободу, уважай чужую. Границы свобод определяют договор и вече.','dao-code-3'=>'Власть принадлежит народу.'];
}
function cd_id(mixed $v): bool {return is_string($v)&&preg_match('/^[a-f0-9]{32}$/D',$v)===1;}
function cd_text(mixed $v,int $limit,bool $required=true,bool $multi=false): string {
    $s=rp_text($v,$limit,$multi);
    if($required&&$s==='')throw new InvalidArgumentException('Заполните обязательные поля.');
    return $s;
}
function cd_recommendations(PDO $db,bool $all=false): array {
    return $db->query('SELECT * FROM portal_code_recommendations'.($all?'':" WHERE status='published'").' ORDER BY position,category,title,id')->fetchAll();
}
function cd_section(PDO $db,mixed $key,bool $lock=false): ?int {
    if(!is_string($key))return null;
    if(isset(cd_canon()[$key])||$key==='dao-code-all')return 1;
    if(!str_starts_with($key,'rec-')||!cd_id(substr($key,4)))return null;
    $q=$db->prepare("SELECT version FROM portal_code_recommendations WHERE id=? AND status='published'".($lock?' FOR UPDATE':''));
    $q->execute([substr($key,4)]);$v=$q->fetchColumn();return $v===false?null:(int)$v;
}
function cd_save_recommendation(PDO $db,array $p): string {
    $id=$p['id']??'';if($id!==''&&!cd_id($id))throw new InvalidArgumentException('Запись не найдена.');
    $category=cd_text($p['category']??null,120);$title=cd_text($p['title']??null,200);
    $body=cd_text($p['body']??null,12000,true,true);$ref=cd_text($p['decision_ref']??'',500,false);
    $status=$p['status']??null;if(!in_array($status,['draft','published','archived'],true))throw new InvalidArgumentException('Укажите статус.');
    $position=filter_var($p['position']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>100000]]);
    if($position===false)throw new InvalidArgumentException('Укажите порядок от 0 до 100000.');
    $db->beginTransaction();
    try{
        $version=1;
        if($id===''){
            $id=bin2hex(random_bytes(16));
            $q=$db->prepare('INSERT INTO portal_code_recommendations(id,version,category,title,body,decision_ref,status,position,updated_at) VALUES (?,?,?,?,?,?,?,?,UTC_TIMESTAMP())');
            $q->execute([$id,$version,$category,$title,$body,$ref,$status,$position]);
        }else{
            $q=$db->prepare('SELECT * FROM portal_code_recommendations WHERE id=? FOR UPDATE');$q->execute([$id]);$old=$q->fetch();
            if(!$old)throw new InvalidArgumentException('Запись не найдена.');
            if((string)$old['version']!==($p['version']??null))throw new InvalidArgumentException('Запись уже изменена. Обновите страницу.');
            if([$category,$title,$body,$ref,$status,$position]===[$old['category'],$old['title'],$old['body'],$old['decision_ref'],$old['status'],(int)$old['position']]){$db->commit();return $id;}
            $version=(int)$old['version']+1;
            $q=$db->prepare('UPDATE portal_code_recommendations SET version=?,category=?,title=?,body=?,decision_ref=?,status=?,position=?,updated_at=UTC_TIMESTAMP() WHERE id=?');
            $q->execute([$version,$category,$title,$body,$ref,$status,$position,$id]);
        }
        $q=$db->prepare('INSERT INTO portal_code_revisions(recommendation_id,version,category,title,body,decision_ref,status,position,created_at) VALUES (?,?,?,?,?,?,?,?,UTC_TIMESTAMP())');
        $q->execute([$id,$version,$category,$title,$body,$ref,$status,$position]);$db->commit();return $id;
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
function cd_change(PDO $db,string $actor,array $p): void {
    $action=$p['action']??null;$section=$p['section']??null;
    if(!in_array($action,['create','edit','delete','helpful'],true)||!is_string($section))throw new InvalidArgumentException('Недопустимое действие.');
    $body=in_array($action,['create','edit'],true)?cd_text($p['body']??null,2000,true,true):null;
    $db->beginTransaction();
    try{
        $q=$db->prepare('SELECT telegram_user_id FROM portal_readers WHERE telegram_user_id=? FOR UPDATE');$q->execute([$actor]);
        if(!$q->fetchColumn())throw new InvalidArgumentException('Нет учётной записи.');
        $version=cd_section($db,$section,true);if($version===null)throw new InvalidArgumentException('Раздел недоступен.');
        if($action==='create'){
            if((string)$version!==($p['section_version']??null))throw new InvalidArgumentException('Текст рекомендации изменился. Откройте актуальную версию.');
            $q=$db->prepare('SELECT 1 FROM portal_code_comments WHERE author_id=? AND created_at>UTC_TIMESTAMP()-INTERVAL 30 SECOND LIMIT 1');$q->execute([$actor]);
            if($q->fetchColumn())throw new InvalidArgumentException('Подождите 30 секунд перед следующей публикацией.');
            $parent=$p['parent_id']??'';if($parent==='')$parent=null;
            if($parent!==null){
                if(!cd_id($parent))throw new InvalidArgumentException('Ответ недоступен.');
                $q=$db->prepare('SELECT section_key,parent_id,hidden_at,deleted_at FROM portal_code_comments WHERE id=? FOR UPDATE');$q->execute([$parent]);$row=$q->fetch();
                if(!$row||$row['section_key']!==$section||$row['parent_id']!==null||$row['hidden_at']!==null||$row['deleted_at']!==null)throw new InvalidArgumentException('Ответ недоступен.');
            }
            $id=bin2hex(random_bytes(16));$q=$db->prepare('INSERT INTO portal_code_comments(id,section_key,section_version,author_id,parent_id,body,created_at,updated_at) VALUES (?,?,?,?,?,?,UTC_TIMESTAMP(),UTC_TIMESTAMP())');
            $q->execute([$id,$section,$version,$actor,$parent,$body]);
            $q=$db->prepare('INSERT INTO portal_code_reads(reader_id,comment_id) VALUES (?,?)');$q->execute([$actor,$id]);
        }else{
            $id=$p['comment_id']??null;if(!cd_id($id))throw new InvalidArgumentException('Комментарий не найден.');
            $q=$db->prepare('SELECT * FROM portal_code_comments WHERE id=? FOR UPDATE');$q->execute([$id]);$row=$q->fetch();
            if(!$row||$row['section_key']!==$section||$row['deleted_at']!==null||$row['hidden_at']!==null)throw new InvalidArgumentException('Комментарий недоступен.');
            if($action==='helpful'){
                if($row['author_id']===$actor)throw new InvalidArgumentException('Нельзя оценить свой комментарий.');
                $q=$db->prepare('DELETE FROM portal_code_helpful WHERE comment_id=? AND reader_id=?');$q->execute([$id,$actor]);
                if(!$q->rowCount()){$q=$db->prepare('INSERT INTO portal_code_helpful(comment_id,reader_id) VALUES (?,?)');$q->execute([$id,$actor]);}
            }else{
                if($row['author_id']!==$actor)throw new InvalidArgumentException('Можно изменить только свой комментарий.');
                if($action==='edit'){$q=$db->prepare('UPDATE portal_code_comments SET body=?,updated_at=UTC_TIMESTAMP() WHERE id=?');$q->execute([$body,$id]);}
                else{$q=$db->prepare('UPDATE portal_code_comments SET body=NULL,deleted_at=UTC_TIMESTAMP(),updated_at=UTC_TIMESTAMP(),pinned_at=NULL WHERE id=?');$q->execute([$id]);}
            }
        }
        ra_event($db,$actor,'code_comment_'.$action);$db->commit();
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
function cd_moderate(PDO $db,array $p): void {
    $id=$p['comment_id']??null;$action=$p['action']??null;
    if(!cd_id($id)||!in_array($action,['hide','unhide','pin','unpin'],true))throw new InvalidArgumentException('Недопустимое действие.');
    $reason=$action==='hide'?cd_text($p['reason']??null,500):null;
    $db->beginTransaction();
    try{
        $q=$db->prepare('SELECT * FROM portal_code_comments WHERE id=? FOR UPDATE');$q->execute([$id]);$r=$q->fetch();
        if(!$r||$r['deleted_at']!==null)throw new InvalidArgumentException('Комментарий недоступен.');
        if($action==='pin'&&($r['parent_id']!==null||$r['hidden_at']!==null))throw new InvalidArgumentException('Можно закрепить только открытый основной комментарий.');
        $sql=match($action){'hide'=>'hidden_at=UTC_TIMESTAMP(),hidden_reason=?,pinned_at=NULL','unhide'=>'hidden_at=NULL,hidden_reason=NULL','pin'=>'pinned_at=UTC_TIMESTAMP()','unpin'=>'pinned_at=NULL'};
        $q=$db->prepare('UPDATE portal_code_comments SET '.$sql.' WHERE id=?');$q->execute($action==='hide'?[$reason,$id]:[$id]);$db->commit();
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
function cd_visible_sections(): string {
    return "(c.section_key IN ('dao-code-1','dao-code-2','dao-code-3','dao-code-all') OR EXISTS(SELECT 1 FROM portal_code_recommendations rec WHERE CONCAT('rec-',rec.id)=c.section_key AND rec.status='published'))";
}
function cd_unread(PDO $db,string $viewer): array {
    $q=$db->prepare('SELECT c.section_key,COUNT(*) AS n FROM portal_code_comments c WHERE c.hidden_at IS NULL AND c.deleted_at IS NULL AND c.author_id<>? AND '.cd_visible_sections().' AND NOT EXISTS(SELECT 1 FROM portal_code_reads r WHERE r.reader_id=? AND r.comment_id=c.id) GROUP BY c.section_key');
    $q->execute([$viewer,$viewer]);return $q->fetchAll(PDO::FETCH_KEY_PAIR);
}
function cd_count(PDO $db,string $section): int {
    $q=$db->prepare('SELECT COUNT(*) FROM portal_code_comments WHERE section_key=? AND hidden_at IS NULL AND deleted_at IS NULL');$q->execute([$section]);return (int)$q->fetchColumn();
}
function cd_comments(PDO $db,string $viewer,string $section,string $sort,int $page): array {
    if(cd_section($db,$section)===null)return [[],[],false];
    $cols="c.id,c.parent_id,c.author_id,c.section_version,c.created_at,c.updated_at,c.hidden_at,c.deleted_at,c.hidden_reason,c.pinned_at,CASE WHEN c.hidden_at IS NULL AND c.deleted_at IS NULL THEN c.body ELSE NULL END AS body,COALESCE(p.display_name,r.display_name) AS name,CASE WHEN n.listed=1 THEN n.public_id ELSE NULL END AS public_id,COALESCE(hh.helpful,0) AS helpful,COALESCE(hh.helped,0) AS helped";
    $from=' FROM portal_code_comments c JOIN portal_readers r ON r.telegram_user_id=c.author_id LEFT JOIN portal_reader_profiles p ON p.telegram_user_id=r.telegram_user_id LEFT JOIN portal_reader_network n ON n.telegram_user_id=r.telegram_user_id LEFT JOIN (SELECT comment_id,COUNT(*) AS helpful,MAX(reader_id=?) AS helped FROM portal_code_helpful GROUP BY comment_id) hh ON hh.comment_id=c.id WHERE c.section_key=?';
    $offset=(max(1,min(1000,$page))-1)*25;
    $q=$db->prepare('SELECT '.$cols.$from.' AND c.parent_id IS NULL ORDER BY (c.pinned_at IS NOT NULL) DESC,'.($sort==='top'?'helpful DESC,':'').'c.created_at DESC,c.id DESC LIMIT 26 OFFSET '.$offset);
    $q->execute([$viewer,$section]);$roots=$q->fetchAll();$more=count($roots)>25;$roots=array_slice($roots,0,25);$replies=[];
    if($roots){
        $ids=array_column($roots,'id');$q=$db->prepare('SELECT '.$cols.$from.' AND c.parent_id IN ('.implode(',',array_fill(0,count($ids),'?')).') ORDER BY c.created_at,c.id');
        $q->execute([$viewer,$section,...$ids]);foreach($q as $r)$replies[$r['parent_id']][]=$r;
    }
    return [$roots,$replies,$more];
}
function cd_mark_read(PDO $db,string $viewer,array $roots,array $replies): void {
    $q=$db->prepare('INSERT IGNORE INTO portal_code_reads(reader_id,comment_id) SELECT ?,id FROM portal_code_comments WHERE id=? AND hidden_at IS NULL AND deleted_at IS NULL');
    foreach($roots as $r)foreach(array_merge([$r],$replies[$r['id']]??[]) as $c)if($c['body']!==null)$q->execute([$viewer,$c['id']]);
}
function cd_notice(PDO $db,string $viewer): string {
    $n=cd_unread($db,$viewer);if(!$n)return '';
    $first=array_key_first($n);
    return '<p class="rp-notice"><a href="/auth/code.php?section='.h($first).'#'.h($first).'">Новые комментарии к Кодексу: '.h(array_sum($n)).'</a></p>';
}
