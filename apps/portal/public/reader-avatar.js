/* Try the short-lived, verified Telegram picture URL from the user's own browser.
   This does not bypass CORS. All uploads are validated and re-encoded server-side. */
(function(){
  'use strict';
  const form=document.querySelector('[data-avatar-source]');
  if(!form)return;
  const button=form.querySelector('button');
  const message=document.getElementById('avatar-import-status');
  let busy=false;
  async function run(){
    if(busy)return;
    busy=true;button.disabled=true;
    message.textContent='Загружаем фото из Telegram…';
    const ctrl=new AbortController();
    const timeout=setTimeout(()=>ctrl.abort(),12000);
    try{
      const response=await fetch(form.dataset.avatarSource,{mode:'cors',credentials:'omit',referrerPolicy:'no-referrer',signal:ctrl.signal,redirect:'error'});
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
      payload.set('csrf',form.querySelector('[name=csrf]').value);
      payload.set('action','upload');payload.set('format','json');
      payload.set('avatar',new Blob(chunks,{type:'application/octet-stream'}),'telegram-avatar');
      const result=await fetch('/auth/avatar-upload.php',{method:'POST',body:payload,credentials:'same-origin',signal:ctrl.signal});
      if(!result.ok)throw Error('upload failed');
      const data=await result.json();
      if(!data.ok)throw Error('upload failed');
      location.replace('/auth/profile.php');
    }catch(error){
      message.textContent='Не удалось получить фото через браузер. Можно открыть фотографию и сохранить её файлом, затем загрузить ниже.';
      button.disabled=false;busy=false;
    }finally{clearTimeout(timeout);}
  }
  form.addEventListener('submit',e=>{e.preventDefault();run();});
  if(form.dataset.auto==='1')run();
})();
