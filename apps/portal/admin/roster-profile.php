<?php
declare(strict_types=1);
// Private registry notes; verification is derived exclusively from the trust graph.
require_once __DIR__.'/reader-trust.php';
function roster_verification_labels(): array {
    return ['verified'=>'Верифицирован','unverified'=>'Не верифицирован','unknown'=>'Нет данных'];
}
function roster_verification($status): string {
    return is_string($status)&&isset(roster_verification_labels()[$status])?$status:'unknown';
}
function roster_profile_draft(array $input): array {
    $out=[];
    foreach(['full_name'=>255,'city'=>100,'occupation'=>255,'about'=>2000] as $key=>$max){
        $v=$input[$key]??'';
        if(!is_string($v)||!mb_check_encoding($v,'UTF-8')||mb_strlen($v)>$max)throw new InvalidArgumentException('Некорректное поле профиля или превышена допустимая длина.');
        $v=trim($v); $out[$key]=$v!==''?$v:null;
    }
    return $out;
}
function roster_profile_read(PDO $db,string $id): array {
    $q=$db->prepare('SELECT full_name,city,occupation,about,updated_at FROM trh_member_profiles WHERE telegram_user_id=?');$q->execute([$id]);
    return $q->fetch()?:['full_name'=>null,'city'=>null,'occupation'=>null,'about'=>null,'updated_at'=>null];
}
function roster_profile_save(PDO $db,string $id,array $input): void {
    $d=roster_profile_draft($input);
    $db->beginTransaction();
    try {
        $q=$db->prepare('INSERT INTO trh_member_profiles (telegram_user_id,updated_at) VALUES (?,?) ON DUPLICATE KEY UPDATE telegram_user_id=telegram_user_id');
        $q->execute([$id,time()]);
        $q=$db->prepare('UPDATE trh_member_profiles SET full_name=?,city=?,occupation=?,about=?,updated_at=? WHERE telegram_user_id=?');
        $q->execute([$d['full_name'],$d['city'],$d['occupation'],$d['about'],time(),$id]);
        $db->commit();
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
function roster_profile_page(PDO $db,string $hub,string $dao,string $id,string $back): void {
    if(empty($_SESSION['admin'])){http_response_code(403);exit;}
    $portal=\db();
    if(!preg_match('/^[1-9][0-9]{0,15}$/D',$id)){http_response_code(404);page_top('Участник не найден');bottom();exit;}
    $q=$db->prepare('SELECT r.hub_id,r.is_member,r.joined_at,r.left_at,r.observed_at,p.username FROM trh_roster_membership r LEFT JOIN trh_people p ON p.hub_id=r.hub_id AND p.telegram_user_id=r.telegram_user_id WHERE r.telegram_user_id=? AND r.hub_id IN (?,?) ORDER BY p.updated_at DESC');
    $q->execute([$id,$hub,$dao]);$rows=$q->fetchAll();
    $q=$db->prepare('SELECT username,private_contact_at FROM trh_people WHERE hub_id=? AND telegram_user_id=?');
    $q->execute([$hub,$id]);$contact=$q->fetch();
    $privateAt=$contact['private_contact_at']??null;
    $q=$portal->prepare('SELECT username FROM portal_readers WHERE telegram_user_id=?');$q->execute([$id]);$reader=$q->fetch();
    if(!$rows&&$privateAt===null&&!$reader){http_response_code(404);page_top('Участник не найден');bottom();exit;}
    $inGroup=false;
    foreach($rows as $r)if((int)$r['is_member']===1)$inGroup=true;
    $username=$reader['username']??$contact['username']??$rows[0]['username']??null;
    if(!is_string($username)||!preg_match('/^[A-Za-z0-9_]{1,64}$/D',$username))$username=null;
    $label=$username?'@'.$username:'ID '.$id.' (без @username)';
    $url=$username?'https://t.me/'.$username:'tg://user?id='.$id;
    $profile=roster_profile_read($db,$id);
    $error='';
    if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'&&($_POST['action']??'')==='save-member-profile'){
        check_csrf();
        try{roster_profile_save($db,$id,$_POST);header('Location: '.$back.'&profile='.$id.'&saved=1');exit;}
        catch(InvalidArgumentException $e){$error=$e->getMessage();foreach(['full_name','city','occupation','about'] as $k)if(is_string($_POST[$k]??null))$profile[$k]=$_POST[$k];}
    }
    if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'&&in_array($_POST['action']??null,['founder-confirm','founder-revoke'],true)){
        check_csrf();
        try{
            $founder=rt_founder($portal);
            if($_POST['action']==='founder-confirm'){
                if(($_POST['confirm']??null)!=='1')throw new InvalidArgumentException('Подтвердите знакомство.');
                rt_founder_confirm($portal,$id);
            }else{
                $edge=rt_existing($portal,$founder,$id);
                if($edge!==null)rt_revoke($portal,$founder,$edge);
            }
            header('Location: '.$back.'&profile='.$id.'&saved=1',true,303);exit;
        }catch(InvalidArgumentException $e){$error=$e->getMessage();}
    }
    $g=rt_graph($portal);$founder=rt_founder($portal);
    page_top('Профиль участника');
    echo '<p><a href="'.h($back).'">← К списку участников</a></p>';
    if($error!=='')echo '<p class="error">'.h($error).'</p>';
    elseif(isset($_GET['saved']))echo '<p role="status">Профиль сохранён.</p>';
    echo '<div class="panel"><h2>'.h($label).'</h2><p>Telegram: <a href="'.h($url).'" target="_blank" rel="noopener noreferrer">'.h($label).'</a></p><p>Telegram ID: '.h($id).'</p>';
    echo '<p>Верификация: <strong>'.h(roster_verification_labels()[rt_status($g,$id)]).'</strong> · '.h(rt_confirmation_label($g['points'][$id]??0)).'</p>';
    if($id===$founder)echo '<p>Основатель · исходная точка доверия.</p>';
    else{
        $edge=rt_existing($portal,$founder,$id);
        echo '<form method="post"><input type="hidden" name="csrf" value="'.h(csrf()).'">';
        if($edge!==null)echo '<p>Ваше подтверждение как основателя действует.</p><button name="action" value="founder-revoke">Отозвать моё подтверждение</button>';
        else echo '<label><input type="checkbox" name="confirm" value="1" required> Знаю этого человека лично или давно общаюсь с ним онлайн и уверен в его личности.</label><button name="action" value="founder-confirm">Подтвердить личность от имени основателя</button>';
        echo '</form>';
    }
    if(!$reader)echo '<p>Ещё не входил в Ядро. Подтверждение сохранится за Telegram ID и будет действовать при первом входе.</p>';
    foreach(['full_name'=>'ФИО','city'=>'Город','occupation'=>'Занятие','about'=>'О себе'] as $key=>$title)if(!empty($profile[$key]))echo '<p><strong>'.h($title).':</strong> '.nl2br(h($profile[$key])).'</p>';
    $q=$db->prepare('SELECT opted_in FROM trh_broadcast_subscriptions WHERE telegram_user_id=?');$q->execute([$id]);$permission=$q->fetchColumn();
    if($privateAt!==null)echo '<p>Личный контакт с Приёмной: '.h(gmdate('d.m.Y H:i',$privateAt)).' UTC'.(!$inGroup?((int)$permission===1?' · Группа 0':' · Контакт без согласия'):'').'</p>';
    if(!$rows)echo '<p>Нет сведений о членстве в чатах.</p>';
    echo '<h3>Членство</h3><table><thead><tr><th>Группа</th><th>Статус</th><th>Вступление</th><th>Выход</th><th>Проверено (UTC)</th></tr></thead><tbody>';
    foreach($rows as $r)echo '<tr><td>'.($r['hub_id']===$dao?'ДАО Русь':'Хаб').'</td><td>'.($r['is_member']?'Состоит':'Не состоит').'</td><td>'.($r['joined_at']!==null?h(gmdate('d.m.Y',$r['joined_at'])):'Неизвестно').'</td><td>'.($r['left_at']!==null?h(gmdate('d.m.Y',$r['left_at'])):'—').'</td><td>'.h(gmdate('Y-m-d H:i',$r['observed_at'])).'</td></tr>';
    echo '</tbody></table></div>';
    echo '<p>Служебные оповещения: '.($permission===false?'Нет данных о согласии':((int)$permission===1?'Разрешены':'Отключены')).'</p>';
    echo '<form method="post" class="panel"><input type="hidden" name="csrf" value="'.h(csrf()).'"><h2>Сведения об участнике</h2><p>Заполняйте только известные сведения. Имена из телефонной книги не используются как ФИО.</p>';
    foreach(['full_name'=>['ФИО',255],'city'=>['Город',100],'occupation'=>['Занятие',255]] as $k=>[$title,$max])echo '<label>'.h($title).'<input name="'.h($k).'" maxlength="'.$max.'" value="'.h($profile[$k]??'').'"></label>';
    echo '<label>О себе<textarea name="about" rows="4" maxlength="2000">'.h($profile['about']??'').'</textarea></label>';
    echo '<button name="action" value="save-member-profile">Сохранить</button></form>';
    bottom();exit;
}
