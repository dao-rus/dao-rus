import hashlib,json,pathlib,re,time,urllib.request
manifest=json.loads(pathlib.Path('apps/portal/deploy/design-release.json').read_text())
assert set(manifest)=={'preview','production'}
def read(url):
    with urllib.request.urlopen(urllib.request.Request(url,headers={'Cache-Control':'no-cache'}),timeout=15) as r:
        return r.read(262145)
def sha(data): return hashlib.sha256(data).hexdigest()
expected={}
for name,ref in manifest.items():
    assert isinstance(ref,str) and re.fullmatch(r'[0-9a-f]{40}',ref)
    b=read('https://raw.githubusercontent.com/dao-rus/dao-rus/'+ref+'/apps/portal/public/style.css')
    assert 0<len(b)<=262144 and b'\0' not in b
    b.decode('utf-8')
    expected[name]=sha(b)
for attempt in range(18):
    matches=[]
    for name in ('preview','production'):
        path='/portal-preview/style.css' if name=='preview' else '/style.css'
        try:
            actual=sha(read('https://dao.h1n.ru'+path+'?verify='+str(time.time_ns())))
            if actual==expected[name]: matches.append(name)
        except Exception:
            pass
    if len(matches)==2:
        print('VERIFIED',expected)
        break
    if attempt==17: raise SystemExit('Host CSS does not match release manifest: '+str(matches))
    time.sleep(10)
