<?php
declare(strict_types=1);
require __DIR__.'/../admin/lib.php';
require __DIR__.'/../admin/reader-auth.php';
ini_set('display_errors','0');
reader_headers();
if(!reader_canonical())reader_redirect('/auth/profile.php');
try {
    $a=reader_current();
    if(!$a)reader_redirect('/auth/start.php');
    $csrf=$_SESSION['csrf'];session_write_close();
    $roster=reader_roster($a['id']);
    $photo='';
    try{if(reader_avatar_exists(db(),$a['id']))$photo='<img class="reader-profile-avatar" src="/auth/avatar.php" width="96" height="96" alt="Аватар Telegram">';}catch(Throwable $e){error_log('Reader avatar status unavailable: '.get_class($e));}
    $html=$photo.'<p><strong>'.h($a['name']).'</strong>'.($a['username']?' · @'.h($a['username']):'').'</p><p>Вы вошли через Telegram.</p>';
    $html.='<p><a href="/auth/start.php?next=%2Fauth%2Fprofile.php">Обновить аватар из Telegram</a></p><h2>Членство в группах</h2>';
    foreach(['dao'=>'ДАО Русь','hub'=>'Тени Руси'] as $k=>$label){
        $status=$roster[$k]??null;
        $html.='<p>'.h($label).': '.($status===true?'Участник':($status===false?'Не участник':'Нет данных')).'</p>';
    }
    $html.='<p>Вход на портал не означает вступления в ДАО, принятия Кодекса или получения права голоса.</p><form method="post" action="/auth/logout.php"><input type="hidden" name="csrf" value="'.h($csrf).'"><button type="submit">Выйти</button></form>';
    reader_page('Личный кабинет',$html);
}catch(Throwable $e){error_log('Reader profile: '.get_class($e));reader_page('Личный кабинет недоступен','<p>Попробуйте позже.</p>',503);}
