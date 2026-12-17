<?php
declare(strict_types=1);
require __DIR__.'/../admin/lib.php';
require __DIR__.'/../admin/reader-profile.php';
require __DIR__.'/../admin/reader-profile-ui.php';
require __DIR__.'/../admin/reader-network.php';
function rn_check(bool $v):void{if(!$v)throw new RuntimeException('Network test failed');}
rn_check(rn_initials('Иван Иванов')==='ИИ');
rn_check(str_contains(rn_photo('Иван Иванов'),'ИИ'));
rn_check(rn_public_id(str_repeat('a',32))&&!rn_public_id('123456'));
rn_check(rn_filters(['city'=>'  Нижний   Новгород '])===['city'=>'Нижний Новгород']);
if(in_array('--db-temp',$argv??[],true)){
    $db=db();
    require __DIR__.'/reader-economy-fixture.php';economy_temp_fixture($db);
    $db->exec('CREATE TEMPORARY TABLE portal_readers (telegram_user_id VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,display_name VARCHAR(255),username VARCHAR(64)) ENGINE=InnoDB');
    $db->exec('CREATE TEMPORARY TABLE portal_reader_avatars (telegram_user_id VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,avatar_webp MEDIUMBLOB) ENGINE=InnoDB');
    foreach(['reader-profile-schema.sql','reader-network-schema.sql','reader-dao-join-schema.sql'] as $schema){
        foreach(explode(';',file_get_contents(__DIR__.'/../'.$schema)) as $sql){
            $sql=trim($sql);if($sql==='')continue;
            $sql=str_replace('CREATE TABLE IF NOT EXISTS','CREATE TEMPORARY TABLE',$sql);
            $sql=preg_replace('/,\s*FOREIGN KEY \(telegram_user_id\) REFERENCES portal_readers\(telegram_user_id\) ON DELETE CASCADE/','',$sql);
            $db->exec($sql);
        }
    }
    $db->exec("INSERT INTO portal_readers VALUES ('101','A','test_a'),('102','B','secret_b'),('103','C','test_c')");
    foreach(['101','102','103'] as $id){
        rp_change($db,$id,['action'=>'save_profile','display_name'=>'','bio'=>'private bio','bio_visibility'=>'private','facts_visibility'=>$id==='101'?'members':'private','residence_name'=>'Москва','occupation'=>'Ремонт','education'=>'','family_status'=>'','age'=>'']);
        rp_change($db,$id,['action'=>'add_interest','label'=>'История','visibility'=>$id==='101'?'members':'private']);
        rp_change($db,$id,['action'=>'add_resource','url'=>'https://example.org','visibility'=>'private']);
    }
    $db->exec("INSERT INTO portal_reader_avatars VALUES ('101','avatar')");
    rn_save($db,'101',['listed'=>'1','show_avatar'=>'1','show_contact'=>'1']);
    rn_save($db,'102',['listed'=>'1']);
    rn_save($db,'103',[]);
    $db->exec("UPDATE portal_reader_network SET listed=0 WHERE telegram_user_id IN ('102','103')");
    $a=rn_settings($db,'101')['public_id'];$b=rn_settings($db,'102')['public_id'];
    rn_check(count(rn_list($db,[]))===3);
    rn_check(!str_contains(rn_settings_form(rn_settings($db,'101'),'csrf'),'name="listed"'));
    // Telegram usernames are shown to every signed-in member (decision of 18.12.2026).
    rn_check(!str_contains(rn_settings_form(rn_settings($db,'101'),'csrf'),'name="show_contact"'));
    rn_check(count(rn_list($db,['city'=>'москва']))===3);
    rn_check(count(rn_list($db,['interest'=>'история']))===3);
    rn_check(count(rn_list($db,['q'=>'secret_b']))===1);
    rn_check(count(rn_list($db,['q'=>'@test_a']))===1);
    rn_check(count(rn_list($db,['q'=>'%']))===0);
    $p=rn_person($db,$a);rn_check($p['bio']===null&&$p['city']==='Москва'&&count($p['interests'])===1&&!$p['resources']&&!empty($p['has_avatar']));
    $p=rn_person($db,$b);rn_check($p['username']==='secret_b'&&$p['city']==='Москва'&&count($p['interests'])===1&&$p['occupation']===null&&$p['bio']===null&&!$p['resources']);
    rn_check((int)rn_groups($db,true)[0]['total']===3&&(int)rn_groups($db,false)[0]['total']===3);
    rn_check(rn_avatar($db,$a)==='avatar'&&rn_avatar($db,$b)===null);
    rn_save($db,'101',[]);
    rn_check(rn_settings($db,'101')['public_id']===$a&&rn_person($db,$a)!==null&&rn_avatar($db,$a)===null);
    rn_check(count(rn_list($db,[]))===3&&count(rn_groups($db,true))===1&&count(rn_groups($db,false))===1);
    // Legacy listing flag cannot hide a member.
    foreach(['101','102','103'] as $viewer){
        foreach([['city'=>'москва'],['interest'=>'история']] as $filter){
            $own=rn_own_group($db,$viewer,$filter);
            rn_check($own!==null&&(int)$own['visible']===1);
            rn_check(count(rn_list($db,$filter,1,$viewer))===2);
        }
        foreach([true,false] as $cities){
            $groups=rn_groups($db,$cities,$viewer);
            rn_check(count($groups)===1&&(int)$groups[0]['total']===3&&(int)$groups[0]['mine']===1);
        }
        rn_check(rn_own_group($db,$viewer,['city'=>'Тверь'])===null);
    }
    $db->exec("INSERT INTO portal_readers VALUES ('104','D','test_d')");
    rn_check(count(rn_groups($db,true,'104'))===1&&count(rn_groups($db,false,'104'))===1);
    rn_check(rn_own_group($db,'104',['city'=>'Москва'])===null);
    rn_save($db,'101',['listed'=>'1','show_avatar'=>'1']);
    rn_check((int)rn_own_group($db,'101',['city'=>'Москва'])['visible']===1);
    rn_check((int)rn_own_group($db,'101',['interest'=>'История'])['visible']===1);
    rn_check(count(rn_list($db,['city'=>'Москва'],1,'101'))===2);
    rn_check(count(rn_list($db,['city'=>'Москва'],1,'103'))===2);
    rn_check((int)rn_groups($db,true,'101')[0]['total']===3);
    rn_check((int)rn_groups($db,true,'103')[0]['total']===3);
    rn_check((int)rn_groups($db,true,'104')[0]['total']===3);
    rn_check((int)rn_groups($db,false,'103')[0]['total']===3);
    $db->exec("UPDATE portal_reader_profiles SET residence_name='Tver',residence_key='tver' WHERE telegram_user_id='103'");
    rn_check(rn_own_group($db,'103',['city'=>'Москва'])===null&&rn_own_group($db,'103',['city'=>'Tver'])!==null);
    rn_check(count(rn_groups($db,true,'103'))===2&&count(rn_groups($db,true,'104'))===2);
    // A bot-first profile may already have a city but no public ID (historical bug).
    $db->exec("INSERT INTO portal_readers VALUES ('105','Bot reader','private_tg')");
    rp_change($db,'105',['action'=>'save_profile','display_name'=>'','bio'=>'','bio_visibility'=>'private','facts_visibility'=>'private','residence_name'=>'Тула','occupation'=>'','education'=>'','family_status'=>'','age'=>'']);
    rn_check(rn_list($db,['city'=>'Тула'])===[]);
    rn_check(rn_repair_city_ids($db)===1);
    $rows=rn_list($db,['city'=>'тула']);
    rn_check(count($rows)===1&&$rows[0]['name']==='Bot reader'&&$rows[0]['username']==='private_tg');
    $botPublic=$rows[0]['public_id'];
    rn_check(rn_person($db,$botPublic)['city']==='Тула');
    rn_check(rn_repair_city_ids($db)===0);
    rn_ensure_id($db,'101');
    rn_check(rn_settings($db,'101')['public_id']===$a&&(int)rn_settings($db,'101')['show_avatar']===1);
    rn_check(rn_settings($db,'104')['public_id']===null);
    // City remains one field: change or clear it using the ordinary profile.
    $profile=['action'=>'save_profile','display_name'=>'','bio'=>'','bio_visibility'=>'private','facts_visibility'=>'private','residence_name'=>'Рязань','occupation'=>'','education'=>'','family_status'=>'','age'=>''];
    rp_change($db,'105',$profile);
    rn_check(rn_list($db,['city'=>'Тула'])===[]&&rn_list($db,['city'=>'Рязань'])[0]['public_id']===$botPublic);
    rp_change($db,'105',array_replace($profile,['residence_name'=>'']));
    rn_check(rn_list($db,['city'=>'Рязань'])===[]&&rn_person($db,$botPublic)['city']===null);
    // DAO join date: the chat archive wins, observed membership is the fallback.
    $db->exec("INSERT INTO portal_reader_dao_joins VALUES ('101','2024-06-07 10:09:58',1,'chat-archive'),('102','2023-10-20 21:30:00',0,'chat-archive')");
    $never=static function(string $id):?int{throw new RuntimeException('Fallback must not run');};
    rn_check(rn_dao_joined_text(rn_dao_joined($db,$a,$never))==='с 07.06.2024');
    rn_check(rn_dao_joined_text(rn_dao_joined($db,$b,$never))==='не позднее 21.10.2023');
    rn_check(rn_dao_joined_text(rn_dao_joined($db,$botPublic,static fn(string $id)=>$id==='105'?1797076566:null))==='с '.(new DateTimeImmutable('@1797076566'))->setTimezone(new DateTimeZone('Europe/Moscow'))->format('d.m.Y'));
    rn_check(rn_dao_joined($db,$botPublic,static fn(string $id)=>null)===null&&rn_dao_joined($db,'123')===null);
    echo "READER_NETWORK_DB_TEST_OK\n";
}
echo "READER_NETWORK_TEST_OK\n";
