<?php
declare(strict_types=1);
require __DIR__.'/../admin/lib.php';
require __DIR__.'/../admin/reader-profile.php';
require __DIR__.'/../admin/reader-network.php';
require __DIR__.'/../admin/reader-signals.php';
function rs_check(bool $v):void{if(!$v)throw new RuntimeException('Signal test failed');}
function rs_reject(callable $f):void{try{$f();}catch(InvalidArgumentException){return;}throw new RuntimeException('Expected validation failure');}
rs_check(count(rs_types())===10);
rs_check(rs_visibility_options('dating')===['private','match_only']);
rs_check(in_array('network_blind',rs_visibility_options('need'),true)&&in_array('network_blind',rs_visibility_options('have'),true)&&!in_array('network_blind',rs_visibility_options('can'),true));
$base=['action'=>'save','kind'=>'need','label'=>'<script>test</script>','description'=>"one\ntwo",'visibility'=>'private'];
rs_reject(fn()=>rs_draft(array_replace($base,['kind'=>'dating','visibility'=>'members'])));
rs_reject(fn()=>rs_draft(array_replace($base,['kind'=>'can','visibility'=>'network_blind'])));
rs_reject(fn()=>rs_draft(array_replace($base,['label'=>str_repeat('x',121)])));
rs_reject(fn()=>rs_draft(array_replace($base,['label'=>''])));
rs_check(str_contains(rs_card(rs_draft($base)),'&lt;script&gt;test&lt;/script&gt;')&&!str_contains(rs_card(rs_draft($base)),'<script>test</script>'));
rs_check(substr_count(rs_matrix([]),'class="rs-tile"')===10);
if(in_array('--db-temp',$argv??[],true)){
    $db=db();
    require __DIR__.'/reader-economy-fixture.php';economy_temp_fixture($db);
    $db->exec('CREATE TEMPORARY TABLE portal_readers (telegram_user_id VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,display_name VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,username VARCHAR(64)) ENGINE=InnoDB');
    foreach(['reader-profile-schema.sql','reader-network-schema.sql','reader-signals-schema.sql'] as $schema){
        foreach(explode(';',file_get_contents(__DIR__.'/../'.$schema)) as $sql){
            $sql=trim($sql);if($sql==='')continue;
            $sql=str_replace('CREATE TABLE IF NOT EXISTS','CREATE TEMPORARY TABLE',$sql);
            $sql=preg_replace('/,\s*FOREIGN KEY \(telegram_user_id\) REFERENCES portal_readers\(telegram_user_id\) ON DELETE CASCADE/','',$sql);
            $db->exec($sql);
        }
    }
    $db->exec("INSERT INTO portal_readers VALUES ('101','A','test_a'),('102','B','secret_b')");
    rn_save($db,'101',['listed'=>'1','show_contact'=>'1']);$public=rn_settings($db,'101')['public_id'];rn_save($db,'102',[]);$publicB=rn_settings($db,'102')['public_id'];
    rs_change($db,'101',array_replace($base,['label'=>'Named','visibility'=>'members']));
    rs_change($db,'101',array_replace($base,['label'=>'Secret','visibility'=>'private']));
    rs_change($db,'101',array_replace($base,['label'=>'Blind','visibility'=>'network_blind']));
    rs_change($db,'102',array_replace($base,['label'=>'Unlisted','visibility'=>'members']));
    rs_change($db,'102',array_replace($base,['label'=>'Blind B','kind'=>'have','visibility'=>'network_blind']));
    rs_change($db,'101',array_replace($base,['label'=>'Dating','kind'=>'dating','visibility'=>'match_only']));
    rs_change($db,'101',array_replace($base,['label'=>'Circle','visibility'=>'circle']));
    $rows=rs_network($db,null);rs_check(count($rows)===4);
    foreach($rows as $s){
        rs_check(!array_key_exists('id',$s)&&!array_key_exists('telegram_user_id',$s)&&!array_key_exists('updated_at',$s));
        if($s['visibility']==='network_blind')rs_check($s['public_id']===null&&$s['name']===null&&!str_contains(rs_card($s,true),'person='));
        else rs_check(($s['public_id']===$public&&$s['name']==='A')||($s['public_id']===$publicB&&$s['name']==='B'));
    }
    rs_check(count(rs_person($db,$public))===1&&rs_person($db,$public)[0]['label']==='Named');
    rs_check(count(rs_network($db,'have'))===1&&count(rs_network($db,null,'Named'))===1&&!rs_network($db,null,'%'));
    $own=rs_own($db,'101');rs_check(count($own)===5);
    $named=array_values(array_filter($own,static fn($r)=>$r['label']==='Named'))[0]['id'];
    rs_check(rs_own_item($db,'102',$named)===null);
    rs_reject(fn()=>rs_change($db,'102',['action'=>'archive','id'=>$named]));
    rs_change($db,'101',['action'=>'archive','id'=>$named]);rs_check(!rs_person($db,$public)&&count(rs_network($db,null))===3);
    rs_reject(fn()=>rs_change($db,'101',array_replace($base,['id'=>$named])));
    rs_change($db,'101',['action'=>'restore','id'=>$named]);rs_check(count(rs_person($db,$public))===1);
    rs_change($db,'101',array_replace($base,['id'=>$named,'label'=>'Changed','visibility'=>'members']));
    rs_check(rs_person($db,$public)[0]['label']==='Changed');
    rn_save($db,'101',[]);
    rs_check(count(rs_person($db,$public))===1&&count(rs_network($db,null))===4);
    rs_check(rd_balance($db,'101')==='0.200000'&&rd_balance($db,'102')==='0.400000');
    echo "READER_SIGNALS_DB_TEST_OK\n";
}
echo "READER_SIGNALS_TEST_OK\n";
