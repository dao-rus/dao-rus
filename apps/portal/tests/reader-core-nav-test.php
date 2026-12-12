<?php
declare(strict_types=1);
require __DIR__.'/../admin/lib.php';
require __DIR__.'/../admin/reader-core-nav.php';
$nav=reader_core_nav('profile');
if(substr_count($nav,'aria-current="page"')!==1||!str_contains($nav,'href="/auth/profile.php" aria-current="page"')||substr_count($nav,'aria-disabled="true"')!==5||substr_count($nav,'<a ')!==1)throw new RuntimeException('Navigation state invalid');
foreach(['Профиль','Сеть','Соты','Обмен','Кодекс','Вече'] as $label)if(!str_contains($nav,$label))throw new RuntimeException('Missing navigation item');
if(str_contains(reader_core_nav('network'),'aria-current="page"'))throw new RuntimeException('Inactive route marked active');
echo "READER_CORE_NAV_TEST_OK\n";
