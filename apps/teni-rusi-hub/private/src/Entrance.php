<?php
declare(strict_types=1);
namespace TeniRusi;

use PDO;

/**
 * The dialogue between an applicant and the DAO chat («Приёмная»): who a post is about, the decision
 * «Принять», answers of members, the applicant's own messages, and what has become of each of them.
 * People decide; the bot carries the decision out and keeps reminding until the person reacts.
 * Stored: numbers of messages, Telegram IDs, times, the unused invite link. Never message texts.
 */
final class Entrance
{
    public const GREETING = "Добро пожаловать в ДАО Русь. Мы прочли вашу анкету и рады вам.\n\nГлавное здесь — быть вместе. Начните с простого: зайдите в «Соты», назовите свой город и скажите, что вам интересно.";
    private const MEDIA = ['photo', 'video', 'document', 'audio', 'animation', 'voice', 'sticker', 'video_note'];
    private const NUDGE_AFTER = 86400;
    private const DAILY_MESSAGES = 30;
    private $clock;
    private $membership;

    /** $membership: fn(string $user): 'in' | 'out' | 'unknown' | 'none' — is he in the DAO chat now. */
    public function __construct(private PDO $db, private Bot $bot, private Community $community, callable $clock, callable $membership,
        private string $mainHub, private string $hub, private string $chat, private int $thread)
    {
        $this->clock = $clock;
        $this->membership = $membership;
    }

    private function now(): int { return ($this->clock)(); }
    private function status(string $user): string { return ($this->membership)($user); }
    private function query(string $sql, array $params = []): \PDOStatement
    {
        $q = $this->db->prepare($sql);
        $q->execute($params);
        return $q;
    }
    private function name(string $user): string { return Community::displayName($this->community->person($user)); }
    private static function button(string $text, string $data): array { return ['text' => $text, 'callback_data' => $data]; }
    private static function keys(array $rows): array { return ['reply_markup' => ['inline_keyboard' => $rows]]; }

    /** Every 3 hours on the first day, then daily, without an end: only a reaction, a refusal or a block stops it. */
    public static function interval(int $sentAt, int $now): int { return $now - $sentAt < 86400 ? 10800 : 86400; }

    /** A message in the «Приёмная» topic. Topic 1 is the General topic: Telegram wants no thread id for it. */
    private function toChat(string $text, ?int $replyTo = null, array $extra = []): array
    {
        return $this->bot->call('sendMessage', ['chat_id' => $this->chat, 'text' => $text] + $extra +
            ($this->thread > 1 ? ['message_thread_id' => $this->thread] : []) +
            ($replyTo !== null ? ['reply_parameters' => ['message_id' => $replyTo, 'allow_sending_without_reply' => true]] : []));
    }

    // ---- The post ------------------------------------------------------------------------

    public static function postButtons(): array { return self::keys([[self::button('Принять', 'trh:e:a')]]); }

    public function posted(string $user, int $messageId): void
    {
        $this->query('REPLACE INTO trh_entrance_posts(hub_id,message_id,telegram_user_id,posted_at) VALUES (?,?,?,?)', [$this->hub, $messageId, $user, $this->now()]);
    }

    private function post(int $messageId): ?array
    {
        return $this->query('SELECT * FROM trh_entrance_posts WHERE hub_id=? AND message_id=?', [$this->hub, $messageId])->fetch() ?: null;
    }

    /** The last post about a person: his messages continue it. */
    private function lastPost(string $user): ?int
    {
        $id = $this->query('SELECT message_id FROM trh_entrance_posts WHERE hub_id=? AND telegram_user_id=? ORDER BY posted_at DESC,message_id DESC LIMIT 1', [$this->hub, $user])->fetchColumn();
        return $id === false ? null : (int)$id;
    }

    public function hasPost(string $user): bool { return $this->lastPost($user) !== null; }

    private function dropPostButton(int $messageId): void
    {
        $this->bot->call('editMessageReplyMarkup', ['chat_id' => $this->chat, 'message_id' => $messageId, 'reply_markup' => ['inline_keyboard' => []]]);
    }

    // ---- What was sent to the applicant --------------------------------------------------

    private function note(string $id): ?array { return $this->query('SELECT * FROM trh_entrance_notes WHERE id=?', [$id])->fetch() ?: null; }

    private function openNotes(string $user, string $kind): array
    {
        return $this->query("SELECT * FROM trh_entrance_notes WHERE hub_id=? AND telegram_user_id=? AND kind=? AND state IN ('sent','blocked') ORDER BY sent_at DESC", [$this->hub, $user, $kind])->fetchAll();
    }

