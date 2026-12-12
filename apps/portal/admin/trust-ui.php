<?php
declare(strict_types=1);
require_once __DIR__.'/reader-trust.php';
function trust_admin(): never {
    // This function is routed only after the existing CMS admin authentication and CSRF guard.
    if(empty($_SESSION['admin'])){http_response_code(403);exit;}
    $db=db();$error='';
    if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
        check_csrf();
        try{
            if(($_POST['action']??null)!=='trust-add-root'||($_POST['confirm']??null)!=='1'||!is_string($_POST['person']??null))throw new InvalidArgumentException('Подтвердите личное знакомство.');
            rt_add_root($db,$_POST['person']);
            header('Location: /admin/?section=trust',true,303);exit;
        }catch(InvalidArgumentException $e){$error=$e->getMessage();}
    }
    $g=rt_graph($db);
    page_top('Начальное ядро доверия');
    echo '<p>Добавляйте только людей, которых знаете лично. Это исходные точки графа верификации, а не административные права.</p><p>В ядре: '.count($g['roots']).'. Верифицировано: '.count($g['verified']).'.</p>';
    if($error!=='')echo '<p class="error">'.h($error).'</p>';
    $rows=$db->query("SELECT n.public_id,COALESCE(p.display_name,r.display_name) AS name,root.created_at FROM portal_reader_network n JOIN portal_readers r ON r.telegram_user_id=n.telegram_user_id LEFT JOIN portal_reader_profiles p ON p.telegram_user_id=r.telegram_user_id LEFT JOIN portal_trust_roots root ON root.telegram_user_id=n.telegram_user_id WHERE n.listed=1 ORDER BY name,n.public_id")->fetchAll();
    $hidden=count($g['roots'])-count(array_filter($rows,static fn($r)=>$r['created_at']!==null));
    if($hidden>0)echo '<p>Скрытых профилей в ядре: '.h($hidden).'.</p>';
    echo '<h2>Начальное ядро</h2><ul>';
    foreach($rows as $r)if($r['created_at']!==null)echo '<li>'.h($r['name']).' · '.h(substr($r['created_at'],0,10)).'</li>';
    echo '</ul><h2>Добавить в начальное ядро</h2><p>Доступны только зарегистрированные пользователи, открывшие свой профиль в сети. Профили не открываются автоматически.</p><form method="post" class="panel"><input type="hidden" name="csrf" value="'.h(csrf()).'"><input type="hidden" name="action" value="trust-add-root"><label>Человек<select name="person" required><option value="">Выберите</option>';
    foreach($rows as $r)if($r['created_at']===null)echo '<option value="'.h($r['public_id']).'">'.h($r['name']).' · '.h(substr($r['public_id'],0,8)).'</option>';
    echo '</select></label><label><input type="checkbox" name="confirm" value="1" required> Я лично знаю этого человека и подтверждаю его личность.</label><button type="submit">Добавить в начальное ядро</button></form>';
    bottom();exit;
}
