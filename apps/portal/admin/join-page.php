<?php
declare(strict_types=1);
// Fixed editorial page; content is stored outside webroot.
function join_page_path(): string { return PRIVATE_DIR.'/join-page.json'; }
function join_page(?string $path=null): array {
    $path??=join_page_path();
    if(!is_file($path))return ['title'=>'Вступить в ДАО','body'=>''];
    $data=json_decode((string)file_get_contents($path),true,32,JSON_THROW_ON_ERROR);
    if(!is_array($data)||!is_string($data['title']??null)||!is_string($data['body']??null))throw new RuntimeException('Invalid join page');
    return $data;
}
function save_join_page(array $input,?string $path=null): void {
    $path??=join_page_path();
    $data=[];
    foreach(['title'=>255,'body'=>50000] as $k=>$max){
        $v=$input[$k]??null;
        if(!is_string($v)||!mb_check_encoding($v,'UTF-8')||mb_strlen($v)>$max)throw new InvalidArgumentException('Некорректный текст или превышена допустимая длина.');
        $data[$k]=trim(str_replace(["\r\n","\r"],"\n",$v));
    }
    if($data['title']==='')throw new InvalidArgumentException('Введите заголовок.');
    $json=json_encode($data,JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR)."\n";
    $tmp=tempnam(dirname($path),'.join-');
    if($tmp===false)throw new RuntimeException('Cannot create page file');
    try{
        if(!chmod($tmp,0600)||file_put_contents($tmp,$json)!==strlen($json)||!rename($tmp,$path))throw new RuntimeException('Cannot save page');
    }finally{if(is_file($tmp))unlink($tmp);}
}
function join_page_html(string $body): string {
    $html='';
    foreach(preg_split('/\n[ \t]*\n+/u',trim($body)) as $p){
        if($p==='')continue;
        if(preg_match('/^## ([^\n]+)$/u',$p,$m))$html.='<h2>'.h($m[1]).'</h2>';
        else $html.='<p>'.nl2br(h($p),false).'</p>';
    }
    return clean_html($html);
}
