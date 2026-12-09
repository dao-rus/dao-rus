<?php
declare(strict_types=1);
function analytics_table(string $title,array $rows,callable $label,string $metric='Просмотры'): void {
    echo '<section><h2>'.h($title).'</h2>';
    if(!$rows){echo '<p>Пока нет данных.</p></section>';return;}
    echo '<div class="table-wrap"><table><thead><tr><th>Название</th><th>'.h($metric).'</th></tr></thead><tbody>';
    foreach($rows as $r)echo '<tr><td>'.h($label($r['value'])).'</td><td>'.h($r['n']).'</td></tr>';
    echo '</tbody></table></div></section>';
}
function analytics_admin(): never {
    $period=(int)($_GET['days']??7);if(!in_array($period,[1,7,30,365],true))$period=7;
    page_top('Статистика портала');
    echo '<div class="analytics-period">';
    foreach([1=>'Сегодня',7=>'7 дней',30=>'30 дней',365=>'Год'] as $n=>$label)echo '<a class="'.($n===$period?'button':'page').'" href="?section=analytics&amp;days='.$n.'">'.h($label).'</a>';
    echo '</div>';
    try{
        $a=analytics_open();$today=analytics_day();analytics_prune($a,$today);$report=analytics_report($a,$period,$today);
        $s=$report['sum'];$g=$report['groups'];$db=db();
        $labels=['direct'=>'Прямой / неизвестный','internal'=>'Внутри сайта','telegram'=>'Telegram','search'=>'Поиск','social'=>'Социальные сети','daorus'=>'daorus.org','other'=>'Другие сайты','mobile'=>'Смартфон','tablet'=>'Планшет','desktop'=>'Компьютер','unknown'=>'Не определено'];
        echo '<p>'.h($report['start']).' — '.h($report['end']).' · московское время</p>';
        echo '<div class="analytics-metrics">';
        foreach(['visitors'=>$period===1?'Посетители (оценка)':'Сумма дневных посетителей','views'=>'Просмотры','join_views'=>'Страница вступления','entrance_clicks'=>'Клики в Приёмную'] as $k=>$label)echo '<div class="panel"><span>'.h($label).'</span><strong>'.h($s[$k]).'</strong></div>';
        echo '<div class="panel"><span>Просмотров на дневного посетителя</span><strong>'.($s['visitors']?h(number_format($s['views']/$s['visitors'],1,',',' ')):'—').'</strong></div></div>';
        echo '<h2>Динамика посещаемости</h2>';
        $daily=$report['daily'];$max=max(1,...array_map(fn($r)=>(int)$r['views'],$daily));
        echo '<div class="panel analytics-chart"><svg viewBox="0 0 640 160" role="img" aria-label="График просмотров по дням">';
        foreach([10,55,100,145] as $y)echo '<path d="M8 '.$y.' H632" stroke="#d5d3cc" fill="none"/>';
        $points=[];$n=count($daily);
        foreach($daily as $i=>$r){$x=$n===1?320:8+624*$i/($n-1);$y=145-135*(int)$r['views']/$max;$points[]=round($x,2).','.round($y,2);}
        if($n===1)echo '<circle cx="320" cy="'.h(145-135*(int)$daily[0]['views']/$max).'" r="4" fill="#192c3d"/>';
        else echo '<polyline points="'.h(implode(' ',$points)).'" fill="none" stroke="#192c3d" stroke-width="2"/>';
        echo '</svg><p>'.h($report['start']).' — '.h($report['end']).' · максимум: '.h(max(array_column($daily,'views'))).' просмотров/день</p></div>';
        echo '<details><summary>Посмотреть данные по дням</summary><div class="table-wrap"><table><tr><th>Дата</th><th>Посетители</th><th>Просмотры</th><th>Вступление</th><th>Приёмная</th></tr>';
        foreach(array_reverse($daily) as $r)echo '<tr><td>'.h($r['day']).'</td><td>'.h($r['visitors']).'</td><td>'.h($r['views']).'</td><td>'.h($r['join_views']).'</td><td>'.h($r['entrance_clicks']).'</td></tr>';
        echo '</table></div></details>';
        $name=function(string $value)use($db):string {
            if($value==='home')return 'Главная';
            if($value==='join')return 'Вступить в ДАО';
            if(!preg_match('/^(article|rubric|author):([0-9]+)$/D',$value,$m))return 'Неизвестная страница';
            $table=['article'=>'articles','rubric'=>'rubrics','author'=>'authors'][$m[1]];$field=$table==='authors'?'name':'title';
            $q=$db->prepare('SELECT '.$field.' FROM '.$table.' WHERE id=?');$q->execute([$m[2]]);
            $t=$q->fetchColumn();return is_string($t)&&$t!==''?$t:'Материал №'.$m[2];
        };
        echo '<div class="analytics-groups">';
        analytics_table('Внешние источники переходов',$g['referrer'],fn($v)=>$v==='unknown'?'Прямой / неизвестный':$v,'Переходы');
        analytics_table('Страницы входа (первые за сутки)',$g['entry'],$name,'Входы');
        analytics_table('UTM-метки (источник / канал / кампания)',$g['campaign'],fn($v)=>$v,'Переходы');
        analytics_table('Популярные материалы',$g['article'],$name);
        analytics_table('Популярные рубрики',$g['rubric'],$name);
        analytics_table('Источники переходов',$g['source'],fn($v)=>$labels[$v]??$v);
        analytics_table('Устройства',$g['device'],fn($v)=>$labels[$v]??$v);
        analytics_table('География (код страны)',$g['country'],fn($v)=>$labels[$v]??$v);
        analytics_table('Популярные страницы',$g['page'],$name);
        echo '</div><p>Счётчик учитывает видимые страницы при включённом JavaScript, исключает известные роботы, предпросмотр, браузеры с cookie редакции и запросы с DNT/GPC. Посетитель — приблизительное дневное сочетание IP и браузера, без хранения исходных значений в базе статистики. За несколько дней один человек может считаться повторно. Источники и география могут быть неизвестны. Внешний источник — домен и безопасный путь, если браузер его передал; параметры и фрагменты не сохраняются. Страница входа — первый учтённый просмотр посетителя за сутки. UTM: utm_source, utm_medium, utm_campaign (латиница, цифры, дефис, точка, подчёркивание, до 64 символов; только публичные названия, без персональных данных). Новые отчёты собираются с момента обновления. Пример: https://daorus.org/?utm_source=pramayademokratia&amp;utm_medium=telegram&amp;utm_campaign=portal. Клик в Приёмную не означает вступление. История начинается с подключения счётчика; журналы прошлых дней не смешиваются с ней.</p>';
    }catch(Throwable $e){echo '<p class="error">Статистика временно недоступна.</p>';error_log('Portal analytics report failed: '.get_class($e));}
    bottom();exit;
}
