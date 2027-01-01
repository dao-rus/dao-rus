<?php
declare(strict_types=1);
// Initial public prototype. Query URLs are temporary pending routing tests.
$adminDir=is_file(__DIR__.'/admin/lib.php')?__DIR__.'/admin':__DIR__.'/../admin';
require $adminDir.'/lib.php';
require $adminDir.'/join-page.php';
require $adminDir.'/rubric-links.php';
require $adminDir.'/seo.php';
require $adminDir.'/reader-auth.php';
ini_set('display_errors','0');
header('Content-Type: text/html; charset=UTF-8');
if (!is_file(__DIR__.'/admin/lib.php')) header('X-Robots-Tag: noindex, nofollow');
header('X-Content-Type-Options: nosniff');
function url(string $kind='',string $slug=''): string { return $kind===''?'./':'?'.http_build_query([$kind=>$slug]); }
function rows(PDO $db,string $sql,array $args=[]): array { $q=$db->prepare($sql); $q->execute($args); return $q->fetchAll(); }
function image_url(?string $s): bool { return is_string($s) && preg_match('~^/uploads/[a-f0-9]{32}\\.webp$~D',$s)===1; }
function cards(array $articles): void {
    if (!$articles) { echo '<p class="empty">Публикаций пока нет.</p>'; return; }
    echo '<div class="cards">';
    foreach($articles as $a){
        echo '<article class="card">';
        if(image_url($a['cover'])) echo '<a href="'.h(url('article',$a['slug'])).'"><img loading="lazy" src="'.h($a['cover']).'" alt="'.h($a['title']).'"></a>';
        echo '<div class="card-text">';
        if ($a['rubric_slug']!==null) echo '<a class="rubric" href="'.h(url('rubric',$a['rubric_slug'])).'">'.h($a['rubric_title']).'</a>';
        echo '<h2><a href="'.h(url('article',$a['slug'])).'">'.h($a['title']!==''?$a['title']:'Без заголовка').'</a></h2>';
        if ($a['lead']!=='') echo '<p>'.h($a['lead']).'</p>';
        echo '<small>';
        if ($a['author_slug']!==null) echo '<a href="'.h(url('author',$a['author_slug'])).'">'.h($a['author_name']).'</a> · ';
        echo h(substr($a['date'],0,10)).'</small></div></article>';
    }
    echo '</div>';
}
function news_list(array $news,bool $archive=false): void {
    if (!$news) { echo '<p class="empty">Новостей пока нет.</p>'; return; }
    echo '<div class="news-list">';
    foreach($news as $n) {
        $dt=new DateTimeImmutable($n['date'],new DateTimeZone('UTC'));
        $dt=$dt->setTimezone(new DateTimeZone('Europe/Moscow'));
        echo '<article class="news-item"><time datetime="'.h($dt->format(DATE_ATOM)).'">'.h($dt->format($archive?'d.m.Y · H:i':'d.m · H:i')).'</time><h3><a href="'.h(url('article',$n['slug'])).'">'.h($n['title']!==''?$n['title']:'Без заголовка').'</a></h3></article>';
    }
    echo '</div>';
}
try {
    $db=db();
    $rubrics=rows($db,'SELECT * FROM rubrics ORDER BY sort_order,id');
    $base="SELECT a.*, r.title rubric_title,r.slug rubric_slug,u.name author_name,u.slug author_slug FROM articles a LEFT JOIN rubrics r ON r.id=a.rub_id LEFT JOIN authors u ON u.id=a.author_id WHERE a.status='published' AND a.`date`<=UTC_TIMESTAMP()";
    $kind='home'; $slug=''; $entry=null; $articles=[]; $news=[]; $feed=($_GET['feed']??'')==='news'?'news':'articles'; $title='Русь'; $lead='Децентрализованная автономная организация Русь';
    foreach(['page','article','rubric','author'] as $k) if(isset($_GET[$k])) { $kind=$k; $slug=is_string($_GET[$k])?$_GET[$k]:''; break; }
    if ($kind==='page') {
        if($slug==='join'){$entry=join_page();$title=$entry['title'];$lead='Децентрализованная автономная организация Русь';}
        elseif($slug==='news'){
            $page=filter_var($_GET['p']??'1',FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>intdiv(PHP_INT_MAX-40,40)]]);
            if($page!==false){
                $offset=($page-1)*40;
                $news=rows($db,$base." AND a.kind='news' ORDER BY a.`date` DESC,a.id DESC LIMIT 41 OFFSET ".$offset);
                if($page===1||$news){
                    $title='Все новости';$lead='Хронологическая лента новостей портала Русь.';
                    $entry=['title'=>$title,'news_page'=>$page,'has_next'=>count($news)>40];
                    $news=array_slice($news,0,40);
                }
            }
        }
    } elseif ($kind==='article') {
        $entry=rows($db,$base.' AND a.slug=?',[$slug])[0]??null;
        if($entry){$title=$entry['title']!==''?$entry['title']:'Русь';$lead=$entry['lead'];}
    } elseif ($kind==='rubric'||$kind==='author') {
        $table=$kind==='rubric'?'rubrics':'authors';
        $entry=rows($db,'SELECT * FROM '.$table.' WHERE slug=?',[$slug])[0]??null;
        if($entry){$title=$entry[$kind==='rubric'?'title':'name'];$lead=$entry[$kind==='rubric'?'description':'bio']??'';}
        if($entry){
            if($kind==='rubric'){
                $articles=rows($db,$base." AND a.rub_id=? AND a.kind='article' ORDER BY a.`date` DESC,a.id DESC LIMIT 50",[$entry['id']]);
                $news=rows($db,$base." AND a.rub_id=? AND a.kind='news' ORDER BY a.`date` DESC,a.id DESC LIMIT 50",[$entry['id']]);
            }else $articles=rows($db,$base.' AND a.author_id=? ORDER BY a.`date` DESC,a.id DESC LIMIT 50',[$entry['id']]);
        }
    } else {
        $articles=rows($db,$base." AND a.kind='article' ORDER BY a.`date` DESC,a.id DESC LIMIT 24");
        $news=rows($db,$base." AND a.kind='news' ORDER BY a.`date` DESC,a.id DESC LIMIT 40");
    }
    if($kind!=='home'&&!$entry){
        if(is_file(__DIR__.'/404.php')){require __DIR__.'/404.php';exit;}
        http_response_code(404);$title='Страница не найдена';$lead='';
    }
} catch(Throwable $e){http_response_code(503);exit('Портал временно недоступен.');}
$seo=seo_metadata(seo_origin(),$kind,$slug,$entry,$title,$lead);
if($kind!=='home'&&!$entry)header('X-Robots-Tag: noindex, nofollow');
$reader=null;
if(is_file(__DIR__.'/admin/lib.php')){
    try{$reader=reader_current();if(session_status()===PHP_SESSION_ACTIVE)session_write_close();if($reader)header('Cache-Control: private, no-store');}
    catch(Throwable $e){if(session_status()===PHP_SESSION_ACTIVE)session_write_close();error_log('Reader session unavailable: '.get_class($e));}
}
$readerNext=reader_return($_SERVER['REQUEST_URI']??'/');
$analyticsPage=($kind==='home'?'home':($kind==='page'&&$slug==='join'&&$entry?'join':($entry&&in_array($kind,['article','rubric','author'],true)?$kind.':'.(int)$entry['id']:'')));
?><!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?=h($seo['title'])?></title><meta name="description" content="<?=h($seo['description'])?>"><meta property="og:title" content="<?=h($seo['title'])?>"><meta property="og:description" content="<?=h($seo['description'])?>"><meta property="og:site_name" content="Русь"><meta property="og:type" content="<?=$kind==='article'&&$entry?'article':'website'?>"><?php if($seo['canonical']&&is_file(__DIR__.'/admin/lib.php')):?><link rel="canonical" href="<?=h($seo['canonical'])?>"><meta property="og:url" content="<?=h($seo['canonical'])?>"><?php if($seo['image']):?><meta property="og:image" content="<?=h($seo['image'])?>"><?php endif;?><?php if($seo['schema']):?><script type="application/ld+json"><?=seo_json($seo['schema'])?></script><?php endif;?><?php endif;?><link rel="icon" type="image/svg+xml" href="rus-favicon.svg?v=4"><link rel="stylesheet" href="style.css?v=<?=h(substr(hash_file('sha256',__DIR__.'/style.css'),0,16))?>"><link rel="stylesheet" href="header.css?v=<?=h(substr(hash_file('sha256',__DIR__.'/header.css'),0,16))?>"><link rel="stylesheet" href="reader-auth.css?v=1"><?php if($analyticsPage!==''&&is_file(__DIR__.'/admin/lib.php')):?><script defer src="/analytics.js?v=2" data-page="<?=h($analyticsPage)?>"></script><?php endif;?><script defer src="radio-status.js?v=<?=h(substr(hash_file('sha256',__DIR__.'/radio-status.js'),0,16))?>"></script></head><body>
<header class="portal-header"><div class="wrap head portal-head"><a class="brand" href="./"><img src="rus-logo.svg?v=4" alt="Русь" width="172" height="52"></a><nav class="head-rubrics" aria-label="Рубрики"><?php foreach($rubrics as $r): if($r['parent_id']===null):?><a href="<?=h(url('rubric',$r['slug']))?>"><?=h($r['title'])?></a><?php endif; endforeach;?></nav><a class="core-link" href="?page=join">Вступить в ДАО</a><?php if(is_file(__DIR__.'/admin/lib.php')):?><a class="reader-link" href="<?=h(READER_ORIGIN.($reader?'/auth/profile.php':'/auth/start.php?next='.rawurlencode($readerNext)))?>" title="<?=h($reader?$reader['name']:'Войти через Telegram')?>"><?=h($reader?$reader['name']:'Войти')?></a><?php endif;?></div><a class="radio-link" href="/radio.html" target="_blank" rel="noopener" aria-label="Радио Русь (в новой вкладке)" title="Радио Русь" data-radio-link><span class="radio-mark" aria-hidden="true"><svg viewBox="0 0 48 48" fill="none" xmlns="http://www.w3.org/2000/svg"><g stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M7 6a18 18 0 0 0 0 24M11 10a12 12 0 0 0 0 16M41 6a18 18 0 0 1 0 24M37 10a12 12 0 0 1 0 16"/><path d="m19 25-6 19m16-19 6 19M13 44h22M17 34l14 7m0-7-14 7M19 30h10"/></g><g transform="translate(11 1) scale(1.65)"><path transform="matrix(0.01831502 0 0 0.01831502 1.01648352 -0.18315018)" fill="currentColor" d="M 406 11 C 361 8 328 19 302 47 C 282 68 273 97 271 131 C 269 158 273 186 251 203 C 240 211 228 212 211 212 L 132 212 C 76 212 30 256 30 315 L 30 669 Q 30 676 39 674 C 101 653 160 615 196 566 C 224 529 232 490 232 433 C 232 412 242 403 251 404 C 265 405 268 416 268 438 C 276 553 245 632 148 725 C 201 788 271 827 355 828 C 439 829 509 790 560 727 C 564 723 549 712 536 698 C 463 620 437 538 442 440 C 443 417 449 404 460 404 C 474 403 479 416 479 436 C 480 503 493 541 523 578 C 562 624 624 660 672 674 Q 678 676 678 668 L 678 315 C 678 258 630 212 573 212 L 495 212 C 464 213 446 192 446 170 C 445 144 457 124 476 114 C 494 104 515 110 531 123 Q 538 113 535 100 C 532 74 511 54 480 51 C 461 23 437 13 406 11 Z"/></g></svg></span><span class="radio-copy"><span class="radio-name">Радио<span class="radio-full-name"> Русь</span></span><span class="radio-status" data-radio-status><span class="radio-dot"></span><span data-radio-state>Подключение…</span></span><span class="radio-current" data-radio-current hidden></span></span><span class="radio-play" aria-hidden="true">▶</span></a></header>
<main class="wrap">
<?php if($kind==='home'):?>
<nav class="feed-switch" aria-label="Поток публикаций"><a href="?feed=articles"<?=$feed==='articles'?' aria-current="page"':''?>>Статьи</a><a href="?feed=news"<?=$feed==='news'?' aria-current="page"':''?>>Новости</a></nav>
<div class="home-feeds" data-feed="<?=h($feed)?>">
<section class="article-feed" aria-labelledby="articles-heading"><h1 class="feed-heading" id="articles-heading">Статьи</h1><?php cards($articles);?></section>
<section class="news-feed" aria-labelledby="news-heading"><h2 class="feed-heading" id="news-heading">Новости</h2><?php news_list($news);?><p><a href="?page=news">Все новости →</a></p></section>
</div>
<?php elseif(!$entry):?><h1>Страница не найдена</h1><a href="./">На главную</a>
<?php elseif($kind==='page'&&$slug==='news'):?>
<section class="reading"><h1><?=h($title)?></h1><?php if($entry['news_page']>1):?><p>Страница <?=$entry['news_page']?></p><?php endif;?><?php news_list($news,true);?>
<nav aria-label="Страницы новостей" class="subrubrics">
<?php if($entry['news_page']>1):?><a href="<?=h('?page=news'.($entry['news_page']>2?'&p='.($entry['news_page']-1):''))?>">← Новее</a><?php endif;?>
<?php if($entry['has_next']):?><a href="<?=h('?page=news&p='.($entry['news_page']+1))?>">Раньше →</a><?php endif;?>
</nav></section>
<?php elseif($kind==='page'):?><article class="reading"><h1><?=h($entry['title'])?></h1><div class="article-body"><?=join_page_html($entry['body'])?></div></article>
<?php elseif($kind==='article'):?>
<article class="reading"><?php if($entry['rubric_slug']!==null):?><a class="rubric" href="<?=h(url('rubric',$entry['rubric_slug']))?>"><?=h($entry['rubric_title'])?></a><?php endif;?><?php if($entry['title']!==''):?><h1><?=h($entry['title'])?></h1><?php endif;?><?php if($entry['lead']!==''):?><p class="lead"><?=h($entry['lead'])?></p><?php endif;?><p class="byline"><?php if($entry['author_slug']!==null):?><a href="<?=h(url('author',$entry['author_slug']))?>"><?=h($entry['author_name'])?></a> · <?php endif;?><?=h(substr($entry['date'],0,10))?></p><?php if((int)($entry['show_cover']??1)===1 && image_url($entry['cover'])):?><img class="cover" src="<?=h($entry['cover'])?>" alt="<?=h($entry['title'])?>"><?php endif;?><div class="article-body"><?=clean_html($entry['content'])?></div></article>
<?php else:?><h1><?=h($title)?></h1><p class="lead"><?=$kind==='rubric'?nl2br(h($lead),false):h($lead)?></p><?php if($kind==='author'&&image_url($entry['avatar'])):?><img class="avatar" src="<?=h($entry['avatar'])?>" alt="<?=h($entry['name'])?>"><?php endif;?><?php if($kind==='rubric'):?><nav class="subrubrics"><?php foreach($rubrics as $r): if((int)$r['parent_id']===(int)$entry['id']):?><a href="<?=h(url('rubric',$r['slug']))?>"><?=h($r['title'])?></a><?php endif; endforeach;?></nav><?=rubric_links_html($entry)?>
<nav class="feed-switch" aria-label="Поток публикаций"><a href="<?=h(url('rubric',$slug).'&feed=articles')?>"<?=$feed==='articles'?' aria-current="page"':''?>>Статьи</a><a href="<?=h(url('rubric',$slug).'&feed=news')?>"<?=$feed==='news'?' aria-current="page"':''?>>Новости</a></nav>
<div class="home-feeds" data-feed="<?=h($feed)?>">
<section class="article-feed" aria-labelledby="articles-heading"><h2 class="feed-heading" id="articles-heading">Статьи</h2><?php cards($articles);?></section>
<section class="news-feed" aria-labelledby="news-heading"><h2 class="feed-heading" id="news-heading">Новости</h2><?php news_list($news);?></section>
</div>
<?php else: cards($articles);endif;endif;?>
</main><footer><div class="wrap footer-inner"><a href="./"><img src="rus-logo.svg?v=4" alt="Русь"></a><span>Децентрализованная автономная организация Русь</span></div></footer></body></html>
