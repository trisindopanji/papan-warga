const {test}=require('node:test');
const assert=require('node:assert/strict');
const vm=require('node:vm');
const fs=require('node:fs');
const path=require('node:path');
const code=fs.readFileSync(path.join(__dirname,'../../public/help-gps.js'),'utf8');
function harness({secure=true,fix,error}={}){
 const element=()=>({value:'',hidden:false,required:false,disabled:false,textContent:'',events:{},addEventListener(n,fn){this.events[n]=fn}});
 const btn=element(),clear=element(),status=element(),manual=element(),home=element(),house=element(),lat=element(),lon=element(),acc=element(),time=element();
 const root={querySelector:s=>({'[data-gps-button]':btn,'[data-gps-clear]':clear,'[data-gps-message]':status,'[data-gps-lat]':lat,'[data-gps-lon]':lon,'[data-gps-accuracy]':acc,'[data-gps-time]':time}[s])};
 let calls=0;let options;
 const nav={geolocation:{getCurrentPosition(ok,fail,opts){calls++;options=opts;error?fail(error):ok(fix)}}};
 vm.runInNewContext(code,{document:{querySelector:s=>({'[data-gps-form]':root,'[data-gps-manual]':manual,'[data-help-at-home]':home,'[data-help-house]':house}[s])},window:{isSecureContext:secure},navigator:nav,Date,Number,Math});
 return {btn,clear,status,manual,home,house,lat,lon,acc,time,get calls(){return calls},get options(){return options}};
}
test('no location request until button, valid position stored, clear returns to manual',()=>{
 const h=harness({fix:{coords:{latitude:-6.1234,longitude:107.1234,accuracy:20},timestamp:Date.now()}});
 assert.equal(h.calls,0);assert.equal(h.manual.required,true);
 h.btn.events.click();assert.equal(h.calls,1);assert.equal(h.options.enableHighAccuracy,true);assert.equal(h.options.maximumAge,0);
 assert.equal(h.lat.value,'-6.1234000');assert.equal(h.acc.value,'20.00');assert.equal(h.manual.required,false);assert.match(h.status.textContent,/belum dikirim/);
 h.clear.events.click();assert.equal(h.lat.value,'');assert.equal(h.manual.required,true);
});
test('denied permissions and insecure origins preserve manual fallback',()=>{
 const denied=harness({error:{code:1}});denied.btn.events.click();assert.equal(denied.calls,1);assert.match(denied.status.textContent,/ditolak/);assert.equal(denied.manual.required,true);
 const insecure=harness({secure:false});insecure.btn.events.click();assert.equal(insecure.calls,0);assert.match(insecure.status.textContent,/HTTPS/);
});
test('stale position rejected and coarse location labeled',()=>{
 const stale=harness({fix:{coords:{latitude:0,longitude:0,accuracy:5},timestamp:Date.now()-400000}});stale.btn.events.click();assert.equal(stale.lat.value,'');assert.equal(stale.manual.required,true);
 const coarse=harness({fix:{coords:{latitude:0,longitude:0,accuracy:250},timestamp:Date.now()}});coarse.btn.events.click();assert.match(coarse.status.textContent,/Akurasi rendah/);assert.equal(coarse.lat.value,'0.0000000');
});

test('user can choose registered house or enter incident house when GPS is unavailable',()=>{
 const h=harness({secure:false});assert.equal(h.manual.required,true);
 h.home.checked=true;h.home.events.change();assert.equal(h.manual.required,false);
 h.home.checked=false;h.home.events.change();assert.equal(h.manual.required,true);
 h.house.value='B-17';h.house.events.input();assert.equal(h.manual.required,false);
 h.btn.events.click();assert.equal(h.manual.required,false);
});
