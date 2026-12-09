<?php
declare(strict_types=1);
require __DIR__.'/../admin/lib.php';
require __DIR__.'/../admin/analytics-lib.php';
$dir=sys_get_temp_dir().'/portal-analytics-'.bin2hex(random_bytes(8));mkdir($dir,0700);
$p=$dir.'/analytics.sqlite';
function check_stat(bool $ok):void{if(!$ok)throw new RuntimeException('Analytics test failed');}
try{
    $a=analytics_open($p,true);$a->exec(file_get_contents(__DIR__.'/../analytics-schema.sql'));
    $ua='Mozilla/5.0 (Android 13; Mobile) Chrome/130';
    check_stat(analytics_record($a,'2026-12-09','192.0.2.1',$ua,'view','home','telegram','RU'));
    check_stat(analytics_record($a,'2026-12-09','192.0.2.1',$ua,'view','join','internal','RU'));
    check_stat(analytics_record($a,'2026-12-09','192.0.2.1',$ua,'entrance','join','internal','RU'));
    check_stat(analytics_record($a,'2026-12-09','192.0.2.2',$ua,'view','article:123','direct','unknown'));
    check_stat(!analytics_record($a,'2026-12-09','192.0.2.3','Mozilla/5.0 Googlebot','view','home','direct','RU'));
    check_stat(!analytics_record($a,'2026-12-09','192.0.2.1',$ua,'entrance','home','internal','RU'));
    $r=analytics_report($a,1,'2026-12-09');check_stat($r['sum']===['views'=>3,'visitors'=>2,'join_views'=>1,'entrance_clicks'=>1]);
    check_stat($r['groups']['article'][0]['value']==='article:123');
    check_stat(analytics_record($a,'2026-12-10','192.0.2.1',$ua,'view','home','direct','RU'));
    $r=analytics_report($a,7,'2026-12-10');check_stat(count($r['daily'])===7&&$r['sum']['visitors']===3&&$r['sum']['views']===4);
    check_stat((int)$a->query("SELECT COUNT(*) FROM daily_clients WHERE day='2026-12-09'")->fetchColumn()===0);
    check_stat((int)$a->query("SELECT COUNT(*) FROM daily_keys WHERE day='2026-12-09'")->fetchColumn()===0);
    check_stat(analytics_country(['HTTP_GEOIP_COUNTRY_CODE'=>'RU'])==='unknown');
    check_stat(analytics_device($ua)==='mobile'&&analytics_device('Mozilla/5.0 (iPad)')==='tablet');
    check_stat(!analytics_page_valid('article:invalid'));
    check_stat(analytics_referrer('https://t.me/pramayademokratia/42?token=secret#x')==='t.me/pramayademokratia/42');
    check_stat(analytics_referrer('https://example.org/login/123?secret=x')==='example.org');
    check_stat(analytics_referrer('https://www.daorus.org/?article=x')==='');
    check_stat(analytics_referrer('https://user:pass@example.org/article')==='');
    check_stat(analytics_referrer('https://127.0.0.1/a')==='');
    check_stat(analytics_campaign(['source'=>'Channel','medium'=>'telegram','campaign'=>'Launch'])==='channel / telegram / launch');
    check_stat(analytics_campaign(['source'=>'person@example.org'])==='');
    check_stat(analytics_record($a,'2026-12-10','192.0.2.3',$ua,'view','article:123','telegram','unknown','https://t.me/pramayademokratia/42?private=SECRET',['source'=>'pramayademokratia','medium'=>'telegram','campaign'=>'portal']));
    check_stat(analytics_record($a,'2026-12-10','192.0.2.3',$ua,'view','join','internal','unknown','https://daorus.org/?article=x'));
    $r=analytics_report($a,1,'2026-12-10');
    check_stat($r['sum']['views']===3&&$r['sum']['visitors']===2);
    check_stat(array_column($r['groups']['entry'],'n','value')===['article:123'=>1,'home'=>1]);
    check_stat(array_column($r['groups']['referrer'],'n','value')===['t.me/pramayademokratia/42'=>1,'unknown'=>1]);
    check_stat(array_column($r['groups']['campaign'],'n','value')===['pramayademokratia / telegram / portal'=>1]);
    check_stat(!str_contains(file_get_contents($p),'SECRET'));
    check_stat(!str_contains(file_get_contents($p),'192.0.2.1'));
    echo "ANALYTICS_TEST_OK\n";
}finally{unset($a);foreach(glob($dir.'/*')?:[] as $f)unlink($f);rmdir($dir);}
