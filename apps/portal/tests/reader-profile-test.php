<?php
declare(strict_types=1);
require __DIR__.'/../admin/lib.php';
require __DIR__.'/../admin/reader-profile.php';
require __DIR__.'/../admin/reader-profile-ui.php';
require_once __DIR__.'/../admin/reader-network.php';
function rp_check(bool $v):void{if(!$v)throw new RuntimeException('Profile test failed');}
function rp_reject(callable $f):void{try{$f();}catch(InvalidArgumentException){return;}throw new RuntimeException('Expected validation failure');}
rp_check(rp_key(rp_text('  Нижний   Новгород ',200))==='нижний новгород');
rp_check(rp_url('HTTPS://Example.org:443/a#x')==='https://example.org/a');
foreach(['javascript:alert(1)','https://user:pass@example.com/','https://evil.test\\@example.org/','https://example.org/a b','//example.org'] as $v)rp_reject(fn()=>rp_url($v));
rp_check(rp_csrf('abc','abc')&&!rp_csrf('abc','def')&&!rp_csrf([], 'abc'));
$draft=['action'=>'save_profile','display_name'=>'Тест','bio'=>'<script>test</script>','bio_visibility'=>'private','facts_visibility'=>'members','residence_name'=>' Москва ','occupation'=>'Столяр','education'=>'','family_status'=>'','age'=>'53'];
rp_check(rp_draft($draft)['residence_name']==='Москва');
rp_reject(fn()=>rp_draft(array_replace($draft,['age'=>'121'])));
rp_check(rp_draft(array_replace($draft,['birth_date'=>'2000-02-29']))['birth_date']==='2000-02-29');
foreach(['2001-02-29','2020-13-01','2999-01-01','01.01.2000',[]] as $birth)rp_reject(fn()=>rp_draft(array_replace($draft,['birth_date'=>$birth])));
rp_reject(fn()=>rp_draft(array_replace($draft,['bio_visibility'=>'public'])));
$p=rp_draft($draft)+['interests'=>[],'resources'=>[]];
$markup=rp_form($p,'test');
rp_check(str_contains($markup,'&lt;script&gt;test&lt;/script&gt;')&&!str_contains($markup,'<script>test</script>'));
rp_check(str_contains($markup,'type="date" name="birth_date"')&&!str_contains($markup,'name="age"'));
rp_check(substr_count($markup,'<form ')===1&&substr_count($markup,'type="submit"')===1&&str_contains($markup,'name="show_avatar"')&&str_contains($markup,'name="interests[new][label]"'));
if(in_array('--db-temp',$argv??[],true)){
    $db=db();
    require __DIR__.'/reader-economy-fixture.php';economy_temp_fixture($db);
    $db->exec('CREATE TEMPORARY TABLE portal_readers (telegram_user_id VARCHAR(20) PRIMARY KEY,display_name VARCHAR(255)) ENGINE=InnoDB');
    $schema=file_get_contents(__DIR__.'/../reader-profile-schema.sql');
    foreach(explode(';',$schema) as $sql){
        $sql=trim($sql);if($sql==='')continue;
        $sql=str_replace('CREATE TABLE IF NOT EXISTS','CREATE TEMPORARY TABLE',$sql);
        $sql=preg_replace('/,\s*FOREIGN KEY \(telegram_user_id\) REFERENCES portal_readers\(telegram_user_id\) ON DELETE CASCADE/','',$sql);
        $db->exec($sql);
    }
    $db->exec("INSERT INTO portal_readers VALUES ('101','Telegram A'),('102','Telegram B')");
    rp_change($db,'101',$draft);
    rp_check(rp_name($db,'101')==='Тест'&&rp_name($db,'102')==='Telegram B');
    rp_check(rp_load($db,'101')['residence_name']==='Москва'&&rp_load($db,'102')['residence_name']===null);
    rp_change($db,'101',['action'=>'add_interest','label'=>'История','visibility'=>'members']);
    rp_reject(fn()=>rp_change($db,'101',['action'=>'add_interest','label'=>'история','visibility'=>'private']));
    $id=(string)rp_load($db,'101')['interests'][0]['id'];
    rp_reject(fn()=>rp_change($db,'102',['action'=>'delete_interest','item_id'=>$id]));
    rp_change($db,'101',['action'=>'edit_interest','item_id'=>$id,'label'=>'Археология','visibility'=>'private']);
    rp_check(rp_load($db,'101')['interests'][0]['label']==='Археология');
    rp_change($db,'101',['action'=>'delete_interest','item_id'=>$id]);rp_check(!rp_load($db,'101')['interests']);
    rp_change($db,'101',['action'=>'add_resource','url'=>'https://example.org/#x','visibility'=>'private']);
    rp_reject(fn()=>rp_change($db,'101',['action'=>'add_resource','url'=>'https://example.org/','visibility'=>'members']));
    $id=(string)rp_load($db,'101')['resources'][0]['id'];
    rp_reject(fn()=>rp_change($db,'102',['action'=>'edit_resource','item_id'=>$id,'url'=>'https://example.net','visibility'=>'members']));
    rp_change($db,'101',['action'=>'delete_resource','item_id'=>$id]);rp_check(!rp_load($db,'101')['resources']);
    rp_change($db,'101',array_replace($draft,['display_name'=>'']));rp_check(rp_name($db,'101')==='Telegram A');
    rp_check(rd_balance($db,'101')==='0.200000');
    rp_change($db,'101',['action'=>'add_interest','label'=>'Новый интерес','visibility'=>'private']);
    rp_check(rd_balance($db,'101')==='0.200000');
    $db->exec("CREATE TEMPORARY TABLE portal_reader_network (telegram_user_id VARCHAR(20) PRIMARY KEY, public_id CHAR(32) NOT NULL UNIQUE,show_avatar TINYINT NOT NULL DEFAULT 0,show_contact TINYINT NOT NULL DEFAULT 0,updated_at DATETIME NOT NULL) ENGINE=InnoDB");
    $old=rp_load($db,'101');$iid=(string)$old['interests'][0]['id'];
    $all=array_replace($draft,['action'=>'save_all','birth_date'=>'1973-02-28','complete'=>'1','occupation'=>'Новая работа','show_avatar'=>'1','show_contact'=>'1',
        'interests'=>[$iid=>['label'=>'Обновлённый интерес'],'new'=>['label'=>'Ещё интерес']],
        'resources'=>['new'=>['url'=>'https://example.net','visibility'=>'members']]]);
    unset($all['age']);
    rp_change($db,'101',$all);
    $saved=rp_load($db,'101');
    rp_check($saved['occupation']==='Новая работа'&&count($saved['interests'])===2&&count($saved['resources'])===1&&(int)rn_settings($db,'101')['show_contact']===1);
    rp_check($saved['birth_date']==='1973-02-28'&&(int)$saved['age']===53);
    $rid=(string)$saved['resources'][0]['id'];$second=(string)$saved['interests'][1]['id'];
    $invalid=array_replace($all,['occupation'=>'Не сохранить','show_contact'=>'0','interests'=>[$iid=>['label'=>'Обновлённый интерес'],$second=>['label'=>'Ещё интерес','delete'=>'1'],'new'=>['label'=>'']],'resources'=>[$rid=>['url'=>'javascript:alert(1)','visibility'=>'members'],'new'=>['url'=>'','visibility'=>'private']]]);
    rp_reject(fn()=>rp_change($db,'101',$invalid));
    rp_check(rp_load($db,'101')===$saved&&(int)rn_settings($db,'101')['show_contact']===1);
    rp_reject(fn()=>rp_change($db,'102',$all));
    $invalid['resources'][$rid]['url']='https://example.net/';
    rp_change($db,'101',$invalid);
    rp_check(count(rp_load($db,'101')['interests'])===1&&(int)rn_settings($db,'101')['show_contact']===0);
    $invalid['birth_date']='';
    unset($invalid['interests'][$second]);
    rp_change($db,'101',$invalid);
    rp_check(rp_load($db,'101')['birth_date']===null&&(int)rp_load($db,'101')['age']===53);
    require_once __DIR__.'/../admin/reader-admission.php';
    $d=['id'=>str_repeat('a',32),'telegram_user_id'=>'102','state'=>'confirmed','data_json'=>json_encode(['display_name'=>'Иван','residence_name'=>'Тула','occupation'=>'Инженер','bio'=>'О себе','age'=>34])];
    rp_check(!reader_admission_import($db,'101',$d));
    rp_check(!reader_admission_import($db,'102',array_replace($d,['state'=>'pending'])));
    rp_check(reader_admission_import($db,'102',$d));
    $a=rp_load($db,'102');rp_check($a['display_name']==='Иван'&&$a['residence_name']==='Тула'&&$a['occupation']==='Инженер'&&$a['bio']==='О себе'&&(int)$a['age']===34);
    rp_check($a['bio_visibility']==='private'&&$a['facts_visibility']==='private'&&$a['birth_date']===null);
    rp_check(str_contains(rp_form($a,'test'),'Возраст из анкеты: 34'));
    rp_check(rd_balance($db,'102')==='0.100000');
    rp_change($db,'102',array_replace($draft,['display_name'=>'Новое имя','residence_name'=>'','occupation'=>'','bio'=>'','age'=>'','birth_date'=>'1990-01-01']));
    rp_check(reader_admission_import($db,'102',$d));
    $a=rp_load($db,'102');rp_check($a['display_name']==='Новое имя'&&$a['residence_name']===null&&$a['occupation']===null&&$a['bio']===''&&$a['age']===null);
    $d['id']=str_repeat('b',32);rp_check(reader_admission_import($db,'102',$d));
    $a=rp_load($db,'102');rp_check($a['display_name']==='Новое имя'&&$a['residence_name']==='Тула'&&$a['age']===null&&$a['birth_date']==='1990-01-01');
    rp_check(rd_balance($db,'102')==='0.100000');
    echo "READER_PROFILE_DB_TEST_OK\n";
}
echo "READER_PROFILE_TEST_OK\n";
