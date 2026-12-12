<?php
declare(strict_types=1);
require __DIR__.'/../admin/reader-avatar.php';
function check_avatar(bool $ok):void{if(!$ok)throw new RuntimeException('Avatar test failed');}
$url='https://cdn4.telesco.pe/file/test_ABC-123.jpg';
check_avatar(reader_avatar_url($url)===$url);
$pending=['url'=>$url,'expires'=>time()+120,'ticket'=>str_repeat('a',64),'next'=>'/auth/profile.php'];
check_avatar(reader_avatar_pending($pending)===$pending);
foreach([null,[],array_replace($pending,['expires'=>time()-1]),array_replace($pending,['ticket'=>'old']),array_replace($pending,['url'=>'https://example.org/photo.jpg']),array_replace($pending,['next'=>[]])] as $bad)check_avatar(reader_avatar_pending($bad)===null);
check_avatar(reader_avatar_url('https://t.me/i/userpic/320/sample.jpg')!==null);
foreach(['http://cdn4.telesco.pe/file/x','https://cdn4.telesco.pe.evil.test/file/x','https://127.0.0.1/file/x','https://cdn4.telesco.pe@evil.test/file/x','https://cdn4.telesco.pe:8443/file/x','https://t.me/joinchat/x','https://t.me/i/userpic/x#y'] as $bad)check_avatar(reader_avatar_url($bad)===null);
$im=imagecreatetruecolor(400,300);imagefill($im,0,0,imagecolorallocate($im,22,44,66));
ob_start();imagejpeg($im);$raw=ob_get_clean();imagedestroy($im);
$webp=reader_avatar_webp($raw);
check_avatar(is_string($webp));$i=getimagesizefromstring($webp);
check_avatar($i[0]===256&&$i[1]===256&&$i[2]===IMAGETYPE_WEBP);
check_avatar(reader_avatar_webp('<svg xmlns="http://www.w3.org/2000/svg"></svg>')===null);
check_avatar(reader_avatar_webp(str_repeat('x',2097153))===null);
if(in_array('--db-temp',$argv??[],true)){
    require __DIR__.'/../admin/lib.php';
    $db=db();
    // Connection-local temporary table shadows the real table; no synthetic reader is persisted.
    $db->exec('CREATE TEMPORARY TABLE portal_reader_avatars (telegram_user_id VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY, avatar_webp MEDIUMBLOB NOT NULL, updated_at DATETIME NOT NULL) ENGINE=InnoDB');
    $id='123456789';
    check_avatar(!reader_avatar_exists($db,$id)&&reader_avatar_read($db,$id)===null);
    reader_avatar_store($db,$id,$webp);
    check_avatar(reader_avatar_exists($db,$id)&&reader_avatar_read($db,$id)===$webp);
    check_avatar(reader_avatar_read($db,'987654321')===null);
    $db->exec("UPDATE portal_reader_avatars SET updated_at='2000-01-01 00:00:00'");
    reader_avatar_store($db,$id,$webp);
    check_avatar($db->query('SELECT updated_at FROM portal_reader_avatars')->fetchColumn()==='2000-01-01 00:00:00');
    reader_avatar_sync($db,['id'=>$id,'picture'=>'https://evil.test/image.jpg']);
    check_avatar(reader_avatar_read($db,$id)===$webp);
    check_avatar(reader_avatar_sync($db,['id'=>$id,'picture'=>null])==='missing');
    check_avatar(reader_avatar_read($db,$id)===$webp);
    reader_avatar_remove($db,$id);
    check_avatar(!reader_avatar_exists($db,$id));
    $db->exec('DROP TEMPORARY TABLE portal_reader_avatars');
    echo "READER_AVATAR_DB_TEST_OK\n";
}
echo "READER_AVATAR_TEST_OK\n";
