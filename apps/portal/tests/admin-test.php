<?php
declare(strict_types=1);
require __DIR__.'/../admin/lib.php';
function expect(bool $ok,string $label): void {
    if (!$ok) { fwrite(STDERR,"FAIL: ".$label.PHP_EOL); exit(1); }
    echo "PASS: ".$label.PHP_EOL;
}
expect(slugify('Вече Руси')==='veche-rusi','Cyrillic slug');
expect(slugify('Ёж, щука и хлеб')==='yozh-shchuka-i-khleb','Transliteration');
$html=clean_html('<p onclick="alert(1)">Привет <strong>Русь</strong><script>alert(1)</script><a href="javascript:alert(1)">x</a><img src="https://evil.example/x"><svg><script>alert(1)</script></svg></p>');
expect(str_contains($html,'Привет')&&str_contains($html,'<strong>Русь</strong>'),'Unicode and formatting');
expect(!preg_match('/onclick|script|javascript|evil\\.example|<svg/i',$html),'Unsafe markup removed');
expect(clean_html('<p><a href="https://example.org">Link</a></p>')==='<p><a href="https://example.org">Link</a></p>','Allowed link');
expect(str_contains(clean_html('<img src="/uploads/0123456789abcdef0123456789abcdef.webp" alt="Русь">'),'alt="Русь"'),'Local image');
expect(trim(clean_html(''))==='','Empty document');
expect(clean_html('<p>[Source](https://example.org/a?x=1&amp;y=2)</p>')==='<p><a href="https://example.org/a?x=1&amp;y=2">Source</a></p>','Markdown link');
expect(clean_html('<p>See https://example.org/test.</p>')==='<p>See <a href="https://example.org/test">https://example.org/test</a>.</p>','Plain URL and punctuation');
expect(clean_html('<p><a href="https://example.org">https://example.org</a> <code>https://example.org</code></p>')==='<p><a href="https://example.org">https://example.org</a> <code>https://example.org</code></p>','No nested or code links');
expect(!str_contains(clean_html('<p>[bad](javascript:alert(1))</p>'),'<a '),'Unsafe Markdown not linked');
$linked=clean_html('<p>[Source](https://example.org) https://example.org/path</p>');
expect(clean_html($linked)===$linked,'Link conversion idempotent');
echo "ADMIN_TEST_OK\n";
