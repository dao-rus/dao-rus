<?php
declare(strict_types=1);
require __DIR__.'/../admin/lib.php';
require __DIR__.'/../admin/rubric-links.php';
function expect(bool $ok):void{if(!$ok)throw new RuntimeException('Rubric links test failed');}
expect(rubric_links_parse('')===[]);
expect(rubric_links_parse("Author | https://author.today/u/example\nWriter | https://example.org/a?x=1&y=2") === [['Author','https://author.today/u/example'],['Writer','https://example.org/a?x=1&y=2']]);
foreach(['Bad | javascript:alert(1)','Bad | https://user:pass@example.org','Bad | https://example.org/a b','No separator'] as $bad){
    $caught=false;try{rubric_links_parse($bad);}catch(InvalidArgumentException $e){$caught=true;}expect($caught);
}
$html=rubric_links_html(['link_block_title'=>'<script>','link_block'=>'<img> | https://author.today/u/example']);
expect(str_contains($html,'&lt;script&gt;')&&str_contains($html,'&lt;img&gt;')&&!str_contains($html,'<script>')&&str_contains($html,'rel="noopener noreferrer"'));
expect(rubric_links_html([])==='');
echo "RUBRIC_LINKS_TEST_OK\n";
