<?php
declare(strict_types=1);
// Called exclusively by the authenticated admin router. The registry lives in the hub database.
require_once __DIR__.'/roster-profile.php';
function roster_admin(): void
{
    $filter=$_GET['group']??'all';
    if (!in_array($filter,['all','dao','hub','both','dao-only','hub-only','zero','contact-only','portal-only'],true)) $filter='all';
    $labels=['all'=>'Все','dao'=>'ДАО Русь','hub'=>'Хаб','both'=>'Оба чата','dao-only'=>'Только ДАО','hub-only'=>'Только хаб','zero'=>'Группа 0','contact-only'=>'Контакты без согласия','portal-only'=>'Только Ядро'];
    $dateCols=match($filter){'zero','contact-only','portal-only'=>[],'dao','dao-only'=>['dao'],'hub','hub-only'=>['hub'],default=>['dao','hub']};
    $sort=$_GET['sort']??'name';
    if (!in_array($sort,array_merge(['name','verification'],$dateCols),true)) $sort='name';
    $dir=($_GET['dir']??'')==='desc'?'desc':'asc';
    $sortLink=static function(string $key,string $label) use ($filter,$sort,$dir): string {
        $next=$sort===$key&&$dir==='asc'?'desc':'asc';
        return '<a href="?section=roster&amp;group='.h($filter).'&amp;sort='.h($key).'&amp;dir='.$next.'">'.h($label).($sort===$key?($dir==='asc'?' ↑':' ↓'):'').'</a>';
    };
    $rendered=false;
    try {
        $root=dirname(__DIR__,3).'/teni-rusi-hub-private';
        require_once $root.'/src/Bootstrap.php';
        require_once $root.'/src/Roster.php';
        $c=\TeniRusi\configuration(); $db=\TeniRusi\database($c);
        $portal=\db();$graph=rt_graph($portal);
        $hub=$c['hub_id']; $dao=null;
        foreach ($c['extra_groups']??[] as $g) if (($g['key']??null)==='dao') $dao=$g['hub_id'];
        if (!$dao || $dao===$hub) throw new RuntimeException('DAO group missing');
        $back='?section=roster&group='.$filter.'&sort='.$sort.'&dir='.$dir;
        if(isset($_GET['profile'])){
            roster_profile_page($db,$hub,$dao,is_string($_GET['profile'])?$_GET['profile']:'',$back);
        }
        page_top('Участники');
        $rendered=true;
        echo '<p>Реестр сети. Группа 0 — люди вне обоих чатов, разрешившие личные оповещения. Личные контакты без действующего согласия учитываются отдельно. Наличие в реестре не означает принятия Кодекса или верификации.</p>';
    echo '<p>';
    foreach ($labels as $key=>$label) echo '<a href="?section=roster&amp;group='.h($key).'&amp;sort='.h($sort).'&amp;dir='.$dir.'">'.h($label).'</a> &nbsp; ';
    echo '</p>';

        $q=$db->prepare('SELECT r.hub_id,r.telegram_user_id,r.observed_at,r.joined_at,p.username,p.updated_at FROM trh_roster_membership r LEFT JOIN trh_people p ON p.hub_id=r.hub_id AND p.telegram_user_id=r.telegram_user_id WHERE r.is_member=1 AND r.hub_id IN (?,?) ORDER BY p.updated_at DESC');
        $q->execute([$hub,$dao]); $people=[];
        foreach ($q as $r) {
            $id=$r['telegram_user_id'];
            if (!isset($people[$id])) $people[$id]=['username'=>is_string($r['username'])&&preg_match('/^[A-Za-z0-9_]{1,64}$/D',$r['username'])?$r['username']:null,'hub'=>false,'dao'=>false,'at'=>0,'verification'=>rt_status($graph,(string)$id),'hub_join'=>null,'dao_join'=>null,'portal'=>false,'zero'=>false];
            $group=$r['hub_id']===$hub?'hub':'dao';
            $people[$id][$group]=true;
            $people[$id][$group.'_join']=$r['joined_at']!==null?(int)$r['joined_at']:null;
            $people[$id]['at']=max($people[$id]['at'],(int)$r['observed_at']);
        }
        $q=$db->prepare('SELECT p.telegram_user_id,p.username,p.private_contact_at,p.updated_at,COALESCE(s.opted_in,0) AS opted_in FROM trh_people p LEFT JOIN trh_broadcast_subscriptions s ON s.telegram_user_id=p.telegram_user_id WHERE p.hub_id=? AND p.private_contact_at IS NOT NULL AND NOT EXISTS (SELECT 1 FROM trh_roster_membership r WHERE r.telegram_user_id=p.telegram_user_id AND r.hub_id IN (?,?) AND r.is_member=1)');
        $q->execute([$hub,$hub,$dao]);
        foreach($q as $r){
            $id=$r['telegram_user_id'];
            if(isset($people[$id]))continue;
            $people[$id]=['username'=>is_string($r['username'])&&preg_match('/^[A-Za-z0-9_]{1,64}$/D',$r['username'])?$r['username']:null,'hub'=>false,'dao'=>false,'at'=>(int)$r['updated_at'],'verification'=>rt_status($graph,(string)$id),'hub_join'=>null,'dao_join'=>null,'portal'=>false,'zero'=>(int)$r['opted_in']===1,'contact_only'=>(int)$r['opted_in']!==1];
        }
        foreach($portal->query('SELECT telegram_user_id,username,UNIX_TIMESTAMP(COALESCE(last_login_at,bot_contact_at,created_at)) AS at,last_login_at,dao_application_state FROM portal_readers') as $r){
            $id=$r['telegram_user_id'];$username=is_string($r['username'])&&preg_match('/^[A-Za-z0-9_]{1,64}$/D',$r['username'])?$r['username']:null;
            if(!isset($people[$id]))$people[$id]=['username'=>$username,'hub'=>false,'dao'=>false,'at'=>(int)$r['at'],'verification'=>rt_status($graph,(string)$id),'hub_join'=>null,'dao_join'=>null,'portal'=>$r['last_login_at']!==null,'zero'=>false];
            else{$people[$id]['portal']=$r['last_login_at']!==null;$people[$id]['at']=max($people[$id]['at'],(int)$r['at']);if($username!==null)$people[$id]['username']=$username;}
            $people[$id]['application']=$r['dao_application_state'];
        }
        // A confirmed person who subsequently leaves both groups remains in the single registry.
        $q=$db->prepare('SELECT p.username,r.observed_at FROM trh_roster_membership r LEFT JOIN trh_people p ON p.hub_id=r.hub_id AND p.telegram_user_id=r.telegram_user_id WHERE r.telegram_user_id=? AND r.hub_id IN (?,?) ORDER BY r.observed_at DESC LIMIT 1');
        foreach($graph['verified'] as $id=>$v)if(!isset($people[$id])){
            $q->execute([(string)$id,$hub,$dao]);$r=$q->fetch();
            if($r)$people[$id]=['username'=>is_string($r['username'])&&preg_match('/^[A-Za-z0-9_]{1,64}$/D',$r['username'])?$r['username']:null,'hub'=>false,'dao'=>false,'at'=>(int)$r['observed_at'],'verification'=>'verified','hub_join'=>null,'dao_join'=>null,'portal'=>false,'zero'=>false];
        }
        $hc=$dc=$both=$zero=$portalOnly=$contactOnly=0;
        foreach ($people as $p) { $hc+=(int)$p['hub'];$dc+=(int)$p['dao'];$both+=(int)($p['hub']&&$p['dao']);$zero+=(int)$p['zero'];$contactOnly+=(int)($p['contact_only']??false);$portalOnly+=(int)($p['portal']&&!$p['zero']&&!($p['contact_only']??false)&&!$p['hub']&&!$p['dao']); }
        echo '<p>Всего в реестре: '.count($people).' · ДАО: '.$dc.' · Хаб: '.$hc .' · Обе группы: '.$both.' · Группа 0: '.$zero.' · Контакты без согласия: '.$contactOnly.' · Только Ядро: '.$portalOnly.'. Верификация рассчитывается из единого графа доверия.</p>';
        uksort($people,static function($a,$b) use ($people,$sort,$dir): int {
            if($sort==='verification'){
                $rank=['unverified'=>0,'verified'=>1,'unknown'=>2];
                $x=$people[$a]['verification'];$y=$people[$b]['verification'];
                if(($x==='unknown')!==($y==='unknown'))return $x==='unknown'?1:-1;
                $cmp=$rank[$x]<=>$rank[$y];
                if($cmp!==0)return $dir==='desc'?-$cmp:$cmp;
                $cmp=strcasecmp($people[$a]['username']??('~'.$a),$people[$b]['username']??('~'.$b));
                return $cmp?:strcmp((string)$a,(string)$b);
            }
            $field=$sort==='name'?'username':$sort.'_join';
            $x=$people[$a][$field];$y=$people[$b][$field];
            if (($x===null)!==($y===null)) return $x===null?1:-1;
            $cmp=$x===null?0:($sort==='name'?strcasecmp($x,$y):($x<=>$y));
            return $cmp!==0?($dir==='desc'?-$cmp:$cmp):strcmp((string)$a,(string)$b);
        });
        echo '<p>Нажмите заголовок столбца для сортировки. Неизвестные даты и статусы верификации всегда в конце списка.</p>';
        echo '<div class="panel"><table><thead><tr><th>'.$sortLink('name','Профиль Telegram').'</th><th>ДАО</th><th>Хаб</th><th>Заявка в ДАО</th><th>'.$sortLink('verification','Верификация').'</th>';
        foreach($dateCols as $col) echo '<th>'.$sortLink($col,$col==='dao'?'Вступление в ДАО':'Вступление в хаб').'</th>';
        echo '<th>Последние сведения (UTC)</th></tr></thead><tbody>';
        foreach ($people as $id=>$p) {
            if (($filter==='dao'&&!$p['dao'])||($filter==='hub'&&!$p['hub'])||($filter==='both'&&!($p['hub']&&$p['dao']))||($filter==='dao-only'&&(!$p['dao']||$p['hub']))||($filter==='hub-only'&&(!$p['hub']||$p['dao']))||($filter==='zero'&&!$p['zero'])||($filter==='contact-only'&&!($p['contact_only']??false))||($filter==='portal-only'&&(!$p['portal']||$p['zero']||($p['contact_only']??false)||$p['hub']||$p['dao']))) continue;
            $url=$back.'&profile='.$id;
            $label=$p['username']?'@'.$p['username']:'ID '.$id.' (без @username)';
            echo '<tr><td><a href="'.h($url).'">'.h($label).'</a></td><td>'.($p['dao']?'Да':'—').'</td><td>'.($p['hub']?'Да':'—').'</td><td>'.h(['contact'=>'Контакт','questionnaire'=>'Анкета','submitted'=>'Подана','declined'=>'Отказ','deferred'=>'Отложена'][$p['application']??'']??'—').'</td><td>'.h(roster_verification_labels()[$p['verification']]).'</td>';
            foreach($dateCols as $col) echo '<td>'.($p[$col.'_join']!==null?h(gmdate('d.m.Y',$p[$col.'_join'])):($p[$col]?'Неизвестно':'—')).'</td>';
            echo '<td>'.h(gmdate('Y-m-d H:i',$p['at'])).'</td></tr>';
        }
        echo '</tbody></table></div>';
    } catch (Throwable $e) { if(!$rendered&&!headers_sent())page_top('Участники'); echo '<p class="error">Реестр пока недоступен. Проверьте конфигурацию и миграцию.</p>'; }
    bottom();exit;
}
