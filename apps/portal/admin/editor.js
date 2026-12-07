'use strict';
document.querySelectorAll('.delete-form').forEach(f=>f.addEventListener('submit',e=>{if(!confirm('Удалить запись без возможности восстановления?'))e.preventDefault()}));
const editor=document.getElementById('editor');
const form=document.querySelector('form.panel input[name=csrf]')?.form;
const el=(tag,text)=>{const n=document.createElement(tag);if(text!==undefined)n.textContent=text;return n};
let saved=null, pending=false, choose=null, selected=null, page=1, search='', request=0;
function remember(){if(!editor)return;const s=getSelection();if(s.rangeCount&&editor.contains(s.anchorNode)&&editor.contains(s.focusNode))saved=s.getRangeAt(0).cloneRange()}
function restore(){editor.focus();const s=getSelection();s.removeAllRanges();if(saved&&editor.contains(saved.commonAncestorContainer))s.addRange(saved);else{const r=document.createRange();r.selectNodeContents(editor);r.collapse(false);s.addRange(r)}}
async function api(params={},data=null){
  const u=new URL('/admin/',location.origin);u.searchParams.set('section','media');u.searchParams.set('api','1');Object.entries(params).forEach(([k,v])=>u.searchParams.set(k,v));
  const r=await fetch(u,{method:data?'POST':'GET',body:data,credentials:'same-origin',cache:'no-store',headers:{Accept:'application/json'}});
  if(r.status===401)throw Error('Сеанс редактора истёк. Войдите в админку в другой вкладке и повторите загрузку. Не закрывайте статью.');
  if(r.status===413)throw Error('Файл слишком большой для загрузки.');
  if(!(r.headers.get('content-type')||'').includes('application/json'))throw Error(r.status===403?'Защитный код устарел. Повторите загрузку после входа в админку.':'Сервер медиатеки вернул неожиданный ответ (HTTP '+r.status+').');
  let j;try{j=await r.json()}catch{throw Error('Некорректный ответ медиатеки.')}
  if(!r.ok)throw Error(j.error||'Ошибка медиатеки (HTTP '+r.status+')');return j;
}
async function upload(file){
  if(file.size>10*1024*1024)throw Error('Файл превышает 10 МБ.');
  const {csrf}=await api({csrf:1});
  if(typeof csrf!=='string'||!csrf)throw Error('Не удалось получить защитный код.');
  document.querySelectorAll('input[name=csrf]').forEach(n=>n.value=csrf);
  const d=new FormData();d.append('action','upload');d.append('csrf',csrf);d.append('image',file);return api({},d);
}
const dlg=el('dialog');dlg.className='media-dialog';
const heading=el('h2','Медиатека'), close=el('button','Закрыть'), uploadInput=el('input'), query=el('input'), find=el('button','Найти'), results=el('div'), status=el('p'), prev=el('button','Назад'), next=el('button','Далее');
close.type=find.type=prev.type=next.type='button';uploadInput.type='file';uploadInput.accept='image/jpeg,image/png,image/webp';query.placeholder='Поиск';results.className='media-grid';
dlg.append(heading,close,el('p','Загрузить новый файл или выбрать существующий'),uploadInput,query,find,status,results,prev,next);document.body.append(dlg);
close.onclick=()=>dlg.close();prev.onclick=()=>{page--;load()};next.onclick=()=>{page++;load()};find.onclick=()=>{search=query.value;page=1;load()};
query.onkeydown=e=>{if(e.key==='Enter'){e.preventDefault();find.click()}};
async function load(){const seq=++request;status.textContent='Загрузка…';results.replaceChildren();prev.disabled=next.disabled=true;
  try{const j=await api({page,q:search});if(seq!==request)return;for(const m of j.items){const b=el('button');b.type='button';b.className='media-tile';const img=el('img');img.src=m.thumb;img.alt=m.alt;b.append(img,el('span',m.title));b.onclick=()=>{dlg.close();choose(m)};results.append(b)}status.textContent=j.items.length?'':'Изображений нет';prev.disabled=page<=1;next.disabled=!j.more}catch(e){status.textContent=e.message}
}
function picker(callback){choose=callback;page=1;search='';query.value='';dlg.showModal();load()}
uploadInput.onchange=async()=>{if(!uploadInput.files.length)return;status.textContent='Загрузка файла…';uploadInput.disabled=true;const callback=choose;try{const m=await upload(uploadInput.files[0]);if(dlg.open){dlg.close();callback(m)}}catch(e){status.textContent=e.message}finally{uploadInput.value='';uploadInput.disabled=false}};
document.querySelectorAll('[data-media-field]').forEach(b=>b.onclick=()=>picker(m=>{const box=b.closest('.image-field');box.querySelector('input[type=hidden]').value=m.path;const img=box.querySelector('img');img.src=m.path;img.hidden=false}));
document.querySelectorAll('[data-clear-media]').forEach(b=>b.onclick=()=>{const box=b.closest('.image-field');box.querySelector('input[type=hidden]').value='';const img=box.querySelector('img');img.removeAttribute('src');img.hidden=true});
if(editor){
  const source=document.getElementById('source');
  document.addEventListener('selectionchange',remember);
  document.querySelectorAll('[data-cmd]').forEach(b=>{b.addEventListener('mousedown',e=>e.preventDefault());b.onclick=()=>{if(editor.contentEditable!=='true')return;restore();const cmd=b.dataset.cmd;if(cmd==='heading')document.execCommand('formatBlock',false,'h2');else if(cmd==='link'){const u=prompt('Адрес ссылки (https://…)');if(u&&/^https?:\/\//i.test(u))document.execCommand('createLink',false,u)}else document.execCommand(cmd,false,null);remember()}});
  const props=el('dialog');props.className='media-dialog';
  const alt=el('input'), caption=el('input'), width=el('select'), align=el('select'), ok=el('button','Применить'), cancel=el('button','Отмена'), remove=el('button','Убрать из текста');
  alt.maxLength=255;caption.maxLength=600;for(const v of ['25','50','75','100']){const o=el('option',v+'%');o.value=v;width.append(o)}for(const [v,t] of [['left','Слева'],['center','По центру'],['right','Справа']]){const o=el('option',t);o.value=v;align.append(o)}
  function label(t,n){const l=el('label',t);l.append(n);return l}
  props.append(el('h2','Свойства изображения'),label('ALT',alt),label('Подпись',caption),label('Ширина',width),label('Расположение',align),ok,cancel,remove);document.body.append(props);
  let asset=null, existing=null;
  function properties(m,img=null){asset=m;existing=img;const f=img?.closest('figure');alt.value=m.alt||'';caption.value=f?.querySelector('figcaption')?.textContent||'';width.value=f?.dataset.width||'100';align.value=f?.dataset.align||'center';remove.hidden=!img;props.showModal()}
  cancel.onclick=()=>props.close();remove.onclick=()=>{if(existing)(existing.closest('figure')||existing).remove();props.close()};
  ok.onclick=()=>{const f=el('figure');f.dataset.width=width.value;f.dataset.align=align.value;const img=el('img');img.src=asset.path;img.alt=alt.value;f.append(img);if(caption.value.trim())f.append(el('figcaption',caption.value.trim()));props.close();if(existing)(existing.closest('figure')||existing).replaceWith(f);else{restore();document.execCommand('insertHTML',false,f.outerHTML+'<p><br></p>')}remember()};
  document.getElementById('insert-image').onclick=()=>{if(editor.contentEditable!=='true')return;remember();picker(m=>properties(m))};
  editor.addEventListener('click',e=>{if(editor.contentEditable==='true'&&e.target.tagName==='IMG')properties({path:e.target.getAttribute('src'),alt:e.target.alt},e.target)});
  async function insertFile(file){if(pending||editor.contentEditable!=='true')return;pending=true;try{properties(await upload(file))}catch(e){alert(e.message)}finally{pending=false}}
  // Rebuild clipboard HTML from an inert template, retaining only safe formatting and links.
  function pasteHtml(html){
    const t=el('template');t.innerHTML=html;
    const out=el('div'), allowed=new Set(['P','DIV','BR','H2','H3','H4','STRONG','B','EM','I','U','S','UL','OL','LI','BLOCKQUOTE','A','HR','PRE','CODE']), drop=new Set(['SCRIPT','STYLE','IFRAME','OBJECT','EMBED','SVG','MATH','TEMPLATE','FORM','IMG','LINK','META']);
    function copy(n,d){
      if(n.nodeType===3){d.append(document.createTextNode(n.nodeValue));return}
      if(n.nodeType!==1||drop.has(n.tagName))return;
      let target=d;
      if(allowed.has(n.tagName)){
        if(n.tagName==='A'){
          const u=n.getAttribute('href')||'';
          if(/^(https?:\/\/|\/[^/])/i.test(u)&&!/[\x00-\x20\\]/.test(u)){target=el('a');target.setAttribute('href',u);d.append(target)}
        }else{target=el(n.tagName.toLowerCase());d.append(target)}
      }
      for(const c of n.childNodes)copy(c,target);
    }
    for(const n of t.content.childNodes)copy(n,out);
    return out;
  }
  editor.addEventListener('paste',e=>{
    if(editor.contentEditable!=='true')return;
    e.preventDefault();remember();
    const f=Array.from(e.clipboardData.files).find(x=>x.type.startsWith('image/'));
    if(f){insertFile(f);return}
    const html=e.clipboardData.getData('text/html');
    if(html){const safe=pasteHtml(html);if(safe.textContent.trim()){document.execCommand('insertHTML',false,safe.innerHTML);return}}
    document.execCommand('insertText',false,e.clipboardData.getData('text/plain'));
  });
  editor.addEventListener('dragover',e=>e.preventDefault());
  editor.addEventListener('drop',e=>{e.preventDefault();if(editor.contentEditable!=='true')return;let r=document.caretRangeFromPoint?.(e.clientX,e.clientY);if(r&&editor.contains(r.commonAncestorContainer))saved=r;const f=e.dataTransfer.files[0];if(f)insertFile(f)});
  document.getElementById('preview').onclick=e=>{const on=editor.contentEditable==='true';editor.contentEditable=String(!on);editor.classList.toggle('preview',on);e.target.textContent=on?'Редактировать':'Предпросмотр'};
  form.addEventListener('submit',e=>{if(pending){e.preventDefault();return}source.value=editor.innerHTML});
}