    private function newNote(string $user, string $kind, string $head, ?string $link = null): string
    {
        $id = bin2hex(random_bytes(16));
        $this->query("INSERT INTO trh_entrance_notes(id,hub_id,telegram_user_id,kind,state,head,link,sent_at) VALUES (?,?,?,?,'sent',?,?,?)",
            [$id, $this->hub, $user, $kind, mb_substr($head, 0, 700), $link, $this->now()]);
        return $id;
    }

    /** The one status line in the topic is edited as things change, so the topic is not littered. */
    private function show(array $n, string $state): void
    {
        if ($n['status_message_id'] === null) return;
        $this->bot->call('editMessageText', ['chat_id' => $this->chat, 'message_id' => (int)$n['status_message_id'], 'text' => $n['head'] . $state]);
    }

    /** Records the result of the first sending and puts the status line under $replyTo. */
    private function sent(string $id, array $result, int $replyTo, string $ok): string
    {
        $n = $this->note($id);
        $error = (int)($result['error_code'] ?? 0);
        $blocked = empty($result['ok']) && in_array($error, [400, 403], true);
        // No clear answer from Telegram: it may or may not have arrived, so the first reminder goes out at once.
        $remind = $blocked ? null : (!empty($result['ok']) ? $this->now() + self::interval($this->now(), $this->now()) : $this->now());
        $this->query('UPDATE trh_entrance_notes SET state=?,private_message_id=?,remind_at=? WHERE id=?',
            [$blocked ? 'blocked' : 'sent', $result['result']['message_id'] ?? null, $remind, $id]);
        $text = $blocked ? self::blockedText() : (!empty($result['ok']) ? $ok : 'Telegram не подтвердил доставку, повторю.');
        $status = $this->toChat($n['head'] . $text, $replyTo, ['disable_notification' => true]);
        if (is_int($status['result']['message_id'] ?? null)) $this->query('UPDATE trh_entrance_notes SET status_message_id=? WHERE id=?', [$status['result']['message_id'], $id]);
        return $blocked ? 'blocked' : 'sent';
    }

    private static function blockedText(): string { return 'Не доставлено: человек закрыл чат с ботом. Напишите ему лично. Если он вернётся к боту, я отправлю снова.'; }

    private static function acceptKeys(array $n, bool $withRefusal): array
    {
        $rows = [[['text' => 'Вступить в чат', 'url' => $n['link']]]];
        if ($withRefusal) $rows[] = [self::button('Передумал', 'trh:e:w:' . $n['id'])];
        return self::keys($rows);
    }

    // ---- Buttons -------------------------------------------------------------------------

    public function callback(array $cb): string
    {
        $from = $cb['from'] ?? [];
        if (!is_string($cb['id'] ?? null) || !Hub::userId($from['id'] ?? null) || ($from['is_bot'] ?? false) === true) return 'ignored';
        $answer = fn(string $t, bool $alert = false) => $this->bot->call('answerCallbackQuery', ['callback_query_id' => $cb['id'], 'text' => $t, 'show_alert' => $alert]);
        $user = (string)$from['id'];
        $chat = $cb['message']['chat'] ?? [];
        $messageId = $cb['message']['message_id'] ?? null;
        if (!is_int($messageId)) return 'ignored';
        if ($cb['data'] === 'trh:e:a') {
            if ((string)($chat['id'] ?? '') !== $this->chat) return 'ignored';
            return $this->accept($user, $from, $messageId, $answer);
        }
        if (($chat['type'] ?? null) !== 'private' || (string)($chat['id'] ?? '') !== $user || !preg_match('/^trh:e:([rw]):([a-f0-9]{32})$/D', (string)$cb['data'], $m)) return 'ignored';
        $n = $this->note($m[2]);
        if (!$n || $n['hub_id'] !== $this->hub || $n['telegram_user_id'] !== $user) { $answer('Недоступно'); return 'entrance_denied'; }
        if ($m[1] === 'r') {
            $answer('Спасибо');
            $this->bot->call('editMessageReplyMarkup', ['chat_id' => $user, 'message_id' => $messageId, 'reply_markup' => ['inline_keyboard' => []]]);
            foreach ($this->openNotes($user, 'answer') as $open) $this->finish($open, 'Прочитано.');
            return 'entrance_read';
        }
        if ($n['kind'] !== 'accept' || !in_array($n['state'], ['sent', 'blocked'], true)) { $answer('Уже неактуально'); return 'entrance_stale'; }
        $answer('Хорошо');
        $this->finish($n, 'Передумал вступать.', 'withdrawn');
        if ($n['link'] !== null) $this->bot->call('revokeChatInviteLink', ['chat_id' => $this->chat, 'invite_link' => $n['link']]);
        // The application is over: /start opens a new one.
        $this->query('UPDATE trh_net SET dao_intro_posted_at=NULL WHERE hub_id=? AND telegram_user_id=?', [$this->mainHub, $user]);
        $this->bot->call('editMessageText', ['chat_id' => $user, 'message_id' => $messageId, 'text' => 'Хорошо, больше не напоминаю. Если захотите вернуться, нажмите /start.']);
        return 'entrance_withdrawn';
    }

