<?php
declare(strict_types=1);
require __DIR__.'/../admin/lib.php';
require __DIR__.'/../admin/reader-profile.php';
require __DIR__.'/../admin/reader-profile-ui.php';
function rp_check(bool $v):void{if(!$v)throw new RuntimeException('Profile test failed');}
function rp_reject(callable $f):void{try{$f();}catch(InvalidArgumentException){return;}throw new RuntimeException('Expected validation failure');}
rp_check(rp_key(rp_text('  Нижний   Новгород ',200))==='нижний новгород');
rp_check(rp_url('HTTPS://Example.org:443/a#x')==='https://example.org/a');
foreach(['javascript:alert(1)','https://user:pass@example.com/','https://evil.test\\@example.org/','https://example.org/a b','//example.org'] as $v)rp_reject(fn()=>rp_url($v));
rp_check(rp_csrf('abc','abc')&&!rp_csrf('abc','def')&&!rp_csrf([], 'abc'));
$draft=['action'=>'save_profile','display_name'=>'Тест','bio'=>'<script>test</script>','bio_visibility'=>'private','facts_visibility'=>'members','residence_name'=>' Москва ','occupation'=>'Столяр','education'=>'','family_status'=>'','age'=>'53'];
rp_check(rp_draft($draft)['residence_name']==='Москва');
rp_reject(fn()=>rp_draft(array_replace($draft,['age'=>'121'])));
rp_reject(fn()=>rp_draft(array_replace($draft,['bio_visibility'=>'public'])));
$p=rp_draft($draft)+['interests'=>[],'resources'=>[]];
$markup=rp_form($p,'test');
rp_check(str_contains($markup,'&lt;script&gt;test&lt;/script&gt;')&&!str_contains($markup,'<script>test</script>'));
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
    echo "READER_PROFILE_DB_TEST_OK\n";
}
echo "READER_PROFILE_TEST_OK\n";
