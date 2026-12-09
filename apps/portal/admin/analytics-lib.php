<?php
declare(strict_types=1);
function analytics_day(): string {return (new DateTimeImmutable('now',new DateTimeZone('Europe/Moscow')))->format('Y-m-d');}
function analytics_open(?string $path=null,bool $create=false): PDO {
    $path??=PRIVATE_DIR.'/analytics.sqlite';
    if(!$create&&!is_file($path))throw new RuntimeException('Analytics not installed');
    $old=umask(0077);
    try{$db=new PDO('sqlite:'.$path,null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);}
    finally{umask($old);}
    $db->exec('PRAGMA busy_timeout=3000');
    $db->exec('PRAGMA secure_delete=ON');
    return $db;
}
function analytics_bot(string $ua): bool {
    return !str_starts_with($ua,'Mozilla/') || preg_match('/bot|crawl|spider|headless|slurp|facebookexternalhit|preview|scanner|uptime|monitor|curl|wget|python/i',$ua)===1;
}
function analytics_device(string $ua): string {
    if(preg_match('/iPad|Tablet|Android(?!.*Mobile)/i',$ua))return 'tablet';
    if(preg_match('/Mobile|Android|iPhone|iPod/i',$ua))return 'mobile';
    return 'desktop';
}
function analytics_source(mixed $v): string {
    return is_string($v)&&in_array($v,['direct','internal','telegram','search','social','daorus','other'],true)?$v:'direct';
}
function analytics_referrer(mixed $v): string {
    if(!is_string($v)||strlen($v)>1024||preg_match('/[\x00-\x20\x7f]/',$v))return '';
    $u=parse_url($v);
    if(!is_array($u)||!in_array(strtolower($u['scheme']??''),['http','https'],true)||isset($u['user'])||isset($u['pass']))return '';
    $host=strtolower($u['host']??'');
    if(strlen($host)>253||!preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]{1,62}$/D',$host))return '';
    if(in_array($host,['daorus.org','www.daorus.org','dao.h1n.ru','www.dao.h1n.ru'],true))return '';
    // Keep only ordinary public paths; omit queries, fragments and potentially sensitive paths.
    $path=$u['path']??'';
    if(strlen($path)>220||!preg_match('~^/[a-zA-Z0-9._/\~-]*$~D',$path)||preg_match('~(?:^|/)(?:login|signin|auth|oauth|reset|invite|token|account|private|admin|callback|joinchat)(?:/|$)|[a-zA-Z0-9_-]{33,}|/\+~i',$path))$path='';
    return $host.rtrim($path,'/');
}
function analytics_utm(mixed $v): string {
    return is_string($v)&&preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_.-]{0,63}$/D',$v)?strtolower($v):'';
}
function analytics_campaign(mixed $v): string {
    if(!is_array($v))return '';
    $source=analytics_utm($v['source']??null);
    if($source==='')return '';
    $medium=analytics_utm($v['medium']??null);$campaign=analytics_utm($v['campaign']??null);
    return $source.($medium!==''?' / '.$medium:'').($campaign!==''?' / '.$campaign:'');
}
function analytics_country(array $server): string {
    $v=$server['GEOIP_COUNTRY_CODE']??$server['GEOIP2_COUNTRY_CODE']??'';
    return is_string($v)&&preg_match('/^[A-Z]{2}$/D',$v)?$v:'unknown';
}
function analytics_page_valid(string $page,?PDO $editorial=null): bool {
    if(in_array($page,['home','join'],true))return true;
    if(!preg_match('/^(article|rubric|author):([1-9][0-9]{0,9})$/D',$page,$m))return false;
    $table=['article'=>'articles','rubric'=>'rubrics','author'=>'authors'][$m[1]];
    $q=($editorial??db())->prepare('SELECT id FROM '.$table.' WHERE id=?'.($table==='articles'?" AND status='published' AND date<=UTC_TIMESTAMP()":''));
    $q->execute([$m[2]]);
    return (bool)$q->fetchColumn();
}
function analytics_prune(PDO $a,string $day): void {
    foreach(['daily_keys','daily_clients'] as $table){$q=$a->prepare('DELETE FROM '.$table.' WHERE day<?');$q->execute([$day]);}
}
function analytics_record(PDO $a,string $day,string $ip,string $ua,string $event,string $page,string $source,string $country,mixed $referrer=null,mixed $utm=null): bool {
    if(!filter_var($ip,FILTER_VALIDATE_IP)||analytics_bot($ua)||!in_array($event,['view','entrance'],true)||($event==='entrance'&&$page!=='join'))return false;
    $a->exec('BEGIN IMMEDIATE');
    try{
        analytics_prune($a,$day);
        $q=$a->prepare('INSERT OR IGNORE INTO daily_keys(day,secret) VALUES (?,?)');$q->execute([$day,bin2hex(random_bytes(32))]);
        $q=$a->prepare('SELECT secret FROM daily_keys WHERE day=?');$q->execute([$day]);
        $key=hash_hmac('sha256',$ip."\n".substr($ua,0,512),(string)$q->fetchColumn());
        $q=$a->prepare('SELECT events,viewed FROM daily_clients WHERE day=? AND client=?');$q->execute([$day,$key]);$old=$q->fetch();
        if($old&&(int)$old['events']>=200){$a->exec('COMMIT');return false;}
        $view=(int)($event==='view');$new=(int)($view&&(!$old||!(int)$old['viewed']));
        $q=$a->prepare('INSERT INTO daily_clients(day,client,events,viewed) VALUES (?,?,1,?) ON CONFLICT(day,client) DO UPDATE SET events=events+1,viewed=MAX(viewed,excluded.viewed)');
        $q->execute([$day,$key,$view]);
        $q=$a->prepare('INSERT INTO daily(day,views,visitors,join_views,entrance_clicks) VALUES (?,?,?,?,?) ON CONFLICT(day) DO UPDATE SET views=views+excluded.views,visitors=visitors+excluded.visitors,join_views=join_views+excluded.join_views,entrance_clicks=entrance_clicks+excluded.entrance_clicks');
        $q->execute([$day,$view,$new,(int)($view&&$page==='join'),(int)($event==='entrance')]);
        if($view){
            $q=$a->prepare('INSERT INTO breakdown(day,dimension,value,views) VALUES (?,?,?,1) ON CONFLICT(day,dimension,value) DO UPDATE SET views=views+1');
            $dimensions=['page'=>$page,'source'=>analytics_source($source),'device'=>analytics_device($ua),'country'=>$country];
            $ref=analytics_referrer($referrer);$campaign=analytics_campaign($utm);
            if($ref!=='')$dimensions['referrer']=$ref;
            elseif($source==='direct')$dimensions['referrer']='unknown';
            if($new)$dimensions['entry']=$page;
            if($campaign!=='')$dimensions['campaign']=$campaign;
            foreach($dimensions as $dim=>$value)$q->execute([$day,$dim,$value]);
        }
        $a->exec('COMMIT');return true;
    }catch(Throwable $e){$a->exec('ROLLBACK');throw $e;}
}
function analytics_report(PDO $a,int $days,string $today): array {
    $end=new DateTimeImmutable($today);$start=$end->modify('-'.($days-1).' days')->format('Y-m-d');
    $q=$a->prepare('SELECT * FROM daily WHERE day BETWEEN ? AND ? ORDER BY day');$q->execute([$start,$today]);
    $rows=[];foreach($q->fetchAll() as $r)$rows[$r['day']]=$r;
    $series=[];$sum=['views'=>0,'visitors'=>0,'join_views'=>0,'entrance_clicks'=>0];
    for($d=new DateTimeImmutable($start);$d<=$end;$d=$d->modify('+1 day')){
        $day=$d->format('Y-m-d');$r=$rows[$day]??(['day'=>$day]+array_fill_keys(array_keys($sum),0));$series[]=$r;
        foreach($sum as $k=>$v)$sum[$k]+=(int)$r[$k];
    }
    $groups=[];
    $q=$a->prepare('SELECT value,SUM(views) n FROM breakdown WHERE day BETWEEN ? AND ? AND dimension=? GROUP BY value ORDER BY n DESC,value LIMIT 30');
    foreach(['page','source','device','country','referrer','entry','campaign'] as $dim){$q->execute([$start,$today,$dim]);$groups[$dim]=$q->fetchAll();}
    $q=$a->prepare("SELECT value,SUM(views) n FROM breakdown WHERE day BETWEEN ? AND ? AND dimension='page' AND value LIKE ? GROUP BY value ORDER BY n DESC,value LIMIT 15");
    foreach(['article','rubric'] as $dim){$q->execute([$start,$today,$dim.':%']);$groups[$dim]=$q->fetchAll();}
    return ['start'=>$start,'end'=>$today,'daily'=>$series,'sum'=>$sum,'groups'=>$groups];
}