    private function finish(array $n, string $text, string $state = 'done'): void
    {
        $q = $this->query("UPDATE trh_entrance_notes SET state=?,remind_at=NULL,link=NULL WHERE id=? AND state IN ('sent','blocked')", [$state, $n['id']]);
        if ($q->rowCount() === 1) $this->show($n, $text);
    }

    /** Any member of the DAO chat may accept. The first press counts. */
    private function accept(string $member, array $from, int $messageId, callable $answer): string
    {
        $post = $this->post($messageId);
        if (!$post) { $answer('Анкета не найдена. Ответьте на неё сообщением со ссылкой.', true); return 'accept_unknown'; }
        $who = $this->bot->call('getChatMember', ['chat_id' => $this->chat, 'user_id' => (int)$member])['result'] ?? [];
        if (!in_array($who['status'] ?? null, ['creator', 'administrator', 'member'], true) && !(($who['status'] ?? null) === 'restricted' && !empty($who['is_member']))) {
            $answer('Не удалось подтвердить, что вы в чате ДАО. Попробуйте ещё раз.', true); return 'accept_denied';
        }
        $user = $post['telegram_user_id'];
        if ($user === $member) { $answer('Себя принять нельзя', true); return 'accept_denied'; }
        if ($this->status($user) === 'in') { $this->joined($user); $answer('Уже в чате'); return 'accept_already_in'; }
        if ($this->query('UPDATE trh_entrance_posts SET accepted_at=? WHERE hub_id=? AND message_id=? AND accepted_at IS NULL', [$this->now(), $this->hub, $messageId])->rowCount() !== 1) {
            $answer('Уже принят'); return 'accept_repeated';
        }
        $id = null;
        try {
            $made = $this->bot->call('createChatInviteLink', ['chat_id' => $this->chat, 'member_limit' => 1, 'name' => 'Приёмная']);
            $link = $made['result']['invite_link'] ?? null;
            if (empty($made['ok']) || !is_string($link) || !str_starts_with($link, 'https://t.me/')) {
                $this->query('UPDATE trh_entrance_posts SET accepted_at=NULL WHERE hub_id=? AND message_id=?', [$this->hub, $messageId]);
                $answer('Не удалось создать ссылку. Проверьте, что у бота есть право приглашать, или ответьте на анкету сообщением со ссылкой.', true);
                return 'accept_no_link';
            }
            // An anonymous administrator stays anonymous.
            $by = !empty($who['is_anonymous']) ? 'администратор' : Community::displayName($from);
            $this->query("UPDATE trh_entrance_notes SET remind_at=NULL WHERE hub_id=? AND telegram_user_id=? AND kind='answer'", [$this->hub, $user]);
            $id = $this->newNote($user, 'accept', 'Принят: ' . $this->name($user) . '. Решение: ' . $by . ".\n", $link);
        } catch (\Throwable $e) {
            if ($id === null) $this->query('UPDATE trh_entrance_posts SET accepted_at=NULL WHERE hub_id=? AND message_id=?', [$this->hub, $messageId]);
            throw $e;
        }
        $this->answered($messageId);
        $result = $this->bot->call('sendMessage', ['chat_id' => $user, 'text' => self::GREETING] + self::acceptKeys($this->note($id), false));
        $answer('Принят');
        $this->dropPostButton($messageId);
        return 'accept_' . $this->sent($id, $result, $messageId, 'Приглашение доставлено, ждём в чате.');
    }

    private function answered(int $postId): void
    {
        $this->query('UPDATE trh_entrance_posts SET answered_at=COALESCE(answered_at,?) WHERE hub_id=? AND message_id=?', [$this->now(), $this->hub, $postId]);
    }

