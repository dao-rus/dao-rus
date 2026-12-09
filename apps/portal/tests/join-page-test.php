<?php
declare(strict_types=1);
require __DIR__.'/../admin/lib.php';
require __DIR__.'/../admin/join-page.php';
$dir=sys_get_temp_dir().'/portal-join-'.bin2hex(random_bytes(6));
mkdir($dir,0700);$path=$dir.'/join.json';
function check_join(bool $ok):void {if(!$ok)throw new RuntimeException('Join page test failed');}
try{
    check_join(join_page($path)['body']==='');
    $data=['title'=>'Test','body'=>"## Heading\n\nA [link](https://example.com/)\n\n<script>alert(1)</script>"];
    save_join_page($data,$path);
    check_join(join_page($path)===$data);
    $html=join_page_html($data['body']);
    check_join(str_contains($html,'<h2>Heading</h2>'));
    check_join(str_contains($html,'href="https://example.com/"'));
    check_join(!str_contains($html,'<script>'));
    try{save_join_page(['title'=>'','body'=>'bad'],$path);throw new RuntimeException('Empty title accepted');}catch(InvalidArgumentException $e){}
    check_join(join_page($path)===$data);
    echo "JOIN_PAGE_TEST_OK\n";
}finally{if(is_file($path))unlink($path);rmdir($dir);}
