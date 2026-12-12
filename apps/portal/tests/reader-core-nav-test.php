<?php
declare(strict_types=1);
require __DIR__.'/../admin/lib.php';
require __DIR__.'/../admin/reader-core-nav.php';
$nav=reader_core_nav('profile');
if(substr_count($nav,'aria-current="page"')!==1||!str_contains($nav,'href="/auth/profile.php" aria-current="page"')||substr_count($nav,'aria-disabled="true"')!==2||substr_count($nav,'<a ')!==4)throw new RuntimeException('Navigation state invalid');
foreach(['Профиль','Сеть','Соты','Обмен','Кодекс','Вече'] as $label)if(!str_contains($nav,$label))throw new RuntimeException('Missing navigation item');
if(!str_contains(reader_core_nav('network'),'href="/auth/network.php" aria-current="page"')||!str_contains(reader_core_nav('exchange'),'href="/auth/exchange.php" aria-current="page"'))throw new RuntimeException('Wrong active navigation state');
echo "READER_CORE_NAV_TEST_OK\n";
