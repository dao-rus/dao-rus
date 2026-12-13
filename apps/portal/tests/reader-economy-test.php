<?php
declare(strict_types=1);
require __DIR__.'/../admin/reader-economy.php';
function rd_check(bool $v):void{if(!$v)throw new RuntimeException('DARUS test failed');}
function rd_reject(callable $f):void{try{$f();}catch(InvalidArgumentException|LogicException){return;}throw new RuntimeException('Expected validation failure');}
rd_check(rd_amount('0.1')==='0.100000'&&rd_format('1.200000')==='1,2'&&rd_format('0.000000')==='0');
foreach(['0','-1','1e3','1.0000001','01','100000000000000','',[]] as $v)rd_reject(fn()=>rd_amount($v));
if(in_array('--db-temp',$argv??[],true)){
    require __DIR__.'/../admin/lib.php';
    require __DIR__.'/reader-economy-fixture.php';
    $db=db();
    $db->exec('CREATE TEMPORARY TABLE portal_readers (telegram_user_id VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY) ENGINE=InnoDB');
    $db->exec("INSERT INTO portal_readers VALUES ('101'),('102'),('103')");
    economy_temp_fixture($db);
    $claim=function(string $id,string $kind,string $origin='live')use($db):bool{
        $db->beginTransaction();try{$r=rd_credit($db,$id,$kind,'once',$origin);$db->commit();return $r;}catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
    };
    rd_reject(fn()=>rd_credit($db,'101','interest_first_added'));
    rd_check($claim('101','interest_first_added')&&!$claim('101','interest_first_added'));
    rd_check(rd_balance($db,'101')==='0.100000'&&(float)rd_balance($db,'102')===0.0);
    rd_check(rd_save_rule($db,'interest_first_added','0.3',false));
    rd_check($claim('102','interest_first_added')&&(float)rd_balance($db,'102')===0.0);
    rd_check(rd_save_rule($db,'interest_first_added','0.3',true));
    rd_check(!$claim('102','interest_first_added')&&!$claim('101','interest_first_added'));
    rd_check($claim('103','interest_first_added')&&rd_balance($db,'103')==='0.300000');
    rd_check(!rd_save_rule($db,'interest_first_added','0.300000',true));
    rd_check($claim('102','need_first_created','recovered')&&rd_balance($db,'102')==='0.200000');
    rd_check(count(rd_history($db,'101'))===1&&rd_history($db,'101')[0]['rule_version']==1&&rd_history($db,'101')[0]['tariff']==='0.100000');
    rd_check(count(rd_history($db,'102'))===1&&rd_history($db,'102')[0]['origin']==='recovered');
    $db->beginTransaction();rd_credit($db,'101','have_first_created');ra_event($db,'101','signal_create');$db->rollBack();
    rd_check(rd_balance($db,'101')==='0.100000'&&$db->query('SELECT COUNT(*) FROM portal_reader_activity')->fetchColumn()==0);
    rd_reject(fn()=>ra_event($db,'101','login'));
    $db->exec("INSERT INTO portal_reader_activity(owner_id,kind,created_at) VALUES ('101','login',UTC_TIMESTAMP())");
    ra_event($db,'101','signal_create');
    $html=ra_self_ui($db,'101');
    rd_check(str_contains($html,'За 7 дней: 1')&&str_contains($html,'За 30 дней: 1')&&str_contains($html,'Создание записи')&&!str_contains($html,'Вход в Ядро')&&!str_contains($html,'Входов за'));
    rd_check(!str_contains(ra_self_ui($db,'102'),'Создание записи')&&rd_balance($db,'101')==='0.100000');
    echo "READER_ECONOMY_DB_TEST_OK\n";
}
echo "READER_ECONOMY_TEST_OK\n";
