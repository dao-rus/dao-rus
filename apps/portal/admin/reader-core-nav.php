<?php
declare(strict_types=1);
// Shared internal DAO navigation. Enable routes only after their functions are deployed.
function reader_core_nav(string $current): string {
    $items=[
        'profile'=>['Профиль','/auth/profile.php'],
        'network'=>['Сеть','/auth/network.php'],
        'cells'=>['Соты','/auth/network.php?view=cells'],
        'exchange'=>['Обмен','/auth/exchange.php'],
        'code'=>['Кодекс','/auth/code.php'],
        'veche'=>['Вече',null],
    ];
    $out='<nav class="reader-core-nav" aria-label="Разделы ДАО">';
    foreach($items as $key=>[$label,$href]){
        if($href===null)$out.='<span class="reader-core-disabled" aria-disabled="true" title="В разработке">'.h($label).'</span>';
        else $out.='<a href="'.h($href).'"'.($key===$current?' aria-current="page"':'').'>'.h($label).'</a>';
    }
    return $out.'</nav>';
}
