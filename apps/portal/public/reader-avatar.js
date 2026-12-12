/* Automatic, bounded browser fallback after Telegram login. No manual upload UI. */
(async function(){
  'use strict';
  const sync=document.getElementById('reader-avatar-sync');
  if(!sync)return;
  const ctrl=new AbortController();
  const timeout=setTimeout(()=>ctrl.abort(),8000);
  try{
    const response=await fetch(sync.dataset.source,{mode:'cors',credentials:'omit',referrerPolicy:'no-referrer',signal:ctrl.signal,redirect:'follow'});
    if(!response.ok||!response.body)throw Error('photo unavailable');
    const reader=response.body.getReader(), chunks=[];
    let size=0;
    while(true){
      const {done,value}=await reader.read();
      if(done)break;
      size+=value.byteLength;
      if(size>2097152){await reader.cancel();throw Error('photo too large');}
      chunks.push(value);
    }
    const payload=new FormData();
    payload.set('csrf',sync.dataset.csrf);
    payload.set('ticket',sync.dataset.ticket);
    payload.set('avatar',new Blob(chunks,{type:'application/octet-stream'}),'telegram-avatar');
    await fetch('/auth/avatar-upload.php',{method:'POST',body:payload,credentials:'same-origin',signal:ctrl.signal});
  }catch(error){
    // Failure is non-fatal; the last saved avatar or initials remain.
  }finally{
    clearTimeout(timeout);
    const next=sync.dataset.next;
    location.replace(next&&next.startsWith('/')&&!next.startsWith('//')&&!next.includes('\\')?next:'/');
  }
})();
