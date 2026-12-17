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
$calls=[];
$fake=static function($op,$args,$ms)use(&$calls,$raw){
    $calls[]=[$op,$args];
    return match($op){
        'getUserProfilePhotos'=>json_encode(['ok'=>true,'result'=>['photos'=>[[
            ['file_id'=>'small','width'=>160,'height'=>160],
            ['file_id'=>'medium','width'=>320,'height'=>320],
            ['file_id'=>'large','width'=>640,'height'=>640]
        ]]]]),
        'getFile'=>json_encode(['ok'=>true,'result'=>['file_path'=>'photos/file_1.jpg']]),
        'file'=>$raw
    };
};
check_avatar(reader_avatar_bot_photo('123456789',$fake)===$webp);
check_avatar($calls===[['getUserProfilePhotos',['user_id'=>123456789,'limit'=>1]],['getFile',['file_id'=>'medium']],['file',['file_path'=>'photos/file_1.jpg']]]);
check_avatar(reader_avatar_bot_photo('invalid',$fake)===null);
check_avatar(reader_avatar_bot_photo('123456789',static fn()=>json_encode(['ok'=>true,'result'=>['photos'=>[]]]))===null);
$unsafe=static function($op,$args,$ms)use($fake){
    if($op==='getFile')return json_encode(['ok'=>true,'result'=>['file_path'=>'photos/../secret.jpg']]);
    if($op==='file')throw new RuntimeException('Unexpected file request');
    return $fake($op,$args,$ms);
};
check_avatar(reader_avatar_bot_photo('123456789',$unsafe)===null);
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
    reader_avatar_sync($db,['id'=>$id,'picture'=>'https://evil.test/image.jpg'],static fn()=>null);
    check_avatar(reader_avatar_read($db,$id)===$webp);
    check_avatar(reader_avatar_sync($db,['id'=>$id,'picture'=>null],static fn()=>null)==='missing');
    check_avatar(reader_avatar_read($db,$id)===$webp);
    reader_avatar_remove($db,$id);
    check_avatar(!reader_avatar_exists($db,$id));
    check_avatar(reader_avatar_sync($db,['id'=>$id,'picture'=>null],static fn($id)=>$webp)==='saved');
    check_avatar(reader_avatar_read($db,$id)===$webp);
    reader_avatar_remove($db,$id);
    check_avatar(reader_avatar_sync($db,['id'=>$id,'picture'=>$url],static fn($id)=>$webp,static fn($url)=>null)==='saved');
    check_avatar(reader_avatar_read($db,$id)===$webp);
    $db->exec('DROP TEMPORARY TABLE portal_reader_avatars');
    echo "READER_AVATAR_DB_TEST_OK\n";
}
echo "READER_AVATAR_TEST_OK\n";
