<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/../admin/lib.php';
$old=['title'=>'Old','lead'=>'Old lead','content'=>'Old text','show_cover'=>1,'cover'=>'old','author_id'=>5,'status'=>'draft'];
$post=['title'=>'','lead'=>'','content'=>'<p>Новый текст</p>','cover'=>'','author_id'=>'','status'=>'published'];
$r=restore_submitted($old,array_keys($old),$post,true);
if($r!==['title'=>'','lead'=>'','content'=>'<p>Новый текст</p>','show_cover'=>0,'cover'=>'','author_id'=>'','status'=>'published'])throw new RuntimeException('Posted data lost');
echo "PASS: failed save restores submitted fields including rich text and empty fields\n";
