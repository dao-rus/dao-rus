<?php
declare(strict_types=1);
require __DIR__.'/../admin/reader-trust.php';
require_once __DIR__.'/../admin/reader-karma.php';
function rt_check(bool $ok):void{if(!$ok)throw new RuntimeException('Trust test failed');}
function rt_reject(callable $fn):void{try{$fn();}catch(InvalidArgumentException){return;}throw new RuntimeException('Expected validation failure');}
function rt_edge(string $a,string $b,?string $revoked=null):array{return ['verifier_id'=>$a,'subject_id'=>$b,'revoked_at'=>$revoked];}
$edges=[rt_edge('A','B'),rt_edge('B','C'),rt_edge('C','B'),rt_edge('X','Y'),rt_edge('Y','X'),rt_edge('C','D','2026-01-01')];
$g=rt_derive(['A'],$edges);
rt_check(count($g['verified'])===3&&isset($g['verified']['C'])&&!isset($g['verified']['X'],$g['verified']['D'])&&$g['points']['B']===2);
$g=rt_derive(['A'],array_slice($edges,1));rt_check(count($g['verified'])===1&&!$g['points']);
rt_check(rt_confirmation_label(21)==='21 подтверждение'&&rt_confirmation_label(12)==='12 подтверждений');
if(in_array('--db-temp',$argv??[],true)){
    require __DIR__.'/../admin/lib.php';
    $db=db();
    require __DIR__.'/reader-economy-fixture.php';economy_temp_fixture($db);
    $db->exec('CREATE TEMPORARY TABLE portal_readers (telegram_user_id VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,display_name VARCHAR(255)) ENGINE=InnoDB');
    $db->exec('CREATE TEMPORARY TABLE portal_reader_network (telegram_user_id VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY, public_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin UNIQUE, listed TINYINT NOT NULL,catalog_visible TINYINT NOT NULL DEFAULT 1) ENGINE=InnoDB');
    $db->exec('CREATE TEMPORARY TABLE portal_reader_profiles (telegram_user_id VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,display_name VARCHAR(255)) ENGINE=InnoDB');
    foreach(explode(';',file_get_contents(__DIR__.'/../reader-trust-schema.sql')) as $sql){
        $sql=trim($sql);if($sql==='')continue;
        $sql=str_replace('CREATE TABLE IF NOT EXISTS','CREATE TEMPORARY TABLE',$sql);
        $sql=preg_replace('/,\s*FOREIGN KEY \([a-z_]+\) REFERENCES portal_readers\(telegram_user_id\) ON DELETE RESTRICT/','',$sql);
        $db->exec($sql);
    }
    $db->exec("INSERT INTO portal_readers VALUES ('101','A'),('102','B'),('103','C'),('104','D')");
    $a=str_repeat('a',32);$b=str_repeat('b',32);$c=str_repeat('c',32);$d=str_repeat('d',32);
    $q=$db->prepare('INSERT INTO portal_reader_network(telegram_user_id,public_id,listed) VALUES (?,?,?)');
    foreach([['101',$a,1],['102',$b,1],['103',$c,1],['104',$d,0]] as $v)$q->execute($v);
    rt_check(!rt_graph($db)['verified']);
    rt_reject(fn()=>rt_create($db,'101',$b));rt_reject(fn()=>rt_bootstrap_founder($db,'999'));
    rt_check(rt_bootstrap_founder($db,'101'));rt_check(!rt_bootstrap_founder($db,'101'));
    try{rt_bootstrap_founder($db,'104');throw new LogicException('Second root allowed');}catch(RuntimeException $e){rt_check($e->getMessage()==='Conflicting founder root');}
    rt_check(rt_founder($db)==='101');
    rt_check(rt_founder_confirm($db,'105')&&!rt_founder_confirm($db,'105'));
    rt_check(rt_status(rt_graph($db),'105')==='verified'&&rt_graph($db)['points']['105']===1);
    rt_check(str_contains(rt_self_ui($db,'101','csrf-test'),'Ещё не зарегистрирован в Ядре'));
    $db->exec("INSERT INTO portal_readers VALUES ('105','E')");
    rt_check(rt_status(rt_graph($db),'105')==='verified');
    rt_check(rt_revoke($db,'101',rt_existing($db,'101','105')));
    rt_check(rt_status(rt_graph($db),'105')==='unverified');
    rt_reject(fn()=>rt_create($db,'101',$a));rt_check(rt_target($db,$d)==='104');
    rt_check(rt_create($db,'101',$b));rt_check(!rt_create($db,'101',$b));
    rt_check(rt_create($db,'102',$c));rt_check(rt_create($db,'103',$b));
    $g=rt_graph($db);rt_check(count($g['verified'])===3&&$g['points']['102']===2);
    $edge=rt_existing($db,'101','102');rt_check(!rt_revoke($db,'103',$edge));
    rt_check(rt_revoke($db,'101',$edge));rt_check(count(rt_graph($db)['verified'])===1);
    rt_check(!rt_revoke($db,'101',$edge));
    rt_check(rt_create($db,'101',$b));rt_check(rt_existing($db,'101','102')!==$edge);
    $db->exec("UPDATE portal_reader_network SET listed=0 WHERE telegram_user_id='102'");
    rt_check(rt_target($db,$b)==='102');
    $html=rt_self_ui($db,'101','csrf-test');rt_check(str_contains($html,'person='.$b)&&!str_contains($html,'Скрытый профиль'));
    rt_check(rt_revoke($db,'101',rt_existing($db,'101','102')));
    rt_check(count(rt_graph($db)['verified'])===1);
    rt_check(rt_revoke($db,'102',rt_existing($db,'102','103')));
    rt_check(rt_other_ui($db,'101',$b,'csrf-test')!=='');
    rt_check(rd_balance($db,'101')==='0.200000'&&rd_balance($db,'102')==='0.100000'&&rd_balance($db,'103')==='0.100000');
    rt_reject(fn()=>rk_set($db,'101',$a,1));
    rt_check(rk_set($db,'101',$d,1)&&rk_score($db,'104')===1);
    rt_check(rk_set($db,'101',$c,1)&&!rk_set($db,'101',$c,1)&&rk_score($db,'103')===1);
    rt_check(rk_set($db,'102',$c,-1)&&rk_score($db,'103')===0);
    rt_check(rk_set($db,'104',$c,-1)&&rk_score($db,'103')===0);
    $rating=rk_existing($db,'102','103')['id'];rt_check(!rk_revoke($db,'101',$rating)&&rk_revoke($db,'102',$rating));
    rt_check(rk_score($db,'103')===0);
    $rating=rk_existing($db,'104','103')['id'];rt_check(rk_revoke($db,'104',$rating)&&rk_score($db,'103')===1);
    echo "READER_TRUST_DB_TEST_OK\n";
}
echo "READER_TRUST_TEST_OK\n";
