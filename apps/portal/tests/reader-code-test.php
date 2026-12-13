<?php
declare(strict_types=1);
require __DIR__.'/../admin/reader-code.php';
require __DIR__.'/../admin/reader-code-ui.php';
function cd_check(bool $ok):void{if(!$ok)throw new RuntimeException('Code test failed');}
function cd_reject(callable $fn):void{try{$fn();}catch(InvalidArgumentException){return;}throw new RuntimeException('Expected validation failure');}
cd_check(count(cd_canon())===3&&cd_canon()['dao-code-3']==='Власть принадлежит народу.');
if(in_array('--db-temp',$argv??[],true)){
    require __DIR__.'/../admin/lib.php';
    require __DIR__.'/reader-economy-fixture.php';
    $db=db();
    $db->exec('CREATE TEMPORARY TABLE portal_readers (telegram_user_id VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,display_name VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci) ENGINE=InnoDB');
    $db->exec('CREATE TEMPORARY TABLE portal_reader_profiles (telegram_user_id VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,display_name VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci) ENGINE=InnoDB');
    $db->exec('CREATE TEMPORARY TABLE portal_reader_network (telegram_user_id VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,public_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin,listed TINYINT NOT NULL) ENGINE=InnoDB');
    $db->exec("INSERT INTO portal_readers VALUES ('101','A'),('102','B'),('103','C')");
    economy_temp_fixture($db);
    foreach(explode(';',file_get_contents(__DIR__.'/../reader-code-schema.sql')) as $sql){
        $sql=trim($sql);if($sql==='')continue;
        $sql=str_replace('CREATE TABLE IF NOT EXISTS','CREATE TEMPORARY TABLE',$sql);
        $sql=preg_replace('/,\s*FOREIGN KEY\s*\([^)]+\) REFERENCES [a-z_]+\([^)]+\) ON DELETE (?:CASCADE|RESTRICT)/i','',$sql);
        $db->exec($sql);
    }
    $p=['category'=>'Правила жизни','title'=>'Тест','body'=>'<script>test</script>','decision_ref'=>'','status'=>'draft','position'=>'100'];
    $id=cd_save_recommendation($db,$p);$section='rec-'.$id;
    cd_check(!cd_recommendations($db)&&cd_section($db,$section)===null&&count(cd_recommendations($db,true))===1);
    cd_reject(fn()=>cd_save_recommendation($db,array_replace($p,['id'=>'dao-code-1'])));
    cd_save_recommendation($db,array_replace($p,['id'=>$id,'version'=>'1','status'=>'published']));
    cd_check(cd_section($db,$section)===2&&count(cd_recommendations($db))===1);
    cd_reject(fn()=>cd_save_recommendation($db,array_replace($p,['id'=>$id,'version'=>'1'])));
    $c=['action'=>'create','section'=>$section,'section_version'=>'2','body'=>'<script>comment</script>'];
    cd_reject(fn()=>cd_change($db,'101',array_replace($c,['section_version'=>'1'])));
    cd_change($db,'101',$c);$root=$db->query('SELECT id FROM portal_code_comments')->fetchColumn();
    cd_check((int)(cd_unread($db,'102')[$section]??0)===1&&!cd_unread($db,'101'));
    cd_reject(fn()=>cd_change($db,'101',$c));
    cd_reject(fn()=>cd_change($db,'102',array_replace($c,['section'=>'dao-code-1','section_version'=>'1','parent_id'=>$root])));
    cd_change($db,'102',array_replace($c,['parent_id'=>$root,'body'=>'Reply']));
    $reply=$db->query("SELECT id FROM portal_code_comments WHERE author_id='102'")->fetchColumn();
    cd_reject(fn()=>cd_change($db,'103',array_replace($c,['parent_id'=>$reply])));
    $h=['action'=>'helpful','section'=>$section,'comment_id'=>$root];
    cd_reject(fn()=>cd_change($db,'101',$h));cd_change($db,'102',$h);
    [$roots,$replies,$more]=cd_comments($db,'102',$section,'top',1);
    cd_check(count($roots)===1&&count($replies[$root])===1&&(int)$roots[0]['helpful']===1&&!$more);
    $html=cd_comment_ui($roots[0],'102','csrf',$section,2,true);
    cd_check(str_contains($html,'&lt;script&gt;comment&lt;/script&gt;')&&!str_contains($html,'<script>comment</script>'));
    cd_mark_read($db,'102',$roots,$replies);cd_check(!cd_unread($db,'102'));
    cd_change($db,'102',$h);cd_check((int)$db->query('SELECT COUNT(*) FROM portal_code_helpful')->fetchColumn()===0);
    $edit=['action'=>'edit','section'=>$section,'comment_id'=>$root,'body'=>'Changed'];
    cd_reject(fn()=>cd_change($db,'102',$edit));cd_change($db,'101',$edit);
    cd_moderate($db,['action'=>'pin','comment_id'=>$root]);
    cd_moderate($db,['action'=>'hide','comment_id'=>$root,'reason'=>'Reason']);
    [$roots,$replies]=cd_comments($db,'103',$section,'latest',1);
    cd_check($roots[0]['body']===null&&$roots[0]['pinned_at']===null&&(int)cd_unread($db,'103')[$section]===1);
    cd_moderate($db,['action'=>'unhide','comment_id'=>$root]);
    cd_change($db,'101',['action'=>'delete','section'=>$section,'comment_id'=>$root]);
    [$roots,$replies]=cd_comments($db,'103',$section,'latest',1);
    cd_check($roots[0]['body']===null&&$roots[0]['deleted_at']!==null&&count($replies[$root])===1);
    cd_save_recommendation($db,array_replace($p,['id'=>$id,'version'=>'2','status'=>'archived']));
    cd_check(!cd_recommendations($db)&&!cd_unread($db,'103')&&cd_section($db,$section)===null);
    cd_check((int)$db->query('SELECT COUNT(*) FROM portal_code_revisions')->fetchColumn()===3);
    echo "READER_CODE_DB_TEST_OK\n";
}
echo "READER_CODE_TEST_OK\n";
