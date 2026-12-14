<?php
declare(strict_types=1);
function rp_vis_select(string $name,string $v): string {
    $out='<select name="'.h($name).'" aria-label="Видимость">';
    foreach(['private'=>'Только мне','members'=>'Вошедшим на портал'] as $k=>$label)$out.='<option value="'.$k.'"'.($k===$v?' selected':'').'>'.$label.'</option>';
    return $out.'</select>';
}
function rp_hidden(string $csrf,string $action,?string $id=null): string {
    return '<input type="hidden" name="csrf" value="'.h($csrf).'"><input type="hidden" name="action" value="'.h($action).'">'.($id!==null?'<input type="hidden" name="item_id" value="'.h($id).'">':'');
}
function rp_input(string $name,string $label,mixed $value,int $max,string $type='text'): string {
    return '<label class="rp-field"><span>'.h($label).'</span><input type="'.$type.'" name="'.h($name).'" maxlength="'.$max.'" value="'.h($value??'').'"></label>';
}
function rp_items(array $p,string $csrf,bool $interest,array $draft=[]): string {
    $type=$interest?'interest':'resource';$field=$interest?'label':'url';$items=$p[$interest?'interests':'resources'];$label=$interest?'Интерес':'Ссылка на ресурс';
    $max=$interest?80:2048;$inputType=$interest?'text':'url';
    $out='<section class="rp-section"><h2>'.($interest?'Мои интересы':'Мои ресурсы в сети').'</h2>';
    if(!$items)$out.='<p class="rp-muted">Пока не добавлены.</p>';
    foreach($items as $item){
        $id=(string)$item['id'];$v=$item[$field];$vis=$item['visibility'];
        if(($draft['action']??null)==='edit_'.$type&&($draft['item_id']??null)===$id){$v=is_string($draft[$field]??null)?$draft[$field]:$v;$vis=is_string($draft['visibility']??null)?$draft['visibility']:$vis;}
        $out.='<div class="rp-item">'.($interest?'<p class="rn-own-interest"><a href="'.h(rn_link(['interest'=>$item['label']])).'">'.h($item['label']).'</a></p>':'').'<form method="post" action="/auth/profile.php">'.rp_hidden($csrf,'edit_'.$type,$id).rp_input($field,$label,$v,$max,$inputType).($interest?'<input type="hidden" name="visibility" value="members">':rp_vis_select('visibility',$vis)).'<button type="submit">Сохранить</button></form><form method="post" action="/auth/profile.php">'.rp_hidden($csrf,'delete_'.$type,$id).'<button type="submit" class="rp-secondary">Удалить</button></form></div>';
    }
    $adding=($draft['action']??null)==='add_'.$type;
    return $out.'<form class="rp-add" method="post" action="/auth/profile.php">'.rp_hidden($csrf,'add_'.$type).rp_input($field,$label,$adding&&is_string($draft[$field]??null)?$draft[$field]:'',$max,$inputType).($interest?'<input type="hidden" name="visibility" value="members">':rp_vis_select('visibility',$adding&&is_string($draft['visibility']??null)?$draft['visibility']:'private')).'<button type="submit">Добавить</button></form></section>';
}
function rp_form(array $p,string $csrf,array $draft=[]): string {
    if(($draft['action']??null)==='save_profile'){
        foreach(array_keys(rp_defaults()) as $k)if(is_string($draft[$k]??null))$p[$k]=$draft[$k];
    }
    $out='<section class="rp-section"><h2>Мой профиль</h2><form method="post" action="/auth/profile.php">'.rp_hidden($csrf,'save_profile')
        .rp_input('display_name','Отображаемое имя (пусто — имя Telegram)',$p['display_name'],255)
        .'<label class="rp-field"><span>О себе</span><textarea name="bio" maxlength="2000" rows="5">'.h($p['bio']).'</textarea></label><label class="rp-field"><span>Кому видна биография</span>'.rp_vis_select('bio_visibility',$p['bio_visibility']).'</label>'
        .rp_input('residence_name','Место жительства (сота)',$p['residence_name'],200)
        .rp_input('occupation','Род занятий',$p['occupation'],255)
        .rp_input('education','Образование',$p['education'],255)
        .rp_input('family_status','Семейное положение',$p['family_status'],100)
        .rp_input('age','Возраст',$p['age'],3)
        .'<label class="rp-field"><span>Кому виден род занятий</span>'.rp_vis_select('facts_visibility',$p['facts_visibility']).'</label><p class="rp-muted">Указанные город и интересы видны вошедшим на портал и определяют ваши сообщества. Биография, род занятий и ресурсы отображаются по вашим настройкам.</p><button type="submit">Сохранить профиль</button></form></section>';
    return $out.rp_items($p,$csrf,true,$draft).rp_items($p,$csrf,false,$draft);
}
