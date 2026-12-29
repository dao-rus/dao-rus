<?php
declare(strict_types=1);
// Only explicitly activated HTTPS origins are permitted; do not trust Host headers.
function seo_origin(): string {
    $path=PRIVATE_DIR.'/seo-origin.txt';
    if(!is_file($path))return 'https://dao.h1n.ru';
    $origin=trim((string)file_get_contents($path));
    if(!in_array($origin,['https://dao.h1n.ru','https://daorus.org'],true))throw new RuntimeException('Invalid SEO origin');
    return $origin;
}
function seo_url(string $origin,string $kind='home',string $slug=''): string {
    if($kind==='home')return $origin.'/';
    if(!in_array($kind,['page','article','rubric','author'],true))throw new InvalidArgumentException('Invalid SEO route');
    return $origin.'/?'.http_build_query([$kind=>$slug],'','&',PHP_QUERY_RFC3986);
}
function seo_text(?string $value,int $limit=240): string {
    $plain=html_entity_decode(strip_tags($value??''),ENT_QUOTES|ENT_HTML5,'UTF-8');
    $plain=trim((string)preg_replace('/\s+/u',' ',$plain));
    return mb_strlen($plain)>$limit?mb_substr($plain,0,$limit-1).'…':$plain;
}
function seo_datetime(?string $value): ?string {
    if(!$value)return null;
    $d=DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$value,new DateTimeZone('UTC'));
    return $d?$d->format(DATE_ATOM):null;
}
function seo_metadata(string $origin,string $kind,string $slug,?array $entry,string $title,string $lead): array {
    $m=['title'=>$title,'description'=>seo_text($lead),'canonical'=>null,'schema'=>null,'image'=>null];
    if($kind==='home'){
        $m['title']='Русь — ДАО, народовластие и прямая демократия';
        $m['description']='Информационный портал ДАО Русь: народовластие, прямая демократия, децентрализованные автономные организации, Кодекс, идентичность Руси и совместные проекты.';
        $m['canonical']=seo_url($origin);
        $m['schema']=['@context'=>'https://schema.org','@type'=>'WebSite','name'=>'Русь','url'=>$m['canonical'],'description'=>$m['description'],'inLanguage'=>'ru'];
        return $m;
    }
    if(!$entry)return $m;
    $m['canonical']=seo_url($origin,$kind,$slug);
    if($kind==='page'&&$slug==='news'){
        $page=(int)$entry['news_page'];
        if($page>1)$m['canonical'].='&p='.$page;
        $m['title']='Все новости'.($page>1?' — страница '.$page:'').' — Русь';
        $m['description']='Хронологическая лента новостей портала Русь.'.($page>1?' Страница '.$page.'.':'');
        return $m;
    }
    if($kind==='article'){
        $headline=seo_text($entry['title']??'',255);
        $m['title']=($headline!==''?$headline:'Материал').' — Русь';
        $m['description']=seo_text(($entry['lead']??'')!==''?$entry['lead']:($entry['content']??''));
        if($m['description']==='')$m['description']=$headline;
        if(preg_match('~^/uploads/[a-f0-9]{32}\.webp$~D',(string)($entry['cover']??'')))$m['image']=$origin.$entry['cover'];
        if($headline!==''){
            $data=['@context'=>'https://schema.org','@type'=>($entry['kind']??'')==='news'?'NewsArticle':'Article',
                'headline'=>$headline,'description'=>$m['description'],'url'=>$m['canonical'],'mainEntityOfPage'=>['@type'=>'WebPage','@id'=>$m['canonical']],
                'inLanguage'=>'ru','publisher'=>['@type'=>'Organization','name'=>'Русь','url'=>$origin.'/','logo'=>['@type'=>'ImageObject','url'=>$origin.'/rus-logo.svg']]];
            if($date=seo_datetime($entry['date']??null))$data['datePublished']=$date;
            if($date=seo_datetime($entry['updated_at']??null))$data['dateModified']=max($date,$data['datePublished']??$date);
            if(!empty($entry['author_name'])){
                $data['author']=['@type'=>'Person','name'=>$entry['author_name']];
                if(!empty($entry['author_slug']))$data['author']['url']=seo_url($origin,'author',$entry['author_slug']);
            }
            if($m['image'])$data['image']=[$m['image']];
            $m['schema']=$data;
        }
    }else{
        $m['title']=seo_text($title,255).' — Русь';
        if($kind==='page')$m['description']=seo_text($entry['body']??'')?:'Как вступить в ДАО Русь.';
        if($m['description']==='')$m['description']=($kind==='rubric'?'Материалы рубрики «':'Публикации автора «').seo_text($title,160).'» на портале Русь.';
    }
    return $m;
}
function seo_json(array $data): string {
    return json_encode($data,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_THROW_ON_ERROR);
}
function seo_robots(string $origin): string {
    return "User-agent: *\nDisallow: /admin/\nDisallow: /portal-preview/\nDisallow: /publish-api.php\nDisallow: /api.php\nDisallow: /webhook.php\n\nSitemap: ".$origin."/sitemap.xml\n";
}
function seo_sitemap(PDO $db,string $origin): string {
    $x=new XMLWriter();$x->openMemory();$x->startDocument('1.0','UTF-8');
    $x->startElement('urlset');$x->writeAttribute('xmlns','http://www.sitemaps.org/schemas/sitemap/0.9');
    $count=0;
    $add=function(string $url,?string $date=null)use($x,&$count):void{
        if(++$count>50000)throw new RuntimeException('Sitemap limit reached; split into multiple files');
        $x->startElement('url');$x->writeElement('loc',$url);if($date)$x->writeElement('lastmod',$date);$x->endElement();
    };
    $add(seo_url($origin));
    $add(seo_url($origin,'page','join'));
    $add(seo_url($origin,'page','news'));
    foreach(['rubric'=>'rubrics','author'=>'authors'] as $kind=>$table){
        foreach($db->query('SELECT slug FROM '.$table.' ORDER BY id') as $row)$add(seo_url($origin,$kind,$row['slug']));
    }
    foreach($db->query("SELECT slug,GREATEST(date,updated_at) lastmod FROM articles WHERE status='published' AND date<=UTC_TIMESTAMP() ORDER BY date DESC,id DESC") as $row)$add(seo_url($origin,'article',$row['slug']),seo_datetime($row['lastmod']));
    $x->endElement();$x->endDocument();$xml=$x->outputMemory();
    if(strlen($xml)>50*1024*1024)throw new RuntimeException('Sitemap too large');
    return $xml;
}
