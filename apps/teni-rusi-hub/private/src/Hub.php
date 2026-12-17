<?php
declare(strict_types=1);
namespace TeniRusi;

use PDO;

final class Hub
{
    // Runtime projection of docs/governance/code.md, version 0.1.
    public const CODE_VERSION = '0.1';
    public const CODE = "1. Не нападай первым.\n2. Стой за свою свободу, уважай чужую. Границы свобод определяют договор и вече.\n3. Власть принадлежит народу.";
    private $clock;
    private Community $community;
    private Network $network;
    private Reputation $reputation;
    private Vote $vote;
    /** Other groups with their own counters (config «extra_groups»): reputation and departures only. */
    private array $groups = [];

    public function __construct(private PDO $db, private Bot $bot, private array $config, ?callable $clock = null)
    {
        $this->clock = $clock ?? static fn(): int => time();
        // Only the hub group gets summaries of reputation changes (decision of 25 Nov 2026); other chats stay silent.
        $this->reputation = new Reputation($db, $config, $this->clock, true);
        $this->community = new Community($db, $bot, array_merge($config, ['departure_channel_id' => null]), $this->clock);
        $this->vote = new Vote($db, $bot, $config, $this->clock, $this->community);
        $this->network = new Network($db, $bot, $config, $this->clock, $this->community);
        foreach (($config['extra_groups'] ?? []) as $e) {
            if (!is_array($e) || !is_string($e['hub_id'] ?? null) || !preg_match('/^[a-z0-9-]{2,32}$/D', $e['hub_id']) || $e['hub_id'] === $config['hub_id'] ||
                !is_string($e['chat_id'] ?? null) || !preg_match('/^-100[0-9]{6,13}$/D', $e['chat_id']) || $e['chat_id'] === $config['chat_id'] ||
                !is_string($e['key'] ?? null) || !preg_match('/^[a-z]{2,16}$/D', $e['key'])) continue;
            $gc = array_merge($config, ['hub_id' => $e['hub_id'], 'chat_id' => $e['chat_id'], 'group_only' => true,
                'departure_channel_id' => $e['key'] === 'dao' ? ($config['departure_channel_id'] ?? null) : null,
                // The chat with key «dao» is the DAO itself; «Покинул чат» (the old default) is read as that.
                'left_label' => is_string($e['left_label'] ?? null) && !($e['key'] === 'dao' && $e['left_label'] === 'Покинул чат') ? $e['left_label']
                    : ($e['key'] === 'dao' ? 'Покинул ДАО Русь' : 'Покинул чат')]);
            $this->groups[] = ['key' => $e['key'], 'title' => is_string($e['title'] ?? null) ? $e['title'] : $e['key'], 'chat_id' => $e['chat_id'],
                'entrance_thread_id' => is_int($e['entrance_thread_id'] ?? null) && $e['entrance_thread_id'] > 0 ? $e['entrance_thread_id'] : null,
                'reputation' => new Reputation($db, $gc, $this->clock), 'community' => new Community($db, $bot, $gc, $this->clock)];
        }
        $this->network->setGroups(array_map(fn($g) => ['key' => $g['key'], 'chat_id' => $g['chat_id'], 'entrance_thread_id' => $g['entrance_thread_id'], 'title' => $g['title'], 'reputation' => $g['reputation']], $this->groups));
    }

    /** Chat an update belongs to, when it concerns a group (not a private chat). */
    private static function updateChat(array $u)
    {
        foreach (['message', 'edited_message', 'chat_member', 'my_chat_member', 'message_reaction', 'message_reaction_count', 'chat_join_request'] as $k) {
            if (is_array($u[$k] ?? null) && isset($u[$k]['chat']['id'])) return (string)$u[$k]['chat']['id'];
        }
        return null;
    }

    /** An update from one of the extra groups: only its reputation counter and departure list are kept. */
    private function extraGroup(array $u): ?string
    {
        $chat = self::updateChat($u);
        if ($chat === null) return null;
        foreach ($this->groups as $g) {
            if ($g['chat_id'] !== $chat) continue;
            return $this->counted(function () use ($g, $u) {
                $g['community']->remember($u, true);
                // Names are shown by the hub's rating and menu too, so the hub keeps them as well.
                $this->community->remember($u, true);
                if (is_array($u['chat_member'] ?? null)) return $g['community']->chatMember($u['chat_member']);
                if (is_array($u['message_reaction'] ?? null)) return $g['reputation']->reaction($u['message_reaction']);
                if (is_array($u['message_reaction_count'] ?? null)) return 'reaction_count_only';
                if (is_array($u['message'] ?? null)) {
                    $reply = $this->network->entranceReply($u['message'], $g['key']);
                    $kept = $g['reputation']->message($u['message']);
                    return $reply ?? $kept;
                }
                return 'ignored';
            });
        }
        return null;
    }

    private function now(): int { return ($this->clock)(); }
    private function query(string $sql, array $params = []): \PDOStatement
    {
        $q = $this->db->prepare($sql);
        $q->execute($params);
        return $q;
    }

    public static function userId($id): bool
    {
        return is_int($id) && $id > 0 && $id <= 4503599627370495;
    }

