<?php
declare(strict_types=1);
require_once __DIR__.'/reader-economy.php';
function darus_admin(): never {
    if(empty($_SESSION['admin'])){http_response_code(403);exit;}
    $db=db();$error='';
    if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
        check_csrf();
        try{
            if(($_POST['action']??null)!=='save-darus-rule'||!is_string($_POST['kind']??null)||!in_array($_POST['active']??null,['0','1'],true))throw new InvalidArgumentException('Некорректный тариф.');
            rd_save_rule($db,$_POST['kind'],$_POST['tariff']??null,$_POST['active']==='1');
            header('Location: /admin/?section=darus',true,303);exit;
        }catch(InvalidArgumentException $e){$error=$e->getMessage();}
    }
    page_top('DARUS — тарифы');
    if($error!=='')echo '<p class="error">'.h($error).'</p>';
    echo '<p>Тарифы применяются к новым действиям; прежние начисления не меняются. Отключённый тариф не начисляет DARUS и не позволяет повторно получить награду за уже выполненное действие.</p>';
    foreach(rd_kinds() as $kind=>$label){
        $r=rd_rule($db,$kind);
        echo '<form method="post" class="panel"><h2>'.h($label).'</h2><p>Версия '.h($r['version']).' · '.h($r['created_at']).' UTC</p><input type="hidden" name="csrf" value="'.h(csrf()).'"><input type="hidden" name="action" value="save-darus-rule"><input type="hidden" name="kind" value="'.h($kind).'"><label>Тариф (DARUS)<input name="tariff" required value="'.h(str_replace(',','.',rd_format($r['tariff']))).'" inputmode="decimal"></label><label>Начисление<select name="active"><option value="1"'.((int)$r['active']===1?' selected':'').'>Включено</option><option value="0"'.((int)$r['active']===0?' selected':'').'>Выключено</option></select></label><button type="submit">Сохранить тариф</button></form>';
    }
    bottom();exit;
}
