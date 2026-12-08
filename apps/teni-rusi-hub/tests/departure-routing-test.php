<?php
declare(strict_types=1);
use TeniRusi\Hub;
use TeniRusi\Bot;
require __DIR__.'/../private/src/Telegram.php';
foreach (['Community','Reputation','Vote','Network','Hub'] as $name) require __DIR__.'/../private/src/'.$name.'.php';
final class TestDb extends PDO { public function __construct() {} }
final class TestBot implements Bot {
    public function call(string $method, array $params): array { throw new RuntimeException('Unexpected Telegram call'); }
}
$config = ['hub_id'=>'teni-rusi','chat_id'=>'-1001234567890','departure_channel_id'=>'-1001234567891',
    'extra_groups'=>[
        ['key'=>'dao','hub_id'=>'teni-rusi-dao','chat_id'=>'-1001234567892'],
        ['key'=>'other','hub_id'=>'teni-rusi-other','chat_id'=>'-1001234567893'],
    ]];
$hub = new Hub(new TestDb(), new TestBot(), $config);
$read = static fn(object $o, string $p) => (new ReflectionProperty($o,$p))->getValue($o);
$check = static function ($actual,$expected,string $message): void {
    if ($actual !== $expected) throw new RuntimeException($message);
};
$check($read($read($hub,'community'),'config')['departure_channel_id'],null,'Hub must not publish');
$groups = $read($hub,'groups');
$check(count($groups),2,'Both extra groups must remain');
$check($read($groups[0]['community'],'config')['departure_channel_id'],$config['departure_channel_id'],'DAO must retain publication');
$check($read($groups[1]['community'],'config')['departure_channel_id'],null,'Other chats must not publish to DAO list');
echo "Departure routing: OK\n";
