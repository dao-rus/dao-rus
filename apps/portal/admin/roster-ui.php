<?php
declare(strict_types=1);
// Called exclusively by the authenticated admin router. The registry lives in the hub database.
function roster_admin(): void
{
    page_top('Участники');
    echo '<p>Реестр членства в Telegram. Импорт и события вступления не означают принятия Кодекса или верификации.</p>';
    $filter=$_GET['group']??'all';
    if (!in_array($filter,['all','dao','hub','both','hub-only'],true)) $filter='all';
    $labels=['all'=>'Все','dao'=>'ДАО Русь','hub'=>'Тени Руси','both'=>'Обе группы','hub-only'=>'Только хаб'];
    echo '<p>';
    foreach ($labels as $key=>$label) echo '<a href="?section=roster&amp;group='.h($key).'">'.h($label).'</a> &nbsp; ';
    echo '</p>';
    try {
        $root=dirname(__DIR__,3).'/teni-rusi-hub-private';
        require_once $root.'/src/Bootstrap.php';
        require_once $root.'/src/Roster.php';
        $c=\TeniRusi\configuration(); $db=\TeniRusi\database($c);
        $hub=$c['hub_id']; $dao=null;
        foreach ($c['extra_groups']??[] as $g) if (($g['key']??null)==='dao') $dao=$g['hub_id'];
        if (!$dao || $dao===$hub) throw new RuntimeException('DAO group missing');
        $q=$db->prepare('SELECT r.hub_id,r.telegram_user_id,r.observed_at,p.username,p.updated_at FROM trh_roster_membership r LEFT JOIN trh_people p ON p.hub_id=r.hub_id AND p.telegram_user_id=r.telegram_user_id WHERE r.is_member=1 AND r.hub_id IN (?,?) ORDER BY p.updated_at DESC');
        $q->execute([$hub,$dao]); $people=[];
        foreach ($q as $r) {
            $id=$r['telegram_user_id'];
            if (!isset($people[$id])) $people[$id]=['username'=>is_string($r['username'])&&preg_match('/^[A-Za-z0-9_]{1,64}$/D',$r['username'])?$r['username']:null,'hub'=>false,'dao'=>false,'at'=>0];
            $people[$id][$r['hub_id']===$hub?'hub':'dao']=true;
            $people[$id]['at']=max($people[$id]['at'],(int)$r['observed_at']);
        }
        $hc=$dc=$both=0;
        foreach ($people as $p) { $hc+=(int)$p['hub'];$dc+=(int)$p['dao'];$both+=(int)($p['hub']&&$p['dao']); }
        echo '<p>Известные действующие участники: '.count($people).' · ДАО: '.$dc.' · Хаб: '.$hc.' · Обе группы: '.$both.'. До полной выгрузки реестр неполон.</p>';
        uksort($people,static fn($a,$b)=>strcasecmp($people[$a]['username']??('~'.$a),$people[$b]['username']??('~'.$b)));
        echo '<div class="panel"><table><thead><tr><th>Профиль Telegram</th><th>ДАО</th><th>Хаб</th><th>Проверено (UTC)</th></tr></thead><tbody>';
        foreach ($people as $id=>$p) {
            if (($filter==='dao'&&!$p['dao'])||($filter==='hub'&&!$p['hub'])||($filter==='both'&&!($p['hub']&&$p['dao']))||($filter==='hub-only'&&(!$p['hub']||$p['dao']))) continue;
            $url=$p['username']?'https://t.me/'.$p['username']:'tg://user?id='.$id;
            $label=$p['username']?'@'.$p['username']:'ID '.$id.' (без @username)';
            echo '<tr><td><a href="'.h($url).'" target="_blank" rel="noopener noreferrer">'.h($label).'</a></td><td>'.($p['dao']?'Да':'—').'</td><td>'.($p['hub']?'Да':'—').'</td><td>'.h(gmdate('Y-m-d H:i',$p['at'])).'</td></tr>';
        }
        echo '</tbody></table></div>';
    } catch (Throwable $e) { echo '<p class="error">Реестр пока недоступен. Проверьте конфигурацию и миграцию.</p>'; }
    bottom();exit;
}
