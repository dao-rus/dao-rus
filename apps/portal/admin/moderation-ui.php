<?php
declare(strict_types=1);
// Only the authenticated admin router calls this function.
function moderation_admin(): void
{
    $error='';
    try{
        $root=dirname(__DIR__,3).'/teni-rusi-hub-private';
        require_once $root.'/src/Bootstrap.php';
        require_once $root.'/src/Moderation.php';
        $db=\TeniRusi\database(\TeniRusi\configuration());
        $values=\TeniRusi\Moderation::settings($db);
        if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'&&($_POST['action']??'')==='save-moderation'){
            check_csrf();
            foreach(['hub_enabled','dao_enabled'] as $k)$values[$k]=($_POST[$k]??null)==='1';
            foreach(['dictionary','warnings'] as $k)if(is_string($_POST[$k]??null))$values[$k]=$_POST[$k];
            try{
                \TeniRusi\Moderation::save($db,$_POST);
                header('Location: ?section=moderation&saved=1');exit;
            }catch(InvalidArgumentException $e){$error=$e->getMessage();}
        }
    }catch(Throwable $e){$error='Настройки модерации недоступны. Проверьте конфигурацию и миграцию.';unset($db);}
    page_top('Модерация');
    if($error!=='')echo '<p class="error">'.h($error).'</p>';
    elseif(isset($_GET['saved']))echo '<p role="status">Настройки сохранены.</p>';
    if(isset($db)){
        echo '<p>@Daorus_bot отвечает на сообщения с матом, не удаляет их и не меняет репутацию. Предупреждения чередуются отдельно в каждом чате.</p>';
        echo '<form method="post" class="panel"><input type="hidden" name="csrf" value="'.h(csrf()).'">';
        foreach(['hub_enabled'=>'Хаб «Тени Руси»','dao_enabled'=>'ДАО Русь'] as $key=>$label)echo '<label><input type="checkbox" name="'.h($key).'" value="1"'.($values[$key]?' checked':'').'> '.h($label).'</label>';
        echo '<label>Словарь<textarea name="dictionary" rows="16" maxlength="15000">'.h($values['dictionary']).'</textarea></label><p>Одно слово на строку. Звёздочка в конце означает начало слова и его производные. Регистр и различие е/ё не учитываются. Пустой словарь отключает распознавание.</p>';
        echo '<label>Предупреждения по порядку<textarea name="warnings" rows="10" maxlength="15000">'.h($values['warnings']).'</textarea></label><p>Одна фраза на строку, от 1 до 30. После последней используется первая.</p>';
        echo '<button name="action" value="save-moderation">Сохранить</button></form>';
    }
    bottom();exit;
}
