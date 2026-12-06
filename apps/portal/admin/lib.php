<?php
declare(strict_types=1);
define('PRIVATE_DIR', getenv('PORTAL_PRIVATE_DIR') ?: dirname(__DIR__, 3).'/private/rus-portal');

function db(): PDO {
    $c = require PRIVATE_DIR.'/config.php';
    $db = new PDO('mysql:host='.$c['host'].';dbname='.$c['database'].';charset=utf8mb4',
        $c['username'], $c['password'], [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false]);
    $db->exec("SET time_zone = '+00:00'");
    return $db;
}
function h(mixed $v): string { return htmlspecialchars((string)$v, ENT_QUOTES|ENT_SUBSTITUTE, 'UTF-8'); }
function slugify(string $text): string {
    $text = mb_strtolower(trim($text));
    $text = strtr($text, array_combine(preg_split('//u','абвгдеёжзийклмнопрстуфхцчшщъыьэюя',-1,PREG_SPLIT_NO_EMPTY), explode(' ','a b v g d e yo zh z i y k l m n o p r s t u f kh ts ch sh shch - y - e yu ya')));
    return trim(preg_replace('/[^a-z0-9]+/','-',$text),'-');
}
function clean_html(string $html): string {
    $doc = new DOMDocument('1.0','UTF-8');
    $old = libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="UTF-8"><html><body>'.$html.'</body></html>', LIBXML_NONET);
    libxml_clear_errors(); libxml_use_internal_errors($old);
    $body = $doc->getElementsByTagName('body')->item(0);
    $allowed = ['p','br','div','h2','h3','h4','strong','b','em','i','u','s','ul','ol','li','blockquote','a','img','hr','pre','code','figure','figcaption'];
    $drop = ['script','style','iframe','object','embed','svg','math','template','form'];
    $walk = function(DOMNode $node) use (&$walk,$allowed,$drop) {
        foreach (iterator_to_array($node->childNodes) as $child) {
            if ($child instanceof DOMText) continue;
            if (!($child instanceof DOMElement)) { $node->removeChild($child); continue; }
            $tag = strtolower($child->tagName);
            if (in_array($tag,$drop,true)) { $node->removeChild($child); continue; }
            $walk($child);
            if (!in_array($tag,$allowed,true)) {
                while ($child->firstChild) $node->insertBefore($child->firstChild,$child);
                $node->removeChild($child); continue;
            }
            foreach (iterator_to_array($child->attributes) as $attr) {
                $n=$attr->name; $v=trim($attr->value);
                $keep=($tag==='a' && $n==='href' && preg_match('~^(https?://|/[^/])~i',$v) && !preg_match('/[\\x00-\\x20\\\\]/',$v))
                    || ($tag==='img' && $n==='src' && preg_match('~^/uploads/[a-f0-9]{32}\\.webp$~D',$v))
                    || ($tag==='img' && $n==='alt')
                    || ($tag==='figure' && $n==='data-width' && in_array($v,['25','50','75','100'],true))
                    || ($tag==='figure' && $n==='data-align' && in_array($v,['left','center','right'],true));
                if (!$keep) $child->removeAttribute($n);
            }
            if ($tag==='img' && !$child->hasAttribute('src')) $node->removeChild($child);
        }
    };
    $walk($body);
    // Linkify text only after sanitization; never modify existing links or code.
    $linkify = function(DOMNode $node) use (&$linkify,$doc) {
        foreach (iterator_to_array($node->childNodes) as $child) {
            if ($child instanceof DOMElement) {
                if (!in_array(strtolower($child->tagName),['a','pre','code'],true)) $linkify($child);
                continue;
            }
            if (!($child instanceof DOMText)) continue;
            $text=$child->nodeValue;
            $pattern='~\\[([^\\]\\r\\n]+)\\]\\((https?://[^\\s<>"\\x27()\\\\]+)\\)|(https?://[^\\s<>"\\x27\\\\]+)~iu';
            if (!preg_match_all($pattern,$text,$matches,PREG_SET_ORDER|PREG_OFFSET_CAPTURE|PREG_UNMATCHED_AS_NULL)) continue;
            $pos=0;
            foreach ($matches as $m) {
                [$raw,$start]=$m[0];
                $markdown=$m[1][0]!==null;
                $href=$markdown?$m[2][0]:$m[3][0];
                $tail='';
                if (!$markdown) {
                    $trimmed=rtrim($href,'.,;:!?');
                    while (str_ends_with($trimmed,')') && substr_count($trimmed,')')>substr_count($trimmed,'(')) $trimmed=substr($trimmed,0,-1);
                    $tail=substr($href,strlen($trimmed)); $href=$trimmed;
                }
                if (!preg_match('~^https?://[^/\\s?#]+~iu',$href) || preg_match('/[\x00-\x20\\\\]/',$href) || !parse_url($href,PHP_URL_HOST)) continue;
                $node->insertBefore($doc->createTextNode(substr($text,$pos,$start-$pos)),$child);
                $a=$doc->createElement('a'); $a->setAttribute('href',$href);
                $a->appendChild($doc->createTextNode($markdown?$m[1][0]:$href));
                $node->insertBefore($a,$child);
                if ($tail!=='') $node->insertBefore($doc->createTextNode($tail),$child);
                $pos=$start+strlen($raw);
            }
            if ($pos>0) {
                $node->insertBefore($doc->createTextNode(substr($text,$pos)),$child);
                $node->removeChild($child);
            }
        }
    };
    $linkify($body);
    $out=''; foreach ($body->childNodes as $child) $out.=$doc->saveHTML($child);
    return $out;
}
function csrf(): string { return $_SESSION['csrf'] ??= bin2hex(random_bytes(32)); }
function check_csrf(): void {
    if (!is_string($_POST['csrf']??null) || !hash_equals(csrf(),$_POST['csrf'])) { http_response_code(403); exit('Недействительный запрос.'); }
}
function parent_ok(PDO $db, int $id, ?int $parent): bool {
    $seen=[$id=>true];
    while ($parent!==null) {
        if (isset($seen[$parent])) return false;
        $seen[$parent]=true;
        $q=$db->prepare('SELECT parent_id FROM rubrics WHERE id=?'); $q->execute([$parent]); $r=$q->fetch();
        if (!$r) return false;
        $parent=$r['parent_id']===null?null:(int)$r['parent_id'];
    }
    return true;
}

// Restore submitted fields after a failed save, including explicitly empty values.
function restore_submitted(array $row,array $fields,array $post,bool $article): array {
    foreach($fields as $field) if(isset($post[$field])&&is_string($post[$field])) $row[$field]=$post[$field];
    if($article)$row['show_cover']=isset($post['show_cover'])?1:0;
    return $row;
}
