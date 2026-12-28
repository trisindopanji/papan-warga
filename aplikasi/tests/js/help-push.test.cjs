const test=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const vm=require('node:vm');
test('push shows fixed private-free drill text and opens only application routes',async()=>{
 const handlers={},shown=[],opened=[];
 const self={location:{origin:'https://demo.example.test'},registration:{scope:'https://demo.example.test/rt/',showNotification:async(...a)=>shown.push(a)},clients:{openWindow:async u=>opened.push(u)},addEventListener:(n,fn)=>handlers[n]=fn};
 vm.runInNewContext(fs.readFileSync('public/sw.js','utf8'),{self,URL});
 let promise;
 handlers.push({data:{json:()=>({kind:'new',name:'PRIVATE',url:'https://evil.test'})},waitUntil:p=>promise=p});await promise;
 assert.equal(shown.length,1);assert.equal(shown[0][0],'Papan Warga - Latihan');assert.ok(!JSON.stringify(shown).includes('PRIVATE'));assert.ok(!JSON.stringify(shown).includes('evil.test'));
 handlers.push({data:{json:()=>({kind:'bad'})},waitUntil:p=>promise=p});assert.equal(shown.length,1);
 handlers.notificationclick({notification:{data:{kind:'new',url:'https://evil.test'},close(){}},waitUntil:p=>promise=p});await promise;assert.equal(opened[0],'https://demo.example.test/rt/bantuan/pemberitahuan');
 handlers.notificationclick({notification:{data:{kind:'update'},close(){}},waitUntil:p=>promise=p});await promise;assert.equal(opened[1],'https://demo.example.test/rt/bantuan/pemberitahuan');
});