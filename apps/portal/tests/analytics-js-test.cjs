'use strict';
const fs=require('node:fs'),vm=require('node:vm'),assert=require('node:assert/strict');
const script=fs.readFileSync(require('node:path').join(__dirname,'../public/analytics.js'),'utf8');
function run(ref,query='',privateMode=false){
  const events=[];
  vm.runInNewContext(script,{
    document:{currentScript:{dataset:{page:'article:123'}},referrer:ref,visibilityState:'visible',addEventListener(){}},
    navigator:{globalPrivacyControl:privateMode},window:{},
    location:{origin:'https://daorus.org',search:query},URL,URLSearchParams,
    fetch(url,opts){events.push({url,...JSON.parse(opts.body)});return Promise.resolve()}
  });
  return events;
}
let e=run('https://t.me/pramayademokratia/42?token=secret#id','?utm_source=pramayademokratia&utm_medium=telegram&utm_campaign=portal&other=secret')[0];
assert.equal(e.url,'/admin/analytics-collect.php');
assert.equal(e.source,'telegram');
assert.equal(e.referrer,'https://t.me/pramayademokratia/42');
assert.equal(e.utm.source,'pramayademokratia');
assert.equal(e.utm.medium,'telegram');
assert.equal(e.utm.campaign,'portal');
assert.ok(!JSON.stringify(e).includes('secret'));
e=run('https://www.dao.h1n.ru/?page=join')[0];assert.equal(e.source,'internal');assert.equal(e.referrer,'');
e=run('','?utm_source=person%40example.org')[0];assert.ok(!e.utm.source);
assert.equal(run('https://example.org/','',true).length,0);
console.log('ANALYTICS_JS_TEST_OK');
