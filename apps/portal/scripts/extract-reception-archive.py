#!/usr/bin/env python3
"""Extract DAO admission applications from a Telegram Desktop JSON export.

Usage (run with -I, the export is untrusted data):
    python -I extract-reception-archive.py result.json candidates.json

Reads only messages that the reception bots posted into the group:
  * forwards by «Приёмная ДАО Русь» and «Хранитель ДАО Русь» (forwarded_from_id = applicant);
  * hub posts «От: Имя (@username)» / «Новый человек в Приёмной: Имя (@username)»,
    whose applicant is identified by a mention_name user_id or an @username.

Output is a review file, not an import: profile fields are only suggestions. A person checks and
corrects them (and sets "exclude": true for spam or non-applications) before
recover-reader-admissions.php is run. The file contains personal
data — keep it outside Git and the webroot.
"""
import json
import re
import sys

BOTS = {'user7756033395', 'user8669261777'}
NOISE = {'', '/ban1', 'bot was blocked by the user.', 'да', 'да.', 'тест', '?', '🔥'}
HEADER = re.compile(r'^(?:От|Новый человек в Приёмной):\s*(.*?)(?:\s*\(@([A-Za-z0-9_]{1,64})\))?\s*(?:\n|$)')
AGE = re.compile(r'(?:(?:мне|возраст:?)\s*(\d{1,2})\b|\b(\d{1,2})\s*(?:лет|год|года)\b|^(\d{2})\s*[.,])', re.I | re.M)
FIELD = re.compile(r'^(Город|Возраст|Занятие|О себе):\s*(.*)$', re.M)


def text_of(msg):
    t = msg.get('text')
    if isinstance(t, str):
        return t
    return ''.join(p if isinstance(p, str) else p.get('text', '') for p in t)


def main(src, dst):
    with open(src, encoding='utf-8') as f:
        messages = json.load(f)['messages']
    people = {}
    order = []
    last_header = None  # hub posts split a header and the body into two messages with one timestamp

    def person(key, **ident):
        if key not in people:
            people[key] = {'key': key, 'telegram_user_id': None, 'username': None, 'telegram_name': None,
                           'messages': []}
            order.append(key)
        p = people[key]
        for k, v in ident.items():
            if v and not p[k]:
                p[k] = v
        return p

    for m in messages:
        if m.get('type') != 'message' or m.get('from_id') not in BOTS:
            continue
        text = text_of(m).strip()
        fwd_id = m.get('forwarded_from_id')
        fwd_name = m.get('forwarded_from')
        p = None
        body = text
        if fwd_name is not None or fwd_id:
            last_header = None
            if fwd_id and fwd_id.startswith('user'):
                p = person('id:' + fwd_id[4:], telegram_user_id=fwd_id[4:], telegram_name=fwd_name)
            else:
                p = person('name:' + (fwd_name or '?'), telegram_name=fwd_name)
        else:
            h = HEADER.match(text)
            if h:
                uid = next((str(e['user_id']) for e in m.get('text_entities', [])
                            if e.get('type') == 'mention_name' and e.get('user_id')), None)
                name, username = h.group(1).strip(), h.group(2)
                key = 'id:' + uid if uid else ('user:' + username.lower() if username else 'name:' + name)
                p = person(key, telegram_user_id=uid, username=username, telegram_name=name)
                body = text[h.end():].strip()
                last_header = (m.get('date'), key)
            elif last_header and last_header[0] == m.get('date'):
                p = people[last_header[1]]
            else:
                continue  # bot service output («Bot was blocked…») or an unattributable post
        if body.lower() in NOISE or body.startswith('/'):
            continue
        p['messages'].append({'id': m['id'], 'date': m['date'], 'unix': int(m['date_unixtime']), 'text': body})

    out = []
    for key in order:
        p = people[key]
        if not p['messages']:
            continue
        joined = '\n\n'.join(x['text'] for x in p['messages'])
        fields = {k: v.strip() for k, v in FIELD.findall(joined)}
        age = fields.get('Возраст')
        if not age:
            a = AGE.search(joined)
            age = next((g for g in a.groups() if g), None) if a else None
        if age is not None and not (age.isdigit() and 10 <= int(age) <= 100):
            age = None
        p.update({
            'first_at': p['messages'][0]['date'],
            'first_at_unix': p['messages'][0]['unix'],
            'exclude': False,
            'profile': {
                'display_name': None,
                'residence_name': fields.get('Город'),
                'age': int(age) if age else None,
                'occupation': fields.get('Занятие'),
            },
        })
        out.append(p)
    with open(dst, 'w', encoding='utf-8') as f:
        json.dump(out, f, ensure_ascii=False, indent=1)
    with_id = sum(1 for p in out if p['telegram_user_id'])
    print(f'applicants={len(out)} with_telegram_id={with_id} username_only='
          f'{sum(1 for p in out if not p["telegram_user_id"] and p["username"])} '
          f'name_only={sum(1 for p in out if not p["telegram_user_id"] and not p["username"])}')


if __name__ == '__main__':
    if len(sys.argv) != 3:
        sys.exit(__doc__)
    main(sys.argv[1], sys.argv[2])
