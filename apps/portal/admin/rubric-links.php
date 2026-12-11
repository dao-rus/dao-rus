<?php
declare(strict_types=1);
// Editorial links are deliberately independent of the private participant directory.
function rubric_links_parse(string $raw): array {
    if (!mb_check_encoding($raw,'UTF-8')||strlen($raw)>30000) throw new InvalidArgumentException('Слишком длинный список ссылок.');
    $out=[];
    foreach(preg_split('/\R/u',$raw) as $line){
        if(trim($line)==='')continue;
        $pair=explode('|',$line,2);
        $label=trim($pair[0]);$url=trim($pair[1]??'');
        if(count($pair)!==2||$label===''||mb_strlen($label)>160||strlen($url)>1500||
            !filter_var($url,FILTER_VALIDATE_URL)||strtolower((string)parse_url($url,PHP_URL_SCHEME))!=='https'||
            parse_url($url,PHP_URL_USER)!==null||parse_url($url,PHP_URL_PASS)!==null||
            preg_match('/[\x00-\x20\\\\]/',$url))throw new InvalidArgumentException('Каждая ссылка: имя или псевдоним | https://адрес. Проверьте формат.');
        $out[]=[$label,$url];
        if(count($out)>100)throw new InvalidArgumentException('Не более 100 ссылок на рубрику.');
    }
    return $out;
}
function rubric_links_validate(array $v): void {
    if(!mb_check_encoding($v['link_block_title'],'UTF-8')||mb_strlen($v['link_block_title'])>255)throw new InvalidArgumentException('Заголовок блока: до 255 символов.');
    rubric_links_parse($v['link_block']);
}
function rubric_links_html(array $rubric): string {
    $title=trim((string)($rubric['link_block_title']??''));
    try{$links=rubric_links_parse((string)($rubric['link_block']??''));}catch(InvalidArgumentException $e){return '';}
    if($title===''&&!$links)return '';
    $html='<section class="reading" aria-labelledby="rubric-links-heading"><h2 id="rubric-links-heading">'.h($title!==''?$title:'Ссылки').'</h2>';
    if(!$links)$html.='<p class="empty">Список ссылок формируется.</p>';
    else{
        $html.='<ul>';
        foreach($links as [$label,$url])$html.='<li><a href="'.h($url).'" target="_blank" rel="noopener noreferrer">'.h($label).'</a></li>';
        $html.='</ul>';
    }
    return $html.'</section>';
}
