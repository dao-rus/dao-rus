<?php
declare(strict_types=1);
require_once __DIR__.'/reader-economy.php';
// Self-authored profile. Never updates administrative roster or membership.
function rp_text(mixed $v,int $max,bool $multi=false): string {
    if(!is_string($v)||!mb_check_encoding($v,'UTF-8'))throw new InvalidArgumentException('Некорректный текст.');
    $v=trim($v);
    if(!$multi)$v=preg_replace('/\s+/u',' ',$v)??'';
    $check=$multi?str_replace(["\r","\n","\t"],'',$v):$v;
    if(preg_match('/[\p{Cc}]/u',$check)||mb_strlen($v)>$max)throw new InvalidArgumentException('Некорректный текст или превышена допустимая длина.');
    return $v;
}
function rp_visibility(mixed $v): string {
    if(!is_string($v)||!in_array($v,['private','members'],true))throw new InvalidArgumentException('Укажите видимость.');
    return $v;
}
function rp_key(string $v): string {return mb_strtolower($v,'UTF-8');}
function rp_url(mixed $v): string {
    $s=rp_text($v,2048);
    if(preg_match('/[\x00-\x20\x7f\\\\]/',$s))throw new InvalidArgumentException('Введите ссылку HTTP или HTTPS.');
    $p=parse_url($s);
    if(!$p||!in_array(strtolower($p['scheme']??''),['http','https'],true)||empty($p['host'])||isset($p['user'])||isset($p['pass']))throw new InvalidArgumentException('Введите ссылку HTTP или HTTPS.');
    $host=strtolower($p['host']);
    if(!filter_var($host,FILTER_VALIDATE_IP)&&!filter_var($host,FILTER_VALIDATE_DOMAIN,FILTER_FLAG_HOSTNAME))throw new InvalidArgumentException('Некорректный адрес сайта.');
    $scheme=strtolower($p['scheme']);$port=$p['port']??null;
    $s=$scheme.'://'.$host.(($port!==null&&!(($scheme==='https'&&$port===443)||($scheme==='http'&&$port===80)))?':'.$port:'').($p['path']??'/').(isset($p['query'])?'?'.$p['query']:'');
    if(mb_strlen($s)>2048)throw new InvalidArgumentException('Слишком длинная ссылка.');
    return $s;
}
function rp_defaults(): array {
    return ['display_name'=>null,'bio'=>'','bio_visibility'=>'private','residence_name'=>null,'occupation'=>null,'education'=>null,'family_status'=>null,'age'=>null,'birth_date'=>null,'facts_visibility'=>'private'];
}
function rp_load(PDO $db,string $id): array {
    $q=$db->prepare('SELECT display_name,bio,bio_visibility,residence_name,occupation,education,family_status,age,birth_date,facts_visibility FROM portal_reader_profiles WHERE telegram_user_id=?');
    $q->execute([$id]);$p=$q->fetch()?:rp_defaults();
    $q=$db->prepare('SELECT id,label,visibility FROM portal_reader_interests WHERE telegram_user_id=? ORDER BY id');$q->execute([$id]);$p['interests']=$q->fetchAll();
    $q=$db->prepare('SELECT id,url,visibility FROM portal_reader_resources WHERE telegram_user_id=? ORDER BY id');$q->execute([$id]);$p['resources']=$q->fetchAll();
    return $p;
}
function rp_name(PDO $db,string $id,?string $fallback=null): string {
    $q=$db->prepare('SELECT COALESCE(p.display_name,r.display_name) FROM portal_readers r LEFT JOIN portal_reader_profiles p ON p.telegram_user_id=r.telegram_user_id WHERE r.telegram_user_id=?');
    $q->execute([$id]);$v=$q->fetchColumn();
    return is_string($v)&&$v!==''?$v:($fallback??'Telegram');
}
function rp_draft(array $post): array {
    $d=rp_defaults();
    foreach(['display_name'=>255,'residence_name'=>200,'occupation'=>255,'education'=>255,'family_status'=>100] as $k=>$max){
        $v=rp_text($post[$k]??'',$max);$d[$k]=$v!==''?$v:null;
    }
    $d['bio']=rp_text($post['bio']??'',2000,true);
    $d['bio_visibility']=rp_visibility($post['bio_visibility']??null);
    $d['facts_visibility']=rp_visibility($post['facts_visibility']??null);
    $age=$post['age']??'';
    if($age!==''){
        if(!is_string($age)||!preg_match('/^[0-9]{1,3}$/D',$age)||(int)$age<1||(int)$age>120)throw new InvalidArgumentException('Укажите возраст от 1 до 120 или оставьте поле пустым.');
        $d['age']=(int)$age;
    }
    $birth=$post['birth_date']??'';
    if($birth!==''){
        if(!is_string($birth)||!preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/D',$birth,$m)
            ||(int)$m[1]<1000||!checkdate((int)$m[2],(int)$m[3],(int)$m[1])||$birth>gmdate('Y-m-d'))
            throw new InvalidArgumentException('Укажите действительную дату рождения, не позднее сегодняшнего дня.');
        $d['birth_date']=$birth;
    }
    return $d;
}
function rp_csrf(mixed $given,mixed $expected): bool {
    return is_string($given)&&is_string($expected)&&$expected!==''&&hash_equals($expected,$given);
}
function rp_change(PDO $db,string $owner,array $post): void {
    $action=$post['action']??null;
    if(!is_string($action))throw new InvalidArgumentException('Неизвестное действие.');
    $db->beginTransaction();
    try{
        $q=$db->prepare('SELECT telegram_user_id FROM portal_readers WHERE telegram_user_id=? FOR UPDATE');$q->execute([$owner]);
        if(!$q->fetchColumn())throw new InvalidArgumentException('Учётная запись не найдена.');
        if($action==='save_all'){
            rp_save_all($db,$owner,$post);
        }else rp_apply($db,$owner,$action,$post);
        ra_event($db,$owner,$action==='save_all'?'save_profile':$action);
        $db->commit();
    }catch(Throwable $e){
        if($db->inTransaction())$db->rollBack();
        if($e instanceof PDOException&&(int)($e->errorInfo[1]??0)===1062)throw new InvalidArgumentException('Такая запись уже существует.');
        throw $e;
    }
}

