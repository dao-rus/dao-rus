<?php
declare(strict_types=1);
// No public entry point: only the authenticated admin router calls this function.
function broadcast_admin(): void
{
    page_top('Оповещения');
    $values=['audience'=>'all','body'=>'','button_label'=>'','button_url'=>''];
    $preview=null;$error='';$notice='';
    try{
        $root=dirname(__DIR__,3).'/teni-rusi-hub-private';
        require_once $root.'/src/Bootstrap.php';
        require_once $root.'/src/Broadcast.php';
        $c=\TeniRusi\configuration();$db=\TeniRusi\database($c);
        $action=$_SERVER['REQUEST_METHOD']==='POST'?($_POST['action']??''):'';
        if($action==='mail-preview'){
            foreach($values as $k=>$v)if(is_string($_POST[$k]??null))$values[$k]=$_POST[$k];
            $preview=\TeniRusi\Broadcast::draft($values);
            $counts=\TeniRusi\Broadcast::counts($db,$c,$preview['audience']);
            $key=bin2hex(random_bytes(16));
            $_SESSION['mail_preview']=['draft'=>$preview,'key'=>$key,'at'=>time()];
        }elseif(in_array($action,['mail-launch','mail-test'],true)){
            $saved=$_SESSION['mail_preview']??null;
            $key=$_POST['key']??null;
            if(!is_array($saved)||!is_string($key)||!hash_equals($saved['key'],$key)||time()-$saved['at']>1800)throw new InvalidArgumentException('Предпросмотр устарел. Создайте новый.');
            $values=$saved['draft'];
            $isTest=$action==='mail-test';
            $submission=$isTest?substr(hash('sha256','test:'.$key),0,32):$key;
            \TeniRusi\Broadcast::enqueue($db,$c,$values,$submission,$isTest);
            $notice=$isTest?'Тестовая отправка Хранителю поставлена в очередь.':'Оповещение поставлено в очередь.';
            if(!$isTest)unset($_SESSION['mail_preview']);
            else{$preview=$saved['draft'];$counts=\TeniRusi\Broadcast::counts($db,$c,$preview['audience']);}
        }elseif($action==='mail-cancel'){
            \TeniRusi\Broadcast::cancel($db,is_string($_POST['key']??null)?$_POST['key']:'');
            $notice='Не начатые отправки остановлены. Сообщение, уже переданное Telegram, отозвать нельзя.';
        }
    }catch(InvalidArgumentException $e){$error=$e->getMessage();}
    catch(Throwable $e){$error='Операция недоступна. Проверьте конфигурацию и таблицы оповещений.';unset($db);}
    if($error!=='')echo '<p class="error">'.h($error).'</p>';
    if($notice!=='')echo '<p role="status">'.h($notice).'</p>';
    echo '<p>Служебные оповещения отправляются вручную по необходимости. Новые участники дают согласие при приёме; действующие участники и люди группы 0 могут разрешить сообщения по ссылке <a href="https://t.me/Daorus_bot?start=notifications" target="_blank" rel="noopener noreferrer">@Daorus_bot</a>. Отказ от необязательных сообщений: <code>/unsubscribe</code>. Группа 0 включает только известные личные контакты вне обоих чатов. Наличие в реестре не означает согласие или техническую доступность личного чата.</p>';
    if(isset($db)){
        $labels=\TeniRusi\Broadcast::AUDIENCES;
        echo '<form method="post" class="panel"><input type="hidden" name="csrf" value="'.h(csrf()).'"><h2>Новое сообщение</h2><label>Аудитория<select name="audience">';
        foreach($labels as $key=>$label){$n=\TeniRusi\Broadcast::counts($db,$c,$key);echo '<option value="'.h($key).'"'.($values['audience']===$key?' selected':'').'>'.h($label).' — '.$n['subscribed'].' разрешили из '.$n['members'].'</option>';}
        echo '</select></label><label>Текст<textarea name="body" rows="8" maxlength="3800" required>'.h($values['body']).'</textarea></label><label>Название кнопки (необязательно)<input name="button_label" maxlength="64" value="'.h($values['button_label']).'"></label><label>HTTPS-ссылка кнопки<input name="button_url" type="url" maxlength="1000" value="'.h($values['button_url']).'"></label><button name="action" value="mail-preview">Предпросмотр</button></form>';
        if($preview!==null){
            $key=$_SESSION['mail_preview']['key'];
            echo '<div class="panel"><h2>Предпросмотр</h2><p>'.h($labels[$preview['audience']]).': '.$counts['subscribed'].' разрешили из '.$counts['members'].' человек.</p><p>'.nl2br(h($preview['body'])).'</p><p>Отказаться от необязательных оповещений: /unsubscribe</p>';
            if($preview['button_url']!==null)echo '<p><a href="'.h($preview['button_url']).'" target="_blank" rel="noopener noreferrer">'.h($preview['button_label']).'</a></p>';
            echo '<form method="post"><input type="hidden" name="csrf" value="'.h(csrf()).'"><input type="hidden" name="key" value="'.h($key).'"><button name="action" value="mail-test">Тест Хранителю</button> <button name="action" value="mail-launch"'.($counts['subscribed']===0?' disabled':'').'>Отправить оповещение</button></form><p>Отправляется сохранённый предпросмотр. Для изменения текста или аудитории создайте новый предпросмотр. Состав получателей проверяется ещё раз при отправке.</p></div>';
        }
        echo '<h2>История</h2><div class="panel">';
        $rows=$db->query('SELECT * FROM trh_broadcast_campaigns ORDER BY created_at DESC LIMIT 20')->fetchAll();
        $q=$db->prepare('SELECT status,COUNT(*) n FROM trh_broadcast_deliveries WHERE campaign_id=? GROUP BY status');
        $states=['pending'=>'В очереди','processing'=>'Отправляется','sent'=>'Доставлено Telegram','blocked'=>'Недоступен','failed'=>'Ошибка','unknown'=>'Неизвестно','skipped'=>'Пропущено','cancelled'=>'Остановлено'];
        $campaignStates=['queued'=>'В очереди','finished'=>'Завершено','cancelled'=>'Остановлено'];
        if(!$rows)echo '<p>Оповещений ещё нет.</p>';
        foreach($rows as $r){
            $q->execute([$r['id']]);$parts=[];foreach($q as $n)$parts[]=($states[$n['status']]??$n['status']).': '.$n['n'];
            echo '<article><h3>'.h(($labels[$r['audience']]??'Тест Хранителю').' · '.gmdate('Y-m-d H:i',$r['created_at']).' UTC').'</h3><p>'.h($campaignStates[$r['status']]??$r['status']).' · '.h(implode(' · ',$parts)).'</p><p>'.nl2br(h($r['body'])).'</p>';
            if($r['status']==='queued')echo '<form method="post"><input type="hidden" name="csrf" value="'.h(csrf()).'"><input type="hidden" name="key" value="'.h($r['id']).'"><button name="action" value="mail-cancel">Остановить</button></form>';
            echo '</article><hr>';
        }
        echo '</div>';
    }
    bottom();exit;
}
