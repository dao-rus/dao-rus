<?php
declare(strict_types=1);
require __DIR__.'/../admin/seo.php';
function check_seo(bool $ok):void{if(!$ok)throw new RuntimeException('SEO test failed');}
$o='https://daorus.org';
check_seo(seo_url($o,'article','one & two')===$o.'/?article=one%20%26%20two');
$m=seo_metadata($o,'home','',null,'','');check_seo($m['canonical']===$o.'/'&&str_contains($m['title'],'народовластие'));
$e=['title'=>'Headline </script>','lead'=>'','content'=>'<p>Text</p>','kind'=>'news','date'=>'2026-12-07 12:00:00','updated_at'=>'2026-12-08 10:00:00','author_name'=>'Author','author_slug'=>'writer'];
$m=seo_metadata($o,'article','one',$e,'Headline','');
check_seo($m['schema']['@type']==='NewsArticle'&&$m['description']==='Text'&&$m['schema']['datePublished']==='2026-12-07T12:00:00+00:00');
check_seo(!str_contains(seo_json(['x'=>'</script>']),'</script>'));
check_seo(seo_metadata($o,'article','missing',null,'Missing','')['canonical']===null);
$d=new PDO('sqlite::memory:');
$d->sqliteCreateFunction('UTC_TIMESTAMP',fn()=>'2026-12-09 00:00:00');
$d->sqliteCreateFunction('GREATEST',fn($a,$b)=>max($a,$b),2);
$d->exec("CREATE TABLE rubrics(id INT,slug TEXT);CREATE TABLE authors(id INT,slug TEXT);CREATE TABLE articles(id INT,slug TEXT,status TEXT,date TEXT,updated_at TEXT);INSERT INTO rubrics VALUES(1,'topic');INSERT INTO authors VALUES(1,'writer');INSERT INTO articles VALUES(1,'visible','published','2026-12-07 12:00:00','2026-12-08 12:00:00'),(2,'draft-only','draft',NULL,'2026-12-08 12:00:00'),(3,'future-only','published','2026-12-10 12:00:00','2026-12-08 12:00:00')");
$xml=seo_sitemap($d,$o);
$x=simplexml_load_string($xml);check_seo($x!==false&&count($x->url)===5);
check_seo(str_contains($xml,'?article=visible')&&!str_contains($xml,'draft-only')&&!str_contains($xml,'future-only'));
check_seo(str_contains(seo_robots($o),'Sitemap: '.$o.'/sitemap.xml'));
echo "SEO_TEST_OK\n";
