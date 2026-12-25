<?php
declare(strict_types=1);

function indexnow_articles(string $xml,string $origin): array {
    $sitemap=@simplexml_load_string($xml,'SimpleXMLElement',LIBXML_NONET);
    if($sitemap===false||$sitemap->getName()!=='urlset'){
        throw new RuntimeException('Invalid sitemap');
    }
    $articles=[];
    $prefix=$origin.'/?article=';
    foreach($sitemap->url as $entry){
        $url=(string)$entry->loc;
        if(str_starts_with($url,$prefix)){
            $articles[$url]=(string)$entry->lastmod;
        }
    }
    return $articles;
}

function indexnow_changes(array $previous,array $current): array {
    $changes=[];
    foreach($current as $url=>$lastmod){
        if(!array_key_exists($url,$previous)||$previous[$url]!==$lastmod){
            $changes[$url]=array_key_exists($url,$previous)?'updated':'published';
        }
    }
    foreach(array_diff_key($previous,$current) as $url=>$lastmod){
        $changes[$url]='removed';
    }
    return $changes;
}

function indexnow_refresh(string $root,string $origin,string $xml,string|false $previousSitemap): void {
    $keyPath=PRIVATE_DIR.'/indexnow-key.txt';
    if(!is_file($keyPath))return;
    $key=trim((string)@file_get_contents($keyPath));
    if(!preg_match('/\A[A-Za-z0-9-]{8,128}\z/',$key)){
        throw new RuntimeException('Invalid verification key');
    }
    seo_write($root.'/'.$key.'.txt',$key);
    $host=parse_url($origin,PHP_URL_HOST);
    $statePath=PRIVATE_DIR.'/indexnow-'.$host.'.json';
    $current=indexnow_articles($xml,$origin);
    if(is_file($statePath)){
        $previous=json_decode((string)file_get_contents($statePath),true,32,JSON_THROW_ON_ERROR);
        if(!is_array($previous))throw new RuntimeException('Invalid submission state');
    }else{
        // Existing pages are the baseline on first activation.
        $previous=$previousSitemap===false?$current:indexnow_articles($previousSitemap,$origin);
        seo_write($statePath,json_encode($previous,JSON_THROW_ON_ERROR),0600);
    }
    $changes=array_slice(indexnow_changes($previous,$current),0,10000,true);
    if(!$changes)return;

    $request=curl_init('https://yandex.com/indexnow');
    curl_setopt_array($request,[
        CURLOPT_POST=>true,
        CURLOPT_HTTPHEADER=>['Content-Type: application/json; charset=utf-8'],
        CURLOPT_POSTFIELDS=>json_encode(['host'=>$host,'key'=>$key,'urlList'=>array_keys($changes)],JSON_THROW_ON_ERROR),
        CURLOPT_RETURNTRANSFER=>true,
        CURLOPT_CONNECTTIMEOUT=>2,
        CURLOPT_TIMEOUT=>5,
    ]);
    $response=curl_exec($request);
    $status=(int)curl_getinfo($request,CURLINFO_RESPONSE_CODE);
    $transportError=curl_errno($request);
    $accepted=$response!==false&&in_array($status,[200,202],true);
    foreach($changes as $url=>$event){
        error_log('[IndexNow] '.seo_json([
            'event'=>$event,'url'=>$url,'http_status'=>$status,'curl_errno'=>$transportError,
            'result'=>$accepted?($status===202?'key_validation_pending':'accepted'):'failed',
        ]));
        if($accepted){
            if($event==='removed')unset($previous[$url]);
            else $previous[$url]=$current[$url];
        }
    }
    if($accepted)seo_write($statePath,json_encode($previous,JSON_THROW_ON_ERROR),0600);
}
