<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__).'/src/Bootstrap.php';
require_once dirname(__DIR__).'/src/Roster.php';
if ($argc!==3 || !in_array($argv[1],['--dry-run','--apply'],true) || !is_file($argv[2])) {
    fwrite(STDERR,"Usage: import-roster.php --dry-run|--apply snapshot.json\n"); exit(2);
}
try {
    $c=\TeniRusi\configuration();
    $s=json_decode(file_get_contents($argv[2]),true,512,JSON_THROW_ON_ERROR);
    [$hub,$at,$people,$bots]=\TeniRusi\Roster::snapshot($c,$s);
    echo 'Group: '.$hub.'; people: '.count($people).'; bots excluded: '.$bots.PHP_EOL;
    if ($argv[1]==='--dry-run') exit(0);
    $db=\TeniRusi\database($c);
    foreach ($people as [$id,$name,$username,$joined]) {
        \TeniRusi\Roster::rememberSnapshotName($db,$hub,$id,$name,$username,$at);
        \TeniRusi\Roster::put($db,$hub,$id,true,$at,null,$joined,null);
    }
    echo "Imported positive membership observations. No missing users marked as left.\n";
} catch (Throwable $e) {
    fwrite(STDERR,"Import stopped. Check input, configuration and migration. No personal data logged.\n"); exit(1);
}
