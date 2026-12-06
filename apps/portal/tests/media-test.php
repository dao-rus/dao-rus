<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/../admin/lib.php';
require __DIR__.'/../admin/media-lib.php';
function verify(bool $ok,string $label): void {if(!$ok)throw new RuntimeException($label);echo "PASS: ".$label.PHP_EOL;}
$im=imagecreatetruecolor(3000,1500);
verify(imagesx(media_resize($im,1920))===1920&&imagesy(media_resize($im,1920))===960,'Large image proportionally resized');
verify(imagesx(media_resize($im,320))===320,'Thumbnail resized');
$small=imagecreatetruecolor(10,12);
verify(imagesx(media_resize($small,1920))===10,'No enlargement');
$p='/uploads/'.str_repeat('a',32).'.webp';
verify(media_path($p)&&!media_path('/uploads/evil.php')&&!media_path('/uploads/../a.webp'),'Path restrictions');
$tmp=tempnam(sys_get_temp_dir(),'rus-media-');
try{media_write($small,$tmp,320);verify(getimagesize($tmp)[2]===IMAGETYPE_WEBP,'Real WebP output');}finally{unlink($tmp);}
$s=clean_html('<figure data-width="50" data-align="right" onclick="alert(1)"><img src="'.$p.'" alt="Русь"><figcaption>Подпись</figcaption></figure>');
verify(str_contains($s,'data-width="50"')&&str_contains($s,'data-align="right"')&&str_contains($s,'<figcaption>Подпись</figcaption>'),'Image layout and caption retained');
verify(!str_contains($s,'onclick'),'Unsafe handler stripped');
$s=clean_html('<figure data-width="999" data-align="bad" style="color:red"><img src="https://example.com/a.png"></figure>');
verify(!str_contains($s,'999')&&!str_contains($s,'bad')&&!str_contains($s,'style=')&&!str_contains($s,'example.com'),'Invalid layout and external image stripped');
echo "MEDIA_TEST_OK\n";
