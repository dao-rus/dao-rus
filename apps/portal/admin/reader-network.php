<?php
declare(strict_types=1);
// Existing catalog profiles keep their visibility; a new bot-first profile needs explicit publication.
// Roster and admin-only profiles are never a source of public profile information.
function rn_settings(PDO $db,string $id): array {
    $q=$db->prepare('SELECT public_id,show_avatar,show_contact,catalog_visible FROM portal_reader_network WHERE telegram_user_id=?');
    $q->execute([$id]);return $q->fetch()?:['public_id'=>null,'show_avatar'=>0,'show_contact'=>0,'catalog_visible'=>0];
}
function rn_save(PDO $db,string $id,array $post): void {
    $flags=[];
    foreach(['show_avatar','show_contact'] as $k){
        $v=$post[$k]??'0';
        if(!is_string($v)||!in_array($v,['0','1'],true))throw new InvalidArgumentException('Некорректные настройки сети.');
        $flags[]=(int)$v;
    }
    // Only the explicit visibility control changes the publication state.
    $explicit=($post['catalog_visibility_present']??null)==='1';
    $visible=$post['catalog_visible']??'0';
    if($explicit&&(!is_string($visible)||!in_array($visible,['0','1'],true)))throw new InvalidArgumentException('Некорректная видимость профиля.');
    $q=$db->prepare('INSERT INTO portal_reader_network(telegram_user_id,public_id,show_avatar,show_contact,catalog_visible,updated_at) VALUES (?,?,?,?,?,UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE show_avatar=VALUES(show_avatar),show_contact=VALUES(show_contact),catalog_visible=IF(?,VALUES(catalog_visible),catalog_visible),updated_at=UTC_TIMESTAMP()');
    $q->execute([$id,bin2hex(random_bytes(16)),...$flags,$explicit?(int)$visible:0,(int)$explicit]);
}
function rn_public_id(mixed $v): bool {return is_string($v)&&preg_match('/^[a-f0-9]{32}$/D',$v)===1;}
function rn_link(array $params=[]): string {return '/auth/network.php'.($params?'?'.http_build_query($params,'','&',PHP_QUERY_RFC3986):'');}
function rn_filters(array $params): array {
    $out=[];
    foreach(['q'=>100,'city'=>200,'interest'=>80] as $k=>$max){
        $v=rp_text($params[$k]??'',$max);
        if($v!=='')$out[$k]=$v;
    }
    if(isset($out['city'],$out['interest']))throw new InvalidArgumentException('Выберите одно сообщество.');
    return $out;
}
function rn_base(): string {
    return " FROM portal_reader_network n JOIN portal_readers r ON r.telegram_user_id=n.telegram_user_id LEFT JOIN portal_reader_profiles p ON p.telegram_user_id=r.telegram_user_id WHERE n.catalog_visible=1";
}
function rn_columns(): string {
    return "n.public_id,COALESCE(p.display_name,r.display_name) AS name,
 CASE WHEN n.show_contact=1 THEN r.username ELSE NULL END AS username,
 p.residence_name AS city,
 CASE WHEN p.facts_visibility='members' THEN p.occupation ELSE NULL END AS occupation,
 (n.show_avatar=1 AND EXISTS(SELECT 1 FROM portal_reader_avatars a WHERE a.telegram_user_id=r.telegram_user_id)) AS has_avatar";
}
function rn_list(PDO $db,array $filters,int $page=1,?string $exclude=null): array {
    $sql='SELECT '.rn_columns().rn_base();$args=[];
    if($exclude!==null){$sql.=' AND r.telegram_user_id<>?';$args[]=$exclude;}
    if(isset($filters['q'])){
        $s='%'.strtr($filters['q'],['!'=>'!!','%'=>'!%','_'=>'!_']).'%';
        $sql.=" AND (COALESCE(CONVERT(p.display_name USING utf8mb4) COLLATE utf8mb4_unicode_ci,CONVERT(r.display_name USING utf8mb4) COLLATE utf8mb4_unicode_ci) LIKE ? ESCAPE '!' OR (n.show_contact=1 AND CONVERT(r.username USING utf8mb4) COLLATE utf8mb4_unicode_ci LIKE ? ESCAPE '!'))";$args[]=$s;$args[]=$s;
        // An optional leading @ is only meaningful for disclosed usernames.
        $usernameQuery=ltrim($filters['q'],'@');
        $args[count($args)-1]=$usernameQuery===''?'@':'%'.strtr($usernameQuery,['!'=>'!!','%'=>'!%','_'=>'!_']).'%';
    }
    if(isset($filters['city'])){$sql.=" AND p.residence_key=?";$args[]=rp_key($filters['city']);}
    if(isset($filters['interest'])){$sql.=" AND EXISTS(SELECT 1 FROM portal_reader_interests i WHERE i.telegram_user_id=r.telegram_user_id AND i.normalized_label=?)";$args[]=rp_key($filters['interest']);}
    $offset=(max(1,min(1000,$page))-1)*50;
    $q=$db->prepare($sql.' ORDER BY name,n.public_id LIMIT 51 OFFSET '.$offset);$q->execute($args);
    return $q->fetchAll();
}
function rn_person(PDO $db,string $public): ?array {
    if(!rn_public_id($public))return null;
    $sql='SELECT '.rn_columns().",CASE WHEN p.bio_visibility='members' THEN p.bio ELSE NULL END AS bio".rn_base().' AND n.public_id=?';
    $q=$db->prepare($sql);$q->execute([$public]);$p=$q->fetch();
    if(!$p)return null;
    $q=$db->prepare("SELECT i.label FROM portal_reader_interests i JOIN portal_reader_network n ON n.telegram_user_id=i.telegram_user_id WHERE n.public_id=? AND n.catalog_visible=1 ORDER BY i.id");
    $q->execute([$public]);$p['interests']=$q->fetchAll(PDO::FETCH_COLUMN);
    $q=$db->prepare("SELECT i.url FROM portal_reader_resources i JOIN portal_reader_network n ON n.telegram_user_id=i.telegram_user_id WHERE n.public_id=? AND n.catalog_visible=1 AND i.visibility='members' ORDER BY i.id");
    $q->execute([$public]);$p['resources']=$q->fetchAll(PDO::FETCH_COLUMN);
    return $p;
}
// Membership is derived from the owner's saved fields, not publication flags.
// The viewer ID must come from the authenticated session, never a request parameter.
function rn_own_group(PDO $db,string $viewer,array $filters): ?array {
    if(isset($filters['city'])){
        $sql="SELECT p.residence_name AS label,1 AS visible FROM portal_reader_profiles p LEFT JOIN portal_reader_network n ON n.telegram_user_id=p.telegram_user_id WHERE p.telegram_user_id=? AND p.residence_key=?";
        $key=rp_key($filters['city']);
    }elseif(isset($filters['interest'])){
        $sql="SELECT i.label,1 AS visible FROM portal_reader_interests i LEFT JOIN portal_reader_network n ON n.telegram_user_id=i.telegram_user_id WHERE i.telegram_user_id=? AND i.normalized_label=?";
        $key=rp_key($filters['interest']);
    }else return null;
    $q=$db->prepare($sql);$q->execute([$viewer,$key]);$group=$q->fetch();
    return $group?:null;
}
function rn_groups(PDO $db,bool $cities,?string $viewer=null): array {
    if($cities)$sql="SELECT MIN(p.residence_name) AS label,COUNT(*) AS total,COALESCE(MAX(p.telegram_user_id=?),0) AS mine FROM portal_reader_profiles p JOIN portal_reader_network n ON n.telegram_user_id=p.telegram_user_id AND n.catalog_visible=1 WHERE p.residence_key IS NOT NULL GROUP BY p.residence_key ORDER BY mine DESC,total DESC,label LIMIT 500";
    else $sql="SELECT MIN(i.label) AS label,COUNT(*) AS total,COALESCE(MAX(i.telegram_user_id=?),0) AS mine FROM portal_reader_interests i JOIN portal_reader_network n ON n.telegram_user_id=i.telegram_user_id AND n.catalog_visible=1 GROUP BY i.normalized_label ORDER BY mine DESC,total DESC,label LIMIT 500";
    $q=$db->prepare($sql);$q->execute([$viewer]);return $q->fetchAll();
}
function rn_avatar(PDO $db,string $public): ?string {
    if(!rn_public_id($public))return null;
    $q=$db->prepare('SELECT a.avatar_webp FROM portal_reader_avatars a JOIN portal_reader_network n ON n.telegram_user_id=a.telegram_user_id WHERE n.public_id=? AND n.catalog_visible=1 AND n.show_avatar=1');
    $q->execute([$public]);$v=$q->fetchColumn();
    return is_string($v)&&$v!==''?$v:null;
}
function rn_initials(string $name): string {
    $parts=preg_split('/\s+/u',trim($name),-1,PREG_SPLIT_NO_EMPTY)?:[];
    return mb_strtoupper(implode('',array_map(static fn($v)=>mb_substr($v,0,1),array_slice($parts,0,2))),'UTF-8')?:'·';
}
function rn_photo(string $name,?string $src=null): string {
    return $src!==null?'<img class="reader-profile-avatar" src="'.h($src).'" width="96" height="96" alt="">':'<span class="reader-profile-avatar rp-initials" aria-hidden="true">'.h(rn_initials($name)).'</span>';
}
function rn_settings_form(array $n,string $csrf): string {
    $s='<section class="rp-section"><h2>Видимость в сети</h2>';
    $s.='<input type="hidden" name="catalog_visibility_present" value="1">';
    foreach(['catalog_visible'=>'Показывать мой профиль в каталоге (имя, город, интересы)','show_avatar'=>'Показывать аватар в сети','show_contact'=>'Показывать ссылку на мой Telegram'] as $key=>$label){
        $s.='<label class="rn-check"><input type="checkbox" name="'.$key.'" value="1"'.(!empty($n[$key])?' checked':'').'> '.h($label).'</label>';
    }
    $s.='<p class="rp-muted">При включении профиля имя, указанный город и интересы видны вошедшим на портал. Без разрешения они не отображаются в каталоге и сводках городов. Остальные личные сведения — согласно вашим настройкам. Дата рождения, образование и семейное положение доступны только вам.</p>';
    if(!empty($n['catalog_visible'])&&rn_public_id($n['public_id']??null))$s.='<p><a href="'.h(rn_link(['person'=>$n['public_id']])).'">Мой профиль в сети →</a></p>';
    return $s.'</section>';
}
