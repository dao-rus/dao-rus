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
function rp_items(array $p,bool $interest,array $draft=[]): string {
    $group=$interest?'interests':'resources';$field=$interest?'label':'url';
    $label=$interest?'Интерес':'Ссылка на ресурс';
    $max=$interest?80:2048;$inputType=$interest?'text':'url';
    $out='<section class="rp-section"><h2>'.($interest?'Мои интересы':'Мои ресурсы в сети').'</h2>';
    $items=$p[$group];
    $items[]=['id'=>'new',$field=>'','visibility'=>'private'];
    foreach($items as $item){
        $id=(string)$item['id'];$row=is_array($draft[$group][$id]??null)?$draft[$group][$id]:[];
        $v=is_string($row[$field]??null)?$row[$field]:$item[$field];
        $vis=is_string($row['visibility']??null)?$row['visibility']:$item['visibility'];
        $prefix=$group.'['.$id.']';
        $out.='<div class="rp-item">';
        if($interest&&$id!=='new'&&function_exists('rn_link'))$out.='<p class="rn-own-interest"><a href="'.h(rn_link(['interest'=>$item['label']])).'">'.h($item['label']).'</a></p>';
        $out.=rp_input($prefix.'['.$field.']',$id==='new'?'Добавить: '.$label:$label,$v,$max,$inputType);
        if(!$interest)$out.=rp_vis_select($prefix.'[visibility]',$vis);
        if($id!=='new')$out.='<label class="rn-check"><input type="checkbox" name="'.h($prefix.'[delete]').'" value="1"'.(($row['delete']??null)==='1'?' checked':'').'> Удалить при сохранении</label>';
        $out.='</div>';
    }
    return $out.'</section>';
}
function rp_form(array $p,string $csrf,array $draft=[],array $network=[]): string {
    if(in_array($draft['action']??null,['save_profile','save_all'],true)){
        foreach(array_keys(rp_defaults()) as $k)if(is_string($draft[$k]??null))$p[$k]=$draft[$k];
    }
    $out='<form method="post" action="/auth/profile.php" id="rp-profile-form">'.rp_hidden($csrf,'save_all').'<section class="rp-section"><h2>Мой профиль</h2>'
        .rp_input('display_name','Отображаемое имя (пусто — имя Telegram)',$p['display_name'],255)
        .'<label class="rp-field"><span>О себе</span><textarea name="bio" maxlength="2000" rows="5">'.h($p['bio']).'</textarea></label><label class="rp-field"><span>Кому видна биография</span>'.rp_vis_select('bio_visibility',$p['bio_visibility']).'</label>'
        .rp_input('residence_name','Место жительства (сота)',$p['residence_name'],200)
        .rp_input('occupation','Род занятий',$p['occupation'],255)
        .rp_input('education','Образование',$p['education'],255)
        .rp_input('family_status','Семейное положение',$p['family_status'],100)
        .(empty($p['birth_date'])&&!empty($p['age'])?'<p class="rp-muted">Возраст из анкеты: '.h($p['age']).' (на момент заполнения)</p>':'')
        .'<label class="rp-field"><span>Дата рождения</span><input type="date" name="birth_date" min="1000-01-01" max="'.h(gmdate('Y-m-d')).'" value="'.h($p['birth_date']??'').'"></label>'
        .'<label class="rp-field"><span>Кому виден род занятий</span>'.rp_vis_select('facts_visibility',$p['facts_visibility']).'</label><p class="rp-muted">Указанные город и интересы видны вошедшим на портал и определяют ваши сообщества. Биография, род занятий и ресурсы отображаются по вашим настройкам.</p></section>';
    if(($draft['action']??null)==='save_all')foreach(['show_avatar','show_contact'] as $k)$network[$k]=($draft[$k]??'0')==='1';
    if(function_exists('rn_settings_form'))$out.=rn_settings_form($network,$csrf);
    return $out.rp_items($p,true,$draft).rp_items($p,false,$draft).'<input type="hidden" name="complete" value="1"><div class="rp-section"><button type="submit">Сохранить</button></div></form>';
}
