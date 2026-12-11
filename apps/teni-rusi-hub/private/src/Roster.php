<?php
declare(strict_types=1);
namespace TeniRusi;

use PDO;

/** Observed Telegram group membership is not consent, verification or network access. */
final class Roster
{
    /** Configured group IDs only; never infer membership from a name or message author. */
    public static function groups(array $c): array
    {
        $groups = [(string)$c['chat_id'] => (string)$c['hub_id']];
        foreach ($c['extra_groups'] ?? [] as $g) {
            if (($g['key'] ?? null) === 'dao' && is_string($g['chat_id'] ?? null) && is_string($g['hub_id'] ?? null)
                && preg_match('/^-100[0-9]{6,13}$/D', $g['chat_id']) && $g['hub_id'] !== $c['hub_id']
                && !isset($groups[$g['chat_id']])) $groups[$g['chat_id']] = $g['hub_id'];
        }
        return $groups;
    }

    public static function inGroup(array $m): ?bool
    {
        return match ($m['status'] ?? null) {
            'member', 'administrator', 'creator' => true,
            'restricted' => is_bool($m['is_member'] ?? null) ? $m['is_member'] : null,
            'left', 'kicked' => false,
            default => null,
        };
    }

    public static function event(array $c, array $update): ?array
    {
        $cm = $update['chat_member'] ?? null;
        if (!is_array($cm)) return null;
        $hub = self::groups($c)[(string)($cm['chat']['id'] ?? '')] ?? null;
        $user = $cm['new_chat_member']['user'] ?? null;
        $at = $cm['date'] ?? null;
        $uid = $update['update_id'] ?? null;
        if ($hub === null || !is_array($user) || !Hub::userId($user['id'] ?? null) || ($user['is_bot'] ?? false)
            || !is_int($at) || $at <= 0 || !is_int($uid) || $uid < 0) return null;
        $state = self::inGroup($cm['new_chat_member']);
        if ($state === null) return null;
        $old = is_array($cm['old_chat_member'] ?? null) ? self::inGroup($cm['old_chat_member']) : null;
        return [$hub, (string)$user['id'], $state, $at, $uid,
            $state && $old === false ? $at : null, !$state && $old === true ? $at : null];
    }

    /** Serialize per identity via upsert. A snapshot never overwrites a same-second event. */
    public static function put(PDO $db, string $hub, string $id, bool $member, int $at, ?int $updateId, ?int $joined, ?int $left): void
    {
        $db->beginTransaction();
        try {
            $q = $db->prepare('INSERT INTO trh_roster_membership (hub_id,telegram_user_id,is_member,observed_at,event_update_id,joined_at,left_at) VALUES (?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE telegram_user_id=telegram_user_id');
            $q->execute([$hub,$id,(int)$member,$at,$updateId,$joined,$left]);
            $q = $db->prepare('SELECT observed_at,event_update_id FROM trh_roster_membership WHERE hub_id=? AND telegram_user_id=? FOR UPDATE');
            $q->execute([$hub,$id]); $old=$q->fetch();
            if ($at > (int)$old['observed_at'] || ($at === (int)$old['observed_at'] && $updateId !== null
                && ($old['event_update_id'] === null || $updateId > (int)$old['event_update_id']))) {
                $q=$db->prepare('UPDATE trh_roster_membership SET is_member=?,observed_at=?,event_update_id=?,joined_at=COALESCE(?,joined_at),left_at=COALESCE(?,left_at) WHERE hub_id=? AND telegram_user_id=?');
                $q->execute([(int)$member,$at,$updateId,$joined,$left,$hub,$id]);
            }
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }

    /** Import the existing Core exporter format. Only positive observations; absence is never an exit. */
    public static function snapshot(array $c, array $s): array
    {
        $raw = $s['chat']['id'] ?? null;
        if (!is_string($raw) || !preg_match('/^(?:-100)?[0-9]{6,13}$/D',$raw)) throw new \InvalidArgumentException('Invalid snapshot chat ID');
        $chat = str_starts_with($raw,'-100') ? $raw : '-100'.$raw;
        $hub = self::groups($c)[$chat] ?? null;
        if ($hub === null) throw new \InvalidArgumentException('Snapshot chat is not configured');
        $time = $s['observed_at'] ?? null;
        if (!is_string($time) || !preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?Z$/D',$time)
            || ($at=strtotime($time)) === false || $at <= 0 || $at > time()+60) throw new \InvalidArgumentException('Invalid snapshot time');
        if (!is_array($s['entries'] ?? null) || !array_is_list($s['entries'])) throw new \InvalidArgumentException('Invalid entries');
        $people=[]; $seen=[]; $bots=0;
        foreach ($s['entries'] as $e) {
            $id = $e['telegram_user_id'] ?? null;
            if (!is_string($id) || !preg_match('/^[1-9][0-9]{0,15}$/D',$id) || !Hub::userId((int)$id) || isset($seen[$id]) || !is_bool($e['is_bot'] ?? null)) throw new \InvalidArgumentException('Invalid or duplicate snapshot entry');
            $seen[$id]=true;
            if ($e['is_bot']) { ++$bots; continue; }
            $name=$e['display_name'] ?? null; $username=$e['username'] ?? null;
            if (!is_string($name) || trim($name)==='' || ($username !== null && (!is_string($username) || !preg_match('/^[A-Za-z0-9_]{1,64}$/D',$username)))) throw new \InvalidArgumentException('Invalid snapshot name');
            $joined=$e['joined_at']??null;
            if ($joined!==null && (!is_int($joined)||$joined<=0||$joined>$at)) throw new \InvalidArgumentException('Invalid join date');
            $people[] = [$id,mb_substr(trim($name),0,255),$username,$joined];
        }
        return [$hub,$at,$people,$bots];
    }

    public static function rememberSnapshotName(PDO $db,string $hub,string $id,string $name,?string $username,int $at): void
    {
        // Imported display names are kept in the existing people table; do not overwrite newer names.
        $q=$db->prepare('INSERT INTO trh_people (hub_id,telegram_user_id,first_name,last_name,username,updated_at) VALUES (?,?,?,NULL,?,?) ON DUPLICATE KEY UPDATE first_name=IF(updated_at<VALUES(updated_at),VALUES(first_name),first_name),last_name=IF(updated_at<VALUES(updated_at),NULL,last_name),username=IF(updated_at<VALUES(updated_at),VALUES(username),username),updated_at=GREATEST(updated_at,VALUES(updated_at))');
        $q->execute([$hub,$id,$name,$username,$at]);
    }
}
