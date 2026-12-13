<?php
declare(strict_types=1);
require_once __DIR__.'/reader-code.php';
function code_admin_form(array $r): string {
    $out='<form method="post" class="panel"><input type="hidden" name="csrf" value="'.h(csrf()).'"><input type="hidden" name="action" value="save-recommendation"><input type="hidden" name="id" value="'.h($r['id']??'').'"><input type="hidden" name="version" value="'.h($r['version']??'').'">';
    $out.='<label>Рубрика<input name="category" maxlength="120" required placeholder="Правила жизни, политика..." value="'.h($r['category']??'').'"></label><label>Заголовок<input name="title" maxlength="200" required value="'.h($r['title']??'').'"></label><label>Текст рекомендации<textarea name="body" rows="6" maxlength="12000" required>'.h($r['body']??'').'</textarea></label><label>Основание / решение ДАО (необязательно)<input name="decision_ref" maxlength="500" value="'.h($r['decision_ref']??'').'"></label><label>Порядок<input type="number" min="0" max="100000" name="position" required value="'.h($r['position']??100).'"></label><label>Статус<select name="status">';
    foreach(['draft'=>'Черновик','published'=>'Опубликовано','archived'=>'В архиве'] as $s=>$label)$out.='<option value="'.$s.'"'.(($r['status']??'draft')===$s?' selected':'').'>'.h($label).'</option>';
    return $out.'</select></label><p>Публикация добавляет рекомендацию только во 2-ю ступень.</p><button type="submit">Сохранить</button></form>';
}
function code_admin(): never {
    if(empty($_SESSION['admin'])){http_response_code(403);exit;}
    $db=db();$error='';$view=($_GET['view']??null)==='comments'?'comments':'recommendations';
    if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
        check_csrf();
        try{
            if(($_POST['action']??null)==='save-recommendation'){cd_save_recommendation($db,$_POST);$view='recommendations';}
            else{cd_moderate($db,$_POST);$view='comments';}
            header('Location: /admin/?section=code&view='.$view,true,303);exit;
        }catch(InvalidArgumentException $e){$error=$e->getMessage();}
    }
    page_top('Кодекс');
    echo '<p><a href="/auth/code.php">Открыть Кодекс</a> · <a href="?section=code">Рекомендации</a> · <a href="?section=code&view=comments">Модерация комментариев</a></p>';
    if($error!=='')echo '<p class="error">'.h($error).'</p>';
    if($view==='recommendations'){
        echo '<h2>1-я ступень. Канон (только чтение)</h2><ol>';foreach(cd_canon() as $body)echo '<li>'.h($body).'</li>';echo '</ol><h2>2-я ступень. Рекомендации</h2><p>Рубрики создаются при добавлении рекомендации. Канон не редактируется через эту форму. Черновики и архив не видны читателям.</p><h3>Добавить рекомендацию</h3>'.code_admin_form([]);
        foreach(cd_recommendations($db,true) as $r){
            echo '<details><summary>'.h($r['category'].' — '.$r['title']).' · редакция '.h($r['version']).' · '.h(['draft'=>'Черновик','published'=>'Опубликовано','archived'=>'В архиве'][$r['status']]).'</summary>'.code_admin_form($r);
            $q=$db->prepare('SELECT * FROM portal_code_revisions WHERE recommendation_id=? ORDER BY version DESC');$q->execute([$r['id']]);
            echo '<details><summary>История редакций</summary>';
            foreach($q as $old)echo '<section class="panel"><h4>Редакция '.h($old['version']).' · '.h($old['created_at']).' UTC</h4><p>'.h($old['category'].' — '.$old['title']).'</p><p>'.nl2br(h($old['body'])).'</p><p>'.h($old['decision_ref']).' · '.h($old['status']).' · порядок '.h($old['position']).'</p></section>';
            echo '</details></details>';
        }
    }else{
        $page=filter_var($_GET['page']??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>1000]])?:1;$offset=($page-1)*50;
        $rows=$db->query('SELECT c.*,COALESCE(p.display_name,r.display_name) AS name FROM portal_code_comments c JOIN portal_readers r ON r.telegram_user_id=c.author_id LEFT JOIN portal_reader_profiles p ON p.telegram_user_id=r.telegram_user_id ORDER BY c.created_at DESC,c.id DESC LIMIT 51 OFFSET '.$offset)->fetchAll();
        $more=count($rows)>50;$rows=array_slice($rows,0,50);
        echo '<h2>Комментарии</h2>';
        foreach($rows as $r){
            echo '<section class="panel"><p>'.h($r['section_key']).' · '.h($r['name']).' · '.h($r['created_at']).'</p><p>'.nl2br(h($r['body']??'Удалён автором')).'</p>';
            if($r['deleted_at']===null){
                $actions=$r['hidden_at']!==null?['unhide'=>'Восстановить']:['hide'=>'Скрыть'];
                if($r['hidden_at']===null&&$r['parent_id']===null)$actions+=($r['pinned_at']!==null?['unpin'=>'Открепить']:['pin'=>'Закрепить']);
                if($r['hidden_at']!==null)echo '<p>Причина: '.h($r['hidden_reason']).'</p>';
                foreach($actions as $action=>$label){
                    echo '<form method="post"><input type="hidden" name="csrf" value="'.h(csrf()).'"><input type="hidden" name="action" value="'.$action.'"><input type="hidden" name="comment_id" value="'.h($r['id']).'">';
                    if($action==='hide')echo '<label>Причина<input name="reason" maxlength="500" required></label>';
                    echo '<button type="submit">'.h($label).'</button></form>';
                }
            }
            echo '</section>';
        }
        if($page>1)echo '<a href="?section=code&view=comments&page='.($page-1).'">← Назад</a> ';
        if($more)echo '<a href="?section=code&view=comments&page='.($page+1).'">Далее →</a>';
    }
    bottom();exit;
}
