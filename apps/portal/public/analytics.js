'use strict';
(()=>{
  const page=document.currentScript?.dataset.page;
  if(!page||navigator.globalPrivacyControl===true||navigator.doNotTrack==='1'||window.doNotTrack==='1')return;
  function source(){
    if(!document.referrer)return 'direct';
    try{
      const u=new URL(document.referrer), h=u.hostname.toLowerCase();
      if(u.origin===location.origin)return 'internal';
      if(h==='daorus.org'||h==='www.daorus.org')return 'daorus';
      if(['t.me','telegram.me','telegram.org','web.telegram.org'].includes(h))return 'telegram';
      if(/(^|\.)(google\.[a-z.]+|yandex\.[a-z.]+|bing\.com|duckduckgo\.com|search\.yahoo\.com|mail\.ru)$/.test(h))return 'search';
      if(/(^|\.)(vk\.com|vk\.ru|ok\.ru|facebook\.com|instagram\.com|x\.com|twitter\.com|reddit\.com)$/.test(h))return 'social';
      return 'other';
    }catch{return 'direct'}
  }
  const originSource=source();
  function send(event){
    const body=JSON.stringify({event,page,source:originSource});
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
