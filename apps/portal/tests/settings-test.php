<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
require __DIR__.'/../admin/lib.php';
require __DIR__.'/../admin/site-settings.php';
$dir=sys_get_temp_dir().'/rus-settings-'.bin2hex(random_bytes(8));
mkdir($dir,0700); $path=$dir.'/settings.json';
function check_setting(bool $pass,string $label): void {
    if (!$pass) throw new RuntimeException($label);
    echo 'PASS: '.$label.PHP_EOL;
}
try {
    check_setting(site_settings($path)===['slogan'=>'','subtitle'=>''],'Empty defaults');
    save_site_settings(['slogan'=>"Тест\r\nСтрока",'subtitle'=>'<script>'], $path);
    $s=site_settings($path);
    check_setting($s['slogan']==="Тест\nСтрока",'Unicode and line breaks');
    check_setting(h($s['subtitle'])==='&lt;script&gt;','HTML escaped');
    check_setting((fileperms($path)&0777)===0600,'Private permissions');
    try { save_site_settings(['slogan'=>str_repeat('a',201)],$path); throw new RuntimeException('Limit not enforced'); }
    catch(InvalidArgumentException $e){ check_setting(site_settings($path)===$s,'Invalid save preserves settings'); }
    save_site_settings(['slogan'=>'','subtitle'=>''],$path);
    check_setting(site_settings($path)===['slogan'=>'','subtitle'=>''],'Clear settings');
    echo "SETTINGS_TEST_OK\n";
} finally { if(is_file($path)) unlink($path); rmdir($dir); }
