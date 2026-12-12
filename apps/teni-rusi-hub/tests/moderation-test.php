<?php
declare(strict_types=1);
require __DIR__.'/../private/src/Moderation.php';
use TeniRusi\Moderation;
function eq($a,$b):void{if($a!==$b)throw new RuntimeException('Moderation assertion failed');}
foreach(['БЛЯДЬ!','Ёбаный','пиздец','нахуй','заебали','(хуёвый)','долбоёб','ОХУЕЛИ','Бля, пиздец'] as $text)eq(Moderation::matches($text,Moderation::DICTIONARY),true);
foreach(['страхуй','страхуем','подстрахуйте','хлеб','ребенок','бляшка','бляха','потребитель','ебеновая? нет, эбеновая','https://example.org/пиздец','@хуй','хуй123','слово_хуй','обычное сообщение'] as $text){
    // "ебеновая" is not in the conservative root dictionary.
    eq(Moderation::matches($text,Moderation::DICTIONARY),false);
}
eq(Moderation::matches('БЛЯДЬ','блядь'),true);
eq(Moderation::matches('бляди','блядь'),false);
eq(Moderation::matches('бляди','бляд*'),true);
eq(Moderation::matches('блядь',''),false);
eq(count(Moderation::warningList(Moderation::WARNINGS)),7);
foreach(['.*','хуй|мат','*хуй','бля**'] as $bad){$caught=false;try{Moderation::pattern($bad);}catch(InvalidArgumentException $e){$caught=true;}eq($caught,true);}
echo "Moderation lexical tests: OK\n";
