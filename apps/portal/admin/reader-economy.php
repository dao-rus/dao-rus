<?php
declare(strict_types=1);
// DARUS: exact decimal tariffs, immutable entitlement/credit records, no client mint endpoint.
function rd_kinds(): array {
    return ['verification_created'=>'Подтверждение личности','residence_first_filled'=>'Первое заполнение места жительства','interest_first_added'=>'Первый интерес','need_first_created'=>'Первое «Нужно»','have_first_created'=>'Первое «Есть»'];
}
function rd_amount(mixed $v): string {
    if(!is_string($v)||!preg_match('/^(?:0|[1-9][0-9]{0,13})(?:\.[0-9]{1,6})?$/D',$v)||!preg_match('/[1-9]/',$v))throw new InvalidArgumentException('Укажите положительный тариф с точностью до 6 знаков после точки.');
    $p=explode('.',$v,2);return $p[0].'.'.str_pad($p[1]??'',6,'0');
}
function rd_format(string $v): string {
    return str_replace('.',',',str_contains($v,'.')?rtrim(rtrim($v,'0'),'.'):$v);
}
function rd_rule(PDO $db,string $kind,bool $lock=false): array {
    if(!isset(rd_kinds()[$kind]))throw new InvalidArgumentException('Неизвестный тариф.');
    if($lock){
        $q=$db->prepare('SELECT version FROM portal_darus_rules WHERE kind=? AND version=1 FOR UPDATE');$q->execute([$kind]);
        if(!$q->fetchColumn())throw new RuntimeException('DARUS rule missing');
    }
    $q=$db->prepare('SELECT version,tariff,active,created_at FROM portal_darus_rules WHERE kind=? ORDER BY version DESC LIMIT 1'.($lock?' FOR UPDATE':''));
    $q->execute([$kind]);$r=$q->fetch();if(!$r)throw new RuntimeException('DARUS rule missing');return $r;
}
function rd_save_rule(PDO $db,string $kind,mixed $amount,bool $active): bool {
    $tariff=rd_amount($amount);$db->beginTransaction();
    try{
        $r=rd_rule($db,$kind,true);
        if($tariff===$r['tariff']&&(int)$r['active']===(int)$active){$db->commit();return false;}
        $q=$db->prepare('INSERT INTO portal_darus_rules(kind,version,tariff,active,created_at) VALUES (?,?,?,?,UTC_TIMESTAMP())');
        $q->execute([$kind,(int)$r['version']+1,$tariff,(int)$active]);$db->commit();return true;
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
function rd_credit(PDO $db,string $owner,string $kind,string $key='once',string $origin='live',?string $attestation=null): bool {
    if(!$db->inTransaction())throw new LogicException('Credit requires action transaction');
    if($kind==='verification_created'){
        if(!preg_match('/^[1-9][0-9]{0,19}$/D',$key)||$key===$owner||$attestation===null||!preg_match('/^[a-f0-9]{32}$/D',$attestation))throw new LogicException('Invalid verification source');
        $q=$db->prepare('SELECT 1 FROM portal_trust_edges WHERE id=? AND verifier_id=? AND subject_id=?');$q->execute([$attestation,$owner,$key]);
        if(!$q->fetchColumn())throw new LogicException('Attestation source not found');
    }elseif($key!=='once'||$attestation!==null)throw new LogicException('Invalid quest source');
    if(!in_array($origin,['live','recovered'],true))throw new LogicException('Invalid origin');
    $q=$db->prepare('SELECT telegram_user_id FROM portal_readers WHERE telegram_user_id=? FOR UPDATE');$q->execute([$owner]);
    if(!$q->fetchColumn())throw new LogicException('Unknown reward owner');
    $r=rd_rule($db,$kind,true);
    if($origin==='recovered'){
        $q=$db->prepare('SELECT version,tariff,active FROM portal_darus_rules WHERE kind=? AND version=1');$q->execute([$kind]);$r=$q->fetch();
        if(!$r)throw new LogicException('Initial rule missing');
    }
    $q=$db->prepare('SELECT id FROM portal_darus_ledger WHERE owner_id=? AND kind=? AND source_key=? FOR UPDATE');
    $q->execute([$owner,$kind,$key]);if($q->fetchColumn())return false;
    $q=$db->prepare('INSERT INTO portal_darus_ledger(owner_id,kind,source_key,source_attestation_id,rule_version,amount,origin,created_at) VALUES (?,?,?,?,?,?,?,UTC_TIMESTAMP())');
    $q->execute([$owner,$kind,$key,$attestation,$r['version'],(int)$r['active']===1?$r['tariff']:'0.000000',$origin]);return true;
}
function rd_balance(PDO $db,string $id): string {
    $q=$db->prepare('SELECT COALESCE(SUM(amount),0) FROM portal_darus_ledger WHERE owner_id=?');$q->execute([$id]);return (string)$q->fetchColumn();
}
function rd_history(PDO $db,string $id,int $page=1): array {
    $offset=(max(1,min(1000,$page))-1)*50;
    $q=$db->prepare("SELECT l.kind,l.amount,l.origin,l.created_at,l.rule_version,r.tariff FROM portal_darus_ledger l JOIN portal_darus_rules r ON r.kind=l.kind AND r.version=l.rule_version WHERE l.owner_id=? AND l.amount>0 ORDER BY l.created_at DESC,l.id DESC LIMIT 51 OFFSET ".$offset);
    $q->execute([$id]);return $q->fetchAll();
}
function rd_self_ui(PDO $db,string $id): string {
    return '<section class="rp-section"><h2>DARUS</h2><p>Баланс: <strong>'.h(rd_format(rd_balance($db,$id))).' DARUS</strong></p><p><a href="/auth/tokens.php">История начислений →</a></p></section>';
}
function ra_labels(): array {
    return ['login'=>'Вход в Ядро','save_profile'=>'Изменение профиля','add_interest'=>'Добавление интереса','edit_interest'=>'Изменение интереса','delete_interest'=>'Удаление интереса','add_resource'=>'Добавление ресурса','edit_resource'=>'Изменение ресурса','delete_resource'=>'Удаление ресурса','signal_create'=>'Создание записи','signal_edit'=>'Изменение записи','signal_archive'=>'Архивирование записи','signal_restore'=>'Восстановление записи','verification_create'=>'Подтверждение личности','verification_revoke'=>'Отзыв подтверждения','verification_root'=>'Включение в ядро доверия','karma_set'=>'Оценка взаимодействия','karma_revoke'=>'Отзыв оценки','network_settings'=>'Изменение видимости профиля','code_comment_create'=>'Комментарий к Кодексу','code_comment_edit'=>'Изменение комментария к Кодексу','code_comment_delete'=>'Удаление комментария к Кодексу','code_comment_helpful'=>'Отметка полезности комментария'];
}
function ra_event(PDO $db,string $owner,string $kind): void {
    if(!isset(ra_labels()[$kind]))throw new LogicException('Unknown activity kind');
    $q=$db->prepare('INSERT INTO portal_reader_activity(owner_id,kind,created_at) VALUES (?,?,UTC_TIMESTAMP())');$q->execute([$owner,$kind]);
}
function ra_self_ui(PDO $db,string $id): string {
    $q=$db->prepare("SELECT COALESCE(SUM(created_at>=UTC_TIMESTAMP()-INTERVAL 7 DAY),0) AS n7,COUNT(*) AS n30,COALESCE(SUM(kind='login'),0) AS logins FROM portal_reader_activity WHERE owner_id=? AND created_at>=UTC_TIMESTAMP()-INTERVAL 30 DAY");$q->execute([$id]);$s=$q->fetch();
    $out='<section class="rp-section"><h2>История активности</h2><p>За 7 дней: '.h($s['n7']).' · За 30 дней: '.h($s['n30']).' · Входов за 30 дней: '.h($s['logins']).'</p>';
    $q=$db->prepare('SELECT kind,created_at FROM portal_reader_activity WHERE owner_id=? ORDER BY created_at DESC,id DESC LIMIT 12');$q->execute([$id]);$rows=$q->fetchAll();
    if(!$rows)$out.='<p class="rp-muted">Новых событий пока нет.</p>';
    else{ $out.='<ul>';foreach($rows as $r)$out.='<li>'.h(ra_labels()[$r['kind']]??'Действие').' · '.h($r['created_at']).' UTC</li>';$out.='</ul>'; }
    return $out.'<p class="rp-muted">Учитываются события с момента восстановления журнала. История видна только вам.</p></section>';
}
