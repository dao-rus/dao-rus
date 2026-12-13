<?php
declare(strict_types=1);
require __DIR__.'/../admin/lib.php';
require __DIR__.'/../admin/reader-auth.php';
require __DIR__.'/../admin/reader-economy.php';
ini_set('display_errors','0');reader_headers();
if(!reader_canonical()){reader_redirect('/auth/tokens.php');}
if(($_SERVER['REQUEST_METHOD']??'GET')!=='GET'){header('Allow: GET');http_response_code(405);exit;}
try{
    $a=reader_current();if(!$a)reader_redirect('/auth/start.php?next=%2Fauth%2Ftokens.php');
    session_write_close();$db=db();
    $page=filter_var($_GET['page']??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>1000]])?:1;
    $html='<p><a href="/auth/profile.php">← Личный кабинет</a></p><p>Внутренняя единица учёта ДАО. Баланс: <strong>'.h(rd_format(rd_balance($db,$a['id']))).' DARUS</strong></p><section class="rp-section"><h2>История начислений</h2>';
    $rows=rd_history($db,$a['id'],$page);$more=count($rows)>50;$rows=array_slice($rows,0,50);
    if(!$rows)$html.='<p>Начислений пока нет.</p>';
    foreach($rows as $r)$html.='<article class="rs-card"><h3>+'.h(rd_format($r['amount'])).' DARUS · '.h(rd_kinds()[$r['kind']]).'</h3><p class="rp-muted">'.h($r['created_at']).' UTC · тариф '.h(rd_format($r['tariff'])).' · версия '.h($r['rule_version']).($r['origin']==='recovered'?' · учтено при восстановлении Ядра':'').'</p></article>';
    if($page>1)$html.='<a href="/auth/tokens.php?page='.($page-1).'">← Назад</a> ';
    if($more&&$page<1000)$html.='<a href="/auth/tokens.php?page='.($page+1).'">Далее →</a>';
    $html.='</section><p class="rp-muted">Восстановлены начисления и история. Списания и резервирование для Вече пока не подключены.</p>';
    reader_page('DARUS',$html,200,'profile');
}catch(Throwable $e){error_log('Reader DARUS: '.get_class($e));reader_page('DARUS недоступен','<p>Попробуйте позже.</p>',503);}