    // ---- Messages both ways --------------------------------------------------------------

    /**
     * A reply in the DAO chat to the applicant's post, or to a message of his that the bot passed on, goes to him
     * in private. The person is found by the number of the message; for posts made before this was kept, by the mention inside.
     * Null when the message is not such a reply.
     */
    public function reply(array $m): ?string
    {
        $to = $m['reply_to_message'] ?? null;
        $from = $m['from'] ?? [];
        if (!is_array($to) || !is_int($to['message_id'] ?? null) || !is_int($m['message_id'] ?? null) || ($to['from']['is_bot'] ?? false) !== true || !empty($m['is_automatic_forward'])) return null;
        $text = is_string($m['text'] ?? null) && trim($m['text']) !== '' ? $m['text'] : null;
        if ($text === null && !array_filter(self::MEDIA, fn($k) => isset($m[$k]))) return null;
        // A person, an anonymous administrator or a channel speaking in the chat; never another bot.
        if (($from['is_bot'] ?? false) === true && !isset($m['sender_chat']) && ($from['id'] ?? null) !== Reputation::ANONYMOUS_ADMIN_BOT) return null;
        $post = $this->post($to['message_id']);
        $user = $post['telegram_user_id'] ?? null;
        if ($user === null) {
            $user = $this->query('SELECT sender_chat_id FROM trh_relays WHERE hub_id=? AND operator_message_id=?', [$this->hub, $to['message_id']])->fetchColumn() ?: null;
            if ($user === null && is_string($to['text'] ?? null) && str_starts_with($to['text'], 'Новый человек в Приёмной:')) {
                foreach ($to['entities'] ?? [] as $en) {
                    if (is_array($en) && ($en['type'] ?? null) === 'text_mention' && Hub::userId($en['user']['id'] ?? null)) { $user = (string)$en['user']['id']; break; }
                }
                if ($user === null) {
                    $this->toChat('Не передано: в этой старой анкете не сохранилось, чья она. Напишите человеку лично.', $m['message_id']);
                    return 'entrance_reply_unknown';
                }
            }
        }
        if ($user === null || (string)($from['id'] ?? '') === $user) return null;
        // He is in the chat already and reads it himself.
        if ($this->status($user) === 'in') return null;
        $postId = $post ? $to['message_id'] : $this->lastPost($user);
        if ($postId !== null) $this->answered($postId);
        $waiting = $this->openNotes($user, 'accept') !== [];
        // One stream of reminders per person: the newest answer speaks for the earlier ones.
        $this->query("UPDATE trh_entrance_notes SET remind_at=NULL WHERE hub_id=? AND telegram_user_id=? AND kind='answer'", [$this->hub, $user]);
        $id = $this->newNote($user, 'answer', '');
        $keys = self::keys([[self::button('Прочитал', 'trh:e:r:' . $id)]]);
        $result = $this->pass($user, "Ответ участников ДАО:", [], $m, $text, $keys);
        $state = $this->sent($id, $result, $m['message_id'], 'Доставлено кандидату.');
        if ($waiting) $this->query('UPDATE trh_entrance_notes SET remind_at=NULL WHERE id=?', [$id]);
        return $state === 'blocked' ? 'entrance_reply_failed' : 'entrance_reply_delivered';
    }

    /** Text goes as one message under $head; media, and text too long for that, as the head and a copy. Returns the last result; IDs go to $ids. */
    private function pass(string $chat, string $head, array $headEntities, array $m, ?string $text, array $extra, array &$ids = []): array
    {
        if ($text !== null && Community::u16($head . "\n\n" . $text) <= 4096) {
            $entities = $headEntities;
            foreach ($m['entities'] ?? [] as $en) {
                if (is_array($en) && is_int($en['offset'] ?? null) && is_int($en['length'] ?? null)) $entities[] = ['offset' => $en['offset'] + Community::u16($head . "\n\n")] + $en;
            }
            $r = $this->bot->call('sendMessage', ['chat_id' => $chat, 'text' => $head . "\n\n" . $text] + ($entities ? ['entities' => $entities] : []) + $extra);
        } else {
            $first = $this->bot->call('sendMessage', ['chat_id' => $chat, 'text' => $head] + ($headEntities ? ['entities' => $headEntities] : []) + array_diff_key($extra, ['reply_markup' => 1]));
            if (empty($first['ok'])) return $first;
            if (is_int($first['result']['message_id'] ?? null)) $ids[] = $first['result']['message_id'];
            $r = $this->bot->call('copyMessage', ['chat_id' => $chat, 'from_chat_id' => $m['chat']['id'], 'message_id' => $m['message_id']] + $extra);
        }
        if (is_int($r['result']['message_id'] ?? null)) $ids[] = $r['result']['message_id'];
        return $r;
    }