// Called only inside the account's existing locked transaction.
function rp_apply(PDO $db,string $owner,string $action,array $post): void {
    if($action==='save_profile'){
        $d=rp_draft($post);$key=$d['residence_name']===null?null:rp_key($d['residence_name']);
        $q=$db->prepare('INSERT INTO portal_reader_profiles(telegram_user_id,display_name,bio,bio_visibility,residence_name,residence_key,occupation,education,family_status,age,birth_date,facts_visibility,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE display_name=VALUES(display_name),bio=VALUES(bio),bio_visibility=VALUES(bio_visibility),residence_name=VALUES(residence_name),residence_key=VALUES(residence_key),occupation=VALUES(occupation),education=VALUES(education),family_status=VALUES(family_status),age=IF(?,VALUES(age),age),birth_date=IF(?,VALUES(birth_date),birth_date),facts_visibility=VALUES(facts_visibility),updated_at=UTC_TIMESTAMP()');
        $q->execute([$owner,$d['display_name'],$d['bio'],$d['bio_visibility'],$d['residence_name'],$key,$d['occupation'],$d['education'],$d['family_status'],$d['age'],$d['birth_date'],$d['facts_visibility'],(int)array_key_exists('age',$post),(int)array_key_exists('birth_date',$post)]);
        if($d['residence_name']!==null)rd_credit($db,$owner,'residence_first_filled');
    }elseif(in_array($action,['add_interest','edit_interest','delete_interest','add_resource','edit_resource','delete_resource'],true)){
        $interest=str_ends_with($action,'_interest');$table=$interest?'portal_reader_interests':'portal_reader_resources';
        $editing=str_starts_with($action,'edit_');$deleting=str_starts_with($action,'delete_');
        if($editing||$deleting){
            $item=$post['item_id']??null;
            if(!is_string($item)||!preg_match('/^[1-9][0-9]{0,18}$/D',$item))throw new InvalidArgumentException('Запись не найдена.');
            $q=$db->prepare("SELECT id FROM $table WHERE id=? AND telegram_user_id=?");$q->execute([$item,$owner]);
            if(!$q->fetchColumn())throw new InvalidArgumentException('Запись не найдена.');
        }
        if($deleting){
            $q=$db->prepare("DELETE FROM $table WHERE id=? AND telegram_user_id=?");$q->execute([$item,$owner]);
        }else{
            $value=$interest?rp_text($post['label']??null,80):rp_url($post['url']??null);
            if($value==='')throw new InvalidArgumentException('Заполните поле.');
            $key=$interest?rp_key($value):hash('sha256',$value);$vis=$interest?'members':rp_visibility($post['visibility']??null);
            $field=$interest?'label':'url';$keyField=$interest?'normalized_label':'url_hash';
            if($editing){
                $q=$db->prepare("UPDATE $table SET $field=?,$keyField=?,visibility=? WHERE id=? AND telegram_user_id=?");$q->execute([$value,$key,$vis,$item,$owner]);
            }else{
                $q=$db->prepare("SELECT COUNT(*) FROM $table WHERE telegram_user_id=?");$q->execute([$owner]);
                if((int)$q->fetchColumn()>=100)throw new InvalidArgumentException('Достигнут лимит в 100 записей.');
                $q=$db->prepare("INSERT INTO $table(telegram_user_id,$field,$keyField,visibility,created_at) VALUES (?,?,?,?,UTC_TIMESTAMP())");$q->execute([$owner,$value,$key,$vis]);
                if($interest)rd_credit($db,$owner,'interest_first_added');
            }
        }
    }else throw new InvalidArgumentException('Неизвестное действие.');
}

