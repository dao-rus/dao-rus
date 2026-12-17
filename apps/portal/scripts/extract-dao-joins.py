#!/usr/bin/env python3
"""First join dates to the DAO chat from its Telegram Desktop JSON export.

Usage (run with -I, the export is untrusted data):
    python -I extract-dao-joins.py result.json joins.json

A join is a service event where the person joined themself: invite_members with the actor as the
only member, join_group_by_request, join_group_by_link. Invites by somebody else carry only the
invitee's name, not the ID, and are skipped. Anyone who wrote in the chat before their first
join event (or without one: the export starts at the 13.10.2023 migration) gets the date of their
first message with exact=false, read as «не позднее». Output: Telegram ID and timestamps only.
"""
import json
import sys

JOIN = {'invite_members', 'join_group_by_request', 'join_group_by_link'}


def user_id(value):
    return value[4:] if isinstance(value, str) and value.startswith('user') and value[4:].isdigit() else None


def main(src, dst):
    with open(src, encoding='utf-8') as f:
        messages = json.load(f)['messages']
    joined, wrote = {}, {}
    for m in messages:
        ts = int(m['date_unixtime'])
        if m.get('type') == 'service' and m.get('action') in JOIN:
            uid = user_id(m.get('actor_id'))
            if uid and (m['action'] != 'invite_members' or m.get('members') == [m.get('actor')]):
                joined.setdefault(uid, ts)
        elif m.get('type') == 'message':
            uid = user_id(m.get('from_id'))
            if uid:
                wrote.setdefault(uid, ts)
    out = []
    for uid in sorted(set(joined) | set(wrote), key=int):
        j, w = joined.get(uid), wrote.get(uid)
        exact = j is not None and (w is None or j <= w)
        out.append({'telegram_user_id': uid, 'joined_unix': j if exact else w, 'exact': exact})
    with open(dst, 'w', encoding='utf-8') as f:
        json.dump(out, f)
    print(f'people={len(out)} exact={sum(p["exact"] for p in out)} not_later_than={sum(not p["exact"] for p in out)}')


if __name__ == '__main__':
    if len(sys.argv) != 3:
        sys.exit(__doc__)
    main(sys.argv[1], sys.argv[2])