    /** What an applicant writes to the bot after his application goes to the topic, under his post. Null when he is not such an applicant. */
    public function fromApplicant(array $m): ?string
    {
        $user = (string)$m['from']['id'];
        $text = is_string($m['text'] ?? null) && trim($m['text']) !== '' ? $m['text'] : null;
        if ($text !== null && str_starts_with($text, '/')) return null;
        if ($text === null && !array_filter(self::MEDIA, fn($k) => isset($m[$k]))) return null;
        $open = $this->query('SELECT dao_intro_posted_at FROM trh_net WHERE hub_id=? AND telegram_user_id=?', [$this->mainHub, $user])->fetchColumn();
        $post = $open ? $this->lastPost($user) : null;
        if ($post === null || $this->status($user) !== 'out') return null;
        $say = fn(string $t) => $this->bot->call('sendMessage', ['chat_id' => $user, 'text' => $t]);
        $count = (int)$this->query('SELECT COUNT(*) FROM trh_relays WHERE hub_id=? AND sender_chat_id=? AND created_at>?', [$this->hub, $user, $this->now() - 86400])->fetchColumn();
        if ($count >= self::DAILY_MESSAGES) { $say('На сегодня достаточно сообщений. Участники ответят вам здесь.'); return 'applicant_limit'; }
        $name = $this->name($user);
        $extra = ['reply_parameters' => ['message_id' => $post, 'allow_sending_without_reply' => true]] + ($this->thread > 1 ? ['message_thread_id' => $this->thread] : []);
        $ids = [];
        $r = $this->pass($this->chat, $name . ' пишет:', [], $m, $text, $extra, $ids);
        foreach ($ids as $id) $this->query('REPLACE INTO trh_relays(hub_id,operator_message_id,sender_chat_id,created_at) VALUES (?,?,?,?)', [$this->hub, $id, $user, $this->now()]);
        // Writing back is the best proof that the answers were seen.
        foreach ($this->openNotes($user, 'answer') as $n) $this->finish($n, 'Прочитано, ответил.');
        $say(empty($r['ok']) ? 'Не удалось передать сообщение. Повторите позже.' : 'Передано участникам ДАО в Приёмную.');
        return empty($r['ok']) ? 'applicant_failed' : 'applicant_passed';
    }

    // ---- Later ---------------------------------------------------------------------------

    /** He is in the DAO chat: everything open about him is settled, whichever way he got in. */
    public function joined(string $user): void
    {
        foreach ($this->openNotes($user, 'accept') as $n) $this->finish($n, 'Вошёл в чат.');
        foreach ($this->openNotes($user, 'answer') as $n) $this->finish($n, 'Вошёл в чат.');
        foreach ($this->query('SELECT message_id FROM trh_entrance_posts WHERE hub_id=? AND telegram_user_id=? AND accepted_at IS NULL', [$this->hub, $user])->fetchAll() as $p) $this->dropPostButton((int)$p['message_id']);
        $this->query('UPDATE trh_entrance_posts SET accepted_at=COALESCE(accepted_at,?),answered_at=COALESCE(answered_at,?) WHERE hub_id=? AND telegram_user_id=?', [$this->now(), $this->now(), $this->hub, $user]);
    }

    public function chatMember(array $cm): void
    {
        $new = $cm['new_chat_member'] ?? [];
        $in = in_array($new['status'] ?? null, ['member', 'administrator', 'creator'], true) || (($new['status'] ?? null) === 'restricted' && !empty($new['is_member']));
        if ($in && Hub::userId($new['user']['id'] ?? null)) $this->joined((string)$new['user']['id']);
    }

    /** The invitation again, at the person's own request (/start). False when there is none. */
    public function repeatInvitation(string $user): bool
    {
        $n = $this->openNotes($user, 'accept')[0] ?? null;
        if (!$n) return false;
        // wake() may have sent it a moment ago, on the same /start.
        $now = $this->now();
        if ($n['reminder_message_id'] !== null && (int)$n['remind_at'] >= $now + self::interval((int)$n['sent_at'], $now) - 5) return true;
        $this->remind($n, true);
        return true;
    }

