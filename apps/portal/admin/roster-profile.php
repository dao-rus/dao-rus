<?php
declare(strict_types=1);
// Private profile records, independent of the historical trust graph.
function roster_verification_labels(): array {
    return ['verified'=>'Верифицирован','unverified'=>'Не верифицирован','unknown'=>'Нет данных'];
}
function roster_verification($status): string {
    return is_string($status)&&isset(roster_verification_labels()[$status])?$status:'unknown';
}
function roster_profile_draft(array $input): array {
    $out=[];
    foreach(['full_name'=>255,'city'=>100,'occupation'=>255,'about'=>2000,'verification_basis'=>500] as $key=>$max){
        $v=$input[$key]??'';
        if(!is_string($v)||!mb_check_encoding($v,'UTF-8')||mb_strlen($v)>$max)throw new InvalidArgumentException('Некорректное поле профиля или превышена допустимая длина.');
        $v=trim($v); $out[$key]=$v!==''?$v:null;
    }
    $status=$input['verification_status']??null;
    if(!is_string($status)||!isset(roster_verification_labels()[$status]))throw new InvalidArgumentException('Укажите статус верификации.');
    if($status==='verified'&&$out['verification_basis']===null)throw new InvalidArgumentException('Укажите основание, по которому верификация подтверждена.');
    $out['verification_status']=$status;
    if($status==='unknown')$out['verification_basis']=null;
    return $out;
}
function roster_profile_read(PDO $db,string $id): array {
    $q=$db->prepare('SELECT * FROM trh_member_profiles WHERE telegram_user_id=?');$q->execute([$id]);
    return $q->fetch()?:['full_name'=>null,'city'=>null,'occupation'=>null,'about'=>null,'verification_status'=>'unknown','verification_basis'=>null,'verification_recorded_at'=>null,'updated_at'=>null];
}
function roster_profile_save(PDO $db,string $id,array $input): void {
    $d=roster_profile_draft($input);
    $db->beginTransaction();
    try {
        $q=$db->prepare('INSERT INTO trh_member_profiles (telegram_user_id,updated_at) VALUES (?,?) ON DUPLICATE KEY UPDATE telegram_user_id=telegram_user_id');
        $q->execute([$id,time()]);
        $q=$db->prepare('SELECT verification_status,verification_basis,verification_recorded_at FROM trh_member_profiles WHERE telegram_user_id=? FOR UPDATE');
        $q->execute([$id]);$old=$q->fetch();
        $at=$d['verification_status']==='unknown'?null:($old['verification_status']===$d['verification_status']&&$old['verification_basis']===$d['verification_basis']?$old['verification_recorded_at']:time());
        $q=$db->prepare('UPDATE trh_member_profiles SET full_name=?,city=?,occupation=?,about=?,verification_status=?,verification_basis=?,verification_recorded_at=?,updated_at=? WHERE telegram_user_id=?');
        $q->execute([$d['full_name'],$d['city'],$d['occupation'],$d['about'],$d['verification_status'],$d['verification_basis'],$at,time(),$id]);
        $db->commit();
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
function roster_profile_page(PDO $db,string $hub,string $dao,string $id,string $back): void {
    if(!preg_match('/^[1-9][0-9]{0,15}$/D',$id)){http_response_code(404);page_top('Участник не найден');bottom();exit;}
    $q=$db->prepare('SELECT r.hub_id,r.is_member,r.joined_at,r.left_at,r.observed_at,p.username FROM trh_roster_membership r LEFT JOIN trh_people p ON p.hub_id=r.hub_id AND p.telegram_user_id=r.telegram_user_id WHERE r.telegram_user_id=? AND r.hub_id IN (?,?) ORDER BY p.updated_at DESC');
    $q->execute([$id,$hub,$dao]);$rows=$q->fetchAll();
    $q=$db->prepare('SELECT username,private_contact_at FROM trh_people WHERE hub_id=? AND telegram_user_id=?');
    $q->execute([$hub,$id]);$contact=$q->fetch();
    $privateAt=$contact['private_contact_at']??null;
    if(!$rows&&$privateAt===null){http_response_code(404);page_top('Участник не найден');bottom();exit;}
    $inGroup=false;
    foreach($rows as $r)if((int)$r['is_member']===1)$inGroup=true;
    $username=$contact?$contact['username']:($rows[0]['username']??null);
    if(!is_string($username)||!preg_match('/^[A-Za-z0-9_]{1,64}$/D',$username))$username=null;
    $label=$username?'@'.$username:'ID '.$id.' (без @username)';
    $url=$username?'https://t.me/'.$username:'tg://user?id='.$id;
    $profile=roster_profile_read($db,$id);
    $error='';
    if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'&&($_POST['action']??'')==='save-member-profile'){
        check_csrf();
        try{roster_profile_save($db,$id,$_POST);header('Location: '.$back.'&profile='.$id.'&saved=1');exit;}
        catch(InvalidArgumentException $e){$error=$e->getMessage();foreach(['full_name','city','occupation','about','verification_status','verification_basis'] as $k)if(is_string($_POST[$k]??null))$profile[$k]=$_POST[$k];}
    }
    page_top('Профиль участника');
    echo '<p><a href="'.h($back).'">← К списку участников</a></p>';
    if($error!=='')echo '<p class="error">'.h($error).'</p>';
    elseif(isset($_GET['saved']))echo '<p role="status">Профиль сохранён.</p>';
    echo '<div class="panel"><h2>'.h($label).'</h2><p>Telegram: <a href="'.h($url).'" target="_blank" rel="noopener noreferrer">'.h($label).'</a></p><p>Telegram ID: '.h($id).'</p>';
    echo '<p>Верификация: <strong>'.h(roster_verification_labels()[roster_verification($profile['verification_status'])]).'</strong></p>';
    if($profile['verification_recorded_at']!==null)echo '<p>Отметка внесена: '.h(gmdate('d.m.Y H:i',$profile['verification_recorded_at'])).' UTC</p>';
    foreach(['full_name'=>'ФИО','city'=>'Город','occupation'=>'Занятие','about'=>'О себе'] as $key=>$title)if(!empty($profile[$key]))echo '<p><strong>'.h($title).':</strong> '.nl2br(h($profile[$key])).'</p>';
    if($privateAt!==null)echo '<p>Личный контакт с Приёмной: '.h(gmdate('d.m.Y H:i',$privateAt)).' UTC'.(!$inGroup?' · Группа 0':'').'</p>';
    if(!$rows)echo '<p>Нет сведений о членстве в чатах.</p>';
    echo '<h3>Членство</h3><table><thead><tr><th>Группа</th><th>Статус</th><th>Вступление</th><th>Выход</th><th>Проверено (UTC)</th></tr></thead><tbody>';
    foreach($rows as $r)echo '<tr><td>'.($r['hub_id']===$dao?'ДАО Русь':'Тени Руси').'</td><td>'.($r['is_member']?'Состоит':'Не состоит').'</td><td>'.($r['joined_at']!==null?h(gmdate('d.m.Y',$r['joined_at'])):'Неизвестно').'</td><td>'.($r['left_at']!==null?h(gmdate('d.m.Y',$r['left_at'])):'—').'</td><td>'.h(gmdate('Y-m-d H:i',$r['observed_at'])).'</td></tr>';
    echo '</tbody></table></div>';
    $q=$db->prepare('SELECT opted_in FROM trh_broadcast_subscriptions WHERE telegram_user_id=?');$q->execute([$id]);$permission=$q->fetchColumn();
    echo '<p>Служебные оповещения: '.($permission===false?'Нет данных о согласии':((int)$permission===1?'Разрешены':'Отключены')).'</p>';
    echo '<form method="post" class="panel"><input type="hidden" name="csrf" value="'.h(csrf()).'"><h2>Сведения об участнике</h2><p>Заполняйте только известные сведения. Имена из телефонной книги не используются как ФИО.</p>';
    foreach(['full_name'=>['ФИО',255],'city'=>['Город',100],'occupation'=>['Занятие',255]] as $k=>[$title,$max])echo '<label>'.h($title).'<input name="'.h($k).'" maxlength="'.$max.'" value="'.h($profile[$k]??'').'"></label>';
    echo '<label>О себе<textarea name="about" rows="4" maxlength="2000">'.h($profile['about']??'').'</textarea></label>';
    echo '<label>Учётная отметка верификации<select name="verification_status">';
    foreach(roster_verification_labels() as $key=>$title)echo '<option value="'.h($key).'"'.($profile['verification_status']===$key?' selected':'').'>'.h($title).'</option>';
    echo '</select></label><label>Основание отметки<textarea name="verification_basis" rows="3" maxlength="500">'.h($profile['verification_basis']??'').'</textarea></label><p>Это запись Хранителя об известном статусе. Прежняя сеть взаимных подтверждений не восстановлена; отметка не меняет права участника, репутацию и вес голоса.</p><button name="action" value="save-member-profile">Сохранить</button></form>';
    bottom();exit;
}
