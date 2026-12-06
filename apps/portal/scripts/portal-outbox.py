import json, os, sys, urllib.request, urllib.error, uuid, re, pathlib
URL = 'https://dao.h1n.ru/publish-api.php'
key = os.environ.get('PORTAL_KEY','')
if not re.fullmatch(r'[a-f0-9]{64}',key):
    raise SystemExit('Missing portal secret')
data = json.loads(pathlib.Path(sys.argv[1]).read_text(encoding='utf-8-sig'))
if not isinstance(data,dict):
    raise SystemExit('Outbox must be an object')
headers = {'X-Portal-Key':key}
class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self,*args,**kwargs): return None
opener = urllib.request.build_opener(NoRedirect)
if data.get('action') == 'upload_media':
    photo = data.pop('photo_url', '')
    if not photo.startswith('https://'):
        raise SystemExit('HTTPS photo_url required')
    with opener.open(urllib.request.Request(photo,headers={'User-Agent':'RusPortal/1.0'}),timeout=30) as r:
        image = r.read(10*1024*1024+1)
    if len(image)>10*1024*1024: raise SystemExit('Image too large')
    boundary = uuid.uuid4().hex
    parts = []
    for k,v in data.items():
        if not re.fullmatch(r'[a-z_]+',k) or not isinstance(v,str):
            raise SystemExit('Invalid upload field')
        parts.append(f'--{boundary}\r\nContent-Disposition: form-data; name="{k}"\r\n\r\n{v}\r\n'.encode())
    parts.append(f'--{boundary}\r\nContent-Disposition: form-data; name="image"; filename="image"\r\nContent-Type: application/octet-stream\r\n\r\n'.encode()+image+b'\r\n')
    parts.append(f'--{boundary}--\r\n'.encode())
    body = b''.join(parts)
    headers['Content-Type'] = 'multipart/form-data; boundary='+boundary
else:
    body = json.dumps(data,ensure_ascii=False).encode()
    headers['Content-Type'] = 'application/json'
try:
    with opener.open(urllib.request.Request(URL,data=body,headers=headers),timeout=60) as r:
        result = json.load(r)
except urllib.error.HTTPError as e:
    print('Portal HTTP',e.code,e.read(2000).decode(errors='replace'))
    raise SystemExit(1)
pathlib.Path('/tmp/portal-receipt.json').write_text(json.dumps(result,ensure_ascii=False),encoding='utf-8')
print(json.dumps(result,ensure_ascii=False))
article=result.get('article')
if article and article.get('status')=='published':
    with opener.open(article['public_url'],timeout=20) as r:
        if r.status!=200: raise SystemExit('Public verification failed')
