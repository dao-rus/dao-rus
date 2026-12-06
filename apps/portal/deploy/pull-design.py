#!/usr/bin/env python3
"""Pull only the public stylesheet; never execute downloaded code."""
import argparse
import fcntl
import hashlib
import json
import os
import pathlib
import re
import sys
import subprocess
import tempfile
import time
import urllib.request

BASE = 'https://raw.githubusercontent.com/dao-rus/dao-rus/'
PATH = 'apps/portal/public/style.css'
MANIFEST = 'apps/portal/deploy/design-release.json'
REF = re.compile(r'^[0-9a-f]{40}$')
MAX_CSS = 256 * 1024

def fetch(url, limit):
    req = urllib.request.Request(url, headers={'User-Agent':'RusPortalDesign/1.0','Cache-Control':'no-cache'})
    with urllib.request.urlopen(req, timeout=15) as resp:
        data = resp.read(limit+1)
    if len(data) > limit:
        raise ValueError('download size limit')
    return data

def digest(data):
    return hashlib.sha256(data).hexdigest()

def validate_css(data):
    data.decode('utf-8')
    if not data.strip() or b'\x00' in data:
        raise ValueError('invalid stylesheet')
    return data

def atomic(path, data, mode):
    fd, tmp = tempfile.mkstemp(prefix='.portal-design-', dir=str(path.parent))
    try:
        with os.fdopen(fd, 'wb') as f:
            f.write(data)
            f.flush()
            os.fsync(f.fileno())
            os.fchmod(f.fileno(), mode)
        os.replace(tmp, str(path))
    finally:
        if os.path.exists(tmp):
            os.unlink(tmp)

def main_ref():
    out = subprocess.check_output(['/usr/bin/git','ls-remote','https://github.com/dao-rus/dao-rus.git','refs/heads/main'], timeout=20).decode('ascii').split()
    if len(out)!=2 or not REF.fullmatch(out[0]) or out[1]!='refs/heads/main':
        raise ValueError('invalid main ref')
    return out[0]

def css_at(ref):
    return validate_css(fetch(BASE + ref + '/' + PATH, MAX_CSS))

def save_state(path, state):
    atomic(path, (json.dumps(state, sort_keys=True, indent=2)+'\n').encode(), 0o600)

def main(root, private):
    root, private = pathlib.Path(root).resolve(), pathlib.Path(private).resolve()
    if root == private or root in private.parents:
        raise ValueError('state must be outside webroot')
    preview = root/'portal-preview'
    if preview.is_symlink() or not preview.is_dir():
        raise ValueError('invalid preview directory')
    private.mkdir(mode=0o700,parents=True,exist_ok=True)
    backup = private/'design-backups'
    backup.mkdir(mode=0o700,exist_ok=True)
    state_path = private/'design-state.json'
    with open(str(private/'design.lock'),'a') as lock:
        try:
            fcntl.flock(lock, fcntl.LOCK_EX|fcntl.LOCK_NB)
        except BlockingIOError:
            return
        desired = json.loads(fetch(BASE+main_ref()+'/'+MANIFEST,4096))
        if not isinstance(desired,dict) or set(desired) != {'preview','production'} or any(not isinstance(v,str) or not REF.fullmatch(v) for v in desired.values()):
            raise ValueError('invalid manifest')
        state = json.loads(state_path.read_text()) if state_path.exists() else {'history':[]}
        targets = {'preview':preview/'style.css','production':root/'style.css'}
        # A production release must be the previously installed preview or a prior production release.
        old_preview = state.get('preview',{}).get('ref')
        old_prod = state.get('production',{}).get('ref')
        for channel in ('preview','production'):
            target, ref = targets[channel], desired[channel]
            if target.is_symlink() or not target.is_file():
                raise ValueError('invalid target')
            current = target.read_bytes()
            previous = state.get(channel)
            if previous and previous['ref'] == ref:
                if digest(current) != previous['sha256']:
                    raise ValueError(channel+' local drift; manual review required')
                continue
            if channel == 'production' and previous and ref != old_preview and ref not in state['history']:
                raise ValueError('production ref has not been previewed or released')
            new = css_at(ref)
            if not previous and current != new:
                raise ValueError('initial '+channel+' differs from GitHub; manual review required')
            if previous and digest(current) not in (previous['sha256'],digest(new)):
                raise ValueError(channel+' local drift; manual review required')
            snapshot = backup/(digest(current)+'.css')
            if not snapshot.exists():
                atomic(snapshot,current,0o600)
            if current != new:
                atomic(target,new,0o644)
            state[channel] = {'ref':ref,'sha256':digest(new)}
            if channel == 'production' and ref not in state['history']:
                state['history'].append(ref)
            save_state(state_path,state)
            print(channel,ref,digest(new),flush=True)

if __name__ == '__main__':
    p=argparse.ArgumentParser()
    p.add_argument('--root',required=True)
    p.add_argument('--private',required=True)
    a=p.parse_args()
    try:
        main(a.root,a.private)
    except Exception as e:
        print('DESIGN_DEPLOY_FAILED:',str(e),file=sys.stderr)
        sys.exit(1)