    /** All state changes and decision calls for a user's slot share this lock. */
    private function locked(string $userId, callable $work)
    {
        $this->db->beginTransaction();
        try {
            // ON DUPLICATE KEY takes an exclusive record lock. INSERT IGNORE
            // would take shared locks, deadlocking two SELECT FOR UPDATE upgrades.
            $this->query('INSERT INTO trh_slots(hub_id,telegram_user_id) VALUES (?,?) ON DUPLICATE KEY UPDATE latest_update=latest_update',
                [$this->config['hub_id'], $userId]);
            $slot = $this->query('SELECT * FROM trh_slots WHERE hub_id=? AND telegram_user_id=? FOR UPDATE',
                [$this->config['hub_id'], $userId])->fetch();
            $value = $work($slot);
            $this->db->commit();
            return $value;
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
    }

    public function receive(array $update): string
    {
        $this->community->remember($update);
        require_once __DIR__.'/PortalProfile.php';
        $private=$update['message']??null;
        $privateCallback=$update['callback_query']??null;
        if($private===null&&is_array($privateCallback)&&is_array($privateCallback['message']??null)&&is_string($privateCallback['from']['first_name']??null)){
            $private=['chat'=>$privateCallback['message']['chat']??null,'from'=>$privateCallback['from']??null,'date'=>$this->now()];
        }
        // Only a verified, direct private message can register a contact; never roster imports or group messages.
        if(is_array($private)&&($private['chat']['type']??null)==='private'
            &&self::userId($private['from']['id']??null)&&($private['from']['is_bot']??false)!==true
            &&($private['chat']['id']??null)===$private['from']['id']
            &&is_int($private['date']??null)&&$private['date']>0&&$private['date']<=$this->now()+60){
            try{
                $route=null;
                $startText=$private['text']??null;
                if(is_string($startText)&&preg_match('~^/start(?: ([A-Za-z0-9_-]{1,64}))?$~D',$startText,$match)){
                    $route=$match[1]??'start';
                    if(!in_array($route,['start','dao','connect','notifications','core','hub','top'],true))$route='other';
                }
                // Existing explicit admission callbacks may precede the first /start.
                if($route===null&&in_array($privateCallback['data']??null,['trh:n:join:dao','trh:n:join2'],true))$route='admission';
                if(PortalProfile::activate($this->config,$private['from'],$route,$route!==null)){
                    $this->bot->call('sendMessage',['chat_id'=>(string)$private['from']['id'],'text'=>'При обращении к Хранителю создан ваш профиль Ядра на основе имени и ника Telegram. Вход: https://daorus.org/auth/profile.php. Это не членство в ДАО и не согласие на оповещения. Профиль не отображается в каталоге, пока вы явно не разрешите это в настройках.']);
                }
            }catch(\Throwable $e){error_log('Portal contact registration failed: '.get_class($e));}
        }
        // Membership tracking is independent of admission and must not interrupt the update queue.
        try {
            require_once __DIR__.'/Roster.php';
            if (($event=Roster::event($this->config,$update)) !== null) Roster::put($this->db,...$event);
        } catch (\Throwable $e) { error_log('roster observation failed'); }
        try {
            require_once __DIR__.'/Broadcast.php';
            if (($choice=$this->guardianLink($update)) !== null) return $choice;
            if (($subscription=Broadcast::subscription($this->db,$this->bot,$update)) !== null) {
                $m=$update['message']??null;
                if (in_array($subscription,['broadcast_contact_active','broadcast_notice_prompt'],true)
                    && ($m['text']??null)==='/start connect') {
                    $this->finishContact((string)$m['from']['id'],null,(int)$m['date']);
                }
                return $subscription;
            }
        } catch (\Throwable $e) { error_log('broadcast subscription failed'); return 'broadcast_subscription_error'; }
        // Soft moderation is independent of admission, reputation and all existing routes.
        try {
            require_once __DIR__.'/Moderation.php';
            Moderation::handle($this->db,$this->bot,$this->config,$update,$this->now());
        } catch (\Throwable $e) { error_log('moderation failed'); }
        $extra = $this->extraGroup($update);
        if ($extra !== null) return $extra;
        $r = $update['chat_join_request'] ?? null;
        if (is_array($r)) return $this->join($update, $r);
        $cm = $update['chat_member'] ?? null;
        if (is_array($cm)) return $this->community->chatMember($cm);
        $reaction = $update['message_reaction'] ?? $update['message_reaction_count'] ?? null;
        if (is_array($reaction)) return $this->reaction($reaction, isset($update['message_reaction']));
        $cb = $update['callback_query'] ?? null;
        if (is_array($cb)) {
            $data = is_string($cb['data'] ?? null) ? $cb['data'] : '';
            if (str_starts_with($data, 'trh:x:') || str_starts_with($data, 'trh:n:')) return $this->network->callback($cb, (int)($update['update_id'] ?? 0));
            if (str_starts_with($data, 'trh:o:')) return $this->operatorDecision($cb);
            if (str_starts_with($data, 'trh:skipcontact:')) return $this->skipContact($cb);
            if (str_starts_with($data, 'trh:v:')) return $this->counted(fn() => $this->vote->callback($cb));
            return $this->callback($cb, (int)($update['update_id'] ?? 0));
        }
        $m = $update['message'] ?? null;
        if (is_array($m) && ($m['chat']['type'] ?? null) === 'private' &&
            self::userId($m['from']['id'] ?? null) && ($m['from']['is_bot'] ?? false) !== true &&
            ($m['chat']['id'] ?? null) === $m['from']['id'] &&
            is_int($update['update_id'] ?? null) && $update['update_id'] >= 0 &&
            is_int($m['date'] ?? null) && $m['date'] > 0 && $m['date'] <= $this->now() + 60 &&
            is_string($m['text'] ?? null) && ($m['text'] === '/start' || str_starts_with($m['text'], '/start '))) {
            $start = $this->locked((string)$m['from']['id'], function (array $slot) use ($m, $update) {
                // A stale or repeated /start is dropped silently: it must not be answered twice.
                if ($m['date'] < (int)$slot['last_start_date'] || ($m['date'] === (int)$slot['last_start_date'] &&
                    $slot['last_start_update'] !== null && $update['update_id'] <= (int)$slot['last_start_update'])) return null;
                $this->query('UPDATE trh_slots SET last_start_date=?,last_start_update=? WHERE hub_id=? AND telegram_user_id=?',
                    [$m['date'], $update['update_id'], $this->config['hub_id'], (string)$m['from']['id']]);
                return ['id' => $slot['current_request_id']];
            });
            if ($start !== null) {
                $chat = (string)$m['chat']['id'];
                // A dedicated admission link must not fall through to the hub or Exchange menu.
                if ($m['text'] === '/start dao') return $this->network->startDao($chat);
                if ($m['text'] === '/start core') {
                    $this->bot->call('sendMessage', ['chat_id'=>$chat,'text'=>'Ваш профиль в Ядре ДАО Русь.',
                        'reply_markup'=>['inline_keyboard'=>[[['text'=>'Открыть профиль','url'=>'https://daorus.org/auth/profile.php']]]]]);
                    return 'start_core';
                }
                // Unknown deep links are navigation, not messages to the reception operator.
                if (!in_array($m['text'], ['/start','/start hub','/start top'], true)) {
                    $this->guardianMenu($chat);
                    return 'start_menu';
                }
                if(!$this->network->hasAdmissionDialog((string)$m['from']['id']))$this->network->clearDialog((string)$m['from']['id']);
                // «Рейтинг хаба» under a summary in the group opens the bot with /start top.
                if ($m['text'] === '/start top') {
                    $this->network->showTop($chat);
                    if ($this->network->canUse($chat)) return 'start_top';
                }
                $this->startReply($chat, $start['id'], $m['text'] === '/start');
            }
            return 'start';
        }
        if (is_array($m) && ($m['chat']['type'] ?? null) === 'private' &&
            self::userId($m['from']['id'] ?? null) && ($m['from']['is_bot'] ?? false) !== true &&
            ($m['chat']['id'] ?? null) === $m['from']['id'] && is_int($m['message_id'] ?? null)) {
            $operator = $this->config['operator_chat_id'] ?? null;
            if (self::userId($operator) && $m['from']['id'] === $operator && ($m['text'] ?? null) === '/members') {
                return $this->community->members($operator);
            }
            if (self::userId($operator) && $m['from']['id'] === $operator && is_string($m['text'] ?? null) &&
                preg_match('/^\/left(?:@\w+)?(?:\s+([0-9]{1,4}|all))?(?:\s+([a-z]{2,16}))?\s*$/D', $m['text'], $ml)) {
                $community = $this->community;
                if (isset($ml[2]) && $ml[2] !== '') {
                    $found = array_values(array_filter($this->groups, fn($g) => $g['key'] === $ml[2]));
                    if (!$found) {
                        $this->bot->call('sendMessage', ['chat_id' => $operator, 'text' => 'Такого чата нет. Доступны: ' . implode(', ', array_map(fn($g) => $g['key'], $this->groups)) . '.']);
                        return 'departures_unknown_group';
                    }
                    $community = $found[0]['community'];
                }
                return $community->departures($operator, ($ml[1] ?? '') !== '' ? $ml[1] : null);
            }
            if (self::userId($operator) && $m['from']['id'] === $operator && is_string($m['text'] ?? null) && str_starts_with($m['text'], '/vote')) {
                $voted = $this->counted(fn() => $this->vote->operatorCommand($m['text'], $operator) ?? '');
                if ($voted !== '') return $voted;
            }
            // A private message is not permission to forward it to a human.
            if ($m['from']['id'] !== $operator) {
                $contact=$this->explicitContact($m);
                if ($contact!==null) return $contact;
            }
            // Replies to a private questionnaire remain private. Other replies are not Exchange records.
            if (!isset($m['reply_to_message']) || $this->network->hasAdmissionDialog((string)$m['from']['id'])) {
                // The persistent keyboard and /find, /who, /me, /menu: no /start needed.
                if (is_string($m['text'] ?? null)) {
                    $menu = $this->network->menuAction((string)$m['from']['id'], $m['text']);
                    if ($menu !== null) return $menu;
                }
                // An unsupported command is not an answer to a profile question.
                $text = is_string($m['text'] ?? null) ? trim($m['text']) : '';
                if (!str_starts_with($text, '/') || $text === '/skip') {
                    $dialog = $this->network->dialogInput($m);
                    if ($dialog !== null) return $dialog;
                }
            }
            if (is_string($m['text'] ?? null) && str_starts_with(trim($m['text']), '/')
                && $m['from']['id'] !== $operator) {
                $this->bot->call('sendMessage',['chat_id'=>(string)$m['from']['id'],
                    'text'=>'Команда не распознана. Откройте меню: /start.']);
                return 'unknown_private_command';
            }
            if ($m['from']['id'] === $operator) return $this->relay($m);
            $this->bot->call('sendMessage',['chat_id'=>(string)$m['from']['id'],
                'text'=>'Это сообщение не переслано. Для связи с организаторами выберите /contact. Другие действия — в меню /start.']);
            return 'private_message_not_relayed';
        }
        // A message in the hub group: only its number and author are kept, for the reputation counter.
        if (is_array($m)) return $this->counted(fn() => $this->reputation->message($m));
        return 'ignored';
    }

    /**
     * The reputation counter must never hold up the update queue (applications, the reception desk):
     * a storage failure is counted in the poll report and noted in the error log (code only, no data).
     */
    private function counted(callable $work): string
    {
        try {
            return $work();
        } catch (\PDOException $e) {
            error_log('reputation storage error ' . (string)$e->getCode());
            return 'reputation_error';
        }
    }

    /**
     * A reaction in the hub group goes to the reputation counter; the result label is only counted in
     * the polling report (no IDs, names, message IDs or emoji reach the log). Anonymous totals
     * (message_reaction_count) name nobody, so nothing can be counted from them.
     */
    private function reaction(array $r, bool $individual): string
    {
        if ((string)($r['chat']['id'] ?? '') !== $this->config['chat_id']) return 'ignored';
        return $individual ? $this->counted(fn() => $this->reputation->reaction($r)) : 'reaction_count_only';
    }

    /**
     * Operator buttons for a previously excluded applicant who accepted the rules:
     * «Допустить» approves the join request, «Отклонить» declines it.
     */
    private function operatorDecision(array $cb): string
    {
        $operator = $this->config['operator_chat_id'] ?? null;
        if (!is_string($cb['id'] ?? null) || !self::userId($operator) || ($cb['from']['id'] ?? null) !== $operator ||
            !preg_match('/^trh:o:(a|d):([a-f0-9]{32})$/D', (string)$cb['data'], $match)) return 'ignored';
        $initial = $this->row($match[2]);
        $done = $initial ? $this->locked($initial['telegram_user_id'], function (array $slot) use ($match) {
            $r = $this->row($match[2]);
            if (!$r || $slot['current_request_id'] !== $r['id'] || $r['status'] !== 'needs_review' || $r['outcome'] !== 'excluded_review') return null;
            $this->query("UPDATE trh_requests SET status=?,outcome=NULL,retry_at=0 WHERE id=?",
                [$match[1] === 'a' ? 'approval_pending' : 'decline_pending', $r['id']]);
            return $match[1];
        }) : null;
        $this->bot->call('answerCallbackQuery', ['callback_query_id' => $cb['id'],
            'text' => $done === null ? 'Заявка уже обработана или недоступна.' : ($done === 'a' ? 'Допущен' : 'Отклонён')]);
        if ($done === null) return 'operator_decision_stale';
        if (is_int($cb['message']['message_id'] ?? null)) {
            $this->bot->call('editMessageText', ['chat_id' => $operator, 'message_id' => $cb['message']['message_id'],
                'text' => (is_string($cb['message']['text'] ?? null) ? $cb['message']['text'] : 'Заявка ранее исключённого') .
                    "\n\nРешение: " . ($done === 'a' ? 'допущен.' : 'отклонён.')]);
        }
        $this->decision($match[2]);
        return 'operator_decision';
    }

    private const CONTACT_PROMPT = 'Ответьте на это сообщение текстом или вложением. Ваш ответ будет передан организаторам вместе с именем и ником Telegram. Другие сообщения автоматически не пересылаются.';

    /** A one-message contact mode, expressed by the sender, not inferred from private chat. */
    private function explicitContact(array $m): ?string
    {
        $text=is_string($m['text']??null)?trim($m['text']):'';
        if ($text==='/contact') {
            $this->bot->call('sendMessage',['chat_id'=>(string)$m['from']['id'],'text'=>self::CONTACT_PROMPT,
                'reply_markup'=>['force_reply'=>true,'input_field_placeholder'=>'Сообщение организаторам']]);
            return 'contact_prompt';
        }
        // Reply to the explicit, bot-authored prompt; the message may include media.
        $reply=$m['reply_to_message']??null;
        if (is_array($reply) && ($reply['from']['is_bot']??false)===true
            && ($reply['chat']['id']??null)===$m['chat']['id']
            && ($reply['text']??null)===self::CONTACT_PROMPT
            && !str_starts_with($text,'/')) return $this->relay($m);
        return null;
    }

    /** Media that carry a caption, so they can reach the operator as one message with the sender line. */
    private const CAPTIONED = ['photo', 'video', 'document', 'audio', 'animation', 'voice'];

    /**
     * Explicitly addressed private messages go to the operator; ordinary private messages
     * are handled by the bot or kept unforwarded. Text arrives with a sender line on top,
     * captioned media as one copy with that line in the caption, anything else (stickers,
     * video notes...) as the line plus a forward. The operator-side message IDs are kept
     * so a Telegram "Reply" from the operator can be delivered back (operatorReply).
     * A failed send to the operator throws: the update is retried (webhook 500 / next poll).
     * If the sender has an open request, the bot may now write to them, so the rules
     * with fresh buttons are sent again.
     */
    private function relay(array $m): string
    {
        $operator = $this->config['operator_chat_id'] ?? null;
        if (!self::userId($operator)) return 'ignored';
        if ($m['from']['id'] === $operator) return $this->operatorReply($m, $operator);
        $name = trim(($m['from']['first_name'] ?? '') . ' ' . ($m['from']['last_name'] ?? ''));
        $who = 'Сообщение боту от: ' . ($name !== '' ? $name : 'без имени') .
            (isset($m['from']['username']) && is_string($m['from']['username']) ? ' (@' . $m['from']['username'] . ')' : '');
        $sender = $m['chat']['id'];
        $ids = [];
        $media = null;
        foreach (self::CAPTIONED as $type) if (isset($m[$type])) { $media = $type; break; }
        $caption = is_string($m['caption'] ?? null) ? $m['caption'] : '';
        if (is_string($m['text'] ?? null) && mb_strlen($who . "\n\n" . $m['text']) <= 4096) {
            $sent = $this->bot->call('sendMessage', ['chat_id' => $operator, 'text' => $who . "\n\n" . $m['text']]);
        } elseif ($media !== null && mb_strlen($who . "\n\n" . $caption) <= 1024) {
            $sent = $this->bot->call('copyMessage', ['chat_id' => $operator, 'from_chat_id' => $sender,
                'message_id' => $m['message_id'], 'caption' => $who . ($caption !== '' ? "\n\n" . $caption : '')]);
        } else {
            $line = $this->bot->call('sendMessage', ['chat_id' => $operator, 'text' => $who]);
            if (is_int($line['result']['message_id'] ?? null)) $ids[] = $line['result']['message_id'];
            $sent = $this->bot->call('forwardMessage', ['chat_id' => $operator, 'from_chat_id' => $sender, 'message_id' => $m['message_id']]);
        }
        if (empty($sent['ok'])) throw new \RuntimeException('Relay to operator failed');
        if (is_int($sent['result']['message_id'] ?? null)) $ids[] = $sent['result']['message_id'];
        foreach ($ids as $operatorMessageId) {
            $this->query('INSERT INTO trh_relays(hub_id,operator_message_id,sender_chat_id,created_at) VALUES (?,?,?,?)',
                [$this->config['hub_id'], $operatorMessageId, (string)$sender, $this->now()]);
        }
        $this->bot->call('sendMessage', ['chat_id' => $sender, 'text' => 'Ваше сообщение передано организаторам хаба.']);
        $slot = $this->query('SELECT current_request_id FROM trh_slots WHERE hub_id=? AND telegram_user_id=?',
            [$this->config['hub_id'], (string)$m['from']['id']])->fetch();
        if ($slot && $slot['current_request_id']) {
            $r = $this->row($slot['current_request_id']);
            if ($r && $r['status'] === 'pending') $this->offer($r['id'], true);
        }
        return 'relayed';
    }

    /**
     * The operator answers by replying (Telegram "Reply") to a message the bot passed on;
     * the reply is copied to that sender, and the operator is told whether it arrived.
     * Anything else from the operator gets a short hint instead of silence.
     */
    private function operatorReply(array $m, int $operator): string
    {
        $replyTo = $m['reply_to_message']['message_id'] ?? null;
        $row = is_int($replyTo) ? $this->query('SELECT sender_chat_id FROM trh_relays WHERE hub_id=? AND operator_message_id=?',
            [$this->config['hub_id'], $replyTo])->fetch() : false;
        if (!$row) {
            $this->bot->call('sendMessage', ['chat_id' => $operator,
                'text' => 'Чтобы ответить человеку, нажмите «Ответить» на его сообщении, которое переслал бот, и напишите ответ.']);
            return 'operator_hint';
        }
        $copy = $this->bot->call('copyMessage', ['chat_id' => $row['sender_chat_id'], 'from_chat_id' => $operator,
            'message_id' => $m['message_id']]);
        $error = (int)($copy['error_code'] ?? 0);
        $text = !empty($copy['ok']) ? 'Доставлено.' : ($error === 403
            ? 'Не доставлено: человек заблокировал бота или удалил чат с ним.'
            : 'Не доставлено: Telegram не принял сообщение' . ($error ? " (код $error)" : '') . '. Попробуйте ещё раз.');
        $this->bot->call('sendMessage', ['chat_id' => $operator, 'text' => $text,
            'reply_parameters' => ['message_id' => $m['message_id'], 'allow_sending_without_reply' => true]]);
        return !empty($copy['ok']) ? 'reply_delivered' : 'reply_failed';
    }

    /**
     * Answers /start in every state so the applicant is never left without a reply.
     * A still-open request gets the rules again; any other state gets one status line.
     */
    private function guardianLink(array $u): ?string
    {
        $m=$u['message']??null;$cb=$u['callback_query']??null;$event=$u['update_id']??null;
        $data=$cb['data']??null;$text=$m['text']??null;
        $choice=is_string($data)&&in_array($data,['trh:guardian:connect','trh:guardian:decline'],true);
        if(!$choice&&!in_array($text,['/start connect','/network','/disconnect'],true))return null;
        $from=$choice?($cb['from']??null):($m['from']??null);
        $chat=$choice?($cb['message']['chat']??null):($m['chat']??null);
        if(!is_int($event)||$event<0||!self::userId($from['id']??null)||($from['is_bot']??false)
            ||($chat['type']??null)!=='private'||($chat['id']??null)!==$from['id'])return 'ignored';
        if($choice&&!is_string($cb['id']??null))return 'ignored';
        if(!$choice&&(!is_int($m['date']??null)||$m['date']<=0||$m['date']>$this->now()+60))return 'ignored';
        $id=(string)$from['id'];
        if($choice||$text==='/disconnect'){
            $state=$data==='trh:guardian:connect'?'connected':'declined';
            $this->query("UPDATE trh_people SET guardian_link_status=?,guardian_link_event=? WHERE hub_id=? AND telegram_user_id=? AND (guardian_link_event IS NULL OR guardian_link_event<?)",
                [$state,$event,$this->config['hub_id'],$id,$event]);
            $state=$this->query('SELECT guardian_link_status FROM trh_people WHERE hub_id=? AND telegram_user_id=?',[$this->config['hub_id'],$id])->fetchColumn();
            if($choice)$this->bot->call('answerCallbackQuery',['callback_query_id'=>$cb['id'],'text'=>'Решение сохранено.']);
            $this->bot->call('sendMessage',['chat_id'=>$id,'text'=>$state==='connected'?'Связь с сетью включена. Это не членство в ДАО и не разрешение на оповещения.':'Отказ от связи сохранён. Профиль и членство не изменены. Инициативные сообщения сети приостановлены. Вернуться: /network.']);
            return 'guardian_link_choice';
        }
        $state=$this->query('SELECT guardian_link_status FROM trh_people WHERE hub_id=? AND telegram_user_id=?',[$this->config['hub_id'],$id])->fetchColumn();
        $this->bot->call('sendMessage',['chat_id'=>$id,'text'=>'Личный контакт с Хранителем установлен. Участие в сети: '.match($state){'connected'=>'подключено','declined'=>'отказ сохранён',default=>'не выбрано'}.'. Подключение не означает вступление в ДАО. Оповещения настраиваются отдельно: /notifications.',
            'reply_markup'=>['inline_keyboard'=>[[['text'=>'Подключить сеть','callback_data'=>'trh:guardian:connect'],['text'=>'Не участвовать','callback_data'=>'trh:guardian:decline']]]]]);
        if($text==='/start connect')$this->finishContact($id,null,(int)$m['date']);
        return 'broadcast_contact_active';
    }

    private function guardianMenu(string $chatId): void
    {
        $this->bot->call('sendMessage',['chat_id'=>$chatId,
            'text'=>'Хранитель ДАО Русь. Выберите действие. Личная связь, заявка на вступление и оповещения — разные действия.',
            'reply_markup'=>['inline_keyboard'=>[
                [['text'=>'Подключить личную связь','url'=>'https://t.me/Daorus_bot?start=connect']],
                [['text'=>'Вступление в ДАО','url'=>'https://t.me/Daorus_bot?start=dao']],
                [['text'=>'Настроить оповещения','url'=>'https://t.me/Daorus_bot?start=notifications']],
                [['text'=>'Мой профиль','url'=>'https://daorus.org/auth/profile.php']]
            ]]]);
    }

    private function startReply(string $chatId, ?string $id, bool $showGuardianMenu = false): void
    {
        $r = $id ? $this->row($id) : null;
        if ($r && $r['status']==='approval_pending' && $r['outcome']==='contact_wait') {
            $this->contactReminder($r['id'],true,$chatId);
            return;
        }
        $settled = !$r || in_array($r['status'], ['approved', 'superseded', 'declined'], true);
        // People in the network (hub members or those who accepted the Code in the bot) get its menu.
        if ($settled && $this->network->canUse($chatId) && $this->network->daoStatus($chatId) !== 'out') {
            $this->network->menu($chatId);
            return;
        }
        if ($r && $r['status'] === 'pending') {
            // Resends the rules, or marks an expired request for decline.
            $this->offer($id, true);
            $r = $this->row($id);
            if ($r && $r['status'] === 'pending') return;
            $settled = in_array($r['status'] ?? '', ['approved', 'superseded', 'declined'], true);
        }
        // Anyone else is invited into the network by accepting the Code; no group needed.
        if ($settled && !($r && $r['status'] === 'decline_pending')) {
            if ($showGuardianMenu) { $this->guardianMenu($chatId); return; }
            $this->network->welcome($chatId);
            return;
        }
        $this->bot->call('sendMessage', ['chat_id' => $chatId, 'text' => self::startStatusText($r)]);
    }

    public static function startStatusText(?array $r): string
    {
        return match ($r['status'] ?? null) {
            'approval_pending' => 'Согласие сохранено. Ждём подтверждения допуска от Telegram — это может занять несколько минут.',
            'decline_pending' => ($r['decision_reason'] ?? null) === 'expired'
                ? 'Срок ответа истёк, заявка будет отклонена. Вы можете подать новую заявку на вступление в группу.'
                : 'Отказ сохранён, заявка будет отклонена. Если передумаете, подайте новую заявку на вступление в группу.',
            'approved' => 'Заявка принята: вы допущены в группу.',
            'declined' => 'Заявка отклонена. Вы можете подать новую заявку на вступление в группу.',
            'needs_review' => ($r['outcome'] ?? null) === 'excluded_review'
                ? 'Согласие сохранено. Ранее вы были исключены из хаба, поэтому заявку рассмотрят организаторы.'
                : 'Заявка требует ручной проверки.',
            default => 'Активной заявки в хаб не найдено. Подайте заявку на вступление в группу заново.',
        };
    }

    private function join(array $update, array $r): string
    {
        if (!is_int($update['update_id'] ?? null) || $update['update_id'] < 0 ||
            !is_int($r['chat']['id'] ?? null) || (string)$r['chat']['id'] !== $this->config['chat_id'] ||
            !self::userId($r['from']['id'] ?? null) || ($r['from']['is_bot'] ?? false) === true ||
            !self::userId($r['user_chat_id'] ?? null) || !is_int($r['date'] ?? null) ||
            $r['date'] <= 0 || $r['date'] > $this->now() + 60) return 'ignored';
        // Only the normal Bot API join-request flow is supported (not a Mini App query).
        if (isset($r['query_id'])) return 'unsupported_join_query';
        $id = $this->locked((string)$r['from']['id'], function (array $slot) use ($r, $update) {
            if ($this->query('SELECT id FROM trh_requests WHERE telegram_update_id=?', [$update['update_id']])->fetch()) return null;
            if ($r['date'] < (int)$slot['latest_date'] ||
                ($r['date'] === (int)$slot['latest_date'] && $update['update_id'] <= (int)$slot['latest_update'])) return null;
            if ($slot['current_request_id']) {
                // Telegram decisions address chat+user, not a request ID. Cancel the
                // old worker intent before accepting any replacement application.
                $this->query("UPDATE trh_requests SET status='superseded',offer_state='none' WHERE id=? AND status IN ('pending','approval_pending','decline_pending','needs_review')",
                    [$slot['current_request_id']]);
            }
            $id = bin2hex(random_bytes(16));
            $this->query('INSERT INTO trh_requests(id,hub_id,telegram_user_id,telegram_update_id,user_chat_id,event_date,expires_at,code_version,offer_due_at,created_at) VALUES (?,?,?,?,?,?,?,?,?,?)',
                [$id, $this->config['hub_id'], (string)$r['from']['id'], $update['update_id'],
                    (string)$r['user_chat_id'], $r['date'], self::expiresAt($r['date'], $this->config['response_seconds']),
                    self::CODE_VERSION, $this->now(), $this->now()]);
            $this->query('UPDATE trh_slots SET current_request_id=?,latest_date=?,latest_update=? WHERE hub_id=? AND telegram_user_id=?',
                [$id, $r['date'], $update['update_id'], $this->config['hub_id'], (string)$r['from']['id']]);
            return $id;
        });
        if (!$id) return 'duplicate_or_stale';
        $excluded = $this->community->excludedAt((string)$r['from']['id']);
        if ($excluded !== null) {
            $this->community->notifyOperator('Заявка от ранее исключённого: ' .
                Community::displayName($this->community->person((string)$r['from']['id'])) . ', исключён ' . Community::date($excluded) .
                '. Ему отправлены правила с пометкой об исключении; если он их примет, решение будет за вами.');
        }
        $this->offer($id);
        return 'recorded';
    }

    private function callback(array $cb, int $updateId = 0): string
    {
        if (!is_string($cb['id'] ?? null) || !self::userId($cb['from']['id'] ?? null) ||
            !is_string($cb['data'] ?? null) || !preg_match('/^trh:(a|a2|r):([a-f0-9]{32})$/D', $cb['data'], $match)) return 'ignored';
        $reviewed = false;
        $accepted = false;
        $refresh = false;
        $resumeContact = false;
        $message = $this->locked((string)$cb['from']['id'], function (array $slot) use ($match, $updateId, &$reviewed, &$accepted, &$refresh, &$resumeContact) {
            $r = $this->query('SELECT * FROM trh_requests WHERE id=? AND hub_id=?',
                [$match[2], $this->config['hub_id']])->fetch();
            if (!$r || $slot['current_request_id'] !== $r['id'] || $slot['telegram_user_id'] !== $r['telegram_user_id'] ||
                $r['code_version'] !== self::CODE_VERSION) return 'Заявка уже обработана или недоступна.';
            if ($r['status']==='approval_pending' && $r['outcome']==='contact_wait' && in_array($match[1],['a','a2'],true)) {
                $resumeContact=true;
                return 'Кодекс уже принят. Завершите выбор личной связи.';
            }
            if ($r['status'] !== 'pending') return 'Заявка уже обработана или недоступна.';
            if ((int)$r['expires_at'] <= $this->now()) {
                $this->expire($r['id']);
                return 'Срок ответа истёк.';
            }
            if ($match[1] === 'r') {
                $this->query("UPDATE trh_requests SET status='decline_pending',decision_reason='refused',offer_state='none' WHERE id=?", [$r['id']]);
                return 'Отказ сохранён. Заявка будет отклонена.';
            }
            // The old button did not display the service-notification terms.
            if ($match[1] === 'a') {
                $refresh = true;
                return 'Условия приёма обновились. Прочитайте их в новом сообщении.';
            }
            // Commit evidence and local hub association BEFORE any Telegram approval.
            $this->query('INSERT INTO trh_consents(request_id,hub_id,telegram_user_id,code_version,accepted_at) VALUES (?,?,?,?,?)',
                [$r['id'], $r['hub_id'], $r['telegram_user_id'], self::CODE_VERSION, $this->now()]);
            $this->query('INSERT INTO trh_memberships(hub_id,telegram_user_id,latest_consent_id) VALUES (?,?,?) ON DUPLICATE KEY UPDATE latest_consent_id=VALUES(latest_consent_id)',
                [$r['hub_id'], $r['telegram_user_id'], $r['id']]);
            Broadcast::admissionConsent($this->db,$r['telegram_user_id'],$this->now(),$updateId);
            if ($this->community->excludedAt($r['telegram_user_id']) !== null) {
                // Previously excluded: consent is kept, the operator decides on admission.
                $this->query("UPDATE trh_requests SET status='needs_review',outcome='excluded_review',decision_reason='accepted',accepted_at=?,offer_state='none' WHERE id=?", [$this->now(), $r['id']]);
                $reviewed = true;
                return 'Согласие сохранено. Ранее вы были исключены из хаба, поэтому заявку рассмотрят организаторы.';
            }
            // Wait for an explicit contact choice. retry_at schedules reminders, never approval.
            $this->query("UPDATE trh_requests SET status='approval_pending',decision_reason='accepted',accepted_at=?,offer_state='queued',outcome='contact_wait',retry_at=? WHERE id=?",
                [$this->now(),$this->now(),$r['id']]);
            $accepted = true;
            return 'Согласие сохранено.';
        });
        // Best-effort UI acknowledgement has no bearing on the durable decision.
        $this->bot->call('answerCallbackQuery', ['callback_query_id' => $cb['id'], 'text' => $message]);
        if ($refresh) { $this->offer($match[2], true); return 'admission_terms_updated'; }
        $request = $this->row($match[2]);
        if ($reviewed && $request) {
            $excluded = $this->community->excludedAt($request['telegram_user_id']);
            $this->community->notifyOperator('Ранее исключённый ' . Community::displayName($this->community->person($request['telegram_user_id'])) .
                ($excluded !== null ? ' (исключён ' . Community::date($excluded) . ')' : '') . ' принял правила хаба. Допустить в группу?',
                ['reply_markup' => ['inline_keyboard' => [[
                    ['text' => 'Допустить', 'callback_data' => 'trh:o:a:' . $request['id']],
                    ['text' => 'Отклонить', 'callback_data' => 'trh:o:d:' . $request['id']],
                ]]]]);
            return 'handled';
        }
        if (($accepted||$resumeContact) && $request) {
            $target=(string)($cb['message']['chat']['id']??$request['offer_target']??$request['telegram_user_id']);
            // Use the known applicant chat, not an arbitrary callback message chat.
            if (!in_array($target,[$request['telegram_user_id'],$request['user_chat_id']],true))
                $target=(string)($request['offer_target']??$request['telegram_user_id']);
            $this->contactReminder($request['id'],true,$target);
        } elseif ($request && $request['telegram_user_id'] === (string)$cb['from']['id']) $this->decision($match[2]);
        return 'handled';
    }

    private function contactPrompt(array $r,string $target,bool $reminder=false): array
    {
        $text=($reminder?"Напоминание: Кодекс уже принят. Ваша заявка ожидает завершения.":"Правила приняты.").
            "\n\nЧтобы получать сообщения от Приёмной после вступления, активируйте личную связь с ботом. Если Telegram предложит — нажмите Start (Запустить).".
            "\n\nЕсли не хотите подключать связь, выберите «Вступить без активации». Пока вы не выберете один из вариантов, заявка останется в ожидании.";
        return $this->bot->call('sendMessage',['chat_id'=>$target,
            'text'=>$this->community->addressedTo($r['telegram_user_id'],$text),
            'reply_markup'=>['inline_keyboard'=>[[Broadcast::contactButton()],[['text'=>'Вступить без активации','callback_data'=>'trh:skipcontact:'.$r['id']]]]]]);
    }

    /** A separate reminder phase. Never release the admission on delivery failure or time alone. */
    public function contactReminder(string $id,bool $userInitiated=false,?string $target=null): void
    {
        if (!$userInitiated && $this->quietHours()) return;
        $initial=$this->row($id);
        if (!$initial) return;
        $r=$this->locked($initial['telegram_user_id'],function(array $slot)use($id,$userInitiated,$target){
            $r=$this->row($id);
            if (!$r||$slot['current_request_id']!==$id||$r['status']!=='approval_pending'||$r['outcome']!=='contact_wait') return null;
            // 'none' also covers unfinished requests from the previous deployment.
            if (!$userInitiated && (!in_array($r['offer_state'],['none','queued','sent'],true)||(int)$r['retry_at']>$this->now())) return null;
            $next=$this->now()+self::remindInterval((int)$r['accepted_at'],$this->now());
            $this->query("UPDATE trh_requests SET retry_at=?,offer_state='sent' WHERE id=?",[$next,$id]);
            $r['claimed_until']=$next;
            $r['target']=$target??$r['telegram_user_id'];
            return $r;
        });
        if (!$r) return;
        try {
            $result=$this->contactPrompt($r,$r['target'],!$userInitiated);
            // A temporary join-request chat may have expired. Try the normal private chat once.
            if (empty($result['ok']) && in_array((int)($result['error_code']??0),[400,403],true)
                && $r['target']!==$r['telegram_user_id'])
                $result=$this->contactPrompt($r,$r['telegram_user_id'],!$userInitiated);
        } catch (\Throwable $e) { $result=['ok'=>false,'error_code'=>0]; }
        if (!empty($result['ok'])) return;
        $code=(int)($result['error_code']??0);
        $this->locked($r['telegram_user_id'],function(array $slot)use($r,$code,$result){
            $current=$this->row($r['id']);
            if (!$current||$slot['current_request_id']!==$r['id']||$current['status']!=='approval_pending'
                ||$current['outcome']!=='contact_wait'||(int)$current['retry_at']!==$r['claimed_until']) return;
            if (in_array($code,[400,403],true)) {
                // No automatic sends to an inaccessible chat; /start or the original acceptance button resumes.
                $this->query("UPDATE trh_requests SET offer_state='awaiting_start',error_code=? WHERE id=?",
                    ['contact_'.$code,$r['id']]);
            } elseif ($code===429) {
                $this->query('UPDATE trh_requests SET retry_at=? WHERE id=?',
                    [max($r['claimed_until'],$this->now()+max(300,(int)($result['parameters']['retry_after']??0))),$r['id']]);
            }
        });
    }

    /** Release only this applicant's current consented request; never change notification consent. */
    private function finishContact(string $user,?string $expected=null,?int $messageDate=null): bool
    {
        $id=$this->locked($user,function(array $slot)use($expected,$messageDate){
            $id=$slot['current_request_id'];
            if (!$id || ($expected!==null && $id!==$expected)) return null;
            $r=$this->row($id);
            if (!$r || $r['status']!=='approval_pending' || $r['outcome']!=='contact_wait'
                || ($messageDate!==null && $messageDate<(int)$r['accepted_at'])) return null;
            $this->query("UPDATE trh_requests SET outcome='contact_ready',retry_at=0,offer_state='none',error_code=NULL WHERE id=?",[$id]);
            return $id;
        });
        if ($id===null) return false;
        $this->decision($id);
        return true;
    }

    private function skipContact(array $cb): string
    {
        if (!is_string($cb['id']??null)||!self::userId($cb['from']['id']??null)||($cb['from']['is_bot']??false)
            ||($cb['message']['chat']['type']??null)!=='private'
            ||!preg_match('/^trh:skipcontact:([a-f0-9]{32})$/D',(string)$cb['data'],$m)) return 'ignored';
        $done=$this->finishContact((string)$cb['from']['id'],$m[1]);
        $this->bot->call('answerCallbackQuery',['callback_query_id'=>$cb['id'],
            'text'=>$done?'Допуск продолжается.':'Заявка уже обработана или недоступна.']);
        return $done?'contact_skipped':'contact_skip_stale';
    }

    private function expire(string $id): void
    {
        $this->query("UPDATE trh_requests SET status='decline_pending',decision_reason='expired',offer_state='none' WHERE id=? AND status='pending'", [$id]);
    }

    private function row(string $id): ?array
    {
        $row = $this->query('SELECT * FROM trh_requests WHERE id=? AND hub_id=?', [$id, $this->config['hub_id']])->fetch();
        return $row ?: null;
    }

    /** Claim delivery durably before sending: a crash/timeout is never auto-replayed. */
    public function offer(string $id, bool $userInitiated = false): void
    {
        $initial = $this->row($id);
        if (!$initial) return;
        $r = $this->locked($initial['telegram_user_id'], function (array $slot) use ($id, $userInitiated) {
            $r = $this->row($id);
            if (!$r || $slot['current_request_id'] !== $id || $r['status'] !== 'pending') return null;
            if ((int)$r['expires_at'] <= $this->now()) { $this->expire($id); return null; }
            if (!$userInitiated && ($r['offer_state'] !== 'queued' || (int)$r['offer_due_at'] > $this->now())) return null;
            $r['offer_target'] = $userInitiated || $this->now() >= (int)$r['event_date'] + 295 ||
                $r['offer_target'] === $r['telegram_user_id'] ? $r['telegram_user_id'] : $r['user_chat_id'];
            $this->query("UPDATE trh_requests SET offer_state='awaiting_start',offer_target=?,offer_attempts=offer_attempts+1 WHERE id=?",
                [$r['offer_target'], $id]);
            return $r;
        });
        if (!$r) return;
        $result = $this->bot->call('sendMessage', $this->offerMessage($r));
        $this->locked($r['telegram_user_id'], function (array $slot) use ($id, $r, $result) {
            $current = $this->row($id);
            if ($slot['current_request_id'] !== $id || !$current || $current['status'] !== 'pending' ||
                (int)$current['offer_attempts'] !== (int)$r['offer_attempts'] + 1) return;
            $state = !empty($result['ok']) ? 'sent' : 'awaiting_start';
            $due = $this->now();
            $target = $r['offer_target'];
            $error = (int)($result['error_code'] ?? 0);
            if (empty($result['ok']) && (int)$current['offer_attempts'] < 5) {
                // 429 = flood limit; 0 = no usable answer (timeout, connection error); 5xx = Telegram side. Nothing
                // is known to be delivered, so try again with a growing delay (at most 5 attempts in total).
                if ($error === 429 || $error === 0 || $error >= 500) { $state = 'queued'; $due += $this->delay($current['offer_attempts'], $result); }
                elseif (in_array($error, [400, 403], true) && $target !== $r['telegram_user_id']) {
                    $state = 'queued'; $target = $r['telegram_user_id'];
                }
            }
            $this->query('UPDATE trh_requests SET offer_state=?,offer_due_at=?,offer_target=?,error_code=? WHERE id=?',
                [$state, $due, $target, empty($result['ok']) ? 'send_' . $error : null, $id]);
        });
    }

    private function offerMessage(array $r, string $prefix = ''): array
    {
        if ($this->community->excludedAt($r['telegram_user_id']) !== null) {
            $prefix .= "Ранее вы были исключены из хаба. Если вы примете правила, заявку рассмотрят организаторы.\n\n";
        }
        return [
            'chat_id' => $r['offer_target'],
            'text' => $this->community->addressedTo($r['telegram_user_id'],$prefix . $this->config['title'] . "\n\n" . self::CODE .
                "\n\nЭто правила общения в хабе. Согласие не означает вступления в ДАО Русь.\n\n" . Broadcast::ADMISSION_NOTICE . "\n\nВы принимаете эти условия?\n\nЕсли кнопка не отвечает, подождите несколько минут: возможны задержки из-за перебоев в доступе к Telegram"),
            'reply_markup' => ['inline_keyboard' => [[
                ['text' => 'Принимаю', 'callback_data' => 'trh:a2:' . $r['id']],
                ['text' => 'Не принимаю', 'callback_data' => 'trh:r:' . $r['id']],
            ]]],
        ];
    }

    /** Stored as expires_at when response_seconds is 0: the request never expires. 2100-01-01 UTC. */
    public const NO_EXPIRY = 4102444800;

    public static function expiresAt(int $eventDate, int $responseSeconds): int
    {
        return $responseSeconds === 0 ? self::NO_EXPIRY : $eventDate + $responseSeconds;
    }

    /** Hourly reminders, regardless of the age of the application. */
    public const REMIND_EVERY = 3600;

    public static function remindInterval(int $eventDate, int $now): int
    {
        return self::REMIND_EVERY;
    }

    /** No reminders at night, Moscow time: hours [23:00, 09:00). */
    public function quietHours(): bool
    {
        $hour = (int)gmdate('G', $this->now() + 10800);
        return $hour >= 23 || $hour < 9;
    }

    /**
     * Resends the rules with a reminder header to an applicant who has not answered.
     * The time of the last message is kept in offer_due_at (unused once an offer is sent);
     * it is claimed before sending, so a crash or timeout never produces a burst.
     */
    public function remind(string $id): void
    {
        if ($this->quietHours()) return;
        $initial = $this->row($id);
        if (!$initial) return;
        $r = $this->locked($initial['telegram_user_id'], function (array $slot) use ($id) {
            $r = $this->row($id);
            if (!$r || $slot['current_request_id'] !== $id || $r['status'] !== 'pending' || $r['offer_state'] !== 'sent') return null;
            if ((int)$r['expires_at'] <= $this->now()) { $this->expire($id); return null; }
            if ((int)$r['offer_due_at'] + self::remindInterval((int)$r['event_date'], $this->now()) > $this->now()) return null;
            $this->query('UPDATE trh_requests SET offer_due_at=? WHERE id=?', [$this->now(), $id]);
            return $r;
        });
        if (!$r) return;
        $result = $this->bot->call('sendMessage', $this->offerMessage($r, "Напоминание: ваша заявка в хаб ждёт ответа. Если хотите подумать — не спешите.\n\n"));
        $code = (int)($result['error_code'] ?? 0);
        if (empty($result['ok']) && in_array($code,[400,403],true)) {
            // Telegram refuses: the applicant never started the bot (after the 5-minute join-request
            // window the bot may not write first) or blocked it. Stop reminding; /start resends the rules.
            $this->locked($r['telegram_user_id'], function (array $slot) use ($id,$code) {
                $current = $this->row($id);
                if ($slot['current_request_id'] !== $id || !$current || $current['status'] !== 'pending' || $current['offer_state'] !== 'sent') return;
                $this->query("UPDATE trh_requests SET offer_state='awaiting_start',error_code=? WHERE id=?", ['remind_'.$code,$id]);
            });
        } elseif (empty($result['ok']) && ($code === 0 || $code === 429 || $code >= 500)) {
            // Timeout, flood limit or Telegram-side error: the time was claimed before sending, so without this the
            // reminder would be skipped for a whole interval. Move it back so the next try is in a few minutes.
            $retry = max(300, (int)($result['parameters']['retry_after'] ?? 0));
            $this->locked($r['telegram_user_id'], function (array $slot) use ($id, $retry) {
                $current = $this->row($id);
                if ($slot['current_request_id'] !== $id || !$current || $current['status'] !== 'pending' || $current['offer_state'] !== 'sent') return;
                $this->query('UPDATE trh_requests SET offer_due_at=? WHERE id=?',
                    [$this->now() - self::remindInterval((int)$current['event_date'], $this->now()) + $retry, $id]);
            });
        }
    }

    private function delay(int $attempts, array $result): int
    {
        return max(min(3600, 5 * (2 ** min($attempts, 9))), max(0, (int)($result['parameters']['retry_after'] ?? 0)));
    }

    public function decision(string $id): void
    {
        $initial = $this->row($id);
        if (!$initial) return;
        $greet=$this->locked($initial['telegram_user_id'], function (array $slot) use ($id) {
            $r = $this->row($id);
            if (!$r || $slot['current_request_id'] !== $id || (int)$r['retry_at'] > $this->now()) return;
            if ($r['status'] === 'pending' && (int)$r['expires_at'] <= $this->now()) {
                $this->expire($id); $r = $this->row($id);
            }
            if (!in_array($r['status'], ['approval_pending', 'decline_pending'], true)) return;
            $approve = $r['status'] === 'approval_pending';
            // contact_wait is not an approval intent, even after its reminder deadline.
            if ($approve&&$r['outcome']==='contact_wait') return;
            $newAdmission=$approve&&$r['outcome']==='contact_ready';
            if ($approve && !$this->query('SELECT request_id FROM trh_consents WHERE request_id=?', [$id])->fetch()) {
                throw new \RuntimeException('Missing consent');
            }
            $result = $this->bot->call($approve ? 'approveChatJoinRequest' : 'declineChatJoinRequest',
                ['chat_id' => $this->config['chat_id'], 'user_id' => (int)$r['telegram_user_id']]);
            $status = $approve ? 'approved' : 'declined';
            $outcome = 'confirmed';
            if (empty($result['ok'])) {
                $member = $this->bot->call('getChatMember', ['chat_id' => $this->config['chat_id'], 'user_id' => (int)$r['telegram_user_id']]);
                $joined = !empty($member['ok']) && (in_array($member['result']['status'] ?? '', ['member','administrator','creator'], true) ||
                    (($member['result']['status'] ?? '') === 'restricted' && !empty($member['result']['is_member'])));
                $error = (int)($result['error_code'] ?? 0);
                if ($approve && $joined) $outcome = 'already_member';
                elseif (!$approve && $joined) { $status = 'needs_review'; $outcome = 'external_approval'; }
                elseif (!$approve && !empty($member['ok']) && str_contains(strtoupper($result['description'] ?? ''), 'HIDE_REQUESTER_MISSING')) {
                    $outcome = 'already_handled';
                } elseif (($error === 0 || $error === 429 || $error >= 500) && (int)$r['attempts'] < 9) {
                    $this->query('UPDATE trh_requests SET attempts=attempts+1,retry_at=?,error_code=? WHERE id=?',
                        [$this->now() + $this->delay((int)$r['attempts'] + 1, $result), 'decision_' . $error, $id]);
                    return;
                } else { $status = 'needs_review'; $outcome = 'telegram_' . $error; }
            }
            $this->query('UPDATE trh_requests SET status=?,outcome=?,attempts=attempts+1,error_code=NULL WHERE id=?', [$status, $outcome, $id]);
            return $newAdmission&&$status==='approved'?$r['telegram_user_id']:null;
        });
        if (is_string($greet)) {
            // A greeting is best effort, after the confirmed admission and outside the lock.
            try {$this->network->greeting($greet);} catch (\Throwable $e) {error_log('Hub greeting failed');}
        }
    }

    /** One bounded cron batch. No always-running worker or public cron endpoint. */
    public function tick(int $limit = 20): void
    {
        // Deleting old summaries is silent, so it is done at night too.
        $this->counted(fn() => $this->sweepReputationPosts());
        $rows = $this->query("SELECT id FROM trh_requests WHERE hub_id=? AND ((status='pending' AND (expires_at<=? OR (offer_state='queued' AND offer_due_at<=?))) OR (status IN ('approval_pending','decline_pending') AND (outcome IS NULL OR outcome<>'contact_wait') AND retry_at<=?)) ORDER BY created_at LIMIT " . max(1, min(50, $limit)),
            [$this->config['hub_id'], $this->now(), $this->now(), $this->now()])->fetchAll();
        foreach ($rows as $r) { $this->decision($r['id']); $this->offer($r['id']); }
        if ($this->quietHours()) return;
        $contacts=$this->query("SELECT id FROM trh_requests WHERE hub_id=? AND status='approval_pending' AND outcome='contact_wait' AND offer_state IN ('none','queued','sent') AND retry_at<=? ORDER BY retry_at LIMIT ".max(1,min(50,$limit)),
            [$this->config['hub_id'],$this->now()])->fetchAll();
        foreach($contacts as $r) $this->contactReminder($r['id']);
        // Same hourly interval as remindInterval(), for new and old requests alike.
        $now = $this->now();
        $due = $this->query("SELECT id FROM trh_requests WHERE hub_id=? AND offer_state='sent' AND status='pending' AND expires_at>? AND offer_due_at<=? ORDER BY offer_due_at LIMIT " . max(1, min(50, $limit)),
            [$this->config['hub_id'], $now, $now - self::REMIND_EVERY])->fetchAll();
        foreach ($due as $r) $this->remind($r['id']);
        $this->network->tick(false);
        $multi = count($this->groups) > 0;
        $this->counted(fn() => $this->reputationSignals($this->reputation, $this->community, $multi ? $this->network->mainTitle() : null));
        foreach ($this->groups as $g) $this->counted(fn() => $this->reputationSignals($g['reputation'], $g['community'], $g['title']));
        $this->counted(fn() => $this->reputationNews());
        $this->counted(fn() => $this->vote->tick());
    }

    /**
     * Summaries in the hub group (decision of 25 Nov 2026): an hour after the first change of a person's reputation,
     * one message in reply to the last message of his that got a reaction: «Имя (@username), ваша репутация в хабе
     * выросла на 5 и теперь составляет 17. Слава Руси!» with the button «Рейтинг хаба». Likes and dislikes within
     * the hour cancel out; a net change of zero is not announced. The hour also blurs who reacted. Not sent at night
     * (tick() returns before this), so the night's changes go out after 9:00. The operator is never announced:
     * anonymous admin messages are counted as his, and a reply would name him.
     */
    private function reputationNews(): string
    {
        $operator = (string)($this->config['operator_chat_id'] ?? '');
        $bot = is_string($this->config['bot_username'] ?? null) && preg_match('/^[A-Za-z0-9_]{5,32}$/D', $this->config['bot_username']) ? $this->config['bot_username'] : 'Daorus_bot';
        $sent = 0;
        foreach ($this->reputation->dueNews() as $n) {
            if (!$this->reputation->claimNews($n)) continue;
            $user = (string)$n['user_id'];
            $delta = (int)$n['delta'];
            if ($delta === 0 || $user === $operator || !$this->network->canUse($user)) continue;
            $name = self::ownName($this->community->person($user));
            if ($name === null) continue;
            $params = ['chat_id' => $this->config['chat_id'], 'text' => Reputation::newsText($name, $delta, $this->reputation->net($user)),
                'reply_parameters' => ['message_id' => (int)$n['message_id'], 'allow_sending_without_reply' => true],
                'reply_markup' => ['inline_keyboard' => [[['text' => 'Рейтинг хаба', 'url' => "https://t.me/$bot?start=top"]]]]];
            if ($n['thread_id'] !== null) $params['message_thread_id'] = (int)$n['thread_id'];
            $r = $this->bot->call('sendMessage', $params);
            if (!empty($r['ok']) && is_int($r['result']['message_id'] ?? null)) {
                $this->reputation->rememberPost($r['result']['message_id']);
                $sent++;
            }
        }
        return 'news_' . $sent;
    }

    /** Deletes summaries older than 5 minutes. A summary Telegram no longer has (deleted by hand, too old) is forgotten. */
    private function sweepReputationPosts(): string
    {
        $deleted = 0;
        foreach ($this->reputation->duePosts() as $id) {
            $r = $this->bot->call('deleteMessage', ['chat_id' => $this->config['chat_id'], 'message_id' => $id]);
            // No answer from Telegram (code 0 from the adapter): try again on the next pass. Any real answer settles it.
            if (empty($r['ok']) && (int)($r['error_code'] ?? 0) === 0) continue;
            $this->reputation->forgetPost($id);
            if (!empty($r['ok'])) $deleted++;
        }
        return 'deleted_' . $deleted;
    }

    /** The person's own Telegram name with @username; only @username when there is no name; null when neither is known. */
    private static function ownName(?array $p): ?string
    {
        $name = trim(($p['first_name'] ?? '') . ' ' . ($p['last_name'] ?? ''));
        $user = !empty($p['username']) ? '@' . $p['username'] : '';
        if ($name === '') return $user !== '' ? $user : null;
        return $user !== '' ? "$name ($user)" : $name;
    }

    /**
     * Dislikes from at least a third of the group's ACTIVE people over 30 days are a reason to look into a case,
     * never a decision: the operator is told once per person per 30 days, and so is the person. Exclusion
     * is decided by a vote of the people, not by the counter. Quiet hours are respected: tick() returns before this.
     */
    private function reputationSignals(Reputation $reputation, Community $community, ?string $title = null): string
    {
        $candidates = $reputation->dislikeCandidates();
        if (!$candidates) return 'no_candidates';
        $active = $reputation->activePeople();
        $need = Reputation::threshold($active);
        $operator = $this->config['operator_chat_id'] ?? null;
        if (!self::userId($operator)) return 'no_operator';
        $signalled = 0;
        foreach ($candidates as $c) {
            $user = (string)$c['author_id'];
            if ((int)$c['people'] < $need || $user === (string)$operator || $reputation->alertedRecently($user)) continue;
            $told = $this->bot->call('sendMessage', ['chat_id' => (string)$user, 'text' =>
                'За последние 30 дней под вашими сообщениями ' . ($title === null ? 'в группе' : 'в чате «' . $title . '»') . ' набралось много дизлайков от разных людей. Это не решение и не наказание: организаторы посмотрят, в чём дело. ' .
                'Если хотите что-то пояснить, напишите сюда, сообщение дойдёт до них.']);
            $sent = $this->bot->call('sendMessage', ['chat_id' => $operator, 'text' =>
                'Сигнал по дизлайкам' . ($title === null ? '' : ' (' . $title . ')') . ': ' . Community::displayName($community->person($user)) . ' получил дизлайки от ' . (int)$c['people'] .
                " разных людей за 30 дней (порог $need: треть от $active активных за этот срок). Это повод разобраться, а не решение: исключение решается голосованием. " .
                (!empty($told['ok']) ? 'Человеку об этом написано.' : 'Написать человеку бот не смог (он не запускал бота).')]);
            // Only a delivered signal is remembered: otherwise the next tick tries again.
            if (!empty($sent['ok'])) { $reputation->markAlerted($user, (int)$c['people']); $signalled++; }
        }
        return 'signals_' . $signalled;
    }
}
