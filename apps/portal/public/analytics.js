'use strict';
(()=>{
  const page=document.currentScript?.dataset.page;
  if(!page||navigator.globalPrivacyControl===true||navigator.doNotTrack==='1'||window.doNotTrack==='1')return;
  function source(){
    if(!document.referrer)return 'direct';
    try{
      const u=new URL(document.referrer), h=u.hostname.toLowerCase();
      if(u.origin===location.origin||['daorus.org','www.daorus.org','dao.h1n.ru','www.dao.h1n.ru'].includes(h))return 'internal';
      if(['t.me','telegram.me','telegram.org','web.telegram.org'].includes(h))return 'telegram';
      if(/(^|\.)(google\.[a-z.]+|yandex\.[a-z.]+|bing\.com|duckduckgo\.com|search\.yahoo\.com|mail\.ru)$/.test(h))return 'search';
      if(/(^|\.)(vk\.com|vk\.ru|ok\.ru|facebook\.com|instagram\.com|x\.com|twitter\.com|reddit\.com)$/.test(h))return 'social';
      return 'other';
    }catch{return 'direct'}
  }
  const originSource=source();
  function referrer(){
    try{
      const u=new URL(document.referrer);
      if(!['https:','http:'].includes(u.protocol)||u.username||u.password||originSource==='internal')return '';
      return (u.origin+u.pathname).slice(0,1024);
    }catch{return ''}
  }
  const params=new URLSearchParams(location.search),utm={};
  for(const name of ['source','medium','campaign']){
    const value=params.get('utm_'+name)||'';
    if(/^[a-zA-Z0-9][a-zA-Z0-9_.-]{0,63}$/.test(value))utm[name]=value;
  }
  const externalReferrer=referrer();
  function send(event){
    const body=JSON.stringify({event,page,source:originSource,referrer:externalReferrer,utm});
    fetch('/admin/analytics-collect.php',{method:'POST',credentials:'same-origin',cache:'no-store',referrerPolicy:'no-referrer',keepalive:true,headers:{'Content-Type':'application/json'},body}).catch(()=>{});
  }
  let viewed=false;
  function view(){
    if(!viewed&&document.visibilityState==='visible'){viewed=true;send('view')}
  }
  view();document.addEventListener('visibilitychange',view);
  if(page==='join'){
    function click(e){
      if(!e.isTrusted)return;
      const a=e.target.closest?.('a[href]');if(!a)return;
      try{const u=new URL(a.href);if(u.protocol==='https:'&&u.hostname==='t.me'&&u.pathname.replace(/\/$/,'')==='/daorus_entrance')send('entrance')}catch{}
    }
    document.addEventListener('click',click,true);
    document.addEventListener('auxclick',e=>{if(e.button===1)click(e)},true);
  }
})();
