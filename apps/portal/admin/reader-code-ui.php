<?php
declare(strict_types=1);
function cd_url(string $section,string $sort='latest',int $page=1): string {
    return '/auth/code.php?'.http_build_query(['section'=>$section,'sort'=>$sort,'page'=>$page],'','&',PHP_QUERY_RFC3986).'#'.$section;
}
function cd_form(string $csrf,string $section,int $version,string $action,string $label,?array $comment=null,?string $parent=null): string {
    $out='<form method="post" action="/auth/code.php" class="cd-form"><input type="hidden" name="csrf" value="'.h($csrf).'"><input type="hidden" name="section" value="'.h($section).'"><input type="hidden" name="section_version" value="'.$version.'"><input type="hidden" name="action" value="'.h($action).'">';
    if($comment)$out.='<input type="hidden" name="comment_id" value="'.h($comment['id']).'">';
    if($parent!==null)$out.='<input type="hidden" name="parent_id" value="'.h($parent).'">';
    if(in_array($action,['create','edit'],true))$out.='<label class="rp-field"><span>Текст (до 2000 знаков)</span><textarea name="body" rows="3" maxlength="2000" required>'.h($comment['body']??'').'</textarea></label>';
    return $out.'<button type="submit" class="rp-secondary">'.h($label).'</button></form>';
}
function cd_comment_ui(array $c,string $viewer,string $csrf,string $section,int $version,bool $root): string {
    $out='<article class="cd-comment'.($root?'':' cd-reply').'" id="comment-'.h($c['id']).'">';
    if($c['body']===null){
        return $out.'<p class="rp-muted">'.($c['deleted_at']!==null?'Комментарий удалён автором.':'Комментарий скрыт модератором. '.h($c['hidden_reason']??'')).'</p></article>';
    }
    $name=h($c['name']);
    if($c['public_id']!==null)$name='<a href="/auth/network.php?person='.h($c['public_id']).'">'.$name.'</a>';
    $out.='<p class="cd-meta"><strong>'.$name.'</strong> · '.h($c['created_at']).' UTC'.($c['pinned_at']!==null?' · Закреплён':'').($c['updated_at']!==$c['created_at']?' · Изменён':'');
    if(str_starts_with($section,'rec-'))$out.=' · Редакция '.h($c['section_version']);
    $out.='</p><p class="cd-text">'.h($c['body']).'</p><div class="rs-actions">';
    if($viewer!==$c['author_id'])$out.=cd_form($csrf,$section,$version,'helpful',(!empty($c['helped'])?'Отменить «Полезно»':'Полезно').' · '.$c['helpful'],$c);
    else $out.='<span class="rp-muted">Полезно: '.h($c['helpful']).'</span>'.cd_form($csrf,$section,$version,'delete','Удалить',$c);
    $out.='</div>';
    if($viewer===$c['author_id'])$out.='<details><summary>Изменить комментарий</summary>'.cd_form($csrf,$section,$version,'edit','Сохранить',$c).'</details>';
    if($root)$out.='<details><summary>Ответить</summary>'.cd_form($csrf,$section,$version,'create','Отправить ответ',null,$c['id']).'</details>';
    return $out.'</article>';
}
function cd_discussion(PDO $db,?array $viewer,string $csrf,string $section,int $version,?string $open,string $sort,int $page,array $unread): string {
    if(!$viewer)return '<p class="rp-muted"><a href="/auth/start.php?next=%2Fauth%2Fcode.php">Войти</a>, чтобы читать и обсуждать комментарии.</p>';
    $count=cd_count($db,$section);$new=(int)($unread[$section]??0);
    $out='<div class="cd-discussion">';
    if($open!==$section)return $out.'<a class="cd-discussion-link" href="'.h(cd_url($section)).'">Комментарии ('.$count.')'.($new?' · Новых: '.$new:'').' →</a></div>';
    $out.='<p><a href="/auth/code.php#'.h($section).'">Свернуть комментарии</a> · '.$count.'</p><p><a href="'.h(cd_url($section,'latest')).'">Сначала новые</a> · <a href="'.h(cd_url($section,'top')).'">Самые полезные</a></p>';
    [$roots,$replies,$more]=cd_comments($db,$viewer['id'],$section,$sort,$page);
    cd_mark_read($db,$viewer['id'],$roots,$replies);
    if(!$roots)$out.='<p class="rp-muted">Комментариев пока нет.</p>';
    foreach($roots as $c){
        $out.=cd_comment_ui($c,$viewer['id'],$csrf,$section,$version,true);
        foreach($replies[$c['id']]??[] as $r)$out.=cd_comment_ui($r,$viewer['id'],$csrf,$section,$version,false);
    }
    if($page>1)$out.='<a href="'.h(cd_url($section,$sort,$page-1)).'">← Назад</a> ';
    if($more)$out.='<a href="'.h(cd_url($section,$sort,$page+1)).'">Далее →</a>';
    $out.='<h3>Добавить комментарий</h3><p class="rp-muted">Текст и ваше отображаемое имя будут видны вошедшим участникам портала. Комментарии не меняют Кодекс.</p>'.cd_form($csrf,$section,$version,'create','Опубликовать');
    return $out.'</div>';
}
