#!/usr/bin/env python3
"""Host-side private Git queue. Git objects are data; never checkout or run them."""
import argparse
import fcntl
import json
import os
import pathlib
import re
import subprocess
import sys
import tempfile
import urllib.request
import urllib.error
import urllib.parse

REMOTE='ssh://git@ssh.github.com:443/dao-rus/dao-rus-portal.git'
PREFIX='refs/heads/portal-pull-'
VALID=re.compile(r'^refs/heads/portal-pull-[a-z0-9][a-z0-9-]{0,100}$')
SHA=re.compile(r'^[a-f0-9]{40}$')
OUTBOX='portal-outbox.json'
RECEIPT='portal-receipt.json'
IMAGE='portal-image'
MAX_JSON=2000000
MAX_IMAGE=10*1024*1024

def command(args, env, data=None, timeout=40):
    p=subprocess.run(args,input=data,stdout=subprocess.PIPE,stderr=subprocess.PIPE,env=env,timeout=timeout)
    if p.returncode:
        raise RuntimeError('command failed: '+args[0]+' '+str(p.returncode))
    return p.stdout

def git(repo,env,*args,data=None):
    return command(['/usr/bin/git','--git-dir='+str(repo)]+list(args),env,data)

def blob(repo,env,head,name,limit,required=True):
    entry=git(repo,env,'ls-tree',head,'--',name).decode('ascii').strip()
    if not entry:
        if required: raise ValueError('Missing '+name)
        return None
    if not re.fullmatch(r'100644 blob [a-f0-9]{40}\t'+re.escape(name),entry):
        raise ValueError('Invalid blob '+name)
    spec=head+':'+name
    if int(git(repo,env,'cat-file','-s',spec))>limit: raise ValueError('Oversize '+name)
    return git(repo,env,'show',spec)

def atomic_json(path,value):
    fd,tmp=tempfile.mkstemp(dir=str(path.parent),prefix='.receipt-')
    try:
        with os.fdopen(fd,'w',encoding='utf-8') as f:
            json.dump(value,f,ensure_ascii=False)
            f.flush();os.fsync(f.fileno())
        os.replace(tmp,str(path))
    finally:
        if os.path.exists(tmp): os.unlink(tmp)

def deliver(repo,env,head,endpoint,private):
    data=json.loads(blob(repo,env,head,OUTBOX,MAX_JSON).decode('utf-8-sig'))
    if not isinstance(data,dict): raise ValueError('Expected JSON object')
    image=None
    args=['/usr/bin/php',str(endpoint),'--pull']
    try:
        if data.get('action')=='upload_media':
            if 'photo_url' in data: raise ValueError('Use portal-image Git blob, not photo_url')
            b=blob(repo,env,head,IMAGE,MAX_IMAGE)
            fd,image=tempfile.mkstemp(dir=str(private),prefix='image-')
            with os.fdopen(fd,'wb') as f:f.write(b)
            args.append(image)
        p=subprocess.run(args,input=json.dumps(data,ensure_ascii=False).encode(),stdout=subprocess.PIPE,stderr=subprocess.PIPE,env=env,timeout=90)
        result=json.loads(p.stdout.decode('utf-8'))
        if not isinstance(result,dict):raise RuntimeError('Invalid API response')
        if p.returncode and 'error' not in result:raise RuntimeError('Unconfirmed API response')
        if not p.returncode and 'error' in result:raise RuntimeError('Inconsistent API response')
        receipt={'request_commit':head,'ok':p.returncode==0,'result':result}
        article=result.get('article')
        if p.returncode==0 and article and article.get('status')=='published':
            # Verify only the known portal URL, never a URL supplied by the queue.
            url='https://dao.h1n.ru/?article='+urllib.parse.quote(article['slug'],safe='')
            try:
                with urllib.request.urlopen(url,timeout=15) as r:receipt['public_verified']=r.status==200
            except Exception:receipt['public_verified']=False
        return receipt
    finally:
        if image and os.path.exists(image):os.unlink(image)

def send_receipt(repo,env,head,ref,receipt,private):
    encoded=(json.dumps(receipt,ensure_ascii=False,indent=2)+'\n').encode()
    obj=git(repo,env,'hash-object','-w','--stdin',data=encoded).decode().strip()
    with tempfile.TemporaryDirectory(dir=str(private)) as tmp:
        e=dict(env,GIT_INDEX_FILE=str(pathlib.Path(tmp)/'index'))
        git(repo,e,'read-tree',head)
        git(repo,e,'update-index','--add','--cacheinfo','100644,'+obj+','+RECEIPT)
        tree=git(repo,e,'write-tree').decode().strip()
        commit=git(repo,e,'commit-tree',tree,'-p',head,'-m','Portal delivery receipt').decode().strip()
        # A concurrent modification must fail rather than overwrite the branch.
        git(repo,e,'push',REMOTE,commit+':'+ref)

def main(private,endpoint,only=None):
    private=pathlib.Path(private).resolve()
    endpoint=pathlib.Path(endpoint).resolve()
    os.umask(0o077)
    env=dict(os.environ,GIT_TERMINAL_PROMPT='0',GIT_AUTHOR_NAME='Portal delivery',GIT_AUTHOR_EMAIL='portal-delivery@users.noreply.github.com',GIT_COMMITTER_NAME='Portal delivery',GIT_COMMITTER_EMAIL='portal-delivery@users.noreply.github.com')
    env['GIT_SSH_COMMAND']='ssh -p 443 -i '+str(private/'github-key')+' -o IdentitiesOnly=yes -o BatchMode=yes -o StrictHostKeyChecking=yes -o UserKnownHostsFile='+str(private/'known_hosts')+' -o ConnectTimeout=10'
    repo=private/'queue.git'
    with open(str(private/'pull.lock'),'a') as lock:
        try:fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
        except BlockingIOError:return
        if not repo.exists():command(['/usr/bin/git','init','--bare',str(repo)],env)
        rows=git(repo,env,'ls-remote','--heads',REMOTE,PREFIX+'*').decode().splitlines()
        for row in rows[:50]:
            head,ref=row.split()
            if not SHA.fullmatch(head) or not VALID.fullmatch(ref):continue
            if only and ref!=PREFIX+only:continue
            try:
                git(repo,env,'fetch','--no-tags','--depth=1',REMOTE,ref)
                actual=git(repo,env,'rev-parse','FETCH_HEAD').decode().strip()
                if actual!=head:continue
                if blob(repo,env,head,RECEIPT,MAX_JSON,False) is not None:continue
                if blob(repo,env,head,OUTBOX,MAX_JSON,False) is None:continue
                cache=private/(head+'.json')
                if cache.exists():receipt=json.loads(cache.read_text(encoding='utf-8'))
                else:
                    try:receipt=deliver(repo,env,head,endpoint,private)
                    except (ValueError,UnicodeError) as e:
                        receipt={'request_commit':head,'ok':False,'result':{'error':str(e)}}
                    atomic_json(cache,receipt)
                send_receipt(repo,env,head,ref,receipt,private)
                print(ref,head,'OK' if receipt['ok'] else 'REJECTED',flush=True)
            except Exception as e:
                print(ref,'UNCONFIRMED',type(e).__name__,flush=True)
        # Cache is kept privately for replay after a failed push; no payload logging.

if __name__=='__main__':
    p=argparse.ArgumentParser()
    p.add_argument('--private',required=True)
    p.add_argument('--endpoint',required=True)
    p.add_argument('--only')
    a=p.parse_args()
    main(a.private,a.endpoint,a.only)
