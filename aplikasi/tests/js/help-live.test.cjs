const {test} = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');
const code = fs.readFileSync(path.join(__dirname,'../../public/help-live.js'),'utf8');

function element() {
    const classes = new Set();
    return {textContent:'',hidden:false,dataset:{},children:[],href:'',
        classList:{add:c=>classes.add(c),remove:c=>classes.delete(c),contains:c=>classes.has(c),
            toggle:(c,on)=>on?classes.add(c):classes.delete(c)},
        append(...items){this.children.push(...items)},
        replaceChildren(...items){this.children=items},
    };
}
const tick = () => new Promise(resolve=>setImmediate(resolve));
function harness(kind,replies) {
    const widget=element(), message=element(), connection=element(), link=element(),
        changed=element(), heading=element(), cancel=element(), timeline=element(), board=element();
    changed.hidden=true;changed.dataset.queueRevision='1';
    widget.dataset={helpLive:kind,url:'/test'};
    widget.querySelector=(s)=>({ '[data-live-message]':message,'[data-live-connection]':connection,'[data-live-link]':link }[s]);
    const document={hidden:false,querySelectorAll:()=>[widget],
        querySelector:s=>({'[data-queue-changed]':changed,'#case-heading':heading,'#case-cancel':cancel,'#case-timeline':timeline,'[data-community-list]':board}[s]),
        createDocumentFragment:element,createElement:element,addEventListener(){}};
    const timers=new Map();let n=0, calls=0;
    const context={document,AbortController,Date,
        setTimeout:(fn,ms)=>{const id=++n;timers.set(id,{fn,ms});return id},
        clearTimeout:id=>timers.delete(id),
        fetch:async (url,options)=>{
            calls++;assert.equal(options.credentials,'same-origin');assert.equal(options.cache,'no-store');
            const next=replies.shift();if(next instanceof Error)throw next;
            return {ok:!next.error,status:next.error||200,redirected:false,json:async()=>next};
        }};
    vm.runInNewContext(code,context);
    const poll=async()=>{const timer=[...timers].find(([,t])=>t.ms===5000);assert.ok(timer);timers.delete(timer[0]);timer[1].fn();await tick()};
    return {widget,message,connection,link,changed,heading,cancel,timeline,board,timers,poll,get calls(){return calls}};
}
test('admin pending alert and changed list, failure does not falsely clear previous state',async()=>{
    const h=harness('admin',[{pending:2,active:2,revision:2},new Error('offline'),{pending:0,active:1,revision:3}]);
    await tick();
    assert.match(h.message.textContent,/2 laporan/);
    assert.equal(h.changed.hidden,false);
    assert.equal(h.widget.classList.contains('has-pending'),true);
    await h.poll();
    assert.match(h.connection.textContent,/terputus/);
    assert.match(h.message.textContent,/2 laporan/);
    await h.poll();
    assert.match(h.message.textContent,/Tidak ada/);
    assert.equal(h.widget.classList.contains('live-offline'),false);
});
test('resident receives only link to their case and stops polling at expired authorization',async()=>{
    const h=harness('resident',[{case:{id:9,label:'Menuju lokasi',active:true,url:'/bantuan/9'}},{error:403}]);
    await tick();
    assert.match(h.message.textContent,/Menuju lokasi/);
    assert.equal(h.link.href,'/bantuan/9');
    await h.poll();
    assert.match(h.connection.textContent,/Akses sudah tidak aktif/);
    assert.equal([...h.timers.values()].some(t=>t.ms===5000),false);
});
test('case updates timeline and stops after closure',async()=>{
    const h=harness('case',[
        {status:'accepted',label:'Diterima pengurus',events:[{label:'Belum ditanggapi',time:'waktu 1'},{label:'Diterima pengurus',time:'waktu 2'}]},
        {status:'closed',label:'Selesai',events:[{label:'Selesai',time:'waktu 3'}]},
    ]);
    await tick();
    assert.equal(h.heading.textContent,'Diterima pengurus');
    assert.equal(h.timeline.children[0].children.length,2);
    await h.poll();
    assert.equal(h.heading.textContent,'Selesai');
    assert.match(h.connection.textContent,/berakhir/);
    assert.equal([...h.timers.values()].some(t=>t.ms===5000),false);
});

test('community alert shows pending, updated and completed statuses, then hides feed on access loss',async()=>{
    const h=harness('community',[
        {pending:1,active:1,cases:[{id:2,status:'pending',label:'Belum ditanggapi',time:'waktu 1'}]},
        {pending:0,active:1,cases:[{id:2,status:'enroute',label:'Menuju lokasi',time:'waktu 2'}]},
        {pending:0,active:0,cases:[{id:2,status:'closed',label:'Selesai',time:'waktu 3'}]},
        {error:403}
    ]);
    await tick();assert.match(h.message.textContent,/1 laporan RT/);assert.equal(h.widget.classList.contains('has-pending'),true);
    assert.equal(h.board.children[0].children[0].children[0].textContent,'Laporan #2');
    await h.poll();assert.match(h.message.textContent,/sedang ditangani/);assert.equal(h.board.children[0].children[0].children[1].textContent,'Menuju lokasi');
    await h.poll();assert.match(h.message.textContent,/Tidak ada/);assert.equal(h.board.children[0].children[0].children[1].textContent,'Selesai');
    await h.poll();assert.equal(h.board.children.length,0);assert.match(h.message.textContent,/tidak aktif/);
});

test('active consented location is shown safely and removed as soon as closed',async()=>{
 const location={house:'A-01',house_verified:true,landmark:'Patokan demo',gps:{latitude:-6.1234567,longitude:107.1234567,accuracy_m:21.5,time:'waktu GPS'}};
 const h=harness('community',[
 {pending:1,active:1,cases:[{id:5,status:'pending',label:'Belum ditanggapi',time:'waktu 1',location}]},
 {pending:0,active:0,cases:[{id:5,status:'closed',label:'Selesai',time:'waktu 2'}]}
 ]);
 await tick();const box=h.board.children[0].children[0].children[3];
 assert.match(box.children[0].textContent,/A-01/);
 assert.match(box.children[2].textContent,/107.123457/);
 assert.equal(box.children[4].href,'https://www.google.com/maps/search/?api=1&query=-6.1234567%2C107.1234567');
 await h.poll();assert.equal(h.board.children[0].children[0].children.length,3);
});
