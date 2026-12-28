const {test}=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs'),crypto=require('node:crypto'),path=require('node:path'),vm=require('node:vm');
const {EventEmitter}=require('node:events');

test('signed SSE change signals reach all same-RT clients, never another RT or instance',()=>{
    const key='f'.repeat(64), instance='a'.repeat(64), origin='http://127.0.0.1:8000';
    let handler;
    const server={listen(){},on(){}};
    const modules={'node:http':{createServer(fn){handler=fn;return server}},'node:fs':{readFileSync(){return key}},'node:crypto':crypto,'node:path':path};
    vm.runInNewContext(fs.readFileSync(path.join(__dirname,'../../scripts/help-stream.cjs'),'utf8'),{
        require:n=>modules[n], __dirname, Buffer, Date, console, setTimeout:()=>1, clearTimeout(){}, setInterval:()=>1, clearInterval(){}
    });
    function request(purpose,community,resident,inst=instance,expiration=Math.floor(Date.now()/1000)+60){
        const payload=Buffer.from(JSON.stringify({purpose,community,resident,instance:inst,exp:expiration})).toString('base64url');
        const grant=payload+'.'+crypto.createHmac('sha256',key).update(payload).digest('hex');
        const req={url:purpose==='stream'?'/stream':'/notify',headers:{origin,authorization:'Bearer '+grant},method:purpose==='stream'?'GET':'POST',resume(){}};
        const res=new EventEmitter();res.frames=[];res.setHeader=()=>{};
        res.writeHead=(status)=>{res.status=status;return res};res.flushHeaders=()=>{};res.write=s=>{res.frames.push(s);return true};res.end=()=>{res.writableEnded=true;return res};
        handler(req,res);return res;
    }
    const admin=request('stream',1,null), a=request('stream',1,101), b=request('stream',1,102), outsider=request('stream',2,201), otherInstallation=request('stream',1,301,'b'.repeat(64));
    assert.equal(request('notify',1,101).status,204);
    for(const r of [admin,a,b]){assert.equal(r.status,200);assert.equal(r.frames[1],'event: change\ndata: {}\n\n');}
    for(const r of [outsider,otherInstallation]){assert.equal(r.frames.length,1);}
    assert.equal(request('notify',1,101,instance,Math.floor(Date.now()/1000)-1).status,401);
    assert.equal(a.frames.length,2);assert.equal(b.frames.length,2);
});