    /** He came back to the bot after closing the chat: what did not arrive is sent now. */
    public function wake(string $user): void
    {
        $blocked = $this->query("SELECT * FROM trh_entrance_notes WHERE hub_id=? AND telegram_user_id=? AND state='blocked' ORDER BY kind='accept' DESC,sent_at DESC", [$this->hub, $user])->fetchAll();
        if (!$blocked) return;
        // An undelivered answer cannot be repeated (its text is not kept): the members are told instead.
        foreach ($blocked as $n) {
            if ($n['kind'] === 'accept') $this->remind($n, true);
            else $this->finish($n, 'Не доставлено, но человек вернулся к боту. Ответьте ему ещё раз.');
        }
    }

    private function remind(array $n, bool $asked = false): string
    {
        $user = $n['telegram_user_id'];
        $status = $this->status($user);
        if ($status === 'in') { $this->joined($user); return 'joined'; }
        $now = $this->now();
        // Unknown membership: do not press a person who may be in already.
        $next = $status === 'out' ? $now + self::interval((int)$n['sent_at'], $now) : $now + 600;
        $claimed = $this->query("UPDATE trh_entrance_notes SET remind_at=? WHERE id=? AND state IN ('sent','blocked') AND remind_at<=>?", [$next, $n['id'], $n['remind_at']]);
        // At his own request it is sent in any case, even within the second of the first sending.
        if (!$asked && ($claimed->rowCount() !== 1 || $status !== 'out')) return 'postponed';
        $accept = $n['kind'] === 'accept';
        $text = $accept ? 'Вас приняли в ДАО Русь, ждём вас в чате. Приглашение действует.'
            : 'Участники ДАО ответили вам в этом чате. Нажмите «Прочитал», чтобы я не напоминал.';
        $extra = $accept ? self::acceptKeys($n, true) : self::keys([[self::button('Прочитал', 'trh:e:r:' . $n['id'])]]);
        if (!$accept && $n['private_message_id'] !== null) $extra['reply_parameters'] = ['message_id' => (int)$n['private_message_id'], 'allow_sending_without_reply' => true];
        $r = $this->bot->call('sendMessage', ['chat_id' => $user, 'text' => $text] + $extra);
        if (empty($r['ok'])) {
            if (in_array((int)($r['error_code'] ?? 0), [400, 403], true)) {
                $this->query("UPDATE trh_entrance_notes SET state='blocked',remind_at=NULL WHERE id=?", [$n['id']]);
                if ($n['state'] !== 'blocked') $this->show($n, self::blockedText());
                return 'blocked';
            }
            return 'unconfirmed';
        }
        // One reminder in the chat at a time: the previous one is removed.
        if ($n['reminder_message_id'] !== null) $this->bot->call('deleteMessage', ['chat_id' => $user, 'message_id' => (int)$n['reminder_message_id']]);
        $this->query("UPDATE trh_entrance_notes SET state='sent',reminder_message_id=? WHERE id=?", [$r['result']['message_id'] ?? null, $n['id']]);
        if ($n['reminder_message_id'] === null || $n['state'] === 'blocked') $this->show($n, $accept ? 'Приглашение доставлено, но в чат ещё не вошёл. Напоминаю.' : 'Доставлено, но ещё не прочитано. Напоминаю.');
        return 'reminded';
    }

    /** Called by the worker in the daytime only (9:00–23:00 Moscow). */
    public function tick(): string
    {
        $now = $this->now();
        foreach ($this->query("SELECT * FROM trh_entrance_notes WHERE hub_id=? AND state='sent' AND remind_at<=? ORDER BY remind_at LIMIT 20", [$this->hub, $now])->fetchAll() as $n) $this->remind($n);
        $waiting = $this->query('SELECT * FROM trh_entrance_posts WHERE hub_id=? AND answered_at IS NULL AND nudged_at IS NULL AND posted_at<=? ORDER BY posted_at LIMIT 10', [$this->hub, $now - self::NUDGE_AFTER])->fetchAll();
        foreach ($waiting as $p) {
            if ($this->query('UPDATE trh_entrance_posts SET nudged_at=? WHERE hub_id=? AND message_id=? AND nudged_at IS NULL', [$now, $this->hub, $p['message_id']])->rowCount() !== 1) continue;
            if ($this->status($p['telegram_user_id']) === 'in') { $this->joined($p['telegram_user_id']); continue; }
            $this->toChat('Анкета уже сутки ждёт ответа.', (int)$p['message_id']);
        }
        return 'entrance_tick';
    }
}
