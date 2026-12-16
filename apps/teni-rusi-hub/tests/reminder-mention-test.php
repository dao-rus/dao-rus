<?php
declare(strict_types=1);
// No Telegram calls or personal data: tests plain text and known/unknown usernames.
require __DIR__.'/../private/src/Community.php';
use TeniRusi\Community;
function eq($a,$b):void{if($a!==$b)throw new RuntimeException('Mention assertion failed');}
eq(Community::addressed('Напоминание','test_user'),'@test_user — Напоминание');
foreach([null,'','bad name','@wrong','<script>',[]] as $u)eq(Community::addressed('Напоминание',$u),'Напоминание');
echo "Reminder mention tests: OK\n";