// Validate the complete submitted form and reconcile only the owner's records.
// Any failure (including a duplicate or invalid link) rolls back every section.
function rp_save_all(PDO $db,string $owner,array $post): void {
    if(($post['complete']??null)!=='1')throw new InvalidArgumentException('Форма передана не полностью. Повторите сохранение.');
    foreach(array_keys(rp_defaults()) as $key)if($key!=='age'&&!is_string($post[$key]??null))throw new InvalidArgumentException('Форма передана не полностью.');
    require_once __DIR__.'/reader-network.php';
    $current=rp_load($db,$owner);
    $plans=[];
    foreach(['interest'=>'interests','resource'=>'resources'] as $type=>$group){
        $rows=$post[$group]??null;
        if(!is_array($rows)||!isset($rows['new'])||count($rows)>101)throw new InvalidArgumentException('Некорректный список записей.');
        $old=[];
        foreach($current[$group] as $item)$old[(string)$item['id']]=$item;
        $submitted=$rows;unset($submitted['new']);
        if(array_diff_key($old,$submitted)||array_diff_key($submitted,$old))throw new InvalidArgumentException('Список изменился. Проверьте записи и сохраните снова.');
        $field=$type==='interest'?'label':'url';
        $seen=[];$remove=[];$change=[];$add=[];
        foreach($rows as $id=>$row){
            if(!is_array($row)||!is_string($row[$field]??null))throw new InvalidArgumentException('Некорректная запись.');
            $id=(string)$id;
            $delete=$row['delete']??'0';
            if(!is_string($delete)||!in_array($delete,['0','1'],true))throw new InvalidArgumentException('Некорректная запись.');
            if($id!=='new'&&$delete==='1'){$remove[]=['item_id'=>$id];continue;}
            if($id==='new'&&trim($row[$field])==='')continue;
            $value=$type==='interest'?rp_text($row[$field],80):rp_url($row[$field]);
            if($value==='')throw new InvalidArgumentException('Заполните запись или отметьте её для удаления.');
            $vis=$type==='interest'?'members':rp_visibility($row['visibility']??null);
            $key=$type==='interest'?rp_key($value):hash('sha256',$value);
            if(isset($seen[$key]))throw new InvalidArgumentException('Такая запись уже существует.');
            $seen[$key]=true;
            $entry=[$field=>$value,'visibility'=>$vis,'item_id'=>$id];
            if($id==='new')$add[]=$entry;
            elseif($old[$id][$field]!==$value||$old[$id]['visibility']!==$vis)$change[]=$entry;
        }
        if(count($seen)>100)throw new InvalidArgumentException('Достигнут лимит в 100 записей.');
        $plans[$type]=[$remove,$change,$add];
    }
    rp_apply($db,$owner,'save_profile',$post);
    rn_save($db,$owner,$post);
    foreach($plans as $type=>[$remove,$change,$add]){
        foreach($remove as $row)rp_apply($db,$owner,'delete_'.$type,$row);
        foreach($change as $row)rp_apply($db,$owner,'edit_'.$type,$row);
        foreach($add as $row)rp_apply($db,$owner,'add_'.$type,$row);
    }
}
